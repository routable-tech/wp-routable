<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * One MID a routing rule may send a card to.
 */
final class RoutingCandidate
{
    /**
     * @param string               $id     `mid_…`. A disabled MID may be listed; payments skip it.
     * @param int|null             $weight 1 to 100, its share of payments with the `weighted` strategy; null with
     *                                     `priority`.
     * @param array<string, mixed> $raw    The object as the API sent it.
     */
    public function __construct(
        public readonly string $id,
        public readonly ?int $weight,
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
            weight: Data::nullableInt($data, 'weight'),
            raw: $data,
        );
    }
}
