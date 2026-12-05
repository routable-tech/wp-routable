<?php

declare(strict_types=1);

namespace Routable\Service;

use Routable\Enum\RefundReason;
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
use Routable\Resource\Refund;

/**
 * Refunds of payments that succeeded.
 *
 * Reached as `$routable->refunds`. Needs a key with `payments:write` to create, and `payments:read` to retrieve and
 * list.
 *
 * Every method can also throw {@see AuthenticationException} (bad key), {@see PermissionException} (key lacks the
 * permission, or IP not allowed), {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class RefundService extends AbstractService
{
    /**
     * Refunds a payment that succeeded, in full or in part (`POST /refunds`), on the MID that approved it (never
     * another). Answers the refund `pending` (HTTP 202); it ends `succeeded` or `failed`, told by the
     * `refund.succeeded` / `refund.failed` webhooks. Pending refunds count against what's left, so refunds never add
     * up to more than was captured.
     *
     * Store the idempotency key with your refund request and pass the same one if you retry the call later: the API
     * then returns the first refund instead of making another.
     *
     * @param array{
     *     payment_id: string,
     *     amount?: int,
     *     reason?: RefundReason|'requested_by_customer'|'duplicate'|'fraudulent'|'other',
     *     metadata?: array<string, string>,
     * } $params The refund, as `CreateRefundRequest`:
     *   - `payment_id`: the payment (`pay_…`), which must have succeeded.
     *   - `amount`: minor units; defaults to what's left to refund.
     *   - `reason`, `metadata` (≤ 50 keys; never card data).
     * @param string|null $idempotencyKey 8 to 255 visible ASCII characters; null makes one (reused across retries).
     *
     * @throws NotFoundException       `resource_missing` (`param` `payment_id`): no such payment on this account.
     * @throws ConflictException       `payment_unexpected_state`: the payment hasn't succeeded (unpaid, uncaptured,
     *                                 failed, canceled); `payment_already_refunded`: nothing left to refund,
     *                                 counting pending refunds.
     * @throws InvalidRequestException A malformed body (400), or `invalid_amount`, `amount_too_large` (more than is
     *                                 left), `invalid_reason`, `invalid_metadata` (422).
     * @throws IdempotencyException    `idempotency_key_reused`: the key was used for a different request.
     * @throws ApiException            Any other API error.
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A malformed idempotency key or unencodable params; nothing was sent.
     */
    public function create(array $params, ?string $idempotencyKey = null): Refund
    {
        return Refund::fromArray($this->request('POST', '/refunds', body: $params, idempotencyKey: $idempotencyKey));
    }

    /**
     * Retrieves a refund (`GET /refunds/{id}`).
     *
     * @param string $id `re_…`.
     *
     * @throws NotFoundException No such refund in this account and environment.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function retrieve(string $id): Refund
    {
        return Refund::fromArray($this->request('GET', '/refunds/' . self::segment($id)));
    }

    /**
     * Lists refunds, newest first (`GET /refunds`).
     *
     * ```php
     * foreach ($routable->refunds->list(['payment_id' => 'pay_…'])->autoPaging() as $refund) { ... }
     * ```
     *
     * @param array{
     *     limit?: int,
     *     starting_after?: string,
     *     payment_id?: string,
     * } $params Filters, all optional:
     *   - `limit`: 1 to 100 per page (default 20). `starting_after`: a refund ID, the cursor; set for you when paging.
     *   - `payment_id`: only this payment's refunds (`pay_…`).
     *
     * @return Collection<Refund>
     *
     * @throws InvalidRequestException A bad `limit` or `payment_id`, or an unknown `starting_after`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A value that can't go in a query string; nothing was sent.
     */
    public function list(array $params = []): Collection
    {
        return $this->collection('/refunds', $params, Refund::fromArray(...), static fn(Refund $refund): string => $refund->id);
    }
}
