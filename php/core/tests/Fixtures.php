<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Tests;

use FeedbackWidget\Core\SiteConfig;

final class Fixtures
{
    /** 1×1 的合法 PNG。 */
    public static function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    }

    /** 只有檔頭的 PNG，可指定宣告的寬高（用來測尺寸上限）。 */
    public static function pngHeader(int $width, int $height): string
    {
        $ihdr = pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr));
    }

    public static function config(array $overrides = []): SiteConfig
    {
        return SiteConfig::fromArray($overrides + [
            'site' => 'example-studio',
            'repo' => 'owner/repo',
            'labels' => ['feedback'],
            'types' => [
                ['id' => 'bug', 'label' => ['zh-TW' => '錯誤', 'en' => 'Bug'], 'github_label' => 'bug'],
                ['id' => 'change', 'label' => ['zh-TW' => '修改需求', 'en' => 'Change request'], 'github_label' => 'enhancement'],
                ['id' => 'other', 'label' => ['zh-TW' => '其他', 'en' => 'Other']],
            ],
        ]);
    }

    public static function payload(array $overrides = []): array
    {
        return $overrides + [
            'title' => '報名表的日期欄位跑版',
            'description' => '手機寬度下日期欄位擠在一起',
            'type' => 'bug',
            'consent' => true,
            'source' => 'capture',
            'page' => ['url' => 'https://www.example-studio.tw/admin/orders?id=12', 'title' => '訂單管理', 'referrer' => ''],
            'env' => [
                'userAgent' => 'Mozilla/5.0',
                'browser' => ['name' => 'Chrome', 'version' => '131'],
                'viewport' => ['width' => 1440, 'height' => 900],
                'devicePixelRatio' => 2,
                'clientTime' => '2026-11-23T10:15:00+08:00',
            ],
            'consoleErrors' => [],
            'widgetVersion' => '0.1.0',
        ];
    }
}
