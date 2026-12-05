<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\CardBrand;
use Routable\Enum\CardFunding;
use Routable\Enum\CardRetention;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A vaulted card (`Card`): the card summary fields of {@see CardSummary} plus the vault's own. Never the card number.
 */
final class Card
{
    /**
     * @param string               $token         `tok_…`.
     * @param CardBrand            $brand         The card's network.
     * @param string               $bin           First 6 to 8 digits.
     * @param string               $last4         Last 4 digits.
     * @param int                  $expMonth      1–12.
     * @param int                  $expYear       Four digits.
     * @param string|null          $issuerCountry ISO 3166-1 alpha-2 country of the issuer, when known.
     * @param CardFunding|null     $funding       Credit, debit or prepaid, when known.
     * @param CardRetention        $retention     `ephemeral` (this payment only) or `persistent` (saved).
     * @param string               $fingerprint   Merchant-scoped; equal for the same card number.
     * @param string|null          $customer      The customer it's saved to (`cus_…`); null for none.
     * @param \DateTimeImmutable   $createdAt     When it was vaulted.
     * @param array<string, mixed> $raw           The object as the API sent it.
     */
    public function __construct(
        public readonly string $token,
        public readonly CardBrand $brand,
        public readonly string $bin,
        public readonly string $last4,
        public readonly int $expMonth,
        public readonly int $expYear,
        public readonly ?string $issuerCountry,
        public readonly ?CardFunding $funding,
        public readonly CardRetention $retention,
        public readonly string $fingerprint,
        public readonly ?string $customer,
        public readonly \DateTimeImmutable $createdAt,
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
        $summary = CardSummary::fromArray($data);

        return new self(
            token: Data::string($data, 'token'),
            brand: $summary->brand,
            bin: $summary->bin,
            last4: $summary->last4,
            expMonth: $summary->expMonth,
            expYear: $summary->expYear,
            issuerCountry: $summary->issuerCountry,
            funding: $summary->funding,
            retention: Data::enum($data, 'retention', CardRetention::class),
            fingerprint: Data::string($data, 'fingerprint'),
            customer: Data::nullableString($data, 'customer'),
            createdAt: Data::dateTime($data, 'created_at'),
            raw: $data,
        );
    }
}
