<?php
/**
 * The daily check of the account's mode.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Api;

use Routable\Woo\Admin\ConnectionException;
use Routable\Woo\Contracts\Registrable;
use Routable\Woo\Services;

/**
 * Once a day (WP-Cron) saves the mode GET /v1/account answers, through
 * {@see \Routable\Woo\Admin\ConnectionService::refresh()}. A failed check keeps what's saved and tries again the next
 * day. It also adds to the saved webhook endpoint the events an earlier version of the plugin didn't ask for
 * ({@see \Routable\Woo\Webhooks\EndpointManager::add_events()}). The job is scheduled on `init`, not on activation, so a shop that updates by uploading a new ZIP gets it too.
 */
final class AccountCheck implements Registrable {

	public const HOOK = 'routable_daily_account_check';

	/** Seconds until the first check: connecting has just saved the mode. */
	private const FIRST_DELAY = 86400;

	/**
	 * Builds it.
	 *
	 * @param Services $services The container.
	 */
	public function __construct( private readonly Services $services ) {}

	/**
	 * Hooks the job and its schedule.
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'init', array( $this, 'schedule' ) );
	}

	/**
	 * Schedules the job if it isn't yet.
	 */
	public function schedule(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + self::FIRST_DELAY, 'daily', self::HOOK );
		}
	}

	/**
	 * Updates the saved account and adds the webhook events this version acts on, when connected.
	 */
	public function run(): void {
		if ( ! $this->services->options()->is_connected() ) {
			return;
		}
		try {
			$this->services->connection()->refresh();
		} catch ( ConnectionException $e ) {
			$this->services->logger()->warning( 'Daily account check failed; the saved mode is kept.', array( 'reason' => $e->getMessage() ) );
		}
		$this->services->webhooks()->add_events();
	}
}
