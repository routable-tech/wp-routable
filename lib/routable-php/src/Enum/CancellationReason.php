<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Why a payment was `canceled`.
 */
enum CancellationReason: string implements ApiEnum
{
    use UnknownFallback;

    /** An authorization was voided. */
    case RequestedByMerchant = 'requested_by_merchant';
    /** An unpaid payment link was canceled, or its payment was replaced after the account changed mode. */
    case LinkCanceled = 'link_canceled';
    /** An authorization wasn't captured in time. */
    case AuthorizationExpired = 'authorization_expired';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
