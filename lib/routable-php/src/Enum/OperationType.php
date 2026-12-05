<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * A capture or cancel of a `requires_capture` payment, on {@see \Routable\Resource\PendingOperation} and
 * {@see \Routable\Resource\OperationError}.
 */
enum OperationType: string implements ApiEnum
{
    use UnknownFallback;

    /** A capture of the authorization. */
    case Capture = 'capture';
    /** A void of the authorization. */
    case Cancel = 'cancel';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
