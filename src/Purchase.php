<?php

declare(strict_types=1);

namespace Tollwall;

final class Purchase
{
    /** @param array<mixed> $raw */
    public function __construct(
        public readonly string $id,
        public readonly ?string $productIdentifier,
        public readonly ?string $store,
        public readonly ?string $status,
        public readonly ?string $periodType,
        public readonly ?string $purchasedAt,
        public readonly ?string $expiresAt,
        public readonly bool $willRenew,
        public readonly array $raw,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Json::str($data, 'id') ?? '',
            Json::str($data, 'product_identifier'),
            Json::str($data, 'store'),
            Json::str($data, 'status'),
            Json::str($data, 'period_type'),
            Json::str($data, 'purchased_at'),
            Json::str($data, 'expires_at'),
            Json::bool($data, 'will_renew'),
            $data,
        );
    }
}
