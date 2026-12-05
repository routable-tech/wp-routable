<?php

declare(strict_types=1);

namespace Routable\Service;

use Routable\Enum\EventType;
use Routable\Exception\ApiException;
use Routable\Exception\AuthenticationException;
use Routable\Exception\InvalidArgumentException;
use Routable\Exception\InvalidRequestException;
use Routable\Exception\NotFoundException;
use Routable\Exception\PermissionException;
use Routable\Exception\RateLimitException;
use Routable\Exception\TransportException;
use Routable\Exception\UnexpectedValueException;
use Routable\Resource\Collection;
use Routable\Resource\Event;
use Routable\Resource\WebhookDelivery;

/**
 * Events: what happened in your account, as sent to your webhook endpoints, and where each was delivered.
 *
 * Reached as `$routable->events`. Needs a key with `developers:read`. Useful to catch up after downtime (list
 * since a time, by type or by object) or to check the latest state behind a webhook you received.
 *
 * Every method can also throw {@see AuthenticationException} (bad key), {@see PermissionException} (key lacks the
 * permission, or IP not allowed), {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class EventService extends AbstractService
{
    /**
     * Lists events, newest first (`GET /events`).
     *
     * ```php
     * foreach ($routable->events->list(['object_id' => 'pay_…'])->autoPaging() as $event) { ... }
     * ```
     *
     * @param array{
     *     limit?: int,
     *     starting_after?: string,
     *     type?: EventType|string|null,
     *     object_id?: string|null,
     *     from?: \DateTimeInterface|string|null,
     *     to?: \DateTimeInterface|string|null,
     * } $params Filters, all optional:
     *   - `limit`: 1 to 100 per page (default 20). `starting_after`: an event ID, the cursor; set for you when paging.
     *   - `type`: of this event type. `object_id`: about this payment, refund, customer or card (≤ 64).
     *   - `from` / `to`: created at or after / before (dates are sent as UTC); `to` after `from`.
     *
     * @return Collection<Event>
     *
     * @throws InvalidRequestException A bad filter, named in `param`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A value that can't go in a query string; nothing was sent.
     */
    public function list(array $params = []): Collection
    {
        return $this->collection('/events', $params, self::event(...), static fn(Event $event): string => $event->id);
    }

    /**
     * Retrieves an event, as it was sent (`GET /events/{id}`).
     *
     * `dataObject` is the object as it was when the event happened; fetch the object itself for its latest state.
     *
     * @param string $id `evt_…`, e.g. a webhook's `$event->id` or `Webhook-Id` header.
     *
     * @throws NotFoundException No such event in this account and environment.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function retrieve(string $id): Event
    {
        return self::event($this->request('GET', '/events/' . self::segment($id)));
    }

    /**
     * Lists an event's deliveries, one per endpoint it was sent to, newest first (`GET /events/{id}/deliveries`);
     * never more than one page.
     *
     * @param string $id `evt_…`.
     *
     * @return Collection<WebhookDelivery>
     *
     * @throws NotFoundException No such event.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function listDeliveries(string $id): Collection
    {
        return $this->collection(
            '/events/' . self::segment($id) . '/deliveries',
            [],
            WebhookDelivery::fromArray(...),
            static fn(WebhookDelivery $delivery): string => $delivery->id,
        );
    }

    /**
     * {@see Event::fromArray()}, whose errors (plain `\UnexpectedValueException`s, as for webhook payloads) become
     * the SDK's {@see UnexpectedValueException} like every other unreadable response.
     *
     * @param array<string, mixed> $data
     *
     * @throws UnexpectedValueException
     */
    private static function event(array $data): Event
    {
        try {
            return Event::fromArray($data);
        } catch (UnexpectedValueException $e) {
            throw $e;
        } catch (\UnexpectedValueException $e) {
            throw new UnexpectedValueException($e->getMessage(), null, $e);
        }
    }
}
