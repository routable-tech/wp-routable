<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\AttemptStatus;
use Routable\Enum\Connector;
use Routable\Enum\DeclineCategory;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * One try of a card on one MID. A payment's cascade is its list of attempts.
 */
final class Attempt
{
    /**
     * @param string               $id                   `att_…`.
     * @param int                  $seq                  Order across the payment, from 1.
     * @param int                  $cardSeq              The `seq` of the card (in the payment's `cards`) tried.
     * @param string               $mid                  The MID's ID (`mid_…`).
     * @param Connector            $connector            The acquirer integration the MID runs on.
     * @param AttemptStatus        $status               Where the attempt is.
     * @param \DateTimeImmutable   $createdAt            When it started.
     * @param DeclineCategory|null $category             The acquirer's answer, normalized, once there is one.
     * @param string|null          $code                 Raw acquirer response code (`authentication_expired` when the
     *                                                   customer never came back from 3-D Secure).
     * @param string|null          $message              Raw acquirer message, sanitized.
     * @param string|null          $authCode             The issuer's authorization code, when approved.
     * @param string|null          $networkTransactionId The scheme's transaction ID, when given.
     * @param Authentication|null  $authentication       3-D Secure, when the acquirer ran it.
     * @param int|null             $latencyMs            How long the acquirer took to answer.
     * @param \DateTimeImmutable|null $completedAt       When it finished.
     * @param LatePayment|null     $latePayment          The gateway reported it paid after it was closed.
     * @param array<string, mixed> $raw                  The object as the API sent it.
     */
    public function __construct(
        public readonly string $id,
        public readonly int $seq,
        public readonly int $cardSeq,
        public readonly string $mid,
        public readonly Connector $connector,
        public readonly AttemptStatus $status,
        public readonly \DateTimeImmutable $createdAt,
        public readonly ?DeclineCategory $category,
        public readonly ?string $code,
        public readonly ?string $message,
        public readonly ?string $authCode,
        public readonly ?string $networkTransactionId,
        public readonly ?Authentication $authentication,
        public readonly ?int $latencyMs,
        public readonly ?\DateTimeImmutable $completedAt,
        public readonly ?LatePayment $latePayment,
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
            id: Data::string($data, 'id'),
            seq: Data::int($data, 'seq'),
            cardSeq: Data::int($data, 'card_seq'),
            mid: Data::string($data, 'mid'),
            connector: Data::enum($data, 'connector', Connector::class),
            status: Data::enum($data, 'status', AttemptStatus::class),
            createdAt: Data::dateTime($data, 'created_at'),
            category: Data::nullableEnum($data, 'category', DeclineCategory::class),
            code: Data::nullableString($data, 'code'),
            message: Data::nullableString($data, 'message'),
            authCode: Data::nullableString($data, 'auth_code'),
            networkTransactionId: Data::nullableString($data, 'network_transaction_id'),
            authentication: Data::nullableObject($data, 'authentication', Authentication::fromArray(...)),
            latencyMs: Data::nullableInt($data, 'latency_ms'),
            completedAt: Data::nullableDateTime($data, 'completed_at'),
            latePayment: Data::nullableObject($data, 'late_payment', LatePayment::fromArray(...)),
            raw: $data,
        );
    }
}
