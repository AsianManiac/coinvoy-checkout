/**
 * Coinvoy Checkout — email settings: merge-tag buttons, reset, and live-preview sync.
 *
 * WooCommerce's email preview listens for "change" on the field's <textarea>.
 * The visual editor (TinyMCE) does not touch the textarea until the form is
 * saved, so edits are copied back and a change event is fired (debounced).
 */
( function ( $ ) {
	'use strict';

	var cfg = window.coinvoyEmails || {};

	function editorFor( id ) {
		return window.tinymce ? window.tinymce.get( id ) : null;
	}

	function isVisual( id ) {
		var ed = editorFor( id );
		return !! ( ed && ! ed.isHidden() );
	}

	function syncToTextarea( id ) {
		var ed = editorFor( id );
		if ( ed && ! ed.isHidden() ) {
			ed.save();
		}
		$( '#' + id ).trigger( 'change' );
	}

	var timers = {};
	function syncSoon( id ) {
		clearTimeout( timers[ id ] );
		timers[ id ] = setTimeout( function () {
			syncToTextarea( id );
		}, 500 );
	}

	// Hook every Coinvoy body editor as TinyMCE creates it.
	$( document ).on( 'tinymce-editor-init', function ( event, editor ) {
		if ( ! /^woocommerce_coinvoy_[a-z_]+_body$/.test( editor.id ) ) {
			return;
		}
		editor.on( 'change keyup input undo redo SetContent', function () {
			syncSoon( editor.id );
		} );
	} );

	// Text (HTML) tab edits.
	$( document ).on( 'input', 'textarea[id^="woocommerce_coinvoy_"][id$="_body"]', function () {
		var id = this.id;
		clearTimeout( timers[ id ] );
		timers[ id ] = setTimeout( function () {
			$( '#' + id ).trigger( 'change' );
		}, 500 );
	} );

	// Insert a merge tag at the cursor.
	$( document ).on( 'click', '[data-coinvoy-tag]', function ( event ) {
		event.preventDefault();
		var tag = $( this ).data( 'coinvoy-tag' );
		var id = $( this ).closest( '[data-coinvoy-editor]' ).data( 'coinvoy-editor' );

		if ( isVisual( id ) ) {
			var ed = editorFor( id );
			ed.focus();
			ed.execCommand( 'mceInsertContent', false, tag );
		} else {
			var area = document.getElementById( id );
			var start = area.selectionStart || 0;
			var end = area.selectionEnd || 0;
			area.value = area.value.slice( 0, start ) + tag + area.value.slice( end );
			area.focus();
			area.selectionStart = area.selectionEnd = start + tag.length;
		}
		syncSoon( id );
	} );

	// Back to the default text.
	$( document ).on( 'click', '[data-coinvoy-reset]', function ( event ) {
		event.preventDefault();
		if ( ! window.confirm( cfg.resetConfirm || 'Replace the email body with the default text?' ) ) {
			return;
		}
		var id = $( this ).data( 'coinvoy-reset' );
		var html = $( this ).attr( 'data-default' ) || '';
		var ed = editorFor( id );
		if ( ed ) {
			ed.setContent( html );
		}
		$( '#' + id ).val( html );
		syncToTextarea( id );
	} );

	// Make sure the latest visual edits are in the textarea when saving.
	$( document ).on( 'submit', '#mainform', function () {
		$( 'textarea[id^="woocommerce_coinvoy_"][id$="_body"]' ).each( function () {
			var ed = editorFor( this.id );
			if ( ed && ! ed.isHidden() ) {
				ed.save();
			}
		} );
	} );
} )( jQuery );
