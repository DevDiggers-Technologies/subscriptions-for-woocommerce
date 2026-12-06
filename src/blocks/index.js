/**
 * Block cart and checkout: recurring totals and the consent checkbox in the order summary.
 * Data comes from the Store API extension `ddwcsub`; the consent flag goes back as checkout extension data and the
 * server refuses the order without it.
 */
import { __ } from '@wordpress/i18n';

const wp = window.wp;
const wc = window.wc;

if ( wp && wp.plugins && wc && wc.blocksCheckout ) {
	const el = wp.element.createElement;
	const { useState, useEffect } = wp.element;
	const { ExperimentalOrderMeta } = wc.blocksCheckout;

	const setConsent = ( value ) => {
		const store = wp.data.dispatch( 'wc/store/checkout' );

		if ( store && typeof store.setExtensionData === 'function' ) {
			store.setExtensionData( 'ddwcsub', { consent: value } );
		} else if ( store && typeof store.__internalSetExtensionData === 'function' ) {
			store.__internalSetExtensionData( 'ddwcsub', { consent: value } );
		}
	};

	const CONSENT_ERROR = 'ddwcsub-consent';

	// Registered with the checkout's validation store, so Place Order stops in the browser and the message shows
	// under the checkbox (the checkout scrolls to `.has-error`) instead of only as a notice at the top.
	const Consent = ( { text } ) => {
		const [ checked, setChecked ] = useState( false );
		const validation              = wp.data.dispatch( 'wc/store/validation' );
		const error                   = wp.data.useSelect( ( select ) => {
			const store = select( 'wc/store/validation' );

			return store ? store.getValidationError( CONSENT_ERROR ) : null;
		}, [] );

		useEffect( () => {
			setConsent( checked );

			if ( ! validation ) {
				return;
			}

			if ( checked ) {
				validation.clearValidationError( CONSENT_ERROR );
			} else {
				validation.setValidationErrors( {
					[ CONSENT_ERROR ]: { message: __( 'Please agree to the automatic renewal terms to subscribe.', 'devdiggers-subscriptions-for-woocommerce' ), hidden: true },
				} );
			}
		}, [ checked ] );

		useEffect( () => () => validation && validation.clearValidationError( CONSENT_ERROR ), [] );

		const shown = error && ! error.hidden;

		return el(
			'div',
			{ className: 'ddwcsub-block-consent-wrap' + ( shown ? ' has-error' : '' ) },
			el(
				'label',
				{ className: 'ddwcsub-block-consent' },
				el( 'input', {
					type: 'checkbox',
					checked,
					required: true,
					'aria-invalid': shown ? 'true' : 'false',
					'aria-describedby': shown ? CONSENT_ERROR : undefined,
					onChange: ( event ) => setChecked( event.target.checked ),
				} ),
				el( 'span', null, text )
			),
			shown ? el( 'p', { id: CONSENT_ERROR, className: 'ddwcsub-block-consent-error', role: 'alert' }, error.message ) : null
		);
	};

	const RecurringTotals = ( { extensions, context } ) => {
		const data = extensions && extensions.ddwcsub;

		if ( ! data || ! data.recurring || ! data.recurring.length ) {
			return null;
		}

		// WooCommerce's own totals-row markup, so the rows line up with Subtotal and Total in any theme.
		return el(
			'div',
			{ className: 'ddwcsub-ui ddwcsub-block-recurring' },
			el(
				'div',
				{ className: 'wc-block-components-totals-item ddwcsub-block-recurring-head' },
				el( 'span', { className: 'wc-block-components-totals-item__label' }, __( 'Recurring totals', 'devdiggers-subscriptions-for-woocommerce' ) )
			),
			data.recurring.map( ( row, index ) => {
				const when = row.trial
					? /* translators: %s: date the trial ends and the first charge is taken */ __( 'First payment %s', 'devdiggers-subscriptions-for-woocommerce' ).replace( '%s', row.first_renewal )
					: /* translators: %s: date */ __( 'First renewal %s', 'devdiggers-subscriptions-for-woocommerce' ).replace( '%s', row.first_renewal );

				return el(
					'div',
					{ className: 'wc-block-components-totals-item ddwcsub-block-recurring-row', key: index },
					el( 'span', { className: 'wc-block-components-totals-item__label' }, row.period ),
					el(
						'span',
						{ className: 'wc-block-components-totals-item__value' },
						row.amount,
						row.plus_tax ? el( 'small', null, ' ' + __( '+ tax', 'devdiggers-subscriptions-for-woocommerce' ) ) : null
					),
					el( 'div', { className: 'wc-block-components-totals-item__description' }, row.coupon_note ? when + ' · ' + row.coupon_note : when )
				);
			} ),
			'woocommerce/checkout' === context && data.consent_required ? el( Consent, { text: data.consent_text } ) : null
		);
	};

	wp.plugins.registerPlugin( 'ddwcsub-order-meta', {
		render: () => el( ExperimentalOrderMeta, null, el( RecurringTotals ) ),
		scope: 'woocommerce-checkout',
	} );
}
