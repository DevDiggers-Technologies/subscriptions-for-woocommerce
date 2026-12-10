/**
 * Admin screens: repeaters (reasons), email switches, confirmations. Product fields have their own module. Native delegation (./delegate) so every control keeps working after framework turbo visits.
 */
import './style.less';
import './woo-screens.less';
import { on, enhance } from './delegate';
import './product';

const $ = window.jQuery;
const settings = window.ddwcsubAdminObj || { i18n: {} };

// Confirm before charging, canceling, refunding or deleting.
on( 'submit', 'form[data-ddwcsub-confirm]', ( event, form ) => {
	const message = settings.i18n[ form.dataset.ddwcsubConfirm ];

	if ( message && ! window.confirm( message ) ) {
		event.preventDefault();
	}
} );

on( 'click', '.ddwcsub-delete-link', ( event ) => {
	if ( ! window.confirm( settings.i18n.confirmDelete ) ) {
		event.preventDefault();
	}
} );

// Reasons repeater: add, remove, drag (six-dot grip) and arrow keys.
on( 'click', '.ddwcsub-repeater-add', ( event, button ) => {
	event.preventDefault();

	const wrapper = button.closest( '.ddwcsub-repeater' );
	const holder = document.createElement( 'tbody' );

	holder.innerHTML = wrapper.querySelector( '.ddwcsub-repeater-template' ).innerHTML.replace( /__i__/g, String( Date.now() ) ).trim();

	const row = holder.firstElementChild;

	wrapper.querySelector( 'tbody' ).appendChild( row );
	enhance( row );

	const first = row.querySelector( 'input[type="text"]' );

	if ( first ) {
		first.focus();
	}
} );

on( 'click', '.ddwcsub-repeater-remove', ( event, button ) => {
	event.preventDefault();
	button.closest( 'tr' ).remove();
} );

on( 'mouseover focusin', '.ddwcsub-repeater .ddwcsub-drag-handle', ( event, handle ) => {
	const body = handle.closest( 'tbody' );

	if ( ! $ || ! body || $( body ).data( 'ui-sortable' ) || ! $.fn.sortable ) {
		return;
	}

	$( body ).sortable( {
		axis: 'y',
		handle: '.ddwcsub-drag-handle',
		placeholder: 'ddwcsub-sortable-placeholder',
		helper( e, tr ) {
			const cells = tr.children();
			const helper = tr.clone();

			helper.children().each( function ( index ) {
				$( this ).width( cells.eq( index ).width() );
			} );

			return helper;
		},
		start( e, ui ) {
			ui.placeholder.height( ui.item.height() ).html( '<td colspan="' + ui.item.children().length + '"></td>' );
		},
	} );
} );

on( 'keydown', '.ddwcsub-repeater .ddwcsub-drag-handle', ( event, handle ) => {
	const row = handle.closest( 'tr' );

	if ( 'ArrowUp' === event.key && row.previousElementSibling ) {
		row.parentNode.insertBefore( row, row.previousElementSibling );
	} else if ( 'ArrowDown' === event.key && row.nextElementSibling ) {
		row.parentNode.insertBefore( row.nextElementSibling, row );
	} else {
		return;
	}

	event.preventDefault();
	handle.focus();
} );

// Emails tab: on/off switches save at once.
on( 'change', '.ddwcsub-email-toggle', ( event, input ) => {
	if ( ! $ ) {
		return;
	}

	input.disabled = true;

	$.post( settings.ajaxUrl, {
		action: 'ddwcsub_toggle_email',
		nonce: settings.emailNonce,
		email: input.dataset.email,
		enabled: input.checked ? 1 : 0,
	} )
		.fail( () => {
			input.checked = ! input.checked;
		} )
		.always( () => {
			input.disabled = false;
		} );
} );

// Copy buttons (shortcodes, email placeholders): a check / green state for a moment, announced to screen readers.
// Synchronous copy inside the click first (as WordPress' own "Copy URL" does): the async Clipboard API can wait on a
// permission prompt and leave the click with no feedback.
const copyText = ( text ) => {
	const field = document.createElement( 'textarea' );
	let copied = false;

	field.value = text;
	field.setAttribute( 'readonly', '' );
	field.style.position = 'fixed';
	field.style.opacity = '0';
	document.body.appendChild( field );
	field.select();

	try {
		copied = document.execCommand( 'copy' );
	} catch ( error ) {
		copied = false;
	}

	field.remove();

	return copied || ! navigator.clipboard ? Promise.resolve() : navigator.clipboard.writeText( text );
};

on( 'click', '[data-ddwcsub-copy]', ( event, button ) => {
	event.preventDefault();

	copyText( button.dataset.ddwcsubCopy ).then( () => {
		let live = document.getElementById( 'ddwcsub-copy-live' );

		if ( ! live ) {
			live = document.createElement( 'span' );
			live.id = 'ddwcsub-copy-live';
			live.className = 'screen-reader-text';
			live.setAttribute( 'aria-live', 'polite' );
			document.body.appendChild( live );
		}

		live.textContent = '';
		live.textContent = button.dataset.copied;
		button.classList.add( 'is-copied' );
		clearTimeout( button.ddwcsubTimer );
		button.ddwcsubTimer = setTimeout( () => button.classList.remove( 'is-copied' ), 1500 );
	} );
} );
