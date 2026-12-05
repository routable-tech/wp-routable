<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * The request a webhook try sent: its headers (`Webhook-Id`, `Webhook-Signature`, …) and JSON body.
 */
final class WebhookDeliveryRequest
{
    /**
     * @param array<string, string> $headers The headers sent.
     * @param string                $body    The JSON sent, as sent.
     * @param array<string, mixed>  $raw     The object as the API sent it.
     */
    public function __construct(
        public readonly array $headers,
        public readonly string $body,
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
            headers: Data::stringMap($data, 'headers'),
            body: Data::string($data, 'body'),
            raw: $data,
        );
    }
}
