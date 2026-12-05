<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Where a payment link is, worked out when it's read. Only `Active` links can be opened and paid.
 */
enum PaymentLinkStatus: string implements ApiEnum
{
    use UnknownFallback;

    /** Can be opened and paid. */
    case Active = 'active';
    /** A single-use link one of whose payments was paid. A reusable link is never `paid`. */
    case Paid = 'paid';
    /** Past its `expiresAt`. */
    case Expired = 'expired';
    /** You deactivated it. */
    case Deactivated = 'deactivated';
    /** A status this SDK version doesn't know. */
    case Unknown = 'unknown';
}
