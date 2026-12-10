<?php
/**
 * Tests for the gateway's checkout label.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Gateway;

use Routable\Woo\Gateway\Gateway;
use Routable\Woo\Settings\FormFields;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\Unit\Admin\AdminTestCase;

final class GatewayTest extends AdminTestCase {

	/**
	 * The gateway over saved settings.
	 *
	 * @param array<string, string> $settings Saved settings.
	 */
	private function gateway( array $settings ): Gateway {
		$this->store['woocommerce_routable_settings'] = $settings;

		return new Gateway();
	}

	public function testAnEmptySavedTitleShowsTheDefault(): void {
		$this->assertSame( FormFields::default_title(), $this->gateway( array( Options::TITLE => '' ) )->get_title() );
	}

	public function testABlankSavedTitleShowsTheDefault(): void {
		$this->assertSame( 'Online Card Payment', $this->gateway( array( Options::TITLE => '   ' ) )->get_title() );
	}

	public function testASavedTitleIsKept(): void {
		$this->assertSame( 'Pay by card', $this->gateway( array( Options::TITLE => 'Pay by card' ) )->get_title() );
	}

	public function testAShopThatSavedTheOldDefaultKeepsIt(): void {
		$this->assertSame( 'Card', $this->gateway( array( Options::TITLE => 'Card' ) )->get_title() );
	}

	public function testNoIconWithoutLogos(): void {
		$this->assertSame( '', $this->gateway( array() )->get_icon() );
	}

	public function testTheIconShowsTheChosenLogos(): void {
		$icon = $this->gateway( array( Options::PAYMENT_LOGOS => 'visa,amex' ) )->get_icon();

		$this->assertStringContainsString( 'routable-logos--after', $icon );
		$this->assertStringContainsString( 'assets/logos/visa.svg', $icon );
		$this->assertStringContainsString( 'alt="Visa"', $icon );
		$this->assertStringContainsString( 'assets/logos/amex.svg', $icon );
		$this->assertStringNotContainsString( 'mastercard', $icon );
	}

	public function testTheIconCanGoBeforeTheLabel(): void {
		$icon = $this->gateway(
			array(
				Options::PAYMENT_LOGOS => 'visa',
				Options::LOGO_POSITION => 'before',
			)
		)->get_icon();

		$this->assertStringContainsString( 'routable-logos--before', $icon );
	}

	public function testTheIconGoesThroughWooCommercesFilter(): void {
		\Brain\Monkey\Filters\expectApplied( 'woocommerce_gateway_icon' )->once()->andReturn( '<i>theirs</i>' );

		$this->assertSame( '<i>theirs</i>', $this->gateway( array( Options::PAYMENT_LOGOS => 'visa' ) )->get_icon() );
	}

	public function testThePickerRowListsEveryLogoAndChecksTheSavedOnes(): void {
		$field = FormFields::fields()[ Options::PAYMENT_LOGOS ];
		$html  = $this->gateway( array( Options::PAYMENT_LOGOS => 'visa' ) )->generate_routable_logos_html( Options::PAYMENT_LOGOS, $field );

		$this->assertStringContainsString( 'data-routable-logos', $html );
		$this->assertSame( 22, substr_count( $html, 'name="woocommerce_routable_payment_logos[]"' ) );
		$this->assertMatchesRegularExpression( '/value="visa" checked/', $html );
		$this->assertDoesNotMatchRegularExpression( '/value="amex" checked/', $html );
	}

	public function testThePickerRowSeparatesTheLogosByCategory(): void {
		$field = FormFields::fields()[ Options::PAYMENT_LOGOS ];
		$html  = $this->gateway( array( Options::PAYMENT_LOGOS => 'ideal' ) )->generate_routable_logos_html( Options::PAYMENT_LOGOS, $field );

		$this->assertSame( 5, substr_count( $html, '<fieldset' ) );
		$positions = array_map(
			static fn ( string $text ): int|false => strpos( $html, $text ),
			array( '>Cards<', 'value="visa"', '>Wallets<', 'value="apple-pay"', '>Buy now, pay later<', 'value="klarna"', '>Bank payments<', 'value="ideal" checked' )
		);
		$this->assertNotContains( false, $positions );
		$sorted = $positions;
		sort( $sorted );
		$this->assertSame( $sorted, $positions );
		// A ticked logo shows while the picker is closed, and an unticked one is there to show when it's ticked.
		$this->assertMatchesRegularExpression( '/data-routable-logo="ideal"\s*\/>/', $html );
		$this->assertMatchesRegularExpression( '/data-routable-logo="klarna" hidden/', $html );
	}
}
