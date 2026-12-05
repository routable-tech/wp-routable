<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\PaymentStatus;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A payment made from a payment link, in summary (`PaymentLinkPayment`): nothing about who paid, as viewing links
 * doesn't need `payments:read`.
 *
 * Read it in full with `$routable->payments->retrieve($payment->id)`.
 */
final class PaymentLinkPayment
{
    /**
     * @param string               $id             `pay_…`.
     * @param PaymentStatus        $status         Where the payment is.
     * @param int                  $amount         In minor units of `currency`.
     * @param string               $currency       ISO 4217, upper case.
     * @param PaymentLinkCard|null $card           The card it was paid with, else the last one tried; null before any.
     * @param int                  $amountRefunded Refunded so far, in minor units.
     * @param \DateTimeImmutable   $createdAt      When the customer opened the link and the payment was made.
     * @param array<string, mixed> $raw            The object as the API sent it.
     */
    public function __construct(
        public readonly string $id,
        public readonly PaymentStatus $status,
        public readonly int $amount,
        public readonly string $currency,
        public readonly ?PaymentLinkCard $card,
        public readonly int $amountRefunded,
        public readonly \DateTimeImmutable $createdAt,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data A decoded `PaymentLinkPayment` object.
     *
     * @throws UnexpectedValueException When a field is missing or of the wrong type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::string($data, 'id'),
            status: Data::enum($data, 'status', PaymentStatus::class),
            amount: Data::int($data, 'amount'),
            currency: Data::string($data, 'currency'),
            card: Data::nullableObject($data, 'card', PaymentLinkCard::fromArray(...)),
            amountRefunded: Data::int($data, 'amount_refunded'),
            createdAt: Data::dateTime($data, 'created_at'),
            raw: $data,
        );
    }
}
