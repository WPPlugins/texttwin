/* TextTwin: tooltips for the chart marks. */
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
