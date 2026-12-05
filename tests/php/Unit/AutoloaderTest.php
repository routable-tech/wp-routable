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
}
