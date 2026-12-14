<?php

declare(strict_types=1);

namespace Tollwall\Exception;

/** 401 unauthorized: a missing, wrong or revoked secret key (or a public key). */
class AuthenticationException extends ApiException
{
}
