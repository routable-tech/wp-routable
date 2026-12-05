<?php
/**
 * What the plugin's zip must be before it's released or installed: only its own runtime files and the prefixed SDK,
 * all of them there, under one wp-routable/ folder, and no shipped PHP naming the SDK without the prefix.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tools;

/**
 * Checks a zip's entries and PHP files.
 */
final class ZipCheck {

	/**
	 * A name in the SDK's own namespace: Routable\X, \Routable\X or 'Routable\\X' where X isn't Woo, or the
	 * namespace Routable itself.
	 */
	public const UNPREFIXED = '/(?<![\w\\\\])\\\\?Routable\\\\{1,2}(?!Woo\b)[A-Z]\w*|\bnamespace\s+Routable\s*[;{]/';

	/**
	 * Files the plugin can't work without.
	 */
	public const REQUIRED = array(
		'wp-routable/wp-routable.php',
		'wp-routable/uninstall.php',
		'wp-routable/readme.txt',
		'wp-routable/LICENSE',
		'wp-routable/src/Plugin.php',
		'wp-routable/build/blocks.js',
		'wp-routable/vendor-prefixed/routable/routable-php/LICENSE',
		'wp-routable/vendor-prefixed/routable/routable-php/src/RoutableClient.php',
	);

	/**
	 * The only entries a zip may have.
	 */
	private const ALLOWED = '#^wp-routable/(wp-routable\.php|uninstall\.php|readme\.txt|LICENSE|README\.md|package\.json'
		. '|(src|templates|build|assets/logos|languages)/(?:[^/.][^/]*/)*[^/.][^/]*'
		. '|vendor-prefixed/routable/routable-php/(LICENSE|README\.md|CHANGELOG\.md|composer\.json|src/(?:[^/.][^/]*/)*[^/.][^/]*\.php))$#';

	/**
	 * The command: php tools/zip-check.php <zip>. Lists every problem and returns 1, or says how many entries it
	 * checked and returns 0. Returns 2 when it can't run.
	 *
	 * @param string[] $args The arguments after the script's name.
	 * @param resource $out  Where it reports a good zip.
	 * @param resource $err  Where its problems go.
	 */
	public static function run( array $args, $out, $err ): int {
		if ( 1 !== count( $args ) || '' === $args[0] ) {
			fwrite( $err, "usage: php tools/zip-check.php <zip>\n" );
			return 2;
		}
		$zip = new \ZipArchive();
		if ( ! is_file( $args[0] ) || true !== $zip->open( $args[0], \ZipArchive::RDONLY ) ) {
			fwrite( $err, "can't open {$args[0]} as a zip\n" );
			return 2;
		}
		$entries = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$entries[] = (string) $zip->getNameIndex( $i );
		}

		$problems = self::problems( $entries, static fn ( string $entry ): string => (string) $zip->getFromName( $entry ) );
		$zip->close();
		foreach ( $problems as $problem ) {
			fwrite( $err, "::error::{$problem}\n" );
		}
		if ( array() !== $problems ) {
			return 1;
		}
		fwrite( $out, count( $entries ) . " entries, all as they should be\n" );

		return 0;
	}

	/**
	 * Every reason the zip can't be shipped; empty when it can.
	 *
	 * @param string[]                 $entries The zip's entry names (folders end with /).
	 * @param callable(string): string $read    The contents of an entry.
	 * @return list<string>
	 */
	public static function problems( array $entries, callable $read ): array {
		$problems = array();
		foreach ( $entries as $entry ) {
			if ( str_ends_with( $entry, '/' ) ) {
				continue;
			}
			if ( 1 !== preg_match( self::ALLOWED, $entry ) ) {
				$problems[] = $entry . ' shouldn\'t be in the zip';
				continue;
			}
			if ( str_ends_with( $entry, '.php' ) && 1 === preg_match( self::UNPREFIXED, $read( $entry ), $found ) ) {
				$problems[] = $entry . ' names the SDK without the Routable\\Woo\\Vendor\\ prefix: ' . $found[0];
			}
		}
		foreach ( self::REQUIRED as $required ) {
			if ( ! in_array( $required, $entries, true ) ) {
				$problems[] = 'the zip has no ' . $required;
			}
		}

		return $problems;
	}
}
