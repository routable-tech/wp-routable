<?php
/**
 * Tests for the note on an order set to Refunded by hand.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Payments\ManualRefundNote;
use Routable\Woo\Payments\OrderMeta;

final class ManualRefundNoteTest extends PaymentsTestCase {

	private const NOTE = 'Marked refunded in WooCommerce. No money was returned through Routable.';

	public function testItRunsBeforeWooCommercesOwnRefundRecord(): void {
		$note = new ManualRefundNote();

		$note->register();

		$this->assertSame( 5, has_action( 'woocommerce_order_status_refunded', array( $note, 'note' ) ) );
	}

	/**
	 * @return array<string, array{callable(\WC_Order): void, bool}>
	 */
	public static function orders(): array {
		return array(
			'set to Refunded by hand'           => array( static fn ( \WC_Order $o ) => $o->get_id(), true ),
			'part refunded, then set by hand'   => array( static fn ( \WC_Order $o ) => self::refunded( $o, '10.00' ), true ),
			'refunded in full through Routable' => array( static fn ( \WC_Order $o ) => self::refunded( $o, '49.99' ), false ),
			'another gateway'                   => array( static fn ( \WC_Order $o ) => $o->set_payment_method( 'bacs' ), false ),
			'a method gateway (PayPal)'         => array( static fn ( \WC_Order $o ) => $o->set_payment_method( 'routable_paypal' ), true ),
			'no Routable payment'               => array( static fn ( \WC_Order $o ) => $o->delete_meta_data( OrderMeta::PAYMENT_ID ), false ),
		);
	}

	/**
	 * @param callable(\WC_Order): void $arrange Sets the order up.
	 * @param bool                      $noted   Whether the note is added.
	 */
	#[DataProvider( 'orders' )]
	public function testTheNote( callable $arrange, bool $noted ): void {
		$order = $this->order_with_payment( 'pay_1', 'succeeded' );
		$arrange( $order );

		( new ManualRefundNote() )->note( $order->get_id(), $order );

		$notes = array_column( $order->get_added_notes(), 'note' );
		$this->assertSame( $noted ? array( self::NOTE ) : array(), $notes );
	}

	public function testItLooksTheOrderUpWhenOnlyTheIdIsPassed(): void {
		$order = $this->store( $this->order_with_payment( 'pay_1', 'succeeded' ) );

		( new ManualRefundNote() )->note( $order->get_id() );

		$this->assertSame( array( self::NOTE ), array_column( $order->get_added_notes(), 'note' ) );
	}

	public function testAMissingOrderIsLeftAlone(): void {
		Functions\when( 'wc_get_order' )->justReturn( false );

		( new ManualRefundNote() )->note( 404 );

		$this->addToAssertionCount( 1 );
	}

	/**
	 * Adds a refund already made.
	 *
	 * @param \WC_Order $order  The order.
	 * @param string    $amount The amount.
	 */
	private static function refunded( \WC_Order $order, string $amount ): void {
		$refund = new \WC_Order_Refund( 7 );
		$refund->set_amount( $amount );
		$order->add_refund( $refund );
	}
}
