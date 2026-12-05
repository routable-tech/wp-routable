<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\CancellationReason;
use Routable\Enum\CaptureMode;
use Routable\Enum\CardUsage;
use Routable\Enum\FailureCode;
use Routable\Enum\MitReason;
use Routable\Enum\Mode;
use Routable\Enum\PaymentStatus;
use Routable\Enum\PaymentType;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A payment: a hosted checkout payment, a card typed in the card fields on your page (`card_token: "otok_…"`), or a
 * charge on a saved card (`card_token: "tok_…"`).
 *
 * Its `cards` are the cards submitted to it and its `attempts` every try of those cards across your MIDs (the
 * cascade). `card` is the approved one.
 *
 * Reference example for resources: final, `public readonly` promoted properties in camelCase, a `raw` copy of the
 * object as sent, and an `@internal` `fromArray()` that reads each field with {@see Data}. Optional fields of the
 * API are nullable here (lists default to empty, `metadata` to `[]`).
 *
 * `clientSecret` (and the secret in `checkout->url`) are hidden from `var_dump()`/`print_r()`; never log them.
 */
final class Payment
{
    /**
     * @param string                    $id                 `pay_…`.
     * @param PaymentStatus             $status             Where the payment is.
     * @param int                       $amount             In minor units of `currency` (4999 = 49.99 EUR).
     * @param string                    $currency           ISO 4217, upper case.
     * @param CaptureMode               $captureMode        Captured on approval, or held for a capture.
     * @param PaymentType               $type               `one_off` (hosted or card fields), `cit` or `mit` (saved
     *                                                      card).
     * @param int                       $maxCards           Cards the customer may try (1 for saved-card payments).
     * @param list<PaymentCard>         $cards              Cards submitted so far, in order.
     * @param list<Attempt>             $attempts           Every try of those cards on a MID, in order.
     * @param list<SkippedMid>          $skippedMids        MIDs of the routing profile that weren't tried, and why.
     * @param int                       $amountCaptured     Captured so far, in minor units.
     * @param int                       $amountRefunded     Refunded so far, in minor units.
     * @param \DateTimeImmutable        $createdAt          When the payment was created.
     * @param bool                      $livemode           True in production, false in the sandbox.
     * @param bool                      $saveCard           Whether the approved card is saved to `customer`.
     * @param array<string, string>     $metadata           Your key-value data.
     * @param list<PaymentItem>         $items              What the customer buys, as sent on create; empty for none.
     * @param NextAction|null           $nextAction        What the payment waits for; only while `requires_action`.
     *                                                      On a card-fields payment, `url` is where to send the
     *                                                      customer for 3-D Secure.
     * @param MitReason|null            $mitReason          An `mit`'s stored-credential reason.
     * @param string|null               $customer           The customer (`cus_…`) named on create; null for a guest.
     * @param CustomerDetails|null      $customerDetails    Who paid, once the first card was confirmed.
     * @param CardUsage|null            $cardUsage          With `saveCard` only: how the saved card will be used.
     * @param Checkout|null             $checkout           Hosted payments: the checkout link. Card-fields payments:
     *                                                      the `returnUrl` for 3-D Secure, with no `url`.
     * @param string|null               $clientSecret       Lite hosted payments only: lets a browser pay this payment
     *                                                      and nothing else. Pro's is only in `checkout->url`. Create
     *                                                      only; never log or store it.
     * @param CardSummary|null          $card               The approved card, once there is one.
     * @param Decline|null              $decline            Why it `failed`, when on a decline.
     * @param CancellationReason|null   $cancellationReason Why it was `canceled`.
     * @param string|null               $routingProfile     The routing profile (`rp_…`) it routed on.
     * @param string|null               $checkoutBrand      The checkout brand (`cb_…`) the payment page shows.
     * @param string|null               $approvedMid        The MID (`mid_…`) that approved it.
     * @param int|null                  $baseAmount         `amount` in your account's base currency, set at
     *                                                      approval.
     * @param string|null               $baseCurrency       Your account's base currency; null while `baseAmount` is.
     * @param float|null                $exchangeRate       1 `currency` = `exchangeRate` `baseCurrency`; null while
     *                                                      `baseAmount` is.
     * @param \DateTimeImmutable|null   $captureBefore      `capture_mode: manual` payments once approved: capture or
     *                                                      cancel before this, or the authorization is voided and the
     *                                                      payment ends `canceled` (`authorization_expired`).
     * @param PendingOperation|null     $pendingOperation   A capture or cancel on its way to the acquirer.
     * @param OperationError|null       $lastOperationError Why the acquirer refused the last capture or cancel.
     * @param FailureCode|null         $failureCode        Why it `failed`.
     * @param string|null               $failureMessage     Human-readable `failureCode`.
     * @param Dispute|null              $dispute            The latest dispute, if it has one, when the payment was retrieved
     *                                                      or listed. It never changes `status`.
     * @param string|null               $description        Your description.
     * @param array<string, mixed>      $raw                The object as the API sent it.
     * @param Mode                      $mode               The checkout mode your account was in when the payment
     *                                                      was made; it never changes. `Pro` when the API doesn't
     *                                                      say.
     * @param string|null               $paymentLink        The payment link (`plink_…`) a customer opened to make
     *                                                      this payment; null for any other payment.
     */
    public function __construct(
        public readonly string $id,
        public readonly PaymentStatus $status,
        public readonly int $amount,
        public readonly string $currency,
        public readonly CaptureMode $captureMode,
        public readonly PaymentType $type,
        public readonly int $maxCards,
        public readonly array $cards,
        public readonly array $attempts,
        public readonly array $skippedMids,
        public readonly int $amountCaptured,
        public readonly int $amountRefunded,
        public readonly \DateTimeImmutable $createdAt,
        public readonly bool $livemode,
        public readonly bool $saveCard,
        public readonly array $metadata,
        public readonly array $items,
        public readonly ?NextAction $nextAction,
        public readonly ?MitReason $mitReason,
        public readonly ?string $customer,
        public readonly ?CustomerDetails $customerDetails,
        public readonly ?CardUsage $cardUsage,
        public readonly ?Checkout $checkout,
        #[\SensitiveParameter]
        public readonly ?string $clientSecret,
        public readonly ?CardSummary $card,
        public readonly ?Decline $decline,
        public readonly ?CancellationReason $cancellationReason,
        public readonly ?string $routingProfile,
        public readonly ?string $checkoutBrand,
        public readonly ?string $approvedMid,
        public readonly ?int $baseAmount,
        public readonly ?string $baseCurrency,
        public readonly ?float $exchangeRate,
        public readonly ?\DateTimeImmutable $captureBefore,
        public readonly ?PendingOperation $pendingOperation,
        public readonly ?OperationError $lastOperationError,
        public readonly ?FailureCode $failureCode,
        public readonly ?string $failureMessage,
        public readonly ?string $description,
        public readonly array $raw,
        public readonly Mode $mode = Mode::Pro,
        public readonly ?string $paymentLink = null,
        public readonly ?Dispute $dispute = null,
    ) {}

    /**
     * @internal
     *
     * @param array<string, mixed> $data A decoded `Payment` object.
     *
     * @throws UnexpectedValueException When a field is missing or of the wrong type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Data::string($data, 'id'),
            status: Data::enum($data, 'status', PaymentStatus::class),
            amount: Data::int($data, 'amount'),
            currency: Data::string($data, 'currency'),
            captureMode: Data::enum($data, 'capture_mode', CaptureMode::class),
            type: Data::enum($data, 'type', PaymentType::class),
            maxCards: Data::int($data, 'max_cards'),
            cards: Data::list($data, 'cards', PaymentCard::fromArray(...)),
            attempts: Data::list($data, 'attempts', Attempt::fromArray(...)),
            skippedMids: Data::list($data, 'skipped_mids', SkippedMid::fromArray(...), optional: true),
            amountCaptured: Data::int($data, 'amount_captured'),
            amountRefunded: Data::int($data, 'amount_refunded'),
            createdAt: Data::dateTime($data, 'created_at'),
            livemode: Data::bool($data, 'livemode'),
            saveCard: Data::nullableBool($data, 'save_card') ?? false,
            metadata: Data::stringMap($data, 'metadata'),
            items: Data::list($data, 'items', PaymentItem::fromArray(...), optional: true),
            nextAction: Data::nullableObject($data, 'next_action', NextAction::fromArray(...)),
            mitReason: Data::nullableEnum($data, 'mit_reason', MitReason::class),
            customer: Data::nullableString($data, 'customer'),
            customerDetails: Data::nullableObject($data, 'customer_details', CustomerDetails::fromArray(...)),
            cardUsage: Data::nullableEnum($data, 'card_usage', CardUsage::class),
            checkout: Data::nullableObject($data, 'checkout', Checkout::fromArray(...)),
            clientSecret: Data::nullableString($data, 'client_secret'),
            card: Data::nullableObject($data, 'card', CardSummary::fromArray(...)),
            decline: Data::nullableObject($data, 'decline', Decline::fromArray(...)),
            cancellationReason: Data::nullableEnum($data, 'cancellation_reason', CancellationReason::class),
            routingProfile: Data::nullableString($data, 'routing_profile'),
            checkoutBrand: Data::nullableString($data, 'checkout_brand'),
            approvedMid: Data::nullableString($data, 'approved_mid'),
            baseAmount: Data::nullableInt($data, 'base_amount'),
            baseCurrency: Data::nullableString($data, 'base_currency'),
            exchangeRate: Data::nullableFloat($data, 'exchange_rate'),
            captureBefore: Data::nullableDateTime($data, 'capture_before'),
            pendingOperation: Data::nullableObject($data, 'pending_operation', PendingOperation::fromArray(...)),
            lastOperationError: Data::nullableObject($data, 'last_operation_error', OperationError::fromArray(...)),
            failureCode: Data::nullableEnum($data, 'failure_code', FailureCode::class),
            failureMessage: Data::nullableString($data, 'failure_message'),
            description: Data::nullableString($data, 'description'),
            raw: $data,
            mode: Data::nullableEnum($data, 'mode', Mode::class) ?? Mode::Pro,
            paymentLink: Data::nullableString($data, 'payment_link'),
            dispute: Data::nullableObject($data, 'dispute', Dispute::fromArray(...)),
        );
    }

    /**
     * Every property, with the client secret (on `clientSecret`, in `checkout->url` and in `raw`) redacted.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $properties = [];
        foreach (get_object_vars($this) as $name => $value) {
            $properties[(string) $name] = $value;
        }
        if ($this->clientSecret !== null) {
            $properties['clientSecret'] = '[redacted]';
        }

        $raw = $this->raw;
        if (isset($raw['client_secret'])) {
            $raw['client_secret'] = '[redacted]';
        }
        if (\is_array($raw['checkout'] ?? null) && \is_string($raw['checkout']['url'] ?? null)) {
            $raw['checkout']['url'] = Checkout::redactUrl($raw['checkout']['url']);
        }
        if (\is_array($raw['next_action'] ?? null)) {
            $raw['next_action'] = NextAction::redact($raw['next_action']);
        }
        $properties['raw'] = $raw;

        return $properties;
    }
}
