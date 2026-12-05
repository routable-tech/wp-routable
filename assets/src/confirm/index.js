/**
 * The "Confirming your order" page, data from window.routableConfirm: checks statusUrl at once and every interval
 * ms (one check in flight at a time), follows `redirect`, and after timeout ms says it's still confirming, shows
 * the order link and stops.
 */
import './confirm.scss';

const INTERVAL = 5000;
const TIMEOUT = 120000;
const WEB_URL = /^https?:\/\/[^/]/i;

/**
 * A positive number, or the fallback.
 *
 * @param {unknown} value    The value.
 * @param {number}  fallback The default.
 * @return {number} The number.
 */
const positive = ( value, fallback ) => ( typeof value === 'number' && value > 0 ? value : fallback );

/**
 * Starts the checks.
 *
 * @param {Object}                  options            Options.
 * @param {Object}                  options.data       window.routableConfirm.
 * @param {HTMLElement|null}        options.root       [data-routable-confirm].
 * @param {typeof fetch}            [options.fetch]    fetch().
 * @param {( url: string ) => void} [options.navigate] Goes to a URL.
 * @return {() => void} Stops the checks.
 */
export function startConfirm( {
	data,
	root,
	fetch = ( ...args ) => window.fetch( ...args ),
	navigate = ( url ) => window.location.assign( url ),
} ) {
	if ( ! data || typeof data.statusUrl !== 'string' || data.statusUrl === '' || ! root ) {
		return () => {};
	}
	const i18n = data.i18n || {};
	const interval = positive( data.interval, INTERVAL );
	const message = root.querySelector( '[data-routable-confirm-message]' );
	const link = root.querySelector( '[data-routable-confirm-link]' );
	let stopped = false;
	let timer = null;

	const say = ( text ) => {
		if ( message && typeof text === 'string' && text !== '' ) {
			message.textContent = text;
		}
	};

	const stop = () => {
		stopped = true;
		clearTimeout( timer );
		clearTimeout( deadline );
	};

	const check = async () => {
		let body = null;
		try {
			const response = await fetch( data.statusUrl, {
				credentials: 'same-origin',
				cache: 'no-store',
				headers: { Accept: 'application/json' },
			} );
			body = response.ok ? await response.json() : null;
		} catch {
			body = null;
		}

		if ( body && typeof body.redirect === 'string' && WEB_URL.test( body.redirect ) ) {
			stop();
			navigate( body.redirect );
			return;
		}
		if ( stopped ) {
			return;
		}
		say( body ? i18n.confirming : i18n.error );
		timer = setTimeout( check, interval );
	};

	const deadline = setTimeout(
		() => {
			stop();
			say( i18n.stillConfirming );
			root.classList.add( 'is-waiting' );
			if ( link ) {
				link.hidden = false;
			}
		},
		positive( data.timeout, TIMEOUT )
	);

	check();

	return stop;
}

/* istanbul ignore next -- the page's own start. */
if ( typeof window !== 'undefined' && window.routableConfirm ) {
	const begin = () =>
		startConfirm( { data: window.routableConfirm, root: document.querySelector( '[data-routable-confirm]' ) } );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', begin, { once: true } );
	} else {
		begin();
	}
}
