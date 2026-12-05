<?php
/**
 * Release checks: readme.txt, the plugin header, Plugin::VERSION and the CI scripts agree.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Plugin;
use Routable\Woo\Tests\TestCase;

final class PackagingTest extends TestCase {

	private const ROOT = __DIR__ . '/../../../..';

	/**
	 * The `Key: value` lines of a header block.
	 *
	 * @return array<string, string>
	 */
	private static function headers( string $text ): array {
		preg_match_all( '/^[ \t*]*([A-Za-z][A-Za-z ]+):[ \t]*(.+)$/m', $text, $matches, PREG_SET_ORDER );
		$headers = array();
		foreach ( $matches as $match ) {
			$headers[ trim( $match[1] ) ] ??= trim( $match[2] );
		}

		return $headers;
	}

	private static function read( string $file ): string {
		return (string) file_get_contents( self::ROOT . '/' . $file );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function sharedHeaders(): array {
		return array(
			'WordPress'    => array( 'Requires at least', 'Requires at least' ),
			'PHP'          => array( 'Requires PHP', 'Requires PHP' ),
			'Woo min'      => array( 'WC requires at least', 'WC requires at least' ),
			'Woo max'      => array( 'WC tested up to', 'WC tested up to' ),
			'Version'      => array( 'Stable tag', 'Version' ),
			'License'      => array( 'License', 'License' ),
			'Licence link' => array( 'License URI', 'License URI' ),
		);
	}

	#[DataProvider( 'sharedHeaders' )]
	public function testReadmeAndPluginHeaderAgree( string $readme_key, string $plugin_key ): void {
		$readme = self::headers( self::read( 'readme.txt' ) );
		$plugin = self::headers( self::read( 'wp-routable.php' ) );

		$this->assertArrayHasKey( $readme_key, $readme );
		$this->assertArrayHasKey( $plugin_key, $plugin );
		$this->assertSame( $plugin[ $plugin_key ], $readme[ $readme_key ] );
	}

	/**
	 * The licence, GPLv2 or later as WordPress's own, the same wherever it's named.
	 *
	 * @return array<string, array{callable(): mixed, string}>
	 */
	public static function licences(): array {
		return array(
			'plugin header'              => array( static fn (): mixed => self::headers( self::read( 'wp-routable.php' ) )['License'] ?? null, 'GPLv2 or later' ),
			'plugin header link'         => array( static fn (): mixed => self::headers( self::read( 'wp-routable.php' ) )['License URI'] ?? null, 'https://www.gnu.org/licenses/gpl-2.0.html' ),
			'readme.txt'                 => array( static fn (): mixed => self::headers( self::read( 'readme.txt' ) )['License'] ?? null, 'GPLv2 or later' ),
			'readme.txt link'            => array( static fn (): mixed => self::headers( self::read( 'readme.txt' ) )['License URI'] ?? null, 'https://www.gnu.org/licenses/gpl-2.0.html' ),
			'composer.json'              => array( static fn (): mixed => json_decode( self::read( 'composer.json' ), true )['license'] ?? null, 'GPL-2.0-or-later' ),
			'package.json'               => array( static fn (): mixed => json_decode( self::read( 'package.json' ), true )['license'] ?? null, 'GPL-2.0-or-later' ),
			'LICENSE is gnu.org\'s text' => array( static fn (): mixed => hash_file( 'sha256', self::ROOT . '/LICENSE' ), 'edaef632cbb643e4e7a221717a6c441a4c1a7c918e6e4d56debc3d8739b233f6' ),
		);
	}

	/**
	 * @param callable(): mixed $value Where it's named.
	 */
	#[DataProvider( 'licences' )]
	public function testTheLicenceIsGplv2OrLater( callable $value, string $want ): void {
		$this->assertSame( $want, $value() );
	}

	public function testTheVersionConstantMatchesTheHeader(): void {
		$this->assertSame( Plugin::VERSION, self::headers( self::read( 'wp-routable.php' ) )['Version'] );
		$this->assertSame( Plugin::VERSION, json_decode( self::read( 'package.json' ), true )['version'] );
	}

	public function testTheReadmeIsComplete(): void {
		$readme = self::read( 'readme.txt' );

		$this->assertStringStartsWith( "=== Routable ===\n", $readme );
		foreach ( array( 'Description', 'Installation', 'Frequently Asked Questions', 'Changelog', 'Upgrade Notice' ) as $section ) {
			$this->assertStringContainsString( "\n== {$section} ==\n", $readme, $section );
		}
		$this->assertStringContainsString( '= ' . Plugin::VERSION . ' =', $readme );
		$this->assertStringNotContainsStringIgnoringCase( 'builder', $readme );
		$this->assertStringNotContainsStringIgnoringCase( 'todo', $readme );
		$this->assertStringNotContainsStringIgnoringCase( 'stripe', $readme );

		$short = explode( "\n\n", $readme )[1] ?? '';
		$this->assertLessThanOrEqual( 150, strlen( trim( $short ) ) );
		$this->assertNotSame( '', trim( $short ) );
	}

	public function testTheCiScriptsExist(): void {
		$composer = json_decode( self::read( 'composer.json' ), true )['scripts'];
		$npm      = json_decode( self::read( 'package.json' ), true )['scripts'];

		$this->assertSame( array( '@cs', '@stan', '@test' ), $composer['check'] );
		$this->assertArrayHasKey( 'i18n:pot', $composer );
		$this->assertStringContainsString( '--domain=wp-routable', $composer['i18n:pot'] );
		foreach ( array( 'build', 'test', 'lint:js', 'i18n' ) as $script ) {
			$this->assertArrayHasKey( $script, $npm, $script );
		}
	}

	public function testThePotFileIsForThisPlugin(): void {
		$pot = self::read( 'languages/wp-routable.pot' );

		$this->assertStringContainsString( '"Project-Id-Version: Routable ', $pot );
		$this->assertStringContainsString( '"X-Domain: wp-routable\n"', $pot );
	}

	public function testThePotFileHasNoCopyrightOrLicenceLines(): void {
		$pot = self::read( 'languages/wp-routable.pot' );

		$this->assertDoesNotMatchRegularExpression( '/copyright|licen[cs]e/i', $pot );
	}
}
