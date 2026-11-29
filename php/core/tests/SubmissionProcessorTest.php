<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Tests;

use FeedbackWidget\Core\FeedbackException;
use FeedbackWidget\Core\GitHub\GitHubClient;
use FeedbackWidget\Core\GitHub\IssueRef;
use FeedbackWidget\Core\Reporter;
use FeedbackWidget\Core\Submission\ArrayRepositoryIdCache;
use FeedbackWidget\Core\Submission\SubmissionProcessor;
use FeedbackWidget\Core\Submission\SubmissionRecord;
use FeedbackWidget\Core\Submission\SubmissionStore;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;

final class SubmissionProcessorTest extends TestCase
{
    private const ID = '01JD3K8Q9ZX5V7T2M4N6P8R0AB';

    private FakeHttpClient $http;
    private SubmissionStore $store;
    private ArrayRepositoryIdCache $cache;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
        $this->cache = new ArrayRepositoryIdCache();
        $this->store = new class () implements SubmissionStore {
            public ?string $backup = null;
            public array $log = [];

            public function readBackup(string $id): ?string
            {
                return $this->backup;
            }

            public function markImageUploaded(string $id, string $imageUrl): void
            {
                $this->log[] = ['uploaded', $imageUrl];
            }

            public function markCreated(string $id, IssueRef $issue): void
            {
                $this->log[] = ['created', $issue->number];
                $this->backup = null;
            }

            public function markFailed(string $id, string $error): void
            {
                $this->log[] = ['failed', $error];
            }
        };
        $this->store->backup = Fixtures::png();
    }

    private function processor(): SubmissionProcessor
    {
        $factory = new Psr17Factory();
        $github = new GitHubClient($this->http, $factory, $factory, 'ghp_secret');

        return new SubmissionProcessor($github, Fixtures::config(), $this->store, $this->cache);
    }

    private function record(?string $imageUrl = null, ?IssueRef $issue = null): SubmissionRecord
    {
        return new SubmissionRecord(self::ID, Fixtures::payload(), new Reporter('42', '王小明'), $imageUrl, $issue);
    }

    public function testFullFlow(): void
    {
        $this->http
            ->push(200, ['id' => 777])
            ->push(201, ['url' => 'https://github.com/user-attachments/assets/abc'])
            ->push(201, ['number' => 5, 'html_url' => 'https://github.com/owner/repo/issues/5']);

        $issue = $this->processor()->process($this->record());

        self::assertSame(5, $issue->number);
        self::assertSame([['uploaded', 'https://github.com/user-attachments/assets/abc'], ['created', 5]], $this->store->log);
        self::assertCount(3, $this->http->requests);
        self::assertStringContainsString('name=' . self::ID . '.png', (string) $this->http->requests[1]->getUri());
        self::assertStringContainsString('repository_id=777', (string) $this->http->requests[1]->getUri());

        $body = json_decode((string) $this->http->requests[2]->getBody(), true);
        self::assertSame('[錯誤] 報名表的日期欄位跑版', $body['title']);
        self::assertSame(['feedback', 'bug'], $body['labels']);
        self::assertStringContainsString('![screenshot](https://github.com/user-attachments/assets/abc)', $body['body']);
        self::assertStringContainsString('"id":"' . self::ID . '"', $body['body']);
        self::assertSame(777, $this->cache->get('owner/repo'));
    }

    public function testUsesCachedRepositoryId(): void
    {
        $this->cache->put('owner/repo', 9);
        $this->http
            ->push(201, ['url' => 'https://github.com/user-attachments/assets/abc'])
            ->push(201, ['number' => 5, 'html_url' => 'https://github.com/owner/repo/issues/5']);

        $this->processor()->process($this->record());

        self::assertCount(2, $this->http->requests);
        self::assertStringContainsString('repository_id=9', (string) $this->http->requests[0]->getUri());
    }

    public function testUploadFailureMarksFailedAndDoesNotCreateIssue(): void
    {
        $this->cache->put('owner/repo', 9);
        $this->http->push(404, ['message' => 'Not Found']);

        try {
            $this->processor()->process($this->record());
            self::fail('應該要丟出 FeedbackException');
        } catch (FeedbackException $e) {
            self::assertSame('upload_failed', $e->errorCode);
            self::assertSame(502, $e->status);
        }

        self::assertCount(1, $this->http->requests);
        self::assertSame('failed', $this->store->log[0][0]);
        self::assertNotNull($this->store->backup);
    }

    public function testIssueFailureKeepsImageUrl(): void
    {
        $this->cache->put('owner/repo', 9);
        $this->http
            ->push(201, ['url' => 'https://github.com/user-attachments/assets/abc'])
            ->push(500, ['message' => 'boom']);

        try {
            $this->processor()->process($this->record());
            self::fail('應該要丟出 FeedbackException');
        } catch (FeedbackException $e) {
            self::assertSame('github_failed', $e->errorCode);
            self::assertSame(502, $e->status);
        }

        self::assertSame('uploaded', $this->store->log[0][0]);
        self::assertSame('failed', $this->store->log[1][0]);
    }

    public function testRetryWithImageUrlOnlyCreatesIssue(): void
    {
        $this->store->backup = null;
        $this->http->push(201, ['number' => 6, 'html_url' => 'https://github.com/owner/repo/issues/6']);

        $issue = $this->processor()->process($this->record('https://github.com/user-attachments/assets/abc'));

        self::assertSame(6, $issue->number);
        self::assertCount(1, $this->http->requests);
        self::assertSame([['created', 6]], $this->store->log);
    }

    public function testAlreadyCreatedDoesNothing(): void
    {
        $existing = new IssueRef(6, 'https://github.com/owner/repo/issues/6');

        self::assertSame($existing, $this->processor()->process($this->record('https://x.example/a', $existing)));
        self::assertSame([], $this->http->requests);
        self::assertSame([], $this->store->log);
    }

    public function testMissingBackupIsUploadFailure(): void
    {
        $this->store->backup = null;

        try {
            $this->processor()->process($this->record());
            self::fail('應該要丟出 FeedbackException');
        } catch (FeedbackException $e) {
            self::assertSame('upload_failed', $e->errorCode);
        }
        self::assertSame([], $this->http->requests);
    }
}
