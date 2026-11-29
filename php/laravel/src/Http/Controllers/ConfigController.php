<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Http\Controllers;

use FeedbackWidget\Laravel\FeedbackWidgetManager;
use Illuminate\Http\JsonResponse;

final class ConfigController
{
    public function __invoke(FeedbackWidgetManager $manager): JsonResponse
    {
        $config = $manager->siteConfig()->toPublicArray();
        // 告訴 widget 這台主機實際收得下多大的圖，讓它在瀏覽器端先壓到範圍內，
        // 而不是送出後才因為 php.ini 的上限拿到 413。
        $config['maxImageBytes'] = min($config['maxImageBytes'], self::phpUploadLimit());

        return new JsonResponse(
            $config,
            200,
            ['Cache-Control' => 'no-store'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /** php.ini 允許的單一上傳檔大小；post_max_size 要留一點空間給 payload 與 multipart 邊界。 */
    private static function phpUploadLimit(): int
    {
        $limit = self::iniBytes((string) ini_get('upload_max_filesize')) ?? PHP_INT_MAX;
        $post = self::iniBytes((string) ini_get('post_max_size'));
        if ($post !== null) {
            $limit = min($limit, max(0, $post - 256 * 1024));
        }

        return $limit;
    }

    /** 解析 php.ini 的大小寫法（例如 2M、1G）；0 或空字串代表沒有上限，回傳 null。 */
    private static function iniBytes(string $value): ?int
    {
        $value = trim($value);
        $number = (int) $value;
        if ($value === '' || $number <= 0) {
            return null;
        }

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
