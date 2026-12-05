<?php
/**
 * A per-order lock around creating a payment, and around changing the order's status.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

/**
 * Owner: builder 2.
 *
 * Atomic across PHP workers: one row `_routable_lock_{scope}{order_id}` in the options table, inserted with
 * `INSERT IGNORE` (the table's unique option name lets one caller in; `add_option()` isn't atomic, it upserts), not
 * autoloaded, its value the expiry time. A lock past its expiry (a crashed request) is taken over: only the expired
 * value read is deleted, so two takers can't both win. Written and read straight in the table, never through the
 * options cache, as WordPress core's own upgrader lock does.
 *
 * Two scopes: '' (paying the order, {@see PaymentProcessor}) and {@see self::STATUS} (marking it paid or failed,
 * {@see StatusSync}). They're separate rows, so a payment being made can still apply its own answer.
 */
final class OrderLock {

	public const OPTION_PREFIX = '_routable_lock_';

	/** The scope of the order's status change. */
	public const STATUS = 'status_';

	/**
	 * Takes the lock.
	 *
	 * @param int    $order_id    `$order->get_id()`.
	 * @param int    $ttl_seconds How long it holds if never released.
	 * @param string $scope       '' or {@see self::STATUS}.
	 * @return bool Whether this caller holds it now.
	 */
	public function acquire( int $order_id, int $ttl_seconds = 60, string $scope = '' ): bool {
		$name = self::name( $order_id, $scope );
		if ( $this->insert( $name, time() + max( 1, $ttl_seconds ) ) ) {
			return true;
		}

		global $wpdb;
		$held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock must bypass the options cache.
		if ( null === $held || (int) $held >= time() ) {
			return false;
		}

		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, (string) $held ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See above.
		wp_cache_delete( $name, 'options' );

		return 1 === $deleted && $this->insert( $name, time() + max( 1, $ttl_seconds ) );
	}

	/**
	 * Releases the lock (always in a `finally`).
	 *
	 * @param int    $order_id `$order->get_id()`.
	 * @param string $scope    '' or {@see self::STATUS}.
	 */
	public function release( int $order_id, string $scope = '' ): void {
		global $wpdb;
		$name = self::name( $order_id, $scope );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See acquire().
		wp_cache_delete( $name, 'options' );
	}

	/**
	 * The row's option name.
	 *
	 * @param int    $order_id The order.
	 * @param string $scope    The scope.
	 */
	private static function name( int $order_id, string $scope ): string {
		return self::OPTION_PREFIX . ( self::STATUS === $scope ? self::STATUS : '' ) . $order_id;
	}

	/**
	 * Inserts the lock row unless one exists.
	 *
	 * @param string $name   The option name.
	 * @param int    $expiry Unix time it lapses.
	 * @return bool Whether this call inserted it.
	 * @phpstan-impure
	 */
	private function insert( string $name, int $expiry ): bool {
		global $wpdb;

		return 1 === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) $expiry ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See acquire().
	}
}
