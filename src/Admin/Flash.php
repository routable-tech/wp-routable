<?php
/**
 * Notices carried across a redirect (post, redirect, get).
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

/**
 * One short-lived transient per user: the notices to show on the next page, the input to mark, and what the
 * merchant typed (never a secret key) so the form can show it again.
 */
final class Flash {

	/** Transient prefix; the user's ID follows. */
	public const TRANSIENT_PREFIX = 'routable_notice_';

	/** Seconds a flash waits for the next page. */
	public const TTL = 60;

	/**
	 * Adds a notice for the next page.
	 *
	 * @param string                $type    `success`, `error`, `warning` or `info`.
	 * @param string                $message Plain text (escaped on output).
	 * @param string                $field   The input to mark, or ''.
	 * @param array<string, string> $old     Input to show again: name => value.
	 */
	public static function add( string $type, string $message, string $field = '', array $old = array() ): void {
		$flash              = self::peek();
		$flash['notices'][] = array(
			'type'    => in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info',
			'message' => $message,
		);
		$flash['field']     = '' !== $field ? $field : $flash['field'];
		$flash['old']       = $old + $flash['old'];
		set_transient( self::key(), $flash, self::TTL );
	}

	/**
	 * Takes what's waiting (and forgets it).
	 *
	 * @return array{notices: list<array{type: string, message: string}>, field: string, old: array<string, string>}
	 */
	public static function take(): array {
		$flash = self::peek();
		delete_transient( self::key() );

		return $flash;
	}

	/**
	 * What's waiting, without forgetting it.
	 *
	 * @return array{notices: list<array{type: string, message: string}>, field: string, old: array<string, string>}
	 */
	private static function peek(): array {
		$stored = get_transient( self::key() );
		$flash  = array(
			'notices' => array(),
			'field'   => '',
			'old'     => array(),
		);
		if ( ! is_array( $stored ) ) {
			return $flash;
		}
		foreach ( is_array( $stored['notices'] ?? null ) ? $stored['notices'] : array() as $notice ) {
			if ( is_array( $notice ) && is_string( $notice['type'] ?? null ) && is_string( $notice['message'] ?? null ) ) {
				$flash['notices'][] = array(
					'type'    => $notice['type'],
					'message' => $notice['message'],
				);
			}
		}
		$flash['field'] = is_string( $stored['field'] ?? null ) ? $stored['field'] : '';
		foreach ( is_array( $stored['old'] ?? null ) ? $stored['old'] : array() as $name => $value ) {
			if ( is_string( $name ) && is_string( $value ) ) {
				$flash['old'][ $name ] = $value;
			}
		}

		return $flash;
	}

	/**
	 * This user's transient.
	 */
	private static function key(): string {
		return self::TRANSIENT_PREFIX . get_current_user_id();
	}
}
