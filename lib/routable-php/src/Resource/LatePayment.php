<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * The gateway reported an attempt paid after it was closed. The money isn't part of the payment's amounts and isn't
 * refunded automatically: any refund is made at the gateway.
 */
final class LatePayment
{
    /**
     * @param \DateTimeImmutable   $receivedAt       When the gateway reported it.
     * @param string|null          $gatewayReference The gateway's reference for the payment.
     * @param array<string, mixed> $raw              The object as the API sent it.
     */
    public function __construct(
        public readonly \DateTimeImmutable $receivedAt,
        public readonly ?string $gatewayReference,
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
            receivedAt: Data::dateTime($data, 'received_at'),
            gatewayReference: Data::nullableString($data, 'gateway_reference'),
            raw: $data,
        );
    }
}
