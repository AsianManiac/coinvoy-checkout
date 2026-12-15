/**
 * Coinvoy Checkout — live payment box: copy buttons, countdown and status polling.
 */
( function () {
	'use strict';

	var config = window.coinvoyPayment || {};
	var i18n = config.i18n || {};
	var box = document.querySelector( '[data-coinvoy-pay]' );

	if ( ! box ) {
		return;
	}

	/* ---------- QR: with amount / address only ---------- */

	box.addEventListener( 'click', function ( event ) {
		var tab = event.target.closest( '[data-coinvoy-qr-tab]' );
		var img = box.querySelector( '[data-coinvoy-qr]' );
		if ( ! tab || ! img ) {
			return;
		}
		img.src = tab.getAttribute( 'data-coinvoy-qr-tab' );
		box.querySelectorAll( '[data-coinvoy-qr-tab]' ).forEach( function ( t ) {
			t.setAttribute( 'aria-selected', t === tab ? 'true' : 'false' );
		} );
	} );

	/* ---------- Copy buttons ---------- */

	function copyText( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text );
		}
		return new Promise( function ( resolve, reject ) {
			var area = document.createElement( 'textarea' );
			area.value = text;
			area.setAttribute( 'readonly', '' );
			area.style.position = 'fixed';
			area.style.opacity = '0';
			document.body.appendChild( area );
			area.select();
			try {
				document.execCommand( 'copy' ) ? resolve() : reject();
			} catch ( e ) {
				reject( e );
			}
			document.body.removeChild( area );
		} );
	}

	box.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-coinvoy-copy]' );
		if ( ! button ) {
			return;
		}
		var value = button.parentNode.querySelector( '[data-coinvoy-copy-value]' );
		if ( ! value ) {
			return;
		}
		var label = button.textContent;
		copyText( value.textContent.trim() ).then( function () {
			button.textContent = i18n.copied || 'Copied';
			button.classList.add( 'is-copied' );
			setTimeout( function () {
				button.textContent = label;
				button.classList.remove( 'is-copied' );
			}, 1800 );
		} ).catch( function () {
			// Fall back to selecting the text so the customer can copy by hand.
			var range = document.createRange();
			range.selectNodeContents( value );
			var selection = window.getSelection();
			selection.removeAllRanges();
			selection.addRange( range );
		} );
	} );

	/* ---------- Countdown ---------- */

	var countdown = box.querySelector( '[data-coinvoy-countdown]' );
	var deadline = parseInt( box.getAttribute( 'data-deadline' ), 10 ) || 0;
	var countdownTimer = null;

	function pad( n ) {
		return n < 10 ? '0' + n : String( n );
	}

	function tick() {
		var left = Math.max( 0, deadline - Math.floor( Date.now() / 1000 ) );
		if ( left <= 0 ) {
			countdown.textContent = i18n.expired || 'The payment window has ended.';
			clearInterval( countdownTimer );
			return;
		}
		var h = Math.floor( left / 3600 );
		var m = Math.floor( ( left % 3600 ) / 60 );
		var s = left % 60;
		var text = ( h > 0 ? h + ':' : '' ) + pad( m ) + ':' + pad( s );
		countdown.textContent = ( i18n.timeLeft || 'Time left: %s' ).replace( '%s', text );
	}

	if ( countdown && deadline > 0 ) {
		countdown.hidden = false;
		tick();
		countdownTimer = setInterval( tick, 1000 );
	}

	/* ---------- Status polling ---------- */

	var state = box.getAttribute( 'data-state' );
	var finished = [ 'paid', 'closed', 'expired' ];
	if ( ! config.endpoint || finished.indexOf( state ) !== -1 ) {
		return;
	}

	var message = box.querySelector( '[data-coinvoy-message]' );
	var pillText = box.querySelector( '[data-coinvoy-pill-text]' );
	var checkButton = box.querySelector( '[data-coinvoy-check]' );
	var delay = 8000;
	var timer = null;
	var busy = false;
	var stopped = false;

	function url( check ) {
		var u = config.endpoint + ( config.endpoint.indexOf( '?' ) === -1 ? '?' : '&' );
		u += 'order_id=' + encodeURIComponent( config.orderId ) + '&key=' + encodeURIComponent( config.key );
		if ( check ) {
			u += '&check=1';
		}
		return u + '&_=' + Date.now();
	}

	function apply( data ) {
		if ( data.message && message ) {
			message.textContent = data.message;
		}
		if ( data.label && pillText ) {
			pillText.textContent = data.label;
		}
		var next = data.paid ? 'paid' : data.state;
		var print = box.getAttribute( 'data-fingerprint' );
		if ( ( next && next !== state ) || ( data.fingerprint && print && data.fingerprint !== print ) ) {
			state = next;
			box.setAttribute( 'data-state', next );
			// Payment landed or moved to a new stage: reload to show the final page.
			stopped = true;
			setTimeout( function () {
				window.location.reload();
			}, data.paid ? 1800 : 600 );
		}
	}

	function poll( check ) {
		if ( busy || stopped || document.hidden && ! check ) {
			schedule();
			return;
		}
		busy = true;
		fetch( url( check ), { credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( 'HTTP ' + r.status );
				}
				return r.json();
			} )
			.then( function ( data ) {
				delay = Math.min( delay + 2000, 30000 );
				apply( data );
			} )
			.catch( function () {
				delay = Math.min( delay * 2, 60000 );
				if ( message && check ) {
					message.textContent = i18n.offline || 'Could not check the payment status. Retrying…';
				}
			} )
			.then( function () {
				busy = false;
				if ( checkButton ) {
					checkButton.disabled = false;
					checkButton.textContent = i18n.checkNow || 'I have paid — check now';
				}
				schedule();
			} );
	}

	function schedule() {
		clearTimeout( timer );
		if ( ! stopped ) {
			timer = setTimeout( function () {
				poll( false );
			}, delay );
		}
	}

	if ( checkButton ) {
		checkButton.addEventListener( 'click', function () {
			checkButton.disabled = true;
			checkButton.textContent = i18n.checking || 'Checking…';
			delay = 8000;
			poll( true );
		} );
	}

	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden && ! stopped ) {
			delay = 8000;
			poll( false );
		}
	} );

	schedule();
} )();
