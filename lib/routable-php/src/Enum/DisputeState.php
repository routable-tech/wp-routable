<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Where a dispute stands. A later stage can reopen one or turn it around.
 */
enum DisputeState: string implements ApiEnum
{
    use UnknownFallback;

    /** The acquirer hasn't settled it. Some acquirers send nothing more when a chargeback simply stands. */
    case Open = 'open';
    /** It ended in your favor, or closed without becoming a chargeback. */
    case Won = 'won';
    /** It ended in the customer's favor, or was accepted or left unanswered. */
    case Lost = 'lost';
    /** A state this SDK version doesn't know. */
    case Unknown = 'unknown';
}
