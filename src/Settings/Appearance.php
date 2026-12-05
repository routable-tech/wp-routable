<?php
/**
 * The card fields' appearance from the settings.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Settings;

/**
 * Passed as is to `RoutableElements.mount({ appearance })`. The theme (`auto`, `light`, `dark`) and the merchant's own
 * colours: a set per theme, `auto` sending both and a fixed theme only its own. Colours are hex only in the settings
 * (`#rgb`, `#rrggbb`); an empty one is left out so the fields keep their own for that theme.
 */
final class Appearance {

	public const THEMES = array( 'auto', 'light', 'dark' );

	/** Option key => the card fields' appearance variable it sets in the dark theme. */
	public const DARK_COLORS = array(
		Options::COLOR_PRIMARY_DARK        => 'colorPrimary',
		Options::COLOR_BACKGROUND_DARK     => 'colorBackground',
		Options::COLOR_TEXT_DARK           => 'colorText',
		Options::COLOR_TEXT_SECONDARY_DARK => 'colorTextSecondary',
		Options::COLOR_PLACEHOLDER_DARK    => 'colorPlaceholder',
		Options::COLOR_BORDER_DARK         => 'colorBorder',
		Options::COLOR_DANGER_DARK         => 'colorDanger',
	);

	/** Option key => the card fields' appearance variable it sets in the light theme. */
	public const COLORS = array(
		Options::COLOR_PRIMARY        => 'colorPrimary',
		Options::COLOR_BACKGROUND     => 'colorBackground',
		Options::COLOR_TEXT           => 'colorText',
		Options::COLOR_TEXT_SECONDARY => 'colorTextSecondary',
		Options::COLOR_PLACEHOLDER    => 'colorPlaceholder',
		Options::COLOR_BORDER         => 'colorBorder',
		Options::COLOR_DANGER         => 'colorDanger',
	);

	/**
	 * Builds it from the settings.
	 *
	 * @param Options $options The settings.
	 */
	public function __construct( private readonly Options $options ) {}

	/**
	 * The appearance object for elements.js: `{ theme, light?, dark? }`, with only the colours that are set.
	 *
	 * @return array{theme: string, light?: array<string, string>, dark?: array<string, string>}
	 */
	public function to_array(): array {
		$theme      = self::sanitize_theme( $this->options->get( Options::APPEARANCE_THEME ) );
		$appearance = array( 'theme' => $theme );

		$light = 'dark' === $theme ? array() : $this->variables( self::COLORS );
		if ( array() !== $light ) {
			$appearance['light'] = $light;
		}
		$dark = 'light' === $theme ? array() : $this->variables( self::DARK_COLORS );
		if ( array() !== $dark ) {
			$appearance['dark'] = $dark;
		}

		return $appearance;
	}

	/**
	 * The variables of one set that are saved.
	 *
	 * @param array<string, string> $colors Option key => variable.
	 * @return array<string, string>
	 */
	private function variables( array $colors ): array {
		$variables = array();
		foreach ( $colors as $key => $variable ) {
			$color = self::sanitize_color( $this->options->get( $key ) );
			if ( '' !== $color ) {
				$variables[ $variable ] = $color;
			}
		}

		return $variables;
	}

	/**
	 * A colour as saved: `#rgb` or `#rrggbb` lower case, else ''.
	 *
	 * @param string $value What the colour picker sent.
	 */
	public static function sanitize_color( string $value ): string {
		$value = strtolower( trim( $value ) );

		return 1 === preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/D', $value ) ? $value : '';
	}

	/**
	 * A theme as saved: one of {@see self::THEMES}, else `auto`.
	 *
	 * @param string $value What the form sent.
	 */
	public static function sanitize_theme( string $value ): string {
		$value = strtolower( trim( $value ) );

		return in_array( $value, self::THEMES, true ) ? $value : 'auto';
	}
}
