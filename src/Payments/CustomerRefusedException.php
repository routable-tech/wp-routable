<?php
/**
 * The API refused a card fields payment because of its customer.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

use Routable\Woo\Vendor\Routable\Exception\RoutableException;

/**
 * Tells {@see PaymentProcessor::inline()} to send the payment again with another customer. Never leaves it.
 */
final class CustomerRefusedException extends \RuntimeException {

	/**
	 * Builds it.
	 *
	 * @param RoutableException $refusal The API's refusal.
	 */
	public function __construct( public readonly RoutableException $refusal ) {
		parent::__construct( 'The customer was refused.' );
	}
}
