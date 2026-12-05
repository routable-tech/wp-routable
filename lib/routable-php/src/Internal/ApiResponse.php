<?php

declare(strict_types=1);

namespace Routable\Internal;

/**
 * A successful (2xx) API response, its JSON body decoded.
 *
 * @internal
 */
final class ApiResponse
{
    /**
     * @param int                   $status  HTTP status (200, 201, 202, 204).
     * @param array<string, string> $headers Response headers, names lower-cased (`etag`, `idempotent-replayed`, …).
     * @param array<string, mixed>  $data    The decoded JSON object; `[]` for an empty body.
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly array $data,
    ) {}
}
