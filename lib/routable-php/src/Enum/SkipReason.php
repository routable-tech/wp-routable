<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Why a MID in the routing profile wasn't tried for a payment.
 */
enum SkipReason: string implements ApiEnum
{
    use UnknownFallback;

    case UnsupportedCurrency = 'unsupported_currency';
    case UnsupportedBrand = 'unsupported_brand';
    case UnsupportedPaymentType = 'unsupported_payment_type';
    case Disabled = 'disabled';
    case CredentialsMissing = 'credentials_missing';
    /** The MID's circuit breaker is open after repeated errors. */
    case CircuitOpen = 'circuit_open';
    case CapReached = 'cap_reached';
    case AlreadyAttempted = 'already_attempted';
    /** The card was already tried at this MID's acquirer, and the cascade skips the same acquirer. */
    case SameAcquirer = 'same_acquirer';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
