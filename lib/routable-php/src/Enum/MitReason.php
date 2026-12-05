<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * An `mit` payment's stored-credential reason, sent to the card network. Must match the saved card's usage.
 */
enum MitReason: string implements ApiEnum
{
    use UnknownFallback;

    /** Fixed-schedule subscription charges. */
    case Recurring = 'recurring';
    /** Charges at no fixed schedule (top-ups, usage billing). */
    case Unscheduled = 'unscheduled';
    /** A purchase split into a set number of payments. */
    case Installment = 'installment';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
