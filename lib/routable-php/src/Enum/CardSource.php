<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * How a card entered a payment.
 */
enum CardSource: string implements ApiEnum
{
    use UnknownFallback;

    /** Typed on the hosted checkout page, or in the card fields (`card_token: "otok_…"`). */
    case Entered = 'entered';
    /** A customer's saved card: picked on the checkout page, or sent as `card_token` on create. */
    case SavedCard = 'saved_card';
    case ApplePay = 'apple_pay';
    case GooglePay = 'google_pay';
    /** Ways to pay besides a card, picked on the hosted checkout page. */
    case Klarna = 'klarna';
    case Ideal = 'ideal';
    case Bancontact = 'bancontact';
    case P24 = 'p24';
    case Trustly = 'trustly';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
