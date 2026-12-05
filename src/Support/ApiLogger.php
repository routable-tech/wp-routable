<?php
/**
 * The SDK's log hook.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Support;

use Routable\Woo\Vendor\Routable\Log\LogEvent;
use Routable\Woo\Vendor\Routable\Log\LogEventType;
use Routable\Woo\Vendor\Routable\Log\Logger as SdkLogger;
use Routable\Woo\Vendor\Routable\Log\LogSanitizer;

/**
 * Every SDK client the plugin makes logs here ({@see \Routable\Woo\Api\ClientFactory}), so no code path can miss it.
 * Errors always go to the log; requests and responses only with their switch on ({@see Logger}).
 */
final class ApiLogger implements SdkLogger {

	/**
	 * Builds it.
	 *
	 * @param Logger $logger The plugin's log.
	 */
	public function __construct( private readonly Logger $logger ) {}

	/**
	 * Writes one event. The SDK ignores anything this throws.
	 *
	 * @param LogEvent $event The event.
	 */
	public function log( LogEvent $event ): void {
		$context = self::context( $event );

		match ( $event->type ) {
			LogEventType::Request  => $this->logger->request( 'API request.', array( 'event' => 'api_request' ) + $context, $event->body ),
			LogEventType::Response => $this->logger->response( 'API response.', array( 'event' => 'api_response' ) + $context, $event->body ),
			LogEventType::Error    => $this->logger->api_error( 'API error.', array( 'event' => 'api_error' ) + $context, $event->willRetry, $event->body ),
		};
	}

	/**
	 * The event's searchable fields. Empty ones are left out.
	 *
	 * @param LogEvent $event The event.
	 * @return array<string, bool|int|string>
	 */
	private static function context( LogEvent $event ): array {
		$context = self::ids( $event ) + array(
			'method'      => $event->method,
			'path'        => $event->path,
			'status'      => $event->status,
			'request_id'  => $event->requestId,
			'code'        => $event->errorCode,
			'error_type'  => $event->errorType,
			'attempt'     => $event->attempt,
			'duration_ms' => $event->durationMs,
			'will_retry'  => $event->willRetry ? true : null,
		);

		return array_filter( $context, static fn ( $value ): bool => null !== $value );
	}

	/**
	 * The payment and refund the event is about: from its path, else its body.
	 *
	 * @param LogEvent $event The event.
	 * @return array<string, string>
	 */
	private static function ids( LogEvent $event ): array {
		$body   = $event->body ?? array();
		$object = $body['object'] ?? null;
		$id     = is_string( $body['id'] ?? null ) && LogSanitizer::REMOVED !== $body['id'] ? $body['id'] : null;
		$parent = is_string( $body['payment_id'] ?? null ) && LogSanitizer::REMOVED !== $body['payment_id'] ? $body['payment_id'] : null;

		$payment_id = 1 === preg_match( '#/payments/(pay_[^/]+)#', $event->path, $match ) ? $match[1] : ( 'payment' === $object ? $id : $parent );
		$refund_id  = 1 === preg_match( '#/refunds/(re_[^/]+)#', $event->path, $match ) ? $match[1] : ( 'refund' === $object ? $id : null );

		return array_filter(
			array(
				'payment_id' => $payment_id,
				'refund_id'  => $refund_id,
			),
			static fn ( ?string $value ): bool => null !== $value
		);
	}
}
