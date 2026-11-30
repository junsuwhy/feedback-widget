<?php

declare(strict_types=1);

namespace FeedbackWidget\Core;

/**
 * 單一站台的設定（SPEC §12 的 `[sites.x]`）。
 */
final class SiteConfig
{
    /** 回報送去哪裡：開成 GitHub issue，或只存在宿主自己的資料庫。 */
    public const DESTINATION_GITHUB = 'github';
    public const DESTINATION_LOCAL = 'local';

    /** 圖片來源：按下去直接擷圖，或先讓使用者選「擷取畫面／上傳圖片」。 */
    public const IMAGE_SOURCE_CAPTURE = 'capture';
    public const IMAGE_SOURCE_ASK = 'ask';

    /**
     * @param list<array{id: string, label: array<string, string>, github_label: ?string}> $types
     * @param list<string> $labels
     * @param list<string> $maskSelectors   已含預設清單的完整清單
     * @param list<string> $ignoreSelectors 已含預設清單的完整清單
     */
    public function __construct(
        public readonly string $site,
        public readonly string $repo,
        public readonly array $types,
        public readonly array $labels = ['feedback'],
        public readonly bool $titlePrefix = true,
        public readonly bool $showReporterEmail = false,
        public readonly bool $allowUpload = true,
        public readonly int $maxImageBytes = 5242880,
        public readonly array $maskSelectors = Selectors::DEFAULT_MASK,
        public readonly array $ignoreSelectors = Selectors::DEFAULT_IGNORE,
        public readonly string $issueLocale = 'zh-TW',
        public readonly string $destination = self::DESTINATION_GITHUB,
        public readonly string $imageSource = self::IMAGE_SOURCE_CAPTURE,
    ) {
        if (! in_array($destination, [self::DESTINATION_GITHUB, self::DESTINATION_LOCAL], true)) {
            throw new \InvalidArgumentException('destination 只能是 github 或 local');
        }
        if (! in_array($imageSource, [self::IMAGE_SOURCE_CAPTURE, self::IMAGE_SOURCE_ASK], true)) {
            throw new \InvalidArgumentException('image_source 只能是 capture 或 ask');
        }
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $site) !== 1) {
            throw new \InvalidArgumentException('site 代號只能包含英數、底線與連字號');
        }
        if ($repo !== '' && preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo) !== 1) {
            throw new \InvalidArgumentException('repo 必須是 owner/repo 格式');
        }
    }

    /**
     * 接受 snake_case（PHP／TOML 設定）與 camelCase（conformance 測試資料）兩種鍵名。
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $get = static function (string $snake, mixed $default = null) use ($data): mixed {
            $camel = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $snake))));

            return $data[$snake] ?? $data[$camel] ?? $default;
        };

        $types = [];
        foreach ((array) $get('types', []) as $type) {
            if (! is_array($type) || ! isset($type['id'])) {
                continue;
            }
            $label = $type['label'] ?? [];
            if (is_string($label)) {
                $label = ['zh-TW' => $label, 'en' => $label];
            }
            $githubLabel = $type['github_label'] ?? $type['githubLabel'] ?? null;
            $types[] = [
                'id' => (string) $type['id'],
                'label' => array_map('strval', (array) $label),
                'github_label' => is_string($githubLabel) && $githubLabel !== '' ? $githubLabel : null,
            ];
        }

        $useDefaults = (bool) $get('use_default_selectors', true);

        return new self(
            site: (string) $get('site', 'default'),
            repo: (string) $get('repo', ''),
            types: $types,
            labels: array_values(array_map('strval', (array) $get('labels', ['feedback']))),
            titlePrefix: (bool) $get('title_prefix', true),
            showReporterEmail: (bool) $get('show_reporter_email', false),
            allowUpload: (bool) $get('allow_upload', true),
            maxImageBytes: (int) $get('max_image_bytes', 5242880),
            maskSelectors: Selectors::merge(Selectors::DEFAULT_MASK, (array) $get('mask_selectors', []), $useDefaults),
            ignoreSelectors: Selectors::merge(Selectors::DEFAULT_IGNORE, (array) $get('ignore_selectors', []), $useDefaults),
            issueLocale: (string) $get('issue_locale', 'zh-TW'),
            destination: (string) ($get('destination') ?? self::DESTINATION_GITHUB),
            imageSource: (string) ($get('image_source') ?? self::IMAGE_SOURCE_CAPTURE),
        );
    }

    /** 只存在宿主自己的資料庫，不上傳附件、不開 issue。 */
    public function storesLocally(): bool
    {
        return $this->destination === self::DESTINATION_LOCAL;
    }

    /** @return array{id: string, label: array<string, string>, github_label: ?string}|null */
    public function findType(string $id): ?array
    {
        foreach ($this->types as $type) {
            if ($type['id'] === $id) {
                return $type;
            }
        }

        return null;
    }

    /** issue 標題前綴用的類型名稱：issueLocale → 第一個有值的語系 → 類型 id。 */
    public function typeLabel(string $id): string
    {
        $type = $this->findType($id);
        if ($type === null) {
            return $id;
        }
        $label = $type['label'][$this->issueLocale] ?? null;
        if (is_string($label) && $label !== '') {
            return $label;
        }
        foreach ($type['label'] as $candidate) {
            if ($candidate !== '') {
                return $candidate;
            }
        }

        return $id;
    }

    /**
     * `GET /v1/config` 的回應（SPEC §5.2）。不含任何機密。
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'site' => $this->site,
            'types' => array_map(
                static fn (array $t) => ['id' => $t['id'], 'label' => (object) $t['label']],
                $this->types,
            ),
            'allowUpload' => $this->allowUpload,
            'imageSource' => $this->imageSource,
            'maxImageBytes' => $this->maxImageBytes,
            'maskSelectors' => $this->maskSelectors,
            'ignoreSelectors' => $this->ignoreSelectors,
        ];
    }
}
