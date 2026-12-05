<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * What the acquirer said when it declined a refund (`failureCode` `Declined`), when it said anything.
 */
final class RefundDecline
{
    /**
     * @param string|null          $code    The acquirer's code for the refusal, as it gave it.
     * @param string|null          $message The acquirer's words, with any card details removed.
     * @param array<string, mixed> $raw     The object as the API sent it.
     */
    public function __construct(
        public readonly ?string $code,
        public readonly ?string $message,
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
            code: Data::nullableString($data, 'code'),
            message: Data::nullableString($data, 'message'),
            raw: $data,
        );
    }
}
