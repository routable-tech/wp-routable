<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Who started the payment. On create, send `Cit` or `Mit` with a saved card's `card_token` (`tok_…`); leave `type`
 * out otherwise. Hosted and card-fields (`otok_…`) payments are `OneOff`.
 */
enum PaymentType: string implements ApiEnum
{
    use UnknownFallback;

    /** A hosted payment, or a card-fields one (`card_token: "otok_…"`). Not accepted on create. */
    case OneOff = 'one_off';
    /** Customer-initiated: the customer is present (a saved card picked in your own checkout). */
    case Cit = 'cit';
    /** Merchant-initiated: a rebill you schedule yourself, customer absent. */
    case Mit = 'mit';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
