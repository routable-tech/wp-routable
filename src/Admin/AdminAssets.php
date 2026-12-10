<?php
/**
 * The admin bundle on the settings screen and the wizard.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

use Routable\Woo\Frontend\Assets;
use Routable\Woo\Plugin;
use Routable\Woo\Settings\FormFields;
use Routable\Woo\Settings\Options;

/**
 * Enqueues build/admin.js (with its asset file's dependencies and wp-color-picker), build/admin.css and passes
 * `window.routableAdmin` = `{ isPro, hasPublicKey, inlineOnly, redirectOnly, themeField, methodsField, lightOnly, darkOnly, i18n }`:
 * the IDs of the inputs whose rows show only for one integration or one theme. Never a key or a secret.
 */
final class AdminAssets {

	/**
	 * Enqueues the bundle and its data.
	 *
	 * @param Options  $options The settings.
	 * @param string[] $scripts More scripts it needs on this page.
	 * @phpstan-param list<non-empty-string> $scripts
	 */
	public static function enqueue( Options $options, array $scripts = array() ): void {
		$plugin = Plugin::instance();
		$asset  = array(
			'dependencies' => array(),
			'version'      => Plugin::VERSION,
		);
		$file   = $plugin->path( 'build/admin.asset.php' );
		if ( is_readable( $file ) ) {
			$loaded = require $file;
			if ( is_array( $loaded ) ) {
				$asset = $loaded + $asset;
			}
		}
		$dependencies = is_array( $asset['dependencies'] ) ? array_values( $asset['dependencies'] ) : array();

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( Assets::ADMIN, $plugin->url( 'build/admin.css' ), array(), is_string( $asset['version'] ) ? $asset['version'] : Plugin::VERSION );
		wp_enqueue_script(
			Assets::ADMIN,
			$plugin->url( 'build/admin.js' ),
			array_values( array_unique( array_merge( $dependencies, array( 'jquery', 'wp-color-picker' ), $scripts ) ) ),
			is_string( $asset['version'] ) ? $asset['version'] : Plugin::VERSION,
			true
		);
		wp_add_inline_script( Assets::ADMIN, 'window.routableAdmin = ' . wp_json_encode( self::data( $options ) ) . ';', 'before' );
		wp_set_script_translations( Assets::ADMIN, Plugin::SLUG, $plugin->path( 'languages' ) );
	}

	/**
	 * What the bundle gets.
	 *
	 * @param Options $options The settings.
	 * @return array{isPro: bool, hasPublicKey: bool, inlineOnly: list<string>, redirectOnly: list<string>, themeField: string, methodsField: string, lightOnly: list<string>, darkOnly: list<string>, i18n: array<string, string>}
	 */
	public static function data( Options $options ): array {
		$only   = array(
			'inline'   => array(),
			'redirect' => array(),
		);
		$scheme = array(
			'light' => array(),
			'dark'  => array(),
		);
		foreach ( FormFields::fields() as $key => $field ) {
			$for = $field['routable_for'] ?? '';
			if ( is_string( $for ) && isset( $only[ $for ] ) ) {
				$only[ $for ][] = CheckoutSettings::FIELD_PREFIX . $key;
			}
			$set = $field['routable_scheme'] ?? '';
			if ( is_string( $set ) && isset( $scheme[ $set ] ) ) {
				$scheme[ $set ][] = CheckoutSettings::FIELD_PREFIX . $key;
			}
		}

		return array(
			'isPro'        => $options->is_pro(),
			'hasPublicKey' => '' !== $options->public_key(),
			'inlineOnly'   => $only['inline'],
			'redirectOnly' => $only['redirect'],
			'themeField'   => CheckoutSettings::FIELD_PREFIX . Options::APPEARANCE_THEME,
			'methodsField' => CheckoutSettings::FIELD_PREFIX . Options::CHECKOUT_METHODS,
			'lightOnly'    => $scheme['light'],
			'darkOnly'     => $scheme['dark'],
			'i18n'         => array(
				'chooseIcon'           => __( 'Choose an icon', 'wp-routable' ),
				'useIcon'              => __( 'Use this icon', 'wp-routable' ),
				'confirmDisconnect'    => __( 'Disconnect this Routable account?', 'wp-routable' ),
				'confirmRecreate'      => __( 'Make a new webhook endpoint?', 'wp-routable' ),
				'confirmDeleteWebhook' => __( 'Delete this webhook? Orders may stop updating from Routable until you create a new one.', 'wp-routable' ),
			),
		);
	}
}
