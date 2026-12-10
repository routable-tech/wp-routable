<?php
/**
 * The Checkout block's payment method.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Blocks;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Routable\Woo\Frontend\Assets;
use Routable\Woo\Gateway\Gateway;
use Routable\Woo\Plugin;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\Options;
use Routable\Woo\Settings\PaymentLogos;

/**
 * Name `routable` (the gateway's ID). Its script is {@see Assets::BLOCKS}; its data,
 * `getSetting( 'routable_data' )` in JS, is {@see Assets::checkout_data()} plus `title` (else
 * {@see FormFields::default_title()}), `description`, `descriptionHtml` (as the classic checkout shows it,
 * {@see Assets::description_html()}), `logos` and `logoPosition` ({@see PaymentLogos}), `supports` (the gateway's features) and `notices` ({@see self::take_notices()}). The token goes back in `paymentMethodData.routable_card_token`, which
 * WooCommerce hands to the gateway's process_payment() as POST data.
 */
final class PaymentMethod extends AbstractPaymentMethodType {

	/**
	 * The gateway's features ({@see \Routable\Woo\Gateway\Gateway::$supports}).
	 */
	private const FEATURES = array( 'products', 'refunds' );

	/**
	 * The payment method's name.
	 *
	 * @var string
	 */
	protected $name = Plugin::GATEWAY_ID;

	/**
	 * Builds it.
	 *
	 * @param Options $options The settings.
	 * @param Assets  $assets  Scripts and their data.
	 */
	public function __construct(
		private readonly Options $options,
		private readonly Assets $assets,
	) {}

	/**
	 * Loads the settings (WooCommerce calls it once), without the secrets.
	 */
	public function initialize(): void {
		$this->settings = array_diff_key( $this->options->all(), array_flip( Options::SECRETS ) );
	}

	/**
	 * Whether the gateway is enabled and usable (as {@see \Routable\Woo\Gateway\Gateway::is_available()}).
	 */
	public function is_active(): bool {
		return CheckoutMethods::at_checkout( $this->options );
	}

	/**
	 * The block's script handles, registered here: WooCommerce asks before or after wp_enqueue_scripts.
	 *
	 * @return list<string>
	 */
	public function get_payment_method_script_handles(): array {
		$this->assets->register_scripts();
		$this->assets->enqueue_styles();

		return array( Assets::BLOCKS );
	}

	/**
	 * The gateway's features.
	 *
	 * @return list<string>
	 */
	public function get_supported_features(): array {
		return self::FEATURES;
	}

	/**
	 * The data the block's script reads.
	 *
	 * @return array<string, mixed>
	 */
	public function get_payment_method_data(): array {
		$only    = CheckoutMethods::only( $this->options );
		$methods = CheckoutMethods::to_show( $this->options );

		return array_merge(
			$this->assets->checkout_data(),
			array(
				'title'           => Gateway::checkout_title( $this->options ),
				'description'     => $this->options->get( Options::DESCRIPTION ),
				'descriptionHtml' => Assets::description_html( $this->options ),
				'logos'           => Assets::logos( $this->options ),
				'logoPosition'    => PaymentLogos::position( $this->options->get( Options::LOGO_POSITION ) ),
				'methods'         => count( $methods ) > 1 || null !== $only ? $methods : array(),
				'methodField'     => CheckoutMethods::FIELD,
				'preselected'     => CheckoutMethods::preselected( array_column( $methods, 'id' ) ),
				'supports'        => $this->get_supported_features(),
				'notices'         => self::take_notices(),
			)
		);
	}

	/**
	 * The errors waiting in the WooCommerce session (from {@see \Routable\Woo\Frontend\ReturnPage}), taken out of it
	 * for the block's script to show. The Checkout block never prints them, and WooCommerce stops the next Place order
	 * with any it finds, before the gateway runs: a new card would get the old card's decline and never be tried. The
	 * order pay page prints them itself, and the cart isn't where they're meant to be seen.
	 *
	 * @return list<string> As saved: entities encoded.
	 */
	private static function take_notices(): array {
		if ( ! is_checkout() || is_wc_endpoint_url() ) {
			return array();
		}
		$notices = wc_get_notices();
		if ( empty( $notices['error'] ) ) {
			return array();
		}
		$errors = array_values( array_map( static fn ( array $notice ): string => (string) $notice['notice'], $notices['error'] ) );
		unset( $notices['error'] );
		wc_set_notices( $notices );

		return $errors;
	}
}
