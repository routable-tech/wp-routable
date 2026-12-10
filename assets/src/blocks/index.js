/**
 * The Checkout block's payment method (registerPaymentMethod, name "routable"), data from
 * getSetting( 'routable_data' ). Inline: mounts the card fields (../shared/card-fields.js) and answers
 * onPaymentSetup with { type: 'success', meta: { paymentMethodData: { routable_card_token } } }, a new token on
 * every attempt (a token works once). Redirect: the description only; the payment page comes after Place order.
 * Errors the server took out of the session (a card that failed 3-D Secure, say) are shown once, on load.
 */
import { registerPaymentMethod } from '@woocommerce/blocks-registry';
import { getSetting } from '@woocommerce/settings';
import { dispatch } from '@wordpress/data';
import { decodeEntities } from '@wordpress/html-entities';
import '@wordpress/notices';
import { createElement, Fragment, RawHTML, useEffect, useRef } from '@wordpress/element';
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
 * The card fields and the token at Place order.
 *
 * @param {Object} props                   Block props.
 * @param {Object} props.eventRegistration WooCommerce's checkout events.
 * @param {Object} [props.emitResponse]    WooCommerce's response helpers.
 * @return {Object} The element.
 */
function CardFields( { eventRegistration, emitResponse } ) {
	const mountPoint = useRef( null );
	const fields = useRef( null );
	const onPaymentSetup =
		eventRegistration && ( eventRegistration.onPaymentSetup || eventRegistration.onPaymentProcessing );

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
	}, [] );

	useEffect( () => {
		if ( typeof onPaymentSetup !== 'function' ) {
			return undefined;
		}
		return onPaymentSetup( async () => {
			const current = fields.current;
			if ( ! current ) {
				return failure( emitResponse, i18n.unavailable || '' );
			}
			const made = await current.createToken();
			if ( made.token ) {
				const types = ( emitResponse && emitResponse.responseTypes ) || {};
				return {
					type: types.SUCCESS || 'success',
					meta: { paymentMethodData: { [ tokenField ]: made.token } },
				};
			}
			if ( made.invalid ) {
				return failure( emitResponse, i18n.invalid || '' );
			}
			return failure( emitResponse, made.error || i18n.failed || '' );
		} );
	}, [ onPaymentSetup, emitResponse ] );

	return createElement(
		Fragment,
		null,
		createElement( Description ),
		createElement( 'div', { ref: mountPoint, className: 'routable-card-fields', 'data-routable-card-fields': '' } )
	);
}

if ( Array.isArray( data.notices ) ) {
	data.notices.forEach( ( notice ) =>
		dispatch( 'core/notices' ).createErrorNotice( decodeEntities( notice ), { context: 'wc/checkout' } )
	);
}

/**
 * The methods besides card, each its own payment method named as its gateway (`routable_{method}`), registered when the
 * server sent its data (`getSetting( 'routable_{method}_data' )`): only while the shop chooses methods and ticked it.
 * No fields: Place order goes to the payment page, which starts the method at once.
 */
const METHODS = [
	'paypal',
	'klarna',
	'afterpay',
	'affirm',
	'amazon_pay',
	'cashapp',
	'kakao_pay',
	'ideal',
	'bancontact',
	'p24',
	'trustly',
	'multibanco',
	'crypto',
];

/**
 * A method's label: its logo (decorative: the name follows), then its name.
 *
 * @param {Object} props              Block props.
 * @param {string} props.title        The name.
 * @param {string} props.logo         The logo's URL.
 * @param {Object} [props.components] WooCommerce's components.
 * @return {Object} The element.
 */
function MethodLabel( { title: name, logo, components } ) {
	const PaymentMethodLabel = components && components.PaymentMethodLabel;
	const text = PaymentMethodLabel
		? createElement( PaymentMethodLabel, { text: name } )
		: createElement( 'span', null, name );
	if ( ! logo ) {
		return text;
	}
	return createElement(
		'span',
		{ style: { ...ROW, gap: '.5em' } },
		createElement( 'img', { src: logo, alt: '', width: 38, height: 24, style: LOGO } ),
		text
	);
}

/**
 * Registers each method the server sent.
 */
function registerMethods() {
	METHODS.forEach( ( id ) => {
		const name = NAME + '_' + id;
		const method = getSetting( name + '_data', null );
		if ( ! method || typeof method !== 'object' ) {
			return;
		}
		const methodTitle = decodeEntities( method.title || '' );
		const text = createElement(
			'p',
			{ className: 'routable-description' },
			decodeEntities( method.description || '' )
		);
		registerPaymentMethod( {
			name,
			paymentMethodId: name,
			label: createElement( MethodLabel, {
				title: methodTitle,
				logo: typeof method.logo === 'string' ? method.logo : '',
			} ),
			ariaLabel: methodTitle,
			content: text,
			edit: text,
			canMakePayment: () => true,
			supports: { features: Array.isArray( method.supports ) ? method.supports : [ 'products' ] },
		} );
	} );
}

registerPaymentMethod( {
	name: NAME,
	paymentMethodId: NAME,
	label: createElement( Label ),
	ariaLabel: title,
	content: inline ? createElement( CardFields ) : createElement( Description ),
	edit: createElement( Description ),
	canMakePayment: () => ! inline || Boolean( data.publicKey ),
	supports: { features: Array.isArray( data.supports ) ? data.supports : [ 'products' ] },
} );

registerMethods();
