<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\SkipReason;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A MID of the routing profile that wasn't tried for a payment, and why.
 */
final class SkippedMid
{
    /**
     * @param string               $mid    The MID's ID (`mid_…`).
     * @param SkipReason           $reason Why it wasn't tried.
     * @param array<string, mixed> $raw    The object as the API sent it.
     */
    public function __construct(
        public readonly string $mid,
        public readonly SkipReason $reason,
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
            mid: Data::string($data, 'mid'),
            reason: Data::enum($data, 'reason', SkipReason::class),
            raw: $data,
        );
    }
}
