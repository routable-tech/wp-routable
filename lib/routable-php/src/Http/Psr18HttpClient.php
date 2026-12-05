<?php

declare(strict_types=1);

namespace Routable\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Routable\Exception\TransportException;

/**
 * Sends the SDK's requests through any PSR-18 client (Guzzle, Symfony HttpClient's `Psr18Client`, …).
 *
 * Needs `psr/http-client` and `psr/http-factory` (they aren't SDK dependencies):
 *
 * ```php
 * $factory = new \Nyholm\Psr7\Factory\Psr17Factory();
 * $routable = new RoutableClient($apiKey, [
 *     'http_client' => new Psr18HttpClient(new \GuzzleHttp\Client(['allow_redirects' => false]), $factory, $factory),
 * ]);
 * ```
 *
 * Configure the client's own timeouts (above 25 s for `sync` card-token payments) and turn off its redirects:
 * the SDK's `timeout` options apply to the default curl client only.
 */
final class Psr18HttpClient implements HttpClient
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
    ) {}

    public function send(Request $request): Response
    {
        $psrRequest = $this->requestFactory->createRequest($request->method, $request->url);
        foreach ($request->headers as $name => $value) {
            $psrRequest = $psrRequest->withHeader($name, $value);
        }
        if ($request->body !== null) {
            $psrRequest = $psrRequest->withBody($this->streamFactory->createStream($request->body));
        }

        try {
            $psrResponse = $this->client->sendRequest($psrRequest);
        } catch (ClientExceptionInterface $e) {
            // PSR-18 clients throw only when there is no response; 4xx and 5xx come back as responses.
            throw new TransportException('Could not reach the Routable API: ' . $e->getMessage(), 0, $e);
        }

        $headers = [];
        foreach ($psrResponse->getHeaders() as $name => $values) {
            $headers[(string) $name] = implode(', ', $values);
        }

        return new Response($psrResponse->getStatusCode(), $headers, (string) $psrResponse->getBody());
    }
}
