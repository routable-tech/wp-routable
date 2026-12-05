<?php
/**
 * Tests for the release check: a new X.Y.Z above every release, the same in the plugin header, Plugin::VERSION,
 * package.json and readme.txt's Stable tag, with its own changelog section in readme.txt, which becomes the release's notes.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Tools;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Routable\Woo\Tools\ReleaseCheck;

final class ReleaseCheckTest extends TestCase {

	private static function header( string $version ): string {
		return "<?php\n/**\n * Plugin Name:          Routable\n * Version:              {$version}\n * Requires PHP:         8.2\n */\n";
	}

	private static function plugin( string $version ): string {
		return "<?php\nfinal class Plugin {\n\tpublic const VERSION = '{$version}';\n}\n";
	}

	private static function package( string $version ): string {
		return "{\n  \"name\": \"wp-routable\",\n  \"version\": \"{$version}\",\n  \"private\": true\n}\n";
	}

	private static function readme( string $stable, string $changelog ): string {
		return "=== Routable ===\nRequires PHP: 8.2\nStable tag: {$stable}\n\n== Description ==\n\nCard payments.\n\n"
			. "== Changelog ==\n\n{$changelog}\n== Upgrade Notice ==\n\n= 0.1.0 =\nFirst release.\n";
	}

	private const CHANGELOG = "= 0.2.0 =\n* Payments retry.\n* Faster setup.\n\n= 0.1.0 =\n* First release.\n";

	/**
	 * @param array{version?: string, header?: string, plugin?: string, package?: string, readme?: string, tags?: list<string>} $change
	 * @return list<string>
	 */
	private static function problems( array $change = array() ): array {
		return ReleaseCheck::problems(
			$change['version'] ?? '0.2.0',
			$change['header'] ?? self::header( '0.2.0' ),
			$change['plugin'] ?? self::plugin( '0.2.0' ),
			$change['package'] ?? self::package( '0.2.0' ),
			$change['readme'] ?? self::readme( '0.2.0', self::CHANGELOG ),
			$change['tags'] ?? array( 'v0.1.0' )
		);
	}

	public function testAReadyReleaseHasNoProblems(): void {
		$this->assertSame( array(), self::problems() );
	}

	public function testTheFirstReleaseNeedsNoEarlierOne(): void {
		$this->assertSame( array(), self::problems( array( 'tags' => array() ) ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function notVersions(): array {
		return array(
			'with a v'       => array( 'v0.2.0' ),
			'two parts'      => array( '0.2' ),
			'four parts'     => array( '0.2.0.1' ),
			'a pre-release'  => array( '0.2.0-beta' ),
			'a leading zero' => array( '0.02.0' ),
			'empty'          => array( '' ),
			'spaces'         => array( ' 0.2.0' ),
			'letters'        => array( 'next' ),
		);
	}

	#[DataProvider( 'notVersions' )]
	public function testOnlyXyzIsAVersion( string $version ): void {
		$this->assertSame( array( "{$version} isn't a version: use X.Y.Z, like 1.4.0, without a v" ), self::problems( array( 'version' => $version ) ) );
	}

	/**
	 * @return array<string, array{list<string>, string}>
	 */
	public static function released(): array {
		return array(
			'already released'               => array( array( 'v0.1.0', 'v0.2.0' ), 'v0.2.0 is already released' ),
			'below the latest'               => array( array( 'v0.3.0' ), "0.2.0 isn't above the latest release, 0.3.0" ),
			'latest by version, not by text' => array( array( 'v0.10.0', 'v0.9.0' ), "0.2.0 isn't above the latest release, 0.10.0" ),
		);
	}

	/**
	 * @param list<string> $tags The repo's tags.
	 */
	#[DataProvider( 'released' )]
	public function testANewVersionAboveEveryRelease( array $tags, string $problem ): void {
		$this->assertSame( array( $problem ), self::problems( array( 'tags' => $tags ) ) );
	}

	public function testTagsThatArentReleasesAreIgnored(): void {
		$this->assertSame( array(), self::problems( array( 'tags' => array( 'v0.1.0', 'v9.0.0-rc1', 'nightly', '9.0.0' ) ) ) );
	}

	/**
	 * @return array<string, array{array{header?: string, plugin?: string, package?: string, readme?: string}, string}>
	 */
	public static function mismatches(): array {
		return array(
			'header behind'           => array( array( 'header' => self::header( '0.1.0' ) ), 'the plugin header\'s Version is 0.1.0, not 0.2.0' ),
			'no header version'       => array( array( 'header' => "<?php\n/**\n * Plugin Name: Routable\n */\n" ), 'wp-routable.php has no Version in its header' ),
			'constant behind'         => array( array( 'plugin' => self::plugin( '0.1.0' ) ), 'Plugin::VERSION is 0.1.0, not 0.2.0' ),
			'no constant'             => array( array( 'plugin' => "<?php\nfinal class Plugin {}\n" ), 'src/Plugin.php has no VERSION constant' ),
			'package.json behind'     => array( array( 'package' => self::package( '0.1.0' ) ), 'package.json\'s version is 0.1.0, not 0.2.0' ),
			'no package.json version' => array( array( 'package' => "{\n  \"name\": \"wp-routable\"\n}\n" ), 'package.json has no version' ),
			'stable tag behind'       => array( array( 'readme' => self::readme( '0.1.0', self::CHANGELOG ) ), 'readme.txt\'s Stable tag is 0.1.0, not 0.2.0' ),
			'no stable tag'           => array( array( 'readme' => "=== Routable ===\n\n== Changelog ==\n\n" . self::CHANGELOG ), 'readme.txt has no Stable tag' ),
			'no changelog section'    => array( array( 'readme' => self::readme( '0.2.0', "= 0.1.0 =\n* First release.\n" ) ), 'readme.txt\'s Changelog has no "= 0.2.0 =" section' ),
			'empty changelog section' => array( array( 'readme' => self::readme( '0.2.0', "= 0.2.0 =\n\n= 0.1.0 =\n* First release.\n" ) ), 'readme.txt\'s 0.2.0 changelog section is empty' ),
			'only in Upgrade Notice'  => array( array( 'readme' => self::readme( '0.2.0', "= 0.1.0 =\n* First release.\n" ) . "\n= 0.2.0 =\nUpgrade.\n" ), 'readme.txt\'s Changelog has no "= 0.2.0 =" section' ),
		);
	}

	/**
	 * @param array{header?: string, plugin?: string, package?: string, readme?: string} $change What differs from a ready release.
	 */
	#[DataProvider( 'mismatches' )]
	public function testEveryPlaceHasTheVersion( array $change, string $problem ): void {
		$this->assertSame( array( $problem ), self::problems( $change ) );
	}

	public function testEveryProblemIsListed(): void {
		$problems = self::problems(
			array(
				'header'  => self::header( '0.1.0' ),
				'plugin'  => self::plugin( '0.1.0' ),
				'package' => self::package( '0.1.0' ),
				'readme'  => self::readme( '0.1.0', "= 0.1.0 =\n* First release.\n" ),
				'tags'    => array( 'v0.2.0' ),
			)
		);

		$this->assertCount( 6, $problems );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function notes(): array {
		return array(
			'the newest section'     => array( self::readme( '0.2.0', self::CHANGELOG ), '0.2.0', "* Payments retry.\n* Faster setup." ),
			'an older section'       => array( self::readme( '0.2.0', self::CHANGELOG ), '0.1.0', '* First release.' ),
			'the last section'       => array( "== Changelog ==\n\n= 0.1.0 =\n* First release.\n", '0.1.0', '* First release.' ),
			'not in the changelog'   => array( self::readme( '0.2.0', self::CHANGELOG ), '0.3.0', '' ),
			'not the upgrade notice' => array( "== Upgrade Notice ==\n\n= 0.1.0 =\nUpgrade.\n\n== Changelog ==\n\n= 0.1.0 =\n* Shipped.\n", '0.1.0', '* Shipped.' ),
			'a longer version'       => array( "== Changelog ==\n\n= 0.1.10 =\n* Ten.\n\n= 0.1.1 =\n* One.\n", '0.1.1', '* One.' ),
		);
	}

	#[DataProvider( 'notes' )]
	public function testNotesAreTheVersionsChangelogSection( string $readme, string $version, string $notes ): void {
		$this->assertSame( $notes, ReleaseCheck::notes( $readme, $version ) );
	}

	/**
	 * @return array<string, array{list<string>, string|null}>
	 */
	public static function latest(): array {
		return array(
			'none'              => array( array(), null ),
			'one'               => array( array( 'v0.1.0' ), '0.1.0' ),
			'by version'        => array( array( 'v0.9.0', 'v0.10.0', 'v0.2.0' ), '0.10.0' ),
			'only release tags' => array( array( 'v0.1.0', 'v2.0.0-rc1', '3.0.0', 'latest' ), '0.1.0' ),
		);
	}

	/**
	 * @param list<string> $tags The repo's tags.
	 */
	#[DataProvider( 'latest' )]
	public function testLatest( array $tags, ?string $latest ): void {
		$this->assertSame( $latest, ReleaseCheck::latest( $tags ) );
	}

	/**
	 * Runs the command in-process against this checkout, with its tags in a file as the release workflow writes them.
	 *
	 * @param list<string>|null $tags The tags file's lines; null: no tags file at that path.
	 * @param callable(string $notes, string $tags): list<string> $args The command's arguments.
	 * @return array{int, string, string, string} The exit status, what it printed, its errors, the notes it wrote.
	 */
	private static function command( ?array $tags, callable $args ): array {
		$dir = sys_get_temp_dir() . '/release-check-' . bin2hex( random_bytes( 6 ) );
		mkdir( $dir );
		$notes     = $dir . '/notes.md';
		$tags_file = $dir . '/tags.txt';
		if ( null !== $tags ) {
			file_put_contents( $tags_file, implode( "\n", $tags ) . "\n" );
		}
		$out = fopen( 'php://memory', 'w+' );
		$err = fopen( 'php://memory', 'w+' );
		try {
			$status = ReleaseCheck::run( $args( $notes, $tags_file ), dirname( __DIR__, 4 ), $out, $err );
			rewind( $out );
			rewind( $err );

			return array( $status, (string) stream_get_contents( $out ), (string) stream_get_contents( $err ), is_file( $notes ) ? (string) file_get_contents( $notes ) : '' );
		} finally {
			fclose( $out );
			fclose( $err );
			foreach ( array( $notes, $tags_file ) as $made ) {
				if ( is_file( $made ) ) {
					unlink( $made );
				}
			}
			rmdir( $dir );
		}
	}

	/**
	 * @return array<string, array{list<string>}>
	 */
	public static function unreleasedTags(): array {
		return array(
			'no tags'                    => array( array() ),
			'an older release'           => array( array( 'v0.0.1' ) ),
			'tags that aren\'t releases' => array( array( 'nightly', '', '  ' ) ),
		);
	}

	/**
	 * This checkout's own version, against tags that haven't released it.
	 *
	 * @param list<string> $tags The tags file's lines.
	 */
	#[DataProvider( 'unreleasedTags' )]
	public function testTheCommandWritesTheNotes( array $tags ): void {
		$version = \Routable\Woo\Plugin::VERSION;

		[ $status, $out, $err, $notes ] = self::command( $tags, static fn ( string $notes, string $file ): array => array( $version, $notes, $file ) );

		$this->assertSame( 0, $status, $err );
		$this->assertSame( "{$version} can be released\n", $out );
		$this->assertSame( ReleaseCheck::notes( (string) file_get_contents( dirname( __DIR__, 4 ) . '/readme.txt' ), $version ) . "\n", $notes );
	}

	public function testTheCommandReadsTheTagsFile(): void {
		$version = \Routable\Woo\Plugin::VERSION;

		[ $status, , $err, $notes ] = self::command( array( 'v0.0.1', " v{$version} " ), static fn ( string $notes, string $file ): array => array( $version, $notes, $file ) );

		$this->assertSame( 1, $status );
		$this->assertStringContainsString( "::error::v{$version} is already released\n", $err );
		$this->assertSame( '', $notes, 'no notes for a version that can\'t be released' );
	}

	/**
	 * @return array<string, array{list<string>|null, callable(string, string): list<string>, int, string}>
	 */
	public static function commandRuns(): array {
		$usage = "usage: php tools/release-check.php <X.Y.Z> <notes file> <tags file>\n";

		return array(
			'no arguments'        => array( array(), static fn (): array => array(), 2, $usage ),
			'only the version'    => array( array(), static fn (): array => array( '0.2.0' ), 2, $usage ),
			'no tags file'        => array( array(), static fn ( string $notes ): array => array( '0.2.0', $notes ), 2, $usage ),
			'an empty argument'   => array( array(), static fn ( string $notes, string $file ): array => array( '', $notes, $file ), 2, $usage ),
			'too many arguments'  => array( array(), static fn ( string $notes, string $file ): array => array( '0.2.0', $notes, $file, 'more' ), 2, $usage ),
			'a missing tags file' => array( null, static fn ( string $notes, string $file ): array => array( '0.2.0', $notes, $file ), 2, "can't read the tags file" ),
			'not a version'       => array( array(), static fn ( string $notes, string $file ): array => array( 'v1', $notes, $file ), 1, "::error::v1 isn't a version" ),
		);
	}

	/**
	 * @param list<string>|null                     $tags The tags file's lines; null: none.
	 * @param callable(string, string): list<string> $args The command's arguments.
	 */
	#[DataProvider( 'commandRuns' )]
	public function testTheCommandRefuses( ?array $tags, callable $args, int $status, string $says ): void {
		[ $got, $out, $err, $notes ] = self::command( $tags, $args );

		$this->assertSame( $status, $got );
		$this->assertStringContainsString( $says, $err );
		$this->assertSame( '', $out );
		$this->assertSame( '', $notes );
	}
}
