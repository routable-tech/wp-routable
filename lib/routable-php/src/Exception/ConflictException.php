<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * `conflict_error` (409): the object's state doesn't allow the operation, e.g. `payment_unexpected_state` when
 * capturing a payment that isn't `requires_capture`. Read the object again for its current state.
 *
 * `payment_busy` is retried automatically (honouring `Retry-After`); you only see it once retries run out.
 */
final class ConflictException extends ApiException {}
