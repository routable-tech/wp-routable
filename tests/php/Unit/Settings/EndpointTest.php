<?php
/**
 * Tests for the endpoint the merchant types in and the URLs that follow from it.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Settings;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use Routable\Woo\Settings\Endpoint;
use Routable\Woo\Tests\TestCase;

final class EndpointTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function accepted(): array {
		return array(
			'bare host'                => array( 'api.example.com', 'https://api.example.com' ),
			'spaces around'            => array( "  api.example.com \n", 'https://api.example.com' ),
			'https'                    => array( 'https://api.example.com', 'https://api.example.com' ),
			'http becomes https'       => array( 'http://api.example.com', 'https://api.example.com' ),
			'upper-case scheme'        => array( 'HTTP://api.example.com', 'https://api.example.com' ),
			'trailing slash'           => array( 'https://api.example.com/', 'https://api.example.com' ),
			'path dropped'             => array( 'https://api.example.com/v1/payments', 'https://api.example.com' ),
			'query and fragment'       => array( 'api.example.com/?a=1#x', 'https://api.example.com' ),
			'credentials dropped'      => array( 'https://user:pass@api.example.com', 'https://api.example.com' ),
			'host lower-cased'         => array( 'API.Example.COM', 'https://api.example.com' ),
			'port kept'                => array( 'api.example.com:8443', 'https://api.example.com:8443' ),
			'deeper host'              => array( 'api.eu.pay-co.example.co.uk', 'https://api.eu.pay-co.example.co.uk' ),
			'path without scheme'      => array( 'api.example.com/v1', 'https://api.example.com' ),
			'trailing dot in host'     => array( 'api.example.com.', 'https://api.example.com' ),
			'protocol-relative'        => array( '//api.example.com', 'https://api.example.com' ),
			'port and path and scheme' => array( 'http://api.example.com:8080/v1/', 'https://api.example.com:8080' ),
		);
	}

	#[DataProvider( 'accepted' )]
	public function testNormaliseAccepts( string $input, string $expected ): void {
		$this->assertSame( $expected, Endpoint::normalise( $input ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function refused(): array {
		return array(
			'empty'              => array( '' ),
			'blank'              => array( '   ' ),
			'not api.'           => array( 'example.com' ),
			'pay host'           => array( 'pay.example.com' ),
			'api only'           => array( 'api.' ),
			'api without domain' => array( 'api' ),
			'apix'               => array( 'apix.example.com' ),
			'ftp scheme'         => array( 'ftp://api.example.com' ),
			'javascript'         => array( 'javascript:alert(1)' ),
			'space in host'      => array( 'api.exa mple.com' ),
			'underscore'         => array( 'api.exa_mple.com' ),
			'empty label'        => array( 'api..example.com' ),
			'label dash first'   => array( 'api.-example.com' ),
			'port zero'          => array( 'api.example.com:0' ),
			'port too big'       => array( 'api.example.com:70000' ),
			'port not a number'  => array( 'api.example.com:abc' ),
			'ip address'         => array( '127.0.0.1' ),
			'only a scheme'      => array( 'https://' ),
			'backslash'          => array( 'api.example.com\\@evil.com' ),
		);
	}

	#[DataProvider( 'refused' )]
	public function testNormaliseRefuses( string $input ): void {
		$this->expectException( \InvalidArgumentException::class );

		Endpoint::normalise( $input );
	}

	public function testTheRefusalMessageIsForTheMerchant(): void {
		try {
			Endpoint::normalise( 'example.com' );
			$this->fail( 'Expected a refusal.' );
		} catch ( \InvalidArgumentException $e ) {
			$this->assertSame( 'Enter the API endpoint, e.g. api.example.com.', $e->getMessage() );
		}
	}

	public function testApiBase(): void {
		$this->assertSame( 'https://api.example.com/v1', Endpoint::api_base( 'https://api.example.com' ) );
		$this->assertSame( 'https://api.example.com:8443/v1', Endpoint::api_base( 'https://api.example.com:8443/' ) );
	}

	public function testPayOriginSwapsApiForPay(): void {
		$this->assertSame( 'https://pay.example.com', Endpoint::pay_origin( 'https://api.example.com' ) );
		$this->assertSame( 'https://pay.eu.example.co.uk:8443', Endpoint::pay_origin( 'https://api.eu.example.co.uk:8443' ) );
	}

	public function testElementsScript(): void {
		$this->assertSame( '/elements/v1/elements.js', Endpoint::ELEMENTS_PATH );
		$this->assertSame( 'https://pay.example.com/elements/v1/elements.js', Endpoint::elements_script( 'https://api.example.com' ) );
	}

	public function testDerivedUrlsOfAnEmptyOriginAreEmpty(): void {
		$this->assertSame( '', Endpoint::api_base( '' ) );
		$this->assertSame( '', Endpoint::pay_origin( '' ) );
		$this->assertSame( '', Endpoint::elements_script( '' ) );
	}
}
