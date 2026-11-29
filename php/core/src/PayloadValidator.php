<?php

declare(strict_types=1);

namespace FeedbackWidget\Core;

/**
 * 驗證並正規化 `POST /v1/feedback` 的 payload（SPEC §5.3）。
 *
 * 人填的欄位（title、description、type、consent、page.url）不合格就拒絕；
 * 機器收集的欄位（env、consoleErrors…）型別不符時直接丟棄，過長則截斷。
 */
final class PayloadValidator
{
    public const MAX_TITLE = 200;
    public const MAX_DESCRIPTION = 10000;
    public const MAX_URL = 2000;
    public const MAX_PAGE_TITLE = 300;
    public const MAX_CONSOLE_ERRORS = 20;
    public const MAX_CONSOLE_MESSAGE = 500;
    public const MAX_CONSOLE_STACK = 1500;

    /**
     * @return array<string, mixed> 正規化後的 payload
     */
    public static function validate(mixed $data, SiteConfig $config): array
    {
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw FeedbackException::invalidPayload('payload 必須是 JSON 物件');
        }

        $title = self::oneLine($data['title'] ?? null);
        if ($title === null || $title === '') {
            throw FeedbackException::invalidPayload('標題必填');
        }
        if (mb_strlen($title) > self::MAX_TITLE) {
            throw FeedbackException::invalidPayload(sprintf('標題不可超過 %d 字', self::MAX_TITLE));
        }

        $description = $data['description'] ?? '';
        if ($description === null) {
            $description = '';
        }
        if (! is_string($description) || ! mb_check_encoding($description, 'UTF-8')) {
            throw FeedbackException::invalidPayload('描述必須是文字');
        }
        $description = trim(str_replace(["\r\n", "\r"], "\n", $description));
        if (mb_strlen($description) > self::MAX_DESCRIPTION) {
            throw FeedbackException::invalidPayload(sprintf('描述不可超過 %d 字', self::MAX_DESCRIPTION));
        }

        $type = $data['type'] ?? null;
        if (! is_string($type) || $config->findType($type) === null) {
            throw FeedbackException::invalidPayload('類型不在站台設定的清單內');
        }

        $source = $data['source'] ?? 'capture';
        if (! in_array($source, ['capture', 'upload'], true)) {
            throw FeedbackException::invalidPayload('source 必須是 capture 或 upload');
        }
        if ($source === 'upload' && ! $config->allowUpload) {
            throw FeedbackException::forbidden('此站台不允許上傳圖片');
        }

        $page = is_array($data['page'] ?? null) ? $data['page'] : [];
        $url = $page['url'] ?? null;
        if (! is_string($url) || mb_strlen($url) > self::MAX_URL || preg_match('#^https?://[^\s]+$#i', $url) !== 1) {
            throw FeedbackException::invalidPayload('page.url 必須是 http 或 https 網址');
        }

        if (($data['consent'] ?? null) !== true) {
            throw FeedbackException::consentRequired();
        }

        $out = [
            'title' => $title,
            'description' => $description,
            'type' => $type,
            'consent' => true,
            'source' => $source,
            'page' => [
                'url' => $url,
                'title' => self::truncate(self::oneLine($page['title'] ?? null) ?? '', self::MAX_PAGE_TITLE),
                'referrer' => self::truncate(self::oneLine($page['referrer'] ?? null) ?? '', self::MAX_URL),
            ],
            'env' => self::env(is_array($data['env'] ?? null) ? $data['env'] : []),
        ];

        $release = self::oneLine($data['release'] ?? null);
        if ($release !== null && $release !== '') {
            $out['release'] = self::truncate($release, 100);
        }

        $out['consoleErrors'] = self::consoleErrors($data['consoleErrors'] ?? null);

        $version = self::oneLine($data['widgetVersion'] ?? null);
        if ($version !== null && $version !== '') {
            $out['widgetVersion'] = self::truncate($version, 32);
        }

        return $out;
    }

    /**
     * @param array<mixed> $env
     * @return array<string, mixed>
     */
    private static function env(array $env): array
    {
        $out = [];

        $ua = self::oneLine($env['userAgent'] ?? null);
        if ($ua !== null && $ua !== '') {
            $out['userAgent'] = self::truncate($ua, 1000);
        }

        foreach (['browser', 'os'] as $key) {
            if (is_array($env[$key] ?? null)) {
                $name = self::oneLine($env[$key]['name'] ?? null) ?? '';
                $version = self::oneLine($env[$key]['version'] ?? null) ?? '';
                if ($name !== '') {
                    $out[$key] = ['name' => self::truncate($name, 100), 'version' => self::truncate($version, 100)];
                }
            }
        }

        foreach (['viewport', 'screen'] as $key) {
            if (is_array($env[$key] ?? null)) {
                $w = $env[$key]['width'] ?? null;
                $h = $env[$key]['height'] ?? null;
                if (self::isDimension($w) && self::isDimension($h)) {
                    $out[$key] = ['width' => (int) round($w), 'height' => (int) round($h)];
                }
            }
        }

        $dpr = $env['devicePixelRatio'] ?? null;
        if ((is_int($dpr) || is_float($dpr)) && $dpr > 0 && $dpr <= 16) {
            $out['devicePixelRatio'] = $dpr;
        }

        foreach (['language' => 35, 'timezone' => 64, 'clientTime' => 40] as $key => $max) {
            $value = self::oneLine($env[$key] ?? null);
            if ($value !== null && $value !== '') {
                $out[$key] = self::truncate($value, $max);
            }
        }

        return $out;
    }

    /** @return list<array<string, string>> */
    private static function consoleErrors(mixed $errors): array
    {
        if (! is_array($errors)) {
            return [];
        }
        $out = [];
        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $message = $error['message'] ?? null;
            if (! is_string($message) || trim($message) === '' || ! mb_check_encoding($message, 'UTF-8')) {
                continue;
            }
            $entry = [];
            $time = self::oneLine($error['time'] ?? null);
            if ($time !== null && $time !== '') {
                $entry['time'] = self::truncate($time, 40);
            }
            $entry['message'] = self::truncate(self::multiLine($message), self::MAX_CONSOLE_MESSAGE);
            $stack = $error['stack'] ?? null;
            if (is_string($stack) && trim($stack) !== '' && mb_check_encoding($stack, 'UTF-8')) {
                $stack = ltrim(rtrim(str_replace(["\r\n", "\r"], "\n", $stack)), "\n");
                $entry['stack'] = self::truncate($stack, self::MAX_CONSOLE_STACK);
            }
            $out[] = $entry;
        }

        return array_slice($out, -self::MAX_CONSOLE_ERRORS);
    }

    private static function isDimension(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && $value >= 0 && $value <= 100000;
    }

    /** 轉成單行字串：非字串回 null；空白（含換行）壓成一個半形空白。 */
    private static function oneLine(mixed $value): ?string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
            return null;
        }

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    private static function multiLine(string $value): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $value));
    }

    private static function truncate(string $value, int $max): string
    {
        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
    }
}
