<?php
/**
 * Signed-in shoppers as Routable customers.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

use Routable\Woo\Vendor\Routable\Exception\ApiException;
use Routable\Woo\Vendor\Routable\Exception\RoutableException;
use Routable\Woo\Vendor\Routable\Resource\Payment;
use Routable\Woo\Settings\Options;

/**
 * Decides the `customer` of a payment and keeps the `cus_…` ID the answer names.
 *
 * The ID is saved in the user's meta under {@see self::META_PREFIX}`{acct_…}_{live|test}`: an ID belongs to one account
 * in one mode, so another connection never sends it, and connecting back finds it again. Rolling a key keeps the
 * account, so it keeps the customers. Deleting the plugin deletes the IDs, unless the merchant chose to keep its data.
 *
 * - No saved ID: the order's billing email, name and phone, and metadata `{woo_customer_id, woo_site}`.
 * - A saved ID: the ID and the billing email, which Routable updates.
 * - Customer data never stops a payment ({@see self::next()}).
 *
 * Email, name and phone are never logged.
 *
 * @phpstan-type CustomerParam array{id?: string, email?: string, name?: string, phone?: string, metadata?: array<string, string>}
 */
final class Customers {

	/** The user meta key's start. */
	public const META_PREFIX = '_routable_customer_';

	/** What a saved ID looks like. */
	private const ID_PATTERN = '/^cus_[A-Za-z0-9]{16,32}$/D';

	/** What {@see OrderMeta::CUSTOMER_SENT} holds when an order's payment was made without a customer. */
	private const SENT_NONE = 'none';

	/** The longest name the API takes, in characters. */
	private const MAX_NAME = 200;

	/** The longest phone the API takes. */
	private const MAX_PHONE = 32;

	/** The fewest digits of a phone the API takes. */
	private const MIN_PHONE_DIGITS = 5;

	/** The statuses of a request the API refused because of what it says. */
	private const REFUSALS = array( 400, 404, 422 );

	/**
	 * Builds it.
	 *
	 * @param Options $options The settings.
	 */
	public function __construct( private readonly Options $options ) {}

	/**
	 * What a new payment of the order sends.
	 *
	 * @param \WC_Order $order The order.
	 * @return array<string, string|array<string, string>>|null Null for no customer.
	 * @phpstan-return CustomerParam|null
	 */
	public function for_order( \WC_Order $order ): ?array {
		if ( ! $this->applies( $order ) ) {
			return null;
		}
		$id = $this->saved_id( $order );
		if ( '' === $id ) {
			return self::details( $order );
		}
		$email = trim( (string) $order->get_billing_email() );

		return '' === $email ? array( 'id' => $id ) : array(
			'id'    => $id,
			'email' => $email,
		);
	}

	/**
	 * What sending the order's open hosted payment again sends: what it was made with, so the same idempotency key
	 * still answers (the ID saved since would change the request), unless the billing email changed.
	 *
	 * @param \WC_Order $order The order.
	 * @return array<string, string|array<string, string>>|null Null for no customer.
	 * @phpstan-return CustomerParam|null
	 */
	public function for_open_payment( \WC_Order $order ): ?array {
		if ( ! $this->applies( $order ) ) {
			return null;
		}
		$raw = (string) $order->get_meta( OrderMeta::CUSTOMER_SENT );
		if ( self::SENT_NONE === $raw ) {
			return null;
		}
		$sent = self::read_back( json_decode( $raw, true ) );
		if ( null === $sent ) {
			return $this->for_order( $order );
		}
		$email = $sent['email'] ?? null;

		return null === $email || trim( (string) $order->get_billing_email() ) === $email ? $sent : $this->for_order( $order );
	}

	/**
	 * Keeps on the order what its hosted payment was made with.
	 *
	 * @param \WC_Order $order The order.
	 * @param array     $sent  What was sent.
	 * @phpstan-param CustomerParam|null $sent
	 */
	public function pin( \WC_Order $order, ?array $sent ): void {
		if ( $this->applies( $order ) ) {
			$order->update_meta_data( OrderMeta::CUSTOMER_SENT, null === $sent ? self::SENT_NONE : (string) wp_json_encode( $sent ) );
		}
	}

	/**
	 * Saves the customer the API's answer names.
	 *
	 * @param \WC_Order $order   The order.
	 * @param Payment   $payment The answer.
	 */
	public function remember( \WC_Order $order, Payment $payment ): void {
		$id   = (string) $payment->customer;
		$user = (int) $order->get_customer_id();
		if ( $user > 0 && 1 === preg_match( self::ID_PATTERN, $id ) && '' !== $this->options->get( Options::ACCOUNT_ID ) && $id !== $this->saved_id( $order ) ) {
			update_user_meta( $user, $this->meta_key(), $id );
		}
	}

	/**
	 * Whether the API refused the request because of the customer sent. It made no payment and kept any token.
	 *
	 * @param array|null        $sent What was sent.
	 * @phpstan-param CustomerParam|null $sent
	 * @param RoutableException $e    The failure.
	 */
	public function is_refusal( ?array $sent, RoutableException $e ): bool {
		if ( null === $sent || ! $e instanceof ApiException || ! in_array( $e->httpStatus, self::REFUSALS, true ) ) {
			return false;
		}
		$param = (string) $e->param;

		return 'customer' === $param || str_starts_with( $param, 'customer.' );
	}

	/**
	 * What to send after a refusal ({@see self::is_refusal()}). Each step sends less, so it ends:
	 * - a refused email next to an ID: the ID alone;
	 * - an ID that's gone or refused: it's forgotten, and the details make a new customer;
	 * - refused details: no customer. The payment goes on as a guest's and the next order tries again.
	 *
	 * @param \WC_Order         $order The order.
	 * @param array             $sent  What was sent.
	 * @phpstan-param CustomerParam $sent
	 * @param RoutableException $e     The refusal.
	 * @return array<string, string|array<string, string>>|null Null for no customer.
	 * @phpstan-return CustomerParam|null
	 */
	public function next( \WC_Order $order, array $sent, RoutableException $e ): ?array {
		if ( ! isset( $sent['id'] ) ) {
			return null;
		}
		$gone = $e instanceof ApiException && 'customer_not_found' === $e->errorCode;
		if ( ! $gone && isset( $sent['email'] ) ) {
			return array( 'id' => $sent['id'] );
		}
		delete_user_meta( (int) $order->get_customer_id(), $this->meta_key() );

		return self::details( $order );
	}

	/**
	 * A saved `customer` read back as it was sent, or null when it isn't one.
	 *
	 * @param mixed $saved What was saved.
	 * @return array<string, string|array<string, string>>|null
	 * @phpstan-return CustomerParam|null
	 */
	public static function read_back( mixed $saved ): ?array {
		if ( ! is_array( $saved ) || array() === $saved ) {
			return null;
		}
		if ( array() !== array_diff( array_keys( $saved ), array( 'id', 'email', 'name', 'phone', 'metadata' ) ) ) {
			return null;
		}
		$customer = array();
		if ( array_key_exists( 'id', $saved ) ) {
			if ( ! is_string( $saved['id'] ) ) {
				return null;
			}
			$customer['id'] = $saved['id'];
		}
		if ( array_key_exists( 'email', $saved ) ) {
			if ( ! is_string( $saved['email'] ) ) {
				return null;
			}
			$customer['email'] = $saved['email'];
		}
		if ( array_key_exists( 'name', $saved ) ) {
			if ( ! is_string( $saved['name'] ) ) {
				return null;
			}
			$customer['name'] = $saved['name'];
		}
		if ( array_key_exists( 'phone', $saved ) ) {
			if ( ! is_string( $saved['phone'] ) ) {
				return null;
			}
			$customer['phone'] = $saved['phone'];
		}
		if ( array_key_exists( 'metadata', $saved ) ) {
			if ( ! is_array( $saved['metadata'] ) ) {
				return null;
			}
			$metadata = array();
			foreach ( $saved['metadata'] as $key => $text ) {
				if ( ! is_string( $key ) || ! is_string( $text ) ) {
					return null;
				}
				$metadata[ $key ] = $text;
			}
			$customer['metadata'] = $metadata;
		}

		return $customer;
	}

	/**
	 * Whether the order's payments name a customer.
	 *
	 * @param \WC_Order $order The order.
	 */
	private function applies( \WC_Order $order ): bool {
		return $this->options->yes( Options::SAVE_CUSTOMERS ) && (int) $order->get_customer_id() > 0 && '' !== $this->options->get( Options::ACCOUNT_ID );
	}

	/**
	 * The user's saved ID for this account and mode, '' for none.
	 *
	 * @param \WC_Order $order The order.
	 */
	private function saved_id( \WC_Order $order ): string {
		$id = get_user_meta( (int) $order->get_customer_id(), $this->meta_key(), true );

		return is_string( $id ) && 1 === preg_match( self::ID_PATTERN, $id ) ? $id : '';
	}

	/**
	 * The user meta key for this account and mode.
	 */
	private function meta_key(): string {
		return self::META_PREFIX . $this->options->get( Options::ACCOUNT_ID ) . '_' . ( $this->options->yes( Options::ACCOUNT_LIVEMODE ) ? 'live' : 'test' );
	}

	/**
	 * What makes a new customer. The API requires an email.
	 *
	 * @param \WC_Order $order The order.
	 * @return array<string, string|array<string, string>>|null Null without an email.
	 * @phpstan-return CustomerParam|null
	 */
	private static function details( \WC_Order $order ): ?array {
		$email = trim( (string) $order->get_billing_email() );
		if ( '' === $email ) {
			return null;
		}
		$customer = array( 'email' => $email );
		$name     = mb_substr( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ), 0, self::MAX_NAME );
		if ( '' !== $name ) {
			$customer['name'] = $name;
		}
		$phone = trim( (string) $order->get_billing_phone() );
		if ( self::valid_phone( $phone ) ) {
			$customer['phone'] = $phone;
		}
		$customer['metadata'] = array(
			'woo_customer_id' => (string) $order->get_customer_id(),
			'woo_site'        => StatusSync::site(),
		);

		return $customer;
	}

	/**
	 * Whether the API takes the phone. Shops collect all sorts, and one it doesn't take is simply left out.
	 *
	 * @param string $phone The billing phone.
	 */
	private static function valid_phone( string $phone ): bool {
		return strlen( $phone ) <= self::MAX_PHONE
			&& 1 === preg_match( '/^[0-9 +()\-.]+$/D', $phone )
			&& strlen( (string) preg_replace( '/[^0-9]/', '', $phone ) ) >= self::MIN_PHONE_DIGITS;
	}
}
