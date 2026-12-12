/**
 * TST MCP — top-nav overflow ("More") menu.
 *
 * A small, self-contained enhancement for the Midnight top-nav layout. It
 * flattens the server-rendered nav groups into one horizontal strip and moves
 * any items that do not fit into a "More" dropdown, recomputing on resize.
 *
 * It only moves existing <li> nodes and reads layout; it never changes a link's
 * href, class or data-attributes, so navigation and the React screens are
 * untouched. Every link still works if this script is removed or fails (the
 * strip simply wraps, as the CSS already allows). All work is wrapped in
 * try/catch so a failure can never break the admin page.
 *
 * @package EMCP_Tools
 */
( function () {
	'use strict';

	var OPEN = 'is-open';
	var busy = false;

	/** Build (once) the "More" list item with its button and dropdown panel. */
	function moreItem( nav ) {
		var existing = nav.querySelector( '.eui-frame-more' );
		if ( existing ) {
			return existing;
		}
		var li = document.createElement( 'li' );
		li.className = 'eui-frame-more';

		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'eui-frame-nav__item eui-frame-more__btn';
		btn.setAttribute( 'aria-haspopup', 'true' );
		btn.setAttribute( 'aria-expanded', 'false' );
		btn.innerHTML = '<span class="eui-frame-nav__label">More</span><span class="eui-frame-more__caret" aria-hidden="true"></span>';

		var panel = document.createElement( 'div' );
		panel.className = 'eui-frame-more__panel';
		var ul = document.createElement( 'ul' );
		ul.className = 'eui-frame-more__list';
		panel.appendChild( ul );

		li.appendChild( btn );
		li.appendChild( panel );

		btn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			e.stopPropagation();
			var open = li.classList.toggle( OPEN );
			btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! li.contains( e.target ) ) {
				li.classList.remove( OPEN );
				btn.setAttribute( 'aria-expanded', 'false' );
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				li.classList.remove( OPEN );
				btn.setAttribute( 'aria-expanded', 'false' );
			}
		} );
		return li;
	}

	/** Compute overflow and distribute items between the strip and the panel. */
	function layout() {
		if ( busy ) {
			return;
		}
		busy = true;
		try {
			var sidebar = document.getElementById( 'emcp-frame-sidebar' );
			if ( ! sidebar ) {
				return;
			}
			var nav = sidebar.querySelector( '.eui-frame-nav' );
			if ( ! nav ) {
				return;
			}

			// One-time: move every group's <li> into one flat strip, leaving the
			// now-empty <ul> group lists in place (harmless, hidden).
			var flat = nav.querySelector( '.eui-frame-nav__flat' );
			if ( ! flat ) {
				flat = document.createElement( 'ul' );
				flat.className = 'eui-frame-nav__list eui-frame-nav__flat';
				var lists = nav.querySelectorAll( '.eui-frame-nav__list' );
				Array.prototype.forEach.call( lists, function ( ul ) {
					while ( ul.firstElementChild ) {
						flat.appendChild( ul.firstElementChild );
					}
					// Drop the now-empty group list so it can't intercept clicks.
					if ( ul.parentNode ) {
						ul.parentNode.removeChild( ul );
					}
				} );
				nav.appendChild( flat );
			}

			var more = moreItem( nav );
			flat.appendChild( more );
			var panelList = more.querySelector( '.eui-frame-more__list' );

			// Reset: pull everything back into the strip before re-measuring.
			while ( panelList.firstChild ) {
				flat.insertBefore( panelList.firstChild, more );
			}

			var realItems = function () {
				return Array.prototype.filter.call( flat.children, function ( c ) {
					return c !== more;
				} );
			};

			// If it all fits, hide "More" and stop.
			flat.classList.add( 'is-ready' );
			more.style.display = 'none';
			if ( flat.scrollWidth <= flat.clientWidth + 1 ) {
				return;
			}
			more.style.display = '';

			// Move trailing items into the panel until the strip fits.
			var guard = 0;
			while ( flat.scrollWidth > flat.clientWidth + 1 && guard < 100 ) {
				var items = realItems();
				if ( items.length <= 1 ) {
					break;
				}
				panelList.insertBefore( items[ items.length - 1 ], panelList.firstChild );
				guard++;
			}

			// Keep the active item on the bar: if it was pushed into the panel,
			// swap it back for the last still-visible item.
			var active = panelList.querySelector( '.eui-frame-nav__item.is-active' );
			if ( active ) {
				var activeLi = active.parentNode;
				var visible = realItems();
				if ( visible.length ) {
					panelList.insertBefore( visible[ visible.length - 1 ], panelList.firstChild );
					flat.insertBefore( activeLi, more );
				}
			}
		} catch ( e ) {
			/* Never break the page. */
		} finally {
			busy = false;
		}
	}

	function boot() {
		layout();
		var sidebar = document.getElementById( 'emcp-frame-sidebar' );
		if ( sidebar && 'ResizeObserver' in window ) {
			var ro = new ResizeObserver( function () {
				window.requestAnimationFrame( layout );
			} );
			ro.observe( sidebar );
		} else {
			window.addEventListener( 'resize', layout );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
