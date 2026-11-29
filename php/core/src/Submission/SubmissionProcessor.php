<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Submission;

use FeedbackWidget\Core\FeedbackException;
use FeedbackWidget\Core\GitHub\GitHubClient;
use FeedbackWidget\Core\GitHub\GitHubException;
use FeedbackWidget\Core\GitHub\IssueRef;
use FeedbackWidget\Core\ImageInspector;
use FeedbackWidget\Core\IssueFormatter;
use FeedbackWidget\Core\SiteConfig;

/**
 * 依紀錄目前的狀態把一筆送出「續做」到開單完成（SPEC §10）：
 *
 *   已有 issue      → 直接回傳，不重複開單
 *   沒有 image_url  → 讀備份檔 → 上傳成附件 → 記下 image_url
 *   有 image_url    → 開 issue → 記為 created（儲存層同時刪備份檔）
 *
 * 第一次送出與之後的背景重試都呼叫同一個 process()。
 */
final class SubmissionProcessor
{
    private readonly RepositoryIdCache $repositoryIds;

    public function __construct(
        private readonly GitHubClient $github,
        private readonly SiteConfig $config,
        private readonly SubmissionStore $store,
        ?RepositoryIdCache $repositoryIds = null,
    ) {
        $this->repositoryIds = $repositoryIds ?? new ArrayRepositoryIdCache();
    }

    /** @throws FeedbackException 上傳失敗（upload_failed）或開單失敗（github_failed），皆為 502 */
    public function process(SubmissionRecord $record): IssueRef
    {
        if ($record->issue !== null) {
            return $record->issue;
        }

        $imageUrl = $record->imageUrl;
        if ($imageUrl === null || $imageUrl === '') {
            try {
                $imageUrl = $this->upload($record);
            } catch (GitHubException | \UnexpectedValueException $e) {
                $this->store->markFailed($record->id, $e->getMessage());

                throw FeedbackException::uploadFailed('圖片上傳到 GitHub 失敗：' . $e->getMessage(), $e);
            }
            $this->store->markImageUploaded($record->id, $imageUrl);
        }

        try {
            $draft = IssueFormatter::format($record->payload, $this->config, $record->reporter, $imageUrl, $record->id);
            $issue = $this->github->createIssue($this->config->repo, $draft->title, $draft->body, $draft->labels);
        } catch (GitHubException | \InvalidArgumentException $e) {
            $this->store->markFailed($record->id, $e->getMessage());

            throw FeedbackException::githubFailed('GitHub 開單失敗：' . $e->getMessage(), $e);
        }

        $this->store->markCreated($record->id, $issue);

        return $issue;
    }

    private function upload(SubmissionRecord $record): string
    {
        $bytes = $this->store->readBackup($record->id);
        if ($bytes === null || $bytes === '') {
            throw new \UnexpectedValueException('找不到圖片備份檔');
        }
        [$mime, $ext] = ImageInspector::sniff($bytes) ?? throw new \UnexpectedValueException('圖片備份檔格式無法辨識');

        $repo = $this->config->repo;
        $repositoryId = $this->repositoryIds->get($repo);
        if ($repositoryId === null) {
            $repositoryId = $this->github->getRepository($repo)['id'];
            $this->repositoryIds->put($repo, $repositoryId);
        }

        return $this->github->uploadAttachment($repositoryId, $record->id . '.' . $ext, $mime, $bytes);
    }
}
