<?php
/**
 * Base for builder 1's admin tests: options and transients in memory, a fake API, redirects caught.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Admin;

use Brain\Monkey\Functions;
use Routable\Woo\Admin\CheckoutSettings;
use Routable\Woo\Plugin;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\TestCase;
use Routable\Woo\Tests\Unit\Api\FakeApi;

/**
 * `get_option` / `update_option` / `delete_option` and transients work on {@see self::$store}; `wp_safe_redirect`
 * throws {@see Redirected} so the `exit` after it is never reached.
 */
abstract class AdminTestCase extends TestCase {

	protected const ENDPOINT = 'https://api.example.com';

	protected const SECRET = 'sk_test_abc123';

	protected const PUBLIC = 'pk_test_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

	protected FakeApi $api;

	/**
	 * The options table.
	 *
	 * @var array<string, mixed>
	 */
	protected array $store = array();

	/**
	 * Transients: name => value.
	 *
	 * @var array<string, mixed>
	 */
	protected array $transients = array();

	protected function setUp(): void {
		parent::setUp();
		$this->api                 = new FakeApi();
		$this->store               = array();
		$this->transients          = array();
		$_GET                      = array();
		$_POST                     = array();
		$_REQUEST                  = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->alias( static fn ( $value ): string => trim( (string) $value ) );
		Functions\when( 'sanitize_textarea_field' )->alias( static fn ( $value ): string => trim( (string) $value ) );
		Functions\when( 'sanitize_key' )->alias( static fn ( $value ): string => (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ) );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'get_current_user_id' )->justReturn( 7 );
		Functions\when( 'get_option' )->alias( fn ( string $name, $fallback = false ) => $this->store[ $name ] ?? $fallback );
		Functions\when( 'update_option' )->alias(
			function ( string $name, $value ): bool {
				$this->store[ $name ] = $value;

				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			function ( string $name ): bool {
				unset( $this->store[ $name ] );

				return true;
			}
		);
		Functions\when( 'get_transient' )->alias( fn ( string $name ) => $this->transients[ $name ] ?? false );
		Functions\when( 'set_transient' )->alias(
			function ( string $name, $value ): bool {
				$this->transients[ $name ] = $value;

				return true;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			function ( string $name ): bool {
				unset( $this->transients[ $name ] );

				return true;
			}
		);
		Functions\when( 'wp_safe_redirect' )->alias(
			static function ( string $url ): never {
				throw new Redirected( $url );
			}
		);
		Functions\when( 'admin_url' )->alias( static fn ( string $path = '' ): string => 'https://shop.example/wp-admin/' . ltrim( $path, '/' ) );
		Functions\when( 'add_query_arg' )->alias(
			static function ( array $args, string $url ): string {
				return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $args );
			}
		);
		Functions\when( 'rest_url' )->alias( static fn ( string $path = '' ): string => 'https://shop.example/wp-json/' . ltrim( $path, '/' ) );
		Functions\when( 'home_url' )->alias( static fn ( string $path = '' ): string => 'https://shop.example' . $path );
		Functions\when( 'current_user_can' )->alias( fn ( string $capability ): bool => in_array( $capability, $this->capabilities, true ) );
		Functions\when( 'wp_die' )->alias(
			static function ( $message = '' ): never {
				throw new Died( is_string( $message ) ? $message : 'died' );
			}
		);
		Functions\when( 'check_admin_referer' )->alias(
			function ( string $action, string $name ): int {
				$sent = $_REQUEST[ $name ] ?? null; // phpcs:ignore WordPress.Security
				if ( 'nonce-' . $action !== $sent ) {
					throw new Died( 'bad nonce' );
				}

				return 1;
			}
		);
		Functions\when( 'wp_verify_nonce' )->alias( static fn ( $nonce, string $action ) => 'nonce-' . $action === $nonce ? 1 : false );
		Functions\when( 'wp_nonce_field' )->alias(
			static function ( string $action, string $name ): string {
				echo '<input type="hidden" name="' . $name . '" value="nonce-' . $action . '">'; // phpcs:ignore WordPress.Security.EscapeOutput

				return '';
			}
		);
		Functions\when( 'plugin_dir_path' )->justReturn( dirname( __DIR__, 4 ) . '/' );
		Functions\when( 'plugin_dir_url' )->justReturn( 'https://shop.example/wp-content/plugins/wp-routable/' );
		Functions\when( 'plugin_basename' )->justReturn( 'wp-routable/wp-routable.php' );
		Functions\when( 'register_activation_hook' )->justReturn( null );
		Functions\when( 'register_deactivation_hook' )->justReturn( null );
		Plugin::boot( dirname( __DIR__, 4 ) . '/wp-routable.php' );

		$this->logged = array();
		$logger       = \Mockery::mock( \WC_Logger_Interface::class );
		$logger->shouldReceive( 'log' )->andReturnUsing(
			function ( string $level, string $message, array $context = array() ): void {
				$this->logged[] = $level . ' ' . $message . ' ' . (string) json_encode( $context );
			}
		);
		Functions\when( 'wc_get_logger' )->justReturn( $logger );
	}

	/**
	 * Every line logged.
	 *
	 * @var list<string>
	 */
	protected array $logged = array();

	/**
	 * The current user's capabilities.
	 *
	 * @var list<string>
	 */
	protected array $capabilities = array( 'manage_woocommerce' );

	/**
	 * Posts a form with a nonce for an action.
	 *
	 * @param array<string, mixed> $fields     The fields.
	 * @param string               $action     The nonce action.
	 * @param string               $nonce_name The nonce field.
	 */
	protected function post_form( array $fields, string $action = '', string $nonce_name = '_routable_nonce' ): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $fields;
		if ( '' !== $action ) {
			$_POST[ $nonce_name ] = 'nonce-' . $action;
		}
		$_REQUEST = $_POST + $_GET;
	}

	/**
	 * Settings values under the gateway's field names.
	 *
	 * @param array<string, mixed> $values Setting => value.
	 * @return array<string, mixed>
	 */
	protected static function named( array $values ): array {
		$named = array();
		foreach ( $values as $key => $value ) {
			$named[ CheckoutSettings::name( $key ) ] = $value;
		}

		return $named;
	}

	/**
	 * Runs a handler that should redirect, and returns where to.
	 *
	 * @param callable $handler The handler.
	 */
	protected function redirected( callable $handler ): string {
		try {
			$handler();
		} catch ( Redirected $r ) {
			return $r->url;
		}
		$this->fail( 'Expected a redirect.' );
	}

	/**
	 * The notices waiting for the next page.
	 *
	 * @return list<array{type: string, message: string}>
	 */
	protected function flashed(): array {
		$flash = $this->transients['routable_notice_7'] ?? array();

		return is_array( $flash ) && isset( $flash['notices'] ) ? $flash['notices'] : array();
	}

	protected function tearDown(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		parent::tearDown();
	}

	/**
	 * Saves settings.
	 *
	 * @param array<string, string> $values Key => value.
	 */
	protected function save( array $values ): void {
		$this->store[ Options::OPTION ] = $values + ( $this->store[ Options::OPTION ] ?? array() );
	}

	/**
	 * Saves a connected Pro sandbox shop.
	 *
	 * @param array<string, string> $override Settings to change.
	 */
	protected function connect_shop( array $override = array() ): void {
		$this->save(
			$override + array(
				Options::ENDPOINT         => self::ENDPOINT,
				Options::SECRET_KEY       => self::SECRET,
				Options::PUBLIC_KEY       => self::PUBLIC,
				Options::ACCOUNT_ID       => 'acct_1',
				Options::ACCOUNT_NAME     => 'Example Shop',
				Options::ACCOUNT_MODE     => 'pro',
				Options::ACCOUNT_LIVEMODE => 'no',
				Options::INSTALL_ID       => 'a1b2c3d4e5f6',
			)
		);
	}

	/**
	 * A saved setting.
	 *
	 * @param string $key The key.
	 */
	protected function saved( string $key ): string {
		return Options::load()->get( $key );
	}

	/**
	 * Whatever an output-producing call printed.
	 *
	 * @param callable $render The call.
	 */
	protected function capture( callable $render ): string {
		ob_start();
		try {
			$render();
		} finally {
			$html = (string) ob_get_clean();
		}

		return $html;
	}
}
