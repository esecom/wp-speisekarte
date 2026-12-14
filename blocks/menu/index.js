/**
 * Block "Menu" – editor part without build step. The output is rendered on the server.
 */
( function ( wp ) {
	'use strict';

	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, ToggleControl, Disabled } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const { __ } = wp.i18n;

	registerBlockType( 'esecom-speisekarte/menu', {
		edit( { attributes, setAttributes } ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Display', 'esecom-speisekarte' ) },
						el( ToggleControl, {
							label: __( 'Category navigation', 'esecom-speisekarte' ),
							checked: attributes.navigation,
							onChange: ( value ) => setAttributes( { navigation: value } ),
							__nextHasNoMarginBottom: true,
						} ),
						el( ToggleControl, {
							label: __( 'Link to the PDF', 'esecom-speisekarte' ),
							checked: attributes.pdf,
							onChange: ( value ) => setAttributes( { pdf: value } ),
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				el(
					'div',
					useBlockProps(),
					el( Disabled, null, el( ServerSideRender, { block: 'esecom-speisekarte/menu', attributes } ) )
				)
			);
		},
		save: () => null,
	} );
}( window.wp ) );
