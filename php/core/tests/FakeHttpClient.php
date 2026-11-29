<?php

declare(strict_types=1);

namespace FeedbackWidget\Core\Tests;

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** 依序回傳預先排好的回應，並記下收到的請求。 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface|\Throwable> */
    private array $queue = [];

    public function push(int $status, array|string $body = [], array $headers = []): self
    {
        $this->queue[] = new Response($status, $headers, is_array($body) ? json_encode($body) : $body);

        return $this;
    }

    public function pushThrowable(\Throwable $e): self
    {
        $this->queue[] = $e;

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue) ?? throw new \LogicException('FakeHttpClient：沒有排好的回應');
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }
}
