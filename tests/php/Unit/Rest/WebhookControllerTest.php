<?php
/**
 * Tests for WebhookController.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Rest;

use Brain\Monkey\Functions;
use Routable\Woo\Vendor\Routable\Webhook;
use Routable\Woo\Payments\OrderLock;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Rest\WebhookController;
use Routable\Woo\Services;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\Unit\Payments\PaymentsTestCase;

final class WebhookControllerTest extends PaymentsTestCase {

	private const SECRET = 'whsec_test_secret';

	private \WC_Order $order;

	protected function setUp(): void {
		parent::setUp();
		$this->saved( $this->options() );
		$this->order = $this->order_with_payment();
		Functions\when( 'wc_get_order' )->alias(
			function ( $id ) {
				return 42 === (int) $id ? $this->order : false;
			}
		);
	}

	/**
	 * Makes these the saved settings.
	 *
	 * @param Options $options The settings.
	 */
	private function saved( Options $options ): void {
		Functions\when( 'get_option' )->justReturn( $options->all() );
	}

	private function controller(): WebhookController {
		return new WebhookController( new Services( $this->api ) );
	}

	/**
	 * A delivery.
	 *
	 * @param string      $body      The raw body.
	 * @param string|null $signature The signature header; null signs the body with the secret.
	 */
	private static function delivery( string $body, ?string $signature = null ): \WP_REST_Request {
		$request = new \WP_REST_Request( 'POST', '/routable/v1/webhook' );
		$request->set_body( $body );
		$request->set_header( 'content-type', 'application/json' );
		if ( null === $signature ) {
			$time      = time();
			$signature = 't=' . $time . ',v1=' . Webhook::computeSignature( $time, $body, self::SECRET );
		}
		if ( '' !== $signature ) {
			$request->set_header( 'Webhook-Signature', $signature );
		}

		return $request;
	}

	/**
	 * A payment.succeeded body.
	 *
	 * @param array<string, mixed> $override Event fields.
	 */
	private static function succeeded( array $override = array() ): string {
		return (string) json_encode( self::event_json( 'payment.succeeded', self::payment_json( array( 'status' => 'succeeded' ) ), $override ) );
	}

	public function testRegisterHooksTheRoutes(): void {
		$controller = $this->controller();

		$controller->register();

		$this->assertNotFalse( has_action( 'rest_api_init', array( $controller, 'register_routes' ) ) );
	}

	public function testTheRouteIsAPublicPost(): void {
		$controller = $this->controller();
		Functions\expect( 'register_rest_route' )->once()->with(
			'routable/v1',
			'/webhook',
			\Mockery::on(
				static function ( array $args ) use ( $controller ): bool {
					return 'POST' === $args['methods'] && '__return_true' === $args['permission_callback'] && array( $controller, 'handle' ) === $args['callback'];
				}
			)
		);

		$controller->register_routes();
	}

	public function testAVerifiedEventIsAppliedAndAcknowledged(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$response = $this->controller()->handle( self::delivery( self::succeeded() ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'received' => true ), $response->get_data() );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$this->assertTrue( $this->order->is_paid() );
		$this->assertSame( 'evt_1', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function bad_signatures(): iterable {
		yield 'missing' => array( '' );
		yield 'garbage' => array( 'nonsense' );
		yield 'wrong secret' => array( 't=' . time() . ',v1=' . Webhook::computeSignature( time(), self::succeeded(), 'whsec_other' ) );
		yield 'old' => array( 't=' . ( time() - 3600 ) . ',v1=' . Webhook::computeSignature( time() - 3600, self::succeeded(), self::SECRET ) );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'bad_signatures' )]
	public function testABadSignatureIs400WithoutDetail( string $signature ): void {
		$response = $this->controller()->handle( self::delivery( self::succeeded(), $signature ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array( 'code' => 'invalid_signature' ), $response->get_data() );
		$this->assertSame( array(), $this->api->requests );
		$this->assertFalse( $this->order->is_paid() );
	}

	public function testATamperedBodyIs400(): void {
		$time      = time();
		$signature = 't=' . $time . ',v1=' . Webhook::computeSignature( $time, self::succeeded(), self::SECRET );

		$response = $this->controller()->handle( self::delivery( self::succeeded( array( 'id' => 'evt_2' ) ), $signature ) );

		$this->assertSame( 400, $response->get_status() );
	}

	public function testASignedBodyThatIsNotAnEventIs400(): void {
		$response = $this->controller()->handle( self::delivery( '{"hello":"world"}' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array( 'code' => 'invalid_signature' ), $response->get_data() );
	}

	public function testNoSavedSecretIs400(): void {
		$this->saved( $this->options( array( Options::WEBHOOK_SECRET => '' ) ) );

		$response = $this->controller()->handle( self::delivery( self::succeeded() ) );

		$this->assertSame( 400, $response->get_status() );
	}

	public function testAnEventOfTheOtherEnvironmentIsAcknowledgedAndIgnored(): void {
		$response = $this->controller()->handle( self::delivery( self::succeeded( array( 'livemode' => true ) ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $this->api->requests );
		$this->assertFalse( $this->order->is_paid() );
	}

	public function testAnApiRefusalIsAcknowledgedAndLogged(): void {
		$this->api->error( 'GET /payments/pay_1', 404, 'invalid_request_error', 'resource_missing' );

		$response = $this->controller()->handle( self::delivery( self::succeeded() ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'resource_missing', $this->log_text() );
		$this->assertStringNotContainsString( self::SECRET, $this->log_text() );
	}

	public function testABusyOrderIs409SoTheDeliveryIsRetried(): void {
		$this->wpdb->rows[ OrderLock::OPTION_PREFIX . OrderLock::STATUS . '42' ] = (string) ( time() + 30 );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$response = $this->controller()->handle( self::delivery( self::succeeded() ) );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( array( 'code' => 'order_busy' ), $response->get_data() );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$this->assertSame( '', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
		$this->assertFalse( $this->order->is_paid() );
	}

	public function testAnApiOutageIs500SoTheDeliveryIsRetried(): void {
		$this->api->error( 'GET /payments/pay_1', 503, 'api_error', 'unavailable' );

		$response = $this->controller()->handle( self::delivery( self::succeeded() ) );

		$this->assertSame( 500, $response->get_status() );
		$this->assertSame( array( 'code' => 'processing_failed' ), $response->get_data() );
		$this->assertSame( '', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
	}
}
