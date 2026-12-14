<?php

declare(strict_types=1);

namespace Tollwall;

/** One entry of a customer's event ledger (SPEC §7 Event). */
final class Event
{
    /**
     * @param array<mixed> $data
     * @param array<mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly ?string $source,
        public readonly ?string $environment,
        public readonly ?string $at,
        public readonly ?string $paywallId,
        public readonly ?string $placement,
        public readonly ?string $productId,
        public readonly ?int $revenueCents,
        public readonly ?string $currency,
        public readonly array $data,
        public readonly array $raw,
    ) {
    }

    /** @param array<mixed> $e */
    public static function fromArray(array $e): self
    {
        return new self(
            Json::str($e, 'id') ?? '',
            Json::str($e, 'type') ?? '',
            Json::str($e, 'source'),
            Json::str($e, 'environment'),
            Json::str($e, 'at'),
            Json::str($e, 'paywall_id'),
            Json::str($e, 'placement'),
            Json::str($e, 'product_id'),
            Json::int($e, 'revenue_cents'),
            Json::str($e, 'currency'),
            Json::arr($e, 'data'),
            $e,
        );
    }
}
