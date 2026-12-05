<?php
/**
 * WooCommerce refunds to Routable refunds, and back.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

use Routable\Woo\Vendor\Routable\Enum\RefundStatus;
use Routable\Woo\Vendor\Routable\Exception\ApiException;
use Routable\Woo\Vendor\Routable\Exception\RoutableException;
use Routable\Woo\Vendor\Routable\Resource\Refund;
use Routable\Woo\Api\ClientFactory;
use Routable\Woo\Api\NotConnectedException;
use Routable\Woo\Settings\Options;
use Routable\Woo\Support\LogContext;
use Routable\Woo\Support\Logger;

/**
 * Owner: builder 2.
 *
 * `POST /v1/refunds` for the order's approved payment (`payment_id`), amount in minor units, the merchant's free
 * text reason in metadata `woo_reason` (the API's `reason` is an enum, left out), key
 * `woo-{install_id}-{order_id}-refund-{wc_refund_id}` (the WC_Order_Refund WooCommerce just made: the newest one
 * without a Routable ID). Refunds finish later: the order gets a note now, and another when `refund.succeeded` /
 * `refund.failed` arrives ({@see self::apply()}). The `re_…` ID is saved on the WC_Order_Refund
 * ({@see OrderMeta::REFUND_ID}). A refund made outside WooCommerce (the Routable dashboard, say) is recorded on its
 * order from its `refund.succeeded` webhook ({@see self::sync()}): the refunded amount, and Refunded when nothing's left.
 */
final class Refunds {

	/** The API's limit on a metadata value. */
	private const MAX_REASON = 500;

	/** How long the status lock holds if never released: a refund record and WooCommerce's refund email. */
	private const RECORD_LOCK_TTL = 60;

	/**
	 * Builds it.
	 *
	 * @param ClientFactory $clients SDK clients.
	 * @param Options       $options The settings (the install ID in the key).
	 * @param OrderLock     $locks   The order's status lock, for recording a refund made outside WooCommerce.
	 * @param Logger        $logger  The logger.
	 */
	public function __construct(
		private readonly ClientFactory $clients,
		private readonly Options $options,
		private readonly OrderLock $locks,
		private readonly Logger $logger,
	) {}

	/**
	 * From {@see \Routable\Woo\Gateway\Gateway::process_refund()}.
	 *
	 * @param \WC_Order  $order  The order.
	 * @param float|null $amount WooCommerce's amount; null for the rest of the payment.
	 * @param string     $reason The merchant's reason.
	 * @return true|\WP_Error An error's message is shown to the merchant.
	 */
	public function refund( \WC_Order $order, ?float $amount, string $reason ): bool|\WP_Error {
		$payment_id = (string) $order->get_meta( OrderMeta::PAYMENT_ID );
		if ( '' === $payment_id ) {
			return self::error( __( 'This order has no Routable payment to refund.', 'wp-routable' ) );
		}

		$currency = strtoupper( (string) $order->get_currency() );
		$params   = array( 'payment_id' => $payment_id );
		if ( null !== $amount ) {
			$minor = Money::to_minor( $amount, $currency );
			if ( $minor < 1 ) {
				return self::error( __( 'Enter an amount to refund.', 'wp-routable' ) );
			}
			$params['amount'] = $minor;
		}

		$wc_refund = self::unsent_refund( $order );
		$metadata  = array(
			'woo_order_id' => (string) $order->get_id(),
			'woo_site'     => StatusSync::site(),
		);
		if ( null !== $wc_refund ) {
			$metadata['woo_refund_id'] = (string) $wc_refund->get_id();
		}
		$reason = trim( wp_strip_all_tags( $reason ) );
		if ( '' !== $reason ) {
			$metadata['woo_reason'] = mb_substr( $reason, 0, self::MAX_REASON );
		}
		$params['metadata'] = $metadata;
		$key                = null === $wc_refund ? null : Idempotency::PREFIX . '-' . $this->options->ensure_install_id()->install_id() . '-' . $order->get_id() . '-refund-' . $wc_refund->get_id();

		try {
			$refund = LogContext::with(
				array(
					'order_id'   => $order->get_id(),
					'payment_id' => $payment_id,
				),
				fn (): Refund => $this->clients->client()->refunds->create( $params, $key )
			);
		} catch ( NotConnectedException $e ) {
			return self::error( __( 'Connect your Routable account first.', 'wp-routable' ) );
		} catch ( RoutableException $e ) {
			return $this->api_error( $order, $e );
		}

		if ( null !== $wc_refund ) {
			$wc_refund->update_meta_data( OrderMeta::REFUND_ID, $refund->id );
			$wc_refund->save();
		}
		$this->logger->info(
			'Refund requested.',
			array(
				'order_id'   => $order->get_id(),
				'payment_id' => $payment_id,
				'refund_id'  => $refund->id,
			)
		);
		$this->apply( $order, $refund );

		return true;
	}

	/**
	 * From a verified `refund.*` webhook, or a refund just made: notes the result on the order once per status,
	 * saves the status on its WC_Order_Refund.
	 *
	 * @param \WC_Order $order  The refund's order.
	 * @param Refund    $refund The refund.
	 */
	public function apply( \WC_Order $order, Refund $refund ): void {
		$wc_refund = self::woo_refund_of( $order, $refund );
		$amount    = Money::from_minor( $refund->amount, $refund->currency ) . ' ' . $refund->currency;

		if ( null === $wc_refund ) {
			if ( RefundStatus::Succeeded === $refund->status ) {
				/* translators: 1: the refund ID, re_…; 2: its amount and currency. */
				$order->add_order_note( sprintf( __( 'Routable refund %1$s of %2$s was made outside WooCommerce.', 'wp-routable' ), $refund->id, $amount ) );
				$order->save();
			}

			return;
		}
		if ( $refund->status->value === (string) $wc_refund->get_meta( OrderMeta::REFUND_STATUS ) ) {
			return;
		}

		$wc_refund->update_meta_data( OrderMeta::REFUND_STATUS, $refund->status->value );
		$wc_refund->save();
		$note = match ( $refund->status ) {
			/* translators: 1: the refund ID, re_…; 2: its amount and currency. */
			RefundStatus::Pending   => sprintf( __( 'Routable refund %1$s of %2$s requested.', 'wp-routable' ), $refund->id, $amount ),
			/* translators: 1: the refund ID, re_…; 2: its amount and currency. */
			RefundStatus::Succeeded => sprintf( __( 'Routable refund %1$s of %2$s succeeded.', 'wp-routable' ), $refund->id, $amount ),
			/* translators: 1: the refund ID, re_…; 2: its amount and currency; 3: why, a code. */
			RefundStatus::Failed    => sprintf( __( 'Routable refund %1$s of %2$s failed (%3$s). The money was not returned.', 'wp-routable' ), $refund->id, $amount, $refund->failureCode->value ?? 'unknown' ),
			default                 => '',
		};
		if ( '' !== $note ) {
			$order->add_order_note( $note );
			$order->save();
		}
		if ( RefundStatus::Failed === $refund->status ) {
			$this->logger->warning(
				'Refund failed.',
				array(
					'order_id'  => $order->get_id(),
					'refund_id' => $refund->id,
					'code'      => $refund->failureCode->value ?? 'unknown',
				)
			);
		}
	}

	/**
	 * Retrieves a refund of the order's payment and applies it: for webhooks, which carry a snapshot.
	 *
	 * @param \WC_Order $order     The order.
	 * @param string    $refund_id `re_…`.
	 * @return string Why it was left alone, for the webhook log; empty when it was applied.
	 * @throws RoutableException     The API didn't answer (the webhook is retried).
	 * @throws NotConnectedException No saved connection.
	 */
	public function sync( \WC_Order $order, string $refund_id ): string {
		$refund = LogContext::with(
			array(
				'order_id'  => $order->get_id(),
				'refund_id' => $refund_id,
			),
			fn (): Refund => $this->clients->client()->refunds->retrieve( $refund_id )
		);
		if ( $refund->paymentId !== (string) $order->get_meta( OrderMeta::PAYMENT_ID ) ) {
			$this->logger->warning(
				'Refund ignored: not this order\'s payment.',
				array(
					'order_id'  => $order->get_id(),
					'refund_id' => $refund->id,
				)
			);

			return 'not_this_order';
		}
		if ( RefundStatus::Succeeded === $refund->status && null === self::woo_refund_of( $order, $refund ) ) {
			$this->record_outside( $order, $refund );

			return '';
		}
		$this->apply( $order, $refund );

		return '';
	}

	/**
	 * Records a refund made outside WooCommerce on its order, under the status lock, after reading the order again.
	 * WooCommerce takes the amount off what's left, and an order with nothing left becomes Refunded. Never sent back to
	 * Routable, and stock is left alone. One WooCommerce refuses (more than is left, say) is only noted.
	 *
	 * @param \WC_Order $order  The order.
	 * @param Refund    $refund The refund, succeeded.
	 * @throws OrderBusyException Another request is changing the order (the webhook is retried).
	 */
	private function record_outside( \WC_Order $order, Refund $refund ): void {
		$order_id = (int) $order->get_id();
		if ( ! $this->locks->acquire( $order_id, self::RECORD_LOCK_TTL, OrderLock::STATUS ) ) {
			throw new OrderBusyException();
		}

		try {
			$stored = wc_get_order( $order_id );
			$latest = $stored instanceof \WC_Order ? $stored : $order;
			if ( null !== self::woo_refund_of( $latest, $refund ) ) {
				return;
			}

			$amount   = Money::from_minor( $refund->amount, $refund->currency );
			$recorded = strtoupper( (string) $latest->get_currency() ) === strtoupper( $refund->currency )
				? wc_create_refund(
					array(
						'amount'         => $amount,
						'reason'         => self::outside_reason( $refund->id ),
						'order_id'       => $order_id,
						'refund_payment' => false,
						'restock_items'  => false,
					)
				)
				: null;
			$ids      = array(
				'order_id'  => $order_id,
				'refund_id' => $refund->id,
			);
			$shown    = $amount . ' ' . $refund->currency;

			if ( ! $recorded instanceof \WC_Order_Refund ) {
				/* translators: 1: the refund ID, re_…; 2: its amount and currency. */
				$latest->add_order_note( sprintf( __( 'Routable refund %1$s of %2$s was made outside WooCommerce and was not recorded on this order. Check its refunded amount.', 'wp-routable' ), $refund->id, $shown ) );
				$this->logger->warning( 'Refund made outside WooCommerce not recorded.', $ids );

				return;
			}

			$recorded->update_meta_data( OrderMeta::REFUND_ID, $refund->id );
			$recorded->update_meta_data( OrderMeta::REFUND_STATUS, $refund->status->value );
			$recorded->save();
			/* translators: 1: the refund ID, re_…; 2: its amount and currency. */
			$latest->add_order_note( sprintf( __( 'Routable refund %1$s of %2$s was made outside WooCommerce.', 'wp-routable' ), $refund->id, $shown ) );
			$this->logger->info( 'Refund made outside WooCommerce recorded.', $ids );
		} finally {
			$this->locks->release( $order_id, OrderLock::STATUS );
		}
	}

	/**
	 * The reason on a WooCommerce refund recorded from a refund made outside it. Fixed, not translated: it's how
	 * {@see self::refund_by_reason()} knows one already recorded.
	 *
	 * @param string $refund_id `re_…`.
	 */
	private static function outside_reason( string $refund_id ): string {
		return 'Routable refund ' . $refund_id;
	}

	/**
	 * The WooCommerce refund of a Routable one, if any.
	 *
	 * @param \WC_Order $order  The order.
	 * @param Refund    $refund The refund.
	 */
	private static function woo_refund_of( \WC_Order $order, Refund $refund ): ?\WC_Order_Refund {
		return self::refund_by_id( $order, $refund->id ) ?? self::refund_by_metadata( $order, $refund ) ?? self::refund_by_reason( $order, $refund->id );
	}

	/**
	 * The WooCommerce refund recorded for a refund made outside it whose request ended before saving the ID. It's
	 * saved on it now.
	 *
	 * @param \WC_Order $order     The order.
	 * @param string    $refund_id `re_…`.
	 */
	private static function refund_by_reason( \WC_Order $order, string $refund_id ): ?\WC_Order_Refund {
		foreach ( $order->get_refunds() as $wc_refund ) {
			if ( self::outside_reason( $refund_id ) === $wc_refund->get_reason() && '' === (string) $wc_refund->get_meta( OrderMeta::REFUND_ID ) ) {
				$wc_refund->update_meta_data( OrderMeta::REFUND_ID, $refund_id );
				$wc_refund->save();

				return $wc_refund;
			}
		}

		return null;
	}

	/**
	 * The WooCommerce refund just made: the newest without a Routable ID.
	 *
	 * @param \WC_Order $order The order.
	 */
	private static function unsent_refund( \WC_Order $order ): ?\WC_Order_Refund {
		$newest = null;
		foreach ( $order->get_refunds() as $wc_refund ) {
			if ( '' !== (string) $wc_refund->get_meta( OrderMeta::REFUND_ID ) ) {
				continue;
			}
			if ( null === $newest || $wc_refund->get_id() > $newest->get_id() ) {
				$newest = $wc_refund;
			}
		}

		return $newest;
	}

	/**
	 * The WooCommerce refund of a Routable one.
	 *
	 * @param \WC_Order $order     The order.
	 * @param string    $refund_id `re_…`.
	 */
	private static function refund_by_id( \WC_Order $order, string $refund_id ): ?\WC_Order_Refund {
		foreach ( $order->get_refunds() as $wc_refund ) {
			if ( (string) $wc_refund->get_meta( OrderMeta::REFUND_ID ) === $refund_id ) {
				return $wc_refund;
			}
		}

		return null;
	}

	/**
	 * The WooCommerce refund a refund made here names in its metadata (`woo_refund_id`, set at create), for a webhook
	 * that arrives before {@see self::refund()} saved the `re_…` ID: only one of this order's refunds that has no
	 * other Routable ID. Its ID is saved on it now.
	 *
	 * @param \WC_Order $order  The order.
	 * @param Refund    $refund The refund.
	 */
	private static function refund_by_metadata( \WC_Order $order, Refund $refund ): ?\WC_Order_Refund {
		$order_id  = $refund->metadata['woo_order_id'] ?? '';
		$refund_id = $refund->metadata['woo_refund_id'] ?? '';
		if ( (string) $order->get_id() !== $order_id || '' === $refund_id ) {
			return null;
		}
		foreach ( $order->get_refunds() as $wc_refund ) {
			if ( (string) $wc_refund->get_id() === $refund_id && '' === (string) $wc_refund->get_meta( OrderMeta::REFUND_ID ) ) {
				$wc_refund->update_meta_data( OrderMeta::REFUND_ID, $refund->id );
				$wc_refund->save();

				return $wc_refund;
			}
		}

		return null;
	}

	/**
	 * Logs an API failure and makes the merchant's message.
	 *
	 * @param \WC_Order         $order The order.
	 * @param RoutableException $e     The failure.
	 */
	private function api_error( \WC_Order $order, RoutableException $e ): \WP_Error {
		$code    = $e instanceof ApiException ? (string) $e->errorCode : '';
		$context = array(
			'order_id' => $order->get_id(),
			'code'     => '' === $code ? get_class( $e ) : $code,
		);
		if ( $e instanceof ApiException ) {
			$context['http_status'] = $e->httpStatus;
			$context['request_id']  = (string) $e->requestId;
		}
		$this->logger->error( 'Refund not sent.', $context );

		if ( 'amount_too_large' === $code ) {
			$left = $this->left_to_refund( (string) $order->get_meta( OrderMeta::PAYMENT_ID ) );
			if ( null !== $left && $left[0] < 1 ) {
				return self::error( __( 'Nothing is left to refund on this payment.', 'wp-routable' ) );
			}
			if ( null !== $left ) {
				/* translators: %s: the amount left to refund and its currency, e.g. 19.99 EUR. */
				return self::error( sprintf( __( 'No more than %s can be refunded on this payment.', 'wp-routable' ), Money::from_minor( $left[0], $left[1] ) . ' ' . $left[1] ) );
			}
		}

		return self::error(
			match ( $code ) {
				'payment_already_refunded' => __( 'Nothing is left to refund on this payment.', 'wp-routable' ),
				'amount_too_large'         => __( 'This amount is more than is left to refund.', 'wp-routable' ),
				'payment_unexpected_state' => __( 'This payment cannot be refunded yet.', 'wp-routable' ),
				default                    => __( 'The refund could not be sent to Routable. Please try again.', 'wp-routable' ),
			}
		);
	}

	/**
	 * What's left to refund on the payment, as the API counts it: captured, less refunded and pending refunds. Null when
	 * it can't be read; it only words an error.
	 *
	 * @param string $payment_id The payment.
	 * @return array{int, string}|null Minor units and currency.
	 */
	private function left_to_refund( string $payment_id ): ?array {
		try {
			$client  = $this->clients->client();
			$payment = $client->payments->retrieve( $payment_id );
			$left    = $payment->amountCaptured - $payment->amountRefunded;
			foreach ( $client->refunds->list(
				array(
					'payment_id' => $payment_id,
					'limit'      => 100,
				)
			)->autoPaging() as $refund ) {
				if ( RefundStatus::Pending === $refund->status ) {
					$left -= $refund->amount;
				}
			}
		} catch ( RoutableException | NotConnectedException $e ) {
			return null;
		}

		return array( max( 0, $left ), $payment->currency );
	}

	/**
	 * A refund error for the merchant.
	 *
	 * @param string $message Translated.
	 */
	private static function error( string $message ): \WP_Error {
		return new \WP_Error( 'routable_refund', $message );
	}
}
