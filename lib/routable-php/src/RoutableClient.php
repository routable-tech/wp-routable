<?php

declare(strict_types=1);

namespace Routable;

use Routable\Exception\InvalidArgumentException;
use Routable\Http\CurlHttpClient;
use Routable\Http\HttpClient;
use Routable\Internal\Requester;
use Routable\Internal\Sleeper;
use Routable\Internal\SystemSleeper;
use Routable\Log\Logger;
use Routable\Service\AccountService;
use Routable\Service\CardService;
use Routable\Service\CheckoutBrandService;
use Routable\Service\CustomerService;
use Routable\Service\EventService;
use Routable\Service\PaymentLinkService;
use Routable\Service\PaymentService;
use Routable\Service\DisputeService;
use Routable\Service\RefundService;
use Routable\Service\RoutingProfileService;
use Routable\Service\WebhookDeliveryService;
use Routable\Service\WebhookEndpointService;

/**
 * The Routable API client: one per secret key.
 *
 * ```php
 * $routable = new \Routable\RoutableClient(getenv('ROUTABLE_API_KEY'));
 * $payment = $routable->payments->retrieve('pay_…');
 * ```
 *
 * The environment follows the key: `sk_test_…` talks to the sandbox (`https://api.routable.sh/v1`), `sk_live_…` to
 * production (`https://api.routable.tech/v1`). The key is a secret: keep it server-side; it never appears in this
 * object's debug output or in the SDK's exceptions.
 *
 * Options (all optional):
 * - `base_url` (string): another API root, e.g. a local gateway; required for keys of another prefix.
 * - `http_client` ({@see HttpClient}): how requests are sent; default {@see CurlHttpClient}.
 * - `max_retries` (int, default 2): retries of transport errors, 5xx, 429 and busy conflicts; 0 turns them off.
 * - `timeout` (float seconds, default 60): whole-request timeout of the default client. Card-token payments with
 *   `sync: true` wait up to 25 s on the API.
 * - `connect_timeout` (float seconds, default 10): connection timeout of the default client.
 * - `logger` ({@see Logger}): told about every attempt of every API call, with bodies cleaned by allowlist; off by
 *   default. Nothing it throws can change a call's result.
 *
 * Every request identifies the SDK as `User-Agent: routable-php/<version> PHP/<version>`.
 */
final class RoutableClient
{
    public const VERSION = '0.1.3';

    public const SANDBOX_BASE_URL = 'https://api.routable.sh/v1';

    public const PRODUCTION_BASE_URL = 'https://api.routable.tech/v1';

    private const OPTIONS = ['base_url', 'http_client', 'max_retries', 'timeout', 'connect_timeout', 'logger', 'sleeper'];

    /** Payments: create, retrieve, list, capture, cancel. */
    public readonly PaymentService $payments;

    /** Refunds: create, retrieve, list. */
    public readonly RefundService $refunds;

    /** Disputes: retrieve, list. You respond in your acquirer's own dashboard. */
    public readonly DisputeService $disputes;

    /** Payment links: create, retrieve, list, list their payments, deactivate. */
    public readonly PaymentLinkService $paymentLinks;

    /** Customers and their saved cards: create, retrieve, update, delete, list; listCards, retrieveCard, removeCard, unblockCard. */
    public readonly CustomerService $customers;

    /** Vaulted cards: retrieve, delete. */
    public readonly CardService $cards;

    /** Routing profiles (read only): retrieve, list. */
    public readonly RoutingProfileService $routingProfiles;

    /** Checkout brands (read only): retrieve, list, fetch a logo. */
    public readonly CheckoutBrandService $checkoutBrands;

    /** Webhook endpoints: create, retrieve, list, update, delete, roll the signing secret, list deliveries. */
    public readonly WebhookEndpointService $webhookEndpoints;

    /** Webhook deliveries: retrieve with each try, resend. */
    public readonly WebhookDeliveryService $webhookDeliveries;

    /** Events: retrieve, list, list where each was delivered. */
    public readonly EventService $events;

    /** The key's own account (ID, name, mode, environment): retrieve. Any working key may call it. */
    public readonly AccountService $account;

    private readonly string $baseUrl;

    /**
     * @param string $apiKey A secret key, `sk_test_…` (sandbox) or `sk_live_…` (production).
     * @param array{
     *     base_url?: string,
     *     http_client?: HttpClient,
     *     max_retries?: int,
     *     timeout?: float|int,
     *     connect_timeout?: float|int,
     *     logger?: Logger,
     *     sleeper?: Sleeper,
     * } $options See the class description. (`sleeper` is internal, for the SDK's own tests.)
     *
     * @throws InvalidArgumentException An empty key, an unknown key prefix without `base_url`, or a bad option.
     */
    public function __construct(#[\SensitiveParameter] string $apiKey, array $options = [])
    {
        $unknown = array_diff(array_keys($options), self::OPTIONS);
        if ($unknown !== []) {
            throw new InvalidArgumentException(\sprintf('Unknown option(s): %s. Known: %s.', implode(', ', $unknown), implode(', ', \array_slice(self::OPTIONS, 0, -1))));
        }
        if (trim($apiKey) === '') {
            throw new InvalidArgumentException('The secret key is empty. Pass sk_test_… or sk_live_….');
        }

        $this->baseUrl = self::resolveBaseUrl($apiKey, $options['base_url'] ?? null);

        $requester = new Requester(
            $apiKey,
            $this->baseUrl,
            self::httpClient($options),
            self::maxRetries($options['max_retries'] ?? 2),
            self::sleeper($options),
            self::logger($options['logger'] ?? null),
        );

        $this->payments = new PaymentService($requester);
        $this->refunds = new RefundService($requester);
        $this->disputes = new DisputeService($requester);
        $this->paymentLinks = new PaymentLinkService($requester);
        $this->customers = new CustomerService($requester);
        $this->cards = new CardService($requester);
        $this->routingProfiles = new RoutingProfileService($requester);
        $this->checkoutBrands = new CheckoutBrandService($requester);
        $this->webhookEndpoints = new WebhookEndpointService($requester);
        $this->webhookDeliveries = new WebhookDeliveryService($requester);
        $this->events = new EventService($requester);
        $this->account = new AccountService($requester);
    }

    /**
     * The API root requests go to, e.g. `https://api.routable.sh/v1`.
     */
    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Hides the secret key from `var_dump()` and `print_r()`.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl, 'apiKey' => '[redacted]'];
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function resolveBaseUrl(#[\SensitiveParameter] string $apiKey, mixed $baseUrl): string
    {
        if ($baseUrl !== null) {
            if (!\is_string($baseUrl) || !preg_match('#^https?://[^\s/]+#i', $baseUrl)) {
                throw new InvalidArgumentException('`base_url` must be an absolute http(s) URL, e.g. https://api.routable.sh/v1.');
            }

            return rtrim($baseUrl, '/');
        }
        if (str_starts_with($apiKey, 'sk_test_')) {
            return self::SANDBOX_BASE_URL;
        }
        if (str_starts_with($apiKey, 'sk_live_')) {
            return self::PRODUCTION_BASE_URL;
        }

        throw new InvalidArgumentException('A secret key starts with sk_test_ (sandbox) or sk_live_ (production); pass `base_url` to use another.');
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws InvalidArgumentException
     */
    private static function httpClient(array $options): HttpClient
    {
        if (isset($options['http_client'])) {
            if (!$options['http_client'] instanceof HttpClient) {
                throw new InvalidArgumentException('`http_client` must implement ' . HttpClient::class . '.');
            }

            return $options['http_client'];
        }

        return new CurlHttpClient(
            self::seconds($options['timeout'] ?? 60, 'timeout'),
            self::seconds($options['connect_timeout'] ?? 10, 'connect_timeout'),
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function seconds(mixed $value, string $name): float
    {
        if ((!\is_int($value) && !\is_float($value)) || $value <= 0) {
            throw new InvalidArgumentException(\sprintf('`%s` must be a number of seconds greater than 0.', $name));
        }

        return (float) $value;
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function maxRetries(mixed $value): int
    {
        if (!\is_int($value) || $value < 0) {
            throw new InvalidArgumentException('`max_retries` must be an integer of 0 or more.');
        }

        return $value;
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function logger(mixed $logger): ?Logger
    {
        if ($logger !== null && !$logger instanceof Logger) {
            throw new InvalidArgumentException('`logger` must implement ' . Logger::class . '.');
        }

        return $logger;
    }

    /**
     * The undocumented `sleeper` option lets the SDK's own tests run retries without waiting.
     *
     * @param array<string, mixed> $options
     *
     * @throws InvalidArgumentException
     */
    private static function sleeper(array $options): Sleeper
    {
        $sleeper = $options['sleeper'] ?? new SystemSleeper();
        if (!$sleeper instanceof Sleeper) {
            throw new InvalidArgumentException('`sleeper` must implement ' . Sleeper::class . '.');
        }

        return $sleeper;
    }
}
