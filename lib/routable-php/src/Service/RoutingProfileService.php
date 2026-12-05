<?php

declare(strict_types=1);

namespace Routable\Service;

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
use Routable\Resource\RoutingProfile;

/**
 * Routing profiles, read only: they're set up in the dashboard (Routing). Read them for the `routing_profile` a
 * payment names.
 *
 * Reached as `$routable->routingProfiles`. Needs a key with `routing:read`.
 *
 * Every method can also throw {@see AuthenticationException} (bad key), {@see PermissionException} (key lacks the
 * permission, or IP not allowed), {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class RoutingProfileService extends AbstractService
{
    /**
     * Retrieves a routing profile (`GET /routing-profiles/{routing_profile_id}`).
     *
     * @param string $id `rp_…`.
     *
     * @throws NotFoundException No such profile in this account and environment.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function retrieve(string $id): RoutingProfile
    {
        return RoutingProfile::fromArray($this->request('GET', '/routing-profiles/' . self::segment($id)));
    }

    /**
     * Lists routing profiles, newest first (`GET /routing-profiles`).
     *
     * ```php
     * foreach ($routable->routingProfiles->list()->autoPaging() as $profile) { ... }
     * ```
     *
     * @param array{
     *     limit?: int,
     *     starting_after?: string,
     * } $params `limit`: 1 to 100 per page (default 20). `starting_after`: a profile ID, the cursor; set for you
     *           when paging.
     *
     * @return Collection<RoutingProfile>
     *
     * @throws InvalidRequestException A bad `limit`, or an unknown `starting_after`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A value that can't go in a query string; nothing was sent.
     */
    public function list(array $params = []): Collection
    {
        return $this->collection('/routing-profiles', $params, RoutingProfile::fromArray(...), static fn(RoutingProfile $profile): string => $profile->id);
    }
}
