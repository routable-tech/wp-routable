# Changelog

All notable changes to `routable/routable-php`. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the package uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- `PaymentLink::$expiresAt` is `?\DateTimeImmutable`: null for a link that never expires. Make one with
  `'expires' => false` on `paymentLinks->create()`.
- Error messages and docs call `sk_` keys secret keys rather than API keys. No code names change.
- `PaymentStatus::Declined`: the latest card was declined and another can be tried. `Failed` is now final only.
- `maxCards` and `defaultExpiresIn` moved from `CheckoutBrand` to `RoutingProfile`.
- `Event::$dataObject` is `?array`: null on an event more than 30 days old read from the API, whose object is no
  longer kept. Webhooks always carry it.

### Added

- `EventType::PaymentLatePayment` (`payment.late_payment`): money the gateway reported on an attempt after the payment
  had closed it, sent once per attempt; the attempt's `latePayment` says when, with the gateway's reference.
- `Refund::$decline` (`RefundDecline`: `code`, `message`): what the acquirer said when it declined a refund.
- `$routable->disputes` (`retrieve`, `list`), `Dispute`, `DisputeState`, `Payment::$dispute`, and the events
  `dispute.opened`, `dispute.won` and `dispute.lost`.
- `Connector::Whop`.
- `DeclineCategory::Abandoned` and `FailureCode::Abandoned`: a payment method other than a card that the customer left
  part-way. These were `authentication_failed` (or `soft_decline` when the provider said they cancelled).
- The `subscription.*` event types in `EventType`: `SubscriptionCreated`, `SubscriptionActivated`,
  `SubscriptionTrialEnding`, `SubscriptionUpdated`, `SubscriptionPaused`, `SubscriptionResumed`,
  `SubscriptionChargeSucceeded`, `SubscriptionChargeFailed`, `SubscriptionPastDue`, `SubscriptionRecovered` and
  `SubscriptionCanceled`. Their `dataObject` is the subscription.

- `$routable->account->retrieve()`: the account the key belongs to, as `Account` (`id`, `name`, `mode` as
  `Mode::Pro` or `Mode::Lite`, `livemode`). Any working key may call it, whatever its permissions, so it's how to
  check a key: one that doesn't work throws `AuthenticationException` with the reason in `errorCode`.
- The `logger` option: a `Routable\Log\Logger` told about every attempt of every API call, retries and network
  failures included, as a `LogEvent` (`type`, `method`, `path` without its query string, `attempt`, `status`,
  `durationMs`, `requestId`, `errorType`, `errorCode`, `willRetry`, `body`). Bodies pass through `LogSanitizer`: only
  named safe fields are kept, everything else is `[removed]` at any depth. A logger that throws can't change a call's
  result. See the README's "Logging".

### Changed

- `$routable->customers->delete()` no longer erases personal data. It removes the customer from lists, stops new
  payments for it and deletes its saved cards from the vault; its details, payments and events stay on record, and a
  deleted customer reads with `deletedAt` set and its details kept.
- `PaymentLink::$url` is `https://checkout.<domain>/l/{code}` for a Lite account, and follows the account's mode. A
  link already shared keeps working if the account changes mode. Opening a single-use link after a change of mode
  cancels its payment still waiting for a card (`CancellationReason::LinkCanceled`) and makes a new one in the new
  mode.
- On a Lite payment, `Checkout::$url` is a short URL, `https://checkout.<domain>/c/{code}`, with no secret in it. It
  stops working when the payment ends, or if the account leaves Lite. `Payment::$clientSecret` is filled on a Lite
  payment's create, and null in Pro, whose secret is only in the URL.

### Removed

- `PaymentCard::$integration` and the `CardIntegration` enum: the API no longer says where a card was entered (the
  payment page or the card fields), in payments, events or webhooks.

## [0.1.3] - 2026-11-05

### Added

- Card-fields payments: `$routable->payments->create()` takes a one-time card token from the card fields
  (`card_token: "otok_…"`, no `type`, `return_url` required), in Pro. The token works for one payment and for 30
  minutes; its errors are `card_token_used` and `card_token_expired` (new), and `card_not_found`, on `card_token`.
  See the README's "Card fields (otok_)".
- `NextAction::$url`: where to send the customer for 3-D Secure on a card-fields payment, in the API's own answers
  only (never in events or webhooks); null on hosted payments. Hidden from `var_dump()`/`print_r()`.

### Changed

- `clientSecret` is for the hosted payment page only: the card fields now take your account's public key
  (`pk_…`) instead of a payment's client secret.
- Docs of `Payment`, `PaymentCard`, `Checkout`, `CardIntegration`, `CardSource` and `PaymentType` cover card-fields
  payments: `one_off`, one card, `checkout` with a `returnUrl` and no `url`, cards `Entered` in `Elements`.

## [0.1.2] - 2026-11-05

### Added

- `SkipReason::SameAcquirer`: a MID passed over because the card was already tried at its acquirer and the routing
  profile's cascade skips the same acquirer.
- `items` on `$routable->payments->create()`: the lines the payment page lists under the amount (`name`, `sku`,
  `quantity`, `unit_amount`), adding up to `amount`. `Payment::$items` reads them back as `PaymentItem`s, with
  `total()`; empty when there are none.
- `FailureCode::CaptureFailed`: an automatic payment approved but never captured. Every approval now holds the money
  first and Routable captures it straight away, so an automatic payment stays `Processing` for a few seconds after
  approval (`pendingOperation` shows the capture), then `Succeeded`. If the acquirer refuses every try, the hold is
  cancelled and the payment fails with this code; `lastOperationError` says why.
- `Refund::$source` (`RefundSource::Api` or `RefundSource::Acquirer`): a refund made in the acquirer's own dashboard
  (Stripe's) is recorded on its payment, `Succeeded` when it arrives, with no reason or metadata. `Api` when the API
  doesn't say.
- `$routable->paymentLinks`: `create()`, `retrieve()`, `list()` (by `status` and `q`), `listPayments()` and
  `deactivate()`. `PaymentLink`, `PaymentLinkPayment` (a payment in summary, with `PaymentLinkCard`) and the
  `PaymentLinkStatus` enum. Needs `payment_links:read` / `payment_links:write`.
- `Payment::$paymentLink`: the payment link (`plink_…`) a customer opened to make the payment; null for any other.
  `$routable->payments->list(['payment_link' => 'plink_…'])` lists a link's payments.
- `$routable->routingProfiles` (`retrieve()`, `list()`): routing profiles, read only, as `RoutingProfile` with its
  `RoutingRule`s (`when` conditions, `candidates` MIDs and `RoutingStrategy`), `CascadePolicy` and `CascadeLimits`.
  Needs `routing:read`.
- `$routable->checkoutBrands` (`retrieve()`, `list()`, `retrieveLogo()`): checkout brands, read only, as
  `CheckoutBrand`; `retrieveLogo($id, LogoVariant::Light|Dark)` returns the logo as a `File` (content type and
  bytes). Needs `checkout:read`.
- `Payment::$mode` (`Mode::Pro` or `Mode::Lite`): the checkout mode the payment was made in; `Pro` when the API
  doesn't say.
- `PaymentCard::$integration` (`CardIntegration::Redirect` or `CardIntegration::Elements`): where the card was
  entered; null for a card-token payment's card.
- `Connector::Adyen`, `Connector::Stripe`, `Connector::Airwallex`.
- `RefundFailureCode::RefundReversed`: the card's bank sent a succeeded refund back.
- An item's `sku` may be sent as `null` on `$routable->payments->create()`.
- Tests: the enums, including webhook endpoint status, delivery status and delivery error, payment link status and
  routing strategy, are checked against the openapi's values (all but `LogoVariant`, a path parameter's).

### Changed

- `Checkout::$returnUrl` is now `?string`: null on a payment link's payments, whose page shows the result.
- On a Lite payment, a card's `brand` is `Unknown`, `bin` and `last4` are `''` and the expiry is 0 until the gateway
  says what paid.
- PHP 8.2 or later (8.1 reached end of life on 2025-12-31). On 8.1, `#[\SensitiveParameter]` does nothing, so an API
  key or webhook secret could sit in an exception's stack-trace arguments.

### Fixed

- Reading a payment-link payment no longer throws `UnexpectedValueException` (its checkout has no `return_url`).
- The API key no longer appears in the stack trace of an `InvalidArgumentException` for a bad `base_url` or key.
- A 404 or 409 the API answers with `type: invalid_request_error` is now a `NotFoundException`, `ConflictException`
  or (for an `idempotency_key_…` code) an `IdempotencyException`, as documented, rather than an
  `InvalidRequestException`.

## [0.1.1] - 2026-10-11

### Added

- Manual capture: `$routable->payments->capture()` now works (the API answered `501` before). It answers `202` with the
  payment still `requires_capture` and `pendingOperation` set; `cancel()` of a `requires_capture` payment answers the
  same way. A capture or cancel already on its way throws `ConflictException` (`operation_in_progress`).
- `Payment` fields `captureBefore`, `pendingOperation` (`PendingOperation`) and `lastOperationError`
  (`OperationError`), and the enum `OperationType`.
- Event types `payment.capture_failed` and `payment.cancel_failed` (`EventType::PaymentCaptureFailed`,
  `EventType::PaymentCancelFailed`).

## [0.1.0] - 2026-10-11

### Added

- `RoutableClient`: sandbox or production chosen by the key prefix (`sk_test_` / `sk_live_`), `base_url`,
  `http_client`, `max_retries`, `timeout` and `connect_timeout` options; `User-Agent: routable-php/<version> PHP/<version>`. The API key never appears in
  debug output or exceptions.
- Payments: `create`, `retrieve`, `list`, `capture` and `cancel`, returning typed `Payment` objects.
- Refunds: `create`, `retrieve` and `list`, returning typed `Refund` objects (`RefundStatus`, `RefundReason`, `RefundFailureCode`).
- `$routable->customers` (`CustomerService`): `create`, `retrieve`, `update`, `delete` (GDPR erasure), `list`, and saved
  cards: `listCards`, `retrieveCard`, `removeCard`, `unblockCard`. Resources `Customer`, `SavedCard`, `StoredCredential`.
- `$routable->cards` (`CardService`): `retrieve`, `delete`, returning `Card`.
- `$routable->webhookEndpoints` (`WebhookEndpointService`): create, list, retrieve, update, delete, `rollSecret`,
  `listDeliveries`; `WebhookEndpoint` with `secret` returned on create/roll only and redacted from debug output.
- `$routable->webhookDeliveries` (`WebhookDeliveryService`): retrieve (with `attemptList`), resend.
- `$routable->events` (`EventService`): list (type, object_id, from/to filters), retrieve, `listDeliveries`.
- `Webhook::constructEvent()`, `verifySignature()` and `computeSignature()`: `Webhook-Signature` verification with
  several `v1` signatures (secret rolls), a 5 minute tolerance and constant-time comparison.
- Enums `SavedCardStatus`, `CardRetention`, `EventType`, `WebhookEndpointStatus`, `WebhookDeliveryStatus`,
  `WebhookDeliveryError`.
- An `Idempotency-Key` on every `POST`, generated when you don't pass one, and the same key on every retry.
- Automatic retries with exponential backoff and jitter for network errors, `5xx`, `429` and the busy `409`s
  (`payment_busy`, `idempotency_key_in_use`), honouring `Retry-After`.
- Exceptions by API error type, all implementing `Routable\Exception\RoutableException`.
- `Collection` pages with `autoPaging()`.
- `CurlHttpClient` (default) and a `Psr18HttpClient` adapter.
