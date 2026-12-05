<?php

declare(strict_types=1);

namespace Routable\Service;

use Routable\Exception\ApiException;
use Routable\Exception\InvalidArgumentException;
use Routable\Exception\TransportException;
use Routable\Exception\UnexpectedValueException;
use Routable\Internal\Data;
use Routable\Internal\Requester;
use Routable\Resource\Collection;

/**
 * Base of the API services (`$routable->payments`, …): one per API resource, one public method per operation.
 *
 * A service method builds the path (escaping IDs with {@see self::segment()}), calls {@see self::request()} or
 * {@see self::collection()}, and turns the JSON into a resource with its `fromArray()`. See
 * {@see PaymentService} for the reference example.
 */
abstract class AbstractService
{
    /**
     * @internal Services are built by {@see \Routable\RoutableClient}.
     *
     * @param Requester $requester Use it directly only when an operation needs the response's status or headers
     *                             (e.g. an `ETag`); otherwise use {@see self::request()}.
     */
    public function __construct(protected readonly Requester $requester) {}

    /**
     * Sends a request and returns the decoded JSON object of the 2xx response.
     *
     * @param string                    $method         `GET`, `POST`, `PATCH`, `PUT` or `DELETE`.
     * @param string                    $path           Under the base URL, e.g. `/payments/pay_123/capture`.
     * @param array<string, mixed>      $query          Query parameters; nulls are dropped.
     * @param array<string, mixed>|null $body           JSON body; null for none.
     * @param string|null               $idempotencyKey `POST` only; null makes a random one, reused on retries.
     * @param array<string, string>     $headers        Extra headers (e.g. `If-Match`).
     *
     * @return array<string, mixed>
     *
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException
     */
    protected function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        ?string $idempotencyKey = null,
        array $headers = [],
    ): array {
        return $this->requester->request($method, $path, $query, $body, $idempotencyKey, $headers)->data;
    }

    /**
     * GETs a list endpoint and wraps the page in a {@see Collection} that can fetch the following ones.
     *
     * @template T of object
     *
     * @param string                              $path     The list's path, e.g. `/payments`.
     * @param array<string, mixed>                $params   Filters and `limit`; kept for every next page.
     * @param \Closure(array<string, mixed>): T   $parse    Builds one item, usually `Resource::fromArray(...)`.
     * @param \Closure(T): string                 $cursorOf The item's cursor for `starting_after`, usually its ID.
     *
     * @return Collection<T>
     *
     * @throws ApiException
     * @throws TransportException
     * @throws UnexpectedValueException
     * @throws InvalidArgumentException
     */
    protected function collection(string $path, array $params, \Closure $parse, \Closure $cursorOf): Collection
    {
        $page = $this->request('GET', $path, $params);

        return new Collection(
            Data::list($page, 'data', $parse),
            Data::bool($page, 'has_more'),
            fn(string $cursor): Collection => $this->collection($path, ['starting_after' => $cursor] + $params, $parse, $cursorOf),
            $cursorOf,
        );
    }

    /**
     * Escapes an ID for use as a path segment.
     *
     * @param string $value The ID.
     * @param string $name  Its name, for the error message (`$id`, `$customerId`, …).
     *
     * @throws InvalidArgumentException When the ID is empty (nothing is sent).
     */
    protected static function segment(string $value, string $name = 'id'): string
    {
        if (trim($value) === '') {
            throw new InvalidArgumentException(\sprintf('`%s` can\'t be empty.', $name));
        }

        return rawurlencode($value);
    }
}
