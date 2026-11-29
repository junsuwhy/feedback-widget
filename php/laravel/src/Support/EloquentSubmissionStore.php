<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Support;

use FeedbackWidget\Core\GitHub\IssueRef;
use FeedbackWidget\Core\Reporter;
use FeedbackWidget\Core\Submission\SubmissionRecord;
use FeedbackWidget\Core\Submission\SubmissionStore;
use FeedbackWidget\Laravel\Models\Submission;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class EloquentSubmissionStore implements SubmissionStore
{
    public function toRecord(Submission $submission): SubmissionRecord
    {
        $issue = $submission->status === Submission::STATUS_CREATED && $submission->issue_number !== null
            ? new IssueRef($submission->issue_number, (string) $submission->issue_url)
            : null;

        return new SubmissionRecord(
            $submission->id,
            $submission->payload_json ?? [],
            new Reporter($submission->reporter_id, $submission->reporter_name, $submission->reporter_email),
            $submission->image_url,
            $issue,
        );
    }

    public function readBackup(string $id): ?string
    {
        $path = Submission::query()->find($id)?->image_backup_path;
        if ($path === null || ! $this->disk()->exists($path)) {
            return null;
        }

        return $this->disk()->get($path);
    }

    public function markImageUploaded(string $id, string $imageUrl): void
    {
        Submission::query()->whereKey($id)->update(['image_url' => $imageUrl, 'updated_at' => now()]);
    }

    public function markCreated(string $id, IssueRef $issue): void
    {
        $submission = Submission::query()->findOrFail($id);
        $path = $submission->image_backup_path;

        $submission->forceFill([
            'status' => Submission::STATUS_CREATED,
            'issue_number' => $issue->number,
            'issue_url' => $issue->url,
            'attempts' => $submission->attempts + 1,
            'last_error' => null,
            'image_backup_path' => null,
        ])->save();

        if ($path !== null) {
            $this->disk()->delete($path);
        }
    }

    public function markFailed(string $id, string $error): void
    {
        $submission = Submission::query()->findOrFail($id);
        $submission->forceFill([
            'status' => Submission::STATUS_FAILED,
            'attempts' => $submission->attempts + 1,
            'last_error' => Str::limit($error, 1000),
        ])->save();
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('feedback-widget.backup_disk', 'local'));
    }
}
