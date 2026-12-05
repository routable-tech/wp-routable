<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\CardBrand;
use Routable\Enum\CardSource;
use Routable\Enum\PaymentType;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A routing rule's `when`: all the conditions given must match. A condition not given is an empty list or null;
 * none at all matches everything ({@see self::matchesEverything()}).
 *
 * Countries are ISO 3166-1 alpha-2 codes, amounts minor units.
 */
final class RoutingConditions
{
    /**
     * @param list<string>         $currency      ISO 4217 codes, e.g. `EUR`.
     * @param list<CardBrand>      $brand         Card brands.
     * @param int|null             $amountMin     Lowest amount, inclusive.
     * @param int|null             $amountMax     Highest amount, inclusive.
     * @param list<string>         $binCountry    The card's issuing country is one of these.
     * @param list<string>         $binCountryNot The card's issuing country is none of these.
     * @param list<string>         $ipCountry     The customer's IP country on the payment page is one of these; a
     *                                            card with no known IP country (a card-token payment, an IP that
     *                                            isn't public) matches no list.
     * @param list<string>         $ipCountryNot  The customer's IP country is none of these; a card with no known IP
     *                                            country is never excluded.
     * @param bool|null            $ipMatchesCard True: the IP country is the card's issuing country; false: it
     *                                            differs; null: no condition. A card missing either country matches
     *                                            neither.
     * @param list<PaymentType>    $paymentType   Checked per card: a hosted payment's `saved_card` matches `Cit`, an
     *                                            `entered` or wallet card `OneOff`; card-token payments their own
     *                                            `type`.
     * @param list<CardSource>     $cardSource    The card's `source`, e.g. `[ApplePay, GooglePay]` for wallets.
     * @param array<string, mixed> $raw           The object as the API sent it (`[]` when it sent none).
     */
    public function __construct(
        public readonly array $currency,
        public readonly array $brand,
        public readonly ?int $amountMin,
        public readonly ?int $amountMax,
        public readonly array $binCountry,
        public readonly array $binCountryNot,
        public readonly array $ipCountry,
        public readonly array $ipCountryNot,
        public readonly ?bool $ipMatchesCard,
        public readonly array $paymentType,
        public readonly array $cardSource,
        public readonly array $raw,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data A decoded `when` object; `[]` for none.
     *
     * @throws UnexpectedValueException
     */
    public static function fromArray(array $data): self
    {
        return new self(
            currency: Data::stringList($data, 'currency', optional: true),
            brand: Data::enumList($data, 'brand', CardBrand::class, optional: true),
            amountMin: Data::nullableInt($data, 'amount_min'),
            amountMax: Data::nullableInt($data, 'amount_max'),
            binCountry: Data::stringList($data, 'bin_country', optional: true),
            binCountryNot: Data::stringList($data, 'bin_country_not', optional: true),
            ipCountry: Data::stringList($data, 'ip_country', optional: true),
            ipCountryNot: Data::stringList($data, 'ip_country_not', optional: true),
            ipMatchesCard: Data::nullableBool($data, 'ip_matches_card'),
            paymentType: Data::enumList($data, 'payment_type', PaymentType::class, optional: true),
            cardSource: Data::enumList($data, 'card_source', CardSource::class, optional: true),
            raw: $data,
        );
    }

    /**
     * Whether no condition is set, so every card matches (e.g. a profile's last, catch-all rule). It reads the object
     * as the API sent it, so a condition this SDK version doesn't know counts too.
     */
    public function matchesEverything(): bool
    {
        foreach ($this->raw as $value) {
            if ($value !== null && $value !== []) {
                return false;
            }
        }

        return true;
    }
}
