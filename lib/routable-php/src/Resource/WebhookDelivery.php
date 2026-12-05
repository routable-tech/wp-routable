<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\WebhookDeliveryStatus;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A webhook delivery: one event sent to one endpoint, through all its tries (retries and resends).
 *
 * The tries themselves (`attemptList`) come only from
 * {@see \Routable\Service\WebhookDeliveryService::retrieve()}; lists and resends leave it empty.
 */
final class WebhookDelivery
{
    public const OBJECT = 'webhook_delivery';

    /**
     * @param string                       $id            `whd_…`.
     * @param string                       $endpoint      The endpoint (`we_…`).
     * @param string                       $endpointUrl   The endpoint's URL when the delivery was made.
     * @param string                       $event         The event (`evt_…`); its `Webhook-Id` header.
     * @param string                       $eventType     For example `payment.succeeded`; a string so new types
     *                                                    never break your code (see {@see \Routable\Enum\EventType}).
     * @param bool                         $test          A test webhook from the dashboard: a sample event, tried once.
     * @param WebhookDeliveryStatus        $status        Where the delivery is.
     * @param int                          $attempts      Tries so far, resends included.
     * @param \DateTimeImmutable           $createdAt     When it was created.
     * @param bool                         $livemode      True in production, false in the sandbox.
     * @param \DateTimeImmutable|null      $nextAttemptAt When the next retry is due; null unless `retrying`.
     * @param \DateTimeImmutable|null      $lastAttemptAt When it was last tried; null before the first try.
     * @param list<WebhookDeliveryAttempt> $attemptList   Each try, oldest first; on retrieve only.
     * @param array<string, mixed>         $raw           The object as the API sent it.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $endpoint,
        public readonly string $endpointUrl,
        public readonly string $event,
        public readonly string $eventType,
        public readonly bool $test,
        public readonly WebhookDeliveryStatus $status,
        public readonly int $attempts,
        public readonly \DateTimeImmutable $createdAt,
        public readonly bool $livemode,
        public readonly ?\DateTimeImmutable $nextAttemptAt,
        public readonly ?\DateTimeImmutable $lastAttemptAt,
        public readonly array $attemptList,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data A decoded `WebhookDelivery` or `WebhookDeliveryWithAttempts` object.
     *
     * @throws UnexpectedValueException When a field is missing or of the wrong type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::string($data, 'id'),
            endpoint: Data::string($data, 'endpoint'),
            endpointUrl: Data::string($data, 'endpoint_url'),
            event: Data::string($data, 'event'),
            eventType: Data::string($data, 'event_type'),
            test: Data::bool($data, 'test'),
            status: Data::enum($data, 'status', WebhookDeliveryStatus::class),
            attempts: Data::int($data, 'attempts'),
            createdAt: Data::dateTime($data, 'created_at'),
            livemode: Data::bool($data, 'livemode'),
            nextAttemptAt: Data::nullableDateTime($data, 'next_attempt_at'),
            lastAttemptAt: Data::nullableDateTime($data, 'last_attempt_at'),
            attemptList: Data::list($data, 'attempt_list', WebhookDeliveryAttempt::fromArray(...), optional: true),
            raw: $data,
        );
    }
}
