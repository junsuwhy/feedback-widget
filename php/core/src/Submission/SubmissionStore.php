<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Submission;

use FeedbackWidget\Core\GitHub\IssueRef;

/**
 * 送出紀錄與圖片備份檔的儲存介面，由宿主（例如 Laravel adapter）實作。
 */
interface SubmissionStore
{
    /** 讀出圖片備份檔的位元組；檔案不存在回 null。 */
    public function readBackup(string $id): ?string;

    /** 附件上傳成功：記下 image_url。之後重試只開單、不重傳。 */
    public function markImageUploaded(string $id, string $imageUrl): void;

    /** 開單成功：狀態改為 created、記下 issue，並刪除備份檔。 */
    public function markCreated(string $id, IssueRef $issue): void;

    /** 任一步失敗：狀態改為 failed、attempts + 1、記下錯誤訊息。備份檔保留。 */
    public function markFailed(string $id, string $error): void;
}
