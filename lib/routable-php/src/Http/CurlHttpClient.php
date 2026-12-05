<?php

declare(strict_types=1);

namespace Routable\Http;

use Routable\Exception\InvalidArgumentException;
use Routable\Exception\TransportException;

/**
 * The default {@see HttpClient}, on ext-curl.
 *
 * - Verifies TLS certificates and host names, and speaks only HTTP(S).
 * - Never follows redirects (the API doesn't send any; following one could leak the secret key elsewhere).
 * - Keeps one curl handle, so consecutive requests reuse the connection.
 */
final class CurlHttpClient implements HttpClient
{
    private ?\CurlHandle $handle = null;

    /**
     * @param float $timeout        Seconds the whole request may take. Card-token payments with `sync: true` wait
     *                              up to 25 s on the API, so keep this well above that.
     * @param float $connectTimeout Seconds to establish the connection.
     *
     * @throws InvalidArgumentException When a timeout isn't positive.
     */
    public function __construct(
        private readonly float $timeout = 60.0,
        private readonly float $connectTimeout = 10.0,
    ) {
        if ($timeout <= 0 || $connectTimeout <= 0) {
            throw new InvalidArgumentException('Timeouts must be greater than 0 seconds.');
        }
    }

    public function send(Request $request): Response
    {
        $url = $request->url;
        $method = $request->method;
        if ($url === '' || $method === '') {
            throw new InvalidArgumentException('A request needs a method and a URL.');
        }

        $handle = $this->handle ??= curl_init();
        curl_reset($handle);

        $headers = [];
        $headerLines = ['Expect:']; // never wait for `100 Continue`
        foreach ($request->headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $options = [
            \CURLOPT_URL => $url,
            \CURLOPT_CUSTOMREQUEST => $method,
            \CURLOPT_HTTPHEADER => $headerLines,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_SSL_VERIFYPEER => true,
            \CURLOPT_SSL_VERIFYHOST => 2,
            \CURLOPT_PROTOCOLS => \CURLPROTO_HTTPS | \CURLPROTO_HTTP,
            \CURLOPT_TIMEOUT_MS => (int) ceil($this->timeout * 1000),
            \CURLOPT_CONNECTTIMEOUT_MS => (int) ceil($this->connectTimeout * 1000),
            \CURLOPT_ENCODING => '', // accept any encoding curl supports, decoded transparently
            \CURLOPT_HEADERFUNCTION => static function (\CurlHandle $ch, string $line) use (&$headers): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $headers = []; // a new response (after `100 Continue` or similar): start over
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $name = strtolower(trim($name));
                    $value = trim($value);
                    $headers[$name] = isset($headers[$name]) ? $headers[$name] . ', ' . $value : $value;
                }

                return \strlen($line);
            },
        ];
        if ($request->body !== null) {
            $options[\CURLOPT_POSTFIELDS] = $request->body;
        } elseif (\in_array($request->method, ['POST', 'PUT', 'PATCH'], true)) {
            $options[\CURLOPT_POSTFIELDS] = ''; // send `Content-Length: 0`
        }
        curl_setopt_array($handle, $options);

        $body = curl_exec($handle);
        if (!\is_string($body)) {
            $errno = curl_errno($handle);
            $error = curl_error($handle);
            // Drop the handle: after a failure its connection may be in a bad state.
            $this->handle = null;

            throw new TransportException(
                \sprintf('Could not reach the Routable API (%s %s): curl error %d: %s', $request->method, self::withoutQuery($request->url), $errno, $error),
                $errno,
            );
        }

        /** @var array<string, string> $headers */
        return new Response((int) curl_getinfo($handle, \CURLINFO_RESPONSE_CODE), $headers, $body);
    }

    private static function withoutQuery(string $url): string
    {
        $pos = strpos($url, '?');

        return $pos === false ? $url : substr($url, 0, $pos);
    }
}
