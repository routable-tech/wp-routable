<?php

declare(strict_types=1);

namespace Routable\Service;

use Routable\Enum\DisputeState;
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
use Routable\Resource\Dispute;

/**
 * Where a payment's chargebacks stand, read only: you respond in your acquirer's own dashboard.
 *
 * Reached as `$routable->disputes`. Needs a key with `payments:read`.
 *
 * Every method can also throw {@see AuthenticationException} (bad key), {@see PermissionException} (key lacks the
 * permission, or IP not allowed), {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class DisputeService extends AbstractService
{
    /**
     * Retrieves a dispute (`GET /disputes/{id}`).
     *
     * @param string $id `dp_…`.
     *
     * @throws NotFoundException No such dispute in this account and environment.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function retrieve(string $id): Dispute
    {
        return Dispute::fromArray($this->request('GET', '/disputes/' . self::segment($id)));
    }

    /**
     * Lists disputes, newest first by when each opened (`GET /disputes`).
     *
     * ```php
     * foreach ($routable->disputes->list(['state' => 'open'])->autoPaging() as $dispute) { ... }
     * ```
     *
     * @param array{
     *     limit?: int,
     *     starting_after?: string,
     *     state?: DisputeState|string,
     *     mid?: string,
     *     q?: string,
     *     opened_gte?: string,
     *     opened_lt?: string,
     * } $params Filters, all optional:
     *   - `limit`: 1 to 100 per page (default 20). `starting_after`: a dispute ID, the cursor; set for you when paging.
     *   - `state`: `open`, `won`, `lost`, or several separated by commas.
     *   - `mid`: only this MID's. `q`: a dispute or payment ID.
     *   - `opened_gte`, `opened_lt`: RFC 3339 date-times.
     *
     * @return Collection<Dispute>
     *
     * @throws InvalidRequestException A bad filter, or an unknown `starting_after`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A value that can't go in a query string; nothing was sent.
     */
    public function list(array $params = []): Collection
    {
        return $this->collection('/disputes', $params, Dispute::fromArray(...), static fn(Dispute $dispute): string => $dispute->id);
    }
}
