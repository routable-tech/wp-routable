<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\OperationType;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A capture or cancel on its way to the acquirer. While there is one, the payment stays `requires_capture` and
 * another capture or cancel answers `409 operation_in_progress`; the outcome comes by webhook.
 */
final class PendingOperation
{
    /**
     * @param OperationType        $type        `capture` or `cancel`.
     * @param int|null             $amount      The amount to capture, in minor units; null for a cancel.
     * @param \DateTimeImmutable   $requestedAt When you asked for it.
     * @param array<string, mixed> $raw         The object as the API sent it.
     */
    public function __construct(
        public readonly OperationType $type,
        public readonly ?int $amount,
        public readonly \DateTimeImmutable $requestedAt,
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
            type: Data::enum($data, 'type', OperationType::class),
            amount: Data::nullableInt($data, 'amount'),
            requestedAt: Data::dateTime($data, 'requested_at'),
            raw: $data,
        );
    }
}
