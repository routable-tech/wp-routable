<?php
/**
 * What a release must be before the release workflow tags it: a new X.Y.Z, above every released version, the same in
 * the plugin header, Plugin::VERSION, package.json and readme.txt's Stable tag, with a changelog section of its own in readme.txt.
 * Its notes are that section.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tools;

/**
 * Checks a version against the plugin's files and the repo's tags.
 */
final class ReleaseCheck {

	private const VERSION = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/';

	/**
	 * The command: php tools/release-check.php <X.Y.Z> <notes file> <tags file>. The tags file is the repo's tags,
	 * one a line, as `git tag --list` writes them (the release workflow does that first). Lists every problem and
	 * returns 1, or writes the version's readme.txt changelog section to the notes file and returns 0. Returns 2 when it
	 * can't run.
	 *
	 * @param string[] $args The arguments after the script's name.
	 * @param string   $root The plugin's directory.
	 * @param resource $out  Where it says the version can be released.
	 * @param resource $err  Where its problems go.
	 */
	public static function run( array $args, string $root, $out, $err ): int {
		[ $version, $notes_file, $tags_file ] = array_pad( $args, 3, '' );
		if ( 3 !== count( $args ) || '' === $version || '' === $notes_file || '' === $tags_file ) {
			fwrite( $err, "usage: php tools/release-check.php <X.Y.Z> <notes file> <tags file>\n" );
			return 2;
		}
		$tags = is_file( $tags_file ) ? file( $tags_file, FILE_IGNORE_NEW_LINES ) : false;
		if ( false === $tags ) {
			fwrite( $err, "can't read the tags file {$tags_file}\n" );
			return 2;
		}
		$readme = (string) file_get_contents( $root . '/readme.txt' );

		$problems = self::problems(
			$version,
			(string) file_get_contents( $root . '/wp-routable.php' ),
			(string) file_get_contents( $root . '/src/Plugin.php' ),
			(string) file_get_contents( $root . '/package.json' ),
			$readme,
			array_values( array_filter( array_map( 'trim', $tags ), static fn ( string $tag ): bool => '' !== $tag ) )
		);
		foreach ( $problems as $problem ) {
			fwrite( $err, "::error::{$problem}\n" );
		}
		if ( array() !== $problems ) {
			return 1;
		}
		file_put_contents( $notes_file, self::notes( $readme, $version ) . "\n" );
		fwrite( $out, "{$version} can be released\n" );

		return 0;
	}

	/**
	 * Every reason the version can't be released; empty when it can.
	 *
	 * @param string   $version The version to release.
	 * @param string   $header  wp-routable.php.
	 * @param string   $plugin  src/Plugin.php.
	 * @param string   $package package.json.
	 * @param string   $readme  readme.txt.
	 * @param string[] $tags    The repo's tags.
	 * @return list<string>
	 */
	public static function problems( string $version, string $header, string $plugin, string $package, string $readme, array $tags ): array {
		if ( 1 !== preg_match( self::VERSION, $version ) ) {
			return array( "{$version} isn't a version: use X.Y.Z, like 1.4.0, without a v" );
		}
		$problems = array();

		$latest = self::latest( $tags );
		if ( in_array( "v{$version}", $tags, true ) ) {
			$problems[] = "v{$version} is already released";
		} elseif ( null !== $latest && version_compare( $version, $latest, '<=' ) ) {
			$problems[] = "{$version} isn't above the latest release, {$latest}";
		}

		$problems = array_merge(
			$problems,
			self::same( $version, $header, '/^[ \t\/*#@]*Version:\s*(\S+)\s*$/m', 'wp-routable.php has no Version in its header', 'the plugin header\'s Version' ),
			self::same( $version, $plugin, "/public const VERSION = '([^']*)';/", 'src/Plugin.php has no VERSION constant', 'Plugin::VERSION' ),
			self::same( $version, $package, '/^  "version": "([^"]*)",?$/m', 'package.json has no version', 'package.json\'s version' ),
			self::same( $version, $readme, '/^Stable tag:\s*(\S+)\s*$/m', 'readme.txt has no Stable tag', 'readme.txt\'s Stable tag' )
		);

		if ( null === self::section( $readme, $version ) ) {
			$problems[] = "readme.txt's Changelog has no \"= {$version} =\" section";
		} elseif ( '' === self::notes( $readme, $version ) ) {
			$problems[] = "readme.txt's {$version} changelog section is empty";
		}

		return $problems;
	}

	/**
	 * The version's section of readme.txt's Changelog, without its heading: the GitHub release's notes. Empty when
	 * there's no such section.
	 *
	 * @param string $readme  readme.txt.
	 * @param string $version The version.
	 */
	public static function notes( string $readme, string $version ): string {
		return trim( implode( "\n", self::section( $readme, $version ) ?? array() ) );
	}

	/**
	 * The highest released version among tags like v1.2.3; null when there's none.
	 *
	 * @param string[] $tags The repo's tags.
	 */
	public static function latest( array $tags ): ?string {
		$versions = array();
		foreach ( $tags as $tag ) {
			if ( str_starts_with( $tag, 'v' ) && 1 === preg_match( self::VERSION, substr( $tag, 1 ) ) ) {
				$versions[] = substr( $tag, 1 );
			}
		}
		usort( $versions, static fn ( string $a, string $b ): int => version_compare( $a, $b ) );

		return array() === $versions ? null : $versions[ count( $versions ) - 1 ];
	}

	/**
	 * No problem when the file's version is the one released, or the one problem there is.
	 *
	 * @param string $version The version to release.
	 * @param string $source  The file.
	 * @param string $pattern Finds the file's version as its first group.
	 * @param string $missing Says the file has no version.
	 * @param string $what    Names the file's version.
	 * @return list<string>
	 */
	private static function same( string $version, string $source, string $pattern, string $missing, string $what ): array {
		if ( 1 !== preg_match( $pattern, $source, $found ) ) {
			return array( $missing );
		}

		return $found[1] === $version ? array() : array( "{$what} is {$found[1]}, not {$version}" );
	}

	/**
	 * The lines of the version's Changelog section, or null when there's none.
	 *
	 * @param string $readme  readme.txt.
	 * @param string $version The version.
	 * @return list<string>|null
	 */
	private static function section( string $readme, string $version ): ?array {
		$in_changelog = false;
		$lines        = null;
		$all          = preg_split( '/\R/', $readme );
		foreach ( false === $all ? array() : $all as $line ) {
			if ( str_starts_with( $line, '== ' ) ) {
				if ( null !== $lines ) {
					break;
				}
				$in_changelog = '== Changelog ==' === trim( $line );
				continue;
			}
			if ( ! $in_changelog ) {
				continue;
			}
			if ( 1 === preg_match( '/^= (.+) =\s*$/', $line, $heading ) ) {
				if ( null !== $lines ) {
					break;
				}
				if ( trim( $heading[1] ) === $version ) {
					$lines = array();
				}
				continue;
			}
			if ( null !== $lines ) {
				$lines[] = $line;
			}
		}

		return $lines;
	}
}
