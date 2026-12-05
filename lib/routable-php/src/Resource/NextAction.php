<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * What a payment waits for while it's `requires_action`: its customer on the acquirer's 3-D Secure page, or on a
 * payment method's page.
 *
 * On a hosted payment the payment page sends them there and back by itself: there's nothing for you to do, and
 * there's no `url`. On a card-fields payment (`card_token: "otok_…"`) you send them to `url` yourself; they come back
 * to your `return_url?payment_id=pay_…`.
 *
 * `url` is hidden from `var_dump()`/`print_r()`; never log it.
 */
final class NextAction
{
    /**
     * @param string               $type      `three_d_secure` or `payment_method`.
     * @param \DateTimeImmutable   $expiresAt When the page stops waiting; a customer who hasn't come back from 3-D
     *                                        Secure by then fails authentication.
     * @param array<string, mixed> $raw       The object as the API sent it.
     * @param string|null          $url       Card-fields payments only, in the API's own answers (create, retrieve,
     *                                        list; never in events or webhooks): where to send the customer.
     */
    public function __construct(
        public readonly string $type,
        public readonly \DateTimeImmutable $expiresAt,
        public readonly array $raw,
        public readonly ?string $url = null,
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
            type: Data::string($data, 'type'),
            expiresAt: Data::dateTime($data, 'expires_at'),
            raw: $data,
            url: Data::nullableString($data, 'url'),
        );
    }

    /**
     * Every property, with the 3-D Secure URL redacted.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'type' => $this->type,
            'expiresAt' => $this->expiresAt,
            'raw' => self::redact($this->raw),
            'url' => $this->url === null ? null : '[redacted]',
        ];
    }

    /**
     * A `next_action` object with its `url` replaced by `[redacted]`.
     *
     * @internal
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    public static function redact(array $data): array
    {
        if (\is_string($data['url'] ?? null)) {
            $data['url'] = '[redacted]';
        }

        return $data;
    }
}
