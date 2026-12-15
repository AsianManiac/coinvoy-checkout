/**
 * Coinvoy Checkout — classic checkout coin picker: search and selected state.
 * The checkout form is re-rendered by WooCommerce, so listeners are delegated.
 */
( function () {
	'use strict';

	function mark( picker ) {
		picker.querySelectorAll( '.coinvoy-coin' ).forEach( function ( label ) {
			var input = label.querySelector( 'input' );
			label.classList.toggle( 'is-checked', !! ( input && input.checked ) );
		} );
	}

	document.addEventListener( 'change', function ( event ) {
		if ( event.target && event.target.name === 'coinvoy_coin' ) {
			var picker = event.target.closest( '[data-coinvoy-coin-picker]' );
			if ( picker ) {
				mark( picker );
			}
		}
	} );

	document.addEventListener( 'input', function ( event ) {
		if ( ! event.target || ! event.target.matches( '[data-coinvoy-coin-search]' ) ) {
			return;
		}
		var term = event.target.value.trim().toLowerCase();
		var picker = event.target.closest( '[data-coinvoy-coin-picker]' );
		picker.querySelectorAll( '.coinvoy-coin' ).forEach( function ( label ) {
			label.hidden = term !== '' && label.getAttribute( 'data-search' ).indexOf( term ) === -1;
		} );
	} );

	// Initial state, and again whenever WooCommerce refreshes the payment section.
	function refresh() {
		document.querySelectorAll( '[data-coinvoy-coin-picker]' ).forEach( mark );
	}
	document.addEventListener( 'DOMContentLoaded', refresh );
	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'updated_checkout payment_method_selected', refresh );
	}
} )();
