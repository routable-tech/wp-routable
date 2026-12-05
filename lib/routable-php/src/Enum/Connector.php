<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * The acquirer integration a MID runs on.
 */
enum Connector: string implements ApiEnum
{
    use UnknownFallback;

    /** Routable's simulated acquirer: sandbox only, outcomes chosen by test cards. */
    case TestGateway = 'test_gateway';
    /** NMI's gateway: one MID is one NMI account. */
    case Nmi = 'nmi';
    /** Adyen's Checkout API: one MID is one Adyen merchant account. */
    case Adyen = 'adyen';
    /** Stripe's PaymentIntents API: one MID is one Stripe account. */
    case Stripe = 'stripe';
    /** Airwallex's Payment Acceptance API: one MID is one Airwallex account. */
    case Airwallex = 'airwallex';
    /** Whop's Payments API, Lite only: one MID is one Whop account. */
    case Whop = 'whop';
    /** A connector this SDK version doesn't know. */
    case Unknown = 'unknown';
}
