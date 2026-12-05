<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * A card's network.
 */
enum CardBrand: string implements ApiEnum
{
    use UnknownFallback;

    case Visa = 'visa';
    case Mastercard = 'mastercard';
    case Amex = 'amex';
    case Discover = 'discover';
    case Jcb = 'jcb';
    case Diners = 'diners';
    case Unionpay = 'unionpay';
    /** The API couldn't tell, or a brand this SDK version doesn't know. */
    case Unknown = 'unknown';
}
