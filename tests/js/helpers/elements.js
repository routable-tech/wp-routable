/**
 * A fake window.RoutableElements: mount() answers a card whose methods are jest mocks.
 *
 * @param {Object}                [opts]             What the card does.
 * @param {Promise}               [opts.ready]       The card's ready promise (resolved by default).
 * @param {() => Promise<Object>} [opts.createToken] The card's createToken (an otok_ token by default).
 * @return {{ mount: jest.Mock, card: Object, cards: Object[] }} The fake; `card` is the last one mounted.
 */
export function fakeElements( opts = {} ) {
	const fake = { cards: [], card: null };
	fake.mount = jest.fn( ( options ) => {
		const card = {
			options,
			ready: opts.ready || Promise.resolve(),
			createToken: jest.fn(
				opts.createToken ||
					( () =>
						Promise.resolve( {
							token: 'otok_test1',
							card: { brand: 'visa', last4: '4242' },
							expiresAt: 1,
						} ) )
			),
			appearance: jest.fn(),
			destroy: jest.fn(),
		};
		if ( card.ready && typeof card.ready.catch === 'function' ) {
			card.ready.catch( () => {} );
		}
		fake.cards.push( card );
		fake.card = card;
		return card;
	} );
	window.RoutableElements = { mount: fake.mount };
	return fake;
}

/**
 * Waits for queued promise callbacks.
 */
export async function flush() {
	for ( let i = 0; i < 5; i++ ) {
		await Promise.resolve();
	}
}
