<?php
/**
 * Tests for StatusController.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Rest;

use Brain\Monkey\Functions;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Rest\StatusController;
use Routable\Woo\Services;
use Routable\Woo\Tests\Unit\Payments\PaymentsTestCase;

final class StatusControllerTest extends PaymentsTestCase {

	private \WC_Order $order;

	/**
	 * Transients: name => value.
	 *
	 * @var array<string, mixed>
	 */
	private array $transients = array();

	protected function setUp(): void {
		parent::setUp();
		$this->transients = array();
		Functions\when( 'get_option' )->justReturn( $this->options()->all() );
		$this->order = $this->order_with_payment();
		Functions\when( 'wc_get_order' )->alias(
			function ( $id ) {
				return 42 === (int) $id ? $this->order : false;
			}
		);
		Functions\when( 'get_transient' )->alias(
			function ( string $name ) {
				return $this->transients[ $name ] ?? false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			function ( string $name, $value, int $ttl ): bool {
				$this->assertSame( 3, $ttl );
				$this->transients[ $name ] = $value;

				return true;
			}
		);
		Functions\when( 'add_query_arg' )->alias(
			static function ( array $args, string $url ): string {
				return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $args );
			}
		);
		Functions\when( 'rest_url' )->alias(
			static function ( string $path ): string {
				return 'https://shop.example/wp-json/' . ltrim( $path, '/' );
			}
		);
		Functions\when( 'wc_get_checkout_url' )->justReturn( 'https://shop.example/checkout/' );
	}

	private function controller(): StatusController {
		return new StatusController( new Services( $this->api ) );
	}

	/**
	 * A poll.
	 *
	 * @param int    $id  The order ID.
	 * @param string $key The order key.
	 */
	private static function poll( int $id = 42, string $key = 'wc_order_abc' ): \WP_REST_Request {
		$request = new \WP_REST_Request( 'GET', '/routable/v1/orders/' . $id . '/status' );
		$request->set_url_params( array( 'id' => (string) $id ) );
		$request->set_query_params( array( 'key' => $key ) );

		return $request;
	}

	/**
	 * The answer's body.
	 *
	 * @param \WP_REST_Response|\WP_Error $response The answer.
	 * @return array<string, mixed>
	 */
	private function data( \WP_REST_Response|\WP_Error $response ): array {
		$this->assertInstanceOf( \WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$data = $response->get_data();

		return is_array( $data ) ? $data : array();
	}

	public function testRegisterHooksTheRoutes(): void {
		$controller = $this->controller();

		$controller->register();

		$this->assertNotFalse( has_action( 'rest_api_init', array( $controller, 'register_routes' ) ) );
	}

	public function testTheRouteIsAPublicGetWithIdAndKey(): void {
		$controller = $this->controller();
		Functions\expect( 'register_rest_route' )->once()->with(
			'routable/v1',
			'/orders/(?P<id>\d+)/status',
			\Mockery::on(
				static function ( array $args ) use ( $controller ): bool {
					return 'GET' === $args['methods']
						&& '__return_true' === $args['permission_callback']
						&& array( $controller, 'handle' ) === $args['callback']
						&& true === $args['args']['key']['required']
						&& 'absint' === $args['args']['id']['sanitize_callback'];
				}
			)
		);

		$controller->register_routes();
	}

	public function testUrlCarriesTheOrderKey(): void {
		$this->assertSame( 'https://shop.example/wp-json/routable/v1/orders/42/status?key=wc_order_abc', StatusController::url( $this->order ) );
	}

	/**
	 * @return iterable<string, array{int, string}>
	 */
	public static function strangers(): iterable {
		yield 'wrong key' => array( 42, 'wc_order_xyz' );
		yield 'empty key' => array( 42, '' );
		yield 'no such order' => array( 7, 'wc_order_abc' );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'strangers' )]
	public function testAnythingButTheRightKeyIs404( int $id, string $key ): void {
		$response = $this->controller()->handle( self::poll( $id, $key ) );

		$this->assertInstanceOf( \WP_Error::class, $response );
		$this->assertSame( array( 'status' => 404 ), $response->get_error_data() );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testAnOrderOfAnotherGatewayIs404(): void {
		$this->order->set_payment_method( 'bacs' );

		$this->assertInstanceOf( \WP_Error::class, $this->controller()->handle( self::poll() ) );
	}

	public function testAnOrderPaidThroughAMethodsGatewayIsPolled(): void {
		$this->order->set_payment_method( 'routable_ideal' );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->assertNotInstanceOf( \WP_Error::class, $this->controller()->handle( self::poll() ) );
		$this->assertTrue( $this->order->is_paid() );
	}

	public function testApprovedGoesToTheThankYouPage(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$data = $this->data( $this->controller()->handle( self::poll() ) );

		$this->assertSame(
			array(
				'status'   => 'approved',
				'redirect' => $this->order->get_checkout_order_received_url(),
			),
			$data
		);
		$this->assertTrue( $this->order->is_paid() );
	}

	public function testAPaidOrderAnswersWithoutACall(): void {
		$this->order->payment_complete( 'pay_1' );

		$this->assertSame( 'approved', $this->data( $this->controller()->handle( self::poll() ) )['status'] );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testFailedGoesBackThroughTheReturnPageWithTheMessage(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( self::declined( 'Insufficient funds.' ) ) );

		$data = $this->data( $this->controller()->handle( self::poll() ) );

		$this->assertSame(
			array(
				'status'   => 'failed',
				'redirect' => 'https://shop.example/?routable-return=42&key=wc_order_abc',
				'message'  => 'Insufficient funds.',
			),
			$data
		);
		$this->assertSame( 'failed', $this->order->get_status() );
	}

	public function testAPaymentForAnOldTotalIsLetGoAndGoesBackThroughTheReturnPage(): void {
		$this->api->json(
			'GET /payments/pay_1',
			self::payment_json(
				array(
					'status' => 'succeeded',
					'amount' => 3999,
				)
			)
		);

		$data = $this->data( $this->controller()->handle( self::poll() ) );

		$this->assertSame(
			array(
				'status'   => 'failed',
				'redirect' => 'https://shop.example/?routable-return=42&key=wc_order_abc',
				'message'  => 'Your order total changed. Please pay again.',
			),
			$data
		);
		$this->assertFalse( $this->order->is_paid() );
		$this->assertSame( '', $this->order->get_meta( OrderMeta::PAYMENT_ID ) );
	}

	public function testLaterPollsAfterTheLetGoStillGoBack(): void {
		$this->order->delete_meta_data( OrderMeta::PAYMENT_ID );
		$this->order->delete_meta_data( OrderMeta::PAYMENT_STATUS );
		$this->order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );
		$this->order->update_meta_data( OrderMeta::REFUND_NOTED, 'pay_1' );

		foreach ( array( false, true ) as $throttled ) {
			if ( $throttled ) {
				$this->transients['routable_status_42'] = 1;
			}
			$data = $this->data( $this->controller()->handle( self::poll() ) );

			$this->assertSame( 'failed', $data['status'] );
			$this->assertSame( 'https://shop.example/?routable-return=42&key=wc_order_abc', $data['redirect'] );
			$this->assertSame( 'Your order total changed. Please pay again.', $data['message'] );
		}
		$this->assertSame( array(), $this->api->requests );
	}

	public function testAnOrderWithNoPaymentYetIsPending(): void {
		$this->order->delete_meta_data( OrderMeta::PAYMENT_ID );
		$this->order->delete_meta_data( OrderMeta::PAYMENT_STATUS );

		$this->assertSame( array( 'status' => 'pending' ), $this->data( $this->controller()->handle( self::poll() ) ) );
	}

	public function testActionSendsTheCustomerToTheActionUrl(): void {
		$this->api->json(
			'GET /payments/pay_1',
			self::payment_json(
				array(
					'status'      => 'requires_action',
					'next_action' => array(
						'type'       => 'three_d_secure',
						'url'        => 'https://acs.example/3ds',
						'expires_at' => '2026-11-05T10:15:00Z',
					),
				)
			)
		);

		$this->assertSame(
			array(
				'status'   => 'action',
				'redirect' => 'https://acs.example/3ds',
			),
			$this->data( $this->controller()->handle( self::poll() ) )
		);
	}

	public function testActionWithoutAUrlKeepsWaiting(): void {
		$this->api->json(
			'GET /payments/pay_1',
			self::payment_json(
				array(
					'status'      => 'requires_action',
					'next_action' => array(
						'type'       => 'three_d_secure',
						'expires_at' => '2026-11-05T10:15:00Z',
					),
				)
			)
		);

		$this->assertSame( array( 'status' => 'pending' ), $this->data( $this->controller()->handle( self::poll() ) ) );
	}

	public function testPendingSaysOnlyThat(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'processing' ) ) );

		$this->assertSame( array( 'status' => 'pending' ), $this->data( $this->controller()->handle( self::poll() ) ) );
	}

	public function testPollsWithinThreeSecondsAnswerFromTheSavedStatus(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'processing' ) ) );
		$this->controller()->handle( self::poll() );
		$this->order->update_meta_data( OrderMeta::PAYMENT_STATUS, 'requires_action' );

		$data = $this->data( $this->controller()->handle( self::poll() ) );

		$this->assertCount( 1, $this->api->requests );
		$this->assertSame( array( 'status' => 'pending' ), $data );
		$this->assertArrayHasKey( 'routable_status_42', $this->transients );
	}

	public function testAThrottledFailureStillGoesBack(): void {
		$this->transients['routable_status_42'] = 1;
		$this->order->update_meta_data( OrderMeta::PAYMENT_STATUS, 'failed' );

		$data = $this->data( $this->controller()->handle( self::poll() ) );

		$this->assertSame( 'failed', $data['status'] );
		$this->assertSame( 'https://shop.example/?routable-return=42&key=wc_order_abc', $data['redirect'] );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testAnApiFailureIsPending(): void {
		$this->api->error( 'GET /payments/pay_1', 404, 'invalid_request_error', 'resource_missing' );

		$this->assertSame( array( 'status' => 'pending' ), $this->data( $this->controller()->handle( self::poll() ) ) );
	}
}
