<?php
/**
 * The plugin's service container.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo;

use Routable\Woo\Vendor\Routable\Http\HttpClient;
use Routable\Woo\Admin\ConnectionService;
use Routable\Woo\Admin\PluginsPage;
use Routable\Woo\Admin\SettingsScreen;
use Routable\Woo\Admin\Wizard;
use Routable\Woo\Api\AccountCheck;
use Routable\Woo\Api\ClientFactory;
use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Frontend\Assets;
use Routable\Woo\Frontend\ReturnPage;
use Routable\Woo\Payments\Customers;
use Routable\Woo\Payments\ManualRefundNote;
use Routable\Woo\Payments\PayLaterOrders;
use Routable\Woo\Payments\OrderLock;
use Routable\Woo\Payments\PaymentProcessor;
use Routable\Woo\Payments\Refunds;
use Routable\Woo\Payments\StatusSync;
use Routable\Woo\Rest\StatusController;
use Routable\Woo\Rest\WebhookController;
use Routable\Woo\Settings\Options;
use Routable\Woo\Support\Logger;
use Routable\Woo\Webhooks\EndpointManager;
use Routable\Woo\Webhooks\EventHandler;

/**
 * Builds the plugin's objects.
 *
 * Every getter builds a fresh object from the settings as they are now (WordPress caches the option, so this is
 * cheap): after the wizard saves a connection, the next getter call already uses it. Components (the
 * {@see Registrable}s) take this container and resolve what they need inside their hooks, never at register().
 *
 * Tests pass an SDK {@see HttpClient} fake, so no request leaves the process.
 */
final class Services {

	/**
	 * Builds the container.
	 *
	 * @param HttpClient|null $http How SDK requests are sent; null for the SDK's cURL client.
	 */
	public function __construct( private readonly ?HttpClient $http = null ) {}

	/**
	 * The settings as saved now.
	 */
	public function options(): Options {
		return Options::load();
	}

	/**
	 * SDK clients for the saved connection (or for credentials being checked).
	 */
	public function clients(): ClientFactory {
		return new ClientFactory( $this->options(), $this->http );
	}

	/**
	 * WooCommerce's logger, source `wp-routable`, secrets stripped.
	 */
	public function logger(): Logger {
		return new Logger( $this->options() );
	}

	/**
	 * Checks and saves a connection; lists routing profiles and checkout brands.
	 */
	public function connection(): ConnectionService {
		return new ConnectionService( $this->options(), $this->clients() );
	}

	/**
	 * The account's webhook endpoint for this site.
	 */
	public function webhooks(): EndpointManager {
		return new EndpointManager( $this->options(), $this->clients(), $this->logger() );
	}

	/**
	 * Per-order locks around payment creation.
	 */
	public function locks(): OrderLock {
		return new OrderLock();
	}

	/**
	 * Applies a payment's status to its order.
	 */
	public function status(): StatusSync {
		return new StatusSync( $this->clients(), $this->locks(), $this->logger() );
	}

	/**
	 * The "Confirming your order" page.
	 */
	public function return_page(): ReturnPage {
		return new ReturnPage( $this );
	}

	/**
	 * Creates payments for orders (redirect and inline).
	 */
	public function processor(): PaymentProcessor {
		return new PaymentProcessor( $this->options(), $this->clients(), $this->locks(), $this->status(), $this->return_page(), $this->logger(), new Customers( $this->options() ) );
	}

	/**
	 * WooCommerce refunds to Routable refunds, and back.
	 */
	public function refunds(): Refunds {
		return new Refunds( $this->clients(), $this->options(), $this->locks(), $this->logger() );
	}

	/**
	 * Acts on verified webhook events.
	 */
	public function events(): EventHandler {
		return new EventHandler( $this->status(), $this->refunds(), $this->logger() );
	}

	/**
	 * Scripts, styles and the data passed to them.
	 */
	public function assets(): Assets {
		return new Assets( $this );
	}

	/**
	 * The gateway's settings screen.
	 */
	public function settings_screen(): SettingsScreen {
		return new SettingsScreen( $this );
	}

	/**
	 * The setup wizard.
	 */
	public function wizard(): Wizard {
		return new Wizard( $this );
	}

	/**
	 * The components {@see Plugin::init()} registers, in order.
	 *
	 * @return list<Registrable>
	 */
	public function components(): array {
		return array(
			$this->settings_screen(),
			$this->wizard(),
			new PluginsPage( $this ),
			new WebhookController( $this ),
			new StatusController( $this ),
			new AccountCheck( $this ),
			$this->return_page(),
			$this->assets(),
			new ManualRefundNote(),
			new PayLaterOrders(),
		);
	}
}
