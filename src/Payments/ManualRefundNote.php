<?php
/**
 * The note on an order set to Refunded by hand.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Plugin;

/**
 * Setting a Routable order to Refunded in WooCommerce moves no money, so the order gets a note saying so. It runs on
 * `woocommerce_order_status_refunded` before WooCommerce's own handler (priority 10), which adds a refund record for
 * what's left without calling the gateway: at that point an order that still has an amount left wasn't refunded through
 * Routable. A refund made through Routable (from WooCommerce or the dashboard) is recorded first, so nothing is left
 * and no note is added. The status change never starts a refund.
 */
final class ManualRefundNote implements Registrable {

	/** Before WooCommerce's `wc_order_fully_refunded` (10). */
	public const PRIORITY = 5;

	/**
	 * Hooks the status change.
	 */
	public function register(): void {
		add_action( 'woocommerce_order_status_refunded', array( $this, 'note' ), self::PRIORITY, 2 );
	}

	/**
	 * On `woocommerce_order_status_refunded`.
	 *
	 * @param int|string     $order_id The order.
	 * @param \WC_Order|null $order    The order, when WooCommerce passes it.
	 */
	public function note( $order_id, $order = null ): void {
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof \WC_Order || ! Plugin::is_gateway( $order->get_payment_method() ) ) {
			return;
		}
		if ( '' === (string) $order->get_meta( OrderMeta::PAYMENT_ID ) || (float) $order->get_remaining_refund_amount() <= 0 ) {
			return;
		}
		$order->add_order_note( __( 'Marked refunded in WooCommerce. No money was returned through Routable.', 'wp-routable' ) );
	}
}
