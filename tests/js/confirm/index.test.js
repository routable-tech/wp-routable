/**
 * The "Confirming your order" page.
 */
import { startConfirm } from '../../../assets/src/confirm';

const DATA = {
	statusUrl: 'https://shop.example/wp-json/routable/v1/orders/12/status?key=wc_order_abc',
	interval: 5000,
	timeout: 120000,
	orderUrl: 'https://shop.example/my-account/view-order/12/',
	i18n: {
		confirming: 'This takes a few seconds. Please keep this page open.',
		stillConfirming: 'Still confirming your payment. We will email you when it is done.',
		viewOrder: 'View your order',
		error: 'Could not check your payment. Trying again…',
	},
};

/**
 * The page as templates/confirm.php renders it.
 *
 * @return {HTMLElement} The root.
 */
function page() {
	document.body.innerHTML = `
		<div class="routable-confirm" data-routable-confirm>
			<h1 class="routable-confirm__heading">Confirming your order</h1>
			<span class="routable-confirm__spinner" aria-hidden="true"></span>
			<p class="routable-confirm__message" role="status" aria-live="polite" data-routable-confirm-message>This takes a few seconds. Please keep this page open.</p>
			<p class="routable-confirm__link" data-routable-confirm-link hidden><a href="${ DATA.orderUrl }">View your order</a></p>
		</div>`;
	return document.querySelector( '[data-routable-confirm]' );
}

/**
 * A fetch answer.
 *
 * @param {Object}  body JSON body.
 * @param {boolean} ok   2xx.
 * @return {Promise<Object>} The response.
 */
const answer = ( body, ok = true ) =>
	Promise.resolve( { ok, status: ok ? 200 : 404, json: () => Promise.resolve( body ) } );

const message = () => document.querySelector( '[data-routable-confirm-message]' ).textContent;
const link = () => document.querySelector( '[data-routable-confirm-link]' );

describe( 'confirming page', () => {
	beforeEach( () => {
		jest.useFakeTimers();
	} );

	/**
	 * Starts the page with a queue of answers (the last one repeats).
	 *
	 * @param {Array<() => Promise<Object>>} answers Each makes one fetch's result.
	 * @param {Object}                       [data]  Page data.
	 * @return {{ fetch: jest.Mock, navigate: jest.Mock, stop: () => void }} The fakes and the page's stop.
	 */
	function start( answers, data = DATA ) {
		const root = page();
		let i = 0;
		const fetch = jest.fn( () => answers[ Math.min( i++, answers.length - 1 ) ]() );
		const navigate = jest.fn();
		const stop = startConfirm( { data, root, fetch, navigate } );
		return { fetch, navigate, stop };
	}

	it( 'checks at once, with the cookies and no cache', async () => {
		const { fetch } = start( [ () => answer( { status: 'pending' } ) ] );
		await jest.advanceTimersByTimeAsync( 0 );

		expect( fetch ).toHaveBeenCalledTimes( 1 );
		expect( fetch ).toHaveBeenCalledWith( DATA.statusUrl, {
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { Accept: 'application/json' },
		} );
	} );

	it( 'checks again every interval while pending', async () => {
		const { fetch } = start( [ () => answer( { status: 'pending' } ) ] );
		await jest.advanceTimersByTimeAsync( 0 );

		await jest.advanceTimersByTimeAsync( 4999 );
		expect( fetch ).toHaveBeenCalledTimes( 1 );
		await jest.advanceTimersByTimeAsync( 1 );
		expect( fetch ).toHaveBeenCalledTimes( 2 );
		await jest.advanceTimersByTimeAsync( 5000 );
		expect( fetch ).toHaveBeenCalledTimes( 3 );
	} );

	it( 'never has two checks in flight', async () => {
		let resolve;
		const { fetch } = start( [ () => new Promise( ( r ) => ( resolve = r ) ) ] );
		await jest.advanceTimersByTimeAsync( 30000 );

		expect( fetch ).toHaveBeenCalledTimes( 1 );
		resolve( { ok: true, json: () => Promise.resolve( { status: 'pending' } ) } );
	} );

	it.each( [
		[
			'approved',
			{ status: 'approved', redirect: 'https://shop.example/checkout/order-received/12/?key=wc_order_abc' },
		],
		[
			'failed',
			{
				status: 'failed',
				redirect: 'https://shop.example/?routable-return=12&key=wc_order_abc',
				message: 'Declined.',
			},
		],
		[ 'action', { status: 'action', redirect: 'https://pay.example.com/3ds/abc' } ],
	] )( 'follows the redirect when %s and stops', async ( _name, body ) => {
		const { fetch, navigate } = start( [ () => answer( body ) ] );
		await jest.advanceTimersByTimeAsync( 0 );

		expect( navigate ).toHaveBeenCalledWith( body.redirect );
		await jest.advanceTimersByTimeAsync( 20000 );
		expect( fetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'follows a redirect that comes after a few checks', async () => {
		const { navigate } = start( [
			() => answer( { status: 'pending' } ),
			() => answer( { status: 'pending' } ),
			() => answer( { status: 'approved', redirect: 'https://shop.example/thanks' } ),
		] );

		await jest.advanceTimersByTimeAsync( 10000 );

		expect( navigate ).toHaveBeenCalledWith( 'https://shop.example/thanks' );
	} );

	it.each( [ [ 'javascript:alert(1)' ], [ 'data:text/html,hi' ], [ '' ], [ 42 ], [ '//evil.example' ] ] )(
		'never follows %p',
		async ( redirect ) => {
			const { fetch, navigate } = start( [ () => answer( { status: 'approved', redirect } ) ] );
			await jest.advanceTimersByTimeAsync( 5000 );

			expect( navigate ).not.toHaveBeenCalled();
			expect( fetch ).toHaveBeenCalledTimes( 2 );
		}
	);

	it.each( [
		[ 'a network error', () => Promise.reject( new Error( 'offline' ) ) ],
		[ 'a 404', () => answer( {}, false ) ],
		[ 'bad JSON', () => Promise.resolve( { ok: true, json: () => Promise.reject( new SyntaxError( 'bad' ) ) } ) ],
	] )( 'keeps checking after %s and says so', async ( _name, failure ) => {
		const { fetch } = start( [ failure, () => answer( { status: 'pending' } ) ] );
		await jest.advanceTimersByTimeAsync( 0 );

		expect( message() ).toBe( DATA.i18n.error );
		await jest.advanceTimersByTimeAsync( 5000 );
		expect( fetch ).toHaveBeenCalledTimes( 2 );
		expect( message() ).toBe( DATA.i18n.confirming );
	} );

	it( 'after the timeout says it is still confirming, shows the order link and stops', async () => {
		const { fetch } = start( [ () => answer( { status: 'pending' } ) ] );
		await jest.advanceTimersByTimeAsync( 119999 );
		expect( link().hidden ).toBe( true );
		const calls = fetch.mock.calls.length;

		await jest.advanceTimersByTimeAsync( 1 );

		expect( message() ).toBe( DATA.i18n.stillConfirming );
		expect( link().hidden ).toBe( false );
		expect( document.querySelector( '[data-routable-confirm]' ).classList.contains( 'is-waiting' ) ).toBe( true );
		await jest.advanceTimersByTimeAsync( 60000 );
		expect( fetch.mock.calls.length ).toBeLessThanOrEqual( calls + 1 );
	} );

	it( 'stop() ends the checks', async () => {
		const { fetch, stop } = start( [ () => answer( { status: 'pending' } ) ] );
		await jest.advanceTimersByTimeAsync( 0 );

		stop();
		await jest.advanceTimersByTimeAsync( 30000 );

		expect( fetch ).toHaveBeenCalledTimes( 1 );
	} );

	it.each( [
		[ 'no data', null ],
		[ 'no status URL', { ...DATA, statusUrl: '' } ],
	] )( 'does nothing with %s', async ( _name, data ) => {
		const { fetch } = start( [ () => answer( { status: 'pending' } ) ], data );
		await jest.advanceTimersByTimeAsync( 10000 );

		expect( fetch ).not.toHaveBeenCalled();
	} );

	it( 'does nothing without the page', async () => {
		const fetch = jest.fn();

		startConfirm( { data: DATA, root: null, fetch, navigate: jest.fn() } );
		await jest.advanceTimersByTimeAsync( 10000 );

		expect( fetch ).not.toHaveBeenCalled();
	} );

	it( 'falls back to the default timings when they are missing', async () => {
		const { fetch } = start( [ () => answer( { status: 'pending' } ) ], {
			...DATA,
			interval: undefined,
			timeout: undefined,
		} );
		await jest.advanceTimersByTimeAsync( 5000 );

		expect( fetch ).toHaveBeenCalledTimes( 2 );
		await jest.advanceTimersByTimeAsync( 115000 );
		expect( link().hidden ).toBe( false );
	} );
} );
