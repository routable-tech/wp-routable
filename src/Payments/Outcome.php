<?php
/**
 * What a payment's status means for its order.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

/**
 * Returned by {@see StatusSync} and sent to the confirming page by the status endpoint (as the value).
 */
enum Outcome: string {

	/** `succeeded` (or `requires_capture`, which auto capture moves on): the order is paid. */
	case Approved = 'approved';

	/** `failed`, `canceled`, `expired`: the order is failed, the customer goes back to checkout. */
	case Failed = 'failed';

	/** `requires_action`: the customer must go to `next_action.url` (3-D Secure). */
	case Action = 'action';

	/** `requires_payment_method`, `processing`, or not known yet: keep waiting. */
	case Pending = 'pending';
}
