<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\CardBrand;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * The card on a {@see PaymentLinkPayment}: its network and last 4 digits only.
 */
final class PaymentLinkCard
{
    /**
     * @param CardBrand            $brand The card's network.
     * @param string               $last4 Last 4 digits.
     * @param array<string, mixed> $raw   The object as the API sent it.
     */
    public function __construct(
        public readonly CardBrand $brand,
        public readonly string $last4,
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
            brand: Data::enum($data, 'brand', CardBrand::class),
            last4: Data::string($data, 'last4'),
            raw: $data,
        );
    }
}
