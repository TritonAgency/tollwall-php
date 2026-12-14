<?php

declare(strict_types=1);

namespace Tollwall;

use Tollwall\Exception\SignatureVerificationException;

/**
 * Verifies outbound webhooks (SPEC §8). Pass the raw request body exactly as received,
 * before parsing it: file_get_contents('php://input'), or $request->getContent() in Laravel.
 */
final class Webhook
{
    public const SIGNATURE_HEADER = 'Tollwall-Signature';
    public const EVENT_ID_HEADER = 'Tollwall-Event-Id';

    /**
     * True when $header (the Tollwall-Signature value) signs $rawBody with $secret (whsec_tw_…)
     * and its timestamp is within $tolerance seconds of now.
     *
     * @param int|null $now unix time to check against (tests only); defaults to time()
     */
    public static function verify(string $rawBody, ?string $header, string $secret, int $tolerance = 300, ?int $now = null): bool
    {
        if ($header === null || $header === '' || $secret === '') {
            return false;
        }
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) !== 2) {
                continue;
            }
            if ($kv[0] === 't') {
                $timestamp = $kv[1];
            } elseif ($kv[0] === 'v1') {
                $signatures[] = $kv[1];
            }
        }
        if ($timestamp === null || $signatures === [] || !ctype_digit($timestamp)) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $timestamp) > $tolerance) {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, strtolower($signature))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Verifies the webhook and returns the decoded event.
     *
     * @return array<string, mixed>
     * @throws SignatureVerificationException
     */
    public static function constructEvent(string $rawBody, ?string $header, string $secret, int $tolerance = 300, ?int $now = null): array
    {
        if (!self::verify($rawBody, $header, $secret, $tolerance, $now)) {
            throw new SignatureVerificationException('Invalid or expired Tollwall-Signature.');
        }
        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            throw new SignatureVerificationException('The webhook body is not a JSON object.');
        }
        /** @var array<string, mixed> $event */
        return $event;
    }
}
