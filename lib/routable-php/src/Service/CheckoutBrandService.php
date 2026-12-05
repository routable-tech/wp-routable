<?php

declare(strict_types=1);

namespace Routable\Service;

use Routable\Enum\LogoVariant;
use Routable\Exception\ApiException;
use Routable\Exception\AuthenticationException;
use Routable\Exception\InvalidArgumentException;
use Routable\Exception\InvalidRequestException;
use Routable\Exception\NotFoundException;
use Routable\Exception\PermissionException;
use Routable\Exception\RateLimitException;
use Routable\Exception\TransportException;
use Routable\Exception\UnexpectedValueException;
use Routable\Resource\CheckoutBrand;
use Routable\Resource\Collection;
use Routable\Resource\File;

/**
 * Checkout brands, read only: they're set up in the dashboard (Configuration → Checkout brands). Read them for
 * the `checkout_brand` a payment names, and fetch their logos.
 *
 * Reached as `$routable->checkoutBrands`. Needs a key with `checkout:read`.
 *
 * Every method can also throw {@see AuthenticationException} (bad key), {@see PermissionException} (key lacks the
 * permission, or IP not allowed), {@see RateLimitException}, {@see \Routable\Exception\ApiErrorException} (5xx),
 * {@see TransportException} (no response) and {@see UnexpectedValueException} (unreadable response), after the
 * automatic retries.
 */
final class CheckoutBrandService extends AbstractService
{
    /**
     * Retrieves a checkout brand (`GET /checkout-brands/{checkout_brand_id}`).
     *
     * @param string $id `cb_…`.
     *
     * @throws NotFoundException No such brand in this account and environment, or it was deleted.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException An empty ID; nothing was sent.
     */
    public function retrieve(string $id): CheckoutBrand
    {
        return CheckoutBrand::fromArray($this->request('GET', self::path($id)));
    }

    /**
     * Lists checkout brands, newest first; deleted ones aren't listed (`GET /checkout-brands`).
     *
     * ```php
     * foreach ($routable->checkoutBrands->list()->autoPaging() as $brand) { ... }
     * ```
     *
     * @param array{
     *     limit?: int,
     *     starting_after?: string,
     * } $params `limit`: 1 to 100 per page (default 20). `starting_after`: a brand ID, the cursor; set for you when
     *           paging.
     *
     * @return Collection<CheckoutBrand>
     *
     * @throws InvalidRequestException A bad `limit`, or an unknown `starting_after`.
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException A value that can't go in a query string; nothing was sent.
     */
    public function list(array $params = []): Collection
    {
        return $this->collection('/checkout-brands', $params, CheckoutBrand::fromArray(...), static fn(CheckoutBrand $brand): string => $brand->id);
    }

    /**
     * Fetches a brand's logo, as stored: a PNG (`GET /checkout-brands/{checkout_brand_id}/logo/{variant}`).
     *
     * The brand's `logo` says which ones it has ({@see \Routable\Resource\CheckoutBrandLogo::has()}).
     *
     * ```php
     * $logo = $routable->checkoutBrands->retrieveLogo('cb_…', LogoVariant::Dark);
     * file_put_contents('logo-dark.png', $logo->content);
     * ```
     *
     * @param string                    $id      `cb_…`.
     * @param LogoVariant|'light'|'dark' $variant `Light` for the page's light theme, `Dark` for its dark theme.
     *
     * @throws NotFoundException       No such brand, or it has no logo of this variant.
     * @throws InvalidRequestException A variant the API doesn't know (`param` `variant`).
     * @throws ApiException
     * @throws TransportException
     * @throws InvalidArgumentException An empty ID or variant, or `LogoVariant::Unknown`; nothing was sent.
     */
    public function retrieveLogo(string $id, LogoVariant|string $variant = LogoVariant::Light): File
    {
        if ($variant === LogoVariant::Unknown) {
            throw new InvalidArgumentException('`variant` must be light or dark.');
        }
        $value = $variant instanceof LogoVariant ? $variant->value : $variant;
        $path = self::path($id) . '/logo/' . self::segment($value, 'variant');

        return File::fromResponse($this->requester->requestRaw('GET', $path, 'image/png'));
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function path(string $id): string
    {
        return '/checkout-brands/' . self::segment($id);
    }
}
