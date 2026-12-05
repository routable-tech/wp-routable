<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Why a refund was made, as given on create.
 */
enum RefundReason: string implements ApiEnum
{
    use UnknownFallback;

    case RequestedByCustomer = 'requested_by_customer';
    case Duplicate = 'duplicate';
    case Fraudulent = 'fraudulent';
    case Other = 'other';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
