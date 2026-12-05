<?php
/**
 * PSR-4 autoloader for the plugin's classes and its copy of the PHP SDK: no Composer at runtime.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo;

/**
 * Maps namespace prefixes to directories. The longest matching prefix owns a class: a class under
 * `Routable\Woo\` is looked for in src/ only, never in the SDK's directory.
 */
final class Autoloader {

	/**
	 * Prefix (with its trailing backslash) => directory (no trailing slash), longest prefix first.
	 *
	 * @var array<string, string>
	 */
	private array $map;

	/**
	 * Builds the loader.
	 *
	 * @param array<string, string> $map Namespace prefix (e.g. `Routable\Woo\`) => directory. A directory that
	 *                                   doesn't exist (the SDK copy before it's placed) is fine.
	 */
	public function __construct( array $map ) {
		$normalised = array();
		foreach ( $map as $prefix => $dir ) {
			$normalised[ trim( $prefix, '\\' ) . '\\' ] = rtrim( $dir, '/\\' );
		}
		uksort( $normalised, static fn ( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );
		$this->map = $normalised;
	}

	/**
	 * The callback given to SPL, kept so unregister() can remove it.
	 *
	 * @var \Closure(string): void|null
	 */
	private ?\Closure $callback = null;

	/**
	 * Adds the loader to the SPL stack.
	 */
	public function register(): void {
		$this->callback ??= function ( string $class_name ): void {
			$this->load( $class_name );
		};
		spl_autoload_register( $this->callback );
	}

	/**
	 * Removes the loader from the SPL stack.
	 */
	public function unregister(): void {
		if ( null !== $this->callback ) {
			spl_autoload_unregister( $this->callback );
		}
	}

	/**
	 * Loads a class if it's under one of the prefixes and its file exists.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return bool Whether a file was loaded.
	 */
	public function load( string $class_name ): bool {
		foreach ( $this->map as $prefix => $dir ) {
			if ( ! str_starts_with( $class_name, $prefix ) ) {
				continue;
			}
			$file = $dir . '/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( ! is_file( $file ) ) {
				return false;
			}
			require_once $file;

			return true;
		}

		return false;
	}
}
