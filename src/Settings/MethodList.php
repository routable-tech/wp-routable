<?php
/**
 * The payment methods the shop shows at checkout, as saved.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Settings;

/**
 * {@see Options::METHOD_LIST}: JSON, `[{"id": "paypal", "label": "", "icon": 0}, …]`, in the shop's order with card
 * last. Known methods only, once each.
 */
final class MethodList {

	/** The longest label kept, in characters. */
	private const MAX_LABEL = 60;

	/**
	 * A saved list.
	 *
	 * @param string $saved The setting.
	 * @return list<ChosenMethod>
	 */
	public static function parse( string $saved ): array {
		$rows = json_decode( $saved, true );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$methods = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && is_string( $row['id'] ?? null ) ) {
				$methods[] = new ChosenMethod(
					$row['id'],
					is_string( $row['label'] ?? null ) ? $row['label'] : '',
					is_int( $row['icon'] ?? null ) ? $row['icon'] : 0
				);
			}
		}

		return self::clean( $methods );
	}

	/**
	 * The list ticked in versions before 0.1.5, in display order.
	 *
	 * @param Options $options The settings.
	 * @return list<ChosenMethod>
	 */
	public static function from_ticks( Options $options ): array {
		$ticked = array_filter( CheckoutMethods::ids(), static fn ( string $id ): bool => $options->ticked( $id ) );

		return self::clean( array_map( static fn ( string $id ): ChosenMethod => new ChosenMethod( $id ), array_values( $ticked ) ) );
	}

	/**
	 * The list to save for what the settings form posted: `ids` (the methods picked), `order` (every method, in the
	 * order shown), and each one's `label` and `icon`.
	 *
	 * @param mixed $posted What was posted, unslashed.
	 */
	public static function from_post( mixed $posted ): string {
		$field = static fn ( string $name ): array => is_array( $posted ) && is_array( $posted[ $name ] ?? null ) ? $posted[ $name ] : array();

		$picked = array_filter( $field( 'ids' ), 'is_string' );
		$order  = array_filter( $field( 'order' ), 'is_string' );
		$labels = $field( 'label' );
		$icons  = $field( 'icon' );

		$methods = array();
		foreach ( array_merge( array_intersect( $order, $picked ), $picked ) as $id ) {
			$label     = $labels[ $id ] ?? '';
			$icon      = $icons[ $id ] ?? '';
			$methods[] = new ChosenMethod(
				$id,
				is_string( $label ) ? self::label( $id, $label ) : '',
				is_string( $icon ) ? self::icon( $icon ) : 0
			);
		}

		return self::encode( self::clean( $methods ) );
	}

	/**
	 * A list as it's saved.
	 *
	 * @param ChosenMethod[] $methods The list.
	 * @phpstan-param list<ChosenMethod> $methods
	 */
	private static function encode( array $methods ): string {
		$rows = array_map(
			static fn ( ChosenMethod $m ): array => array(
				'id'    => $m->id,
				'label' => $m->label,
				'icon'  => $m->icon,
			),
			$methods
		);

		return (string) wp_json_encode( $rows );
	}

	/**
	 * Known methods, once each (the first), card last.
	 *
	 * @param ChosenMethod[] $methods The methods.
	 * @return list<ChosenMethod>
	 */
	private static function clean( array $methods ): array {
		$clean = array();
		foreach ( $methods as $method ) {
			if ( null !== Method::find( $method->id ) && ! isset( $clean[ $method->id ] ) ) {
				$clean[ $method->id ] = $method;
			}
		}
		if ( isset( $clean[ CheckoutMethods::CARD ] ) ) {
			$card = $clean[ CheckoutMethods::CARD ];
			unset( $clean[ CheckoutMethods::CARD ] );
			$clean[ CheckoutMethods::CARD ] = $card;
		}

		return array_values( $clean );
	}

	/**
	 * A posted label; '' for the method's own name.
	 *
	 * @param string $id    The method.
	 * @param string $label What was posted.
	 */
	private static function label( string $id, string $label ): string {
		$label = mb_substr( sanitize_text_field( $label ), 0, self::MAX_LABEL );

		return CheckoutMethods::default_label( $id ) === $label ? '' : $label;
	}

	/**
	 * A posted icon: an image in the media library, else 0.
	 *
	 * @param string $icon What was posted.
	 */
	private static function icon( string $icon ): int {
		$id = absint( $icon );

		return $id > 0 && str_starts_with( (string) get_post_mime_type( $id ), 'image/' ) ? $id : 0;
	}
}
