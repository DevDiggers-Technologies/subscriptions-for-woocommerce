/**
 * Plan fields (Subscription tab, variations) and the product / coupon fields.
 * Clicks use native delegation (./delegate) so they keep working after framework turbo visits and after
 * WooCommerce loads variations by AJAX.
 */
import { on, enhance, ready } from './delegate';

const $ = window.jQuery;

// One line under "Trial, fee and more" that says what is set, updated as the fields change.
const summarize = ( row ) => {
	const value = ( selector ) => {
		const field = row.querySelector( selector );
		return field ? parseFloat( field.value ) || 0 : 0;
	};
	const unitLabel = () => {
		const select = row.querySelector( 'select[name$="[trial_period]"]' );
		return select ? select.options[ select.selectedIndex ].text.toLowerCase() : '';
	};
	const i18n = ( window.ddwcsubAdminObj && window.ddwcsubAdminObj.i18n ) || {};
	const parts = [];
	const trial = value( 'input[name$="[trial_length]"]' );
	const fee = value( 'input[name$="[signup_fee]"]' );
	const length = value( 'input[name$="[length]"]' );
	const min = value( 'input[name$="[min_qty]"]' );
	const freeShip = row.querySelector( 'input[name$="[free_shipping]"]' );

	if ( trial ) {
		parts.push( ( i18n.planTrial || '%1$s-%2$s free trial' ).replace( '%1$s', trial ).replace( '%2$s', unitLabel() ) );
	}
	if ( fee ) {
		const affix = row.querySelector( 'input[name$="[signup_fee]"]' ).closest( '.ddwcsub-plan-affix' );
		const symbol = affix && affix.firstElementChild ? affix.firstElementChild.textContent.trim() : '';

		parts.push( ( i18n.planFee || '%s sign-up fee' ).replace( '%s', symbol + fee ) );
	}
	if ( length ) {
		parts.push( ( i18n.planLength || 'ends after %s payments' ).replace( '%s', length + 1 ) );
	}
	if ( freeShip && freeShip.checked ) {
		parts.push( i18n.planFreeShip || 'free shipping' );
	}
	if ( min > 1 ) {
		parts.push( ( i18n.planMin || 'min. %s items' ).replace( '%s', min ) );
	}

	const text = row.querySelector( '.ddwcsub-plan-summary-text' );

	if ( text ) {
		text.textContent = parts.length ? parts.join( ' · ' ) : i18n.planNone || 'No trial, fee or limits';
	}
};

on( 'click', '.ddwcsub-plan-toggle', ( event, button ) => {
	event.preventDefault();

	const extras = button.closest( '.ddwcsub-plan-row' ).querySelector( '.ddwcsub-plan-extras' );
	const open = 'true' !== button.getAttribute( 'aria-expanded' );

	button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
	extras.hidden = ! open;

	if ( open ) {
		enhance( extras );
		bindSelects( extras );
	}
} );

// "% off" shows %, the amount types show the currency; the summary follows trial, fee and length.
const planFieldChanged = ( field ) => {
	const row = field.closest( '.ddwcsub-plan-row' );

	if ( ! row ) {
		return;
	}

	if ( field.classList.contains( 'ddwcsub-plan-discount-type' ) ) {
		const unit = row.querySelector( '.ddwcsub-plan-affix .ddwcsub-plan-unit[data-percent]' );

		if ( unit ) {
			unit.textContent = 'percent' === field.value ? unit.dataset.percent : unit.dataset.money;
		}
	}

	summarize( row );
};

on( 'input change', '.ddwcsub-plan-row input, .ddwcsub-plan-row select', ( event, field ) => planFieldChanged( field ) );

// Select2 reports changes as jQuery events on the select only: listen there (element listeners survive turbo).
const bindSelects = ( root ) => {
	if ( $ ) {
		$( root ).find( '.ddwcsub-plan-row select' ).off( 'change.ddwcsub' ).on( 'change.ddwcsub', function () {
			planFieldChanged( this );
		} );
	}
};

// Product and coupon screens: show the fields that apply.
const sync = () => {
	const enabled = document.getElementById( 'ddwcsub_enabled' );
	const toggle = ( selector, show ) => document.querySelectorAll( selector ).forEach( ( el ) => {
		el.style.display = show ? '' : 'none';
	} );

	if ( enabled ) {
		toggle( '.ddwcsub-product-panel .ddwcsub-show-if-enabled', enabled.checked );
	}

	document.querySelectorAll( '.ddwcsub-variation-override' ).forEach( ( input ) => {
		const plans = input.closest( '.woocommerce_variation' ).querySelector( '.ddwcsub-variation-plans' );

		if ( plans ) {
			plans.style.display = input.checked ? '' : 'none';
		}
	} );
};

ready( () => {
	sync();
	bindSelects( document.body );
} );

on( 'change', '#ddwcsub_enabled, .ddwcsub-variation-override', sync );

// WooCommerce loads variations by AJAX and announces it with jQuery events.
if ( $ ) {
	$( document ).on( 'woocommerce_variations_loaded woocommerce_variations_added', () => {
		sync();
		bindSelects( document.body );
	} );
}
