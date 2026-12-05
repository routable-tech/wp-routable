<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Whether a webhook endpoint receives events.
 */
enum WebhookEndpointStatus: string implements ApiEnum
{
    use UnknownFallback;

    case Enabled = 'enabled';
    /** No deliveries are made; set by you, or by Routable after the endpoint kept failing (3 days by default). */
    case Disabled = 'disabled';
    /** A status this SDK version doesn't know. */
    case Unknown = 'unknown';
}
