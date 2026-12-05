<?php

declare(strict_types=1);

namespace Routable\Service;

use Routable\Enum\PaymentLinkStatus;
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
use Routable\Resource\PaymentLink;
use Routable\Resource\PaymentLinkPayment;

/**
 * Payment links: URLs you share with customers to pay a fixed amount on the hosted payment page.
 *
 * Reached as `$routable->paymentLinks`. Needs a key with `payment_links:write` to create and deactivate, and
 * `payment_links:read` to retrieve and list (links and their payments), and the payment links feature on your plan
 * (else {@see PermissionException}).
 *
 * Every method can also throw {@see AuthenticationException} (bad key), {@see PermissionException} (key lacks the
 * permission, or IP not allowed), {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class PaymentLinkService extends AbstractService
{
    /**
     * Creates a payment link (`POST /payment-links`). Answers HTTP 201 with the link `active`.
     *
     * Share `$link->url`: anyone with it can pay, so share it as you would an invoice. No payment exists until a
     * customer opens it; each payment is a hosted payment with `payment_link` set, and sends the usual payment
     * webhooks.
     *
     * - **Single-use** (the default): one payment at a time. Everyone who opens the link gets the same payment while
     *   it waits for a card, so it can't be paid twice. If it ends unpaid (declined, expired), the next customer gets
     *   a new one. Once one is paid the link is `paid`.
     * - **Reusable** (`reusable: true`): every customer who opens it gets a payment of their own, lasting the brand's
     *   link time (30 minutes without a brand) but never past the link's `expiresAt`. It stays `active` until it
     *   expires or you deactivate it.
     *
     * ```php
     * $link = $routable->paymentLinks->create(['amount' => 4999, 'currency' => 'EUR', 'description' => 'Invoice INV-1001']);
     * sendInvoiceEmail($customerEmail, $link->url);
     * ```
     *
     * @param array{
     *     amount: int,
     *     currency: string,
     *     description?: string,
     *     reusable?: bool,
     *     expires_in?: int,
     *     expires?: bool,
     *     routing_profile?: string,
     *     checkout_brand?: string,
     * } $params The link, as `CreatePaymentLinkRequest`:
     *   - `amount`: in minor units of `currency` (ISO 4217).
     *   - `description`: ≤ 255 characters, shown to the customer and kept on each payment. Never card data.
     *   - `reusable`: a payment for every customer who opens it, rather than one in all (default false).
     *   - `expires_in`: seconds the link lasts, from 300 to the longest your platform allows (30 days by default);
     *     7 days when left out. Not taken with `expires` false.
     *   - `expires`: false for a link that never expires (`expiresAt` is null): it lasts until it's paid (single-use)
     *     or you deactivate it. Not taken with `expires_in`.
     *   - `checkout_brand` (`cb_…`), else your default brand; `routing_profile` (`rp_…`), else the brand's, else
     *     your default profile.
     * @param string|null $idempotencyKey 8 to 255 visible ASCII characters; null makes one.
     *
     * @throws InvalidRequestException A malformed (400) or invalid (422) field, named in `param`: `invalid_amount`,
     *                                 `invalid_currency`, `invalid_description` or `invalid_expires_in`.
     * @throws NotFoundException       `resource_missing` with `param` `routing_profile` or `checkout_brand`: the
     *                                 account has no such profile or brand.
     * @throws IdempotencyException    `idempotency_key_reused`: the key was used for a different request.
     * @throws ConflictException       The same key is still being processed.
     * @throws ApiException            Any other API error.
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A malformed idempotency key or unencodable params; nothing was sent.
     */
    public function create(array $params, ?string $idempotencyKey = null): PaymentLink
    {
        return PaymentLink::fromArray($this->request('POST', '/payment-links', body: $params, idempotencyKey: $idempotencyKey));
    }

    /**
     * Lists payment links, newest first (`GET /payment-links`).
     *
     * ```php
     * foreach ($routable->paymentLinks->list(['status' => [PaymentLinkStatus::Active, PaymentLinkStatus::Paid]])->autoPaging() as $link) { ... }
     * ```
     *
     * @param array{
     *     limit?: int,
     *     starting_after?: string,
     *     status?: PaymentLinkStatus|string|list<PaymentLinkStatus|string>|null,
     *     q?: string|null,
     * } $params Filters, all optional:
     *   - `limit`: 1 to 100 per page (default 20). `starting_after`: a link ID, the cursor; set for you when paging.
     *   - `status`: one status, or several (a list, or values separated by commas).
     *   - `q`: ≤ 200 characters; matches a link ID exactly and the description in part.
     *
     * @return Collection<PaymentLink>
     *
     * @throws InvalidRequestException A bad `limit`, `status` or `q`, or an unknown `starting_after`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A value that can't go in a query string; nothing was sent.
     */
    public function list(array $params = []): Collection
    {
        if (\is_array($params['status'] ?? null)) {
            $params['status'] = implode(',', array_map(self::statusValue(...), $params['status']));
        }

        return $this->collection('/payment-links', $params, PaymentLink::fromArray(...), static fn(PaymentLink $link): string => $link->id);
    }

    /**
     * Retrieves a payment link (`GET /payment-links/{payment_link_id}`).
     *
     * @param string $paymentLinkId `plink_…`.
     *
     * @throws NotFoundException No such link in this account and environment.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function retrieve(string $paymentLinkId): PaymentLink
    {
        return PaymentLink::fromArray($this->request('GET', self::path($paymentLinkId)));
    }

    /**
     * Lists the payments made from a link, newest first, in summary (`GET /payment-links/{payment_link_id}/payments`):
     * nothing about who paid. Read one in full with {@see PaymentService::retrieve()}.
     *
     * ```php
     * foreach ($routable->paymentLinks->listPayments('plink_…')->autoPaging() as $payment) {
     *     echo $payment->id, ' ', $payment->status->value, ' ', $payment->card?->last4, PHP_EOL;
     * }
     * ```
     *
     * @param string $paymentLinkId `plink_…`.
     * @param array{
     *     limit?: int,
     *     starting_after?: string,
     * } $params `limit`: 1 to 100 per page (default 20). `starting_after`: a payment ID, the cursor; set for you
     *           when paging.
     *
     * @return Collection<PaymentLinkPayment>
     *
     * @throws NotFoundException       No such link.
     * @throws InvalidRequestException A bad `limit`, or an unknown `starting_after`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or a value that can't go in a query string; nothing was sent.
     */
    public function listPayments(string $paymentLinkId, array $params = []): Collection
    {
        return $this->collection(
            self::path($paymentLinkId) . '/payments',
            $params,
            PaymentLinkPayment::fromArray(...),
            static fn(PaymentLinkPayment $payment): string => $payment->id,
        );
    }

    /**
     * Deactivates an `active` payment link: nobody can open it any more (`POST /payment-links/{payment_link_id}/deactivate`).
     * Irreversible.
     *
     * Its payments still waiting for a card are canceled with it (`payment.canceled`, `cancellation_reason:
     * link_canceled`); one already processing a card, or on a 3-D Secure page, finishes.
     *
     * @param string      $paymentLinkId  `plink_…`.
     * @param string|null $idempotencyKey 8 to 255 visible ASCII characters; null makes one.
     *
     * @throws ConflictException    `payment_link_not_active`: the link is paid, expired or deactivated already.
     * @throws NotFoundException    No such link.
     * @throws IdempotencyException `idempotency_key_reused`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID or malformed idempotency key; nothing was sent.
     */
    public function deactivate(string $paymentLinkId, ?string $idempotencyKey = null): PaymentLink
    {
        return PaymentLink::fromArray($this->request('POST', self::path($paymentLinkId) . '/deactivate', idempotencyKey: $idempotencyKey));
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function path(string $paymentLinkId): string
    {
        return '/payment-links/' . self::segment($paymentLinkId, 'paymentLinkId');
    }

    /**
     * One value of a `status` list.
     *
     * @throws InvalidArgumentException For anything but a {@see PaymentLinkStatus} or a string; nothing is sent.
     */
    private static function statusValue(mixed $status): string
    {
        return match (true) {
            $status instanceof PaymentLinkStatus => $status->value,
            \is_string($status) => $status,
            default => throw new InvalidArgumentException(\sprintf('Query parameter `status` can\'t contain %s.', get_debug_type($status))),
        };
    }
}
