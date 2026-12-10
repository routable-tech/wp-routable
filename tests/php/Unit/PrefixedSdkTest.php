<?php
/**
 * The PHP SDK reaches the plugin only through Composer and Strauss: required from Packagist, copied into
 * vendor-prefixed/ under Routable\Woo\Vendor\, and only that copy is used, shipped and loaded. Another plugin's copy of
 * the SDK, at any version, can't be loaded in its place.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Routable\Woo\Tools\ZipCheck;
use Routable\Woo\Vendor\Routable\RoutableClient;

final class PrefixedSdkTest extends TestCase {

	private const ROOT = __DIR__ . '/../../..';

	/**
	 * Files that name the unprefixed SDK on purpose, to show it isn't loaded.
	 */
	private const NAME_IT_ON_PURPOSE = array( 'tests/php/Unit/AutoloaderTest.php', 'tests/php/Unit/PrefixedSdkTest.php', 'tests/php/Unit/Tools/ZipCheckTest.php' );

	/**
	 * Every PHP file of the plugin and its tests.
	 *
	 * @return array<string, array{string}>
	 */
	public static function phpFiles(): array {
		$files = array( 'wp-routable.php', 'uninstall.php' );
		foreach ( array( 'src', 'templates', 'tests/php' ) as $dir ) {
			$found = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::ROOT . '/' . $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $found as $file ) {
				if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
					$files[] = $dir . substr( $file->getPathname(), strlen( self::ROOT . '/' . $dir ) );
				}
			}
		}
		sort( $files );
		$cases = array();
		foreach ( array_diff( $files, self::NAME_IT_ON_PURPOSE ) as $file ) {
			$cases[ $file ] = array( $file );
		}
		return $cases;
	}

	#[DataProvider( 'phpFiles' )]
	public function testUsesOnlyThePrefixedSdk( string $file ): void {
		$source = (string) file_get_contents( self::ROOT . '/' . $file );

		preg_match_all( ZipCheck::UNPREFIXED, $source, $found );

		$this->assertSame( array(), $found[0], $file . ' names the SDK without the Routable\\Woo\\Vendor\\ prefix' );
	}

	public function testOnlyThePrefixedSdkLoadsInTests(): void {
		$this->assertTrue( class_exists( RoutableClient::class ) );
		$this->assertFalse( class_exists( 'Routable\\RoutableClient' ), 'Strauss\'s development aliases are off in the test bootstrap' );
	}

	public function testThePrefixedSdkIsTheLockedVersion(): void {
		$lock    = json_decode( (string) file_get_contents( self::ROOT . '/composer.lock' ), true, 512, JSON_THROW_ON_ERROR );
		$locked  = array_values( array_filter( $lock['packages'], static fn ( array $p ): bool => 'routable/routable-php' === $p['name'] ) );
		$version = ltrim( $locked[0]['version'] ?? '', 'v' );

		$this->assertCount( 1, $locked, 'the SDK is a runtime requirement, not a dev one' );
		$this->assertSame( $version, RoutableClient::VERSION, 'vendor-prefixed/ is stale: run composer install' );
	}

	/**
	 * @return array<string, array{list<string>, mixed}>
	 */
	public static function composerSettings(): array {
		return array(
			'requires only PHP and the SDK'   => array(
				array( 'require' ),
				array(
					'php'                   => '>=8.2',
					'routable/routable-php' => '^0.3.0', // Crypto and partly paid payments (PaymentStatus::PartiallyPaid)
				),
			),
			'Strauss writes vendor-prefixed/' => array( array( 'extra', 'strauss', 'target_directory' ), 'vendor-prefixed' ),
			'under Routable\\Woo\\Vendor\\'   => array( array( 'extra', 'strauss', 'namespace_prefix' ), 'Routable\\Woo\\Vendor\\' ),
			'Strauss copies only the SDK'     => array( array( 'extra', 'strauss', 'packages' ), array( 'routable/routable-php' ) ),
			'our own code is left alone'      => array( array( 'extra', 'strauss', 'update_call_sites' ), false ),
			'no unprefixed copy in vendor/'   => array( array( 'extra', 'strauss', 'delete_vendor_packages' ), true ),
			'same output on every build'      => array( array( 'extra', 'strauss', 'include_modified_date' ), false ),
			'Strauss runs after install'      => array( array( 'scripts', 'post-install-cmd' ), array( '@prefix-sdk' ) ),
			'Strauss runs after update'       => array( array( 'scripts', 'post-update-cmd' ), array( '@prefix-sdk' ) ),
			'tests load the prefixed copy'    => array( array( 'autoload-dev', 'psr-4', 'Routable\\Woo\\Vendor\\Routable\\' ), 'vendor-prefixed/routable/routable-php/src/' ),
		);
	}

	/**
	 * @param list<string> $path Keys into composer.json.
	 * @param mixed        $want The value there.
	 */
	#[DataProvider( 'composerSettings' )]
	public function testComposerSettings( array $path, mixed $want ): void {
		$value = json_decode( (string) file_get_contents( self::ROOT . '/composer.json' ), true, 512, JSON_THROW_ON_ERROR );
		foreach ( $path as $key ) {
			$this->assertIsArray( $value );
			$this->assertArrayHasKey( $key, $value );
			$value = $value[ $key ];
		}

		$this->assertSame( $want, $value );
	}

	public function testTheZipTakesTheSdkFromVendorPrefixedOnly(): void {
		$package = json_decode( (string) file_get_contents( self::ROOT . '/package.json' ), true, 512, JSON_THROW_ON_ERROR );

		$this->assertSame(
			array( 'wp-routable.php', 'uninstall.php', 'readme.txt', 'src', 'templates', 'build', 'assets/logos', 'languages', 'vendor-prefixed/routable' ),
			$package['files']
		);
	}
}
