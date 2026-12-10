<?php
/**
 * Tests for the payment logos shown beside the checkout label.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Settings;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Plugin;
use Routable\Woo\Settings\Options;
use Routable\Woo\Settings\PaymentLogos;
use Routable\Woo\Tests\TestCase;

final class PaymentLogosTest extends TestCase {

	private const ROOT = __DIR__ . '/../../../..';

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'plugin_dir_path' )->justReturn( '/nowhere/wp-routable/' );
		Functions\when( 'plugin_dir_url' )->justReturn( 'https://shop.example/wp-content/plugins/wp-routable/' );
		Functions\when( 'register_activation_hook' )->justReturn( null );
		Functions\when( 'register_deactivation_hook' )->justReturn( null );
		Functions\when( '__' )->returnArg();
		Plugin::boot( '/nowhere/wp-routable/wp-routable.php' );
	}

	public function testTheChoicesInDisplayOrder(): void {
		$this->assertSame(
			array(
				'visa',
				'mastercard',
				'amex',
				'discover',
				'diners',
				'jcb',
				'unionpay',
				'maestro',
				'apple-pay',
				'google-pay',
				'amazon_pay',
				'cashapp',
				'kakao_pay',
				'klarna',
				'afterpay',
				'affirm',
				'ideal',
				'bancontact',
				'p24',
				'trustly',
				'multibanco',
				'crypto',
			),
			array_keys( PaymentLogos::choices() )
		);
		$this->assertSame( 'Visa', PaymentLogos::choices()['visa'] );
		$this->assertSame( 'Apple Pay', PaymentLogos::choices()['apple-pay'] );
		$this->assertSame( 'iDEAL | Wero', PaymentLogos::choices()['ideal'] );
		$this->assertSame( 'P24', PaymentLogos::choices()['p24'] );
		$this->assertSame( 'Afterpay / Clearpay', PaymentLogos::choices()['afterpay'] );
		$this->assertSame( 'Cash App Pay', PaymentLogos::choices()['cashapp'] );
		$this->assertSame( 'Kakao Pay', PaymentLogos::choices()['kakao_pay'] );
		$this->assertSame( 'Multibanco', PaymentLogos::choices()['multibanco'] );
	}

	public function testTheCategoriesAndWhatIsInEach(): void {
		$this->assertSame(
			array(
				'Cards'              => array( 'visa', 'mastercard', 'amex', 'discover', 'diners', 'jcb', 'unionpay', 'maestro' ),
				'Wallets'            => array( 'apple-pay', 'google-pay', 'amazon_pay', 'cashapp', 'kakao_pay' ),
				'Buy now, pay later' => array( 'klarna', 'afterpay', 'affirm' ),
				'Bank payments'      => array( 'ideal', 'bancontact', 'p24', 'trustly', 'multibanco' ),
				'Crypto'             => array( 'crypto' ),
			),
			array_map( 'array_keys', array_column( PaymentLogos::categories(), 'choices', 'label' ) )
		);
	}

	public function testEveryChoiceIsInOneCategoryInDisplayOrder(): void {
		$listed = array_merge( ...array_map( static fn ( array $category ): array => array_keys( $category['choices'] ), PaymentLogos::categories() ) );

		$this->assertSame( array_keys( PaymentLogos::choices() ), $listed );
	}

	public function testEveryChoiceHasASafeLogoFile(): void {
		foreach ( array_keys( PaymentLogos::choices() ) as $id ) {
			$file = self::ROOT . '/assets/logos/' . $id . '.svg';
			$this->assertFileExists( $file );

			$svg = (string) file_get_contents( $file );
			$this->assertStringStartsWith( '<svg ', $svg, $id );
			$this->assertStringContainsString( 'viewBox=', $svg, $id );
			$this->assertDoesNotMatchRegularExpression( '/<script|<image|<foreignObject|href=|\son[a-z]+=/i', $svg, $id );
		}
	}

	public function testTheLogosGoInTheZip(): void {
		$files = json_decode( (string) file_get_contents( self::ROOT . '/package.json' ), true )['files'];

		$this->assertContains( 'assets/logos', $files );
	}

	/**
	 * @return array<string, array{string, list<string>}>
	 */
	public static function saved(): array {
		return array(
			'none'            => array( '', array() ),
			'one'             => array( 'visa', array( 'visa' ) ),
			'display order'   => array( 'mastercard,visa', array( 'visa', 'mastercard' ) ),
			'unknown dropped' => array( 'visa,nope,../../x', array( 'visa' ) ),
			'duplicate'       => array( 'jcb,jcb', array( 'jcb' ) ),
			'stray spaces'    => array( ' amex , visa ', array( 'visa', 'amex' ) ),
			'across groups'   => array( 'trustly,klarna,visa', array( 'visa', 'klarna', 'trustly' ) ),
			'only commas'     => array( ',,', array() ),
		);
	}

	/**
	 * @param list<string> $expected The logos.
	 */
	#[DataProvider( 'saved' )]
	public function testParse( string $value, array $expected ): void {
		$this->assertSame( $expected, PaymentLogos::parse( $value ) );
	}

	/**
	 * @return array<string, array{mixed, string}>
	 */
	public static function posted(): array {
		return array(
			'nothing'       => array( null, '' ),
			'a string'      => array( 'visa', '' ),
			'empty'         => array( array(), '' ),
			'two'           => array( array( 'mastercard', 'visa' ), 'visa,mastercard' ),
			'unknown'       => array( array( 'visa', '<script>' ), 'visa' ),
			'nested arrays' => array( array( array( 'visa' ), 'amex' ), 'amex' ),
		);
	}

	#[DataProvider( 'posted' )]
	public function testFromPost( mixed $value, string $expected ): void {
		$this->assertSame( $expected, PaymentLogos::from_post( $value ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function positions(): array {
		return array(
			'before'  => array( 'before', 'before' ),
			'after'   => array( 'after', 'after' ),
			'unknown' => array( 'above', 'after' ),
			'empty'   => array( '', 'after' ),
		);
	}

	#[DataProvider( 'positions' )]
	public function testThePosition( string $value, string $expected ): void {
		$this->assertSame( $expected, PaymentLogos::position( $value ) );
	}

	public function testTheCheckoutGetsLabelsAndPluginUrls(): void {
		$options = new Options( array( Options::PAYMENT_LOGOS => 'mastercard,visa' ) );

		$this->assertSame(
			array(
				array(
					'id'    => 'visa',
					'label' => 'Visa',
					'url'   => 'https://shop.example/wp-content/plugins/wp-routable/assets/logos/visa.svg',
				),
				array(
					'id'    => 'mastercard',
					'label' => 'Mastercard',
					'url'   => 'https://shop.example/wp-content/plugins/wp-routable/assets/logos/mastercard.svg',
				),
			),
			PaymentLogos::for_checkout( $options )
		);
	}

	public function testNoLogosByDefault(): void {
		$this->assertSame( array(), PaymentLogos::for_checkout( new Options( array() ) ) );
		$this->assertSame( 'after', Options::DEFAULTS[ Options::LOGO_POSITION ] );
	}
}
