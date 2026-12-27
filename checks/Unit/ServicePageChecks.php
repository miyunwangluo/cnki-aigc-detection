<?php
declare(strict_types=1);

namespace Checks\Unit;

use app\controller\Index;
use app\controller\ServicesPortal;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use think\App;

final class ServicePageChecks extends TestCase
{
    #[Test]
    public function eachToolHasServerRenderedContentAndTheCorrectForm(): void
    {
        $root = dirname(__DIR__, 2);
        require_once $root . '/vendor/topthink/framework/src/helper.php';
        $controller = new ServicesPortal(new App($root));
        foreach ([
            ['aigcCheck', '论文 AIGC 检测', 'aigc/check', 50, true, false],
            ['reduceAigc', '论文降 AIGC', 'aigc/reduce', 30, true, true],
            ['rewritePaper', '论文段落降重', 'paper/rewrite', 30, false, true],
        ] as [$action, $title, $endpoint, $min, $platform, $strength]) {
            $response = $controller->$action();
            $html = $response->getContent();
            self::assertSame(200, $response->getCode());
            self::assertStringNotContainsString('{$', $html);
            self::assertStringContainsString('<title>' . $title . ' · 智检学术</title>', $html);
            self::assertStringContainsString('<h1>' . $title . '</h1>', $html);
            self::assertStringContainsString('action="/api/v1/services/' . $endpoint . '" method="post" data-min="' . $min . '"', $html);
            self::assertStringContainsString('id="example"', $html);
            self::assertSame($platform, !preg_match('/<div hidden>\s*<label for="platform">/', $html));
            self::assertSame($strength, !preg_match('/<div hidden>\s*<label for="strength">/', $html));
        }
        foreach (['services.css', 'services.js', 'results.js'] as $asset) {
            self::assertFileExists($root . '/public/assets/' . $asset);
        }
    }

    #[Test]
    public function homepageExampleOpensTheFeaturedTool(): void
    {
        $root = dirname(__DIR__, 2);
        require_once $root . '/vendor/topthink/framework/src/helper.php';
        $html = (new Index(new App($root)))->index()->getContent();
        self::assertSame(1, preg_match('~class="button primary" href="(/services/(?:aigc-check|reduce-aigc|paper-rewrite))"~', $html, $match));
        self::assertStringContainsString('href="' . $match[1] . '#example"', $html);
    }
}
