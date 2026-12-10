<?php
/**
 * A fake Routable API for builder 1's tests: answers by method and path, records every request.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Api;

use Routable\Woo\Vendor\Routable\Exception\TransportException;
use Routable\Woo\Vendor\Routable\Http\HttpClient;
use Routable\Woo\Vendor\Routable\Http\Request;
use Routable\Woo\Vendor\Routable\Http\Response;

/**
 * Routes are `METHOD /path` under `/v1` (no query string). Unknown routes answer 404 like the API.
 */
final class FakeApi implements HttpClient {

	/**
	 * Route => answers in order (the last one repeats).
	 *
	 * @var array<string, list<Response|\Throwable>>
	 */
	private array $routes = array();

	/**
	 * Every request sent.
	 *
	 * @var list<Request>
	 */
	public array $requests = array();

	/** Runs before every answer. */
	private ?\Closure $on_send = null;

	/**
	 * Answers a route with JSON.
	 *
	 * @param string       $route  E.g. `GET /account`.
	 * @param array<mixed> $body   The JSON body.
	 * @param int          $status The status.
	 */
	public function json( string $route, array $body, int $status = 200 ): self {
		$this->routes[ $route ][] = new Response( $status, array( 'content-type' => 'application/json' ), (string) json_encode( $body ) );

		return $this;
	}

	/**
	 * From now on a route answers this, whatever it was to answer.
	 *
	 * @param string       $route  The route.
	 * @param array<mixed> $body   The JSON body.
	 * @param int          $status The status.
	 */
	public function now( string $route, array $body, int $status = 200 ): self {
		unset( $this->routes[ $route ] );

		return $this->json( $route, $body, $status );
	}

	/**
	 * Answers a route with a raw body.
	 *
	 * @param string $route  The route.
	 * @param string $body   The body.
	 * @param int    $status The status.
	 */
	public function raw( string $route, string $body, int $status = 200 ): self {
		$this->routes[ $route ][] = new Response( $status, array(), $body );

		return $this;
	}

	/**
	 * Answers a route with an API error.
	 *
	 * @param string $route  The route.
	 * @param int    $status The status.
	 * @param string $type   `error.type`.
	 * @param string $code   `error.code`.
	 * @param string $param  `error.param`, '' for none.
	 */
	public function error( string $route, int $status, string $type, string $code = 'some_code', string $param = '' ): self {
		return $this->json(
			$route,
			array(
				'error' => array(
					'type'       => $type,
					'code'       => $code,
					'message'    => 'Raw API message sk_test_leak',
					'request_id' => 'req_123',
				) + ( '' === $param ? array() : array( 'param' => $param ) ),
			),
			$status
		);
	}

	/**
	 * No answer at all on a route.
	 *
	 * @param string $route The route.
	 */
	public function unreachable( string $route ): self {
		$this->routes[ $route ][] = new TransportException( 'Could not resolve host' );

		return $this;
	}

	/**
	 * Runs before every answer (e.g. to look at what was saved before the call).
	 *
	 * @param callable(Request): void $callback The callback.
	 */
	public function on_send( callable $callback ): self {
		$this->on_send = \Closure::fromCallable( $callback );

		return $this;
	}

	/**
	 * A 5xx the SDK retries at once (`Retry-After: 0`, so tests don't wait).
	 *
	 * @param string $route  The route.
	 * @param int    $status The status.
	 */
	public function server_error( string $route, int $status = 503 ): self {
		$error = array(
			'type'       => 'api_error',
			'code'       => 'service_unavailable',
			'message'    => 'Try again',
			'request_id' => 'req_503',
		);

		$this->routes[ $route ][] = new Response(
			$status,
			array(
				'content-type' => 'application/json',
				'retry-after'  => '0',
			),
			(string) json_encode( array( 'error' => $error ) )
		);

		return $this;
	}

	/**
	 * Throws on a route instead of answering (e.g. an `\Error` standing in for PHP's max_execution_time abort).
	 *
	 * @param string     $route The route.
	 * @param \Throwable $error What is thrown.
	 */
	public function throws( string $route, \Throwable $error ): self {
		$this->routes[ $route ][] = $error;

		return $this;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Request $request The request.
	 */
	public function send( Request $request ): Response {
		$this->requests[] = $request;
		if ( null !== $this->on_send ) {
			( $this->on_send )( $request );
		}
		$path  = (string) parse_url( $request->url, PHP_URL_PATH );
		$path  = (string) preg_replace( '#^.*?/v1#', '', $path );
		$route = $request->method . ' ' . $path;

		$answers = $this->routes[ $route ] ?? array();
		if ( array() === $answers ) {
			$error = array(
				'type'    => 'invalid_request_error',
				'code'    => 'not_found',
				'message' => 'No route',
			);

			return new Response( 404, array(), (string) json_encode( array( 'error' => $error ) ) );
		}
		$answer = count( $answers ) > 1 ? array_shift( $this->routes[ $route ] ) : $answers[0];
		if ( $answer instanceof \Throwable ) {
			throw $answer;
		}

		return $answer;
	}

	/**
	 * The last request, or fails.
	 */
	public function last(): Request {
		$last = end( $this->requests );
		if ( false === $last ) {
			throw new \LogicException( 'No request was sent.' );
		}

		return $last;
	}

	/**
	 * An account object.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 * @return array<string, mixed>
	 */
	public static function account( array $override = array() ): array {
		return $override + array(
			'object'   => 'account',
			'id'       => 'acct_1',
			'name'     => 'Example Shop',
			'mode'     => 'pro',
			'livemode' => false,
		);
	}

	/**
	 * A list page.
	 *
	 * @param list<array<string, mixed>> $data     The items.
	 * @param bool                       $has_more Whether more follow.
	 * @return array<string, mixed>
	 */
	public static function page( array $data, bool $has_more = false ): array {
		return array(
			'object'   => 'list',
			'data'     => $data,
			'has_more' => $has_more,
		);
	}

	/**
	 * A routing profile object.
	 *
	 * @param string $id   The ID.
	 * @param string $name The name.
	 * @return array<string, mixed>
	 */
	public static function routing_profile( string $id, string $name ): array {
		return array(
			'id'                 => $id,
			'object'             => 'routing_profile',
			'name'               => $name,
			'is_default'         => false,
			'max_cards'          => 3,
			'default_expires_in' => 1800,
			'rules'              => array(
				array(
					'name'       => 'All',
					'when'       => new \stdClass(),
					'candidates' => array(
						'strategy' => 'priority',
						'mids'     => array( array( 'id' => 'mid_1' ) ),
					),
				),
			),
			'cascade'            => array(
				'enabled'                     => false,
				'max_attempts'                => 1,
				'time_budget_seconds'         => 10,
				'retry_on'                    => array(),
				'retry_on_insufficient_funds' => false,
				'skip_same_acquirer'          => false,
			),
			'version'            => 1,
			'updated_at'         => '2026-10-01T08:00:00Z',
			'livemode'           => false,
			'cascade_limits'     => array(
				'max_attempts'            => 5,
				'min_time_budget_seconds' => 10,
				'max_time_budget_seconds' => 90,
			),
		);
	}

	/**
	 * A webhook endpoint object.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 * @return array<string, mixed>
	 */
	public static function webhook_endpoint( array $override = array() ): array {
		return $override + array(
			'id'             => 'we_1',
			'object'         => 'webhook_endpoint',
			'url'            => 'https://shop.example/wp-json/routable/v1/webhook',
			'enabled_events' => array( 'payment.succeeded', 'payment.failed', 'payment.canceled', 'payment.expired', 'payment.requires_action', 'payment.partially_paid', 'payment.late_payment', 'refund.succeeded', 'refund.failed', 'dispute.opened', 'dispute.won', 'dispute.lost' ),
			'status'         => 'enabled',
			'description'    => 'WooCommerce',
			'created_at'     => '2026-10-02T10:00:00Z',
			'livemode'       => false,
			'failing_since'  => null,
			'secret'         => null,
		);
	}

	/**
	 * A checkout brand object.
	 *
	 * @param string $id   The ID.
	 * @param string $name The name.
	 * @return array<string, mixed>
	 */
	public static function checkout_brand( string $id, string $name ): array {
		return array(
			'id'               => $id,
			'object'           => 'checkout_brand',
			'name'             => $name,
			'display_name'     => $name . ' Display',
			'button_color'     => null,
			'logo'             => array(
				'light' => null,
				'dark'  => null,
			),
			'show_saved_cards' => false,
			'routing_profile'  => null,
			'is_default'       => false,
			'version'          => 1,
			'created_at'       => '2026-10-02T10:00:00Z',
			'updated_at'       => '2026-10-02T10:00:00Z',
			'livemode'         => false,
		);
	}
}
