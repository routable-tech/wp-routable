<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * How you intend to use a saved card, agreed with the customer when it's saved and sent to the network.
 */
enum CardUsage: string implements ApiEnum
{
    use UnknownFallback;

    /** Only with the customer present (`cit` payments). */
    case OnSession = 'on_session';
    case Recurring = 'recurring';
    /** The default when saving a card. */
    case Unscheduled = 'unscheduled';
    case Installment = 'installment';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
