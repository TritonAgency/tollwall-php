<?php

declare(strict_types=1);

namespace Tollwall\Http;

use Tollwall\Exception\ConnectionException;

/** Plain PHP streams, for hosts without ext-curl. Needs allow_url_fopen and ext-openssl. */
final class StreamTransport implements Transport
{
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $lines),
                'content' => $body ?? '',
                'timeout' => $timeout,
                'ignore_errors' => true,
                'follow_location' => 0,
                'protocol_version' => 1.1,
            ],
        ]);
        $http_response_header = [];
        $result = @file_get_contents($url, false, $context);
        if ($result === false) {
            $error = error_get_last();
            throw new ConnectionException('Could not reach the TollWall API: ' . ($error['message'] ?? 'unknown error'));
        }
        $status = 0;
        $responseHeaders = [];
        foreach ($http_response_header as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
                $status = (int) $m[1];
                $responseHeaders = [];
                continue;
            }
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
        }
        return new Response($status, $responseHeaders, $result);
    }
}
