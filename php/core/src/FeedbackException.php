<?php

declare(strict_types=1);

namespace FeedbackWidget\Core;

/**
 * 可直接對應成 HTTP 錯誤回應（SPEC §5.3）的例外。
 */
class FeedbackException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status,
        string $message,
        public readonly ?int $retryAfter = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function invalidPayload(string $message): self
    {
        return new self('invalid_payload', 400, $message);
    }

    public static function forbidden(string $message = '沒有回報權限'): self
    {
        return new self('forbidden', 403, $message);
    }

    public static function imageTooLarge(int $maxBytes): self
    {
        return new self('image_too_large', 413, sprintf('圖片超過大小上限（%d bytes）', $maxBytes));
    }

    public static function consentRequired(): self
    {
        return new self('consent_required', 422, '必須勾選「我已確認圖片中沒有未遮蔽的個資」');
    }

    public static function unsupportedImage(string $message = '圖片格式必須是 PNG、JPEG 或 WebP'): self
    {
        return new self('unsupported_image', 422, $message);
    }

    public static function rateLimited(int $retryAfter): self
    {
        return new self('rate_limited', 429, sprintf('送出太頻繁，請 %d 秒後再試', $retryAfter), $retryAfter);
    }

    public static function uploadFailed(string $message, ?\Throwable $previous = null): self
    {
        return new self('upload_failed', 502, $message, null, $previous);
    }

    public static function githubFailed(string $message, ?\Throwable $previous = null): self
    {
        return new self('github_failed', 502, $message, null, $previous);
    }

    /** @return array{error: array{code: string, message: string}} */
    public function toArray(): array
    {
        return ['error' => ['code' => $this->errorCode, 'message' => $this->getMessage()]];
    }
}
