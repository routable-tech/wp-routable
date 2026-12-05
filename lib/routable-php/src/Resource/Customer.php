<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A customer: contact details, with saved cards (`$routable->customers->listCards()`). Identified by its `cus_…`
 * ID; keep your own references in `metadata`.
 *
 * A deleted customer reads with `deletedAt` set and its details kept.
 */
final class Customer
{
    /**
     * @param string                  $id          `cus_…`.
     * @param string|null             $email       The customer's email.
     * @param string|null             $name        The customer's name.
     * @param string|null             $phone       The customer's phone number.
     * @param \DateTimeImmutable      $createdAt   When it was created.
     * @param \DateTimeImmutable      $updatedAt   When it was last changed.
     * @param \DateTimeImmutable|null $deletedAt   When it was deleted; null while it isn't.
     * @param bool                    $livemode    True in production, false in the sandbox.
     * @param array<string, string>   $metadata    Your key-value data; empty when none.
     * @param array<string, mixed>    $raw         The object as the API sent it.
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $email,
        public readonly ?string $name,
        public readonly ?string $phone,
        public readonly \DateTimeImmutable $createdAt,
        public readonly \DateTimeImmutable $updatedAt,
        public readonly ?\DateTimeImmutable $deletedAt,
        public readonly bool $livemode,
        public readonly array $metadata,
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
            id: Data::string($data, 'id'),
            email: Data::nullableString($data, 'email'),
            name: Data::nullableString($data, 'name'),
            phone: Data::nullableString($data, 'phone'),
            createdAt: Data::dateTime($data, 'created_at'),
            updatedAt: Data::dateTime($data, 'updated_at'),
            deletedAt: Data::nullableDateTime($data, 'deleted_at'),
            livemode: Data::bool($data, 'livemode'),
            metadata: Data::stringMap($data, 'metadata'),
            raw: $data,
        );
    }

    /**
     * Whether the customer was deleted.
     */
    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }
}
