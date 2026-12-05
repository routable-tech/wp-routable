/**
 * The shared jest setup: the window.wc and window.wp fakes, the `@woocommerce/*` modules, a clean page per test.
 */
import { registerPaymentMethod } from '@woocommerce/blocks-registry';
import { getSetting, allSettings } from '@woocommerce/settings';
import { decodeEntities } from '@wordpress/html-entities';

describe( 'jest setup', () => {
	it( 'fakes the blocks registry and records registrations', () => {
		const method = { name: 'routable' };

		registerPaymentMethod( method );

		expect( window.wc.wcBlocksRegistry.registerPaymentMethod ).toHaveBeenCalledWith( method );
		expect( window.wc.wcBlocksRegistry.registeredPaymentMethods() ).toEqual( [ method ] );
	} );

	it( 'reads settings from allSettings, with a fallback and a filter', () => {
		window.wc.wcSettings.allSettings.routable_data = { title: 'Card' };

		expect( getSetting( 'routable_data' ) ).toEqual( { title: 'Card' } );
		expect( getSetting( 'missing', 'none' ) ).toBe( 'none' );
		expect( getSetting( 'missing' ) ).toBe( false );
		expect( getSetting( 'routable_data', {}, ( value ) => value.title ) ).toBe( 'Card' );
		expect( allSettings ).toBe( window.wc.wcSettings.allSettings );
	} );

	it( 'starts every test with empty settings and no registrations', () => {
		expect( window.wc.wcSettings.allSettings ).toEqual( {} );
		expect( window.wc.wcBlocksRegistry.registeredPaymentMethods() ).toEqual( [] );
	} );

	it( 'gives the real wp.element and wp.i18n, and a decodeEntities', () => {
		expect( typeof window.wp.element.createElement ).toBe( 'function' );
		expect( window.wp.i18n.__( 'Card', 'wp-routable' ) ).toBe( 'Card' );
		expect( decodeEntities( 'Tom &amp; Jerry&#039;s' ) ).toBe( "Tom & Jerry's" );
		expect( window.wp.htmlEntities.decodeEntities( '&lt;b&gt;' ) ).toBe( '<b>' );
		expect( decodeEntities( 'plain' ) ).toBe( 'plain' );
	} );

	it( 'leaves RoutableElements and the page data to each test', () => {
		expect( window.RoutableElements ).toBeUndefined();
		expect( window.routableCheckout ).toBeUndefined();
		expect( window.routableConfirm ).toBeUndefined();
		window.RoutableElements = {};
		window.routableCheckout = {};
		document.body.innerHTML = '<p>x</p>';
	} );

	it( 'cleans up after each test', () => {
		expect( window.RoutableElements ).toBeUndefined();
		expect( window.routableCheckout ).toBeUndefined();
		expect( document.body.innerHTML ).toBe( '' );
	} );
} );
