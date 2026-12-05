# wp-routable

The Routable plugin for WooCommerce. Slug and text domain `wp-routable`, gateway ID `routable`. PHP 8.2+,
WordPress 6.5+, WooCommerce 8.5+, HPOS and the Checkout block supported. Licence: GPLv2 or later, as WordPress's own
([`LICENSE`](LICENSE)); the PHP SDK it ships is Apache-2.0, its licence beside it in the zip.

- Store-facing description: [`readme.txt`](readme.txt) (the WordPress.org format).
- Layout, classes, options, order meta, REST routes, hooks and ownership: [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md).

## Requirements

- PHP 8.2+ with Composer 2. The plugin needs no Composer at runtime: Composer installs the PHP SDK and the dev tools.
- Node 20+ and npm.

## Setup

```sh
composer install
npm install
npm run build
```

## The PHP SDK

The SDK is `routable/routable-php` from Packagist (`require` in `composer.json`, its version in `composer.lock`).
After every `composer install` and `composer update`, Strauss copies it into `vendor-prefixed/routable/routable-php/`
(git-ignored) with its namespace moved under `Routable\Woo\Vendor\`: `Routable\RoutableClient` becomes
`Routable\Woo\Vendor\Routable\RoutableClient`. That copy is the only one the plugin uses, ships and loads, so another
plugin's copy of the SDK, at any version, can't take its place on a store.

- Name the SDK only by its prefixed names. `PrefixedSdkTest` fails on any unprefixed name in the plugin or its
  tests, and the tests run without Strauss's development aliases, so an unprefixed name fails there too.
- A new SDK version arrives as a Dependabot pull request. Updating by hand: `composer update routable/routable-php`.
- `Autoloader::plugin()` is the runtime map: `Routable\Woo\Vendor\Routable\` to the SDK copy, the rest of
  `Routable\Woo\` to `src/`. Composer's dev autoloader maps the same, so tests and PHPStan run against what ships.

## Commands

| Command | Does |
|---|---|
| `composer test` | PHPUnit, `tests/php/Unit` (no WordPress; Brain Monkey + the fakes in `tests/php/Stubs`) |
| `composer stan` | PHPStan level 8 with the WordPress and WooCommerce stubs |
| `composer cs` / `composer cs:fix` | WordPress Coding Standards (phpcs / phpcbf) |
| `composer check` | `cs`, `stan`, `test`, in that order: the CI gate for PHP |
| `npm run build` | `build/{blocks,classic,confirm,admin}.js` (+ `confirm.css`, `*.asset.php`) |
| `npm start` | The same, rebuilt on change |
| `npm test` | Jest, `tests/js/**/*.test.js` |
| `npm run lint:js` / `npm run lint:css` | ESLint / Stylelint with the WordPress rules |
| `npm run i18n` | Build, then `languages/wp-routable.pot` from the PHP, templates and built JS |
| `composer i18n:json` | Script translation JSON from `languages/*.po` |
| `npm run plugin-zip` | Build, then `wp-routable.zip` with the runtime files only (`files` in `package.json`) |
| `php tools/zip-check.php wp-routable.zip` | Only the runtime files and the prefixed SDK, all there, no unprefixed SDK names |
| `tools/wp-smoke.sh wp-routable.zip` | Installs the zip on a real WordPress with WooCommerce (SQLite, downloaded to a temporary folder) and checks it there; `WP_VERSION` and `WC_VERSION` pick the versions |
| `php tools/release-check.php X.Y.Z notes.md tags.txt` | The release workflow's gate (below); `tags.txt` is the output of `git tag --list` |

CI (`.github/workflows/ci.yml`, on every push and pull request), side by side: the PHP tests on PHP 8.2 to 8.5,
PHPStan, coding standards, `composer validate` and audit, the JS lint, tests and audit, and the zip: built once on PHP
8.2, checked, then installed on WordPress 6.5 with WooCommerce 8.5 on PHP 8.2 (the oldest the header allows) and on
the latest of each on PHP 8.5.

## Tests

PHP (`tests/php/`):

- `TestCase`: extend it for any test touching WordPress functions or hooks. Brain Monkey is set up and torn down
  around every test; mock functions with `Functions\when()` / `Functions\expect()`.
- `Stubs/`: small fakes of the WordPress and WooCommerce classes the plugin uses, loaded by `bootstrap.php`:
  `WP_Error`, `WP_REST_Request` (headers, raw body, JSON, WordPress's parameter order), `WP_REST_Response`,
  `WP_REST_Server`, `WC_Data` and `WC_Meta_Data`, `WC_Order` (meta, items, notes, refunds, URLs on
  `https://shop.example`), `WC_Order_Refund`, the order item types, `WC_Product`, `WC_Settings_API`,
  `WC_Payment_Gateway`, `WC_Logger_Interface`, `AbstractPaymentMethodType`, `PaymentMethodRegistry` and
  `FeaturesUtil`. Test helpers: `get_save_count()`, `get_added_notes()`, `get_payment_complete_count()`,
  `add_refund()`, `get_generated_settings()`, `FeaturesUtil::declarations()` / `reset()`.
- `Fakes/FakeHttpClient`: the SDK transport. Queue answers with `json()`, `error()` (the API's error shape),
  `push()` or `fail()`; read requests back with `requests()`, `request( $i )`, `last()`, `path( $i )`,
  `body( $i )`, `header( $i, $name )`. An empty queue throws, naming the request. Pass it to `new Services( $http )`.
- `Fakes/FakeLogger`: a `WC_Logger_Interface` to return from a mocked `wc_get_logger()`; `entries`,
  `messages( $level )`, `contains( $text )` (to prove a secret was never logged).

JS (`tests/js/`): `setup.js` gives every test fresh `window.wc.wcBlocksRegistry` (jest mocks,
`registeredPaymentMethods()`), `window.wc.wcSettings` (`getSetting()` reads `allSettings`), the real `wp.element` and
`wp.i18n`, and `wp.htmlEntities.decodeEntities`; `@woocommerce/blocks-registry`, `@woocommerce/settings` and
`@wordpress/html-entities` imports resolve to the same fakes. After each test it empties the page and removes
`RoutableElements`, `routableCheckout`, `routableConfirm` and `routableAdmin`.

## Logging

Everything goes to WooCommerce → Status → Logs, source `wp-routable`, through `Support\Logger`. Every SDK client comes
from `ClientFactory`, which sets `Support\ApiLogger` as the SDK's `logger`, so no code path can skip it.

| Lines | When | Setting (Advanced tab) |
|---|---|---|
| API errors (`event=api_error`): `warning` while retried, then `error` | Always | None |
| Warnings and errors from the plugin | Always | None |
| Each payment step | Off by default | `debug_log` |
| API requests (`event=api_request`), with the allowlisted body | Off by default | `log_requests` |
| API responses (`event=api_response`), with the allowlisted body, error answers too | Off by default | `log_responses` |
| Webhooks (`event=webhook_received`, `webhook_signature`, `webhook_outcome`), a summary only; signed events that aren't this plugin's log nothing | Off by default | `log_webhooks` |

Background payment checks are API calls like any other, so `log_requests` and `log_responses` include them.

```
API error. trace=<id> order_id=123 payment_id=<id> event=api_error method=POST path=/v1/payments status=402 request_id=<id> code=<code> error_type=<type> attempt=1 duration_ms=312
```

- `trace`: one generated ID per PHP request, on every line (`Support\LogContext::trace()`): 16 letters, no digits.
- `order_id`, `payment_id`, `refund_id`, `event_id`: from the line's context, else the scope set with
  `LogContext::with( $fields, $work )`. On API lines, the payment and refund come from the path or body first.
- `status` on an API line is the HTTP status; plugin lines keep `http_status` for it and `status` for the payment's.
- `webhook_outcome` has `outcome=applied|ignored|retried` and, when not applied, a `reason`. `ignored` means the order
  stayed as it was, for example `reason=not_this_order` or `reason=not_succeeded`.

Cleaning is done twice. The SDK's `LogSanitizer` (`Routable\Woo\Vendor\Routable\Log\LogSanitizer`) keeps only
allowlisted fields, in the SDK and again in `Logger`, which also drops context keys named like a secret, card or
customer field, and redacts anything shaped like a key, token, card number, URL, email or IP address. Never put a body
in a line's context: it would be dropped. Bodies longer than 4000 characters are cut.

Retention is WooCommerce's: no clean-up of ours. WooCommerce's scheduled clean-up removes logs older than its retention
period (30 days by default). 8.6 and later have a setting for it (`woocommerce_logs_retention_period_days`), which the
`woocommerce_logger_days_to_retain_logs` filter overrides; on 8.5 there's only the filter. It applies to all sources,
not just this one.

## Translations

Every string uses the `wp-routable` text domain. After changing strings: `npm run i18n`, then commit
`languages/wp-routable.pot`. Script translations load from `languages/` (`wp_set_script_translations`).

## Release

Only from GitHub: Actions → Release → Run workflow, on master, with the version (`X.Y.Z`, no `v`).

1. First merge a commit that bumps the version in `wp-routable.php` (header), `Plugin::VERSION`, `package.json` and
   `readme.txt` (`Stable tag`, a `= X.Y.Z =` changelog section, and the upgrade notice). `PackagingTest` fails until
   they all agree. Run `npm run i18n` first if strings changed.
2. The workflow checks the version (new, above the last release, the same in all four places, with its changelog
   section), runs all of CI on that commit, then tags `vX.Y.Z` there and publishes the GitHub release: the changelog
   section as its notes, and the zip CI built and installed as `wp-routable.zip`.
