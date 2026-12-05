<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Which of a checkout brand's logos: the payment page shows `Dark` on its dark theme and `Light` otherwise.
 */
enum LogoVariant: string implements ApiEnum
{
    use UnknownFallback;

    case Light = 'light';
    case Dark = 'dark';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
