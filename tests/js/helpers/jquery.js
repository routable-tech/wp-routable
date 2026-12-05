/**
 * The little of jQuery the classic bundle uses: on( 'a b', fn ), trigger( event, args ), triggerHandler( event, args ).
 * Handlers are kept per element, as jQuery does; trigger( 'submit' ) is recorded in `submits`.
 *
 * @return {( target: unknown ) => Object} The fake `$`, with `submits` (elements a submit was triggered on).
 */
export function fakeJQuery() {
	const handlers = new Map();

	const list = ( el, event ) => {
		if ( ! handlers.has( el ) ) {
			handlers.set( el, {} );
		}
		const byEvent = handlers.get( el );
		byEvent[ event ] = byEvent[ event ] || [];
		return byEvent[ event ];
	};

	const $ = ( target ) => {
		const el = typeof target === 'string' ? document.querySelector( target ) : target;
		const api = {
			length: el ? 1 : 0,
			on( events, fn ) {
				if ( el ) {
					events.split( ' ' ).forEach( ( event ) => list( el, event ).push( fn ) );
				}
				return api;
			},
			triggerHandler( event, args = [] ) {
				let result;
				if ( el ) {
					list( el, event ).forEach( ( fn ) => {
						result = fn( { type: event, target: el }, ...args );
					} );
				}
				return result;
			},
			trigger( event, args = [] ) {
				if ( event === 'submit' ) {
					$.submits.push( el );
				}
				api.triggerHandler( event, args );
				return api;
			},
		};
		return api;
	};
	$.submits = [];

	return $;
}
