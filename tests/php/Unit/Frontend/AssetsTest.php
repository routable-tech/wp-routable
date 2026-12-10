<?php
/**
 * Tests for the front end's scripts, styles and the data passed to them.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Frontend;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Frontend\Assets;
use Routable\Woo\Plugin;
use Routable\Woo\Services;
use Routable\Woo\Settings\Options;
use Routable\Woo\Tests\TestCase;

final class AssetsTest extends TestCase {

	private const PUBLIC_KEY = 'pk_test_abcdefghijklmnopqrstuvwxyz012345';

	private const INLINE = array(
		Options::ENABLED        => 'yes',
		Options::ENDPOINT       => 'https://api.example.com',
		Options::SECRET_KEY     => 'sk_test_topsecretkey',
		Options::PUBLIC_KEY     => self::PUBLIC_KEY,
		Options::ACCOUNT_ID     => 'acct_1',
		Options::ACCOUNT_MODE   => 'pro',
		Options::INTEGRATION    => 'inline',
		Options::WEBHOOK_SECRET => 'whsec_topsecretwebhook',
		Options::DESCRIPTION    => 'Pay by card.',
	);

	private const PLUGIN_URL = 'https://shop.example/wp-content/plugins/wp-routable/';

	/**
	 * The plugin directory (a temporary one, with build/*.asset.php files).
	 *
	 * @var string
	 */
	private string $dir;

	/**
	 * Scripts registered: handle => [src, deps, ver, args].
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private array $scripts = array();

	/**
	 * Styles registered: handle => [src, deps, ver].
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private array $styles = array();

	/**
	 * Calls of the other script functions: [function, ...args].
	 *
	 * @var list<array<mixed>>
	 */
	private array $calls = array();

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'determine_locale' )->justReturn( 'es_ES' );

		$this->dir = sys_get_temp_dir() . '/wp-routable-assets-' . bin2hex( random_bytes( 4 ) ) . '/';
		mkdir( $this->dir . 'build', 0777, true );
		file_put_contents( $this->dir . 'build/classic.asset.php', "<?php return array( 'dependencies' => array( 'wp-i18n' ), 'version' => 'c1' );" );
		file_put_contents( $this->dir . 'build/blocks.asset.php', "<?php return array( 'dependencies' => array( 'react', 'wc-blocks-registry', 'wc-settings' ), 'version' => 'b1' );" );
		file_put_contents( $this->dir . 'build/confirm.asset.php', "<?php return array( 'dependencies' => array( 'wp-i18n' ), 'version' => 'f1' );" );

		Functions\when( 'plugin_dir_path' )->justReturn( $this->dir );
		Functions\when( 'plugin_dir_url' )->justReturn( self::PLUGIN_URL );
		Functions\when( 'register_activation_hook' )->justReturn( null );
		Functions\when( 'register_deactivation_hook' )->justReturn( null );
		Plugin::boot( $this->dir . 'wp-routable.php' );

		Functions\when( 'wp_json_encode' )->alias( static fn( $data ) => json_encode( $data ) );
		Functions\when( 'wp_script_is' )->alias( fn( string $handle ) => isset( $this->scripts[ $handle ] ) );
		Functions\when( 'wp_style_is' )->alias( fn( string $handle ) => isset( $this->styles[ $handle ] ) );
		Functions\when( 'wp_register_script' )->alias(
			function ( string $handle, string $src, array $deps = array(), $ver = false, $args = array() ): bool {
				$this->scripts[ $handle ] = array( $src, $deps, $ver, $args );
				return true;
			}
		);
		Functions\when( 'wp_register_style' )->alias(
			function ( string $handle, string|false $src, array $deps = array(), $ver = false ): bool {
				$this->styles[ $handle ] = array( $src, $deps, $ver );
				return true;
			}
		);
		foreach ( array( 'wp_set_script_translations', 'wp_style_add_data', 'wp_enqueue_script', 'wp_add_inline_script', 'wp_enqueue_style', 'wp_add_inline_style' ) as $name ) {
			Functions\when( $name )->alias(
				function ( ...$args ) use ( $name ): bool {
					$this->calls[] = array_merge( array( $name ), $args );
					return true;
				}
			);
		}
	}

	protected function tearDown(): void {
		foreach ( (array) glob( $this->dir . 'build/*' ) as $file ) {
			unlink( (string) $file );
		}
		rmdir( $this->dir . 'build' );
		rmdir( $this->dir );
		parent::tearDown();
	}

	/**
	 * Assets over the given saved settings.
	 *
	 * @param array<string, string> $settings Saved settings.
	 */
	private function assets( array $settings ): Assets {
		Functions\when( 'get_option' )->justReturn( $settings );

		return new Assets( new Services() );
	}

	/**
	 * The recorded calls of one function, without its name.
	 *
	 * @param string $name Function.
	 * @return list<array<mixed>>
	 */
	private function calls_of( string $name ): array {
		$calls = array();
		foreach ( $this->calls as $call ) {
			if ( $call[0] === $name ) {
				$calls[] = array_slice( $call, 1 );
			}
		}
		return $calls;
	}

	/**
	 * Stubs the conditional tags of a page.
	 *
	 * @param bool $checkout       is_checkout().
	 * @param bool $pay_page       is_checkout_pay_page().
	 * @param bool $order_received is_order_received_page().
	 * @param bool $block          has_block( 'woocommerce/checkout' ).
	 */
	private function page( bool $checkout, bool $pay_page = false, bool $order_received = false, bool $block = false ): void {
		Functions\when( 'is_checkout' )->justReturn( $checkout );
		Functions\when( 'is_checkout_pay_page' )->justReturn( $pay_page );
		Functions\when( 'is_order_received_page' )->justReturn( $order_received );
		Functions\when( 'has_block' )->alias( static fn( string $name ) => $block && 'woocommerce/checkout' === $name );
	}

	public function testTheHandlesAreTheDocumentedOnes(): void {
		$this->assertSame( 'routable-elements', Assets::ELEMENTS );
		$this->assertSame( 'wp-routable-classic', Assets::CLASSIC );
		$this->assertSame( 'wp-routable-blocks', Assets::BLOCKS );
		$this->assertSame( 'wp-routable-confirm', Assets::CONFIRM );
		$this->assertSame( 'wp-routable-admin', Assets::ADMIN );
	}

	public function testRegisterHooksTheScriptsBeforeTheClassicEnqueue(): void {
		$assets = $this->assets( array() );
		Actions\expectAdded( 'wp_enqueue_scripts' )->once()->with( array( $assets, 'register_scripts' ), 5 );
		Actions\expectAdded( 'wp_enqueue_scripts' )->once()->with( array( $assets, 'enqueue_checkout' ) );

		$assets->register();
	}

	public function testInlineRegistersTheCardFieldsScriptAndEveryBundle(): void {
		$this->assets( self::INLINE )->register_scripts();

		$this->assertSame(
			array( 'https://pay.example.com/elements/v1/elements.js', array(), null, array( 'in_footer' => true ) ),
			$this->scripts[ Assets::ELEMENTS ]
		);
		$this->assertSame(
			array( self::PLUGIN_URL . 'build/classic.js', array( 'wp-i18n', 'jquery', Assets::ELEMENTS ), 'c1', array( 'in_footer' => true ) ),
			$this->scripts[ Assets::CLASSIC ]
		);
		$this->assertSame(
			array( self::PLUGIN_URL . 'build/blocks.js', array( 'react', 'wc-blocks-registry', 'wc-settings', Assets::ELEMENTS ), 'b1', array( 'in_footer' => true ) ),
			$this->scripts[ Assets::BLOCKS ]
		);
		$this->assertSame(
			array( self::PLUGIN_URL . 'build/confirm.js', array( 'wp-i18n' ), 'f1', array( 'in_footer' => true ) ),
			$this->scripts[ Assets::CONFIRM ]
		);
		$this->assertSame( array( self::PLUGIN_URL . 'build/confirm.css', array(), 'f1' ), $this->styles[ Assets::CONFIRM ] );
		$this->assertSame( array( array( Assets::CONFIRM, 'rtl', 'replace' ) ), $this->calls_of( 'wp_style_add_data' ) );
		$this->assertArrayNotHasKey( Assets::ADMIN, $this->scripts );
	}

	public function testEveryBundleGetsItsScriptTranslations(): void {
		$this->assets( self::INLINE )->register_scripts();

		$this->assertSame(
			array(
				array( Assets::CLASSIC, 'wp-routable', $this->dir . 'languages' ),
				array( Assets::BLOCKS, 'wp-routable', $this->dir . 'languages' ),
				array( Assets::CONFIRM, 'wp-routable', $this->dir . 'languages' ),
			),
			$this->calls_of( 'wp_set_script_translations' )
		);
	}

	/**
	 * Settings under which no card fields show.
	 *
	 * @return array<string, array{array<string, string>}>
	 */
	public static function withoutCardFields(): array {
		return array(
			'redirect'        => array( array_merge( self::INLINE, array( Options::INTEGRATION => 'redirect' ) ) ),
			'inline but lite' => array( array_merge( self::INLINE, array( Options::ACCOUNT_MODE => 'lite' ) ) ),
			'no public key'   => array( array_merge( self::INLINE, array( Options::PUBLIC_KEY => '' ) ) ),
			'no endpoint'     => array( array_merge( self::INLINE, array( Options::ENDPOINT => '' ) ) ),
			'nothing saved'   => array( array() ),
		);
	}

	/**
	 * Without card fields, no elements.js and no dependency on it.
	 *
	 * @param array<string, string> $settings Saved settings.
	 */
	#[DataProvider( 'withoutCardFields' )]
	public function testWithoutCardFieldsTheElementsScriptIsLeftOut( array $settings ): void {
		$this->assets( $settings )->register_scripts();

		$this->assertArrayNotHasKey( Assets::ELEMENTS, $this->scripts );
		$this->assertSame( array( 'wp-i18n', 'jquery' ), $this->scripts[ Assets::CLASSIC ][1] );
		$this->assertSame( array( 'react', 'wc-blocks-registry', 'wc-settings' ), $this->scripts[ Assets::BLOCKS ][1] );
	}

	public function testAMissingAssetFileFallsBackToThePluginVersion(): void {
		unlink( $this->dir . 'build/classic.asset.php' );

		$this->assets( array() )->register_scripts();

		$this->assertSame( array( 'jquery' ), $this->scripts[ Assets::CLASSIC ][1] );
		$this->assertSame( Plugin::VERSION, $this->scripts[ Assets::CLASSIC ][2] );
	}

	public function testAMalformedAssetFileFallsBackToThePluginVersion(): void {
		file_put_contents( $this->dir . 'build/blocks.asset.php', "<?php return 'nope';" );

		$this->assets( array() )->register_scripts();

		$this->assertSame( array(), $this->scripts[ Assets::BLOCKS ][1] );
		$this->assertSame( Plugin::VERSION, $this->scripts[ Assets::BLOCKS ][2] );
	}

	/**
	 * Dependencies an asset file might list that aren't script handles.
	 *
	 * @return array<string, array{string, list<string>}>
	 */
	public static function badDependencies(): array {
		return array(
			'an empty name'           => array( "array( 'react', '', 'wc-settings' )", array( 'react', 'wc-settings' ) ),
			'only empty names'        => array( "array( '', '' )", array() ),
			'not strings'             => array( "array( 'react', 7, null, false, array( 'x' ) )", array( 'react' ) ),
			'empty and others'        => array( "array( '', 0, 'react' )", array( 'react' ) ),
			'a repeated name'         => array( "array( 'react', 'react' )", array( 'react' ) ),
			'dependencies not a list' => array( "'react'", array() ),
		);
	}

	/**
	 * @param string       $deps The asset file's dependencies, as PHP.
	 * @param list<string> $want What the bundle is registered with.
	 */
	#[DataProvider( 'badDependencies' )]
	public function testOnlyScriptHandlesBecomeDependencies( string $deps, array $want ): void {
		file_put_contents( $this->dir . 'build/blocks.asset.php', "<?php return array( 'dependencies' => {$deps}, 'version' => 'b1' );" );

		$this->assets( array() )->register_scripts();

		$this->assertSame( $want, $this->scripts[ Assets::BLOCKS ][1] );
		$this->assertSame( 'b1', $this->scripts[ Assets::BLOCKS ][2] );
	}

	public function testRegisteringTwiceRegistersOnce(): void {
		$assets = $this->assets( self::INLINE );
		$assets->register_scripts();
		$this->scripts[ Assets::CLASSIC ][0] = 'kept';

		$assets->register_scripts();

		$this->assertSame( 'kept', $this->scripts[ Assets::CLASSIC ][0] );
		$this->assertCount( 3, $this->calls_of( 'wp_set_script_translations' ) );
		$this->assertCount( 1, $this->calls_of( 'wp_style_add_data' ) );
	}

	public function testRedirectDataHasNoKeyAndNoAppearance(): void {
		$data = $this->assets( array_merge( self::INLINE, array( Options::INTEGRATION => 'redirect' ) ) )->checkout_data();

		$this->assertSame( 'redirect', $data['integration'] );
		$this->assertSame( 'routable_card_token', $data['tokenField'] );
		$this->assertArrayNotHasKey( 'publicKey', $data );
		$this->assertArrayNotHasKey( 'appearance', $data );
		$this->assertArrayNotHasKey( 'locale', $data );
		$this->assertIsArray( $data['i18n'] );
	}

	public function testInlineDataHasThePublicKeyAndTheAppearance(): void {
		$settings = array_merge(
			self::INLINE,
			array(
				Options::APPEARANCE_THEME   => 'dark',
				Options::COLOR_PRIMARY_DARK => '#0a7cff',
			)
		);

		$data = $this->assets( $settings )->checkout_data();

		$this->assertSame( array( 'integration', 'publicKey', 'appearance', 'locale', 'tokenField', 'i18n' ), array_keys( $data ) );
		$this->assertSame( 'es', $data['locale'] );
		$this->assertSame( 'inline', $data['integration'] );
		$this->assertSame( self::PUBLIC_KEY, $data['publicKey'] );
		$this->assertSame(
			array(
				'theme' => 'dark',
				'dark'  => array( 'colorPrimary' => '#0a7cff' ),
			),
			$data['appearance']
		);
	}

	public function testALiteAccountGetsRedirectDataEvenWhenInlineWasSaved(): void {
		$data = $this->assets( array_merge( self::INLINE, array( Options::ACCOUNT_MODE => 'lite' ) ) )->checkout_data();

		$this->assertSame( 'redirect', $data['integration'] );
		$this->assertArrayNotHasKey( 'publicKey', $data );
	}

	public function testTheDataNeverCarriesASecret(): void {
		$json = (string) json_encode( $this->assets( self::INLINE )->checkout_data() );

		$this->assertStringNotContainsString( 'sk_test_topsecretkey', $json );
		$this->assertStringNotContainsString( 'whsec_topsecretwebhook', $json );
		$this->assertStringNotContainsString( 'acct_1', $json );
	}

	public function testTheMessagesAreShortStrings(): void {
		$i18n = $this->assets( self::INLINE )->checkout_data()['i18n'];

		$this->assertSame( array( 'unavailable', 'failed', 'howToPay', 'invalid' ), array_keys( $i18n ) );
		foreach ( $i18n as $message ) {
			$this->assertIsString( $message );
			$this->assertNotSame( '', $message );
		}
	}

	public function testTheShortcodeCheckoutGetsTheClassicBundleAndItsData(): void {
		$this->page( true );
		$assets = $this->assets( self::INLINE );

		$assets->enqueue_checkout();

		$this->assertArrayHasKey( Assets::CLASSIC, $this->scripts );
		$this->assertSame( array( array( Assets::CLASSIC ) ), $this->calls_of( 'wp_enqueue_script' ) );
		$this->assertSame(
			array( array( Assets::CLASSIC, 'window.routableCheckout = ' . json_encode( $assets->checkout_data() ) . ';', 'before' ) ),
			$this->calls_of( 'wp_add_inline_script' )
		);
	}

	public function testChosenLogosGetTheirStylesEvenOnRedirect(): void {
		$this->page( true );
		$settings = array_merge(
			self::INLINE,
			array(
				Options::INTEGRATION   => 'redirect',
				Options::PAYMENT_LOGOS => 'visa',
			)
		);

		$this->assets( $settings )->enqueue_checkout();

		$this->assertSame( array(), $this->calls_of( 'wp_enqueue_script' ) );
		$this->assertSame( array( array( Assets::LOGOS ) ), $this->calls_of( 'wp_enqueue_style' ) );
		$this->assertArrayHasKey( Assets::LOGOS, $this->styles );
		$inline = $this->calls_of( 'wp_add_inline_style' );
		$this->assertCount( 1, $inline );
		$this->assertStringContainsString( '.payment_method_routable > label', $inline[0][1] );
		$this->assertStringContainsString( '.routable-logos--before', $inline[0][1] );
	}

	public function testNoLogosNoStyles(): void {
		$this->page( true );

		$this->assets( self::INLINE )->enqueue_checkout();

		$this->assertSame( array(), $this->calls_of( 'wp_enqueue_style' ) );
	}

	public function testTheOrderPayPageGetsTheClassicBundleEvenWhenCheckoutIsABlock(): void {
		$this->page( true, true, false, true );

		$this->assets( self::INLINE )->enqueue_checkout();

		$this->assertSame( array( array( Assets::CLASSIC ) ), $this->calls_of( 'wp_enqueue_script' ) );
	}

	/**
	 * Pages and settings where the classic bundle stays out.
	 *
	 * @return array<string, array{array<string, string>, bool, bool, bool, bool}>
	 */
	public static function noClassicBundle(): array {
		return array(
			'not checkout'   => array( self::INLINE, false, false, false, false ),
			'order received' => array( self::INLINE, true, false, true, false ),
			'checkout block' => array( self::INLINE, true, false, false, true ),
			'redirect'       => array( array_merge( self::INLINE, array( Options::INTEGRATION => 'redirect' ) ), true, false, false, false ),
			'lite'           => array( array_merge( self::INLINE, array( Options::ACCOUNT_MODE => 'lite' ) ), true, false, false, false ),
			'disabled'       => array( array_merge( self::INLINE, array( Options::ENABLED => 'no' ) ), true, false, false, false ),
			'not connected'  => array( array_merge( self::INLINE, array( Options::ACCOUNT_ID => '' ) ), true, false, false, false ),
			'no public key'  => array( array_merge( self::INLINE, array( Options::PUBLIC_KEY => '' ) ), true, false, false, false ),
			'nothing saved'  => array( array(), true, false, false, false ),
		);
	}

	/**
	 * Nothing is enqueued where no card fields show.
	 *
	 * @param array<string, string> $settings       Saved settings.
	 * @param bool                  $checkout       is_checkout().
	 * @param bool                  $pay_page       is_checkout_pay_page().
	 * @param bool                  $order_received is_order_received_page().
	 * @param bool                  $block          The checkout page is a block.
	 */
	#[DataProvider( 'noClassicBundle' )]
	public function testTheClassicBundleStaysOut( array $settings, bool $checkout, bool $pay_page, bool $order_received, bool $block ): void {
		$this->page( $checkout, $pay_page, $order_received, $block );

		$this->assets( $settings )->enqueue_checkout();

		$this->assertSame( array(), $this->calls_of( 'wp_enqueue_script' ) );
		$this->assertSame( array(), $this->calls_of( 'wp_add_inline_script' ) );
	}

	/**
	 * Stubs what payment_fields() formats the description with.
	 */
	private function description_functions(): void {
		Functions\when( 'wp_kses_post' )->alias( static fn( string $text ) => str_replace( '<script>', '', $text ) );
		Functions\when( 'wptexturize' )->returnArg();
		Functions\when( 'wpautop' )->alias( static fn( string $text ) => '' === trim( $text ) ? '' : '<p>' . $text . '</p>' );
	}

	public function testRedirectFieldsAreTheDescriptionOnly(): void {
		$this->description_functions();
		Functions\expect( 'wc_get_template' )->never();

		$this->expectOutputString( '<p>Pay by card.</p>' );

		$this->assets( array_merge( self::INLINE, array( Options::INTEGRATION => 'redirect' ) ) )->payment_fields();
	}

	public function testTheDescriptionPassesTheGatewayFilterAndKses(): void {
		Functions\when( 'wp_kses_post' )->alias( static fn( string $text ) => str_replace( '<script>', '', $text ) );
		Functions\when( 'wptexturize' )->returnArg();
		Functions\when( 'wpautop' )->alias( static fn( string $text ) => '<p>' . $text . '</p>' );
		Filters\expectApplied( 'woocommerce_gateway_description' )
			->once()
			->with( 'Pay by card.', 'routable' )
			->andReturn( '<script>Filtered.' );

		$this->expectOutputString( '<p>Filtered.</p>' );

		$this->assets( array_merge( self::INLINE, array( Options::INTEGRATION => 'redirect' ) ) )->payment_fields();
	}

	public function testAnEmptyDescriptionPrintsNothing(): void {
		$this->description_functions();

		$this->expectOutputString( '' );

		$this->assets(
			array_merge(
				self::INLINE,
				array(
					Options::INTEGRATION => 'redirect',
					Options::DESCRIPTION => '',
				)
			)
		)->payment_fields();
	}

	public function testInlineFieldsRenderTheCardFieldsTemplate(): void {
		$this->description_functions();
		Functions\expect( 'wc_get_template' )
			->once()
			->with(
				'checkout/card-fields.php',
				array(
					'description' => '<p>Pay by card.</p>',
					'token_field' => 'routable_card_token',
				),
				'wp-routable/',
				$this->dir . 'templates/'
			);

		$this->assets( self::INLINE )->payment_fields();
	}

	public function testTheCardFieldsTemplateHasTheMountPointAndTheTokenInput(): void {
		$description = '<p>Pay by card.</p>';
		$token_field = 'routable_card_token';

		ob_start();
		include dirname( __DIR__, 4 ) . '/templates/checkout/card-fields.php';
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<p>Pay by card.</p>', $html );
		$this->assertStringContainsString( '<div class="routable-card-fields" data-routable-card-fields></div>', $html );
		$this->assertStringContainsString( '<input type="hidden" name="routable_card_token" value="" data-routable-card-token />', $html );
	}

	public function testTheCardFieldsTemplateEscapesTheFieldName(): void {
		$description = '';
		$token_field = '"><script>';

		ob_start();
		include dirname( __DIR__, 4 ) . '/templates/checkout/card-fields.php';
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<p>', $html );
	}
}
