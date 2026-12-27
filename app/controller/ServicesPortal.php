<?php
declare(strict_types=1);

namespace app\controller;

use app\BaseController;
use think\Response;

final class ServicesPortal extends BaseController
{
    public function aigcCheck(): Response
    {
        return $this->page(
            'aigc_check', 'aigc/check', '论文 AIGC 检测',
            '选择知网或维普风格的预检，查看整体指标和标记片段，逐段核对证据与引用。',
            '查看示例报告', '提交检测',
        );
    }

    public function reduceAigc(): Response
    {
        return $this->page(
            'reduce_aigc', 'aigc/reduce', '论文降 AIGC',
            '选择预检风格和改写强度，逐段对照原文与建议稿，检查数据、术语和研究结论。',
            '查看改写示例', '提交改写',
        );
    }

    public function rewritePaper(): Response
    {
        return $this->page(
            'reduce_plag', 'paper/rewrite', '论文段落降重',
            '调整重复表述，逐段查看修改前后的差异。请保留来源标注，改写不能代替文献库查重。',
            '查看改写示例', '提交降重',
        );
    }

    private function page(string $code, string $path, string $title, string $description, string $example, string $submit): Response
    {
        $html = file_get_contents($this->app->getRootPath() . 'view/services/index.html');
        if ($html === false) {
            return response('服务页面暂不可用', 500);
        }
        $detect = $code === 'aigc_check';
        $html = strtr($html, [
            '{$code}' => $code,
            '{$endpoint}' => '/api/v1/services/' . $path,
            '{$title}' => htmlspecialchars($title, ENT_QUOTES, 'UTF-8'),
            '{$description}' => htmlspecialchars($description, ENT_QUOTES, 'UTF-8'),
            '{$example}' => $example,
            '{$submit}' => $submit,
            '{$minChars}' => $detect ? '50' : '30',
            '{$hideStrength}' => $detect ? 'hidden' : '',
            '{$hidePlatform}' => $code === 'reduce_plag' ? 'hidden' : '',
        ]);
        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
    }
}
