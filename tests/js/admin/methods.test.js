/**
 * The payment methods picker.
 */
import { wireMethods } from '../../../assets/src/admin/methods';

const row = ( id, hidden, last ) => `
	<li data-routable-row="${ id }" class="${ last ? 'is-last' : '' }" ${ hidden ? 'hidden' : '' }>
		<input type="hidden" name="m[order][]" value="${ id }" />
		<input type="hidden" data-routable-icon value="" />
		<img data-routable-icon-image data-default="/${ id }.svg" src="/${ id }.svg" />
		<button type="button" data-routable-icon-change></button>
		<button type="button" data-routable-icon-reset hidden></button>
		${
			last
				? ''
				: '<button type="button" data-routable-move="up"></button><button type="button" data-routable-move="down"></button>'
		}
		<button type="button" data-routable-remove></button>
	</li>`;

const DATA = { methodsField: 'mode', i18n: { chooseIcon: 'Choose an icon', useIcon: 'Use this icon' } };

function page( mode = 'choose' ) {
	document.body.innerHTML = `
		<select id="mode"><option value="one">One</option><option value="choose">Choose</option></select>
		<table><tr data-routable-methods-row><td><div data-routable-methods>
			<select multiple data-routable-methods-select>
				<option value="paypal" selected>PayPal</option>
				<option value="klarna" selected>Klarna</option>
				<option value="ideal">iDEAL</option>
				<option value="card" selected>Card</option>
			</select>
			<ul data-routable-methods-list>${ row( 'paypal' ) }${ row( 'klarna' ) }${ row( 'ideal', true ) }${ row(
				'card',
				false,
				true
			) }</ul>
		</div></td></tr></table>`;
	document.getElementById( 'mode' ).value = mode;
	wireMethods( document, DATA, undefined );
}

const q = ( selector ) => document.querySelector( selector );
const rowEl = ( id ) => q( `[data-routable-row="${ id }"]` );
const shown = () =>
	[ ...document.querySelectorAll( '[data-routable-row]' ) ]
		.filter( ( el ) => ! el.hidden )
		.map( ( el ) => el.getAttribute( 'data-routable-row' ) );
const option = ( id ) => q( `option[value="${ id }"]` );
const choose = ( id, on ) => {
	option( id ).selected = on;
	q( '[data-routable-methods-select]' ).dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
};
const press = ( id, what ) => rowEl( id ).querySelector( what ).click();

afterEach( () => {
	delete window.wp.media;
} );

describe( 'the payment methods picker', () => {
	beforeAll( () => {
		window.wp = window.wp || {};
	} );

	it.each( [
		[ 'choose', false ],
		[ 'one', true ],
	] )( 'shows only while methods show at checkout: %s', ( mode, hidden ) => {
		page( mode );
		expect( q( '[data-routable-methods-row]' ).hidden ).toBe( hidden );
	} );

	it( 'follows the choice', () => {
		page( 'one' );
		q( '#mode' ).value = 'choose';
		q( '#mode' ).dispatchEvent( new window.Event( 'change' ) );
		expect( q( '[data-routable-methods-row]' ).hidden ).toBe( false );
	} );

	it( 'puts a newly picked method after the others, before card', () => {
		page();
		choose( 'ideal', true );
		expect( shown() ).toEqual( [ 'paypal', 'klarna', 'ideal', 'card' ] );
	} );

	it( 'picks card, always last', () => {
		page();
		choose( 'card', false );
		choose( 'ideal', true );
		choose( 'card', true );
		expect( shown() ).toEqual( [ 'paypal', 'klarna', 'ideal', 'card' ] );
	} );

	it( 'removes one, unpicking it', () => {
		page();
		press( 'klarna', '[data-routable-remove]' );
		expect( shown() ).toEqual( [ 'paypal', 'card' ] );
		expect( option( 'klarna' ).selected ).toBe( false );
	} );

	it( 'moves one, never past card', () => {
		page();
		const changed = jest.fn();
		q( '[data-routable-methods-select]' ).addEventListener( 'change', changed );
		press( 'klarna', '[data-routable-move="up"]' );
		expect( shown() ).toEqual( [ 'klarna', 'paypal', 'card' ] );
		expect( changed ).toHaveBeenCalledTimes( 1 );
		press( 'klarna', '[data-routable-move="up"]' );
		press( 'paypal', '[data-routable-move="down"]' );
		expect( shown() ).toEqual( [ 'klarna', 'paypal', 'card' ] );
		expect( changed ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'takes an icon from the media library, and resets it', () => {
		page();
		let select;
		const open = jest.fn();
		window.wp.media = jest.fn( () => ( {
			on: ( event, fn ) => {
				select = fn;
			},
			open,
			state: () => ( {
				get: () => ( {
					first: () => ( {
						toJSON: () => ( { id: 7, url: '/big.png', sizes: { medium: { url: '/pp.png' } } } ),
					} ),
				} ),
			} ),
		} ) );

		press( 'paypal', '[data-routable-icon-change]' );
		expect( open ).toHaveBeenCalled();
		select();

		const icon = rowEl( 'paypal' ).querySelector( '[data-routable-icon]' );
		const image = rowEl( 'paypal' ).querySelector( 'img' );
		const reset = rowEl( 'paypal' ).querySelector( '[data-routable-icon-reset]' );
		expect( icon.value ).toBe( '7' );
		expect( image.getAttribute( 'src' ) ).toBe( '/pp.png' );
		expect( reset.hidden ).toBe( false );

		reset.click();
		expect( icon.value ).toBe( '' );
		expect( image.getAttribute( 'src' ) ).toBe( '/paypal.svg' );
		expect( reset.hidden ).toBe( true );
	} );

	it( 'does nothing without a media library', () => {
		page();
		expect( () => press( 'paypal', '[data-routable-icon-change]' ) ).not.toThrow();
	} );
} );
