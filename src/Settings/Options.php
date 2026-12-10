<?php
/**
 * The plugin's one option array.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Settings;

/**
 * Every setting lives in one option, `woocommerce_routable_settings`: the array WooCommerce's settings API keeps
 * for the gateway, so the gateway's own form fields and the wizard read and write the same values.
 *
 * Values are strings, as the settings API stores them (`yes` / `no` for switches). Instances are immutable:
 * {@see self::update()} saves and returns a new one. Secrets (the secret key, the webhook signing secret) never show
 * in debug output.
 */
final class Options {

	/** The option name: WooCommerce's `woocommerce_{gateway id}_settings`. */
	public const OPTION = 'woocommerce_routable_settings';

	// Checkout tab (WooCommerce's own gateway switches).
	public const ENABLED     = 'enabled';
	public const TITLE       = 'title';
	public const DESCRIPTION = 'description';

	// Checkout tab: the logos beside the label.
	public const PAYMENT_LOGOS = 'payment_logos';
	public const LOGO_POSITION = 'logo_position';

	// Connection tab.
	public const ENDPOINT         = 'endpoint';
	public const SECRET_KEY       = 'secret_key';
	public const PUBLIC_KEY       = 'public_key';
	public const ACCOUNT_ID       = 'account_id';
	public const ACCOUNT_NAME     = 'account_name';
	public const ACCOUNT_MODE     = 'account_mode';
	public const ACCOUNT_LIVEMODE = 'account_livemode';

	// Checkout tab.
	public const ROUTING_PROFILE           = 'routing_profile';
	public const CHECKOUT_BRAND            = 'checkout_brand';
	public const CHECKOUT_LANGUAGE         = 'checkout_language';
	public const INTEGRATION               = 'integration';
	public const APPEARANCE_THEME          = 'appearance_theme';
	public const COLOR_PRIMARY             = 'color_primary';
	public const COLOR_BACKGROUND          = 'color_background';
	public const COLOR_TEXT                = 'color_text';
	public const COLOR_TEXT_SECONDARY      = 'color_text_secondary';
	public const COLOR_PLACEHOLDER         = 'color_placeholder';
	public const COLOR_BORDER              = 'color_border';
	public const COLOR_DANGER              = 'color_danger';
	public const COLOR_PRIMARY_DARK        = 'color_primary_dark';
	public const COLOR_BACKGROUND_DARK     = 'color_background_dark';
	public const COLOR_TEXT_DARK           = 'color_text_dark';
	public const COLOR_TEXT_SECONDARY_DARK = 'color_text_secondary_dark';
	public const COLOR_PLACEHOLDER_DARK    = 'color_placeholder_dark';
	public const COLOR_BORDER_DARK         = 'color_border_dark';
	public const COLOR_DANGER_DARK         = 'color_danger_dark';
	public const SEND_ITEMS                = 'send_items';
	public const CHECKOUT_METHODS          = 'checkout_methods';
	public const METHOD_CARD               = 'method_card';
	public const METHOD_PAYPAL             = 'method_paypal';
	public const METHOD_KLARNA             = 'method_klarna';
	public const METHOD_AFTERPAY           = 'method_afterpay';
	public const METHOD_AFFIRM             = 'method_affirm';
	public const METHOD_AMAZON_PAY         = 'method_amazon_pay';
	public const METHOD_CASHAPP            = 'method_cashapp';
	public const METHOD_KAKAO_PAY          = 'method_kakao_pay';
	public const METHOD_IDEAL              = 'method_ideal';
	public const METHOD_BANCONTACT         = 'method_bancontact';
	public const METHOD_P24                = 'method_p24';
	public const METHOD_TRUSTLY            = 'method_trustly';
	public const METHOD_MULTIBANCO         = 'method_multibanco';
	public const METHOD_CRYPTO             = 'method_crypto';

	// Webhooks tab.
	public const WEBHOOK_ENDPOINT_ID = 'webhook_endpoint_id';
	public const WEBHOOK_SECRET      = 'webhook_secret';

	// Advanced tab.
	public const DEBUG_LOG     = 'debug_log';
	public const LOG_REQUESTS  = 'log_requests';
	public const LOG_RESPONSES = 'log_responses';
	public const LOG_WEBHOOKS  = 'log_webhooks';
	public const KEEP_DATA     = 'keep_data';

	// Internal.
	public const INSTALL_ID  = 'install_id';
	public const WIZARD_DONE = 'wizard_done';

	/** Every key and its default. A key missing here is refused. */
	public const DEFAULTS = array(
		self::ENABLED                   => 'no',
		self::TITLE                     => '',
		self::DESCRIPTION               => '',
		self::PAYMENT_LOGOS             => '',
		self::LOGO_POSITION             => 'after',
		self::ENDPOINT                  => '',
		self::SECRET_KEY                => '',
		self::PUBLIC_KEY                => '',
		self::ACCOUNT_ID                => '',
		self::ACCOUNT_NAME              => '',
		self::ACCOUNT_MODE              => '',
		self::ACCOUNT_LIVEMODE          => 'no',
		self::ROUTING_PROFILE           => '',
		self::CHECKOUT_BRAND            => '',
		self::CHECKOUT_LANGUAGE         => '',
		self::INTEGRATION               => 'redirect',
		self::APPEARANCE_THEME          => 'auto',
		self::COLOR_PRIMARY             => '',
		self::COLOR_BACKGROUND          => '',
		self::COLOR_TEXT                => '',
		self::COLOR_TEXT_SECONDARY      => '',
		self::COLOR_PLACEHOLDER         => '',
		self::COLOR_BORDER              => '',
		self::COLOR_DANGER              => '',
		self::COLOR_PRIMARY_DARK        => '',
		self::COLOR_BACKGROUND_DARK     => '',
		self::COLOR_TEXT_DARK           => '',
		self::COLOR_TEXT_SECONDARY_DARK => '',
		self::COLOR_PLACEHOLDER_DARK    => '',
		self::COLOR_BORDER_DARK         => '',
		self::COLOR_DANGER_DARK         => '',
		self::SEND_ITEMS                => 'yes',
		self::CHECKOUT_METHODS          => 'one',
		self::METHOD_CARD               => 'no',
		self::METHOD_PAYPAL             => 'no',
		self::METHOD_KLARNA             => 'no',
		self::METHOD_AFTERPAY           => 'no',
		self::METHOD_AFFIRM             => 'no',
		self::METHOD_AMAZON_PAY         => 'no',
		self::METHOD_CASHAPP            => 'no',
		self::METHOD_KAKAO_PAY          => 'no',
		self::METHOD_IDEAL              => 'no',
		self::METHOD_BANCONTACT         => 'no',
		self::METHOD_P24                => 'no',
		self::METHOD_TRUSTLY            => 'no',
		self::METHOD_MULTIBANCO         => 'no',
		self::METHOD_CRYPTO             => 'no',
		self::WEBHOOK_ENDPOINT_ID       => '',
		self::WEBHOOK_SECRET            => '',
		self::DEBUG_LOG                 => 'no',
		self::LOG_REQUESTS              => 'no',
		self::LOG_RESPONSES             => 'no',
		self::LOG_WEBHOOKS              => 'no',
		self::KEEP_DATA                 => 'no',
		self::INSTALL_ID                => '',
		self::WIZARD_DONE               => 'no',
	);

	/** Keys whose values are redacted from debug output. */
	public const SECRETS = array( self::SECRET_KEY, self::WEBHOOK_SECRET );

	/**
	 * Stored values, defaults filled in. Keys WooCommerce or older versions stored are kept as they are.
	 *
	 * @var array<string, mixed>
	 */
	private array $values;

	/**
	 * Wraps stored values.
	 *
	 * @param array<mixed> $values The option's value as stored.
	 */
	public function __construct( array $values ) {
		$this->values = array_merge( self::DEFAULTS, $values );
	}

	/**
	 * Reads the option.
	 */
	public static function load(): self {
		$stored = get_option( self::OPTION, array() );

		return new self( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key One of the constants.
	 * @throws \InvalidArgumentException An unknown key.
	 */
	public function get( string $key ): string {
		self::check( $key );
		$value = $this->values[ $key ];

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Whether a switch is on (`yes`).
	 *
	 * @param string $key One of the constants.
	 * @throws \InvalidArgumentException An unknown key.
	 */
	public function yes( string $key ): bool {
		return 'yes' === $this->get( $key );
	}

	/**
	 * Every known setting, in {@see self::DEFAULTS} order.
	 *
	 * @return array<string, string>
	 */
	public function all(): array {
		$all = array();
		foreach ( array_keys( self::DEFAULTS ) as $key ) {
			$all[ $key ] = $this->get( $key );
		}

		return $all;
	}

	/**
	 * Saves changes over the stored values and returns the result.
	 *
	 * @param array<string, string> $changes Key => new value.
	 * @throws \InvalidArgumentException An unknown key; nothing is saved.
	 */
	public function update( array $changes ): self {
		foreach ( array_keys( $changes ) as $key ) {
			self::check( (string) $key );
		}
		$values = array_merge( $this->values, $changes );
		update_option( self::OPTION, $values, true );

		return new self( $values );
	}

	/**
	 * The API endpoint's origin as saved (already normalised, e.g. `https://api.example.com`).
	 */
	public function endpoint(): string {
		return $this->get( self::ENDPOINT );
	}

	/**
	 * The secret key (`sk_…`). Server side only: never output, logged or sent to the browser.
	 */
	public function secret_key(): string {
		return $this->get( self::SECRET_KEY );
	}

	/**
	 * The public key (`pk_…`), safe in the browser.
	 */
	public function public_key(): string {
		return $this->get( self::PUBLIC_KEY );
	}

	/**
	 * Whether a connection was checked and saved: endpoint, secret key and the account it answered with.
	 */
	public function is_connected(): bool {
		return '' !== $this->endpoint() && '' !== $this->secret_key() && '' !== $this->get( self::ACCOUNT_ID );
	}

	/**
	 * Whether the connected account is in Pro mode (card fields allowed).
	 */
	public function is_pro(): bool {
		return 'pro' === $this->get( self::ACCOUNT_MODE );
	}

	/**
	 * The integration in effect: `inline` only when chosen and the account is Pro, else `redirect`.
	 */
	public function integration(): string {
		return $this->is_pro() && 'inline' === $this->get( self::INTEGRATION ) ? 'inline' : 'redirect';
	}

	/**
	 * This site's random ID, part of every idempotency key so two shops on one account never collide.
	 */
	public function install_id(): string {
		return $this->get( self::INSTALL_ID );
	}

	/**
	 * Makes and saves the install ID if there's none yet.
	 */
	public function ensure_install_id(): self {
		if ( '' !== $this->install_id() ) {
			return $this;
		}

		return $this->update( array( self::INSTALL_ID => bin2hex( random_bytes( 6 ) ) ) );
	}

	/**
	 * Hides secrets from `var_dump()` and `print_r()`.
	 *
	 * @return array<string, string>
	 */
	public function __debugInfo(): array {
		$all = $this->all();
		foreach ( self::SECRETS as $key ) {
			if ( '' !== $all[ $key ] ) {
				$all[ $key ] = '[redacted]';
			}
		}

		return $all;
	}

	/**
	 * Refuses unknown keys.
	 *
	 * @param string $key A key.
	 * @throws \InvalidArgumentException An unknown key.
	 */
	private static function check( string $key ): void {
		if ( ! array_key_exists( $key, self::DEFAULTS ) ) {
			throw new \InvalidArgumentException( sprintf( 'Unknown Routable setting "%s".', $key ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer error, never shown.
		}
	}
}
