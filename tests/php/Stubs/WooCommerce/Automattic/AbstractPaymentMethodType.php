<?php
/**
 * Fake of WooCommerce Blocks' AbstractPaymentMethodType (same defaults).
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Automattic\WooCommerce\Blocks\Payments\Integrations;

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodTypeInterface;

/**
 * Base of a Checkout block payment method.
 */
abstract class AbstractPaymentMethodType implements PaymentMethodTypeInterface {

	/**
	 * Payment method name.
	 *
	 * @var string
	 */
	protected $name = '';

	/**
	 * Settings.
	 *
	 * @var array<string, mixed>
	 */
	protected $settings = array();

	public function get_name() {
		return $this->name;
	}

	public function is_active() {
		return true;
	}

	public function get_payment_method_script_handles() {
		return array();
	}

	public function get_payment_method_script_handles_for_admin() {
		return $this->get_payment_method_script_handles();
	}

	public function get_supported_features() {
		return array( 'products' );
	}

	public function get_payment_method_data() {
		return array();
	}

	public function get_script_handles() {
		return $this->get_payment_method_script_handles();
	}

	public function get_editor_script_handles() {
		return $this->get_payment_method_script_handles_for_admin();
	}

	public function get_script_data() {
		return $this->get_payment_method_data();
	}

	/**
	 * @param string $name          Setting.
	 * @param mixed  $default_value Default.
	 * @return mixed
	 */
	protected function get_setting( $name, $default_value = '' ) {
		return $this->settings[ $name ] ?? $default_value;
	}
}
