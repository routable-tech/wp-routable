<?php
/**
 * Tests for the plugin's PSR-4 autoloader.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Routable\Woo\Autoloader;

final class AutoloaderTest extends TestCase {

	private const FIXTURES = __DIR__ . '/../Fixtures/autoload';

	private function loader(): Autoloader {
		return new Autoloader(
			array(
				'RoutableFixture\\'      => self::FIXTURES . '/sdk',
				'RoutableFixture\\Woo\\' => self::FIXTURES . '/woo',
			)
		);
	}

	public function testLoadsAClassUnderEachPrefix(): void {
		$loader = $this->loader();

		$this->assertTrue( $loader->load( 'RoutableFixture\\Woo\\Sample' ) );
		$this->assertTrue( class_exists( 'RoutableFixture\\Woo\\Sample', false ) );
		$this->assertTrue( $loader->load( 'RoutableFixture\\Nested\\Thing' ) );
		$this->assertTrue( class_exists( 'RoutableFixture\\Nested\\Thing', false ) );
	}

	public function testTheLongestPrefixWinsAndNeverFallsBack(): void {
		// RoutableFixture\Woo\OnlyInSdk exists only under sdk/Woo/: the Woo prefix owns that namespace.
		$this->assertFalse( $this->loader()->load( 'RoutableFixture\\Woo\\OnlyInSdk' ) );
		$this->assertFalse( class_exists( 'RoutableFixture\\Woo\\OnlyInSdk', false ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function notOurs(): array {
		return array(
			'other vendor'      => array( 'Acme\\Thing' ),
			'prefix substring'  => array( 'RoutableFixtureX\\Thing' ),
			'missing file'      => array( 'RoutableFixture\\Woo\\Missing' ),
			'missing directory' => array( 'RoutableFixture\\Absent\\Thing' ),
		);
	}

	#[DataProvider( 'notOurs' )]
	public function testIgnoresClassesItCannotFind( string $class_name ): void {
		$this->assertFalse( $this->loader()->load( $class_name ) );
	}

	public function testAnAbsentDirectoryIsFine(): void {
		$loader = new Autoloader( array( 'RoutableFixture\\Gone\\' => self::FIXTURES . '/does-not-exist' ) );

		$this->assertFalse( $loader->load( 'RoutableFixture\\Gone\\Thing' ) );
	}

	public function testRegistersWithSpl(): void {
		$loader = new Autoloader( array( 'RoutableFixture\\Spl\\' => self::FIXTURES . '/spl' ) );
		$loader->register();

		try {
			$this->assertTrue( class_exists( 'RoutableFixture\\Spl\\Registered' ) );
		} finally {
			$loader->unregister();
		}
	}

	public function testUnregisterRemovesItFromSpl(): void {
		$loader = new Autoloader( array( 'RoutableFixture\\Gone\\' => self::FIXTURES . '/spl' ) );
		$before = count( spl_autoload_functions() );
		$loader->register();
		$loader->unregister();

		$this->assertCount( $before, spl_autoload_functions() );
	}

	/**
	 * Where the plugin's own map looks for each class (null: not the plugin's to load).
	 *
	 * @return array<string, array{string, string|null}>
	 */
	public static function pluginClasses(): array {
		return array(
			'plugin class'              => array( 'Routable\\Woo\\Plugin', 'src/Plugin.php' ),
			'nested plugin class'       => array( 'Routable\\Woo\\Gateway\\Gateway', 'src/Gateway/Gateway.php' ),
			'prefixed SDK class'        => array( 'Routable\\Woo\\Vendor\\Routable\\RoutableClient', 'vendor-prefixed/routable/routable-php/src/RoutableClient.php' ),
			'nested prefixed SDK class' => array( 'Routable\\Woo\\Vendor\\Routable\\Exception\\ApiException', 'vendor-prefixed/routable/routable-php/src/Exception/ApiException.php' ),
			'unprefixed SDK class'      => array( 'Routable\\RoutableClient', null ),
			'another vendor'            => array( 'Acme\\Thing', null ),
		);
	}

	#[DataProvider( 'pluginClasses' )]
	public function testThePluginMapFindsItsClassesAndThePrefixedSdkOnly( string $class_name, ?string $file ): void {
		$root = '/plugins/wp-routable';

		$this->assertSame( null === $file ? null : $root . '/' . $file, Autoloader::plugin( $root )->file( $class_name ) );
	}

	public function testThePluginMapIgnoresATrailingSlash(): void {
		$this->assertSame(
			'/plugins/wp-routable/src/Plugin.php',
			Autoloader::plugin( '/plugins/wp-routable/' )->file( 'Routable\\Woo\\Plugin' )
		);
	}

	public function testThePluginMapLoadsThePrefixedSdkThisCheckoutInstalled(): void {
		$root = dirname( __DIR__, 3 );
		$file = Autoloader::plugin( $root )->file( 'Routable\\Woo\\Vendor\\Routable\\RoutableClient' );

		$this->assertNotNull( $file );
		$this->assertFileExists( $file, 'composer install runs Strauss, which writes vendor-prefixed/' );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function entryPoints(): array {
		return array(
			'plugin file' => array( 'wp-routable.php' ),
			'uninstall'   => array( 'uninstall.php' ),
		);
	}

	#[DataProvider( 'entryPoints' )]
	public function testEntryPointsRegisterThePluginMap( string $file ): void {
		$source = (string) file_get_contents( dirname( __DIR__, 3 ) . '/' . $file );

		$this->assertStringContainsString( 'Autoloader::plugin( __DIR__ )->register();', $source );
		$this->assertStringNotContainsString( 'lib/', $source );
	}

	public function testFileIsThePathUnderTheLongestPrefixWhetherOrNotItExists(): void {
		$loader = $this->loader();

		$this->assertSame( self::FIXTURES . '/woo/Sample.php', $loader->file( 'RoutableFixture\\Woo\\Sample' ) );
		$this->assertSame( self::FIXTURES . '/woo/OnlyInSdk.php', $loader->file( 'RoutableFixture\\Woo\\OnlyInSdk' ) );
		$this->assertSame( self::FIXTURES . '/sdk/Nested/Thing.php', $loader->file( 'RoutableFixture\\Nested\\Thing' ) );
		$this->assertNull( $loader->file( 'RoutableFixtureX\\Thing' ) );
	}
}
