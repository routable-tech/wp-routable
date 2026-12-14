<?php
/**
 * Creates the payment for an order.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

use Routable\Woo\Vendor\Routable\Enum\PaymentStatus;
use Routable\Woo\Vendor\Routable\Enum\PayMethod;
use Routable\Woo\Vendor\Routable\Exception\ApiException;
use Routable\Woo\Vendor\Routable\Exception\ConflictException;
use Routable\Woo\Vendor\Routable\Exception\IdempotencyException;
use Routable\Woo\Vendor\Routable\Exception\InvalidRequestException;
use Routable\Woo\Vendor\Routable\Exception\NotFoundException;
use Routable\Woo\Vendor\Routable\Exception\RoutableException;
use Routable\Woo\Vendor\Routable\Resource\Payment;
use Routable\Woo\Vendor\Routable\RoutableClient;
use Routable\Woo\Api\ClientFactory;
use Routable\Woo\Api\NotConnectedException;
use Routable\Woo\Frontend\ReturnPage;
use Routable\Woo\Settings\CheckoutLanguage;
use Routable\Woo\Settings\CheckoutMethods;
use Routable\Woo\Settings\Options;
use Routable\Woo\Support\LogContext;
use Routable\Woo\Support\Logger;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- PaymentException carries plain text; the gateway hands it to wc_add_notice(), which sanitises it.

/**
 * Owner: builder 2.
 *
 * From {@see \Routable\Woo\Gateway\Gateway::process_payment()}, under {@see OrderLock}:
 * 1. Refuses when the order is paid or its current payment is approved, refreshed from the API first. One still in
 *    progress ({@see self::IN_PROGRESS}: the customer pressed Back from PayPal, or from their bank) is gone back to, never
 *    paid next to ({@see self::resume()}), unless it waits on its customer at a method's or bank's page
 *    (`requires_action`) and they picked another way to pay: then it's cancelled where the API still lets it, else
 *    left, listed as earlier either way, and a new payment is made ({@see self::switched()}). If both are paid, the
 *    second is noted on the order, never refunded ({@see StatusSync}).
 * 2. Redirect: `POST /v1/payments` with amount, currency, `return_url` = {@see ReturnPage::url()}, routing profile
 *    and checkout brand when set, items when on and exact ({@see Items}), description, metadata
 *    (`woo_order_id`, `woo_site`); key {@see Idempotency::redirect_key()}. The same key (a replay, the same checkout
 *    URL) while the open payment's total is unchanged; a changed total cancels it first and a finished one is left,
 *    both with the next attempt. A key the API says was used for other params moves to the next attempt once.
 *    Answers `{result: success, redirect: checkout.url}`.
 * 3. Inline: the `otok_…` token (`^otok_[A-Za-z0-9]{24}$`, else a notice), `card_token`, `return_url`,
 *    `sync: true`, routing profile, items, description, metadata; key {@see Idempotency::inline_key()}. An open
 *    hosted payment of the order is cancelled first; a card fields' payment that's `declined` is left open, as the API
 *    puts this card on it and answers the same payment. Then by {@see StatusSync::apply()}: Approved → the thank-you
 *    page; Action → `next_action.url`; Failed → PaymentException with the decline message; Pending →
 *    {@see ReturnPage::url()}.
 * Capture is automatic (the API captures after approval): one call, no capture step here.
 * Saves {@see OrderMeta} before returning.
 *
 * Lost answers (inline): the request is saved on the order ({@see OrderMeta::PENDING_REQUEST}, with the order's
 * fingerprint) before it's sent and cleared once the API answers. The next attempt for the order replays it first,
 * with the same key and token, so a timeout, a 5xx after the retries or PHP stopping mid-call never leads to a
 * second payment. When the order's total changed since, the replayed payment never pays it
 * ({@see self::replayed_for_old_total()}). A payment made by a request whose answer never came back is also found by
 * its webhook ({@see StatusSync::adopt()}). Every path pays the order only for its own total ({@see StatusSync::pays()}).
 * Hosted payments send `cancel_url` ({@see ReturnPage::retry_url()}); card fields payments never do.
 *
 * `customer` is {@see Customers::for_order()}: signed-in shoppers' customer, whose ID in the answer is saved, else a guest's
 * email and name with `create: false`, so the payment page shows them. A request the API
 * refuses because of its customer is sent again with {@see Customers::next()} under a new key, so customer data never
 * stops a payment.
 *
 * @phpstan-type InlineParams array{amount: int, currency: string, card_token: string, return_url: string, sync: true, description: string, metadata: array<string, string>, routing_profile?: string, items?: list<array{name: string, sku?: string, quantity: int, unit_amount: int}>, billing_address?: array{line1?: string, line2?: string, city?: string, region?: string, postal_code?: string, country: string}, customer?: array{id?: string, email?: string, name?: string, phone?: string, metadata?: array<string, string>}}
 * @phpstan-import-type CustomerParam from Customers
 */
final class PaymentProcessor {

	/** The checkout field carrying the card fields token. */
	public const TOKEN_FIELD = 'routable_card_token';

	/** What a valid card fields token looks like. */
	public const TOKEN_PATTERN = '/^otok_[A-Za-z0-9]{24}$/D';

	/**
	 * Statuses of a payment that may still be paid: never start another next to it, but for another way to pay picked
	 * while it waits on its customer ({@see self::switched()}).
	 */
	private const IN_PROGRESS = array( 'processing', 'requires_action', 'requires_capture', 'partially_paid' );

	/** API codes that mean the card fields token can't be used again. */
	private const SPENT_TOKEN = array( 'card_token_used', 'card_token_expired', 'card_not_found' );

	/** The API's code for a key already used for a different request. */
	private const KEY_REUSED = 'idempotency_key_reused';

	/**
	 * The most API calls one attempt makes under the order lock: the replay of a lost card fields request, the
	 * refresh of the current payment ({@see self::guard()}), then on redirect a cancel of the open hosted payment (or,
	 * instead, of one left for another way to pay: {@see self::switched()}) and five creates: three a customer is refused on ({@see Customers::next()}), one whose key the API says was
	 * used (it moves to the next attempt once) and the last; inline is one fewer (a cancel and four creates).
	 */
	public const MAX_CALLS = 8;

	/**
	 * How long the order lock holds if never released: every call at its slowest, plus a margin. Should the calls
	 * outlast it anyway, a second attempt finds {@see OrderMeta::PENDING_REQUEST} and replays it rather than paying
	 * again.
	 */
	public const LOCK_TTL = self::MAX_CALLS * ClientFactory::WORST_CASE_SECONDS + 30;

	/**
	 * Builds it.
	 *
	 * @param Options       $options     The settings.
	 * @param ClientFactory $clients     SDK clients.
	 * @param OrderLock     $locks       Per-order locks.
	 * @param StatusSync    $status      Applies outcomes.
	 * @param ReturnPage    $return_page The confirming page (its URL is `return_url`).
	 * @param Logger        $logger      The logger.
	 * @param Customers     $customers   Signed-in shoppers as customers.
	 */
	public function __construct(
		private readonly Options $options,
		private readonly ClientFactory $clients,
		private readonly OrderLock $locks,
		private readonly StatusSync $status,
		private readonly ReturnPage $return_page,
		private readonly Logger $logger,
		private readonly Customers $customers,
	) {}

	/**
	 * Pays an order.
	 *
	 * @param \WC_Order $order      The order.
	 * @param string    $card_token The posted `otok_…` (inline), '' for redirect.
	 * @param string    $method     What the shopper picked at checkout ({@see CheckoutMethods}), sent as the payment's
	 *                              `payment_method` on the payment page: `card`, a method, or '' for the page's choice.
	 *                              A method besides card always goes to the page; card inline is the card fields.
	 * @return array{result: 'success', redirect: string}
	 * @throws PaymentException With a message for the customer.
	 */
	public function process( \WC_Order $order, string $card_token = '', string $method = '' ): array {
		$inline = 'inline' === $this->options->integration() && ( '' === $method || CheckoutMethods::CARD === $method );
		if ( $inline && 1 !== preg_match( self::TOKEN_PATTERN, $card_token ) ) {
			throw new PaymentException( __( 'Please enter your card details again.', 'wp-routable' ) );
		}

		$order_id = (int) $order->get_id();
		if ( ! $this->locks->acquire( $order_id, self::LOCK_TTL ) ) {
			throw new PaymentException( __( 'This order is being paid already.', 'wp-routable' ) );
		}

		try {
			return LogContext::with(
				array( 'order_id' => $order_id ),
				function () use ( $order, $card_token, $inline, $method ): array {
					$replayed = $this->replay_pending( $order );
					if ( null !== $replayed ) {
						return $replayed;
					}
					$client  = $this->client( $order );
					$resumed = $this->guard( $client, $order, $inline ? CheckoutMethods::CARD : $method );
					if ( null !== $resumed ) {
						return $resumed;
					}

					if ( $inline ) {
						$order->update_meta_data( OrderMeta::METHOD, $method ); // Not a method picked before.
					}

					return $inline ? $this->inline( $client, $order, $card_token ) : $this->redirect( $client, $order, $method );
				}
			);
		} finally {
			$this->locks->release( $order_id );
		}
	}

	/**
	 * Replays a card fields payment whose answer was lost (timeout, 5xx after the retries, PHP stopped mid-call),
	 * with its own key and token, before anything else: the API hands back the payment that request made, or makes
	 * it now, never a second one. A payment that's approved or still going answers the customer as it would have;
	 * a failed one, or a request the API refused, lets this attempt go on. Still no answer: nothing new is tried.
	 * A request sent for another total than the order's now goes to {@see self::replayed_for_old_total()}.
	 *
	 * @param \WC_Order $order The order.
	 * @return array{result: 'success', redirect: string}|null Null to go on with this attempt.
	 * @throws PaymentException Still no answer, or an earlier total's payment still open.
	 */
	private function replay_pending( \WC_Order $order ): ?array {
		$pending = $this->pending( $order );
		if ( null === $pending ) {
			return null;
		}
		if ( StatusSync::is_paid( $order ) ) {
			$this->forget_pending( $order );

			return null;
		}

		$this->logger->warning( 'Replaying a card fields payment whose answer was lost.', array( 'order_id' => $order->get_id() ) );
		$payment = $this->create_inline( $this->client( $order ), $order, $pending['params'], $pending['key'], true );
		if ( null === $payment ) {
			return null;
		}
		if ( self::fingerprint_of( $order ) !== $pending['fingerprint'] ) {
			return $this->replayed_for_old_total( $order, $payment, $pending['key'], $pending['fingerprint'] );
		}
		$outcome = $this->answered( $order, $payment, $pending['key'], (string) $order->get_meta( OrderMeta::PAYMENT_ID ) );
		if ( Outcome::Failed === $outcome ) {
			return null;
		}

		return $this->inline_answer( $order, $payment, $outcome );
	}

	/**
	 * A replayed payment made for another total than the order's now (the customer changed the cart, the same order
	 * was recalculated): it never pays the order.
	 * - approved: listed as earlier and noted for a refund in the Routable dashboard ({@see StatusSync::apply()});
	 *   this attempt goes on with the new token;
	 * - failed: nothing to do; this attempt goes on;
	 * - still in progress (`processing`, `requires_action`, `requires_capture`): it can't be cancelled and may yet
	 *   be paid, so it becomes the order's current payment (with its own total's fingerprint); should it succeed
	 *   it's let go and noted for a refund ({@see StatusSync}), never paid twice next to the new total. Waiting on
	 *   3-D Secure with an https `next_action.url`, the customer is sent to finish it (it can't end without them):
	 *   its return goes through the total check, which lets it go and sends them to pay again. Otherwise they're
	 *   told it's still open: {@see self::guard()} refuses new payments until it ends (at worst when it expires).
	 *
	 * @param \WC_Order $order       The order.
	 * @param Payment   $payment     The replayed payment.
	 * @param string    $key         Its idempotency key.
	 * @param string    $fingerprint The total it was made for.
	 * @return array{result: 'success', redirect: string}|null The 3-D Secure page, or null to go on with this attempt.
	 * @throws PaymentException Still in progress with nothing the customer can do.
	 */
	private function replayed_for_old_total( \WC_Order $order, Payment $payment, string $key, string $fingerprint ): ?array {
		$this->logger->warning( 'A replayed card fields payment was made for an earlier total of the order.', $this->context( $order, $payment ) );
		$outcome = PaymentStatus::Declined === $payment->status ? Outcome::Failed : StatusSync::outcome_of( $payment );
		if ( Outcome::Failed === $outcome ) {
			$order->save();

			return null;
		}
		if ( Outcome::Approved === $outcome ) {
			StatusSync::list_earlier( $order, $payment->id );
			$this->status->apply( $order, $payment );

			return null;
		}

		$previous = (string) $order->get_meta( OrderMeta::PAYMENT_ID );
		$this->remember( $order, $payment, $key, 'inline' );
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, $fingerprint );
		$this->note_created( $order, $payment, $previous );
		$order->save();
		$this->status->apply( $order, $payment );

		$url = $payment->nextAction?->url;
		if ( Outcome::Action === $outcome && is_string( $url ) && str_starts_with( $url, 'https://' ) ) {
			return self::success( $url );
		}

		throw new PaymentException( __( 'An earlier payment for this order is still open. Please try again in about 30 minutes.', 'wp-routable' ) );
	}

	/**
	 * The order's fingerprint now, '' when its total isn't a number.
	 *
	 * @param \WC_Order $order The order.
	 */
	private static function fingerprint_of( \WC_Order $order ): string {
		try {
			return Idempotency::fingerprint( $order );
		} catch ( \InvalidArgumentException $e ) {
			return '';
		}
	}

	/**
	 * The order's pending card fields request.
	 *
	 * @param \WC_Order $order The order.
	 * @return array{key: string, fingerprint: string, params: InlineParams}|null
	 */
	private function pending( \WC_Order $order ): ?array {
		$raw = (string) $order->get_meta( OrderMeta::PENDING_REQUEST );
		if ( '' === $raw ) {
			return null;
		}
		$pending = json_decode( $raw, true );
		$params  = is_array( $pending ) && is_array( $pending['params'] ?? null ) ? self::replayable( $pending['params'] ) : null;
		if ( null === $params || ! is_string( $pending['key'] ?? null ) || '' === $pending['key'] ) {
			$this->logger->error( 'Unreadable pending card fields payment dropped.', array( 'order_id' => $order->get_id() ) );
			$this->forget_pending( $order );

			return null;
		}

		// Saved before the fingerprint was kept: the request's own amount and currency are the same thing.
		$fingerprint = is_string( $pending['fingerprint'] ?? null ) && '' !== $pending['fingerprint']
			? $pending['fingerprint']
			: $params['amount'] . ':' . $params['currency'];

		return array(
			'key'         => $pending['key'],
			'fingerprint' => $fingerprint,
			'params'      => $params,
		);
	}

	/**
	 * A saved card fields request read back exactly as {@see self::inline()} built it (same fields, same order),
	 * or null when it isn't one.
	 *
	 * @param array<mixed> $saved The decoded `params`.
	 * @return InlineParams|null
	 */
	private static function replayable( array $saved ): ?array {
		if ( ! is_int( $saved['amount'] ?? null ) || ! is_string( $saved['currency'] ?? null ) || ! is_string( $saved['card_token'] ?? null )
			|| ! is_string( $saved['return_url'] ?? null ) || true !== ( $saved['sync'] ?? null ) || ! is_string( $saved['description'] ?? null )
			|| ! is_array( $saved['metadata'] ?? null ) ) {
			return null;
		}
		$metadata = array();
		foreach ( $saved['metadata'] as $name => $value ) {
			if ( ! is_string( $name ) || ! is_string( $value ) ) {
				return null;
			}
			$metadata[ $name ] = $value;
		}

		$params = array(
			'amount'      => $saved['amount'],
			'currency'    => $saved['currency'],
			'card_token'  => $saved['card_token'],
			'return_url'  => $saved['return_url'],
			'sync'        => true,
			'description' => $saved['description'],
			'metadata'    => $metadata,
		);
		if ( array_key_exists( 'routing_profile', $saved ) ) {
			if ( ! is_string( $saved['routing_profile'] ) ) {
				return null;
			}
			$params['routing_profile'] = $saved['routing_profile'];
		}
		if ( array_key_exists( 'items', $saved ) ) {
			if ( ! is_array( $saved['items'] ) ) {
				return null;
			}
			$items = array();
			foreach ( $saved['items'] as $item ) {
				if ( ! is_array( $item ) || ! is_string( $item['name'] ?? null ) || ! is_int( $item['quantity'] ?? null ) || ! is_int( $item['unit_amount'] ?? null ) ) {
					return null;
				}
				$line = array( 'name' => $item['name'] );
				if ( array_key_exists( 'sku', $item ) ) {
					if ( ! is_string( $item['sku'] ) ) {
						return null;
					}
					$line['sku'] = $item['sku'];
				}
				$line['quantity']    = $item['quantity'];
				$line['unit_amount'] = $item['unit_amount'];
				$items[]             = $line;
			}
			$params['items'] = $items;
		}
		if ( array_key_exists( 'billing_address', $saved ) ) {
			$address = BillingAddress::read_back( $saved['billing_address'] );
			if ( null === $address ) {
				return null;
			}
			$params['billing_address'] = $address;
		}
		if ( array_key_exists( 'customer', $saved ) ) {
			$customer = Customers::read_back( $saved['customer'] );
			if ( null === $customer ) {
				return null;
			}
			$params['customer'] = $customer;
		}

		return $params;
	}

	/**
	 * Clears the pending request.
	 *
	 * @param \WC_Order $order The order.
	 */
	private function forget_pending( \WC_Order $order ): void {
		if ( '' !== (string) $order->get_meta( OrderMeta::PENDING_REQUEST ) ) {
			$order->delete_meta_data( OrderMeta::PENDING_REQUEST );
			$order->save();
		}
	}

	/**
	 * Refuses an order that's paid, and takes the customer back to a payment still in progress, unless they picked
	 * another way to pay than the one it waits on them for ({@see self::switched()}): that one is let go.
	 *
	 * @param RoutableClient $client The client.
	 * @param \WC_Order      $order  The order.
	 * @param string         $picked The way to pay picked now: `card` for the card fields, else as {@see self::process()}.
	 * @return array{result: 'success', redirect: string}|null Where to finish it; null when a payment can be made.
	 * @throws PaymentException Refused.
	 */
	private function guard( RoutableClient $client, \WC_Order $order, string $picked ): ?array {
		$failed  = Outcome::Failed === $this->status->saved_outcome( $order ) && $order->has_status( 'failed' );
		$payment = $failed || StatusSync::is_paid( $order ) ? null : $this->status->refresh_payment( $order );
		if ( StatusSync::is_paid( $order ) || ( null !== $payment && Outcome::Approved === StatusSync::outcome_on( $order, $payment ) ) ) {
			throw new PaymentException( __( 'This order is paid already.', 'wp-routable' ) );
		}
		if ( ! in_array( (string) $order->get_meta( OrderMeta::PAYMENT_STATUS ), self::IN_PROGRESS, true ) ) {
			return null;
		}
		if ( null !== $payment && self::switched( $order, $payment, $picked ) ) {
			$this->let_go_for_another( $client, $order, $payment );

			return null;
		}
		$url = null === $payment ? '' : $this->resume( $order, $payment );
		if ( '' === $url ) {
			throw new PaymentException( __( 'A payment for this order is still in progress. Please wait a moment and try again.', 'wp-routable' ) );
		}
		$this->logger->info( 'Customer sent back to the payment still open.', $this->context( $order, $payment ) );

		return self::success( $url );
	}

	/**
	 * Whether the customer picked another way to pay than the one the order's payment waits on them for: a method's or
	 * bank's page left open (`requires_action`; a Multibanco voucher or crypto address not paid yet too). Money already
	 * moving (being decided, approved, part paid) is never paid next to, whatever they picked.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment Its payment, refreshed.
	 * @param string    $picked  The way to pay picked now ({@see self::guard()}).
	 */
	private static function switched( \WC_Order $order, Payment $payment, string $picked ): bool {
		if ( PaymentStatus::RequiresAction !== $payment->status ) {
			return false;
		}
		$made_for = 'inline' === (string) $order->get_meta( OrderMeta::INTEGRATION ) ? CheckoutMethods::CARD : (string) $order->get_meta( OrderMeta::METHOD );

		return $picked !== $made_for;
	}

	/**
	 * Lets the order's payment go for another way to pay: cancelled where the API still lets it, else left as it is,
	 * listed as earlier either way, so whatever it becomes is applied ({@see StatusSync}). The order keeps it as its
	 * payment until the new one is made, so a new key is used.
	 *
	 * @param RoutableClient $client  The client.
	 * @param \WC_Order      $order   The order.
	 * @param Payment        $payment Its payment.
	 */
	private function let_go_for_another( RoutableClient $client, \WC_Order $order, Payment $payment ): void {
		$cancelled = $this->cancel( $client, $order, $payment->id );
		$order->add_order_note(
			$cancelled
				/* translators: %s: the payment ID, pay_…. */
				? sprintf( __( 'The customer chose another way to pay: Routable payment %s was cancelled.', 'wp-routable' ), $payment->id )
				/* translators: %s: the payment ID, pay_…. */
				: sprintf( __( 'The customer chose another way to pay: Routable payment %s could not be cancelled. If it is paid too, it will be noted on this order.', 'wp-routable' ), $payment->id )
		);
		$this->logger->info( 'Customer chose another way to pay; payment left.', array( 'cancelled' => $cancelled ) + $this->context( $order, $payment ) );
	}

	/**
	 * Where the customer goes on with the order's payment still in progress: a hosted one's page, which carries on with
	 * the method they started or lets them pick another; a card fields one's bank, waiting on 3-D Secure; the confirming
	 * page for one being decided. The same way to pay picked again, or money already moving, it's the same payment.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment Its payment.
	 * @return string '' for nowhere: made for another total, or no link to it.
	 */
	private function resume( \WC_Order $order, Payment $payment ): string {
		if ( self::fingerprint_of( $order ) !== (string) $order->get_meta( OrderMeta::PAYMENT_FINGERPRINT ) ) {
			return '';
		}
		$url = 'redirect' === (string) $order->get_meta( OrderMeta::INTEGRATION ) ? self::checkout_url( $order, $payment ) : (string) $payment->nextAction?->url;
		if ( str_starts_with( $url, 'https://' ) ) {
			return $url;
		}

		return in_array( $payment->status, array( PaymentStatus::Processing, PaymentStatus::RequiresCapture ), true ) ? $this->return_page->url( $order ) : '';
	}

	/**
	 * The link to a hosted payment's page, '' when it isn't kept, or won't open any more: a link with a secret in it (Pro)
	 * works until the page's own expiry.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment The payment.
	 */
	private static function checkout_url( \WC_Order $order, Payment $payment ): string {
		$saved = explode( ' ', (string) $order->get_meta( OrderMeta::CHECKOUT_URL ), 2 );
		$url   = $saved[1] ?? '';
		if ( $payment->id !== $saved[0] ) {
			return '';
		}
		$expires = $payment->checkout?->expiresAt;

		return null !== $expires && str_contains( $url, '#' ) && $expires->getTimestamp() <= time() ? '' : $url;
	}

	/**
	 * A hosted payment.
	 *
	 * @param RoutableClient $client The client.
	 * @param \WC_Order      $order  The order.
	 * @param string         $method The payment's `payment_method` ({@see self::process()}); '' for none.
	 * @return array{result: 'success', redirect: string}
	 * @throws PaymentException The payment couldn't be created.
	 */
	private function redirect( RoutableClient $client, \WC_Order $order, string $method = '' ): array {
		$current     = (string) $order->get_meta( OrderMeta::PAYMENT_ID );
		$fingerprint = Idempotency::fingerprint( $order );
		$attempt     = max( 1, (int) $order->get_meta( OrderMeta::ATTEMPT ) );
		$open        = '' !== $current && StatusSync::awaits_card( $order );
		// Another method picked since (or none): the open payment's page would start the old one.
		$reuse = $open
			&& 'redirect' === (string) $order->get_meta( OrderMeta::INTEGRATION )
			&& $fingerprint === (string) $order->get_meta( OrderMeta::PAYMENT_FINGERPRINT )
			&& $method === (string) $order->get_meta( OrderMeta::METHOD );

		if ( '' !== $current && ! $reuse ) {
			if ( $open ) {
				$this->cancel( $client, $order, $current );
			}
			++$attempt;
		}

		$params = $this->params( $order );
		// The checkout's methods ({@see CheckoutMethods}) are the SDK's PayMethod values.
		$pay_method = PayMethod::tryFrom( $method );
		if ( null !== $pay_method && PayMethod::Unknown !== $pay_method ) {
			$params['payment_method'] = $pay_method->value;
		}
		if ( '' !== $this->options->get( Options::CHECKOUT_BRAND ) ) {
			$params['checkout_brand'] = $this->options->get( Options::CHECKOUT_BRAND );
		}
		// The hosted page's way back to the shop (an expired page has no return link otherwise). Hosted only.
		$params['cancel_url'] = ReturnPage::retry_url( $order );
		// The hosted page's language. Card fields are told in the browser, and a card_token payment takes no locale.
		$params['locale'] = CheckoutLanguage::for_customer( $this->options );
		$customer         = $reuse ? $this->customers->for_open_payment( $order ) : $this->customers->for_order( $order );

		$key_moved = false;
		for ( ;; ) {
			$key = Idempotency::redirect_key( $this->install_id(), (int) $order->get_id(), $attempt );
			unset( $params['customer'] );
			if ( null !== $customer ) {
				$params['customer'] = $customer;
			}
			try {
				$payment = $client->payments->create( $params, $key );
				break;
			} catch ( IdempotencyException $e ) {
				if ( $key_moved ) {
					throw $this->failure( $order, $e, __( 'Your payment could not be started. Please try again.', 'wp-routable' ) );
				}
				$key_moved = true;
				if ( $reuse ) {
					$this->cancel( $client, $order, $current );
					$reuse = false;
				}
				++$attempt;
			} catch ( RoutableException $e ) {
				if ( $e instanceof ApiException && 'payment_method_unavailable' === $e->errorCode ) {
					throw $this->failure( $order, $e, __( "This payment method isn't available right now. Please choose another.", 'wp-routable' ) );
				}
				if ( null === $customer || ! $this->customers->is_refusal( $customer, $e ) ) {
					throw $this->failure( $order, $e, __( 'Your payment could not be started. Please try again.', 'wp-routable' ) );
				}
				$customer = $this->next_customer( $order, $customer, $e );
				if ( $reuse ) {
					$this->cancel( $client, $order, $current );
					$reuse = false;
				}
				++$attempt;
			}
		}

		if ( $reuse && $payment->id !== $current ) {
			// The first answer under this key was forgotten and a new payment made: close the old one.
			$this->cancel( $client, $order, $current );
		}
		$this->customers->remember( $order, $payment );
		$this->customers->pin( $order, $customer );
		$this->remember( $order, $payment, $key, 'redirect' );
		$order->update_meta_data( OrderMeta::METHOD, $method );
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, $fingerprint );
		$order->update_meta_data( OrderMeta::ATTEMPT, (string) $attempt );
		$this->note_created( $order, $payment, $current );

		$url = $payment->checkout?->url;
		if ( is_string( $url ) && '' !== $url ) {
			$order->update_meta_data( OrderMeta::CHECKOUT_URL, $payment->id . ' ' . $url );
		}
		if ( PaymentStatus::RequiresPaymentMethod === $payment->status && is_string( $url ) && str_starts_with( $url, 'https://' ) ) {
			$order->update_meta_data( OrderMeta::PAYMENT_STATUS, $payment->status->value );
			$order->update_meta_data( OrderMeta::LIVEMODE, $payment->livemode ? 'yes' : 'no' );
			$order->save();
			$this->logger->info( 'Hosted payment ready.', $this->context( $order, $payment ) );

			return self::success( $url );
		}

		$order->save(); // The status change reads the order back: the payment must be its current one there.
		$outcome = $this->status->apply( $order, $payment );
		if ( Outcome::Approved === $outcome ) {
			return self::success( $order->get_checkout_order_received_url() );
		}
		if ( Outcome::Failed === $outcome ) {
			throw new PaymentException( StatusSync::message_of( $payment ) );
		}
		if ( PaymentStatus::RequiresPaymentMethod === $payment->status ) {
			$this->logger->error( 'Hosted payment has no checkout link.', $this->context( $order, $payment ) );

			throw new PaymentException( __( 'Your payment could not be started. Please try again.', 'wp-routable' ) );
		}

		return self::success( $this->return_page->url( $order ) );
	}

	/**
	 * A card fields payment.
	 *
	 * @param RoutableClient $client The client.
	 * @param \WC_Order      $order  The order.
	 * @param string         $token  The `otok_…` token, already checked.
	 * @return array{result: 'success', redirect: string}
	 * @throws PaymentException Declined, or the payment couldn't be made.
	 */
	private function inline( RoutableClient $client, \WC_Order $order, string $token ): array {
		$current = (string) $order->get_meta( OrderMeta::PAYMENT_ID );
		// A card fields' payment declined stays open for this card (the API joins them); a hosted one is closed first.
		if ( '' !== $current && StatusSync::awaits_card( $order ) && 'inline' !== (string) $order->get_meta( OrderMeta::INTEGRATION ) ) {
			$this->cancel( $client, $order, $current );
		}

		$base     = $this->params( $order );
		$customer = $this->customers->for_order( $order );

		for ( $retry = 0; ; ++$retry ) {
			$params = array(
				'amount'     => $base['amount'],
				'currency'   => $base['currency'],
				'card_token' => $token,
				'return_url' => $base['return_url'],
				'sync'       => true,
			) + $base;
			if ( null !== $customer ) {
				$params['customer'] = $customer;
			}
			$key = Idempotency::inline_key( $this->install_id(), (int) $order->get_id(), $token, $retry );

			// Saved before the call: if its answer is lost, the next attempt replays it ({@see self::replay_pending()}).
			$order->update_meta_data(
				OrderMeta::PENDING_REQUEST,
				(string) wp_json_encode(
					array(
						'key'         => $key,
						'fingerprint' => Idempotency::fingerprint( $order ),
						'params'      => $params,
					)
				)
			);
			$order->save();

			try {
				$payment = $this->create_inline( $client, $order, $params, $key );
				break;
			} catch ( CustomerRefusedException $e ) {
				$customer = null === $customer ? null : $this->next_customer( $order, $customer, $e->refusal );
			}
		}
		if ( null === $payment ) {
			throw new PaymentException( __( 'Please enter your card details again.', 'wp-routable' ) );
		}

		return $this->inline_answer( $order, $payment, $this->answered( $order, $payment, $key, $current ) );
	}

	/**
	 * Sends a card fields payment. Clears {@see OrderMeta::PENDING_REQUEST} once the API answered (a payment, or a
	 * refusal of the request); keeps it when nothing is known (no answer, 5xx after the retries, 401, 409, 429).
	 *
	 * @param RoutableClient $client The client.
	 * @param \WC_Order      $order  The order.
	 * @param array          $params The request.
	 * @phpstan-param InlineParams $params
	 * @param string         $key    Its idempotency key.
	 * @param bool           $replay Whether it's a lost request sent again (any refusal lets the attempt go on).
	 * @return Payment|null Null when the API refused the card fields token (spent or expired), or refused a replay.
	 * Throws PaymentException when the payment couldn't be made, or nothing is known yet.
	 * @throws CustomerRefusedException The API refused its customer: send it again with another.
	 */
	private function create_inline( RoutableClient $client, \WC_Order $order, array $params, string $key, bool $replay = false ): ?Payment {
		try {
			$payment = $client->payments->create( $params, $key );
		} catch ( RoutableException $e ) {
			if ( ! self::refused( $e ) ) {
				throw $this->failure( $order, $e, __( 'Your payment could not be processed. Please try again.', 'wp-routable' ) );
			}
			$this->forget_pending( $order );
			$code = $e instanceof ApiException ? (string) $e->errorCode : '';
			if ( $replay || self::KEY_REUSED === $code || ( $e instanceof InvalidRequestException && in_array( $code, self::SPENT_TOKEN, true ) ) ) {
				$this->logger->info(
					$replay ? 'Lost card fields payment refused on replay.' : 'Card fields token refused.',
					array(
						'order_id' => $order->get_id(),
						'code'     => $code,
					)
				);

				return null;
			}
			if ( $this->customers->is_refusal( $params['customer'] ?? null, $e ) ) {
				throw new CustomerRefusedException( $e );
			}

			throw $this->failure( $order, $e, __( 'Your payment could not be processed. Please try again.', 'wp-routable' ) );
		}
		$order->delete_meta_data( OrderMeta::PENDING_REQUEST );
		$this->customers->remember( $order, $payment );

		return $payment;
	}

	/**
	 * Whether the API answered and refused the request, so it made no payment: a 4xx other than 401 (checked
	 * before the key is looked up), 409 (the first request still running) and 429. A key already used for another
	 * request is refused too: a token sent again after the shopper's customer ID was saved, and that token is spent.
	 *
	 * @param RoutableException $e The failure.
	 */
	private static function refused( RoutableException $e ): bool {
		if ( ! $e instanceof ApiException ) {
			return false;
		}

		return self::KEY_REUSED === $e->errorCode
			|| ( $e->httpStatus >= 400 && $e->httpStatus < 500 && ! in_array( $e->httpStatus, array( 401, 409, 429 ), true ) );
	}

	/**
	 * What to send after the API refused a customer, and the log line.
	 *
	 * @param \WC_Order         $order The order.
	 * @param array             $sent  What was sent.
	 * @phpstan-param CustomerParam $sent
	 * @param RoutableException $e     The refusal.
	 * @return array<string, string|array<string, string>>|null
	 * @phpstan-return CustomerParam|null
	 */
	private function next_customer( \WC_Order $order, array $sent, RoutableException $e ): ?array {
		$this->logger->info( 'Customer refused: sending the payment again.', array( 'order_id' => $order->get_id() ) + self::error_context( $e ) );

		return $this->customers->next( $order, $sent, $e );
	}

	/**
	 * Saves a card fields payment the API answered as the order's current one, and applies it.
	 *
	 * @param \WC_Order $order    The order.
	 * @param Payment   $payment  The payment.
	 * @param string    $key      Its idempotency key.
	 * @param string    $previous The order's payment before.
	 */
	private function answered( \WC_Order $order, Payment $payment, string $key, string $previous ): Outcome {
		$this->remember( $order, $payment, $key, 'inline' );
		$order->update_meta_data( OrderMeta::PAYMENT_FINGERPRINT, Idempotency::fingerprint( $order ) );
		$this->note_created( $order, $payment, $previous );
		$order->save(); // The status change reads the order back: the payment must be its current one there.
		$outcome = $this->status->apply( $order, $payment );
		$this->logger->info( 'Card fields payment answered.', $this->context( $order, $payment ) );

		return $outcome;
	}

	/**
	 * Where the customer goes after a card fields payment.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment The payment.
	 * @param Outcome   $outcome Its outcome.
	 * @return array{result: 'success', redirect: string}
	 * @throws PaymentException Declined.
	 */
	private function inline_answer( \WC_Order $order, Payment $payment, Outcome $outcome ): array {
		switch ( $outcome ) {
			case Outcome::Approved:
				return self::success( $order->get_checkout_order_received_url() );
			case Outcome::Failed:
				throw new PaymentException( StatusSync::message_of( $payment ) );
			case Outcome::Action:
				$url = $payment->nextAction?->url;
				if ( is_string( $url ) && str_starts_with( $url, 'https://' ) ) {
					return self::success( $url );
				}

				return self::success( $this->return_page->url( $order ) );
			default:
				return self::success( $this->return_page->url( $order ) );
		}
	}

	/**
	 * What every payment of an order sends.
	 *
	 * @param \WC_Order $order The order.
	 * @return array{amount: int, currency: string, return_url: string, description: string, metadata: array<string, string>, routing_profile?: string, items?: list<array{name: string, sku?: string, quantity: int, unit_amount: int}>}
	 * @throws PaymentException The total can't be paid.
	 */
	private function params( \WC_Order $order ): array {
		$currency = strtoupper( (string) $order->get_currency() );
		try {
			$amount = Money::to_minor( $order->get_total(), $currency );
		} catch ( \InvalidArgumentException $e ) {
			$amount = 0;
		}
		if ( $amount < 1 ) {
			$this->logger->error( 'Order total is not payable.', array( 'order_id' => $order->get_id() ) );

			throw new PaymentException( __( 'This order has nothing to pay.', 'wp-routable' ) );
		}

		$params = array(
			'amount'      => $amount,
			'currency'    => $currency,
			'return_url'  => $this->return_page->url( $order ),
			/* translators: %s: the order number. */
			'description' => mb_substr( sprintf( __( 'Order %s', 'wp-routable' ), $order->get_order_number() ), 0, 255 ),
			'metadata'    => array(
				'woo_order_id' => (string) $order->get_id(),
				'woo_site'     => StatusSync::site(),
			),
		);
		if ( '' !== $this->options->get( Options::ROUTING_PROFILE ) ) {
			$params['routing_profile'] = $this->options->get( Options::ROUTING_PROFILE );
		}
		if ( $this->options->yes( Options::SEND_ITEMS ) ) {
			$items = Items::for_order( $order, $amount, $currency );
			if ( array() !== $items ) {
				$params['items'] = $items;
			}
		}
		$address = BillingAddress::for_order( $order );
		if ( null !== $address ) {
			$params['billing_address'] = $address;
		}

		return $params;
	}

	/**
	 * The client for the saved connection.
	 *
	 * @param \WC_Order $order The order (for the log).
	 * @throws PaymentException No saved connection.
	 */
	private function client( \WC_Order $order ): RoutableClient {
		try {
			return $this->clients->client();
		} catch ( NotConnectedException $e ) {
			$this->logger->error( 'Payment not started: no saved connection.', array( 'order_id' => $order->get_id() ) );

			throw new PaymentException( __( 'Your payment could not be started. Please try again.', 'wp-routable' ), $e );
		}
	}

	/**
	 * This site's install ID, made now if it's missing.
	 */
	private function install_id(): string {
		return $this->options->ensure_install_id()->install_id();
	}

	/**
	 * Cancels an open payment of the order and lists it as cancelled. A payment that can't be cancelled any more is
	 * fine: {@see StatusSync} sorts out whatever it became.
	 *
	 * @param RoutableClient $client     The client.
	 * @param \WC_Order      $order      The order.
	 * @param string         $payment_id `pay_…`.
	 * @return bool Whether the API cancelled it.
	 */
	private function cancel( RoutableClient $client, \WC_Order $order, string $payment_id ): bool {
		$cancelled = false;
		try {
			$client->payments->cancel( $payment_id );
			$cancelled = true;
		} catch ( ConflictException | NotFoundException $e ) {
			$this->logger->info( 'Earlier payment not cancelled.', array( 'code' => (string) $e->errorCode ) + self::ids( $order, $payment_id ) );
		} catch ( RoutableException $e ) {
			$this->logger->warning( 'Earlier payment not cancelled.', self::ids( $order, $payment_id ) + self::error_context( $e ) );
		}

		$canceled = StatusSync::canceled( $order );
		if ( ! in_array( $payment_id, $canceled, true ) ) {
			$canceled[] = $payment_id;
			$order->update_meta_data( OrderMeta::CANCELED_PAYMENTS, implode( ',', array_slice( $canceled, -20 ) ) );
		}

		return $cancelled;
	}

	/**
	 * Saves the payment as the order's current one.
	 *
	 * @param \WC_Order $order       The order.
	 * @param Payment   $payment     The payment.
	 * @param string    $key         Its idempotency key.
	 * @param string    $integration `redirect` or `inline`.
	 */
	private function remember( \WC_Order $order, Payment $payment, string $key, string $integration ): void {
		$order->update_meta_data( OrderMeta::PAYMENT_ID, $payment->id );
		$order->update_meta_data( OrderMeta::IDEMPOTENCY_KEY, $key );
		$order->update_meta_data( OrderMeta::INTEGRATION, $integration );
		$order->delete_meta_data( OrderMeta::CHECKOUT_URL ); // The payment before's.
	}

	/**
	 * A note when the payment is a new one.
	 *
	 * @param \WC_Order $order    The order.
	 * @param Payment   $payment  The payment.
	 * @param string    $previous The order's payment before.
	 */
	private function note_created( \WC_Order $order, Payment $payment, string $previous ): void {
		if ( $payment->id !== $previous ) {
			/* translators: %s: the payment ID, pay_…. */
			$order->add_order_note( sprintf( __( 'Routable payment %s started.', 'wp-routable' ), $payment->id ) );
		}
	}

	/**
	 * Logs an API failure and makes the customer's exception.
	 *
	 * @param \WC_Order         $order   The order.
	 * @param RoutableException $e       The failure.
	 * @param string            $message For the customer.
	 */
	private function failure( \WC_Order $order, RoutableException $e, string $message ): PaymentException {
		$this->logger->error( 'Payment not created.', array( 'order_id' => $order->get_id() ) + self::error_context( $e ) );

		return new PaymentException( $message, $e );
	}

	/**
	 * Log context of an API failure: status, code, request ID; never the message or body.
	 *
	 * @param RoutableException $e The failure.
	 * @return array<string, mixed>
	 */
	private static function error_context( RoutableException $e ): array {
		if ( $e instanceof ApiException ) {
			return array(
				'http_status' => $e->httpStatus,
				'code'        => (string) $e->errorCode,
				'param'       => (string) $e->param,
				'request_id'  => (string) $e->requestId,
			);
		}

		return array( 'error' => get_class( $e ) );
	}

	/**
	 * Log context of an order and a payment ID.
	 *
	 * @param \WC_Order $order      The order.
	 * @param string    $payment_id `pay_…`.
	 * @return array<string, mixed>
	 */
	private static function ids( \WC_Order $order, string $payment_id ): array {
		return array(
			'order_id'   => $order->get_id(),
			'payment_id' => $payment_id,
		);
	}

	/**
	 * Log context of a payment.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment The payment.
	 * @return array<string, mixed>
	 */
	private function context( \WC_Order $order, Payment $payment ): array {
		return array(
			'order_id'   => $order->get_id(),
			'payment_id' => $payment->id,
			'status'     => $payment->status->value,
		);
	}

	/**
	 * WooCommerce's success answer.
	 *
	 * @param string $redirect Where the customer goes.
	 * @return array{result: 'success', redirect: string}
	 */
	private static function success( string $redirect ): array {
		return array(
			'result'   => 'success',
			'redirect' => $redirect,
		);
	}
}
