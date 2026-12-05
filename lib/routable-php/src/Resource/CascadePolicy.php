<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\DeclineCategory;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A routing profile's cascade: whether, and how far, a declined card is sent on to the next MID.
 */
final class CascadePolicy
{
    /**
     * @param bool                  $enabled                  Whether declined cards are sent on at all.
     * @param int                   $maxAttempts              Attempts per card, up to the profile's
     *                                                        `cascadeLimits->maxAttempts`.
     * @param int                   $timeBudgetSeconds        How long a card may cascade, within the profile's
     *                                                        `cascadeLimits`.
     * @param list<DeclineCategory> $retryOn                  The decline categories sent on: `SoftDecline`,
     *                                                        `IssuerUnavailable`, `ProcessingError`.
     * @param bool                  $retryOnInsufficientFunds Whether an insufficient funds decline is sent on too.
     * @param bool                  $skipSameAcquirer         Whether a card is kept from MIDs at an acquirer it was
     *                                                        already tried at (skipped as `same_acquirer`).
     * @param array<string, mixed>  $raw                      The object as the API sent it.
     */
    public function __construct(
        public readonly bool $enabled,
        public readonly int $maxAttempts,
        public readonly int $timeBudgetSeconds,
        public readonly array $retryOn,
        public readonly bool $retryOnInsufficientFunds,
        public readonly bool $skipSameAcquirer,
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
            enabled: Data::bool($data, 'enabled'),
            maxAttempts: Data::int($data, 'max_attempts'),
            timeBudgetSeconds: Data::int($data, 'time_budget_seconds'),
            retryOn: Data::enumList($data, 'retry_on', DeclineCategory::class),
            retryOnInsufficientFunds: Data::bool($data, 'retry_on_insufficient_funds'),
            skipSameAcquirer: Data::bool($data, 'skip_same_acquirer'),
            raw: $data,
        );
    }
}
