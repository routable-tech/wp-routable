<?php
/**
 * WooCommerce's WC_Logger_Interface (what wc_get_logger() returns).
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * PSR-3 style levels plus the legacy add().
 */
interface WC_Logger_Interface {

	/**
	 * @param string $handle  Source.
	 * @param string $message Message.
	 * @param string $level   Level.
	 * @return bool
	 */
	public function add( $handle, $message, $level = 'notice' );

	/**
	 * @param string               $level   Level.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context (`source` names the log).
	 */
	public function log( $level, $message, $context = array() );

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function emergency( $message, $context = array() );

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function alert( $message, $context = array() );

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function critical( $message, $context = array() );

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function error( $message, $context = array() );

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function warning( $message, $context = array() );

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function notice( $message, $context = array() );

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function info( $message, $context = array() );

	/**
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function debug( $message, $context = array() );
}
