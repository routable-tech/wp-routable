<?php
/**
 * PSR-4 autoloader for the plugin's classes and its prefixed copy of the PHP SDK: no Composer at runtime.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo;

/**
 * Maps namespace prefixes to directories. The longest matching prefix owns a class: in the plugin's map, a class under
 * `Routable\Woo\Vendor\Routable\` is looked for in the SDK's directory only, and the rest of `Routable\Woo\` in src/ only.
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
	 * The plugin's own map: its classes in src/, and the PHP SDK only as Strauss's copy in vendor-prefixed/, under
	 * Routable\Woo\Vendor\. The SDK's own names (Routable\…) are never loaded from here, so another plugin's copy of
	 * the SDK, at another version, can't take the place of ours or be taken by it.
	 *
	 * @param string $root The plugin's directory.
	 */
	public static function plugin( string $root ): self {
		$root = rtrim( $root, '/\\' );

		return new self(
			array(
				'Routable\\Woo\\'                   => $root . '/src',
				'Routable\\Woo\\Vendor\\Routable\\' => $root . '/vendor-prefixed/routable/routable-php/src',
			)
		);
	}

	/**
	 * The file a class would be in: under the longest prefix it starts with, whether or not the file exists.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return string|null Null when no prefix owns the class.
	 */
	public function file( string $class_name ): ?string {
		foreach ( $this->map as $prefix => $dir ) {
			if ( str_starts_with( $class_name, $prefix ) ) {
				return $dir . '/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			}
		}

		return null;
	}

	/**
	 * Loads a class if it's under one of the prefixes and its file exists.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return bool Whether a file was loaded.
	 */
	public function load( string $class_name ): bool {
		$file = $this->file( $class_name );
		if ( null === $file || ! is_file( $file ) ) {
			return false;
		}
		require_once $file;

		return true;
	}
}
