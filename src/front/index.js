/**
 * Customer screens: plan prices follow the chosen variation.
 */
import './style.less';

const settings = window.ddwcsubFrontObj || { priceFormat: {} };

const formatPrice = ( amount ) => {
	const f = settings.priceFormat;
	const fixed = Number( amount ).toFixed( f.decimals );
	const [ whole, fraction ] = fixed.split( '.' );
	const grouped = whole.replace( /\B(?=(\d{3})+(?!\d))/g, f.thousand );
	const number = fraction ? grouped + f.decimal + fraction : grouped;

	return f.format.replace( '%1$s', f.symbol ).replace( '%2$s', number );
};

const planPrice = ( base, plan ) => {
	if ( 'fixed' === plan.discount_type ) {
		return Math.max( 0, base - plan.discount );
	}
	if ( 'price' === plan.discount_type ) {
		return plan.discount > 0 ? plan.discount : base;
	}
	return Math.max( 0, base * ( 1 - Math.min( 100, plan.discount ) / 100 ) );
};

const updatePlanPrices = ( wrapper, base ) => {
	const plan = JSON.parse( wrapper.dataset.plan || '{}' );

	wrapper.querySelectorAll( '[data-ddwcsub-price]' ).forEach( ( node ) => {
		const small = node.querySelector( 'small' );

		if ( 'base' === node.dataset.ddwcsubPrice ) {
			node.textContent = formatPrice( base );
			return;
		}

		node.textContent = formatPrice( planPrice( base, plan ) ) + ' ';

		if ( small ) {
			node.appendChild( small );
		}
	} );
};

document.addEventListener( 'DOMContentLoaded', () => {
	document.querySelectorAll( '.ddwcsub-orders-more' ).forEach( ( button ) => {
		button.hidden = false;
		button.addEventListener( 'click', () => {
			button.previousElementSibling.classList.add( 'is-all' );
			button.remove();
		} );
	} );

	const wrapper = document.querySelector( '.ddwcsub-plans' );

	if ( wrapper && window.jQuery ) {
		// Variable products: WooCommerce tells us the chosen variation's price.
		window.jQuery( '.variations_form' )
			.on( 'found_variation', ( event, variation ) => {
				if ( variation && variation.display_price !== undefined ) {
					updatePlanPrices( wrapper, parseFloat( variation.display_price ) );
				}
			} )
			.on( 'reset_data', () => updatePlanPrices( wrapper, parseFloat( wrapper.dataset.price ) ) );
	}
} );

// Cancel page: the button links to #ddwcsub-cancel-form and CSS :target opens it. Themes that smooth-scroll anchors
// with history.pushState() never set :target, so open it here too (capture phase, before the theme's handler).
document.addEventListener( 'click', ( event ) => {
	const link = event.target instanceof Element ? event.target.closest( 'a[href$="#ddwcsub-cancel-form"]' ) : null;
	const form = document.getElementById( 'ddwcsub-cancel-form' );

	if ( link && form ) {
		form.classList.add( 'is-open' );
	}
}, true );
