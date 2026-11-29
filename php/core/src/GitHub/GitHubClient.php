<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\GitHub;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * 只做三件事：查 repo id、上傳圖片附件（SPEC §11）、開 issue。
 *
 * token 必須是使用者 token（classic 或 fine-grained PAT）；GitHub App
 * installation token 打附件端點會得到 404。
 */
final class GitHubClient
{
    private readonly string $apiBase;
    private readonly string $uploadsBase;

    public function __construct(
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
        private readonly string $token,
        string $apiBase = 'https://api.github.com',
        string $uploadsBase = 'https://uploads.github.com',
        private readonly string $userAgent = 'feedback-widget-php',
    ) {
        $this->apiBase = rtrim($apiBase, '/');
        $this->uploadsBase = rtrim($uploadsBase, '/');
    }

    /** @return array{id: int, private: bool} */
    public function getRepository(string $repo): array
    {
        $request = $this->apiRequest('GET', '/repos/' . $repo);
        $data = $this->json($this->send($request), [200], 'repo 查詢');
        if (! isset($data['id']) || ! is_int($data['id'])) {
            throw new GitHubException('查詢 repo 的回應缺少 id');
        }

        return ['id' => $data['id'], 'private' => (bool) ($data['private'] ?? false)];
    }

    /** 上傳圖片成 repo 的附件，回傳附件網址。 */
    public function uploadAttachment(int $repositoryId, string $name, string $mime, string $bytes): string
    {
        $query = http_build_query(
            ['name' => $name, 'content_type' => $mime, 'repository_id' => $repositoryId],
            '',
            '&',
            PHP_QUERY_RFC3986,
        );
        $request = $this->requests
            ->createRequest('POST', $this->uploadsBase . '/user-attachments/assets?' . $query)
            ->withHeader('Authorization', 'token ' . $this->token)
            ->withHeader('Accept', 'application/vnd.github+json')
            ->withHeader('User-Agent', $this->userAgent)
            ->withHeader('Content-Type', 'application/octet-stream')
            ->withHeader('Content-Length', (string) strlen($bytes))
            ->withBody($this->streams->createStream($bytes));

        $data = $this->json($this->send($request), [200, 201], '附件上傳');
        $url = $data['url'] ?? null;
        if (! is_string($url) || preg_match('#^https://[^\s()<>"\\\\]+$#', $url) !== 1) {
            throw new GitHubException('上傳附件的回應沒有可用的 https 網址');
        }

        return $url;
    }

    /** @param list<string> $labels */
    public function createIssue(string $repo, string $title, string $body, array $labels = []): IssueRef
    {
        $payload = ['title' => $title, 'body' => $body];
        if ($labels !== []) {
            $payload['labels'] = array_values($labels);
        }
        $request = $this->apiRequest('POST', '/repos/' . $repo . '/issues')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streams->createStream(
                json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ));

        $data = $this->json($this->send($request), [201], 'issue 建立');
        if (! isset($data['number'], $data['html_url']) || ! is_int($data['number']) || ! is_string($data['html_url'])) {
            throw new GitHubException('開 issue 的回應缺少 number 或 html_url');
        }

        return new IssueRef($data['number'], $data['html_url']);
    }

    private function apiRequest(string $method, string $path): RequestInterface
    {
        return $this->requests
            ->createRequest($method, $this->apiBase . $path)
            ->withHeader('Authorization', 'Bearer ' . $this->token)
            ->withHeader('Accept', 'application/vnd.github+json')
            ->withHeader('X-GitHub-Api-Version', '2022-11-28')
            ->withHeader('User-Agent', $this->userAgent);
    }

    private function send(RequestInterface $request): ResponseInterface
    {
        try {
            return $this->http->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new GitHubException('連不上 GitHub：' . $e->getMessage(), 0, null, $e);
        }
    }

    /**
     * @param list<int> $expected
     * @return array<string, mixed>
     */
    private function json(ResponseInterface $response, array $expected, string $action): array
    {
        $status = $response->getStatusCode();
        $data = json_decode((string) $response->getBody(), true);
        $data = is_array($data) ? $data : [];

        if (! in_array($status, $expected, true)) {
            $retryAfter = $response->getHeaderLine('Retry-After');
            $detail = is_string($data['message'] ?? null) ? '：' . $data['message'] : '';

            throw new GitHubException(
                sprintf('%s失敗（HTTP %d）%s', $action, $status, $detail),
                $status,
                ctype_digit($retryAfter) ? (int) $retryAfter : null,
            );
        }

        return $data;
    }
}
