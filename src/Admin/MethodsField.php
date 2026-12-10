<?php
/**
 * The payment methods picker on the settings screen.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\ChosenMethod;
use Routable\Woo\Settings\Options;

/**
 * The picker's table row (templates/admin/methods-row.php): a searchable list to pick from, and a row per method with
 * its label and icon. Every method has a row, shown while it's picked; card's is last. Posts what
 * {@see \Routable\Woo\Settings\MethodList::from_post()} reads.
 */
final class MethodsField {

	/**
	 * The row's HTML.
	 *
	 * @param Options $options The settings.
	 * @param string  $key     The setting.
	 * @param string  $title   The field's title.
	 */
	public static function html( Options $options, string $key, string $title ): string {
		$picked = array();
		foreach ( CheckoutMethods::configured( $options ) as $method ) {
			$picked[ $method->id ] = $method;
		}

		// The picked ones in the shop's order, then the rest, card after all of them.
		$ids  = array_unique( array_merge( array_keys( $picked ), CheckoutMethods::ids() ) );
		$ids  = array_merge( array_diff( $ids, array( CheckoutMethods::CARD ) ), array( CheckoutMethods::CARD ) );
		$rows = array();
		foreach ( $ids as $id ) {
			$method = $picked[ $id ] ?? new ChosenMethod( $id );
			$rows[] = array(
				'id'           => $id,
				'name'         => CheckoutMethods::default_label( $id ),
				'picked'       => isset( $picked[ $id ] ),
				'last'         => CheckoutMethods::CARD === $id,
				'label'        => $method->label,
				'icon'         => $method->icon,
				'icon_url'     => CheckoutMethods::icon_url( $id, $method->icon ),
				'default_icon' => CheckoutMethods::default_icon( $id ),
			);
		}

		return View::html(
			'methods-row',
			array(
				'name'  => CheckoutSettings::name( $key ),
				'title' => $title,
				'rows'  => $rows,
			)
		);
	}
}
