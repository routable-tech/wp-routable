<?php
/**
 * WooCommerce Blocks' PaymentMethodTypeInterface.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Automattic\WooCommerce\Blocks\Payments;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * A Checkout block payment method.
 */
interface PaymentMethodTypeInterface extends IntegrationInterface {

	/**
	 * @return bool
	 */
	public function is_active();

	/**
	 * @return list<string>
	 */
	public function get_payment_method_script_handles();

	/**
	 * @return list<string>
	 */
	public function get_payment_method_script_handles_for_admin();

	/**
	 * @return array<string, mixed>
	 */
	public function get_payment_method_data();

	/**
	 * @return list<string>
	 */
	public function get_supported_features();
}
