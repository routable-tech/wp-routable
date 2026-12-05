<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * The SDK was called wrongly (an unknown option, an empty ID, a malformed idempotency key…). Nothing was sent.
 */
final class InvalidArgumentException extends \InvalidArgumentException implements RoutableException {}
