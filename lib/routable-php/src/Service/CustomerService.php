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
use Routable\Resource\Collection;
use Routable\Resource\Customer;
use Routable\Resource\SavedCard;

/**
 * Customers and their saved cards.
 *
 * Reached as `$routable->customers`. Needs a key with `customers:write` to create, update, delete, remove and
 * unblock cards, and `customers:read` to retrieve and list.
 *
 * Every method can also throw {@see AuthenticationException} (bad key), {@see PermissionException} (key lacks the
 * permission, or IP not allowed), {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class CustomerService extends AbstractService
{
    /**
     * Creates a customer (`POST /customers`). Answers HTTP 201.
     *
     * The customer is identified by the `cus_…` ID it comes back with: store it with your user. Customers are never
     * matched by email, so the same email twice makes two customers. Put your own references in `metadata`.
     *
     * @param array{
     *     email?: string,
     *     name?: string,
     *     phone?: string,
     *     metadata?: array<string, string>,
     * } $params The customer, as `CustomerInput`:
     *   - `email` (≤ 254 bytes, one bare address), `name` (≤ 200), `phone` (≤ 32, E.164 recommended).
     *   - `metadata`: ≤ 50 keys, e.g. your own user ID; never card data.
     * @param string|null $idempotencyKey 8 to 255 visible ASCII characters; null makes one.
     *
     * @throws InvalidRequestException A malformed (400) or invalid (422) field, named in `param`; `email_required`
     *                                 when no `email` is sent.
     * @throws IdempotencyException    `idempotency_key_reused`: the key was used for a different request.
     * @throws ApiException            Any other API error.
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A malformed idempotency key or unencodable params; nothing was sent.
     */
    public function create(array $params, ?string $idempotencyKey = null): Customer
    {
        return Customer::fromArray($this->request('POST', '/customers', body: self::body($params), idempotencyKey: $idempotencyKey));
    }

    /**
     * Retrieves a customer (`GET /customers/{customer_id}`). A deleted customer comes back erased, with
     * `deletedAt` set.
     *
     * @param string $customerId `cus_…`.
     *
     * @throws NotFoundException No such customer in this account and environment.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function retrieve(string $customerId): Customer
    {
        return Customer::fromArray($this->request('GET', self::path($customerId)));
    }

    /**
     * Updates a customer (`PATCH /customers/{customer_id}`): only the fields sent change.
     *
     * `''` clears a field; a field left out or null stays as it is. `metadata` replaces the customer's (`[]` clears
     * it).
     *
     * @param string $customerId `cus_…`.
     * @param array{
     *     email?: string|null,
     *     name?: string|null,
     *     phone?: string|null,
     *     metadata?: array<string, string>|null,
     * } $params The fields to change, as `CustomerInput` (limits as on {@see self::create()}).
     *
     * @throws InvalidRequestException A malformed (400) or invalid (422) field.
     * @throws ConflictException       `customer_deleted`.
     * @throws NotFoundException       No such customer.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or unencodable params; nothing was sent.
     */
    public function update(string $customerId, array $params): Customer
    {
        return Customer::fromArray($this->request('PATCH', self::path($customerId), body: self::body($params)));
    }

    /**
     * Deletes a customer (`DELETE /customers/{customer_id}`). Irreversible.
     *
     * Removes it from lists, stops new payments for it, and deletes its saved cards from the vault. Its details,
     * payments and events stay on record.
     *
     * @param string $customerId `cus_…`.
     *
     * @throws ConflictException `customer_deleted`: already deleted.
     * @throws NotFoundException No such customer.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function delete(string $customerId): void
    {
        $this->request('DELETE', self::path($customerId));
    }

    /**
     * Lists customers, newest first; deleted ones aren't listed (`GET /customers`).
     *
     * ```php
     * foreach ($routable->customers->list(['email' => 'ada@example.com'])->autoPaging() as $customer) { ... }
     * ```
     *
     * @param array{
     *     limit?: int,
     *     starting_after?: string,
     *     email?: string,
     * } $params Filters, all optional:
     *   - `limit`: 1 to 100 per page (default 20). `starting_after`: a customer ID, the cursor; set for you when
     *     paging.
     *   - `email`: exact match, case-insensitive.
     *
     * @return Collection<Customer>
     *
     * @throws InvalidRequestException A bad `limit`, or an unknown `starting_after`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A value that can't go in a query string; nothing was sent.
     */
    public function list(array $params = []): Collection
    {
        return $this->collection('/customers', $params, Customer::fromArray(...), static fn(Customer $customer): string => $customer->id);
    }

    /**
     * Lists a customer's saved cards, newest first: `active` and `expired`, not removed ones
     * (`GET /customers/{customer_id}/cards`).
     *
     * @param string $customerId `cus_…`.
     * @param array{
     *     limit?: int,
     *     starting_after?: string,
     * } $params `limit`: 1 to 100 per page (default 20). `starting_after`: a card token, the cursor; set for you
     *           when paging.
     *
     * @return Collection<SavedCard>
     *
     * @throws NotFoundException       No such customer.
     * @throws InvalidRequestException A bad `limit`, or an unknown `starting_after`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or a value that can't go in a query string; nothing was sent.
     */
    public function listCards(string $customerId, array $params = []): Collection
    {
        return $this->collection(self::path($customerId) . '/cards', $params, SavedCard::fromArray(...), static fn(SavedCard $card): string => $card->cardToken);
    }

    /**
     * Retrieves one of a customer's saved cards, `active` or `expired` (`GET /customers/{customer_id}/cards/{card_token}`).
     *
     * @param string $customerId `cus_…`.
     * @param string $cardToken  `tok_…`.
     *
     * @throws NotFoundException No such customer, or the card is removed or another customer's.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or token; nothing was sent.
     */
    public function retrieveCard(string $customerId, string $cardToken): SavedCard
    {
        return SavedCard::fromArray($this->request('GET', self::cardPath($customerId, $cardToken)));
    }

    /**
     * Removes a saved card: detaches it from the customer and deletes it from the vault
     * (`DELETE /customers/{customer_id}/cards/{card_token}`). Irreversible; sends `customer.card_removed`.
     *
     * @param string $customerId `cus_…`.
     * @param string $cardToken  `tok_…`.
     *
     * @throws NotFoundException No such customer or card (or already removed).
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or token; nothing was sent.
     */
    public function removeCard(string $customerId, string $cardToken): void
    {
        $this->request('DELETE', self::cardPath($customerId, $cardToken));
    }

    /**
     * Unblocks a saved card that a `do_not_retry` decline blocked for `mit` payments
     * (`POST /customers/{customer_id}/cards/{card_token}/unblock`). Sends `customer.card_unblocked`.
     *
     * Do it once the customer has sorted the card out with their bank: the card schemes fine merchants who retry
     * such cards. The next `do_not_retry` decline blocks it again.
     *
     * @param string      $customerId     `cus_…`.
     * @param string      $cardToken      `tok_…`.
     * @param string|null $idempotencyKey 8 to 255 visible ASCII characters; null makes one.
     *
     * @throws InvalidRequestException `card_not_blocked`: the card isn't blocked.
     * @throws NotFoundException       No such customer or card.
     * @throws IdempotencyException    `idempotency_key_reused`.
     * @throws ConflictException
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or token, or a malformed idempotency key; nothing was sent.
     */
    public function unblockCard(string $customerId, string $cardToken, ?string $idempotencyKey = null): SavedCard
    {
        return SavedCard::fromArray($this->request(
            'POST',
            self::cardPath($customerId, $cardToken) . '/unblock',
            idempotencyKey: $idempotencyKey,
        ));
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function path(string $customerId): string
    {
        return '/customers/' . self::segment($customerId, 'customerId');
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function cardPath(string $customerId, string $cardToken): string
    {
        return self::path($customerId) . '/cards/' . self::segment($cardToken, 'cardToken');
    }

    /**
     * The request body, with an empty `metadata` sent as the empty object `{}` (which clears it), not `[]`.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private static function body(array $params): array
    {
        if (($params['metadata'] ?? null) === []) {
            $params['metadata'] = new \stdClass();
        }

        return $params;
    }
}
