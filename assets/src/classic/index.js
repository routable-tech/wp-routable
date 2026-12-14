/**
 * The [woocommerce_checkout] shortcode checkout and the order-pay page, data from window.routableCheckout.
 *
 * Inline only: mounts the card fields into [data-routable-card-fields] when Routable is the chosen method (at once,
 * when card is picked among its methods, on updated_checkout and on payment_method_selected, which WooCommerce triggers on both pages). When updated_checkout
 * replaced the payment section, the mounted fields are put back in place of the new empty container, as the Checkout
 * block keeps its own. Place order (checkout_place_order_routable,
 * or the order-pay form's submit) stops the submit, shows WooCommerce's busy overlay, calls createToken(), fills
 * [data-routable-card-token] and submits again. Invalid fields stop it (the fields show why); an error shows a checkout notice. A token works once, so a
 * checkout error clears it.
 */
import { isCardToken, mountCardFields } from '../shared/card-fields';

const GATEWAY = 'routable';
const FIELDS = '[data-routable-card-fields]';
const TOKEN = '[data-routable-card-token]';
const METHOD = 'input[data-routable-method]';
const NOTICE = 'routable-notice';

/**
 * Whether Routable is the chosen payment method, paid by card where there are methods to pick from.
 *
 * @return {boolean} True when its radio is checked, or there are no radios at all.
 */
function isChosen() {
	const method = document.querySelector( METHOD + ':checked' );
	if ( method && method.value !== 'card' ) {
		return false;
	}
	const radio = document.querySelector( 'input[name="payment_method"]:checked' );
	if ( radio ) {
		return radio.value === GATEWAY;
	}
	return document.querySelector( 'input[name="payment_method"]' ) === null;
}

/**
 * Removes this script's notice.
 *
 * @param {HTMLElement} form The form.
 */
function clearNotice( form ) {
	form.querySelectorAll( '.' + NOTICE ).forEach( ( el ) => el.remove() );
}

/**
 * Shows a checkout error notice at the top of the form, as text.
 *
 * @param {HTMLElement} form    The form.
 * @param {string}      message The message.
 */
function showNotice( form, message ) {
	clearNotice( form );
	const group = document.createElement( 'div' );
	group.className = 'woocommerce-NoticeGroup woocommerce-NoticeGroup-checkout ' + NOTICE;
	const list = document.createElement( 'ul' );
	list.className = 'woocommerce-error';
	list.setAttribute( 'role', 'alert' );
	const item = document.createElement( 'li' );
	item.textContent = message;
	list.appendChild( item );
	group.appendChild( list );
	form.prepend( group );
	if ( typeof group.scrollIntoView === 'function' ) {
		group.scrollIntoView( { behavior: 'smooth', block: 'center' } );
	}
}

/**
 * Shows WooCommerce's own busy overlay on a form while the card is read (WooCommerce only blocks the checkout once
 * place order goes on, and the order-pay form on submit), unless it's blocked already.
 *
 * @param {( target: unknown ) => Object} $    jQuery.
 * @param {HTMLElement}                   form The form.
 */
function block( $, form ) {
	const $form = $( form );
	if ( typeof $form.block !== 'function' ) {
		return;
	}
	if ( typeof $form.data === 'function' && $form.data( 'blockUI.isBlocked' ) === 1 ) {
		return;
	}
	$form.block( { message: null, overlayCSS: { background: '#fff', opacity: 0.6 } } );
}

/**
 * Undoes WooCommerce's "processing" state of a form, where it set one.
 *
 * @param {( target: unknown ) => Object} $    jQuery.
 * @param {HTMLElement}                   form The form.
 */
function unblock( $, form ) {
	const $form = $( form );
	if ( typeof $form.removeClass === 'function' ) {
		$form.removeClass( 'processing' );
	}
	if ( typeof $form.unblock === 'function' ) {
		$form.unblock();
	}
}

/**
 * Starts the card fields on the page.
 *
 * @param {( target: unknown ) => Object} $    jQuery.
 * @param {Object}                        data window.routableCheckout.
 * @return {{ mount: () => void }|null} The controller, or null when there's nothing to do.
 */
export function init( $, data ) {
	if ( typeof $ !== 'function' || ! data || data.integration !== 'inline' || ! data.publicKey ) {
		return null;
	}
	const i18n = data.i18n || {};
	let fields = null;
	let mountedOn = null;
	let busy = false;

	const tokenInput = () => document.querySelector( TOKEN );

	const unmount = () => {
		if ( fields ) {
			fields.destroy();
		}
		fields = null;
		mountedOn = null;
	};

	const mount = () => {
		const container = document.querySelector( FIELDS );
		if ( ! container || ! isChosen() ) {
			return fields;
		}
		if ( fields && container === mountedOn ) {
			return fields;
		}
		if ( fields && mountedOn && ! mountedOn.isConnected && ! container.hasChildNodes() ) {
			// WooCommerce replaced the payment section (it only does when its HTML changed): the mounted fields go
			// back in place of the new empty container rather than being made again.
			container.replaceWith( mountedOn );
			return fields;
		}
		unmount();
		try {
			fields = mountCardFields( {
				container,
				publicKey: data.publicKey,
				appearance: data.appearance,
				locale: data.locale,
			} );
			mountedOn = container;
		} catch {
			fields = null;
		}
		return fields;
	};

	const tokenize = async ( form ) => {
		busy = true;
		block( $, form );
		clearNotice( form );
		const current = mount();
		const made = current ? await current.createToken() : { error: i18n.unavailable || '' };
		busy = false;

		const input = tokenInput();
		if ( made.token && input ) {
			input.value = made.token;
			// WooCommerce's checkout takes no submit while it's blocked: its own submit blocks it again at once.
			unblock( $, form );
			$( form ).trigger( 'submit' );
			return;
		}
		unblock( $, form );
		if ( made.invalid ) {
			return;
		}
		showNotice( form, made.error || i18n.failed || '' );
	};

	const placeOrder = ( form ) => {
		if ( ! isChosen() ) {
			return true;
		}
		const input = tokenInput();
		if ( input && isCardToken( input.value ) ) {
			return true;
		}
		if ( ! busy ) {
			tokenize( form );
		}
		return false;
	};

	const clearToken = () => {
		const input = tokenInput();
		if ( input ) {
			input.value = '';
		}
	};

	$( document.body ).on( 'updated_checkout payment_method_selected', () => {
		mount();
	} );
	document.addEventListener( 'change', ( event ) => {
		if ( event.target instanceof window.Element && event.target.matches( METHOD ) ) {
			mount();
		}
	} );
	$( document.body ).on( 'checkout_error', clearToken );

	const checkout = document.querySelector( 'form.checkout' );
	if ( checkout ) {
		$( checkout ).on( 'checkout_place_order_' + GATEWAY, () => placeOrder( checkout ) );
	}
	const payForm = document.querySelector( 'form#order_review' );
	if ( payForm ) {
		$( payForm ).on( 'submit', () => placeOrder( payForm ) );
	}

	mount();

	return { mount };
}

/* istanbul ignore next -- the page's own start. */
if ( typeof window !== 'undefined' && typeof window.jQuery === 'function' && window.routableCheckout ) {
	window.jQuery( () => init( window.jQuery, window.routableCheckout ) );
}
