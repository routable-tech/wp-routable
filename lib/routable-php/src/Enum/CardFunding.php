<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * A card's funding type, from its BIN.
 */
enum CardFunding: string implements ApiEnum
{
    use UnknownFallback;

    case Credit = 'credit';
    case Debit = 'debit';
    case Prepaid = 'prepaid';
    /** The API couldn't tell, or a value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
