<?php
/**
 * An SDK transport for tests: answers queued in order, every request recorded.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Fakes;

use Routable\Woo\Vendor\Routable\Http\HttpClient;
use Routable\Woo\Vendor\Routable\Http\Request;
use Routable\Woo\Vendor\Routable\Http\Response;

/**
 * Pass it to `new Services( $http )` or `RoutableClient( …, ['http_client' => $http] )`. Queue with json(), error(),
 * push() or fail(); read back with requests(), request(), last(), path(), body(), header().
 */
final class FakeHttpClient implements HttpClient {

	/**
	 * Answers still to give.
	 *
	 * @var list<Response|\Throwable>
	 */
	private array $queue = array();

	/**
	 * Requests sent, in order.
	 *
	 * @var list<Request>
	 */
	private array $requests = array();

	/**
	 * Queues a JSON answer.
	 *
	 * @param array<mixed>          $body    Decoded body.
	 * @param int                   $status  HTTP status.
	 * @param array<string, string> $headers Extra headers.
	 */
	public function json( array $body, int $status = 200, array $headers = array() ): self {
		return $this->push( new Response( $status, array( 'Content-Type' => 'application/json' ) + $headers, (string) json_encode( $body ) ) );
	}

	/**
	 * Queues an API error in the API's shape (`{error: {type, code, message, param?, request_id}}`).
	 *
	 * @param int    $status  HTTP status.
	 * @param string $type    E.g. `invalid_request_error`.
	 * @param string $code    E.g. `card_token_used`.
	 * @param string $message Message.
	 * @param string $param   Parameter, if any.
	 */
	public function error( int $status, string $type, string $code, string $message = 'Error.', string $param = '' ): self {
		$error = array(
			'type'    => $type,
			'code'    => $code,
			'message' => $message,
		);
		if ( '' !== $param ) {
			$error['param'] = $param;
		}
		$error['request_id'] = 'req_fake';

		return $this->json( array( 'error' => $error ), $status );
	}

	/**
	 * Queues a ready-made answer.
	 *
	 * @param Response $response Answer.
	 */
	public function push( Response $response ): self {
		$this->queue[] = $response;

		return $this;
	}

	/**
	 * Queues a throwable (e.g. a TransportException) to throw instead of answering.
	 *
	 * @param \Throwable $error To throw.
	 */
	public function fail( \Throwable $error ): self {
		$this->queue[] = $error;

		return $this;
	}

	/**
	 * Records the request and gives the next answer.
	 *
	 * @param Request $request Request.
	 * @throws \LogicException When nothing is queued.
	 * @throws \Throwable A queued throwable.
	 */
	public function send( Request $request ): Response {
		$this->requests[] = $request;
		$next             = array_shift( $this->queue );
		if ( null === $next ) {
			throw new \LogicException( sprintf( 'No answer queued for %s %s', $request->method, self::path_of( $request ) ) );
		}
		if ( $next instanceof \Throwable ) {
			throw $next;
		}

		return $next;
	}

	/**
	 * Answers not given yet.
	 */
	public function pending(): int {
		return count( $this->queue );
	}

	/**
	 * @return list<Request>
	 */
	public function requests(): array {
		return $this->requests;
	}

	/**
	 * The request at an index.
	 *
	 * @param int $index From 0.
	 * @throws \OutOfBoundsException When there is none.
	 */
	public function request( int $index ): Request {
		if ( ! isset( $this->requests[ $index ] ) ) {
			throw new \OutOfBoundsException( sprintf( 'No request #%d (%d sent).', $index, count( $this->requests ) ) );
		}

		return $this->requests[ $index ];
	}

	/**
	 * The last request.
	 *
	 * @throws \OutOfBoundsException When none was sent.
	 */
	public function last(): Request {
		return $this->request( count( $this->requests ) - 1 );
	}

	/**
	 * The path of a request, without the query string.
	 *
	 * @param int $index From 0.
	 */
	public function path( int $index ): string {
		return self::path_of( $this->request( $index ) );
	}

	/**
	 * The JSON body of a request, decoded; null for none or not JSON.
	 *
	 * @param int $index From 0.
	 * @return array<mixed>|null
	 */
	public function body( int $index ): ?array {
		$body    = $this->request( $index )->body;
		$decoded = null === $body ? null : json_decode( $body, true );

		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * A header of a request (case-insensitive).
	 *
	 * @param int    $index From 0.
	 * @param string $name  Header.
	 */
	public function header( int $index, string $name ): ?string {
		return $this->request( $index )->header( $name );
	}

	/**
	 * @param Request $request Request.
	 */
	private static function path_of( Request $request ): string {
		return (string) parse_url( $request->url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- No WordPress in unit tests.
	}
}
