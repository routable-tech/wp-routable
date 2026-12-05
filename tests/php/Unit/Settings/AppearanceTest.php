<?php
/**
 * Tests for the card fields' appearance.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Settings\Appearance;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\TestCase;

final class AppearanceTest extends TestCase {

	public function testEveryColourSettingMapsToAVariable(): void {
		$this->assertSame(
			array(
				'color_primary'        => 'colorPrimary',
				'color_background'     => 'colorBackground',
				'color_text'           => 'colorText',
				'color_text_secondary' => 'colorTextSecondary',
				'color_placeholder'    => 'colorPlaceholder',
				'color_border'         => 'colorBorder',
				'color_danger'         => 'colorDanger',
			),
			Appearance::COLORS
		);
		$this->assertSame(
			array(
				'color_primary_dark'        => 'colorPrimary',
				'color_background_dark'     => 'colorBackground',
				'color_text_dark'           => 'colorText',
				'color_text_secondary_dark' => 'colorTextSecondary',
				'color_placeholder_dark'    => 'colorPlaceholder',
				'color_border_dark'         => 'colorBorder',
				'color_danger_dark'         => 'colorDanger',
			),
			Appearance::DARK_COLORS
		);
		$this->assertSame( array( 'auto', 'light', 'dark' ), Appearance::THEMES );
	}

	public function testDefaultsAreTheThemeOnly(): void {
		$this->assertSame( array( 'theme' => 'auto' ), ( new Appearance( new Options( array() ) ) )->to_array() );
	}

	/**
	 * Each theme sends its own set: auto both, a fixed theme only its own. Only the colours that are set.
	 *
	 * @return array<string, array{string, array<string, mixed>}>
	 */
	public static function theme_sets(): array {
		$light = array( 'colorPrimary' => '#0a7cff' );
		$dark  = array( 'colorText' => '#eee' );

		return array(
			'auto sends both'     => array(
				'auto',
				array(
					'theme' => 'auto',
					'light' => $light,
					'dark'  => $dark,
				),
			),
			'light sends its own' => array(
				'light',
				array(
					'theme' => 'light',
					'light' => $light,
				),
			),
			'dark sends its own'  => array(
				'dark',
				array(
					'theme' => 'dark',
					'dark'  => $dark,
				),
			),
		);
	}

	/**
	 * @param string               $theme    The saved theme.
	 * @param array<string, mixed> $expected What the fields get.
	 */
	#[DataProvider( 'theme_sets' )]
	public function testEachThemeSendsItsOwnSet( string $theme, array $expected ): void {
		$options = new Options(
			array(
				Options::APPEARANCE_THEME => $theme,
				Options::COLOR_PRIMARY    => '#0A7CFF',
				Options::COLOR_BORDER     => '',
				Options::COLOR_TEXT_DARK  => '#EEE',
			)
		);

		$this->assertSame( $expected, ( new Appearance( $options ) )->to_array() );
	}

	public function testStoredJunkIsNeverSent(): void {
		$options = new Options(
			array(
				Options::APPEARANCE_THEME => 'neon',
				Options::COLOR_TEXT       => 'red;background:url(x)',
				Options::COLOR_BACKGROUND => '#fff',
			)
		);

		$this->assertSame(
			array(
				'theme' => 'auto',
				'light' => array( 'colorBackground' => '#fff' ),
			),
			( new Appearance( $options ) )->to_array()
		);
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function colours(): array {
		return array(
			'short'            => array( '#abc', '#abc' ),
			'long'             => array( '#a1b2c3', '#a1b2c3' ),
			'upper case'       => array( '#A1B2C3', '#a1b2c3' ),
			'spaces'           => array( '  #a1b2c3 ', '#a1b2c3' ),
			'empty'            => array( '', '' ),
			'no hash'          => array( 'a1b2c3', '' ),
			'four digits'      => array( '#abcd', '' ),
			'eight digits'     => array( '#a1b2c3d4', '' ),
			'name'             => array( 'red', '' ),
			'rgb()'            => array( 'rgb(0,0,0)', '' ),
			'not hex'          => array( '#ggg', '' ),
			'css injection'    => array( '#fff;color:red', '' ),
			'newline appended' => array( "#fff\n", '#fff' ),
		);
	}

	#[DataProvider( 'colours' )]
	public function testSanitizeColor( string $input, string $expected ): void {
		$this->assertSame( $expected, Appearance::sanitize_color( $input ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function themes(): array {
		return array(
			'auto'       => array( 'auto', 'auto' ),
			'light'      => array( 'light', 'light' ),
			'dark'       => array( 'dark', 'dark' ),
			'upper case' => array( 'DARK', 'dark' ),
			'unknown'    => array( 'neon', 'auto' ),
			'empty'      => array( '', 'auto' ),
		);
	}

	#[DataProvider( 'themes' )]
	public function testSanitizeTheme( string $input, string $expected ): void {
		$this->assertSame( $expected, Appearance::sanitize_theme( $input ) );
	}
}
