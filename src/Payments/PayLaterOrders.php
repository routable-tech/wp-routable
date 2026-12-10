<?php
/**
 * Orders paid after checkout (a voucher): kept, quiet and shown.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Plugin;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\Method;

/**
 * A method paid later ({@see Method::pays_later()}, e.g. Multibanco) leaves its order unpaid for days:
 * - WooCommerce cancels unpaid orders after its "Hold stock" minutes (60 by default). An order paid later is kept from
 *   that until its method's days are up ({@see Method::$pays_within_days}), counted from the order: its method is its
 *   gateway's, else the one its customer is paying with ({@see OrderMeta::PAYING_WITH}), else its voucher's. An order
 *   with a voucher waits on hold anyway ({@see StatusSync}), which WooCommerce never cancels;
 * - no email: WooCommerce's on-hold email to the customer isn't sent for an order put on hold for a voucher (one put on
 *   hold by hand is);
 * - the voucher is shown on the customer's order page and the thank-you page while the order waits and it can be paid,
 *   with "View voucher" when it has our go link; and on the order's admin page while the order waits, without the
 *   link (opening it would count as the customer's open on the payment's timeline).
 */
final class PayLaterOrders implements Registrable {

	/** Seconds in a day. */
	private const DAY = 86400;

	/** Statuses of an order still waiting for its payment. */
	private const WAITING = array( 'pending', 'on-hold' );

	/**
	 * Now.
	 *
	 * @var \Closure(): \DateTimeImmutable
	 */
	private \Closure $now;

	/**
	 * Builds it.
	 *
	 * @param (\Closure(): \DateTimeImmutable)|null $now Now; the clock by default.
	 */
	public function __construct( ?\Closure $now = null ) {
		$this->now = $now ?? static fn (): \DateTimeImmutable => new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Hooks WooCommerce's unpaid order clean-up, its on-hold email, and the order pages.
	 */
	public function register(): void {
		add_filter( 'woocommerce_cancel_unpaid_order', array( $this, 'keep_unpaid' ), 10, 2 );
		add_filter( 'woocommerce_email_enabled_customer_on_hold_order', array( $this, 'on_hold_email' ), 10, 2 );
		add_action( 'woocommerce_order_details_before_order_table', array( $this, 'customer_voucher' ) );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'admin_voucher' ) );
	}

	/**
	 * On `woocommerce_cancel_unpaid_order`: false for an order paid later still in its time.
	 *
	 * @param bool  $cancel Whether WooCommerce cancels it.
	 * @param mixed $order  The order.
	 */
	public function keep_unpaid( $cancel, $order = null ): bool {
		if ( ! $cancel || ! $order instanceof \WC_Order || ! Plugin::is_gateway( $order->get_payment_method() ) ) {
			return (bool) $cancel;
		}
		$method  = self::paid_later_with( $order );
		$created = $order->get_date_created();
		if ( null === $method || ! $created instanceof \DateTimeInterface ) {
			return true;
		}

		return ( $this->now )()->getTimestamp() >= $created->getTimestamp() + $method->pays_within_days * self::DAY;
	}

	/**
	 * On `woocommerce_email_enabled_customer_on_hold_order`: off for an order put on hold for a voucher.
	 *
	 * @param bool  $enabled Whether the email is sent.
	 * @param mixed $order   The order it's about.
	 */
	public function on_hold_email( $enabled, $order = null ): bool {
		if ( $order instanceof \WC_Order && Plugin::is_gateway( $order->get_payment_method() ) && null !== Voucher::of_order( $order ) ) {
			return false;
		}

		return (bool) $enabled;
	}

	/**
	 * On `woocommerce_order_details_before_order_table`: the voucher, while the order waits and it can be paid.
	 *
	 * @param mixed $order The order.
	 */
	public function customer_voucher( $order = null ): void {
		$voucher = self::waiting_voucher( $order );
		if ( null === $voucher || $voucher->expired( ( $this->now )() ) ) {
			return;
		}

		echo '<section class="woocommerce-routable-voucher">';
		/* translators: %s: the payment method, e.g. Multibanco. */
		printf( '<h2 class="woocommerce-column__title">%s</h2>', esc_html( sprintf( __( 'Pay with %s', 'wp-routable' ), $voucher->method_name() ) ) );
		/* translators: %s: the payment method, e.g. Multibanco. */
		printf( '<p>%s</p>', esc_html( sprintf( __( 'Your order is waiting for payment. Pay with %s using these details, and we\'ll confirm your order once it\'s paid.', 'wp-routable' ), $voucher->method_name() ) ) );
		echo '<table class="woocommerce-table shop_table routable-voucher-details"><tbody>';
		foreach ( self::rows( $voucher ) as $label => $value ) {
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( $label ), esc_html( $value ) );
		}
		echo '</tbody></table>';
		if ( '' !== $voucher->url ) {
			printf( '<p><a class="button" href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>', esc_url( $voucher->url ), esc_html__( 'View voucher', 'wp-routable' ) );
		}
		echo '</section>';
	}

	/**
	 * On `woocommerce_admin_order_data_after_order_details`: the voucher while the order waits, past its time too (a
	 * payment made at the last moment can still arrive). Never the link.
	 *
	 * @param mixed $order The order.
	 */
	public function admin_voucher( $order = null ): void {
		$voucher = self::waiting_voucher( $order );
		if ( null === $voucher ) {
			return;
		}

		echo '<div class="form-field form-field-wide routable-voucher">';
		/* translators: %s: the payment method, e.g. Multibanco. */
		printf( '<h3>%s</h3><p>', esc_html( sprintf( __( '%s voucher', 'wp-routable' ), $voucher->method_name() ) ) );
		foreach ( self::rows( $voucher ) as $label => $value ) {
			printf( '<strong>%s:</strong> %s<br />', esc_html( $label ), esc_html( $value ) );
		}
		echo '</p></div>';
	}

	/**
	 * The method an order is paid later with; null when it isn't.
	 *
	 * @param \WC_Order $order The order.
	 */
	private static function paid_later_with( \WC_Order $order ): ?Method {
		$voucher = Voucher::of_order( $order );
		$ids     = array(
			(string) CheckoutMethods::of_gateway( $order->get_payment_method( 'edit' ) ), // The saved ID, before order_gateway changes it.
			(string) $order->get_meta( OrderMeta::METHOD ),
			(string) $order->get_meta( OrderMeta::PAYING_WITH ),
			null === $voucher ? '' : $voucher->method,
		);
		foreach ( $ids as $id ) {
			$method = Method::find( $id );
			if ( null !== $method && $method->pays_later() ) {
				return $method;
			}
		}

		return null;
	}

	/**
	 * The voucher of one of this plugin's orders still waiting for payment; null otherwise.
	 *
	 * @param mixed $order The order.
	 */
	private static function waiting_voucher( $order ): ?Voucher {
		if ( ! $order instanceof \WC_Order || ! Plugin::is_gateway( $order->get_payment_method() ) || ! $order->has_status( self::WAITING ) ) {
			return null;
		}

		return Voucher::of_order( $order );
	}

	/**
	 * A voucher's details by label, in order: the entity only when it has one.
	 *
	 * @param Voucher $voucher The voucher.
	 * @return array<string, string>
	 */
	private static function rows( Voucher $voucher ): array {
		$rows = array();
		if ( '' !== $voucher->entity ) {
			$rows[ __( 'Entity', 'wp-routable' ) ] = $voucher->entity;
		}
		$rows[ __( 'Reference', 'wp-routable' ) ] = $voucher->reference;
		$rows[ __( 'Amount', 'wp-routable' ) ]    = $voucher->amount_text();
		$rows[ __( 'Pay by', 'wp-routable' ) ]    = (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $voucher->expires_at->getTimestamp() );

		return $rows;
	}
}
