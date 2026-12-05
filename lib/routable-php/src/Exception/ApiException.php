<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * The API answered with an error status (4xx or 5xx).
 *
 * Its class follows the error's `type` (see the subclasses); `errorCode` says exactly what went wrong
 * (`invalid_amount`, `payment_unexpected_state`, …) and `param` names the request field, if any.
 * `getCode()` returns the HTTP status.
 *
 * Quote `requestId` when contacting support: it identifies the request in Routable's logs.
 */
class ApiException extends \RuntimeException implements RoutableException
{
    /**
     * @param string                $message    The API's `error.message`, or a description when the body was unreadable.
     * @param int                   $httpStatus HTTP status code of the response.
     * @param string|null           $errorType  `error.type` (`invalid_request_error`, …); null when the body was unreadable.
     * @param string|null           $errorCode  `error.code` (`invalid_amount`, …); null when the body was unreadable.
     * @param string|null           $param      `error.param`: the request field at fault, if any.
     * @param string|null           $requestId  `error.request_id`, else the `Request-Id` response header.
     * @param array<string, string> $headers    Response headers, names lower-cased.
     * @param string                $body       Raw response body.
     */
    public function __construct(
        string $message,
        public readonly int $httpStatus,
        public readonly ?string $errorType = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $param = null,
        public readonly ?string $requestId = null,
        public readonly array $headers = [],
        public readonly string $body = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }
}
