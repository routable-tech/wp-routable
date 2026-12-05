<?php
/**
 * A component that adds its own WordPress hooks.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Contracts;

/**
 * {@see \Routable\Woo\Plugin::init()} calls register() on each component once WooCommerce has loaded. A component
 * adds hooks there and does no other work: everything else runs inside those hooks.
 */
interface Registrable {

	/**
	 * Adds the component's actions and filters.
	 */
	public function register(): void;
}
