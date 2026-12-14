<?php

declare(strict_types=1);

namespace Tollwall\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response as PsrResponse;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tollwall\Exception\ConnectionException;
use Tollwall\Http\Psr18Transport;
use Tollwall\Tollwall;

final class Psr18TransportTest extends TestCase
{
    public function testSendsThroughPsr18Client(): void
    {
        $client = new class () implements ClientInterface {
            public ?RequestInterface $last = null;

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->last = $request;
                return new PsrResponse(200, ['Content-Type' => 'application/json'], '{"app_user_id":"u","environment":"test","entitlements":{},"active_entitlements":[],"purchases":[],"as_of":null}');
            }
        };
        $f = new Psr17Factory();
        $tollwall = new Tollwall('tw_sk_test_x', ['transport' => new Psr18Transport($client, $f, $f)]);
        $info = $tollwall->grantEntitlement('u', 'pro');

        self::assertSame('u', $info->appUserId);
        self::assertNotNull($client->last);
        self::assertSame('POST', $client->last->getMethod());
        self::assertSame('https://api.tollwall.com/v1/customers/u/entitlements', (string) $client->last->getUri());
        self::assertSame('Bearer tw_sk_test_x', $client->last->getHeaderLine('Authorization'));
        self::assertSame('{"entitlement":"pro"}', (string) $client->last->getBody());
    }

    public function testClientErrorsBecomeConnectionExceptions(): void
    {
        $client = new class () implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw new class ('boom') extends \RuntimeException implements ClientExceptionInterface {
                };
            }
        };
        $f = new Psr17Factory();
        $this->expectException(ConnectionException::class);
        (new Psr18Transport($client, $f, $f))->send('GET', 'https://api.tollwall.com/v1/customers/u', [], null, 5.0);
    }
}
