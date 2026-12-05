<?php
/**
 * Tests for PluginsPage.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Admin;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Admin\PluginsPage;
use Routable\Woo\Services;
use Routable\Woo\Settings\Options;

final class PluginsPageTest extends AdminTestCase {

	protected array $capabilities = array( 'activate_plugins' );

	private function page(): PluginsPage {
		return new PluginsPage( new Services( $this->api ) );
	}

	/**
	 * The saved keep switch.
	 */
	private function kept(): string {
		return Options::load()->get( Options::KEEP_DATA );
	}

	public function testItHooksThePluginsPage(): void {
		$page = $this->page();

		$page->register();

		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( $page, 'enqueue' ) ) );
		$this->assertNotFalse( has_action( 'admin_footer-plugins.php', array( $page, 'render' ) ) );
		$this->assertNotFalse( has_action( 'admin_post_' . PluginsPage::ACTION, array( $page, 'handle' ) ) );
	}

	/**
	 * When the bundle loads.
	 *
	 * @return array<string, array{0: string, 1: list<string>, 2: bool}>
	 */
	public static function screens(): array {
		return array(
			'the plugins page'      => array( 'plugins.php', array( 'activate_plugins' ), true ),
			'another page'          => array( 'index.php', array( 'activate_plugins' ), false ),
			'a user who cannot act' => array( 'plugins.php', array(), false ),
		);
	}

	/**
	 * The admin bundle on the Plugins page only.
	 *
	 * @param string       $hook         The screen.
	 * @param list<string> $capabilities The user's capabilities.
	 * @param bool         $want         Whether it loads.
	 */
	#[DataProvider( 'screens' )]
	public function testEnqueue( string $hook, array $capabilities, bool $want ): void {
		$this->capabilities = $capabilities;
		$loaded             = false;
		Functions\when( 'wp_enqueue_style' )->justReturn( null );
		Functions\when( 'wp_enqueue_script' )->alias(
			static function () use ( &$loaded ): void {
				$loaded = true;
			}
		);
		Functions\when( 'wp_add_inline_script' )->justReturn( true );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wp_set_script_translations' )->justReturn( true );

		$this->page()->enqueue( $hook );

		$this->assertSame( $want, $loaded );
	}

	public function testTheDialogWarnsAndIsOffByDefault(): void {
		ob_start();
		$this->page()->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'data-routable-deactivate', $html );
		$this->assertStringContainsString( 'data-routable-plugin="wp-routable/wp-routable.php"', $html );
		$this->assertStringContainsString( 'value="' . PluginsPage::ACTION . '"', $html );
		$this->assertStringContainsString( 'nonce-' . PluginsPage::ACTION, $html );
		$this->assertStringContainsString( 'permanently deleted', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="' . PluginsPage::KEEP_FIELD . '"[^>]*checked/', $html );
	}

	public function testTheDialogShowsAKeepChoiceAlreadyMade(): void {
		$this->store[ Options::OPTION ] = array( Options::KEEP_DATA => 'yes' );

		ob_start();
		$this->page()->render();
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '/name="' . PluginsPage::KEEP_FIELD . '"[^>]*checked/', $html );
	}

	public function testNoDialogForAUserWhoCannotAct(): void {
		$this->capabilities = array();

		ob_start();
		$this->page()->render();

		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * What deactivating saves.
	 *
	 * @return array<string, array{0: string, 1: array<string, string>, 2: string}>
	 */
	public static function choices(): array {
		return array(
			'ticked'              => array( 'no', array( PluginsPage::KEEP_FIELD => 'yes' ), 'yes' ),
			'not ticked'          => array( 'no', array(), 'no' ),
			'unticked after keep' => array( 'yes', array(), 'no' ),
		);
	}

	/**
	 * The choice is saved and the plugin deactivated.
	 *
	 * @param string                $before The saved switch.
	 * @param array<string, string> $fields What's posted.
	 * @param string                $want   The saved switch after.
	 */
	#[DataProvider( 'choices' )]
	public function testDeactivatingSavesTheChoice( string $before, array $fields, string $want ): void {
		$this->store[ Options::OPTION ] = array(
			Options::KEEP_DATA  => $before,
			Options::SECRET_KEY => self::SECRET,
		);
		Functions\when( 'wp_create_nonce' )->alias( static fn ( string $action ): string => 'nonce-' . $action );
		$this->post_form( $fields, PluginsPage::ACTION );

		try {
			$this->page()->handle();
			$this->fail( 'No redirect.' );
		} catch ( Redirected $e ) {
			$this->assertSame(
				'Redirected to https://shop.example/wp-admin/plugins.php?action=deactivate&plugin=wp-routable%2Fwp-routable.php&_wpnonce=nonce-deactivate-plugin_wp-routable%2Fwp-routable.php',
				$e->getMessage()
			);
		}
		$this->assertSame( $want, $this->kept() );
		$this->assertSame( self::SECRET, Options::load()->secret_key(), 'Other settings are left.' );
	}

	public function testABadNonceChangesNothing(): void {
		$this->post_form( array( PluginsPage::KEEP_FIELD => 'yes' ) );

		try {
			$this->page()->handle();
			$this->fail( 'Not refused.' );
		} catch ( Died $e ) {
			$this->assertSame( 'no', $this->kept() );
		}
	}

	public function testAUserWhoCannotActChangesNothing(): void {
		$this->capabilities = array( 'manage_woocommerce' );
		$this->post_form( array( PluginsPage::KEEP_FIELD => 'yes' ), PluginsPage::ACTION );

		try {
			$this->page()->handle();
			$this->fail( 'Not refused.' );
		} catch ( Died $e ) {
			$this->assertSame( 'no', $this->kept() );
		}
	}
}
