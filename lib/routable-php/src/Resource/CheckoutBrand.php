<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A checkout brand: how the payment page looks for a payment (name, logo, button color) and its checkout
 * settings.
 *
 * Brands are set up in the dashboard (Configuration → Checkout brands); the API reads them, for the
 * `checkout_brand` a payment names.
 */
final class CheckoutBrand
{
    public const OBJECT = 'checkout_brand';

    /**
     * @param string               $id               `cb_…`.
     * @param string               $name             Your own label; customers never see it.
     * @param string               $displayName      The business name customers see on the payment page, and in
     *                                               place of a logo when there's none.
     * @param string|null          $buttonColor      The pay button's color, `#rrggbb` in lower case; null for the
     *                                               page's default.
     * @param CheckoutBrandLogo    $logo             Where to fetch each logo.
     * @param bool                 $showSavedCards   Whether a returning customer is offered their saved cards.
     * @param string|null          $routingProfile   The routing profile (`rp_…`) this brand's payments use when they
     *                                               name none; null for the default profile.
     * @param bool                 $isDefault        The brand payments use when they name none; an account has one.
     * @param int                  $version          Changes with each edit; the retrieve answer's `ETag`, quoted.
     * @param \DateTimeImmutable   $createdAt        When it was created.
     * @param \DateTimeImmutable   $updatedAt        When it last changed.
     * @param bool                 $livemode         True in production, false in the sandbox.
     * @param array<string, mixed> $raw              The object as the API sent it.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $displayName,
        public readonly ?string $buttonColor,
        public readonly CheckoutBrandLogo $logo,
        public readonly bool $showSavedCards,
        public readonly ?string $routingProfile,
        public readonly bool $isDefault,
        public readonly int $version,
        public readonly \DateTimeImmutable $createdAt,
        public readonly \DateTimeImmutable $updatedAt,
        public readonly bool $livemode,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data A decoded `CheckoutBrand` object.
     *
     * @throws UnexpectedValueException When a field is missing or of the wrong type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::string($data, 'id'),
            name: Data::string($data, 'name'),
            displayName: Data::string($data, 'display_name'),
            buttonColor: Data::nullableString($data, 'button_color'),
            logo: Data::object($data, 'logo', CheckoutBrandLogo::fromArray(...)),
            showSavedCards: Data::bool($data, 'show_saved_cards'),
            routingProfile: Data::nullableString($data, 'routing_profile'),
            isDefault: Data::bool($data, 'is_default'),
            version: Data::int($data, 'version'),
            createdAt: Data::dateTime($data, 'created_at'),
            updatedAt: Data::dateTime($data, 'updated_at'),
            livemode: Data::bool($data, 'livemode'),
            raw: $data,
        );
    }
}
