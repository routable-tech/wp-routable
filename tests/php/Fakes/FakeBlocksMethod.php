<?php
/**
 * A minimal Checkout block payment method (for the stubs' own tests).
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Fakes;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Name `fake`, every default of the base class.
 */
final class FakeBlocksMethod extends AbstractPaymentMethodType {

	/**
	 * Name.
	 *
	 * @var string
	 */
	protected $name = 'fake';

	public function initialize(): void {}
}
