<?php

declare(strict_types=1);

namespace Tollwall\Exception;

/**
 * The API answered with an error: `{ "error": { "code", "message" } }`.
 * getErrorCode() is the API's error code (for example `invalid_app_user_id`), getStatus() the HTTP status.
 */
class ApiException extends TollwallException
{
    /** Error code => exception class, for the codes the Server API can return. */
    private const BY_CODE = [
        'unauthorized' => AuthenticationException::class,
        'forbidden' => PermissionException::class,
        'plan_limit' => PlanLimitException::class,
        'limit_reached' => PlanLimitException::class,
        'plan_test_only' => PlanLimitException::class,
        'plan_feature' => PlanLimitException::class,
        'not_found' => NotFoundException::class,
        'entitlement_not_found' => NotFoundException::class,
        'invalid_request' => InvalidRequestException::class,
        'invalid_app_user_id' => InvalidRequestException::class,
        'payload_too_large' => InvalidRequestException::class,
        'conflict' => ConflictException::class,
        'rate_limited' => RateLimitException::class,
        'internal' => ServerException::class,
    ];

    final public function __construct(
        string $message,
        private readonly string $errorCode,
        private readonly int $status,
        private readonly ?float $retryAfter = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /** Builds the most specific exception for an error response. */
    public static function fromResponse(int $status, string $errorCode, string $message, ?float $retryAfter = null): self
    {
        $class = self::BY_CODE[$errorCode] ?? match (true) {
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionException::class,
            $status === 404 => NotFoundException::class,
            $status === 409 => ConflictException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => ServerException::class,
            $status >= 400 => InvalidRequestException::class,
            default => self::class,
        };
        return new $class($message, $errorCode, $status, $retryAfter);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /** Seconds from the Retry-After header, when the API sent one. */
    public function getRetryAfter(): ?float
    {
        return $this->retryAfter;
    }
}
