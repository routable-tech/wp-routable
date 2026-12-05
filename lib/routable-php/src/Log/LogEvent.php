<?php

declare(strict_types=1);

namespace Routable\Log;

/**
 * One thing that happened on one attempt of an API call. Immutable, and safe to write to a log: everything in it
 * has been through {@see LogSanitizer}.
 */
final class LogEvent
{
    /**
     * @param LogEventType                 $type       Which moment this is.
     * @param string                       $method     `GET`, `POST`, …
     * @param string                       $path       The URL's path without host or query, e.g. `/v1/payments/pay_123`.
     *                                                 Card tokens in it are `[removed]`.
     * @param int                          $attempt    1 for the first try, 2 for the first retry, …
     * @param int|null                     $status     HTTP status; null on a request, or when no response came.
     * @param int|null                     $durationMs This attempt's time in milliseconds; null on a request.
     * @param string|null                  $requestId  The API's request ID, quoted to support and shown in the
     *                                                 dashboard's Request logs.
     * @param string|null                  $errorType  The API's `error.type`; for failures with no API error,
     *                                                 `transport_error` (no response), `http_client_error` (the HTTP
     *                                                 client failed some other way) or `unexpected_response` (a 2xx
     *                                                 that isn't a JSON object). Null when there's no such thing.
     * @param string|null                  $errorCode  The API's `error.code`; on `transport_error` the client's error
     *                                                 number (for curl, its `CURLE_*` number) when it gave one.
     * @param bool                         $willRetry  On an error: this attempt failed and another one follows.
     * @param array<array-key, mixed>|null $body       The request's or response's JSON through the allowlist; null
     *                                                 when it had none (or, on a binary answer, wasn't JSON).
     */
    public function __construct(
        public readonly LogEventType $type,
        public readonly string $method,
        public readonly string $path,
        public readonly int $attempt,
        public readonly ?int $status = null,
        public readonly ?int $durationMs = null,
        public readonly ?string $requestId = null,
        public readonly ?string $errorType = null,
        public readonly ?string $errorCode = null,
        public readonly bool $willRetry = false,
        public readonly ?array $body = null,
    ) {}

    /**
     * The event as a flat array with the API's snake_case names.
     *
     * @return array{
     *     type: string,
     *     method: string,
     *     path: string,
     *     attempt: int,
     *     status: int|null,
     *     duration_ms: int|null,
     *     request_id: string|null,
     *     error_type: string|null,
     *     error_code: string|null,
     *     will_retry: bool,
     *     body: array<array-key, mixed>|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'method' => $this->method,
            'path' => $this->path,
            'attempt' => $this->attempt,
            'status' => $this->status,
            'duration_ms' => $this->durationMs,
            'request_id' => $this->requestId,
            'error_type' => $this->errorType,
            'error_code' => $this->errorCode,
            'will_retry' => $this->willRetry,
            'body' => $this->body,
        ];
    }
}
