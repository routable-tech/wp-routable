<?php
/**
 * Tests for EventHandler.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Webhooks;

use Brain\Monkey\Functions;
use Routable\Woo\Vendor\Routable\Exception\NotFoundException;
use Routable\Woo\Vendor\Routable\Resource\Event;
use Routable\Woo\Payments\OrderBusyException;
use Routable\Woo\Payments\OrderLock;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Payments\Refunds;
use Routable\Woo\Payments\StatusSync;
use Routable\Woo\Tests\Unit\Payments\PaymentsTestCase;
use Routable\Woo\Webhooks\EventHandler;

final class EventHandlerTest extends PaymentsTestCase {

	private \WC_Order $order;

	private int $lookups = 0;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'get_option' )->justReturn( $this->options()->all() );
		$this->order = $this->order_with_payment();
		Functions\when( 'wc_get_order' )->alias(
			function ( $id ) {
				++$this->lookups;

				return 42 === (int) $id ? $this->order : false;
			}
		);
	}

	private function handler(): EventHandler {
		$options = $this->options();
		$clients = $this->clients( $options );
		$logger  = $this->logger( $options );

		return new EventHandler( new StatusSync( $clients, new OrderLock(), $logger ), new Refunds( $clients, $options, new OrderLock(), $logger ), $logger );
	}

	/**
	 * A payment event.
	 *
	 * @param string               $type     The type.
	 * @param array<string, mixed> $payment  Payment fields.
	 * @param string               $event_id The event ID.
	 */
	private static function payment_event( string $type, array $payment = array(), string $event_id = 'evt_1' ): Event {
		return Event::fromArray( self::event_json( $type, self::payment_json( $payment ), array( 'id' => $event_id ) ) );
	}

	/**
	 * A refund event.
	 *
	 * @param string               $type   The type.
	 * @param array<string, mixed> $refund Refund fields.
	 */
	private static function refund_event( string $type, array $refund = array() ): Event {
		return Event::fromArray( self::event_json( $type, self::refund_json( $refund ) ) );
	}

	public function testAPaymentEventFetchesThePaymentAndAppliesIt(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->handler()->handle( self::payment_event( 'payment.succeeded', array( 'status' => 'succeeded' ) ) );

		$this->assertStringEndsWith( '/v1/payments/pay_1', $this->api->last()->url );
		$this->assertTrue( $this->order->is_paid() );
		$this->assertSame( 'evt_1', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function methodGateways(): iterable {
		yield 'PayPal' => array( 'routable_paypal' );
		yield 'Klarna' => array( 'routable_klarna' );
		yield 'Trustly' => array( 'routable_trustly' );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'methodGateways' )]
	public function testAnOrderPaidThroughAMethodsGatewayIsARoutableOrder( string $gateway ): void {
		$this->order->set_payment_method( $gateway );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->handler()->handle( self::payment_event( 'payment.succeeded', array( 'status' => 'succeeded' ) ) );

		$this->assertTrue( $this->order->is_paid() );
		$this->assertSame( 'evt_1', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
	}

	public function testTheLatestStateWinsOverTheEventsSnapshot(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->handler()->handle( self::payment_event( 'payment.requires_action', array( 'status' => 'requires_action' ) ) );

		$this->assertTrue( $this->order->is_paid() );
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, string}>
	 */
	public static function latePayments(): iterable {
		yield 'with its worth' => array( array( 'amount_received' => 4999 ), 'Routable payment pay_1 received 49.99 EUR after it was closed. This order is unchanged: ship it or refund the money with your payment provider.' );
		yield 'worth unknown' => array( array( 'amount_received' => null ), 'Routable payment pay_1 received money after it was closed. This order is unchanged: ship it or refund the money with your payment provider.' );
	}

	/**
	 * @param array<string, mixed> $late The attempt's late_payment fields.
	 * @param string               $note The order's note.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'latePayments' )]
	public function testMoneyThatCameLateIsNotedOnce( array $late, string $note ): void {
		$payment = array(
			'status'   => 'expired',
			'attempts' => array( array( 'late_payment' => $late + array( 'received_at' => '2026-12-10T10:00:00Z' ) ) ),
		);
		$this->order->set_status( 'failed' );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'expired' ) ) );

		$this->handler()->handle( self::payment_event( 'payment.late_payment', $payment ) );
		$this->handler()->handle( self::payment_event( 'payment.late_payment', $payment ) );

		$this->assertSame( 'failed', $this->order->get_status() );
		$this->assertSame( array( $note ), array_column( $this->order->get_added_notes(), 'note' ) );
		$this->assertFalse( $this->order->get_added_notes()[0]['customer'] );
	}

	public function testAPartlyPaidEventPutsTheOrderOnHold(): void {
		$this->api->json(
			'GET /payments/pay_1',
			self::payment_json(
				array(
					'status'           => 'partially_paid',
					'amount_received'  => 3000,
					'amount_remaining' => 1999,
				)
			)
		);

		$this->handler()->handle( self::payment_event( 'payment.partially_paid' ) );

		$this->assertSame( 'on-hold', $this->order->get_status() );
	}

	public function testAnEventHandledAlreadyIsDropped(): void {
		$this->order->update_meta_data( OrderMeta::HANDLED_EVENTS, 'evt_0,evt_1' );

		$this->handler()->handle( self::payment_event( 'payment.succeeded' ) );

		$this->assertSame( array(), $this->api->requests );
	}

	public function testHandledEventsKeepTheLastFifty(): void {
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'processing' ) ) );
		$old = array();
		for ( $i = 0; $i < 50; $i++ ) {
			$old[] = 'evt_old' . $i;
		}
		$this->order->update_meta_data( OrderMeta::HANDLED_EVENTS, implode( ',', $old ) );

		$this->handler()->handle( self::payment_event( 'payment.processing', array(), 'evt_new' ) );

		$handled = explode( ',', (string) $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
		$this->assertCount( 50, $handled );
		$this->assertSame( 'evt_old1', $handled[0] );
		$this->assertSame( 'evt_new', $handled[49] );
	}

	/**
	 * A store's event reaches every other store on the account. The order number can be one this store has too.
	 *
	 * @return iterable<string, array{array<mixed>}>
	 */
	public static function another_stores(): iterable {
		yield 'an order number this store has' => array(
			array(
				'woo_order_id' => '42',
				'woo_site'     => 'https://other.example/',
			),
		);
		yield 'an order number this store lacks' => array(
			array(
				'woo_order_id' => '7',
				'woo_site'     => 'https://other.example/',
			),
		);
		yield 'no site in the value' => array(
			array(
				'woo_order_id' => '42',
				'woo_site'     => '',
			),
		);
		yield 'not a string' => array(
			array(
				'woo_order_id' => '42',
				'woo_site'     => array( self::SITE ),
			),
		);
	}

	/**
	 * @param array<mixed> $metadata The event's metadata.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'another_stores' )]
	public function testAnotherStoresEventIsSkippedSilently( array $metadata ): void {
		$this->order->update_meta_data( OrderMeta::PAYMENT_ID, 'pay_2' );

		$events = array(
			self::payment_event(
				'payment.succeeded',
				array(
					'status'   => 'succeeded',
					'metadata' => $metadata,
				)
			),
			self::refund_event( 'refund.succeeded', array( 'metadata' => $metadata ) ),
		);
		foreach ( $events as $event ) {
			$this->assertTrue( $this->handler()->skips( $event ) );
			$this->handler()->handle( $event );
		}

		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( array(), $this->logged );
		$this->assertSame( 0, $this->lookups );
		$this->assertFalse( $this->order->is_paid() );
		$this->assertSame( array(), $this->order->get_added_notes() );
		$this->assertSame( '', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
	}

	public function testACancelledPaymentOfTheOrderIsStillApplied(): void {
		$this->order->update_meta_data( OrderMeta::PAYMENT_ID, 'pay_2' );
		$this->order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_0,pay_1' );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->handler()->handle( self::payment_event( 'payment.succeeded', array( 'status' => 'succeeded' ) ) );

		$this->assertTrue( $this->order->is_paid() );
		$this->assertSame( 'pay_1', $this->order->get_meta( OrderMeta::PAYMENT_ID ) );
	}

	/**
	 * Metadata without both keys, whatever the values.
	 *
	 * @return iterable<string, array{array<mixed>}>
	 */
	public static function without_both_keys(): iterable {
		yield 'no metadata' => array( array() );
		yield 'only the order, a real one' => array( array( 'woo_order_id' => '42' ) );
		yield 'only the site' => array( array( 'woo_site' => self::SITE ) );
		yield 'other keys' => array( array( 'order_id' => '42' ) );
	}

	/**
	 * @param array<mixed> $metadata The event's metadata.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'without_both_keys' )]
	public function testAPaymentWithoutBothKeysIsNeverLookedUpOrLogged( array $metadata ): void {
		$event = self::payment_event( 'payment.succeeded', array( 'metadata' => $metadata ) );

		$this->assertTrue( $this->handler()->skips( $event ) );
		$this->handler()->handle( $event );

		$this->assertSame( 0, $this->lookups );
		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( array(), $this->logged );
		$this->assertSame( '', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
		$this->assertFalse( $this->order->is_paid() );
	}

	public function testBothKeysAreEnoughForTheLookUp(): void {
		$this->assertFalse(
			$this->handler()->skips(
				self::payment_event(
					'payment.succeeded',
					array(
						'metadata' => array(
							'woo_order_id' => '',
							'woo_site'     => self::SITE,
						),
					)
				)
			)
		);
		$this->assertSame( 0, $this->lookups );
	}

	/**
	 * Both keys, then no order: its ID, and the order ID the warning names.
	 *
	 * @return iterable<string, array{string, string}>
	 */
	public static function orders_not_located(): iterable {
		yield 'another order' => array( '7', 'order_id=7' );
		yield 'not a number' => array( 'xyz', 'payment_id=pay_1' );
		yield 'empty' => array( '', 'payment_id=pay_1' );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'orders_not_located' )]
	public function testAnOrderNotLocatedIsAWarning( string $order_id, string $names ): void {
		$this->handler()->handle(
			self::payment_event(
				'payment.succeeded',
				array(
					'metadata' => array(
						'woo_order_id' => $order_id,
						'woo_site'     => self::SITE,
					),
				)
			)
		);

		$this->assertSame( array(), $this->api->requests );
		$this->assert_one_warning( $names );
		// Letters a trace ID never has (a to p), so a random trace can't hold them by chance.
		$this->assertStringNotContainsString( 'xyz', $this->log_text() );
	}

	public function testAnOrderOfAnotherGatewayIsAWarning(): void {
		$this->order->set_payment_method( 'bacs' );

		$this->handler()->handle( self::payment_event( 'payment.succeeded' ) );

		$this->assertSame( array(), $this->api->requests );
		$this->assert_one_warning( 'order_id=42' );
	}

	public function testARefundWhoseOrderIsNotLocatedIsAWarning(): void {
		$this->handler()->handle(
			self::refund_event(
				'refund.succeeded',
				array(
					'metadata' => array(
						'woo_order_id' => '7',
						'woo_site'     => self::SITE,
					),
				)
			)
		);

		$this->assertSame( array(), $this->api->requests );
		$this->assert_one_warning( 'refund_id=re_1' );
	}

	public function testARefundMadeElsewhereOfNoOrderHereIsSkippedSilently(): void {
		Functions\when( 'wc_get_orders' )->justReturn( array() );
		$event = self::refund_event( 'refund.succeeded', array( 'metadata' => array() ) );

		$this->assertTrue( $this->handler()->skips( $event ) );
		$this->handler()->handle( $event );

		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( array(), $this->logged );
	}

	public function testOtherEventTypesWithoutTheKeysAreSkippedSilently(): void {
		$customer = array(
			'object' => 'customer',
			'id'     => 'cus_1',
		);
		$event    = Event::fromArray( self::event_json( 'customer.created', $customer ) );

		$this->assertTrue( $this->handler()->skips( $event ) );
		$this->handler()->handle( $event );

		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( array(), $this->logged );
	}

	/**
	 * Event types whose object the plugin reads.
	 *
	 * @return array<string, array{string}>
	 */
	public static function handled_types(): array {
		return array(
			'payment' => array( 'payment.succeeded' ),
			'refund'  => array( 'refund.succeeded' ),
			'dispute' => array( 'dispute.opened' ),
		);
	}

	/**
	 * An event without its object (one more than 30 days old, read from the API; webhooks always carry it) names no
	 * order, so it's skipped silently, whatever its type.
	 *
	 * @dataProvider handled_types
	 * @param string $type The event type.
	 */
	public function testAnEventWithoutItsObjectIsSkippedSilently( string $type ): void {
		$json                   = self::event_json( $type, array() );
		$json['data']['object'] = null;
		$event                  = Event::fromArray( $json );

		$this->assertTrue( $this->handler()->skips( $event ) );
		$this->handler()->handle( $event );

		$this->assertSame( array(), $this->api->requests );
		$this->assertSame( array(), $this->logged );
	}

	/**
	 * Exactly one line was logged: the not-found warning, naming this.
	 *
	 * @param string $names Text in the line.
	 */
	private function assert_one_warning( string $names ): void {
		$warnings = array_values( array_filter( $this->logged, static fn ( array $line ): bool => 'warning' === $line[0] ) );
		$this->assertCount( 1, $warnings );
		$this->assertStringContainsString( 'Webhook event names an order that could not be found.', $warnings[0][1] );
		$this->assertStringContainsString( $names, $warnings[0][1] );
	}

	public function testApiFailuresAreLetThroughAndTheEventStaysUnhandled(): void {
		$this->api->error( 'GET /payments/pay_1', 404, 'invalid_request_error', 'resource_missing' );

		try {
			$this->handler()->handle( self::payment_event( 'payment.succeeded' ) );
			$this->fail( 'No exception.' );
		} catch ( NotFoundException ) {
			$this->assertSame( '', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
		}
	}

	/**
	 * A dispute event of a payment.
	 *
	 * @param string $type The event.
	 */
	private static function dispute_event( string $type ): Event {
		return Event::fromArray(
			self::event_json(
				$type,
				array(
					'id'         => 'dp_1',
					'object'     => 'dispute',
					'payment_id' => 'pay_1',
					'state'      => 'open',
				)
			)
		);
	}

	/**
	 * Each dispute event's note.
	 *
	 * @return iterable<string, array{string, string}>
	 */
	public static function dispute_notes(): iterable {
		yield 'opened' => array( 'dispute.opened', 'A dispute was opened on this payment. Respond in your acquirer\'s dashboard.' );
		yield 'won' => array( 'dispute.won', 'The dispute on this payment was won.' );
		yield 'lost' => array( 'dispute.lost', 'The dispute on this payment was lost.' );
	}

	/**
	 * @dataProvider dispute_notes
	 */
	public function testADisputeAddsANoteOnceAndLeavesTheOrderAlone( string $type, string $note ): void {
		$this->order->payment_complete( 'pay_1' );
		Functions\when( 'wc_get_orders' )->justReturn( array( $this->order ) );
		$event = self::dispute_event( $type );

		$this->assertFalse( $this->handler()->skips( $event ) );
		$this->handler()->handle( $event );
		$this->handler()->handle( $event );

		$this->assertSame(
			array(
				array(
					'note'     => $note,
					'customer' => false,
				),
			),
			$this->order->get_added_notes()
		);
		$this->assertTrue( $this->order->is_paid() );
		$this->assertSame( array(), $this->api->requests );
	}

	public function testADisputeOfNoOrderHereIsSkippedSilently(): void {
		Functions\when( 'wc_get_orders' )->justReturn( array() );
		$event = self::dispute_event( 'dispute.opened' );

		$this->assertTrue( $this->handler()->skips( $event ) );
		$this->handler()->handle( $event );

		$this->assertSame( array(), $this->order->get_added_notes() );
	}

	public function testARefundEventFetchesTheRefundAndAppliesIt(): void {
		$this->order->payment_complete( 'pay_1' );
		$wc_refund = new \WC_Order_Refund( 99 );
		$wc_refund->update_meta_data( OrderMeta::REFUND_ID, 're_1' );
		$wc_refund->update_meta_data( OrderMeta::REFUND_STATUS, 'pending' );
		$this->order->add_refund( $wc_refund );
		$this->api->json( 'GET /refunds/re_1', self::refund_json( array( 'status' => 'succeeded' ) ) );

		$this->handler()->handle( self::refund_event( 'refund.succeeded', array( 'status' => 'succeeded' ) ) );

		$this->assertSame( 'succeeded', $wc_refund->get_meta( OrderMeta::REFUND_STATUS ) );
		$this->assertSame( 'evt_1', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
	}

	public function testARefundMadeElsewhereIsFoundByItsPayment(): void {
		$this->order->payment_complete( 'pay_1' );
		Functions\expect( 'wc_get_orders' )->once()->with(
			array(
				'transaction_id' => 'pay_1',
				'limit'          => 5,
			)
		)->andReturn( array( $this->order ) );
		$elsewhere = array(
			'id'       => 're_9',
			'status'   => 'succeeded',
			'metadata' => array(),
		);
		$this->api->json( 'GET /refunds/re_9', self::refund_json( $elsewhere ) );
		$notes = count( $this->order->get_added_notes() );

		$this->handler()->handle( self::refund_event( 'refund.succeeded', $elsewhere ) );

		$this->assertCount( $notes + 1, $this->order->get_added_notes() );
		$this->assertCount( 1, $this->order->get_refunds() );
		$this->assertSame( 're_9', $this->order->get_refunds()[0]->get_meta( OrderMeta::REFUND_ID ) );
		$this->assertSame( 'evt_1', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
	}

	public function testARefundMadeElsewhereFindsAnOrderPaidThroughAMethodsGatewayAndNoOther(): void {
		$other = new \WC_Order( 7 );
		$other->set_payment_method( 'bacs' );
		$other->set_transaction_id( 'pay_1' );
		$this->order->set_payment_method( 'routable_paypal' );
		$this->order->payment_complete( 'pay_1' );
		Functions\when( 'wc_get_orders' )->justReturn( array( $other, $this->order ) );
		$elsewhere = array(
			'id'       => 're_9',
			'status'   => 'succeeded',
			'metadata' => array(),
		);
		$this->api->json( 'GET /refunds/re_9', self::refund_json( $elsewhere ) );

		$this->handler()->handle( self::refund_event( 'refund.succeeded', $elsewhere ) );

		$this->assertCount( 1, $this->order->get_refunds() );
		$this->assertCount( 0, $other->get_refunds() );
	}

	public function testABusyOrderLeavesARefundMadeElsewhereForARetry(): void {
		$this->order->payment_complete( 'pay_1' );
		Functions\when( 'wc_get_orders' )->justReturn( array( $this->order ) );
		$elsewhere = array(
			'id'       => 're_9',
			'status'   => 'succeeded',
			'metadata' => array(),
		);
		$this->api->json( 'GET /refunds/re_9', self::refund_json( $elsewhere ) );
		( new OrderLock() )->acquire( 42, 60, OrderLock::STATUS );

		try {
			$this->handler()->handle( self::refund_event( 'refund.succeeded', $elsewhere ) );
			$this->fail( 'No exception.' );
		} catch ( OrderBusyException $e ) {
			$this->assertSame( '', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
			$this->assertSame( array(), $this->order->get_refunds() );
		}
	}

	public function testARefundOfAnotherPaymentIsAWarning(): void {
		$this->handler()->handle( self::refund_event( 'refund.succeeded', array( 'payment_id' => 'pay_9' ) ) );

		$this->assertSame( array(), $this->api->requests );
		$this->assert_one_warning( 'payment_id=pay_9' );
	}

	// A payment the order never saved (its answer was lost), made for this order on this site.

	private const SITE = 'https://shop.example/';

	/**
	 * An untracked payment of order 42 made here.
	 *
	 * @param array<string, mixed> $override Fields to change.
	 * @return array<string, mixed>
	 */
	private static function untracked( array $override = array() ): array {
		return $override + array(
			'id'       => 'pay_7',
			'status'   => 'succeeded',
			'metadata' => array(
				'woo_order_id' => '42',
				'woo_site'     => self::SITE,
			),
		);
	}

	public function testAnUntrackedSucceededPaymentPaysAnOrderWithNoPayment(): void {
		$this->order = $this->order();
		$this->api->json( 'GET /payments/pay_7', self::payment_json( self::untracked() ) );

		$this->handler()->handle( self::payment_event( 'payment.succeeded', self::untracked() ) );

		$this->assertStringEndsWith( '/v1/payments/pay_7', $this->api->last()->url );
		$this->assertTrue( $this->order->is_paid() );
		$this->assertSame( 'pay_7', $this->order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( 'pay_7', $this->order->get_transaction_id() );
		$this->assertSame( 'evt_1', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
		$this->assertStringContainsString( 'pay_7', $this->log_text() . implode( ' ', array_column( $this->order->get_added_notes(), 'note' ) ) );
	}

	public function testAnUntrackedSucceededPaymentTakesOverFromAnOpenOne(): void {
		$this->api->json( 'GET /payments/pay_7', self::payment_json( self::untracked() ) );
		$this->api->json( 'POST /payments/pay_1/cancel', self::payment_json( array( 'status' => 'canceled' ) ), 202 );

		$this->handler()->handle( self::payment_event( 'payment.succeeded', self::untracked() ) );

		$this->assertTrue( $this->order->is_paid() );
		$this->assertSame( 'pay_7', $this->order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertContains( 'pay_1', explode( ',', (string) $this->order->get_meta( OrderMeta::CANCELED_PAYMENTS ) ) );
		$this->assertStringEndsWith( '/v1/payments/pay_1/cancel', $this->api->last()->url );
	}

	public function testAnUntrackedSucceededPaymentOnAPaidOrderIsNotedForARefund(): void {
		$this->order->update_meta_data( OrderMeta::PAYMENT_STATUS, 'succeeded' );
		$this->order->payment_complete( 'pay_1' );
		$this->api->json( 'GET /payments/pay_7', self::payment_json( self::untracked() ) );

		$this->handler()->handle( self::payment_event( 'payment.succeeded', self::untracked() ) );

		$this->assertSame( 1, $this->order->get_payment_complete_count() );
		$this->assertSame( 'pay_1', $this->order->get_meta( OrderMeta::PAYMENT_ID ) );
		$notes = $this->order->get_added_notes();
		$this->assertSame(
			'Routable payment pay_7 also succeeded, but this order is paid by pay_1. Refund pay_7 in your Routable dashboard.',
			$notes[ count( $notes ) - 1 ]['note']
		);
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
	 */
	public static function not_made_here(): iterable {
		$other_site  = array(
			'woo_order_id' => '42',
			'woo_site'     => 'https://other.example/',
		);
		$other_order = array(
			'woo_order_id' => '43',
			'woo_site'     => self::SITE,
		);
		yield 'event of another site' => array( array( 'metadata' => $other_site ), array() );
		yield 'retrieved for another site' => array( array(), array( 'metadata' => $other_site ) );
		yield 'retrieved for another order' => array( array(), array( 'metadata' => $other_order ) );
	}

	/**
	 * @param array<string, mixed> $event     Fields of the event's snapshot.
	 * @param array<string, mixed> $retrieved Fields of the payment retrieved.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'not_made_here' )]
	public function testAnUntrackedPaymentNotMadeForThisOrderHereChangesNothing( array $event, array $retrieved ): void {
		$this->api->json( 'GET /payments/pay_7', self::payment_json( self::untracked( $retrieved ) ) );

		$this->handler()->handle( self::payment_event( 'payment.succeeded', self::untracked( $event ) ) );

		$this->assertFalse( $this->order->is_paid() );
		$this->assertSame( 'pay_1', $this->order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( array(), $this->order->get_added_notes() );
	}

	public function testAnUntrackedPaymentForAnOldTotalIsNotedAndLeavesTheOrderUnpaid(): void {
		$this->order = $this->order();
		$this->order->set_total( '74.99' ); // Recalculated after the lost 49.99 payment was sent.
		$this->api->json( 'GET /payments/pay_7', self::payment_json( self::untracked() ) );

		$this->handler()->handle( self::payment_event( 'payment.succeeded', self::untracked() ) );

		$this->assertFalse( $this->order->is_paid() );
		$this->assertSame( '', $this->order->get_meta( OrderMeta::PAYMENT_ID ) );
		$notes = $this->order->get_added_notes();
		$this->assertStringContainsString( 'Refund pay_7 in your Routable dashboard.', $notes[ count( $notes ) - 1 ]['note'] );
		$this->assertSame( 'evt_1', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
	}

	public function testAnEarlierPaymentForAnOldTotalIsNotedAndLeavesTheOrderUnpaid(): void {
		$this->order->update_meta_data( OrderMeta::PAYMENT_ID, 'pay_2' );
		$this->order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );
		$this->order->set_total( '74.99' );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		$this->handler()->handle( self::payment_event( 'payment.succeeded', array( 'status' => 'succeeded' ) ) );

		$this->assertFalse( $this->order->is_paid() );
		$this->assertSame( 'pay_2', $this->order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertStringContainsString( 'Refund pay_1 in your Routable dashboard.', $this->order->get_added_notes()[0]['note'] );
	}

	public function testABusyOrderLeavesTheEventUnhandledForARetry(): void {
		$this->wpdb->rows[ OrderLock::OPTION_PREFIX . OrderLock::STATUS . '42' ] = (string) ( time() + 30 );
		$this->api->json( 'GET /payments/pay_1', self::payment_json( array( 'status' => 'succeeded' ) ) );

		try {
			$this->handler()->handle( self::payment_event( 'payment.succeeded', array( 'status' => 'succeeded' ) ) );
			$this->fail( 'No exception.' );
		} catch ( OrderBusyException ) {
			$this->assertSame( '', $this->order->get_meta( OrderMeta::HANDLED_EVENTS ) );
			$this->assertFalse( $this->order->is_paid() );
		}
	}

	public function testAnUntrackedPaymentThatDidNotSucceedChangesNothing(): void {
		$this->api->json( 'GET /payments/pay_7', self::payment_json( self::untracked( self::declined() ) ) );

		$this->handler()->handle( self::payment_event( 'payment.failed', self::untracked( self::declined() ) ) );

		$this->assertSame( 'pending', $this->order->get_status() );
		$this->assertSame( 'pay_1', $this->order->get_meta( OrderMeta::PAYMENT_ID ) );
		$this->assertSame( '', $this->order->get_meta( OrderMeta::CANCELED_PAYMENTS ) );
	}
}
