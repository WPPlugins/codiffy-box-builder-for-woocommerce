/**
 * Codiffy Box Builder - product editor.
 * Shows WooCommerce's price, tax and inventory fields for the "Box (build your own)" type,
 * and shows the box fee only for the "items + box fee" pricing mode.
 */
( function () {
	'use strict';

	// Runs before WooCommerce's own ready handler, which shows and hides fields by these classes.
	document
		.querySelectorAll(
			'#general_product_data .show_if_simple, #inventory_product_data .show_if_simple, .product_data_tabs .inventory_options'
		)
		.forEach( function ( el ) {
			el.classList.add( 'show_if_codiffy_box' );
		} );

	var pricing = document.getElementById( 'codiffy_box_pricing' );
	var fee = document.querySelector( '.codiffy-box-fee-field' );
	var price = document.querySelector( '#general_product_data .options_group.pricing' );

	function sync() {
		if ( fee ) {
			fee.style.display = 'sum_fee' === pricing.value ? '' : 'none';
		}
		// The General tab price only matters for a fixed-price box.
		if ( price ) {
			price.classList.toggle( 'show_if_codiffy_box', 'fixed' === pricing.value );
			var type = document.getElementById( 'product-type' );
			if ( type && 'codiffy_box' === type.value ) {
				price.style.display = 'fixed' === pricing.value ? 'block' : 'none';
				// WooCommerce hides the General tab when it was empty on load; bring it back for the price.
				var tab = document.querySelector( '.product_data_tabs .general_options' );
				if ( tab && 'fixed' === pricing.value ) {
					tab.style.display = '';
				}
			}
		}
	}

	if ( pricing ) {
		pricing.addEventListener( 'change', sync );
		sync();
	}
} )();
