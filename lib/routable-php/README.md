# Routable PHP SDK

PHP client for the [Routable API](https://docs.routable.tech): hosted checkout payments, saved-card (card-token)
payments, payment links, refunds, disputes, customers, routing profiles and checkout brands (read only), webhooks and events.

- PHP 8.2 or later, with `ext-curl` and `ext-json`. No other dependencies.
- Typed, read-only resources (`$payment->status === PaymentStatus::Succeeded`), with the raw JSON on `->raw`.
- An `Idempotency-Key` on every `POST`, and automatic retries that reuse it, so a retried request never runs twice.

## Install

```bash
composer require routable/routable-php
```

## Quick start

```php
use Routable\RoutableClient;

$routable = new RoutableClient(getenv('ROUTABLE_API_KEY'));

$payment = $routable->payments->retrieve('pay_9xK2mN4pQ7rS1tUv');
echo $payment->status->value; // "succeeded"
```

The key picks the environment: `sk_test_…` uses the sandbox (`https://api.routable.sh/v1`), `sk_live_…`
production (`https://api.routable.tech/v1`). Keep keys server-side; the SDK never prints them in `var_dump()`
output or exceptions.

### Options

```php
$routable = new RoutableClient($apiKey, [
    'max_retries' => 2,         // retries of network errors, 5xx, 429 and busy 409s; 0 turns them off
    'timeout' => 60,            // seconds per request (sync card-token payments wait up to 25 s)
    'connect_timeout' => 10,
    // 'base_url' => 'http://localhost:8080/v1',
    // 'http_client' => new MyHttpClient(),
    // 'logger' => new MyLogger(), // see "Logging"
]);
```

Every request identifies the SDK as `User-Agent: routable-php/<version> PHP/<version>`.

## Hosted payment (redirect to checkout)

Create the payment, then redirect the customer to its checkout URL. The URL (and `clientSecret`) are returned only
by create, so redirect straight away and don't log them.

```php
use Routable\Enum\PaymentStatus;

// Make the key once per order and store it with the order: retrying with it never creates a second payment.
$payment = $routable->payments->create([
    'amount' => 4999,                       // minor units: 49.99
    'currency' => 'EUR',
    'return_url' => 'https://shop.example.com/checkout/return',
    'cancel_url' => 'https://shop.example.com/cart',
    // A returning customer by the cus_ ID you stored, or a new one's details (your own IDs go in metadata).
    'customer' => $user->customerId !== null
        ? ['id' => $user->customerId]
        : ['email' => 'ada@example.com', 'name' => 'Ada Lovelace', 'metadata' => ['user_id' => '42']],
    'description' => 'Order #1001',
    'metadata' => ['order_id' => '1001'],
    // Optional: listed on the payment page. The lines must add up to amount; a discount is a negative unit_amount.
    'items' => [
        ['name' => 'Blue T-shirt', 'sku' => 'TS-BLU-M', 'quantity' => 2, 'unit_amount' => 2000],
        ['name' => 'Shipping', 'quantity' => 1, 'unit_amount' => 999],
    ],
], idempotencyKey: $order->idempotencyKey);

header('Location: ' . $payment->checkout->url, true, 303);
```

The customer comes back to `return_url?payment_id=pay_…`. Confirm the outcome from your server (or by webhook),
never from the URL alone:

```php
$payment = $routable->payments->retrieve($_GET['payment_id']);
if ($payment->status === PaymentStatus::Succeeded) {
    // fulfil the order
}
```

To save the card for later charges, send `'save_card' => true` with a `customer` (and `card_usage`, e.g.
`CardUsage::Recurring`). The approved card's token is then on `$payment->card->token`.

## Card fields (otok_)

In Pro, the card fields (`elements.js`) on your own page take your account's public key (`pk_test_…` / `pk_live_…`,
under Developers → Keys; safe to publish) and give your page a one-time card token, `otok_…`. Send it to your
server and create the payment there with your secret key:

```php
use Routable\Enum\PaymentStatus;

$payment = $routable->payments->create([
    'amount' => 4999,
    'currency' => 'EUR',
    'card_token' => $_POST['card_token'],   // otok_…, from createToken() in the browser
    'return_url' => 'https://shop.example.com/checkout/return',
    'sync' => true,                         // wait up to 25 s for the outcome
    'metadata' => ['order_id' => '1001'],
], idempotencyKey: $order->idempotencyKey);

match ($payment->status) {
    PaymentStatus::Succeeded, PaymentStatus::RequiresCapture => markPaid(),
    PaymentStatus::RequiresAction => header('Location: ' . $payment->nextAction->url, true, 303),  // 3-D Secure
    PaymentStatus::Failed => askForANewCard(),  // a new token and a new payment
    default => waitForWebhook(),                // still processing after 25 s
};
```

- The token works for one payment and for 30 minutes. Leave out `type`; `return_url` is required. `mit_reason`,
  `cancel_url`, `expires_in`, `locale` and `checkout_brand` aren't taken with an `otok_`.
- After 3-D Secure the customer comes back to `return_url?payment_id=pay_…`: confirm the outcome from your server
  (or by webhook), as for a hosted payment.
- `$payment->nextAction->url` is there only in the API's own answers (create, retrieve, list), never in events or
  webhooks. Don't log it.
- A decline is final: the payment has one card (`maxCards` 1). Ask the card fields for a new token and create a new
  payment.
- To save the card, send `save_card` with a `customer` (and `card_usage`). On approval `$payment->card->token` is the
  saved card's `tok_…`. If the customer already has that card saved, the saved one is renewed and `card->token` stays
  null.
- The token's errors are `InvalidRequestException`s on `card_token`: `card_not_found`, `card_token_used` (a payment
  used it already) and `card_token_expired` (past its 30 minutes). In Lite, an `otok_` is refused with a
  `PermissionException` (`mode_not_supported`).

## Card-token payment (rebill a saved card)

```php
use Routable\Enum\DeclineAdvice;
use Routable\Enum\MitReason;
use Routable\Enum\PaymentStatus;
use Routable\Enum\PaymentType;

$payment = $routable->payments->create([
    'amount' => 999,
    'currency' => 'GBP',
    'card_token' => 'tok_3hT8sK1mQ9wZ2xC4vB7nL0',
    'type' => PaymentType::Mit,             // merchant-initiated; PaymentType::Cit when the customer is present
    'mit_reason' => MitReason::Recurring,
    'sync' => true,                         // wait up to 25 s for the outcome
    'metadata' => ['subscription_id' => 'sub_1'],
], idempotencyKey: "renewal-{$subscriptionId}-{$period}");

match (true) {
    $payment->status === PaymentStatus::Succeeded => markPaid(),
    $payment->status === PaymentStatus::Processing => waitForWebhook(),  // still running after 25 s
    $payment->decline?->advice === DeclineAdvice::RetryLater => scheduleRetry(),
    $payment->decline?->advice === DeclineAdvice::UseCheckout => sendCustomerToCheckout(),  // bank wants 3-D Secure
    default => askForANewCard(),
};
```

Manual capture: create with `'capture_mode' => CaptureMode::Manual`, then
`$routable->payments->capture($id)` (or `capture($id, 2500)` for part) or `$routable->payments->cancel($id)` before
`$payment->captureBefore`. Both answer with the payment still `requires_capture` and `$payment->pendingOperation` set;
the `payment.captured` / `payment.capture_failed` and `payment.canceled` / `payment.cancel_failed` webhooks tell you how
it ended. After a failure, `$payment->lastOperationError` says why; capture again or cancel.

## Refunds

Refund a payment that succeeded, in full or in part. The refund is made on the MID that approved the payment and comes
back `pending`; the `refund.succeeded` / `refund.failed` webhooks tell you how it ended.

```php
use Routable\Enum\RefundReason;

$refund = $routable->refunds->create([
    'payment_id' => 'pay_9xK2mN4pQ7rS1tUv',
    'amount' => 1000, // leave out to refund what's left
    'reason' => RefundReason::RequestedByCustomer,
    'metadata' => ['ticket' => 'SUP-481'],
], $idempotencyKey);

$refund = $routable->refunds->retrieve('re_…');
foreach ($routable->refunds->list(['payment_id' => 'pay_…'])->autoPaging() as $refund) { /* … */ }
```

A payment that hasn't succeeded, or has nothing left to refund, throws `ConflictException` (`payment_unexpected_state`,
`payment_already_refunded`); too large an amount throws `InvalidRequestException` (`amount_too_large`).


## Disputes

Where a payment's chargebacks stand: `Open`, `Won` or `Lost`. A dispute never changes the payment's status, and you
respond in your acquirer's own dashboard. The `dispute.opened`, `dispute.won` and `dispute.lost` webhooks say when it
moves. Not reported for NMI MIDs.

```php
$dispute = $routable->disputes->retrieve('dp_…');
foreach ($routable->disputes->list(['state' => 'open'])->autoPaging() as $dispute) { /* … */ }

$payment = $routable->payments->retrieve('pay_…');
$payment->dispute?->state; // the payment's latest, if it has one
```

## Payment links

A URL you share with a customer to pay a fixed amount on the hosted payment page. No payment exists until someone
opens it; each one is a hosted payment with `payment_link` set and sends the usual payment webhooks. Single-use links
(the default) take one paid payment, then turn `paid`; reusable ones (`'reusable' => true`) take a payment per
customer until they expire (7 days unless you set `expires_in`) or you deactivate them.

```php
use Routable\Enum\PaymentLinkStatus;

$link = $routable->paymentLinks->create([
    'amount' => 4999,
    'currency' => 'EUR',
    'description' => 'Invoice INV-1001',
], $idempotencyKey);
sendInvoiceEmail($customerEmail, $link->url);

$link = $routable->paymentLinks->retrieve('plink_…');
foreach ($routable->paymentLinks->list(['status' => PaymentLinkStatus::Active])->autoPaging() as $link) { /* … */ }
foreach ($routable->paymentLinks->listPayments('plink_…')->autoPaging() as $payment) { /* id, status, card->last4 */ }
foreach ($routable->payments->list(['payment_link' => 'plink_…'])->autoPaging() as $payment) { /* full payments */ }

$routable->paymentLinks->deactivate('plink_…'); // cancels its payments still waiting for a card
```

Deactivating a link that's paid, expired or deactivated already throws `ConflictException` (`payment_link_not_active`).
You need a key with `payment_links:read` / `payment_links:write`, and payment links on your plan.

## Customers and saved cards

```php
// Store $customer->id with your user: a customer is found again only by its cus_ ID.
$customer = $routable->customers->create(['email' => 'ada@example.com', 'name' => 'Ada Lovelace', 'metadata' => ['user_id' => '42']]);
$customer = $routable->customers->update($customer->id, ['phone' => '+447700900123', 'name' => '']); // '' clears; omitted/null unchanged
foreach ($routable->customers->list(['email' => 'ada@example.com'])->autoPaging() as $customer) { /* … */ }

foreach ($routable->customers->listCards('cus_…')->autoPaging() as $card) {
    echo $card->brand->value, ' •••• ', $card->last4, $card->isBlocked() ? ' (blocked for MIT)' : '';
}
$card = $routable->customers->retrieveCard('cus_…', 'tok_…');
$card = $routable->customers->unblockCard('cus_…', 'tok_…'); // after a do_not_retry decline, once the customer has sorted it out with their bank
$routable->customers->removeCard('cus_…', 'tok_…');          // detach and delete from the vault

$routable->customers->delete('cus_…'); // saved cards deleted, details and payments kept on record; irreversible
```

## Cards

```php
$card = $routable->cards->retrieve('tok_…'); // summary only, never the number
$routable->cards->delete('tok_…');           // permanent; also removes it from its customer
```

## Routing profiles and checkout brands

Set up in the dashboard; the API reads them, for the `routing_profile` and `checkout_brand` a payment names. You need
a key with `routing:read` / `checkout:read`.

```php
use Routable\Enum\LogoVariant;

foreach ($routable->routingProfiles->list()->autoPaging() as $profile) {
    echo $profile->name, $profile->isDefault ? ' (default)' : '';
}
$profile = $routable->routingProfiles->retrieve('rp_…'); // rules, cascade, cascadeLimits

$brand = $routable->checkoutBrands->retrieve('cb_…');
if ($brand->logo->has(LogoVariant::Dark)) {
    $logo = $routable->checkoutBrands->retrieveLogo($brand->id, LogoVariant::Dark); // a File: PNG bytes
    file_put_contents('logo-dark.png', $logo->content);
}
```

## Webhook endpoints

```php
use Routable\Enum\EventType;
use Routable\Enum\WebhookEndpointStatus;

$endpoint = $routable->webhookEndpoints->create([
    'url' => 'https://shop.example.com/webhooks/routable',
    'enabled_events' => [EventType::PaymentSucceeded, EventType::RefundSucceeded], // or ['*'] for every event
    'description' => 'Order fulfilment',
]);
$secret = $endpoint->secret; // whsec_…: returned only here and on rollSecret(); store it now

$routable->webhookEndpoints->update($endpoint->id, ['status' => WebhookEndpointStatus::Disabled]);
$rolled = $routable->webhookEndpoints->rollSecret($endpoint->id); // both secrets sign for 24 hours
$routable->webhookEndpoints->delete($endpoint->id);
foreach ($routable->webhookEndpoints->list() as $e) { /* … */ }
```

`secret` is hidden from `var_dump()`/`print_r()`; never log it.

## Webhook deliveries

A delivery is one event sent to one endpoint, through all its tries:

```php
use Routable\Enum\WebhookDeliveryStatus;

foreach ($routable->webhookEndpoints->listDeliveries('we_…', ['status' => WebhookDeliveryStatus::Failed])->autoPaging() as $delivery) {
    $routable->webhookDeliveries->resend($delivery->id); // same event and Webhook-Id, signed afresh
}

$delivery = $routable->webhookDeliveries->retrieve('whd_…');
foreach ($delivery->attemptList as $try) {
    echo $try->response?->status ?? $try->error?->value; // what your endpoint answered, or why it didn't
}
```

## Events

```php
foreach ($routable->events->list(['object_id' => 'pay_…', 'from' => new DateTimeImmutable('-1 day')])->autoPaging() as $event) {
    echo $event->type; // payment.succeeded, …
}
$event = $routable->events->retrieve('evt_…');
$deliveries = $routable->events->listDeliveries('evt_…'); // one per endpoint it was sent to
```

## Account

Check a key works, and which account and mode it's for. Any working key may call it, whatever its permissions.

```php
use Routable\Enum\Mode;
use Routable\Exception\AuthenticationException;

try {
    $account = $routable->account->retrieve();
    echo $account->name;                    // its display name
    $lite = $account->mode === Mode::Lite;  // Pro or Lite, set by the plan
    $production = $account->livemode;
} catch (AuthenticationException $e) {
    // $e->errorCode: "api_key_invalid", "api_key_revoked", "api_key_expired" or "wrong_environment"
}
```

## Errors

Every exception the SDK throws implements `Routable\Exception\RoutableException`. API errors are
`ApiException` subclasses chosen by the error's `type`:

| Exception | When |
|---|---|
| `InvalidRequestException` | 400/422: a malformed or invalid field (`param` names it) |
| `AuthenticationException` | 401: bad, revoked or wrong-environment key |
| `PermissionException` | 403: the key lacks the permission, or the IP isn't allowed |
| `NotFoundException` | 404 |
| `ConflictException` | 409: the object's state doesn't allow it (`payment_unexpected_state`) |
| `IdempotencyException` | the key was reused for a different request |
| `RateLimitException` | 429, with `retryAfter` |
| `ApiErrorException` | 5xx, or an unreadable error body |

Plus `TransportException` (no response: DNS, TLS, timeout), `UnexpectedValueException` (a 2xx the SDK can't read)
and `InvalidArgumentException` (the SDK was called wrongly; nothing was sent).

```php
use Routable\Exception\ApiException;
use Routable\Exception\InvalidRequestException;
use Routable\Exception\RoutableException;
use Routable\Exception\TransportException;

try {
    $payment = $routable->payments->create($params, $order->idempotencyKey);
} catch (InvalidRequestException $e) {
    // $e->errorCode: "invalid_amount", $e->param: "amount", $e->getMessage(): human-readable
} catch (TransportException $e) {
    // Unknown outcome: retry later with the same idempotency key.
} catch (ApiException $e) {
    error_log("Routable {$e->httpStatus} {$e->errorCode} ({$e->requestId})");
} catch (RoutableException $e) {
    // anything else from the SDK
}
```

Quote `$e->requestId` when contacting support.

## Idempotency and retries

Every `POST` sends an `Idempotency-Key`. Pass your own (8 to 255 visible ASCII characters, e.g. a UUID stored with
the order) as the last argument to make retries across processes safe; without one the SDK makes a UUID v4 per call.

The SDK retries (2 times by default, exponential backoff with jitter, at most 8 s apart) network errors, `5xx`,
`429` and the `409`s that mean "busy, try again" (`payment_busy`, `idempotency_key_in_use`), always with the same
key, and honours `Retry-After`. A `Retry-After` longer than 8 s isn't waited for: the `RateLimitException` is
thrown with `retryAfter` for you to schedule.

## Logging

Pass a `logger` to see every attempt of every API call, retries and network failures included. There's no logging
without one, and the SDK needs no logging library.

```php
use Routable\Log\LogEvent;
use Routable\Log\LogEventType;
use Routable\Log\Logger;

$routable = new RoutableClient($apiKey, ['logger' => new class implements Logger {
    public function log(LogEvent $event): void
    {
        if ($event->type === LogEventType::Error) {
            error_log('routable ' . json_encode($event->toArray()));
        }
    }
}]);
```

Each attempt logs a `Request` event, then a `Response` (a 2xx) or an `Error`. `LogEvent` has:

| Property | `toArray()` key | |
|---|---|---|
| `type` | `type` | `LogEventType::Request`, `Response` or `Error` (`request`, `response`, `error`) |
| `method` | `method` | `GET`, `POST`, … |
| `path` | `path` | `/v1/payments/pay_123`: no host, no query string |
| `attempt` | `attempt` | 1 for the first try, 2 for the first retry, … |
| `status` | `status` | HTTP status; null on a `Request` or when no response came |
| `durationMs` | `duration_ms` | this attempt's time; null on a `Request` |
| `requestId` | `request_id` | finds the call in the dashboard's Request logs |
| `errorType` | `error_type` | the API's `error.type`, or `transport_error` (no response), `http_client_error` (your HTTP client threw something else), `unexpected_response` (a 2xx that isn't a JSON object) |
| `errorCode` | `error_code` | the API's `error.code`; on `transport_error`, the client's error number if it gave one |
| `willRetry` | `will_retry` | this attempt failed and another follows |
| `body` | `body` | the JSON sent or received, cleaned as below; null when there's none, and on a binary answer |

A logger runs inline, so keep it quick. Whatever it throws is ignored: it can't change a call's result.

**What a body keeps.** Only the fields named in `LogSanitizer::ALLOWED_FIELDS`: IDs, amounts, currencies, statuses,
codes, times. Everything else becomes `"[removed]"` at any depth, including fields the API adds later. So card data,
card tokens, secrets, client secrets, secret keys, signatures, URLs (3-D Secure and checkout too), customer names, emails,
phones, addresses and IPs, free text, error messages and `metadata` never reach a logger. Headers, idempotency keys and
query strings aren't passed at all.

A kept value is checked too: one that looks like a URL, an email, an IP address, a card number, a key or a card token
becomes `"[removed]"` whatever its field is called, and so does a card token in `path`
(`/v1/cards/[removed]`). `LogSanitizer::body()`, `json()`, `path()` and `text()` are public, to clean your own
log lines the same way.

## Pagination

List methods return one page as a `Collection`; iterate it, or let `autoPaging()` fetch the following pages (with
your filters) as you go:

```php
use Routable\Enum\PaymentStatus;

$page = $routable->payments->list([
    'status' => PaymentStatus::Succeeded,
    'created_gte' => new DateTimeImmutable('-7 days'),
    'limit' => 100,
]);

foreach ($page->autoPaging() as $payment) {
    echo $payment->id, ' ', $payment->amount, PHP_EOL;
}
```

`$page->data`, `$page->hasMore`, `count($page)` and `$page->nextPage()` work on a single page.

## Custom HTTP client

Requests go through `Routable\Http\HttpClient` (`send(Request): Response`). The default is `CurlHttpClient`. To
use a PSR-18 client (Guzzle, Symfony…), wrap it (needs `psr/http-client` and `psr/http-factory`), with redirects
off and a timeout above 25 s:

```php
use Routable\Http\Psr18HttpClient;

$factory = new Nyholm\Psr7\Factory\Psr17Factory();
$routable = new RoutableClient($apiKey, [
    'http_client' => new Psr18HttpClient(new GuzzleHttp\Client(['allow_redirects' => false, 'timeout' => 60]), $factory, $factory),
]);
```

### WordPress (`wp_remote_request`)

A plugin can send requests through WordPress's HTTP API, so site proxies and filters apply:

```php
use Routable\Exception\TransportException;
use Routable\Http\HttpClient;
use Routable\Http\Request;
use Routable\Http\Response;

final class WordPressHttpClient implements HttpClient
{
    public function send(Request $request): Response
    {
        $result = wp_remote_request($request->url, [
            'method' => $request->method,
            'headers' => $request->headers,
            'body' => $request->body,
            'timeout' => 60,
            'redirection' => 0,     // never follow redirects
            'sslverify' => true,
            'data_format' => 'body',
        ]);

        if (is_wp_error($result)) {
            throw new TransportException('Could not reach the Routable API: ' . $result->get_error_message());
        }

        $headers = [];
        foreach (wp_remote_retrieve_headers($result) as $name => $value) {
            $headers[(string) $name] = is_array($value) ? implode(', ', $value) : (string) $value;
        }

        return new Response((int) wp_remote_retrieve_response_code($result), $headers, wp_remote_retrieve_body($result));
    }
}

$routable = new RoutableClient($apiKey, [
    'http_client' => new WordPressHttpClient(),
]);
```

An `HttpClient` must return every response (4xx and 5xx too), throw `TransportException` only when there's no
response, verify TLS and not retry: the SDK retries itself.

## Webhooks

Every event is `POST`ed to your endpoint as JSON with a `Webhook-Id` header (the event ID, the same on every retry)
and a `Webhook-Signature` header. Verify the signature on the **raw body**, before parsing, with your endpoint's
signing secret (`whsec_…`):

```php
use Routable\Exception\SignatureVerificationException;
use Routable\Webhook;

$payload = file_get_contents('php://input');
$header = $_SERVER['HTTP_WEBHOOK_SIGNATURE'] ?? '';

try {
    $event = Webhook::constructEvent($payload, $header, $webhookSecret);
} catch (SignatureVerificationException $e) {
    http_response_code(400); // forged, tampered or replayed; $e->reason says why
    exit;
} catch (\UnexpectedValueException $e) {
    http_response_code(400); // authentic, but not a valid event
    exit;
}

match ($event->type) {
    'payment.succeeded' => fulfil($event->dataObject['id']),
    default => null,
};
http_response_code(200); // within 10 seconds; do slow work in a background job
```

WordPress / WooCommerce: in a `register_rest_route` callback pass `$request->get_body()` and
`(string) $request->get_header('webhook_signature')`.

- Timestamps more than 5 minutes from now (either way) are rejected; change it with `tolerance:` (`0` turns the
  check off, for tests only).
- During a secret roll each request carries two `v1` signatures and either one matches. To accept two secrets
  of your own, pass a list: `Webhook::constructEvent($payload, $header, [$new, $old])`.
- Delivery is at least once and unordered: de-duplicate by `$event->id`.
- `Webhook::verifySignature()` checks without parsing; `Webhook::computeSignature($t, $payload, $secret)` builds
  signatures for your own tests.

## Development

```bash
composer install
composer test      # PHPUnit
composer stan      # PHPStan, level max
composer cs        # coding style check (PER-CS 2.0); composer cs:fix to fix
```
