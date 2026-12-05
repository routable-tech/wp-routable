<?php

declare(strict_types=1);

namespace Routable\Service;

use Routable\Enum\EventType;
use Routable\Enum\WebhookDeliveryStatus;
use Routable\Enum\WebhookEndpointStatus;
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
use Routable\Resource\Collection;
use Routable\Resource\WebhookDelivery;
use Routable\Resource\WebhookEndpoint;

/**
 * Webhook endpoints: the URLs events are sent to, their signing secrets, and the deliveries made to each.
 *
 * Reached as `$routable->webhookEndpoints`. Needs a key with `developers:write` to create, update, delete and roll
 * secrets, and `developers:read` to retrieve and list. Up to 16 endpoints per account and environment.
 *
 * Every method can also throw {@see AuthenticationException} (bad key), {@see PermissionException} (key lacks the
 * permission, or IP not allowed), {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class WebhookEndpointService extends AbstractService
{
    /**
     * Creates a webhook endpoint (`POST /webhook-endpoints`).
     *
     * The returned endpoint's `secret` (`whsec_…`) is shown only here (and by {@see self::rollSecret()}): store it
     * then, and verify every delivery with {@see \Routable\Webhook::constructEvent()}.
     *
     * @param array{
     *     url: string,
     *     enabled_events: non-empty-list<EventType|string>,
     *     description?: string,
     * } $params The endpoint, as `CreateWebhookEndpointRequest`:
     *   - `url`: HTTPS only, on a public host (not localhost or a private, loopback or link-local address); ≤ 2048.
     *   - `enabled_events`: `['*']` for every event, including ones added later; otherwise event types
     *     ({@see EventType} or their values). `*` can't be mixed with types.
     *   - `description`: ≤ 200 characters.
     * @param string|null $idempotencyKey 8 to 255 visible ASCII characters; null makes one.
     *
     * @throws InvalidRequestException A bad `url` or `enabled_events`, named in `param`, or the endpoint limit
     *                                 reached.
     * @throws IdempotencyException    `idempotency_key_reused`: the key was used for a different request.
     * @throws ConflictException       The same key is still being processed.
     * @throws ApiException            Any other API error.
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A malformed idempotency key or unencodable params; nothing was sent.
     */
    public function create(array $params, ?string $idempotencyKey = null): WebhookEndpoint
    {
        return WebhookEndpoint::fromArray($this->request('POST', '/webhook-endpoints', body: $params, idempotencyKey: $idempotencyKey));
    }

    /**
     * Lists every webhook endpoint (`GET /webhook-endpoints`); always one page. `secret` is never included.
     *
     * @return Collection<WebhookEndpoint>
     *
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException
     */
    public function list(): Collection
    {
        return $this->collection('/webhook-endpoints', [], WebhookEndpoint::fromArray(...), static fn(WebhookEndpoint $endpoint): string => $endpoint->id);
    }

    /**
     * Retrieves a webhook endpoint (`GET /webhook-endpoints/{id}`). `secret` is never included.
     *
     * @param string $id `we_…`.
     *
     * @throws NotFoundException No such endpoint in this account and environment.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function retrieve(string $id): WebhookEndpoint
    {
        return WebhookEndpoint::fromArray($this->request('GET', '/webhook-endpoints/' . self::segment($id)));
    }

    /**
     * Changes a webhook endpoint's URL, events, description or status (`PATCH /webhook-endpoints/{id}`).
     *
     * Only the fields sent change. The signing secret stays the same when the URL changes. `disabled` stops
     * deliveries without deleting the endpoint; `enabled` turns it back on. `secret` is not included.
     *
     * @param string $id `we_…`.
     * @param array{
     *     url?: string,
     *     enabled_events?: non-empty-list<EventType|string>,
     *     description?: string,
     *     status?: WebhookEndpointStatus|'enabled'|'disabled',
     * } $params At least one field; the same rules as on {@see self::create()}.
     *
     * @throws InvalidRequestException A bad field, named in `param`.
     * @throws NotFoundException       No such endpoint.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or unencodable params; nothing was sent.
     */
    public function update(string $id, array $params): WebhookEndpoint
    {
        return WebhookEndpoint::fromArray($this->request('PATCH', '/webhook-endpoints/' . self::segment($id), body: $params));
    }

    /**
     * Deletes a webhook endpoint (`DELETE /webhook-endpoints/{id}`). Its deliveries get no more tries.
     *
     * @param string $id `we_…`.
     *
     * @throws NotFoundException No such endpoint.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function delete(string $id): void
    {
        $this->request('DELETE', '/webhook-endpoints/' . self::segment($id));
    }

    /**
     * Rolls an endpoint's signing secret (`POST /webhook-endpoints/{id}/roll-secret`).
     *
     * The new `secret` is returned only here. For 24 hours every delivery carries two signatures (new and old),
     * so either secret verifies; deploy the new one within that time. After 24 hours only the new one signs.
     *
     * @param string      $id             `we_…`.
     * @param string|null $idempotencyKey 8 to 255 visible ASCII characters; null makes one.
     *
     * @throws NotFoundException    No such endpoint.
     * @throws IdempotencyException `idempotency_key_reused`.
     * @throws ConflictException    The same key is still being processed.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or malformed idempotency key; nothing was sent.
     */
    public function rollSecret(string $id, ?string $idempotencyKey = null): WebhookEndpoint
    {
        return WebhookEndpoint::fromArray($this->request(
            'POST',
            '/webhook-endpoints/' . self::segment($id) . '/roll-secret',
            idempotencyKey: $idempotencyKey,
        ));
    }

    /**
     * Lists an endpoint's deliveries, newest first (`GET /webhook-endpoints/{id}/deliveries`): one per event sent
     * to it, through all its tries. Kept for 30 days by default. Fetch a delivery's tries with
     * {@see WebhookDeliveryService::retrieve()}.
     *
     * ```php
     * foreach ($routable->webhookEndpoints->listDeliveries('we_…', ['status' => WebhookDeliveryStatus::Failed])->autoPaging() as $delivery) {
     *     $routable->webhookDeliveries->resend($delivery->id);
     * }
     * ```
     *
     * @param string $id `we_…`.
     * @param array{
     *     status?: WebhookDeliveryStatus|'pending'|'succeeded'|'retrying'|'failed'|null,
     *     type?: EventType|string|null,
     *     limit?: int,
     *     starting_after?: string,
     * } $params Filters, all optional:
     *   - `status`: the deliveries in this status. `type`: of this event type.
     *   - `limit`: 1 to 100 per page (default 20). `starting_after`: a delivery ID, the cursor; set for you when
     *     paging.
     *
     * @return Collection<WebhookDelivery>
     *
     * @throws InvalidRequestException A bad filter, named in `param`.
     * @throws NotFoundException       No such endpoint.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID, or a value that can't go in a query string; nothing was sent.
     */
    public function listDeliveries(string $id, array $params = []): Collection
    {
        return $this->collection(
            '/webhook-endpoints/' . self::segment($id) . '/deliveries',
            $params,
            WebhookDelivery::fromArray(...),
            static fn(WebhookDelivery $delivery): string => $delivery->id,
        );
    }
}
