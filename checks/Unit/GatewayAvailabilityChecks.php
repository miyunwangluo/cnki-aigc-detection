<?php
declare(strict_types=1);

namespace Checks\Unit;

use app\service\AigcUpstreamService;
use app\service\GatewayException;
use app\service\GatewayService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use think\App;
use think\Container;

final class GatewayAvailabilityChecks extends TestCase
{
    private Container $previous;
    private App $app;
    private object $db;

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/vendor/topthink/framework/src/helper.php';
        $this->previous = Container::getInstance();
        $this->app = new App();
        $this->app->env->set([
            'AIGC_UPSTREAM_ENABLED' => true,
            'AIGC_UPSTREAM_BASE_URL' => 'https://example.invalid',
            'AIGC_UPSTREAM_API_KEY' => 'test-only',
            'AIGC_UPSTREAM_CA_BUNDLE' => '',
        ]);
        // Allow only lookups for replay and availability. Pricing or wallet access fails the test.
        $this->db = new class {
            public array $settings = ['upstream_enabled' => 0, 'upstream_base_url' => 'https://example.invalid'];
            public ?array $usage = null;
            private string $table;

            public function transaction(callable $callback): mixed { return $callback(); }
            public function name(string $table): self { $this->table = $table; return $this; }
            public function where(): self { return $this; }
            public function lock(): self { return $this; }
            public function find(): ?array
            {
                return match ($this->table) {
                    'cnki_aigc_api_usage_logs' => $this->usage,
                    'cnki_aigc_gateway_settings' => $this->settings,
                };
            }
        };
        $this->app->instance('think\DbManager', $this->db);
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
    }

    #[Test]
    public function databaseSwitchOverridesEnvironmentAndStopsNewTasksBeforeBillingOrFileAccess(): void
    {
        self::assertFalse(AigcUpstreamService::enabled());
        foreach ([null, ['path' => '']] as $document) {
            try {
                GatewayService::execute(1, null, 'aigc_check', ['text' => str_repeat('文', 50)], 'new', $document);
                self::fail('Disabled gateway accepted a new task');
            } catch (GatewayException $e) {
                self::assertSame(503, $e->httpStatus);
            }
        }
    }

    #[Test]
    public function configurationRequiresBothHttpsAndAKey(): void
    {
        $this->db->settings['upstream_enabled'] = 1;
        self::assertTrue(AigcUpstreamService::enabled());
        $this->db->settings['upstream_base_url'] = 'http://example.invalid';
        self::assertFalse(AigcUpstreamService::enabled());
        $this->db->settings['upstream_base_url'] = 'https://example.invalid';
        $this->app->env->set('AIGC_UPSTREAM_API_KEY', ' ');
        self::assertFalse(AigcUpstreamService::enabled());
    }

    #[Test]
    public function completedTextTaskReplaysEvenWhenDisabled(): void
    {
        $payload = ['text' => str_repeat('a', 50)];
        $this->db->usage = [
            'id' => 1,
            'status' => 'completed',
            'request_hash' => hash('sha256', json_encode(['service_code' => 'aigc_check', 'payload' => $payload])),
            'response_json' => '{"task_id":42}',
        ];
        self::assertSame(
            ['data' => ['task_id' => 42], 'idempotent' => true],
            GatewayService::execute(1, null, 'aigc_check', $payload, 'previous'),
        );
    }
}
