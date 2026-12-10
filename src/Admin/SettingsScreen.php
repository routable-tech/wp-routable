<?php
/**
 * The gateway's settings screen with its four tabs.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

use Routable\Woo\Vendor\Routable\Exception\RoutableException;
use Routable\Woo\Vendor\Routable\Resource\WebhookEndpoint;
use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Gateway\Gateway;
use Routable\Woo\Plugin;
use Routable\Woo\Services;
use Routable\Woo\Settings\FormFields;
use Routable\Woo\Settings\Options;
use Routable\Woo\Webhooks\EndpointManager;

/**
 * WooCommerce → Settings → Payments → Routable, with tabs Connection / Checkout / Webhooks / Advanced
 * (`&routable_tab=`). Checkout and Advanced are saved by WooCommerce's own Save button ({@see self::save()}), each
 * tab its own fields only. Connection and Webhooks have this screen's own buttons (connect, refresh, disconnect, set
 * up and recreate the webhook endpoint), posted with {@see self::NONCE_ACTION} and handled on admin_init
 * ({@see self::handle_action()}), then redirected. Every save needs `manage_woocommerce` and a nonce.
 */
final class SettingsScreen implements Registrable {

	/** Query arg for the current tab. */
	public const TAB_ARG = 'routable_tab';

	/** Nonce action for the screen's own buttons. */
	public const NONCE_ACTION = 'routable_settings';

	/** Nonce field of the screen's own buttons. */
	public const NONCE_FIELD = '_routable_nonce';

	/** The button's field: which action to run. */
	public const ACTION_FIELD = 'routable_action';

	/** WooCommerce's settings form nonce. */
	private const WC_NONCE_ACTION = 'woocommerce-settings';

	/** Screens that show the "not connected" notice. */
	private const NOTICE_SCREENS = array( 'plugins', 'dashboard', 'woocommerce_page_wc-settings' );

	/**
	 * Builds it.
	 *
	 * @param Services $services The container.
	 */
	public function __construct( private readonly Services $services ) {}

	/**
	 * Hooks: admin_init (the screen's own buttons), admin_enqueue_scripts (the admin bundle on this screen only),
	 * admin_notices (a set-up notice until connected).
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'handle_action' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'setup_notice' ) );
	}

	/**
	 * The settings screen's URL.
	 *
	 * @param string $tab A tab, or '' for the default.
	 */
	public static function url( string $tab = '' ): string {
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . Plugin::GATEWAY_ID );

		return '' === $tab ? $url : $url . '&' . self::TAB_ARG . '=' . rawurlencode( $tab );
	}

	/**
	 * The tab asked for, or `connection` (always `connection` until connected).
	 */
	public function current_tab(): string {
		if ( ! $this->services->options()->is_connected() ) {
			return FormFields::TAB_CONNECTION;
		}
		$asked = self::query( self::TAB_ARG );

		return array_key_exists( $asked, FormFields::tabs() ) ? $asked : FormFields::TAB_CONNECTION;
	}

	/**
	 * From {@see Gateway::admin_options()}: the tabs and the current tab's fields.
	 *
	 * @param Gateway $gateway The gateway (its settings API renders the fields).
	 */
	public function render( Gateway $gateway ): void {
		$options = $this->services->options();
		$tab     = $this->current_tab();
		$flash   = Flash::take();
		$notices = $flash['notices'];

		$body = match ( $tab ) {
			FormFields::TAB_CHECKOUT    => $this->checkout_tab( $gateway, $options, $notices ),
			FormFields::TAB_CARD_FIELDS => $this->card_fields_tab( $gateway, $options, $notices ),
			FormFields::TAB_WEBHOOKS    => $this->webhooks_tab(),
			FormFields::TAB_ADVANCED    => $this->advanced_tab( $gateway ),
			default                     => $this->connection_tab( $options, $flash ),
		};

		if ( in_array( $tab, array( FormFields::TAB_CONNECTION, FormFields::TAB_WEBHOOKS ), true ) ) {
			$GLOBALS['hide_save_button'] = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own switch for its Save button.
		}

		$tabs = array();
		foreach ( FormFields::tabs() as $slug => $label ) {
			$tabs[ $slug ] = array(
				'label' => $label,
				'url'   => $options->is_connected() || FormFields::TAB_CONNECTION === $slug ? self::url( $slug ) : '',
			);
		}

		View::render(
			'settings-header',
			array(
				'title'    => $gateway->get_method_title(),
				'back_url' => admin_url( 'admin.php?page=wc-settings&tab=checkout' ),
				'tabs'     => $tabs,
				'current'  => $tab,
				'notices'  => $notices,
			)
		);
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped templates and WooCommerce's own field HTML.
	}

	/**
	 * From {@see Gateway::process_admin_options()}: saves the current tab (Checkout, Inline or Advanced).
	 *
	 * @param Gateway $gateway The gateway.
	 * @return bool Whether settings were saved.
	 */
	public function save( Gateway $gateway ): bool {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( false === wp_verify_nonce( $nonce, self::WC_NONCE_ACTION ) ) {
			return false;
		}
		$tab = $this->current_tab();
		if ( ! in_array( $tab, array( FormFields::TAB_CHECKOUT, FormFields::TAB_CARD_FIELDS, FormFields::TAB_ADVANCED ), true ) ) {
			return false;
		}

		$keys   = array_keys( FormFields::for_tab( $tab ) );
		$posted = array();
		foreach ( $keys as $key ) {
			$name = CheckoutSettings::name( $key );
			if ( isset( $_POST[ $name ] ) ) {
				$posted[ $name ] = wp_unslash( $_POST[ $name ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised per setting in CheckoutSettings::from_post().
			}
		}

		$options = $this->services->options();
		$result  = CheckoutSettings::from_post( $options, $keys, $posted );
		$options->update( $result['changes'] );
		foreach ( $result['errors'] as $error ) {
			Flash::add( 'error', $error );
		}
		$gateway->init_settings();

		return true;
	}

	/**
	 * On admin_init: runs one of the screen's own buttons (capability, nonce), then redirects back to the tab.
	 */
	public function handle_action(): void {
		if ( ! $this->is_screen() || ! self::is_post() || ! isset( $_POST[ self::ACTION_FIELD ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below before anything runs.
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'wp-routable' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );

		$action = sanitize_key( wp_unslash( $_POST[ self::ACTION_FIELD ] ) );
		$tab    = $this->current_tab();

		switch ( $action ) {
			case 'connect':
				ConnectForm::submit( $this->services );
				$tab = FormFields::TAB_CONNECTION;
				break;

			case 'refresh':
				try {
					$this->services->connection()->refresh();
					Flash::add( 'success', __( 'Account details updated.', 'wp-routable' ) );
				} catch ( ConnectionException $e ) {
					Flash::add( 'error', $e->getMessage() );
				}
				$tab = FormFields::TAB_CONNECTION;
				break;

			case 'disconnect':
				$this->services->webhooks()->delete();
				$this->services->connection()->disconnect();
				Flash::add( 'success', __( 'Disconnected.', 'wp-routable' ) );
				$tab = FormFields::TAB_CONNECTION;
				break;

			case 'webhooks_ensure':
			case 'webhooks_recreate':
				self::set_up_webhooks( $this->services->webhooks(), 'webhooks_recreate' === $action );
				$tab = FormFields::TAB_WEBHOOKS;
				break;

			case 'webhooks_delete':
				try {
					$this->services->webhooks()->remove();
					Flash::add( 'success', __( 'Webhook deleted.', 'wp-routable' ) );
				} catch ( \RuntimeException $e ) {
					Flash::add( 'error', $e->getMessage() );
				}
				$tab = FormFields::TAB_WEBHOOKS;
				break;
		}

		Redirect::to( self::url( $tab ) );
	}

	/**
	 * Sets up (or recreates) the webhook endpoint and leaves a notice.
	 *
	 * @param EndpointManager $webhooks The endpoint manager.
	 * @param bool            $recreate Whether to delete and make a new one.
	 * @return bool Whether it's set up.
	 */
	public static function set_up_webhooks( EndpointManager $webhooks, bool $recreate = false ): bool {
		try {
			if ( $recreate ) {
				$webhooks->recreate();
			} else {
				$webhooks->ensure();
			}
		} catch ( RoutableException $e ) {
			Flash::add( 'error', __( 'Could not set up the webhook. Please try again.', 'wp-routable' ) );

			return false;
		} catch ( \RuntimeException $e ) {
			Flash::add( 'error', $e->getMessage() );

			return false;
		}
		Flash::add( 'success', __( 'Webhooks are set up.', 'wp-routable' ) );

		return true;
	}

	/**
	 * On admin_enqueue_scripts: the admin bundle, on this screen only.
	 */
	public function enqueue(): void {
		if ( $this->is_screen() ) {
			// The payment methods picker: its icons, its list (SelectWoo comes with wc-enhanced-select) and its order.
			wp_enqueue_media();
			AdminAssets::enqueue( $this->services->options(), array( 'wc-enhanced-select', 'jquery-ui-sortable' ) );
		}
	}

	/**
	 * On admin_notices: until connected, a short notice with the wizard's link on the dashboard, the plugins screen
	 * and WooCommerce's settings (not on this screen).
	 */
	public function setup_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || $this->is_screen() || $this->services->options()->is_connected() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || ! in_array( $screen->id, self::NOTICE_SCREENS, true ) ) {
			return;
		}

		View::render( 'setup-notice', array( 'url' => $this->services->wizard()->url( 'connect' ) ) );
	}

	/**
	 * The Connection tab.
	 *
	 * @param Options $options The settings.
	 * @param array   $flash   What {@see Flash::take()} gave.
	 * @phpstan-param array{notices: list<array{type: string, message: string}>, field: string, old: array<string, string>} $flash
	 */
	private function connection_tab( Options $options, array $flash ): string {
		return View::html(
			'connection',
			array(
				'connected'       => $options->is_connected(),
				'account_name'    => $options->get( Options::ACCOUNT_NAME ),
				'mode'            => $options->is_pro() ? __( 'Pro', 'wp-routable' ) : __( 'Lite', 'wp-routable' ),
				'environment'     => $options->yes( Options::ACCOUNT_LIVEMODE ) ? __( 'Live', 'wp-routable' ) : __( 'Test', 'wp-routable' ),
				'endpoint'        => $flash['old'][ ConnectForm::ENDPOINT ] ?? $options->endpoint(),
				'public_key'      => $flash['old'][ ConnectForm::PUBLIC_KEY ] ?? $options->public_key(),
				'show_public_key' => $options->is_pro(),
				'field'           => $flash['field'],
				'wizard_url'      => $this->services->wizard()->url( 'connect' ),
				'nonce_action'    => self::NONCE_ACTION,
				'nonce_field'     => self::NONCE_FIELD,
				'action_field'    => self::ACTION_FIELD,
			)
		);
	}

	/**
	 * The Checkout tab: WooCommerce's fields with the pickers filled in, and the integration radios.
	 *
	 * @param Gateway $gateway The gateway.
	 * @param Options $options The settings.
	 * @param array   $notices Notices to show; failures are added.
	 * @phpstan-param list<array{type: string, message: string}> $notices
	 */
	private function checkout_tab( Gateway $gateway, Options $options, array &$notices ): string {
		$fields     = FormFields::for_tab( FormFields::TAB_CHECKOUT );
		$connection = $this->services->connection();
		$failures   = array();

		$fields[ Options::ROUTING_PROFILE ]['options'] = self::picker_choices( static fn (): array => $connection->routing_profiles(), $options->get( Options::ROUTING_PROFILE ), $failures );
		$fields[ Options::CHECKOUT_BRAND ]['options']  = self::picker_choices( static fn (): array => $connection->checkout_brands(), $options->get( Options::CHECKOUT_BRAND ), $failures );
		foreach ( array_unique( $failures ) as $failure ) {
			$notices[] = array(
				'type'    => 'warning',
				'message' => $failure,
			);
		}

		$keys   = array_keys( $fields );
		$at     = (int) array_search( Options::INTEGRATION, $keys, true );
		$before = array_slice( $fields, 0, $at, true );
		$after  = array_slice( $fields, $at + 1, null, true );

		return '<table class="form-table">'
			. $gateway->generate_settings_html( $before, false )
			. View::html( 'integration-row', self::integration_args( $options, $fields[ Options::INTEGRATION ] ) )
			. $gateway->generate_settings_html( $after, false )
			. '</table>';
	}

	/**
	 * The Inline tab: the theme and colours. A note when the shop isn't using Inline, as they do nothing then.
	 *
	 * @param Gateway $gateway The gateway.
	 * @param Options $options The settings.
	 * @param array   $notices Notices to show; the note is added.
	 * @phpstan-param list<array{type: string, message: string}> $notices
	 */
	private function card_fields_tab( Gateway $gateway, Options $options, array &$notices ): string {
		if ( 'inline' !== $options->integration() ) {
			$notices[] = array(
				'type'    => 'warning',
				'message' => __( 'This shop is not using Inline. Choose it under Payment form on the Checkout tab.', 'wp-routable' ),
			);
		}

		return '<table class="form-table">'
			. $gateway->generate_settings_html( FormFields::for_tab( FormFields::TAB_CARD_FIELDS ), false )
			. '</table>';
	}

	/**
	 * What the integration radios show.
	 *
	 * @param Options              $options The settings.
	 * @param array<string, mixed> $field   The integration field.
	 * @return array<string, mixed>
	 */
	public static function integration_args( Options $options, array $field ): array {
		$note = '';
		if ( ! $options->is_pro() ) {
			$note = __( 'Inline needs a Pro account.', 'wp-routable' );
		} elseif ( '' === $options->public_key() ) {
			$note = __( 'Inline needs the public key. Add it on the Connection tab.', 'wp-routable' );
		}

		return array(
			'name'            => CheckoutSettings::name( Options::INTEGRATION ),
			'title'           => (string) $field['title'],
			'choices'         => $field['options'],
			'value'           => '' === $note ? $options->integration() : 'redirect',
			'inline_disabled' => '' !== $note,
			'note'            => $note,
		);
	}

	/**
	 * The Webhooks tab.
	 */
	private function webhooks_tab(): string {
		$manager  = $this->services->webhooks();
		$endpoint = null;
		$error    = '';
		try {
			$endpoint = $manager->status();
		} catch ( RoutableException $e ) {
			$error = __( 'Routable could not load the webhook status.', 'wp-routable' );
		} catch ( \RuntimeException $e ) {
			$error = $e->getMessage();
		}

		return View::html(
			'settings-webhooks',
			array(
				'url'           => $manager->url(),
				'set_up'        => $endpoint instanceof WebhookEndpoint,
				'status'        => $endpoint instanceof WebhookEndpoint ? self::status_label( $endpoint ) : __( 'Not set up', 'wp-routable' ),
				'failing_since' => $endpoint instanceof WebhookEndpoint && null !== $endpoint->failingSince ? $endpoint->failingSince->format( 'Y-m-d H:i' ) . ' UTC' : '',
				'error'         => $error,
				'nonce_action'  => self::NONCE_ACTION,
				'nonce_field'   => self::NONCE_FIELD,
				'action_field'  => self::ACTION_FIELD,
			)
		);
	}

	/**
	 * The Advanced tab.
	 *
	 * @param Gateway $gateway The gateway.
	 */
	private function advanced_tab( Gateway $gateway ): string {
		return '<table class="form-table">'
			. $gateway->generate_settings_html( FormFields::for_tab( FormFields::TAB_ADVANCED ), false )
			. '</table>'
			. View::html(
				'settings-advanced',
				array(
					'logs_url'   => admin_url( 'admin.php?page=wc-status&tab=logs&source=' . Plugin::SLUG ),
					'wizard_url' => $this->services->wizard()->url( 'connect' ),
				)
			);
	}

	/**
	 * A picker's choices; on failure only "Account default" (and the saved value), with the failure noted.
	 *
	 * @param callable $load   Loads the choices.
	 * @param string   $saved  The saved value.
	 * @param string[] $failed Failures so far.
	 * @phpstan-param callable(): array<string, string> $load
	 * @phpstan-param list<string> $failed
	 * @return array<string, string>
	 */
	public static function picker_choices( callable $load, string $saved, array &$failed ): array {
		try {
			$choices = $load();
		} catch ( ConnectionException $e ) {
			$failed[] = $e->getMessage();
			$choices  = array( '' => __( 'Account default', 'wp-routable' ) );
		}
		if ( '' !== $saved && ! array_key_exists( $saved, $choices ) ) {
			$choices[ $saved ] = $saved;
		}

		return $choices;
	}

	/**
	 * An endpoint's status for people.
	 *
	 * @param WebhookEndpoint $endpoint The endpoint.
	 */
	private static function status_label( WebhookEndpoint $endpoint ): string {
		return match ( $endpoint->status->value ) {
			'enabled'  => __( 'Active', 'wp-routable' ),
			'disabled' => __( 'Disabled', 'wp-routable' ),
			default    => __( 'Unknown', 'wp-routable' ),
		};
	}

	/**
	 * Whether this request is for this screen.
	 */
	private function is_screen(): bool {
		return 'wc-settings' === self::query( 'page' ) && 'checkout' === self::query( 'tab' ) && Plugin::GATEWAY_ID === self::query( 'section' );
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

	/**
	 * Whether this is a POST request.
	 */
	public static function is_post(): bool {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );
	}
}
