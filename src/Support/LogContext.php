<?php
/**
 * What ties a request's log lines together.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Support;

/**
 * One generated trace ID per PHP request, shared by every line from one checkout or webhook, and the order, payment,
 * refund and event being worked on, so lines written deep inside the SDK can name them. {@see self::with()} holds
 * those only while its work runs, also when it throws.
 */
final class LogContext {

	/** The fields a scope can hold, in the order lines show them. */
	public const FIELDS = array( 'order_id', 'payment_id', 'refund_id', 'event_id' );

	/**
	 * This request's trace ID, once made.
	 *
	 * @var string|null
	 */
	private static ?string $trace = null;

	/**
	 * The scope in effect.
	 *
	 * @var array<string, bool|float|int|string>
	 */
	private static array $fields = array();

	/**
	 * This request's trace ID: 16 letters a to p. No digits, so {@see Logger}'s redaction can't take a run of them for a
	 * card number.
	 */
	public static function trace(): string {
		self::$trace ??= strtr( bin2hex( random_bytes( 8 ) ), '0123456789', 'ghijklmnop' );

		return self::$trace;
	}

	/**
	 * The scope in effect.
	 *
	 * @return array<string, bool|float|int|string>
	 */
	public static function fields(): array {
		return self::$fields;
	}

	/**
	 * Runs work with these fields added to the scope. Other keys and empty values are left out.
	 *
	 * @template T
	 * @param array<string, mixed> $fields Any of {@see self::FIELDS}.
	 * @param callable             $work   The work.
	 * @phpstan-param callable(): T $work
	 * @return mixed What the work returns.
	 * @phpstan-return T
	 */
	public static function with( array $fields, callable $work ): mixed {
		$outer = self::$fields;
		foreach ( self::FIELDS as $field ) {
			$value = $fields[ $field ] ?? null;
			if ( is_scalar( $value ) && '' !== $value ) {
				self::$fields[ $field ] = $value;
			}
		}

		try {
			return $work();
		} finally {
			self::$fields = $outer;
		}
	}

	/**
	 * Starts over, as a new PHP request would.
	 */
	public static function reset(): void {
		self::$trace  = null;
		self::$fields = array();
	}
}
