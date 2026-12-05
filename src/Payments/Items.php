<?php
/**
 * An order's breakdown as payment items.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

/**
 * Owner: builder 2.
 *
 * WooCommerce's full breakdown: product lines (name, SKU, quantity, unit price before discounts, incl. or excl. tax
 * as the order's prices are entered), shipping lines, fee lines (negative fees are discounts), one tax line when
 * prices exclude tax, and the coupon discount as one negative line. Sent only when
 * `sum(quantity × unit_amount) === amount` exactly, at most 50 lines; otherwise no items at all. A line whose total
 * doesn't divide by its quantity (or whose quantity is over the API's 10000) becomes quantity 1 with the line total
 * and `× n` in its name. Zero shipping, fee, tax and discount lines are left out; free products stay. Names are plain
 * text cut to 255 characters, SKUs to 100.
 */
final class Items {

	/** The API's limit on lines. */
	public const MAX_LINES = 50;

	/** The API's limit on one line's quantity. */
	private const MAX_QUANTITY = 10000;

	/** The API's limit on a name. */
	private const MAX_NAME = 255;

	/** The API's limit on a SKU. */
	private const MAX_SKU = 100;

	/**
	 * Not instantiable.
	 */
	private function __construct() {}

	/**
	 * The items to send, or [] when they wouldn't add up.
	 *
	 * @param \WC_Order $order    The order.
	 * @param int       $amount   The payment amount in minor units.
	 * @param string    $currency ISO 4217.
	 * @return list<array{name: string, sku?: string, quantity: int, unit_amount: int}>
	 */
	public static function for_order( \WC_Order $order, int $amount, string $currency ): array {
		try {
			$items = self::lines( $order, $currency );
		} catch ( \InvalidArgumentException ) {
			return array();
		}
		if ( array() === $items || count( $items ) > self::MAX_LINES ) {
			return array();
		}

		$sum = 0;
		foreach ( $items as $item ) {
			$sum += $item['quantity'] * $item['unit_amount'];
		}

		return $sum === $amount ? $items : array();
	}

	/**
	 * Every line of the order.
	 *
	 * @param \WC_Order $order    The order.
	 * @param string    $currency ISO 4217.
	 * @return list<array{name: string, sku?: string, quantity: int, unit_amount: int}>
	 * @throws \InvalidArgumentException An amount WooCommerce stored isn't a number.
	 */
	private static function lines( \WC_Order $order, string $currency ): array {
		$with_tax = (bool) $order->get_prices_include_tax();
		$items    = array();

		foreach ( $order->get_items( 'line_item' ) as $line ) {
			if ( ! $line instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$total   = Money::to_minor( self::number( $line->get_subtotal() ), $currency );
			$total  += $with_tax ? Money::to_minor( self::number( $line->get_subtotal_tax() ), $currency ) : 0;
			$product = $line->get_product();
			$sku     = $product instanceof \WC_Product ? (string) $product->get_sku() : '';
			$items[] = self::item( (string) $line->get_name(), (int) $line->get_quantity(), $total, $sku );
		}

		foreach ( $order->get_shipping_methods() as $shipping ) {
			$total  = Money::to_minor( self::number( $shipping->get_total() ), $currency );
			$total += $with_tax ? Money::to_minor( self::number( $shipping->get_total_tax() ), $currency ) : 0;
			if ( 0 !== $total ) {
				$items[] = self::item( (string) $shipping->get_name(), 1, $total );
			}
		}

		foreach ( $order->get_fees() as $fee ) {
			$total  = Money::to_minor( self::number( $fee->get_total() ), $currency );
			$total += $with_tax ? Money::to_minor( self::number( $fee->get_total_tax() ), $currency ) : 0;
			if ( 0 !== $total ) {
				$items[] = self::item( (string) $fee->get_name(), 1, $total );
			}
		}

		if ( ! $with_tax ) {
			$tax = Money::to_minor( self::number( $order->get_total_tax() ), $currency );
			if ( 0 !== $tax ) {
				$items[] = self::item( __( 'Tax', 'wp-routable' ), 1, $tax );
			}
		}

		$discount  = Money::to_minor( self::number( $order->get_discount_total() ), $currency );
		$discount += $with_tax ? Money::to_minor( self::number( $order->get_discount_tax() ), $currency ) : 0;
		if ( 0 !== $discount ) {
			$codes = array();
			foreach ( $order->get_coupons() as $coupon ) {
				$codes[] = (string) $coupon->get_code();
			}
			$name = array() === $codes
				? __( 'Discount', 'wp-routable' )
				/* translators: %s: the coupon codes, comma separated. */
				: sprintf( __( 'Discount (%s)', 'wp-routable' ), implode( ', ', $codes ) );
			$items[] = self::item( $name, 1, -abs( $discount ) );
		}

		return $items;
	}

	/**
	 * One item, its unit amount an integer.
	 *
	 * @param string $name     The name as WooCommerce has it.
	 * @param int    $quantity How many.
	 * @param int    $total    The line's total, minor units.
	 * @param string $sku      The SKU, '' for none.
	 * @return array{name: string, sku?: string, quantity: int, unit_amount: int}
	 */
	private static function item( string $name, int $quantity, int $total, string $sku = '' ): array {
		$name = trim( html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$name = '' === $name ? __( 'Item', 'wp-routable' ) : $name;
		if ( $quantity < 1 || $quantity > self::MAX_QUANTITY || 0 !== $total % $quantity ) {
			if ( $quantity > 1 ) {
				/* translators: 1: the product's name, 2: how many. */
				$name = sprintf( __( '%1$s × %2$d', 'wp-routable' ), $name, $quantity );
			}
			$quantity = 1;
			$unit     = $total;
		} else {
			$unit = intdiv( $total, $quantity );
		}

		$item = array( 'name' => mb_substr( $name, 0, self::MAX_NAME ) );
		$sku  = trim( $sku );
		if ( '' !== $sku ) {
			$item['sku'] = mb_substr( $sku, 0, self::MAX_SKU );
		}
		$item['quantity']    = $quantity;
		$item['unit_amount'] = $unit;

		return $item;
	}

	/**
	 * WooCommerce amounts come as strings, floats or ''; '' is zero.
	 *
	 * @param mixed $value The amount.
	 */
	private static function number( mixed $value ): float|int|string {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value;
		}

		return is_string( $value ) && '' !== trim( $value ) ? $value : '0';
	}
}
