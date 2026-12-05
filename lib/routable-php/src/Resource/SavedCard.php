<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\CardBrand;
use Routable\Enum\CardUsage;
use Routable\Enum\SavedCardStatus;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A card saved to a customer (`SavedCard`): never the card number. Charge it with its `cardToken` as `card_token`
 * on `$routable->payments->create()`.
 */
final class SavedCard
{
    /**
     * @param string                  $cardToken        `tok_…`, the `card_token` for payments.
     * @param string                  $customer         The customer it's saved to (`cus_…`).
     * @param string                  $fingerprint      Equal for the same card number.
     * @param CardBrand               $brand            The card's network.
     * @param string                  $bin              First 6 to 8 digits.
     * @param string                  $last4            Last 4 digits.
     * @param int                     $expMonth         1–12.
     * @param int                     $expYear          Four digits.
     * @param string|null             $issuerCountry    ISO 3166-1 alpha-2 country of the issuer, when known.
     * @param SavedCardStatus         $status           `active` or `expired` (derived once the expiry month has
     *                                                  passed).
     * @param CardUsage               $usage            The use agreed with the customer when it was saved.
     * @param StoredCredential        $storedCredential The initial payment and consent.
     * @param \DateTimeImmutable|null $blockedAt        When a `do_not_retry` decline blocked it for `mit` payments;
     *                                                  null when it isn't blocked. See
     *                                                  {@see \Routable\Service\CustomerService::unblockCard()}.
     * @param \DateTimeImmutable      $createdAt        When it was saved.
     * @param \DateTimeImmutable|null $lastUsedAt       When it was last charged; null if never since saving.
     * @param array<string, mixed>    $raw              The object as the API sent it.
     */
    public function __construct(
        public readonly string $cardToken,
        public readonly string $customer,
        public readonly string $fingerprint,
        public readonly CardBrand $brand,
        public readonly string $bin,
        public readonly string $last4,
        public readonly int $expMonth,
        public readonly int $expYear,
        public readonly ?string $issuerCountry,
        public readonly SavedCardStatus $status,
        public readonly CardUsage $usage,
        public readonly StoredCredential $storedCredential,
        public readonly ?\DateTimeImmutable $blockedAt,
        public readonly \DateTimeImmutable $createdAt,
        public readonly ?\DateTimeImmutable $lastUsedAt,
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
            cardToken: Data::string($data, 'card_token'),
            customer: Data::string($data, 'customer'),
            fingerprint: Data::string($data, 'fingerprint'),
            brand: Data::enum($data, 'brand', CardBrand::class),
            bin: Data::string($data, 'bin'),
            last4: Data::string($data, 'last4'),
            expMonth: Data::int($data, 'exp_month'),
            expYear: Data::int($data, 'exp_year'),
            issuerCountry: Data::nullableString($data, 'issuer_country'),
            status: Data::enum($data, 'status', SavedCardStatus::class),
            usage: Data::enum($data, 'usage', CardUsage::class),
            storedCredential: Data::object($data, 'stored_credential', StoredCredential::fromArray(...)),
            blockedAt: Data::nullableDateTime($data, 'blocked_at'),
            createdAt: Data::dateTime($data, 'created_at'),
            lastUsedAt: Data::nullableDateTime($data, 'last_used_at'),
            raw: $data,
        );
    }

    /**
     * Whether a `do_not_retry` decline blocked the card for `mit` payments.
     */
    public function isBlocked(): bool
    {
        return $this->blockedAt !== null;
    }
}
