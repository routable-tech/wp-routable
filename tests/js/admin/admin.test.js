/**
 * Tests for the settings tabs and setup wizard bundle.
 */
import { chosenIntegration, init, rowOf, toggleColours, toggleRows } from '../../../assets/src/admin/index';

const DATA = {
	isPro: true,
	hasPublicKey: true,
	inlineOnly: [ 'woocommerce_routable_appearance_theme', 'woocommerce_routable_color_primary' ],
	redirectOnly: [ 'woocommerce_routable_checkout_brand' ],
	i18n: { confirmDisconnect: 'Disconnect this Routable account?', confirmRecreate: 'Make a new webhook endpoint?' },
};

describe( 'the deactivate dialog', () => {
	/**
	 * A Plugins page with this plugin's row and dialog.
	 *
	 * @param {boolean} supported Whether the browser has modal dialogs.
	 */
	function plugins( supported = true ) {
		document.body.innerHTML = `
			<table>
				<tr data-plugin="other/other.php"><td><span class="deactivate"><a id="other" href="#other">Deactivate</a></span></td></tr>
				<tr data-plugin="wp-routable/wp-routable.php"><td><span class="deactivate"><a id="ours" href="#ours">Deactivate</a></span></td></tr>
			</table>
			<dialog data-routable-deactivate data-routable-plugin="wp-routable/wp-routable.php">
				<button type="button" data-routable-deactivate-cancel>Cancel</button>
			</dialog>`;
		const dialog = document.querySelector( 'dialog' );
		dialog.showModal = supported ? jest.fn() : undefined;
		dialog.close = jest.fn();
		return dialog;
	}

	/**
	 * Clicks a link and says whether its default was stopped.
	 *
	 * @param {string} id The link's ID.
	 * @return {boolean} Whether the click was stopped.
	 */
	function clicked( id ) {
		const event = new MouseEvent( 'click', { bubbles: true, cancelable: true } );
		document.getElementById( id ).dispatchEvent( event );
		return event.defaultPrevented;
	}

	it( 'opens instead of deactivating this plugin', () => {
		const dialog = plugins();
		init( document, DATA );

		expect( clicked( 'ours' ) ).toBe( true );
		expect( dialog.showModal ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'leaves other plugins alone', () => {
		const dialog = plugins();
		init( document, DATA );

		expect( clicked( 'other' ) ).toBe( false );
		expect( dialog.showModal ).not.toHaveBeenCalled();
	} );

	it( 'closes on Cancel', () => {
		const dialog = plugins();
		init( document, DATA );

		document.querySelector( '[data-routable-deactivate-cancel]' ).click();

		expect( dialog.close ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'lets the plain link work without modal dialogs', () => {
		plugins( false );
		init( document, DATA );

		expect( clicked( 'ours' ) ).toBe( false );
	} );
} );

/**
 * A settings table like the Checkout tab's.
 *
 * @param {string} integration The checked integration.
 */
function page( integration = 'redirect' ) {
	document.body.innerHTML = `
		<form>
		<table>
			<tr><td>
				<input type="radio" name="woocommerce_routable_integration" value="redirect" data-routable-integration ${
					integration === 'redirect' ? 'checked' : ''
				} />
				<input type="radio" name="woocommerce_routable_integration" value="inline" data-routable-integration ${
					integration === 'inline' ? 'checked' : ''
				} />
			</td></tr>
			<tr id="brand-row"><td><select id="woocommerce_routable_checkout_brand"></select></td></tr>
			<tr id="theme-row"><td><select id="woocommerce_routable_appearance_theme"></select></td></tr>
			<tr id="color-row"><td><input id="woocommerce_routable_color_primary" data-routable-color /></td></tr>
			<tr id="profile-row"><td><select id="woocommerce_routable_routing_profile"></select></td></tr>
		</table>
		<button type="button" id="disconnect" data-routable-confirm="confirmDisconnect">Disconnect</button>
		<button type="button" id="unknown" data-routable-confirm="nope">Other</button>
		</form>`;
}

const row = ( id ) => document.getElementById( id );

describe( 'the payment logo picker', () => {
	/**
	 * A picker with Visa ticked.
	 *
	 * @return {Object} Its parts.
	 */
	function picker() {
		document.body.innerHTML = `
			<details data-routable-logos>
				<summary id="summary">
					<img data-routable-logo="visa" alt="" />
					<img data-routable-logo="amex" alt="" hidden />
					<span id="none" data-routable-logos-none hidden>None</span>
				</summary>
				<input type="checkbox" id="visa" value="visa" checked />
				<input type="checkbox" id="amex" value="amex" />
			</details>
			<button type="button" id="outside">Elsewhere</button>`;
		init( document, DATA );
		return {
			details: document.querySelector( 'details' ),
			preview: ( id ) => document.querySelector( `[data-routable-logo="${ id }"]` ),
			none: document.getElementById( 'none' ),
			tick: ( id, on ) => {
				const box = document.getElementById( id );
				box.checked = on;
				box.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			},
		};
	}

	it( 'shows the logo of a box as it is ticked', () => {
		const { preview, none, tick } = picker();

		tick( 'amex', true );

		expect( preview( 'amex' ).hidden ).toBe( false );
		expect( none.hidden ).toBe( true );
	} );

	it( 'says none when every box is unticked', () => {
		const { preview, none, tick } = picker();

		tick( 'visa', false );

		expect( preview( 'visa' ).hidden ).toBe( true );
		expect( none.hidden ).toBe( false );
	} );

	it( 'stays open while boxes are ticked', () => {
		const { details } = picker();
		details.open = true;

		document.getElementById( 'amex' ).click();

		expect( details.open ).toBe( true );
	} );

	it( 'closes on a click elsewhere', () => {
		const { details } = picker();
		details.open = true;

		document.getElementById( 'outside' ).click();

		expect( details.open ).toBe( false );
	} );

	it( 'closes on Escape and hands focus back', () => {
		const { details } = picker();
		details.open = true;
		document.getElementById( 'amex' ).focus();

		document.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );

		expect( details.open ).toBe( false );
		expect( document.activeElement ).toBe( document.getElementById( 'summary' ) );
	} );

	it( 'leaves focus alone on Escape when it is closed', () => {
		const { details } = picker();
		const outside = document.getElementById( 'outside' );
		outside.focus();

		document.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );

		expect( details.open ).toBe( false );
		expect( document.activeElement ).toBe( outside );
	} );
} );

describe( 'rowOf', () => {
	it( 'finds the row of an input', () => {
		page();
		expect( rowOf( document, 'woocommerce_routable_checkout_brand' ) ).toBe( row( 'brand-row' ) );
	} );

	it( 'is null for an input that is not there', () => {
		page();
		expect( rowOf( document, 'nope' ) ).toBeNull();
	} );
} );

describe( 'chosenIntegration', () => {
	it( 'reads the checked radio', () => {
		page( 'inline' );
		expect( chosenIntegration( document ) ).toBe( 'inline' );
	} );

	it( 'is redirect when nothing is checked', () => {
		page( 'none' );
		expect( chosenIntegration( document ) ).toBe( 'redirect' );
	} );
} );

describe( 'toggleRows', () => {
	it( 'shows the card fields rows for inline only', () => {
		page( 'inline' );
		toggleRows( document, DATA );

		expect( row( 'theme-row' ).hidden ).toBe( false );
		expect( row( 'color-row' ).hidden ).toBe( false );
		expect( row( 'brand-row' ).hidden ).toBe( true );
		expect( row( 'profile-row' ).hidden ).toBe( false );
	} );

	it( 'shows the brand row for redirect only', () => {
		page( 'redirect' );
		toggleRows( document, DATA );

		expect( row( 'theme-row' ).hidden ).toBe( true );
		expect( row( 'color-row' ).hidden ).toBe( true );
		expect( row( 'brand-row' ).hidden ).toBe( false );
	} );

	it( 'copes with missing lists and inputs', () => {
		page( 'inline' );
		expect( () => toggleRows( document, { inlineOnly: [ 'nope' ] } ) ).not.toThrow();
	} );
} );

describe( 'toggleColours', () => {
	const SCHEMES = {
		themeField: 'theme',
		lightOnly: [ 'light_text' ],
		darkOnly: [ 'dark_text' ],
		inlineOnly: [],
		redirectOnly: [],
	};
	const colours = ( theme, radios = '' ) => {
		document.body.innerHTML = `${ radios }<table>
			<tr><td><select id="theme"><option value="auto">Auto</option><option value="light">Light</option><option value="dark">Dark</option></select></td></tr>
			<tr id="light-row"><td><input id="light_text" /></td></tr>
			<tr id="dark-row"><td><input id="dark_text" /></td></tr>
		</table>`;
		document.getElementById( 'theme' ).value = theme;
	};

	it.each( [
		[ 'auto', false, false ],
		[ 'light', false, true ],
		[ 'dark', true, false ],
	] )( '%s shows its own colours', ( theme, lightHidden, darkHidden ) => {
		colours( theme );
		toggleColours( document, SCHEMES );

		expect( document.getElementById( 'light-row' ).hidden ).toBe( lightHidden );
		expect( document.getElementById( 'dark-row' ).hidden ).toBe( darkHidden );
	} );

	it( 'follows the theme as it changes', () => {
		colours( 'auto' );
		init( document, SCHEMES, undefined );
		expect( document.getElementById( 'dark-row' ).hidden ).toBe( false );

		const theme = document.getElementById( 'theme' );
		theme.value = 'light';
		theme.dispatchEvent( new Event( 'change' ) );

		expect( document.getElementById( 'dark-row' ).hidden ).toBe( true );
		expect( document.getElementById( 'light-row' ).hidden ).toBe( false );
	} );

	it( 'hides both sets with Redirect chosen, where the radios show', () => {
		colours( 'auto', '<input type="radio" data-routable-integration value="redirect" checked />' );
		toggleColours( document, SCHEMES );

		expect( document.getElementById( 'light-row' ).hidden ).toBe( true );
		expect( document.getElementById( 'dark-row' ).hidden ).toBe( true );
	} );

	it( 'copes with no theme on the page', () => {
		document.body.innerHTML = '';
		expect( () => toggleColours( document, SCHEMES ) ).not.toThrow();
	} );
} );

describe( 'init', () => {
	it( 'sets the rows at once and follows the radios', () => {
		page( 'redirect' );
		init( document, DATA, undefined );
		expect( row( 'theme-row' ).hidden ).toBe( true );

		const inline = document.querySelector( 'input[value="inline"]' );
		inline.checked = true;
		inline.dispatchEvent( new Event( 'change' ) );

		expect( row( 'theme-row' ).hidden ).toBe( false );
		expect( row( 'brand-row' ).hidden ).toBe( true );
	} );

	it( 'leaves pages without the radios alone', () => {
		document.body.innerHTML =
			'<table><tr id="r"><td><input id="woocommerce_routable_color_primary" /></td></tr></table>';
		init( document, DATA, undefined );
		expect( row( 'r' ).hidden ).toBe( false );
	} );

	it( 'asks before a confirmed button and stops when declined', () => {
		page();
		init( document, DATA, undefined );
		const confirm = jest.spyOn( window, 'confirm' ).mockReturnValue( false );

		const event = new MouseEvent( 'click', { bubbles: true, cancelable: true } );
		row( 'disconnect' ).dispatchEvent( event );

		expect( confirm ).toHaveBeenCalledWith( 'Disconnect this Routable account?' );
		expect( event.defaultPrevented ).toBe( true );
	} );

	it( 'goes ahead when accepted', () => {
		page();
		init( document, DATA, undefined );
		jest.spyOn( window, 'confirm' ).mockReturnValue( true );

		const event = new MouseEvent( 'click', { bubbles: true, cancelable: true } );
		row( 'disconnect' ).dispatchEvent( event );

		expect( event.defaultPrevented ).toBe( false );
	} );

	it( 'does not ask without a message', () => {
		page();
		init( document, DATA, undefined );
		const confirm = jest.spyOn( window, 'confirm' );

		row( 'unknown' ).dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true } ) );

		expect( confirm ).not.toHaveBeenCalled();
	} );

	it( 'turns colour inputs into colour pickers when jQuery has them', () => {
		page();
		const picker = jest.fn();
		const $ = jest.fn( () => ( { wpColorPicker: picker } ) );
		$.fn = { wpColorPicker: () => {} };

		init( document, DATA, $ );

		expect( $ ).toHaveBeenCalledTimes( 1 );
		expect( Array.from( $.mock.calls[ 0 ][ 0 ] ) ).toEqual( [
			document.getElementById( 'woocommerce_routable_color_primary' ),
		] );
		expect( picker ).toHaveBeenCalled();
	} );

	it( 'skips colour pickers without jQuery or the plugin', () => {
		page();
		const $ = jest.fn();
		$.fn = {};

		expect( () => init( document, DATA, $ ) ).not.toThrow();
		expect( $ ).not.toHaveBeenCalled();
		expect( () => init( document, DATA, undefined ) ).not.toThrow();
	} );

	it( 'runs with the page data by default', () => {
		page( 'inline' );
		window.routableAdmin = DATA;

		init();

		expect( row( 'brand-row' ).hidden ).toBe( true );
	} );
} );
