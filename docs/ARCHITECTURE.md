# wp-routable architecture

The Routable WooCommerce plugin. Name "Routable", slug and text domain `wp-routable`, gateway ID `routable`.
PHP 8.2+, WordPress 6.5+, WooCommerce 8.5+, HPOS and the Cart/Checkout blocks supported, WordPress Coding Standards.
The locked spec is the `woo-plugin-spec` memory; the API is `api/public/openapi.yaml` plus card fields tokens
(`otok_`, `pk_`) as in the elements tokens plan (§1.3, §1.4, §1.7).

## Rules every builder follows

- Edit only the files you own (table at the end). Shared files (`wp-routable.php`, `Plugin`, `Services`,
  `Autoloader`, `Contracts\Registrable`, `Settings\Options`, `Payments\OrderMeta`, `Payments\Outcome`,
  `Gateway\Gateway`, the exceptions, this document, the configs) change only through the integrator: tell them what
  you need.
- TDD: write the test, see it fail, then the code. Tests live in `tests/php/Unit/<Area>/<Class>Test.php` and
  `tests/js/<area>/*.test.js`; the class's owner owns its tests.
- Keep the documented signatures: others code against them. Adding a private method or a new class in your area is
  fine; changing a public signature goes through the integrator (and this document).
- Never log, echo or send to the browser: the secret key, the webhook secret, card data, `otok_` tokens in the
  browser beyond the hidden field, raw request bodies. Log IDs and codes only (`Support\Logger` strips the rest; the
  only bodies in the log are allowlisted ones, passed to its body parameter). Webhooks log a summary, never the body.
- Every string is translatable (`wp-routable`), every output escaped, every input sanitised (`wp_unslash` first),
  every admin POST checks a capability (`manage_woocommerce`) and a nonce. Short plain messages; no explainer copy;
  no competitor names.
- Orders only through the order object (`wc_get_order`, `$order->get_meta()`, `update_meta_data()`, `save()`),
  `$order->get_id()` as the order ID: HPOS.
- The SDK is `routable/routable-php` from Packagist, copied by Strauss into `vendor-prefixed/routable/routable-php/`
  under `Routable\Woo\Vendor\` (README, "The PHP SDK"). Name it only by its prefixed names
  (`Routable\Woo\Vendor\Routable\…`). Use its public API only: `RoutableClient` and its services, resources,
  exceptions, `Webhook`; never its `Internal\…`.

## Directory layout

```
_sdks/woo/
  wp-routable.php            plugin header; registers the autoloader; Plugin::boot( __FILE__ )
  uninstall.php              runs `Uninstaller`: deletes the wizard transient, lock rows, notice and status transients;
                             the option and customer IDs too, unless `keep_data` is on; keeps order data; then removes
                             the webhook at Routable (one 10 s try, from settings held in memory, never stops the delete)
  readme.txt                 WordPress.org readme (builder 4)
  README.md                  developer readme (builder 4)
  composer.json              DEV tools only (phpunit, brain/monkey, wpcs, phpstan + WP/Woo stubs)
  package.json               @wordpress/scripts build, jest (wp-scripts test-unit-js)
  webpack.config.js          entries blocks, classic, confirm, admin; Woo dependency extraction
  jest.config.js             tests/js/**/*.test.js, setup tests/js/setup.js
  phpunit.xml.dist  phpcs.xml.dist  phpstan.neon.dist
  src/                       Routable\Woo\ (PSR-4)
    Autoloader.php  Plugin.php  Services.php
    Contracts/Registrable.php
    Settings/   Options.php Endpoint.php Appearance.php FormFields.php
    Api/        ClientFactory.php Account.php AccountInfo.php NotConnectedException.php
    Admin/      SettingsScreen.php Wizard.php ConnectionService.php ConnectionException.php ConnectForm.php
                CheckoutSettings.php Flash.php View.php Redirect.php AdminAssets.php
    Gateway/    Gateway.php
    Payments/   PaymentProcessor.php StatusSync.php Refunds.php Idempotency.php OrderLock.php Money.php
                Items.php OrderMeta.php Outcome.php PaymentException.php
    Rest/       WebhookController.php StatusController.php
    Webhooks/   EndpointManager.php EventHandler.php
    Frontend/   Assets.php ReturnPage.php
    Blocks/     PaymentMethod.php
    Support/    Logger.php ApiLogger.php LogContext.php
  templates/                 overridable in yourtheme/wp-routable/
    confirm.php              confirming page content (builder 2)
    checkout/card-fields.php classic checkout card fields container (builder 3)
    admin/                   settings tabs and wizard steps (builder 1)
  assets/src/
    blocks/index.js          Checkout block payment method (builder 3)
    classic/index.js         shortcode checkout + order-pay (builder 3)
    confirm/index.js, confirm.scss   confirming page (builder 3)
    admin/index.js           settings tabs + wizard (builder 1)
    shared/card-fields.js    the one wrapper around RoutableElements (builder 3)
  build/                     generated: <entry>.js, <entry>.asset.php, confirm.css (git-ignored)
  languages/                 .pot/.po/.mo (builder 4 adds the .pot script)
  vendor-prefixed/           generated by Strauss on composer install: the SDK under Routable\Woo\Vendor\ (git-ignored)
  tools/                     zip-check, wp-smoke.sh, release-check (CI and the release workflow)
  tests/php/                 bootstrap.php, TestCase.php (Brain Monkey), Unit/, Fixtures/, Stubs/, Fakes/ (builder 4)
  tests/js/                  setup.js, *.test.js
  docs/ARCHITECTURE.md       this file
```

## Boot sequence

1. `wp-routable.php`: `Autoloader::plugin( __DIR__ )`, which maps `Routable\Woo\Vendor\Routable\` →
   `vendor-prefixed/routable/routable-php/src/` and the rest of `Routable\Woo\` → `src/` (longest prefix owns a
   class; a missing directory is fine), then `Plugin::boot( __FILE__ )`.
2. `boot`: `before_woocommerce_init` → `declare_compatibility()` (`custom_order_tables`, `cart_checkout_blocks`);
   `plugins_loaded` → `init()`; activation and deactivation hooks.
3. `init` (once): without WooCommerce (`did_action( 'woocommerce_loaded' )`) only an admin notice. Otherwise
   `init` → textdomain, `woocommerce_payment_gateways` → `Gateway::class`,
   `woocommerce_blocks_payment_method_type_registration` → `Blocks\PaymentMethod`, the plugin row's Settings link,
   and `register()` on every component in `Services::components()`.

## Classes

`Services` builds a fresh object per getter from the settings as saved now (WordPress caches the option). Components
(`Registrable`) take `Services` and resolve dependencies inside their hooks, never in `register()`. Domain classes
take concrete dependencies. Tests pass an SDK `Routable\Woo\Vendor\Routable\Http\HttpClient` fake to `new Services( $http )`.

### Shared (integrator)

| Class | Role | Public API |
|---|---|---|
| `Autoloader` | PSR-4 loader, no Composer at runtime | `__construct( array<string,string> $map )`, `register(): void`, `unregister(): void`, `load( string $class_name ): bool` |
| `Plugin` | Entry point and hooks | consts `VERSION`, `SLUG`, `GATEWAY_ID = 'routable'`, `WIZARD_TRANSIENT`; `static boot( string $file ): self`, `static instance(): self`, `file()`, `basename()`, `path( string $relative = '' )`, `url( string $relative = '' )`, `services(): Services`, `declare_compatibility(): void`, `init(): void`, `load_textdomain(): void`, `add_gateway( array $gateways ): array`, `register_blocks( PaymentMethodRegistry $registry ): void`, `action_links( array $links ): array`, `missing_woocommerce_notice(): void`, `static activate(): void`, `static deactivate(): void` |
| `Uninstaller` | What deleting the plugin removes; runs without WooCommerce | `static run( ?HttpClient $http = null ): void` |
| `Services` | Container | `__construct( ?HttpClient $http = null )`, `options(): Options`, `clients(): ClientFactory`, `logger(): Logger`, `connection(): ConnectionService`, `webhooks(): EndpointManager`, `locks(): OrderLock`, `status(): StatusSync`, `return_page(): ReturnPage`, `processor(): PaymentProcessor`, `refunds(): Refunds`, `events(): EventHandler`, `assets(): Assets`, `settings_screen(): SettingsScreen`, `wizard(): Wizard`, `components(): list<Registrable>` |
| `Contracts\Registrable` | A component that adds hooks | `register(): void` |
| `Settings\Options` | The one option array (immutable) | `const OPTION` + key consts (below), `DEFAULTS`, `SECRETS`; `__construct( array $values )`, `static load(): self`, `get( string $key ): string`, `yes( string $key ): bool`, `all(): array<string,string>`, `update( array $changes ): self` (saves), `endpoint()`, `secret_key()`, `public_key()`, `is_connected(): bool`, `is_pro(): bool`, `integration(): 'redirect'\|'inline'` (inline only when Pro), `install_id(): string`, `ensure_install_id(): self`; secrets redacted in `__debugInfo` |
| `Gateway\MethodGateway` | `Gateway`, one per method besides card, ID `routable_{method}` | `__construct( string $method )`; settings are Routable's (`get_option_key()` → `Options::OPTION`); `update_option( 'enabled', … )` sets the method's tick; `is_available()` → `CheckoutMethods::at_checkout()`; `checkout_method()` → the method (always by redirect); `get_icon()` its logo; no fields. Every one is registered always (`Plugin::add_gateway()`), so its orders are refunded and followed whatever is shown. `Plugin::is_gateway( $id )` says an order's gateway is Routable's or a method's: the return page, status route, webhooks and refund note use it |
| `Settings\Method` | One definition per payment method, used everywhere | `id` (the API's `payment_method`, gateway `routable_{id}`, tick `method_{id}`, logo `assets/logos/{id}.svg`), `name`, `currencies` (the only ones it's paid in; empty for no limit: Kakao Pay `KRW`, Multibanco `EUR`), `pays_within_days` (0, or how long its customer has to pay after the order: Multibanco 11, crypto 1); `static all(): array<string, Method>` (display order), `static find( string ): ?Method`, `accepts( string $currency ): bool`, `pays_later(): bool`. Adding a method is one entry here, its logo (the payment page's own) and its id in `assets/src/blocks/index.js`'s `METHODS`; `MethodTest` checks the three agree and that it's an SDK `PayMethod` and `CardSource` |
| `Settings\CheckoutMethods` | The methods at checkout | consts `ONE`, `CHOOSE`, `CARD`; `ids()`, `label()`, `description()` (taken to the method, or, paid later, the details after the order), `option()`, `choosing( Options )`, `chosen( Options )`, `is_chosen()`, `at_checkout( Options, $id, $currency )` (also only in a currency the method takes), `currency()` (the order's on its pay page, else `get_woocommerce_currency()`), `gateway_id()`, `of_gateway()`, `logo()` |
| `Blocks\MethodBlock` | `AbstractPaymentMethodType`, name `routable_{method}` | Active as its gateway is available; data `title`, `description`, `logo`, `supports`. The block script registers each whose data the server sent |
| `Payments\BillingAddress` | The order's billing address as `billing_address` | `static for_order( WC_Order ): ?array` (the fields filled in, trimmed and cut to the API's lengths; null without a two-letter country), `static read_back( mixed ): ?array` (a saved card fields request's) |
| `Gateway\Gateway` | `WC_Payment_Gateway`, thin delegate | `__construct()` (title: the saved one, else `FormFields::default_title()`), `init_form_fields()`, `admin_options()` → `SettingsScreen::render`, `process_admin_options()` → `SettingsScreen::save`, `is_available()` (enabled, connected, inline needs a public key), `payment_fields()` → `Assets::payment_fields`, `process_payment( $order_id )` → `PaymentProcessor::process` (`PaymentException` → notice + failure), `process_refund( $order_id, $amount, $reason )` → `Refunds::refund`. `supports = [products, refunds]` |
| `Payments\OrderMeta` | Meta key constants | see "Order meta" |
| `Payments\Outcome` | enum `approved`, `failed`, `action`, `pending` | backed string enum |
| `Payments\PaymentException` | Customer-safe failure | `__construct( string $message, ?Throwable $previous = null )` |
| `Payments\OrderBusyException` | An approval left undone (status lock busy, or the order's current payment changed): the webhook is retried | `__construct()` |
| `Admin\ConnectionException` | Merchant-safe failure | `__construct( string $message, string $field = '', ?Throwable $previous = null )`, `public readonly string $field` |
| `Api\NotConnectedException` | No saved connection | `RuntimeException` |

### Builder 1: settings and admin

| Class | Role | Public API |
|---|---|---|
| `Settings\Endpoint` | Endpoint normalisation and derived URLs | `const ELEMENTS_PATH = '/elements/v1/elements.js'`; `static normalise( string $input ): string` (prepend `https://`, `http://` → `https://`, drop path/query/credentials, lower-case host, keep port, host must start with `api.`; throws `InvalidArgumentException` with a translated message), `static api_base( string $origin ): string` (`…/v1`), `static elements_script( string $origin ): string` (`https://pay.X/elements/v1/elements.js`), `static pay_origin( string $origin ): string` |
| `Settings\Appearance` | Inline appearance | consts `THEMES`, `DARK_COLORS`, `COLORS` (option key → `colorPrimary`, `colorBackground`, `colorText`, `colorTextSecondary`, `colorPlaceholder`, `colorBorder`, `colorDanger`); `__construct( Options )`, `to_array(): array{theme, light?, dark?}` (auto sends both sets, a fixed theme only its own), `static sanitize_color( string ): string` (`#rgb`/`#rrggbb` or ''), `static sanitize_theme( string ): string` |
| `Settings\PaymentLogos` | The logos beside the checkout label | `static choices(): array<string,string>`, `static categories(): list<array{label, choices}>` (Cards, Wallets, Buy now, pay later, Bank payments: how the picker lists them), `static parse( string ): list<string>`, `static from_post( mixed ): string`, `static position( string ): string`, `static url( string ): string`, `static for_checkout( Options ): list<array{id, label, url}>`. Classic: `Gateway::get_icon()` → `Assets::logos_html()`, with an inline style for the label's layout. Block: `logos` and `logoPosition` in the payment method data |
| `Settings\FormFields` | Settings API field definitions by tab | consts `TAB_CONNECTION`, `TAB_CHECKOUT`, `TAB_CARD_FIELDS`, `TAB_WEBHOOKS`, `TAB_ADVANCED`, `TYPE_INTEGRATION = 'routable_integration'`; `static tabs(): array<string,string>`, `TYPE_LOGOS = 'routable_logos'` (rendered by `Gateway::generate_routable_logos_html()`, `templates/admin/logos-row.php`), `static default_title(): string` ("Online Card Payment"), `static title_or_default( string $title ): string`, `static fields(): array` (each with a `tab` key; fields for one integration only also carry `routable_for`), `static for_tab( string $tab ): array` |
| `Api\ClientFactory` | Every SDK client | consts `TIMEOUT = 60`, `MAX_RETRIES = 2`, `ONE_TRY_TIMEOUT = 10` (`one_try_client(): RoutableClient`, no retries, for the uninstall), `WORST_CASE_SECONDS` (every try timing out plus the SDK's waits); `__construct( Options, ?HttpClient = null )`, `client(): RoutableClient` (throws `NotConnectedException`, also when the SDK refuses the saved settings), `client_for( string $origin, string $secret_key ): RoutableClient` (SDK `InvalidArgumentException`), `account(): Account`, `account_for( string $origin, string $secret_key ): Account`. `base_url` = `Endpoint::api_base` |
| `Api\Account` | GET /v1/account adapter (one place to change) | `__construct( RoutableClient )`, `retrieve(): AccountInfo`: the SDK's public `$client->account->retrieve()` mapped to `AccountInfo` (SDK exceptions; `UnexpectedValueException` for a bad answer or an unknown mode) |
| `Api\AccountInfo` | `{object: account, id, name, mode, livemode}` | const `MODES = ['pro', 'lite']`; readonly `id`, `name`, `mode`, `livemode`; `static from_array( array ): self`, `is_pro(): bool` |
| `Admin\ConnectionService` | Validate + save connection; pickers | consts `SECRET_KEY_PATTERN`, `PUBLIC_KEY_PATTERN`; `__construct( Options, ClientFactory )`, `connect( string $endpoint, string $secret_key, string $public_key ): AccountInfo`, `refresh(): AccountInfo`, `disconnect(): void`, `routing_profiles(): array<string,string>`, `checkout_brands(): array<string,string>` (all throw `ConnectionException`) |
| `Admin\SettingsScreen` | Tabs Connection / Checkout / Inline / Webhooks / Advanced | consts `TAB_ARG = 'routable_tab'`, `NONCE_ACTION`, `NONCE_FIELD`, `ACTION_FIELD`; `__construct( Services )`, `register()`, `static url( string $tab = '' ): string`, `current_tab(): string`, `render( Gateway ): void`, `save( Gateway ): bool` (Woo's Save button: Checkout and Advanced), `handle_action(): void` (`admin_init`: connect, check again, disconnect, set up / recreate webhooks, each with its own nonce and capability check, then a redirect), `static set_up_webhooks( EndpointManager, bool $recreate = false ): bool`, `enqueue(): void`, `setup_notice(): void`, `static integration_args( Options, array $field ): array`, `static picker_choices( callable $load, string $saved, array &$failed ): array`, `static is_post(): bool` |
| `Admin\PluginsPage` | The Plugins page's deactivate dialog: says what deleting removes and saves `keep_data`, then goes on to WordPress's deactivate link. It comes at deactivating because a deactivated plugin's code doesn't run, and only a deactivated plugin can be deleted | consts `ACTION`, `NONCE_FIELD`, `KEEP_FIELD`; `__construct( Services )`, `register()`, `enqueue( string $hook ): void`, `render(): void`, `handle(): void` |
| `Admin\Wizard` | Setup wizard (connect → checkout → webhooks → done) | consts `PAGE = 'wp-routable-setup'`, `STEPS`, `NONCE_ACTION`, `NONCE_FIELD`, `STEP_FIELD`; `__construct( Services )`, `register()`, `add_page(): void` (a WooCommerce submenu page), `hide_page(): void` (removed again on `admin_head`: the URL works, the menu doesn't show it), `url( string $step = '' ): string`, `render(): void`, `handle_post(): void`, `maybe_redirect_after_activation(): void`, `enqueue(): void`. The last step sets an empty title to the default |
| `Admin\ConnectForm` | The connect form of the Connection tab and the wizard | an empty secret key reuses the saved one only for the same endpoint (the saved key never goes to another host); a new key or endpoint deletes the saved webhook and makes a new one (`EndpointManager::delete_old()`, then `SettingsScreen::set_up_webhooks()`), with a warning when the old one can't be deleted; a shop with no webhook gets none |
| `Admin\CheckoutSettings` | Cleans the posted Checkout and Advanced values | card fields only for a Pro account with a public key; IDs must match the API's patterns; a bad colour keeps the saved one |
| `Admin\Flash` | Notices across the redirect after a post | const `TRANSIENT_PREFIX = 'routable_notice_'` + user ID, 60 s; never holds a key |
| `Admin\View`, `Admin\Redirect`, `Admin\AdminAssets` | Templates, redirects, the admin bundle | `AdminAssets` sets `window.routableAdmin` (below) |

Key format checks in `connect()`: `^sk_(test|live)_[A-Za-z0-9]+$`, `^pk_(test|live)_[A-Za-z0-9]{32}$`, both the same
environment, and the account's `livemode` matching it. Lite account → integration forced to `redirect`, the inline
radio disabled with a short note. The public key is entered by hand: no endpoint ever returns it. Its field shows only
when `account_mode` is `pro`, so a first connection asks for endpoint and secret key, and a Pro account then gets the
field (the wizard stays on the connect step once more). A form without the field keeps the saved key for the same
endpoint and environment, and clears it otherwise.

`Api\AccountCheck` (a `Registrable`, WP-Cron hook `routable_daily_account_check`, scheduled on `init`, cleared on
deactivation) calls `ConnectionService::refresh()` once a day when connected. Going Lite moves checkout to `redirect`
and keeps the public key; going back to Pro doesn't restore card fields by itself. A failed check keeps the saved mode
and logs a warning. Then `EndpointManager::add_events()` adds to the saved endpoint the events an earlier version didn't ask for.

### Builder 2: payments, return page, refunds, webhooks

| Class | Role | Public API |
|---|---|---|
| `Payments\PaymentProcessor` | Creates the payment (redirect, inline) | consts `TOKEN_FIELD = 'routable_card_token'`, `TOKEN_PATTERN`, `MAX_CALLS = 8` (the most API calls one attempt makes under the lock), `LOCK_TTL` (`MAX_CALLS` × `ClientFactory::WORST_CASE_SECONDS` + 30); `__construct( Options, ClientFactory, OrderLock, StatusSync, ReturnPage, Logger, Customers )`, `process( WC_Order $order, string $card_token = '' ): array{result: 'success', redirect: string}` (throws `PaymentException`) |
| `Payments\Customers` | Signed-in shoppers as Routable customers | `const META_PREFIX = '_routable_customer_'`; `__construct( Options )`, `for_order( WC_Order ): ?array`, `for_open_payment( WC_Order ): ?array`, `pin( WC_Order, ?array ): void`, `remember( WC_Order, Payment ): void`, `is_refusal( ?array, RoutableException ): bool`, `next( WC_Order, array, RoutableException ): ?array`, `static read_back( mixed ): ?array` |
| `Payments\CustomerRefusedException` | Inside `PaymentProcessor`: a card fields payment to send again with another customer | `__construct( RoutableException $refusal )` |
| `Payments\StatusSync` | The one place an order follows a payment | `__construct( ClientFactory, OrderLock, Logger )`, `apply( WC_Order, Payment ): Outcome`, `refresh( WC_Order ): Outcome`, `refresh_payment( WC_Order ): ?Payment` (null too when the payment was let go for another total), `sync( WC_Order, string $payment_id ): Outcome`, `adopt( WC_Order, string $payment_id ): Outcome` (an untracked payment made for this order here; both throw `OrderBusyException` when an approval was left undone), `saved_outcome( WC_Order ): Outcome`, `static pays( WC_Order, Payment ): bool` (the payment's amount and currency are the order's total and currency now), `static outcome_of( Payment ): Outcome`, `static message_of( Payment ): string`, `static was_let_go( WC_Order ): bool` (the customer's last payment was let go for another total), `static let_go_message(): string`, `static belongs( WC_Order, string ): bool`, `static canceled( WC_Order ): list<string>`, `static list_earlier( WC_Order, string ): void`, `static made_for( WC_Order, array $metadata ): bool`, `static site(): string`, `static is_paid( WC_Order ): bool` |
| `Payments\Refunds` | Woo refunds ↔ /v1/refunds | `__construct( ClientFactory, Options, Logger )`, `refund( WC_Order, ?float $amount, string $reason ): bool\|WP_Error` (on `amount_too_large` it reads the payment and its refunds to say what's left: captured, less refunded and pending), `apply( WC_Order, Refund ): void` (finds the WC refund by `re_…`, else by `metadata.woo_refund_id` for a webhook that came before the ID was saved), `sync( WC_Order, string $refund_id ): void` |
| `Payments\Idempotency` | Keys | `const PREFIX = 'woo'`; `static inline_key( string $install_id, int $order_id, string $token, int $retry = 0 ): string`, `static redirect_key( string $install_id, int $order_id, int $attempt ): string`, `static fingerprint( WC_Order ): string` |
| `Payments\OrderLock` | Atomic per-order lock (`INSERT IGNORE` in the options table) | consts `OPTION_PREFIX = '_routable_lock_'`, `STATUS = 'status_'`; `acquire( int $order_id, int $ttl_seconds = 60, string $scope = '' ): bool`, `release( int $order_id, string $scope = '' ): void`. Scope '' guards paying the order, `STATUS` marking it paid or failed |
| `Payments\Voucher` | A voucher paid later (`next_action.voucher`: Multibanco on Stripe) | `method`, `entity` ('' for none), `reference`, `amount`, `currency`, `expires_at`, `url` (our `https://{host}/go/{code}` only, else ''); `static of_payment( Payment ): ?Voucher`, `static of_order( WC_Order ): ?Voucher` (checked again on read: an unusable field is none), `save_on( WC_Order )`, `method_name()`, `amount_text()`, `expired( DateTimeImmutable )` |
| `Payments\PayLaterOrders` | Orders paid after checkout | `register()`; `keep_unpaid()` on `woocommerce_cancel_unpaid_order` (kept until the method's `pays_within_days` from the order: its gateway's method, else `_routable_paying_with`, else its voucher's); `on_hold_email()` on `woocommerce_email_enabled_customer_on_hold_order` (off for a voucher order); `customer_voucher()` on `woocommerce_order_details_before_order_table` (while pending or on hold and payable, with "View voucher" for a go link); `admin_voucher()` on `woocommerce_admin_order_data_after_order_details` (while pending or on hold, never the link: opening it would count as the customer's open) |
| `Payments\Money` | Minor units | `static decimals( string $currency ): int`, `static to_minor( float\|int\|string, string ): int`, `static from_minor( int, string ): string` |
| `Payments\Items` | Woo breakdown → items, only when exact | `const MAX_LINES = 50`; `static for_order( WC_Order, int $amount, string $currency ): list<array{name, sku?, quantity, unit_amount}>` |
| `Rest\WebhookController` | `POST /wp-json/routable/v1/webhook` | consts `NAMESPACE`, `ROUTE`; `__construct( Services )`, `register()`, `register_routes()`, `handle( WP_REST_Request ): WP_REST_Response` |
| `Rest\StatusController` | `GET /wp-json/routable/v1/orders/{id}/status` | consts `NAMESPACE`, `ROUTE`; `__construct( Services )`, `register()`, `register_routes()`, `handle( WP_REST_Request ): WP_REST_Response\|WP_Error`, `static url( WC_Order ): string` |
| `Webhooks\EndpointManager` | Auto-created webhook endpoint | `const EVENTS`; `__construct( Options, ClientFactory, Logger )`, `url(): string`, `ensure(): WebhookEndpoint`, `add_events(): void` (the daily check: only adds the events missing from the saved endpoint), `status(): ?WebhookEndpoint`, `recreate(): WebhookEndpoint`, `remove(): void` (the Webhooks tab's Delete: throws when refused and changes nothing; with no endpoint, the tab offers only Create webhook), `delete(): void` (disconnecting: always clears), `delete_old( string $id, string $origin, string $key ): bool` (the key changed: the same account's goes through the new key, another's through the old; always clears) |
| `Webhooks\EventHandler` | Verified event → order | `__construct( StatusSync, Refunds, Logger )`, `handle( Event ): void`, `static summary( Event ): array<string, string>` (what the log may say about an event) |
| `Frontend\ReturnPage` | "Confirming your order" page (PHP side) | consts `QUERY_VAR = 'routable-return'`, `POLL_INTERVAL = 5`, `TIMEOUT = 120`; `__construct( Services )`, `register()`, `query_vars( array ): array` (the `query_vars` filter), `url( WC_Order ): string`, `maybe_render(): void`, `script_data( WC_Order ): array`, `static retry_url( WC_Order ): string` (checkout while the cart holds the order, else its pay page; also the hosted `cancel_url`) |
| `Support\Logger` | `wc_get_logger()`, source `wp-routable`, secrets stripped, `trace` and the scope on every line | `const SOURCE`; `__construct( Options )`, `info()` (debug log only), `warning()`, `error()`, `webhook()` (`log_webhooks` only): `( string $message, array $context = [] ): void`; `request()` (`log_requests` only), `response()` (`log_responses` only): `( string $message, array $context = [], ?array $body = null ): void`; `api_error( string $message, array $context, bool $retrying, ?array $body = null ): void` (always; the body with `log_responses` only) |
| `Support\ApiLogger` | The SDK's `logger`, set by `ClientFactory` on every client | Implements `Routable\Woo\Vendor\Routable\Log\Logger`; `__construct( Logger )`, `log( LogEvent ): void` |
| `Support\LogContext` | The request's trace ID and the IDs being worked on | `const FIELDS`; `static trace(): string`, `static fields(): array`, `static with( array $fields, callable $work ): mixed`, `static reset(): void` |

Payment flow rules (spec):
- **Guard**: under `OrderLock` (held `LOCK_TTL`), first replay a pending card fields request (below), then refresh
  the current payment; refuse (notice) when it's approved or still `processing` / `requires_action` /
  `requires_capture`. A lock already held → "This order is being paid already."
- **Lost answers** (spec: never re-send a payment to find out): an inline request is saved on the order
  (`PENDING_REQUEST`: key + the order's fingerprint + params, token included) and the order saved *before* the call. An answer (a payment, or
  a 4xx refusal other than 401/409/429) clears it; no answer, a 5xx after the retries, 401/409/429 or PHP stopping
  mid-call keep it. The next `process()` for the order replays it with the same key and token before anything else:
  the payment it made (or makes now) is saved and answered as usual (approved → thank-you page, action → 3DS,
  pending → return page); failed or refused → this attempt goes on with its new token; still no answer → "could not
  be processed", nothing new sent. A payment whose answer never came back is also caught by its webhook:
  `EventHandler` → `StatusSync::adopt()` when the event's and the retrieved payment's `metadata.woo_order_id` and
  `woo_site` are this order and this site; it then pays an unpaid order or is noted on a paid one.
- **Replay after a total change** (the customer changed the cart and the same pending order was recalculated): the
  saved fingerprint differs from `Idempotency::fingerprint()` now (a request saved without one uses its own
  `amount:currency`). The replay is still sent, to learn what it made, but its payment never pays the order:
  approved → listed in `CANCELED_PAYMENTS`, noted "Refund pay_… in your Routable dashboard", and this attempt goes on
  with the new token; failed or refused → this attempt goes on; still `processing` / `requires_action` /
  `requires_capture` (it can't be cancelled and may yet be paid) → it becomes the current payment with its own
  fingerprint; `requires_action` with an https `next_action.url` sends the customer to finish that 3-D Secure (it
  can't end without them), and its return goes through the total check below (let go → "Your order total changed.
  Please pay again."); otherwise the customer sees "An earlier payment for this order is still open. Please try
  again in about 30 minutes." and the guard refuses new payments until it ends (at worst its checkout expiry); if it
  succeeds it's let go (below).
  Safest choice: never two charges in flight for one order, and never one marked paid for the wrong total.
- **Total check**: every path that pays an order (current payment, earlier one, adopted one) does so only when
  `Money::to_minor( total )` and the currency equal the payment's `amount` and `currency` (`StatusSync::pays()`,
  checked again under the status lock). Otherwise the payment is listed as earlier, noted once ("Routable payment
  pay_… of 49.99 EUR succeeded, but this order's total is 74.99 EUR, so it was not marked paid. Refund pay_… in your
  Routable dashboard.", `REFUND_NOTED`), and the order stays unpaid; a current payment is let go
  (`_routable_payment_id` and status cleared), so the customer can pay the new total. A customer on the return page
  or its status poll for a let-go payment (`StatusSync::was_let_go()`: unpaid, no current payment, the latest
  `CANCELED_PAYMENTS` entry in `REFUND_NOTED`) is treated as failed: sent to `ReturnPage::retry_url()` with "Your
  order total changed. Please pay again." (the poll answers `failed`, that `message`, `redirect` = the return page).
- **Earlier payments**: one in `CANCELED_PAYMENTS` that succeeds for the order's total pays an unpaid order and
  becomes current; the one it replaces is listed there too (and cancelled while still open), so a second success is
  noted for the merchant: "Refund pay_… in your Routable dashboard" (a WooCommerce refund would go to the order's own
  payment).
- **Status changes**: paid / failed under `OrderLock::STATUS` with the order read again (`wc_get_order`) first (the
  processor saves the order before applying, so its new payment is the stored current one): the webhook, the status
  poll and the return page can't each complete the order. Only the stored order's current payment moves it: a
  failure of a payment replaced meanwhile changes nothing; an approval of one, or any approval while the lock is held,
  is left undone and `sync()` / `adopt()` throw `OrderBusyException`, so the webhook answers 409 `order_busy`, the
  event isn't marked handled, and Routable delivers it again (other callers just leave it: the webhook settles it).
- **Redirect**: one payment per order, key `woo-{install_id}-{order_id}-r{attempt}`. Same key while
  `Idempotency::fingerprint()` is unchanged (a replay returns the same `checkout.url`); a change cancels the old
  payment (`payments->cancel`, a conflict is fine), bumps `ATTEMPT`, new key. Params: `amount`, `currency`,
  `return_url` = `ReturnPage::url()`, `routing_profile` and `checkout_brand` when set, `items` (setting on and exact),
  `description` ("Order {number}"), `metadata` `{woo_order_id, woo_site}`, `cancel_url` = `ReturnPage::retry_url()`, `locale` = `CheckoutLanguage::for_customer()`.
  Answer: redirect to `checkout.url`.
- **Inline**: token must match `TOKEN_PATTERN`; key `woo-{install_id}-{order_id}-{otok}`. Params: `card_token`,
  `return_url`, `sync: true`, `routing_profile`, `items`, `description`, `metadata`. No `type`, `checkout_brand`,
  `cancel_url`, `expires_in`, `locale`. Outcome via `StatusSync::apply`: approved → `$order->get_checkout_order_received_url()`;
  action → `next_action.url`; failed → `PaymentException` with the decline message (new token needed: the token is
  single use); pending (sync timed out) → `ReturnPage::url()`. `card_token_used` / `card_token_expired` → "Please
  enter your card again."
- **Capture**: automatic only, one call (no capture request from the plugin).
- **Customer**: no saved cards for now; no `save_card`. Each detail goes only when the order has it: no blank entries.
  Orders with a Woo user (`$order->get_customer_id() > 0`) always name a customer (no setting); guests never do. The
  `cus_…` ID is kept in user meta `_routable_customer_{acct_…}_{live|test}`, so another connected account or mode never
  sends it (rolling a key keeps the account, so it keeps the customers).
  - Signed in, no saved ID: `create: true`, billing `email`, `name`, `phone` (left out when the API wouldn't take it),
    `metadata` `{woo_customer_id, woo_site}`. No billing email: sent as a guest. Saved ID: `{id}` alone.
  - Guest: `create: false` with what the order has of `email`, `name`, `phone`, so the payment page fills them in; no
    customer is kept. None of them: no `customer`.
  - The ID in the answer is saved whatever the outcome, on a replay too.
  - Customer data never stops a payment. A 400, 404 or 422 with `param` `customer` or `customer.*` is sent again under a
    new key (a refusal is kept under its key), and the token isn't spent: ID gone or refused → forgotten, `create: true`
    details; refused `create: true` details → `create: false` without the refused field (none left → no `customer`);
    refused `create: false` → no `customer`. The next order tries again.
  - An open hosted payment sent again keeps what it was made with (`_routable_customer_sent`), so its key still answers;
    a changed billing email moves it to the next attempt. A card fields token sent again after the ID was saved gets
    `idempotency_key_reused`: nothing's left to replay, and the shopper is asked for the card again.
- **Items**: products, shipping, fees, tax (when prices exclude tax), coupon discount as one negative line; only when
  `Σ quantity × unit_amount === amount`, ≤ 50 lines, else none.
- **Webhook**: raw body + `Webhook-Signature` header → `\Routable\Woo\Vendor\Routable\Webhook::constructEvent( $body, $header, $secret )`.
  400 on any failure (no detail), 500 `processing_failed` when the API can't be reached, 409 `order_busy` when an
  approval was left undone (both retried by Routable), 200 `{received: true}` otherwise. An event whose metadata lacks
  `woo_order_id` or `woo_site` isn't this plugin's, and one whose `woo_site` isn't exactly this site is another store's
  on the same account: 200, no look-up, nothing logged (`EventHandler::skips()`). The exception is a refund made
  elsewhere, which has no metadata of ours: it's looked up by its payment and still logs nothing when no order here was
  paid by it. With both keys and this site, the order comes from
  `metadata.woo_order_id`, and an order not found (or not paid by that payment) is a warning, whatever the log
  settings. It's acted on only when the order's `_routable_payment_id` (or an earlier one) is that payment, or through
  `StatusSync::adopt()` (see Lost answers). Dedupe by `HANDLED_EVENTS`.
- **Refunds**: `refunds->create( ['payment_id' => pay_…, 'amount' => minor, 'metadata' => ['woo_order_id', 'woo_site',
  'woo_refund_id', 'woo_reason' (the merchant's free text, cut to 500)]], key )`, key
  `woo-{install_id}-{order_id}-refund-{wc_refund_id}`. The API's `reason` is an enum
  (`requested_by_customer`, `duplicate`, `fraudulent`, `other`): leave it out. A note now, another on
  `refund.succeeded` / `refund.failed`.
- **Refunds made outside WooCommerce** (Routable dashboard): `refund.succeeded` of the order's current payment →
  `wc_create_refund( amount, reason 'Routable refund re_…', order_id, refund_payment false, restock_items false )` under
  the status lock (busy → 409 `order_busy`, retried). WooCommerce lowers what's left, makes an order with nothing left
  Refunded and sends its own refund email. Recorded once: found by `re_…`, `metadata.woo_refund_id` or the reason. An
  amount over what's left, or another currency, isn't recorded: a note and a warning.
- **Paid later** (`StatusSync`, `PayLaterOrders`): a current payment waiting on a voucher (`requires_action`,
  `next_action.type` `voucher`) keeps it on the order (`_routable_voucher`) and, under the status lock with the order
  read again, puts a pending (or failed, paid again) order On hold with a private note: method, entity, reference,
  amount and pay-by date in UTC, never the link. A busy lock asks for the webhook again. WooCommerce takes the stock on
  hold and never cancels an on-hold order; its On hold email isn't sent for one. Paid: `payment_complete()` as any
  other. Unpaid (expired, cancelled, failed): `failed`, and as WooCommerce gives stock back only to cancelled or pending
  orders, `wc_maybe_increase_stock_levels()`. Every payment applied also keeps the method its customer is paying with
  (`_routable_paying_with`, from its last card's `source`), so an order on the one option paid with Multibanco is kept
  from WooCommerce's unpaid order clean-up too. No email is ever sent for a voucher.
- **Partly paid in crypto** (`StatusSync::keep_partly()`): a current payment `partially_paid` puts a pending (or failed)
  order On hold with a private note of what arrived and what's left, and notes it again when that changes
  (`_routable_partly_paid`). An order in any other status, and one whose earlier payment it is, only gets the note. The
  order takes no new payment meanwhile. A busy lock asks for the webhook again.
- **Money after a payment closed** (`payment.late_payment`): a private note with what arrived; the order is unchanged.
- **Set to Refunded by hand** (`ManualRefundNote`): on `woocommerce_order_status_refunded` at priority 5, before
  WooCommerce's `wc_order_fully_refunded` records what's left with no gateway call. A Routable order that still has an
  amount left gets the note "Marked refunded in WooCommerce. No money was returned through Routable." Nothing is
  refunded from a status change.

### Builder 3: front end

| Class / file | Role | Public API / contract |
|---|---|---|
| `Frontend\Assets` | Registers handles, passes data | consts `ELEMENTS = 'routable-elements'`, `CLASSIC = 'wp-routable-classic'`, `BLOCKS = 'wp-routable-blocks'`, `CONFIRM = 'wp-routable-confirm'`, `ADMIN = 'wp-routable-admin'`; `__construct( Services )`, `register()`, `register_scripts(): void`, `enqueue_classic(): void`, `checkout_data(): array`, `payment_fields(): void`, `static description_html( Options ): string` (the description through `woocommerce_gateway_description`, `wp_kses_post`, `wptexturize`, `wpautop`: both checkouts show this) |
| `Blocks\PaymentMethod` | `AbstractPaymentMethodType`, name `routable` | `__construct( Options, Assets )`, `initialize()`, `is_active(): bool`, `get_payment_method_script_handles(): ['wp-routable-blocks']`, `get_payment_method_data(): array` (title through `FormFields::title_or_default()`; `notices`: on the checkout page, not an endpoint, the session's error notices, taken out of the session because the block never prints them and WooCommerce refuses the next Place order with any it finds, before the gateway runs; the script shows them with `core/notices` in `wc/checkout`) |
| `templates/checkout/card-fields.php` | Classic container | `[data-routable-card-fields]` mount point; hidden `input[name=routable_card_token][data-routable-card-token]` |
| `assets/src/shared/card-fields.js` | Wrapper around `window.RoutableElements` | `mountCardFields( { container, publicKey, appearance, locale } ) → { ready, createToken, appearance, destroy }` |
| `assets/src/classic/index.js` | Shortcode checkout + order-pay | mount on `updated_checkout` when Routable is selected (when WooCommerce replaced the payment section, the mounted fields go back in place of the new empty container instead of being made again); `checkout_place_order_routable` → `createToken()` → fill the hidden input → submit; `{invalid}` stops the submit (fields show the errors); `{error}` → a checkout notice |
| `assets/src/blocks/index.js` | Checkout block | `registerPaymentMethod( { name: 'routable', label, content, edit, canMakePayment, ariaLabel, supports } )`; the description from `descriptionHtml` (`RawHTML`), else the plain `description`; inline `onPaymentSetup` → `createToken()` → `{ type: 'success', meta: { paymentMethodData: { routable_card_token } } }` or `{ type: 'error', message }` |
| `assets/src/confirm/index.js`, `confirm.scss` | Confirming page | poll `statusUrl` at once and every `interval` ms; follow `redirect`; after `timeout` ms show "still confirming" and reveal `[data-routable-confirm-link]`; spinner in `currentColor`, still under `prefers-reduced-motion: reduce` |

`elements.js` URL: `Settings\Endpoint::elements_script( $options->endpoint() )`, i.e.
`https://pay.<domain>/elements/v1/elements.js` where the API endpoint is `api.<domain>` (`_elements/README.md` "Deploy",
docs/04 §4.7). Mount: `RoutableElements.mount( { container, publicKey, appearance, locale } )`. `createToken()` →
`{ token: 'otok_…', card: { brand, last4, expMonth, expYear }, expiresAt }` | `{ invalid: true }` | `{ error, code? }`;
one call at a time; tokens last 30 minutes and work once. After a decline (`declined`) the order's payment stays open and
the next token's card goes on it: the plugin sends the same request and the API answers the same payment.

### Builder 4: tooling and tests infrastructure

Owns `composer.json` scripts, `package.json` scripts, `phpunit.xml.dist`, `phpcs.xml.dist`, `phpstan.neon.dist`,
`jest.config.js`, `tests/php/bootstrap.php`, `tests/php/TestCase.php`, `tests/php/Stubs/` (small fakes of
`WC_Payment_Gateway`, `WC_Order`, `WC_Order_Refund`, `WP_REST_Request`, `WP_REST_Response`, `WP_Error`,
`AbstractPaymentMethodType`, `PaymentMethodRegistry`, required from the bootstrap; Brain Monkey for functions),
an SDK `HttpClient` fake (`tests/php/Fakes/FakeHttpClient.php`: queued `Response`s, records `Request`s),
`tests/php/Fakes/FakeWpdb.php` (the options rows the locks use), `tests/js/setup.js` (fakes of
`window.wc.wcBlocksRegistry`, `wc.wcSettings`, `wp.element`; the `RoutableElements` fake is `fakeElements()` in
`tests/js/helpers/elements.js`),
`readme.txt` (full content), `README.md`, a `.pot` script, CI-ready `composer check` / `npm test` / `npm run build`.

## Options (one array: `woocommerce_routable_settings`)

All values are strings (`yes`/`no` for switches), read and written only through `Settings\Options`.

| Key | Tab | Default | Meaning |
|---|---|---|---|
| `enabled` | Checkout | `no` | Gateway on |
| `title` | Checkout | '' | Checkout label (FormFields gives the translated default, "Online Card Payment"; a saved label is never changed) |
| `payment_logos` | Checkout | '' | Comma-separated logo IDs in display order (`Settings\PaymentLogos`), files in `assets/logos/`; none by default |
| `logo_position` | Checkout | `after` | Which side of the label the logos go: `after` or `before` |
| `description` | Checkout | '' | Text under the label |
| `endpoint` | Connection | '' | Normalised origin, `https://api.example.com` |
| `secret_key` | Connection | '' | `sk_…`, server only, redacted in debug output |
| `public_key` | Connection | '' | `pk_…`, entered by hand |
| `account_id` | Connection | '' | From GET /v1/account |
| `account_name` | Connection | '' | From GET /v1/account |
| `account_mode` | Connection | '' | `pro` / `lite`; saved on connect, on Check again and by the daily `Api\AccountCheck` |
| `account_livemode` | Connection | `no` | From GET /v1/account |
| `routing_profile` | Checkout | '' | `rp_…`, '' = account default |
| `checkout_brand` | Checkout | '' | `cb_…`, redirect only |
| `checkout_language` | Checkout | '' | '' (the site's language, `determine_locale()`, English when we don't have it) / `en` / `es` / `zh` (Simplified) / `pt` / `fr`; `Settings\CheckoutLanguage` |
| `checkout_methods` | Checkout | `one` | `one`: the Routable gateway alone, its page offering every way to pay. `choose`: each ticked method its own gateway (`Settings\CheckoutMethods`) |
| `method_card`, `method_paypal`, `method_klarna`, `method_afterpay`, `method_affirm`, `method_amazon_pay`, `method_cashapp`, `method_kakao_pay`, `method_ideal`, `method_bancontact`, `method_p24`, `method_trustly`, `method_multibanco`, `method_crypto` | Checkout | `no` | Each method's tick, counted only while `checkout_methods` is `choose`. A method gateway's WooCommerce switch sets its tick |
| `integration` | Checkout | `redirect` | `redirect` / `inline` (effective: `Options::integration()`) |
| `appearance_theme` | Inline | `auto` | `auto` / `light` / `dark` |
| `color_primary`, `color_background`, `color_text`, `color_text_secondary`, `color_placeholder`, `color_border`, `color_danger` | Inline | '' | The light set: `#rgb` / `#rrggbb`, '' = the fields' own |
| The same keys ending `_dark` | Inline | '' | The dark set. The theme shows and sends its own set, `auto` both; the other keeps its values |
| `send_items` | Checkout | `yes` | Send the order breakdown when exact |
| `webhook_endpoint_id` | Webhooks | '' | `we_…` |
| `webhook_secret` | Webhooks | '' | `whsec_…`, redacted in debug output |
| `debug_log` | Advanced | `no` | Info lines in the log |
| `log_requests` | Advanced | `no` | Every API request in the log, status checks too |
| `log_responses` | Advanced | `no` | Every API response in the log, status checks too |
| `log_webhooks` | Advanced | `no` | Webhook summaries in the log: received, signature result, then applied, ignored or retried |
| `keep_data` | Advanced | `no` | Keep the settings and customer IDs when the plugin is deleted; also chosen when deactivating |
| `install_id` | internal | '' | 12 hex chars, made on activation; in every idempotency key |
| `wizard_done` | internal | `no` | Wizard finished |

Other stored data: transient `routable_wizard_redirect` (60 s after activation); lock rows `_routable_lock_{order_id}`
and `_routable_lock_status_{order_id}` in the options table (not autoloaded); a short transient per order for the
status endpoint's throttle (`routable_status_{order_id}`, 3 s); a flash notice transient per admin user
(`routable_notice_{user_id}`, 60 s). `uninstall.php` deletes all of these.

## Order meta (`Payments\OrderMeta`)

| Key | On | Value |
|---|---|---|
| `_routable_payment_id` | order | Current `pay_…` (also the transaction ID once paid) |
| `_routable_payment_status` | order | API status last seen |
| `_routable_idempotency_key` | order | Key the current payment was created with |
| `_routable_payment_fingerprint` | order | `amount:currency` (minor units) of the current redirect payment |
| `_routable_attempt` | order | Redirect attempt, from 1 |
| `_routable_integration` | order | `redirect` / `inline` |
| `_routable_method` | order | The current hosted payment's `payment_method`: `card`, a method, or '' for none. An open payment is reused only for the same one |
| `_routable_livemode` | order | `yes` / `no` |
| `_routable_canceled_payments` | order | Earlier `pay_…` (cancelled, replaced, or adopted from a webhook), comma separated, last 20 |
| `_routable_pending_request` | order | JSON `{key, fingerprint, params}` of a card fields payment sent but not answered yet; replayed first, cleared on an answer |
| `_routable_customer_sent` | order | JSON `customer` the hosted payment was made with, or `none` |
| `_routable_customer_{acct_…}_{live\|test}` | user | The shopper's `cus_…` at that account and mode; deleted on uninstall unless `keep_data` is on |
| `_routable_voucher` | order | JSON `{method, entity, reference, amount, currency, expires_at, url}` of the voucher the current payment waits on (`Payments\Voucher`) |
| `_routable_paying_with` | order | The method the current payment's customer is paying with (its last card's `source`, a `Settings\Method` id besides card); none otherwise |
| `_routable_refund_noted` | order | `pay_…` already noted for a refund in the Routable dashboard, comma separated, last 20 |
| `_routable_handled_events` | order | Last 50 `evt_…` applied, comma separated |
| `_routable_refund_id` | WC_Order_Refund | `re_…` |
| `_routable_refund_status` | WC_Order_Refund | API status last seen |

## REST routes (namespace `routable/v1`)

| Route | Method | Auth | Answer |
|---|---|---|---|
| `/wp-json/routable/v1/webhook` | POST | Signature (`Webhook-Signature`, raw body) | 200 `{received: true}`; 400 `{code: invalid_signature}` |
| `/wp-json/routable/v1/orders/{id}/status?key=wc_order_…` | GET | Order key (`hash_equals`), else 404 | 200 `{status: approved\|failed\|action\|pending, redirect?, message?}`, `Cache-Control: no-store` |

## Pages and URLs

- Return page (`return_url`): `home_url( '/?routable-return={order_id}&key={order_key}' )`, rendered on
  `template_redirect` inside the theme's header and footer, `noindex`, `no-store`.
- Wizard: `admin.php?page=wp-routable-setup&step=connect|checkout|webhooks|done`.
- Settings: `admin.php?page=wc-settings&tab=checkout&section=routable&routable_tab=connection|checkout|webhooks|advanced`.

## JS entry points and data from PHP

| Bundle | Handle | Loaded on | Data |
|---|---|---|---|
| `build/blocks.js` | `wp-routable-blocks` | Checkout block (via `PaymentMethod`) | `getSetting( 'routable_data' )` = `checkout_data()` + `{ title, description, descriptionHtml, logos, logoPosition, supports }` |
| `build/classic.js` | `wp-routable-classic` | Shortcode checkout, order-pay | `window.routableCheckout` = `checkout_data()` |
| `build/confirm.js` + `build/confirm.css` | `wp-routable-confirm` | Return page | `window.routableConfirm` = `{ statusUrl, interval: 5000, timeout: 120000, orderUrl, i18n }` |
| `build/admin.js` | `wp-routable-admin` | Settings screen, wizard | `window.routableAdmin` = `{ isPro, hasPublicKey, inlineOnly, redirectOnly, themeField, lightOnly, darkOnly, i18n }` (builder 1) |
| `pay.<domain>/elements/v1/elements.js` | `routable-elements` | Wherever inline card fields show | none (`window.RoutableElements`) |

`checkout_data()` = `{ integration: 'redirect'|'inline', publicKey?, appearance?: { theme, variables? }, locale?, tokenField:
'routable_card_token', i18n: {...} }`; `publicKey`, `appearance` and `locale` only for inline. Never the secret key or the
webhook secret. Script translations: `wp_set_script_translations( handle, 'wp-routable', path/languages )`.

## Hooks used

| Hook | Where |
|---|---|
| `before_woocommerce_init` | `Plugin::declare_compatibility` |
| `plugins_loaded` | `Plugin::init` |
| `init` | `Plugin::load_textdomain` |
| `woocommerce_payment_gateways` | `Plugin::add_gateway` |
| `woocommerce_blocks_payment_method_type_registration` | `Plugin::register_blocks` |
| `plugin_action_links_wp-routable/wp-routable.php` | `Plugin::action_links` |
| `admin_notices` | `Plugin::missing_woocommerce_notice`; settings/wizard notices (builder 1) |
| `woocommerce_update_options_payment_gateways_routable` | `Gateway` → `process_admin_options` |
| `admin_menu`, `admin_init`, `admin_enqueue_scripts` | `Wizard`, `SettingsScreen` |
| `rest_api_init` | `WebhookController`, `StatusController` |
| `query_vars`, `template_redirect` | `ReturnPage` |
| `wp_enqueue_scripts` | `Assets` |
| `woocommerce_cancel_unpaid_order`, `woocommerce_email_enabled_customer_on_hold_order`, `woocommerce_order_details_before_order_table`, `woocommerce_admin_order_data_after_order_details` | `PayLaterOrders` |
| `woocommerce_checkout_place_order_routable` (JS event `checkout_place_order_routable`) | classic bundle |
| activation / deactivation | `Plugin::activate` (install ID, wizard transient), `Plugin::deactivate` (transient only) |

## Ownership

| Builder | Owns |
|---|---|
| Integrator | `wp-routable.php`, `uninstall.php`, `src/{Autoloader,Plugin,Services}.php`, `src/Contracts/`, `src/Settings/Options.php`, `src/Payments/{OrderMeta,Outcome,PaymentException}.php`, `src/Admin/ConnectionException.php`, `src/Api/NotConnectedException.php`, `src/Gateway/Gateway.php`, `webpack.config.js`, `docs/ARCHITECTURE.md` |
| 1 settings/admin | `src/Settings/{Endpoint,Appearance,FormFields}.php`, `src/Api/{ClientFactory,Account,AccountInfo}.php`, `src/Admin/{SettingsScreen,Wizard,ConnectionService}.php`, `templates/admin/`, `assets/src/admin/`, their tests |
| 2 payments | `src/Payments/{PaymentProcessor,StatusSync,Refunds,Idempotency,OrderLock,Money,Items}.php`, `src/Rest/`, `src/Webhooks/`, `src/Frontend/ReturnPage.php`, `src/Support/{Logger,ApiLogger,LogContext}.php`, `templates/confirm.php`, their tests |
| 3 front end | `src/Frontend/Assets.php`, `src/Blocks/`, `templates/checkout/`, `assets/src/{blocks,classic,confirm,shared}/`, `tests/js/` (except `setup.js`) |
| 4 tooling | `composer.json`, `package.json`, `phpunit.xml.dist`, `phpcs.xml.dist`, `phpstan.neon.dist`, `jest.config.js`, `tests/php/{bootstrap.php,TestCase.php,Stubs/,Fakes/}`, `tests/js/setup.js`, `readme.txt`, `README.md`, `languages/` |

## Commands

```
composer install          # dev tools (vendor/ is git-ignored)
composer test             # PHPUnit (tests/php/Unit)
composer stan             # PHPStan level 8 with WordPress + WooCommerce stubs
composer cs               # WordPress Coding Standards (phpcbf: composer cs:fix)
npm install && npm run build && npm test
```
