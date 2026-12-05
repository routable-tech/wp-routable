<?php
/**
 * Tests for Items.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Payments;

use Routable\Woo\Payments\Items;

final class ItemsTest extends PaymentsTestCase {

	/**
	 * A product line.
	 *
	 * @param string $name         The name.
	 * @param int    $quantity     How many.
	 * @param string $subtotal     Before discounts, excluding tax.
	 * @param string $subtotal_tax Tax on the subtotal.
	 * @param string $sku          The product's SKU.
	 */
	private function line( string $name, int $quantity, string $subtotal, string $subtotal_tax = '0', string $sku = '' ): \WC_Order_Item_Product {
		$product = new \WC_Product( 5 );
		$product->set_sku( $sku );
		$product->set_name( 'Catalogue name' );
		$line = new \WC_Order_Item_Product();
		$line->set_product( $product );
		$line->set_name( $name );
		$line->set_quantity( $quantity );
		$line->set_subtotal( $subtotal );
		$line->set_subtotal_tax( $subtotal_tax );
		$line->set_total( $subtotal );
		$line->set_total_tax( $subtotal_tax );

		return $line;
	}

	/**
	 * A shipping line.
	 *
	 * @param string $name  The name.
	 * @param string $total Excluding tax.
	 * @param string $tax   Its tax.
	 */
	private function shipping( string $name, string $total, string $tax = '0' ): \WC_Order_Item_Shipping {
		$shipping = new \WC_Order_Item_Shipping();
		$shipping->set_name( $name );
		$shipping->set_total( $total );
		$shipping->set_total_tax( $tax );

		return $shipping;
	}

	/**
	 * A fee line.
	 *
	 * @param string $name  The name.
	 * @param string $total Excluding tax.
	 * @param string $tax   Its tax.
	 */
	private function fee( string $name, string $total, string $tax = '0' ): \WC_Order_Item_Fee {
		$fee = new \WC_Order_Item_Fee();
		$fee->set_name( $name );
		$fee->set_total( $total );
		$fee->set_total_tax( $tax );

		return $fee;
	}

	/**
	 * A coupon line.
	 *
	 * @param string $code     The code.
	 * @param string $discount The discount.
	 */
	private function coupon( string $code, string $discount ): \WC_Order_Item_Coupon {
		$coupon = new \WC_Order_Item_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount( $discount );

		return $coupon;
	}

	/**
	 * The excluding-tax order of the stubs' example: 2 T-shirts, shipping, a fee, a coupon, tax.
	 */
	private function exclusive_order(): \WC_Order {
		$order = $this->order( 42, '28.10' );
		$order->add_item( $this->line( 'T-shirt', 2, '20.00', '4.00', 'TSHIRT-M' ) );
		$order->add_item( $this->shipping( 'Flat rate', '5.00' ) );
		$order->add_item( $this->fee( 'Gift wrap', '1.50' ) );
		$order->add_item( $this->coupon( 'save2', '2.00' ) );
		$order->set_prices_include_tax( false );
		$order->set_discount_total( '2.00' );
		$order->set_discount_tax( '0.40' );
		$order->set_total_tax( '3.60' );

		return $order;
	}

	public function testPricesExcludingTaxGetATaxLineAndOneDiscountLine(): void {
		$this->assertSame(
			array(
				array(
					'name'        => 'T-shirt',
					'sku'         => 'TSHIRT-M',
					'quantity'    => 2,
					'unit_amount' => 1000,
				),
				array(
					'name'        => 'Flat rate',
					'quantity'    => 1,
					'unit_amount' => 500,
				),
				array(
					'name'        => 'Gift wrap',
					'quantity'    => 1,
					'unit_amount' => 150,
				),
				array(
					'name'        => 'Tax',
					'quantity'    => 1,
					'unit_amount' => 360,
				),
				array(
					'name'        => 'Discount (save2)',
					'quantity'    => 1,
					'unit_amount' => -200,
				),
			),
			Items::for_order( $this->exclusive_order(), 2810, 'EUR' )
		);
	}

	public function testPricesIncludingTaxCarryTheTaxInEachLine(): void {
		$order = $this->order( 42, '27.60' );
		$order->add_item( $this->line( 'T-shirt', 2, '20.00', '4.00' ) );
		$order->add_item( $this->shipping( 'Flat rate', '5.00', '1.00' ) );
		$order->add_item( $this->fee( 'Gift wrap', '1.00', '0.20' ) );
		$order->add_item( $this->coupon( 'save2', '2.00' ) );
		$order->set_prices_include_tax( true );
		$order->set_discount_total( '2.00' );
		$order->set_discount_tax( '0.40' );
		$order->set_total_tax( '4.80' );

		$this->assertSame(
			array(
				array(
					'name'        => 'T-shirt',
					'quantity'    => 2,
					'unit_amount' => 1200,
				),
				array(
					'name'        => 'Flat rate',
					'quantity'    => 1,
					'unit_amount' => 600,
				),
				array(
					'name'        => 'Gift wrap',
					'quantity'    => 1,
					'unit_amount' => 120,
				),
				array(
					'name'        => 'Discount (save2)',
					'quantity'    => 1,
					'unit_amount' => -240,
				),
			),
			Items::for_order( $order, 2880, 'EUR' )
		);
	}

	public function testNothingWhenTheLinesDoNotAddUp(): void {
		$this->assertSame( array(), Items::for_order( $this->exclusive_order(), 2811, 'EUR' ) );
		$this->assertSame( array(), Items::for_order( $this->exclusive_order(), 2809, 'EUR' ) );
	}

	public function testALineThatDoesNotDivideIsOneLineOfItsTotal(): void {
		$order = $this->order( 42, '10.00' );
		$order->add_item( $this->line( 'Pen', 3, '10.00' ) );

		$this->assertSame(
			array(
				array(
					'name'        => 'Pen × 3',
					'quantity'    => 1,
					'unit_amount' => 1000,
				),
			),
			Items::for_order( $order, 1000, 'EUR' )
		);
	}

	public function testMoreThanTheApiQuantityLimitIsOneLine(): void {
		$order = $this->order( 42, '200.01' );
		$order->add_item( $this->line( 'Bolt', 10001, '100.01' ) );
		$order->add_item( $this->line( 'Nut', 10000, '100.00' ) );

		$items = Items::for_order( $order, 20001, 'EUR' );

		$this->assertSame( 'Bolt × 10001', $items[0]['name'] );
		$this->assertSame( 1, $items[0]['quantity'] );
		$this->assertSame( 10001, $items[0]['unit_amount'] );
		$this->assertSame( 10000, $items[1]['quantity'] );
		$this->assertSame( 1, $items[1]['unit_amount'] );
	}

	public function testMoreThanFiftyLinesSendsNothing(): void {
		$order = $this->order( 42, '51.00' );
		for ( $i = 0; $i < 51; $i++ ) {
			$order->add_item( $this->line( 'Sticker ' . $i, 1, '1.00' ) );
		}

		$this->assertSame( array(), Items::for_order( $order, 5100, 'EUR' ) );
	}

	public function testExactlyFiftyLinesIsFine(): void {
		$order = $this->order( 42, '50.00' );
		for ( $i = 0; $i < 50; $i++ ) {
			$order->add_item( $this->line( 'Sticker ' . $i, 1, '1.00' ) );
		}

		$this->assertCount( Items::MAX_LINES, Items::for_order( $order, 5000, 'EUR' ) );
	}

	public function testZeroShippingFeesAndTaxAreLeftOut(): void {
		$order = $this->order( 42, '10.00' );
		$order->add_item( $this->line( 'Book', 1, '10.00' ) );
		$order->add_item( $this->shipping( 'Free shipping', '0.00' ) );
		$order->add_item( $this->fee( 'Nothing', '0' ) );
		$order->set_prices_include_tax( false );
		$order->set_total_tax( '0' );

		$this->assertSame(
			array(
				array(
					'name'        => 'Book',
					'quantity'    => 1,
					'unit_amount' => 1000,
				),
			),
			Items::for_order( $order, 1000, 'EUR' )
		);
	}

	public function testAFreeProductIsKept(): void {
		$order = $this->order( 42, '10.00' );
		$order->add_item( $this->line( 'Book', 1, '10.00' ) );
		$order->add_item( $this->line( 'Bookmark', 1, '0' ) );

		$items = Items::for_order( $order, 1000, 'EUR' );

		$this->assertSame( 'Bookmark', $items[1]['name'] );
		$this->assertSame( 0, $items[1]['unit_amount'] );
	}

	public function testANegativeFeeIsANegativeLine(): void {
		$order = $this->order( 42, '9.00' );
		$order->add_item( $this->line( 'Book', 1, '10.00' ) );
		$order->add_item( $this->fee( 'Loyalty', '-1.00' ) );

		$items = Items::for_order( $order, 900, 'EUR' );

		$this->assertSame( -100, $items[1]['unit_amount'] );
	}

	public function testSeveralCouponsShareOneDiscountLine(): void {
		$order = $this->order( 42, '7.00' );
		$order->add_item( $this->line( 'Book', 1, '10.00' ) );
		$order->add_item( $this->coupon( 'A', '1.00' ) );
		$order->add_item( $this->coupon( 'B', '2.00' ) );
		$order->set_discount_total( '3.00' );

		$items = Items::for_order( $order, 700, 'EUR' );

		$this->assertCount( 2, $items );
		$this->assertSame( 'Discount (A, B)', $items[1]['name'] );
		$this->assertSame( -300, $items[1]['unit_amount'] );
	}

	public function testNamesAreCleanedAndCut(): void {
		$order = $this->order( 42, '3.00' );
		$order->add_item( $this->line( '<b>Bold</b> mug', 1, '1.00' ) );
		$order->add_item( $this->line( str_repeat( 'é', 300 ), 1, '1.00' ) );
		$order->add_item( $this->line( '<i></i>', 1, '1.00' ) );

		$items = Items::for_order( $order, 300, 'EUR' );

		$this->assertSame( 'Bold mug', $items[0]['name'] );
		$this->assertSame( 255, mb_strlen( $items[1]['name'] ) );
		$this->assertSame( 'Item', $items[2]['name'] );
	}

	public function testLongSkusAreCutAndEmptyOnesLeftOut(): void {
		$order = $this->order( 42, '2.00' );
		$order->add_item( $this->line( 'A', 1, '1.00', '0', str_repeat( 'S', 120 ) ) );
		$order->add_item( $this->line( 'B', 1, '1.00' ) );

		$items = Items::for_order( $order, 200, 'EUR' );

		$this->assertSame( 100, strlen( (string) $items[0]['sku'] ) );
		$this->assertArrayNotHasKey( 'sku', $items[1] );
	}

	public function testZeroDecimalCurrencies(): void {
		$order = $this->order( 42, '3000' );
		$order->set_currency( 'JPY' );
		$order->add_item( $this->line( 'Tea', 2, '3000' ) );

		$this->assertSame(
			array(
				array(
					'name'        => 'Tea',
					'quantity'    => 2,
					'unit_amount' => 1500,
				),
			),
			Items::for_order( $order, 3000, 'JPY' )
		);
	}

	public function testAnOrderWithoutLinesSendsNothing(): void {
		$this->assertSame( array(), Items::for_order( $this->order(), 4999, 'EUR' ) );
	}
}
