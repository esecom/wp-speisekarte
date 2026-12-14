/**
 * [ESeCom] Speisekarte – category navigation on the website.
 *
 * Some themes (e.g. Kadence, Astra) catch every click on "#" links and scroll with their own offset,
 * ignoring the CSS scroll-margin of the categories. The navigation handles its own clicks first
 * (capture phase on window, before any theme listener) and scrolls natively, so the heading lands below the sticky navigation.
 */
( function () {
	'use strict';

	window.addEventListener(
		'click',
		( ev ) => {
			const link = ev.target.closest && ev.target.closest( '.esk-nav a[href^="#"]' );
			if ( ! link || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey ) {
				return;
			}

			const target = document.getElementById( decodeURIComponent( link.hash.slice( 1 ) ) );
			if ( ! target ) {
				return;
			}

			ev.preventDefault();
			ev.stopImmediatePropagation();

			const reduce = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
			target.scrollIntoView( { behavior: reduce ? 'auto' : 'smooth', block: 'start' } );

			if ( window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', link.hash );
			}
		},
		true
	);
}() );
