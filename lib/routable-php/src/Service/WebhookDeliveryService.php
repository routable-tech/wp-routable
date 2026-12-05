<?php

declare(strict_types=1);

namespace Routable\Service;

use Routable\Exception\ApiException;
use Routable\Exception\AuthenticationException;
use Routable\Exception\ConflictException;
use Routable\Exception\IdempotencyException;
use Routable\Exception\InvalidArgumentException;
use Routable\Exception\InvalidRequestException;
use Routable\Exception\NotFoundException;
use Routable\Exception\PermissionException;
use Routable\Exception\RateLimitException;
use Routable\Exception\TransportException;
use Routable\Exception\UnexpectedValueException;
use Routable\Resource\WebhookDelivery;

/**
 * Webhook deliveries: one event sent to one endpoint, with each try, and resending it.
 *
 * Reached as `$routable->webhookDeliveries`. List them per endpoint with
 * {@see WebhookEndpointService::listDeliveries()} or per event with {@see EventService::listDeliveries()}. Needs a
 * key with `developers:read` to retrieve and `developers:write` to resend.
 *
 * Every method can also throw {@see AuthenticationException} (bad key), {@see PermissionException} (key lacks the
 * permission, or IP not allowed), {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class WebhookDeliveryService extends AbstractService
{
    /**
     * Retrieves a delivery with each of its tries, oldest first, in `attemptList`
     * (`GET /webhook-deliveries/{id}`): what was sent, and what your endpoint answered or why it didn't.
     *
     * @param string $id `whd_…`.
     *
     * @throws NotFoundException No such delivery in this account and environment.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function retrieve(string $id): WebhookDelivery
    {
        return WebhookDelivery::fromArray($this->request('GET', '/webhook-deliveries/' . self::segment($id)));
    }

    /**
     * Sends a delivery again, at once (`POST /webhook-deliveries/{id}/resend`), whatever its status and even to a
     * disabled endpoint. Answers the delivery as queued (HTTP 202; `attemptList` empty).
     *
     * The try is signed afresh and carries the same event, with the same `Webhook-Id`. One that works ends any
     * retries; one that fails leaves a scheduled retry where it was.
     *
     * @param string      $id             `whd_…`.
     * @param string|null $idempotencyKey 8 to 255 visible ASCII characters; null makes one.
     *
     * @throws InvalidRequestException `test_delivery` (test webhooks can't be resent) or `endpoint_deleted` (the
     *                                 endpoint is gone), in `errorCode`.
     * @throws NotFoundException       No such delivery.
     * @throws IdempotencyException    `idempotency_key_reused`.
     * @throws ConflictException       The same key is still being processed.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or malformed idempotency key; nothing was sent.
     */
    public function resend(string $id, ?string $idempotencyKey = null): WebhookDelivery
    {
        return WebhookDelivery::fromArray($this->request(
            'POST',
            '/webhook-deliveries/' . self::segment($id) . '/resend',
            idempotencyKey: $idempotencyKey,
        ));
    }
}
