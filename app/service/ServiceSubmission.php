<?php
declare(strict_types=1);

namespace app\service;

use think\file\UploadedFile;

final class ServiceSubmission
{
    public const MAX_UPLOAD_BYTES = 20 * 1024 * 1024;

    /** @return array{0: array, 1: ?array} 上游请求参数和可选的文档解析参数 */
    public static function prepare(string $serviceCode, array $body, ?UploadedFile $file = null): array
    {
        $platform = $body['platform_code'] ?? 'cnki';
        if (!in_array($platform, ['cnki', 'vip'], true)) {
            throw new GatewayException('不支持的服务平台，请选择知网或维普预检', 422);
        }
        foreach (['title', 'author', 'affiliation', 'text'] as $field) {
            if (isset($body[$field]) && !is_string($body[$field])) {
                throw new GatewayException('论文标题、作者、单位和正文必须为文本', 422);
            }
        }
        $detect = $serviceCode === 'aigc_check';
        // 维普预检优先识别文中题名，文件名仅由上游用作最后的备选。
        $inferTitle = $detect && $platform === 'vip';
        $payload = [
            'platform_code' => $platform,
            'title' => trim($body['title'] ?? ($inferTitle ? '' : '未命名论文')),
            'author' => trim($body['author'] ?? ''),
            'affiliation' => trim($body['affiliation'] ?? ''),
            'text' => trim($body['text'] ?? ''),
        ];
        if (!$detect) {
            // 会员端未关联上游报告，不能将用户要求的局部改写静默变为全文改写。
            if (filter_var($body['only_red_segments'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                throw new GatewayException('当前工具不支持仅改写报告风险段，请直接提交需要改写的正文', 422);
            }
            $payload['mode'] = $serviceCode;
            $strength = $body['strength'] ?? 'standard';
            $payload['strength'] = in_array($strength, ['light', 'standard', 'deep'], true) ? $strength : 'standard';
            $payload['only_red_segments'] = false;
        }
        if ($file === null) {
            return [$payload, null];
        }

        $filename = basename(str_replace('\\', '/', $file->getOriginalName()));
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($extension, ['doc', 'docx', 'pdf', 'txt', 'md'], true)) {
            throw new GatewayException('仅支持 .doc、.docx、.pdf、.txt、.md 格式文件', 422);
        }
        $size = (int) $file->getSize();
        if ($size < 1 || $size > self::MAX_UPLOAD_BYTES) {
            throw new GatewayException('单份文档不能超过 20 MiB，且不能为空', $size > self::MAX_UPLOAD_BYTES ? 413 : 422);
        }
        $document = [
            'path' => $file->getPathname(),
            'filename' => $filename,
            'size' => $size,
            'platform_code' => $platform,
            'cnki_layout' => $detect && $platform === 'cnki',
        ];
        if (!$inferTitle && in_array($payload['title'], ['', '未命名论文'], true)) {
            $payload['title'] = pathinfo($filename, PATHINFO_FILENAME);
        }
        if ($detect) {
            $payload['filename'] = $filename;
        }
        return [$payload, $document];
    }
}
