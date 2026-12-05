<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\RoutingStrategy;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * The MIDs a routing rule sends matching cards to, and how it picks among them.
 */
final class RoutingCandidates
{
    /**
     * @param RoutingStrategy        $strategy `Priority` (in the order listed) or `Weighted` (by each MID's weight).
     * @param list<RoutingCandidate> $mids     1 to 10 MIDs of the account, each once.
     * @param array<string, mixed>   $raw      The object as the API sent it.
     */
    public function __construct(
        public readonly RoutingStrategy $strategy,
        public readonly array $mids,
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
            strategy: Data::enum($data, 'strategy', RoutingStrategy::class),
            mids: Data::list($data, 'mids', RoutingCandidate::fromArray(...)),
            raw: $data,
        );
    }
}
