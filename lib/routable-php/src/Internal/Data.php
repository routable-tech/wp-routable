<?php

declare(strict_types=1);

namespace Routable\Internal;

use Routable\Enum\ApiEnum;
use Routable\Exception\UnexpectedValueException;

/**
 * Strict readers for decoded API JSON, used by the resources' `fromArray()`.
 *
 * Each reads one field of an object (a decoded JSON object, i.e. a string-keyed array) and checks its type:
 * - `foo()` requires the field: missing, null or the wrong type throws.
 * - `nullableFoo()` takes a missing or null field as null; the wrong type still throws.
 *
 * Errors are {@see UnexpectedValueException} naming the field. Nested readers ({@see self::object()},
 * {@see self::list()}) prefix the nested path as the error unwinds, so the final message names the full path from
 * the response root, e.g. `cards[0].decline.category`.
 *
 * @internal
 */
final class Data
{
    /** Matches an RFC 3339 timestamp, e.g. `2026-10-11T09:30:00Z` or `2026-10-11T09:30:00.123456789+02:00`. */
    private const RFC3339 = '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(\.\d+)?(Z|[+-]\d{2}:\d{2})$/i';

    private function __construct() {}

    /**
     * @param array<mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function string(array $data, string $key): string
    {
        return self::nullableString($data, $key) ?? throw self::missing($key);
    }

    /**
     * @param array<mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null || \is_string($value)) {
            return $value;
        }

        throw self::wrongType($key, 'a string', $value);
    }

    /**
     * @param array<mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function int(array $data, string $key): int
    {
        return self::nullableInt($data, $key) ?? throw self::missing($key);
    }

    /**
     * @param array<mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function nullableInt(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;
        if ($value === null || \is_int($value)) {
            return $value;
        }

        throw self::wrongType($key, 'an integer', $value);
    }

    /**
     * A JSON number: integers are accepted and returned as floats.
     *
     * @param array<mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function nullableFloat(array $data, string $key): ?float
    {
        $value = $data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (\is_int($value) || \is_float($value)) {
            return (float) $value;
        }

        throw self::wrongType($key, 'a number', $value);
    }

    /**
     * @param array<mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function bool(array $data, string $key): bool
    {
        return self::nullableBool($data, $key) ?? throw self::missing($key);
    }

    /**
     * @param array<mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function nullableBool(array $data, string $key): ?bool
    {
        $value = $data[$key] ?? null;
        if ($value === null || \is_bool($value)) {
            return $value;
        }

        throw self::wrongType($key, 'a boolean', $value);
    }

    /**
     * An RFC 3339 timestamp. Fractions beyond microseconds are truncated (PHP's precision).
     *
     * @param array<mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function dateTime(array $data, string $key): \DateTimeImmutable
    {
        return self::nullableDateTime($data, $key) ?? throw self::missing($key);
    }

    /**
     * @param array<mixed> $data
     *
     * @throws UnexpectedValueException
     */
    public static function nullableDateTime(array $data, string $key): ?\DateTimeImmutable
    {
        $value = self::nullableString($data, $key);
        if ($value === null) {
            return null;
        }
        if (preg_match(self::RFC3339, $value, $m) !== 1) {
            throw new UnexpectedValueException(\sprintf('must be an RFC 3339 date-time, got "%s"', $value), $key);
        }
        $fraction = $m[2] !== '' ? substr($m[2], 0, 7) : '';
        $invalid = new UnexpectedValueException(\sprintf('must be an RFC 3339 date-time, got "%s"', $value), $key);

        try {
            $date = new \DateTimeImmutable(strtoupper($m[1]) . $fraction . strtoupper($m[3]));
        } catch (\Exception) {
            throw $invalid;
        }
        // PHP rolls impossible dates over (month 13 → next January); RFC 3339 doesn't.
        if ($date->format('Y-m-d\TH:i:s') !== strtoupper($m[1])) {
            throw $invalid;
        }

        return $date;
    }

    /**
     * A string enum; values this SDK version doesn't know read as the enum's `Unknown` case.
     *
     * @template T of ApiEnum
     *
     * @param array<mixed>    $data
     * @param class-string<T> $enum
     *
     * @return T
     *
     * @throws UnexpectedValueException
     */
    public static function enum(array $data, string $key, string $enum): ApiEnum
    {
        return self::nullableEnum($data, $key, $enum) ?? throw self::missing($key);
    }

    /**
     * @template T of ApiEnum
     *
     * @param array<mixed>    $data
     * @param class-string<T> $enum
     *
     * @return T|null
     *
     * @throws UnexpectedValueException
     */
    public static function nullableEnum(array $data, string $key, string $enum): ?ApiEnum
    {
        $value = self::nullableString($data, $key);

        return $value === null ? null : $enum::fromApi($value);
    }

    /**
     * A nested object, parsed by `$parse` (usually a resource's `fromArray`).
     *
     * @template T
     *
     * @param array<mixed>                         $data
     * @param callable(array<string, mixed>): T    $parse
     *
     * @return T
     *
     * @throws UnexpectedValueException
     */
    public static function object(array $data, string $key, callable $parse): mixed
    {
        if (!isset($data[$key])) {
            throw self::missing($key);
        }

        return self::parseObject($data[$key], $key, $parse);
    }

    /**
     * @template T
     *
     * @param array<mixed>                         $data
     * @param callable(array<string, mixed>): T    $parse
     *
     * @return T|null
     *
     * @throws UnexpectedValueException
     */
    public static function nullableObject(array $data, string $key, callable $parse): mixed
    {
        if (!isset($data[$key])) {
            return null;
        }

        return self::parseObject($data[$key], $key, $parse);
    }

    /**
     * A list of objects, each parsed by `$parse`.
     *
     * @template T
     *
     * @param array<mixed>                         $data
     * @param callable(array<string, mixed>): T    $parse
     * @param bool                                 $optional Read a missing or null list as empty instead of throwing.
     *
     * @return list<T>
     *
     * @throws UnexpectedValueException
     */
    public static function list(array $data, string $key, callable $parse, bool $optional = false): array
    {
        $items = [];
        foreach (self::rawList($data, $key, $optional) as $i => $item) {
            try {
                $items[] = self::parseObject($item, \sprintf('[%d]', $i), $parse);
            } catch (UnexpectedValueException $e) {
                throw $e->under($key);
            }
        }

        return $items;
    }

    /**
     * A list of strings.
     *
     * @param array<mixed> $data
     * @param bool         $optional Read a missing or null list as empty instead of throwing.
     *
     * @return list<string>
     *
     * @throws UnexpectedValueException
     */
    public static function stringList(array $data, string $key, bool $optional = false): array
    {
        $items = [];
        foreach (self::rawList($data, $key, $optional) as $i => $item) {
            if (!\is_string($item)) {
                throw self::wrongType(\sprintf('%s[%d]', $key, $i), 'a string', $item);
            }
            $items[] = $item;
        }

        return $items;
    }

    /**
     * A list of string enum values; values this SDK version doesn't know read as the enum's `Unknown` case.
     *
     * @template T of ApiEnum
     *
     * @param array<mixed>    $data
     * @param class-string<T> $enum
     * @param bool            $optional Read a missing or null list as empty instead of throwing.
     *
     * @return list<T>
     *
     * @throws UnexpectedValueException
     */
    public static function enumList(array $data, string $key, string $enum, bool $optional = false): array
    {
        return array_map(static fn(string $value): ApiEnum => $enum::fromApi($value), self::stringList($data, $key, $optional));
    }

    /**
     * An object of string values, e.g. `metadata`. Missing or null reads as empty.
     *
     * @param array<mixed> $data
     *
     * @return array<string, string>
     *
     * @throws UnexpectedValueException
     */
    public static function stringMap(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        if ($value === null) {
            return [];
        }
        if (!\is_array($value) || ($value !== [] && array_is_list($value))) {
            throw self::wrongType($key, 'an object', $value);
        }
        $map = [];
        foreach ($value as $k => $v) {
            if (!\is_string($v)) {
                throw self::wrongType($key . '.' . $k, 'a string', $v);
            }
            $map[(string) $k] = $v;
        }

        return $map;
    }

    /**
     * Checks that a decoded value is a JSON object and types it as one.
     *
     * @return array<string, mixed>
     *
     * @throws UnexpectedValueException
     */
    public static function assertObject(mixed $value, ?string $field = null): array
    {
        if (!\is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new UnexpectedValueException('must be an object, got ' . self::describe($value), $field);
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<mixed>
     *
     * @throws UnexpectedValueException
     */
    private static function rawList(array $data, string $key, bool $optional): array
    {
        $value = $data[$key] ?? null;
        if ($value === null) {
            if ($optional) {
                return [];
            }

            throw self::missing($key);
        }
        if (!\is_array($value) || !array_is_list($value)) {
            throw self::wrongType($key, 'a list', $value);
        }

        return $value;
    }

    /**
     * @template T
     *
     * @param callable(array<string, mixed>): T $parse
     *
     * @return T
     *
     * @throws UnexpectedValueException
     */
    private static function parseObject(mixed $value, string $key, callable $parse): mixed
    {
        $object = self::assertObject($value, $key);

        try {
            return $parse($object);
        } catch (UnexpectedValueException $e) {
            throw $e->under($key);
        }
    }

    private static function missing(string $key): UnexpectedValueException
    {
        return new UnexpectedValueException('is missing', $key);
    }

    private static function wrongType(string $key, string $expected, mixed $value): UnexpectedValueException
    {
        return new UnexpectedValueException(\sprintf('must be %s, got %s', $expected, self::describe($value)), $key);
    }

    private static function describe(mixed $value): string
    {
        if (\is_array($value)) {
            return $value === [] || !array_is_list($value) ? 'object' : 'list';
        }

        return get_debug_type($value);
    }
}
