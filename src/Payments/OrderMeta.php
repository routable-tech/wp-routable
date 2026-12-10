<?php
/**
 * Order meta keys.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

/**
 * Every meta key the plugin writes, all prefixed `_routable_` (hidden from the custom fields box). Always through
 * the order object (`$order->get_meta()` / `update_meta_data()` / `save()`), never post meta, so HPOS works.
 */
final class OrderMeta {

	/** The current payment, `pay_…`. Also set as the order's transaction ID. */
	public const PAYMENT_ID = '_routable_payment_id';

	/** The current payment's status as last seen (the API's value, e.g. `processing`). */
	public const PAYMENT_STATUS = '_routable_payment_status';

	/** The Idempotency-Key the current payment was created with. */
	public const IDEMPOTENCY_KEY = '_routable_idempotency_key';

	/** `amount:currency` the current redirect payment was created for; a change starts a new attempt. */
	public const PAYMENT_FINGERPRINT = '_routable_payment_fingerprint';

	/** Redirect attempt number (int as string), part of the redirect idempotency key; starts at 1. */
	public const ATTEMPT = '_routable_attempt';

	/** `redirect` or `inline`: how the current payment was taken. */
	public const INTEGRATION = '_routable_integration';

	/** What the current hosted payment was made to be paid with (its `payment_method`): a method, `card`, or '' for none. */
	public const METHOD = '_routable_method';

	/**
	 * Where the customer pays the hosted payment: `pay_… https://…`, the payment it's for and its page's link. A customer
	 * back from a payment still open goes there again ({@see PaymentProcessor}). Whoever has the link can pay with it, so
	 * it's never logged, stays out of the orders' REST answers and webhooks, and goes once the payment ends.
	 */
	public const CHECKOUT_URL = '_routable_checkout_url';

	/** `yes` / `no`: the payment's livemode. */
	public const LIVEMODE = '_routable_livemode';

	/**
	 * Earlier payment IDs of this order (comma separated): ones cancelled when a new one started, and ones the order
	 * never tracked (an answer lost) that a verified webhook showed were made for it.
	 */
	public const CANCELED_PAYMENTS = '_routable_canceled_payments';

	/** Payment IDs (comma separated, the last 20) already noted on the order for a refund in the Routable dashboard. */
	public const REFUND_NOTED = '_routable_refund_noted';

	/**
	 * A card fields payment sent but not answered yet: JSON `{key, fingerprint, params}` (the params include the
	 * `otok_…` token, which the key already holds; `fingerprint` is the order's {@see Idempotency::fingerprint()}
	 * when it was sent). Saved before the call, cleared once the API answers. While it's set, the next attempt
	 * replays it with the same key before anything else, so a lost answer is never paid twice.
	 */
	public const PENDING_REQUEST = '_routable_pending_request';

	/**
	 * What the order's hosted payment was made with for `customer`, JSON, or `none` ({@see Customers::pin()}). Sending
	 * the open payment again sends the same, so its idempotency key still answers.
	 */
	public const CUSTOMER_SENT = '_routable_customer_sent';

	/**
	 * The voucher the current payment waits on, as JSON ({@see Voucher}): what the customer pays, to whom and by when,
	 * shown on the order while it waits.
	 */
	public const VOUCHER = '_routable_voucher';

	/** The method the customer is paying the current payment with, as its cards last said (a {@see \Routable\Woo\Settings\Method} ID). */
	public const PAYING_WITH = '_routable_paying_with';

	/** What a partly paid payment had received and still lacked when it was last noted (`pay_…:received/remaining`). */
	public const PARTLY_PAID = '_routable_partly_paid';

	/** Up to 50 most recent event IDs (`evt_…`) applied to this order, comma separated: webhook dedupe. */
	public const HANDLED_EVENTS = '_routable_handled_events';

	/** On a WC_Order_Refund: the Routable refund, `re_…`. */
	public const REFUND_ID = '_routable_refund_id';

	/** On a WC_Order_Refund: the Routable refund's status as last seen. */
	public const REFUND_STATUS = '_routable_refund_status';

	/**
	 * Not instantiable.
	 */
	private function __construct() {}
}
