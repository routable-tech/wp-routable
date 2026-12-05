<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\OperationType;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * Why the acquirer refused the last capture or cancel of a payment. The payment stays `requires_capture`: capture
 * again or cancel. Cleared when another capture or cancel is asked for.
 */
final class OperationError
{
    /**
     * @param OperationType        $type      `capture` or `cancel`.
     * @param string               $code      The acquirer's response code, or `declined` when it gave none.
     * @param string|null          $message   The acquirer's words, when it gave any.
     * @param \DateTimeImmutable   $createdAt When the acquirer refused it.
     * @param array<string, mixed> $raw       The object as the API sent it.
     */
    public function __construct(
        public readonly OperationType $type,
        public readonly string $code,
        public readonly ?string $message,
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
        return new self(
            type: Data::enum($data, 'type', OperationType::class),
            code: Data::string($data, 'code'),
            message: Data::nullableString($data, 'message'),
            createdAt: Data::dateTime($data, 'created_at'),
            raw: $data,
        );
    }
}
