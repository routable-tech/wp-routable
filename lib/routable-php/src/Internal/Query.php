<?php

declare(strict_types=1);

namespace Routable\Internal;

use Routable\Exception\InvalidArgumentException;

/**
 * Builds query strings the way the API reads them.
 *
 * - `null` values are dropped (so optional filters can be passed unconditionally).
 * - Booleans are `true` / `false`.
 * - `DateTimeInterface` is RFC 3339 in UTC (`2026-10-11T09:30:00Z`).
 * - Backed enums are their value.
 * - Nested arrays become `key[sub]=value`.
 * - Encoding is RFC 3986 (spaces as `%20`).
 *
 * @internal
 */
final class Query
{
    private function __construct() {}

    /**
     * @param array<array-key, mixed> $params
     *
     * @return string The query string without the leading `?`; `''` when nothing is left.
     *
     * @throws InvalidArgumentException For a value that can't go in a query string (an object, a resource…).
     */
    public static function build(array $params): string
    {
        return http_build_query(self::normalize($params, ''), '', '&', \PHP_QUERY_RFC3986);
    }

    /**
     * @param array<array-key, mixed> $params
     *
     * @return array<array-key, string|array<array-key, mixed>>
     *
     * @throws InvalidArgumentException
     */
    private static function normalize(array $params, string $path): array
    {
        $out = [];
        foreach ($params as $key => $value) {
            $name = $path === '' ? (string) $key : $path . '[' . $key . ']';
            if ($value === null) {
                continue;
            }
            if (\is_array($value)) {
                $out[$key] = self::normalize($value, $name);

                continue;
            }
            $out[$key] = self::scalar($value, $name);
        }

        return $out;
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function scalar(mixed $value, string $name): string
    {
        return match (true) {
            \is_bool($value) => $value ? 'true' : 'false',
            \is_string($value) => $value,
            \is_int($value), \is_float($value) => (string) $value,
            $value instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z'),
            $value instanceof \BackedEnum => (string) $value->value,
            default => throw new InvalidArgumentException(
                \sprintf('Query parameter `%s` can\'t be %s.', $name, get_debug_type($value)),
            ),
        };
    }
}
