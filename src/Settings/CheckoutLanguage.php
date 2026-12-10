<?php
/**
 * The language the customer pays in: the payment page's and the card fields'.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Settings;

/**
 * The Checkout language setting: a fixed language, or the site's (the language of the page the customer is on, so a
 * multi-language site's shoppers each get theirs). A language Routable doesn't have is English. Chinese is Simplified,
 * so Traditional's site locales are English too.
 */
final class CheckoutLanguage {

	/** The languages the payment page and card fields come in. */
	public const LANGUAGES = array( 'en', 'es', 'zh', 'pt', 'fr', 'he' );

	/** A WordPress locale's language tag that's Traditional Chinese, not ours. */
	private const TRADITIONAL = array( 'zh_tw', 'zh_hk', 'zh_mo' );

	/**
	 * Language tag => translated name, for the setting's list.
	 *
	 * @return array<string, string>
	 */
	public static function choices(): array {
		return array(
			''   => __( "Use the site's language", 'wp-routable' ),
			'en' => __( 'English', 'wp-routable' ),
			'es' => __( 'Spanish', 'wp-routable' ),
			'zh' => __( 'Chinese (Simplified)', 'wp-routable' ),
			'pt' => __( 'Portuguese', 'wp-routable' ),
			'fr' => __( 'French', 'wp-routable' ),
			'he' => __( 'Hebrew', 'wp-routable' ),
		);
	}

	/**
	 * The language to send for this customer.
	 *
	 * @param Options $options The plugin's settings.
	 */
	public static function for_customer( Options $options ): string {
		$chosen = $options->get( Options::CHECKOUT_LANGUAGE );

		return in_array( $chosen, self::LANGUAGES, true ) ? $chosen : self::of_locale( determine_locale() );
	}

	/**
	 * A WordPress locale's language: `pt_BR` is `pt`, `de_DE` is `en`.
	 *
	 * @param string $locale The locale.
	 */
	public static function of_locale( string $locale ): string {
		$locale = strtolower( str_replace( '-', '_', $locale ) );
		if ( in_array( substr( $locale, 0, 5 ), self::TRADITIONAL, true ) ) {
			return 'en';
		}
		$language = explode( '_', $locale )[0];
		$language = 'iw' === $language ? 'he' : $language; // Hebrew's old code.

		return in_array( $language, self::LANGUAGES, true ) ? $language : 'en';
	}
}
