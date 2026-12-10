<?php
/**
 * The account's webhook endpoint for this site.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Webhooks;

use Routable\Woo\Vendor\Routable\Enum\WebhookEndpointStatus;
use Routable\Woo\Vendor\Routable\Exception\ApiException;
use Routable\Woo\Vendor\Routable\Exception\AuthenticationException;
use Routable\Woo\Vendor\Routable\Exception\InvalidRequestException;
use Routable\Woo\Vendor\Routable\Exception\NotFoundException;
use Routable\Woo\Vendor\Routable\Exception\PermissionException;
use Routable\Woo\Vendor\Routable\Exception\RoutableException;
use Routable\Woo\Vendor\Routable\Exception\TransportException;
use Routable\Woo\Vendor\Routable\Resource\WebhookEndpoint;
use Routable\Woo\Vendor\Routable\RoutableClient;
use Routable\Woo\Api\ClientFactory;
use Routable\Woo\Api\NotConnectedException;
use Routable\Woo\Settings\Options;
use Routable\Woo\Support\Logger;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The exceptions carry plain translated text, escaped where the admin shows it.

/**
 * Owner: builder 2 (builder 1 calls it from the wizard and the Webhooks tab).
 *
 * Creates one endpoint at {@see self::url()} for {@see self::EVENTS} and saves its ID and signing secret (the
 * secret is returned only on create and roll). `ensure()`:
 * - the saved endpoint, when the API still has it: kept; put right (URL, events, enabled) when it drifted; rolled
 *   when its secret isn't saved;
 * - else an endpoint already at this URL (from an earlier install): reused, its secret rolled;
 * - else a new one.
 * The URL must be https (the API refuses others): on an http site it throws with a message saying so. Every
 * failure is a `\RuntimeException` with a short translated message for the merchant; the API's own text and the
 * secret are never shown or logged.
 */
final class EndpointManager {

	/** The events the plugin acts on. */
	public const EVENTS = array(
		'payment.succeeded',
		'payment.failed',
		'payment.canceled',
		'payment.expired',
		'payment.requires_action',
		'payment.partially_paid',
		'payment.late_payment',
		'refund.succeeded',
		'refund.failed',
		'dispute.opened',
		'dispute.won',
		'dispute.lost',
	);

	/** The endpoint's description in the dashboard. */
	private const DESCRIPTION = 'WooCommerce';

	/**
	 * Builds it.
	 *
	 * @param Options       $options The settings.
	 * @param ClientFactory $clients SDK clients.
	 * @param Logger        $logger  The logger.
	 */
	public function __construct(
		private readonly Options $options,
		private readonly ClientFactory $clients,
		private readonly Logger $logger,
	) {}

	/**
	 * This site's webhook URL: `rest_url( 'routable/v1/webhook' )`.
	 */
	public function url(): string {
		return rest_url( 'routable/v1/webhook' );
	}

	/**
	 * Makes sure the endpoint exists, is enabled and its secret is saved.
	 *
	 * @throws \RuntimeException With a translated message for the merchant (http site, API error).
	 */
	public function ensure(): WebhookEndpoint {
		$url = $this->url();
		if ( ! str_starts_with( $url, 'https://' ) ) {
			throw self::refusal( __( 'Webhooks need your site on https. Switch the site address to https and try again.', 'wp-routable' ) );
		}
		$client = $this->client();

		try {
			$endpoint = $this->saved( $client );
			if ( null !== $endpoint && '' === $this->options->get( Options::WEBHOOK_SECRET ) ) {
				$endpoint = $this->roll( $client, $endpoint );
			}
			$endpoint ??= $this->found( $client, $url );
			$endpoint ??= $this->create( $client, $url );

			return $this->put_right( $client, $endpoint, $url );
		} catch ( RoutableException $e ) {
			throw $this->failure( 'Webhook endpoint not set up.', $e );
		}
	}

	/**
	 * Adds the events this version acts on to the saved endpoint, for a store set up by an earlier one. Changes nothing
	 * else, and makes no endpoint: one the merchant deleted or turned off stays that way. A failure is only logged, and
	 * tried again at the next daily check.
	 */
	public function add_events(): void {
		try {
			$client   = $this->clients->client();
			$endpoint = $this->saved( $client );
			if ( null === $endpoint || in_array( '*', $endpoint->enabledEvents, true ) ) {
				return;
			}
			$missing = array_values( array_diff( self::EVENTS, $endpoint->enabledEvents ) );
			if ( array() === $missing ) {
				return;
			}
			$client->webhookEndpoints->update( $endpoint->id, array( 'enabled_events' => array_merge( array_values( $endpoint->enabledEvents ), $missing ) ) );
			$this->logger->info( 'Webhook events added.', array( 'webhook_endpoint_id' => $endpoint->id ) );
		} catch ( NotConnectedException $e ) {
			unset( $e ); // Nothing to add to.
		} catch ( RoutableException $e ) {
			$this->logger->warning( 'Webhook events not added.', self::error_context( $e, $this->options->get( Options::WEBHOOK_ENDPOINT_ID ) ) );
		}
	}

	/**
	 * The saved endpoint as the API has it now, or null when there's none (or it was deleted).
	 *
	 * @throws \RuntimeException The API didn't answer.
	 */
	public function status(): ?WebhookEndpoint {
		if ( '' === $this->options->get( Options::WEBHOOK_ENDPOINT_ID ) ) {
			return null;
		}

		try {
			return $this->saved( $this->clients->client() );
		} catch ( NotConnectedException $e ) {
			return null;
		} catch ( RoutableException $e ) {
			throw $this->failure( 'Webhook endpoint not checked.', $e );
		}
	}

	/**
	 * Deletes the saved endpoint (if the API still has it) and creates a new one.
	 *
	 * @throws \RuntimeException With a translated message for the merchant.
	 */
	public function recreate(): WebhookEndpoint {
		$this->delete_saved();

		return $this->without_saved()->ensure();
	}

	/**
	 * The merchant's Delete: deletes the saved endpoint and clears its settings. Refused, nothing changes, so the
	 * screen never says the webhook is gone while it still exists.
	 *
	 * @throws \RuntimeException With a translated message for the merchant.
	 */
	public function remove(): void {
		$this->delete_saved();
		$this->clear();
	}

	/**
	 * Disconnecting: deletes the saved endpoint and always clears its settings, as the keys are going too. Missing at
	 * the API is fine; a refusal is logged.
	 */
	public function delete(): void {
		$id = $this->options->get( Options::WEBHOOK_ENDPOINT_ID );
		if ( '' === $id && '' === $this->options->get( Options::WEBHOOK_SECRET ) ) {
			return;
		}
		if ( '' !== $id ) {
			try {
				$this->clients->client()->webhookEndpoints->delete( $id );
				$this->logger->info( 'Webhook endpoint deleted.', array( 'webhook_endpoint_id' => $id ) );
			} catch ( NotConnectedException | NotFoundException $e ) {
				unset( $e ); // Nothing to delete at the API.
			} catch ( RoutableException $e ) {
				$this->logger->warning( 'Webhook endpoint not deleted at Routable; settings cleared.', self::error_context( $e, $id ) );
			}
		}
		$this->clear();
	}

	/**
	 * The secret key or endpoint just changed: deletes the old connection's endpoint and clears its settings. An ID
	 * still saved means the same account, so the new key deletes it (the old one may be revoked already); else only the
	 * old key can reach it. Always clears, as {@see self::delete()} does.
	 *
	 * @param string $id     The endpoint's ID, read before the change.
	 * @param string $origin The old connection's endpoint.
	 * @param string $key    The old connection's secret key.
	 * @return bool False when it may still exist at the API; a refusal is logged.
	 */
	public function delete_old( string $id, string $origin, #[\SensitiveParameter] string $key ): bool {
		$deleted = true;
		try {
			$same_account = $id === $this->options->get( Options::WEBHOOK_ENDPOINT_ID );
			$client       = $same_account ? $this->clients->client() : $this->clients->client_for( $origin, $key );
			$client->webhookEndpoints->delete( $id );
			$this->logger->info( 'Webhook endpoint deleted.', array( 'webhook_endpoint_id' => $id ) );
		} catch ( NotFoundException $e ) {
			unset( $e ); // Gone already.
		} catch ( NotConnectedException $e ) {
			unset( $e );
			$deleted = false;
		} catch ( RoutableException $e ) {
			$this->logger->warning( 'Old webhook endpoint not deleted at Routable; settings cleared.', self::error_context( $e, $id ) );
			$deleted = false;
		}
		$this->clear();

		return $deleted;
	}

	/**
	 * Deletes the saved endpoint at the API. Already gone is fine.
	 *
	 * @throws \RuntimeException With a translated message for the merchant.
	 */
	private function delete_saved(): void {
		$id = $this->options->get( Options::WEBHOOK_ENDPOINT_ID );
		if ( '' === $id ) {
			return;
		}
		try {
			$this->client()->webhookEndpoints->delete( $id );
			$this->logger->info( 'Webhook endpoint deleted.', array( 'webhook_endpoint_id' => $id ) );
		} catch ( NotFoundException $e ) {
			unset( $e ); // Gone already.
		} catch ( RoutableException $e ) {
			throw $this->failure( 'Webhook endpoint not deleted.', $e );
		}
	}

	/**
	 * The saved endpoint, or null when none is saved or the API no longer has it.
	 *
	 * @param RoutableClient $client The client.
	 * @throws RoutableException The API didn't answer.
	 */
	private function saved( RoutableClient $client ): ?WebhookEndpoint {
		$id = $this->options->get( Options::WEBHOOK_ENDPOINT_ID );
		if ( '' === $id ) {
			return null;
		}

		try {
			return $client->webhookEndpoints->retrieve( $id );
		} catch ( NotFoundException $e ) {
			$this->logger->info( 'Saved webhook endpoint no longer exists.', array( 'webhook_endpoint_id' => $id ) );

			return null;
		}
	}

	/**
	 * An endpoint already at this URL, with a new secret saved.
	 *
	 * @param RoutableClient $client The client.
	 * @param string         $url    This site's webhook URL.
	 * @throws RoutableException The API refused or didn't answer.
	 */
	private function found( RoutableClient $client, string $url ): ?WebhookEndpoint {
		foreach ( $client->webhookEndpoints->list() as $endpoint ) {
			if ( $endpoint->url === $url ) {
				return $this->roll( $client, $endpoint );
			}
		}

		return null;
	}

	/**
	 * A new endpoint, saved.
	 *
	 * @param RoutableClient $client The client.
	 * @param string         $url    This site's webhook URL.
	 * @throws RoutableException The API refused or didn't answer.
	 */
	private function create( RoutableClient $client, string $url ): WebhookEndpoint {
		$endpoint = $client->webhookEndpoints->create(
			array(
				'url'            => $url,
				'enabled_events' => self::EVENTS,
				'description'    => self::DESCRIPTION,
			)
		);
		$this->save( $endpoint );
		$this->logger->info( 'Webhook endpoint created.', array( 'webhook_endpoint_id' => $endpoint->id ) );

		return $endpoint;
	}

	/**
	 * Rolls an endpoint's secret and saves it.
	 *
	 * @param RoutableClient  $client   The client.
	 * @param WebhookEndpoint $endpoint The endpoint.
	 * @throws RoutableException The API refused or didn't answer.
	 */
	private function roll( RoutableClient $client, WebhookEndpoint $endpoint ): WebhookEndpoint {
		$rolled = $client->webhookEndpoints->rollSecret( $endpoint->id );
		$this->save( $rolled );
		$this->logger->info( 'Webhook endpoint secret rolled.', array( 'webhook_endpoint_id' => $rolled->id ) );

		return $rolled;
	}

	/**
	 * Updates an endpoint that's off, at another URL or short of events. The secret stays the same.
	 *
	 * @param RoutableClient  $client   The client.
	 * @param WebhookEndpoint $endpoint The endpoint.
	 * @param string          $url      This site's webhook URL.
	 * @throws RoutableException The API refused or didn't answer.
	 */
	private function put_right( RoutableClient $client, WebhookEndpoint $endpoint, string $url ): WebhookEndpoint {
		$all_events = in_array( '*', $endpoint->enabledEvents, true ) || array() === array_diff( self::EVENTS, $endpoint->enabledEvents );
		if ( $endpoint->url === $url && $all_events && WebhookEndpointStatus::Enabled === $endpoint->status ) {
			return $endpoint;
		}
		$updated = $client->webhookEndpoints->update(
			$endpoint->id,
			array(
				'url'            => $url,
				'enabled_events' => self::EVENTS,
				'status'         => WebhookEndpointStatus::Enabled->value,
			)
		);
		$this->logger->info( 'Webhook endpoint updated.', array( 'webhook_endpoint_id' => $updated->id ) );

		return $updated;
	}

	/**
	 * Saves an endpoint's ID and secret (when the answer carries one).
	 *
	 * @param WebhookEndpoint $endpoint The endpoint, from create or roll.
	 */
	private function save( WebhookEndpoint $endpoint ): void {
		$changes = array( Options::WEBHOOK_ENDPOINT_ID => $endpoint->id );
		if ( null !== $endpoint->secret && '' !== $endpoint->secret ) {
			$changes[ Options::WEBHOOK_SECRET ] = $endpoint->secret;
		}
		$this->options->update( $changes );
	}

	/**
	 * Clears the saved endpoint.
	 */
	private function clear(): void {
		$this->options->update(
			array(
				Options::WEBHOOK_ENDPOINT_ID => '',
				Options::WEBHOOK_SECRET      => '',
			)
		);
	}

	/**
	 * A manager over the same settings without the saved endpoint (cleared in the option too).
	 */
	private function without_saved(): self {
		$this->clear();

		return new self(
			new Options(
				array(
					Options::WEBHOOK_ENDPOINT_ID => '',
					Options::WEBHOOK_SECRET      => '',
				) + $this->options->all()
			),
			$this->clients,
			$this->logger
		);
	}

	/**
	 * The client for the saved connection.
	 *
	 * @throws \RuntimeException No saved connection.
	 */
	private function client(): RoutableClient {
		try {
			return $this->clients->client();
		} catch ( NotConnectedException $e ) {
			throw self::refusal( __( 'Connect your Routable account first.', 'wp-routable' ), $e );
		}
	}

	/**
	 * Logs an API failure and turns it into a merchant message.
	 *
	 * @param string            $log What didn't happen, for the log.
	 * @param RoutableException $e   The failure.
	 */
	private function failure( string $log, RoutableException $e ): \RuntimeException {
		$this->logger->warning( $log, self::error_context( $e, $this->options->get( Options::WEBHOOK_ENDPOINT_ID ) ) );

		$message = match ( true ) {
			$e instanceof TransportException      => __( 'Could not reach Routable. Please try again.', 'wp-routable' ),
			$e instanceof AuthenticationException => __( 'The secret key was refused. Check it on the Connection tab.', 'wp-routable' ),
			$e instanceof PermissionException     => __( 'The secret key can\'t manage webhooks. Use a key with full access.', 'wp-routable' ),
			$e instanceof InvalidRequestException && 'url' === $e->param => __( 'Routable refused this site\'s webhook URL. It must be public and use https.', 'wp-routable' ),
			$e instanceof InvalidRequestException => __( 'Routable refused the webhook endpoint. Delete an unused endpoint in your Routable dashboard and try again.', 'wp-routable' ),
			default                               => __( 'Could not set up the webhook. Please try again.', 'wp-routable' ),
		};

		return self::refusal( $message, $e );
	}

	/**
	 * A failure carrying a merchant message: plain text, escaped where it's shown.
	 *
	 * @param string          $message  The translated message.
	 * @param \Throwable|null $previous The cause.
	 */
	private static function refusal( string $message, ?\Throwable $previous = null ): \RuntimeException {
		return new \RuntimeException( $message, 0, $previous );
	}

	/**
	 * Log context of an API failure: codes and IDs only.
	 *
	 * @param RoutableException $e  The failure.
	 * @param string            $id The endpoint's ID, if known.
	 * @return array<string, mixed>
	 */
	private static function error_context( RoutableException $e, string $id ): array {
		$context = '' === $id ? array() : array( 'webhook_endpoint_id' => $id );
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
