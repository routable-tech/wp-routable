<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Why a refund `failed`.
 */
enum RefundFailureCode: string implements ApiEnum
{
    use UnknownFallback;

    /** The acquirer refused the refund. */
    case Declined = 'declined';
    /**
     * The card's bank sent the refund back after it succeeded (a `refund.failed` after its `refund.succeeded`); the
     * payment's refunded amount went back down.
     */
    case RefundReversed = 'refund_reversed';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
