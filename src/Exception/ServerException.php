<?php

declare(strict_types=1);

namespace Tollwall\Exception;

/** 5xx, after the SDK's retries ran out. */
class ServerException extends ApiException
{
}
