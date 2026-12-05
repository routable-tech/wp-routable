<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * `api_error`: something went wrong on Routable's side (5xx), or the error body couldn't be read (an unknown
 * `type`, or not Routable's JSON at all, e.g. a proxy's HTML page). 5xx responses are retried automatically with
 * the same `Idempotency-Key`, so retrying again later is safe too.
 */
final class ApiErrorException extends ApiException {}
