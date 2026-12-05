<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * How 3-D Secure ended on an attempt.
 */
enum AuthenticationResult: string implements ApiEnum
{
    use UnknownFallback;

    case Authenticated = 'authenticated';
    case Failed = 'failed';
    /** The customer gave up on the bank's page. */
    case Canceled = 'canceled';
    /** The customer never came back from the bank's page. */
    case Expired = 'expired';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
