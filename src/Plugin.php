<?php
/**
 * The plugin's entry point.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo;

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Automattic\WooCommerce\Utilities\FeaturesUtil;
use Routable\Woo\Api\AccountCheck;
use Routable\Woo\Blocks\PaymentMethod;
use Routable\Woo\Gateway\Gateway;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\Options;

/**
 * Boots the plugin: early hooks from the main file, the rest once WooCommerce has loaded.
 */
final class Plugin {

	public const VERSION = '0.1.7';

	/** The plugin's slug and text domain. */
	public const SLUG = 'wp-routable';

	/** The gateway's ID in WooCommerce (and the blocks payment method's name). */
	public const GATEWAY_ID = 'routable';

	/**
	 * Whether a gateway ID is one of this plugin's: the Routable gateway, or one a method had before 0.1.5
	 * ({@see \Routable\Woo\Settings\CheckoutMethods::of_gateway()}). An order paid with any of them is a Routable order.
	 *
	 * @param string $id A gateway ID, as an order's payment method.
	 */
	public static function is_gateway( string $id ): bool {
		return self::GATEWAY_ID === $id || null !== CheckoutMethods::of_gateway( $id );
	}

	/** Set on activation for 60 s: the next admin page load opens the setup wizard. */
	public const WIZARD_TRANSIENT = 'routable_wizard_redirect';

	/**
	 * The booted instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * The service container, made on first use.
	 *
	 * @var Services|null
	 */
	private ?Services $services = null;

	/**
	 * Whether init() has hooked the components already.
	 *
	 * @var bool
	 */
	private bool $initialised = false;

	/**
	 * Use {@see self::boot()}.
	 *
	 * @param string $file The main plugin file.
	 */
	private function __construct( private readonly string $file ) {}

	/**
	 * Called once from wp-routable.php: adds the hooks that must exist before WooCommerce loads.
	 *
	 * @param string $file The main plugin file (`__FILE__` there).
	 */
	public static function boot( string $file ): self {
		$plugin         = new self( $file );
		self::$instance = $plugin;

		add_action( 'before_woocommerce_init', array( $plugin, 'declare_compatibility' ) );
		add_action( 'plugins_loaded', array( $plugin, 'init' ) );
		register_activation_hook( $file, array( self::class, 'activate' ) );
		register_deactivation_hook( $file, array( self::class, 'deactivate' ) );

		return $plugin;
	}

	/**
	 * The booted plugin.
	 *
	 * @throws \LogicException Before boot().
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			throw new \LogicException( 'The Routable plugin has not booted.' );
		}

		return self::$instance;
	}

	/**
	 * The main plugin file.
	 */
	public function file(): string {
		return $this->file;
	}

	/**
	 * `wp-routable/wp-routable.php`.
	 */
	public function basename(): string {
		return plugin_basename( $this->file );
	}

	/**
	 * An absolute path inside the plugin.
	 *
	 * @param string $relative E.g. `templates/confirm.php`.
	 */
	public function path( string $relative = '' ): string {
		return plugin_dir_path( $this->file ) . ltrim( $relative, '/' );
	}

	/**
	 * A URL inside the plugin, never empty: WordPress's folder URL always ends in a slash, and without one it's the
	 * site root's.
	 *
	 * @param string $relative E.g. `build/blocks.js`.
	 * @return non-empty-string
	 */
	public function url( string $relative = '' ): string {
		$folder = plugin_dir_url( $this->file );

		return ( '' === $folder ? '/' : $folder ) . ltrim( $relative, '/' );
	}

	/**
	 * The service container.
	 */
	public function services(): Services {
		$this->services ??= new Services();

		return $this->services;
	}

	/**
	 * On `before_woocommerce_init`: HPOS and the Cart and Checkout blocks are supported.
	 */
	public function declare_compatibility(): void {
		if ( ! class_exists( FeaturesUtil::class ) ) {
			return;
		}
		FeaturesUtil::declare_compatibility( 'custom_order_tables', $this->file, true );
		FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', $this->file, true );
	}

	/**
	 * On `plugins_loaded`: hooks the gateway, the blocks payment method and every component, or only a notice when
	 * WooCommerce isn't active.
	 */
	public function init(): void {
		if ( $this->initialised ) {
			return;
		}
		$this->initialised = true;

		if ( did_action( 'woocommerce_loaded' ) < 1 ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );

			return;
		}

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_filter( 'woocommerce_payment_gateways', array( $this, 'add_gateway' ) );
		add_filter( 'woocommerce_order_get_payment_method', array( $this, 'order_gateway' ) );
		add_filter( 'woocommerce_rest_prepare_shop_order_object', array( $this, 'hide_checkout_url' ) );
		add_action( 'woocommerce_blocks_payment_method_type_registration', array( $this, 'register_blocks' ) );
		add_filter( 'plugin_action_links_' . $this->basename(), array( $this, 'action_links' ) );

		foreach ( $this->services()->components() as $component ) {
			$component->register();
		}
	}

	/**
	 * On `init`.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( self::SLUG, false, dirname( $this->basename() ) . '/languages' );
	}

	/**
	 * On `woocommerce_payment_gateways`.
	 *
	 * @param array<mixed> $gateways Gateway class names or instances.
	 * @return array<mixed>
	 */
	public function add_gateway( array $gateways ): array {
		$gateways[] = Gateway::class;

		return $gateways;
	}

	/**
	 * On `woocommerce_order_get_payment_method`: an order paid through a method's own gateway, before 0.1.5, is
	 * refunded and followed through Routable's.
	 *
	 * @param mixed $gateway_id The order's gateway.
	 */
	public function order_gateway( mixed $gateway_id ): mixed {
		return is_string( $gateway_id ) && null !== CheckoutMethods::of_gateway( $gateway_id ) ? self::GATEWAY_ID : $gateway_id;
	}

	/**
	 * On `woocommerce_rest_prepare_shop_order_object`, which order webhooks are made with too: the link to an order's
	 * payment page stays out, as whoever has it can pay with it.
	 *
	 * @param mixed $response The answer.
	 */
	public function hide_checkout_url( mixed $response ): mixed {
		$data = $response instanceof \WP_REST_Response ? $response->get_data() : null;
		if ( ! is_array( $data ) || ! is_array( $data['meta_data'] ?? null ) ) {
			return $response;
		}
		$data['meta_data'] = array_values(
			array_filter(
				$data['meta_data'],
				static fn ( mixed $meta ): bool => OrderMeta::CHECKOUT_URL !== ( $meta instanceof \WC_Meta_Data ? $meta->get_data()['key'] : ( is_array( $meta ) ? $meta['key'] ?? null : null ) )
			)
		);
		$response->set_data( $data );

		return $response;
	}

	/**
	 * On `woocommerce_blocks_payment_method_type_registration`.
	 *
	 * @param PaymentMethodRegistry $registry The Checkout block's payment methods.
	 */
	public function register_blocks( PaymentMethodRegistry $registry ): void {
		$services = $this->services();
		$registry->register( new PaymentMethod( $services->options(), $services->assets() ) );
	}

	/**
	 * On `plugin_action_links_{basename}`: a Settings link first.
	 *
	 * @param array<string, string> $links The plugin row's links.
	 * @return array<string, string>
	 */
	public function action_links( array $links ): array {
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . self::GATEWAY_ID );

		return array( 'settings' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'wp-routable' ) . '</a>' ) + $links;
	}

	/**
	 * On `admin_notices` when WooCommerce isn't active.
	 */
	public function missing_woocommerce_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Routable needs WooCommerce to be installed and active.', 'wp-routable' ) . '</p></div>';
	}

	/**
	 * On activation: this site's install ID, and the wizard opens next.
	 */
	public static function activate(): void {
		Options::load()->ensure_install_id();
		set_transient( self::WIZARD_TRANSIENT, 1, 60 );
	}

	/**
	 * On deactivation: the daily check stops; settings, the webhook endpoint and order data are kept (uninstall.php
	 * removes settings and customer IDs, unless the merchant chose to keep them).
	 */
	public static function deactivate(): void {
		delete_transient( self::WIZARD_TRANSIENT );
		wp_clear_scheduled_hook( AccountCheck::HOOK );
	}
}
