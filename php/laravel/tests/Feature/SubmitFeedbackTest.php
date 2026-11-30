<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Tests\Feature;

use FeedbackWidget\Core\Submission\SubmissionProcessor;
use FeedbackWidget\Laravel\Facades\FeedbackWidget;
use FeedbackWidget\Laravel\Models\Submission;
use FeedbackWidget\Laravel\Support\EloquentSubmissionStore;
use FeedbackWidget\Laravel\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class SubmitFeedbackTest extends TestCase
{
    public function testGuestAndNonAdminAreForbidden(): void
    {
        $this->submit()->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
        $this->actingAs($this->member());
        $this->submit()->assertStatus(403)->assertJsonPath('error.code', 'forbidden');

        self::assertSame(0, Submission::query()->count());
        self::assertSame([], $this->github->requests);
    }

    public function testSuccessfulSubmissionCreatesIssue(): void
    {
        $this->github->repo(777)->attachment('abc')->issue(321);
        $this->actingAs($this->admin());

        $response = $this->submit($this->payload(['reporter' => ['id' => '1', 'name' => '偽造的人']]))
            ->assertStatus(201)
            ->assertJsonPath('issue.number', 321)
            ->assertJsonPath('issue.url', 'https://github.com/owner/repo/issues/321');

        $id = $response->json('id');
        self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $id);

        $row = Submission::query()->findOrFail($id);
        self::assertSame('created', $row->status);
        self::assertSame('example-studio', $row->site);
        self::assertSame('42', $row->reporter_id);
        self::assertSame('王小明', $row->reporter_name);
        self::assertSame('ming@example.test', $row->reporter_email);
        self::assertSame('報名表的日期欄位跑版', $row->title);
        self::assertSame('bug', $row->type);
        self::assertSame('https://www.example-studio.tw/admin/orders?id=12', $row->page_url);
        self::assertSame('https://github.com/user-attachments/assets/abc', $row->image_url);
        self::assertSame(321, $row->issue_number);
        self::assertSame(1, $row->attempts);
        self::assertNull($row->image_backup_path);
        self::assertArrayNotHasKey('reporter', $row->payload_json);
        self::assertSame([], Storage::disk('local')->allFiles());

        [$repo, $upload, $issue] = $this->github->requests;
        self::assertSame('https://api.github.com/repos/owner/repo', (string) $repo->getUri());
        self::assertSame(
            "https://uploads.github.com/user-attachments/assets?name={$id}.png&content_type=image%2Fpng&repository_id=777",
            (string) $upload->getUri(),
        );
        self::assertSame('token ghp_test_secret', $upload->getHeaderLine('Authorization'));
        self::assertSame($this->png(), (string) $upload->getBody());

        self::assertSame('https://api.github.com/repos/owner/repo/issues', (string) $issue->getUri());
        $sent = json_decode((string) $issue->getBody(), true);
        self::assertSame('[錯誤] 報名表的日期欄位跑版', $sent['title']);
        self::assertSame(['feedback', 'bug'], $sent['labels']);
        self::assertStringContainsString('![screenshot](https://github.com/user-attachments/assets/abc)', $sent['body']);
        self::assertStringContainsString('**回報人**：王小明（id: 42）', $sent['body']);
        self::assertStringNotContainsString('偽造的人', $sent['body']);
        self::assertStringNotContainsString('ming@example.test', $sent['body']);
        self::assertStringContainsString('<!-- feedback-widget: {"id":"' . $id . '","site":"example-studio"} -->', $sent['body']);
    }

    public function testPayloadMayBeSentAsFilePart(): void
    {
        $this->github->repo()->attachment()->issue();
        $this->actingAs($this->admin());

        $this->post('/_feedback/v1/feedback', [
            'payload' => UploadedFile::fake()->createWithContent('blob', json_encode($this->payload())),
            'image' => UploadedFile::fake()->createWithContent('shot.png', $this->png()),
        ], ['Accept' => 'application/json'])->assertStatus(201);
    }

    public function testRepositoryIdIsCachedAcrossSubmissions(): void
    {
        $this->github->repo()->attachment('a')->issue(1)->attachment('b')->issue(2);
        $this->actingAs($this->admin());

        $this->submit()->assertStatus(201);
        $this->submit()->assertStatus(201)->assertJsonPath('issue.number', 2);

        self::assertCount(5, $this->github->requests);
    }

    public function testReporterUsing(): void
    {
        FeedbackWidget::reporterUsing(static fn ($user) => ['id' => 'staff-' . $user->getAuthIdentifier(), 'name' => '客服 A']);
        $this->github->repo()->attachment()->issue();
        $this->actingAs($this->admin());

        $id = $this->submit()->assertStatus(201)->json('id');

        self::assertSame('staff-42', Submission::query()->find($id)->reporter_id);
        self::assertStringContainsString('**回報人**：客服 A（id: staff-42）', json_decode((string) $this->github->requests[2]->getBody(), true)['body']);
    }

    public function testShowReporterEmail(): void
    {
        config(['feedback-widget.show_reporter_email' => true]);
        $this->github->repo()->attachment()->issue();
        $this->actingAs($this->admin());

        $this->submit()->assertStatus(201);

        self::assertStringContainsString('email: `ming@example.test`', json_decode((string) $this->github->requests[2]->getBody(), true)['body']);
    }

    public function testValidationErrors(): void
    {
        $this->actingAs($this->admin());
        config(['feedback-widget.rate_limit_per_minute' => 0]);

        $this->post('/_feedback/v1/feedback', ['payload' => '{not json', 'image' => UploadedFile::fake()->createWithContent('a.png', $this->png())])
            ->assertStatus(400)->assertJsonPath('error.code', 'invalid_payload');
        $this->post('/_feedback/v1/feedback', ['image' => UploadedFile::fake()->createWithContent('a.png', $this->png())])
            ->assertStatus(400)->assertJsonPath('error.code', 'invalid_payload');
        $this->post('/_feedback/v1/feedback', ['payload' => json_encode($this->payload())])
            ->assertStatus(400)->assertJsonPath('error.code', 'invalid_payload');
        $this->submit($this->payload(['title' => '']))->assertStatus(400)->assertJsonPath('error.code', 'invalid_payload');
        $this->submit($this->payload(['type' => 'nope']))->assertStatus(400)->assertJsonPath('error.code', 'invalid_payload');
        $this->submit($this->payload(['consent' => false]))->assertStatus(422)->assertJsonPath('error.code', 'consent_required');
        $this->submit(null, 'GIF89a' . str_repeat("\0", 32), 'shot.png')
            ->assertStatus(422)->assertJsonPath('error.code', 'unsupported_image');
        $this->submit(null, '<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'shot.png')
            ->assertStatus(422)->assertJsonPath('error.code', 'unsupported_image');

        self::assertSame(0, Submission::query()->count());
        self::assertSame([], Storage::disk('local')->allFiles());
        self::assertSame([], $this->github->requests);
    }

    public function testImageTooLarge(): void
    {
        config(['feedback-widget.max_image_bytes' => 20]);
        $this->actingAs($this->admin());

        $this->submit()->assertStatus(413)->assertJsonPath('error.code', 'image_too_large');
    }

    public function testImageRejectedByPhpUploadLimit(): void
    {
        $this->actingAs($this->admin());
        $tmp = tempnam(sys_get_temp_dir(), 'fw');

        $this->post('/_feedback/v1/feedback', [
            'payload' => json_encode($this->payload()),
            'image' => new UploadedFile($tmp, 'shot.png', 'image/png', UPLOAD_ERR_INI_SIZE, true),
        ])->assertStatus(413)->assertJsonPath('error.code', 'image_too_large');
    }

    public function testUploadSourceForbiddenWhenDisabled(): void
    {
        config(['feedback-widget.allow_upload' => false]);
        $this->actingAs($this->admin());

        $this->submit($this->payload(['source' => 'upload']))->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    }

    public function testRateLimit(): void
    {
        config(['feedback-widget.rate_limit_per_minute' => 2]);
        $this->github->repo()->attachment('a')->issue(1)->attachment('b')->issue(2);
        $this->actingAs($this->admin());

        $this->submit()->assertStatus(201);
        $this->submit()->assertStatus(201);
        $response = $this->submit()->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');

        self::assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
        self::assertLessThanOrEqual(60, (int) $response->headers->get('Retry-After'));
        self::assertSame(2, Submission::query()->count());

        // 限流是以回報人為單位。
        $this->github->attachment('c')->issue(3);
        $this->actingAs($this->admin(['id' => 43]));
        $this->submit()->assertStatus(201);
    }

    public function testUploadFailureKeepsBackupAndMarksFailed(): void
    {
        $this->github->repo()->push(404, ['message' => 'Not Found']);
        $this->actingAs($this->admin());

        $this->submit()->assertStatus(502)->assertJsonPath('error.code', 'upload_failed');

        $row = Submission::query()->sole();
        self::assertSame('failed', $row->status);
        self::assertSame(1, $row->attempts);
        self::assertNull($row->image_url);
        self::assertStringContainsString('404', $row->last_error);
        self::assertSame("feedback-widget/pending/{$row->id}.png", $row->image_backup_path);
        self::assertSame($this->png(), Storage::disk('local')->get($row->image_backup_path));
        self::assertCount(2, $this->github->requests);
    }

    public function testIssueFailureKeepsImageUrlAndRetryOnlyCreatesIssue(): void
    {
        $this->github->repo()->attachment('abc')->push(500, ['message' => 'boom']);
        $this->actingAs($this->admin());

        $response = $this->submit()->assertStatus(502)->assertJsonPath('error.code', 'github_failed');
        self::assertStringNotContainsString('ghp_test_secret', $response->getContent());

        $row = Submission::query()->sole();
        self::assertSame('failed', $row->status);
        self::assertSame('https://github.com/user-attachments/assets/abc', $row->image_url);
        Storage::disk('local')->assertExists($row->image_backup_path);

        // 之後的重試（M3 的背景工作）會走同一個 process()：只開單、不重傳圖片。
        $this->github->issue(9);
        $issue = app(SubmissionProcessor::class)->process(app(EloquentSubmissionStore::class)->toRecord($row));

        self::assertSame(9, $issue->number);
        self::assertCount(4, $this->github->requests);
        self::assertSame('https://api.github.com/repos/owner/repo/issues', (string) $this->github->requests[3]->getUri());

        $row->refresh();
        self::assertSame('created', $row->status);
        self::assertSame(2, $row->attempts);
        self::assertNull($row->last_error);
        self::assertNull($row->image_backup_path);
        self::assertSame([], Storage::disk('local')->allFiles());

        // 已經 created 的紀錄再跑一次不會重複開單。
        app(SubmissionProcessor::class)->process(app(EloquentSubmissionStore::class)->toRecord($row));
        self::assertCount(4, $this->github->requests);
    }

    public function testMissingGitHubConfigFailsBeforeSavingAnything(): void
    {
        config(['feedback-widget.github.token' => null]);
        $this->actingAs($this->admin());

        $this->submit()->assertStatus(502)->assertJsonPath('error.code', 'github_failed');
        self::assertSame(0, Submission::query()->count());
    }

    public function testLocalDestinationStoresWithoutCallingGitHub(): void
    {
        // 只存在本站時不需要 repo 與 token。
        config(['feedback-widget.destination' => 'local', 'feedback-widget.repo' => null, 'feedback-widget.github.token' => null]);
        $this->actingAs($this->admin());

        $response = $this->submit()->assertStatus(201)->assertJsonPath('issue', null);

        $id = $response->json('id');
        $row = Submission::query()->findOrFail($id);
        self::assertSame('stored', $row->status);
        self::assertSame('報名表的日期欄位跑版', $row->title);
        self::assertSame('王小明', $row->reporter_name);
        self::assertNull($row->issue_number);
        self::assertNull($row->image_url);
        self::assertSame(0, $row->attempts);
        self::assertSame("feedback-widget/images/{$id}.png", $row->image_backup_path);
        self::assertSame(["feedback-widget/images/{$id}.png"], Storage::disk('local')->allFiles());
        self::assertSame([], $this->github->requests);

        // 宿主的檢視頁透過 model 讀圖。
        self::assertTrue($row->hasImage());
        self::assertSame($this->png(), $row->imageContents());
        self::assertSame('image/png', $row->imageMimeType());
    }

    public function testLocalDestinationStillValidatesAndAuthorizes(): void
    {
        config(['feedback-widget.destination' => 'local']);

        $this->actingAs($this->member());
        $this->submit()->assertStatus(403);

        $this->actingAs($this->admin());
        $this->submit($this->payload(['consent' => false]))->assertStatus(422);
        $this->submit(null, 'not an image')->assertStatus(422)->assertJsonPath('error.code', 'unsupported_image');
        self::assertSame(0, Submission::query()->count());
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function testImageHelpersReturnNullOnceTheIssueIsCreated(): void
    {
        $this->github->repo()->attachment()->issue();
        $this->actingAs($this->admin());

        $row = Submission::query()->findOrFail($this->submit()->assertStatus(201)->json('id'));

        self::assertFalse($row->hasImage());
        self::assertNull($row->imageContents());
        self::assertNull($row->imageMimeType());
    }

    public function testGitHubBaseUrlsComeFromConfig(): void
    {
        config([
            'feedback-widget.github.api_base' => 'http://127.0.0.1:9999/api',
            'feedback-widget.github.uploads_base' => 'http://127.0.0.1:9999/uploads',
        ]);
        $this->github->repo()->attachment()->issue();
        $this->actingAs($this->admin());

        $this->submit()->assertStatus(201);

        self::assertSame('http://127.0.0.1:9999/api/repos/owner/repo', (string) $this->github->requests[0]->getUri());
        self::assertStringStartsWith('http://127.0.0.1:9999/uploads/user-attachments/assets?', (string) $this->github->requests[1]->getUri());
        self::assertSame('http://127.0.0.1:9999/api/repos/owner/repo/issues', (string) $this->github->requests[2]->getUri());
    }
}
