<?php
/**
 * Tests for the WooCommerce class fakes under tests/php/Stubs/.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Infrastructure;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Automattic\WooCommerce\Utilities\FeaturesUtil;
use Brain\Monkey\Functions;
use Routable\Woo\Tests\Fakes\FakeBlocksMethod;
use Routable\Woo\Tests\Fakes\FakeGateway;
use Routable\Woo\Tests\TestCase;

final class WooCommerceStubsTest extends TestCase {

	public function testOrderMetaIsReadBackAndSavesAreCounted(): void {
		$order = new \WC_Order( 42 );

		$this->assertSame( 42, $order->get_id() );
		$this->assertSame( '', $order->get_meta( '_routable_payment_id' ) );
		$this->assertSame( array(), $order->get_meta( '_routable_payment_id', false ) );
		$this->assertFalse( $order->meta_exists( '_routable_payment_id' ) );

		$order->update_meta_data( '_routable_payment_id', 'pay_1' );
		$order->update_meta_data( '_routable_payment_id', 'pay_2' );
		$order->add_meta_data( '_routable_note', 'a' );
		$order->add_meta_data( '_routable_note', 'b' );

		$this->assertSame( 'pay_2', $order->get_meta( '_routable_payment_id' ) );
		$all = $order->get_meta( '_routable_note', false );
		$this->assertContainsOnlyInstancesOf( \WC_Meta_Data::class, $all );
		$this->assertSame( array( 'a', 'b' ), array_map( fn ( \WC_Meta_Data $meta ) => $meta->value, $all ) );
		$this->assertSame( '_routable_note', $all[0]->key );
		$this->assertSame(
			array(
				'id'    => null,
				'key'   => '_routable_note',
				'value' => 'a',
			),
			$all[0]->get_data()
		);
		$this->assertSame( 0, $order->get_save_count() );
		$this->assertSame( 42, $order->save() );
		$this->assertSame( 1, $order->get_save_count() );

		$order->delete_meta_data( '_routable_note' );
		$this->assertFalse( $order->meta_exists( '_routable_note' ) );
	}

	public function testOrderDefaultsAndSetters(): void {
		$order = new \WC_Order( 7 );

		$this->assertSame( 'pending', $order->get_status() );
		$this->assertSame( 'USD', $order->get_currency() );
		$this->assertSame( 0.0, $order->get_total() );
		$this->assertSame( '7', $order->get_order_number() );
		$this->assertSame( 'shop_order', $order->get_type() );
		$this->assertTrue( $order->needs_payment() === false );

		$order->set_total( '19.99' );
		$order->set_currency( 'EUR' );
		$order->set_order_key( 'wc_order_abc' );
		$order->set_billing_email( 'buyer@example.com' );
		$order->set_billing_first_name( 'Ada' );
		$order->set_billing_last_name( 'Lovelace' );
		$order->set_billing_country( 'IE' );
		$order->set_payment_method( 'routable' );
		$order->set_customer_ip_address( '203.0.113.9' );

		$this->assertSame( 19.99, $order->get_total() );
		$this->assertSame( 'EUR', $order->get_currency() );
		$this->assertSame( 'wc_order_abc', $order->get_order_key() );
		$this->assertTrue( $order->key_is_valid( 'wc_order_abc' ) );
		$this->assertFalse( $order->key_is_valid( 'wc_order_xyz' ) );
		$this->assertSame( 'buyer@example.com', $order->get_billing_email() );
		$this->assertSame( 'Ada', $order->get_billing_first_name() );
		$this->assertSame( 'Lovelace', $order->get_billing_last_name() );
		$this->assertSame( 'IE', $order->get_billing_country() );
		$this->assertSame( 'routable', $order->get_payment_method() );
		$this->assertSame( '203.0.113.9', $order->get_customer_ip_address() );
		$this->assertTrue( $order->needs_payment() );
	}

	public function testOrderUrlsCarryTheIdAndKey(): void {
		$order = new \WC_Order( 42 );
		$order->set_order_key( 'wc_order_abc' );

		$this->assertSame( 'https://shop.example/checkout/order-received/42/?key=wc_order_abc', $order->get_checkout_order_received_url() );
		$this->assertSame( 'https://shop.example/checkout/order-pay/42/?pay_for_order=true&key=wc_order_abc', $order->get_checkout_payment_url() );
		$this->assertSame( 'https://shop.example/my-account/view-order/42/', $order->get_view_order_url() );
		$this->assertSame( 'https://shop.example/wp-admin/admin.php?page=wc-orders&action=edit&id=42', $order->get_edit_order_url() );
	}

	public function testPaymentCompleteMarksThePaidStatusAndTransaction(): void {
		$order = new \WC_Order( 42 );
		$order->set_total( '10.00' );

		$this->assertTrue( $order->payment_complete( 'pay_1' ) );
		$this->assertSame( 'processing', $order->get_status() );
		$this->assertSame( 'pay_1', $order->get_transaction_id() );
		$this->assertTrue( $order->is_paid() );
		$this->assertFalse( $order->needs_payment() );
		$this->assertSame( 1, $order->get_payment_complete_count() );
		$this->assertSame( 1, $order->get_save_count() );
	}

	public function testUpdateStatusAddsANoteAndSaves(): void {
		$order = new \WC_Order( 42 );
		$order->set_total( '10.00' );

		$this->assertTrue( $order->update_status( 'wc-failed', 'Card declined.' ) );
		$this->assertSame( 'failed', $order->get_status() );
		$this->assertTrue( $order->has_status( 'failed' ) );
		$this->assertTrue( $order->has_status( array( 'pending', 'failed' ) ) );
		$this->assertSame(
			array(
				array(
					'note'     => 'Card declined.',
					'customer' => false,
				),
			),
			$order->get_added_notes()
		);
		$this->assertSame( 1, $order->get_save_count() );
		$this->assertTrue( $order->needs_payment() );
	}

	public function testOrderNotesAreRecorded(): void {
		$order = new \WC_Order( 42 );

		$this->assertSame( 1, $order->add_order_note( 'Payment pay_1 created.' ) );
		$this->assertSame( 2, $order->add_order_note( 'Thanks!', 1 ) );
		$this->assertSame(
			array(
				array(
					'note'     => 'Payment pay_1 created.',
					'customer' => false,
				),
				array(
					'note'     => 'Thanks!',
					'customer' => true,
				),
			),
			$order->get_added_notes()
		);
	}

	public function testOrderBreakdownItemsByType(): void {
		$order   = new \WC_Order( 42 );
		$product = new \WC_Product( 5 );
		$product->set_sku( 'TSHIRT-M' );
		$product->set_name( 'T-shirt' );

		$line = new \WC_Order_Item_Product();
		$line->set_name( 'T-shirt' );
		$line->set_quantity( 2 );
		$line->set_subtotal( '20.00' );
		$line->set_total( '18.00' );
		$line->set_total_tax( '3.60' );
		$line->set_product( $product );

		$shipping = new \WC_Order_Item_Shipping();
		$shipping->set_name( 'Flat rate' );
		$shipping->set_total( '5.00' );

		$fee = new \WC_Order_Item_Fee();
		$fee->set_name( 'Gift wrap' );
		$fee->set_total( '1.50' );

		$coupon = new \WC_Order_Item_Coupon();
		$coupon->set_code( 'save2' );
		$coupon->set_discount( '2.00' );

		$order->add_item( $line );
		$order->add_item( $shipping );
		$order->add_item( $fee );
		$order->add_item( $coupon );
		$order->set_shipping_total( '5.00' );
		$order->set_discount_total( '2.00' );
		$order->set_cart_tax( '3.60' );
		$order->set_shipping_tax( '0.00' );
		$order->set_total_tax( '3.60' );
		$order->set_prices_include_tax( false );

		$lines = $order->get_items();
		$this->assertCount( 1, $lines );
		$first = reset( $lines );
		$this->assertInstanceOf( \WC_Order_Item_Product::class, $first );
		$this->assertSame( 42, $first->get_order_id() );
		$this->assertSame( 2, $first->get_quantity() );
		$this->assertSame( '18.00', $first->get_total() );
		$this->assertSame( '20.00', $first->get_subtotal() );
		$this->assertSame( '3.60', $first->get_total_tax() );
		$this->assertSame( 'TSHIRT-M', $first->get_product()?->get_sku() );
		$this->assertSame( 5, $first->get_product_id() );
		$this->assertSame( 'line_item', $first->get_type() );

		$this->assertCount( 4, $order->get_items( array( 'line_item', 'shipping', 'fee', 'coupon' ) ) );
		$this->assertCount( 1, $order->get_fees() );
		$this->assertCount( 1, $order->get_shipping_methods() );
		$this->assertCount( 1, $order->get_coupons() );
		$this->assertSame( 'Flat rate', current( $order->get_shipping_methods() )->get_name() );
		$this->assertSame( '1.50', current( $order->get_fees() )->get_total() );
		$this->assertSame( 'save2', current( $order->get_coupons() )->get_code() );
		$this->assertSame( '2.00', current( $order->get_coupons() )->get_discount() );
		$this->assertSame( '5.00', $order->get_shipping_total() );
		$this->assertSame( '2.00', $order->get_discount_total() );
		$this->assertSame( 3.6, $order->get_cart_tax() );
		$this->assertSame( '0.00', $order->get_shipping_tax() );
		$this->assertSame( 3.6, $order->get_total_tax() );
		$this->assertFalse( $order->get_prices_include_tax() );
	}

	public function testItemIdsAreUniquePerOrder(): void {
		$order = new \WC_Order( 1 );
		$a     = new \WC_Order_Item_Product();
		$b     = new \WC_Order_Item_Fee();
		$order->add_item( $a );
		$order->add_item( $b );

		$this->assertNotSame( 0, $a->get_id() );
		$this->assertNotSame( $a->get_id(), $b->get_id() );
		$this->assertSame( array( $a->get_id() ), array_keys( $order->get_items() ) );
	}

	public function testRefundsBelongToTheirOrder(): void {
		$order = new \WC_Order( 42 );
		$order->set_total( '30.00' );
		$refund = new \WC_Order_Refund( 99 );
		$refund->set_amount( '12.50' );
		$refund->set_reason( 'Damaged' );
		$refund->set_parent_id( 42 );
		$order->add_refund( $refund );

		$this->assertNotInstanceOf( \WC_Order::class, $refund );
		$this->assertInstanceOf( \WC_Abstract_Order::class, $refund );
		$this->assertSame( 'shop_order_refund', $refund->get_type() );
		$this->assertSame( 12.5, $refund->get_amount() );
		$this->assertSame( 'Damaged', $refund->get_reason() );
		$this->assertSame( 42, $refund->get_parent_id() );
		$this->assertSame( array( $refund ), $order->get_refunds() );
		$this->assertSame( 12.5, $order->get_total_refunded() );
		$this->assertSame( 17.5, $order->get_remaining_refund_amount() );

		$refund->update_meta_data( '_routable_refund_id', 're_1' );
		$this->assertSame( 're_1', $refund->get_meta( '_routable_refund_id' ) );
	}

	public function testGatewaySettingsComeFromTheOptionWithFieldDefaults(): void {
		Functions\expect( 'get_option' )->once()->with( 'woocommerce_fake_settings', null )->andReturn( array( 'title' => 'Card' ) );

		$gateway = new FakeGateway();
		$gateway->init_settings();

		$this->assertSame( 'woocommerce_fake_settings', $gateway->get_option_key() );
		$this->assertSame( 'Card', $gateway->get_option( 'title' ) );
		$this->assertSame( 'no', $gateway->get_option( 'enabled' ) );
		$this->assertSame( '', $gateway->get_option( 'unknown' ) );
		$this->assertSame( 'fallback', $gateway->get_option( 'unknown', 'fallback' ) );
		$this->assertSame( 'no', $gateway->enabled );
		$this->assertSame( 'woocommerce_fake_title', $gateway->get_field_key( 'title' ) );
	}

	public function testGatewayAvailabilityTitleSupportsAndReturnUrl(): void {
		Functions\when( 'get_option' )->justReturn( array( 'enabled' => 'yes' ) );
		$gateway = new FakeGateway();
		$gateway->init_settings();
		$order = new \WC_Order( 3 );
		$order->set_order_key( 'wc_order_k' );

		$this->assertTrue( $gateway->is_available() );
		$this->assertSame( 'Fake', $gateway->get_title() );
		$this->assertTrue( $gateway->supports( 'refunds' ) );
		$this->assertFalse( $gateway->supports( 'tokenization' ) );
		$this->assertSame( $order->get_checkout_order_received_url(), $gateway->get_return_url( $order ) );
		$this->assertSame( array(), $gateway->process_payment( 3 ) );
		$this->assertFalse( $gateway->process_refund( 3 ) );
	}

	public function testGatewayUpdateOptionWritesTheOption(): void {
		Functions\when( 'get_option' )->justReturn( array() );
		Functions\expect( 'update_option' )->once()->with( 'woocommerce_fake_settings', \Mockery::on( fn ( $v ) => 'Card' === $v['title'] ), 'yes' )->andReturn( true );
		$gateway = new FakeGateway();
		$gateway->init_settings();

		$this->assertTrue( $gateway->update_option( 'title', 'Card' ) );
		$this->assertSame( 'Card', $gateway->get_option( 'title' ) );
	}

	public function testGatewayGetOptionLoadsTheSettingsOnFirstUse(): void {
		Functions\expect( 'get_option' )->once()->andReturn( false );
		$gateway = new FakeGateway();

		$this->assertSame( 'Pay', $gateway->get_option( 'title' ) );
		$this->assertSame( 'no', $gateway->get_option( 'enabled' ) );
	}

	public function testGatewaySettingsHtmlErrorsAndRefundability(): void {
		Functions\when( 'get_option' )->justReturn( array() );
		$gateway = new FakeGateway();
		$gateway->init_settings();

		$html = $gateway->generate_settings_html( array( 'title' => array( 'type' => 'text' ) ), false );
		$this->assertSame( '<tr data-field="woocommerce_fake_title"></tr>', $html );
		$this->assertSame( array( array( 'title' => array( 'type' => 'text' ) ) ), $gateway->get_generated_settings() );

		ob_start();
		$gateway->generate_settings_html();
		$this->assertSame( '<tr data-field="woocommerce_fake_enabled"></tr><tr data-field="woocommerce_fake_title"></tr>', ob_get_clean() );

		$gateway->add_error( 'Bad key.' );
		$this->assertSame( array( 'Bad key.' ), $gateway->get_errors() );

		$this->assertTrue( $gateway->can_refund_order( new \WC_Order( 1 ) ) );
		$this->assertFalse( $gateway->can_refund_order( null ) );
		$this->assertSame( 'https://shop.example/checkout/order-received/', $gateway->get_return_url() );
		$this->assertTrue( $gateway->validate_fields() );
	}

	public function testGatewayPostDataComesFromTheDataProperty(): void {
		$gateway       = new FakeGateway();
		$gateway->data = array( 'woocommerce_fake_title' => 'Card' );

		$this->assertSame( array( 'woocommerce_fake_title' => 'Card' ), $gateway->get_post_data() );
	}

	public function testBlocksPaymentMethodTypeAndRegistry(): void {
		$method   = new FakeBlocksMethod();
		$registry = new PaymentMethodRegistry();
		$registry->register( $method );

		$this->assertSame( 'fake', $method->get_name() );
		$this->assertTrue( $method->is_active() );
		$this->assertSame( array( 'products' ), $method->get_supported_features() );
		$this->assertSame( array(), $method->get_payment_method_data() );
		$this->assertSame( array(), $method->get_script_handles() );
		$this->assertTrue( $registry->is_registered( 'fake' ) );
		$this->assertSame( $method, $registry->get_registered( 'fake' ) );
		$this->assertSame( array( 'fake' => $method ), $registry->get_all_registered() );
		$this->assertFalse( $registry->register( $method ) );
	}

	public function testFeaturesUtilRecordsDeclarations(): void {
		FeaturesUtil::reset();
		FeaturesUtil::declare_compatibility( 'custom_order_tables', '/p/wp-routable.php', true );

		$this->assertSame( array( array( 'custom_order_tables', '/p/wp-routable.php', true ) ), FeaturesUtil::declarations() );

		FeaturesUtil::reset();
		$this->assertSame( array(), FeaturesUtil::declarations() );
	}

	public function testTheLoggerInterfaceExists(): void {
		$this->assertTrue( interface_exists( \WC_Logger_Interface::class ) );
		$this->assertTrue( is_subclass_of( FakeBlocksMethod::class, AbstractPaymentMethodType::class ) );
	}
}
