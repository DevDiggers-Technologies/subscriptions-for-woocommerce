/**
 * Header search for DevDiggers plugin dashboards (see includes/class-ddfw-search.php).
 *
 * Opens from the header button, Ctrl/Cmd + K or "/" when no field has focus. Screens, settings and
 * whatever the plugin indexes are matched here as you type; records come from the server.
 * Arrow keys move, Enter opens, Ctrl/Cmd + Enter opens in a new tab, Esc closes.
 *
 * @package DevDiggers\Framework
 */

const settings = window.ddfwSearch;
const i18n     = settings ? settings.i18n : {};
const MAC      = /Mac|iPhone|iPad/.test( navigator.platform || navigator.userAgent );
const RECENT   = 6;
// Word characters for matching; "&" keeps "P&L" one word.
const WORD     = /[^\p{L}\p{N}&]+/u;
const PER_GROUP = 8;

let box        = null;
let index      = null;
let indexing   = null;
let request    = 0;
let timer      = 0;
let live       = [];
let liveTerm   = '';
let busy       = false;

/**
 * Lowercase, without accents, for matching.
 *
 * @param {string} value Text.
 * @return {string} Folded text.
 */
const fold = ( value ) => String( value || '' ).normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).toLowerCase();

// WordPress 7 adds a command palette to every admin screen, also on Ctrl/Cmd + K.
const corePalette = () => !! document.getElementById( 'wp-admin-bar-command-palette' );

const recentKey = () => `ddfw-search-recent-${ settings.page }`;

const recent = () => {
	try {
		return JSON.parse( window.localStorage.getItem( recentKey() ) || '[]' ).slice( 0, RECENT );
	} catch ( e ) {
		return [];
	}
};

const remember = ( item ) => {
	try {
		const list = [ item, ...recent().filter( ( old ) => old.url !== item.url ) ].slice( 0, RECENT );

		window.localStorage.setItem( recentKey(), JSON.stringify( list ) );
	} catch ( e ) {
		// Private mode or full storage: recent items are a convenience.
	}
};

const ajax = ( params ) =>
	window
		.fetch( `${ settings.ajaxUrl }?${ new URLSearchParams( { action: 'ddfw_search', nonce: settings.nonce, page: settings.page, ...params } ) }`, { credentials: 'same-origin' } )
		.then( ( response ) => response.json() )
		.then( ( body ) => {
			if ( ! body || ! body.success ) {
				throw new Error( 'search' );
			}

			return body.data;
		} );

const prepare = ( item ) => {
	const hay = fold( [ item.title, item.meta, item.group, item.keywords ].join( ' ' ) );

	return { ...item, folded: fold( item.title ), hay, words: new Set( hay.split( WORD ) ) };
};

/**
 * Settings fields on the screen that is open, for plugins that do not index their settings.
 *
 * @return {Array} Items.
 */
const scanPage = () => {
	const here  = window.location.href.split( '#' )[ 0 ];
	const known = new Set( ( index || [] ).map( ( item ) => fold( item.title ) ) );
	const items = [];

	document.querySelectorAll( '.devdiggers-wrap .ddfw-fields-section .form-table tr' ).forEach( ( row ) => {
		const label   = row.querySelector( 'th' );
		const control = row.querySelector( 'input[id]:not([type="hidden"]), select[id], textarea[id]' );
		const title   = label ? label.textContent.replace( /\s+/g, ' ' ).trim() : '';

		if ( title && control && ! known.has( fold( title ) ) ) {
			const section = row.closest( '.ddfw-fields-section' ).querySelector( '.ddfw-fields-section-header h3' );

			known.add( fold( title ) );
			items.push(
				prepare( {
					title,
					url: `${ here }#ddfw-search=${ encodeURIComponent( control.id ) }`,
					group: i18n.onThisPage,
					meta: section ? section.textContent.replace( /\s+/g, ' ' ).trim() : '',
					keywords: ( row.querySelector( '.description' ) || {} ).textContent || '',
					kind: 'setting',
				} )
			);
		}
	} );

	return items;
};

let pageItems = [];

/**
 * The index, loaded once per page load (DDFW Turbo keeps it across in-place visits).
 *
 * @return {Promise<Array>} Items.
 */
const loadIndex = () => {
	if ( ! indexing ) {
		indexing = ajax( { mode: 'index' } )
			.then( ( items ) => {
				index = items.map( prepare );

				return index;
			} )
			.catch( () => {
				indexing = null;
				index    = null;

				return null;
			} );
	}

	return indexing;
};

/**
 * Score an item against the words typed: every word has to appear; title matches rank first.
 *
 * @param {Object}   item  Item.
 * @param {string}   term  Folded term.
 * @param {string[]} words Folded words.
 * @return {number} 0 when it does not match.
 */
const score = ( item, term, words ) => {
	if ( ! words.every( ( word ) => item.hay.includes( word ) ) ) {
		return 0;
	}

	if ( item.folded === term ) {
		return 100;
	}

	if ( item.folded.startsWith( term ) ) {
		return 90;
	}

	const titleWords = item.folded.split( WORD );

	if ( words.every( ( word ) => titleWords.some( ( titleWord ) => titleWord.startsWith( word ) ) ) ) {
		return 75;
	}

	if ( words.every( ( word ) => item.folded.includes( word ) ) ) {
		return 60;
	}

	// Every word is a whole word of its description or keywords ("gst", "grn", "p&l"): above records, which rank 50.
	if ( words.every( ( word ) => item.words.has( word ) ) ) {
		return 'setting' === item.kind ? 45 : 55;
	}

	// Part of a word in the description, the section or the group.
	return 'screen' === item.kind ? 30 : 20;
};

/**
 * Groups to show for a term: index matches and live results, best first.
 *
 * @param {string} raw What was typed.
 * @return {Array} Groups: label, items, top.
 */
const groupsFor = ( raw ) => {
	const term  = fold( raw.trim() ).replace( /\s+/g, ' ' );
	const words = term.split( ' ' ).filter( Boolean );

	if ( ! words.length ) {
		const groups = [];
		const last   = recent();

		if ( last.length ) {
			groups.push( { label: i18n.recent, items: last, recent: true } );
		}

		if ( index ) {
			groups.push( { label: i18n.goTo, items: index.filter( ( item ) => 'screen' === item.kind ).slice( 0, 12 ) } );
		}

		return groups;
	}

	const byGroup = new Map();

	[ ...( index || [] ), ...pageItems ].forEach( ( item ) => {
		const points = score( item, term, words );

		if ( points ) {
			const label = item.group || i18n.goTo;

			if ( ! byGroup.has( label ) ) {
				byGroup.set( label, [] );
			}

			byGroup.get( label ).push( { item, points } );
		}
	} );

	const groups = [ ...byGroup ].map( ( [ label, found ] ) => {
		found.sort( ( a, b ) => b.points - a.points || a.item.title.length - b.item.title.length );

		return { label, items: found.slice( 0, PER_GROUP ).map( ( entry ) => entry.item ), top: found[ 0 ].points };
	} );

	// Records the server found: below title matches, above words found only in descriptions.
	if ( liveTerm === raw.trim() ) {
		live.forEach( ( group ) => groups.push( { label: group.label, items: group.items, top: 50 } ) );
	}

	return groups.sort( ( a, b ) => b.top - a.top );
};

/**
 * Text with the typed words marked, built as nodes (no HTML from results is ever parsed).
 *
 * @param {string}   text  Text.
 * @param {string[]} words Words typed.
 * @return {DocumentFragment} Fragment.
 */
const marked = ( text, words ) => {
	const fragment = document.createDocumentFragment();
	const escaped  = words.filter( Boolean ).map( ( word ) => word.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) );

	if ( ! escaped.length ) {
		fragment.append( text );
		return fragment;
	}

	String( text )
		.split( new RegExp( `(${ escaped.join( '|' ) })`, 'gi' ) )
		.forEach( ( part, i ) => {
			if ( i % 2 ) {
				const mark = document.createElement( 'mark' );

				mark.textContent = part;
				fragment.append( mark );
			} else if ( part ) {
				fragment.append( part );
			}
		} );

	return fragment;
};

const el = ( tag, className, text ) => {
	const node = document.createElement( tag );

	if ( className ) {
		node.className = className;
	}

	if ( undefined !== text ) {
		node.textContent = text;
	}

	return node;
};

const options = () => [ ...box.querySelectorAll( '.ddfw-search-item' ) ];

const input = () => box.querySelector( '.ddfw-search-input' );

const highlight = ( position ) => {
	const list = options();

	list.forEach( ( item, i ) => item.setAttribute( 'aria-selected', i === position ? 'true' : 'false' ) );

	if ( list[ position ] ) {
		list[ position ].scrollIntoView( { block: 'nearest' } );
		input().setAttribute( 'aria-activedescendant', list[ position ].id );
	} else {
		input().removeAttribute( 'aria-activedescendant' );
	}
};

const message = ( text ) => el( 'p', 'ddfw-search-message', text );

const render = () => {
	const raw     = input().value;
	const results = box.querySelector( '.ddfw-search-results' );
	const status  = box.querySelector( '.ddfw-search-status' );
	const words   = raw.trim().split( /\s+/ ).filter( Boolean );
	const groups  = groupsFor( raw );
	let n         = 0;

	results.replaceChildren();

	if ( ! groups.length ) {
		if ( ! index && indexing ) {
			results.append( message( i18n.loading ) );
		} else if ( ! index ) {
			results.append( message( i18n.failed ) );
		} else if ( busy ) {
			results.append( message( i18n.searching ) );
		} else if ( words.length ) {
			results.append( message( i18n.none.replace( '%s', raw.trim() ) ) );
		}

		status.textContent = words.length && ! busy ? i18n.none.replace( '%s', raw.trim() ) : '';
		input().setAttribute( 'aria-expanded', 'false' );
		return;
	}

	groups.forEach( ( group ) => {
		const section = el( 'div', 'ddfw-search-group' );
		const heading = el( 'div', 'ddfw-search-group-label' );
		const id      = `ddfw-search-group-${ n }`;

		heading.id = id;
		heading.append( el( 'span', '', group.label ) );

		if ( group.recent ) {
			const clear = el( 'button', 'ddfw-search-clear', i18n.clear );

			clear.type = 'button';
			heading.append( clear );
		}

		section.setAttribute( 'role', 'group' );
		section.setAttribute( 'aria-labelledby', id );
		section.append( heading );

		group.items.forEach( ( item ) => {
			const link = el( 'a', 'ddfw-search-item' );
			const text = el( 'span', 'ddfw-search-item-title' );

			link.id   = `ddfw-search-option-${ n++ }`;
			link.href = item.url;
			link.setAttribute( 'role', 'option' );
			link.setAttribute( 'tabindex', '-1' );
			link.dataset.item = JSON.stringify( { title: item.title, url: item.url, meta: item.meta || '', group: item.group || group.label, kind: item.kind || '' } );
			text.append( marked( item.title, words ) );
			link.append( text );

			if ( item.meta ) {
				link.append( el( 'span', 'ddfw-search-item-meta', item.meta ) );
			}

			section.append( link );
		} );

		results.append( section );
	} );

	const count = options().length;

	status.textContent = words.length ? i18n.count.replace( '%d', count ) : '';
	input().setAttribute( 'aria-expanded', 'true' );
	highlight( 0 );
};

const lookUp = ( raw ) => {
	const term = raw.trim();
	const id   = ++request;

	window.clearTimeout( timer );

	if ( ! settings.live || term.length < 2 ) {
		live     = [];
		liveTerm = '';
		busy     = false;
		render();
		return;
	}

	busy = true;
	render();

	timer = window.setTimeout( () => {
		ajax( { term } )
			.then( ( groups ) => {
				if ( id === request ) {
					live     = groups;
					liveTerm = term;
				}
			} )
			.catch( () => {
				if ( id === request ) {
					live     = [];
					liveTerm = term;
				}
			} )
			.finally( () => {
				if ( id === request ) {
					busy = false;
					render();
				}
			} );
	}, 180 );
};

const build = () => {
	if ( box ) {
		return;
	}

	const form    = el( 'div', 'ddfw-search-bar' );
	const field   = el( 'input', 'ddfw-search-input' );
	const results = el( 'div', 'ddfw-search-results' );

	box = el( 'dialog', 'ddfw-search' );
	box.setAttribute( 'aria-label', settings.placeholder );

	form.setAttribute( 'role', 'search' );

	field.type         = 'search';
	field.autocomplete = 'off';
	field.spellcheck   = false;
	field.placeholder  = settings.placeholder;
	field.setAttribute( 'role', 'combobox' );
	field.setAttribute( 'aria-label', settings.placeholder );
	field.setAttribute( 'aria-autocomplete', 'list' );
	field.setAttribute( 'aria-controls', 'ddfw-search-results' );
	field.setAttribute( 'aria-expanded', 'false' );
	form.append( field );

	results.id = 'ddfw-search-results';
	results.setAttribute( 'role', 'listbox' );
	results.setAttribute( 'aria-label', settings.placeholder );

	const status = el( 'div', 'screen-reader-text ddfw-search-status' );

	status.setAttribute( 'role', 'status' );
	box.append( form, results, status );
	document.body.append( box );

	field.addEventListener( 'input', () => lookUp( field.value ) );

	box.addEventListener( 'click', ( event ) => {
		const rect = box.getBoundingClientRect();

		if ( event.target === box && ( event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom ) ) {
			box.close();
			return;
		}

		if ( event.target.closest( '.ddfw-search-clear' ) ) {
			try {
				window.localStorage.removeItem( recentKey() );
			} catch ( e ) {
				// Nothing stored.
			}

			render();
			field.focus();
			return;
		}

		const link = event.target.closest( '.ddfw-search-item' );

		if ( link ) {
			remember( JSON.parse( link.dataset.item ) );
			box.close();
		}
	} );

	box.addEventListener( 'mousemove', ( event ) => {
		const link = event.target.closest( '.ddfw-search-item' );

		if ( link && 'true' !== link.getAttribute( 'aria-selected' ) ) {
			highlight( options().indexOf( link ) );
		}
	} );

	box.addEventListener( 'keydown', ( event ) => {
		const list     = options();
		const position = list.findIndex( ( item ) => 'true' === item.getAttribute( 'aria-selected' ) );

		if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
			event.preventDefault();

			if ( list.length ) {
				highlight( ( position + ( 'ArrowDown' === event.key ? 1 : -1 ) + list.length ) % list.length );
			}
		} else if ( 'Enter' === event.key && event.target === field ) {
			event.preventDefault();

			if ( list[ position ] ) {
				if ( event.metaKey || event.ctrlKey ) {
					remember( JSON.parse( list[ position ].dataset.item ) );
					window.open( list[ position ].href, '_blank', 'noopener' );
				} else {
					// A click, so DDFW Turbo opens dashboard pages in place.
					list[ position ].click();
				}
			}
		}
	} );

	box.addEventListener( 'close', () => {
		window.clearTimeout( timer );
		request++;
		busy = false;
		document.querySelectorAll( '.ddfw-search-open' ).forEach( ( button ) => button.setAttribute( 'aria-expanded', 'false' ) );
	} );
};

/**
 * Drop the menu under the header field, its right edge on the field's, like the framework's dropdowns.
 */
const place = () => {
	const trigger = [ ...document.querySelectorAll( '.ddfw-search-open' ) ].find( ( button ) => button.offsetParent );

	if ( ! box || ! box.open || ! trigger ) {
		return;
	}

	const rect   = trigger.getBoundingClientRect();
	const width  = box.offsetWidth;
	const top    = Math.max( 8, rect.bottom + 6 );
	// The visible screen: on phones the on-screen keyboard takes the bottom of it.
	const screen = window.visualViewport ? window.visualViewport.height : window.innerHeight;

	box.style.top       = `${ Math.round( top ) }px`;
	box.style.left      = `${ Math.round( Math.max( 8, Math.min( rect.right - width, window.innerWidth - width - 8 ) ) ) }px`;
	box.style.maxHeight = `${ Math.round( Math.max( 160, Math.min( 520, screen - top - 8 ) ) ) }px`;
};

const open = () => {
	build();

	if ( box.open ) {
		input().select();
		return;
	}

	box.showModal();
	place();
	document.querySelectorAll( '.ddfw-search-open' ).forEach( ( button ) => button.setAttribute( 'aria-expanded', 'true' ) );
	input().select();

	pageItems = scanPage();

	if ( ! index ) {
		loadIndex().then( () => {
			pageItems = scanPage();

			if ( box.open ) {
				render();
			}
		} );
	}

	render();
};

/**
 * After a settings result opens its tab, point at the field.
 */
const reveal = () => {
	const match = window.location.hash.match( /^#ddfw-search=(.+)$/ );

	if ( ! match ) {
		return;
	}

	window.history.replaceState( window.history.state, '', window.location.href.split( '#' )[ 0 ] );

	const key = decodeURIComponent( match[ 1 ] );
	const id  = window.CSS && window.CSS.escape ? window.CSS.escape( key ) : key;
	// A field is found by its id; a choice field (radios, a palette) by the label of its row, whose "for" is the
	// field id or the id of its first option.
	const target = key.startsWith( 'section:' )
		? [ ...document.querySelectorAll( '.devdiggers-wrap .ddfw-fields-section-header h3' ) ].find( ( h3 ) => h3.firstChild && h3.firstChild.textContent.trim() === key.slice( 8 ) )?.closest( '.ddfw-fields-section' )
		: document.getElementById( key ) || document.querySelector( `.devdiggers-wrap label[for="${ id }"], .devdiggers-wrap label[for^="${ id }_"], .devdiggers-wrap [id^="${ id }_"]` );

	if ( ! target ) {
		return;
	}

	// A field hidden by another setting (or a Select2 original) is shown through its row or section.
	const row  = target.closest( 'tr, .ddfw-fields-section' ) || target;
	const spot = row.offsetParent ? row : target.closest( '.ddfw-fields-section' ) || row;

	spot.scrollIntoView( { block: 'center' } );
	spot.classList.remove( 'ddfw-search-found' );
	void spot.offsetWidth; // Restart the animation when the same field is found twice.
	spot.classList.add( 'ddfw-search-found' );

	const control = target.matches( 'input, select, textarea, button' ) ? target : spot.querySelector( 'input:not([type="hidden"]), select, textarea' );

	if ( control && control.offsetParent ) {
		control.focus( { preventScroll: true } );
	} else if ( control && control.nextElementSibling && control.nextElementSibling.matches( '.select2' ) ) {
		control.nextElementSibling.querySelector( '.select2-selection' )?.focus( { preventScroll: true } );
	}
};

/**
 * Keep the header on one row: when a plugin's tabs would wrap, the gaps tighten, the search box drops
 * its word and then its shortcut, Upgrade to Pro becomes "Pro", the tabs get smaller, and last the tabs move
 * into the side drawer behind the menu button, as on phones.
 */
const STAGES = [ 'ddfw-header-fit-1', 'ddfw-header-fit-2', 'ddfw-header-fit-3', 'ddfw-header-fit-4', 'ddfw-header-fit-5' ];

const fit = ( header ) => {
	const tabs = header.querySelector( '.ddfw-header-tabs' );

	header.classList.remove( ...STAGES );

	if ( ! tabs || ! tabs.offsetParent ) {
		return;
	}

	const wraps = () => {
		const items = tabs.querySelectorAll( ':scope > .ddfw-header-tab' );

		return items.length > 1 && items[ items.length - 1 ].offsetTop > items[ 0 ].offsetTop;
	};

	for ( const stage of STAGES ) {
		if ( ! wraps() ) {
			return;
		}

		header.classList.add( stage );
	}

	// The drawer took the tabs out of the row: the search field and Upgrade to Pro have their room back.
	header.classList.remove( ...STAGES.slice( 0, -1 ) );
};

const watchHeader = () => {
	const header = document.querySelector( '.ddfw-header-tab-wrapper' );

	if ( ! header || header.ddfwFit ) {
		return;
	}

	header.ddfwFit = true;
	fit( header );

	if ( window.ResizeObserver ) {
		let width = header.offsetWidth;

		new window.ResizeObserver( () => {
			// Only width matters; the fit itself changes the height.
			if ( header.offsetWidth !== width ) {
				width = header.offsetWidth;
				fit( header );
			}
		} ).observe( header );
	}
};

export const initSearch = () => {
	watchHeader();
	document.addEventListener( 'ddfw:view:load', watchHeader );

	if ( document.fonts && document.fonts.ready ) {
		document.fonts.ready.then( () => document.querySelector( '.ddfw-header-tab-wrapper' ) && fit( document.querySelector( '.ddfw-header-tab-wrapper' ) ) );
	}

	if ( ! settings ) {
		return;
	}

	// The key cap says ⌘K on a Mac; the header prints Ctrl K.
	const keyCap = () => MAC && document.querySelectorAll( '.ddfw-search-open-key' ).forEach( ( key ) => ( key.textContent = '⌘K' ) );

	keyCap();
	reveal();
	document.addEventListener( 'ddfw:view:load', () => {
		keyCap();
		reveal();
	} );
	window.addEventListener( 'hashchange', reveal );
	// Follow the header when the page scrolls, the window turns or the keyboard opens.
	window.addEventListener( 'resize', place );
	window.addEventListener( 'scroll', place, { passive: true } );

	if ( window.visualViewport ) {
		window.visualViewport.addEventListener( 'resize', place );
	}

	document.addEventListener( 'click', ( event ) => {
		if ( event.target.closest( '.ddfw-search-open' ) ) {
			event.preventDefault();
			open();
		}
	} );

	// Warm the index while the pointer is on its way to the button.
	document.addEventListener( 'pointerover', ( event ) => event.target.closest && event.target.closest( '.ddfw-search-open' ) && loadIndex() );
	document.addEventListener( 'focusin', ( event ) => event.target.closest && event.target.closest( '.ddfw-search-open' ) && loadIndex() );

	// Capture on window: on these screens Ctrl/Cmd + K opens this search before WordPress's command palette sees it.
	// Pressed again inside the search, it closes it and lets the key through to the palette.
	window.addEventListener(
		'keydown',
		( event ) => {
			const combo = ( MAC ? event.metaKey : event.ctrlKey ) && ! event.altKey && ! event.shiftKey && 'k' === String( event.key ).toLowerCase();

			if ( box && box.open ) {
				if ( combo && corePalette() ) {
					box.close();
				}

				return;
			}

			const typing = event.target.closest && event.target.closest( 'input, textarea, select, [contenteditable=""], [contenteditable="true"]' );

			if ( event.defaultPrevented || ! document.querySelector( '.ddfw-search-open' ) || document.querySelector( '.commands-command-menu' ) ) {
				return;
			}

			if ( combo || ( '/' === event.key && ! typing && ! event.metaKey && ! event.ctrlKey && ! event.altKey ) ) {
				event.preventDefault();
				event.stopImmediatePropagation();
				open();
			}
		},
		true
	);
};
