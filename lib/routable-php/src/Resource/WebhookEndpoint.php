<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\WebhookEndpointStatus;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A webhook endpoint: an HTTPS URL of yours that receives events, signed with its own secret.
 *
 * `secret` (`whsec_…`) is returned only by {@see \Routable\Service\WebhookEndpointService::create()} and
 * {@see \Routable\Service\WebhookEndpointService::rollSecret()}: store it then (e.g. in your secrets manager) and
 * pass it to {@see \Routable\Webhook::constructEvent()}. It's hidden from `var_dump()`/`print_r()`; never log it.
 */
final class WebhookEndpoint
{
    public const OBJECT = 'webhook_endpoint';

    /**
     * @param string                   $id            `we_…`.
     * @param string                   $url           Where events are `POST`ed; HTTPS on a public host.
     * @param list<string>             $enabledEvents `['*']` for every event (including ones added later), or event
     *                                                types such as `payment.succeeded` (see
     *                                                {@see \Routable\Enum\EventType}).
     * @param WebhookEndpointStatus    $status        Whether it receives events.
     * @param string                   $description   Yours; empty when not set.
     * @param \DateTimeImmutable       $createdAt     When it was created.
     * @param bool                     $livemode      True in production, false in the sandbox.
     * @param \DateTimeImmutable|null  $failingSince  When its deliveries started failing with no success since; null
     *                                                when they aren't. Test webhooks and failed resends don't count;
     *                                                a resend that succeeds ends it. An enabled endpoint failing for 3
     *                                                days (by default) is disabled.
     * @param string|null              $secret        The signing secret (`whsec_…`); on create and roll only. Never log
     *                                                it.
     * @param array<string, mixed>     $raw           The object as the API sent it.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $url,
        public readonly array $enabledEvents,
        public readonly WebhookEndpointStatus $status,
        public readonly string $description,
        public readonly \DateTimeImmutable $createdAt,
        public readonly bool $livemode,
        public readonly ?\DateTimeImmutable $failingSince,
        #[\SensitiveParameter]
        public readonly ?string $secret,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data A decoded `WebhookEndpoint` object.
     *
     * @throws UnexpectedValueException When a field is missing or of the wrong type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::string($data, 'id'),
            url: Data::string($data, 'url'),
            enabledEvents: Data::stringList($data, 'enabled_events'),
            status: Data::enum($data, 'status', WebhookEndpointStatus::class),
            description: Data::string($data, 'description'),
            createdAt: Data::dateTime($data, 'created_at'),
            livemode: Data::bool($data, 'livemode'),
            failingSince: Data::nullableDateTime($data, 'failing_since'),
            secret: Data::nullableString($data, 'secret'),
            raw: $data,
        );
    }

    /**
     * Every property, with the signing secret (on `secret` and in `raw`) redacted.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $properties = [];
        foreach (get_object_vars($this) as $name => $value) {
            $properties[(string) $name] = $value;
        }
        if ($this->secret !== null) {
            $properties['secret'] = '[redacted]';
        }

        $raw = $this->raw;
        if (isset($raw['secret'])) {
            $raw['secret'] = '[redacted]';
        }
        $properties['raw'] = $raw;

        return $properties;
    }
}
