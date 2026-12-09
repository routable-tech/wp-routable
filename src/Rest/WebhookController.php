<?php
/**
 * POST /wp-json/routable/v1/webhook.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Rest;

use Routable\Woo\Vendor\Routable\Exception\ApiErrorException;
use Routable\Woo\Vendor\Routable\Exception\ApiException;
use Routable\Woo\Vendor\Routable\Exception\RateLimitException;
use Routable\Woo\Vendor\Routable\Exception\RoutableException;
use Routable\Woo\Vendor\Routable\Exception\TransportException;
use Routable\Woo\Vendor\Routable\Resource\Event;
use Routable\Woo\Vendor\Routable\Webhook;
use Routable\Woo\Api\NotConnectedException;
use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Payments\OrderBusyException;
use Routable\Woo\Services;
use Routable\Woo\Settings\Options;
use Routable\Woo\Support\LogContext;
use Routable\Woo\Support\Logger;
use Routable\Woo\Webhooks\EventHandler;

/**
 * Owner: builder 2.
 *
 * Public route (`permission_callback` `__return_true`): the signature is the authentication. Verifies the raw body
 * (`$request->get_body()`) with `\Routable\Woo\Vendor\Routable\Webhook::constructEvent()` against the saved signing secret
 * (400 `invalid_signature` when it fails, the body isn't an event, or no secret is saved; never says why), then
 * hands the event to {@see \Routable\Woo\Webhooks\EventHandler::handle()} and answers 200 `{received: true}`. An
 * event whose livemode differs from the connection's is acknowledged and ignored. When the API can't be reached to
 * read the latest state (no answer, 5xx, 429) the answer is 500 `processing_failed`, so the delivery is retried;
 * when an approval couldn't be applied yet (another request is changing the order's status, or its current payment
 * changed meanwhile: {@see OrderBusyException}) it's 409 `order_busy`, retried the same way; any other API refusal
 * is logged and acknowledged. A signed event that isn't for this store ({@see EventHandler::skips()}) is acknowledged
 * with nothing logged. With "Log webhook activity" on, every other delivery logs that it was received, the signature
 * result, then applied, ignored or retried, as a summary ({@see EventHandler::summary()}), never the raw body.
 */
final class WebhookController implements Registrable {

	public const ROUTE_NAMESPACE = 'routable/v1';

	public const ROUTE = '/webhook';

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
	 * Registers the route (POST only).
	 */
	public function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handles one delivery.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 */
	public function handle( \WP_REST_Request $request ): \WP_REST_Response {
		$options = $this->services->options();
		$logger  = $this->services->logger();
		$secret  = $options->get( Options::WEBHOOK_SECRET );
		if ( '' === $secret ) {
			self::log_received( $logger );
			$logger->warning( 'Webhook refused: no signing secret saved.' );
			$logger->webhook(
				'Webhook signature checked.',
				array(
					'event'  => 'webhook_signature',
					'result' => 'invalid',
					'reason' => 'not_configured',
				)
			);

			return self::answer( array( 'code' => 'invalid_signature' ), 400 );
		}

		try {
			$event = Webhook::constructEvent( $request->get_body(), (string) $request->get_header( 'webhook_signature' ), $secret );
		} catch ( \UnexpectedValueException $e ) {
			self::log_received( $logger );
			$logger->warning( 'Webhook refused: signature or body not valid.', array( 'error' => get_class( $e ) ) );
			$logger->webhook(
				'Webhook signature checked.',
				array(
					'event'  => 'webhook_signature',
					'result' => 'invalid',
				)
			);

			return self::answer( array( 'code' => 'invalid_signature' ), 400 );
		}

		if ( $this->services->events()->skips( $event ) ) {
			return self::answer( array( 'received' => true ) );
		}

		self::log_received( $logger );
		$summary = EventHandler::summary( $event );
		$logger->webhook(
			'Webhook signature checked.',
			array(
				'event'  => 'webhook_signature',
				'result' => 'valid',
			) + $summary
		);

		return LogContext::with( $summary, fn (): \WP_REST_Response => $this->process( $event, $summary ) );
	}

	/**
	 * Acts on a verified event.
	 *
	 * @param Event                 $event   The event.
	 * @param array<string, string> $summary What the log may say about it.
	 */
	private function process( Event $event, array $summary ): \WP_REST_Response {
		$options = $this->services->options();
		$logger  = $this->services->logger();
		if ( $event->livemode !== $options->yes( Options::ACCOUNT_LIVEMODE ) ) {
			$logger->info( 'Webhook event of the other environment ignored.', array( 'event_id' => $event->id ) );
			self::log_outcome( $logger, 'ignored', 'other_environment', $summary );

			return self::answer( array( 'received' => true ) );
		}

		try {
			$this->services->events()->handle( $event );
		} catch ( OrderBusyException $e ) {
			$logger->info( 'Webhook event not applied: the order is busy; it will be retried.', array( 'event_id' => $event->id ) );
			self::log_outcome( $logger, 'retried', 'order_busy', $summary );

			return self::answer( array( 'code' => 'order_busy' ), 409 );
		} catch ( TransportException | ApiErrorException | RateLimitException $e ) {
			$logger->error( 'Webhook event not applied; it will be retried.', self::context( $event->id, $e ) );
			self::log_outcome( $logger, 'retried', 'api_unavailable', $summary );

			return self::answer( array( 'code' => 'processing_failed' ), 500 );
		} catch ( RoutableException | NotConnectedException $e ) {
			$logger->warning( 'Webhook event not applied.', self::context( $event->id, $e ) );
			self::log_outcome( $logger, 'ignored', $e instanceof NotConnectedException ? 'not_connected' : 'api_refused', $summary );
		}

		return self::answer( array( 'received' => true ) );
	}

	/**
	 * The delivery's first line in the webhook log.
	 *
	 * @param Logger $logger The log.
	 */
	private static function log_received( Logger $logger ): void {
		$logger->webhook( 'Webhook received.', array( 'event' => 'webhook_received' ) );
	}

	/**
	 * The delivery's last line in the webhook log.
	 *
	 * @param Logger                $logger  The log.
	 * @param string                $outcome `ignored` or `retried`.
	 * @param string                $reason  Why.
	 * @param array<string, string> $summary What the log may say about the event.
	 */
	private static function log_outcome( Logger $logger, string $outcome, string $reason, array $summary ): void {
		$logger->webhook(
			'Webhook event ' . $outcome . '.',
			array(
				'event'   => 'webhook_outcome',
				'outcome' => $outcome,
				'reason'  => $reason,
			) + $summary
		);
	}

	/**
	 * A no-store JSON answer.
	 *
	 * @param array<string, mixed> $data   The body.
	 * @param int                  $status The status.
	 */
	private static function answer( array $data, int $status = 200 ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Log context of a failure.
	 *
	 * @param string     $event_id `evt_…`.
	 * @param \Throwable $e        The failure.
	 * @return array<string, mixed>
	 */
	private static function context( string $event_id, \Throwable $e ): array {
		$context = array(
			'event_id' => $event_id,
			'error'    => get_class( $e ),
		);
		if ( $e instanceof ApiException ) {
			$context['http_status'] = $e->httpStatus;
			$context['code']        = (string) $e->errorCode;
			$context['request_id']  = (string) $e->requestId;
		}

		return $context;
	}
}
