<?php

declare(strict_types=1);

namespace Tollwall\Http;

use Tollwall\Exception\ConnectionException;

/**
 * Sends one HTTP request. Implement it to plug in your own client; the SDK ships
 * CurlTransport (default), StreamTransport (no ext-curl) and Psr18Transport (any PSR-18 client).
 */
interface Transport
{
    /**
     * @param array<string, string> $headers
     * @throws ConnectionException when no HTTP response was received
     */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response;
}
