/**
 * Event delegation that survives DevDiggers framework "turbo" visits.
 *
 * Turbo swaps the dashboard without a page load, removes the listeners a view script added and runs the script
 * again. jQuery's `$( document ).on()` keeps one native listener per event type and does not add it back once it is
 * removed, so jQuery-delegated clicks die after the first visit. These native listeners are added on every run; only
 * the newest run's listeners act, so a run whose listeners were not removed never doubles an action.
 */
window.ddwcsubAdminRun = ( window.ddwcsubAdminRun || 0 ) + 1;

const run = window.ddwcsubAdminRun;

/**
 * Listen on the document for events from elements matching a selector.
 *
 * @param {string}   type     Event type(s), space separated.
 * @param {string}   selector CSS selector.
 * @param {Function} handler  Called with ( event, element ), `this` = element.
 */
export const on = ( type, selector, handler ) => {
	type.split( ' ' ).forEach( ( eventType ) => {
		document.addEventListener(
			eventType,
			( event ) => {
				if ( run !== window.ddwcsubAdminRun ) {
					return;
				}

				const element = event.target instanceof Element ? event.target.closest( selector ) : null;

				if ( element ) {
					handler.call( element, event, element );
				}
			},
			'focusin' === eventType || 'mouseover' === eventType
		);
	} );
};

/**
 * Give selects in new markup the same Select2 look as the rest of the screen (settings pages only).
 *
 * @param {Element} root New markup.
 */
export const enhance = ( root ) => {
	if ( root.closest( '.devdiggers-wrap' ) && 'function' === typeof window.ddfwInitializeSelect2 ) {
		window.ddfwInitializeSelect2( root );
	}
};

/**
 * Run once the screen is ready: now if it already is (turbo re-run), else on DOMContentLoaded.
 *
 * @param {Function} callback Callback.
 */
export const ready = ( callback ) => {
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', callback );
	} else {
		callback();
	}
};
