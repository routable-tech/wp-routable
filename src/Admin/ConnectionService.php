<?php
/**
 * Checks and saves the connection; lists what the pickers offer.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Admin;

use Routable\Woo\Vendor\Routable\Exception\ApiException;
use Routable\Woo\Vendor\Routable\Exception\RoutableException;
use Routable\Woo\Vendor\Routable\Exception\TransportException;
use Routable\Woo\Api\AccountInfo;
use Routable\Woo\Api\ClientFactory;
use Routable\Woo\Api\NotConnectedException;
use Routable\Woo\Settings\Endpoint;
use Routable\Woo\Settings\Options;

/**
 * Used by the wizard's first step and the Connection tab.
 */
final class ConnectionService {

	/** A secret key: `sk_test_` or `sk_live_`, then letters and digits. */
	public const SECRET_KEY_PATTERN = '/^sk_(test|live)_[A-Za-z0-9]+$/D';

	/** A public key: `pk_test_` or `pk_live_`, then 32 letters and digits. */
	public const PUBLIC_KEY_PATTERN = '/^pk_(test|live)_[A-Za-z0-9]{32}$/D';

	/** Settings that belong to one account and environment: cleared when another is connected. */
	private const ACCOUNT_BOUND = array(
		Options::ROUTING_PROFILE,
		Options::CHECKOUT_BRAND,
		Options::WEBHOOK_ENDPOINT_ID,
		Options::WEBHOOK_SECRET,
	);

	/**
	 * Builds it.
	 *
	 * @param Options       $options The settings.
	 * @param ClientFactory $clients SDK clients.
	 */
	public function __construct(
		private readonly Options $options,
		private readonly ClientFactory $clients,
	) {}

	/**
	 * Normalises the endpoint, checks the keys' formats (`sk_test_`/`sk_live_`, `pk_test_`/`pk_live_` +
	 * 32 base62, same environment for both), calls GET /v1/account, and saves endpoint, keys and the account's ID,
	 * name, mode and livemode. When the account is Lite, the integration is set back to `redirect`. When the account
	 * changed, the routing profile, checkout brand and webhook endpoint settings are cleared.
	 *
	 * The public key may be left empty: redirect works without it; card fields need it.
	 *
	 * @param string $endpoint   What the merchant typed.
	 * @param string $secret_key The secret key.
	 * @param string $public_key The public key.
	 * @throws ConnectionException With a message for the merchant; nothing is saved.
	 */
	public function connect( string $endpoint, #[\SensitiveParameter] string $secret_key, string $public_key ): AccountInfo {
		try {
			$origin = Endpoint::normalise( $endpoint );
		} catch ( \InvalidArgumentException $e ) {
			throw new ConnectionException( $e->getMessage(), 'endpoint', $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Translated plain text, escaped where shown.
		}

		$secret_key = trim( $secret_key );
		$public_key = trim( $public_key );
		if ( 1 !== preg_match( self::SECRET_KEY_PATTERN, $secret_key, $secret_match ) ) {
			throw new ConnectionException( __( 'Enter a secret key that starts with sk_test_ or sk_live_.', 'wp-routable' ), 'secret_key' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text, escaped where shown.
		}
		$live = 'live' === $secret_match[1];
		if ( '' !== $public_key ) {
			if ( 1 !== preg_match( self::PUBLIC_KEY_PATTERN, $public_key, $public_match ) ) {
				throw new ConnectionException( __( 'Enter the whole public key from Developers in your Routable dashboard: pk_test_ or pk_live_ followed by 32 letters and digits.', 'wp-routable' ), 'public_key' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text, escaped where shown.
			}
			if ( $public_match[1] !== $secret_match[1] ) {
				throw new ConnectionException( __( 'The secret key and the public key are from different environments.', 'wp-routable' ), 'public_key' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text, escaped where shown.
			}
		}

		$info = $this->retrieve( fn () => $this->clients->account_for( $origin, $secret_key )->retrieve() );
		if ( $info->livemode !== $live ) {
			throw new ConnectionException( __( 'This key does not match the environment of the endpoint.', 'wp-routable' ), 'secret_key' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text, escaped where shown.
		}

		$changes = array(
			Options::ENDPOINT   => $origin,
			Options::SECRET_KEY => $secret_key,
			Options::PUBLIC_KEY => $public_key,
		) + $this->account_changes( $info );

		$same = $this->options->get( Options::ACCOUNT_ID ) === $info->id
			&& $this->options->endpoint() === $origin
			&& $this->options->yes( Options::ACCOUNT_LIVEMODE ) === $info->livemode;
		if ( ! $same ) {
			foreach ( self::ACCOUNT_BOUND as $key ) {
				$changes[ $key ] = '';
			}
		}

		$this->options->update( $changes );

		return $info;
	}

	/**
	 * Calls GET /v1/account with the saved connection and saves name, mode and livemode again (mode can change).
	 *
	 * @throws ConnectionException With a message for the merchant.
	 */
	public function refresh(): AccountInfo {
		$info = $this->retrieve( fn () => $this->clients->account()->retrieve() );
		$this->options->update( $this->account_changes( $info ) );

		return $info;
	}

	/**
	 * Clears the keys, the account and the webhook endpoint's settings, and turns the gateway off (the endpoint is
	 * kept to ease reconnecting). The webhook endpoint itself is deleted by the caller first, while the key works.
	 */
	public function disconnect(): void {
		$this->options->update(
			array(
				Options::ENABLED             => 'no',
				Options::SECRET_KEY          => '',
				Options::PUBLIC_KEY          => '',
				Options::ACCOUNT_ID          => '',
				Options::ACCOUNT_NAME        => '',
				Options::ACCOUNT_MODE        => '',
				Options::ACCOUNT_LIVEMODE    => 'no',
				Options::WEBHOOK_ENDPOINT_ID => '',
				Options::WEBHOOK_SECRET      => '',
			)
		);
	}

	/**
	 * Routing profiles for the picker: ID => name, '' => "Account default" first. Every page of the list.
	 *
	 * @return array<string, string>
	 * @throws ConnectionException The API didn't answer.
	 */
	public function routing_profiles(): array {
		return $this->picker(
			function (): iterable {
				foreach ( $this->clients->client()->routingProfiles->list( array( 'limit' => 100 ) )->autoPaging() as $profile ) {
					yield $profile->id => $profile->name;
				}
			}
		);
	}

	/**
	 * Checkout brands for the picker: ID => name, '' => "Account default" first. Every page of the list.
	 *
	 * @return array<string, string>
	 * @throws ConnectionException The API didn't answer.
	 */
	public function checkout_brands(): array {
		return $this->picker(
			function (): iterable {
				foreach ( $this->clients->client()->checkoutBrands->list( array( 'limit' => 100 ) )->autoPaging() as $brand ) {
					yield $brand->id => $brand->name;
				}
			}
		);
	}

	/**
	 * The settings an account answer sets.
	 *
	 * @param AccountInfo $info The account.
	 * @return array<string, string>
	 */
	private function account_changes( AccountInfo $info ): array {
		$changes = array(
			Options::ACCOUNT_ID       => $info->id,
			Options::ACCOUNT_NAME     => $info->name,
			Options::ACCOUNT_MODE     => $info->mode,
			Options::ACCOUNT_LIVEMODE => $info->livemode ? 'yes' : 'no',
		);
		if ( ! $info->is_pro() ) {
			$changes[ Options::INTEGRATION ] = 'redirect';
		}

		return $changes;
	}

	/**
	 * Runs an account call, turning every failure into a message for the merchant.
	 *
	 * @param callable $call The call.
	 * @phpstan-param callable(): AccountInfo $call
	 * @throws ConnectionException The call failed.
	 */
	private function retrieve( callable $call ): AccountInfo {
		try {
			return $call();
		} catch ( NotConnectedException $e ) {
			$failure = self::not_connected( $e );
		} catch ( TransportException $e ) {
			$failure = new ConnectionException( __( 'The endpoint could not be reached. Check it and try again.', 'wp-routable' ), 'endpoint', $e );
		} catch ( ApiException $e ) {
			$failure = match ( $e->httpStatus ) {
				401     => new ConnectionException( __( 'This secret key was not accepted.', 'wp-routable' ), 'secret_key', $e ),
				403     => new ConnectionException( __( 'This secret key cannot read the account. Use a key with full access.', 'wp-routable' ), 'secret_key', $e ),
				404     => self::not_routable( $e ),
				default => new ConnectionException( __( 'Routable could not check the connection. Please try again.', 'wp-routable' ), '', $e ),
			};
		} catch ( \UnexpectedValueException | \InvalidArgumentException $e ) {
			$failure = self::not_routable( $e );
		}

		throw $failure; // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Translated plain text, escaped where shown.
	}

	/**
	 * Lists a picker's choices after "Account default".
	 *
	 * @param callable $items The choices: ID => name.
	 * @phpstan-param callable(): iterable<string, string> $items
	 * @return array<string, string>
	 * @throws ConnectionException The list could not be loaded.
	 */
	private function picker( callable $items ): array {
		$choices = array( '' => __( 'Account default', 'wp-routable' ) );
		try {
			foreach ( $items() as $id => $name ) {
				$choices[ $id ] = $name;
			}

			return $choices;
		} catch ( NotConnectedException $e ) {
			$failure = self::not_connected( $e );
		} catch ( RoutableException | \UnexpectedValueException $e ) {
			$failure = new ConnectionException( __( 'Routable could not load the list. Please try again.', 'wp-routable' ), '', $e );
		}

		throw $failure; // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Translated plain text, escaped where shown.
	}

	/**
	 * Nothing is connected yet.
	 *
	 * @param \Throwable $previous The cause.
	 */
	private static function not_connected( \Throwable $previous ): ConnectionException {
		return new ConnectionException( __( 'Connect your Routable account first.', 'wp-routable' ), '', $previous );
	}

	/**
	 * Whatever answered isn't the Routable API.
	 *
	 * @param \Throwable $previous The cause.
	 */
	private static function not_routable( \Throwable $previous ): ConnectionException {
		return new ConnectionException( __( 'No Routable API answered at this endpoint.', 'wp-routable' ), 'endpoint', $previous );
	}
}
