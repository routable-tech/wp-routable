/**
 * The payment methods picker (templates/admin/methods-row.php): a searchable list with logos, and a row per method
 * picked, dragged or moved into order, with its label and icon. Card's row stays last.
 */

/**
 * A method in the list, with its logo.
 *
 * @param {Document} doc  The document.
 * @param {Object}   item SelectWoo's item.
 * @return {HTMLElement|string} What to show.
 */
function withLogo( doc, item ) {
	const logo = item.element && item.element.getAttribute( 'data-icon' );
	if ( ! logo ) {
		return item.text;
	}
	const row = doc.createElement( 'span' );
	row.className = 'routable-method-choice';
	const img = doc.createElement( 'img' );
	img.src = logo;
	img.alt = '';
	const name = doc.createElement( 'span' );
	name.textContent = item.text;
	row.append( img, name );
	return row;
}

/**
 * Wires one picker up.
 *
 * @param {Document}                      doc    The document.
 * @param {HTMLElement}                   picker The picker.
 * @param {Object}                        data   window.routableAdmin.
 * @param {( target: unknown ) => Object} $      jQuery, when the page has it.
 */
function wirePicker( doc, picker, data, $ ) {
	const select = picker.querySelector( '[data-routable-methods-select]' );
	const list = picker.querySelector( '[data-routable-methods-list]' );
	const jq = typeof $ === 'function' && $.fn ? $ : null;
	const rowOf = ( el ) => el.closest( '[data-routable-row]' );
	// WooCommerce warns about leaving unsaved changes when a field changes.
	const changed = () => select.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );

	const show = ( id, on ) => {
		const row = [ ...list.children ].find( ( el ) => el.getAttribute( 'data-routable-row' ) === id );
		if ( ! row || row.hidden === ! on ) {
			return;
		}
		row.hidden = ! on;
		if ( on && ! row.classList.contains( 'is-last' ) ) {
			// Newly picked: after the others, before card.
			list.insertBefore( row, list.querySelector( '.is-last' ) );
		}
	};
	const refresh = () => [ ...select.options ].forEach( ( option ) => show( option.value, option.selected ) );

	if ( jq && typeof jq.fn.selectWoo === 'function' ) {
		const choice = ( item ) => withLogo( doc, item );
		jq( select )
			.selectWoo( {
				width: '100%',
				placeholder: select.getAttribute( 'data-placeholder' ),
				templateResult: choice,
				templateSelection: choice,
				closeOnSelect: false,
			} )
			.on( 'change', refresh );
	} else {
		select.addEventListener( 'change', refresh );
	}
	if ( jq && typeof jq.fn.sortable === 'function' ) {
		jq( list ).sortable( {
			items: '> :not(.is-last):not([hidden])',
			handle: '.routable-methods-picker__handle',
			axis: 'y',
			update: changed,
		} );
	}

	const setIcon = ( row, id, url ) => {
		const image = row.querySelector( '[data-routable-icon-image]' );
		row.querySelector( '[data-routable-icon]' ).value = id;
		image.src = url || image.getAttribute( 'data-default' );
		row.querySelector( '[data-routable-icon-reset]' ).hidden = id === '';
		changed();
	};

	const chooseIcon = ( row ) => {
		const media = window.wp && window.wp.media;
		if ( typeof media !== 'function' ) {
			return;
		}
		const i18n = data.i18n || {};
		const frame = media( {
			title: i18n.chooseIcon || '',
			button: { text: i18n.useIcon || '' },
			library: { type: 'image' },
			multiple: false,
		} );
		frame.on( 'select', () => {
			const image = frame.state().get( 'selection' ).first().toJSON();
			const sizes = image.sizes || {};
			setIcon( row, String( image.id ), ( sizes.medium || sizes.full || image ).url );
		} );
		frame.open();
	};

	const move = ( button ) => {
		const row = rowOf( button );
		const up = button.getAttribute( 'data-routable-move' ) === 'up';
		const others = [ ...list.children ].filter( ( el ) => ! el.hidden && ! el.classList.contains( 'is-last' ) );
		const to = others[ others.indexOf( row ) + ( up ? -1 : 1 ) ];
		if ( to ) {
			list.insertBefore( row, up ? to : to.nextSibling );
			button.focus();
			changed();
		}
	};

	const remove = ( row ) => {
		const id = row.getAttribute( 'data-routable-row' );
		[ ...select.options ]
			.filter( ( option ) => option.value === id )
			.forEach( ( option ) => {
				option.selected = false;
			} );
		if ( jq ) {
			jq( select ).trigger( 'change' );
		}
		refresh();
		const search = picker.querySelector( '.select2-search__field' );
		( search || select ).focus();
	};

	list.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( 'button' );
		if ( ! button ) {
			return;
		}
		if ( button.hasAttribute( 'data-routable-move' ) ) {
			move( button );
		} else if ( button.hasAttribute( 'data-routable-remove' ) ) {
			remove( rowOf( button ) );
		} else if ( button.hasAttribute( 'data-routable-icon-change' ) ) {
			chooseIcon( rowOf( button ) );
		} else if ( button.hasAttribute( 'data-routable-icon-reset' ) ) {
			setIcon( rowOf( button ), '', '' );
		}
	} );
}

/**
 * Wires the picker up, and shows it only while methods show at checkout.
 *
 * @param {Document}                      doc  The document.
 * @param {Object}                        data window.routableAdmin.
 * @param {( target: unknown ) => Object} $    jQuery, when the page has it.
 */
export function wireMethods( doc, data, $ ) {
	doc.querySelectorAll( '[data-routable-methods]' ).forEach( ( picker ) => wirePicker( doc, picker, data, $ ) );

	const mode = doc.getElementById( data.methodsField );
	const row = doc.querySelector( '[data-routable-methods-row]' );
	if ( mode && row ) {
		const toggle = () => {
			row.hidden = mode.value !== 'choose';
		};
		mode.addEventListener( 'change', toggle );
		toggle();
	}
}
