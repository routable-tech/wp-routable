<?php
/**
 * Renders the admin templates.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

use Routable\Woo\Plugin;

/**
 * Templates live in `templates/admin/`; each reads its data from `$args` and escapes everything it prints.
 */
final class View {

	/**
	 * Prints a template.
	 *
	 * @param string               $template Name without `.php`, e.g. `settings-tabs`.
	 * @param array<string, mixed> $args     The template's data.
	 * @throws \InvalidArgumentException Not a template name.
	 */
	public static function render( string $template, array $args = array() ): void {
		if ( 1 !== preg_match( '/^[a-z0-9-]+$/', $template ) ) {
			throw new \InvalidArgumentException( 'Not a template name.' );
		}
		$file = Plugin::instance()->path( 'templates/admin/' . $template . '.php' );

		// The template reads $args.
		( static function ( string $routable_file, array $args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Used by the included template.
			include $routable_file;
		} )( $file, $args );
	}

	/**
	 * A template's output as a string.
	 *
	 * @param string               $template Name without `.php`.
	 * @param array<string, mixed> $args     The template's data.
	 */
	public static function html( string $template, array $args = array() ): string {
		ob_start();
		try {
			self::render( $template, $args );
		} finally {
			$html = (string) ob_get_clean();
		}

		return $html;
	}
}
