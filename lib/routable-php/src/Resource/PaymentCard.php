<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\CardBrand;
use Routable\Enum\CardFunding;
use Routable\Enum\CardOutcome;
use Routable\Enum\CardSource;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * One card submitted to a payment, with its own route plan and cascade (`PaymentCard`).
 *
 * A hosted payment can have several (`maxCards`): a declined customer may try another card. A Lite payment's card
 * reads as {@see CardSummary} describes.
 */
final class PaymentCard
{
    /**
     * @param int                  $seq           1 for the first card submitted, 2 for the next, …
     * @param CardSource           $source        How the card entered the payment.
     * @param CardOutcome          $outcome       Processing, approved or declined.
     * @param list<string>         $routePlan     Candidate MID IDs, frozen when the card was confirmed.
     * @param \DateTimeImmutable   $submittedAt   When the card was submitted.
     * @param CardBrand            $brand         The card's network.
     * @param string               $bin           First 6 to 8 digits.
     * @param string               $last4         Last 4 digits.
     * @param int                  $expMonth      1–12.
     * @param int                  $expYear       Four digits.
     * @param string|null          $token         The saved card's token (`tok_…`) when saved to the customer, else
     *                                            null. On a card-fields payment, the card behind the `otok_` once
     *                                            `save_card` saved it; still null when the customer already had
     *                                            that card saved (the saved one is renewed).
     * @param string|null          $issuerCountry ISO 3166-1 alpha-2 country of the issuer, when known.
     * @param CardFunding|null     $funding       Credit, debit or prepaid, when known.
     * @param Decline|null         $decline       Why it was declined, when it was.
     * @param array<string, mixed> $raw           The object as the API sent it.
     */
    public function __construct(
        public readonly int $seq,
        public readonly CardSource $source,
        public readonly CardOutcome $outcome,
        public readonly array $routePlan,
        public readonly \DateTimeImmutable $submittedAt,
        public readonly CardBrand $brand,
        public readonly string $bin,
        public readonly string $last4,
        public readonly int $expMonth,
        public readonly int $expYear,
        public readonly ?string $token,
        public readonly ?string $issuerCountry,
        public readonly ?CardFunding $funding,
        public readonly ?Decline $decline,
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
            seq: Data::int($data, 'seq'),
            source: Data::enum($data, 'source', CardSource::class),
            outcome: Data::enum($data, 'outcome', CardOutcome::class),
            routePlan: Data::stringList($data, 'route_plan'),
            submittedAt: Data::dateTime($data, 'submitted_at'),
            brand: Data::enum($data, 'brand', CardBrand::class),
            bin: Data::string($data, 'bin'),
            last4: Data::string($data, 'last4'),
            expMonth: Data::int($data, 'exp_month'),
            expYear: Data::int($data, 'exp_year'),
            token: Data::nullableString($data, 'token'),
            issuerCountry: Data::nullableString($data, 'issuer_country'),
            funding: Data::nullableEnum($data, 'funding', CardFunding::class),
            decline: Data::nullableObject($data, 'decline', Decline::fromArray(...)),
            raw: $data,
        );
    }
}
