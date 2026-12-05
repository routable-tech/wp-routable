<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * A string enum read from API responses.
 *
 * Every one has an `Unknown` case: a value this SDK version doesn't know yet (the API added one) reads as
 * `Unknown` instead of failing, so older SDKs keep working. The value as sent is always on the resource's
 * `raw` array. Implement it with {@see UnknownFallback}:
 *
 * ```php
 * enum Example: string implements ApiEnum
 * {
 *     use UnknownFallback;
 *
 *     case Foo = 'foo';
 *     case Unknown = 'unknown';
 * }
 * ```
 *
 * Note that some API enums have a real `unknown` value of their own (card brand, funding, decline category,
 * attempt status); for those `Unknown` covers both.
 */
interface ApiEnum extends \BackedEnum
{
    /**
     * The case for an API value; `Unknown` for a value this SDK version doesn't know.
     */
    public static function fromApi(string $value): static;
}
