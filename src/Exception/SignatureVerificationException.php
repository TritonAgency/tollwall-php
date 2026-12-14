<?php

declare(strict_types=1);

namespace Tollwall\Exception;

/** A webhook's Tollwall-Signature is missing, malformed, wrong or too old. Answer 400. */
class SignatureVerificationException extends TollwallException
{
}
