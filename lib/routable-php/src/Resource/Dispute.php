<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\DisputeState;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A chargeback on a payment. It never changes the payment's status. You respond in your acquirer's own dashboard.
 *
 * Webhooks `dispute.opened`, `dispute.won` and `dispute.lost` say where it stands. Not reported for NMI MIDs.
 */
final class Dispute
{
    /**
     * @param string                  $id                `dp_…`.
     * @param string|null             $paymentId         The payment (`pay_…`); null when the acquirer's reference matches
     *                                                   no payment on the MID.
     * @param DisputeState            $state             Where it stands.
     * @param int                     $amount            The disputed amount in minor units, which can differ from the
     *                                                   payment's.
     * @param string                  $currency          ISO 4217, upper case.
     * @param string|null             $reason            The acquirer's own reason, as it sent it.
     * @param string                  $mid               The MID (`mid_…`) it came in on.
     * @param string                  $connector         The acquirer it came from.
     * @param string                  $acquirerReference The acquirer's ID for it, to find it in its dashboard.
     * @param \DateTimeImmutable|null $respondBy         When a response is due, if the acquirer said.
     * @param \DateTimeImmutable      $openedAt          When it opened.
     * @param \DateTimeImmutable|null $closedAt          When it was last won or lost; null while open.
     * @param \DateTimeImmutable      $createdAt         When Routable recorded it.
     * @param bool                    $livemode          True in production, false in the sandbox.
     * @param array<string, mixed>    $raw               The object as the API sent it.
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $paymentId,
        public readonly DisputeState $state,
        public readonly int $amount,
        public readonly string $currency,
        public readonly ?string $reason,
        public readonly string $mid,
        public readonly string $connector,
        public readonly string $acquirerReference,
        public readonly ?\DateTimeImmutable $respondBy,
        public readonly \DateTimeImmutable $openedAt,
        public readonly ?\DateTimeImmutable $closedAt,
        public readonly \DateTimeImmutable $createdAt,
        public readonly bool $livemode,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data A decoded `Dispute` object.
     *
     * @throws UnexpectedValueException When a field is missing or of the wrong type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::string($data, 'id'),
            paymentId: Data::nullableString($data, 'payment_id'),
            state: Data::enum($data, 'state', DisputeState::class),
            amount: Data::int($data, 'amount'),
            currency: Data::string($data, 'currency'),
            reason: Data::nullableString($data, 'reason'),
            mid: Data::string($data, 'mid'),
            connector: Data::string($data, 'connector'),
            acquirerReference: Data::string($data, 'acquirer_reference'),
            respondBy: Data::nullableDateTime($data, 'respond_by'),
            openedAt: Data::dateTime($data, 'opened_at'),
            closedAt: Data::nullableDateTime($data, 'closed_at'),
            createdAt: Data::dateTime($data, 'created_at'),
            livemode: Data::bool($data, 'livemode'),
            raw: $data,
        );
    }
}
