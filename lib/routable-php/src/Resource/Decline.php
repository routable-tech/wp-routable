<?php

declare(strict_types=1);

namespace Routable\Resource;

use Routable\Enum\DeclineAdvice;
use Routable\Enum\DeclineCategory;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;

/**
 * Why a card or payment was declined, and what to do about it.
 *
 * Drive your retry logic off `advice`:
 *
 * ```php
 * if ($payment->decline?->advice === DeclineAdvice::RetryLater) {
 *     // schedule a retry
 * }
 * ```
 */
final class Decline
{
    /**
     * @param DeclineCategory      $category The decline normalized across connectors.
     * @param DeclineAdvice        $advice   What your retry logic should do next.
     * @param string|null          $code     Raw acquirer response code of the last attempt.
     * @param string|null          $message  Customer-safe text.
     * @param array<string, mixed> $raw      The object as the API sent it.
     */
    public function __construct(
        public readonly DeclineCategory $category,
        public readonly DeclineAdvice $advice,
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
            category: Data::enum($data, 'category', DeclineCategory::class),
            advice: Data::enum($data, 'advice', DeclineAdvice::class),
            code: Data::nullableString($data, 'code'),
            message: Data::nullableString($data, 'message'),
            raw: $data,
        );
    }
}
