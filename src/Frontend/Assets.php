<?php
/**
 * Scripts, styles and the data passed to them.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Frontend;

use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Payments\PaymentProcessor;
use Routable\Woo\Plugin;
use Routable\Woo\Services;
use Routable\Woo\Settings\Appearance;
use Routable\Woo\Settings\CheckoutLanguage;
use Routable\Woo\Settings\Endpoint;
use Routable\Woo\Settings\Options;
use Routable\Woo\Settings\PaymentLogos;

/**
 * Registers every handle on wp_enqueue_scripts (each bundle with its build/*.asset.php dependencies and version):
 * - {@see self::ELEMENTS}: `https://pay.<domain>/elements/v1/elements.js`
 *   ({@see \Routable\Woo\Settings\Endpoint::elements_script()}), no version arg, in the footer; inline only.
 * - {@see self::CLASSIC}: build/classic.js, depends on jquery and (inline) ELEMENTS; enqueued on the shortcode
 *   checkout and the order-pay page when the card fields show.
 * - {@see self::BLOCKS}: build/blocks.js, registered here, enqueued by the Checkout block through
 *   {@see \Routable\Woo\Blocks\PaymentMethod}.
 * - {@see self::CONFIRM}: build/confirm.js + build/confirm.css, enqueued by {@see ReturnPage}.
 * Passes {@see self::checkout_data()} as `window.routableCheckout` (classic) and through the block's
 * payment method data (blocks). Script translations through wp_set_script_translations.
 */
final class Assets implements Registrable {

	public const ELEMENTS = 'routable-elements';
	public const CLASSIC  = 'wp-routable-classic';
	public const BLOCKS   = 'wp-routable-blocks';
	public const CONFIRM  = 'wp-routable-confirm';
	public const ADMIN    = 'wp-routable-admin';
	public const LOGOS    = 'wp-routable-logos';

	/**
	 * The classic checkout's logo layout. WooCommerce prints the icon after the label's text, so the label becomes a
	 * row and `--before` moves the icon to its start.
	 */
	private const LOGO_STYLES = '.payment_method_routable > label{display:inline-flex;flex-wrap:wrap;align-items:center;gap:.5em}'
		. '.routable-logos{display:inline-flex;flex-wrap:wrap;align-items:center;gap:4px}'
		. '.routable-logos--before{order:-1}';

	/** Beats the themes' and WooCommerce's rules for images in a payment method's label. */
	private const LOGO_IMAGE_STYLE = 'display:block;width:38px;height:24px;max-height:none;margin:0;padding:0;float:none;border:0;box-shadow:none';

	/**
	 * The front end bundles: handle => build entry.
	 */
	private const BUNDLES = array(
		self::CLASSIC => 'classic',
		self::BLOCKS  => 'blocks',
		self::CONFIRM => 'confirm',
	);

	/**
	 * Builds it.
	 *
	 * @param Services $services The container.
	 */
	public function __construct( private readonly Services $services ) {}

	/**
	 * Hooks: wp_enqueue_scripts → register_scripts() (early, so others can enqueue the handles), then
	 * enqueue_classic().
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_scripts' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_classic' ) );
	}

	/**
	 * Registers every handle (once a request: a handle registered already is left as it is).
	 */
	public function register_scripts(): void {
		$plugin   = Plugin::instance();
		$elements = $this->elements_script( $this->services->options() );

		if ( '' !== $elements && ! wp_script_is( self::ELEMENTS, 'registered' ) ) {
			// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The URL is versioned (/elements/v1/) and served by Routable; a query string would only defeat its cache.
			wp_register_script( self::ELEMENTS, $elements, array(), null, array( 'in_footer' => true ) );
		}

		foreach ( self::BUNDLES as $handle => $entry ) {
			if ( wp_script_is( $handle, 'registered' ) ) {
				continue;
			}
			$asset = $this->asset( $plugin, $entry );
			$deps  = $asset['dependencies'];
			if ( self::CLASSIC === $handle ) {
				$deps[] = 'jquery';
			}
			if ( self::CONFIRM !== $handle && '' !== $elements ) {
				$deps[] = self::ELEMENTS;
			}
			wp_register_script(
				$handle,
				$plugin->url( 'build/' . $entry . '.js' ),
				array_values( array_unique( $deps ) ),
				$asset['version'],
				array( 'in_footer' => true )
			);
			wp_set_script_translations( $handle, 'wp-routable', $plugin->path( 'languages' ) );
		}

		if ( ! wp_style_is( self::CONFIRM, 'registered' ) ) {
			wp_register_style( self::CONFIRM, $plugin->url( 'build/confirm.css' ), array(), $this->asset( $plugin, 'confirm' )['version'] );
			wp_style_add_data( self::CONFIRM, 'rtl', 'replace' );
		}
	}

	/**
	 * Enqueues the classic checkout script where the card fields show: the shortcode checkout (not the Checkout
	 * block, which loads its own) and the order-pay page.
	 */
	public function enqueue_classic(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		if ( ! is_checkout_pay_page() && has_block( 'woocommerce/checkout' ) ) {
			return;
		}
		$options = $this->services->options();
		if ( ! $options->yes( Options::ENABLED ) || ! $options->is_connected() ) {
			return;
		}
		$this->enqueue_logo_styles( $options );
		if ( '' === $this->elements_script( $options ) ) {
			return;
		}

		$this->register_scripts();
		wp_enqueue_script( self::CLASSIC );
		wp_add_inline_script( self::CLASSIC, 'window.routableCheckout = ' . wp_json_encode( $this->checkout_data() ) . ';', 'before' );
	}

	/**
	 * The data both checkouts need:
	 * `{ integration: "redirect"|"inline", publicKey?, appearance?, locale?, tokenField, i18n }`; publicKey, appearance
	 * and locale only for inline. Never the secret key or the webhook secret.
	 *
	 * @return array<string, mixed>
	 */
	public function checkout_data(): array {
		$options     = $this->services->options();
		$integration = $options->integration();
		$data        = array( 'integration' => $integration );

		if ( 'inline' === $integration ) {
			$data['publicKey']  = $options->public_key();
			$data['appearance'] = ( new Appearance( $options ) )->to_array();
			$data['locale']     = CheckoutLanguage::for_customer( $options );
		}

		$data['tokenField'] = PaymentProcessor::TOKEN_FIELD;
		$data['i18n']       = array(
			'unavailable' => __( 'Card payments are unavailable right now. Please choose another payment method.', 'wp-routable' ),
			'failed'      => __( 'Your card could not be checked. Please try again.', 'wp-routable' ),
			'invalid'     => __( 'Please check your card details.', 'wp-routable' ),
		);

		return $data;
	}

	/**
	 * From {@see \Routable\Woo\Gateway\Gateway::payment_fields()}: the description, and for inline the card fields'
	 * container (templates/checkout/card-fields.php) with the hidden token input.
	 */
	public function payment_fields(): void {
		$options     = $this->services->options();
		$description = self::description_html( $options );

		if ( 'inline' !== $options->integration() ) {
			echo $description; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above with wp_kses_post().
			return;
		}

		wc_get_template(
			'checkout/card-fields.php',
			array(
				'description' => $description,
				'token_field' => PaymentProcessor::TOKEN_FIELD,
			),
			'wp-routable/',
			Plugin::instance()->path( 'templates/' )
		);
	}

	/**
	 * The description as both checkouts show it: through WooCommerce's `woocommerce_gateway_description` filter,
	 * `wp_kses_post`, `wptexturize` and `wpautop`; '' when there's none.
	 *
	 * @param Options $options The settings.
	 */
	public static function description_html( Options $options ): string {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as WC_Payment_Gateway::get_description().
		$description = (string) apply_filters( 'woocommerce_gateway_description', $options->get( Options::DESCRIPTION ), Plugin::GATEWAY_ID );

		return '' === trim( $description ) ? '' : wpautop( wptexturize( wp_kses_post( $description ) ) );
	}

	/**
	 * The chosen payment logos as the classic checkout prints them, or '' when there are none.
	 *
	 * @param Options $options The settings.
	 */
	public static function logos_html( Options $options ): string {
		$logos = PaymentLogos::for_checkout( $options );
		if ( array() === $logos ) {
			return '';
		}

		$html = '<span class="routable-logos routable-logos--' . esc_attr( PaymentLogos::position( $options->get( Options::LOGO_POSITION ) ) ) . '">';
		foreach ( $logos as $logo ) {
			$html .= '<img src="' . esc_url( $logo['url'] ) . '" alt="' . esc_attr( $logo['label'] ) . '" width="38" height="24" style="' . self::LOGO_IMAGE_STYLE . '" />';
		}

		return $html . '</span>';
	}

	/**
	 * The classic checkout's logo layout, when there are logos: an inline style on a handle with no file.
	 *
	 * @param Options $options The settings.
	 */
	private function enqueue_logo_styles( Options $options ): void {
		if ( array() === PaymentLogos::for_checkout( $options ) ) {
			return;
		}
		// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No file: only the inline style below.
		wp_register_style( self::LOGOS, false, array(), Plugin::VERSION );
		wp_enqueue_style( self::LOGOS );
		wp_add_inline_style( self::LOGOS, self::LOGO_STYLES );
	}

	/**
	 * The card fields script's URL, or '' when no card fields show (redirect, Lite, no public key or endpoint).
	 *
	 * @param Options $options The settings.
	 */
	private function elements_script( Options $options ): string {
		if ( 'inline' !== $options->integration() || '' === $options->public_key() ) {
			return '';
		}
		try {
			return Endpoint::elements_script( $options->endpoint() );
		} catch ( \InvalidArgumentException ) {
			return '';
		}
	}

	/**
	 * A bundle's build/<entry>.asset.php, or no dependencies and the plugin's version when it's missing. Only script
	 * handles become dependencies: names, once each.
	 *
	 * @param Plugin $plugin The plugin.
	 * @param string $entry  The build entry.
	 * @return array{dependencies: list<non-empty-string>, version: string}
	 */
	private function asset( Plugin $plugin, string $entry ): array {
		$file  = $plugin->path( 'build/' . $entry . '.asset.php' );
		$asset = is_readable( $file ) ? require $file : null;

		if ( ! is_array( $asset ) ) {
			return array(
				'dependencies' => array(),
				'version'      => Plugin::VERSION,
			);
		}

		$deps = isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array();

		return array(
			'dependencies' => array_values( array_unique( array_filter( $deps, static fn ( mixed $dep ): bool => is_string( $dep ) && '' !== $dep ) ) ),
			'version'      => isset( $asset['version'] ) && is_string( $asset['version'] ) ? $asset['version'] : Plugin::VERSION,
		);
	}
}
