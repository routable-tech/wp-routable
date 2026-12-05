<?php

declare(strict_types=1);

namespace Routable;

use Routable\Exception\SignatureVerificationException;
use Routable\Resource\Event;

/**
 * Verifies webhook signatures and turns verified requests into {@see Event}s.
 *
 * Every webhook request carries two headers:
 * - `Webhook-Id`: the event's ID (`evt_…`), the same on every retry and resend. Delivery is at least once and in
 *   no set order, so drop IDs you've already handled.
 * - `Webhook-Signature`: `t=<unix seconds>,v1=<hex>`, where `v1` is HMAC-SHA256 of `t + "." + raw body`, keyed
 *   with the endpoint's whole signing secret (`whsec_` included). While a secret is being rolled (24 hours) there
 *   is one `v1` per secret, and a request is accepted if any of them matches.
 *
 * Always verify the raw body exactly as received, before any JSON parsing: decoding and re-encoding changes the
 * bytes and breaks the signature.
 *
 * Plain PHP:
 * ```php
 * use Routable\Exception\SignatureVerificationException;
 * use Routable\Webhook;
 *
 * $payload = file_get_contents('php://input');
 * $header = $_SERVER['HTTP_WEBHOOK_SIGNATURE'] ?? '';
 *
 * try {
 *     $event = Webhook::constructEvent($payload, $header, getenv('ROUTABLE_WEBHOOK_SECRET'));
 * } catch (SignatureVerificationException $e) {
 *     http_response_code(400); // forged, tampered or replayed: don't act on it
 *     exit;
 * } catch (\UnexpectedValueException $e) {
 *     http_response_code(400); // signed by us, but not an event this SDK understands
 *     exit;
 * }
 *
 * if (!already_handled($event->id)) {
 *     match ($event->type) {
 *         'payment.succeeded' => queue_fulfilment($event->dataObject['id']),
 *         'refund.succeeded' => queue_refund_update($event->dataObject['id']),
 *         default => null, // ignore types you don't handle
 *     };
 * }
 * http_response_code(200); // answer within 10 seconds; do slow work in a background job
 * ```
 *
 * WordPress / WooCommerce REST route (`$request->get_body()` is the raw body):
 * ```php
 * add_action('rest_api_init', function () {
 *     register_rest_route('routable/v1', '/webhook', [
 *         'methods' => 'POST',
 *         'permission_callback' => '__return_true', // the signature is the authentication
 *         'callback' => function (WP_REST_Request $request) {
 *             try {
 *                 $event = \Routable\Webhook::constructEvent(
 *                     $request->get_body(),
 *                     (string) $request->get_header('webhook_signature'),
 *                     get_option('routable_webhook_secret'),
 *                 );
 *             } catch (\UnexpectedValueException $e) { // includes SignatureVerificationException
 *                 return new WP_REST_Response(['error' => 'invalid webhook'], 400);
 *             }
 *             if ($event->type === 'payment.succeeded') {
 *                 as_enqueue_async_action('routable_payment_succeeded', [$event->dataObject['id']]);
 *             }
 *             return new WP_REST_Response(null, 200);
 *         },
 *     ]);
 * });
 * ```
 *
 * When you roll a secret yourself and want to accept both while your deploy rolls out, pass both:
 * `Webhook::constructEvent($payload, $header, [$newSecret, $oldSecret])`.
 */
final class Webhook
{
    /** Name of the signature header. In PHP's `$_SERVER` it is `HTTP_WEBHOOK_SIGNATURE`. */
    public const SIGNATURE_HEADER = 'Webhook-Signature';

    /** Name of the header holding the event ID. In PHP's `$_SERVER` it is `HTTP_WEBHOOK_ID`. */
    public const ID_HEADER = 'Webhook-Id';

    /** How far, in seconds, a signature's timestamp may be from now, either way. */
    public const DEFAULT_TOLERANCE = 300;

    /** The signature scheme this SDK checks; others (`v0=`, future ones) are ignored. */
    public const SCHEME = 'v1';

    private function __construct() {}

    /**
     * Verifies the request's signature, then decodes the payload into an Event.
     *
     * @param string              $payload         the raw request body, exactly as received
     * @param string              $signatureHeader the `Webhook-Signature` header's value
     * @param string|list<string> $secret          the endpoint's signing secret (`whsec_…`), or several: the
     *                                             request is accepted if it matches any of them
     * @param int                 $tolerance       how far, in seconds, the signed timestamp may be from `$now`,
     *                                             either way; 0 or less turns the time check off (not
     *                                             recommended outside tests: it allows replays)
     * @param int|null            $now             the current Unix time; defaults to `time()` (for tests)
     *
     * @throws SignatureVerificationException when the request isn't authentic or is out of tolerance
     * @throws \UnexpectedValueException      when the signature is valid but the payload isn't a JSON event
     *                                        (never a SignatureVerificationException in that case)
     */
    public static function constructEvent(
        string $payload,
        string $signatureHeader,
        #[\SensitiveParameter]
        string|array $secret,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): Event {
        self::verifySignature($payload, $signatureHeader, $secret, $tolerance, $now);

        try {
            $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \UnexpectedValueException('Webhook payload is not valid JSON: ' . $e->getMessage(), 0, $e);
        }
        if (!\is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new \UnexpectedValueException('Webhook payload is not a JSON object.');
        }

        return Event::fromArray($data);
    }

    /**
     * Verifies the request's signature without decoding the payload, for callers who parse it themselves.
     *
     * The signature is checked before the timestamp, so a "too old" or "in the future" failure always means an
     * authentic request outside the tolerance (a replay or a skewed clock), never a forgery.
     *
     * Parameters are the same as {@see constructEvent()}.
     *
     * @param string|list<string> $secret
     *
     * @throws SignatureVerificationException see its constants for the reasons
     */
    public static function verifySignature(
        string $payload,
        string $signatureHeader,
        #[\SensitiveParameter]
        string|array $secret,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): void {
        $secrets = self::secrets($secret);
        if ($payload === '') {
            throw new SignatureVerificationException(
                'Webhook payload is empty: pass the raw request body exactly as received (e.g. file_get_contents(\'php://input\')).',
                SignatureVerificationException::EMPTY_PAYLOAD,
            );
        }

        [$timestamp, $signatures] = self::parseHeader($signatureHeader);

        if (!self::matchesAny($timestamp, $payload, $secrets, $signatures)) {
            throw new SignatureVerificationException(
                'No signature in the Webhook-Signature header matches the secret: check you use this endpoint\'s signing secret and the raw request body.',
                SignatureVerificationException::NO_MATCHING_SIGNATURE,
            );
        }

        if ($tolerance <= 0) {
            return;
        }
        $now ??= time();
        if ($now - $timestamp > $tolerance) {
            throw new SignatureVerificationException(
                sprintf('Webhook timestamp is %d seconds old, more than the %d second tolerance: possibly a replay.', $now - $timestamp, $tolerance),
                SignatureVerificationException::TIMESTAMP_TOO_OLD,
            );
        }
        if ($timestamp - $now > $tolerance) {
            throw new SignatureVerificationException(
                sprintf('Webhook timestamp is %d seconds in the future, more than the %d second tolerance: check the server clock.', $timestamp - $now, $tolerance),
                SignatureVerificationException::TIMESTAMP_IN_FUTURE,
            );
        }
    }

    /**
     * Computes the `v1` signature for a timestamp and payload: lowercase hex HMAC-SHA256 of
     * `"{$timestamp}.{$payload}"` keyed with `$secret`.
     *
     * Useful in your own tests to build a valid header:
     * ```php
     * $t = time();
     * $header = "t={$t},v1=" . Webhook::computeSignature($t, $payload, $secret);
     * ```
     */
    public static function computeSignature(int $timestamp, string $payload, #[\SensitiveParameter] string $secret): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    }

    /**
     * @param string|array<mixed> $secret
     *
     * @return non-empty-list<string>
     */
    private static function secrets(#[\SensitiveParameter] string|array $secret): array
    {
        $secrets = \is_string($secret) ? [$secret] : array_values($secret);
        if ($secrets === []) {
            throw new SignatureVerificationException('No webhook secret given.', SignatureVerificationException::EMPTY_SECRET);
        }
        $valid = [];
        foreach ($secrets as $s) {
            if (!\is_string($s) || $s === '') {
                throw new SignatureVerificationException(
                    'Webhook secret is empty or not a string: check your configuration.',
                    SignatureVerificationException::EMPTY_SECRET,
                );
            }
            $valid[] = $s;
        }

        return $valid;
    }

    /**
     * Parses `t=<unix>,v1=<hex>[,v1=<hex>…]`. Whitespace around parts, keys and values is ignored, as are
     * unknown schemes. Order doesn't matter.
     *
     * @return array{int, non-empty-list<string>} the timestamp and the v1 signatures, lowercased
     */
    private static function parseHeader(string $header): array
    {
        if (trim($header) === '') {
            throw new SignatureVerificationException('Webhook-Signature header is missing or empty.', SignatureVerificationException::MISSING_HEADER);
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $pair = explode('=', $part, 2);
            $key = trim($pair[0]);
            if (\count($pair) !== 2 || $key === '') {
                throw new SignatureVerificationException(
                    'Webhook-Signature header is malformed: expected comma-separated key=value pairs like "t=<unix>,v1=<hex>".',
                    SignatureVerificationException::MALFORMED_HEADER,
                );
            }
            $value = trim($pair[1]);

            if ($key === 't') {
                if ($timestamp !== null) {
                    throw new SignatureVerificationException(
                        'Webhook-Signature header is malformed: it has more than one timestamp.',
                        SignatureVerificationException::MALFORMED_HEADER,
                    );
                }
                $timestamp = $value;
            } elseif ($key === self::SCHEME) {
                if ($value === '') {
                    throw new SignatureVerificationException(
                        'Webhook-Signature header is malformed: a v1 signature is empty.',
                        SignatureVerificationException::MALFORMED_HEADER,
                    );
                }
                $signatures[] = strtolower($value);
            }
        }

        if ($timestamp === null) {
            throw new SignatureVerificationException('Webhook-Signature header has no timestamp (t=).', SignatureVerificationException::MISSING_TIMESTAMP);
        }
        // Up to 18 digits always fits in a 64-bit int.
        if (preg_match('/^\d{1,18}$/', $timestamp) !== 1) {
            throw new SignatureVerificationException(
                'Webhook-Signature timestamp (t=) is not a whole number of Unix seconds.',
                SignatureVerificationException::INVALID_TIMESTAMP,
            );
        }
        if ($signatures === []) {
            throw new SignatureVerificationException(
                'Webhook-Signature header has no v1 signature.',
                SignatureVerificationException::MISSING_SIGNATURE,
            );
        }

        return [(int) $timestamp, $signatures];
    }

    /**
     * Compares every expected signature with every received one in constant time.
     *
     * @param list<string> $secrets
     * @param list<string> $signatures
     */
    private static function matchesAny(int $timestamp, string $payload, #[\SensitiveParameter] array $secrets, array $signatures): bool
    {
        $matched = false;
        foreach ($secrets as $secret) {
            $expected = self::computeSignature($timestamp, $payload, $secret);
            foreach ($signatures as $signature) {
                // No early exit, so timing doesn't reveal which secret or signature matched.
                $matched = hash_equals($expected, $signature) || $matched;
            }
        }

        return $matched;
    }
}
