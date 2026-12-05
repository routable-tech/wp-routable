<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * The checkout mode a payment was made in. Set by your account's plan; a payment keeps the mode it was made in.
 */
enum Mode: string implements ApiEnum
{
    use UnknownFallback;

    /** Routable's card page and vault, with cascading across MIDs. */
    case Pro = 'pro';
    /**
     * The gateway's own payment fields on Routable's page, with Apple Pay and Google Pay: one MID per payment and no
     * saved cards. The card never reaches Routable.
     */
    case Lite = 'lite';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
