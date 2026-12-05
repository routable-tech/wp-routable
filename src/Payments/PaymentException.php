<?php
/**
 * A payment that can't go ahead.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Payments;

/**
 * The message is translated, plain text and safe to show the customer as a checkout notice (a decline's own
 * message, or a short general one): never an API error's raw text, a key or card data. The cause is logged.
 */
final class PaymentException extends \RuntimeException {

	/**
	 * Builds it.
	 *
	 * @param string          $message  Translated, plain text, for the customer.
	 * @param \Throwable|null $previous The cause.
	 */
	public function __construct( string $message, ?\Throwable $previous = null ) {
		parent::__construct( $message, 0, $previous );
	}
}
