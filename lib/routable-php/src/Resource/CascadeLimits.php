<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * What a routing profile's cascade may be now, as the platform sets it. A profile saved outside limits changed
 * since runs within them.
 */
final class CascadeLimits
{
    /**
     * @param int                  $maxAttempts          Most attempts per card.
     * @param int                  $minTimeBudgetSeconds Shortest time budget.
     * @param int                  $maxTimeBudgetSeconds Longest time budget.
     * @param array<string, mixed> $raw                  The object as the API sent it.
     */
    public function __construct(
        public readonly int $maxAttempts,
        public readonly int $minTimeBudgetSeconds,
        public readonly int $maxTimeBudgetSeconds,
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
            maxAttempts: Data::int($data, 'max_attempts'),
            minTimeBudgetSeconds: Data::int($data, 'min_time_budget_seconds'),
            maxTimeBudgetSeconds: Data::int($data, 'max_time_budget_seconds'),
            raw: $data,
        );
    }
}
