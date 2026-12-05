<?php

declare(strict_types=1);

namespace Routable\Resource;

/**
 * An event: something that happened in your account, as delivered to webhook endpoints.
 *
 * Usually obtained from {@see \Routable\Webhook::constructEvent()}, which verifies the signature first.
 *
 * `$type` is a plain string so new event types never break your code; branch on it with `match` and a default.
 * Known types:
 * - payments: `payment.created`, `payment.processing`, `payment.requires_action`, `payment.authenticated`,
 *   `payment.card_declined`, `payment.succeeded`, `payment.failed`, `payment.requires_capture`,
 *   `payment.captured`, `payment.capture_failed`, `payment.canceled`, `payment.cancel_failed`, `payment.expired`,
 *   `payment.late_payment`
 * - refunds: `refund.succeeded`, `refund.failed`
 * - disputes: `dispute.opened`, `dispute.won`, `dispute.lost`
 * - customers: `customer.created`, `customer.updated`, `customer.deleted`, `customer.card_saved`,
 *   `customer.card_removed`, `customer.card_unblocked`
 *
 * `$dataObject` is the object (payment, refund, subscription, dispute, customer or saved card) as it was when the event happened, as a
 * decoded JSON array; its `object` key ({@see dataObjectType()}) says which. It's null on an event more than 30 days
 * old read from the API: the event is kept, its object isn't. Webhooks always carry it. Delivery is at least once and in no
 * set order: de-duplicate by `$id` and fetch the object from the API when the latest state matters.
 *
 * Unknown fields are accepted and kept in `$raw`.
 */
final class Event
{
    public const OBJECT = 'event';

    /**
     * @param array<mixed>|null $dataObject `data.object`: the object as it was when the event happened; null once the
     *                                      event is more than 30 days old
     * @param array<mixed> $raw        the whole decoded event, unknown fields included
     */
    public function __construct(
        /** `evt_…`; also sent as the `Webhook-Id` header, the same on every retry and resend. */
        public readonly string $id,
        /** Always `event`. */
        public readonly string $object,
        /** For example `payment.succeeded`; see the class docblock for the known values. */
        public readonly string $type,
        public readonly \DateTimeImmutable $createdAt,
        /** `true` for production, `false` for sandbox. */
        public readonly bool $livemode,
        public readonly ?array $dataObject,
        public readonly array $raw,
    ) {}

    /**
     * Builds an Event from decoded JSON.
     *
     * @internal
     *
     * @param array<mixed> $data
     *
     * @throws \UnexpectedValueException when a required field is missing or has the wrong type; the message
     *                                   names the field
     */
    public static function fromArray(array $data): self
    {
        $object = self::nonEmptyString($data, 'object');
        if ($object !== self::OBJECT) {
            throw new \UnexpectedValueException(sprintf('Event field "object" must be "%s", got "%s".', self::OBJECT, $object));
        }

        $payload = $data['data'] ?? null;
        if (!\is_array($payload)) {
            throw new \UnexpectedValueException('Event field "data" is missing or not an object.');
        }
        // Null once the event is more than 30 days old: the event is kept, its object isn't.
        $dataObject = $payload['object'] ?? null;
        if (!\array_key_exists('object', $payload) || ($dataObject !== null && !\is_array($dataObject))) {
            throw new \UnexpectedValueException('Event field "data.object" is missing or not an object.');
        }

        $livemode = $data['livemode'] ?? null;
        if (!\is_bool($livemode)) {
            throw new \UnexpectedValueException('Event field "livemode" is missing or not a boolean.');
        }

        return new self(
            id: self::nonEmptyString($data, 'id'),
            object: $object,
            type: self::nonEmptyString($data, 'type'),
            createdAt: self::dateTime($data, 'created_at'),
            livemode: $livemode,
            dataObject: $dataObject,
            raw: $data,
        );
    }

    /**
     * The type of `data.object` (`payment`, `refund`, `dispute`, `customer`, `saved_card`), or null when it has none.
     */
    public function dataObjectType(): ?string
    {
        $type = $this->dataObject['object'] ?? null;

        return \is_string($type) ? $type : null;
    }

    /**
     * @param array<mixed> $data
     */
    private static function nonEmptyString(array $data, string $field): string
    {
        $value = $data[$field] ?? null;
        if (!\is_string($value) || $value === '') {
            throw new \UnexpectedValueException(sprintf('Event field "%s" is missing or not a non-empty string.', $field));
        }

        return $value;
    }

    /**
     * Parses an RFC 3339 date-time (`2026-10-07T12:00:00Z`, `…12:00:00.123456789Z`, `…+02:00`). Fractions
     * beyond microseconds are truncated; the zone is kept as sent.
     *
     * @param array<mixed> $data
     */
    private static function dateTime(array $data, string $field): \DateTimeImmutable
    {
        $value = $data[$field] ?? null;
        $invalid = new \UnexpectedValueException(sprintf('Event field "%s" is missing or not an RFC 3339 date-time.', $field));
        if (!\is_string($value)) {
            throw $invalid;
        }

        $pattern = '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.(\d+))?(Z|[+-]\d{2}:\d{2})\z/i';
        if (preg_match($pattern, $value, $m) !== 1) {
            throw $invalid;
        }
        [, $year, $month, $day, $hour, $minute, $second, $fraction, $zone] = $m;
        if (!checkdate((int) $month, (int) $day, (int) $year) || (int) $hour > 23 || (int) $minute > 59 || (int) $second > 59) {
            throw $invalid;
        }

        $micro = str_pad(substr($fraction, 0, 6), 6, '0');
        $zone = strtoupper($zone) === 'Z' ? '+00:00' : $zone;
        $parsed = \DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i:s.uP',
            "{$year}-{$month}-{$day}T{$hour}:{$minute}:{$second}.{$micro}{$zone}",
        );
        if ($parsed === false) {
            throw $invalid;
        }

        return $parsed;
    }
}
