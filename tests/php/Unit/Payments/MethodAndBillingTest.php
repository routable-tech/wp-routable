<?php
/**
 * Tests for what a payment is made with: the method the shopper picked at checkout (payment_method), and the order's
 * billing address.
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

final class MethodAndBillingTest extends PaymentsTestCase {

	private const TOKEN = 'otok_abcdefghijklmnopqrstuvwx';

	private const CHECKOUT_URL = 'https://pay.example.com/p/pay_1#cs_secret';

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'add_query_arg' )->alias(
			static function ( array $args, string $url ): string {
				return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $args );
			}
		);
		Functions\when( 'determine_locale' )->justReturn( 'en_US' );
		Functions\when( 'wc_get_checkout_url' )->justReturn( 'https://shop.example/checkout/' );
		Functions\when( 'WC' )->alias(
			function () {
				$cart = \Mockery::mock( 'WC_Cart' );
				$cart->shouldReceive( 'is_empty' )->andReturn( false );
				return (object) array( 'cart' => $cart );
			}
		);
	}

	private function processor( ?Options $options = null ): PaymentProcessor {
		$options = $options ?? $this->options();
		$clients = $this->clients( $options );
		$logger  = $this->logger( $options );

		return new PaymentProcessor( $options, $clients, new OrderLock(), new StatusSync( $clients, new OrderLock(), $logger ), new ReturnPage( new Services( $this->api ) ), $logger, new Customers( $options ) );
	}

	/**
	 * A hosted payment's answer.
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
					'expires_at' => '2026-10-11T10:00:00Z',
				),
			)
		);
	}

	/**
	 * An order with these billing fields.
	 *
	 * @param array<string, string> $billing Field => value, as WooCommerce names them (address_1, postcode).
	 */
	private function billed( array $billing ): \WC_Order {
		$order = $this->order();
		foreach ( $billing as $field => $value ) {
			$order->{'set_billing_' . $field}( $value );
		}

		return $order;
	}

	// The chosen method.

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function methods(): iterable {
		foreach ( array( 'card', 'paypal', 'klarna', 'ideal', 'bancontact', 'p24', 'trustly' ) as $method ) {
			yield $method => array( $method );
		}
	}

	#[DataProvider( 'methods' )]
	public function testTheChosenMethodIsSent( string $method ): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );
		$order = $this->order();

		$result = $this->processor()->process( $order, '', $method );

		$this->assertSame( self::CHECKOUT_URL, $result['redirect'] );
		$this->assertSame( $method, $this->last_body()['payment_method'] );
		$this->assertSame( $method, $order->get_meta( OrderMeta::METHOD ) );
	}

	public function testNoMethodSendsNone(): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );
		$order = $this->order();

		$this->processor()->process( $order );

		$this->assertArrayNotHasKey( 'payment_method', $this->last_body() );
		$this->assertSame( '', $order->get_meta( OrderMeta::METHOD ) );
	}

	/**
	 * An order whose open hosted payment was made with a method.
	 *
	 * @param string $method The method it was made with ('' for none).
	 */
	private function open_with( string $method ): \WC_Order {
		$order = $this->order_with_payment();
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, '4999:EUR' );
		$order->update_meta_data( OrderMeta::ATTEMPT, '1' );
		$order->update_meta_data( OrderMeta::INTEGRATION, 'redirect' );
		$order->update_meta_data( OrderMeta::METHOD, $method );

		return $order;
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function sameMethods(): iterable {
		yield 'the same method' => array( 'paypal' );
		yield 'none, as before' => array( '' );
	}

	#[DataProvider( 'sameMethods' )]
	public function testTheSameMethodReusesTheOpenPayment( string $method ): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$this->api->json( 'POST /payments', self::hosted(), 201 );
		$order = $this->open_with( $method );

		$this->processor()->process( $order, '', $method );

		$this->assertSame( 'woo-a1b2c3d4e5f6-42-r1', $this->last_header( 'idempotency-key' ) );
		$this->assertSame( '', $order->get_meta( OrderMeta::CANCELED_PAYMENTS ) );
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function changedMethods(): iterable {
		yield 'PayPal, then Klarna' => array( 'paypal', 'klarna' );
		yield 'PayPal, then card' => array( 'paypal', 'card' );
		yield 'none, then PayPal (the mode changed)' => array( '', 'paypal' );
		yield 'card, then none' => array( 'card', '' );
	}

	#[DataProvider( 'changedMethods' )]
	public function testAnotherMethodCancelsTheOpenPaymentAndMakesANewOne( string $before, string $now ): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$this->api->json( 'POST /payments/pay_1/cancel', self::payment_json( array( 'status' => 'canceled' ) ), 202 );
		$this->api->json( 'POST /payments', self::hosted( array( 'id' => 'pay_2' ) ), 201 );
		$order = $this->open_with( $before );

		$this->processor()->process( $order, '', $now );

		$this->assertStringEndsWith( '/v1/payments/pay_1/cancel', $this->api->requests[1]->url );
		$this->assertSame( 'woo-a1b2c3d4e5f6-42-r2', $this->last_header( 'idempotency-key' ) );
		$this->assertSame( 'pay_2', $order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( $now, $order->get_meta( OrderMeta::METHOD ) );
		if ( '' === $now ) {
			$this->assertArrayNotHasKey( 'payment_method', $this->last_body() );
		} else {
			$this->assertSame( $now, $this->last_body()['payment_method'] );
		}
	}

	public function testAnOrderFromBeforeMethodsWithNoneReusesItsPayment(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json() );
		$this->api->json( 'POST /payments', self::hosted(), 201 );
		$order = $this->order_with_payment();
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, '4999:EUR' );
		$order->update_meta_data( OrderMeta::ATTEMPT, '1' );
		$order->update_meta_data( OrderMeta::INTEGRATION, 'redirect' );

		$this->processor()->process( $order );

		$this->assertSame( '', $order->get_meta( OrderMeta::CANCELED_PAYMENTS ) );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function unavailable(): iterable {
		yield 'no MID runs it' => array( 'payment_method_unavailable' );
	}

	#[DataProvider( 'unavailable' )]
	public function testAMethodThatIsntSetUpAsksForAnother( string $code ): void {
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', $code, 'payment_method' );
		$order = $this->order();

		try {
			$this->processor()->process( $order, '', 'trustly' );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( "This payment method isn't available right now. Please choose another.", $e->getMessage() );
		}
		$this->assertStringContainsString( $code, $this->log_text() );
		$this->assertSame( '', $order->get_meta( OrderMeta::PAYMENT_ID ) );
	}

	public function testAnotherRefusalIsStillTheShortMessage(): void {
		$this->api->error( 'POST /payments', 422, 'invalid_request_error', 'payment_method_cant_hold', 'payment_method' );

		try {
			$this->processor()->process( $this->order(), '', 'ideal' );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertSame( 'Your payment could not be started. Please try again.', $e->getMessage() );
		}
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function methodsBesidesCard(): iterable {
		foreach ( array( 'paypal', 'klarna', 'ideal', 'bancontact', 'p24', 'trustly' ) as $method ) {
			yield $method => array( $method );
		}
	}

	#[DataProvider( 'methodsBesidesCard' )]
	public function testAMethodBesidesCardRedirectsEvenWhenCardsAreInline( string $method ): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );
		$order = $this->order();

		$result = $this->processor( $this->options( array( Options::INTEGRATION => 'inline' ) ) )->process( $order, '', $method );

		$this->assertSame( self::CHECKOUT_URL, $result['redirect'] );
		$this->assertSame( $method, $this->last_body()['payment_method'] );
		$this->assertArrayNotHasKey( 'card_token', $this->last_body() );
		$this->assertSame( 'redirect', $order->get_meta( OrderMeta::INTEGRATION ) );
	}

	public function testInlineSendsNoMethod(): void {
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->processor( $this->options( array( Options::INTEGRATION => 'inline' ) ) )->process( $this->order(), self::TOKEN, 'card' );

		$this->assertArrayNotHasKey( 'payment_method', $this->last_body() );
		$this->assertSame( self::TOKEN, $this->last_body()['card_token'] );
	}

	// The billing address.

	/**
	 * @return iterable<string, array{array<string, string>, array<string, string>|null}>
	 */
	public static function addresses(): iterable {
		$full = array(
			'address_1' => 'Keizersgracht 1',
			'address_2' => '2nd floor',
			'city'      => 'Amsterdam',
			'state'     => 'NH',
			'postcode'  => '1015 CJ',
			'country'   => 'NL',
		);
		yield 'every field' => array(
			$full,
			array(
				'line1'       => 'Keizersgracht 1',
				'line2'       => '2nd floor',
				'city'        => 'Amsterdam',
				'region'      => 'NH',
				'postal_code' => '1015 CJ',
				'country'     => 'NL',
			),
		);
		yield 'a country only (the shop asks nothing else)' => array( array( 'country' => 'DE' ), array( 'country' => 'DE' ) );
		yield 'no second line or state' => array(
			array(
				'address_1' => '1 Main St',
				'city'      => 'London',
				'postcode'  => 'SW1A 1AA',
				'country'   => 'GB',
			),
			array(
				'line1'       => '1 Main St',
				'city'        => 'London',
				'postal_code' => 'SW1A 1AA',
				'country'     => 'GB',
			),
		);
		yield 'empty fields are left out' => array(
			array(
				'address_1' => '',
				'address_2' => '   ',
				'city'      => 'Berlin',
				'state'     => '',
				'postcode'  => '',
				'country'   => 'DE',
			),
			array(
				'city'    => 'Berlin',
				'country' => 'DE',
			),
		);
		yield 'trimmed' => array(
			array(
				'city'    => '  Paris ',
				'country' => ' FR ',
			),
			array(
				'city'    => 'Paris',
				'country' => 'FR',
			),
		);
		yield 'a country in lower case' => array( array( 'country' => 'nl' ), array( 'country' => 'NL' ) );
		yield 'no country: nothing sent' => array(
			array(
				'address_1' => 'Keizersgracht 1',
				'city'      => 'Amsterdam',
			),
			null,
		);
		yield 'nothing at all' => array( array(), null );
		yield 'a country that is not a code: nothing sent' => array(
			array(
				'country' => 'Netherlands',
				'city'    => 'Amsterdam',
			),
			null,
		);
		yield 'too long: cut to what the API takes' => array(
			array(
				'address_1' => str_repeat( 'a', 250 ),
				'city'      => str_repeat( 'ü', 120 ),
				'postcode'  => str_repeat( '1', 30 ),
				'country'   => 'NL',
			),
			array(
				'line1'       => str_repeat( 'a', 200 ),
				'city'        => str_repeat( 'ü', 100 ),
				'postal_code' => str_repeat( '1', 20 ),
				'country'     => 'NL',
			),
		);
	}

	/**
	 * @param array<string, string>      $billing The order's billing fields.
	 * @param array<string, string>|null $want    What's sent; null for no billing_address.
	 */
	#[DataProvider( 'addresses' )]
	public function testRedirectSendsTheBillingAddressWooHas( array $billing, ?array $want ): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );

		$this->processor()->process( $this->billed( $billing ) );

		$body = $this->last_body();
		if ( null === $want ) {
			$this->assertArrayNotHasKey( 'billing_address', $body );
			return;
		}
		$this->assertSame( $want, $body['billing_address'] );
	}

	/**
	 * @param array<string, string>      $billing The order's billing fields.
	 * @param array<string, string>|null $want    What's sent; null for no billing_address.
	 */
	#[DataProvider( 'addresses' )]
	public function testInlineSendsTheBillingAddressToo( array $billing, ?array $want ): void {
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->processor( $this->options( array( Options::INTEGRATION => 'inline' ) ) )->process( $this->billed( $billing ), self::TOKEN );

		$body = $this->last_body();
		$this->assertSame( $want, $body['billing_address'] ?? null );
	}

	public function testALostCardFieldsAnswerIsReplayedWithItsBillingAddress(): void {
		$this->api->server_error( 'POST /payments' )->server_error( 'POST /payments' )->server_error( 'POST /payments' );
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order   = $this->billed(
			array(
				'city'    => 'Amsterdam',
				'country' => 'NL',
			)
		);
		$inline  = $this->options( array( Options::INTEGRATION => 'inline' ) );
		$address = array(
			'city'    => 'Amsterdam',
			'country' => 'NL',
		);

		try {
			$this->processor( $inline )->process( $order, self::TOKEN );
			$this->fail( 'No exception.' );
		} catch ( PaymentException $e ) {
			$this->assertNotSame( '', $e->getMessage() );
		}
		$pending = json_decode( (string) $order->get_meta( OrderMeta::PENDING_REQUEST ), true );
		$this->assertSame( $address, $pending['params']['billing_address'] );

		// The shopper changed the address since: the replay is the request as it was.
		$order->set_billing_city( 'Rotterdam' );
		$this->processor( $inline )->process( $order, 'otok_zyxwvutsrqponmlkjihgfedc' );

		$this->assertSame( $address, $this->last_body()['billing_address'] );
		$this->assertTrue( $order->is_paid() );
	}

	/**
	 * @return iterable<string, array{mixed}>
	 */
	public static function unreadableAddresses(): iterable {
		yield 'a string' => array( 'Keizersgracht 1' );
		yield 'no country' => array( array( 'city' => 'Amsterdam' ) );
		yield 'a number in it' => array(
			array(
				'city'    => 7,
				'country' => 'NL',
			),
		);
		yield 'an unknown field' => array(
			array(
				'street'  => 'x',
				'country' => 'NL',
			),
		);
	}

	/**
	 * @param mixed $address The saved billing_address.
	 */
	#[DataProvider( 'unreadableAddresses' )]
	public function testASavedRequestWithAnUnreadableAddressIsDropped( mixed $address ): void {
		$this->api->json( 'POST /payments', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$order = $this->order();
		$order->update_meta_data(
			OrderMeta::PENDING_REQUEST,
			(string) wp_json_encode(
				array(
					'key'         => 'woo-a1b2c3d4e5f6-42-' . self::TOKEN,
					'fingerprint' => '4999:EUR',
					'params'      => array(
						'amount'          => 4999,
						'currency'        => 'EUR',
						'card_token'      => self::TOKEN,
						'return_url'      => 'https://shop.example/?routable-return=42&key=wc_order_abc',
						'sync'            => true,
						'description'     => 'Order 42',
						'metadata'        => array( 'woo_order_id' => '42' ),
						'billing_address' => $address,
					),
				)
			)
		);

		$this->processor( $this->options( array( Options::INTEGRATION => 'inline' ) ) )->process( $order, 'otok_zyxwvutsrqponmlkjihgfedc' );

		$this->assertSame( 'otok_zyxwvutsrqponmlkjihgfedc', $this->last_body()['card_token'] );
		$this->assertStringContainsString( 'Unreadable pending card fields payment dropped.', $this->log_text() );
	}

	public function testLogsNeverCarryTheStreetOrCity(): void {
		$this->api->json( 'POST /payments', self::hosted(), 201 );
		$options = $this->options(
			array(
				Options::DEBUG_LOG    => 'yes',
				Options::LOG_REQUESTS => 'yes',
			)
		);

		$this->processor( $options )->process(
			$this->billed(
				array(
					'address_1' => 'Keizersgracht 1',
					'city'      => 'Amsterdam',
					'country'   => 'NL',
				)
			)
		);

		$this->assertStringNotContainsString( 'Keizersgracht', $this->log_text() );
		$this->assertStringNotContainsString( 'Amsterdam', $this->log_text() );
	}
}
