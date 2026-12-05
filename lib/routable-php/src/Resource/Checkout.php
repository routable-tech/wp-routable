<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * A hosted payment's checkout link (`PaymentCheckout`). A card-fields payment (`card_token: "otok_…"`) has one too,
 * for its `returnUrl` and expiry, with `url` always null: there's no payment page.
 *
 * `url` is returned only by create (and its replays under the same `Idempotency-Key`): redirect the customer to it
 * straight away. Its fragment carries the payment's client secret, so `__debugInfo` hides it; never log the URL.
 */
final class Checkout
{
    /**
     * @param \DateTimeImmutable   $expiresAt When the link stops accepting cards.
     * @param string|null          $returnUrl Where the customer goes after paying (`?payment_id=` is appended); null
     *                                        on a payment link's payments, whose page shows the result.
     * @param string|null          $url       Where to send the customer: `https://checkout.<domain>/c/{code}` in Lite,
     *                                        `https://pay.<domain>/p/{payment_id}#<client_secret>` in Pro; create only.
     * @param string|null          $cancelUrl Where the customer goes if they cancel, when set.
     * @param array<string, mixed> $raw       The object as the API sent it.
     */
    public function __construct(
        public readonly \DateTimeImmutable $expiresAt,
        public readonly ?string $returnUrl,
        public readonly ?string $url,
        public readonly ?string $cancelUrl,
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
            expiresAt: Data::dateTime($data, 'expires_at'),
            returnUrl: Data::nullableString($data, 'return_url'),
            url: Data::nullableString($data, 'url'),
            cancelUrl: Data::nullableString($data, 'cancel_url'),
            raw: $data,
        );
    }

    /**
     * Hides the client secret in the URL's fragment.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $raw = $this->raw;
        if (isset($raw['url']) && \is_string($raw['url'])) {
            $raw['url'] = self::redactUrl($raw['url']);
        }

        return [
            'expiresAt' => $this->expiresAt,
            'returnUrl' => $this->returnUrl,
            'url' => $this->url === null ? null : self::redactUrl($this->url),
            'cancelUrl' => $this->cancelUrl,
            'raw' => $raw,
        ];
    }

    /**
     * The URL with its fragment (the client secret) replaced by `[redacted]`.
     *
     * @internal
     */
    public static function redactUrl(string $url): string
    {
        $pos = strpos($url, '#');

        return $pos === false ? $url : substr($url, 0, $pos) . '#[redacted]';
    }
}
