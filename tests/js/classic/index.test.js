/**
 * The [woocommerce_checkout] shortcode checkout and the order-pay page.
 */
import { init } from '../../../assets/src/classic';
import { fakeElements, flush } from '../helpers/elements';
import { fakeJQuery } from '../helpers/jquery';

const PUBLIC_KEY = 'pk_test_' + 'a'.repeat( 32 );
const TOKEN = 'otok_' + 'b'.repeat( 24 );

const DATA = {
	integration: 'inline',
	publicKey: PUBLIC_KEY,
	appearance: { theme: 'dark' },
	locale: 'es',
	tokenField: 'routable_card_token',
	i18n: {
		unavailable: 'Card payments are unavailable right now.',
		failed: 'Your card could not be checked.',
		invalid: 'Please check your card details.',
	},
};

/**
 * The payment methods block WooCommerce renders.
 *
 * @param {string} chosen The checked gateway.
 * @return {string} HTML.
 */
function paymentMethods( chosen = 'routable' ) {
	return `
		<ul class="wc_payment_methods">
			<li><input type="radio" name="payment_method" value="cod" ${ chosen === 'cod' ? 'checked' : '' } /></li>
			<li>
				<input type="radio" name="payment_method" value="routable" ${ chosen === 'routable' ? 'checked' : '' } />
				<div class="payment_box">
					<div class="routable-card-fields" data-routable-card-fields></div>
					<input type="hidden" name="routable_card_token" value="" data-routable-card-token />
				</div>
			</li>
		</ul>`;
}

/**
 * A shortcode checkout page.
 *
 * @param {string} chosen The checked gateway.
 * @return {HTMLFormElement} The form.
 */
function checkoutPage( chosen ) {
	document.body.innerHTML = `<form class="checkout woocommerce-checkout"><div id="order_review">${ paymentMethods(
		chosen
	) }</div></form>`;
	return document.querySelector( 'form.checkout' );
}

/**
 * An order-pay page.
 *
 * @param {string} chosen The checked gateway.
 * @return {HTMLFormElement} The form.
 */
function payPage( chosen ) {
	document.body.innerHTML = `<form id="order_review" method="post">${ paymentMethods( chosen ) }</form>`;
	return document.querySelector( '#order_review' );
}

const token = () => document.querySelector( '[data-routable-card-token]' ).value;
const notice = () => document.querySelector( '.routable-notice' );

describe( 'classic checkout', () => {
	let $;

	beforeEach( () => {
		$ = fakeJQuery();
	} );

	it.each( [
		[ 'redirect', { ...DATA, integration: 'redirect' } ],
		[ 'no public key', { ...DATA, publicKey: '' } ],
		[ 'no data', undefined ],
	] )( 'does nothing for %s', ( _name, data ) => {
		const elements = fakeElements();
		checkoutPage();

		expect( init( $, data ) ).toBeNull();
		expect( elements.mount ).not.toHaveBeenCalled();
	} );

	it( 'does nothing without jQuery', () => {
		const elements = fakeElements();
		checkoutPage();

		expect( init( undefined, DATA ) ).toBeNull();
		expect( elements.mount ).not.toHaveBeenCalled();
	} );

	it( 'mounts at once into the container with the key and appearance', () => {
		const elements = fakeElements();
		checkoutPage();

		init( $, DATA );

		expect( elements.mount ).toHaveBeenCalledTimes( 1 );
		expect( elements.mount ).toHaveBeenCalledWith( {
			container: document.querySelector( '[data-routable-card-fields]' ),
			publicKey: PUBLIC_KEY,
			appearance: { theme: 'dark' },
			locale: 'es',
		} );
	} );

	it( 'waits until Routable is chosen, then mounts on payment_method_selected', () => {
		const elements = fakeElements();
		checkoutPage( 'cod' );
		init( $, DATA );
		$( document.body ).trigger( 'payment_method_selected' );
		expect( elements.mount ).not.toHaveBeenCalled();

		document.querySelector( 'input[value="routable"]' ).checked = true;
		$( document.body ).trigger( 'payment_method_selected' );

		expect( elements.mount ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'mounts when there are no radios at all', () => {
		const elements = fakeElements();
		checkoutPage();
		document.querySelectorAll( 'input[name="payment_method"]' ).forEach( ( radio ) => radio.remove() );

		init( $, DATA );

		expect( elements.mount ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps the fields when updated_checkout leaves the container in place', () => {
		const elements = fakeElements();
		checkoutPage();
		init( $, DATA );

		$( document.body ).trigger( 'updated_checkout' );

		expect( elements.mount ).toHaveBeenCalledTimes( 1 );
		expect( elements.card.destroy ).not.toHaveBeenCalled();
	} );

	it( 'keeps the mounted fields when updated_checkout replaced the payment section', () => {
		const elements = fakeElements();
		checkoutPage();
		init( $, DATA );
		const mounted = document.querySelector( '[data-routable-card-fields]' );
		mounted.appendChild( document.createElement( 'iframe' ) ); // What the card fields put in it.

		document.querySelector( '#order_review' ).innerHTML = paymentMethods();
		$( document.body ).trigger( 'updated_checkout' );

		expect( elements.mount ).toHaveBeenCalledTimes( 1 );
		expect( elements.card.destroy ).not.toHaveBeenCalled();
		expect( document.querySelector( '[data-routable-card-fields]' ) ).toBe( mounted );
		expect( document.querySelectorAll( '[data-routable-card-fields]' ) ).toHaveLength( 1 );
		expect( mounted.querySelector( 'iframe' ) ).not.toBeNull();
	} );

	it( 'the kept fields still make the token after the section was replaced', async () => {
		const elements = fakeElements( { createToken: () => Promise.resolve( { token: TOKEN } ) } );
		const form = checkoutPage();
		init( $, DATA );

		document.querySelector( '#order_review' ).innerHTML = paymentMethods();
		$( document.body ).trigger( 'updated_checkout' );
		$( form ).triggerHandler( 'checkout_place_order_routable' );
		await flush();

		expect( elements.card.createToken ).toHaveBeenCalledTimes( 1 );
		expect( token() ).toBe( TOKEN );
	} );

	it( 'mounts again when the new container is not an empty one to fill', () => {
		const elements = fakeElements();
		checkoutPage();
		init( $, DATA );
		const first = elements.card;

		document.querySelector( '#order_review' ).innerHTML = paymentMethods();
		document.querySelector( '[data-routable-card-fields]' ).appendChild( document.createElement( 'span' ) );
		$( document.body ).trigger( 'updated_checkout' );

		expect( first.destroy ).toHaveBeenCalledTimes( 1 );
		expect( elements.mount ).toHaveBeenCalledTimes( 2 );
		expect( elements.card.options.container ).toBe( document.querySelector( '[data-routable-card-fields]' ) );
	} );

	it( 'does not throw when the card fields script is missing', () => {
		checkoutPage();

		expect( () => init( $, DATA ) ).not.toThrow();
	} );

	describe( 'shortcode checkout place order', () => {
		it( 'stops the submit, makes a token, fills the field and submits again', async () => {
			const elements = fakeElements( {
				createToken: () => Promise.resolve( { token: TOKEN, card: {}, expiresAt: 1 } ),
			} );
			const form = checkoutPage();
			init( $, DATA );

			expect( $( form ).triggerHandler( 'checkout_place_order_routable' ) ).toBe( false );
			await flush();

			expect( elements.card.createToken ).toHaveBeenCalledTimes( 1 );
			expect( token() ).toBe( TOKEN );
			expect( $.submits ).toEqual( [ form ] );
		} );

		it( 'lets the submit through once the field has a token', async () => {
			fakeElements( { createToken: () => Promise.resolve( { token: TOKEN } ) } );
			const form = checkoutPage();
			init( $, DATA );
			$( form ).triggerHandler( 'checkout_place_order_routable' );
			await flush();

			expect( $( form ).triggerHandler( 'checkout_place_order_routable' ) ).toBe( true );
		} );

		it( 'asks for one token at a time', async () => {
			let resolve;
			const elements = fakeElements( { createToken: () => new Promise( ( r ) => ( resolve = r ) ) } );
			const form = checkoutPage();
			init( $, DATA );

			$( form ).triggerHandler( 'checkout_place_order_routable' );
			expect( $( form ).triggerHandler( 'checkout_place_order_routable' ) ).toBe( false );
			resolve( { token: TOKEN } );
			await flush();

			expect( elements.card.createToken ).toHaveBeenCalledTimes( 1 );
			expect( $.submits ).toHaveLength( 1 );
		} );

		it( 'stops on invalid fields without a notice', async () => {
			fakeElements( { createToken: () => Promise.resolve( { invalid: true } ) } );
			const form = checkoutPage();
			init( $, DATA );

			$( form ).triggerHandler( 'checkout_place_order_routable' );
			await flush();

			expect( token() ).toBe( '' );
			expect( $.submits ).toEqual( [] );
			expect( notice() ).toBeNull();
		} );

		it( 'shows the fields’ error as a checkout notice', async () => {
			fakeElements( {
				createToken: () => Promise.resolve( { error: 'Your card was refused.', code: 'card_declined' } ),
			} );
			const form = checkoutPage();
			init( $, DATA );

			$( form ).triggerHandler( 'checkout_place_order_routable' );
			await flush();

			expect( $.submits ).toEqual( [] );
			expect( notice().textContent ).toBe( 'Your card was refused.' );
			expect( notice().querySelector( '.woocommerce-error' ).getAttribute( 'role' ) ).toBe( 'alert' );
			expect( form.firstElementChild ).toBe( notice() );
		} );

		it( 'shows the plugin’s message for an error without text', async () => {
			fakeElements( { createToken: () => Promise.reject( new Error() ) } );
			const form = checkoutPage();
			init( $, DATA );

			$( form ).triggerHandler( 'checkout_place_order_routable' );
			await flush();

			expect( notice().textContent ).toBe( DATA.i18n.failed );
		} );

		it( 'shows the text as text, never as HTML', async () => {
			fakeElements( { createToken: () => Promise.resolve( { error: '<img src=x onerror=alert(1)>' } ) } );
			const form = checkoutPage();
			init( $, DATA );

			$( form ).triggerHandler( 'checkout_place_order_routable' );
			await flush();

			expect( notice().querySelector( 'img' ) ).toBeNull();
			expect( notice().textContent ).toBe( '<img src=x onerror=alert(1)>' );
		} );

		it( 'keeps one notice at a time', async () => {
			fakeElements( { createToken: () => Promise.resolve( { error: 'Nope.' } ) } );
			const form = checkoutPage();
			init( $, DATA );

			$( form ).triggerHandler( 'checkout_place_order_routable' );
			await flush();
			$( form ).triggerHandler( 'checkout_place_order_routable' );
			await flush();

			expect( document.querySelectorAll( '.routable-notice' ) ).toHaveLength( 1 );
		} );

		it( 'says card payments are unavailable when the fields could not mount', async () => {
			const form = checkoutPage();
			init( $, DATA );

			expect( $( form ).triggerHandler( 'checkout_place_order_routable' ) ).toBe( false );
			await flush();

			expect( notice().textContent ).toBe( DATA.i18n.unavailable );
			expect( $.submits ).toEqual( [] );
		} );

		it( 'clears the spent token after a checkout error', async () => {
			const elements = fakeElements( { createToken: () => Promise.resolve( { token: TOKEN } ) } );
			const form = checkoutPage();
			init( $, DATA );
			$( form ).triggerHandler( 'checkout_place_order_routable' );
			await flush();

			$( document.body ).trigger( 'checkout_error' );

			expect( token() ).toBe( '' );
			expect( $( form ).triggerHandler( 'checkout_place_order_routable' ) ).toBe( false );
			await flush();
			expect( elements.card.createToken ).toHaveBeenCalledTimes( 2 );
		} );

		it( 'never takes a value that is not a card token as one', () => {
			const elements = fakeElements();
			const form = checkoutPage();
			init( $, DATA );
			document.querySelector( '[data-routable-card-token]' ).value = 'tok_forged';

			expect( $( form ).triggerHandler( 'checkout_place_order_routable' ) ).toBe( false );
			expect( elements.card.createToken ).toHaveBeenCalledTimes( 1 );
		} );
	} );

	describe( 'order-pay', () => {
		it( 'stops the submit, makes a token and submits the form again', async () => {
			fakeElements( { createToken: () => Promise.resolve( { token: TOKEN } ) } );
			const form = payPage();
			init( $, DATA );

			expect( $( form ).triggerHandler( 'submit' ) ).toBe( false );
			await flush();

			expect( token() ).toBe( TOKEN );
			expect( $.submits ).toEqual( [ form ] );
			expect( $( form ).triggerHandler( 'submit' ) ).toBe( true );
		} );

		it( 'lets another gateway submit untouched', () => {
			const elements = fakeElements();
			const form = payPage( 'cod' );
			init( $, DATA );

			expect( $( form ).triggerHandler( 'submit' ) ).toBe( true );
			expect( elements.mount ).not.toHaveBeenCalled();
		} );

		it( 'unblocks the form after an error', async () => {
			fakeElements( { createToken: () => Promise.resolve( { error: 'Nope.' } ) } );
			const form = payPage();
			const real = $;
			const unblock = jest.fn();
			const removeClass = jest.fn();
			const wrapped = ( target ) => Object.assign( real( target ), { unblock, removeClass } );
			wrapped.submits = real.submits;
			init( wrapped, DATA );

			wrapped( form ).triggerHandler( 'submit' );
			await flush();

			expect( removeClass ).toHaveBeenCalledWith( 'processing' );
			expect( unblock ).toHaveBeenCalled();
			expect( notice().textContent ).toBe( 'Nope.' );
		} );
	} );

	describe( 'while the card is read', () => {
		/**
		 * A jQuery that records block(), unblock() and submits in one list, in order.
		 *
		 * @param {boolean} blocked Whether WooCommerce blocked the form already.
		 * @return {Object} The wrapped $ and its log.
		 */
		const recording = ( blocked = false ) => {
			const real = fakeJQuery();
			const log = [];
			let isBlocked = blocked;
			const wrapped = ( target ) =>
				Object.assign( real( target ), {
					block: ( options ) => {
						isBlocked = true;
						log.push( [ 'block', options ] );
					},
					unblock: () => {
						isBlocked = false;
						log.push( [ 'unblock' ] );
					},
					removeClass: () => {},
					data: ( key ) => ( key === 'blockUI.isBlocked' && isBlocked ? 1 : undefined ),
					trigger: ( event ) => {
						log.push( [ event ] );
						return real( target ).trigger( event );
					},
				} );
			wrapped.submits = real.submits;
			return { $: wrapped, log };
		};

		it( 'shows WooCommerce’s busy overlay on the checkout until the token comes', async () => {
			let answer;
			fakeElements( { createToken: () => new Promise( ( resolve ) => ( answer = resolve ) ) } );
			const form = checkoutPage();
			const { $: wrapped, log } = recording();
			init( wrapped, DATA );

			wrapped( form ).triggerHandler( 'checkout_place_order_routable' );
			await flush();

			expect( log ).toEqual( [
				[ 'block', { message: null, overlayCSS: { background: '#fff', opacity: 0.6 } } ],
			] );

			answer( { token: TOKEN } );
			await flush();

			expect( log.slice( 1 ) ).toEqual( [ [ 'unblock' ], [ 'submit' ] ] );
		} );

		it.each( [
			[ 'invalid fields', { invalid: true } ],
			[ 'an error', { error: 'Nope.' } ],
		] )( 'lifts the overlay after %s', async ( _name, made ) => {
			fakeElements( { createToken: () => Promise.resolve( made ) } );
			const form = checkoutPage();
			const { $: wrapped, log } = recording();
			init( wrapped, DATA );

			wrapped( form ).triggerHandler( 'checkout_place_order_routable' );
			await flush();

			expect( log.map( ( [ name ] ) => name ) ).toEqual( [ 'block', 'unblock' ] );
		} );

		it( 'keeps the overlay WooCommerce put on the order-pay form', async () => {
			let answer;
			fakeElements( { createToken: () => new Promise( ( resolve ) => ( answer = resolve ) ) } );
			const form = payPage();
			const { $: wrapped, log } = recording( true );
			init( wrapped, DATA );

			wrapped( form ).triggerHandler( 'submit' );
			await flush();

			expect( log ).toEqual( [] );

			answer( { token: TOKEN } );
			await flush();

			expect( log ).toEqual( [ [ 'unblock' ], [ 'submit' ] ] );
		} );
	} );

	it( 'the shortcode checkout ignores other gateways’ place order', () => {
		const elements = fakeElements();
		const form = checkoutPage();
		init( $, DATA );

		$( form ).triggerHandler( 'checkout_place_order_cod' );

		expect( elements.card.createToken ).not.toHaveBeenCalled();
	} );

	describe( 'with methods to pick from', () => {
		const pickable = ( picked ) => {
			const form = checkoutPage();
			const fields = document.querySelector( '[data-routable-card-fields]' );
			[ 'paypal', 'card' ].forEach( ( id ) => {
				const radio = document.createElement( 'input' );
				radio.type = 'radio';
				radio.name = 'routable_method';
				radio.value = id;
				radio.checked = id === picked;
				radio.setAttribute( 'data-routable-method', '' );
				fields.before( radio );
			} );
			return form;
		};
		const pick = ( id ) => document.querySelector( `[value="${ id }"]` ).click();

		it( 'lets the order go to another method with no card', () => {
			const elements = fakeElements();
			const form = pickable( 'paypal' );
			init( $, DATA );

			expect( $( form ).triggerHandler( 'checkout_place_order_routable' ) ).toBe( true );
			expect( elements.mount ).not.toHaveBeenCalled();
		} );

		it( 'mounts the card fields when card is picked, and takes the card', () => {
			const elements = fakeElements();
			const form = pickable( 'paypal' );
			init( $, DATA );

			pick( 'card' );

			expect( elements.mount ).toHaveBeenCalled();
			expect( $( form ).triggerHandler( 'checkout_place_order_routable' ) ).toBe( false );
		} );

		it( 'no longer asks for the card once another is picked', () => {
			fakeElements();
			const form = pickable( 'card' );
			init( $, DATA );

			pick( 'paypal' );

			expect( $( form ).triggerHandler( 'checkout_place_order_routable' ) ).toBe( true );
		} );
	} );
} );
