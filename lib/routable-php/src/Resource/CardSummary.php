<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\CardBrand;
use Routable\Enum\CardFunding;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A card as the API shows it on a payment (`PaymentCardSummary`): never the card number.
 *
 * Payment `card` is the approved card, once there is one.
 *
 * A card of a `Mode::Lite` payment never reaches Routable: it's what the gateway said paid, filled in once it
 * answers. Until then, and on a decline the gateway said nothing about, `brand` is `Unknown`, `bin` and `last4` are
 * `''` and `expMonth` and `expYear` are 0. It never has a `bin` or a `token`.
 */
final class CardSummary
{
    /**
     * @param CardBrand            $brand         The card's network.
     * @param string               $bin           First 6 to 8 digits.
     * @param string               $last4         Last 4 digits.
     * @param int                  $expMonth      1–12.
     * @param int                  $expYear       Four digits.
     * @param string|null          $token         The saved card's token (`tok_…`) when the card is saved to the
     *                                            customer, usable as `card_token` on later payments; null for a card
     *                                            typed on the page or paid with a wallet (kept for this payment only).
     * @param string|null          $issuerCountry ISO 3166-1 alpha-2 country of the issuer, when known.
     * @param CardFunding|null     $funding       Credit, debit or prepaid, when known.
     * @param array<string, mixed> $raw           The object as the API sent it.
     */
    public function __construct(
        public readonly CardBrand $brand,
        public readonly string $bin,
        public readonly string $last4,
        public readonly int $expMonth,
        public readonly int $expYear,
        public readonly ?string $token,
        public readonly ?string $issuerCountry,
        public readonly ?CardFunding $funding,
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
            brand: Data::enum($data, 'brand', CardBrand::class),
            bin: Data::string($data, 'bin'),
            last4: Data::string($data, 'last4'),
            expMonth: Data::int($data, 'exp_month'),
            expYear: Data::int($data, 'exp_year'),
            token: Data::nullableString($data, 'token'),
            issuerCountry: Data::nullableString($data, 'issuer_country'),
            funding: Data::nullableEnum($data, 'funding', CardFunding::class),
            raw: $data,
        );
    }
}
