<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\RefundFailureCode;
use Routable\Enum\RefundReason;
use Routable\Enum\RefundSource;
use Routable\Enum\RefundStatus;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A refund of a payment that succeeded, in full or in part, made on the MID that approved the payment.
 *
 * It starts `pending` and ends `succeeded` or `failed` (webhooks `refund.succeeded` / `refund.failed`). The payment's
 * `amountRefunded` and status change only when a refund succeeds. One made in the acquirer's own dashboard
 * (`source` `Acquirer`) arrives `succeeded`.
 */
final class Refund
{
    /**
     * @param string                 $id          `re_…`.
     * @param string                 $paymentId   The refunded payment (`pay_…`).
     * @param int                    $amount      In minor units of `currency`.
     * @param string                 $currency    ISO 4217, upper case; the payment's.
     * @param RefundStatus           $status      Where the refund is.
     * @param \DateTimeImmutable     $createdAt   When the refund was created.
     * @param bool                   $livemode    True in production, false in the sandbox.
     * @param array<string, string>  $metadata    Your key-value data.
     * @param RefundReason|null      $reason      Why, when a reason was given.
     * @param string|null            $mid         The MID (`mid_…`) that approved the payment; refunds never cascade.
     * @param RefundFailureCode|null $failureCode Why it `failed`.
     * @param array<string, mixed>   $raw         The object as the API sent it.
     * @param RefundSource           $source      Where it was made: `Api`, or `Acquirer` for one made in the acquirer's
     *                                            own dashboard, which has no reason or metadata.
     * @param RefundDecline|null     $decline     On a declined refund, what the acquirer said, when it said anything.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $paymentId,
        public readonly int $amount,
        public readonly string $currency,
        public readonly RefundStatus $status,
        public readonly \DateTimeImmutable $createdAt,
        public readonly bool $livemode,
        public readonly array $metadata,
        public readonly ?RefundReason $reason,
        public readonly ?string $mid,
        public readonly ?RefundFailureCode $failureCode,
        public readonly array $raw,
        public readonly RefundSource $source = RefundSource::Api,
        public readonly ?RefundDecline $decline = null,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data A decoded `Refund` object.
     *
     * @throws UnexpectedValueException When a field is missing or of the wrong type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::string($data, 'id'),
            paymentId: Data::string($data, 'payment_id'),
            amount: Data::int($data, 'amount'),
            currency: Data::string($data, 'currency'),
            status: Data::enum($data, 'status', RefundStatus::class),
            createdAt: Data::dateTime($data, 'created_at'),
            livemode: Data::bool($data, 'livemode'),
            metadata: Data::stringMap($data, 'metadata'),
            reason: Data::nullableEnum($data, 'reason', RefundReason::class),
            mid: Data::nullableString($data, 'mid'),
            failureCode: Data::nullableEnum($data, 'failure_code', RefundFailureCode::class),
            raw: $data,
            source: Data::nullableEnum($data, 'source', RefundSource::class) ?? RefundSource::Api,
            decline: Data::nullableObject($data, 'decline', RefundDecline::fromArray(...)),
        );
    }
}
