<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * What your retry logic should do after a decline.
 */
enum DeclineAdvice: string implements ApiEnum
{
    use UnknownFallback;

    /** Temporary: retry on your own schedule. */
    case RetryLater = 'retry_later';
    /** Never retry this card; a saved card is blocked for `mit` payments until you unblock it. */
    case DoNotRetry = 'do_not_retry';
    /** Ask the customer for a new or updated card. */
    case UpdateCard = 'update_card';
    /** The bank wants 3-D Secure: send the customer through a hosted payment with the saved card. */
    case UseCheckout = 'use_checkout';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
