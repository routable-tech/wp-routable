<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\CardBrand;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * The stored-credential agreement behind a saved card: the initial payment that saved it, sent to the network on
 * later payments.
 */
final class StoredCredential
{
    /**
     * @param string                $initialPaymentId     The payment that saved the card (`pay_…`).
     * @param \DateTimeImmutable    $consentAt            When the customer agreed to the card being saved.
     * @param string|null           $networkTransactionId From the initial payment, when the network gave one.
     * @param CardBrand|null        $scheme               The network it was agreed with, when known.
     * @param array<string, mixed>  $raw                  The object as the API sent it.
     */
    public function __construct(
        public readonly string $initialPaymentId,
        public readonly \DateTimeImmutable $consentAt,
        public readonly ?string $networkTransactionId,
        public readonly ?CardBrand $scheme,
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
            initialPaymentId: Data::string($data, 'initial_payment_id'),
            consentAt: Data::dateTime($data, 'consent_at'),
            networkTransactionId: Data::nullableString($data, 'network_transaction_id'),
            scheme: Data::nullableEnum($data, 'scheme', CardBrand::class),
            raw: $data,
        );
    }
}
