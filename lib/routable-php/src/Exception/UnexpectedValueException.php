<?php

declare(strict_types=1);

namespace Routable\Exception;

/**
 * The API answered 2xx, but the SDK couldn't read the body: not JSON, or a field missing or of the wrong type.
 *
 * `field` is the path of the field at fault in the response (`cards[0].decline.category`), null when the body
 * as a whole was unreadable. This usually means the SDK is older than the API; upgrade it.
 *
 * The operation itself may have succeeded on the API (a payment may have been created): retrying a `POST` with the
 * same `Idempotency-Key` returns the same result without repeating it.
 */
final class UnexpectedValueException extends \UnexpectedValueException implements RoutableException
{
    /**
     * @param string      $problem What's wrong, e.g. "is missing" or "must be a string, got int".
     * @param string|null $field   Path of the field at fault; null for the body as a whole.
     */
    public function __construct(
        public readonly string $problem,
        public readonly ?string $field = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            $field === null
                ? 'Unexpected response from the Routable API: ' . $problem
                : \sprintf('Unexpected response from the Routable API: `%s` %s', $field, $problem),
            0,
            $previous,
        );
    }

    /**
     * The same error, with its field path nested under `$parent` (a key or a `[index]`).
     *
     * Used while unwinding nested parsing so the final message names the full path from the response root.
     *
     * @internal
     */
    public function under(string $parent): self
    {
        if ($this->field === null) {
            $field = $parent;
        } elseif (str_starts_with($this->field, '[')) {
            $field = $parent . $this->field;
        } else {
            $field = $parent . '.' . $this->field;
        }

        return new self($this->problem, $field, $this->getPrevious());
    }
}
