<?php
/**
 * Tests for the settings field definitions.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Settings;

use Brain\Monkey\Functions;
use Routable\Woo\Settings\Appearance;
use Routable\Woo\Settings\FormFields;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\TestCase;

final class FormFieldsTest extends TestCase {

	public function testTheTitleFallsBackToTheDefaultWhenBlank(): void {
		\Brain\Monkey\Functions\stubTranslationFunctions();

		$this->assertSame( 'Online Card Payment', FormFields::title_or_default( '' ) );
		$this->assertSame( 'Online Card Payment', FormFields::title_or_default( " \t" ) );
		$this->assertSame( 'Visa', FormFields::title_or_default( 'Visa' ) );
	}

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
	}

	public function testTabsInOrder(): void {
		$this->assertSame(
			array(
				'connection'  => 'Connection',
				'checkout'    => 'Checkout',
				'card_fields' => 'Inline',
				'webhooks'    => 'Webhooks',
				'advanced'    => 'Advanced',
			),
			FormFields::tabs()
		);
	}

	public function testEveryFieldIsAKnownSettingOnAKnownTab(): void {
		foreach ( FormFields::fields() as $key => $field ) {
			$this->assertArrayHasKey( $key, Options::DEFAULTS, $key );
			$this->assertArrayHasKey( $field['tab'], FormFields::tabs(), $key );
			$this->assertIsString( $field['title'] ?? null, $key );
			$this->assertIsString( $field['type'] ?? null, $key );
		}
	}

	public function testSecretsConnectionAndInternalSettingsAreNotFields(): void {
		$fields = FormFields::fields();

		foreach ( array( Options::ENDPOINT, Options::SECRET_KEY, Options::PUBLIC_KEY, Options::ACCOUNT_ID, Options::ACCOUNT_NAME, Options::ACCOUNT_MODE, Options::ACCOUNT_LIVEMODE, Options::WEBHOOK_ENDPOINT_ID, Options::WEBHOOK_SECRET, Options::INSTALL_ID, Options::WIZARD_DONE ) as $key ) {
			$this->assertArrayNotHasKey( $key, $fields, $key );
		}
		$this->assertSame( array(), FormFields::for_tab( FormFields::TAB_CONNECTION ) );
		$this->assertSame( array(), FormFields::for_tab( FormFields::TAB_WEBHOOKS ) );
	}

	public function testTheCheckoutTab(): void {
		$keys = array_keys( FormFields::for_tab( FormFields::TAB_CHECKOUT ) );

		$this->assertSame(
			array(
				Options::ENABLED,
				Options::SEND_ITEMS,
				Options::TITLE,
				Options::PAYMENT_LOGOS,
				Options::LOGO_POSITION,
				Options::DESCRIPTION,
				Options::CHECKOUT_METHODS,
				Options::METHOD_CARD,
				Options::METHOD_PAYPAL,
				Options::METHOD_KLARNA,
				Options::METHOD_AFTERPAY,
				Options::METHOD_AFFIRM,
				Options::METHOD_AMAZON_PAY,
				Options::METHOD_CASHAPP,
				Options::METHOD_KAKAO_PAY,
				Options::METHOD_IDEAL,
				Options::METHOD_BANCONTACT,
				Options::METHOD_P24,
				Options::METHOD_TRUSTLY,
				Options::METHOD_MULTIBANCO,
				Options::METHOD_CRYPTO,
				Options::INTEGRATION,
				Options::ROUTING_PROFILE,
				Options::CHECKOUT_BRAND,
				Options::CHECKOUT_LANGUAGE,
			),
			$keys
		);
	}

	public function testTheCardFieldsTab(): void {
		$this->assertSame(
			array_merge( array( Options::APPEARANCE_THEME ), array_keys( Appearance::COLORS ), array_keys( Appearance::DARK_COLORS ) ),
			array_keys( FormFields::for_tab( FormFields::TAB_CARD_FIELDS ) )
		);
	}

	public function testTheChoicesAreRedirectAndInline(): void {
		$this->assertSame(
			array(
				'redirect' => 'Redirect',
				'inline'   => 'Inline',
			),
			FormFields::fields()[ Options::INTEGRATION ]['options']
		);
	}

	public function testEachColourBelongsToItsTheme(): void {
		$fields = FormFields::fields();

		foreach ( array_keys( Appearance::COLORS ) as $key ) {
			$this->assertSame( 'light', $fields[ $key ]['routable_scheme'], $key );
			$this->assertStringContainsString( '(light)', $fields[ $key ]['title'], $key );
		}
		foreach ( array_keys( Appearance::DARK_COLORS ) as $key ) {
			$this->assertSame( 'dark', $fields[ $key ]['routable_scheme'], $key );
			$this->assertStringContainsString( '(dark)', $fields[ $key ]['title'], $key );
			$this->assertSame( 'color', $fields[ $key ]['type'], $key );
			$this->assertSame( 'inline', $fields[ $key ]['routable_for'], $key );
		}
	}

	public function testTheAdvancedTab(): void {
		$this->assertSame(
			array( Options::DEBUG_LOG, Options::LOG_REQUESTS, Options::LOG_RESPONSES, Options::LOG_WEBHOOKS, Options::KEEP_DATA ),
			array_keys( FormFields::for_tab( FormFields::TAB_ADVANCED ) )
		);
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function log_switches(): iterable {
		yield 'requests' => array( Options::LOG_REQUESTS, 'Log all requests' );
		yield 'responses' => array( Options::LOG_RESPONSES, 'Log all responses' );
		yield 'webhooks' => array( Options::LOG_WEBHOOKS, 'Log webhook activity' );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'log_switches' )]
	public function testTheLogSwitchesAreCheckboxesOffByDefault( string $key, string $label ): void {
		$field = FormFields::fields()[ $key ];

		$this->assertSame( 'checkbox', $field['type'] );
		$this->assertSame( 'no', $field['default'] );
		$this->assertSame( $label, $field['label'] );
		$this->assertSame( 'no', Options::DEFAULTS[ $key ] );
		$this->assertArrayNotHasKey( 'description', $field );
	}

	public function testTheDebugLogFieldStaysAsItIs(): void {
		$field = FormFields::fields()[ Options::DEBUG_LOG ];

		$this->assertSame( 'Debug log', $field['title'] );
		$this->assertSame( 'Log each payment step', $field['label'] );
		$this->assertSame( 'no', $field['default'] );
	}

	public function testDefaultsMatchTheOptions(): void {
		$fields = FormFields::fields();

		foreach ( $fields as $key => $field ) {
			if ( Options::TITLE === $key ) {
				continue;
			}
			$this->assertSame( Options::DEFAULTS[ $key ], $field['default'] ?? '', $key );
		}
		$this->assertSame( 'Online Card Payment', $fields[ Options::TITLE ]['default'] );
		$this->assertSame( 'Online Card Payment', FormFields::default_title() );
	}

	public function testSwitchesAreCheckboxes(): void {
		$fields = FormFields::fields();

		$this->assertArrayNotHasKey( 'save_customers', $fields, 'Signed-in shoppers are always customers: no switch.' );
		foreach ( array( Options::ENABLED, Options::SEND_ITEMS, Options::DEBUG_LOG ) as $key ) {
			$this->assertSame( 'checkbox', $fields[ $key ]['type'], $key );
			$this->assertIsString( $fields[ $key ]['label'] ?? null, $key );
		}
	}

	public function testChoices(): void {
		$fields = FormFields::fields();

		$this->assertSame( FormFields::TYPE_INTEGRATION, $fields[ Options::INTEGRATION ]['type'] );
		$this->assertSame( array( 'redirect', 'inline' ), array_keys( $fields[ Options::INTEGRATION ]['options'] ) );
		$this->assertSame( 'select', $fields[ Options::APPEARANCE_THEME ]['type'] );
		$this->assertSame( Appearance::THEMES, array_keys( $fields[ Options::APPEARANCE_THEME ]['options'] ) );
		$this->assertSame( array( '' => 'Account default' ), $fields[ Options::ROUTING_PROFILE ]['options'] );
		$this->assertSame( array( '' => 'Account default' ), $fields[ Options::CHECKOUT_BRAND ]['options'] );
	}

	public function testColoursAreColourFieldsForCardFieldsOnly(): void {
		$fields = FormFields::fields();

		foreach ( array_keys( Appearance::COLORS ) as $key ) {
			$this->assertSame( 'color', $fields[ $key ]['type'], $key );
			$this->assertSame( 'inline', $fields[ $key ]['routable_for'], $key );
		}
		$this->assertSame( 'inline', $fields[ Options::APPEARANCE_THEME ]['routable_for'] );
		$this->assertSame( 'redirect', $fields[ Options::CHECKOUT_BRAND ]['routable_for'] );
		$this->assertArrayNotHasKey( 'routable_for', $fields[ Options::ROUTING_PROFILE ] );
	}

	public function testForAnUnknownTab(): void {
		$this->assertSame( array(), FormFields::for_tab( 'nope' ) );
	}
}
