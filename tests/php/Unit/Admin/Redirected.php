<?php
/**
 * Thrown by the wp_safe_redirect stub in admin tests.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Admin;

/**
 * Carries the URL a handler redirected to.
 */
final class Redirected extends \Exception {

	/**
	 * @param string $url Where to.
	 */
	public function __construct( public readonly string $url ) {
		parent::__construct( 'Redirected to ' . $url );
	}
}
