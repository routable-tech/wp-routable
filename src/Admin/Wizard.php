<?php
/**
 * The setup wizard.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Plugin;
use Routable\Woo\Services;
use Routable\Woo\Settings\Appearance;
use Routable\Woo\Settings\FormFields;
use Routable\Woo\Settings\Options;

/**
 * A hidden admin page (`admin.php?page=wp-routable-setup&step=`), `manage_woocommerce` only, nonce per step:
 * 1. connect: endpoint and secret key → {@see ConnectionService::connect()}; a Pro account stays on the step once
 *    more, to enter the public key;
 * 2. checkout: redirect or inline (inline disabled unless Pro), routing profile and checkout brand pickers,
 *    appearance theme and colours (inline only), items on/off;
 * 3. webhooks: {@see \Routable\Woo\Webhooks\EndpointManager::ensure()}, shows the result;
 * 4. done: enable the gateway, link to the settings.
 * Opened once after activation ({@see Plugin::WIZARD_TRANSIENT}); sets `wizard_done` at the end.
 */
final class Wizard implements Registrable {

	public const PAGE = 'wp-routable-setup';

	public const STEPS = array( 'connect', 'checkout', 'webhooks', 'done' );

	public const NONCE_ACTION = 'routable_wizard';

	/** Nonce field of every step's form. */
	public const NONCE_FIELD = '_routable_nonce';

	/** The step a form posts. */
	public const STEP_FIELD = 'routable_step';

	/** The settings the checkout step has. */
	private const CHECKOUT_KEYS = array(
		Options::INTEGRATION,
		Options::ROUTING_PROFILE,
		Options::CHECKOUT_BRAND,
		Options::APPEARANCE_THEME,
		Options::COLOR_PRIMARY,
		Options::COLOR_BACKGROUND,
		Options::COLOR_TEXT,
		Options::COLOR_TEXT_SECONDARY,
		Options::COLOR_PLACEHOLDER,
		Options::COLOR_BORDER,
		Options::COLOR_DANGER,
		Options::COLOR_PRIMARY_DARK,
		Options::COLOR_BACKGROUND_DARK,
		Options::COLOR_TEXT_DARK,
		Options::COLOR_TEXT_SECONDARY_DARK,
		Options::COLOR_PLACEHOLDER_DARK,
		Options::COLOR_BORDER_DARK,
		Options::COLOR_DANGER_DARK,
		Options::SEND_ITEMS,
	);

	/**
	 * Builds it.
	 *
	 * @param Services $services The container.
	 */
	public function __construct( private readonly Services $services ) {}

	/**
	 * Hooks: admin_menu (the page), admin_head (hidden from the menu), admin_init (activation redirect, step posts),
	 * admin_enqueue_scripts.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_head', array( $this, 'hide_page' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect_after_activation' ) );
		add_action( 'admin_init', array( $this, 'handle_post' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * On admin_menu: the page, under WooCommerce.
	 */
	public function add_page(): void {
		$title = __( 'Routable setup', 'wp-routable' );
		add_submenu_page( 'woocommerce', $title, $title, 'manage_woocommerce', self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * On admin_head: out of the menu again (the page still opens).
	 */
	public function hide_page(): void {
		remove_submenu_page( 'woocommerce', self::PAGE );
	}

	/**
	 * The wizard's URL.
	 *
	 * @param string $step One of {@see self::STEPS}, or '' for the first not done.
	 */
	public function url( string $step = '' ): string {
		$step = in_array( $step, self::STEPS, true ) ? $step : $this->first_step();

		return admin_url( 'admin.php?page=' . self::PAGE . '&step=' . $step );
	}

	/**
	 * Renders the current step.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to set up Routable.', 'wp-routable' ), '', array( 'response' => 403 ) );
		}
		$options = $this->services->options();
		$step    = $this->current_step();
		$flash   = Flash::take();
		$notices = $flash['notices'];

		$args = match ( $step ) {
			'checkout' => $this->checkout_args( $options, $notices ),
			'webhooks' => array(
				'url'      => $this->services->webhooks()->url(),
				'set_up'   => '' !== $options->get( Options::WEBHOOK_ENDPOINT_ID ),
				'skip_url' => $this->url( 'done' ),
			),
			'done'     => array(
				'account_name' => $options->get( Options::ACCOUNT_NAME ),
				'enabled_name' => CheckoutSettings::name( Options::ENABLED ),
			),
			default    => array(
				'endpoint'        => $flash['old'][ ConnectForm::ENDPOINT ] ?? $options->endpoint(),
				'public_key'      => $flash['old'][ ConnectForm::PUBLIC_KEY ] ?? $options->public_key(),
				'show_public_key' => $options->is_pro(),
				'field'           => $flash['field'],
				'connected'       => $options->is_connected(),
			),
		};

		$steps = array(
			'connect'  => __( 'Connect', 'wp-routable' ),
			'checkout' => __( 'Checkout', 'wp-routable' ),
			'webhooks' => __( 'Webhooks', 'wp-routable' ),
			'done'     => __( 'Done', 'wp-routable' ),
		);

		View::render(
			'wizard',
			array(
				'steps'        => $steps,
				'step'         => $step,
				'notices'      => $notices,
				'form_url'     => $this->url( $step ),
				'nonce_action' => self::NONCE_ACTION . '-' . $step,
				'nonce_field'  => self::NONCE_FIELD,
				'step_field'   => self::STEP_FIELD,
				'body'         => $args,
			)
		);
	}

	/**
	 * On admin_init: handles a step's POST (capability, nonce, sanitising), then redirects (PRG).
	 */
	public function handle_post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below before anything runs.
		if ( self::PAGE !== self::query( 'page' ) || ! SettingsScreen::is_post() || ! isset( $_POST[ self::STEP_FIELD ] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to set up Routable.', 'wp-routable' ), '', array( 'response' => 403 ) );
		}
		$step = sanitize_key( wp_unslash( $_POST[ self::STEP_FIELD ] ) );
		check_admin_referer( self::NONCE_ACTION . '-' . $step, self::NONCE_FIELD );

		if ( ! in_array( $step, self::STEPS, true ) ) {
			Redirect::to( $this->url() );
		}
		if ( 'connect' !== $step && ! $this->services->options()->is_connected() ) {
			Redirect::to( $this->url( 'connect' ) );
		}

		Redirect::to(
			match ( $step ) {
				'connect'  => $this->url( ConnectForm::submit( $this->services ) && ! ConnectForm::needs_public_key( $this->services ) ? 'checkout' : 'connect' ),
				'checkout' => $this->url( $this->save( self::CHECKOUT_KEYS ) ? 'webhooks' : 'checkout' ),
				'webhooks' => $this->url( SettingsScreen::set_up_webhooks( $this->services->webhooks() ) ? 'done' : 'webhooks' ),
				default    => $this->finish(),
			}
		);
	}

	/**
	 * On admin_init: once after activation, opens the wizard (not on bulk activation, network admin or AJAX).
	 */
	public function maybe_redirect_after_activation(): void {
		if ( false === get_transient( Plugin::WIZARD_TRANSIENT ) ) {
			return;
		}
		delete_transient( Plugin::WIZARD_TRANSIENT );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks that WordPress activated several plugins at once.
		$bulk = isset( $_GET['activate-multi'] );
		if ( $bulk || wp_doing_ajax() || is_network_admin() || ! current_user_can( 'manage_woocommerce' ) || $this->services->options()->yes( Options::WIZARD_DONE ) ) {
			return;
		}

		Redirect::to( $this->url( 'connect' ) );
	}

	/**
	 * On admin_enqueue_scripts: the admin bundle, on the wizard only.
	 */
	public function enqueue(): void {
		if ( self::PAGE === self::query( 'page' ) ) {
			AdminAssets::enqueue( $this->services->options() );
		}
	}

	/**
	 * The step shown: the one asked for, or the first not done; only `connect` until connected.
	 */
	private function current_step(): string {
		$asked = self::query( 'step' );
		$step  = in_array( $asked, self::STEPS, true ) ? $asked : $this->first_step();

		return 'connect' !== $step && ! $this->services->options()->is_connected() ? 'connect' : $step;
	}

	/**
	 * The first step not done: connect, then checkout until the webhook endpoint is set up, then done.
	 */
	private function first_step(): string {
		$options = $this->services->options();
		if ( ! $options->is_connected() ) {
			return 'connect';
		}

		return '' === $options->get( Options::WEBHOOK_ENDPOINT_ID ) ? 'checkout' : 'done';
	}

	/**
	 * Saves posted settings; errors are left for the next page.
	 *
	 * @param string[] $keys The settings the form had.
	 * @phpstan-param list<string> $keys
	 * @return bool Whether they saved without errors.
	 */
	private function save( array $keys ): bool {
		$posted = array();
		foreach ( $keys as $key ) {
			$name = CheckoutSettings::name( $key );
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- handle_post() checked it.
			if ( isset( $_POST[ $name ] ) ) {
				$posted[ $name ] = wp_unslash( $_POST[ $name ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised per setting in CheckoutSettings::from_post().
			}
			// phpcs:enable
		}

		$options = $this->services->options();
		$result  = CheckoutSettings::from_post( $options, $keys, $posted );
		$options->update( $result['changes'] );
		foreach ( $result['errors'] as $error ) {
			Flash::add( 'error', $error );
		}

		return array() === $result['errors'];
	}

	/**
	 * The last step: turns the gateway on (when ticked), sets a checkout label if none, marks the wizard done.
	 *
	 * @return string Where to go next: the settings' Checkout tab.
	 */
	private function finish(): string {
		$options = $this->services->options();
		$this->save( array( Options::ENABLED ) );

		$changes = array( Options::WIZARD_DONE => 'yes' );
		if ( '' === trim( $options->get( Options::TITLE ) ) ) {
			$changes[ Options::TITLE ] = FormFields::default_title();
		}
		$this->services->options()->update( $changes );
		Flash::add( 'success', __( 'Routable is set up.', 'wp-routable' ) );

		return SettingsScreen::url( FormFields::TAB_CHECKOUT );
	}

	/**
	 * What the checkout step shows.
	 *
	 * @param Options $options The settings.
	 * @param array   $notices Notices; list failures are added.
	 * @phpstan-param list<array{type: string, message: string}> $notices
	 * @return array<string, mixed>
	 */
	private function checkout_args( Options $options, array &$notices ): array {
		$fields     = FormFields::fields();
		$connection = $this->services->connection();
		$failures   = array();
		$profiles   = SettingsScreen::picker_choices( static fn (): array => $connection->routing_profiles(), $options->get( Options::ROUTING_PROFILE ), $failures );
		$brands     = SettingsScreen::picker_choices( static fn (): array => $connection->checkout_brands(), $options->get( Options::CHECKOUT_BRAND ), $failures );
		foreach ( array_unique( $failures ) as $failure ) {
			$notices[] = array(
				'type'    => 'warning',
				'message' => $failure,
			);
		}

		$pickers = array(
			Options::ROUTING_PROFILE  => $profiles,
			Options::CHECKOUT_BRAND   => $brands,
			Options::APPEARANCE_THEME => $fields[ Options::APPEARANCE_THEME ]['options'],
		);
		$selects = array();
		foreach ( $pickers as $key => $choices ) {
			$selects[ $key ] = array(
				'name'    => CheckoutSettings::name( $key ),
				'title'   => (string) $fields[ $key ]['title'],
				'choices' => $choices,
				'value'   => Options::APPEARANCE_THEME === $key ? Appearance::sanitize_theme( $options->get( $key ) ) : $options->get( $key ),
			);
		}

		$colors = array();
		foreach ( array_keys( Appearance::COLORS + Appearance::DARK_COLORS ) as $key ) {
			$colors[ $key ] = array(
				'name'  => CheckoutSettings::name( $key ),
				'title' => (string) $fields[ $key ]['title'],
				'value' => Appearance::sanitize_color( $options->get( $key ) ),
			);
		}

		return array(
			'integration' => SettingsScreen::integration_args( $options, $fields[ Options::INTEGRATION ] ),
			'selects'     => $selects,
			'colors'      => $colors,
			'send_items'  => array(
				'name'    => CheckoutSettings::name( Options::SEND_ITEMS ),
				'title'   => (string) $fields[ Options::SEND_ITEMS ]['title'],
				'label'   => (string) $fields[ Options::SEND_ITEMS ]['label'],
				'checked' => $options->yes( Options::SEND_ITEMS ),
			),
		);
	}

	/**
	 * A query arg, sanitised.
	 *
	 * @param string $name The arg.
	 */
	private static function query( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only, to pick what to show.
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
	}
}
