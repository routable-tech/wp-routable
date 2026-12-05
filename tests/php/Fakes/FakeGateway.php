<?php
/**
 * A minimal gateway on top of the WC_Payment_Gateway fake (for the stubs' own tests).
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Fakes;

/**
 * ID `fake`, two fields: `enabled` (default `no`) and `title` (default `Pay`).
 */
final class FakeGateway extends \WC_Payment_Gateway {

	public function __construct() {
		$this->id          = 'fake';
		$this->title       = 'Fake';
		$this->supports    = array( 'products', 'refunds' );
		$this->form_fields = array(
			'enabled' => array(
				'type'    => 'checkbox',
				'default' => 'no',
			),
			'title'   => array(
				'type'    => 'text',
				'default' => 'Pay',
			),
		);
	}
}
