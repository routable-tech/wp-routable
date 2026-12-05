<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * No HTTP response was received: DNS failure, refused or reset connection, TLS error or timeout.
 *
 * The request may or may not have reached Routable. It's retried automatically; once retries run out, retrying
 * a `POST` yourself is safe as long as you send the same `Idempotency-Key`.
 */
final class TransportException extends \RuntimeException implements RoutableException {}
