<?php

declare(strict_types=1);

namespace Tollwall\Exception;

/** 429 rate_limited, after the SDK's retries ran out. getRetryAfter() says when to try again. */
class RateLimitException extends ApiException
{
}
