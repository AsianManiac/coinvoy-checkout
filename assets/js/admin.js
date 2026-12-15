/**
 * Coinvoy Checkout — wp-admin: coin table, connection test, order status check.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.coinvoyAdmin || {};
	var i18n = cfg.i18n || {};

	/* ---------- Coin table ---------- */

	$( '[data-coinvoy-coins]' ).each( function () {
		var $root = $( this );
		var $rows = $root.find( 'tbody tr' );
		var $search = $root.find( '.coinvoy-coins__search' );
		var $onlyOn = $root.find( '.coinvoy-coins__only-on' );
		var $count = $root.find( '.coinvoy-coins__count' );

		function filter() {
			var term = ( $search.val() || '' ).trim().toLowerCase();
			var only = $onlyOn.is( ':checked' );
			var shown = 0;
			var on = 0;
			$rows.each( function () {
				var $row = $( this );
				var checked = $row.find( 'input[type=checkbox]' ).is( ':checked' );
				var match = ( ! term || $row.data( 'search' ).indexOf( term ) !== -1 ) && ( ! only || checked );
				$row.toggle( match );
				$row.toggleClass( 'is-on', checked );
				shown += match ? 1 : 0;
				on += checked ? 1 : 0;
			} );
			$count.text(
				( i18n.shown || '%1$d of %2$d coins shown · %3$d accepted' )
					.replace( '%1$d', shown )
					.replace( '%2$d', $rows.length )
					.replace( '%3$d', on )
			);
		}

		$search.on( 'input', filter );
		$onlyOn.on( 'change', filter );
		$rows.find( 'input[type=checkbox]' ).on( 'change', filter );

		// Typing a wallet ticks the coin.
		$rows.find( '.coinvoy-col-wallet input' ).on( 'input', function () {
			var $row = $( this ).closest( 'tr' );
			if ( this.value.trim() !== '' ) {
				$row.find( 'input[type=checkbox]' ).prop( 'checked', true );
			}
			filter();
		} );


		filter();
	} );

	/* ---------- API connection test ---------- */

	$( document ).on( 'click', '[data-coinvoy-test-connection]', function () {
		var $btn = $( this );
		var $out = $( '[data-coinvoy-conn-result]' );
		var $dot = $( '[data-coinvoy-conn-dot]' );
		$btn.prop( 'disabled', true );
		$out.text( i18n.testing || 'Testing…' );
		$.post( cfg.ajax, { action: 'coinvoy_test_connection', _ajax_nonce: cfg.nonce } )
			.done( function ( res ) {
				var ok = res && res.success;
				$out.text( res && res.data ? res.data.message : '' );
				$dot.attr( 'class', 'coinvoy-dot coinvoy-dot--' + ( ok ? 'ok' : 'bad' ) );
			} )
			.fail( function () {
				$out.text( 'Request failed.' );
				$dot.attr( 'class', 'coinvoy-dot coinvoy-dot--bad' );
			} )
			.always( function () {
				$btn.prop( 'disabled', false );
			} );
	} );

	/* ---------- Order screen: check status now ---------- */

	$( document ).on( 'click', '[data-coinvoy-check-order]', function () {
		var $btn = $( this );
		var $out = $btn.siblings( '[data-coinvoy-check-result]' );
		var orderId = $btn.closest( '[data-order-id]' ).data( 'order-id' );
		$btn.prop( 'disabled', true );
		$out.text( i18n.checking || 'Checking…' );
		$.post( cfg.ajax, { action: 'coinvoy_check_order', order_id: orderId, _ajax_nonce: $btn.data( 'nonce' ) } )
			.done( function ( res ) {
				$out.text( res && res.data ? res.data.message : 'Error' );
				if ( res && res.success && res.data.reload ) {
					setTimeout( function () {
						window.location.reload();
					}, 1200 );
				}
			} )
			.fail( function () {
				$out.text( 'Request failed.' );
			} )
			.always( function () {
				$btn.prop( 'disabled', false );
			} );
	} );
} )( jQuery );
