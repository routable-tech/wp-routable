<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * The outcome of one card on a payment, across its attempts.
 */
enum CardOutcome: string implements ApiEnum
{
    use UnknownFallback;

    case Processing = 'processing';
    case Approved = 'approved';
    case Declined = 'declined';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
