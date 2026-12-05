<?php

declare(strict_types=1);

namespace Routable\Http;

/**
 * An HTTP response returned by an {@see HttpClient}. Immutable.
 */
final class Response
{
    /** @var array<string, string> */
    public readonly array $headers;

    /**
     * @param int                   $status  HTTP status code.
     * @param array<string, string> $headers Header name → value. Names are lower-cased here; repeated headers
     *                                       should be joined with `, ` by the client.
     * @param string                $body    Raw body, `''` for none.
     */
    public function __construct(
        public readonly int $status,
        array $headers = [],
        public readonly string $body = '',
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower($name)] = $value;
        }
        $this->headers = $normalized;
    }

    /**
     * A header's value by case-insensitive name, null when absent.
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
