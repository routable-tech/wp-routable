<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * One line of what the customer buys, as you sent it on create. The payment page lists it under the amount.
 */
final class PaymentItem
{
    /**
     * @param string               $name       Shown to the customer.
     * @param string|null          $sku        Your product code; never shown to the customer.
     * @param int                  $quantity   1 to 10000.
     * @param int                  $unitAmount One unit, in minor units of the payment's currency; negative for a
     *                                         discount.
     * @param array<string, mixed> $raw        The object as the API sent it.
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $sku,
        public readonly int $quantity,
        public readonly int $unitAmount,
        public readonly array $raw,
    ) {}

    /**
     * The line's amount: `quantity × unitAmount`, in minor units.
     */
    public function total(): int
    {
        return $this->quantity * $this->unitAmount;
    }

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
            name: Data::string($data, 'name'),
            sku: Data::nullableString($data, 'sku'),
            quantity: Data::int($data, 'quantity'),
            unitAmount: Data::int($data, 'unit_amount'),
            raw: $data,
        );
    }
}
