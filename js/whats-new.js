/**
 * The "What's new" card's × (and a notice card's "Not now"): the card goes at
 * once and the close is saved in the background. Without this script the link
 * reloads the page without it. "Try it" lands on its setting, which flashes
 * once and takes the keyboard.
 */
( function () {
	function flash() {
		if ( ! window.location.hash || '#bb-after-add' !== window.location.hash ) {
			return;
		}
		var row = document.getElementById( 'bb-after-add' );
		if ( ! row ) {
			return;
		}
		var picked = row.querySelector( 'input:checked' ) || row;
		picked.focus( { preventScroll: true } );
		row.classList.remove( 'is-flash' );
		void row.offsetWidth; // restart the flash on a second press
		row.classList.add( 'is-flash' );
		window.setTimeout( function () {
			row.classList.remove( 'is-flash' );
		}, 2200 );
	}
	window.addEventListener( 'hashchange', flash );
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', flash );
	} else {
		flash();
	}
}() );

( function () {
	document.addEventListener( 'click', function ( e ) {
		var x = e.target.closest ? e.target.closest( '.bb-wn-x, .bb-wn-close' ) : null;
		if ( ! x ) {
			return;
		}
		e.preventDefault();
		var card  = x.closest( '[data-bb-wn]' );
		var later = x.getAttribute( 'data-bb-later' );
		if ( card ) {
			if ( later ) {
				// "Not now" leaves one line in the card's place, this once:
				// where the choice can be made later.
				var line = document.createElement( 'p' );
				line.className = 'bb-wn-later';
				line.setAttribute( 'role', 'status' );
				line.textContent = later;
				card.parentNode.replaceChild( line, card );
			} else {
				card.parentNode.removeChild( card );
			}
		}
		// Keyboard focus lands on the current tab, not the top of the page.
		var tab = document.querySelector( '.bb-pagetab.is-current' );
		if ( tab ) {
			tab.focus();
		}
		if ( window.fetch ) {
			window.fetch( x.href + '&bb_js=1', { credentials: 'same-origin' } );
		}
	} );
}() );
