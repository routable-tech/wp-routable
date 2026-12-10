/**
 * The Checkout block's payment method.
 */
import { fakeElements, flush } from '../helpers/elements';

/*
 * The bundle registers on load, so each test loads it afresh (jest.isolateModules) with React from the same
 * registry: these are set by load().
 */
let act;
let createElement;
let createRoot;

const PUBLIC_KEY = 'pk_test_' + 'a'.repeat( 32 );
const TOKEN = 'otok_' + 'b'.repeat( 24 );

const INLINE = {
	integration: 'inline',
	publicKey: PUBLIC_KEY,
	appearance: { theme: 'light', variables: { colorPrimary: '#0a7cff' } },
	tokenField: 'routable_card_token',
	title: 'Card &amp; more',
	description: 'Pay by card.',
	descriptionHtml: '<p>Pay by <a href="https://shop.example/terms/">card</a>.</p>\n',
	supports: [ 'products', 'refunds' ],
	i18n: {
		unavailable: 'Card payments are unavailable right now.',
		failed: 'Your card could not be checked.',
		invalid: 'Please check your card details.',
	},
};

const REDIRECT = {
	integration: 'redirect',
	tokenField: 'routable_card_token',
	title: 'Card',
	description: 'You pay on the next page.',
	supports: [ 'products' ],
	i18n: INLINE.i18n,
};

const EMIT = {
	responseTypes: { SUCCESS: 'success', ERROR: 'error', FAIL: 'failure' },
	noticeContexts: { PAYMENTS: 'wc/payment-area' },
};

/**
 * Loads the bundle with the given block data and answers what it registered.
 *
 * @param {Object|undefined} data getSetting( 'routable_data' ).
 * @return {Object} The registered payment method.
 */
function load( data ) {
	if ( data !== undefined ) {
		window.wc.wcSettings.allSettings.routable_data = data;
	}
	jest.isolateModules( () => {
		// eslint-disable-next-line import/no-extraneous-dependencies -- React comes with @wordpress/element.
		( { act } = require( 'react' ) );
		( { createElement, createRoot } = require( '@wordpress/element' ) );
		require( '../../../assets/src/blocks' );
	} );
	const registered = window.wc.wcBlocksRegistry.registeredPaymentMethods();
	expect( registered ).toHaveLength( 1 );
	return registered[ 0 ];
}

/**
 * Renders an element into the page.
 *
 * @param {Object} element The element.
 * @return {{ container: HTMLElement, unmount: () => void }} The page part and a cleanup.
 */
function render( element ) {
	const container = document.createElement( 'div' );
	document.body.appendChild( container );
	const root = createRoot( container );
	const unmountWith = act;
	let mounted = true;
	const unmount = () => {
		if ( mounted ) {
			mounted = false;
			unmountWith( () => root.unmount() );
		}
	};
	act( () => root.render( element ) );
	cleanups.push( unmount );
	return { container, unmount };
}

const cleanups = [];

afterEach( () => {
	cleanups.splice( 0 ).forEach( ( unmount ) => unmount() );
} );

/**
 * The block's props, with a fake onPaymentSetup that keeps the callback.
 *
 * @return {Object} Props, `setup` (the last callback) and `unsubscribe`.
 */
function props() {
	const p = { emitResponse: EMIT, unsubscribe: jest.fn(), setup: null };
	p.eventRegistration = {
		onPaymentSetup: jest.fn( ( callback ) => {
			p.setup = callback;
			return p.unsubscribe;
		} ),
	};
	return p;
}

beforeAll( () => {
	globalThis.IS_REACT_ACT_ENVIRONMENT = true;
} );

describe( 'errors waiting in the session', () => {
	it( 'shows each on the checkout, as plain text, once', () => {
		load( { ...INLINE, notices: [ 'Your bank couldn&#039;t verify this payment.', 'Your order total changed.' ] } );

		expect( window.wp.data.dispatch ).toHaveBeenCalledWith( 'core/notices' );
		expect( window.wp.data.createErrorNotice.mock.calls ).toEqual( [
			[ "Your bank couldn't verify this payment.", { context: 'wc/checkout' } ],
			[ 'Your order total changed.', { context: 'wc/checkout' } ],
		] );
	} );

	it( 'shows them for a hosted payment too', () => {
		load( { ...REDIRECT, notices: [ 'Your payment session expired.' ] } );

		expect( window.wp.data.createErrorNotice ).toHaveBeenCalledTimes( 1 );
	} );

	it.each( [
		[ 'none', [] ],
		[ 'not sent', undefined ],
		[ 'not a list', 'Declined.' ],
	] )( 'shows nothing when they are %s', ( _name, notices ) => {
		load( { ...INLINE, notices } );

		expect( window.wp.data.createErrorNotice ).not.toHaveBeenCalled();
	} );
} );

describe( 'registration', () => {
	it( 'registers the routable method with its label, aria label and features', () => {
		const method = load( INLINE );

		expect( method.name ).toBe( 'routable' );
		expect( method.ariaLabel ).toBe( 'Card & more' );
		expect( method.supports ).toEqual( { features: [ 'products', 'refunds' ] } );
		expect( method.paymentMethodId ).toBe( 'routable' );
	} );

	it( 'renders the label with WooCommerce’s label component when there is one', () => {
		const method = load( INLINE );
		const PaymentMethodLabel = ( { text } ) => createElement( 'b', null, text );

		const { container } = render( createElement( method.label.type, { components: { PaymentMethodLabel } } ) );

		expect( container.innerHTML ).toBe( '<b>Card &amp; more</b>' );
	} );

	describe( 'logos', () => {
		const LOGOS = [
			{ id: 'visa', label: 'Visa', url: 'https://shop.example/logos/visa.svg' },
			{ id: 'amex', label: 'American Express', url: 'https://shop.example/logos/amex.svg' },
		];

		it( 'shows no logo row when none were chosen', () => {
			const { container } = render( load( INLINE ).label );

			expect( container.querySelector( 'img' ) ).toBeNull();
		} );

		it( 'shows the logos after the label by default, with their names as alt text', () => {
			const { container } = render( load( { ...INLINE, logos: LOGOS } ).label );

			const images = [ ...container.querySelectorAll( 'img' ) ];
			expect( images.map( ( image ) => image.getAttribute( 'alt' ) ) ).toEqual( [ 'Visa', 'American Express' ] );
			expect( images[ 0 ].getAttribute( 'src' ) ).toBe( 'https://shop.example/logos/visa.svg' );
			expect( container.textContent ).toBe( 'Card & more' );
			expect( container.firstElementChild.lastElementChild.querySelector( 'img' ) ).not.toBeNull();
		} );

		it( 'can show the logos before the label', () => {
			const { container } = render( load( { ...INLINE, logos: LOGOS, logoPosition: 'before' } ).label );

			expect( container.firstElementChild.firstElementChild.querySelector( 'img' ) ).not.toBeNull();
		} );

		it( 'keeps WooCommerce’s label component beside the logos', () => {
			const method = load( { ...INLINE, logos: LOGOS } );
			const PaymentMethodLabel = ( { text } ) => createElement( 'b', null, text );

			const { container } = render( createElement( method.label.type, { components: { PaymentMethodLabel } } ) );

			expect( container.querySelector( 'b' ).textContent ).toBe( 'Card & more' );
			expect( container.querySelectorAll( 'img' ) ).toHaveLength( 2 );
		} );
	} );

	it( 'renders the label as text without it', () => {
		const method = load( { ...INLINE, title: '<i>x</i>' } );

		const { container } = render( method.label );

		expect( container.querySelector( 'i' ) ).toBeNull();
		expect( container.textContent ).toBe( '<i>x</i>' );
	} );

	it( 'falls back to products and a plain title without data', () => {
		const method = load( undefined );

		expect( method.name ).toBe( 'routable' );
		expect( method.supports ).toEqual( { features: [ 'products' ] } );
		expect( method.canMakePayment() ).toBe( true );
	} );

	it.each( [
		[ 'inline with a key', INLINE, true ],
		[ 'inline without a key', { ...INLINE, publicKey: '' }, false ],
		[ 'redirect', REDIRECT, true ],
	] )( 'canMakePayment: %s', ( _name, data, expected ) => {
		expect( load( data ).canMakePayment() ).toBe( expected );
	} );
} );

describe( 'redirect', () => {
	it( 'shows the description only and mounts nothing', () => {
		const elements = fakeElements();
		const method = load( REDIRECT );
		const p = props();

		const { container } = render( createElement( method.content.type, { ...method.content.props, ...p } ) );

		expect( container.textContent ).toBe( 'You pay on the next page.' );
		expect( container.querySelector( '[data-routable-card-fields]' ) ).toBeNull();
		expect( elements.mount ).not.toHaveBeenCalled();
		expect( p.eventRegistration.onPaymentSetup ).not.toHaveBeenCalled();
	} );
} );

describe( 'inline', () => {
	/**
	 * Renders the inline content.
	 *
	 * @param {Object} [data] Block data.
	 * @return {Object} The render, the props and the method.
	 */
	function inline( data = INLINE ) {
		const method = load( data );
		const p = props();
		const view = render( createElement( method.content.type, { ...method.content.props, ...p } ) );
		return { ...view, p, method };
	}

	it( 'mounts the card fields under the description', () => {
		const elements = fakeElements();

		const { container } = inline();

		const mountPoint = container.querySelector( '[data-routable-card-fields]' );
		expect( container.textContent.trim() ).toBe( 'Pay by card.' );
		expect( elements.mount ).toHaveBeenCalledTimes( 1 );
		expect( elements.mount ).toHaveBeenCalledWith( {
			container: mountPoint,
			publicKey: PUBLIC_KEY,
			appearance: INLINE.appearance,
		} );
	} );

	it( 'shows no description when there is none', () => {
		fakeElements();

		const { container } = inline( { ...INLINE, description: '', descriptionHtml: '' } );

		expect( container.querySelector( '.routable-description' ) ).toBeNull();
	} );

	it( 'shows the description as the classic checkout does: the shop’s sanitised HTML, links and paragraphs kept', () => {
		fakeElements();

		const { container } = inline();

		const description = container.querySelector( '.routable-description' );
		expect( description.querySelector( 'p' ) ).not.toBeNull();
		expect( description.querySelector( 'a' ).getAttribute( 'href' ) ).toBe( 'https://shop.example/terms/' );
	} );

	it( 'shows the plain description when no HTML came', () => {
		fakeElements();

		const { container } = inline( { ...INLINE, descriptionHtml: undefined } );

		expect( container.querySelector( '.routable-description' ).textContent ).toBe( 'Pay by card.' );
		expect( container.querySelector( '.routable-description a' ) ).toBeNull();
	} );

	it( 'answers onPaymentSetup with the token in the payment data', async () => {
		fakeElements( {
			createToken: () =>
				Promise.resolve( { token: TOKEN, card: { brand: 'visa', last4: '4242' }, expiresAt: 1 } ),
		} );
		const { p } = inline();

		await expect( p.setup() ).resolves.toEqual( {
			type: 'success',
			meta: { paymentMethodData: { routable_card_token: TOKEN } },
		} );
	} );

	it( 'makes a new token on every attempt', async () => {
		const elements = fakeElements( { createToken: () => Promise.resolve( { token: TOKEN } ) } );
		const { p } = inline();

		await p.setup();
		await p.setup();

		expect( elements.card.createToken ).toHaveBeenCalledTimes( 2 );
	} );

	it.each( [
		[ 'invalid fields', { invalid: true }, INLINE.i18n.invalid ],
		[ 'an error with text', { error: 'Your card was refused.', code: 'card_declined' }, 'Your card was refused.' ],
		[ 'an error without text', { error: '' }, INLINE.i18n.failed ],
	] )( 'answers %s with an error in the payments area', async ( _name, made, message ) => {
		fakeElements( { createToken: () => Promise.resolve( made ) } );
		const { p } = inline();

		await expect( p.setup() ).resolves.toEqual( { type: 'error', message, messageContext: 'wc/payment-area' } );
	} );

	it( 'answers unavailable when the fields could not mount', async () => {
		const { p } = inline();

		await expect( p.setup() ).resolves.toEqual( {
			type: 'error',
			message: INLINE.i18n.unavailable,
			messageContext: 'wc/payment-area',
		} );
	} );

	it( 'uses onPaymentProcessing on older WooCommerce and plain types without emitResponse', async () => {
		fakeElements( { createToken: () => Promise.resolve( { token: TOKEN } ) } );
		const method = load( INLINE );
		let setup;
		const eventRegistration = {
			onPaymentProcessing: ( callback ) => {
				setup = callback;
				return () => {};
			},
		};

		render( createElement( method.content.type, { ...method.content.props, eventRegistration } ) );

		await expect( setup() ).resolves.toEqual( {
			type: 'success',
			meta: { paymentMethodData: { routable_card_token: TOKEN } },
		} );
	} );

	it( 'unsubscribes and destroys the fields when it goes away', async () => {
		const elements = fakeElements();
		const { p, unmount } = inline();

		unmount();
		await flush();

		expect( p.unsubscribe ).toHaveBeenCalledTimes( 1 );
		expect( elements.card.destroy ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'shows the description only in the editor', () => {
		const elements = fakeElements();
		const method = load( INLINE );

		const { container } = render( method.edit );

		expect( container.textContent.trim() ).toBe( 'Pay by card.' );
		expect( elements.mount ).not.toHaveBeenCalled();
	} );
} );

describe( 'methods besides card', () => {
	const PAYPAL = {
		title: 'PayPal',
		description: 'You&#8217;ll be taken to PayPal to pay.',
		logo: 'https://shop.example/wp-content/plugins/wp-routable/assets/logos/paypal.svg',
		supports: [ 'products', 'refunds' ],
	};
	const KLARNA = {
		title: 'Klarna',
		description: 'You’ll be taken to Klarna to pay.',
		logo: 'https://shop.example/wp-content/plugins/wp-routable/assets/logos/klarna.svg',
		supports: [ 'products', 'refunds' ],
	};

	/**
	 * Loads the bundle with these blocks' data and answers everything it registered.
	 *
	 * @param {Object} settings Each block's data by its setting name.
	 * @return {Object[]} The registered payment methods.
	 */
	function loadAll( settings ) {
		Object.assign( window.wc.wcSettings.allSettings, settings );
		jest.isolateModules( () => {
			// eslint-disable-next-line import/no-extraneous-dependencies -- React comes with @wordpress/element.
			( { act } = require( 'react' ) );
			( { createElement, createRoot } = require( '@wordpress/element' ) );
			require( '../../../assets/src/blocks' );
		} );
		return window.wc.wcBlocksRegistry.registeredPaymentMethods();
	}

	it( 'registers each one whose data the server sent, after card, named as its gateway', () => {
		const registered = loadAll( {
			routable_data: REDIRECT,
			routable_klarna_data: KLARNA,
			routable_paypal_data: PAYPAL,
		} );

		expect( registered.map( ( m ) => m.name ) ).toEqual( [ 'routable', 'routable_paypal', 'routable_klarna' ] );
		expect( registered.map( ( m ) => m.paymentMethodId ) ).toEqual( [
			'routable',
			'routable_paypal',
			'routable_klarna',
		] );
	} );

	it( 'registers none without data: one option, or none chosen', () => {
		expect( loadAll( { routable_data: REDIRECT } ).map( ( m ) => m.name ) ).toEqual( [ 'routable' ] );
	} );

	it( 'registers a method even when card is not chosen (no card data)', () => {
		const registered = loadAll( { routable_paypal_data: PAYPAL } );

		expect( registered.map( ( m ) => m.name ) ).toContain( 'routable_paypal' );
	} );

	it( 'ignores data for a name it does not know', () => {
		const registered = loadAll( { routable_data: REDIRECT, routable_bitcoin_data: PAYPAL } );

		expect( registered.map( ( m ) => m.name ) ).toEqual( [ 'routable' ] );
	} );

	it( 'labels it with its logo and its name, and an aria label', () => {
		const paypal = loadAll( { routable_data: REDIRECT, routable_paypal_data: PAYPAL } ).find(
			( m ) => m.name === 'routable_paypal'
		);

		expect( paypal.ariaLabel ).toBe( 'PayPal' );
		const { container } = render( createElement( paypal.label.type, paypal.label.props ) );
		const img = container.querySelector( 'img' );
		expect( img.getAttribute( 'src' ) ).toBe( PAYPAL.logo );
		expect( img.getAttribute( 'alt' ) ).toBe( '' );
		expect( container.textContent ).toBe( 'PayPal' );
	} );

	it( 'uses WooCommerce’s label component when there is one', () => {
		const paypal = loadAll( { routable_paypal_data: PAYPAL } ).find( ( m ) => m.name === 'routable_paypal' );
		const PaymentMethodLabel = ( { text } ) => createElement( 'b', null, text );

		const { container } = render(
			createElement( paypal.label.type, { ...paypal.label.props, components: { PaymentMethodLabel } } )
		);

		expect( container.querySelector( 'b' ).textContent ).toBe( 'PayPal' );
	} );

	it( 'shows what happens next, decoded, and mounts no fields', () => {
		const paypal = loadAll( { routable_paypal_data: PAYPAL } ).find( ( m ) => m.name === 'routable_paypal' );

		const { container } = render( paypal.content );

		expect( container.textContent ).toBe( 'You’ll be taken to PayPal to pay.' );
		expect( container.querySelector( '[data-routable-card-fields]' ) ).toBeNull();
	} );

	it( 'can always pay, and has its features', () => {
		const paypal = loadAll( { routable_paypal_data: PAYPAL } ).find( ( m ) => m.name === 'routable_paypal' );

		expect( paypal.canMakePayment() ).toBe( true );
		expect( paypal.supports ).toEqual( { features: [ 'products', 'refunds' ] } );
	} );

	it( 'falls back to products without features', () => {
		const paypal = loadAll( { routable_paypal_data: { title: 'PayPal' } } ).find(
			( m ) => m.name === 'routable_paypal'
		);

		expect( paypal.supports ).toEqual( { features: [ 'products' ] } );
	} );
} );
