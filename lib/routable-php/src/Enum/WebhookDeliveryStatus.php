<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Where a webhook delivery (one event sent to one endpoint) is. Any of them can be resent.
 */
enum WebhookDeliveryStatus: string implements ApiEnum
{
    use UnknownFallback;

    /** Its first try is queued. */
    case Pending = 'pending';
    /** Its last try got a 2xx. */
    case Succeeded = 'succeeded';
    /** A retry is scheduled for `nextAttemptAt`. */
    case Retrying = 'retrying';
    /** No more tries will be made: out of retries, a test that failed, or its endpoint was turned off or deleted. */
    case Failed = 'failed';
    /** A status this SDK version doesn't know. */
    case Unknown = 'unknown';
}
