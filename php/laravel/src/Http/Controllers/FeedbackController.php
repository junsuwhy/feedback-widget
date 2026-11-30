<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Http\Controllers;

use FeedbackWidget\Core\FeedbackException;
use FeedbackWidget\Core\ImageInspector;
use FeedbackWidget\Core\PayloadValidator;
use FeedbackWidget\Core\Submission\SubmissionProcessor;
use FeedbackWidget\Core\Ulid;
use FeedbackWidget\Laravel\FeedbackWidgetManager;
use FeedbackWidget\Laravel\Models\Submission;
use FeedbackWidget\Laravel\Support\EloquentSubmissionStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/**
 * `POST {prefix}/v1/feedback`（SPEC §5.3、§10）：
 * 收件 → 備份圖片並寫 pending → 上傳附件 → 開 issue → created。
 * destination = local 時只到「存圖片並寫入紀錄」為止（狀態 stored），回應的 issue 為 null。
 */
final class FeedbackController
{
    public function __invoke(Request $request, FeedbackWidgetManager $manager, EloquentSubmissionStore $store): JsonResponse
    {
        try {
            return $this->handle($request, $manager, $store);
        } catch (FeedbackException $e) {
            return $manager->errorResponse($e);
        } catch (\Throwable $e) {
            report($e);

            return new JsonResponse(
                ['error' => ['code' => 'internal_error', 'message' => '伺服器發生錯誤，請稍後再試']],
                500,
                [],
                JSON_UNESCAPED_UNICODE,
            );
        }
    }

    private function handle(Request $request, FeedbackWidgetManager $manager, EloquentSubmissionStore $store): JsonResponse
    {
        $config = $manager->siteConfig();
        $reporter = $manager->reporter($request->user());

        $limit = (int) config('feedback-widget.rate_limit_per_minute', 5);
        $limitKey = 'feedback-widget:submit:' . sha1($reporter->id);
        if ($limit > 0 && RateLimiter::tooManyAttempts($limitKey, $limit)) {
            throw FeedbackException::rateLimited(max(1, RateLimiter::availableIn($limitKey)));
        }

        $payload = PayloadValidator::validate($this->decodePayload($request), $config);
        $bytes = $this->readImage($request, $config->maxImageBytes);
        $image = ImageInspector::inspect($bytes, $config->maxImageBytes);

        $local = $config->storesLocally();
        if (! $local && ($config->repo === '' || (string) config('feedback-widget.github.token') === '')) {
            throw FeedbackException::githubFailed('尚未設定 GitHub repo 或 token');
        }

        if ($limit > 0) {
            RateLimiter::hit($limitKey, 60);
        }

        $id = Ulid::generate();
        $dir = $local
            ? (string) config('feedback-widget.image_dir', 'feedback-widget/images')
            : (string) config('feedback-widget.backup_dir', 'feedback-widget/pending');
        $path = trim($dir, '/') . '/' . $id . '.' . $image->extension;
        Storage::disk(config('feedback-widget.backup_disk', 'local'))->put($path, $bytes);

        $submission = Submission::query()->create([
            'id' => $id,
            'site' => $config->site,
            'reporter_id' => $reporter->id,
            'reporter_name' => $reporter->name,
            'reporter_email' => $reporter->email,
            'title' => $payload['title'],
            'type' => $payload['type'],
            'page_url' => $payload['page']['url'],
            'payload_json' => $payload,
            'image_backup_path' => $path,
            'status' => $local ? Submission::STATUS_STORED : Submission::STATUS_PENDING,
        ]);

        if ($local) {
            return new JsonResponse(['id' => $id, 'issue' => null], 201);
        }

        $issue = app(SubmissionProcessor::class)->process($store->toRecord($submission));

        return new JsonResponse(
            ['id' => $id, 'issue' => ['number' => $issue->number, 'url' => $issue->url]],
            201,
            [],
            JSON_UNESCAPED_SLASHES,
        );
    }

    /** payload 可能是一般字串欄位，也可能是帶檔名的 application/json part。 */
    private function decodePayload(Request $request): mixed
    {
        $file = $request->file('payload');
        if ($file instanceof UploadedFile) {
            $raw = $file->isValid() ? $file->get() : null;
        } else {
            $raw = $request->input('payload');
        }
        if (! is_string($raw) || $raw === '') {
            throw FeedbackException::invalidPayload('缺少 payload');
        }

        $data = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw FeedbackException::invalidPayload('payload 不是合法的 JSON');
        }

        return $data;
    }

    private function readImage(Request $request, int $maxBytes): string
    {
        $file = $request->file('image');
        if (! $file instanceof UploadedFile) {
            throw FeedbackException::invalidPayload('缺少圖片');
        }
        if (! $file->isValid()) {
            // 超過 php.ini 的 upload_max_filesize 時，檔案根本不會進來。
            if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                throw FeedbackException::imageTooLarge($maxBytes);
            }

            throw FeedbackException::invalidPayload('圖片上傳失敗：' . $file->getErrorMessage());
        }
        if ($file->getSize() > $maxBytes) {
            throw FeedbackException::imageTooLarge($maxBytes);
        }

        return (string) $file->get();
    }
}
