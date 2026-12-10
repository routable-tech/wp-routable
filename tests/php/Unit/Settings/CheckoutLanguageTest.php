<?php
/**
 * The Checkout language setting: which language is sent for a customer.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Settings;

use Brain\Monkey\Functions;
use Routable\Woo\Settings\CheckoutLanguage;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\TestCase;

/**
 * A fixed choice wins; otherwise the site's locale, and English for anything we don't have.
 */
final class CheckoutLanguageTest extends TestCase {

	/**
	 * Locale => language.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function locales(): array {
		return array(
			'english'            => array( 'en_US', 'en' ),
			'british'            => array( 'en_GB', 'en' ),
			'spain'              => array( 'es_ES', 'es' ),
			'mexico'             => array( 'es_MX', 'es' ),
			'brazil'             => array( 'pt_BR', 'pt' ),
			'portugal'           => array( 'pt_PT', 'pt' ),
			'france'             => array( 'fr_FR', 'fr' ),
			'israel'             => array( 'he_IL', 'he' ),
			'hebrew alone'       => array( 'he', 'he' ),
			'hebrew old code'    => array( 'iw_IL', 'he' ),
			'simplified'         => array( 'zh_CN', 'zh' ),
			'singapore'          => array( 'zh_SG', 'zh' ),
			'taiwan'             => array( 'zh_TW', 'en' ),
			'hong kong'          => array( 'zh_HK', 'en' ),
			'a language we lack' => array( 'de_DE', 'en' ),
			'a language alone'   => array( 'fr', 'fr' ),
			'a dash'             => array( 'pt-BR', 'pt' ),
			'a formal variant'   => array( 'pt_PT_ao90', 'pt' ),
			'none'               => array( '', 'en' ),
		);
	}

	/**
	 * A site's locale.
	 *
	 * @dataProvider locales
	 *
	 * @param string $locale The locale.
	 * @param string $want   The language.
	 */
	public function testALocalesLanguage( string $locale, string $want ): void {
		$this->assertSame( $want, CheckoutLanguage::of_locale( $locale ) );
	}

	public function testAChoiceWinsOverTheSite(): void {
		Functions\when( 'determine_locale' )->justReturn( 'de_DE' );

		$this->assertSame( 'zh', CheckoutLanguage::for_customer( new Options( array( Options::CHECKOUT_LANGUAGE => 'zh' ) ) ) );
	}

	public function testNoChoiceUsesTheSite(): void {
		Functions\when( 'determine_locale' )->justReturn( 'es_ES' );

		$this->assertSame( 'es', CheckoutLanguage::for_customer( new Options( array() ) ) );
	}

	public function testASavedValueThatIsNoChoiceUsesTheSite(): void {
		Functions\when( 'determine_locale' )->justReturn( 'fr_FR' );

		$this->assertSame( 'fr', CheckoutLanguage::for_customer( new Options( array( Options::CHECKOUT_LANGUAGE => 'de' ) ) ) );
	}

	public function testTheSettingOffersEveryLanguageAndTheSite(): void {
		Functions\stubTranslationFunctions();

		$this->assertSame( array_merge( array( '' ), CheckoutLanguage::LANGUAGES ), array_keys( CheckoutLanguage::choices() ) );
	}
}
