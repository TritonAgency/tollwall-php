<?php

declare(strict_types=1);

namespace Tollwall;

/** A customer's entitlements and purchases in one environment (SPEC §4 CustomerInfo). */
final class CustomerInfo
{
    /**
     * @param array<string, Entitlement> $entitlements every entitlement the customer has or had a source for
     * @param list<string> $activeEntitlements identifiers of the active ones
     * @param list<Purchase> $purchases
     * @param array<mixed> $raw the decoded JSON as received
     */
    public function __construct(
        public readonly string $appUserId,
        public readonly string $environment,
        public readonly array $entitlements,
        public readonly array $activeEntitlements,
        public readonly array $purchases,
        public readonly ?string $asOf,
        public readonly array $raw,
    ) {
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $entitlements = [];
        foreach (Json::arr($data, 'entitlements') as $id => $e) {
            if (is_array($e)) {
                $entitlements[(string) $id] = Entitlement::fromArray((string) $id, $e);
            }
        }
        $purchases = [];
        foreach (Json::arr($data, 'purchases') as $p) {
            if (is_array($p)) {
                $purchases[] = Purchase::fromArray($p);
            }
        }
        return new self(
            Json::str($data, 'app_user_id') ?? '',
            Json::str($data, 'environment') ?? '',
            $entitlements,
            Json::strings($data, 'active_entitlements'),
            $purchases,
            Json::str($data, 'as_of'),
            $data,
        );
    }

    /** True when the entitlement is active now. */
    public function hasEntitlement(string $identifier): bool
    {
        return in_array($identifier, $this->activeEntitlements, true);
    }
}
