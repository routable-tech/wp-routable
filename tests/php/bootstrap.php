<?php
/**
 * PHPUnit bootstrap: Composer's dev autoloader (the plugin's classes, the SDK, the test fakes), then the small fakes of
 * the WordPress and WooCommerce classes the plugin uses. No WordPress is loaded.
 *
 * WordPress functions are mocked per test with Brain Monkey ({@see \Routable\Woo\Tests\TestCase}). The classes under
 * tests/php/Stubs/ behave like the real ones for the parts the plugin uses, plus a few test helpers (save counts,
 * notes added, declarations made); see each file. SDK transport: {@see \Routable\Woo\Tests\Fakes\FakeHttpClient}.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/wordpress/' );

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// Parents before children.
$routable_stubs = array(
	'WordPress/WP_Error.php',
	'WordPress/WP_HTTP_Response.php',
	'WordPress/WP_REST_Response.php',
	'WordPress/WP_REST_Request.php',
	'WordPress/WP_REST_Server.php',
	'WooCommerce/WC_Logger_Interface.php',
	'WooCommerce/WC_Meta_Data.php',
	'WooCommerce/WC_Data.php',
	'WooCommerce/WC_Product.php',
	'WooCommerce/WC_Order_Item.php',
	'WooCommerce/WC_Order_Item_Product.php',
	'WooCommerce/WC_Order_Item_Shipping.php',
	'WooCommerce/WC_Order_Item_Fee.php',
	'WooCommerce/WC_Order_Item_Coupon.php',
	'WooCommerce/WC_Abstract_Order.php',
	'WooCommerce/WC_Order.php',
	'WooCommerce/WC_Order_Refund.php',
	'WooCommerce/WC_Settings_API.php',
	'WooCommerce/WC_Payment_Gateway.php',
	'WooCommerce/Automattic/IntegrationInterface.php',
	'WooCommerce/Automattic/PaymentMethodTypeInterface.php',
	'WooCommerce/Automattic/AbstractPaymentMethodType.php',
	'WooCommerce/Automattic/PaymentMethodRegistry.php',
	'WooCommerce/Automattic/FeaturesUtil.php',
);
foreach ( $routable_stubs as $routable_stub ) {
	require __DIR__ . '/Stubs/' . $routable_stub;
}
unset( $routable_stubs, $routable_stub );
