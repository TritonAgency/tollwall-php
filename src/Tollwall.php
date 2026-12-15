<?php

declare(strict_types=1);

namespace Tollwall;

use Tollwall\Exception\ApiException;
use Tollwall\Exception\ConnectionException;
use Tollwall\Exception\TollwallException;
use Tollwall\Http\CurlTransport;
use Tollwall\Http\StreamTransport;
use Tollwall\Http\Transport;

/**
 * TollWall Server API client (SPEC §7). Server side only: it needs a secret key (tw_sk_…),
 * which must never reach a browser or an app.
 *
 *     $tollwall = new Tollwall\Tollwall(getenv('TOLLWALL_SECRET_KEY'));
 *     if ($tollwall->hasEntitlement($userId, 'pro')) { … }
 */
final class Tollwall
{
    public const VERSION = '0.2.0';
    public const DEFAULT_BASE_URL = 'https://api.tollwall.com';

    /** Longest Retry-After the SDK waits for; a longer one is thrown as RateLimitException. */
    private const MAX_RETRY_WAIT = 30.0;

    private readonly string $baseUrl;
    private readonly Transport $transport;
    private readonly int $maxRetries;
    private readonly float $timeout;
    /** @var callable(float): void */
    private $sleep;

    /**
     * @param array{base_url?: string, transport?: Transport, max_retries?: int, timeout?: float, sleep?: callable(float): void} $options
     *   base_url (default https://api.tollwall.com), transport (default cURL, or PHP streams without ext-curl),
     *   max_retries on 429 and 5xx (default 2, at most 5), timeout in seconds (default 15),
     *   sleep (tests only).
     */
    public function __construct(private readonly string $secretKey, array $options = [])
    {
        if (!str_starts_with($secretKey, 'tw_sk_')) {
            throw new \InvalidArgumentException('TollWall needs a secret key (tw_sk_…) on the server. Public keys (tw_pk_…) belong in apps.');
        }
        $this->baseUrl = rtrim($options['base_url'] ?? self::DEFAULT_BASE_URL, '/');
        $this->transport = $options['transport'] ?? (function_exists('curl_init') ? new CurlTransport() : new StreamTransport());
        $this->maxRetries = max(0, min(5, $options['max_retries'] ?? 2));
        $this->timeout = $options['timeout'] ?? 15.0;
        $this->sleep = $options['sleep'] ?? static function (float $seconds): void {
            usleep((int) ($seconds * 1_000_000));
        };
    }

    /** test or live, from the key. */
    public function environment(): string
    {
        return str_starts_with($this->secretKey, 'tw_sk_live_') ? 'live' : 'test';
    }

    /** The customer's entitlements and purchases. Creates the customer on first read. */
    public function getCustomerInfo(string $appUserId): CustomerInfo
    {
        return CustomerInfo::fromArray($this->request('GET', $this->customerPath($appUserId)));
    }

    /** True when the customer has the entitlement active now. */
    public function hasEntitlement(string $appUserId, string $entitlement): bool
    {
        return $this->getCustomerInfo($appUserId)->hasEntitlement($entitlement);
    }

    /**
     * Grants an entitlement (store "granted"), forever or until $expiresAt (must be in the future).
     * Fires the entitlement_granted webhook.
     */
    public function grantEntitlement(string $appUserId, string $entitlement, ?\DateTimeInterface $expiresAt = null, ?string $reason = null): CustomerInfo
    {
        $body = ['entitlement' => $entitlement];
        if ($expiresAt !== null) {
            $body['expires_at'] = \DateTimeImmutable::createFromInterface($expiresAt)
                ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
        }
        if ($reason !== null) {
            $body['reason'] = $reason;
        }
        return CustomerInfo::fromArray($this->request('POST', $this->customerPath($appUserId) . '/entitlements', $body));
    }

    /** Revokes every grant of the entitlement. Purchases are untouched. */
    public function revokeEntitlement(string $appUserId, string $entitlement): CustomerInfo
    {
        return CustomerInfo::fromArray($this->request('DELETE', $this->customerPath($appUserId) . '/entitlements/' . rawurlencode($entitlement)));
    }

    /** A one-time link to the customer's billing page (cancel, change card, invoices). */
    public function createManageSession(string $appUserId): ManageSession
    {
        $data = $this->request('POST', $this->customerPath($appUserId) . '/manage-session', []);
        return new ManageSession(Json::str($data, 'url') ?? '', Json::str($data, 'expires_at') ?? '');
    }

    /**
     * The customer's events, newest first.
     *
     * @param int $limit 1 to 200
     * @return list<Event>
     */
    public function getCustomerEvents(string $appUserId, int $limit = 50): array
    {
        $data = $this->request('GET', $this->customerPath($appUserId) . '/events?limit=' . max(1, min(200, $limit)));
        $events = [];
        foreach (Json::arr($data, 'data') as $e) {
            if (is_array($e)) {
                $events[] = Event::fromArray($e);
            }
        }
        return $events;
    }

    /**
     * Moves existing subscribers into TollWall (SPEC §6.3): up to 100 per call, in the key's environment.
     * Nothing is charged and no webhooks fire. Stripe subscriptions (sub_…) are read from Stripe and adopted;
     * App Store and Google Play purchases are validated with the store when it is connected, otherwise access
     * continues as a grant until `expires_at`. Pass the same $idempotencyKey to retry safely.
     *
     *     $tollwall->importSubscribers([
     *         ['app_user_id' => (string) $account['id'],
     *          'purchases' => [['store' => 'stripe', 'store_transaction_id' => $account['payment_subscription_id']]]],
     *         ['app_user_id' => 'acct_7', 'entitlements' => [['entitlement' => 'pro', 'expires_at' => null, 'note' => 'comped']]],
     *     ], 'welcomesign-2027-01-batch-1');
     *
     * @param list<array<string, mixed>> $subscribers each { app_user_id, attributes?, purchases?: [{ store,
     *   store_transaction_id, product_identifier?, expires_at? }], entitlements?: [{ entitlement, expires_at?, note? }], note? }
     * @return array<mixed> { batch_id, dry_run, environment, counts, items } (see SPEC §6.3)
     */
    public function importSubscribers(array $subscribers, ?string $idempotencyKey = null, bool $dryRun = false): array
    {
        $headers = $idempotencyKey !== null ? ['Idempotency-Key' => $idempotencyKey] : [];
        return $this->request('POST', '/v1/imports/subscribers', ['subscribers' => $subscribers, 'dry_run' => $dryRun], $headers);
    }

    /**
     * An import batch with one page of its rows.
     *
     * @return array<mixed>
     */
    public function getImport(string $importId, ?string $action = null): array
    {
        return $this->request('GET', '/v1/imports/' . rawurlencode($importId) . ($action !== null ? '?action=' . rawurlencode($action) : ''));
    }

    /**
     * Undoes an import batch in TollWall (nothing in any store changes). Call again while `done` is false.
     *
     * @return array<mixed>
     */
    public function undoImport(string $importId): array
    {
        return $this->request('POST', '/v1/imports/' . rawurlencode($importId) . '/undo', []);
    }

    /**
     * The user signature for an app_user_id: hex(HMAC-SHA256(signing secret, app_user_id)).
     * Hand it to your app after sign-in; the SDKs send it with every call for that id.
     *
     * @param string $signingSecret tw_us_<environment>_… (never ship it in an app)
     */
    public static function signUserId(string $signingSecret, string $appUserId): string
    {
        return hash_hmac('sha256', $appUserId, $signingSecret);
    }

    private function customerPath(string $appUserId): string
    {
        return '/v1/customers/' . rawurlencode($appUserId);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $extraHeaders
     * @return array<mixed>
     */
    private function request(string $method, string $path, ?array $body = null, array $extraHeaders = []): array
    {
        $headers = $extraHeaders + [
            'Authorization' => 'Bearer ' . $this->secretKey,
            'Accept' => 'application/json',
            'User-Agent' => 'tollwall-php/' . self::VERSION . ' PHP/' . PHP_VERSION,
        ];
        $payload = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $payload = json_encode($body === [] ? new \stdClass() : $body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $url = $this->baseUrl . $path;

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $this->transport->send($method, $url, $headers, $payload, $this->timeout);
            } catch (ConnectionException $e) {
                if ($attempt >= $this->maxRetries) {
                    throw $e;
                }
                ($this->sleep)($this->backoff($attempt));
                continue;
            }

            if ($response->status >= 200 && $response->status < 300) {
                $data = json_decode($response->body, true);
                if (!is_array($data)) {
                    throw new TollwallException('The TollWall API sent a response that is not JSON (HTTP ' . $response->status . ').');
                }
                return $data;
            }

            $retryAfter = self::parseRetryAfter($response->header('Retry-After'));
            $retryable = $response->status === 429 || $response->status >= 500;
            if ($retryable && $attempt < $this->maxRetries && ($retryAfter === null || $retryAfter <= self::MAX_RETRY_WAIT)) {
                ($this->sleep)($retryAfter ?? $this->backoff($attempt));
                continue;
            }
            throw self::error($response->status, $response->body, $retryAfter);
        }
    }

    private function backoff(int $attempt): float
    {
        return min(8.0, 0.5 * (2 ** $attempt)) * (0.75 + mt_rand() / mt_getrandmax() * 0.5);
    }

    private static function parseRetryAfter(?string $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return max(0.0, (float) $value);
        }
        $time = strtotime($value);
        return $time === false ? null : (float) max(0, $time - time());
    }

    private static function error(int $status, string $body, ?float $retryAfter): ApiException
    {
        $data = json_decode($body, true);
        $error = is_array($data) && is_array($data['error'] ?? null) ? $data['error'] : [];
        $code = Json::str($error, 'code') ?? ($status >= 500 ? 'internal' : 'http_' . $status);
        $message = Json::str($error, 'message') ?? ('TollWall API error (HTTP ' . $status . ').');
        return ApiException::fromResponse($status, $code, $message, $retryAfter);
    }
}
