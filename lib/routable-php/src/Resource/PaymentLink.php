<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\PaymentLinkStatus;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A payment link: a URL you share with customers, who pay a fixed amount on the hosted payment page.
 *
 * No payment exists until a customer opens it; each one made from it is a hosted payment with `payment_link` set,
 * sending the usual payment webhooks. Single-use links take one payment in all (then `Paid`); reusable ones a
 * payment per customer until they expire or you deactivate them. Payment links don't save cards and take no
 * customer: who paid is on each payment's `customerDetails`.
 */
final class PaymentLink
{
    /**
     * @param string                  $id             `plink_…`.
     * @param string                  $url            The link to share, `https://pay.<domain>/l/{code}` or, for a Lite
     *                                                account, `https://checkout.<domain>/l/{code}`. Anyone with it can
     *                                                pay, so share it as you would an invoice.
     * @param PaymentLinkStatus       $status         Where the link is.
     * @param int                     $amount         What each payment takes, in minor units of `currency`.
     * @param string                  $currency       ISO 4217, upper case.
     * @param string|null             $description    Shown on the payment page and kept on each payment.
     * @param bool                    $reusable       True: a payment for every customer who opens it; false: one in all.
     * @param string|null             $routingProfile The routing profile (`rp_…`) its payments use; null when the
     *                                                account had none.
     * @param string|null             $checkoutBrand  The checkout brand (`cb_…`) its payments use; null when the account
     *                                                had none.
     * @param \DateTimeImmutable|null $expiresAt      When it stops working; null for a link that never expires.
     * @param \DateTimeImmutable|null $deactivatedAt  When you deactivated it.
     * @param int                     $paymentCount   Payments customers made from it.
     * @param int                     $paidCount      Those that were paid (approved, captured or not, refunded or not).
     * @param int                     $amountPaid     What the paid ones took, in minor units of `currency`.
     * @param \DateTimeImmutable      $createdAt      When the link was created.
     * @param bool                    $livemode       True in production, false in the sandbox.
     * @param array<string, mixed>    $raw            The object as the API sent it.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $url,
        public readonly PaymentLinkStatus $status,
        public readonly int $amount,
        public readonly string $currency,
        public readonly ?string $description,
        public readonly bool $reusable,
        public readonly ?string $routingProfile,
        public readonly ?string $checkoutBrand,
        public readonly ?\DateTimeImmutable $expiresAt,
        public readonly ?\DateTimeImmutable $deactivatedAt,
        public readonly int $paymentCount,
        public readonly int $paidCount,
        public readonly int $amountPaid,
        public readonly \DateTimeImmutable $createdAt,
        public readonly bool $livemode,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data A decoded `PaymentLink` object.
     *
     * @throws UnexpectedValueException When a field is missing or of the wrong type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::string($data, 'id'),
            url: Data::string($data, 'url'),
            status: Data::enum($data, 'status', PaymentLinkStatus::class),
            amount: Data::int($data, 'amount'),
            currency: Data::string($data, 'currency'),
            description: Data::nullableString($data, 'description'),
            reusable: Data::bool($data, 'reusable'),
            routingProfile: Data::nullableString($data, 'routing_profile'),
            checkoutBrand: Data::nullableString($data, 'checkout_brand'),
            expiresAt: Data::nullableDateTime($data, 'expires_at'),
            deactivatedAt: Data::nullableDateTime($data, 'deactivated_at'),
            paymentCount: Data::int($data, 'payment_count'),
            paidCount: Data::int($data, 'paid_count'),
            amountPaid: Data::int($data, 'amount_paid'),
            createdAt: Data::dateTime($data, 'created_at'),
            livemode: Data::bool($data, 'livemode'),
            raw: $data,
        );
    }
}
