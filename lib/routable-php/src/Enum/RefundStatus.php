<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Where a refund is. Terminal: `Succeeded`, `Failed`.
 */
enum RefundStatus: string implements ApiEnum
{
    use UnknownFallback;

    /** Sent to the acquirer, waiting for its answer. On a timeout it stays `pending` (never sent twice). */
    case Pending = 'pending';
    /** The acquirer refunded it; the payment's `amountRefunded` and status now include it. */
    case Succeeded = 'succeeded';
    /** The acquirer refused it; see `failureCode`. Nothing was refunded. */
    case Failed = 'failed';
    /** A status this SDK version doesn't know. */
    case Unknown = 'unknown';
}
