<?php
/**
 * Fake of WordPress's WP_REST_Response.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * A REST answer; an error from status 400 up.
 */
class WP_REST_Response extends WP_HTTP_Response {

	public function is_error() {
		return $this->get_status() >= 400;
	}
}
