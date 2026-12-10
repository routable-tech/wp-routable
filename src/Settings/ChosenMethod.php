<?php
/**
 * A payment method the shop shows at checkout.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Settings;

/**
 * - `id`: a {@see Method}'s.
 * - `label`: the shop's own name for it; '' for the method's.
 * - `icon`: the shop's own icon, an image in its media library; 0 for the method's.
 */
final class ChosenMethod {

	/**
	 * Builds one.
	 *
	 * @param string $id    The method.
	 * @param string $label The shop's name for it.
	 * @param int    $icon  The shop's icon (an attachment ID).
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $label = '',
		public readonly int $icon = 0,
	) {}
}
