<?php

declare(strict_types=1);

namespace Routable\Internal;

use Routable\Exception\ApiException;
use Routable\Exception\InvalidArgumentException;
use Routable\Exception\TransportException;
use Routable\Exception\UnexpectedValueException;
use Routable\Http\HttpClient;
use Routable\Http\Request;
use Routable\Http\Response;
use Routable\Log\LogEvent;
use Routable\Log\LogEventType;
use Routable\Log\Logger;
use Routable\Log\LogSanitizer;
use Routable\RoutableClient;

/**
 * Sends API requests: authentication, JSON, idempotency keys and retries.
 *
 * - `Authorization: Bearer <key>`, `Accept: application/json` (plus the wanted media type for
 *   {@see self::requestRaw()}), the SDK's `User-Agent`.
 * - Bodies are JSON (`Content-Type: application/json`).
 * - Every `POST` carries an `Idempotency-Key` (the API requires one; `PATCH`, `PUT` and `DELETE` take none): the
 *   caller's, else a random UUID v4. The same key is sent on every retry, so a retried request never runs twice.
 * - Retries, up to `maxRetries` times, with exponential backoff and jitter: transport errors (no response), 5xx,
 *   429, and 409 `payment_busy` / `idempotency_key_in_use`. A `Retry-After` header sets the wait exactly; one
 *   asking for more than {@see self::MAX_DELAY} seconds isn't retried (the error is thrown for the caller to
 *   schedule).
 * - Tells the optional {@see Logger} about every attempt, cleaned by {@see LogSanitizer}.
 *
 * @internal Services use it through {@see \Routable\Service\AbstractService}.
 */
final class Requester
{
    /** Seconds before the first retry; doubled for each next one. */
    public const BASE_DELAY = 0.5;

    /** Longest wait between two tries, in seconds. */
    public const MAX_DELAY = 8.0;

    /** 409 codes that mean "try again shortly with the same key". */
    private const RETRYABLE_CONFLICTS = ['payment_busy', 'idempotency_key_in_use'];

    /** Headers only the SDK sets (lower case); extra headers can't replace them. */
    private const OWN_HEADERS = ['authorization', 'accept', 'user-agent', 'content-type', 'idempotency-key'];

    /** The API's rule for idempotency keys: 8 to 255 visible ASCII characters. */
    private const IDEMPOTENCY_KEY = '/^[\x21-\x7E]{8,255}$/';

    /**
     * @param string $baseUrl API root without a trailing slash, e.g. `https://api.routable.sh/v1`.
     */
    public function __construct(
        #[\SensitiveParameter]
        private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly HttpClient $httpClient,
        private readonly int $maxRetries,
        private readonly Sleeper $sleeper,
        private readonly ?Logger $logger = null,
    ) {}

    /**
     * How the SDK identifies itself: `routable-php/<SDK version> PHP/<PHP version>`. Fixed: no option, parameter or
     * header can change it.
     */
    public static function userAgent(): string
    {
        return \sprintf('routable-php/%s PHP/%s', RoutableClient::VERSION, \PHP_VERSION);
    }

    /**
     * Sends a request, retrying as described above, and returns the decoded 2xx response.
     *
     * @param string                $method         `GET`, `POST`, `PATCH`, `PUT` or `DELETE`.
     * @param string                $path           Path under the base URL, starting with `/`, segments already
     *                                              escaped.
     * @param array<string, mixed>  $query          Query parameters (see {@see Query}).
     * @param array<string, mixed>|null $body       JSON body; null for none.
     * @param string|null           $idempotencyKey `POST` only: the key to send; null makes one.
     * @param array<string, string> $headers        Extra headers (e.g. `If-Match`).
     *
     * @throws ApiException             The API answered with an error (after any retries).
     * @throws TransportException       No response was received (after any retries).
     * @throws UnexpectedValueException The 2xx body isn't a JSON object.
     * @throws InvalidArgumentException A bad idempotency key, query value or body; nothing was sent.
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        ?string $idempotencyKey = null,
        array $headers = [],
    ): ApiResponse {
        $response = $this->send($this->buildRequest($method, $path, $query, $body, $idempotencyKey, $headers, 'application/json'));

        return new ApiResponse($response->status, $response->headers, self::decode($response->body));
    }

    /**
     * Sends a request whose 2xx answer isn't JSON (e.g. an image) and returns it as is: the body's bytes are
     * never parsed. Retried and turned into errors exactly like {@see self::request()}; error answers are still
     * JSON, so `$accept` is sent with `application/json` after it.
     *
     * @param string                $method `GET` (no body is sent).
     * @param string                $path   Path under the base URL, starting with `/`, segments already escaped.
     * @param string                $accept The media type wanted, e.g. `image/png`.
     * @param array<string, mixed>  $query  Query parameters (see {@see Query}).
     *
     * @throws ApiException             The API answered with an error (after any retries).
     * @throws TransportException       No response was received (after any retries).
     * @throws InvalidArgumentException A query value that can't be sent; nothing was sent.
     */
    public function requestRaw(string $method, string $path, string $accept, array $query = []): Response
    {
        return $this->send($this->buildRequest($method, $path, $query, null, null, [], $accept . ', application/json'), json: false);
    }

    /**
     * Sends a built request, retrying as described above, and returns the 2xx response.
     *
     * @param bool $json Whether a 2xx answer should be JSON; false for {@see self::requestRaw()}.
     *
     * @throws ApiException
     * @throws TransportException
     */
    private function send(Request $request, bool $json = true): Response
    {
        for ($retry = 0; ; ++$retry) {
            $attempt = $retry + 1;
            $this->emit(LogEventType::Request, $request, $attempt);
            $startedAt = hrtime(true);

            try {
                $response = $this->httpClient->send($request);
            } catch (TransportException $e) {
                $willRetry = $retry < $this->maxRetries;
                $errno = $e->getCode();
                $this->emit(LogEventType::Error, $request, $attempt, $startedAt, errorType: 'transport_error', errorCode: $errno !== 0 ? (string) $errno : null, willRetry: $willRetry);
                if (!$willRetry) {
                    throw $e;
                }
                $this->sleeper->sleep($this->backoff($retry));

                continue;
            } catch (\Throwable $e) {
                $this->emit(LogEventType::Error, $request, $attempt, $startedAt, errorType: 'http_client_error');

                throw $e;
            }

            if ($response->status >= 200 && $response->status < 300) {
                if ($this->logger !== null && $json && !self::isReadable($response->body)) {
                    $this->emit(LogEventType::Error, $request, $attempt, $startedAt, $response, errorType: 'unexpected_response');
                } else {
                    $this->emit(LogEventType::Response, $request, $attempt, $startedAt, $response, logBody: $json);
                }

                return $response;
            }

            $delay = $retry < $this->maxRetries ? $this->retryDelay($response, $retry) : null;
            $this->emit(LogEventType::Error, $request, $attempt, $startedAt, $response, ErrorFactory::type($response), ErrorFactory::code($response), $delay !== null);
            if ($delay === null) {
                throw ErrorFactory::fromResponse($response);
            }
            $this->sleeper->sleep($delay);
        }
    }

    /**
     * The one place the logger is called. Everything it gets goes through {@see LogSanitizer}; whatever goes wrong in
     * here is ignored, so logging can never change a call's result.
     *
     * @param int|null $startedAt `hrtime(true)` when the attempt was sent; null on a request.
     * @param bool     $logBody   False for a 2xx answer that isn't JSON (e.g. an image).
     */
    private function emit(
        LogEventType $type,
        Request $request,
        int $attempt,
        ?int $startedAt = null,
        ?Response $response = null,
        ?string $errorType = null,
        ?string $errorCode = null,
        bool $willRetry = false,
        bool $logBody = true,
    ): void {
        if ($this->logger === null) {
            return;
        }

        try {
            $path = parse_url($request->url, \PHP_URL_PATH);
            $body = $type === LogEventType::Request ? $request->body : $response?->body;

            $this->logger->log(new LogEvent(
                $type,
                $request->method,
                LogSanitizer::path(\is_string($path) ? $path : '/'),
                $attempt,
                $response?->status,
                $startedAt === null ? null : (int) ((hrtime(true) - $startedAt) / 1_000_000),
                $response === null ? null : LogSanitizer::text(ErrorFactory::requestId($response)),
                LogSanitizer::text($errorType),
                LogSanitizer::text($errorCode),
                $willRetry,
                $logBody ? LogSanitizer::json($body) : null,
            ));
        } catch (\Throwable) {
            // A logger's failure is its own: the payment goes on.
        }
    }

    /**
     * Whether a 2xx body is one {@see self::decode()} accepts.
     */
    private static function isReadable(string $body): bool
    {
        try {
            self::decode($body);

            return true;
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    /**
     * A random UUID v4, the default idempotency key.
     */
    public static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40); // version 4
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80); // RFC 4122 variant

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'apiKey' => '[redacted]',
            'baseUrl' => $this->baseUrl,
            'maxRetries' => $this->maxRetries,
            'userAgent' => self::userAgent(),
        ];
    }

    /**
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $extraHeaders
     * @param string                    $accept       The `Accept` header.
     *
     * @throws InvalidArgumentException
     */
    private function buildRequest(
        string $method,
        string $path,
        array $query,
        ?array $body,
        ?string $idempotencyKey,
        array $extraHeaders,
        string $accept,
    ): Request {
        $method = strtoupper($method);
        foreach (array_keys($extraHeaders) as $name) {
            if (\in_array(strtolower($name), self::OWN_HEADERS, true)) {
                throw new InvalidArgumentException(\sprintf('The SDK sets the %s header itself.', $name));
            }
        }
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => $accept,
            'User-Agent' => self::userAgent(),
        ];

        if ($method === 'POST') {
            $idempotencyKey ??= self::uuid4();
            if (preg_match(self::IDEMPOTENCY_KEY, $idempotencyKey) !== 1) {
                throw new InvalidArgumentException('An idempotency key is 8 to 255 visible ASCII characters (a UUID is a good choice).');
            }
            $headers['Idempotency-Key'] = $idempotencyKey;
        } elseif ($idempotencyKey !== null) {
            throw new InvalidArgumentException(\sprintf('Only POST requests take an idempotency key, not %s.', $method));
        }

        $encoded = null;
        if ($body !== null) {
            try {
                // An empty body is the empty object, not `[]`.
                $encoded = $body === [] ? '{}' : json_encode($body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
            } catch (\JsonException $e) {
                throw new InvalidArgumentException('The request body can\'t be encoded as JSON: ' . $e->getMessage(), 0, $e);
            }
            $headers['Content-Type'] = 'application/json';
        }

        $queryString = Query::build($query);
        $url = $this->baseUrl . $path . ($queryString === '' ? '' : '?' . $queryString);

        return new Request($method, $url, array_merge($headers, $extraHeaders), $encoded);
    }

    /**
     * Seconds to wait before retrying this error response, or null when it isn't retried.
     */
    private function retryDelay(Response $response, int $retry): ?float
    {
        $retryable = $response->status >= 500
            || $response->status === 429
            || ($response->status === 409 && \in_array(ErrorFactory::code($response), self::RETRYABLE_CONFLICTS, true));
        if (!$retryable) {
            return null;
        }

        $retryAfter = ErrorFactory::retryAfter($response);
        if ($retryAfter === null) {
            return $this->backoff($retry);
        }

        // Asked to wait longer than we're willing to block for: let the caller schedule it.
        return $retryAfter <= self::MAX_DELAY ? (float) $retryAfter : null;
    }

    /**
     * Exponential backoff with "equal jitter": between half and all of `BASE_DELAY * 2^retry`, capped at
     * `MAX_DELAY`. Jitter spreads retries from many clients so they don't arrive together.
     */
    private function backoff(int $retry): float
    {
        $delay = min(self::MAX_DELAY, self::BASE_DELAY * (2 ** $retry));

        return $delay / 2 + $delay / 2 * (random_int(0, 1000) / 1000);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws UnexpectedValueException
     */
    private static function decode(string $body): array
    {
        if (trim($body) === '') {
            return [];
        }

        try {
            $decoded = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new UnexpectedValueException('the body is not valid JSON: ' . $e->getMessage(), null, $e);
        }

        try {
            return Data::assertObject($decoded);
        } catch (UnexpectedValueException $e) {
            throw new UnexpectedValueException('the body is not a JSON object', null, $e);
        }
    }
}
