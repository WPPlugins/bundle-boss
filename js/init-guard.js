/**
 * BundleBoss init guard.
 *
 * The bundle builder is JavaScript-driven: the "Add to cart" button starts
 * disabled and is enabled by bundle.js once a build is valid. If a theme or
 * another plugin stops bundle.js from initialising, that button would sit dead
 * with no explanation and the customer could not buy.
 *
 * This tiny script is enqueued WITHOUT a dependency on bundle.js, so a failure
 * in bundle.js cannot take it down too. It watches for the "ready" flag bundle.js
 * sets on the form; if that flag never appears, it reveals a clear message
 * instead of a silently broken button. (A total halt of the page's JavaScript is
 * inherently unguardable; the <noscript> in the template covers JS being off.)
 */
( function () {
	function check() {
		var forms = document.querySelectorAll( '.bundle-boss-form' );
		for ( var i = 0; i < forms.length; i++ ) {
			if ( forms[ i ].dataset.bbReady === '1' ) {
				continue; // the builder initialised normally
			}
			var notice = forms[ i ].querySelector( '.bundle-boss-init-error' );
			if ( notice ) {
				notice.hidden = false;
				// The markup pairs [hidden] with an inline display:none so
				// site CSS can never repaint hidden controls; clear both.
				notice.style.removeProperty( 'display' );
			}
		}
	}

	// Give bundle.js (which runs on DOMContentLoaded) ample time, then check.
	if ( 'complete' === document.readyState ) {
		window.setTimeout( check, 2000 );
	} else {
		window.addEventListener( 'load', function () {
			window.setTimeout( check, 2000 );
		} );
	}
} )();
