<?php
/**
 * Tests for an order paid in crypto that came short (operator, 2026-12-10): on hold while the customer can pay the
 * rest, then paid once the rest arrives; coins arriving after the payment expired still pay the order.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use Routable\Woo\Payments\OrderLock;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Payments\Outcome;
use Routable\Woo\Payments\StatusSync;

final class StatusSyncPartlyPaidTest extends PaymentsTestCase {

	private const NOTE = 'Routable payment pay_1 is partly paid: 30.00 EUR of 49.99 EUR received, 19.99 EUR remaining. The customer can pay the rest in crypto on the payment page for 3 days from the first coins; after that, settle it with them.';

	private function sync(): StatusSync {
		return new StatusSync( $this->clients(), new OrderLock(), $this->logger() );
	}

	private static function partly(): \Routable\Woo\Vendor\Routable\Resource\Payment {
		return self::payment(
			array(
				'status'           => 'partially_paid',
				'amount_received'  => 3000,
				'amount_remaining' => 1999,
			)
		);
	}

	private function crypto_order( string $status = 'pending' ): \WC_Order {
		$order = $this->order_with_payment( 'pay_1', 'requires_action' );
		$order->set_status( $status );

		return $order;
	}

	public function testPartlyPaidPutsTheOrderOnHoldWithWhatArrived(): void {
		$order = $this->crypto_order();

		$this->assertSame( Outcome::Pending, $this->sync()->apply( $order, self::partly() ) );

		$this->assertSame( 'on-hold', $order->get_status() );
		$this->assertSame( array( self::NOTE ), array_column( $order->get_added_notes(), 'note' ) );
		$this->assertFalse( $order->get_added_notes()[0]['customer'], 'a private note: no email to the customer' );
		$this->assertSame( 'partially_paid', $order->get_meta( OrderMeta::PAYMENT_STATUS ) );
		$this->assertFalse( $order->is_paid() );
	}

	public function testHeardAgainItAddsNoSecondNote(): void {
		$order = $this->crypto_order();

		$this->sync()->apply( $order, self::partly() );
		$this->sync()->apply( $order, self::partly() );

		$this->assertCount( 1, $order->get_added_notes() );
	}

	public function testTheRestArrivingPaysTheOrder(): void {
		$order = $this->crypto_order();
		$this->sync()->apply( $order, self::partly() );

		$this->assertSame( Outcome::Approved, $this->sync()->apply( $order, self::payment( array( 'status' => 'succeeded' ) ) ) );

		$this->assertTrue( $order->is_paid() );
		$this->assertSame( 'processing', $order->get_status() );
	}

	public function testCoinsAfterTheLinkExpiredStillCount(): void {
		// The payment expired and failed the order; the coins came later.
		$order = $this->crypto_order( 'failed' );

		$this->assertSame( Outcome::Pending, $this->sync()->apply( $order, self::partly() ) );
		$this->assertSame( 'on-hold', $order->get_status() );

		$paid = $this->crypto_order( 'failed' );
		$this->assertSame( Outcome::Approved, $this->sync()->apply( $paid, self::payment( array( 'status' => 'succeeded' ) ) ) );
		$this->assertTrue( $paid->is_paid() );
	}

	public function testAPaidOrderIsLeftAlone(): void {
		$order = $this->crypto_order();
		$order->payment_complete( 'pay_1' );
		$status = $order->get_status();

		$this->sync()->apply( $order, self::partly() );

		$this->assertSame( $status, $order->get_status() );
	}
}
