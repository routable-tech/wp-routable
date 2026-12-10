<?php
/**
 * Applies a payment's status to its order.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

use Routable\Woo\Vendor\Routable\Enum\PaymentStatus;
use Routable\Woo\Vendor\Routable\Exception\ApiException;
use Routable\Woo\Vendor\Routable\Exception\RoutableException;
use Routable\Woo\Vendor\Routable\Resource\Payment;
use Routable\Woo\Api\ClientFactory;
use Routable\Woo\Api\NotConnectedException;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\Method;
use Routable\Woo\Support\LogContext;
use Routable\Woo\Support\Logger;

/**
 * Owner: builder 2.
 *
 * The one place an order's status follows a payment: used by the inline sync answer, the status endpoint, the
 * return page and the webhook handler. Idempotent and safe in any order (webhooks are at least once, unordered):
 * - the order's current payment ({@see OrderMeta::PAYMENT_ID}) moves it; an earlier one of its payments
 *   ({@see OrderMeta::CANCELED_PAYMENTS}) that succeeded anyway pays an unpaid order (the money was taken) and
 *   becomes the current one, the one it replaces listed as earlier (and cancelled while still open); on a paid order
 *   it's noted for the merchant to refund in the Routable dashboard; any other outcome of an earlier payment changes
 *   nothing;
 * - an untracked payment (its create answer lost) is taken as an earlier one by {@see self::adopt()} when the API
 *   says it was made for this order on this site;
 * - a payment only pays an order whose total and currency are its amount and currency now ({@see self::pays()}):
 *   one that succeeded for another total (the order was recalculated or edited after it was made) is listed as
 *   earlier and noted once for the merchant to refund in the Routable dashboard ({@see OrderMeta::REFUND_NOTED}),
 *   and the order stays unpaid with no current payment, so the customer can pay the new total (the return page
 *   and the status poll send them back to pay, {@see self::was_let_go()});
 * - approved: `payment_complete( pay_… )` once (never on an order that's paid or refunded already);
 * - failed: status `failed` with the decline's message as a note, only while the order isn't paid;
 * - both under the {@see OrderLock::STATUS} lock with the order read again first, so the webhook, the status poll
 *   and the return page can't each complete it, and only while the payment is still the stored order's current
 *   one; an approval left undone (lock busy, or the order changed meanwhile) makes {@see self::sync()} and
 *   {@see self::adopt()} throw {@see OrderBusyException}, so the webhook is answered 409 and delivered again;
 * - crypto worth less than the price (`partially_paid`): noted with what arrived and what's left, again when that
 *   changes, and a pending or failed order waits `on-hold` while the customer can pay the rest;
 * - a voucher to pay later ({@see Voucher}, `requires_action` with `next_action.voucher`): kept on the order, which
 *   waits `on-hold` (from pending, or failed when paid again) under the same lock, with a private note of what's paid
 *   to whom and by when. WooCommerce never cancels an on-hold order as unpaid, and takes its stock while it waits; when
 *   the voucher then goes unpaid and the order fails, its stock is put back ({@see self::transition()});
 * - always saves {@see OrderMeta::PAYMENT_STATUS}, the livemode of the current payment and the method its customer
 *   is paying with ({@see OrderMeta::PAYING_WITH}).
 *
 * `requires_capture` waits: the API captures automatic payments right after approval, and a capture that keeps
 * failing ends the payment `failed`, so the order is paid only on `succeeded`.
 */
final class StatusSync {

	/** Longest customer message. */
	private const MAX_MESSAGE = 255;

	/** How long the status lock holds if never released: one order save, far below a request's life. */
	private const STATUS_LOCK_TTL = 30;

	/** The order statuses a voucher puts on hold: waiting for payment. */
	private const HOLDABLE = array( 'pending', 'failed' );

	/** Earlier payment IDs kept per order. */
	private const EARLIER_KEPT = 20;

	/**
	 * Whether an approval was left undone in this call (status lock busy, or the current payment changed).
	 *
	 * @var bool
	 */
	private bool $deferred = false;

	/**
	 * Why the last {@see self::sync()} or {@see self::adopt()} changed nothing; empty when it applied the payment.
	 *
	 * @var string
	 */
	private string $left_alone = '';

	/**
	 * Builds it.
	 *
	 * @param ClientFactory $clients SDK clients.
	 * @param OrderLock     $locks   Per-order locks ({@see OrderLock::STATUS}).
	 * @param Logger        $logger  The logger.
	 */
	public function __construct(
		private readonly ClientFactory $clients,
		private readonly OrderLock $locks,
		private readonly Logger $logger,
	) {}

	/**
	 * Applies a payment the caller already has.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment The payment, from the API or a verified webhook.
	 */
	public function apply( \WC_Order $order, Payment $payment ): Outcome {
		$outcome = self::outcome_on( $order, $payment );
		if ( $payment->id !== (string) $order->get_meta( OrderMeta::PAYMENT_ID ) ) {
			return $this->apply_earlier( $order, $payment, $outcome );
		}
		if ( Outcome::Approved === $outcome && ! self::is_paid( $order ) && ! self::pays( $order, $payment ) ) {
			return $this->let_go( $order, $payment );
		}

		$order->update_meta_data( OrderMeta::PAYMENT_STATUS, self::status_value( $payment ) );
		$order->update_meta_data( OrderMeta::LIVEMODE, $payment->livemode ? 'yes' : 'no' );
		self::keep_paying_with( $order, $payment );
		if ( Outcome::Approved === $outcome || Outcome::Failed === $outcome ) {
			$order->delete_meta_data( OrderMeta::CHECKOUT_URL ); // Nothing left to pay there.
		}

		if ( Outcome::Approved === $outcome && ! self::is_paid( $order ) ) {
			$this->transition( $order, $payment, $outcome );
		} elseif ( Outcome::Failed === $outcome && self::is_paid( $order ) ) {
			$this->logger->warning( 'A payment failed on a paid order; the order is unchanged.', self::context( $order, $payment ) );
		} elseif ( Outcome::Failed === $outcome && ! $order->has_status( 'failed' ) ) {
			$this->transition( $order, $payment, $outcome );
		} elseif ( Outcome::Action === $outcome && ! self::is_paid( $order ) ) {
			$voucher = Voucher::of_payment( $payment );
			if ( null !== $voucher ) {
				$this->hold( $order, $payment, $voucher );
			}
		} elseif ( self::partly_paid( $payment ) && ! self::is_paid( $order ) ) {
			$this->keep_partly( $order, $payment );
		}
		$order->save();

		return $outcome;
	}

	/**
	 * Retrieves a payment the order never tracked (its create answer was lost) and, when the API says it was made
	 * for this order on this site (`metadata.woo_order_id`, `metadata.woo_site`) and it succeeded, applies it as an
	 * earlier payment of the order: it pays an unpaid order, or is noted on a paid one for the merchant to refund.
	 * Anything else changes nothing (logged).
	 *
	 * @param \WC_Order $order      The order its webhook named.
	 * @param string    $payment_id `pay_…`.
	 * @throws RoutableException     The API didn't answer (the webhook is retried).
	 * @throws NotConnectedException No saved connection.
	 * @throws OrderBusyException    An approval was left undone (the webhook is retried).
	 */
	public function adopt( \WC_Order $order, string $payment_id ): Outcome {
		$this->deferred   = false;
		$this->left_alone = '';
		$payment          = $this->retrieve( $order, $payment_id );
		if ( ! self::made_for( $order, $payment->metadata ) ) {
			$this->logger->warning( 'Untracked payment left: the API says it is not this order\'s.', self::context( $order, $payment ) );
			$this->left_alone = 'not_this_order';

			return Outcome::Pending;
		}
		$outcome = self::outcome_of( $payment );
		if ( Outcome::Approved !== $outcome ) {
			$this->logger->info( 'Untracked payment of the order left: it did not succeed.', self::context( $order, $payment ) );
			$this->left_alone = 'not_succeeded';

			return $outcome;
		}

		$this->logger->warning( 'An untracked payment of the order succeeded.', self::context( $order, $payment ) );
		self::list_earlier( $order, $payment->id );

		return $this->settled( $this->apply_earlier( $order, $payment, $outcome ) );
	}

	/**
	 * Whether a payment pays the order: its amount and currency are the order's total and currency now.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment The payment.
	 */
	public static function pays( \WC_Order $order, Payment $payment ): bool {
		try {
			return Idempotency::fingerprint( $order ) === $payment->amount . ':' . strtoupper( $payment->currency );
		} catch ( \InvalidArgumentException $e ) {
			return false;
		}
	}

	/**
	 * An outcome for a webhook: throws when an approval was left undone, so the delivery is retried.
	 *
	 * @param Outcome $outcome What was applied.
	 * @throws OrderBusyException An approval wasn't applied.
	 */
	private function settled( Outcome $outcome ): Outcome {
		if ( $this->deferred ) {
			$this->deferred = false;

			throw new OrderBusyException();
		}

		return $outcome;
	}

	/**
	 * Lets go of the order's current payment that succeeded for another total or currency: it doesn't pay the order
	 * (listed as earlier, noted for a refund), and the order has no current payment, so a new one can be made.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment Its current payment.
	 */
	private function let_go( \WC_Order $order, Payment $payment ): Outcome {
		self::list_earlier( $order, $payment->id );
		$order->delete_meta_data( OrderMeta::PAYMENT_ID );
		$order->delete_meta_data( OrderMeta::PAYMENT_STATUS );
		$this->note_other_total( $order, $payment );

		return Outcome::Pending;
	}

	/**
	 * Whether the payment the customer last made was let go ({@see self::let_go()}): the order is unpaid, has no
	 * current payment, and its latest earlier payment was noted for a refund. Nothing will confirm it, so the return
	 * page and the status poll send the customer to pay again ({@see self::let_go_message()}).
	 *
	 * @param \WC_Order $order The order.
	 */
	public static function was_let_go( \WC_Order $order ): bool {
		if ( self::is_paid( $order ) || '' !== (string) $order->get_meta( OrderMeta::PAYMENT_ID ) ) {
			return false;
		}
		$earlier = self::canceled( $order );
		$last    = end( $earlier );
		$noted   = explode( ',', (string) $order->get_meta( OrderMeta::REFUND_NOTED ) );

		return false !== $last && in_array( $last, $noted, true );
	}

	/**
	 * What the customer is told when their payment was let go.
	 */
	public static function let_go_message(): string {
		return __( 'Your order total changed. Please pay again.', 'wp-routable' );
	}

	/**
	 * Notes a payment that succeeded for another total than the order's, for a refund in the dashboard.
	 *
	 * @param \WC_Order $order   The order (unpaid).
	 * @param Payment   $payment The payment.
	 */
	private function note_other_total( \WC_Order $order, Payment $payment ): void {
		$currency = strtoupper( (string) $order->get_currency() );
		try {
			$total = Money::from_minor( Money::to_minor( $order->get_total(), $currency ), $currency );
		} catch ( \InvalidArgumentException $e ) {
			$total = (string) $order->get_total();
		}
		$this->note_refund(
			$order,
			$payment,
			sprintf(
				/* translators: 1: the payment ID, pay_…; 2: its amount and currency; 3: the order's total and currency. */
				__( 'Routable payment %1$s of %2$s succeeded, but this order\'s total is %3$s, so it was not marked paid. Refund %1$s in your Routable dashboard.', 'wp-routable' ),
				$payment->id,
				Money::from_minor( $payment->amount, $payment->currency ) . ' ' . strtoupper( $payment->currency ),
				$total . ' ' . $currency
			)
		);
		$this->logger->warning( 'A payment succeeded for another total than the order\'s; the order is unpaid.', self::context( $order, $payment ) );
	}

	/**
	 * Adds a refund note once per payment, and saves the order.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment The payment to refund.
	 * @param string    $note    The note.
	 */
	private function note_refund( \WC_Order $order, Payment $payment, string $note ): void {
		$list  = (string) $order->get_meta( OrderMeta::REFUND_NOTED );
		$noted = '' === $list ? array() : explode( ',', $list );
		if ( ! in_array( $payment->id, $noted, true ) ) {
			$noted[] = $payment->id;
			$order->update_meta_data( OrderMeta::REFUND_NOTED, implode( ',', array_slice( $noted, -self::EARLIER_KEPT ) ) );
			$order->add_order_note( $note );
		}
		$order->save();
	}

	/**
	 * Whether a payment's metadata says it was made for this order on this site.
	 *
	 * @param \WC_Order    $order    The order.
	 * @param array<mixed> $metadata The payment's metadata.
	 */
	public static function made_for( \WC_Order $order, array $metadata ): bool {
		return (string) $order->get_id() === ( $metadata['woo_order_id'] ?? null )
			&& self::site() === ( $metadata['woo_site'] ?? null );
	}

	/**
	 * This site, as payments carry it in `metadata.woo_site`.
	 */
	public static function site(): string {
		return mb_substr( home_url( '/' ), 0, 500 );
	}

	/**
	 * Marks the order paid or failed under the status lock, after reading it again: the webhook, the status poll
	 * and the return page can all get here at once, and only the first may note and complete it. Only while the
	 * payment is still the order's current one as stored: a failure of a payment replaced meanwhile changes nothing,
	 * and an approval of one is left for a retry (its webhook again, applied to the order as it is then). When another
	 * request holds the lock, the approval is left the same way (a webhook is retried, {@see self::settled()}).
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment Its current payment.
	 * @param Outcome   $outcome Approved or Failed.
	 */
	private function transition( \WC_Order $order, Payment $payment, Outcome $outcome ): void {
		$order_id = (int) $order->get_id();
		if ( ! $this->locks->acquire( $order_id, self::STATUS_LOCK_TTL, OrderLock::STATUS ) ) {
			$this->deferred = $this->deferred || Outcome::Approved === $outcome;
			$this->logger->info( 'Order status left to the request already applying it.', self::context( $order, $payment ) );

			return;
		}

		try {
			$stored = wc_get_order( $order_id );
			$latest = $stored instanceof \WC_Order ? $stored : $order;
			if ( self::is_paid( $latest ) ) {
				return;
			}
			if ( (string) $latest->get_meta( OrderMeta::PAYMENT_ID ) !== $payment->id || ( Outcome::Approved === $outcome && ! self::pays( $latest, $payment ) ) ) {
				$this->deferred = $this->deferred || Outcome::Approved === $outcome;
				$this->logger->info( 'Order status left: the order changed meanwhile.', self::context( $order, $payment ) );

				return;
			}
			if ( Outcome::Approved === $outcome ) {
				/* translators: %s: the payment ID, pay_…. */
				$order->add_order_note( sprintf( __( 'Routable payment %s approved.', 'wp-routable' ), $payment->id ) );
				$order->payment_complete( $payment->id );
				$this->logger->info( 'Order paid.', self::context( $order, $payment ) );
			} elseif ( ! $latest->has_status( 'failed' ) ) {
				$held = $latest->has_status( 'on-hold' );
				/* translators: 1: the payment ID, pay_…; 2: why it failed. */
				$order->update_status( 'failed', sprintf( __( 'Routable payment %1$s failed: %2$s', 'wp-routable' ), $payment->id, self::message_of( $payment ) ) );
				if ( $held ) {
					// WooCommerce took the stock when the order went on hold, and gives it back only to cancelled or pending orders.
					wc_maybe_increase_stock_levels( $order_id );
				}
				$this->logger->info( 'Order failed.', self::context( $order, $payment ) );
			}
			$order->save();
		} finally {
			$this->locks->release( $order_id, OrderLock::STATUS );
		}
	}

	/**
	 * Keeps the voucher the order's current payment waits on, and puts a pending (or failed) order on hold under the
	 * status lock, after reading it again: only while it's unpaid, still waiting for payment and the payment is still
	 * its current one. An order on hold already only has its voucher brought up to date. When another request holds the
	 * lock, it's left for a retry ({@see self::settled()}).
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment Its current payment.
	 * @param Voucher   $voucher What the payment waits on.
	 */
	private function hold( \WC_Order $order, Payment $payment, Voucher $voucher ): void {
		if ( $order->has_status( 'on-hold' ) ) {
			$voucher->save_on( $order );

			return;
		}
		if ( ! $order->has_status( self::HOLDABLE ) ) {
			return;
		}
		$order_id = (int) $order->get_id();
		if ( ! $this->locks->acquire( $order_id, self::STATUS_LOCK_TTL, OrderLock::STATUS ) ) {
			$this->deferred = true;
			$this->logger->info( 'Order status left to the request already applying it.', self::context( $order, $payment ) );

			return;
		}

		try {
			$stored = wc_get_order( $order_id );
			$latest = $stored instanceof \WC_Order ? $stored : $order;
			if ( self::is_paid( $latest ) || ! $latest->has_status( self::HOLDABLE ) || (string) $latest->get_meta( OrderMeta::PAYMENT_ID ) !== $payment->id ) {
				$this->logger->info( 'Order not put on hold: the order changed meanwhile.', self::context( $order, $payment ) );

				return;
			}
			$voucher->save_on( $order );
			$order->update_status( 'on-hold', self::hold_note( $payment, $voucher ) );
			$this->logger->info( 'Order on hold: the customer pays later with a voucher.', self::context( $order, $payment ) );
		} finally {
			$this->locks->release( $order_id, OrderLock::STATUS );
		}
	}

	/**
	 * Notes what a partly paid payment received and still lacks, whenever that's new or changed, under the status lock
	 * with the order read again. The order's current payment also puts a pending (or failed) order on hold while the
	 * customer can pay the rest; an order in any other status keeps it. An earlier payment of the order changes nothing
	 * but the note. When another request holds the lock, it's left for a retry ({@see self::settled()}).
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment One of its payments, current or earlier.
	 */
	private function keep_partly( \WC_Order $order, Payment $payment ): void {
		$current  = (string) $order->get_meta( OrderMeta::PAYMENT_ID ) === $payment->id;
		$seen     = $payment->id . ':' . (int) ( $payment->raw['amount_received'] ?? 0 ) . '/' . (int) ( $payment->raw['amount_remaining'] ?? 0 );
		$holds    = static fn ( \WC_Order $o ): bool => $current && $o->has_status( self::HOLDABLE );
		$is_known = static fn ( \WC_Order $o ): bool => ! $holds( $o ) && (string) $o->get_meta( OrderMeta::PARTLY_PAID ) === $seen;
		if ( $is_known( $order ) ) {
			return;
		}
		$order_id = (int) $order->get_id();
		if ( ! $this->locks->acquire( $order_id, self::STATUS_LOCK_TTL, OrderLock::STATUS ) ) {
			$this->deferred = true;
			$this->logger->info( 'Order status left to the request already applying it.', self::context( $order, $payment ) );

			return;
		}

		try {
			$stored = wc_get_order( $order_id );
			$latest = $stored instanceof \WC_Order ? $stored : $order;
			$moved  = $current && ( self::is_paid( $latest ) || (string) $latest->get_meta( OrderMeta::PAYMENT_ID ) !== $payment->id );
			if ( $moved || $is_known( $latest ) ) {
				return;
			}
			$order->update_meta_data( OrderMeta::PARTLY_PAID, $seen );
			$note = self::partly_note( $payment, $current );
			if ( $holds( $latest ) ) {
				$order->update_status( 'on-hold', $note );
			} else {
				$order->add_order_note( $note );
			}
			$order->save();
			$this->logger->info( 'Order partly paid in crypto.', self::context( $order, $payment ) );
		} finally {
			$this->locks->release( $order_id, OrderLock::STATUS );
		}
	}

	/**
	 * The private note of an order partly paid in crypto: what arrived, of what, and what's left.
	 *
	 * @param Payment $payment The payment.
	 * @param bool    $current Whether it's the order's current payment, or an earlier one.
	 */
	private static function partly_note( Payment $payment, bool $current ): string {
		$text = static fn ( mixed $minor ): string => Money::from_minor( (int) $minor, $payment->currency ) . ' ' . $payment->currency;
		if ( ! $current ) {
			/* translators: 1: the payment ID, pay_…; 2: the amount received; 3: the payment's amount; each with its currency. */
			return sprintf( __( 'Routable payment %1$s, replaced by another on this order, received %2$s of %3$s in crypto. Settle it with the customer.', 'wp-routable' ), $payment->id, $text( $payment->raw['amount_received'] ?? 0 ), $text( $payment->amount ) );
		}

		/* translators: 1: the payment ID, pay_…; 2: the amount received; 3: the payment's amount; 4: the amount still due; each with its currency. */
		return sprintf( __( 'Routable payment %1$s is partly paid: %2$s of %3$s received, %4$s remaining. The customer can pay the rest in crypto on the payment page for 3 days from the first coins; after that, settle it with them.', 'wp-routable' ), $payment->id, $text( $payment->raw['amount_received'] ?? 0 ), $text( $payment->amount ), $text( $payment->raw['amount_remaining'] ?? 0 ) );
	}

	/**
	 * Whether crypto worth less than the price arrived (`partially_paid`), read from the API's answer so an SDK from
	 * before the status knows it too.
	 *
	 * @param Payment $payment The payment.
	 */
	private static function partly_paid( Payment $payment ): bool {
		return 'partially_paid' === ( $payment->raw['status'] ?? null );
	}

	/**
	 * The payment's status as the API sent it: a status the SDK doesn't know is kept by name, not as `unknown`.
	 *
	 * @param Payment $payment The payment.
	 */
	private static function status_value( Payment $payment ): string {
		$raw = $payment->raw['status'] ?? null;

		return is_string( $raw ) && '' !== $raw ? $raw : $payment->status->value;
	}

	/**
	 * The private note of an order put on hold for a voucher: what the customer pays, to whom and by when. Never the link.
	 *
	 * @param Payment $payment The payment.
	 * @param Voucher $voucher Its voucher.
	 */
	private static function hold_note( Payment $payment, Voucher $voucher ): string {
		$by = $voucher->expires_at->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i' ) . ' UTC';
		if ( '' === $voucher->entity ) {
			/* translators: 1: the payment ID, pay_…; 2: the method, e.g. Multibanco; 3: the reference; 4: the amount and currency; 5: the date and time it can no longer be paid. */
			return sprintf( __( 'Waiting for the customer to pay Routable payment %1$s with %2$s: reference %3$s, %4$s, by %5$s.', 'wp-routable' ), $payment->id, $voucher->method_name(), $voucher->reference, $voucher->amount_text(), $by );
		}

		/* translators: 1: the payment ID, pay_…; 2: the method, e.g. Multibanco; 3: the entity paid; 4: the reference; 5: the amount and currency; 6: the date and time it can no longer be paid. */
		return sprintf( __( 'Waiting for the customer to pay Routable payment %1$s with %2$s: entity %3$s, reference %4$s, %5$s, by %6$s.', 'wp-routable' ), $payment->id, $voucher->method_name(), $voucher->entity, $voucher->reference, $voucher->amount_text(), $by );
	}

	/**
	 * Keeps the method the customer is paying the order's current payment with: its last card's, when that's a method
	 * besides card this plugin knows; none otherwise.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment Its current payment.
	 */
	private static function keep_paying_with( \WC_Order $order, Payment $payment ): void {
		$cards  = $payment->cards;
		$last   = end( $cards );
		$source = false === $last ? '' : $last->source->value;
		if ( CheckoutMethods::CARD !== $source && null !== Method::find( $source ) ) {
			$order->update_meta_data( OrderMeta::PAYING_WITH, $source );
		} else {
			$order->delete_meta_data( OrderMeta::PAYING_WITH );
		}
	}

	/**
	 * GET /v1/payments/{id} for the order's current payment, then {@see self::apply()}. An order already paid
	 * answers Approved without a call; so does a payment last seen failed for good, as Failed.
	 *
	 * @param \WC_Order $order The order.
	 * @return Outcome Pending when the order has no payment or the API didn't answer.
	 */
	public function refresh( \WC_Order $order ): Outcome {
		if ( self::is_paid( $order ) ) {
			return Outcome::Approved;
		}
		$saved = $this->saved_outcome( $order );
		if ( Outcome::Failed === $saved && $order->has_status( 'failed' ) ) {
			return Outcome::Failed;
		}
		$payment = $this->refresh_payment( $order );

		return null === $payment ? Outcome::Pending : self::outcome_on( $order, $payment );
	}

	/**
	 * Like {@see self::refresh()}, handing back the payment read (for `next_action.url` and the decline message).
	 *
	 * @param \WC_Order $order The order.
	 * @return Payment|null Null when the order has no payment, the API didn't answer (logged), or the payment
	 *                      succeeded for another total and was let go ({@see self::let_go()}).
	 */
	public function refresh_payment( \WC_Order $order ): ?Payment {
		$payment_id = (string) $order->get_meta( OrderMeta::PAYMENT_ID );
		if ( '' === $payment_id ) {
			return null;
		}

		try {
			$payment = $this->retrieve( $order, $payment_id );
		} catch ( NotConnectedException $e ) {
			$this->logger->warning( 'Payment not checked: no saved connection.', array( 'order_id' => $order->get_id() ) );

			return null;
		} catch ( RoutableException $e ) {
			$this->logger->warning( 'Payment not checked: the API did not answer.', self::error_context( $order, $payment_id, $e ) );

			return null;
		}
		$this->apply( $order, $payment );

		return $payment->id === (string) $order->get_meta( OrderMeta::PAYMENT_ID ) ? $payment : null;
	}

	/**
	 * Retrieves one of the order's payments (current or cancelled) and applies it: for webhooks, which carry a
	 * snapshot, never the latest state. A payment that isn't the order's changes nothing.
	 *
	 * @param \WC_Order $order      The order.
	 * @param string    $payment_id `pay_…`.
	 * @throws RoutableException     The API didn't answer (the webhook is retried).
	 * @throws NotConnectedException No saved connection.
	 * @throws OrderBusyException    An approval was left undone (the webhook is retried).
	 */
	public function sync( \WC_Order $order, string $payment_id ): Outcome {
		$this->left_alone = '';
		if ( ! self::belongs( $order, $payment_id ) ) {
			$this->left_alone = 'not_this_order';

			return Outcome::Pending;
		}
		$this->deferred = false;

		return $this->settled( $this->apply( $order, $this->retrieve( $order, $payment_id ) ) );
	}

	/**
	 * Why the last {@see self::sync()} or {@see self::adopt()} left the event alone, for the webhook log: the order
	 * stayed as it was. Empty when the payment was applied.
	 */
	public function left_alone(): string {
		return $this->left_alone;
	}

	/**
	 * GET /v1/payments/{id}, its log lines naming the order and payment.
	 *
	 * @param \WC_Order $order      The order.
	 * @param string    $payment_id `pay_…`.
	 * @throws RoutableException     The API didn't answer.
	 * @throws NotConnectedException No saved connection.
	 */
	private function retrieve( \WC_Order $order, string $payment_id ): Payment {
		return LogContext::with(
			array(
				'order_id'   => $order->get_id(),
				'payment_id' => $payment_id,
			),
			fn (): Payment => $this->clients->client()->payments->retrieve( $payment_id )
		);
	}

	/**
	 * What the order's saved state says, without a call.
	 *
	 * @param \WC_Order $order The order.
	 */
	public function saved_outcome( \WC_Order $order ): Outcome {
		if ( self::is_paid( $order ) ) {
			return Outcome::Approved;
		}
		$status = (string) $order->get_meta( OrderMeta::PAYMENT_STATUS );
		if ( '' === $status ) {
			return Outcome::Pending;
		}

		return self::declined_inline( $order, PaymentStatus::fromApi( $status ) ) ? Outcome::Failed : self::outcome_of_status( PaymentStatus::fromApi( $status ) );
	}

	/**
	 * Whether the order's current payment waits for a card: its first, or another after a decline.
	 *
	 * @param \WC_Order $order The order.
	 */
	public static function awaits_card( \WC_Order $order ): bool {
		$status = (string) $order->get_meta( OrderMeta::PAYMENT_STATUS );

		return PaymentStatus::RequiresPaymentMethod->value === $status || PaymentStatus::Declined->value === $status;
	}

	/**
	 * The outcome of a payment on its order. A card fields' decline is a failure the customer is told of here, on the
	 * order's page, though the payment takes the next card; on a hosted payment they are still on its page, so it waits.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment The payment.
	 */
	public static function outcome_on( \WC_Order $order, Payment $payment ): Outcome {
		return self::declined_inline( $order, $payment->status ) ? Outcome::Failed : self::outcome_of( $payment );
	}

	/**
	 * Whether a status is a card fields' decline.
	 *
	 * @param \WC_Order     $order  The order.
	 * @param PaymentStatus $status The status.
	 */
	private static function declined_inline( \WC_Order $order, PaymentStatus $status ): bool {
		return PaymentStatus::Declined === $status && 'inline' === (string) $order->get_meta( OrderMeta::INTEGRATION );
	}

	/**
	 * The outcome a payment status maps to.
	 *
	 * @param Payment $payment The payment.
	 */
	public static function outcome_of( Payment $payment ): Outcome {
		return self::outcome_of_status( $payment->status );
	}

	/**
	 * Why a payment didn't go through, for the customer: the decline's own customer-safe message, else a short
	 * general one. Plain text, at most 255 characters.
	 *
	 * @param Payment $payment The payment.
	 */
	public static function message_of( Payment $payment ): string {
		$message = match ( $payment->status ) {
			PaymentStatus::Expired  => __( 'Your payment session expired. Please try again.', 'wp-routable' ),
			PaymentStatus::Canceled => __( 'Your payment was cancelled. Please try again.', 'wp-routable' ),
			default                 => trim( wp_strip_all_tags( (string) ( $payment->decline->message ?? $payment->failureMessage ?? '' ) ) ),
		};

		return mb_substr( '' === $message ? __( 'Your card was declined. Please try another card.', 'wp-routable' ) : $message, 0, self::MAX_MESSAGE );
	}

	/**
	 * Whether a payment is the order's, current or cancelled.
	 *
	 * @param \WC_Order $order      The order.
	 * @param string    $payment_id `pay_…`.
	 */
	public static function belongs( \WC_Order $order, string $payment_id ): bool {
		if ( '' === $payment_id ) {
			return false;
		}
		if ( (string) $order->get_meta( OrderMeta::PAYMENT_ID ) === $payment_id ) {
			return true;
		}

		return in_array( $payment_id, self::canceled( $order ), true );
	}

	/**
	 * The order's cancelled payments.
	 *
	 * @param \WC_Order $order The order.
	 * @return list<string>
	 */
	public static function canceled( \WC_Order $order ): array {
		$list = (string) $order->get_meta( OrderMeta::CANCELED_PAYMENTS );

		return '' === $list ? array() : array_values( array_filter( explode( ',', $list ) ) );
	}

	/**
	 * An earlier payment of the order (see the class description).
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment The earlier payment.
	 * @param Outcome   $outcome Its outcome.
	 */
	private function apply_earlier( \WC_Order $order, Payment $payment, Outcome $outcome ): Outcome {
		$earlier = in_array( $payment->id, self::canceled( $order ), true );
		if ( $earlier && self::partly_paid( $payment ) ) {
			$this->keep_partly( $order, $payment );

			return $outcome;
		}
		if ( Outcome::Approved !== $outcome || ! $earlier ) {
			$this->left_alone = Outcome::Approved === $outcome ? 'not_this_order' : 'not_succeeded';

			return $outcome;
		}

		if ( self::is_paid( $order ) ) {
			// A WooCommerce refund goes to the order's own payment, so this one is refunded in the dashboard only.
			$this->note_refund(
				$order,
				$payment,
				/* translators: 1: the earlier payment's ID, pay_…; 2: the order's payment ID. */
				sprintf( __( 'Routable payment %1$s also succeeded, but this order is paid by %2$s. Refund %1$s in your Routable dashboard.', 'wp-routable' ), $payment->id, (string) $order->get_meta( OrderMeta::PAYMENT_ID ) )
			);
			$this->logger->warning( 'A second payment succeeded on a paid order.', self::context( $order, $payment ) );

			return $outcome;
		}
		if ( ! self::pays( $order, $payment ) ) {
			// Made for an earlier total or currency (the order was changed since): it never pays this one.
			$this->note_other_total( $order, $payment );

			return Outcome::Pending;
		}

		// The earlier payment takes over: the one it replaces stays listed (and is closed while it's still open),
		// so if it's paid too, it's noted above rather than lost. Saved first: the status change reads it back.
		$previous = (string) $order->get_meta( OrderMeta::PAYMENT_ID );
		if ( '' !== $previous && $previous !== $payment->id ) {
			if ( self::awaits_card( $order ) ) {
				$this->cancel( $order, $previous );
			}
			self::list_earlier( $order, $previous );
		}
		$order->update_meta_data( OrderMeta::PAYMENT_ID, $payment->id );
		$order->save();

		return $this->apply( $order, $payment );
	}

	/**
	 * Adds a payment to the order's earlier ones.
	 *
	 * @param \WC_Order $order      The order.
	 * @param string    $payment_id `pay_…`.
	 */
	public static function list_earlier( \WC_Order $order, string $payment_id ): void {
		$earlier = self::canceled( $order );
		if ( ! in_array( $payment_id, $earlier, true ) ) {
			$earlier[] = $payment_id;
			$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, implode( ',', array_slice( $earlier, -self::EARLIER_KEPT ) ) );
		}
	}

	/**
	 * Cancels a still open payment replaced by an earlier one. A payment that can't be cancelled any more is fine:
	 * whatever it became is applied when it's seen.
	 *
	 * @param \WC_Order $order      The order.
	 * @param string    $payment_id `pay_…`.
	 */
	private function cancel( \WC_Order $order, string $payment_id ): void {
		try {
			LogContext::with(
				array(
					'order_id'   => $order->get_id(),
					'payment_id' => $payment_id,
				),
				fn () => $this->clients->client()->payments->cancel( $payment_id )
			);
		} catch ( NotConnectedException $e ) {
			$this->logger->warning( 'Replaced payment not cancelled: no saved connection.', array( 'order_id' => $order->get_id() ) );
		} catch ( RoutableException $e ) {
			$this->logger->info( 'Replaced payment not cancelled.', self::error_context( $order, $payment_id, $e ) );
		}
	}

	/**
	 * The outcome of a status.
	 *
	 * @param PaymentStatus $status The status.
	 */
	private static function outcome_of_status( PaymentStatus $status ): Outcome {
		return match ( $status ) {
			PaymentStatus::Succeeded, PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded => Outcome::Approved,
			PaymentStatus::Failed, PaymentStatus::Canceled, PaymentStatus::Expired => Outcome::Failed,
			PaymentStatus::RequiresAction => Outcome::Action,
			default => Outcome::Pending,
		};
	}

	/**
	 * Whether the order counts as paid: WooCommerce's paid statuses, or refunded.
	 *
	 * @param \WC_Order $order The order.
	 */
	public static function is_paid( \WC_Order $order ): bool {
		return $order->is_paid() || $order->has_status( 'refunded' );
	}

	/**
	 * Log context of an order and payment.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment The payment.
	 * @return array<string, mixed>
	 */
	private static function context( \WC_Order $order, Payment $payment ): array {
		return array(
			'order_id'   => $order->get_id(),
			'payment_id' => $payment->id,
			'status'     => $payment->status->value,
		);
	}

	/**
	 * Log context of an API failure.
	 *
	 * @param \WC_Order         $order      The order.
	 * @param string            $payment_id `pay_…`.
	 * @param RoutableException $e          The failure.
	 * @return array<string, mixed>
	 */
	private static function error_context( \WC_Order $order, string $payment_id, RoutableException $e ): array {
		$context = array(
			'order_id'   => $order->get_id(),
			'payment_id' => $payment_id,
		);
		if ( $e instanceof ApiException ) {
			$context['http_status'] = $e->httpStatus;
			$context['code']        = (string) $e->errorCode;
			$context['request_id']  = (string) $e->requestId;
		} else {
			$context['error'] = get_class( $e );
		}

		return $context;
	}
}
