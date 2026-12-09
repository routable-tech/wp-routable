<?php
/**
 * GET /wp-json/routable/v1/orders/{id}/status.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Rest;

use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Payments\Outcome;
use Routable\Woo\Payments\StatusSync;
use Routable\Woo\Plugin;
use Routable\Woo\Services;

/**
 * Owner: builder 2.
 *
 * Polled by the confirming page every 5 s. Public route; the `key` query arg must equal the order's key
 * (`hash_equals`) on a Routable order, else 404 (never says whether the order exists). Refreshes from the API server
 * side ({@see StatusSync::refresh_payment()}; the secret key never reaches the browser), answers `no-store`:
 * `{ status: "approved"|"failed"|"action"|"pending", redirect?: string, message?: string }`
 * - approved: `redirect` = the order's thank-you page;
 * - failed: `redirect` = the return page, which adds the decline notice (REST requests have no WooCommerce session)
 *   and sends the customer on to checkout; `message` = the decline's message when known; also for a payment let go
 *   because the order's total changed ({@see StatusSync::was_let_go()}), `message` = "Your order total changed.
 *   Please pay again.";
 * - action: `redirect` = `next_action.url` (https only; without one, pending);
 * - pending: nothing else.
 * At most one API call per order per 3 s (a short transient); in between the order's saved status answers.
 */
final class StatusController implements Registrable {

	public const ROUTE_NAMESPACE = 'routable/v1';

	public const ROUTE = '/orders/(?P<id>\d+)/status';

	/** Seconds between two API calls for one order. */
	private const THROTTLE = 3;

	/**
	 * Builds it.
	 *
	 * @param Services $services The container.
	 */
	public function __construct( private readonly Services $services ) {}

	/**
	 * Hooks: rest_api_init → register_routes().
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the route (GET only; `id` absint, `key` required string).
	 */
	public function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'  => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'key' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Answers one poll.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 */
	public function handle( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$id    = absint( $request->get_param( 'id' ) );
		$key   = $request->get_param( 'key' );
		$order = $id > 0 ? wc_get_order( $id ) : false;
		if ( ! $order instanceof \WC_Order
			|| ! Plugin::is_gateway( $order->get_payment_method() )
			|| ! is_string( $key ) || '' === $key
			|| ! hash_equals( (string) $order->get_order_key(), $key ) ) {
			return new \WP_Error( 'routable_not_found', __( 'Not found.', 'wp-routable' ), array( 'status' => 404 ) );
		}

		$status    = $this->services->status();
		$payment   = null;
		$throttle  = 'routable_status_' . $order->get_id();
		$throttled = false !== get_transient( $throttle );
		if ( ! $throttled && Outcome::Approved !== $status->saved_outcome( $order ) ) {
			set_transient( $throttle, 1, self::THROTTLE );
			$payment = $status->refresh_payment( $order );
		}
		$outcome = null === $payment ? $status->saved_outcome( $order ) : StatusSync::outcome_on( $order, $payment );
		$let_go  = null === $payment && StatusSync::was_let_go( $order );
		if ( $let_go ) {
			$outcome = Outcome::Failed;
		}

		$data = array( 'status' => $outcome->value );
		switch ( $outcome ) {
			case Outcome::Approved:
				$data['redirect'] = $order->get_checkout_order_received_url();
				break;
			case Outcome::Failed:
				$data['redirect'] = $this->services->return_page()->url( $order );
				if ( $let_go ) {
					$data['message'] = StatusSync::let_go_message();
				} elseif ( null !== $payment ) {
					$data['message'] = StatusSync::message_of( $payment );
				}
				break;
			case Outcome::Action:
				$url = $payment?->nextAction?->url;
				if ( is_string( $url ) && str_starts_with( $url, 'https://' ) ) {
					$data['redirect'] = $url;
				} else {
					$data = array( 'status' => Outcome::Pending->value );
				}
				break;
			default:
				break;
		}

		$response = new \WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * The URL the confirming page polls for an order: `rest_url( 'routable/v1/orders/{id}/status' )` + `key`.
	 *
	 * @param \WC_Order $order The order.
	 */
	public static function url( \WC_Order $order ): string {
		return add_query_arg( array( 'key' => (string) $order->get_order_key() ), rest_url( self::ROUTE_NAMESPACE . '/orders/' . $order->get_id() . '/status' ) );
	}
}
