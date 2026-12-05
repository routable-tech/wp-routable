<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * How 3-D Secure ran on an attempt.
 */
enum AuthenticationFlow: string implements ApiEnum
{
    use UnknownFallback;

    /** The customer authenticated on the bank's page. */
    case Challenge = 'challenge';
    /** The bank decided without a page. */
    case Frictionless = 'frictionless';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
