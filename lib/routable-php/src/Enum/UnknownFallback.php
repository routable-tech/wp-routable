<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * Implements {@see ApiEnum::fromApi()} for an enum with an `Unknown` case.
 */
trait UnknownFallback
{
    public static function fromApi(string $value): static
    {
        return self::tryFrom($value) ?? self::Unknown;
    }
}
