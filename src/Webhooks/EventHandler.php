<?php
/**
 * Acts on verified webhook events.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Webhooks;

use Routable\Woo\Vendor\Routable\Exception\RoutableException;
use Routable\Woo\Vendor\Routable\Log\LogSanitizer;
use Routable\Woo\Vendor\Routable\Resource\Event;
use Routable\Woo\Api\NotConnectedException;
use Routable\Woo\Payments\OrderBusyException;
use Routable\Woo\Payments\Money;
use Routable\Woo\Payments\OrderMeta;
use Routable\Woo\Payments\Refunds;
use Routable\Woo\Payments\StatusSync;
use Routable\Woo\Plugin;
use Routable\Woo\Support\LogContext;
use Routable\Woo\Support\Logger;

/**
 * Owner: builder 2.
 *
 * An event whose metadata lacks either key, `woo_order_id` or `woo_site`, isn't this plugin's, and one whose `woo_site`
 * isn't this site is another store's on the same account: both are skipped with no look-up and no log
 * ({@see self::skips()}). The exceptions are a refund made elsewhere and a dispute, which have no metadata of ours: they're
 * looked up by their payment, and still skipped silently when no order here was paid by it. With both keys and this site the order
 * comes from `metadata.woo_order_id`, and not locating it is a warning.
 * The plugin only acts when the payment is the order's {@see OrderMeta::PAYMENT_ID} (or one of its cancelled ones) on
 * a Routable order: metadata alone is never trusted.
 * A payment the order never tracked (its create answer was lost) whose metadata names this order and this site
 * (`woo_site`) goes to {@see StatusSync::adopt()}, which checks the retrieved payment's metadata again.
 * Drops event IDs already in {@see OrderMeta::HANDLED_EVENTS} (the last 50). The event's object is a snapshot and
 * events come in any order, so the latest state is fetched: `payment.*` → {@see StatusSync::sync()};
 * `payment.late_payment` also adds a note; `refund.*` → {@see Refunds::sync()}; `dispute.*` adds a note to the order, and changes nothing else; other types are
 * ignored. An event whose change throws (the API didn't answer,
 * or {@see OrderBusyException}: an approval left undone) isn't marked handled, so its redelivery runs it again.
 */
final class EventHandler {

	/** Event IDs kept per order for dedupe. */
	private const HANDLED_KEPT = 50;

	/**
	 * Builds it.
	 *
	 * @param StatusSync $status  Applies payment outcomes.
	 * @param Refunds    $refunds Applies refund outcomes.
	 * @param Logger     $logger  The logger.
	 */
	public function __construct(
		private readonly StatusSync $status,
		private readonly Refunds $refunds,
		private readonly Logger $logger,
	) {}

	/**
	 * Whether an event isn't for this store, so nothing is done or logged for it: its metadata names another site, or
	 * lacks either key and it isn't a refund of a payment that paid an order here.
	 *
	 * @param Event $event The event.
	 */
	public function skips( Event $event ): bool {
		$object = $event->dataObject;
		// No object (an event over 30 days old read from the API; webhooks always carry it): nothing names an order.
		if ( null === $object ) {
			return true;
		}
		if ( self::names_an_order( $object ) ) {
			return self::of_another_site( $object );
		}
		if ( ! in_array( strstr( $event->type, '.', true ), array( 'refund', 'dispute' ), true ) ) {
			return true;
		}

		return null === $this->order_by_payment( is_string( $object['payment_id'] ?? null ) ? $object['payment_id'] : '' );
	}

	/**
	 * Handles one verified event.
	 *
	 * @param Event $event The event.
	 * @throws RoutableException     The API didn't answer: the event isn't marked handled, so a retry runs it again.
	 * @throws NotConnectedException No saved connection.
	 * @throws OrderBusyException    An approval was left undone: not marked handled, so a retry runs it again.
	 */
	public function handle( Event $event ): void {
		$object = $event->dataObject;
		if ( null === $object ) {
			return;
		}
		$id    = is_string( $object['id'] ?? null ) ? $object['id'] : '';
		$kind  = strstr( $event->type, '.', true );
		$named = self::names_an_order( $object );
		if ( ( ! $named && ! in_array( $kind, array( 'refund', 'dispute' ), true ) ) || ( $named && self::of_another_site( $object ) ) ) {
			return;
		}
		if ( '' === $id || ! in_array( $kind, array( 'payment', 'refund', 'dispute' ), true ) ) {
			$this->logger->info(
				'Webhook event ignored.',
				array(
					'event_id' => $event->id,
					'type'     => $event->type,
				)
			);
			$this->log_outcome( $event, 'ignored', 'other_type' );

			return;
		}

		$payment_id = 'payment' === $kind ? $id : ( is_string( $object['payment_id'] ?? null ) ? $object['payment_id'] : '' );
		$order      = $this->order_of( $object, $payment_id );
		$untracked  = null === $order && 'payment' === $kind ? $this->untracked_order_of( $object, $payment_id ) : null;
		if ( null !== $untracked ) {
			$this->apply_once(
				$event,
				$untracked,
				function () use ( $untracked, $payment_id ): string {
					$this->status->adopt( $untracked, $payment_id );

					return $this->status->left_alone();
				}
			);

			return;
		}
		if ( null === $order ) {
			if ( ! $named ) {
				return;
			}
			$order_id = self::named_order_id( $object );
			$this->logger->warning(
				'Webhook event names an order that could not be found.',
				( $order_id > 0 ? array( 'order_id' => $order_id ) : array() ) + self::summary( $event )
			);
			$this->log_outcome( $event, 'ignored', 'no_order' );

			return;
		}

		$this->apply_once(
			$event,
			$order,
			function () use ( $event, $kind, $order, $payment_id, $id ): string {
				if ( 'refund' === $kind ) {
					return $this->refunds->sync( $order, $id );
				}
				if ( 'dispute' === $kind ) {
					return self::note_dispute( $event, $order );
				}
				$this->status->sync( $order, $payment_id );
				if ( 'payment.late_payment' === $event->type ) {
					return self::note_late_payment( $event, $order, $payment_id );
				}

				return $this->status->left_alone();
			}
		);
	}

	/**
	 * Notes money that reached a payment after it was closed (`payment.late_payment`): it's not part of the payment, so
	 * the order stays as it is and the merchant decides. Sent once per attempt.
	 *
	 * @param Event     $event      The event.
	 * @param \WC_Order $order      Its order.
	 * @param string    $payment_id `pay_…`.
	 * @return string Why it was left alone: never, it's always noted.
	 */
	private static function note_late_payment( Event $event, \WC_Order $order, string $payment_id ): string {
		$object   = $event->dataObject ?? array();
		$last     = null;
		$attempts = is_array( $object['attempts'] ?? null ) ? $object['attempts'] : array();
		foreach ( $attempts as $attempt ) {
			$late = is_array( $attempt ) && is_array( $attempt['late_payment'] ?? null ) ? $attempt['late_payment'] : null;
			if ( null !== $late && ( null === $last || (string) ( $late['received_at'] ?? '' ) >= (string) ( $last['received_at'] ?? '' ) ) ) {
				$last = $late;
			}
		}
		$amount   = $last['amount_received'] ?? null;
		$currency = is_string( $object['currency'] ?? null ) ? $object['currency'] : '';
		if ( is_int( $amount ) && '' !== $currency ) {
			/* translators: 1: the payment ID, pay_…; 2: the amount and currency. */
			$order->add_order_note( sprintf( __( 'Routable payment %1$s received %2$s after it was closed. This order is unchanged: ship it or refund the money with your payment provider.', 'wp-routable' ), $payment_id, Money::from_minor( $amount, $currency ) . ' ' . $currency ) );
		} else {
			/* translators: %s: the payment ID, pay_…. */
			$order->add_order_note( sprintf( __( 'Routable payment %s received money after it was closed. This order is unchanged: ship it or refund the money with your payment provider.', 'wp-routable' ), $payment_id ) );
		}

		return '';
	}

	/**
	 * Adds a dispute's stage to its order as a note. The order's status stays: the merchant answers in the acquirer's
	 * own dashboard.
	 *
	 * @param Event     $event The event.
	 * @param \WC_Order $order Its order.
	 * @return string Why it was left alone, empty when it was applied.
	 */
	private static function note_dispute( Event $event, \WC_Order $order ): string {
		$notes = array(
			'dispute.opened' => __( 'A dispute was opened on this payment. Respond in your acquirer\'s dashboard.', 'wp-routable' ),
			'dispute.won'    => __( 'The dispute on this payment was won.', 'wp-routable' ),
			'dispute.lost'   => __( 'The dispute on this payment was lost.', 'wp-routable' ),
		);
		if ( ! isset( $notes[ $event->type ] ) ) {
			return 'other_type';
		}
		$order->add_order_note( $notes[ $event->type ] );

		return '';
	}

	/**
	 * Runs an event's change once per order: dropped when its ID was handled already, marked handled after, also when
	 * the change left it alone (the log says so).
	 *
	 * @param Event     $event  The event.
	 * @param \WC_Order $order  Its order.
	 * @param callable  $change What it does; answers why it left the event alone, empty when it was applied.
	 * @phpstan-param callable(): string $change
	 * @throws RoutableException     The API didn't answer: the event isn't marked handled, so a retry runs it again.
	 * @throws NotConnectedException No saved connection.
	 * @throws OrderBusyException    An approval was left undone: not marked handled, so a retry runs it again.
	 */
	private function apply_once( Event $event, \WC_Order $order, callable $change ): void {
		$handled = self::handled( $order );
		$ids     = array( 'order_id' => $order->get_id() );
		if ( in_array( $event->id, $handled, true ) ) {
			$this->log_outcome( $event, 'ignored', 'duplicate', $ids );

			return;
		}

		$reason = LogContext::with( $ids, $change );

		$handled[] = $event->id;
		$order->update_meta_data( OrderMeta::HANDLED_EVENTS, implode( ',', array_slice( $handled, -self::HANDLED_KEPT ) ) );
		$order->save();
		$outcome = '' === $reason ? 'applied' : 'ignored';
		$this->logger->info(
			'Webhook event ' . $outcome . '.',
			array(
				'event_id' => $event->id,
				'type'     => $event->type,
				'order_id' => $order->get_id(),
			)
		);
		$this->log_outcome( $event, $outcome, $reason, $ids );
	}

	/**
	 * An event as the log may show it: its ID, type, payment and refund, each only if it looks harmless. Never the
	 * rest of the event.
	 *
	 * @param Event $event The event.
	 * @return array<string, string>
	 */
	public static function summary( Event $event ): array {
		$object = $event->dataObject;
		$id     = is_string( $object['id'] ?? null ) ? $object['id'] : null;
		$kind   = strstr( $event->type, '.', true );
		$fields = array(
			'event_id'   => $event->id,
			'type'       => $event->type,
			'payment_id' => 'payment' === $kind ? $id : ( is_string( $object['payment_id'] ?? null ) ? $object['payment_id'] : null ),
			'refund_id'  => 'refund' === $kind ? $id : null,
		);

		return array_map(
			static fn ( string $value ): string => (string) LogSanitizer::text( $value ),
			array_filter( $fields, static fn ( ?string $value ): bool => null !== $value && '' !== $value )
		);
	}

	/**
	 * The delivery's last line in the webhook log.
	 *
	 * @param Event                $event   The event.
	 * @param string               $outcome `applied` or `ignored`.
	 * @param string               $reason  Why, when it wasn't applied.
	 * @param array<string, mixed> $ids     What else is known.
	 */
	private function log_outcome( Event $event, string $outcome, string $reason, array $ids = array() ): void {
		$fields = array(
			'event'   => 'webhook_outcome',
			'outcome' => $outcome,
		);
		if ( '' !== $reason ) {
			$fields['reason'] = $reason;
		}
		$this->logger->webhook( 'Webhook event ' . $outcome . '.', $fields + $ids + self::summary( $event ) );
	}

	/**
	 * The Routable order a payment belongs to.
	 *
	 * @param array<mixed> $data       The event's object.
	 * @param string       $payment_id `pay_…`.
	 */
	private function order_of( array $data, string $payment_id ): ?\WC_Order {
		if ( '' === $payment_id ) {
			return null;
		}
		if ( ! self::names_an_order( $data ) ) {
			return $this->order_by_payment( $payment_id );
		}

		$order_id = self::named_order_id( $data );
		$found    = $order_id > 0 ? wc_get_order( $order_id ) : null;

		return $found instanceof \WC_Order && self::paid_with( $found, $payment_id ) ? $found : null;
	}

	/**
	 * The Routable order a refund made elsewhere belongs to: the one paid by its payment.
	 *
	 * @param string $payment_id `pay_…`.
	 */
	private function order_by_payment( string $payment_id ): ?\WC_Order {
		if ( '' === $payment_id ) {
			return null;
		}
		// By the payment alone: the order's gateway is Routable's or a method's (Plugin::is_gateway()), which a query
		// can't name all of. Another plugin's order with the same transaction ID is never ours (paid_with()).
		$found = wc_get_orders(
			array(
				'transaction_id' => $payment_id,
				'limit'          => 5,
			)
		);
		foreach ( is_array( $found ) ? $found : array() as $order ) {
			if ( $order instanceof \WC_Order && self::paid_with( $order, $payment_id ) ) {
				return $order;
			}
		}

		return null;
	}

	/**
	 * Whether this is a Routable order and the payment is its own.
	 *
	 * @param \WC_Order $order      The order.
	 * @param string    $payment_id `pay_…`.
	 */
	private static function paid_with( \WC_Order $order, string $payment_id ): bool {
		return Plugin::is_gateway( $order->get_payment_method() ) && StatusSync::belongs( $order, $payment_id );
	}

	/**
	 * Whether the object's metadata has both keys this plugin sets. Only the keys: the values are checked later.
	 *
	 * @param array<mixed> $data The event's object.
	 */
	private static function names_an_order( array $data ): bool {
		$metadata = $data['metadata'] ?? null;

		return is_array( $metadata ) && array_key_exists( 'woo_order_id', $metadata ) && array_key_exists( 'woo_site', $metadata );
	}

	/**
	 * Whether the object's `metadata.woo_site` isn't this site.
	 *
	 * @param array<mixed> $data The event's object, naming an order.
	 */
	private static function of_another_site( array $data ): bool {
		return StatusSync::site() !== $data['metadata']['woo_site'];
	}

	/**
	 * The order ID in the object's metadata, 0 when it isn't one.
	 *
	 * @param array<mixed> $data The event's object.
	 */
	private static function named_order_id( array $data ): int {
		$metadata = is_array( $data['metadata'] ?? null ) ? $data['metadata'] : array();

		return is_string( $metadata['woo_order_id'] ?? null ) && ctype_digit( $metadata['woo_order_id'] ) ? (int) $metadata['woo_order_id'] : 0;
	}

	/**
	 * The Routable order of a payment it never tracked: the event's snapshot says it was made for this order on
	 * this site. {@see StatusSync::adopt()} checks that again on the payment retrieved before anything changes.
	 *
	 * @param array<mixed> $data       The event's object.
	 * @param string       $payment_id `pay_…`.
	 */
	private function untracked_order_of( array $data, string $payment_id ): ?\WC_Order {
		$metadata = is_array( $data['metadata'] ?? null ) ? $data['metadata'] : array();
		$order_id = self::named_order_id( $data );
		if ( '' === $payment_id || $order_id < 1 ) {
			return null;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! Plugin::is_gateway( $order->get_payment_method() ) || ! StatusSync::made_for( $order, $metadata ) ) {
			return null;
		}

		return $order;
	}

	/**
	 * The order's handled event IDs, oldest first.
	 *
	 * @param \WC_Order $order The order.
	 * @return list<string>
	 */
	private static function handled( \WC_Order $order ): array {
		$list = (string) $order->get_meta( OrderMeta::HANDLED_EVENTS );

		return '' === $list ? array() : array_values( array_filter( explode( ',', $list ) ) );
	}
}
