<?php
declare(strict_types=1);

namespace app\controller\api\v1;

use app\service\GatewayException;
use app\service\GatewayService;
use app\service\ServiceSubmission;
use think\file\UploadedFile;

final class ServiceController extends ApiController
{
    public function aigcCheck()
    {
        return $this->execute('aigc_check');
    }

    public function aigcCheckUpload()
    {
        return $this->execute('aigc_check', true);
    }

    public function reduceAigc()
    {
        return $this->execute('reduce_aigc');
    }

    public function reduceAigcUpload()
    {
        return $this->execute('reduce_aigc', true);
    }

    public function rewritePaper()
    {
        return $this->execute('reduce_plag');
    }

    public function rewritePaperUpload()
    {
        return $this->execute('reduce_plag', true);
    }

    private function execute(string $serviceCode, bool $documentUpload = false)
    {
        $user = $this->request->middleware('auth_user');
        if (!$user) {
            return $this->error('请先登录', 401);
        }

        $requestId = trim((string) $this->request->header('x-request-id', ''));
        if ($requestId === '') {
            $requestId = bin2hex(random_bytes(16));
        }
        if ($requestId === '' || strlen($requestId) > 128 || !preg_match('/^[A-Za-z0-9._:-]+$/', $requestId)) {
            return $this->error('请提供合法的 X-Request-Id（1-128 位）', 422);
        }

        $file = null;
        if ($documentUpload) {
            try {
                $file = $this->request->file('file');
            } catch (\Throwable) {
                return $this->error('文件上传失败或超过服务器限制', 413);
            }
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                if ((int) $this->request->header('content-length', '0') > ServiceSubmission::MAX_UPLOAD_BYTES) {
                    return $this->error('单份文档不能超过 20 MiB', 413);
                }
                return $this->error('请上传一份有效文档', 422);
            }
        }

        try {
            [$payload, $document] = ServiceSubmission::prepare($serviceCode, $this->request->post(), $file);
            $result = GatewayService::execute(
                (int) $user['id'],
                null,
                $serviceCode,
                $payload,
                $requestId,
                $document,
            );
            $data = $result['data'];
            $data['api_request'] = array_merge((array) ($data['api_request'] ?? []), [
                'request_id' => $requestId,
                'idempotent' => (bool) $result['idempotent'],
                'local_billed_amount' => $data['charged_amount'] ?? null,
                'local_balance_after' => $data['balance_after'] ?? null,
            ]);
            return $this->success($data, $result['idempotent'] ? '重复请求，返回原结果' : '处理完成');
        } catch (GatewayException $e) {
            return $this->error($e->getMessage(), $e->httpStatus);
        }
    }
}
