<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\LogoVariant;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * Where to fetch a checkout brand's logos; fetch one with
 * {@see \Routable\Service\CheckoutBrandService::retrieveLogo()}.
 *
 * The page shows `dark` on its dark theme and `light` otherwise; a missing `dark` falls back to `light`, and no
 * logo at all to the brand's `displayName`.
 */
final class CheckoutBrandLogo
{
    /**
     * @param string|null          $light The light logo's API path; null when there's none. It changes with each
     *                                    upload, so it can key a cache.
     * @param string|null          $dark  The dark logo's, likewise.
     * @param array<string, mixed> $raw   The object as the API sent it.
     */
    public function __construct(
        public readonly ?string $light,
        public readonly ?string $dark,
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
            light: Data::nullableString($data, 'light'),
            dark: Data::nullableString($data, 'dark'),
            raw: $data,
        );
    }

    /**
     * Whether the brand has this logo.
     */
    public function has(LogoVariant $variant): bool
    {
        return match ($variant) {
            LogoVariant::Light => $this->light !== null,
            LogoVariant::Dark => $this->dark !== null,
            LogoVariant::Unknown => false,
        };
    }
}
