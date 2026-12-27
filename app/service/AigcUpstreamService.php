<?php
declare(strict_types=1);

namespace app\service;

use RuntimeException;
use think\facade\Db;

final class AigcUpstreamService
{
    private const PATHS = [
        'aigc_check' => '/api/open/aigc/check',
        'reduce_aigc' => '/api/open/aigc/reduce',
        'reduce_plag' => '/api/open/paper/rewrite',
    ];

    public static function enabled(): bool
    {
        try {
            self::connection();
            return true;
        } catch (GatewayException) {
            return false;
        }
    }

    public static function settings(): array
    {
        try {
            $row = Db::name('cnki_aigc_gateway_settings')->where('id', 1)->find();
            if ($row) {
                return $row;
            }
            $enabled = filter_var(env('AIGC_UPSTREAM_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
        } catch (\Throwable) {
            // A failed settings lookup must not override an administrator's off switch.
            $enabled = false;
        }
        return [
            'upstream_enabled' => $enabled,
            'upstream_base_url' => (string) env('AIGC_UPSTREAM_BASE_URL', ''),
            'upstream_timeout' => (int) env('AIGC_UPSTREAM_TIMEOUT', 120),
        ];
    }

    private static function connection(): array
    {
        $settings = self::settings();
        $baseUrl = rtrim(trim((string) ($settings['upstream_base_url'] ?? '')), '/');
        $apiKey = trim((string) env('AIGC_UPSTREAM_API_KEY', ''));
        if (!filter_var($settings['upstream_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || $apiKey === '' || !filter_var($baseUrl, FILTER_VALIDATE_URL)
            || strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME)) !== 'https') {
            throw new GatewayException('上游服务暂未开放，请联系站点管理员', 503);
        }
        if (!function_exists('curl_init')) {
            throw new GatewayException('PHP cURL 扩展未安装', 503);
        }
        $caBundle = trim((string) env('AIGC_UPSTREAM_CA_BUNDLE', ''));
        if ($caBundle !== '' && (!is_file($caBundle) || !is_readable($caBundle))) {
            throw new GatewayException('AIGC 上游 CA 证书文件不可读', 503);
        }
        $timeout = max(15, min(300, (int) ($settings['upstream_timeout'] ?? env('AIGC_UPSTREAM_TIMEOUT', 120))));
        return [$baseUrl, $apiKey, $timeout, $caBundle];
    }

    private static function checkStatus(int $status, array $response): void
    {
        if ($status >= 200 && $status < 300) {
            return;
        }
        if (in_array($status, [400, 413, 422], true)) {
            $detail = $response['detail'] ?? $response['message'] ?? null;
            $message = is_string($detail) && trim($detail) !== '' ? $detail : '请检查文档、正文和提交选项后重试';
            throw new GatewayException($message, $status);
        }
        throw new GatewayException('上游服务暂时不可用，请稍后重试', 502);
    }

    public static function check(array $payload, string $requestId): array
    {
        return self::request('aigc_check', $payload, $requestId);
    }

    public static function request(string $serviceCode, array $payload, string $requestId): array
    {
        $path = self::PATHS[$serviceCode] ?? null;
        if (!$path) {
            throw new RuntimeException('不支持的上游服务类型');
        }
        [$baseUrl, $apiKey, $timeout, $caBundle] = self::connection();

        $ch = curl_init($baseUrl . $path);
        if ($ch === false) {
            throw new RuntimeException('无法初始化 AIGC 上游请求');
        }
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new RuntimeException('AIGC 请求内容编码失败');
        }

        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/json',
                'X-API-Key: ' . $apiKey,
                'X-Request-Id: ' . $requestId,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if ($caBundle !== '') {
            $options[CURLOPT_CAINFO] = $caBundle;
        }
        curl_setopt_array($ch, $options);

        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($responseBody === false) {
            throw new RuntimeException('AIGC 上游请求失败：' . ($curlError ?: '网络错误'));
        }
        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('AIGC 上游返回了无法解析的响应');
        }
        self::checkStatus($status, $decoded);

        return $decoded;
    }

    public static function extractDocument(array $document, string $requestId): array
    {
        [$baseUrl, $apiKey, $timeout, $caBundle] = self::connection();
        $path = (string) ($document['path'] ?? '');
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('上传文档临时文件不可读');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path) ?: 'application/octet-stream';
        $file = new \CURLFile($path, $mime, (string) ($document['filename'] ?? 'upload.bin'));
        $ch = curl_init($baseUrl . '/api/open/document/extract');
        if ($ch === false) {
            throw new RuntimeException('无法初始化 AIGC 文档解析请求');
        }
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [
                'file' => $file,
                'platform_code' => (string) ($document['platform_code'] ?? 'cnki'),
                'cnki_layout' => !empty($document['cnki_layout']) ? 'true' : 'false',
            ],
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'X-API-Key: ' . $apiKey,
                'X-Request-Id: ' . $requestId,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if ($caBundle !== '') {
            $options[CURLOPT_CAINFO] = $caBundle;
        }
        curl_setopt_array($ch, $options);
        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($responseBody === false) {
            throw new RuntimeException('AIGC 文档解析请求失败：' . ($curlError ?: '网络错误'));
        }
        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('AIGC 文档解析接口返回了无法解析的响应');
        }
        self::checkStatus($status, $decoded);
        if (!isset($decoded['text']) || !is_string($decoded['text'])) {
            throw new RuntimeException('AIGC 文档解析接口没有返回文本内容');
        }
        return $decoded;
    }
}
