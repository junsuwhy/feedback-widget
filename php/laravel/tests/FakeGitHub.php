<?php

declare(strict_types=1);

namespace FeedbackWidget\Laravel\Tests;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** 取代對外連線的 PSR-18 client：依序回傳排好的回應，並記下請求。 */
final class FakeGitHub implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface> */
    private array $queue = [];

    public function push(int $status, array $body = [], array $headers = []): self
    {
        $this->queue[] = new Response($status, $headers, json_encode($body));

        return $this;
    }

    public function repo(int $id = 777): self
    {
        return $this->push(200, ['id' => $id, 'private' => true]);
    }

    public function attachment(string $uuid = 'abc'): self
    {
        return $this->push(201, ['url' => 'https://github.com/user-attachments/assets/' . $uuid]);
    }

    public function issue(int $number = 321): self
    {
        return $this->push(201, ['number' => $number, 'html_url' => 'https://github.com/owner/repo/issues/' . $number]);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        return array_shift($this->queue) ?? throw new \LogicException('FakeGitHub：沒有排好的回應（' . $request->getUri() . '）');
    }
}
