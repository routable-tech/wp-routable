<?php
/**
 * A `$wpdb` for tests: just the options rows {@see \Routable\Woo\Payments\OrderLock} reads and writes.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Fakes;

/**
 * `prepare()` hands back the query and its arguments; `query()` runs `INSERT IGNORE` and `DELETE` (with or without
 * an expected value) on {@see self::$rows}; `get_var()` reads one row. Every change is recorded in
 * {@see self::$calls} as `[insert|delete, option_name, expiry]`.
 */
final class FakeWpdb {

	/**
	 * The options table's name.
	 *
	 * @var string
	 */
	public $options = 'wp_options';

	/**
	 * The user meta table's name.
	 *
	 * @var string
	 */
	public $usermeta = 'wp_usermeta';

	/**
	 * Option name => value.
	 *
	 * @var array<string, string>
	 */
	public array $rows = array();

	/**
	 * Inserts and deletes, in order: [insert|delete, option_name, value].
	 *
	 * @var list<array{0: string, 1: string, 2: string}>
	 */
	public array $calls = array();

	/**
	 * Hands the query back with its arguments.
	 *
	 * @param string $query The query.
	 * @param mixed  ...$args Its arguments.
	 * @return array{0: string, 1: list<mixed>}
	 */
	public function prepare( string $query, ...$args ): array {
		return array( $query, array_values( $args ) );
	}

	/**
	 * Runs an insert or a delete.
	 *
	 * @param array{0: string, 1: list<mixed>} $prepared From prepare().
	 * @return int Rows changed.
	 */
	public function query( array $prepared ): int {
		[ $query, $args ] = $prepared;
		$name             = (string) ( $args[0] ?? '' );
		if ( str_starts_with( $query, 'INSERT IGNORE' ) ) {
			$this->calls[] = array( 'insert', $name, (string) ( $args[1] ?? '' ) );
			if ( isset( $this->rows[ $name ] ) ) {
				return 0;
			}
			$this->rows[ $name ] = (string) ( $args[1] ?? '' );

			return 1;
		}
		if ( str_starts_with( $query, 'DELETE' ) ) {
			$this->calls[] = array( 'delete', $name, (string) ( $args[1] ?? '' ) );
			if ( ! isset( $this->rows[ $name ] ) || ( isset( $args[1] ) && $this->rows[ $name ] !== (string) $args[1] ) ) {
				return 0;
			}
			unset( $this->rows[ $name ] );

			return 1;
		}

		return 0;
	}

	/**
	 * Reads one row's value.
	 *
	 * @param array{0: string, 1: list<mixed>} $prepared From prepare().
	 */
	public function get_var( array $prepared ): ?string {
		return $this->rows[ (string) ( $prepared[1][0] ?? '' ) ] ?? null;
	}

	/**
	 * Whatever LIKE needs escaped, as is (tests only).
	 *
	 * @param string $text The text.
	 */
	public function esc_like( string $text ): string {
		return $text;
	}
}
