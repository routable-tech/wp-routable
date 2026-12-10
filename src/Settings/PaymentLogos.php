<?php
/**
 * The payment logos a shop can show beside its checkout label.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Settings;

use Routable\Woo\Plugin;

/**
 * Each logo is a file, `assets/logos/{id}.svg`. The choice is saved as a comma-separated string in
 * {@see Options::PAYMENT_LOGOS}, always in display order, and {@see Options::LOGO_POSITION} says which side of the
 * label they go. No logos show until the merchant picks some.
 */
final class PaymentLogos {

	public const POSITION_AFTER  = 'after';
	public const POSITION_BEFORE = 'before';

	/** Logo ID => the name of the brand, in display order. Brand names aren't translated. */
	private const CHOICES = array(
		'visa'       => 'Visa',
		'mastercard' => 'Mastercard',
		'amex'       => 'American Express',
		'discover'   => 'Discover',
		'diners'     => 'Diners Club',
		'jcb'        => 'JCB',
		'unionpay'   => 'UnionPay',
		'maestro'    => 'Maestro',
		'apple-pay'  => 'Apple Pay',
		'google-pay' => 'Google Pay',
		'amazon_pay' => 'Amazon Pay',
		'cashapp'    => 'Cash App Pay',
		'kakao_pay'  => 'Kakao Pay',
		'klarna'     => 'Klarna',
		'afterpay'   => 'Afterpay / Clearpay',
		'affirm'     => 'Affirm',
		'ideal'      => 'iDEAL | Wero',
		'bancontact' => 'Bancontact',
		'p24'        => 'P24',
		'trustly'    => 'Trustly',
		'multibanco' => 'Multibanco',
		'crypto'     => 'Crypto',
	);

	/** How many logos each category takes from {@see self::CHOICES}, in order. */
	private const CARDS   = 8;
	private const WALLETS = 5;
	private const LATER   = 3;
	private const BANKS   = 5;

	/**
	 * Logo ID => brand name, in display order.
	 *
	 * @return array<string, string>
	 */
	public static function choices(): array {
		return self::CHOICES;
	}

	/**
	 * The choices by category, as the logo picker lists them.
	 *
	 * @return list<array{label: string, choices: array<string, string>}>
	 */
	public static function categories(): array {
		$later = self::CARDS + self::WALLETS;
		$banks = $later + self::LATER;
		$other = $banks + self::BANKS;

		return array(
			array(
				'label'   => __( 'Cards', 'wp-routable' ),
				'choices' => array_slice( self::CHOICES, 0, self::CARDS ),
			),
			array(
				'label'   => __( 'Wallets', 'wp-routable' ),
				'choices' => array_slice( self::CHOICES, self::CARDS, self::WALLETS ),
			),
			array(
				'label'   => __( 'Buy now, pay later', 'wp-routable' ),
				'choices' => array_slice( self::CHOICES, $later, self::LATER ),
			),
			array(
				'label'   => __( 'Bank payments', 'wp-routable' ),
				'choices' => array_slice( self::CHOICES, $banks, self::BANKS ),
			),
			array(
				'label'   => __( 'Crypto', 'wp-routable' ),
				'choices' => array_slice( self::CHOICES, $other ),
			),
		);
	}

	/**
	 * The logos in a saved value: known ones only, once each, in display order.
	 *
	 * @param string $value The saved value.
	 * @return list<string>
	 */
	public static function parse( string $value ): array {
		return self::known( array_map( 'trim', explode( ',', $value ) ) );
	}

	/**
	 * The value to save for the ticked boxes.
	 *
	 * @param mixed $posted What the form posted: a list of IDs, or nothing when no box is ticked.
	 */
	public static function from_post( mixed $posted ): string {
		if ( ! is_array( $posted ) ) {
			return '';
		}

		return implode( ',', self::known( array_filter( $posted, 'is_string' ) ) );
	}

	/**
	 * A saved or posted position, else {@see self::POSITION_AFTER}.
	 *
	 * @param string $value The value.
	 */
	public static function position( string $value ): string {
		return self::POSITION_BEFORE === $value ? self::POSITION_BEFORE : self::POSITION_AFTER;
	}

	/**
	 * A logo's URL.
	 *
	 * @param string $id A logo ID.
	 */
	public static function url( string $id ): string {
		return Plugin::instance()->url( 'assets/logos/' . $id . '.svg' );
	}

	/**
	 * The chosen logos, as the checkouts show them.
	 *
	 * @param Options $options The settings.
	 * @return list<array{id: string, label: string, url: string}>
	 */
	public static function for_checkout( Options $options ): array {
		return array_map(
			static fn ( string $id ): array => array(
				'id'    => $id,
				'label' => self::CHOICES[ $id ],
				'url'   => self::url( $id ),
			),
			self::parse( $options->get( Options::PAYMENT_LOGOS ) )
		);
	}

	/**
	 * The known IDs among some values, in display order.
	 *
	 * @param array<mixed> $values The values.
	 * @return list<string>
	 */
	private static function known( array $values ): array {
		return array_values( array_filter( array_keys( self::CHOICES ), static fn ( string $id ): bool => in_array( $id, $values, true ) ) );
	}
}
