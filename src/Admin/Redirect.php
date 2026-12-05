<?php
/**
 * Redirects after an admin post.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

/**
 * Post, redirect, get: every handled admin post ends here.
 */
final class Redirect {

	/**
	 * Redirects to an admin URL and stops.
	 *
	 * @param string $url Where to.
	 */
	public static function to( string $url ): never {
		wp_safe_redirect( $url );
		exit;
	}
}
