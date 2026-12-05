<?php
/**
 * Tests for the zip check: only the plugin's own runtime files and the prefixed SDK are shipped, all of them present,
 * and no shipped PHP names the SDK without the prefix.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Tools;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Routable\Woo\Tools\ZipCheck;

final class ZipCheckTest extends TestCase {

	/**
	 * A zip as it should be: entry => contents.
	 *
	 * @return array<string, string>
	 */
	private static function good(): array {
		return array(
			'wp-routable/'                           => '',
			'wp-routable/wp-routable.php'            => "<?php\n\\Routable\\Woo\\Autoloader::plugin( __DIR__ )->register();\n",
			'wp-routable/uninstall.php'              => "<?php\n",
			'wp-routable/readme.txt'                 => "=== Routable ===\n",
			'wp-routable/LICENSE'                    => 'GNU GENERAL PUBLIC LICENSE',
			'wp-routable/README.md'                  => "Routable\\RoutableClient is the SDK's own name.\n",
			'wp-routable/package.json'               => '{}',
			'wp-routable/src/Plugin.php'             => "<?php\nnamespace Routable\\Woo;\nuse Routable\\Woo\\Vendor\\Routable\\RoutableClient;\n",
			'wp-routable/templates/admin/wizard.php' => "<?php\n",
			'wp-routable/build/blocks.js'            => '',
			'wp-routable/build/blocks.asset.php'     => "<?php return array();\n",
			'wp-routable/assets/logos/visa.svg'      => '<svg/>',
			'wp-routable/languages/wp-routable.pot'  => '',
			'wp-routable/vendor-prefixed/routable/routable-php/LICENSE' => 'Apache License',
			'wp-routable/vendor-prefixed/routable/routable-php/README.md' => '',
			'wp-routable/vendor-prefixed/routable/routable-php/src/RoutableClient.php' => "<?php\nnamespace Routable\\Woo\\Vendor\\Routable;\n",
		);
	}

	/**
	 * @param array<string, string> $zip Entry => contents.
	 * @return list<string>
	 */
	private static function problems( array $zip ): array {
		return ZipCheck::problems( array_keys( $zip ), static fn ( string $entry ): string => $zip[ $entry ] );
	}

	public function testAGoodZipHasNoProblems(): void {
		$this->assertSame( array(), self::problems( self::good() ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function notShipped(): array {
		return array(
			'tests'                      => array( 'wp-routable/tests/php/TestCase.php' ),
			'Composer vendor'            => array( 'wp-routable/vendor/autoload.php' ),
			'the old SDK copy'           => array( 'wp-routable/lib/routable-php/src/RoutableClient.php' ),
			'node modules'               => array( 'wp-routable/node_modules/react/index.js' ),
			'JS sources'                 => array( 'wp-routable/assets/src/blocks/index.js' ),
			'composer.json'              => array( 'wp-routable/composer.json' ),
			'composer.lock'              => array( 'wp-routable/composer.lock' ),
			'Strauss autoloader'         => array( 'wp-routable/vendor-prefixed/autoload.php' ),
			'Strauss Composer copy'      => array( 'wp-routable/vendor-prefixed/composer/ClassLoader.php' ),
			'another prefixed package'   => array( 'wp-routable/vendor-prefixed/acme/thing/src/Thing.php' ),
			'the SDK\'s tests'           => array( 'wp-routable/vendor-prefixed/routable/routable-php/tests/ClientTest.php' ),
			'GitHub workflows'           => array( 'wp-routable/.github/workflows/ci.yml' ),
			'tools'                      => array( 'wp-routable/tools/zip-check.php' ),
			'macOS folder file'          => array( 'wp-routable/src/.DS_Store' ),
			'outside the plugin folder'  => array( 'other/wp-routable.php' ),
			'at the zip root'            => array( 'wp-routable.php' ),
			'climbing out of the folder' => array( 'wp-routable/../evil.php' ),
			'a second plugin file'       => array( 'wp-routable/other.php' ),
		);
	}

	#[DataProvider( 'notShipped' )]
	public function testFilesThatArentShippedAreProblems( string $entry ): void {
		$zip           = self::good();
		$zip[ $entry ] = '';

		$this->assertSame( array( $entry . ' shouldn\'t be in the zip' ), self::problems( $zip ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function required(): array {
		$cases = array();
		foreach ( ZipCheck::REQUIRED as $entry ) {
			$cases[ $entry ] = array( $entry );
		}
		return $cases;
	}

	#[DataProvider( 'required' )]
	public function testEachRequiredFileMustBeThere( string $entry ): void {
		$zip = self::good();
		unset( $zip[ $entry ] );

		$this->assertSame( array( 'the zip has no ' . $entry ), self::problems( $zip ) );
	}

	public function testTheRequiredFilesAreTheOnesThePluginNeeds(): void {
		$this->assertSame(
			array(
				'wp-routable/wp-routable.php',
				'wp-routable/uninstall.php',
				'wp-routable/readme.txt',
				'wp-routable/LICENSE',
				'wp-routable/src/Plugin.php',
				'wp-routable/build/blocks.js',
				'wp-routable/vendor-prefixed/routable/routable-php/LICENSE',
				'wp-routable/vendor-prefixed/routable/routable-php/src/RoutableClient.php',
			),
			ZipCheck::REQUIRED
		);
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function unprefixed(): array {
		return array(
			'a use in src'           => array( 'wp-routable/src/Plugin.php', "<?php\nuse Routable\\RoutableClient;\n", 'Routable\\RoutableClient' ),
			'a fully qualified name' => array( 'wp-routable/src/Plugin.php', "<?php\nnew \\Routable\\Webhook();\n", '\\Routable\\Webhook' ),
			'a name in a string'     => array( 'wp-routable/uninstall.php', "<?php\n'Routable\\\\Http\\\\Request';\n", 'Routable\\\\Http' ),
			'a template'             => array( 'wp-routable/templates/admin/wizard.php', "<?php\n/** @var \\Routable\\Resource\\Payment */\n", '\\Routable\\Resource' ),
			'missed by Strauss'      => array( 'wp-routable/vendor-prefixed/routable/routable-php/src/RoutableClient.php', "<?php\nnamespace Routable;\n", 'Routable;' ),
		);
	}

	#[DataProvider( 'unprefixed' )]
	public function testShippedPhpNamingTheSdkWithoutThePrefixIsAProblem( string $entry, string $source, string $name ): void {
		$zip           = self::good();
		$zip[ $entry ] = $source;

		$problems = self::problems( $zip );

		$this->assertCount( 1, $problems );
		$this->assertStringStartsWith( $entry . ' names the SDK without the Routable\\Woo\\Vendor\\ prefix: ', $problems[0] );
		$this->assertStringContainsString( rtrim( $name, ';' ), $problems[0] );
	}

	public function testEveryProblemIsListed(): void {
		$zip = self::good();
		unset( $zip['wp-routable/readme.txt'] );
		$zip['wp-routable/vendor/autoload.php'] = '';
		$zip['wp-routable/src/Plugin.php']      = "<?php\nuse Routable\\RoutableClient;\n";

		$this->assertCount( 3, self::problems( $zip ) );
	}

	/**
	 * @return array<string, array{string, int}>
	 */
	public static function names(): array {
		return array(
			'use'                     => array( 'use Routable\\RoutableClient;', 1 ),
			'fully qualified'         => array( '@throws \\Routable\\Exception\\ApiException', 1 ),
			'in a string'             => array( "'Routable\\\\Http\\\\Request'", 1 ),
			'namespace'               => array( 'namespace Routable;', 1 ),
			'namespace of a sub-part' => array( 'namespace Routable\\Enum;', 1 ),
			'the plugin'              => array( 'use Routable\\Woo\\Plugin;', 0 ),
			'the prefixed SDK'        => array( 'Routable\\Woo\\Vendor\\Routable\\RoutableClient', 0 ),
			'the package tag'         => array( '@package Routable\\Woo', 0 ),
			'the plugin in a string'  => array( "'Routable\\\\Woo\\\\'", 0 ),
			'a longer word'           => array( 'RoutableFixture\\Woo\\Sample', 0 ),
			'prose'                   => array( 'Routable payments for WooCommerce', 0 ),
		);
	}

	#[DataProvider( 'names' )]
	public function testTheUnprefixedPattern( string $text, int $matches ): void {
		$this->assertSame( $matches, preg_match( ZipCheck::UNPREFIXED, $text ), $text );
	}

	/**
	 * Runs the command in-process.
	 *
	 * @param list<string> $args The command's arguments.
	 * @return array{int, string, string} The exit status, what it printed, its errors.
	 */
	private static function command( array $args ): array {
		$out = fopen( 'php://memory', 'w+' );
		$err = fopen( 'php://memory', 'w+' );
		try {
			$status = ZipCheck::run( $args, $out, $err );
			rewind( $out );
			rewind( $err );

			return array( $status, (string) stream_get_contents( $out ), (string) stream_get_contents( $err ) );
		} finally {
			fclose( $out );
			fclose( $err );
		}
	}

	/**
	 * @return array<string, array{array<string, string>|null, int, string, string}>
	 */
	public static function runs(): array {
		$bad = self::good();
		unset( $bad['wp-routable/readme.txt'] );

		return array(
			'a good zip' => array( self::good(), 0, "16 entries, all as they should be\n", '' ),
			'a bad zip'  => array( $bad, 1, '', "::error::the zip has no wp-routable/readme.txt\n" ),
			'not a zip'  => array( null, 2, '', 'can\'t open ' ),
		);
	}

	/**
	 * @param array<string, string>|null $zip Entry => contents; null writes a file that isn't a zip.
	 */
	#[DataProvider( 'runs' )]
	public function testTheCommand( ?array $zip, int $status, string $out, string $err ): void {
		$file = sys_get_temp_dir() . '/zip-check-' . bin2hex( random_bytes( 6 ) ) . '.zip';
		try {
			if ( null === $zip ) {
				file_put_contents( $file, 'not a zip' );
			} else {
				$archive = new \ZipArchive();
				$archive->open( $file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE );
				foreach ( $zip as $entry => $contents ) {
					str_ends_with( $entry, '/' ) ? $archive->addEmptyDir( rtrim( $entry, '/' ) ) : $archive->addFromString( $entry, $contents );
				}
				$archive->close();
			}

			[ $got, $printed, $errors ] = self::command( array( $file ) );

			$this->assertSame( $status, $got, $errors );
			$this->assertSame( $out, $printed );
			'' === $err ? $this->assertSame( '', $errors ) : $this->assertStringContainsString( $err, $errors );
		} finally {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
	}

	/**
	 * @return array<string, array{list<string>, string}>
	 */
	public static function refused(): array {
		$usage = "usage: php tools/zip-check.php <zip>\n";

		return array(
			'no arguments'       => array( array(), $usage ),
			'an empty argument'  => array( array( '' ), $usage ),
			'too many arguments' => array( array( 'a.zip', 'b.zip' ), $usage ),
			'no such file'       => array( array( '/nonexistent/wp-routable.zip' ), 'can\'t open /nonexistent/wp-routable.zip as a zip' ),
		);
	}

	/**
	 * @param list<string> $args The command's arguments.
	 */
	#[DataProvider( 'refused' )]
	public function testTheCommandRefuses( array $args, string $says ): void {
		[ $status, $out, $err ] = self::command( $args );

		$this->assertSame( 2, $status );
		$this->assertSame( '', $out );
		$this->assertStringContainsString( $says, $err );
	}
}
