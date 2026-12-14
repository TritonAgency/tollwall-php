<?php

declare(strict_types=1);

namespace Tollwall;

/** One entry of CustomerInfo::$entitlements. A granted entitlement has store "granted". */
final class Entitlement
{
    /** @param array<mixed> $raw */
    public function __construct(
        public readonly string $identifier,
        public readonly bool $active,
        public readonly ?string $productIdentifier,
        public readonly ?string $store,
        public readonly ?string $periodType,
        public readonly ?string $purchasedAt,
        public readonly ?string $expiresAt,
        public readonly bool $willRenew,
        public readonly array $raw,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(string $identifier, array $data): self
    {
        return new self(
            $identifier,
            Json::bool($data, 'active'),
            Json::str($data, 'product_identifier'),
            Json::str($data, 'store'),
            Json::str($data, 'period_type'),
            Json::str($data, 'purchased_at'),
            Json::str($data, 'expires_at'),
            Json::bool($data, 'will_renew'),
            $data,
        );
    }
}
