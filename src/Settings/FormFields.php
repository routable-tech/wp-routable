<?php
/**
 * The gateway's settings fields, by tab.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Settings;

/**
 * WooCommerce settings API field definitions (`type`, `title`, `default`, `options`, `custom_attributes`, ...),
 * keyed by the {@see Options} constants, each with an extra `tab` key, and `routable_for` (`inline` or `redirect`)
 * on fields that only apply to one integration. The gateway's `form_fields` are {@see self::fields()}; the settings
 * screen shows {@see self::for_tab()} for the current tab.
 *
 * The Connection tab's endpoint, secret key and public key are not plain fields: they're saved only through
 * {@see \Routable\Woo\Admin\ConnectionService::connect()}, after the account answers. The Webhooks tab has no
 * fields either: its endpoint is made by {@see \Routable\Woo\Webhooks\EndpointManager}.
 */
final class FormFields {

	public const TAB_CONNECTION  = 'connection';
	public const TAB_CHECKOUT    = 'checkout';
	public const TAB_CARD_FIELDS = 'card_fields';
	public const TAB_WEBHOOKS    = 'webhooks';
	public const TAB_ADVANCED    = 'advanced';

	/** The integration choice: radios the settings screen renders itself (one may be disabled). */
	public const TYPE_INTEGRATION = 'routable_integration';

	/** The logo picker: WooCommerce calls {@see \Routable\Woo\Gateway\Gateway::generate_routable_logos_html()}. */
	public const TYPE_LOGOS = 'routable_logos';

	/**
	 * Tab slug => translated label, in display order.
	 *
	 * @return array<string, string>
	 */
	public static function tabs(): array {
		return array(
			self::TAB_CONNECTION  => __( 'Connection', 'wp-routable' ),
			self::TAB_CHECKOUT    => __( 'Checkout', 'wp-routable' ),
			self::TAB_CARD_FIELDS => __( 'Inline', 'wp-routable' ),
			self::TAB_WEBHOOKS    => __( 'Webhooks', 'wp-routable' ),
			self::TAB_ADVANCED    => __( 'Advanced', 'wp-routable' ),
		);
	}

	/**
	 * The checkout label when the merchant set none.
	 */
	public static function default_title(): string {
		return __( 'Online Card Payment', 'wp-routable' );
	}

	/**
	 * The checkout label: the saved one, else {@see self::default_title()} (the classic checkout and the block alike).
	 *
	 * @param string $title The saved title.
	 */
	public static function title_or_default( string $title ): string {
		return '' !== trim( $title ) ? $title : self::default_title();
	}

	/**
	 * Every field (all tabs).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields(): array {
		$fields = array(
			Options::ENABLED           => array(
				'tab'     => self::TAB_CHECKOUT,
				'title'   => __( 'Enable', 'wp-routable' ),
				'type'    => 'checkbox',
				'label'   => __( 'Show Routable at checkout', 'wp-routable' ),
				'default' => 'no',
			),
			Options::SEND_ITEMS        => array(
				'tab'     => self::TAB_CHECKOUT,
				'title'   => __( 'Order lines', 'wp-routable' ),
				'type'    => 'checkbox',
				'label'   => __( 'Send the order lines with the payment', 'wp-routable' ),
				'default' => 'yes',
			),
			Options::SAVE_CUSTOMERS    => array(
				'tab'     => self::TAB_CHECKOUT,
				'title'   => __( 'Customers', 'wp-routable' ),
				'type'    => 'checkbox',
				'label'   => __( 'Save signed-in shoppers as customers', 'wp-routable' ),
				'default' => 'yes',
			),
			Options::TITLE             => array(
				'tab'     => self::TAB_CHECKOUT,
				'title'   => __( 'Checkout label', 'wp-routable' ),
				'type'    => 'text',
				'default' => self::default_title(),
			),
			Options::PAYMENT_LOGOS     => array(
				'tab'     => self::TAB_CHECKOUT,
				'title'   => __( 'Payment logos', 'wp-routable' ),
				'type'    => self::TYPE_LOGOS,
				'default' => '',
			),
			Options::LOGO_POSITION     => array(
				'tab'     => self::TAB_CHECKOUT,
				'title'   => __( 'Logo position', 'wp-routable' ),
				'type'    => 'select',
				'options' => array(
					PaymentLogos::POSITION_AFTER  => __( 'After the label', 'wp-routable' ),
					PaymentLogos::POSITION_BEFORE => __( 'Before the label', 'wp-routable' ),
				),
				'default' => PaymentLogos::POSITION_AFTER,
			),
			Options::DESCRIPTION       => array(
				'tab'     => self::TAB_CHECKOUT,
				'title'   => __( 'Description', 'wp-routable' ),
				'type'    => 'textarea',
				'default' => '',
			),
			Options::CHECKOUT_METHODS  => array(
				'tab'         => self::TAB_CHECKOUT,
				'title'       => __( 'Payment methods at checkout', 'wp-routable' ),
				'type'        => 'select',
				'options'     => array(
					CheckoutMethods::ONE    => __( 'One option: the payment page offers every way to pay', 'wp-routable' ),
					CheckoutMethods::CHOOSE => __( 'Choose methods: each one ticked below is its own option', 'wp-routable' ),
				),
				'description' => __( 'Tick only methods your Routable account has set up: a method that isn\'t can\'t be paid with.', 'wp-routable' ),
				'default'     => CheckoutMethods::ONE,
			),
			Options::INTEGRATION       => array(
				'tab'     => self::TAB_CHECKOUT,
				'title'   => __( 'Payment form', 'wp-routable' ),
				'type'    => self::TYPE_INTEGRATION,
				'options' => array(
					'redirect' => __( 'Redirect', 'wp-routable' ),
					'inline'   => __( 'Inline', 'wp-routable' ),
				),
				'default' => 'redirect',
			),
			Options::ROUTING_PROFILE   => array(
				'tab'     => self::TAB_CHECKOUT,
				'title'   => __( 'Routing profile', 'wp-routable' ),
				'type'    => 'select',
				'options' => array( '' => __( 'Account default', 'wp-routable' ) ),
				'default' => '',
			),
			Options::CHECKOUT_BRAND    => array(
				'tab'          => self::TAB_CHECKOUT,
				'title'        => __( 'Checkout brand', 'wp-routable' ),
				'type'         => 'select',
				'options'      => array( '' => __( 'Account default', 'wp-routable' ) ),
				'default'      => '',
				'routable_for' => 'redirect',
			),
			Options::CHECKOUT_LANGUAGE => array(
				'tab'     => self::TAB_CHECKOUT,
				'title'   => __( 'Checkout language', 'wp-routable' ),
				'type'    => 'select',
				'options' => CheckoutLanguage::choices(),
				'default' => '',
			),
			Options::APPEARANCE_THEME  => array(
				'tab'          => self::TAB_CARD_FIELDS,
				'title'        => __( 'Theme', 'wp-routable' ),
				'type'         => 'select',
				'options'      => array(
					'auto'  => __( 'Auto', 'wp-routable' ),
					'light' => __( 'Light', 'wp-routable' ),
					'dark'  => __( 'Dark', 'wp-routable' ),
				),
				'default'      => 'auto',
				'routable_for' => 'inline',
			),
		);

		// Each method's tick, right under the choice it belongs to.
		$ticks = array();
		foreach ( CheckoutMethods::ids() as $id ) {
			$ticks[ CheckoutMethods::option( $id ) ] = array(
				'tab'     => self::TAB_CHECKOUT,
				'title'   => CheckoutMethods::CARD === $id ? __( 'Methods to show', 'wp-routable' ) : '',
				'type'    => 'checkbox',
				'label'   => CheckoutMethods::label( $id ),
				'default' => 'no',
			);
		}
		$at     = (int) array_search( Options::CHECKOUT_METHODS, array_keys( $fields ), true ) + 1;
		$fields = array_slice( $fields, 0, $at, true ) + $ticks + array_slice( $fields, $at, null, true );

		foreach ( self::color_titles() as $key => $title ) {
			$fields[ $key ] = array(
				'tab'             => self::TAB_CARD_FIELDS,
				'title'           => $title,
				'type'            => 'color',
				'placeholder'     => '#rrggbb',
				'default'         => '',
				'routable_for'    => 'inline',
				'routable_scheme' => isset( Appearance::DARK_COLORS[ $key ] ) ? 'dark' : 'light',
			);
		}

		$fields[ Options::DEBUG_LOG ] = array(
			'tab'     => self::TAB_ADVANCED,
			'title'   => __( 'Debug log', 'wp-routable' ),
			'type'    => 'checkbox',
			'label'   => __( 'Log each payment step', 'wp-routable' ),
			'default' => 'no',
		);

		$fields[ Options::LOG_REQUESTS ] = array(
			'tab'     => self::TAB_ADVANCED,
			'title'   => __( 'Request log', 'wp-routable' ),
			'type'    => 'checkbox',
			'label'   => __( 'Log all requests', 'wp-routable' ),
			'default' => 'no',
		);

		$fields[ Options::LOG_RESPONSES ] = array(
			'tab'     => self::TAB_ADVANCED,
			'title'   => __( 'Response log', 'wp-routable' ),
			'type'    => 'checkbox',
			'label'   => __( 'Log all responses', 'wp-routable' ),
			'default' => 'no',
		);

		$fields[ Options::LOG_WEBHOOKS ] = array(
			'tab'     => self::TAB_ADVANCED,
			'title'   => __( 'Webhook log', 'wp-routable' ),
			'type'    => 'checkbox',
			'label'   => __( 'Log webhook activity', 'wp-routable' ),
			'default' => 'no',
		);

		$fields[ Options::KEEP_DATA ] = array(
			'tab'         => self::TAB_ADVANCED,
			'title'       => __( 'Plugin data', 'wp-routable' ),
			'type'        => 'checkbox',
			'label'       => __( 'Keep this data if the plugin is deleted', 'wp-routable' ),
			'description' => __( 'Deleting the plugin always removes its webhook from Routable. If this is off, it also permanently deletes its settings, secret keys and saved customer IDs. Orders are not affected.', 'wp-routable' ),
			'default'     => 'no',
		);

		return $fields;
	}

	/**
	 * The fields of one tab.
	 *
	 * @param string $tab One of the TAB_ constants.
	 * @return array<string, array<string, mixed>>
	 */
	public static function for_tab( string $tab ): array {
		return array_filter( self::fields(), static fn ( array $field ): bool => ( $field['tab'] ?? '' ) === $tab );
	}

	/**
	 * Colour setting => its label: the light set, then the dark set, each in its {@see Appearance} order.
	 *
	 * @return array<string, string>
	 */
	private static function color_titles(): array {
		return array(
			Options::COLOR_PRIMARY             => __( 'Accent colour (light)', 'wp-routable' ),
			Options::COLOR_BACKGROUND          => __( 'Background colour (light)', 'wp-routable' ),
			Options::COLOR_TEXT                => __( 'Text colour (light)', 'wp-routable' ),
			Options::COLOR_TEXT_SECONDARY      => __( 'Secondary text colour (light)', 'wp-routable' ),
			Options::COLOR_PLACEHOLDER         => __( 'Placeholder colour (light)', 'wp-routable' ),
			Options::COLOR_BORDER              => __( 'Border colour (light)', 'wp-routable' ),
			Options::COLOR_DANGER              => __( 'Error colour (light)', 'wp-routable' ),
			Options::COLOR_PRIMARY_DARK        => __( 'Accent colour (dark)', 'wp-routable' ),
			Options::COLOR_BACKGROUND_DARK     => __( 'Background colour (dark)', 'wp-routable' ),
			Options::COLOR_TEXT_DARK           => __( 'Text colour (dark)', 'wp-routable' ),
			Options::COLOR_TEXT_SECONDARY_DARK => __( 'Secondary text colour (dark)', 'wp-routable' ),
			Options::COLOR_PLACEHOLDER_DARK    => __( 'Placeholder colour (dark)', 'wp-routable' ),
			Options::COLOR_BORDER_DARK         => __( 'Border colour (dark)', 'wp-routable' ),
			Options::COLOR_DANGER_DARK         => __( 'Error colour (dark)', 'wp-routable' ),
		);
	}
}
