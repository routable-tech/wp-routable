<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * One rule of a routing profile: the cards it matches and the MIDs it sends them to.
 */
final class RoutingRule
{
    /**
     * @param string               $name       Unique in the profile, ignoring case.
     * @param RoutingConditions    $when       The cards it matches; matches everything when the API sent none.
     * @param RoutingCandidates    $candidates The MIDs and how they're picked.
     * @param array<string, mixed> $raw        The object as the API sent it.
     */
    public function __construct(
        public readonly string $name,
        public readonly RoutingConditions $when,
        public readonly RoutingCandidates $candidates,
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
            name: Data::string($data, 'name'),
            when: Data::nullableObject($data, 'when', RoutingConditions::fromArray(...)) ?? RoutingConditions::fromArray([]),
            candidates: Data::object($data, 'candidates', RoutingCandidates::fromArray(...)),
            raw: $data,
        );
    }
}
