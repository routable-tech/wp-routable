/**
 * Jest setup shared by every JS test.
 *
 * Before each test, fresh fakes of what WordPress and WooCommerce put on the page:
 * - window.wc.wcBlocksRegistry: registerPaymentMethod / registerExpressPaymentMethod are jest mocks;
 *   registeredPaymentMethods() lists what was registered.
 * - window.wc.wcSettings: getSetting( name, fallback = false, filter ) reads window.wc.wcSettings.allSettings
 *   (empty; a test sets e.g. allSettings.routable_data).
 * - window.wp.element and window.wp.i18n: the real packages; window.wp.htmlEntities.decodeEntities;
 *   window.wp.data.dispatch, with the notices store's createErrorNotice a jest mock at window.wp.data.createErrorNotice.
 * The bundles' externals (the blocks registry, settings and html-entities packages) resolve to the same fakes.
 *
 * window.RoutableElements and the page data (routableCheckout, routableConfirm, routableAdmin) are left to each test
 * (see helpers/elements.js) and removed after it, with the page body, mocks and fake timers.
 */
import * as element from '@wordpress/element';
import * as i18n from '@wordpress/i18n';

const PAGE_GLOBALS = [ 'RoutableElements', 'routableCheckout', 'routableConfirm', 'routableAdmin' ];

jest.mock(
	'@woocommerce/blocks-registry',
	() => ( {
		registerPaymentMethod: ( ...args ) => globalThis.wc.wcBlocksRegistry.registerPaymentMethod( ...args ),
		registerExpressPaymentMethod: ( ...args ) =>
			globalThis.wc.wcBlocksRegistry.registerExpressPaymentMethod( ...args ),
	} ),
	{ virtual: true }
);

jest.mock(
	'@woocommerce/settings',
	() => ( {
		get allSettings() {
			return globalThis.wc.wcSettings.allSettings;
		},
		getSetting: ( ...args ) => globalThis.wc.wcSettings.getSetting( ...args ),
	} ),
	{ virtual: true }
);

jest.mock(
	'@wordpress/html-entities',
	() => ( { decodeEntities: ( ...args ) => globalThis.wp.htmlEntities.decodeEntities( ...args ) } ),
	{
		virtual: true,
	}
);

jest.mock( '@wordpress/data', () => ( { dispatch: ( ...args ) => globalThis.wp.data.dispatch( ...args ) } ), {
	virtual: true,
} );

jest.mock( '@wordpress/notices', () => ( {} ), { virtual: true } );

/**
 * Decodes HTML entities the way the browser does.
 *
 * @param {string} html Text with entities.
 * @return {string} Plain text.
 */
function decodeEntities( html ) {
	if ( typeof html !== 'string' || html.indexOf( '&' ) === -1 ) {
		return html;
	}
	const textarea = document.createElement( 'textarea' );
	textarea.innerHTML = html;
	return textarea.value;
}

/**
 * The window.wc fakes.
 *
 * @return {Object} wcBlocksRegistry and wcSettings.
 */
function fakeWc() {
	const registered = [];
	const settings = {
		allSettings: {},
		getSetting: jest.fn( ( name, fallback = false, filter = ( value ) => value ) => {
			const value = Object.prototype.hasOwnProperty.call( settings.allSettings, name )
				? settings.allSettings[ name ]
				: fallback;
			return filter( value, fallback );
		} ),
	};

	return {
		wcBlocksRegistry: {
			registerPaymentMethod: jest.fn( ( method ) => registered.push( method ) ),
			registerExpressPaymentMethod: jest.fn(),
			registeredPaymentMethods: () => [ ...registered ],
		},
		wcSettings: settings,
	};
}

beforeEach( () => {
	window.wc = fakeWc();
	const createErrorNotice = jest.fn();
	window.wp = {
		element,
		i18n,
		htmlEntities: { decodeEntities },
		data: { dispatch: jest.fn( () => ( { createErrorNotice } ) ), createErrorNotice },
	};
} );

afterEach( () => {
	document.body.innerHTML = '';
	PAGE_GLOBALS.forEach( ( name ) => delete window[ name ] );
	jest.useRealTimers();
	jest.restoreAllMocks();
} );
