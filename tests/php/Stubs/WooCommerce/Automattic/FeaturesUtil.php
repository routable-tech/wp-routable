<?php
/**
 * Fake of WooCommerce's FeaturesUtil: records compatibility declarations.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Automattic\WooCommerce\Utilities;

/**
 * Test helpers: declarations(), reset().
 */
final class FeaturesUtil {

	/**
	 * Declarations made, in order.
	 *
	 * @var list<array{string, string, bool}>
	 */
	private static $declarations = array();

	/**
	 * @param string $feature_id             Feature.
	 * @param string $plugin_file            Main plugin file.
	 * @param bool   $positive_compatibility Compatible.
	 */
	public static function declare_compatibility( string $feature_id, string $plugin_file, bool $positive_compatibility = true ): bool {
		self::$declarations[] = array( $feature_id, $plugin_file, $positive_compatibility );

		return true;
	}

	/**
	 * @return list<array{string, string, bool}>
	 */
	public static function declarations(): array {
		return self::$declarations;
	}

	public static function reset(): void {
		self::$declarations = array();
	}
}
