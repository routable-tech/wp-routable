<?php
/**
 * Builds SDK clients.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Api;

use Routable\Woo\Vendor\Routable\Exception\InvalidArgumentException;
use Routable\Woo\Vendor\Routable\Http\HttpClient;
use Routable\Woo\Vendor\Routable\RoutableClient;
use Routable\Woo\Settings\Endpoint;
use Routable\Woo\Settings\Options;
use Routable\Woo\Support\ApiLogger;
use Routable\Woo\Support\Logger;

/**
 * Every SDK client the plugin uses comes from here: `base_url` from the saved endpoint
 * ({@see Endpoint::api_base()}), the saved secret key, the log hook ({@see ApiLogger}), and the injected HTTP client
 * (tests). Default timeout 60 s (sync payments wait up to 25 s on the API), 2 retries.
 */
final class ClientFactory {

	/** Whole-request timeout, in seconds. */
	public const TIMEOUT = 60;

	/** Retries of transport errors, 5xx, 429 and busy conflicts. */
	public const MAX_RETRIES = 2;

	/** {@see self::one_try_client()}'s whole-request timeout, in seconds. */
	public const ONE_TRY_TIMEOUT = 10;

	/**
	 * The longest one call can take: every try timing out, plus the SDK's longest wait (8 s) before each retry.
	 * Locks held around a call last at least this long.
	 */
	public const WORST_CASE_SECONDS = self::TIMEOUT * ( self::MAX_RETRIES + 1 ) + 8 * self::MAX_RETRIES;

	/**
	 * Builds it.
	 *
	 * @param Options         $options The settings.
	 * @param HttpClient|null $http    How requests are sent; null for the SDK's cURL client.
	 */
	public function __construct(
		private readonly Options $options,
		private readonly ?HttpClient $http = null,
	) {}

	/**
	 * A client for the saved connection.
	 *
	 * @throws NotConnectedException No saved connection, or one the SDK refuses.
	 */
	public function client(): RoutableClient {
		$this->check_connected();

		try {
			return $this->client_for( $this->options->endpoint(), $this->options->secret_key() );
		} catch ( InvalidArgumentException $e ) {
			throw new NotConnectedException( 'The saved Routable connection is not usable.', 0, $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A fixed plain message, never shown as HTML.
		}
	}

	/**
	 * A client for credentials being checked (the wizard, the Connection tab), before they're saved.
	 *
	 * @param string $origin     A normalised endpoint origin.
	 * @param string $secret_key The secret key.
	 * @throws \Routable\Woo\Vendor\Routable\Exception\InvalidArgumentException The SDK refused the options.
	 */
	public function client_for( string $origin, #[\SensitiveParameter] string $secret_key ): RoutableClient {
		return $this->build( $origin, $secret_key, self::TIMEOUT, self::MAX_RETRIES );
	}

	/**
	 * A client for the saved connection that gives up quickly: {@see self::ONE_TRY_TIMEOUT}, no retries. For a call the
	 * merchant's request mustn't wait on.
	 *
	 * @throws NotConnectedException No saved connection.
	 * @throws \Routable\Woo\Vendor\Routable\Exception\InvalidArgumentException The SDK refused the options.
	 */
	public function one_try_client(): RoutableClient {
		$this->check_connected();

		return $this->build( $this->options->endpoint(), $this->options->secret_key(), self::ONE_TRY_TIMEOUT, 0 );
	}

	/**
	 * A client.
	 *
	 * @param string $origin     A normalised endpoint origin.
	 * @param string $secret_key The secret key.
	 * @param int    $timeout    Whole-request timeout, in seconds.
	 * @param int    $retries    How many retries.
	 * @throws \Routable\Woo\Vendor\Routable\Exception\InvalidArgumentException The SDK refused the options.
	 */
	private function build( string $origin, #[\SensitiveParameter] string $secret_key, int $timeout, int $retries ): RoutableClient {
		$options = array(
			'base_url'    => Endpoint::api_base( $origin ),
			'timeout'     => $timeout,
			'max_retries' => $retries,
			'logger'      => new ApiLogger( new Logger( $this->options ) ),
		);
		if ( null !== $this->http ) {
			$options['http_client'] = $this->http;
		}

		return new RoutableClient( $secret_key, $options );
	}

	/**
	 * The account adapter for the saved connection.
	 *
	 * @throws NotConnectedException No saved connection.
	 */
	public function account(): Account {
		return new Account( $this->client() );
	}

	/**
	 * The account adapter for credentials being checked.
	 *
	 * @param string $origin     A normalised endpoint origin.
	 * @param string $secret_key The secret key.
	 * @throws InvalidArgumentException The SDK refused the options.
	 */
	public function account_for( string $origin, #[\SensitiveParameter] string $secret_key ): Account {
		return new Account( $this->client_for( $origin, $secret_key ) );
	}

	/**
	 * Refuses when nothing is saved.
	 *
	 * @throws NotConnectedException No saved connection.
	 */
	private function check_connected(): void {
		if ( ! $this->options->is_connected() ) {
			throw new NotConnectedException( 'Routable is not connected.' );
		}
	}
}
