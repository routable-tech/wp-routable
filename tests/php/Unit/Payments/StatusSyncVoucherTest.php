<?php
/**
 * Tests for an order paid later with a voucher: on hold while it waits, then paid or failed as its payment ends.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Payments\OrderBusyException;
use Routable\Woo\Payments\OrderLock;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Payments\Outcome;
use Routable\Woo\Payments\StatusSync;
use Routable\Woo\Payments\Voucher;

final class StatusSyncVoucherTest extends PaymentsTestCase {

	private const HOLD_NOTE = 'Waiting for the customer to pay Routable payment pay_1 with Multibanco: entity 12345, reference 123 456 789, 49.99 EUR, by 2026-12-16 10:00 UTC.';

	/**
	 * Orders whose stock was put back (wc_maybe_increase_stock_levels()).
	 *
	 * @var list<int>
	 */
	private array $restocked = array();

	protected function setUp(): void {
		parent::setUp();
		$this->restocked = array();
		Functions\when( 'wc_maybe_increase_stock_levels' )->alias(
			function ( $order_id ): void {
				$this->restocked[] = (int) $order_id;
			}
		);
	}

	private function sync(): StatusSync {
		return new StatusSync( $this->clients(), new OrderLock(), $this->logger() );
	}

	/**
	 * A payment waiting on a voucher.
	 *
	 * @param array<string, mixed> $voucher Voucher fields to change.
	 * @param array<string, mixed> $payment Payment fields to change.
	 */
	private static function waiting( array $voucher = array(), array $payment = array() ): \Routable\Woo\Vendor\Routable\Resource\Payment {
		return self::payment( VoucherTest::waiting_json( $voucher, $payment ) );
	}

	/**
	 * A Multibanco order whose current payment is pay_1.
	 *
	 * @param string $status The order's status.
	 */
	private function multibanco_order( string $status = 'pending' ): \WC_Order {
		$order = $this->order_with_payment( 'pay_1', 'requires_payment_method' );
		$order->set_payment_method( 'routable_multibanco' );
		$order->set_status( $status );

		return $order;
	}

	public function testAVoucherPutsTheOrderOnHoldWithItsDetails(): void {
		$order = $this->multibanco_order();

		$this->assertSame( Outcome::Action, $this->sync()->apply( $order, self::waiting() ) );

		$this->assertSame( 'on-hold', $order->get_status() );
		$this->assertSame( array( self::HOLD_NOTE ), array_column( $order->get_added_notes(), 'note' ) );
		$this->assertFalse( $order->get_added_notes()[0]['customer'], 'a private note: no email to the customer' );
		$this->assertSame( 'requires_action', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$voucher = Voucher::of_order( $order );
		$this->assertNotNull( $voucher );
		$this->assertSame( '123 456 789', $voucher->reference );
		$this->assertSame( VoucherTest::GO_LINK, $voucher->url );
	}

	public function testTheNoteNeverHasTheLink(): void {
		$order = $this->multibanco_order();

		$this->sync()->apply( $order, self::waiting() );

		$this->assertStringNotContainsString( '/go/', implode( ' ', array_column( $order->get_added_notes(), 'note' ) ) );
		$this->assertStringNotContainsString( 'Vq3mY2xN8bR5tK1wE7uH0aPz4LcD6sJf', $this->log_text() );
	}

	public function testANoteWithoutAnEntitySaysOnlyTheReference(): void {
		$order = $this->multibanco_order();

		$this->sync()->apply( $order, self::waiting( array( 'entity' => null ) ) );

		$this->assertSame(
			array( 'Waiting for the customer to pay Routable payment pay_1 with Multibanco: reference 123 456 789, 49.99 EUR, by 2026-12-16 10:00 UTC.' ),
			array_column( $order->get_added_notes(), 'note' )
		);
	}

	public function testTheSameVoucherAgainChangesNothingMore(): void {
		$order = $this->multibanco_order();
		$this->sync()->apply( $order, self::waiting() );

		$this->sync()->apply( $order, self::waiting() );

		$this->assertSame( 'on-hold', $order->get_status() );
		$this->assertCount( 1, $order->get_added_notes() );
	}

	public function testAFailedOrderPaidAgainWithAVoucherWaitsOnHold(): void {
		$order = $this->multibanco_order( 'failed' );

		$this->sync()->apply( $order, self::waiting() );

		$this->assertSame( 'on-hold', $order->get_status() );
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function untouched(): iterable {
		yield 'paid' => array( 'processing' );
		yield 'completed' => array( 'completed' );
		yield 'cancelled by the merchant' => array( 'cancelled' );
		yield 'refunded' => array( 'refunded' );
	}

	#[DataProvider( 'untouched' )]
	public function testAnOrderNoLongerWaitingForPaymentIsNotPutOnHold( string $status ): void {
		$order = $this->multibanco_order( $status );

		$this->sync()->apply( $order, self::waiting() );

		$this->assertSame( $status, $order->get_status() );
		$this->assertSame( array(), $order->get_added_notes() );
	}

	public function testAnEarlierPaymentsVoucherChangesNothing(): void {
		$order = $this->multibanco_order();
		$order->update_meta_data( OrderMeta::PAYMENT_ID, 'pay_2' );
		$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, 'pay_1' );

		$this->sync()->apply( $order, self::waiting() );

		$this->assertSame( 'pending', $order->get_status() );
		$this->assertNull( Voucher::of_order( $order ) );
	}

	public function testAVoucherOfAPaymentReplacedMeanwhileIsNotPutOnHold(): void {
		$this->store( $this->order_with_payment( 'pay_2', 'requires_payment_method' ) );
		$copy = $this->multibanco_order(); // Read before pay_2 became current.

		$this->sync()->apply( $copy, self::waiting() );

		$this->assertSame( 'pending', $copy->get_status() );
		$this->assertSame( array(), $copy->get_added_notes() );
	}

	public function testAnOrderPaidMeanwhileIsNotPutOnHold(): void {
		$stored = $this->store( $this->multibanco_order( 'processing' ) );
		$copy   = $this->multibanco_order(); // Read before the approval landed.

		$this->sync()->apply( $copy, self::waiting() );

		$this->assertSame( 'pending', $copy->get_status() );
		$this->assertSame( 'processing', $stored->get_status() );
	}

	public function testAWebhookWhileTheStatusLockIsHeldIsRetried(): void {
		$this->wpdb->rows[ OrderLock::OPTION_PREFIX . OrderLock::STATUS . '42' ] = (string) ( time() + 30 );
		$this->api->json( 'GET /payments/pay_1', VoucherTest::waiting_json() );
		$order = $this->multibanco_order();

		try {
			$this->sync()->sync( $order, 'pay_1' );
			$this->fail( 'No exception.' );
		} catch ( OrderBusyException ) {
			$this->assertSame( 'pending', $order->get_status() );
		}

		$this->wpdb->rows = array();
		$this->assertSame( Outcome::Action, $this->sync()->sync( $order, 'pay_1' ) );
		$this->assertSame( 'on-hold', $order->get_status() );
	}

	public function testAVoucherThatCantBeUsedLeavesTheOrderPending(): void {
		$order = $this->multibanco_order();

		$this->sync()->apply( $order, self::waiting( array( 'reference' => '<b>x</b>' ) ) );

		$this->assertSame( 'pending', $order->get_status() );
		$this->assertNull( Voucher::of_order( $order ) );
		$this->assertSame( 'multibanco', $order->get_meta( OrderMeta::PAYING_WITH ), 'still kept from WooCommerce\'s unpaid order clean-up' );
	}

	public function testThreeDSecureNeverPutsAnOrderOnHold(): void {
		$order = $this->order_with_payment();

		$this->sync()->apply(
			$order,
			self::payment(
				array(
					'status'      => 'requires_action',
					'next_action' => array(
						'type'       => 'three_d_secure',
						'expires_at' => '2026-12-09T10:10:00Z',
						'url'        => 'https://acs.example/3ds',
					),
				)
			)
		);

		$this->assertSame( 'pending', $order->get_status() );
		$this->assertSame( '', $order->get_meta( OrderMeta::VOUCHER ) );
	}

	// Once the voucher is paid, or isn't.

	public function testAPaidVoucherCompletesTheOrderFromHold(): void {
		$order = $this->multibanco_order();
		$this->sync()->apply( $order, self::waiting() );

		$this->assertSame( Outcome::Approved, $this->sync()->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) ) );

		$this->assertSame( 'processing', $order->get_status() );
		$this->assertSame( 1, $order->get_payment_complete_count() );
		$this->assertSame( array(), $this->restocked );
	}

	/**
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function ends(): iterable {
		yield 'expired' => array( array( 'status' => 'expired' ) );
		yield 'cancelled' => array( array( 'status' => 'canceled' ) );
		yield 'failed' => array( array( 'status' => 'failed' ) );
	}

	/**
	 * WooCommerce takes the stock when an order goes on hold, and puts it back only for cancelled or pending orders.
	 *
	 * @param array<string, mixed> $end The payment's end.
	 */
	#[DataProvider( 'ends' )]
	public function testAnUnpaidVoucherFailsTheOrderAndPutsTheStockBack( array $end ): void {
		$order = $this->multibanco_order();
		$this->sync()->apply( $order, self::waiting() );

		$this->assertSame( Outcome::Failed, $this->sync()->apply( $order, self::payment( $end ) ) );

		$this->assertSame( 'failed', $order->get_status() );
		$this->assertSame( array( 42 ), $this->restocked );
	}

	public function testAFailureWithoutAHoldLeavesTheStockToWooCommerce(): void {
		$order = $this->multibanco_order();

		$this->sync()->apply( $order, self::payment( array( 'status' => 'expired' ) ) );

		$this->assertSame( 'failed', $order->get_status() );
		$this->assertSame( array(), $this->restocked );
	}

	// The method in progress, from the payment's cards.

	/**
	 * @return iterable<string, array{list<array<string, mixed>>, string}>
	 */
	public static function payingWith(): iterable {
		yield 'Multibanco' => array( array( VoucherTest::method_card( 'multibanco' ) ), 'multibanco' );
		yield 'Kakao Pay' => array( array( VoucherTest::method_card( 'kakao_pay' ) ), 'kakao_pay' );
		yield 'the last one picked' => array( array( VoucherTest::method_card( 'ideal' ), VoucherTest::method_card( 'multibanco', 2 ) ), 'multibanco' );
		yield 'a card typed in' => array( array( VoucherTest::method_card( 'entered' ) ), '' );
		yield 'a method this plugin does not know' => array( array( VoucherTest::method_card( 'boleto' ) ), '' );
		yield 'nothing picked yet' => array( array(), '' );
	}

	/**
	 * @param list<array<string, mixed>> $cards The payment's cards.
	 * @param string                     $want  What the order is paid with.
	 */
	#[DataProvider( 'payingWith' )]
	public function testTheMethodInProgressIsKept( array $cards, string $want ): void {
		$order = $this->order_with_payment();
		$order->update_meta_data( OrderMeta::PAYING_WITH, 'stale' );

		$this->sync()->apply(
			$order,
			self::payment(
				array(
					'status' => 'requires_action',
					'cards'  => $cards,
				)
			)
		);

		$this->assertSame( $want, $order->get_meta( OrderMeta::PAYING_WITH ) );
	}
}
