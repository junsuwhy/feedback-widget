<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Submission;

use FeedbackWidget\Core\GitHub\IssueRef;
use FeedbackWidget\Core\Reporter;

/**
 * 一筆送出紀錄目前的狀態（SPEC §10），由宿主的儲存層轉成這個物件再交給 SubmissionProcessor。
 */
final class SubmissionRecord
{
    /** @param array<string, mixed> $payload 正規化後的 payload */
    public function __construct(
        public readonly string $id,
        public readonly array $payload,
        public readonly Reporter $reporter,
        public readonly ?string $imageUrl = null,
        public readonly ?IssueRef $issue = null,
    ) {
    }
}
