<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * Your endpoint's answer to a webhook try.
 */
final class WebhookDeliveryResponse
{
    /**
     * @param int                  $status    The HTTP status; 2xx counts as delivered.
     * @param string               $body      The first 4 KB of the body.
     * @param bool                 $truncated Whether the body was longer than that.
     * @param array<string, mixed> $raw       The object as the API sent it.
     */
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly bool $truncated,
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
            status: Data::int($data, 'status'),
            body: Data::string($data, 'body'),
            truncated: Data::bool($data, 'truncated'),
            raw: $data,
        );
    }
}
