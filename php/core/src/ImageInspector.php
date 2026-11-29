<?php

declare(strict_types=1);

namespace FeedbackWidget\Core;

/**
 * 以檔頭 magic bytes 判斷圖片格式，不採信用戶端宣告的 MIME（SPEC §15）。
 */
final class ImageInspector
{
    public const MAX_DIMENSION = 8192;

    public static function inspect(string $bytes, int $maxBytes): ImageInfo
    {
        $size = strlen($bytes);
        if ($size === 0) {
            throw FeedbackException::invalidPayload('缺少圖片');
        }
        if ($size > $maxBytes) {
            throw FeedbackException::imageTooLarge($maxBytes);
        }

        [$mime, $ext] = self::sniff($bytes) ?? throw FeedbackException::unsupportedImage();

        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[0] <= 0 || $info[1] <= 0) {
            throw FeedbackException::unsupportedImage('圖片內容無法解析');
        }
        if ($info[0] > self::MAX_DIMENSION || $info[1] > self::MAX_DIMENSION) {
            throw FeedbackException::unsupportedImage(
                sprintf('圖片尺寸超過上限 %d×%d', self::MAX_DIMENSION, self::MAX_DIMENSION),
            );
        }

        return new ImageInfo($mime, $ext, (int) $info[0], (int) $info[1], $size);
    }

    /** @return array{0: string, 1: string}|null */
    public static function sniff(string $bytes): ?array
    {
        if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return ['image/png', 'png'];
        }
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return ['image/jpeg', 'jpg'];
        }
        if (strlen($bytes) >= 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return ['image/webp', 'webp'];
        }

        return null;
    }
}
