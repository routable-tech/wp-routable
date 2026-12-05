<?php
/**
 * Webhook activity in the log: a summary with the switch on, never the raw body.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Rest;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Vendor\Routable\Webhook;
use Routable\Woo\Payments\OrderLock;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Rest\WebhookController;
use Routable\Woo\Services;
use Routable\Woo\Settings\Options;
use Routable\Woo\Support\LogContext;
use Routable\Woo\Tests\Unit\Payments\PaymentsTestCase;

final class WebhookLoggingTest extends PaymentsTestCase {

	private const SECRET = 'whsec_test_secret';

	private \WC_Order $order;

	protected function setUp(): void {
		parent::setUp();
		LogContext::reset();
		$this->save_settings( array( Options::LOG_WEBHOOKS => 'yes' ) );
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
	 * @param array<string, string> $override Settings to change.
	 */
	private function save_settings( array $override ): void {
		Functions\when( 'get_option' )->justReturn( $this->options( $override )->all() );
	}

	/**
	 * Delivers a body, signed unless a signature is given.
	 *
	 * @param string      $body      The raw body.
	 * @param string|null $signature The signature header.
	 */
	private function deliver( string $body, ?string $signature = null ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/routable/v1/webhook' );
		$request->set_body( $body );
		$time = time();
		$request->set_header( 'Webhook-Signature', $signature ?? 't=' . $time . ',v1=' . Webhook::computeSignature( $time, $body, self::SECRET ) );

		return ( new WebhookController( new Services( $this->api ) ) )->handle( $request );
	}

	/**
	 * A payment event's body.
	 *
	 * @param array<string, mixed> $payment  Payment fields.
	 * @param array<string, mixed> $override Event fields.
	 */
	private static function payment_event( array $payment = array(), array $override = array() ): string {
		return (string) json_encode( self::event_json( 'payment.succeeded', self::payment_json( $payment + array( 'status' => 'succeeded' ) ), $override ) );
	}

	/**
	 * The `event=` of every line, in order.
	 *
	 * @return list<string>
	 */
	private function events(): array {
		$events = array();
		foreach ( $this->logged as $line ) {
			if ( 1 === preg_match( '/ event=(webhook_\S+)/', $line[1], $match ) ) {
				$events[] = $match[1];
			}
		}

		return $events;
	}

	/**
	 * The line of an `event=`.
	 *
	 * @param string $event The event.
	 */
	private function line( string $event ): string {
		foreach ( $this->logged as $line ) {
			if ( str_contains( $line[1], ' event=' . $event ) ) {
				return $line[1];
			}
		}
		$this->fail( 'No line for ' . $event . ": \n" . $this->log_text() );
	}

	public function testAnAppliedEventLogsEachStepWithASummary(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->deliver( self::payment_event() );

		$this->assertSame( array( 'webhook_received', 'webhook_signature', 'webhook_outcome' ), $this->events() );
		$this->assertStringContainsString( 'result=valid', $this->line( 'webhook_signature' ) );
		$outcome = $this->line( 'webhook_outcome' );
		foreach ( array( 'event_id=evt_1', 'payment_id=pay_1', 'order_id=42', 'type=payment.succeeded', 'outcome=applied' ) as $field ) {
			$this->assertStringContainsString( $field, $outcome );
		}
		$this->assertStringContainsString( 'trace=' . LogContext::trace(), $outcome );
	}

	public function testARefundEventNamesTheRefundAndItsPayment(): void {
		$this->order->update_meta_data( OrderMeta::PAYMENT_ID, 'pay_1' );
		$this->api->json( 'GET /refunds/re_1', self::refund_json() );
		Functions\when( 'wc_get_orders' )->justReturn( array( $this->order ) );

		$this->deliver( (string) json_encode( self::event_json( 'refund.succeeded', self::refund_json() ) ) );

		$outcome = $this->line( 'webhook_outcome' );
		$this->assertStringContainsString( 'payment_id=pay_1 refund_id=re_1 event_id=evt_1', $outcome );
		$this->assertStringContainsString( 'outcome=applied', $outcome );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function bad_signatures(): iterable {
		yield 'garbage' => array( 'nonsense' );
		yield 'wrong secret' => array( 't=' . time() . ',v1=' . Webhook::computeSignature( time(), self::payment_event(), 'whsec_other' ) );
	}

	#[DataProvider( 'bad_signatures' )]
	public function testABadSignatureLogsTheResultAndNothingOfTheBody( string $signature ): void {
		$this->deliver( self::payment_event(), $signature );

		$this->assertSame( array( 'webhook_received', 'webhook_signature' ), $this->events() );
		$this->assertStringContainsString( 'result=invalid', $this->line( 'webhook_signature' ) );
		$this->assertStringNotContainsString( 'evt_1', $this->log_text() );
		$this->assertStringNotContainsString( 'pay_1', $this->log_text() );
	}

	public function testNoSavedSecretLogsAnInvalidResult(): void {
		$this->save_settings(
			array(
				Options::LOG_WEBHOOKS   => 'yes',
				Options::WEBHOOK_SECRET => '',
			)
		);

		$this->deliver( self::payment_event() );

		$this->assertStringContainsString( 'result=invalid reason=not_configured', $this->line( 'webhook_signature' ) );
	}

	/**
	 * @return iterable<string, array{string, callable(self): void, string}>
	 */
	public static function outcomes(): iterable {
		yield 'other environment' => array(
			self::payment_event( array(), array( 'livemode' => true ) ),
			static function (): void {},
			'outcome=ignored reason=other_environment',
		);
		yield 'other kind of event' => array(
			(string) json_encode(
				self::event_json(
					'customer.updated',
					array(
						'id'       => 'cus_1',
						'metadata' => array(
							'woo_order_id' => '42',
							'woo_site'     => 'https://shop.example/',
						),
					)
				)
			),
			static function (): void {},
			'outcome=ignored reason=other_type',
		);
		yield 'no order here' => array(
			self::payment_event(
				array(
					'metadata' => array(
						'woo_order_id' => '7',
						'woo_site'     => 'https://shop.example/',
					),
				)
			),
			static function (): void {},
			'outcome=ignored reason=no_order',
		);
		yield 'the API refused' => array(
			self::payment_event(),
			static function ( self $test ): void {
				$test->api->error( 'GET /payments/pay_1', 404, 'invalid_request_error', 'resource_missing' );
			},
			'outcome=ignored reason=api_refused',
		);
		yield 'the API is down' => array(
			self::payment_event(),
			static function ( self $test ): void {
				$test->api->error( 'GET /payments/pay_1', 503, 'api_error', 'unavailable' );
			},
			'outcome=retried reason=api_unavailable',
		);
		yield 'the order is busy' => array(
			self::payment_event(),
			static function ( self $test ): void {
				$test->wpdb->rows[ OrderLock::OPTION_PREFIX . OrderLock::STATUS . '42' ] = (string) ( time() + 30 );
				$test->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );
			},
			'outcome=retried reason=order_busy',
		);
		foreach ( self::left_alone() as $name => $case ) {
			yield $name => $case;
		}
	}

	/**
	 * Deliveries the API answers, where the order stays as it was.
	 *
	 * @return iterable<string, array{string, callable(self): void, string}>
	 */
	public static function left_alone(): iterable {
		$untracked = array(
			'id'       => 'pay_7',
			'metadata' => array(
				'woo_order_id' => '42',
				'woo_site'     => 'https://shop.example/',
			),
		);

		yield 'a refund of another payment' => array(
			(string) json_encode( self::event_json( 'refund.succeeded', self::refund_json() ) ),
			static function ( self $test ): void {
				$test->api->json( 'GET /refunds/re_1', self::refund_json( array( 'payment_id' => 'pay_9' ) ) );
			},
			'outcome=ignored reason=not_this_order',
		);
		yield 'an untracked payment the API says is another order\'s' => array(
			self::payment_event( $untracked ),
			static function ( self $test ) use ( $untracked ): void {
				$test->api->json(
					'GET /payments/pay_7',
					self::payment_json(
						array(
							'status'   => 'succeeded',
							'metadata' => array( 'woo_order_id' => '7' ),
						) + $untracked
					)
				);
			},
			'outcome=ignored reason=not_this_order',
		);
		yield 'an untracked payment that did not succeed' => array(
			self::payment_event( $untracked ),
			static function ( self $test ) use ( $untracked ): void {
				$test->api->json( 'GET /payments/pay_7', self::payment_json( array( 'status' => 'failed' ) + $untracked ) );
			},
			'outcome=ignored reason=not_succeeded',
		);
		yield 'an earlier payment that did not succeed' => array(
			self::payment_event( array( 'id' => 'pay_0' ) ),
			static function ( self $test ): void {
				$test->order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_0' );
				$test->api->json(
					'GET /payments/pay_0',
					self::payment_json(
						array(
							'id'     => 'pay_0',
							'status' => 'failed',
						)
					)
				);
			},
			'outcome=ignored reason=not_succeeded',
		);
	}

	/**
	 * @param string               $body     The delivery.
	 * @param callable(self): void $arrange  Sets up the API.
	 * @param string               $expected Text in the outcome line.
	 */
	#[DataProvider( 'left_alone' )]
	public function testAnEventLeftAloneNeverSaysApplied( string $body, callable $arrange, string $expected ): void {
		$this->save_settings(
			array(
				Options::LOG_WEBHOOKS => 'yes',
				Options::DEBUG_LOG    => 'yes',
			)
		);
		$arrange( $this );
		$paid = $this->order->get_payment_complete_count();

		$response = $this->deliver( $body );

		$this->assertStringContainsString( $expected, $this->line( 'webhook_outcome' ) );
		$this->assertStringNotContainsString( 'applied', $this->log_text() );
		$this->assertSame( $paid, $this->order->get_payment_complete_count() );
		$this->assertSame( 200, $response->get_status() );
		$this->assertContains( 'evt_1', explode( ',', (string) $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) ), 'It is still not run again.' );
	}

	public function testAnUntrackedPaymentThatPaysTheOrderSaysApplied(): void {
		$fields = array(
			'id'       => 'pay_7',
			'status'   => 'succeeded',
			'metadata' => array(
				'woo_order_id' => '42',
				'woo_site'     => 'https://shop.example/',
			),
		);
		$this->api->json( 'GET /payments/pay_7', self::payment_json( $fields ) );

		$this->deliver( self::payment_event( $fields ) );

		$this->assertStringContainsString( 'outcome=applied', $this->line( 'webhook_outcome' ) );
		$this->assertStringNotContainsString( 'reason=', $this->line( 'webhook_outcome' ) );
	}

	public function testAnUntrackedPaymentForAnotherTotalIsNotedSoItSaysApplied(): void {
		$fields = array(
			'id'       => 'pay_7',
			'status'   => 'succeeded',
			'amount'   => 3999,
			'metadata' => array(
				'woo_order_id' => '42',
				'woo_site'     => 'https://shop.example/',
			),
		);
		$this->api->json( 'GET /payments/pay_7', self::payment_json( $fields ) );

		$this->deliver( self::payment_event( $fields ) );

		$this->assertStringContainsString( 'outcome=applied', $this->line( 'webhook_outcome' ) );
	}

	/**
	 * @param string                $body     The delivery.
	 * @param callable(self): void  $arrange  Sets up the API.
	 * @param string                $expected Text in the outcome line.
	 */
	#[DataProvider( 'outcomes' )]
	public function testEachOutcomeIsLogged( string $body, callable $arrange, string $expected ): void {
		$arrange( $this );

		$this->deliver( $body );

		$this->assertSame( array( 'webhook_received', 'webhook_signature', 'webhook_outcome' ), $this->events() );
		$this->assertStringContainsString( $expected, $this->line( 'webhook_outcome' ) );
	}

	/**
	 * Signed deliveries that aren't this plugin's.
	 *
	 * @return iterable<string, array{string}>
	 */
	public static function not_ours(): iterable {
		yield 'a payment with no metadata' => array( self::payment_event( array( 'metadata' => array() ) ) );
		yield 'a payment with only the order' => array( self::payment_event( array( 'metadata' => array( 'woo_order_id' => '42' ) ) ) );
		yield 'a payment with only the site' => array( self::payment_event( array( 'metadata' => array( 'woo_site' => 'https://shop.example/' ) ) ) );
		yield 'a payment of another store' => array(
			self::payment_event(
				array(
					'metadata' => array(
						'woo_order_id' => '42',
						'woo_site'     => 'https://other.example/',
					),
				)
			),
		);
		yield 'of the other environment' => array( self::payment_event( array( 'metadata' => array() ), array( 'livemode' => true ) ) );
		yield 'another kind of event' => array( (string) json_encode( self::event_json( 'customer.updated', array( 'id' => 'cus_1' ) ) ) );
		yield 'a refund made elsewhere of a payment not here' => array( (string) json_encode( self::event_json( 'refund.succeeded', self::refund_json( array( 'metadata' => array() ) ) ) ) );
	}

	#[DataProvider( 'not_ours' )]
	public function testAnEventWithoutBothKeysLogsNothingWithEveryLogOn( string $body ): void {
		$this->save_settings(
			array(
				Options::LOG_WEBHOOKS  => 'yes',
				Options::LOG_REQUESTS  => 'yes',
				Options::LOG_RESPONSES => 'yes',
				Options::DEBUG_LOG     => 'yes',
			)
		);
		Functions\when( 'wc_get_orders' )->justReturn( array() );

		$response = $this->deliver( $body );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'received' => true ), $response->get_data() );
		$this->assertSame( array(), $this->logged );
		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( array(), $this->order->get_added_notes() );
		$this->assertFalse( $this->order->is_paid() );
	}

	public function testARefundMadeElsewhereOfAPaymentHereIsStillLogged(): void {
		$this->api->json( 'GET /refunds/re_1', self::refund_json( array( 'metadata' => array() ) ) );
		Functions\when( 'wc_get_orders' )->justReturn( array( $this->order ) );

		$this->deliver( (string) json_encode( self::event_json( 'refund.succeeded', self::refund_json( array( 'metadata' => array() ) ) ) ) );

		$this->assertSame( array( 'webhook_received', 'webhook_signature', 'webhook_outcome' ), $this->events() );
		$this->assertStringContainsString( 'outcome=applied', $this->line( 'webhook_outcome' ) );
	}

	public function testAnOrderNotFoundIsAWarningWithTheLogsOff(): void {
		$this->save_settings( array() );

		$response = $this->deliver(
			self::payment_event(
				array(
					'metadata' => array(
						'woo_order_id' => '7',
						'woo_site'     => 'https://shop.example/',
					),
				)
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $this->logged );
		$this->assertSame( 'warning', $this->logged[0][0] );
		foreach ( array( 'Webhook event names an order that could not be found.', 'order_id=7', 'payment_id=pay_1', 'event_id=evt_1' ) as $text ) {
			$this->assertStringContainsString( $text, $this->logged[0][1] );
		}
	}

	public function testADuplicateIsIgnored(): void {
		$this->order->update_meta_data( OrderMeta::HANDLED_EVENTS, 'evt_1' );

		$this->deliver( self::payment_event() );

		$this->assertStringContainsString( 'outcome=ignored reason=duplicate', $this->line( 'webhook_outcome' ) );
		$this->assertStringContainsString( 'order_id=42', $this->line( 'webhook_outcome' ) );
	}

	public function testTheSwitchOffLogsNoActivity(): void {
		$this->save_settings( array() );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->deliver( self::payment_event() );

		$this->assertSame( array(), $this->events() );
		$this->assertSame( array(), $this->logged );
	}

	public function testAnApiFailureUnderAWebhookCarriesTheEventAndOrderWithTheSwitchOff(): void {
		$this->save_settings( array() );
		$this->api->error( 'GET /payments/pay_1', 404, 'invalid_request_error', 'resource_missing' );

		$this->deliver( self::payment_event() );

		$this->assertStringContainsString( 'order_id=42 payment_id=pay_1 event_id=evt_1 event=api_error', $this->log_text() );
	}

	public function testEverythingFromOneDeliverySharesATrace(): void {
		$this->save_settings(
			array(
				Options::LOG_WEBHOOKS  => 'yes',
				Options::LOG_REQUESTS  => 'yes',
				Options::LOG_RESPONSES => 'yes',
				Options::DEBUG_LOG     => 'yes',
			)
		);
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->deliver( self::payment_event() );

		$this->assertGreaterThan( 4, count( $this->logged ) );
		foreach ( $this->logged as $line ) {
			$this->assertStringContainsString( 'trace=' . LogContext::trace(), $line[1] );
		}
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function raw_body_values(): iterable {
		foreach ( array( 'ada@example.com', 'Ada Lovelace', '+15551234567', '1 Main Street', '203.0.113.9', 'https://pay.example.com/3ds', 'cs_secret_value', 'otok_abcdefghijklmnopqrstuvwx', '4242424242424242', 'woo_order_id', self::SECRET ) as $value ) {
			yield $value => array( $value );
		}
	}

	#[DataProvider( 'raw_body_values' )]
	public function testNoPartOfTheRawBodyIsLogged( string $value ): void {
		$this->save_settings(
			array(
				Options::LOG_WEBHOOKS => 'yes',
				Options::DEBUG_LOG    => 'yes',
			)
		);
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );
		$body = self::payment_event(
			array(
				'customer'      => array(
					'id'    => 'cus_1',
					'email' => 'ada@example.com',
					'name'  => 'Ada Lovelace',
					'phone' => '+15551234567',
				),
				'billing'       => array( 'line1' => '1 Main Street' ),
				'ip_address'    => '203.0.113.9',
				'next_action'   => array( 'url' => 'https://pay.example.com/3ds' ),
				'client_secret' => 'cs_secret_value',
				'card_token'    => 'otok_abcdefghijklmnopqrstuvwx',
				'card_number'   => '4242424242424242',
			)
		);

		$this->deliver( $body );

		$this->assertNotSame( array(), $this->logged );
		$this->assertStringNotContainsString( $value, $this->log_text() );
	}

	public function testAnUnsafeIdInASignedEventIsRemoved(): void {
		$this->deliver( self::payment_event( array(), array( 'id' => 'ada@example.com' ) ) );

		$this->assertStringNotContainsString( 'ada@example.com', $this->log_text() );
		$this->assertStringContainsString( 'event_id=[removed]', $this->line( 'webhook_outcome' ) );
	}
}
