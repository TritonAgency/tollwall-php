<?php

declare(strict_types=1);

namespace Tollwall\Exception;

/** No HTTP response: DNS, TLS, timeout or connection failure. */
class ConnectionException extends TollwallException
{
}
