<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * How a routing rule picks among its candidate MIDs.
 */
enum RoutingStrategy: string implements ApiEnum
{
    use UnknownFallback;

    /** In the order listed. */
    case Priority = 'priority';
    /** By weight: each MID's `weight` (adding up to 100) is its share of payments. */
    case Weighted = 'weighted';
    /** A value this SDK version doesn't know. */
    case Unknown = 'unknown';
}
