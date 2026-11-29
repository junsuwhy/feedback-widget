<?php

declare(strict_types=1);

namespace FeedbackWidget\Core;

/**
 * 個資遮蔽的預設 selector（SPEC §9）。
 */
final class Selectors
{
    public const DEFAULT_MASK = [
        '[data-feedback-mask]',
        '.rr-mask',
        '[data-private]',
        '[data-sentry-mask]',
        '.sentry-mask',
        '[data-clarity-mask="true"]',
        '[data-hj-suppress]',
        'input[type=password]',
    ];

    public const DEFAULT_IGNORE = [
        '[data-feedback-ignore]',
        '.rr-block',
        '[data-sentry-block]',
        '.ph-no-capture',
    ];

    /**
     * @param list<string> $defaults
     * @param list<string> $extra
     * @return list<string>
     */
    public static function merge(array $defaults, array $extra, bool $useDefaults = true): array
    {
        $all = $useDefaults ? array_merge($defaults, $extra) : $extra;

        return array_values(array_unique(array_filter(array_map('strval', $all), static fn ($s) => trim($s) !== '')));
    }
}
