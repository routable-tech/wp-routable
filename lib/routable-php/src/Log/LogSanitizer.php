<?php

declare(strict_types=1);

namespace Routable\Log;

/**
 * Makes API data safe for a log line, by allowlist: fields named in {@see self::ALLOWED_FIELDS} are kept, everything
 * else becomes {@see self::REMOVED}, at any depth, so a field the API adds later stays out until it's named here.
 *
 * A kept value must also look harmless: a short token with no spaces, not a URL, email, IP address, card number, key
 * or card token. Otherwise it's removed too, whatever its field is called.
 */
final class LogSanitizer
{
    public const REMOVED = '[removed]';

    /**
     * The field names that may reach a log. Never add card data, tokens, secrets, URLs, free text or customer details.
     */
    public const ALLOWED_FIELDS = [
        // Identifiers
        'id',
        'object',
        'payment_id',
        'refund_id',
        'event_id',
        'request_id',
        'initial_payment_id',
        'customer',
        'routing_profile',
        'checkout_brand',
        'payment_link',
        'approved_mid',
        'mid',
        'connector',
        'event',
        'endpoint',
        // Money
        'amount',
        'amount_captured',
        'amount_refunded',
        'amount_paid',
        'base_amount',
        'base_currency',
        'exchange_rate',
        'currency',
        // State
        'status',
        'type',
        'event_type',
        'mode',
        'livemode',
        'reason',
        'source',
        'outcome',
        'capture_mode',
        'card_usage',
        'mit_reason',
        'cancellation_reason',
        'payment_type',
        'save_card',
        'sync',
        'flow',
        'result',
        'category',
        'advice',
        'seq',
        'card_seq',
        'max_cards',
        'has_more',
        'latency_ms',
        // Codes
        'code',
        'failure_code',
        'param',
        // Times
        'created_at',
        'updated_at',
        'completed_at',
        'requested_at',
        'submitted_at',
        'expires_at',
        'capture_before',
        // Objects and lists, whose own fields are checked the same way
        'data',
        'error',
        'decline',
        'attempts',
        'cards',
        'skipped_mids',
        'pending_operation',
        'last_operation_error',
        'authentication',
        'next_action',
    ];

    private const MAX_DEPTH = 16;

    private const MAX_JSON_DEPTH = 64;

    /** At least this size, a number could be a card number. */
    private const CARD_NUMBER_FROM = 100_000_000_000;

    /** What a kept string looks like: no spaces, line breaks, `@`, `/` or `%`. */
    private const SAFE_TEXT = '/\A[A-Za-z0-9_.:+\-]{1,128}\z/';

    /** Card tokens, secret keys, webhook secrets and card fingerprints, wherever they start. */
    private const SECRET_PREFIX = '/(?:\A|[^a-z0-9])(?:otok|tgtok|tok|sk|pk|rk|whsec|fp)_/i';

    /** 12 to 19 digits in a row, the lengths of a card number. */
    private const CARD_NUMBER = '/(?<!\d)\d{12,19}(?!\d)/';

    private const IPV4 = '/\A\d{1,3}(?:\.\d{1,3}){3}\z/';

    private const IPV6 = '/\A[0-9a-f.]*:[0-9a-f:.]*\z/i';

    private function __construct() {}

    /**
     * Cleans a decoded body. Unknown fields keep their name, with the value removed.
     *
     * @param array<array-key, mixed> $body
     *
     * @return array<array-key, mixed>
     */
    public static function body(array $body): array
    {
        return self::clean($body, 0);
    }

    /**
     * Cleans a raw JSON body. Null when there's none; `{"body": "[removed]"}` when it isn't a JSON object.
     *
     * @return array<array-key, mixed>|null
     */
    public static function json(?string $body): ?array
    {
        if ($body === null || trim($body) === '') {
            return null;
        }

        try {
            $decoded = json_decode($body, true, self::MAX_JSON_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['body' => self::REMOVED];
        }

        if (!\is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            return ['body' => self::REMOVED];
        }

        return self::clean($decoded, 0);
    }

    /**
     * Cleans a URL path: any segment that doesn't look harmless (a card token, say) becomes `[removed]`.
     */
    public static function path(string $path): string
    {
        return implode('/', array_map(
            static fn(string $segment): string => $segment === '' ? '' : (self::text($segment) ?? self::REMOVED),
            explode('/', $path),
        ));
    }

    /**
     * The value when it looks harmless, else `[removed]`. Null stays null.
     */
    public static function text(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return self::isSafeText($value) ? $value : self::REMOVED;
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private static function clean(array $data, int $depth): array
    {
        $clean = [];
        if (array_is_list($data)) {
            foreach ($data as $item) {
                $clean[] = \is_array($item) ? self::nested($item, $depth) : self::REMOVED;
            }

            return $clean;
        }

        foreach ($data as $key => $value) {
            $name = (string) $key;
            if (!\in_array($name, self::ALLOWED_FIELDS, true)) {
                $clean[self::isSafeText($name) ? $key : self::REMOVED] = self::REMOVED;

                continue;
            }
            $clean[$key] = \is_array($value) ? self::nested($value, $depth) : self::scalar($value);
        }

        return $clean;
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>|string
     */
    private static function nested(array $data, int $depth): array|string
    {
        return $depth + 1 >= self::MAX_DEPTH ? self::REMOVED : self::clean($data, $depth + 1);
    }

    private static function scalar(mixed $value): mixed
    {
        if ($value === null || \is_bool($value)) {
            return $value;
        }
        if (\is_int($value) || \is_float($value)) {
            return abs($value) < self::CARD_NUMBER_FROM ? $value : self::REMOVED;
        }

        return \is_string($value) && self::isSafeText($value) ? $value : self::REMOVED;
    }

    private static function isSafeText(string $value): bool
    {
        return preg_match(self::SAFE_TEXT, $value) === 1
            && preg_match(self::SECRET_PREFIX, $value) !== 1
            && preg_match(self::CARD_NUMBER, str_replace('-', '', $value)) !== 1
            && preg_match(self::IPV4, $value) !== 1
            && preg_match(self::IPV6, $value) !== 1;
    }
}
