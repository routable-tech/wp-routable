<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * A saved card's status. Lists and retrieves only return `active` and `expired` cards.
 */
enum SavedCardStatus: string implements ApiEnum
{
    use UnknownFallback;

    case Active = 'active';
    /** Derived when read, once the expiry month has passed. */
    case Expired = 'expired';
    /** Detached from the customer and deleted from the vault. */
    case Removed = 'removed';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
