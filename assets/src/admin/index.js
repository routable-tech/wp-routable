/**
 * Settings tabs and the setup wizard.
 *
 * - Rows that apply to one integration only (window.routableAdmin.inlineOnly / redirectOnly: input IDs) show only
 *   while that integration is chosen.
 * - Colour rows (lightOnly / darkOnly: input IDs) show only for their theme, both on auto.
 * - Buttons with data-routable-confirm="<i18n key>" ask first.
 * - Colour inputs with data-routable-color get wp-color-picker (the settings tabs use WooCommerce's own picker).
 *
 * - The payment logo picker (details[data-routable-logos]) shows the ticked logos while closed, and closes on a click
 *   elsewhere or Escape.
 * - The payment methods picker (methods.js) shows while methods show at checkout.
 * - On the Plugins page, this plugin's Deactivate link opens dialog[data-routable-deactivate]. Without modal dialogs the
 *   link works as usual.
 *
 * The inline choice is disabled by the server unless the account is Pro and a public key is saved.
 */
import './admin.scss';
import { wireMethods } from './methods';

/**
 * The table row of an input.
 *
 * @param {Document} doc The document.
 * @param {string}   id  The input's ID.
 * @return {?HTMLElement} The row, or null.
 */
export function rowOf( doc, id ) {
	const input = doc.getElementById( id );
	return input ? input.closest( 'tr' ) : null;
}

/**
 * The integration chosen now.
 *
 * @param {Document} doc The document.
 * @return {string} `redirect` or `inline`.
 */
export function chosenIntegration( doc ) {
	const checked = doc.querySelector( 'input[data-routable-integration]:checked' );
	return checked && checked.value === 'inline' ? 'inline' : 'redirect';
}

/**
 * Shows the rows of the chosen integration and hides the other's.
 *
 * @param {Document} doc  The document.
 * @param {Object}   data window.routableAdmin.
 */
export function toggleRows( doc, data ) {
	const integration = chosenIntegration( doc );
	const apply = ( ids, shownFor ) =>
		( Array.isArray( ids ) ? ids : [] ).forEach( ( id ) => {
			const row = rowOf( doc, id );
			if ( row ) {
				row.hidden = integration !== shownFor;
			}
		} );

	apply( data.inlineOnly, 'inline' );
	apply( data.redirectOnly, 'redirect' );
	toggleColours( doc, data );
}

/**
 * Shows the colour sets of the chosen theme: both on auto, else its own. The other set keeps its values, unsent. Off
 * Inline, on a page with the integration radios, they all stay hidden.
 *
 * @param {Document} doc  The document.
 * @param {Object}   data window.routableAdmin.
 */
export function toggleColours( doc, data ) {
	const theme = doc.getElementById( data.themeField );
	if ( ! theme ) {
		return;
	}
	const offInline =
		doc.querySelector( 'input[data-routable-integration]' ) !== null && chosenIntegration( doc ) !== 'inline';
	const apply = ( ids, scheme ) =>
		( Array.isArray( ids ) ? ids : [] ).forEach( ( id ) => {
			const row = rowOf( doc, id );
			if ( row ) {
				row.hidden = offInline || ( theme.value !== 'auto' && theme.value !== scheme );
			}
		} );

	apply( data.lightOnly, 'light' );
	apply( data.darkOnly, 'dark' );
}

/**
 * Wires a payment logo picker up.
 *
 * @param {Document}    doc     The document.
 * @param {HTMLElement} details The picker.
 */
function wireLogoPicker( doc, details ) {
	const none = details.querySelector( '[data-routable-logos-none]' );

	details.addEventListener( 'change', () => {
		const boxes = [ ...details.querySelectorAll( 'input[type="checkbox"]' ) ];
		boxes.forEach( ( box ) => {
			const logo = details.querySelector( `[data-routable-logo="${ box.value }"]` );
			if ( logo ) {
				logo.hidden = ! box.checked;
			}
		} );
		if ( none ) {
			none.hidden = boxes.some( ( box ) => box.checked );
		}
	} );

	doc.addEventListener( 'click', ( event ) => {
		if ( ! details.contains( event.target ) ) {
			details.open = false;
		}
	} );

	doc.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Escape' && details.open ) {
			details.open = false;
			details.querySelector( 'summary' ).focus();
		}
	} );
}

/**
 * Makes this plugin's Deactivate link open the dialog. Without modal dialogs the link is left to work as usual.
 *
 * @param {Document}          doc    The document.
 * @param {HTMLDialogElement} dialog The dialog.
 */
function wireDeactivateDialog( doc, dialog ) {
	if ( typeof dialog.showModal !== 'function' ) {
		return;
	}
	const plugin = dialog.getAttribute( 'data-routable-plugin' );
	const row = [ ...doc.querySelectorAll( 'tr[data-plugin]' ) ].find(
		( candidate ) => candidate.getAttribute( 'data-plugin' ) === plugin
	);
	const link = row ? row.querySelector( '.deactivate a' ) : null;
	if ( link ) {
		link.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			dialog.showModal();
		} );
	}
	const cancel = dialog.querySelector( '[data-routable-deactivate-cancel]' );
	if ( cancel ) {
		cancel.addEventListener( 'click', () => dialog.close() );
	}
}

/**
 * Wires the page up.
 *
 * @param {Document}                      doc  The document.
 * @param {Object}                        data window.routableAdmin.
 * @param {( target: unknown ) => Object} $    jQuery, when the page has it.
 */
export function init( doc = document, data = window.routableAdmin || {}, $ = window.jQuery ) {
	const radios = doc.querySelectorAll( 'input[data-routable-integration]' );
	radios.forEach( ( radio ) => radio.addEventListener( 'change', () => toggleRows( doc, data ) ) );
	if ( radios.length > 0 ) {
		toggleRows( doc, data );
	}
	const theme = doc.getElementById( data.themeField );
	if ( theme ) {
		theme.addEventListener( 'change', () => toggleColours( doc, data ) );
		toggleColours( doc, data );
	}

	doc.querySelectorAll( 'details[data-routable-logos]' ).forEach( ( details ) => wireLogoPicker( doc, details ) );

	wireMethods( doc, data, $ );

	const deactivate = doc.querySelector( 'dialog[data-routable-deactivate]' );
	if ( deactivate ) {
		wireDeactivateDialog( doc, deactivate );
	}

	const i18n = data.i18n || {};
	doc.querySelectorAll( '[data-routable-confirm]' ).forEach( ( button ) => {
		button.addEventListener( 'click', ( event ) => {
			const message = i18n[ button.getAttribute( 'data-routable-confirm' ) ];
			// eslint-disable-next-line no-alert -- A plain confirmation before a destructive action.
			if ( typeof message === 'string' && message !== '' && ! window.confirm( message ) ) {
				event.preventDefault();
			}
		} );
	} );

	const colors = doc.querySelectorAll( 'input[data-routable-color]' );
	if ( colors.length > 0 && typeof $ === 'function' && $.fn && typeof $.fn.wpColorPicker === 'function' ) {
		$( colors ).wpColorPicker();
	}
}

if ( typeof document !== 'undefined' && typeof window !== 'undefined' && window.routableAdmin ) {
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', () => init() );
	} else {
		init();
	}
}
