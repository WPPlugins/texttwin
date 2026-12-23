/**
 * TextTwin review popup. The native dialog keeps the focus inside and closes on Esc;
 * every way of closing it is an answer.
 */
( function () {
	'use strict';

	var cfg = window.texttwinPromo;
	var ask = document.querySelector( '.texttwin-ask' );
	if ( ! cfg || ! ask || ! ask.showModal ) {
		return;
	}
	var answered = false;

	function answer( a ) {
		if ( answered ) {
			return;
		}
		answered = true;
		var body = new FormData();
		body.append( 'action', 'texttwin_review' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'answer', a );
		window.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).catch( function () {} );
	}

	ask.querySelector( '.texttwin-ask__yes' ).addEventListener( 'click', function () {
		answer( 'done' );
		// Closed a moment later so the review link still opens.
		setTimeout( function () {
			ask.close();
		}, 0 );
	} );
	ask.addEventListener( 'close', function () {
		answer( 'later' );
	} );
	Array.prototype.forEach.call( ask.querySelectorAll( '.texttwin-ask__later, .texttwin-ask__close' ), function ( b ) {
		b.addEventListener( 'click', function () {
			ask.close();
		} );
	} );
	ask.addEventListener( 'click', function ( e ) {
		if ( e.target === ask ) {
			ask.close();
		}
	} );
	setTimeout( function () {
		ask.showModal();
	}, 1200 );
}() );
