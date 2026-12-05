/**
 * The one wrapper around window.RoutableElements both checkouts use.
 *
 * mountCardFields( { container, publicKey, appearance } ) → { ready, createToken, appearance, destroy }
 * createToken() resolves to { token: 'otok_…', card, expiresAt } | { invalid: true } | { error, code? }; it never
 * rejects. Never logs or stores card data or the token beyond the hidden field.
 */

const CARD_TOKEN = /^otok_[A-Za-z0-9]+$/;

/**
 * Whether a value is a one-time card token.
 *
 * @param {unknown} value The value.
 * @return {boolean} True for `otok_…`.
 */
export function isCardToken( value ) {
	return typeof value === 'string' && CARD_TOKEN.test( value );
}

/**
 * The error answer for anything that isn't a token or invalid fields.
 *
 * @param {unknown} made What the fields answered (or threw).
 * @return {{ error: string, code?: string }} The error.
 */
function errorOf( made ) {
	const error = { error: made && typeof made.error === 'string' ? made.error : '' };
	if ( made && typeof made.code === 'string' && made.code !== '' ) {
		error.code = made.code;
	}
	return error;
}

/**
 * Mounts the card fields.
 *
 * @param {Object}      options              Mount options.
 * @param {HTMLElement} options.container    Where the fields go.
 * @param {string}      options.publicKey    The account's pk_ key.
 * @param {Object}      [options.appearance] `{ theme, variables? }`.
 * @param {string}      [options.locale]     The fields' language.
 * @return {{ ready: Promise<void>, createToken: () => Promise<Object>, appearance: ( appearance: Object ) => void, destroy: () => void }} The fields.
 * @throws {Error} When the card fields script isn't loaded or refuses the options.
 */
export function mountCardFields( { container, publicKey, appearance, locale } ) {
	const elements = window.RoutableElements;
	if ( ! elements || typeof elements.mount !== 'function' ) {
		throw new Error( 'The card fields script is not loaded.' );
	}

	const options = { container, publicKey };
	if ( appearance ) {
		options.appearance = appearance;
	}
	if ( locale ) {
		options.locale = locale;
	}
	const card = elements.mount( options );
	const ready = card.ready;
	if ( ready && typeof ready.catch === 'function' ) {
		ready.catch( () => {} );
	}
	let destroyed = false;

	return {
		ready,

		async createToken() {
			if ( destroyed ) {
				return { error: '' };
			}
			let made;
			try {
				made = await card.createToken();
			} catch ( e ) {
				return { error: e && typeof e.message === 'string' ? e.message : '' };
			}
			if ( made && made.invalid === true ) {
				return { invalid: true };
			}
			if ( made && isCardToken( made.token ) ) {
				return made;
			}
			return errorOf( made );
		},

		appearance( next ) {
			if ( ! destroyed ) {
				card.appearance( next );
			}
		},

		destroy() {
			if ( destroyed ) {
				return;
			}
			destroyed = true;
			card.destroy();
		},
	};
}
