<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\GitHub;

final class IssueRef
{
    public function __construct(
        public readonly int $number,
        public readonly string $url,
    ) {
    }
}
