/**
 * Settings page: choose the logo for the cover from the media library.
 */
( function () {
	'use strict';

	const pick = document.querySelector( '.esk-logo-pick' );
	if ( ! pick || ! window.wp || ! window.wp.media ) {
		return;
	}

	const input = document.getElementById( 'esk_logo_id' );
	const img = document.querySelector( '.esk-logo-preview' );
	const remove = document.querySelector( '.esk-logo-remove' );
	let frame;

	pick.addEventListener( 'click', () => {
		frame = frame || window.wp.media( { title: pick.textContent, library: { type: 'image' }, multiple: false } );
		frame.off( 'select' ).on( 'select', () => {
			const a = frame.state().get( 'selection' ).first().toJSON();
			input.value = a.id;
			img.src = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
			img.style.display = '';
			remove.style.display = '';
		} );
		frame.open();
	} );

	remove.addEventListener( 'click', () => {
		input.value = '';
		img.style.display = 'none';
		remove.style.display = 'none';
	} );
}() );
