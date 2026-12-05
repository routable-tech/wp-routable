<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A routing profile: the rules that pick the MIDs a payment's cards go to, and its cascade.
 *
 * Profiles are set up in the dashboard (Routing); the API reads them, for the `routing_profile` a payment names.
 */
final class RoutingProfile
{
    public const OBJECT = 'routing_profile';

    /**
     * @param string               $id            `rp_…`.
     * @param string               $name          Yours.
     * @param bool                 $isDefault     The profile payments use when they name none; an account has one.
     * @param list<RoutingRule>    $rules         1 to 50 rules, in order.
     * @param CascadePolicy        $cascade       Whether, and how far, declined cards are sent on.
     * @param int                  $maxCards      Cards a customer may try on a payment it routes, 1 to 5.
     * @param int                  $defaultExpiresIn Seconds a payment it routes takes cards for, when it gives no `expires_in`.
     * @param int                  $version       Changes with each edit; the retrieve answer's `ETag`, quoted.
     * @param \DateTimeImmutable   $updatedAt     When it last changed.
     * @param bool                 $livemode      True in production, false in the sandbox.
     * @param CascadeLimits        $cascadeLimits What the cascade may be now, as the platform sets it.
     * @param array<string, mixed> $raw           The object as the API sent it.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly bool $isDefault,
        public readonly array $rules,
        public readonly CascadePolicy $cascade,
        public readonly int $maxCards,
        public readonly int $defaultExpiresIn,
        public readonly int $version,
        public readonly \DateTimeImmutable $updatedAt,
        public readonly bool $livemode,
        public readonly CascadeLimits $cascadeLimits,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data A decoded `RoutingProfile` object.
     *
     * @throws UnexpectedValueException When a field is missing or of the wrong type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::string($data, 'id'),
            name: Data::string($data, 'name'),
            isDefault: Data::bool($data, 'is_default'),
            rules: Data::list($data, 'rules', RoutingRule::fromArray(...)),
            cascade: Data::object($data, 'cascade', CascadePolicy::fromArray(...)),
            maxCards: Data::int($data, 'max_cards'),
            defaultExpiresIn: Data::int($data, 'default_expires_in'),
            version: Data::int($data, 'version'),
            updatedAt: Data::dateTime($data, 'updated_at'),
            livemode: Data::bool($data, 'livemode'),
            cascadeLimits: Data::object($data, 'cascade_limits', CascadeLimits::fromArray(...)),
            raw: $data,
        );
    }
}
