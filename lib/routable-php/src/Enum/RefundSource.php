<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Where a refund was made: through Routable's API or dashboard, or at the acquirer, in its own dashboard (recorded
 * from its webhook, `succeeded` when it arrives).
 */
enum RefundSource: string implements ApiEnum
{
    use UnknownFallback;

    case Api = 'api';
    case Acquirer = 'acquirer';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
