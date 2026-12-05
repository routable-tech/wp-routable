<?php

declare(strict_types=1);

namespace Routable\Http;

/**
 * An HTTP request the SDK asks an {@see HttpClient} to send. Immutable.
 *
 * Its headers carry the secret key (`Authorization`); `__debugInfo` hides it, but never log a request's headers
 * yourself.
 */
final class Request
{
    /**
     * @param string                $method  Upper-case HTTP method (`GET`, `POST`, `PATCH`, `PUT`, `DELETE`).
     * @param string                $url     Absolute URL, query string included.
     * @param array<string, string> $headers Header name → value, names as sent (`Authorization`, `Idempotency-Key`, …).
     * @param string|null           $body    Request body (JSON), null for none.
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        #[\SensitiveParameter]
        public readonly array $headers = [],
        public readonly ?string $body = null,
    ) {}

    /**
     * A header's value by case-insensitive name, null when absent.
     */
    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return array{method: string, url: string, headers: array<string, string>, body: string|null}
     */
    public function __debugInfo(): array
    {
        $headers = [];
        foreach ($this->headers as $key => $value) {
            $headers[$key] = strcasecmp($key, 'Authorization') === 0 ? '[redacted]' : $value;
        }

        return ['method' => $this->method, 'url' => $this->url, 'headers' => $headers, 'body' => $this->body];
    }
}
