<?php
declare(strict_types=1);

namespace Checks\Unit;

use app\controller\api\v1\ServiceController;
use app\service\GatewayException;
use app\service\ServiceSubmission;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use think\App;
use think\file\UploadedFile;

final class ServiceSubmissionChecks extends TestCase
{
    #[Test]
    public function uploadRoutesReachTheirOwnHandlers(): void
    {
        $root = dirname(__DIR__, 2);
        require_once $root . '/vendor/topthink/framework/src/helper.php';
        $app = new App($root);
        $app->config->set(require $root . '/config/route.php', 'route');
        $app->request->setMethod('POST');
        require $root . '/route/app.php';
        $domains = $app->route->getDomains();
        $domain = reset($domains);
        foreach (['aigc/check' => 'aigcCheck', 'aigc/reduce' => 'reduceAigc', 'paper/rewrite' => 'rewritePaper'] as $path => $action) {
            foreach (['' => $action, '/upload' => $action . 'Upload'] as $suffix => $handler) {
                $url = 'api/v1/services/' . $path . $suffix;
                $match = $domain->check($app->request, str_replace('/', '|', $url));
                self::assertNotFalse($match, $url);
                self::assertSame([ServiceController::class, $handler], $match->getDispatch(), $url);
            }
        }
    }

    #[Test]
    public function textSubmissionsKeepTheDefaultAndAllowVipTitleDetection(): void
    {
        [$cnki, $document] = ServiceSubmission::prepare('aigc_check', ['text' => ' 正文 ']);
        self::assertNull($document);
        self::assertSame('cnki', $cnki['platform_code']);
        self::assertSame('正文', $cnki['text']);
        [$vip] = ServiceSubmission::prepare('aigc_check', ['platform_code' => 'vip']);
        self::assertSame('vip', $vip['platform_code']);
        self::assertSame('', $vip['title']);
        self::assertArrayNotHasKey('mode', $vip);
    }

    #[Test]
    public function uploadsMatchTheSelectedPlatformAndService(): void
    {
        $file = new UploadedFile(__FILE__, 'C:\fakepath\paper.DOCX', test: true);
        foreach (['cnki', 'vip'] as $platform) {
            $body = ['platform_code' => $platform, 'title' => '', 'strength' => 'deep'];
            [$payload, $document] = ServiceSubmission::prepare('aigc_check', $body, $file);
            self::assertSame($platform, $document['platform_code']);
            self::assertSame($platform === 'cnki', $document['cnki_layout']);
            self::assertSame($platform === 'cnki' ? 'paper' : '', $payload['title']);
            self::assertSame('paper.DOCX', $payload['filename']);
            self::assertSame($payload['filename'], $document['filename']);

            $body['title'] = ' 自填题名 ';
            [$named] = ServiceSubmission::prepare('aigc_check', $body, $file);
            self::assertSame('自填题名', $named['title']);
            foreach (['reduce_aigc', 'reduce_plag'] as $mode) {
                [$rewrite, $document] = ServiceSubmission::prepare($mode, $body, $file);
                self::assertSame($platform, $rewrite['platform_code']);
                self::assertSame($platform, $document['platform_code']);
                self::assertFalse($document['cnki_layout']);
                self::assertArrayNotHasKey('filename', $rewrite);
                self::assertSame($mode, $rewrite['mode']);
                self::assertSame('deep', $rewrite['strength']);
                self::assertFalse($rewrite['only_red_segments']);
            }
        }
    }

    #[Test]
    public function invalidOptionsFailBeforeProcessing(): void
    {
        foreach ([['platform_code' => 'other'], ['platform_code' => ['vip']], ['text' => []], ['only_red_segments' => '1']] as $input) {
            try {
                ServiceSubmission::prepare('reduce_aigc', $input);
                self::fail('不支持的请求应在提交前拒绝');
            } catch (GatewayException $e) {
                self::assertSame(422, $e->httpStatus);
            }
        }
    }

    #[Test]
    public function unsupportedDocumentsAreRejectedBeforeExtraction(): void
    {
        $this->expectException(GatewayException::class);
        ServiceSubmission::prepare('aigc_check', [], new UploadedFile(__FILE__, 'paper.zip', test: true));
    }
}
