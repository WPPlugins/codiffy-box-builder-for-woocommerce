/**
 * Codiffy Box Builder - storefront box builder.
 * +/- controls, live "x of y chosen" counter and total, the Add to cart button state, and "Load more".
 * The server re-checks everything when the box is added to the cart; this script only helps the customer.
 */
( function () {
	'use strict';

	var settings = window.codiffyBoxBuilder || { currency: {}, i18n: {} };
	var i18n = settings.i18n;

	function format( text, values ) {
		var i = 0;
		return String( text ).replace( /%(\d+\$)?[sd]/g, function ( match, position ) {
			var value = position ? values[ parseInt( position, 10 ) - 1 ] : values[ i++ ];
			return undefined === value ? match : value;
		} );
	}

	function money( amount ) {
		var c = settings.currency;
		var decimals = parseInt( c.decimals, 10 ) || 0;
		var parts = Math.abs( amount ).toFixed( decimals ).split( '.' );
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, c.thousand || '' );
		var number = parts.join( c.decimal || '.' );
		return ( amount < 0 ? '-' : '' ) + format( c.format || '%1$s%2$s', [ c.symbol || '', number ] );
	}

	function init( form ) {
		var config = JSON.parse( form.getAttribute( 'data-codiffy-box' ) || '{}' );
		var grid = form.querySelector( '.codiffy-box-grid' );
		var count = form.querySelector( '.codiffy-box-count' );
		var total = form.querySelector( '.codiffy-box-total' );
		var hint = form.querySelector( '.codiffy-box-hint' );
		var submit = form.querySelector( '.single_add_to_cart_button' );
		var more = form.querySelector( '.codiffy-box-more' );
		if ( ! grid ) {
			return;
		}

		function value( input ) {
			var n = parseInt( input.value, 10 );
			return isNaN( n ) || n < 0 ? 0 : n;
		}

		function update() {
			var inputs = grid.querySelectorAll( 'input[type="number"]' );
			var chosen = 0;
			var sum = 0;
			inputs.forEach( function ( input ) {
				var max = parseInt( input.getAttribute( 'max' ), 10 ) || 0;
				var n = Math.min( value( input ), max );
				if ( String( n ) !== input.value && ( '' !== input.value || document.activeElement !== input ) ) {
					input.value = n;
				}
				chosen += n;
				sum += n * ( parseFloat( input.closest( '.codiffy-box-item' ).getAttribute( 'data-price' ) ) || 0 );
			} );
			inputs.forEach( function ( input ) {
				var item = input.closest( '.codiffy-box-item' );
				var n = value( input );
				var max = parseInt( input.getAttribute( 'max' ), 10 ) || 0;
				item.querySelector( '.codiffy-box-minus' ).disabled = input.disabled || n < 1;
				item.querySelector( '.codiffy-box-plus' ).disabled = input.disabled || n >= max || chosen >= config.max;
				item.classList.toggle( 'is-chosen', n > 0 );
			} );

			var price = 'fixed' === config.pricing ? config.base : sum + ( 'sum_fee' === config.pricing ? config.base : 0 );
			count.textContent = format( i18n.count, [ chosen, config.max ] );
			total.textContent = format( i18n.total, [ money( price ) ] );
			if ( chosen < config.min ) {
				hint.textContent = format( i18n.more, [ config.min - chosen ] );
			} else if ( chosen > config.max ) {
				hint.textContent = format( i18n.over, [ chosen - config.max ] );
			} else {
				hint.textContent = chosen === config.max ? i18n.full : i18n.ready;
			}
			var ok = chosen >= config.min && chosen <= config.max;
			submit.disabled = ! ok;
			submit.setAttribute( 'aria-disabled', ok ? 'false' : 'true' );
		}

		form.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '.codiffy-box-plus, .codiffy-box-minus' );
			if ( ! button || button.disabled ) {
				return;
			}
			var input = button.parentNode.querySelector( 'input' );
			var n = value( input ) + ( button.classList.contains( 'codiffy-box-plus' ) ? 1 : -1 );
			input.value = Math.max( 0, n );
			update();
			// Keep keyboard focus on a usable control when the pressed one becomes disabled.
			if ( button.disabled ) {
				input.focus();
			}
		} );
		form.addEventListener( 'input', update );
		form.addEventListener( 'change', update );

		if ( more ) {
			more.addEventListener( 'click', function () {
				var page = parseInt( more.getAttribute( 'data-page' ), 10 ) || 2;
				var label = more.textContent;
				var separator = config.rest.indexOf( '?' ) === -1 ? '?' : '&';
				more.disabled = true;
				more.textContent = i18n.loading;
				window
					.fetch( config.rest + separator + 'page=' + page, { credentials: 'same-origin' } )
					.then( function ( response ) {
						if ( ! response.ok ) {
							throw new Error( response.status );
						}
						return response.json();
					} )
					.then( function ( data ) {
						var first = grid.children.length;
						grid.insertAdjacentHTML( 'beforeend', data.html || '' );
						var added = grid.children[ first ];
						more.textContent = label;
						more.disabled = false;
						more.setAttribute( 'data-page', page + 1 );
						if ( ! data.has_more ) {
							more.parentNode.removeChild( more );
						}
						update();
						if ( added ) {
							var control = added.querySelector( 'input:not([disabled])' ) || added.querySelector( 'input' );
							if ( control ) {
								control.focus();
							}
						}
					} )
					.catch( function () {
						more.textContent = label;
						more.disabled = false;
						hint.textContent = i18n.error;
					} );
			} );
		}

		update();
	}

	document.querySelectorAll( 'form.codiffy-box' ).forEach( init );
} )();
