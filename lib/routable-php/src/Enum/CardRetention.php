<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * How long the vault keeps a card.
 */
enum CardRetention: string implements ApiEnum
{
    use UnknownFallback;

    /** Kept for its payment only (not saved to a customer). */
    case Ephemeral = 'ephemeral';
    /** Kept until deleted: a customer's saved card. */
    case Persistent = 'persistent';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
