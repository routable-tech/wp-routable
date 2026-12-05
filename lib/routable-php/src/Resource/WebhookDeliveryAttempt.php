<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\WebhookDeliveryError;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * One try of a webhook delivery: `response` when the endpoint answered, `error` when it didn't.
 */
final class WebhookDeliveryAttempt
{
    /**
     * @param int                           $number      Order within the delivery, from 1.
     * @param bool                          $manual      A resend or a test.
     * @param string                        $url         Where it was sent.
     * @param WebhookDeliveryRequest        $request     What was sent.
     * @param int                           $durationMs  How long it took.
     * @param \DateTimeImmutable            $attemptedAt When it was made.
     * @param WebhookDeliveryResponse|null  $response    The endpoint's answer; null when there was none.
     * @param WebhookDeliveryError|null     $error       Why there was no answer; null when there was one.
     * @param array<string, mixed>          $raw         The object as the API sent it.
     */
    public function __construct(
        public readonly int $number,
        public readonly bool $manual,
        public readonly string $url,
        public readonly WebhookDeliveryRequest $request,
        public readonly int $durationMs,
        public readonly \DateTimeImmutable $attemptedAt,
        public readonly ?WebhookDeliveryResponse $response,
        public readonly ?WebhookDeliveryError $error,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function fromArray(array $data): self
    {
        return new self(
            number: Data::int($data, 'number'),
            manual: Data::bool($data, 'manual'),
            url: Data::string($data, 'url'),
            request: Data::object($data, 'request', WebhookDeliveryRequest::fromArray(...)),
            durationMs: Data::int($data, 'duration_ms'),
            attemptedAt: Data::dateTime($data, 'attempted_at'),
            response: Data::nullableObject($data, 'response', WebhookDeliveryResponse::fromArray(...)),
            error: Data::nullableEnum($data, 'error', WebhookDeliveryError::class),
            raw: $data,
        );
    }
}
