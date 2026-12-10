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
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\Endpoint;
use Routable\Woo\Settings\Options;
use Routable\Woo\Settings\PaymentLogos;

/**
 * Registers every handle on wp_enqueue_scripts (each bundle with its build/*.asset.php dependencies and version):
 * - {@see self::ELEMENTS}: `https://pay.<domain>/elements/v1/elements.js`
 *   ({@see \Routable\Woo\Settings\Endpoint::elements_script()}), no version arg, in the footer; inline only.
 * - {@see self::CLASSIC}: build/classic.js, depends on jquery and (inline) ELEMENTS; enqueued on the shortcode
 *   checkout and the order-pay page when the card fields show ({@see CheckoutMethods::has_card_fields()}).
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

	/** The methods' list, on both checkouts. A method's box shows while it's picked. */
	private const METHOD_STYLES = '.routable-methods{margin:0;padding:0;border:0;min-width:0}'
		. '.routable-methods__legend{position:absolute;width:1px;height:1px;margin:-1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}'
		. '.routable-method{border:1px solid rgba(128,128,128,.35);border-bottom-width:0;background:transparent}'
		. '.routable-method:first-of-type{border-start-start-radius:6px;border-start-end-radius:6px}'
		. '.routable-method:last-of-type{border-bottom-width:1px;border-end-start-radius:6px;border-end-end-radius:6px}'
		. '.routable-method{display:flex;flex-wrap:wrap;align-items:center;column-gap:10px;padding:0 14px}'
		. '.routable-methods .routable-method>input[type=radio]{flex:none;margin:0;position:static;float:none}'
		. '.routable-methods .routable-method>label{display:flex;flex:1;align-items:center;justify-content:space-between;gap:10px;min-height:52px;margin:0;padding:0;font-weight:inherit;cursor:pointer}'
		. '.routable-methods .routable-method__icon{display:block;flex:none;width:auto;height:24px;max-width:72px;max-height:24px;margin:0;padding:0;float:none;border:0;box-shadow:none;object-fit:contain}'
		. '.routable-method__box{display:none;flex:0 0 100%;min-width:0;padding:0 0 14px}'
		. '.routable-method>input:checked~.routable-method__box{display:block}'
		. '.routable-method__box p{margin:0}';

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
	 * enqueue_checkout().
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_scripts' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout' ) );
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
	 * On a checkout: its styles, and the classic checkout's script where the card fields show, the shortcode checkout
	 * (not the Checkout block, which loads its own) and the order-pay page.
	 */
	public function enqueue_checkout(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		$options = $this->services->options();
		if ( ! $options->yes( Options::ENABLED ) || ! $options->is_connected() ) {
			return;
		}
		$this->enqueue_styles();
		if ( ! is_checkout_pay_page() && has_block( 'woocommerce/checkout' ) ) {
			return;
		}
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
		$integration = CheckoutMethods::has_card_fields( $options ) ? 'inline' : 'redirect';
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
			'howToPay'    => __( 'How to pay', 'wp-routable' ),
			'invalid'     => __( 'Please check your card details.', 'wp-routable' ),
		);

		return $data;
	}

	/**
	 * From {@see \Routable\Woo\Gateway\Gateway::payment_fields()}: the description, then the methods to pick from
	 * (templates/checkout/methods.php) or the only one's description, or, with no methods shown, the card fields
	 * (templates/checkout/card-fields.php, inline).
	 */
	public function payment_fields(): void {
		$options     = $this->services->options();
		$description = self::description_html( $options );
		$methods     = CheckoutMethods::to_show( $options );
		$card_fields = CheckoutMethods::has_card_fields( $options );

		if ( count( $methods ) > 1 ) {
			wc_get_template(
				'checkout/methods.php',
				array(
					'description' => $description,
					'methods'     => $methods,
					'picked'      => CheckoutMethods::preselected( array_column( $methods, 'id' ) ),
					'field'       => CheckoutMethods::FIELD,
					'card_fields' => $card_fields ? self::card_fields( '' ) : '',
				),
				'wp-routable/',
				Plugin::instance()->path( 'templates/' )
			);
			return;
		}

		if ( $card_fields ) {
			echo self::card_fields( $description ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A template, escaped there.
			return;
		}

		echo $description; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above with wp_kses_post().
		if ( array() !== $methods ) {
			echo '<p>' . esc_html( $methods[0]['description'] ) . '</p>';
		}
	}

	/**
	 * The card fields' template.
	 *
	 * @param string $description The description above them, as HTML.
	 */
	private static function card_fields( string $description ): string {
		ob_start();
		wc_get_template(
			'checkout/card-fields.php',
			array(
				'description' => $description,
				'token_field' => PaymentProcessor::TOKEN_FIELD,
			),
			'wp-routable/',
			Plugin::instance()->path( 'templates/' )
		);

		return (string) ob_get_clean();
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
	 * The logos in the checkout label: the method's icon when it's the only one, else the logos the shop picked.
	 *
	 * @param Options $options The settings.
	 * @return list<array{id: string, label: string, url: string}>
	 */
	public static function logos( Options $options ): array {
		$only = CheckoutMethods::only( $options );
		if ( null === $only ) {
			return PaymentLogos::for_checkout( $options );
		}

		return array(
			array(
				'id'    => $only,
				'label' => CheckoutMethods::label( $options, $only ),
				'url'   => CheckoutMethods::icon( $options, $only ),
			),
		);
	}

	/**
	 * The logos as the classic checkout prints them, or '' when there are none.
	 *
	 * @param Options $options The settings.
	 */
	public static function logos_html( Options $options ): string {
		$logos = self::logos( $options );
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
	 * The checkouts' styles: the logos' layout and the methods' list, whichever show. Inline, on a handle with no file;
	 * once a request.
	 */
	public function enqueue_styles(): void {
		$options = $this->services->options();
		$styles  = ( array() === self::logos( $options ) ? '' : self::LOGO_STYLES )
			. ( count( CheckoutMethods::offered( $options ) ) > 1 ? self::METHOD_STYLES : '' );
		if ( '' === $styles || wp_style_is( self::LOGOS, 'registered' ) ) {
			return;
		}
		// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No file: only the inline style below.
		wp_register_style( self::LOGOS, false, array(), Plugin::VERSION );
		wp_enqueue_style( self::LOGOS );
		wp_add_inline_style( self::LOGOS, $styles );
	}

	/**
	 * The card fields script's URL, or '' when no card fields show (redirect, Lite, no public key or endpoint).
	 *
	 * @param Options $options The settings.
	 */
	private function elements_script( Options $options ): string {
		if ( ! CheckoutMethods::has_card_fields( $options ) ) {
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
