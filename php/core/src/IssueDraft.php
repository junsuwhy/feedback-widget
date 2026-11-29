<?php

declare(strict_types=1);

namespace FeedbackWidget\Core;

final class IssueDraft
{
    /** @param list<string> $labels */
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly array $labels,
    ) {
    }
}
