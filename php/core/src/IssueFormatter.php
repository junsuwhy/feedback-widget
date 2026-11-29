<?php

declare(strict_types=1);

namespace FeedbackWidget\Core;

/**
 * 組出 GitHub issue 的標題、本文與 label（SPEC §8）。
 *
 * 輸出以 `spec/conformance/issue-format/*.json` 為唯一標準，規則寫在
 * `spec/conformance/README.md`；改這個檔之前先改測試資料。
 */
final class IssueFormatter
{
    private const ZWSP = "\u{200B}";

    /**
     * @param array<string, mixed> $payload 已經過 PayloadValidator 正規化的 payload
     */
    public static function format(array $payload, SiteConfig $config, Reporter $reporter, string $imageUrl, string $id): IssueDraft
    {
        if (! self::isAttachmentUrl($imageUrl)) {
            throw new \InvalidArgumentException('圖片網址必須是 https:// 網址');
        }

        return new IssueDraft(
            self::title($payload, $config),
            self::body($payload, $config, $reporter, $imageUrl, $id),
            self::labels($payload, $config),
        );
    }

    public static function isAttachmentUrl(string $url): bool
    {
        return preg_match('#^https://[^\s()<>"\\\\]+$#', $url) === 1;
    }

    /** @param array<string, mixed> $payload */
    private static function title(array $payload, SiteConfig $config): string
    {
        $title = self::mentions(self::oneLine((string) ($payload['title'] ?? '')));
        if (! $config->titlePrefix) {
            return $title;
        }

        return sprintf('[%s] %s', $config->typeLabel((string) ($payload['type'] ?? '')), $title);
    }

    /**
     * @param array<string, mixed> $payload
     * @return list<string>
     */
    private static function labels(array $payload, SiteConfig $config): array
    {
        $labels = $config->labels;
        $type = $config->findType((string) ($payload['type'] ?? ''));
        if ($type !== null && $type['github_label'] !== null) {
            $labels[] = $type['github_label'];
        }

        return array_values(array_unique($labels));
    }

    /** @param array<string, mixed> $payload */
    private static function body(array $payload, SiteConfig $config, Reporter $reporter, string $imageUrl, string $id): string
    {
        $blocks = [];

        $description = trim(str_replace(["\r\n", "\r"], "\n", (string) ($payload['description'] ?? '')));
        if ($description !== '') {
            $blocks[] = self::mentions($description);
        }

        $blocks[] = sprintf('![screenshot](%s)', $imageUrl);
        $blocks[] = self::reporterLine($reporter, $config) . "\n" . self::pageLine((array) ($payload['page'] ?? []));
        $blocks[] = self::envBlock($payload);

        $console = self::consoleBlock((array) ($payload['consoleErrors'] ?? []));
        if ($console !== null) {
            $blocks[] = $console;
        }

        $blocks[] = sprintf(
            '<!-- feedback-widget: %s -->',
            json_encode(['id' => $id, 'site' => $config->site], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );

        return implode("\n\n", $blocks);
    }

    private static function reporterLine(Reporter $reporter, SiteConfig $config): string
    {
        $id = self::inline($reporter->id);
        $name = self::inline($reporter->name);
        if ($name === '') {
            $name = $id;
        }
        $detail = 'id: ' . $id;
        if ($config->showReporterEmail && $reporter->email !== null && $reporter->email !== '') {
            $detail .= '，email: `' . self::codeSpan($reporter->email) . '`';
        }

        return sprintf('**回報人**：%s（%s）', $name, $detail);
    }

    /** @param array<string, mixed> $page */
    private static function pageLine(array $page): string
    {
        $url = (string) ($page['url'] ?? '');
        $href = strtr($url, [
            ' ' => '%20', '(' => '%28', ')' => '%29', '<' => '%3C', '>' => '%3E', '"' => '%22', '\\' => '%5C',
        ]);
        $title = self::oneLine((string) ($page['title'] ?? ''));
        $text = strtr(self::inline($title !== '' ? $title : $url), ['\\' => '\\\\', '[' => '\\[', ']' => '\\]']);

        return sprintf('**頁面**：[%s](%s)', $text, $href);
    }

    /** @param array<string, mixed> $payload */
    private static function envBlock(array $payload): string
    {
        $env = (array) ($payload['env'] ?? []);
        $rows = [];

        foreach (['browser' => '瀏覽器', 'os' => '作業系統'] as $key => $label) {
            $name = self::oneLine((string) ($env[$key]['name'] ?? ''));
            if ($name !== '') {
                $rows[] = [$label, self::cell(trim($name . ' ' . self::oneLine((string) ($env[$key]['version'] ?? ''))))];
            }
        }

        if (isset($env['viewport']['width'], $env['viewport']['height'])) {
            $value = sprintf('%d×%d', $env['viewport']['width'], $env['viewport']['height']);
            if (isset($env['devicePixelRatio']) && is_numeric($env['devicePixelRatio'])) {
                $value .= ' @' . self::number((float) $env['devicePixelRatio']) . 'x';
            }
            $rows[] = ['Viewport', $value];
        }

        if (isset($env['screen']['width'], $env['screen']['height'])) {
            $rows[] = ['螢幕', sprintf('%d×%d', $env['screen']['width'], $env['screen']['height'])];
        }

        $language = self::oneLine((string) ($env['language'] ?? ''));
        $timezone = self::oneLine((string) ($env['timezone'] ?? ''));
        if ($language !== '' || $timezone !== '') {
            $rows[] = ['語言／時區', self::cell(($language !== '' ? $language : '-') . '／' . ($timezone !== '' ? $timezone : '-'))];
        }

        $time = self::clientTime((string) ($env['clientTime'] ?? ''));
        if ($time !== null) {
            $rows[] = ['回報時間', $time];
        }

        $release = self::oneLine((string) ($payload['release'] ?? ''));
        if ($release !== '') {
            $rows[] = ['版本', self::cell($release)];
        }

        $ua = self::oneLine((string) ($env['userAgent'] ?? ''));
        if ($ua !== '') {
            $rows[] = ['User-Agent', '`' . str_replace('|', '\\|', self::codeSpan($ua)) . '`'];
        }

        $source = ($payload['source'] ?? 'capture') === 'upload' ? '上傳圖片' : '擷圖';
        $version = self::oneLine((string) ($payload['widgetVersion'] ?? ''));
        if ($version !== '') {
            $source .= '（widget ' . $version . '）';
        }
        $rows[] = ['來源', self::cell($source)];

        $lines = ['<details>', '<summary>環境資料</summary>', '', '| 項目 | 值 |', '| --- | --- |'];
        foreach ($rows as [$label, $value]) {
            $lines[] = sprintf('| %s | %s |', $label, $value);
        }
        $lines[] = '';
        $lines[] = '</details>';

        return implode("\n", $lines);
    }

    /** @param array<mixed> $errors */
    private static function consoleBlock(array $errors): ?string
    {
        $entries = [];
        foreach ($errors as $error) {
            if (! is_array($error)) {
                continue;
            }
            $message = trim(str_replace(["\r\n", "\r"], "\n", (string) ($error['message'] ?? '')));
            // stack 只去掉頭尾的空行與尾端空白，保留第一行的縮排。
            $stack = ltrim(rtrim(str_replace(["\r\n", "\r"], "\n", (string) ($error['stack'] ?? ''))), "\n");
            if ($message === '' && $stack === '') {
                continue;
            }
            // 多數瀏覽器的 stack 第一行就是 message，避免重複。
            if ($stack === '') {
                $text = $message;
            } elseif ($message === '' || str_starts_with($stack, $message)) {
                $text = $stack;
            } else {
                $text = $message . "\n" . $stack;
            }
            $time = self::oneLine((string) ($error['time'] ?? ''));
            $entries[] = ($time !== '' ? '[' . $time . '] ' : '') . $text;
        }
        if ($entries === []) {
            return null;
        }

        $content = implode("\n\n", $entries);
        $longest = 0;
        if (preg_match_all('/`+/', $content, $matches) > 0) {
            $longest = max(array_map('strlen', $matches[0]));
        }
        $fence = str_repeat('`', max(3, $longest + 1));

        return implode("\n", [
            '<details>',
            sprintf('<summary>Console errors（%d）</summary>', count($entries)),
            '',
            $fence . 'text',
            $content,
            $fence,
            '',
            '</details>',
        ]);
    }

    /** `2026-11-23T10:15:00+08:00` → `2026-11-23 10:15 (+08:00)`；保留原本的時區位移，不換算。 */
    private static function clientTime(string $value): ?string
    {
        $pattern = '/^(\d{4}-\d{2}-\d{2})[Tt ](\d{2}:\d{2})(?::\d{2}(?:\.\d+)?)?(Z|z|[+-]\d{2}:\d{2})$/';
        if (preg_match($pattern, trim($value), $m) !== 1) {
            return null;
        }
        $offset = strtoupper($m[3]) === 'Z' ? '+00:00' : $m[3];

        return sprintf('%s %s (%s)', $m[1], $m[2], $offset);
    }

    /** `floor(x × 100 + 0.5) / 100`，再去掉尾端的 0：2 → `2`、1.5 → `1.5`、1.3333 → `1.33`。 */
    private static function number(float $value): string
    {
        $text = number_format(floor($value * 100 + 0.5) / 100, 2, '.', '');

        return rtrim(rtrim($text, '0'), '.');
    }

    private static function oneLine(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /** `@xxx` → `@<ZWSP>xxx`：`@` 後面緊接英數字時插入零寬空白，避免通知到不相干的人。 */
    private static function mentions(string $value): string
    {
        return (string) preg_replace('/@(?=[A-Za-z0-9])/', '@' . self::ZWSP, $value);
    }

    /** 行內文字：單行化、跳脫 mention、HTML 實體化 `<` `>`。 */
    private static function inline(string $value): string
    {
        return strtr(self::mentions(self::oneLine($value)), ['<' => '&lt;', '>' => '&gt;']);
    }

    /** 表格儲存格：行內文字規則，再跳脫 `\` 與 `|`。 */
    private static function cell(string $value): string
    {
        return strtr(self::inline($value), ['\\' => '\\\\', '|' => '\\|']);
    }

    /** code span 的內容：單行化，反引號換成單引號。 */
    private static function codeSpan(string $value): string
    {
        return str_replace('`', "'", self::oneLine($value));
    }
}
