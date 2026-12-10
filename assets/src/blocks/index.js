/**
 * The Checkout block's payment method (registerPaymentMethod, name "routable"), data from
 * getSetting( 'routable_data' ). Inline: mounts the card fields (../shared/card-fields.js) and answers
 * onPaymentSetup with { type: 'success', meta: { paymentMethodData: { routable_card_token } } }, a new token on
 * every attempt (a token works once). Redirect: the description only; the payment page comes after Place order.
 * With methods to pick from (data.methods), a radio each, card last with the card fields under it (inline); the pick
 * goes along as { [ data.methodField ]: id }.
 * Errors the server took out of the session (a card that failed 3-D Secure, say) are shown once, on load.
 */
import { registerPaymentMethod } from '@woocommerce/blocks-registry';
import { getSetting } from '@woocommerce/settings';
import { dispatch } from '@wordpress/data';
import { decodeEntities } from '@wordpress/html-entities';
import '@wordpress/notices';
import { createElement, Fragment, RawHTML, useEffect, useRef, useState } from '@wordpress/element';
import { mountCardFields } from '../shared/card-fields';

const NAME = 'routable';

const data = getSetting( 'routable_data', {} ) || {};
const i18n = data.i18n || {};
const title = decodeEntities( data.title || '' );
const description = decodeEntities( data.description || '' );
// Sanitised on the server (wp_kses_post, wptexturize, wpautop), as the classic checkout prints it.
const descriptionHtml = typeof data.descriptionHtml === 'string' ? data.descriptionHtml : '';
const tokenField = data.tokenField || 'routable_card_token';
const inline = data.integration === 'inline';
const logos = Array.isArray( data.logos ) ? data.logos : [];
const methods = Array.isArray( data.methods ) ? data.methods : [];
const methodField = data.methodField || 'routable_method';
const CARD = 'card';
const logosFirst = data.logoPosition === 'before';

const ROW = { display: 'inline-flex', flexWrap: 'wrap', alignItems: 'center' };
const LOGO = { display: 'block', width: 38, height: 24, margin: 0 };

/**
 * The description: the shop's sanitised HTML, else the plain text.
 *
 * @return {Object|null} The element.
 */
function Description() {
	if ( descriptionHtml ) {
		return createElement(
			'div',
			{ className: 'routable-description' },
			createElement( RawHTML, null, descriptionHtml )
		);
	}
	return description ? createElement( 'p', { className: 'routable-description' }, description ) : null;
}

/**
 * The chosen payment logos.
 *
 * @return {Object} The element.
 */
function Logos() {
	return createElement(
		'span',
		{ className: 'routable-logos', style: { ...ROW, gap: 4 } },
		logos.map( ( logo ) =>
			createElement( 'img', { key: logo.id, src: logo.url, alt: logo.label, width: 38, height: 24, style: LOGO } )
		)
	);
}

/**
 * The method's label, with the logos on the side the merchant chose.
 *
 * @param {Object} props              Block props.
 * @param {Object} [props.components] WooCommerce's components.
 * @return {Object} The element.
 */
function Label( { components } ) {
	const PaymentMethodLabel = components && components.PaymentMethodLabel;
	const text = PaymentMethodLabel
		? createElement( PaymentMethodLabel, { text: title } )
		: createElement( 'span', null, title );
	if ( logos.length === 0 ) {
		return text;
	}
	const row = logosFirst ? [ createElement( Logos ), text ] : [ text, createElement( Logos ) ];
	return createElement( 'span', { style: { ...ROW, gap: '.5em' } }, ...row );
}

/**
 * An error answer for onPaymentSetup.
 *
 * @param {Object} emitResponse WooCommerce's response helpers.
 * @param {string} message      The message.
 * @return {Object} The answer.
 */
function failure( emitResponse, message ) {
	const types = ( emitResponse && emitResponse.responseTypes ) || {};
	const answer = { type: types.ERROR || 'error', message };
	const context = emitResponse && emitResponse.noticeContexts && emitResponse.noticeContexts.PAYMENTS;
	if ( context ) {
		answer.messageContext = context;
	}
	return answer;
}

/**
 * Answers Place order while it's on the page.
 *
 * @param {Object}                props                   Block props.
 * @param {Object}                props.eventRegistration WooCommerce's checkout events.
 * @param {() => Promise<Object>} answer                  Makes the answer.
 */
function usePaymentSetup( { eventRegistration }, answer ) {
	const onPaymentSetup =
		eventRegistration && ( eventRegistration.onPaymentSetup || eventRegistration.onPaymentProcessing );
	const latest = useRef( answer );
	latest.current = answer;

	useEffect( () => {
		if ( typeof onPaymentSetup !== 'function' ) {
			return undefined;
		}
		return onPaymentSetup( () => latest.current() );
	}, [ onPaymentSetup ] );
}

/**
 * A successful answer for onPaymentSetup.
 *
 * @param {Object} emitResponse      WooCommerce's response helpers.
 * @param {Object} paymentMethodData What's posted.
 * @return {Object} The answer.
 */
function success( emitResponse, paymentMethodData ) {
	const types = ( emitResponse && emitResponse.responseTypes ) || {};
	return { type: types.SUCCESS || 'success', meta: { paymentMethodData } };
}

/**
 * The card fields' place on the page.
 *
 * @param {Object} props        Props.
 * @param {Object} props.fields Holds the mounted card fields, null when they can't be.
 * @return {Object} The element.
 */
function CardFields( { fields } ) {
	const mountPoint = useRef( null );

	useEffect( () => {
		try {
			fields.current = mountCardFields( {
				container: mountPoint.current,
				publicKey: data.publicKey,
				appearance: data.appearance,
				locale: data.locale,
			} );
		} catch {
			fields.current = null;
		}
		return () => {
			if ( fields.current ) {
				fields.current.destroy();
			}
			fields.current = null;
		};
	}, [ fields ] );

	return createElement( 'div', {
		ref: mountPoint,
		className: 'routable-card-fields',
		'data-routable-card-fields': '',
	} );
}

/**
 * The card's token at Place order.
 *
 * @param {Object|null} current      The card fields.
 * @param {Object}      emitResponse WooCommerce's response helpers.
 * @param {Object}      extra        What else is posted.
 * @return {Promise<Object>} The answer.
 */
async function payByCard( current, emitResponse, extra ) {
	if ( ! current ) {
		return failure( emitResponse, i18n.unavailable || '' );
	}
	const made = await current.createToken();
	if ( made.token ) {
		return success( emitResponse, { ...extra, [ tokenField ]: made.token } );
	}
	return failure( emitResponse, made.invalid ? i18n.invalid || '' : made.error || i18n.failed || '' );
}

/**
 * The card fields alone.
 *
 * @param {Object} props Block props.
 * @return {Object} The element.
 */
function CardOnly( props ) {
	const fields = useRef( null );
	usePaymentSetup( props, () => payByCard( fields.current, props.emitResponse, {} ) );

	return createElement( Fragment, null, createElement( Description ), createElement( CardFields, { fields } ) );
}

/**
 * The methods to pick from. Card's fields, once shown, are kept when another is picked: what was typed stays.
 *
 * @param {Object} props Block props.
 * @return {Object} The element.
 */
function Methods( props ) {
	const fields = useRef( null );
	const [ picked, setPicked ] = useState( data.preselected || methods[ 0 ].id );
	const shown = useRef( false );
	const cardFields = inline && picked === CARD;
	shown.current = shown.current || cardFields;

	usePaymentSetup( props, () =>
		cardFields
			? payByCard( fields.current, props.emitResponse, { [ methodField ]: picked } )
			: Promise.resolve( success( props.emitResponse, { [ methodField ]: picked } ) )
	);

	return createElement(
		Fragment,
		null,
		createElement( Description ),
		createElement(
			'fieldset',
			{ className: 'routable-methods' },
			createElement( 'legend', { className: 'routable-methods__legend' }, i18n.howToPay || '' ),
			methods.map( ( { id, label, icon, description: next } ) => {
				const input = 'routable-method-' + id;
				return createElement(
					'div',
					{ key: id, className: 'routable-method' },
					createElement( 'input', {
						type: 'radio',
						name: methodField,
						id: input,
						value: id,
						checked: picked === id,
						onChange: () => setPicked( id ),
					} ),
					createElement(
						'label',
						{ htmlFor: input },
						createElement( 'span', null, label ),
						icon
							? createElement( 'img', {
									src: icon,
									alt: '',
									height: 24,
									className: 'routable-method__icon',
								} )
							: null
					),
					createElement(
						'div',
						{ className: 'routable-method__box' },
						inline && id === CARD
							? shown.current && createElement( CardFields, { fields } )
							: createElement( 'p', null, next )
					)
				);
			} )
		)
	);
}

/**
 * The only method: what happens next.
 *
 * @return {Object} The element.
 */
function OnlyMethod() {
	return createElement(
		Fragment,
		null,
		createElement( Description ),
		createElement( 'p', { className: 'routable-description' }, methods[ 0 ].description )
	);
}

/**
 * What the option shows.
 *
 * @return {( props: Object ) => Object} The component.
 */
function contentOf() {
	if ( methods.length > 1 ) {
		return Methods;
	}
	if ( methods.length === 1 ) {
		return OnlyMethod;
	}
	return inline ? CardOnly : Description;
}

if ( Array.isArray( data.notices ) ) {
	data.notices.forEach( ( notice ) =>
		dispatch( 'core/notices' ).createErrorNotice( decodeEntities( notice ), { context: 'wc/checkout' } )
	);
}

registerPaymentMethod( {
	name: NAME,
	paymentMethodId: NAME,
	label: createElement( Label ),
	ariaLabel: title,
	content: createElement( contentOf() ),
	edit: createElement( Description ),
	canMakePayment: () => ! inline || Boolean( data.publicKey ),
	supports: { features: Array.isArray( data.supports ) ? data.supports : [ 'products' ] },
} );
