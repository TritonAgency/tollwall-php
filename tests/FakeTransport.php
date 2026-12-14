<?php

declare(strict_types=1);

namespace Tollwall\Tests;

use Tollwall\Exception\ConnectionException;
use Tollwall\Http\Response;
use Tollwall\Http\Transport;

/** Scripted transport: answers queued responses in order and records every request. */
final class FakeTransport implements Transport
{
    /** @var list<Response|ConnectionException> */
    private array $queue = [];

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    public array $requests = [];

    /**
     * @param array<mixed> $json
     * @param array<string, string> $headers
     */
    public function json(int $status, array $json, array $headers = []): self
    {
        $this->queue[] = new Response($status, $headers + ['Content-Type' => 'application/json'], json_encode($json, JSON_THROW_ON_ERROR));
        return $this;
    }

    public function fail(string $message = 'timeout'): self
    {
        $this->queue[] = new ConnectionException($message);
        return $this;
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException('No scripted response left for ' . $method . ' ' . $url);
        }
        if ($next instanceof ConnectionException) {
            throw $next;
        }
        return $next;
    }

    /** @return array<mixed> */
    public function body(int $i): array
    {
        $decoded = json_decode($this->requests[$i]['body'] ?? 'null', true);
        return is_array($decoded) ? $decoded : [];
    }
}
