<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * `idempotency_error`: a problem with the `Idempotency-Key`.
 *
 * - `idempotency_key_reused` (409): the key was already used for a different request in the last 24 hours. Use a
 *   new key for a new operation.
 * - `idempotency_key_in_use` (409): a request with this key is still running. Retried automatically; you only see
 *   it once retries run out.
 * - `idempotency_key_missing` / `idempotency_key_invalid` (400).
 */
final class IdempotencyException extends ApiException {}
