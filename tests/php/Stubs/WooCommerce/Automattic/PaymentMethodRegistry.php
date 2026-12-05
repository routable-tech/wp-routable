<?php
/**
 * Fake of WooCommerce Blocks' PaymentMethodRegistry.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Automattic\WooCommerce\Blocks\Payments;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * Registered payment methods by name; a second registration of a name is refused.
 */
final class PaymentMethodRegistry {

	/**
	 * Name => integration.
	 *
	 * @var array<string, IntegrationInterface>
	 */
	private $registered = array();

	/**
	 * @param IntegrationInterface $integration Payment method.
	 */
	public function register( IntegrationInterface $integration ) {
		$name = $integration->get_name();
		if ( '' === $name || $this->is_registered( $name ) ) {
			return false;
		}
		$this->registered[ $name ] = $integration;

		return true;
	}

	/**
	 * @param string $name Name.
	 */
	public function is_registered( $name ) {
		return isset( $this->registered[ $name ] );
	}

	/**
	 * @param string $name Name.
	 * @return IntegrationInterface|null
	 */
	public function get_registered( $name ) {
		return $this->registered[ $name ] ?? null;
	}

	/**
	 * @return array<string, IntegrationInterface>
	 */
	public function get_all_registered() {
		return $this->registered;
	}

	/**
	 * @param string|IntegrationInterface $name Name or integration.
	 * @return IntegrationInterface|false
	 */
	public function unregister( $name ) {
		$name = $name instanceof IntegrationInterface ? $name->get_name() : $name;
		if ( ! $this->is_registered( $name ) ) {
			return false;
		}
		$integration = $this->registered[ $name ];
		unset( $this->registered[ $name ] );

		return $integration;
	}
}
