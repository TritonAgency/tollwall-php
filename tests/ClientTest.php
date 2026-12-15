<?php

declare(strict_types=1);

namespace Tollwall\Tests;

use PHPUnit\Framework\TestCase;
use Tollwall\Exception\ApiException;
use Tollwall\Exception\AuthenticationException;
use Tollwall\Exception\ConnectionException;
use Tollwall\Exception\InvalidRequestException;
use Tollwall\Exception\NotFoundException;
use Tollwall\Exception\PermissionException;
use Tollwall\Exception\PlanLimitException;
use Tollwall\Exception\RateLimitException;
use Tollwall\Exception\ServerException;
use Tollwall\Exception\TollwallException;
use Tollwall\Tollwall;

final class ClientTest extends TestCase
{
    private const KEY = 'tw_sk_test_abcdefghijklmnopqrstuvwxyz234567';

    private FakeTransport $http;
    /** @var list<float> */
    private array $slept = [];

    protected function setUp(): void
    {
        $this->http = new FakeTransport();
        $this->slept = [];
    }

    private function client(int $maxRetries = 2): Tollwall
    {
        return new Tollwall(self::KEY, [
            'transport' => $this->http,
            'max_retries' => $maxRetries,
            'sleep' => function (float $s): void {
                $this->slept[] = $s;
            },
        ]);
    }

    /**
     * @param list<string> $active
     * @return array<string, mixed>
     */
    private static function info(array $active = ['pro']): array
    {
        return [
            'app_user_id' => 'user_123',
            'environment' => 'test',
            'entitlements' => [
                'pro' => ['active' => in_array('pro', $active, true), 'product_identifier' => 'pro_monthly', 'store' => 'stripe',
                    'period_type' => 'normal', 'purchased_at' => '2026-12-01T00:00:00.000Z', 'expires_at' => '2027-01-01T00:00:00.000Z', 'will_renew' => true],
                'beta' => ['active' => in_array('beta', $active, true), 'product_identifier' => null, 'store' => 'granted',
                    'period_type' => 'normal', 'purchased_at' => '2026-12-01T00:00:00.000Z', 'expires_at' => null, 'will_renew' => false],
            ],
            'active_entitlements' => $active,
            'purchases' => [['id' => 'pur_1', 'product_identifier' => 'pro_monthly', 'store' => 'stripe', 'status' => 'active',
                'period_type' => 'normal', 'purchased_at' => '2026-12-01T00:00:00.000Z', 'expires_at' => '2027-01-01T00:00:00.000Z', 'will_renew' => true]],
            'as_of' => '2026-12-14T00:00:00.000Z',
        ];
    }

    public function testRejectsPublicKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Tollwall('tw_pk_test_abcdefghijklmnopqrstuvwxyz234567');
    }

    public function testEnvironmentFromKey(): void
    {
        self::assertSame('test', $this->client()->environment());
        self::assertSame('live', (new Tollwall('tw_sk_live_x', ['transport' => $this->http]))->environment());
    }

    public function testGetCustomerInfo(): void
    {
        $this->http->json(200, self::info());
        $info = $this->client()->getCustomerInfo('user_123');

        $req = $this->http->requests[0];
        self::assertSame('GET', $req['method']);
        self::assertSame('https://api.tollwall.com/v1/customers/user_123', $req['url']);
        self::assertSame('Bearer ' . self::KEY, $req['headers']['Authorization']);
        self::assertStringStartsWith('tollwall-php/' . Tollwall::VERSION, $req['headers']['User-Agent']);
        self::assertNull($req['body']);

        self::assertSame('user_123', $info->appUserId);
        self::assertSame('test', $info->environment);
        self::assertSame(['pro'], $info->activeEntitlements);
        self::assertTrue($info->hasEntitlement('pro'));
        self::assertFalse($info->hasEntitlement('beta'));
        self::assertSame('pro_monthly', $info->entitlements['pro']->productIdentifier);
        self::assertSame('granted', $info->entitlements['beta']->store);
        self::assertNull($info->entitlements['beta']->productIdentifier);
        self::assertSame('pur_1', $info->purchases[0]->id);
        self::assertTrue($info->purchases[0]->willRenew);
        self::assertSame('2026-12-14T00:00:00.000Z', $info->asOf);
    }

    public function testHasEntitlement(): void
    {
        $this->http->json(200, self::info(['pro']))->json(200, self::info([]));
        self::assertTrue($this->client()->hasEntitlement('user_123', 'pro'));
        self::assertFalse($this->client()->hasEntitlement('user_123', 'pro'));
    }

    public function testEncodesAppUserId(): void
    {
        $this->http->json(200, self::info());
        $this->client()->getCustomerInfo('$tw_anon:8f1c a?b#c');
        self::assertSame('https://api.tollwall.com/v1/customers/%24tw_anon%3A8f1c%20a%3Fb%23c', $this->http->requests[0]['url']);
    }

    public function testBaseUrlOption(): void
    {
        $this->http->json(200, self::info());
        (new Tollwall(self::KEY, ['transport' => $this->http, 'base_url' => 'http://localhost:8797/']))->getCustomerInfo('u');
        self::assertSame('http://localhost:8797/v1/customers/u', $this->http->requests[0]['url']);
    }

    public function testGrantEntitlement(): void
    {
        $this->http->json(200, self::info(['pro', 'beta']));
        $expires = new \DateTimeImmutable('2027-02-01 12:30:00', new \DateTimeZone('America/New_York'));
        $info = $this->client()->grantEntitlement('user_123', 'beta', $expires, 'Support ticket 42');

        $req = $this->http->requests[0];
        self::assertSame('POST', $req['method']);
        self::assertSame('https://api.tollwall.com/v1/customers/user_123/entitlements', $req['url']);
        self::assertSame('application/json', $req['headers']['Content-Type']);
        self::assertSame(['entitlement' => 'beta', 'expires_at' => '2027-02-01T17:30:00.000Z', 'reason' => 'Support ticket 42'], $this->http->body(0));
        self::assertTrue($info->hasEntitlement('beta'));
    }

    public function testGrantForever(): void
    {
        $this->http->json(200, self::info());
        $this->client()->grantEntitlement('user_123', 'beta');
        self::assertSame(['entitlement' => 'beta'], $this->http->body(0));
    }

    public function testRevokeEntitlement(): void
    {
        $this->http->json(200, self::info(['pro']));
        $info = $this->client()->revokeEntitlement('user_123', 'beta');
        self::assertSame('DELETE', $this->http->requests[0]['method']);
        self::assertSame('https://api.tollwall.com/v1/customers/user_123/entitlements/beta', $this->http->requests[0]['url']);
        self::assertFalse($info->hasEntitlement('beta'));
    }

    public function testCreateManageSession(): void
    {
        $this->http->json(201, ['url' => 'https://pay.tollwall.com/manage/ms_abc', 'expires_at' => '2026-12-14T00:10:00.000Z']);
        $session = $this->client()->createManageSession('user_123');
        self::assertSame('POST', $this->http->requests[0]['method']);
        self::assertSame('https://api.tollwall.com/v1/customers/user_123/manage-session', $this->http->requests[0]['url']);
        self::assertSame('{}', $this->http->requests[0]['body']);
        self::assertSame('https://pay.tollwall.com/manage/ms_abc', $session->url);
        self::assertSame('2026-12-14T00:10:00.000Z', $session->expiresAt);
    }

    public function testGetCustomerEvents(): void
    {
        $this->http->json(200, ['data' => [[
            'id' => 'evt_1', 'type' => 'initial_purchase', 'source' => 'stripe', 'environment' => 'test', 'customer_id' => 'cus_1',
            'at' => '2026-12-01T00:00:00.000Z', 'paywall_id' => null, 'placement' => null, 'product_id' => 'prd_1',
            'revenue_cents' => 999, 'currency' => 'usd', 'data' => ['product_identifier' => 'pro_monthly'],
        ]]]);
        $events = $this->client()->getCustomerEvents('user_123', 500);
        self::assertSame('https://api.tollwall.com/v1/customers/user_123/events?limit=200', $this->http->requests[0]['url']);
        self::assertCount(1, $events);
        self::assertSame('initial_purchase', $events[0]->type);
        self::assertSame(999, $events[0]->revenueCents);
        self::assertSame('usd', $events[0]->currency);
        self::assertSame('pro_monthly', $events[0]->data['product_identifier']);
    }

    public function testSignUserId(): void
    {
        // hex(HMAC-SHA256(signing secret, UTF-8 app_user_id)), lowercase (SPEC §4).
        self::assertSame('9bb0500d98f5e8392929eb4586a8211488410f3a230803869448282fe93ab9af', Tollwall::signUserId('tw_us_test_secret', 'user_123'));
        self::assertSame('0cdbb3fe85d20c841320125633f98e4fed6175b7e61ab99d3856a59ae1e2b9cc', Tollwall::signUserId('tw_us_live_x', 'jürgen@example.com'));
    }

    /** @return iterable<string, array{int, string, class-string<ApiException>}> */
    public static function errors(): iterable
    {
        yield 'unauthorized' => [401, 'unauthorized', AuthenticationException::class];
        yield 'forbidden' => [403, 'forbidden', PermissionException::class];
        yield 'plan_limit' => [403, 'plan_limit', PlanLimitException::class];
        yield 'not_found' => [404, 'not_found', NotFoundException::class];
        yield 'entitlement_not_found' => [404, 'entitlement_not_found', NotFoundException::class];
        yield 'invalid_app_user_id' => [400, 'invalid_app_user_id', InvalidRequestException::class];
        yield 'invalid_request' => [400, 'invalid_request', InvalidRequestException::class];
        yield 'unknown 4xx code' => [400, 'something_new', InvalidRequestException::class];
    }

    /**
     * @dataProvider errors
     * @param class-string<ApiException> $class
     */
    public function testTypedErrors(int $status, string $code, string $class): void
    {
        $this->http->json($status, ['error' => ['code' => $code, 'message' => 'Nope.']]);
        try {
            $this->client()->getCustomerInfo('user_123');
            self::fail('no exception');
        } catch (ApiException $e) {
            self::assertInstanceOf($class, $e);
            self::assertSame($code, $e->getErrorCode());
            self::assertSame($status, $e->getStatus());
            self::assertSame('Nope.', $e->getMessage());
        }
        self::assertCount(1, $this->http->requests, '4xx is not retried');
    }

    public function testRetriesRateLimitWithRetryAfter(): void
    {
        $this->http
            ->json(429, ['error' => ['code' => 'rate_limited', 'message' => 'Slow down.']], ['Retry-After' => '2'])
            ->json(200, self::info());
        $info = $this->client()->getCustomerInfo('user_123');
        self::assertSame('user_123', $info->appUserId);
        self::assertSame([2.0], $this->slept);
        self::assertCount(2, $this->http->requests);
    }

    public function testRetriesServerErrorsWithBackoff(): void
    {
        $this->http
            ->json(503, ['error' => ['code' => 'internal', 'message' => 'Down.']])
            ->json(500, ['error' => ['code' => 'internal', 'message' => 'Down.']])
            ->json(200, self::info());
        $this->client()->getCustomerInfo('user_123');
        self::assertCount(2, $this->slept);
        self::assertGreaterThan(0.0, $this->slept[0]);
        self::assertLessThanOrEqual(8.0, $this->slept[1]);
    }

    public function testRetriesAreBounded(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->http->json(500, ['error' => ['code' => 'internal', 'message' => 'Down.']]);
        }
        try {
            $this->client(2)->getCustomerInfo('user_123');
            self::fail('no exception');
        } catch (ServerException $e) {
            self::assertSame(500, $e->getStatus());
        }
        self::assertCount(3, $this->http->requests);
        self::assertCount(2, $this->slept);
    }

    public function testLongRetryAfterIsThrown(): void
    {
        $this->http->json(429, ['error' => ['code' => 'rate_limited', 'message' => 'Later.']], ['Retry-After' => '120']);
        try {
            $this->client()->getCustomerInfo('user_123');
            self::fail('no exception');
        } catch (RateLimitException $e) {
            self::assertSame(120.0, $e->getRetryAfter());
        }
        self::assertSame([], $this->slept);
    }

    public function testNoRetriesWhenDisabled(): void
    {
        $this->http->json(429, ['error' => ['code' => 'rate_limited', 'message' => 'Slow down.']], ['Retry-After' => '1']);
        $this->expectException(RateLimitException::class);
        $this->client(0)->getCustomerInfo('user_123');
    }

    public function testRetriesConnectionErrors(): void
    {
        $this->http->fail()->json(200, self::info());
        $this->client()->getCustomerInfo('user_123');
        self::assertCount(2, $this->http->requests);

        $this->http->fail()->fail()->fail();
        $this->expectException(ConnectionException::class);
        $this->client()->getCustomerInfo('user_123');
    }

    public function testErrorWithoutJsonBody(): void
    {
        $this->http->json(502, []);
        $this->http->json(502, []);
        $this->http->json(502, []);
        try {
            $this->client()->getCustomerInfo('user_123');
            self::fail('no exception');
        } catch (ServerException $e) {
            self::assertSame('internal', $e->getErrorCode());
            self::assertSame(502, $e->getStatus());
        }
    }

    public function testNonJsonSuccessThrows(): void
    {
        $http = new class () implements \Tollwall\Http\Transport {
            public function send(string $method, string $url, array $headers, ?string $body, float $timeout): \Tollwall\Http\Response
            {
                return new \Tollwall\Http\Response(200, [], '<html>');
            }
        };
        $this->expectException(TollwallException::class);
        (new Tollwall(self::KEY, ['transport' => $http]))->getCustomerInfo('u');
    }

    public function testImportSubscribersSendsTheIdempotencyKeyAndRetriesSafely(): void
    {
        $result = ['batch_id' => 'imp_aaaaaaaaaaaaaaaaaaaa', 'dry_run' => false, 'environment' => 'test',
            'counts' => ['created' => 1, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'conflicts' => 0, 'unmatched' => 0], 'items' => []];
        $this->http->json(503, ['error' => ['code' => 'internal', 'message' => 'busy']])->json(201, $result);
        $subs = [['app_user_id' => 'account_42', 'purchases' => [['store' => 'stripe', 'store_transaction_id' => 'sub_123']]]];
        $out = $this->client()->importSubscribers($subs, 'batch-1');
        self::assertSame('imp_aaaaaaaaaaaaaaaaaaaa', $out['batch_id']);
        self::assertCount(2, $this->http->requests);
        foreach ($this->http->requests as $i => $r) {
            self::assertSame('POST', $r['method']);
            self::assertSame('https://api.tollwall.com/v1/imports/subscribers', $r['url']);
            self::assertSame('batch-1', $r['headers']['Idempotency-Key']);
            self::assertSame(['subscribers' => $subs, 'dry_run' => false], $this->http->body($i));
        }
    }

    public function testGetAndUndoImport(): void
    {
        $this->http->json(200, ['id' => 'imp_x', 'items' => []])->json(200, ['id' => 'imp_x', 'status' => 'undone', 'done' => true]);
        $client = $this->client();
        self::assertSame('imp_x', $client->getImport('imp_x', 'skipped')['id']);
        self::assertSame('undone', $client->undoImport('imp_x')['status']);
        self::assertSame('https://api.tollwall.com/v1/imports/imp_x?action=skipped', $this->http->requests[0]['url']);
        self::assertSame('https://api.tollwall.com/v1/imports/imp_x/undo', $this->http->requests[1]['url']);
        self::assertArrayNotHasKey('Idempotency-Key', $this->http->requests[1]['headers']);
    }
}
