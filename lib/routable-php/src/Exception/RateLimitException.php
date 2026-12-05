<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * `rate_limit_error` (429): too many requests. Retried automatically; you only see it once retries run out, or
 * when the API asked for a longer wait than the SDK will sleep for. Wait `retryAfter` seconds before trying again.
 */
final class RateLimitException extends ApiException
{
    /**
     * @param array<string, string> $headers
     * @param int|null              $retryAfter Seconds to wait, from the `Retry-After` header; null without one.
     */
    public function __construct(
        string $message,
        int $httpStatus,
        ?string $errorType = null,
        ?string $errorCode = null,
        ?string $param = null,
        ?string $requestId = null,
        array $headers = [],
        string $body = '',
        ?\Throwable $previous = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $httpStatus, $errorType, $errorCode, $param, $requestId, $headers, $body, $previous);
    }
}
