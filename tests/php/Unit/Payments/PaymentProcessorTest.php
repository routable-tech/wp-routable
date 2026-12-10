<?php
/**
 * Tests for PaymentProcessor.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Frontend\ReturnPage;
use Routable\Woo\Payments\Customers;
use Routable\Woo\Payments\OrderLock;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Payments\PaymentException;
use Routable\Woo\Payments\PaymentProcessor;
use Routable\Woo\Payments\StatusSync;
use Routable\Woo\Services;
use Routable\Woo\Settings\Options;

final class PaymentProcessorTest extends PaymentsTestCase {

	private const TOKEN = 'otok_abcdefghijklmnopqrstuvwx';

	private const CHECKOUT_URL = 'https://pay.example.com/p/pay_1#cs_secret';

	private const RETURN_URL = 'https://shop.example/?routable-return=42&key=wc_order_abc';

	/** A second payment of the order, approved. */
	private const SECOND_PAID = array(
		'id'     => 'pay_2',
		'status' => 'succeeded',
	);

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'add_query_arg' )->alias(
			static function ( array $args, string $url ): string {
				return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $args );
			}
		);
		Functions\when( 'determine_locale' )->justReturn( 'en_US' );
		Functions\when( 'wc_get_checkout_url' )->justReturn( 'https://shop.example/checkout/' );
		$this->cart_empty = false;
		Functions\when( 'WC' )->alias(
			function () {
				$cart = \Mockery::mock( 'WC_Cart' );
				$cart->shouldReceive( 'is_empty' )->andReturn( $this->cart_empty );

				return (object) array( 'cart' => $cart );
			}
		);
	}

	/** Whether the customer's cart is empty (the order is paid from its pay page). */
	private bool $cart_empty = false;

	/**
	 * The order lock's takes and releases: [acquire|release, order_id] (the status lock isn't listed).
	 *
	 * @return list<array{0: string, 1: int}>
	 */
	private function lock_calls(): array {
		$calls = array();
		foreach ( $this->wpdb->calls as [ $verb, $name ] ) {
			if ( 1 === preg_match( '/^' . preg_quote( OrderLock::OPTION_PREFIX, '/' ) . '(\d+)$/', $name, $m ) ) {
				$calls[] = array( 'insert' === $verb ? 'acquire' : 'release', (int) $m[1] );
			}
		}

		return $calls;
	}

	/**
	 * Another worker holds the order's lock.
	 */
	private function hold_lock(): void {
		$this->wpdb->rows[ OrderLock::OPTION_PREFIX . '42' ] = (string) ( time() + 60 );
	}

	/**
	 * The processor over the fake API and a recording lock.
	 *
	 * @param Options|null $options The settings.
	 */
	private function processor( ?Options $options = null ): PaymentProcessor {
		$options = $options ?? $this->options();
		$clients = $this->clients( $options );
		$logger  = $this->logger( $options );

		return new PaymentProcessor( $options, $clients, new OrderLock(), new StatusSync( $clients, new OrderLock(), $logger ), new ReturnPage( new Services( $this->api ) ), $logger, new Customers( $options ) );
	}

	/**
	 * Inline settings.
	 *
	 * @param array<string, string> $override Settings to change.
	 */
	private function inline( array $override = array() ): Options {
		return $this->options( $override + array( Options::INTEGRATION => 'inline' ) );
	}

	/**
	 * A hosted payment as created.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 * @return array<string, mixed>
	 */
	private static function hosted( array $override = array() ): array {
		return self::payment_json(
			$override + array(
				'client_secret' => 'cs_secret',
				'checkout'      => array(
					'url'        => self::CHECKOUT_URL,
					'return_url' => self::RETURN_URL,
					'expires_at' => '2026-11-05T10:05:00Z',
				),
			)
		);
	}

	/**
	 * The create requests sent.
	 *
	 * @return list<\Routable\Woo\Vendor\Routable\Http\Request>
	 */
	private function creates(): array {
		return array_values(
			array_filter(
				$this->api->requests,
				static fn ( \Routable\Woo\Vendor\Routable\Http\Request $r ): bool => 'POST' === $r->method && str_ends_with( $r->url, '/v1/payments' )
			)
		);
	}

	/**
	 * A request's JSON body.
	 *
	 * @param \Routable\Woo\Vendor\Routable\Http\Request $request The request.
	 * @return array<string, mixed>
	 */
	private static function body( \Routable\Woo\Vendor\Routable\Http\Request $request ): array {
		$body = json_decode( (string) $request->body, true );

		return is_array( $body ) ? $body : array();
	}

	// Redirect.

	public function testRedirectCreatesAHostedPaymentAndSendsTheCustomerToIt(): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );
		$order = $this->order();

		$result = $this->processor()->process( $order );

		$this->assertSame(
			array(
				'result'   => 'success',
				'redirect' => self::CHECKOUT_URL,
			),
			$result
		);
		$this->assertSame(
			array(
				'amount'      => 4999,
				'currency'    => 'EUR',
				'return_url'  => self::RETURN_URL,
				'description' => 'Order 42',
				'metadata'    => array(
					'woo_order_id' => '42',
					'woo_site'     => 'https://shop.example/',
				),
				'cancel_url'  => 'https://shop.example/checkout/',
				'locale'      => 'en',
			),
			$this->last_body()
		);
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-r1', $this->last_header( 'idempotency-key' ) );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( 'requires_payment_method', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-r1', $order->get_meta( OrderMeta::IDEMPOTENCY_KEY ) );
		$this->assertSame( '4999:EUR', $order->get_meta( OrderMeta::PAYMENT_FINGERPRINT ) );
		$this->assertSame( '1', $order->get_meta( OrderMeta::ATTEMPT ) );
		$this->assertSame( 'redirect', $order->get_meta( OrderMeta::INTEGRATION ) );
		$this->assertSame( 'no', $order->get_meta( OrderMeta::LIVEMODE ) );
		$this->assertGreaterThanOrEqual( 1, $order->get_save_count() );
		$this->assertSame( 'pending', $order->get_status() );
		$this->assertSame( array( array( 'acquire', 42 ), array( 'release', 42 ) ), $this->lock_calls() );
		$this->assertStringNotContainsString( 'cs_secret', $this->log_text() );
	}

	public function testRedirectSendsTheChosenLanguage(): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );

		$this->processor( $this->options( array( Options::CHECKOUT_LANGUAGE => 'fr' ) ) )->process( $this->order() );

		$this->assertSame( 'fr', $this->last_body()['locale'] );
	}

	public function testRedirectSendsTheShoppersLanguageByDefault(): void {
		Functions\when( 'determine_locale' )->justReturn( 'pt_BR' );
		$this->api->json( 'POST /payments', self::hosted(), 201 );

		$this->processor()->process( $this->order() );

		$this->assertSame( 'pt', $this->last_body()['locale'] );
	}

	public function testRedirectSendsTheRoutingProfileAndCheckoutBrandWhenSet(): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );

		$this->processor(
			$this->options(
				array(
					Options::ROUTING_PROFILE => 'rp_1',
					Options::CHECKOUT_BRAND  => 'cb_1',
				)
			)
		)->process( $this->order() );

		$this->assertSame( 'rp_1', $this->last_body()['routing_profile'] );
		$this->assertSame( 'cb_1', $this->last_body()['checkout_brand'] );
	}

	/**
	 * An order whose one line adds up to its total.
	 */
	private function order_with_lines(): \WC_Order {
		$order = $this->order();
		$line  = new \WC_Order_Item_Product();
		$line->set_name( 'Mug' );
		$line->set_quantity( 1 );
		$line->set_subtotal( '49.99' );
		$line->set_total( '49.99' );
		$order->add_item( $line );

		return $order;
	}

	public function testItemsAreSentWhenOnAndExact(): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );

		$this->processor()->process( $this->order_with_lines() );

		$this->assertSame(
			array(
				array(
					'name'        => 'Mug',
					'quantity'    => 1,
					'unit_amount' => 4999,
				),
			),
			$this->last_body()['items']
		);
	}

	public function testItemsAreNotSentWhenOff(): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );

		$this->processor( $this->options( array( Options::SEND_ITEMS => 'no' ) ) )->process( $this->order_with_lines() );

		$this->assertArrayNotHasKey( 'items', $this->last_body() );
	}

	public function testTheSameTotalReplaysTheSameKey(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$this->api->json( 'POST /payments', self::hosted(), 201 );
		$order = $this->order_with_payment();
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, '4999:EUR' );
		$order->update_meta_data( OrderMeta::ATTEMPT, '1' );
		$order->update_meta_data( OrderMeta::INTEGRATION, 'redirect' );

		$result = $this->processor()->process( $order );

		$this->assertSame( self::CHECKOUT_URL, $result['redirect'] );
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-r1', $this->last_header( 'idempotency-key' ) );
		$this->assertSame( '', $order->get_meta( OrderMeta::CANCELED_PAYMENTS ) );
		$this->assertSame( '1', $order->get_meta( OrderMeta::ATTEMPT ) );
	}

	public function testAChangedTotalCancelsTheOldPaymentAndStartsANewAttempt(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$this->api->json( 'POST /payments/pay_1/cancel', self::payment_json( array( 'status' => 'canceled' ) ), 202 );
		$this->api->json( 'POST /payments', self::hosted( array( 'id' => 'pay_2' ) ), 201 );
		$order = $this->order_with_payment();
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, '3999:EUR' );
		$order->update_meta_data( OrderMeta::ATTEMPT, '1' );
		$order->update_meta_data( OrderMeta::INTEGRATION, 'redirect' );

		$this->processor()->process( $order );

		$cancel = $this->api->requests[1];
		$this->assertSame( 'POST', $cancel->method );
		$this->assertStringEndsWith( '/v1/payments/pay_1/cancel', $cancel->url );
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-r2', $this->last_header( 'idempotency-key' ) );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::CANCELED_PAYMENTS ) );
		$this->assertSame( '2', $order->get_meta( OrderMeta::ATTEMPT ) );
		$this->assertSame( '4999:EUR', $order->get_meta( OrderMeta::PAYMENT_FINGERPRINT ) );
	}

	public function testACancelConflictIsFine(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$this->api->error( 'POST /payments/pay_1/cancel', 409, 'invalid_request_error', 'payment_unexpected_state' );
		$this->api->json( 'POST /payments', self::hosted( array( 'id' => 'pay_2' ) ), 201 );
		$order = $this->order_with_payment();
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, '3999:EUR' );
		$order->update_meta_data( OrderMeta::ATTEMPT, '1' );
		$order->update_meta_data( OrderMeta::INTEGRATION, 'redirect' );

		$result = $this->processor()->process( $order );

		$this->assertSame( self::CHECKOUT_URL, $result['redirect'] );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::CANCELED_PAYMENTS ) );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function finished(): iterable {
		yield 'failed' => array( 'failed' );
		yield 'expired' => array( 'expired' );
		yield 'canceled' => array( 'canceled' );
	}

	#[DataProvider( 'finished' )]
	public function testAFinishedPaymentStartsANewAttemptWithoutACancel( string $status ): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => $status ) ) );
		$this->api->json( 'POST /payments', self::hosted( array( 'id' => 'pay_2' ) ), 201 );
		$order = $this->order_with_payment( 'pay_1', $status );
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, '4999:EUR' );
		$order->update_meta_data( OrderMeta::ATTEMPT, '1' );
		$order->update_meta_data( OrderMeta::INTEGRATION, 'redirect' );
		$order->set_status( 'failed' );

		$this->processor()->process( $order );

		$this->assertCount( 1, $this->creates() );
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-r2', $this->last_header( 'idempotency-key' ) );
		$this->assertSame( '', $order->get_meta( OrderMeta::CANCELED_PAYMENTS ) );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
	}

	public function testAReusedKeyMovesToTheNextAttemptOnce(): void {
		$this->api->error( 'POST /payments', 409, 'invalid_request_error', 'idempotency_key_reused' );
		$this->api->json( 'POST /payments', self::hosted( array( 'id' => 'pay_2' ) ), 201 );
		$order = $this->order();

		$result = $this->processor()->process( $order );

		$creates = $this->creates();
		$this->assertCount( 2, $creates );
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-r1', $creates[0]->header( 'Idempotency-Key' ) );
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-r2', $creates[1]->header( 'Idempotency-Key' ) );
		$this->assertSame( self::CHECKOUT_URL, $result['redirect'] );
		$this->assertSame( '2', $order->get_meta( OrderMeta::ATTEMPT ) );
	}

	public function testAReplayThatMadeANewPaymentCancelsTheOldOne(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$this->api->json( 'POST /payments', self::hosted( array( 'id' => 'pay_2' ) ), 201 );
		$this->api->json( 'POST /payments/pay_1/cancel', self::payment_json( array( 'status' => 'canceled' ) ), 202 );
		$order = $this->order_with_payment();
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, '4999:EUR' );
		$order->update_meta_data( OrderMeta::ATTEMPT, '1' );
		$order->update_meta_data( OrderMeta::INTEGRATION, 'redirect' );

		$this->processor()->process( $order );

		$this->assertStringEndsWith( '/v1/payments/pay_1/cancel', $this->api->last()->url );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::CANCELED_PAYMENTS ) );
	}

	public function testAReplayOfAPaidPaymentGoesToTheThankYouPage(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ), 200 );
		$order = $this->order_with_payment();
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, '4999:EUR' );
		$order->update_meta_data( OrderMeta::ATTEMPT, '1' );
		$order->update_meta_data( OrderMeta::INTEGRATION, 'redirect' );

		$result = $this->processor()->process( $order );

		$this->assertSame( $order->get_checkout_order_received_url(), $result['redirect'] );
		$this->assertTrue( $order->is_paid() );
	}

	public function testAHostedPaymentWithoutALinkIsAnError(): void {
		$this->api->json( 'POST /payments', self::payment_json(), 201 );

		$this->expectException( PaymentException::class );

		$this->processor()->process( $this->order() );
	}

	public function testAnApiErrorIsAShortMessageAndALogLine(): void {
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'invalid_amount' );
		$order = $this->order();

		try {
			$this->processor()->process( $order );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'Your payment could not be started. Please try again.', $e->getMessage() );
		}

		$this->assertSame( 'error', $this->logged[0][0] );
		$this->assertStringContainsString( 'invalid_amount', $this->log_text() );
		$this->assertStringContainsString( 'req_123', $this->log_text() );
		$this->assertStringNotContainsString( 'sk_test_', $this->log_text() );
		$this->assertSame( '', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$calls = $this->lock_calls();
		$this->assertSame( array( 'release', 42 ), end( $calls ) );
	}

	public function testNotConnectedIsAShortMessage(): void {
		$this->expectException( PaymentException::class );

		$this->processor( $this->options( array( Options::SECRET_KEY => '' ) ) )->process( $this->order() );
	}

	public function testAMissingInstallIdIsMadeFirst(): void {
		Functions\expect( 'update_option' )->once()->andReturn( true );
		$this->api->json( 'POST /payments', self::hosted(), 201 );

		$this->processor( $this->options( array( Options::INSTALL_ID => '' ) ) )->process( $this->order() );

		$this->assertMatchesRegularExpression( '/^woo-[0-9a-f]{12}-42-r1$/', (string) $this->last_header( 'idempotency-key' ) );
	}

	public function testAZeroTotalIsRefused(): void {
		$this->expectException( PaymentException::class );

		$this->processor()->process( $this->order( 42, '0.00' ) );
	}

	// Guard.

	public function testAHeldLockRefusesWithoutACall(): void {
		$this->hold_lock();

		try {
			$this->processor()->process( $this->order() );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'This order is being paid already.', $e->getMessage() );
		}

		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( array( array( 'acquire', 42 ) ), $this->lock_calls() );
	}

	public function testAPaidOrderIsRefused(): void {
		$order = $this->order_with_payment( 'pay_1', 'succeeded' );
		$order->payment_complete( 'pay_1' );

		$this->expectExceptionMessage( 'This order is paid already.' );

		$this->processor()->process( $order );
	}

	public function testAnOrderWhosePaymentSucceededMeanwhileIsRefusedAndPaid(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order_with_payment();

		try {
			$this->processor()->process( $order );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'This order is paid already.', $e->getMessage() );
		}

		$this->assertTrue( $order->is_paid() );
		$this->assertCount( 0, $this->creates() );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function in_progress(): iterable {
		yield 'processing' => array( 'processing' );
		yield 'requires action' => array( 'requires_action' );
		yield 'requires capture' => array( 'requires_capture' );
		yield 'partly paid in crypto' => array( 'partially_paid' );
	}

	#[DataProvider( 'in_progress' )]
	public function testAPaymentInProgressIsRefused( string $status ): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => $status ) ) );

		try {
			$this->processor()->process( $this->order_with_payment() );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'A payment for this order is still in progress. Please wait a moment and try again.', $e->getMessage() );
		}

		$this->assertCount( 0, $this->creates() );
		$calls = $this->lock_calls();
		$this->assertSame( array( 'release', 42 ), end( $calls ) );
	}

	public function testAnUncheckableInProgressPaymentIsRefused(): void {
		$this->api->error( 'GET /payments/pay_1', 404, 'invalid_request_error', 'resource_missing' );

		$this->expectException( PaymentException::class );

		$this->processor()->process( $this->order_with_payment( 'pay_1', 'processing' ) );
	}

	// Inline.

	public function testInlinePaysWithTheTokenAndGoesToTheThankYouPage(): void {
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order();

		$settings = array(
			Options::CHECKOUT_BRAND  => 'cb_1',
			Options::ROUTING_PROFILE => 'rp_1',
		);
		$result   = $this->processor( $this->inline( $settings ) )->process( $order, self::TOKEN );

		$this->assertSame( $order->get_checkout_order_received_url(), $result['redirect'] );
		$this->assertSame(
			array(
				'amount'          => 4999,
				'currency'        => 'EUR',
				'card_token'      => self::TOKEN,
				'return_url'      => self::RETURN_URL,
				'sync'            => true,
				'description'     => 'Order 42',
				'metadata'        => array(
					'woo_order_id' => '42',
					'woo_site'     => 'https://shop.example/',
				),
				'routing_profile' => 'rp_1',
			),
			$this->last_body()
		);
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-' . self::TOKEN, $this->last_header( 'idempotency-key' ) );
		$this->assertTrue( $order->is_paid() );
		$this->assertSame( 'pay_1', $order->get_transaction_id() );
		$this->assertSame( 'inline', $order->get_meta( OrderMeta::INTEGRATION ) );
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-' . self::TOKEN, $order->get_meta( OrderMeta::IDEMPOTENCY_KEY ) );
		$this->assertStringNotContainsString( self::TOKEN, $this->log_text() );
	}

	public function testInlineThreeDSecureSendsTheCustomerToTheActionUrl(): void {
		$this->api->json(
			'POST /payments',
			self::payment_json(
				array(
					'status'      => 'requires_action',
					'next_action' => array(
						'type'       => 'three_d_secure',
						'url'        => 'https://acs.example/3ds?x=1',
						'expires_at' => '2026-11-05T10:15:00Z',
					),
				)
			)
		);
		$order = $this->order();

		$result = $this->processor( $this->inline() )->process( $order, self::TOKEN );

		$this->assertSame( 'https://acs.example/3ds?x=1', $result['redirect'] );
		$this->assertSame( 'pending', $order->get_status() );
		$this->assertSame( 'requires_action', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$this->assertStringNotContainsString( 'acs.example', $this->log_text() );
	}

	public function testInlineThreeDSecureWithoutAnHttpsUrlGoesToTheReturnPage(): void {
		$this->api->json(
			'POST /payments',
			self::payment_json(
				array(
					'status'      => 'requires_action',
					'next_action' => array(
						'type'       => 'three_d_secure',
						'url'        => 'javascript:alert(1)',
						'expires_at' => '2026-11-05T10:15:00Z',
					),
				)
			)
		);

		$this->assertSame( self::RETURN_URL, $this->processor( $this->inline() )->process( $this->order(), self::TOKEN )['redirect'] );
	}

	public function testInlineDeclineIsTheDeclineMessage(): void {
		$this->api->json( 'POST /payments', self::payment_json( self::declined( 'Insufficient funds.' ) ) );
		$order = $this->order();

		try {
			$this->processor( $this->inline() )->process( $order, self::TOKEN );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'Insufficient funds.', $e->getMessage() );
		}

		$this->assertSame( 'failed', $order->get_status() );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::PAYMENT_ID ) );
	}

	public function testInlineStillProcessingGoesToTheReturnPage(): void {
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'processing' ) ), 202 );

		$this->assertSame( self::RETURN_URL, $this->processor( $this->inline() )->process( $this->order(), self::TOKEN )['redirect'] );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function bad_tokens(): iterable {
		yield 'empty' => array( '' );
		yield 'saved card token' => array( 'tok_abcdefghijklmnopqrstuvwx' );
		yield 'short' => array( 'otok_abc' );
		yield 'long' => array( self::TOKEN . 'x' );
		yield 'symbols' => array( 'otok_abcdefghijklmnopqrstu<>"' );
		yield 'newline' => array( self::TOKEN . "\n" );
	}

	#[DataProvider( 'bad_tokens' )]
	public function testInlineRefusesABadTokenWithoutACall( string $token ): void {
		try {
			$this->processor( $this->inline() )->process( $this->order(), $token );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'Please enter your card details again.', $e->getMessage() );
		}

		$this->assertSame( array(), $this->api->requests );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function spent_tokens(): iterable {
		yield 'used' => array( 'card_token_used' );
		yield 'expired' => array( 'card_token_expired' );
		yield 'not found' => array( 'card_not_found' );
	}

	#[DataProvider( 'spent_tokens' )]
	public function testInlineSpentTokenAsksForTheCardAgain( string $code ): void {
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', $code );

		$this->expectExceptionMessage( 'Please enter your card details again.' );

		$this->processor( $this->inline() )->process( $this->order(), self::TOKEN );
	}

	public function testInlineCancelsAnOpenHostedPaymentFirst(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$this->api->json( 'POST /payments/pay_1/cancel', self::payment_json( array( 'status' => 'canceled' ) ), 202 );
		$this->api->json( 'POST /payments', self::payment_json( self::SECOND_PAID ) );
		$order = $this->order_with_payment();
		$order->update_meta_data( OrderMeta::INTEGRATION, 'redirect' );

		$this->processor( $this->inline() )->process( $order, self::TOKEN );

		$this->assertStringEndsWith( '/v1/payments/pay_1/cancel', $this->api->requests[1]->url );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::CANCELED_PAYMENTS ) );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertTrue( $order->is_paid() );
	}

	/** A card fields' decline with cards left: the customer is told, on one payment for the whole order. */
	public function testInlineDeclinedThenAnotherCardStaysOnOnePayment(): void {
		$declined = array( 'status' => 'declined' ) + self::declined( 'Your card was declined.' );
		$this->api->json( 'POST /payments', self::payment_json( $declined ) );
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order();

		try {
			$this->processor( $this->inline() )->process( $order, self::TOKEN );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'Your card was declined.', $e->getMessage() );
		}
		$this->assertSame( 'declined', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$first = $order->get_meta( OrderMeta::PAYMENT_ID );

		$this->processor( $this->inline() )->process( $order, 'otok_abcdefghijklmnopqrstuvwx' );

		// Nothing cancelled: the second request is the next card, and the API answers the same payment.
		foreach ( $this->api->requests as $request ) {
			$this->assertStringEndsNotWith( '/cancel', $request->url );
		}
		$this->assertSame( $first, $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertTrue( $order->is_paid() );
	}

	/** A hosted payment declined is still open on its page: the order waits, and moving to the fields closes it. */
	public function testHostedDeclinedIsClosedBeforeTheFieldsPay(): void {
		$this->api->json( 'POST /payments', self::payment_json( self::SECOND_PAID ) );
		$this->api->json(
			'POST /payments/pay_1/cancel',
			self::payment_json(
				array(
					'id'     => 'pay_1',
					'status' => 'canceled',
				)
			)
		);
		$order = $this->order_with_payment( 'pay_1', 'declined' );
		$order->update_meta_data( OrderMeta::INTEGRATION, 'redirect' );

		$this->processor( $this->inline() )->process( $order, self::TOKEN );

		$this->assertStringEndsWith( '/v1/payments/pay_1/cancel', $this->api->requests[1]->url );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
	}

	public function testInlineAfterADeclineMakesANewPayment(): void {
		$this->api->json( 'POST /payments', self::payment_json( self::SECOND_PAID ) );
		$order = $this->order_with_payment( 'pay_1', 'failed' );
		$order->update_meta_data( OrderMeta::INTEGRATION, 'inline' );
		$order->set_status( 'failed' );

		$this->processor( $this->inline() )->process( $order, self::TOKEN );

		$this->assertCount( 1, $this->api->requests );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertTrue( $order->is_paid() );
	}

	public function testInlineModeNotSupportedIsAShortMessageAndAnErrorLine(): void {
		$this->api->error( 'POST /payments', 403, 'permission_error', 'mode_not_supported' );

		try {
			$this->processor( $this->inline() )->process( $this->order(), self::TOKEN );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'Your payment could not be processed. Please try again.', $e->getMessage() );
		}

		$this->assertStringContainsString( 'mode_not_supported', $this->log_text() );
	}

	public function testALiteAccountAlwaysRedirects(): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );

		$result = $this->processor( $this->inline( array( Options::ACCOUNT_MODE => 'lite' ) ) )->process( $this->order(), self::TOKEN );

		$this->assertSame( self::CHECKOUT_URL, $result['redirect'] );
		$this->assertArrayNotHasKey( 'card_token', $this->last_body() );
	}

	// Cancel link (hosted only).

	public function testRedirectFromThePayPageSendsTheOrdersPayPageAsTheCancelLink(): void {
		$this->cart_empty = true;
		$this->api->json( 'POST /payments', self::hosted(), 201 );

		$this->processor()->process( $this->order() );

		$this->assertSame( 'https://shop.example/checkout/order-pay/42/?pay_for_order=true&key=wc_order_abc', $this->last_body()['cancel_url'] );
	}

	public function testInlineNeverSendsACancelLink(): void {
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->processor( $this->inline() )->process( $this->order(), self::TOKEN );

		$this->assertArrayNotHasKey( 'cancel_url', $this->last_body() );
	}

	// Customers: signed-in shoppers, on both integrations.

	private const CUSTOMER = 'cus_7Lp3xR8kN2vQ5wTy';

	private const NEW_CUSTOMER = 'cus_9Qw2eR4tY6uI8oP0';

	private const SHOPPER = 7;

	private const CUSTOMER_KEY = '_routable_customer_acct_1_test';

	/**
	 * Both integrations.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function integrations(): array {
		return array(
			'redirect' => array( 'redirect' ),
			'inline'   => array( 'inline' ),
		);
	}

	/**
	 * An order of a signed-in shopper.
	 */
	private function shopper_order(): \WC_Order {
		$order = $this->order();
		$order->set_customer_id( self::SHOPPER );
		$order->set_billing_email( 'ada@example.com' );
		$order->set_billing_first_name( 'Ada' );
		$order->set_billing_last_name( 'Lovelace' );
		$order->set_billing_phone( '+44 20 7946 0000' );

		return $order;
	}

	/**
	 * What the shopper's first payment sends.
	 *
	 * @return array<string, mixed>
	 */
	private static function details(): array {
		return array(
			'create'   => true,
			'email'    => 'ada@example.com',
			'name'     => 'Ada Lovelace',
			'phone'    => '+44 20 7946 0000',
			'metadata' => array(
				'woo_customer_id' => '7',
				'woo_site'        => 'https://shop.example/',
			),
		);
	}

	/**
	 * Queues a good answer for an integration.
	 *
	 * @param string               $integration `redirect` or `inline`.
	 * @param array<string, mixed> $fields      Fields to change.
	 */
	private function answer( string $integration, array $fields = array() ): void {
		if ( 'inline' === $integration ) {
			$this->api->json( 'POST /payments', self::payment_json( $fields + array( 'status' => 'succeeded' ) ) );

			return;
		}
		$this->api->json( 'POST /payments', self::hosted( $fields ), 201 );
	}

	/**
	 * Pays an order on an integration.
	 *
	 * @param string    $integration `redirect` or `inline`.
	 * @param \WC_Order $order       The order.
	 * @param array<string, string> $settings Settings to change.
	 * @return array{result: 'success', redirect: string}
	 */
	private function pay( string $integration, \WC_Order $order, array $settings = array() ): array {
		$options = $this->options( $settings + array( Options::INTEGRATION => $integration ) );

		return $this->processor( $options )->process( $order, 'inline' === $integration ? self::TOKEN : '' );
	}

	/**
	 * The `customer` of each create request sent.
	 *
	 * @return list<mixed>
	 */
	private function customers_sent(): array {
		return array_map( static fn ( \Routable\Woo\Vendor\Routable\Http\Request $r ) => self::body( $r )['customer'] ?? null, $this->creates() );
	}

	/**
	 * The idempotency key of each create request sent.
	 *
	 * @return list<string>
	 */
	private function keys_sent(): array {
		return array_map(
			static fn ( \Routable\Woo\Vendor\Routable\Http\Request $r ): string => (string) ( array_change_key_case( $r->headers, CASE_LOWER )['idempotency-key'] ?? '' ),
			$this->creates()
		);
	}

	/**
	 * A guest with no email sends no customer.
	 *
	 * @param string $integration The integration.
	 */
	#[DataProvider( 'integrations' )]
	public function testAGuestSendsNoCustomer( string $integration ): void {
		$this->answer( $integration );

		$this->pay( $integration, $this->order() );

		$this->assertSame( array( null ), $this->customers_sent() );
		$this->assertSame( array(), $this->user_meta );
	}

	/**
	 * A guest's email and name go with the payment, with no customer kept: the payment page shows them.
	 *
	 * @param string $integration The integration.
	 */
	#[DataProvider( 'integrations' )]
	public function testAGuestSendsTheirDetails( string $integration ): void {
		$this->answer( $integration );
		$order = $this->shopper_order();
		$order->set_customer_id( 0 );

		$this->pay( $integration, $order );

		$this->assertSame( array( self::not_kept() ), $this->customers_sent() );
		$this->assertSame( array(), $this->user_meta );
	}

	/**
	 * What a payment with no customer kept sends.
	 *
	 * @return array<string, mixed>
	 */
	private static function not_kept(): array {
		return array(
			'create' => false,
			'email'  => 'ada@example.com',
			'name'   => 'Ada Lovelace',
			'phone'  => '+44 20 7946 0000',
		);
	}

	/**
	 * The first payment sends the details and keeps the ID.
	 *
	 * @param string $integration The integration.
	 */
	#[DataProvider( 'integrations' )]
	public function testTheFirstPaymentSendsTheDetailsAndSavesTheId( string $integration ): void {
		$this->answer( $integration, array( 'customer' => self::CUSTOMER ) );

		$this->pay( $integration, $this->shopper_order() );

		$this->assertSame( array( self::details() ), $this->customers_sent() );
		$this->assertSame( self::CUSTOMER, $this->user_meta[ self::SHOPPER ][ self::CUSTOMER_KEY ] );
	}

	/**
	 * A saved ID goes alone.
	 *
	 * @param string $integration The integration.
	 */
	#[DataProvider( 'integrations' )]
	public function testASavedIdSendsTheIdAlone( string $integration ): void {
		$this->user_meta[ self::SHOPPER ][ self::CUSTOMER_KEY ] = self::CUSTOMER;
		$this->answer( $integration, array( 'customer' => self::CUSTOMER ) );

		$this->pay( $integration, $this->shopper_order() );

		$this->assertSame( array( array( 'id' => self::CUSTOMER ) ), $this->customers_sent() );
	}

	/**
	 * A customer deleted at Routable.
	 *
	 * @param string $integration The integration.
	 */
	#[DataProvider( 'integrations' )]
	public function testADeletedCustomerIsMadeAgainUnderANewKey( string $integration ): void {
		$this->user_meta[ self::SHOPPER ][ self::CUSTOMER_KEY ] = self::CUSTOMER;
		$this->api->error( 'POST /payments', 404, 'invalid_request_error', 'customer_not_found', 'customer.id' );
		$this->answer( $integration, array( 'customer' => self::NEW_CUSTOMER ) );
		$order = $this->shopper_order();

		$this->pay( $integration, $order );

		$sent = $this->customers_sent();
		$this->assertSame( self::CUSTOMER, $sent[0]['id'] );
		$this->assertSame( self::details(), $sent[1] );
		$keys = $this->keys_sent();
		$this->assertNotSame( $keys[0], $keys[1], 'A refusal is replayed under its key.' );
		$this->assertSame( self::NEW_CUSTOMER, $this->user_meta[ self::SHOPPER ][ self::CUSTOMER_KEY ] );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::PAYMENT_ID ) );
	}

	/**
	 * A saved ID refused for another reason than being gone: forgotten, and a new customer made from the details.
	 *
	 * @param string $integration The integration.
	 */
	#[DataProvider( 'integrations' )]
	public function testARefusedIdMakesANewCustomer( string $integration ): void {
		$this->user_meta[ self::SHOPPER ][ self::CUSTOMER_KEY ] = self::CUSTOMER;
		$this->api->error( 'POST /payments', 400, 'invalid_request_error', 'invalid_request', 'customer' );
		$this->answer( $integration, array( 'customer' => self::NEW_CUSTOMER ) );

		$this->pay( $integration, $this->shopper_order() );

		$this->assertSame( array( array( 'id' => self::CUSTOMER ), self::details() ), $this->customers_sent() );
		$this->assertSame( self::NEW_CUSTOMER, $this->user_meta[ self::SHOPPER ][ self::CUSTOMER_KEY ] );
	}

	/**
	 * A guest's details refused: paid with none.
	 *
	 * @param string $integration The integration.
	 */
	#[DataProvider( 'integrations' )]
	public function testRefusedGuestDetailsPayWithNone( string $integration ): void {
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'invalid_email', 'customer.email' );
		$this->answer( $integration );
		$order = $this->shopper_order();
		$order->set_customer_id( 0 );

		$this->pay( $integration, $order );

		$this->assertSame( array( self::not_kept(), null ), $this->customers_sent() );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		foreach ( array( 'ada@example.com', 'Lovelace', '7946' ) as $forbidden ) {
			$this->assertStringNotContainsString( $forbidden, $this->log_text() );
		}
	}

	/**
	 * A new customer refused: paid with who's paying and no customer kept, without the field refused.
	 *
	 * @param string $integration The integration.
	 */
	#[DataProvider( 'integrations' )]
	public function testRefusedDetailsPayWithNoCustomerKept( string $integration ): void {
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'invalid_name', 'customer.name' );
		$this->answer( $integration );
		$order = $this->shopper_order();

		$this->pay( $integration, $order );

		$without_name = array(
			'create' => false,
			'email'  => 'ada@example.com',
			'phone'  => '+44 20 7946 0000',
		);
		$this->assertSame( array( self::details(), $without_name ), $this->customers_sent() );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( array(), $this->user_meta );
		$this->assertSame( '', $order->get_meta( OrderMeta::PENDING_REQUEST ) );
		foreach ( array( 'ada@example.com', 'Lovelace', '7946' ) as $forbidden ) {
			$this->assertStringNotContainsString( $forbidden, $this->log_text() );
		}
	}

	public function testACardFieldsRetryKeepsTheTokenUnderItsOwnKey(): void {
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'invalid_name', 'customer.name' );
		$this->answer( 'inline' );

		$this->pay( 'inline', $this->shopper_order() );

		$this->assertSame( array( 'woo-a1b2c3d4e5f6-42-' . self::TOKEN, 'woo-a1b2c3d4e5f6-42-' . self::TOKEN . '-c1' ), $this->keys_sent() );
		$this->assertSame( self::TOKEN, self::body( $this->creates()[1] )['card_token'] );
	}

	/**
	 * Every log switch on: the shopper's details stay out.
	 *
	 * @param string $integration The integration.
	 */
	#[DataProvider( 'integrations' )]
	public function testLogsNeverCarryTheShoppersDetails( string $integration ): void {
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'invalid_email', 'customer.email' );
		$this->answer( $integration, array( 'customer' => self::CUSTOMER ) );
		$this->user_meta[ self::SHOPPER ][ self::CUSTOMER_KEY ] = self::CUSTOMER;

		$this->pay(
			$integration,
			$this->shopper_order(),
			array(
				Options::DEBUG_LOG     => 'yes',
				Options::LOG_REQUESTS  => 'yes',
				Options::LOG_RESPONSES => 'yes',
			)
		);

		$this->assertNotSame( '', $this->log_text() );
		foreach ( array( 'ada@example.com', 'Lovelace', '7946' ) as $forbidden ) {
			$this->assertStringNotContainsString( $forbidden, $this->log_text() );
		}
	}

	/**
	 * Another refusal isn't sent again.
	 *
	 * @param string $integration The integration.
	 */
	#[DataProvider( 'integrations' )]
	public function testARefusalOfAnotherFieldIsNotRetried( string $integration ): void {
		$this->api->error( 'POST /payments', 404, 'invalid_request_error', 'resource_missing', 'routing_profile' );

		try {
			$this->pay( $integration, $this->shopper_order() );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertCount( 1, $this->creates() );
		}
	}

	public function testASecondAttemptOnAnOpenHostedPaymentKeepsItsRequestAndKey(): void {
		$this->api->json( 'POST /payments', self::hosted( array( 'customer' => self::CUSTOMER ) ), 201 );
		$this->api->json( 'POST /payments', self::hosted( array( 'customer' => self::CUSTOMER ) ), 201 );
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$order = $this->shopper_order();

		$this->pay( 'redirect', $order );
		$this->pay( 'redirect', $order );

		$sent = $this->customers_sent();
		$this->assertSame( $sent[0], $sent[1] );
		$keys = $this->keys_sent();
		$this->assertSame( $keys[0], $keys[1] );
		$this->assertSame( array( 'pay_1' ), array( $order->get_meta( OrderMeta::PAYMENT_ID ) ) );
	}

	public function testAChangedEmailOnAnOpenHostedPaymentMakesANewOne(): void {
		$this->api->json( 'POST /payments', self::hosted( array( 'customer' => self::CUSTOMER ) ), 201 );
		$this->api->error( 'POST /payments', 409, 'invalid_request_error', 'idempotency_key_reused' );
		$this->api->json(
			'POST /payments',
			self::hosted(
				array(
					'id'       => 'pay_2',
					'customer' => self::CUSTOMER,
				)
			),
			201
		);
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$this->api->json( 'POST /payments/pay_1/cancel', self::payment_json( array( 'status' => 'canceled' ) ), 202 );
		$order = $this->shopper_order();

		$this->pay( 'redirect', $order );
		$order->set_billing_email( 'new@example.com' );
		$this->pay( 'redirect', $order );

		$sent = $this->customers_sent();
		$this->assertSame( array( 'id' => self::CUSTOMER ), $sent[2], 'Made again with the ID saved since, alone.' );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertContains( 'pay_1', StatusSync::canceled( $order ) );
	}

	public function testALostCardFieldsAnswerIsReplayedWithItsCustomer(): void {
		$this->api->server_error( 'POST /payments' )->server_error( 'POST /payments' )->server_error( 'POST /payments' );
		$this->api->json(
			'POST /payments',
			self::payment_json(
				array(
					'status'   => 'succeeded',
					'customer' => self::CUSTOMER,
				)
			)
		);
		$order = $this->shopper_order();
		$this->pay_and_fail( $order );

		$this->processor( $this->inline() )->process( $order, self::TOKEN );

		$sent = array_values( array_unique( $this->keys_sent() ) );
		$this->assertCount( 1, $sent );
		$customers = $this->customers_sent();
		$this->assertSame( self::details(), end( $customers ) );
		$this->assertSame( self::CUSTOMER, $this->user_meta[ self::SHOPPER ][ self::CUSTOMER_KEY ] );
	}

	public function testADeclineStillSavesTheId(): void {
		$this->api->json(
			'POST /payments',
			self::payment_json(
				array(
					'status'   => 'failed',
					'customer' => self::CUSTOMER,
				)
			)
		);

		try {
			$this->processor( $this->inline() )->process( $this->shopper_order(), self::TOKEN );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( self::CUSTOMER, $this->user_meta[ self::SHOPPER ][ self::CUSTOMER_KEY ] );
		}
	}

	public function testTheSameTokenAfterTheIdWasSavedAsksForTheCardAgain(): void {
		$this->api->json(
			'POST /payments',
			self::payment_json(
				array(
					'status'   => 'failed',
					'customer' => self::CUSTOMER,
				)
			)
		);
		$this->api->error( 'POST /payments', 409, 'invalid_request_error', 'idempotency_key_reused' );
		$order = $this->shopper_order();
		try {
			$this->processor( $this->inline() )->process( $order, self::TOKEN );
		} catch ( PaymentException $e ) {
			$this->assertNotSame( '', $e->getMessage() );
		}

		try {
			$this->processor( $this->inline() )->process( $order, self::TOKEN );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'Please enter your card details again.', $e->getMessage() );
		}
		$this->assertSame( '', $order->get_meta( OrderMeta::PENDING_REQUEST ), 'Nothing is left to replay.' );
	}

	// The order lock outlasts the slowest request.

	public function testTheOrderLockOutlastsTheClientsWorstCase(): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );
		$before = time();

		$this->processor()->process( $this->order() );

		$insert = $this->wpdb->calls[0];
		$this->assertSame( array( 'insert', OrderLock::OPTION_PREFIX . '42' ), array( $insert[0], $insert[1] ) );
		$worst = \Routable\Woo\Api\ClientFactory::TIMEOUT * ( \Routable\Woo\Api\ClientFactory::MAX_RETRIES + 1 );
		$this->assertGreaterThanOrEqual( $before + PaymentProcessor::LOCK_TTL, (int) $insert[2] );
		$this->assertGreaterThanOrEqual( $worst, PaymentProcessor::LOCK_TTL );
	}

	public function testTheOrderLockOutlastsTheMostCallsOneAttemptMakes(): void {
		// A lost card fields request the API now refuses, then the shop on redirect: the replay, the refresh of the
		// open hosted payment, its cancel (the total changed), a create whose saved customer is gone, one whose new
		// customer is refused, one whose details with none kept are refused, one as a guest whose key was used, and the
		// create again.
		$this->user_meta[ self::SHOPPER ][ self::CUSTOMER_KEY ] = self::CUSTOMER;
		$this->api->server_error( 'POST /payments' )->server_error( 'POST /payments' )->server_error( 'POST /payments' );
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'card_token_expired' );
		$this->api->error( 'POST /payments', 404, 'invalid_request_error', 'customer_not_found', 'customer.id' );
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'invalid_name', 'customer.name' );
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'invalid_email', 'customer.email' );
		$this->api->error( 'POST /payments', 409, 'invalid_request_error', 'idempotency_key_reused' );
		$this->api->json( 'POST /payments', self::hosted( array( 'id' => 'pay_3' ) ), 201 );
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$this->api->json( 'POST /payments/pay_1/cancel', self::payment_json( array( 'status' => 'canceled' ) ), 202 );
		$order = $this->shopper_order();
		$order->update_meta_data( OrderMeta::PAYMENT_ID, 'pay_1' );
		$order->update_meta_data( OrderMeta::PAYMENT_STATUS, 'requires_payment_method' );
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, '3999:EUR' );
		$order->update_meta_data( OrderMeta::INTEGRATION, 'redirect' );
		$this->pay_and_fail( $order );
		$sent = count( $this->api->requests );

		$this->processor()->process( $order );

		$calls = count( $this->api->requests ) - $sent;
		$this->assertSame( PaymentProcessor::MAX_CALLS, $calls );
		$this->assertSame( 'pay_3', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertGreaterThanOrEqual( $calls * \Routable\Woo\Api\ClientFactory::WORST_CASE_SECONDS, PaymentProcessor::LOCK_TTL );
	}

	// Lost answers (inline): the request is saved first and replayed with the same key and token, never re-made.

	private const NEW_TOKEN = 'otok_zyxwvutsrqponmlkjihgfedc';

	private const KEY = 'woo-a1b2c3d4e5f6-42-' . self::TOKEN;

	/**
	 * The pending request saved on the order.
	 *
	 * @param \WC_Order $order The order.
	 * @return array<string, mixed>
	 */
	private static function pending( \WC_Order $order ): array {
		$pending = json_decode( (string) $order->get_meta( OrderMeta::PENDING_REQUEST ), true );

		return is_array( $pending ) ? $pending : array();
	}

	/**
	 * Pays inline and expects the customer's "could not be processed".
	 *
	 * @param \WC_Order $order The order.
	 * @param string    $token The token.
	 */
	private function pay_and_fail( \WC_Order $order, string $token = self::TOKEN ): void {
		try {
			$this->processor( $this->inline() )->process( $order, $token );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'Your payment could not be processed. Please try again.', $e->getMessage() );
		}
	}

	public function testInlineSavesTheRequestOnTheOrderBeforeTheCall(): void {
		$order = $this->order();
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$saves_at_call = -1;
		$this->api->on_send(
			function () use ( $order, &$saves_at_call ): void {
				$saves_at_call = self::pending( $order ) === array() ? -1 : $order->get_save_count();
			}
		);

		$this->processor( $this->inline() )->process( $order, self::TOKEN );

		$this->assertGreaterThanOrEqual( 1, $saves_at_call, 'The request was saved before it was sent.' );
		$this->assertSame( '', $order->get_meta( OrderMeta::PENDING_REQUEST ), 'An answer clears it.' );
	}

	public function testATimeoutKeepsTheRequestAndTheNextAttemptReplaysIt(): void {
		$this->api->unreachable( 'POST /payments' )->unreachable( 'POST /payments' )->unreachable( 'POST /payments' );
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order();

		$this->pay_and_fail( $order );

		$pending = self::pending( $order );
		$this->assertSame( self::KEY, $pending['key'] );
		$this->assertSame( self::TOKEN, $pending['params']['card_token'] );
		$this->assertSame( '', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertStringNotContainsString( self::TOKEN, $this->log_text() );

		$result = $this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );

		$creates = $this->creates();
		$this->assertCount( 4, $creates );
		$this->assertSame( self::KEY, $creates[3]->header( 'Idempotency-Key' ) );
		$this->assertSame( self::TOKEN, self::body( $creates[3] )['card_token'] );
		foreach ( $creates as $create ) {
			$this->assertStringNotContainsString( self::NEW_TOKEN, (string) $create->body );
		}
		$this->assertSame( $order->get_checkout_order_received_url(), $result['redirect'] );
		$this->assertTrue( $order->is_paid() );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( self::KEY, $order->get_meta( OrderMeta::IDEMPOTENCY_KEY ) );
		$this->assertSame( '', $order->get_meta( OrderMeta::PENDING_REQUEST ) );
	}

	public function testA5xxAfterRetriesKeepsTheRequestAndAProcessingReplayIsNotPaidTwice(): void {
		$this->api->server_error( 'POST /payments' )->server_error( 'POST /payments' )->server_error( 'POST /payments' );
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'processing' ) ), 202 );
		$order = $this->order();

		$this->pay_and_fail( $order );
		$this->assertCount( 3, $this->creates() );
		$this->assertSame( self::KEY, self::pending( $order )['key'] );

		$result = $this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );

		$this->assertCount( 4, $this->creates() );
		$this->assertSame( self::KEY, $this->last_header( 'idempotency-key' ) );
		$this->assertSame( self::RETURN_URL, $result['redirect'] );
		$this->assertSame( 'processing', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );

		// While it's processing, no further payment is made.
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'processing' ) ) );
		$this->expectExceptionMessage( 'A payment for this order is still in progress.' );
		$this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );
	}

	public function testAnAbortMidCallLeavesTheRequestForTheNextAttempt(): void {
		// PHP's max_execution_time ends the request with a fatal error: nothing after the call runs.
		$this->api->throws( 'POST /payments', new \Error( 'Maximum execution time of 30 seconds exceeded' ) );
		$this->api->json(
			'POST /payments',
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
		$order = $this->order();

		try {
			$this->processor( $this->inline() )->process( $order, self::TOKEN );
			$this->fail( 'No abort.' );
		} catch ( \Error $e ) {
			$this->assertStringContainsString( 'Maximum execution time', $e->getMessage() );
		}
		$this->assertSame( self::KEY, self::pending( $order )['key'] );
		$this->assertGreaterThanOrEqual( 1, $order->get_save_count() );

		$result = $this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );

		$this->assertCount( 2, $this->creates() );
		$this->assertSame( self::KEY, $this->last_header( 'idempotency-key' ) );
		$this->assertSame( 'https://acs.example/3ds', $result['redirect'] );
	}

	public function testAReplayStillUnansweredMakesNoNewPayment(): void {
		$this->api->server_error( 'POST /payments' );
		$order = $this->order();
		$this->pay_and_fail( $order );

		$this->pay_and_fail( $order, self::NEW_TOKEN );

		foreach ( $this->creates() as $create ) {
			$this->assertSame( self::KEY, $create->header( 'Idempotency-Key' ) );
		}
		$this->assertSame( self::KEY, self::pending( $order )['key'] );
	}

	public function testAReplayTheApiRefusesClearsItAndPaysWithTheNewToken(): void {
		$this->api->server_error( 'POST /payments' )->server_error( 'POST /payments' )->server_error( 'POST /payments' );
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'card_token_expired' );
		$this->api->json( 'POST /payments', self::payment_json( self::SECOND_PAID ) );
		$order = $this->order();
		$this->pay_and_fail( $order );

		$this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );

		$creates = $this->creates();
		$this->assertCount( 5, $creates );
		$this->assertSame( self::KEY, $creates[3]->header( 'Idempotency-Key' ) );
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-' . self::NEW_TOKEN, $creates[4]->header( 'Idempotency-Key' ) );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertTrue( $order->is_paid() );
		$this->assertSame( '', $order->get_meta( OrderMeta::PENDING_REQUEST ) );
	}

	public function testAReplayThatWasDeclinedLetsTheNewTokenPay(): void {
		$this->api->server_error( 'POST /payments' )->server_error( 'POST /payments' )->server_error( 'POST /payments' );
		$this->api->json( 'POST /payments', self::payment_json( self::declined() ) );
		$this->api->json( 'POST /payments', self::payment_json( self::SECOND_PAID ) );
		$order = $this->order();
		$this->pay_and_fail( $order );

		$this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );

		$this->assertCount( 5, $this->creates() );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertTrue( $order->is_paid() );
	}

	public function testAReplayRunsEvenWhenTheShopSwitchedToRedirect(): void {
		$this->api->server_error( 'POST /payments' )->server_error( 'POST /payments' )->server_error( 'POST /payments' );
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order();
		$this->pay_and_fail( $order );

		$result = $this->processor()->process( $order );

		$this->assertSame( self::KEY, $this->last_header( 'idempotency-key' ) );
		$this->assertSame( $order->get_checkout_order_received_url(), $result['redirect'] );
		$this->assertTrue( $order->is_paid() );
	}

	public function testAnUnreadablePendingRequestIsDroppedAndLogged(): void {
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order();
		$order->update_meta_data( OrderMeta::PENDING_REQUEST, '{"key":"woo-x","params":{"amount":"12"}}' );

		$this->processor( $this->inline() )->process( $order, self::TOKEN );

		$this->assertCount( 1, $this->creates() );
		$this->assertSame( self::KEY, $this->last_header( 'idempotency-key' ) );
		$this->assertSame( 'error', $this->logged[0][0] );
		$this->assertStringContainsString( 'Unreadable pending card fields payment dropped.', $this->logged[0][1] );
	}

	public function testAPendingRequestOnAPaidOrderIsDroppedWithoutACall(): void {
		$order = $this->order_with_payment( 'pay_1', 'succeeded' );
		$order->payment_complete( 'pay_1' );
		$order->update_meta_data( OrderMeta::PENDING_REQUEST, '{"key":"woo-x","params":{}}' );

		try {
			$this->processor( $this->inline() )->process( $order, self::TOKEN );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'This order is paid already.', $e->getMessage() );
		}

		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( '', $order->get_meta( OrderMeta::PENDING_REQUEST ) );
	}

	public function testAReplayKeepsTheItemsAndTheirOrder(): void {
		$this->api->server_error( 'POST /payments' )->server_error( 'POST /payments' )->server_error( 'POST /payments' );
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order_with_lines();
		$this->pay_and_fail( $order );
		$first = (string) $this->creates()[0]->body;

		$this->processor( $this->inline( array( Options::ROUTING_PROFILE => 'rp_1' ) ) )->process( $order, self::NEW_TOKEN );

		$this->assertSame( $first, (string) $this->creates()[3]->body );
	}

	public function testARefusedFirstCallLeavesNothingPending(): void {
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'card_token_used' );
		$order = $this->order();

		try {
			$this->processor( $this->inline() )->process( $order, self::TOKEN );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'Please enter your card details again.', $e->getMessage() );
		}

		$this->assertSame( '', $order->get_meta( OrderMeta::PENDING_REQUEST ) );
	}

	// A lost answer replayed after the order's total changed: the replay never pays the new total.

	/** The order's total after the customer changed it (the same pending order, recalculated). */
	private const NEW_TOTAL = '74.99';

	/**
	 * Loses the first card fields answer (3 × 5xx) on a 49.99 order, then changes its total to 74.99.
	 *
	 * @param array<string, mixed> ...$answers The next creates' payments (the replay first).
	 */
	private function lost_then_total_changed( array ...$answers ): \WC_Order {
		$this->api->server_error( 'POST /payments' )->server_error( 'POST /payments' )->server_error( 'POST /payments' );
		foreach ( $answers as $answer ) {
			$this->api->json( 'POST /payments', $answer );
		}
		$order = $this->order();
		$this->pay_and_fail( $order );
		$order->set_total( self::NEW_TOTAL );

		return $order;
	}

	/**
	 * The order's notes, joined.
	 *
	 * @param \WC_Order $order The order.
	 */
	private static function notes( \WC_Order $order ): string {
		return implode( "\n", array_column( $order->get_added_notes(), 'note' ) );
	}

	public function testThePendingRequestCarriesTheOrdersFingerprint(): void {
		$this->api->unreachable( 'POST /payments' )->unreachable( 'POST /payments' )->unreachable( 'POST /payments' );
		$order = $this->order();

		$this->pay_and_fail( $order );

		$this->assertSame( '4999:EUR', self::pending( $order )['fingerprint'] );
	}

	public function testAReplayForAnOldTotalThatSucceededIsNotedForARefundAndTheNewTokenPays(): void {
		$order = $this->lost_then_total_changed(
			self::payment_json( array( 'status' => 'succeeded' ) ),
			self::payment_json( self::SECOND_PAID + array( 'amount' => 7499 ) )
		);

		$result = $this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );

		$creates = $this->creates();
		$this->assertCount( 5, $creates );
		$this->assertSame( self::KEY, $creates[3]->header( 'Idempotency-Key' ) );
		$this->assertSame( 4999, self::body( $creates[3] )['amount'] );
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-' . self::NEW_TOKEN, $creates[4]->header( 'Idempotency-Key' ) );
		$this->assertSame( 7499, self::body( $creates[4] )['amount'] );
		$this->assertSame( $order->get_checkout_order_received_url(), $result['redirect'] );
		$this->assertSame( 1, $order->get_payment_complete_count() );
		$this->assertSame( 'pay_2', $order->get_transaction_id() );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertContains( 'pay_1', StatusSync::canceled( $order ) );
		$this->assertStringContainsString( 'Refund pay_1 in your Routable dashboard.', self::notes( $order ) );
		$this->assertSame( '', $order->get_meta( OrderMeta::PENDING_REQUEST ) );
	}

	#[DataProvider( 'in_progress' )]
	public function testAReplayForAnOldTotalStillInProgressRefusesWithoutANewPayment( string $status ): void {
		$order = $this->lost_then_total_changed( self::payment_json( array( 'status' => $status ) ) );

		try {
			$this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'An earlier payment for this order is still open. Please try again in about 30 minutes.', $e->getMessage() );
		}

		$this->assertCount( 4, $this->creates() );
		$this->assertFalse( $order->is_paid() );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( $status, $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$this->assertSame( '4999:EUR', $order->get_meta( OrderMeta::PAYMENT_FINGERPRINT ) );
		$this->assertSame( '', $order->get_meta( OrderMeta::PENDING_REQUEST ) );
	}

	/**
	 * A replayed old total's 3-D Secure next_action URL.
	 *
	 * @return iterable<string, array{string}>
	 */
	public static function unusable_action_urls(): iterable {
		yield 'not https' => array( 'http://acs.example/3ds' );
		yield 'script' => array( 'javascript:alert(1)' );
	}

	#[DataProvider( 'unusable_action_urls' )]
	public function testAReplayForAnOldTotalAskingFor3dsWithoutAnHttpsUrlRefuses( string $url ): void {
		$order = $this->lost_then_total_changed(
			self::payment_json(
				array(
					'status'      => 'requires_action',
					'next_action' => array(
						'type'       => 'three_d_secure',
						'url'        => $url,
						'expires_at' => '2026-11-05T10:15:00Z',
					),
				)
			)
		);

		try {
			$this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'An earlier payment for this order is still open. Please try again in about 30 minutes.', $e->getMessage() );
		}
		$this->assertCount( 4, $this->creates() );
	}

	public function testAReplayForAnOldTotalAskingFor3dsSendsTheCustomerToFinishIt(): void {
		$order = $this->lost_then_total_changed(
			self::payment_json(
				array(
					'status'      => 'requires_action',
					'next_action' => array(
						'type'       => 'three_d_secure',
						'url'        => 'https://acs.example/3ds?old=1',
						'expires_at' => '2026-11-05T10:15:00Z',
					),
				)
			)
		);

		$result = $this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );

		$this->assertSame( 'https://acs.example/3ds?old=1', $result['redirect'] );
		$this->assertCount( 4, $this->creates() );
		$this->assertFalse( $order->is_paid() );
		$this->assertSame( 'pay_1', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( 'requires_action', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$this->assertSame( '4999:EUR', $order->get_meta( OrderMeta::PAYMENT_FINGERPRINT ) );
		$this->assertSame( '', $order->get_meta( OrderMeta::PENDING_REQUEST ) );
		$this->assertStringNotContainsString( 'acs.example', $this->log_text() );
	}

	public function testAnOldTotal3dsFinishedLaterIsLetGoAndTheOrderCanBePaid(): void {
		$order = $this->lost_then_total_changed(
			self::payment_json(
				array(
					'status'      => 'requires_action',
					'next_action' => array(
						'type'       => 'three_d_secure',
						'url'        => 'https://acs.example/3ds',
						'expires_at' => '2026-11-05T10:15:00Z',
					),
				)
			),
			self::payment_json( self::SECOND_PAID + array( 'amount' => 7499 ) )
		);
		$this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$result = $this->processor( $this->inline() )->process( $order, 'otok_' . str_repeat( '3', 24 ) );

		$this->assertSame( $order->get_checkout_order_received_url(), $result['redirect'] );
		$this->assertSame( 'pay_2', $order->get_transaction_id() );
		$this->assertFalse( StatusSync::was_let_go( $order ) );
		$this->assertStringContainsString( 'Refund pay_1 in your Routable dashboard.', self::notes( $order ) );
	}

	public function testAnOldTotalPaymentThatSucceedsLaterIsNotedAndTheOrderCanBePaid(): void {
		$order = $this->lost_then_total_changed(
			self::payment_json( array( 'status' => 'processing' ) ),
			self::payment_json( self::SECOND_PAID + array( 'amount' => 7499 ) )
		);
		try {
			$this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );
		} catch ( PaymentException ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Refused, as the test above checks.
		}
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$third = 'otok_' . str_repeat( '3', 24 );

		$result = $this->processor( $this->inline() )->process( $order, $third );

		$this->assertSame( $order->get_checkout_order_received_url(), $result['redirect'] );
		$this->assertSame( 1, $order->get_payment_complete_count() );
		$this->assertSame( 'pay_2', $order->get_transaction_id() );
		$this->assertContains( 'pay_1', StatusSync::canceled( $order ) );
		$this->assertStringContainsString( 'Refund pay_1 in your Routable dashboard.', self::notes( $order ) );
	}

	public function testAReplayForAnOldTotalThatWasDeclinedLetsTheNewTokenPay(): void {
		$order = $this->lost_then_total_changed(
			self::payment_json( self::declined() ),
			self::payment_json( self::SECOND_PAID + array( 'amount' => 7499 ) )
		);

		$this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );

		$this->assertCount( 5, $this->creates() );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( 1, $order->get_payment_complete_count() );
		$this->assertStringNotContainsString( 'failed', self::notes( $order ) );
		$this->assertStringNotContainsString( 'Refund', self::notes( $order ) );
	}

	public function testAReplayForTheSameTotalStillPaysTheOrder(): void {
		$this->api->server_error( 'POST /payments' )->server_error( 'POST /payments' )->server_error( 'POST /payments' );
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order();
		$this->pay_and_fail( $order );

		$this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );

		$this->assertCount( 4, $this->creates() );
		$this->assertSame( 'pay_1', $order->get_transaction_id() );
		$this->assertStringNotContainsString( 'Refund', self::notes( $order ) );
	}

	public function testAPendingRequestSavedWithoutAFingerprintIsComparedByItsAmount(): void {
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order  = $this->order( 42, self::NEW_TOTAL );
		$params = array(
			'amount'      => 4999,
			'currency'    => 'EUR',
			'card_token'  => self::TOKEN,
			'return_url'  => self::RETURN_URL,
			'sync'        => true,
			'description' => 'Order 42',
			'metadata'    => array( 'woo_order_id' => '42' ),
		);
		$order->update_meta_data(
			OrderMeta::PENDING_REQUEST,
			(string) json_encode(
				array(
					'key'    => self::KEY,
					'params' => $params,
				)
			)
		);

		try {
			$this->processor( $this->inline() )->process( $order, self::NEW_TOKEN );
		} catch ( PaymentException ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Whatever the new token does, the old payment never pays.
		}

		$this->assertSame( 0, $order->get_payment_complete_count() );
		$this->assertStringContainsString( 'Refund pay_1 in your Routable dashboard.', self::notes( $order ) );
	}

	public function testAnApiErrorInACheckoutNamesTheOrder(): void {
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'invalid_amount' );

		try {
			$this->processor()->process( $this->order() );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertStringContainsString( 'order_id=42 event=api_error', $this->log_text() );
		}
	}

	public function testACheckoutLogsOneTraceAndNothingItMustNotWithEverySwitchOn(): void {
		$options = $this->inline(
			array(
				Options::DEBUG_LOG     => 'yes',
				Options::LOG_REQUESTS  => 'yes',
				Options::LOG_RESPONSES => 'yes',
				Options::LOG_WEBHOOKS  => 'yes',
			)
		);
		$this->api->json(
			'POST /payments',
			self::payment_json(
				array(
					'status'        => 'requires_action',
					'next_action'   => array(
						'type'       => 'redirect',
						'url'        => 'https://3ds.example/challenge/abc',
						'expires_at' => '2026-11-05T10:30:00Z',
					),
					'client_secret' => 'cs_secret',
					'customer'      => 'cus_1',
					'email'         => 'ada@example.com',
				)
			)
		);

		$this->processor( $options )->process( $this->order(), self::TOKEN );

		$api_lines = array_filter( array_column( $this->logged, 1 ), static fn ( string $line ): bool => str_starts_with( $line, 'API ' ) );
		$this->assertCount( 2, $api_lines );
		foreach ( $api_lines as $line ) {
			$this->assertStringContainsString( 'order_id=42', $line );
		}
		$this->assertStringContainsString( 'trace=' . \Routable\Woo\Support\LogContext::trace(), $this->log_text() );
		foreach ( array( self::TOKEN, 'https://', 'cs_secret', 'ada@example.com', self::INSTALL, 'Order 42', 'shop.example', 'woo_site' ) as $forbidden ) {
			$this->assertStringNotContainsString( $forbidden, $this->log_text() );
		}
	}
}
