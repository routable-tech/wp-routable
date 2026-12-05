<?php
/**
 * WooCommerce Blocks' IntegrationInterface.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Automattic\WooCommerce\Blocks\Integrations;

/**
 * A Blocks integration.
 */
interface IntegrationInterface {

	/**
	 * @return string
	 */
	public function get_name();

	/**
	 * @return void
	 */
	public function initialize();

	/**
	 * @return list<string>
	 */
	public function get_script_handles();

	/**
	 * @return list<string>
	 */
	public function get_editor_script_handles();

	/**
	 * @return array<string, mixed>
	 */
	public function get_script_data();
}
