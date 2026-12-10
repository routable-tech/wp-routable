<?php
/**
 * Reads and checks the posted Checkout and Advanced settings.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

use Routable\Woo\Settings\Appearance;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\FormFields;
use Routable\Woo\Settings\MethodList;
use Routable\Woo\Settings\Options;
use Routable\Woo\Settings\PaymentLogos;

/**
 * Shared by the settings screen and the wizard: both post the gateway's own field names
 * (`woocommerce_routable_{key}`). Card fields (inline) are kept only for a Pro account with a public key.
 */
final class CheckoutSettings {

	/** The settings API's field name prefix: `woocommerce_` + the gateway ID + `_`. */
	public const FIELD_PREFIX = 'woocommerce_routable_';

	/** A routing profile ID. */
	private const ROUTING_PROFILE_PATTERN = '/^rp_[A-Za-z0-9_]{3,64}$/D';

	/** A checkout brand ID. */
	private const CHECKOUT_BRAND_PATTERN = '/^cb_[A-Za-z0-9]{24}$/D';

	/**
	 * A setting's input name (and ID).
	 *
	 * @param string $key An {@see Options} key.
	 */
	public static function name( string $key ): string {
		return self::FIELD_PREFIX . $key;
	}

	/**
	 * Reads the posted values of some settings.
	 *
	 * @param Options              $options The settings as saved.
	 * @param string[]             $keys    The settings the form had.
	 * @param array<string, mixed> $post    The posted data, unslashed.
	 * @phpstan-param list<string> $keys
	 * @return array{changes: array<string, string>, errors: list<string>}
	 */
	public static function from_post( Options $options, array $keys, array $post ): array {
		$fields  = FormFields::fields();
		$changes = array();
		$errors  = array();

		foreach ( $keys as $key ) {
			$field = $fields[ $key ] ?? null;
			if ( null === $field ) {
				continue;
			}
			$raw   = $post[ self::name( $key ) ] ?? null;
			$value = is_scalar( $raw ) ? (string) $raw : '';

			if ( 'checkbox' === $field['type'] ) {
				$changes[ $key ] = null !== $raw && '' !== $value && '0' !== $value ? 'yes' : 'no';
				continue;
			}

			if ( Options::PAYMENT_LOGOS === $key ) {
				$changes[ $key ] = PaymentLogos::from_post( $raw );
				continue;
			}

			if ( Options::METHOD_LIST === $key ) {
				$changes[ $key ] = MethodList::from_post( $raw );
				continue;
			}

			switch ( $key ) {
				case Options::TITLE:
					$title           = sanitize_text_field( $value );
					$changes[ $key ] = '' === $title ? FormFields::default_title() : $title;
					break;

				case Options::DESCRIPTION:
					$changes[ $key ] = sanitize_textarea_field( $value );
					break;

				case Options::LOGO_POSITION:
					$changes[ $key ] = PaymentLogos::position( sanitize_key( $value ) );
					break;

				case Options::INTEGRATION:
					$changes[ $key ] = self::integration( $options, sanitize_key( $value ), $errors );
					break;

				case Options::ROUTING_PROFILE:
					$changes[ $key ] = self::id( sanitize_text_field( $value ), self::ROUTING_PROFILE_PATTERN );
					break;

				case Options::CHECKOUT_BRAND:
					$changes[ $key ] = self::id( sanitize_text_field( $value ), self::CHECKOUT_BRAND_PATTERN );
					break;

				case Options::CHECKOUT_METHODS:
				case Options::CHECKOUT_LANGUAGE:
					$choices         = is_array( $field['options'] ?? null ) ? $field['options'] : array();
					$changes[ $key ] = array_key_exists( $value, $choices ) ? $value : (string) $field['default'];
					break;

				case Options::APPEARANCE_THEME:
					$changes[ $key ] = Appearance::sanitize_theme( sanitize_key( $value ) );
					break;

				default:
					if ( isset( Appearance::COLORS[ $key ] ) || isset( Appearance::DARK_COLORS[ $key ] ) ) {
						$changes[ $key ] = self::color( $options, $key, sanitize_text_field( $value ), (string) $field['title'], $errors );
					}
			}
		}

		if ( CheckoutMethods::CHOOSE === ( $changes[ Options::CHECKOUT_METHODS ] ?? '' ) && '[]' === ( $changes[ Options::METHOD_LIST ] ?? '' ) ) {
			$errors[] = __( 'Pick at least one payment method to show. Until then, shoppers choose on the payment page.', 'wp-routable' );
		}

		return array(
			'changes' => $changes,
			'errors'  => $errors,
		);
	}

	/**
	 * The integration to save: inline only for a Pro account with a public key.
	 *
	 * @param Options  $options The settings.
	 * @param string   $value   What was posted.
	 * @param string[] $errors  Errors so far.
	 * @phpstan-param list<string> $errors
	 */
	private static function integration( Options $options, string $value, array &$errors ): string {
		if ( 'inline' !== $value ) {
			return 'redirect';
		}
		if ( ! $options->is_pro() ) {
			$errors[] = __( 'Inline needs a Pro account.', 'wp-routable' );

			return 'redirect';
		}
		if ( '' === $options->public_key() ) {
			$errors[] = __( 'Inline needs the public key. Add it on the Connection tab.', 'wp-routable' );

			return 'redirect';
		}

		return 'inline';
	}

	/**
	 * An ID, or '' for the account default.
	 *
	 * @param string $value   What was posted.
	 * @param string $pattern The ID's pattern.
	 */
	private static function id( string $value, string $pattern ): string {
		return 1 === preg_match( $pattern, $value ) ? $value : '';
	}

	/**
	 * A colour; a wrong one keeps the saved colour.
	 *
	 * @param Options  $options The settings.
	 * @param string   $key     The setting.
	 * @param string   $value   What was posted.
	 * @param string   $title   The field's label.
	 * @param string[] $errors  Errors so far.
	 * @phpstan-param list<string> $errors
	 */
	private static function color( Options $options, string $key, string $value, string $title, array &$errors ): string {
		if ( '' === $value ) {
			return '';
		}
		$color = Appearance::sanitize_color( $value );
		if ( '' === $color ) {
			/* translators: %s: a colour setting's label, e.g. "Accent colour". */
			$errors[] = sprintf( __( '%s: enter a colour like #1a2b3c.', 'wp-routable' ), $title );

			return $options->get( $key );
		}

		return $color;
	}
}
