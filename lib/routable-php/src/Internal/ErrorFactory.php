<?php

declare(strict_types=1);

namespace Routable\Internal;

use Routable\Exception\ApiErrorException;
use Routable\Exception\ApiException;
use Routable\Exception\AuthenticationException;
use Routable\Exception\ConflictException;
use Routable\Exception\IdempotencyException;
use Routable\Exception\InvalidRequestException;
use Routable\Exception\NotFoundException;
use Routable\Exception\PermissionException;
use Routable\Exception\RateLimitException;
use Routable\Http\Response;

/**
 * Turns an error response into the {@see ApiException} subclass for its `error.type`; an `invalid_request_error`
 * answered 404 or 409 by its status.
 *
 * The API's error body is `{"error": {"type", "code", "message", "param"?, "request_id"}}`. A body that isn't that
 * (a proxy's HTML page, an unknown `type`) becomes an {@see ApiErrorException} keeping the raw body.
 *
 * @internal
 */
final class ErrorFactory
{
    /** @var array<string, class-string<ApiException>> */
    private const BY_TYPE = [
        'invalid_request_error' => InvalidRequestException::class,
        'authentication_error' => AuthenticationException::class,
        'permission_error' => PermissionException::class,
        'not_found_error' => NotFoundException::class,
        'conflict_error' => ConflictException::class,
        'idempotency_error' => IdempotencyException::class,
        'rate_limit_error' => RateLimitException::class,
        'api_error' => ApiErrorException::class,
    ];

    private function __construct() {}

    public static function fromResponse(Response $response): ApiException
    {
        $error = self::errorObject($response->body);
        $type = self::stringField($error, 'type');
        $code = self::stringField($error, 'code');
        $param = self::stringField($error, 'param');
        $requestId = self::requestId($response);
        $message = self::stringField($error, 'message')
            ?? \sprintf('The Routable API answered HTTP %d with an unreadable error body.', $response->status);

        if ($type === 'rate_limit_error') {
            return new RateLimitException(
                $message,
                $response->status,
                $type,
                $code,
                $param,
                $requestId,
                $response->headers,
                $response->body,
                null,
                self::retryAfter($response),
            );
        }

        $class = self::BY_TYPE[$type ?? ''] ?? ApiErrorException::class;
        // The API sends its 404s and 409s typed invalid_request_error: the status (and an idempotency code) decides.
        if ($type === 'invalid_request_error' && $response->status === 404) {
            $class = NotFoundException::class;
        } elseif ($type === 'invalid_request_error' && $response->status === 409) {
            $class = str_starts_with($code ?? '', 'idempotency_key_') ? IdempotencyException::class : ConflictException::class;
        }

        return new $class($message, $response->status, $type, $code, $param, $requestId, $response->headers, $response->body);
    }

    /**
     * The `error.code` of an error body, null when unreadable. Used to decide on retries.
     */
    public static function code(Response $response): ?string
    {
        return self::stringField(self::errorObject($response->body), 'code');
    }

    /**
     * The `error.type` of an error body, null when unreadable.
     */
    public static function type(Response $response): ?string
    {
        return self::stringField(self::errorObject($response->body), 'type');
    }

    /**
     * The response's request ID: the error body's, else the `Request-Id` header.
     */
    public static function requestId(Response $response): ?string
    {
        return self::stringField(self::errorObject($response->body), 'request_id') ?? $response->header('Request-Id');
    }

    /**
     * Whole seconds from a `Retry-After` header, null without a usable one (HTTP dates aren't sent by the API).
     */
    public static function retryAfter(Response $response): ?int
    {
        $value = trim($response->header('Retry-After') ?? '');

        return ctype_digit($value) ? (int) $value : null;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function errorObject(string $body): array
    {
        try {
            $decoded = json_decode($body, true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return \is_array($decoded) && \is_array($decoded['error'] ?? null) ? $decoded['error'] : [];
    }

    /**
     * @param array<array-key, mixed> $error
     */
    private static function stringField(array $error, string $key): ?string
    {
        $value = $error[$key] ?? null;

        return \is_string($value) && $value !== '' ? $value : null;
    }
}
