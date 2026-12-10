<?php
/**
 * Tests for reading the posted Checkout and Advanced settings.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Admin;

use Routable\Woo\Settings\FormFields;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Admin\CheckoutSettings;
use Routable\Woo\Settings\Options;

final class CheckoutSettingsTest extends AdminTestCase {

	/**
	 * @param array<string, string> $override Settings.
	 */
	private function options( array $override = array() ): Options {
		$this->connect_shop( $override );

		return Options::load();
	}

	/**
	 * Posts values under the gateway's field names.
	 *
	 * @param array<string, mixed> $values Key => value.
	 * @return array<string, mixed>
	 */
	private static function post( array $values ): array {
		$post = array();
		foreach ( $values as $key => $value ) {
			$post[ CheckoutSettings::name( $key ) ] = $value;
		}

		return $post;
	}

	public function testFieldNames(): void {
		$this->assertSame( 'woocommerce_routable_color_primary', CheckoutSettings::name( Options::COLOR_PRIMARY ) );
	}

	public function testReadsOnlyTheKeysAsked(): void {
		$result = CheckoutSettings::from_post( $this->options(), array( Options::SEND_ITEMS ), self::post( array( Options::TITLE => 'X' ) ) );

		$this->assertSame( array( Options::SEND_ITEMS => 'no' ), $result['changes'] );
		$this->assertSame( array(), $result['errors'] );
	}

	public function testThePaymentLogosAreSavedInDisplayOrder(): void {
		$result = CheckoutSettings::from_post(
			$this->options(),
			array( Options::PAYMENT_LOGOS ),
			self::post( array( Options::PAYMENT_LOGOS => array( 'mastercard', 'visa', 'nope' ) ) )
		);

		$this->assertSame( array( Options::PAYMENT_LOGOS => 'visa,mastercard' ), $result['changes'] );
	}

	public function testNoTickedLogosClearsThem(): void {
		$result = CheckoutSettings::from_post( $this->options( array( Options::PAYMENT_LOGOS => 'visa' ) ), array( Options::PAYMENT_LOGOS ), array() );

		$this->assertSame( array( Options::PAYMENT_LOGOS => '' ), $result['changes'] );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function logo_positions(): array {
		return array(
			'before'  => array( 'before', 'before' ),
			'after'   => array( 'after', 'after' ),
			'unknown' => array( 'sideways', 'after' ),
		);
	}

	#[DataProvider( 'logo_positions' )]
	public function testTheLogoPosition( string $posted, string $saved ): void {
		$result = CheckoutSettings::from_post( $this->options(), array( Options::LOGO_POSITION ), self::post( array( Options::LOGO_POSITION => $posted ) ) );

		$this->assertSame( array( Options::LOGO_POSITION => $saved ), $result['changes'] );
	}

	public function testUnknownKeysAreIgnored(): void {
		$result = CheckoutSettings::from_post( $this->options(), array( Options::SECRET_KEY, 'nope' ), self::post( array( Options::SECRET_KEY => 'sk_test_x' ) ) );

		$this->assertSame( array(), $result['changes'] );
	}

	/**
	 * @return array<string, array{mixed, string}>
	 */
	public static function checkboxes(): array {
		return array(
			'ticked'  => array( '1', 'yes' ),
			'yes'     => array( 'yes', 'yes' ),
			'missing' => array( null, 'no' ),
			'empty'   => array( '', 'no' ),
			'zero'    => array( '0', 'no' ),
			'array'   => array( array( '1' ), 'no' ),
		);
	}

	#[DataProvider( 'checkboxes' )]
	public function testCheckboxes( mixed $posted, string $expected ): void {
		$both = array(
			Options::ENABLED   => $posted,
			Options::DEBUG_LOG => $posted,
		);
		$post = null === $posted ? array() : self::post( $both );

		$result = CheckoutSettings::from_post( $this->options(), array( Options::ENABLED, Options::DEBUG_LOG ), $post );

		$this->assertSame( $expected, $result['changes'][ Options::ENABLED ] );
		$this->assertSame( $expected, $result['changes'][ Options::DEBUG_LOG ] );
	}

	public function testTitleAndDescription(): void {
		$result = CheckoutSettings::from_post(
			$this->options(),
			array( Options::TITLE, Options::DESCRIPTION ),
			self::post(
				array(
					Options::TITLE       => '  Pay by card ',
					Options::DESCRIPTION => " Visa and Mastercard \n",
				)
			)
		);

		$this->assertSame( 'Pay by card', $result['changes'][ Options::TITLE ] );
		$this->assertSame( 'Visa and Mastercard', $result['changes'][ Options::DESCRIPTION ] );
	}

	public function testAnEmptyTitleIsTheDefault(): void {
		$result = CheckoutSettings::from_post( $this->options(), array( Options::TITLE ), self::post( array( Options::TITLE => '  ' ) ) );

		$this->assertSame( 'Online Card Payment', $result['changes'][ Options::TITLE ] );
	}

	/**
	 * @return array<string, array{array<string, string>, string, string, list<string>}>
	 */
	public static function integrations(): array {
		return array(
			'redirect'             => array( array(), 'redirect', 'redirect', array() ),
			'inline on pro'        => array( array(), 'inline', 'inline', array() ),
			'unknown'              => array( array(), 'iframe', 'redirect', array() ),
			'inline on lite'       => array( array( Options::ACCOUNT_MODE => 'lite' ), 'inline', 'redirect', array( 'Inline needs a Pro account.' ) ),
			'inline without key'   => array( array( Options::PUBLIC_KEY => '' ), 'inline', 'redirect', array( 'Inline needs the public key. Add it on the Connection tab.' ) ),
			'redirect on lite'     => array( array( Options::ACCOUNT_MODE => 'lite' ), 'redirect', 'redirect', array() ),
			'upper case is folded' => array( array(), 'INLINE', 'inline', array() ),
		);
	}

	/**
	 * @param array<string, string> $settings Saved settings.
	 * @param string                $posted   Posted integration.
	 * @param string                $expected Saved integration.
	 * @param list<string>          $errors   Errors.
	 */
	#[DataProvider( 'integrations' )]
	public function testInlineOnlyForProWithAPublicKey( array $settings, string $posted, string $expected, array $errors ): void {
		$result = CheckoutSettings::from_post( $this->options( $settings ), array( Options::INTEGRATION ), self::post( array( Options::INTEGRATION => $posted ) ) );

		$this->assertSame( $expected, $result['changes'][ Options::INTEGRATION ] );
		$this->assertSame( $errors, $result['errors'] );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function ids(): array {
		return array(
			'profile'          => array( Options::ROUTING_PROFILE, 'rp_9xK2mN4pQ7rS1tUv3wY6zB8c', 'rp_9xK2mN4pQ7rS1tUv3wY6zB8c' ),
			'profile default'  => array( Options::ROUTING_PROFILE, '', '' ),
			'profile junk'     => array( Options::ROUTING_PROFILE, 'rp_<script>', '' ),
			'brand as profile' => array( Options::ROUTING_PROFILE, 'cb_4Hq8mN2pQ7rS1tUv3wY6zB8c', '' ),
			'brand'            => array( Options::CHECKOUT_BRAND, 'cb_4Hq8mN2pQ7rS1tUv3wY6zB8c', 'cb_4Hq8mN2pQ7rS1tUv3wY6zB8c' ),
			'brand too short'  => array( Options::CHECKOUT_BRAND, 'cb_4Hq8', '' ),
			'profile as brand' => array( Options::CHECKOUT_BRAND, 'rp_9xK2mN4pQ7rS1tUv3wY6zB8c', '' ),
		);
	}

	#[DataProvider( 'ids' )]
	public function testPickerIds( string $key, string $posted, string $expected ): void {
		$result = CheckoutSettings::from_post( $this->options(), array( $key ), self::post( array( $key => $posted ) ) );

		$this->assertSame( $expected, $result['changes'][ $key ] );
	}

	public function testThemeAndColours(): void {
		$result = CheckoutSettings::from_post(
			$this->options( array( Options::COLOR_BORDER => '#ddd' ) ),
			array( Options::APPEARANCE_THEME, Options::COLOR_PRIMARY, Options::COLOR_TEXT, Options::COLOR_BORDER ),
			self::post(
				array(
					Options::APPEARANCE_THEME => 'Dark',
					Options::COLOR_PRIMARY    => '#0A7CFF',
					Options::COLOR_TEXT       => '',
					Options::COLOR_BORDER     => 'red',
				)
			)
		);

		$this->assertSame(
			array(
				Options::APPEARANCE_THEME => 'dark',
				Options::COLOR_PRIMARY    => '#0a7cff',
				Options::COLOR_TEXT       => '',
				Options::COLOR_BORDER     => '#ddd',
			),
			$result['changes']
		);
		$this->assertSame( array( 'Border colour (light): enter a colour like #1a2b3c.' ), $result['errors'] );
	}

	public function testAnUnknownThemeIsAuto(): void {
		$result = CheckoutSettings::from_post( $this->options(), array( Options::APPEARANCE_THEME ), self::post( array( Options::APPEARANCE_THEME => 'neon' ) ) );

		$this->assertSame( 'auto', $result['changes'][ Options::APPEARANCE_THEME ] );
	}

	/**
	 * @return iterable<string, array{string, string, string}>
	 */
	public static function selects(): iterable {
		yield 'show methods' => array( Options::CHECKOUT_METHODS, 'choose', 'choose' );
		yield 'the payment page' => array( Options::CHECKOUT_METHODS, 'one', 'one' );
		yield 'an unknown mode' => array( Options::CHECKOUT_METHODS, 'every', 'one' );
		yield 'a language' => array( Options::CHECKOUT_LANGUAGE, 'es', 'es' );
		yield 'hebrew' => array( Options::CHECKOUT_LANGUAGE, 'he', 'he' );
		yield 'an unknown language' => array( Options::CHECKOUT_LANGUAGE, 'xx', '' );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'selects' )]
	public function testAChoiceIsSaved( string $key, string $posted, string $saved ): void {
		$result = CheckoutSettings::from_post( Options::load(), array( $key ), self::named( array( $key => $posted ) ) );

		$this->assertSame( array( $key => $saved ), $result['changes'] );
	}

	public function testEverySettingOfTheTabsIsSaved(): void {
		$this->connect_shop();
		foreach ( array( FormFields::TAB_CHECKOUT, FormFields::TAB_CARD_FIELDS, FormFields::TAB_ADVANCED ) as $tab ) {
			$keys = array_keys( FormFields::for_tab( $tab ) );

			$this->assertEqualsCanonicalizing( $keys, array_keys( CheckoutSettings::from_post( Options::load(), $keys, array() )['changes'] ), $tab );
		}
	}

	public function testShowingMethodsNeedsOne(): void {
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'absint' )->alias( static fn ( $v ): int => abs( (int) $v ) );
		$keys = array( Options::CHECKOUT_METHODS, Options::METHOD_LIST );
		$post = static fn ( array $ids ): array => CheckoutSettings::from_post(
			Options::load(),
			$keys,
			self::named(
				array(
					Options::CHECKOUT_METHODS => 'choose',
					Options::METHOD_LIST      => array( 'ids' => $ids ),
				)
			)
		);

		$this->assertCount( 1, $post( array() )['errors'] );
		$this->assertSame( array(), $post( array( 'paypal' ) )['errors'] );
		$this->assertStringContainsString( '"paypal"', $post( array( 'paypal' ) )['changes'][ Options::METHOD_LIST ] );
	}
}
