<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Tests;

use FeedbackWidget\Core\GitHub\GitHubClient;
use FeedbackWidget\Core\GitHub\GitHubException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;

final class GitHubClientTest extends TestCase
{
    private FakeHttpClient $http;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
    }

    private function client(string $api = 'https://api.github.com', string $uploads = 'https://uploads.github.com'): GitHubClient
    {
        $factory = new Psr17Factory();

        return new GitHubClient($this->http, $factory, $factory, 'ghp_secret', $api, $uploads);
    }

    public function testGetRepository(): void
    {
        $this->http->push(200, ['id' => 123456, 'private' => true]);

        self::assertSame(['id' => 123456, 'private' => true], $this->client()->getRepository('owner/repo'));

        $request = $this->http->requests[0];
        self::assertSame('GET', $request->getMethod());
        self::assertSame('https://api.github.com/repos/owner/repo', (string) $request->getUri());
        self::assertSame('Bearer ghp_secret', $request->getHeaderLine('Authorization'));
    }

    public function testUploadAttachmentFollowsSpec(): void
    {
        $this->http->push(201, ['url' => 'https://github.com/user-attachments/assets/abc']);

        $url = $this->client()->uploadAttachment(123456, '01JD.png', 'image/png', 'BYTES');

        self::assertSame('https://github.com/user-attachments/assets/abc', $url);
        $request = $this->http->requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame(
            'https://uploads.github.com/user-attachments/assets?name=01JD.png&content_type=image%2Fpng&repository_id=123456',
            (string) $request->getUri(),
        );
        self::assertSame('token ghp_secret', $request->getHeaderLine('Authorization'));
        self::assertSame('application/octet-stream', $request->getHeaderLine('Content-Type'));
        self::assertSame('5', $request->getHeaderLine('Content-Length'));
        self::assertSame('application/vnd.github+json', $request->getHeaderLine('Accept'));
        self::assertSame('BYTES', (string) $request->getBody());
    }

    public function testUploadRejectsNonHttpsUrl(): void
    {
        $this->http->push(201, ['url' => 'http://insecure.example/x']);

        $this->expectException(GitHubException::class);
        $this->client()->uploadAttachment(1, 'a.png', 'image/png', 'x');
    }

    public function testUploadErrorCarriesStatusAndRetryAfter(): void
    {
        $this->http->push(429, ['message' => 'slow down'], ['Retry-After' => '30']);

        try {
            $this->client()->uploadAttachment(1, 'a.png', 'image/png', 'x');
            self::fail('應該要丟出 GitHubException');
        } catch (GitHubException $e) {
            self::assertSame(429, $e->status);
            self::assertSame(30, $e->retryAfter);
            self::assertStringContainsString('slow down', $e->getMessage());
            self::assertStringNotContainsString('ghp_secret', $e->getMessage());
        }
    }

    public function testCreateIssue(): void
    {
        $this->http->push(201, ['number' => 321, 'html_url' => 'https://github.com/owner/repo/issues/321']);

        $issue = $this->client()->createIssue('owner/repo', '[錯誤] 標題', "本文\n第二行", ['feedback', 'bug']);

        self::assertSame(321, $issue->number);
        self::assertSame('https://github.com/owner/repo/issues/321', $issue->url);
        $request = $this->http->requests[0];
        self::assertSame('https://api.github.com/repos/owner/repo/issues', (string) $request->getUri());
        self::assertSame(
            ['title' => '[錯誤] 標題', 'body' => "本文\n第二行", 'labels' => ['feedback', 'bug']],
            json_decode((string) $request->getBody(), true),
        );
    }

    public function testCreateIssueFailure(): void
    {
        $this->http->push(404, ['message' => 'Not Found']);

        $this->expectException(GitHubException::class);
        $this->expectExceptionMessage('HTTP 404');
        $this->client()->createIssue('owner/repo', 't', 'b');
    }

    public function testNetworkErrorBecomesGitHubException(): void
    {
        $this->http->pushThrowable(new class ('connection refused') extends \RuntimeException implements ClientExceptionInterface {
        });

        try {
            $this->client()->getRepository('owner/repo');
            self::fail('應該要丟出 GitHubException');
        } catch (GitHubException $e) {
            self::assertSame(0, $e->status);
        }
    }

    public function testBaseUrlsAreConfigurable(): void
    {
        $this->http->push(200, ['id' => 1])->push(201, ['url' => 'https://fake.test/a']);
        $client = $this->client('http://127.0.0.1:9999/api/', 'http://127.0.0.1:9999/uploads/');

        $client->getRepository('o/r');
        $client->uploadAttachment(1, 'a.png', 'image/png', 'x');

        self::assertSame('http://127.0.0.1:9999/api/repos/o/r', (string) $this->http->requests[0]->getUri());
        self::assertStringStartsWith('http://127.0.0.1:9999/uploads/user-attachments/assets?', (string) $this->http->requests[1]->getUri());
    }
}
