<?php
/**
 * Fake of WordPress's WP_REST_Server: the method constants only.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * Method sets used in register_rest_route().
 */
class WP_REST_Server {

	public const READABLE   = 'GET';
	public const CREATABLE  = 'POST';
	public const EDITABLE   = 'POST, PUT, PATCH';
	public const DELETABLE  = 'DELETE';
	public const ALLMETHODS = 'GET, POST, PUT, PATCH, DELETE';
}
