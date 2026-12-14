<?php

declare(strict_types=1);

namespace Tollwall;

/**
 * A one-time link to the customer's billing page. Valid for 10 minutes until first opened;
 * opening it binds it to that browser for 30 minutes. Redirect the customer to it right away.
 */
final class ManageSession
{
    public function __construct(
        public readonly string $url,
        public readonly string $expiresAt,
    ) {
    }
}
