<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * An acquirer's answer normalized across connectors.
 */
enum DeclineCategory: string implements ApiEnum
{
    use UnknownFallback;

    case Approved = 'approved';
    /** Often succeeds on another MID; cascaded by default. */
    case SoftDecline = 'soft_decline';
    case IssuerUnavailable = 'issuer_unavailable';
    case ProcessingError = 'processing_error';
    /** Lost, stolen, expired or wrong CVC: never cascaded. */
    case HardDecline = 'hard_decline';
    /** The issuer's merchant advice says stop. */
    case DoNotRetry = 'do_not_retry';
    case Fraud = 'fraud';
    case AuthenticationRequired = 'authentication_required';
    /** 3-D Secure failed, was canceled or expired. */
    case AuthenticationFailed = 'authentication_failed';
    /** A payment method other than a card that the customer left part-way: another way chosen, the time ran out, or the provider said they cancelled. */
    case Abandoned = 'abandoned';
    /** The API couldn't categorize it, or a category this SDK version doesn't know. */
    case Unknown = 'unknown';
}
