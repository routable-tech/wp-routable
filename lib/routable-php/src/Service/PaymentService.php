<?php

declare(strict_types=1);

namespace Routable\Service;

use Routable\Enum\CaptureMode;
use Routable\Enum\CardUsage;
use Routable\Enum\MitReason;
use Routable\Enum\PaymentStatus;
use Routable\Enum\PaymentType;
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
use Routable\Resource\Payment;

/**
 * Payments: hosted checkout payments and charges on saved cards, their capture and cancel.
 *
 * Reached as `$routable->payments`. Needs a key with `payments:write` to create, capture and cancel, and
 * `payments:read` to retrieve and list.
 *
 * Reference example for services: one method per API operation (named after its `operationId`: `createPayment` →
 * `create`), params as documented array shapes, enums accepted wherever the API takes their value, an optional
 * `$idempotencyKey` last on every `POST`, and a resource (or {@see Collection}) returned.
 *
 * Every method can also throw {@see AuthenticationException} (bad key), {@see PermissionException} (key lacks the
 * permission, or IP not allowed), {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class PaymentService extends AbstractService
{
    /**
     * Creates a payment (`POST /payments`).
     *
     * - **Hosted payment** (no `card_token`): created in `requires_payment_method` (HTTP 201). Redirect the customer
     *   to `$payment->checkout->url` straight away: it's returned only here (and on replays with the same key).
     * - **Card-token payment** (`card_token: "tok_…"` + `type`): charges a saved card now, no CVC. Answers
     *   `processing` (202) and the outcome comes by webhook, or with `sync: true` waits up to 25 s for it (200). A
     *   decline is final; check `$payment->decline->advice` before retrying.
     * - **Card-fields payment** (`card_token: "otok_…"`, no `type`): charges the card the customer typed in the card
     *   fields on your page (`createToken()` in `elements.js`). Pro only. `return_url` is required; send `sync: true`.
     *   The token works once and for 30 minutes. `requires_action`: redirect the customer to
     *   `$payment->nextAction->url`; they come back to `return_url?payment_id=pay_…`. A decline is final: get a new
     *   token and create a new payment.
     *
     * Store the idempotency key with your order and pass the same one if you retry the call later: the API then
     * returns the first payment instead of creating another. Without one, the SDK makes one (reused across its own
     * retries).
     *
     * @param array{
     *     amount: int,
     *     currency: string,
     *     customer?: array{
     *         id?: string,
     *         email?: string,
     *         name?: string,
     *         phone?: string,
     *         metadata?: array<string, string>,
     *     },
     *     card_token?: string,
     *     type?: PaymentType|'cit'|'mit',
     *     mit_reason?: MitReason|'recurring'|'unscheduled'|'installment',
     *     return_url?: string,
     *     cancel_url?: string,
     *     expires_in?: int,
     *     locale?: string,
     *     save_card?: bool,
     *     card_usage?: CardUsage|'on_session'|'recurring'|'unscheduled'|'installment',
     *     capture_mode?: CaptureMode|'automatic'|'manual',
     *     routing_profile?: string,
     *     checkout_brand?: string,
     *     sync?: bool,
     *     description?: string,
     *     metadata?: array<string, string>,
     *     items?: list<array{name: string, sku?: string|null, quantity: int, unit_amount: int}>,
     * } $params The payment, as `CreatePaymentRequest`:
     *   - `amount`: minor units, 1 to 999999999 (4999 = 49.99). `currency`: ISO 4217, upper case.
     *   - `customer`: `['id' => 'cus_…']` for one of your customers, or a new customer's details with an `email`
     *     (and `name`, `phone`, `metadata`). Leave it out for a guest.
     *   - Card-token payments: `card_token` (`tok_…`) and `type` (`cit` customer present / `mit` merchant-initiated),
     *     `mit_reason` (with `mit`; defaults to the card's usage), `sync`.
     *   - Card-fields payments: `card_token` (`otok_…`), `return_url` (required), `sync`, and `save_card` (needs
     *     `customer`) with `card_usage`. Not taken with an `otok_`: `type`, `mit_reason`, `cancel_url`,
     *     `expires_in`, `locale`, `checkout_brand`.
     *   - Hosted payments: `return_url` (required, https), `cancel_url`, `expires_in` (300–604800 s), `locale`,
     *     `checkout_brand`, `save_card` (needs `customer`) and `card_usage` (with `save_card`; default `unscheduled`).
     *   - Either: `capture_mode` (default `automatic`), `routing_profile`, `description` (≤ 255), `metadata` (≤ 50
     *     keys; never card data), `items` (≤ 50 lines the payment page lists; `quantity × unit_amount` of every line
     *     must add up to `amount`, a discount is a negative `unit_amount`).
     * @param string|null $idempotencyKey 8 to 255 visible ASCII characters, e.g. a UUID stored with your order.
     *
     * @throws InvalidRequestException A malformed (400) or invalid (422) field, named in `param` (an item's as
     *                                 `items[2].quantity`; `items_amount_mismatch` when they don't add up); for card-token
     *                                 payments also `card_not_found`, `card_customer_mismatch`, `card_expired`,
     *                                 `card_usage_mismatch`, `no_stored_credential`, `card_do_not_retry`; for
     *                                 card-fields payments `card_not_found`, `card_token_used` (a payment used it
     *                                 already) and `card_token_expired` (past its 30 minutes), all on `card_token`.
     * @throws PermissionException     `mode_not_supported` (an `otok_` in Lite) or `feature_not_in_plan`.
     * @throws NotFoundException       No such `routing_profile`, `checkout_brand` or `customer.id`.
     * @throws IdempotencyException    `idempotency_key_reused`: the key was used for a different request.
     * @throws ConflictException       The payment was busy (`payment_busy`) past the retries.
     * @throws ApiException            Any other API error.
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A malformed idempotency key or unencodable params; nothing was sent.
     */
    public function create(array $params, ?string $idempotencyKey = null): Payment
    {
        return Payment::fromArray($this->request('POST', '/payments', body: $params, idempotencyKey: $idempotencyKey));
    }

    /**
     * Retrieves a payment with its cards and attempts (`GET /payments/{id}`).
     *
     * `checkout->url` and `clientSecret` are never returned here: they're shown once, on create.
     *
     * @param string $id `pay_…`.
     *
     * @throws NotFoundException No such payment in this account and environment.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function retrieve(string $id): Payment
    {
        return Payment::fromArray($this->request('GET', '/payments/' . self::segment($id)));
    }

    /**
     * Lists payments, newest first (`GET /payments`).
     *
     * ```php
     * foreach ($routable->payments->list(['customer' => 'cus_…'])->autoPaging() as $payment) { ... }
     * ```
     *
     * @param array{
     *     limit?: int,
     *     starting_after?: string,
     *     status?: PaymentStatus|string,
     *     customer?: string,
     *     checkout_brand?: string,
     *     payment_link?: string,
     *     created_gte?: \DateTimeInterface|string,
     *     created_lt?: \DateTimeInterface|string,
     * } $params Filters, all optional:
     *   - `limit`: 1 to 100 per page (default 20). `starting_after`: a payment ID, the cursor; set for you when paging.
     *   - `status`, `customer` (`cus_…`), `checkout_brand` (`cb_…`), `payment_link` (`plink_…`: the payments
     *     customers made from that link).
     *   - `created_gte` / `created_lt`: created at or after / before (dates are sent as UTC).
     *
     * @return Collection<Payment>
     *
     * @throws InvalidRequestException A bad `limit`, `status` or date, or an unknown `starting_after`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A value that can't go in a query string; nothing was sent.
     */
    public function list(array $params = []): Collection
    {
        return $this->collection('/payments', $params, Payment::fromArray(...), static fn(Payment $payment): string => $payment->id);
    }

    /**
     * Captures a payment authorized with `capture_mode: manual` (`POST /payments/{id}/capture`), on the MID that
     * approved it (never cascades). One capture per payment; a partial capture releases the rest of the hold.
     *
     * Answers HTTP 202: the payment still `requires_capture`, with `pendingOperation` set. Approved, it ends
     * `succeeded` and `payment.captured` is sent; declined, it stays `requires_capture` with `lastOperationError`
     * set and `payment.capture_failed` is sent (capture again or cancel).
     *
     * @param string      $id             `pay_…`, in `requires_capture`.
     * @param int|null    $amount         A partial capture, in minor units, from 1 to the payment's amount; null
     *                                    captures the full authorized amount.
     * @param string|null $idempotencyKey 8 to 255 visible ASCII characters; null makes one.
     *
     * @throws ConflictException       `payment_unexpected_state`: the payment isn't `requires_capture`;
     *                                 `operation_in_progress`: a capture or cancel is already on its way.
     * @throws InvalidRequestException `invalid_amount` (`param: amount`).
     * @throws NotFoundException       No such payment.
     * @throws IdempotencyException    `idempotency_key_reused`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or malformed idempotency key; nothing was sent.
     */
    public function capture(string $id, ?int $amount = null, ?string $idempotencyKey = null): Payment
    {
        return Payment::fromArray($this->request(
            'POST',
            '/payments/' . self::segment($id) . '/capture',
            body: $amount === null ? null : ['amount' => $amount],
            idempotencyKey: $idempotencyKey,
        ));
    }

    /**
     * Cancels an unpaid payment or voids an authorization (`POST /payments/{id}/cancel`). Answers HTTP 202.
     *
     * - `requires_payment_method`: the payment link stops working at once; the payment comes back `canceled` with
     *   `cancellation_reason: link_canceled`.
     * - `requires_capture`: the payment comes back still `requires_capture` with a `cancel` `pendingOperation`, and
     *   the authorization is voided on the approving MID. Approved, it ends `canceled` (`requested_by_merchant`) and
     *   `payment.canceled` is sent; declined, it stays `requires_capture` with `lastOperationError` set and
     *   `payment.cancel_failed` is sent.
     *
     * @param string      $id             `pay_…`.
     * @param string|null $idempotencyKey 8 to 255 visible ASCII characters; null makes one.
     *
     * @throws ConflictException    `payment_unexpected_state`: any other status; `operation_in_progress`: a capture
     *                              or cancel is already on its way.
     * @throws NotFoundException    No such payment.
     * @throws IdempotencyException `idempotency_key_reused`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or malformed idempotency key; nothing was sent.
     */
    public function cancel(string $id, ?string $idempotencyKey = null): Payment
    {
        return Payment::fromArray($this->request(
            'POST',
            '/payments/' . self::segment($id) . '/cancel',
            idempotencyKey: $idempotencyKey,
        ));
    }
}
