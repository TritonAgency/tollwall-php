<?php

declare(strict_types=1);

namespace Tollwall\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Tollwall\Exception\ConnectionException;

/**
 * Sends requests through any PSR-18 client, such as Guzzle 7 or Symfony HttpClient.
 * Needs psr/http-client and psr/http-factory (installed with those clients).
 * The client's own timeout applies; set it on the client.
 */
final class Psr18Transport implements Transport
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
    ) {
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $request = $this->requestFactory->createRequest($method, $url);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request->withBody($this->streamFactory->createStream($body));
        }
        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new ConnectionException('Could not reach the TollWall API: ' . $e->getMessage(), 0, $e);
        }
        $responseHeaders = [];
        foreach ($response->getHeaders() as $name => $values) {
            $responseHeaders[strtolower((string) $name)] = implode(', ', $values);
        }
        return new Response($response->getStatusCode(), $responseHeaders, (string) $response->getBody());
    }
}
