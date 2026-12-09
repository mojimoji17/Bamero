/* global wc, wp */
( function () {
	'use strict';

	const name = 'bamero_zibal';
	const settings = typeof wc.wcSettings.getPaymentMethodData === 'function'
		? wc.wcSettings.getPaymentMethodData( name, null )
		: wc.wcSettings.getSetting( name + '_data', null );

	if ( ! settings ) {
		return;
	}

	const description = wp.element.createElement( 'span', null, settings.description );
	wc.wcBlocksRegistry.registerPaymentMethod( {
		name,
		label: settings.title,
		ariaLabel: settings.title,
		content: description,
		edit: description,
		canMakePayment: () => true,
		supports: { features: settings.supports },
	} );
} )();
