/**
 * The one wrapper around window.RoutableElements.
 */
import { mountCardFields, isCardToken } from '../../../assets/src/shared/card-fields';
import { fakeElements } from '../helpers/elements';

const PUBLIC_KEY = 'pk_test_' + 'a'.repeat( 32 );

describe( 'mountCardFields', () => {
	afterEach( () => {
		delete window.RoutableElements;
	} );

	it( 'mounts with the container, public key and appearance only', () => {
		const elements = fakeElements();
		const container = document.createElement( 'div' );
		const appearance = { theme: 'dark', variables: { colorPrimary: '#123456' } };

		mountCardFields( { container, publicKey: PUBLIC_KEY, appearance } );

		expect( elements.mount ).toHaveBeenCalledTimes( 1 );
		expect( elements.mount ).toHaveBeenCalledWith( { container, publicKey: PUBLIC_KEY, appearance } );
	} );

	it( 'leaves appearance out when there is none', () => {
		const elements = fakeElements();
		const container = document.createElement( 'div' );

		mountCardFields( { container, publicKey: PUBLIC_KEY } );

		expect( elements.mount ).toHaveBeenCalledWith( { container, publicKey: PUBLIC_KEY } );
	} );

	it( 'throws when the card fields script is not loaded', () => {
		expect( () =>
			mountCardFields( { container: document.createElement( 'div' ), publicKey: PUBLIC_KEY } )
		).toThrow();
	} );

	it( 'throws when mount throws', () => {
		const elements = fakeElements();
		elements.mount.mockImplementation( () => {
			throw new Error( 'elements: bad key' );
		} );

		expect( () => mountCardFields( { container: document.createElement( 'div' ), publicKey: 'nope' } ) ).toThrow(
			'elements: bad key'
		);
	} );

	it( 'passes ready through, and a rejected ready is not left unhandled', async () => {
		const elements = fakeElements( {
			ready: Promise.reject( new Error( 'Card payments are unavailable here.' ) ),
		} );

		const fields = mountCardFields( { container: document.createElement( 'div' ), publicKey: PUBLIC_KEY } );

		await expect( fields.ready ).rejects.toThrow( 'Card payments are unavailable here.' );
		expect( elements.card.ready ).toBe( fields.ready );
	} );

	it( 'answers a token as it came', async () => {
		const made = {
			token: 'otok_abc123',
			card: { brand: 'visa', last4: '4242', expMonth: 12, expYear: 2030 },
			expiresAt: 1800000000,
		};
		fakeElements( { createToken: () => Promise.resolve( made ) } );

		const fields = mountCardFields( { container: document.createElement( 'div' ), publicKey: PUBLIC_KEY } );

		await expect( fields.createToken() ).resolves.toEqual( made );
	} );

	it( 'answers invalid when a field is wrong', async () => {
		fakeElements( { createToken: () => Promise.resolve( { invalid: true } ) } );

		const fields = mountCardFields( { container: document.createElement( 'div' ), publicKey: PUBLIC_KEY } );

		await expect( fields.createToken() ).resolves.toEqual( { invalid: true } );
	} );

	it( 'answers the error and code the fields gave', async () => {
		fakeElements( {
			createToken: () => Promise.resolve( { error: 'Your card was refused.', code: 'card_declined' } ),
		} );

		const fields = mountCardFields( { container: document.createElement( 'div' ), publicKey: PUBLIC_KEY } );

		await expect( fields.createToken() ).resolves.toEqual( {
			error: 'Your card was refused.',
			code: 'card_declined',
		} );
	} );

	it.each( [
		[
			'a rejection',
			() => Promise.reject( new Error( 'Card payments are unavailable here.' ) ),
			'Card payments are unavailable here.',
		],
		[ 'a rejection without a message', () => Promise.reject( {} ), '' ],
		[
			'a throw',
			() => {
				throw new Error( 'boom' );
			},
			'boom',
		],
		[ 'nothing', () => Promise.resolve( undefined ), '' ],
		[ 'a token of the wrong kind', () => Promise.resolve( { token: 'tok_123' } ), '' ],
		[ 'an empty token', () => Promise.resolve( { token: '' } ), '' ],
	] )( 'turns %s into an error answer', async ( _name, createToken, message ) => {
		fakeElements( { createToken } );

		const fields = mountCardFields( { container: document.createElement( 'div' ), publicKey: PUBLIC_KEY } );
		const made = await fields.createToken();

		expect( made ).toEqual( { error: message } );
	} );

	it( 'passes appearance changes to the fields', () => {
		const elements = fakeElements();
		const fields = mountCardFields( { container: document.createElement( 'div' ), publicKey: PUBLIC_KEY } );

		fields.appearance( { theme: 'light' } );

		expect( elements.card.appearance ).toHaveBeenCalledWith( { theme: 'light' } );
	} );

	it( 'destroys once', () => {
		const elements = fakeElements();
		const fields = mountCardFields( { container: document.createElement( 'div' ), publicKey: PUBLIC_KEY } );

		fields.destroy();
		fields.destroy();

		expect( elements.card.destroy ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'answers an error after destroy without asking the fields', async () => {
		const elements = fakeElements();
		const fields = mountCardFields( { container: document.createElement( 'div' ), publicKey: PUBLIC_KEY } );

		fields.destroy();

		await expect( fields.createToken() ).resolves.toEqual( { error: '' } );
		expect( elements.card.createToken ).not.toHaveBeenCalled();
	} );
} );

describe( 'isCardToken', () => {
	it.each( [
		[ 'otok_abc123', true ],
		[ 'otok_', false ],
		[ 'tok_abc', false ],
		[ 'otok_abc def', false ],
		[ '', false ],
		[ undefined, false ],
		[ 42, false ],
	] )( '%p → %p', ( value, expected ) => {
		expect( isCardToken( value ) ).toBe( expected );
	} );
} );
