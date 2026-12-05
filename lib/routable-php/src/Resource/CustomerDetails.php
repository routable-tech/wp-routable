<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * Who paid, as the hosted payment page collected it when the first card was confirmed. Set for guests and for
 * payments with a customer alike.
 */
final class CustomerDetails
{
    /**
     * @param string               $email The payer's email.
     * @param string|null          $name  The name on the card; null when none was given.
     * @param array<string, mixed> $raw   The object as the API sent it.
     */
    public function __construct(
        public readonly string $email,
        public readonly ?string $name,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function fromArray(array $data): self
    {
        return new self(
            email: Data::string($data, 'email'),
            name: Data::nullableString($data, 'name'),
            raw: $data,
        );
    }
}
