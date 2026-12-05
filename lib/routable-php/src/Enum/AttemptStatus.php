<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * The state of one try of a card on one MID.
 */
enum AttemptStatus: string implements ApiEnum
{
    use UnknownFallback;

    case Pending = 'pending';
    case Sent = 'sent';
    /** The acquirer asked for 3-D Secure; the customer is on its page. */
    case RequiresAction = 'requires_action';
    /** The customer is back from 3-D Secure; the same acquirer is finishing the authorization. */
    case Authenticating = 'authenticating';
    case Approved = 'approved';
    case Declined = 'declined';
    case Error = 'error';
    case Reversed = 'reversed';
    /** The acquirer's answer is unknown (e.g. a timeout), or a status this SDK version doesn't know. */
    case Unknown = 'unknown';
}
