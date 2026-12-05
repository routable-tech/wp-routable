<?php
/**
 * An order whose status couldn't be changed yet.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

/**
 * Thrown by {@see StatusSync::sync()} and {@see StatusSync::adopt()} when an approval wasn't applied: another request
 * held the order's status lock, or the order's current payment changed meanwhile. The webhook isn't marked handled
 * and is answered with a retryable status, so Routable delivers it again.
 */
final class OrderBusyException extends \RuntimeException {

	/**
	 * Builds it.
	 */
	public function __construct() {
		parent::__construct( 'The order is being updated by another request.' );
	}
}
