<?php

declare(strict_types=1);

namespace Tollwall\Tests;

use PHPUnit\Framework\TestCase;
use Tollwall\Exception\SignatureVerificationException;
use Tollwall\Webhook;

final class WebhookTest extends TestCase
{
    /** @var array{secret: string, timestamp: int, body: string, header: string, signature: string, event_id: string} */
    private array $v;

    protected function setUp(): void
    {
        $json = file_get_contents(__DIR__ . '/fixtures/webhook-signature.json');
        self::assertIsString($json);
        /** @var array{secret: string, timestamp: int, body: string, header: string, signature: string, event_id: string} $v */
        $v = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->v = $v;
    }

    public function testSharedVectorVerifies(): void
    {
        self::assertTrue(Webhook::verify($this->v['body'], $this->v['header'], $this->v['secret'], 300, $this->v['timestamp']));
        self::assertTrue(Webhook::verify($this->v['body'], $this->v['header'], $this->v['secret'], 300, $this->v['timestamp'] + 300));
    }

    public function testSharedVectorIsTooOldWithTheRealClock(): void
    {
        self::assertFalse(Webhook::verify($this->v['body'], $this->v['header'], $this->v['secret']));
    }

    public function testToleranceCoversTheVector(): void
    {
        $tolerance = time() - $this->v['timestamp'] + 60;
        self::assertTrue(Webhook::verify($this->v['body'], $this->v['header'], $this->v['secret'], $tolerance));
    }

    public function testOutsideTolerance(): void
    {
        self::assertFalse(Webhook::verify($this->v['body'], $this->v['header'], $this->v['secret'], 300, $this->v['timestamp'] + 301));
        self::assertFalse(Webhook::verify($this->v['body'], $this->v['header'], $this->v['secret'], 300, $this->v['timestamp'] - 301));
    }

    public function testTamperingFails(): void
    {
        $now = $this->v['timestamp'];
        self::assertFalse(Webhook::verify($this->v['body'] . "\n", $this->v['header'], $this->v['secret'], 300, $now));
        self::assertFalse(Webhook::verify(str_replace('pro_monthly', 'pro_yearly', $this->v['body']), $this->v['header'], $this->v['secret'], 300, $now));
        self::assertFalse(Webhook::verify($this->v['body'], $this->v['header'], $this->v['secret'] . 'x', 300, $now));
        self::assertFalse(Webhook::verify($this->v['body'], 't=1797000001,v1=' . $this->v['signature'], $this->v['secret'], 300, $now));
    }

    public function testMalformedHeaders(): void
    {
        $now = $this->v['timestamp'];
        foreach ([null, '', 'garbage', 'v1=' . $this->v['signature'], 't=1797000000', 't=abc,v1=' . $this->v['signature'], 't=-1,v1=00'] as $header) {
            self::assertFalse(Webhook::verify($this->v['body'], $header, $this->v['secret'], 300, $now), (string) $header);
        }
        self::assertFalse(Webhook::verify($this->v['body'], $this->v['header'], '', 300, $now));
    }

    public function testHeaderWithSpacesAndExtraSignatures(): void
    {
        $header = 't=1797000000, v1=' . str_repeat('0', 64) . ', v1=' . strtoupper($this->v['signature']);
        self::assertTrue(Webhook::verify($this->v['body'], $header, $this->v['secret'], 300, $this->v['timestamp']));
    }

    public function testConstructEvent(): void
    {
        $event = Webhook::constructEvent($this->v['body'], $this->v['header'], $this->v['secret'], 300, $this->v['timestamp']);
        self::assertSame($this->v['event_id'], $event['id']);
        self::assertSame('initial_purchase', $event['type']);
        self::assertSame(['pro'], $event['entitlements']);
    }

    public function testConstructEventRejects(): void
    {
        $this->expectException(SignatureVerificationException::class);
        Webhook::constructEvent($this->v['body'], $this->v['header'], $this->v['secret']);
    }
}
