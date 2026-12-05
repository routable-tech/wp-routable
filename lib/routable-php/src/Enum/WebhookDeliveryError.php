<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Why a webhook try got no answer from the endpoint.
 */
enum WebhookDeliveryError: string implements ApiEnum
{
    use UnknownFallback;

    /** The endpoint didn't answer within 10 seconds. */
    case Timeout = 'timeout';
    /** The endpoint's host name didn't resolve. */
    case Dns = 'dns';
    /** The host name resolved to a private or reserved address, which Routable never calls. */
    case BlockedAddress = 'blocked_address';
    /** The TLS handshake failed (e.g. an invalid or expired certificate). */
    case Tls = 'tls';
    /** The connection was refused or dropped. */
    case Connection = 'connection';
    /** An error this SDK version doesn't know. */
    case Unknown = 'unknown';
}
