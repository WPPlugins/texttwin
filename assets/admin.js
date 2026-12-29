/* TextTwin: tooltips for the chart marks, and the AI access check. */
( function () {
	var tip = document.querySelector( '.tt-tip' );
	if ( ! tip ) {
		return;
	}
	function place( x, y ) {
		var w = tip.offsetWidth, h = tip.offsetHeight;
		var left = Math.min( x + 14, window.innerWidth - w - 8 );
		var top = y - h - 12 < 8 ? y + 16 : y - h - 12;
		tip.style.left = Math.max( 8, left ) + 'px';
		tip.style.top = top + 'px';
	}
	function show( el, x, y ) {
		tip.textContent = el.getAttribute( 'data-tip' );
		tip.hidden = false;
		place( x, y );
	}
	function hide() {
		tip.hidden = true;
	}
	document.querySelectorAll( '[data-tip]' ).forEach( function ( el ) {
		el.addEventListener( 'mousemove', function ( e ) {
			show( el, e.clientX, e.clientY );
		} );
		el.addEventListener( 'mouseleave', hide );
		el.addEventListener( 'focus', function () {
			var r = el.getBoundingClientRect();
			show( el, r.left + r.width / 2, r.top );
		} );
		el.addEventListener( 'blur', hide );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) {
			hide();
		}
	} );
}() );

/* The access check runs one small request at a time, so a slow site never times out. */
( function () {
	var button = document.querySelector( '[data-tt-check]' );
	var info = window.texttwinCheck;
	if ( ! button || ! info ) {
		return;
	}
	var line = document.querySelector( '.tt-access-progress' );
	function fail() {
		line.textContent = info.failed;
		button.disabled = false;
	}
	function step( n ) {
		if ( n >= info.steps.length ) {
			window.location.href = info.done;
			return;
		}
		line.textContent = info.steps[ n ][ 1 ];
		var body = new FormData();
		body.append( 'action', info.action );
		body.append( 'nonce', info.nonce );
		body.append( 'step', info.steps[ n ][ 0 ] );
		fetch( info.url, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} ).then( function ( r ) {
			if ( ! r || ! r.success ) {
				fail();
				return;
			}
			step( r.data.go ? n + 1 : info.steps.length );
		} ).catch( fail );
	}
	function run() {
		button.disabled = true;
		step( 0 );
	}
	button.addEventListener( 'click', run );
	if ( button.hasAttribute( 'data-tt-run' ) ) {
		run();
	}
}() );

/* Copy buttons in the fix guides. */
( function () {
	document.querySelectorAll( '[data-tt-copy]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var text = button.closest( '.tt-copy' ).querySelector( 'pre' );
			var label = button.textContent;
			function done() {
				button.textContent = ( window.texttwinCheck && window.texttwinCheck.copied ) || label;
				setTimeout( function () {
					button.textContent = label;
				}, 1600 );
			}
			function select() {
				// Without clipboard access (sites on plain http), select the text and let the browser copy it.
				var range = document.createRange();
				range.selectNodeContents( text );
				var chosen = window.getSelection();
				chosen.removeAllRanges();
				chosen.addRange( range );
				if ( document.execCommand( 'copy' ) ) {
					done();
				}
			}
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( text.textContent ).then( done, select );
			} else {
				select();
			}
		} );
	} );
}() );
