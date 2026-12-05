<?php

declare(strict_types=1);

namespace Routable\Http;

use Routable\Exception\TransportException;

/**
 * Sends the SDK's HTTP requests. The default is {@see CurlHttpClient}; {@see Psr18HttpClient} wraps any PSR-18
 * client. Implement it to send requests some other way (e.g. WordPress's `wp_remote_request`, see the README).
 *
 * Contract:
 * - Return every response the server sends, whatever its status (4xx and 5xx included): the SDK maps error
 *   statuses to exceptions and decides what to retry.
 * - Don't follow redirects and don't retry: the SDK retries itself, with the same idempotency key.
 * - Throw {@see TransportException} when no response was received (DNS, connection, TLS, timeout).
 * - Verify TLS certificates.
 */
interface HttpClient
{
    /**
     * @throws TransportException When no HTTP response was received.
     */
    public function send(Request $request): Response;
}
