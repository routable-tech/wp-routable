<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Where a payment is in its life. Terminal: `Succeeded`, `Failed`, `Expired`, `Canceled`, `Refunded`.
 */
enum PaymentStatus: string implements ApiEnum
{
    use UnknownFallback;

    /** A hosted payment waiting for the customer to enter a card. */
    case RequiresPaymentMethod = 'requires_payment_method';
    /** The latest card was declined and another can be tried; see `decline`. `Failed` is final. */
    case Declined = 'declined';
    /** The customer is on the acquirer's 3-D Secure page (see `nextAction`); the payment page handles it. */
    case RequiresAction = 'requires_action';
    /** A card was submitted and is being tried across MIDs. */
    case Processing = 'processing';
    /** Authorized with `capture_mode: manual`; capture or cancel it. */
    case RequiresCapture = 'requires_capture';
    case Succeeded = 'succeeded';
    /** Every card was declined, or the payment couldn't be routed; see `failureCode` and `decline`. */
    case Failed = 'failed';
    /** The checkout link expired before a card was approved. */
    case Expired = 'expired';
    /** See `cancellationReason`. */
    case Canceled = 'canceled';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';
    /** A status this SDK version doesn't know. */
    case Unknown = 'unknown';

    /**
     * Whether the payment can no longer change status (refunds aside for `Succeeded`).
     */
    public function isTerminal(): bool
    {
        return \in_array($this, [self::Succeeded, self::Failed, self::Expired, self::Canceled, self::Refunded], true);
    }
}
