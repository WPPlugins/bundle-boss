/**
 * The offer box's "where you stand" line ("2 in your cart. Add 1 more, it's
 * free", "Offer earned"), kept in step with the basket when it changes without
 * a new page: an add from a theme's own button, Back to a page the browser
 * kept, or a page a cache plugin kept for every visitor. The page draws the
 * line itself; this only asks again (includes/offers-front.php).
 *
 * A page names the offer an empty basket is given, at the prices no code
 * beats, so a page cache keeps one page for everyone. Where a visitor's
 * basket names another offer, or holds a code that beats this one (Pro), the
 * answer brings their own box, put in place of the page's; the cards a basket
 * can change (data-bb-offer) are asked for too.
 */
( function () {
	var cfg = window.bundleBossOfferNow || {};
	if ( ! cfg.ajax ) {
		return;
	}
	var timer = null;

	// Put the answer's markup in place of el (nothing: el goes).
	function swap( el, html ) {
		if ( ! el.parentNode ) {
			return;
		}
		var t = document.createElement( 'template' );
		t.innerHTML = html;
		var next = t.content.firstElementChild;
		if ( next ) {
			el.parentNode.replaceChild( next, el );
		} else {
			el.parentNode.removeChild( el );
		}
	}

	function askBoxes() {
		document.querySelectorAll( '.bb-obox[data-offer]' ).forEach( function ( box ) {
			var now = box.querySelector( '.bb-obox-now' );
			if ( ! now ) {
				return;
			}
			var url = cfg.ajax + ( cfg.ajax.indexOf( '?' ) < 0 ? '?' : '&' ) + 'action=bundle_boss_offer_now&offer=' + encodeURIComponent( box.getAttribute( 'data-offer' ) ) + '&product=' + encodeURIComponent( box.getAttribute( 'data-product' ) )
				+ ( box.hasAttribute( 'data-bb-cur' ) ? '&cur=' + encodeURIComponent( box.getAttribute( 'data-bb-cur' ) ) : '' );
			fetch( url, { credentials: 'same-origin' } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( j ) {
					if ( ! j || ! j.success ) {
						return;
					}
					// This visitor's basket names another offer, or beats this one: their own box.
					if ( j.data && j.data.box ) {
						swap( box, j.data.box );
						return;
					}
					var html = j.data && j.data.html ? j.data.html : '';
					now.innerHTML = html;
					now.hidden = ! html;
					// The set's price ("Add 3: ...") gives way while the basket has the offer started.
					var sub = box.querySelector( '.bb-obox-sub' );
					if ( sub ) {
						sub.hidden = !! html;
					}
				} )
				.catch( function () {} );
		} );
	}

	function hasBasket() {
		return /(?:^|;\s*)woocommerce_items_in_cart=/.test( document.cookie );
	}

	// The cards a basket can change, in one request. An empty basket is the
	// one they were drawn for, unless they were drawn again for one since;
	// a card that says the money it was drawn in (a currency plugin) is asked
	// for whatever the basket holds.
	var badgesRedrawn = false;
	function badgesInMoney() {
		return !! document.querySelector( '[data-bb-offer][data-bb-cur]' );
	}
	function askBadges() {
		var marks = document.querySelectorAll( '[data-bb-offer]' );
		if ( ! marks.length || ( ! hasBasket() && ! badgesRedrawn && ! badgesInMoney() ) ) {
			return;
		}
		var ids = [];
		marks.forEach( function ( m ) {
			var id = m.getAttribute( 'data-bb-offer' );
			if ( id && ids.indexOf( id ) === -1 && ids.length < 60 ) {
				ids.push( id );
			}
		} );
		var url = cfg.ajax + ( cfg.ajax.indexOf( '?' ) < 0 ? '?' : '&' ) + 'action=bundle_boss_offer_cards' + ids.map( function ( id ) { return '&p%5B%5D=' + encodeURIComponent( id ); } ).join( '' );
		fetch( url, { credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				var got = j && j.success && j.data && j.data.badges ? j.data.badges : null;
				if ( ! got ) {
					return;
				}
				badgesRedrawn = true;
				document.querySelectorAll( '[data-bb-offer]' ).forEach( function ( m ) {
					var id = m.getAttribute( 'data-bb-offer' );
					if ( ! Object.prototype.hasOwnProperty.call( got, id ) || m.outerHTML === got[ id ] ) {
						return;
					}
					// A card left without a badge keeps its place for one that may come back.
					swap( m, got[ id ] || '<span class="bb-offer-badge-slot" data-bb-offer="' + encodeURIComponent( id ) + '" hidden></span>' );
				} );
			} )
			.catch( function () {} );
	}

	function ask() {
		askBoxes();
		askBadges();
	}

	function soon() {
		clearTimeout( timer );
		timer = setTimeout( ask, 150 );
	}

	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'added_to_cart removed_from_cart wc_fragments_refreshed', soon );
	}
	// A block theme's product grid adds without jQuery: its own events (the line stayed as it was).
	[ 'wc-blocks_added_to_cart', 'wc-blocks_removed_from_cart' ].forEach( function ( ev ) {
		document.body.addEventListener( ev, soon );
	} );
	window.addEventListener( 'pageshow', function ( e ) {
		if ( e.persisted ) {
			soon();
		}
	} );
	// A kept copy was drawn for another basket: WooCommerce's basket fingerprint
	// (its woocommerce_cart_hash cookie) differs from the one the box was drawn
	// with. A box a basket can change was drawn for none (includes/offers-box.php).
	var hash = ( document.cookie.match( /(?:^|;\s*)woocommerce_cart_hash=([^;]*)/ ) || [] )[ 1 ] || '';
	var drawn = document.querySelector( '.bb-obox[data-offer]' );
	if ( drawn && ( ( drawn.getAttribute( 'data-cart' ) || '' ) !== decodeURIComponent( hash ) || drawn.hasAttribute( 'data-bb-cur' ) ) ) {
		soon();
	} else if ( ( hasBasket() && document.querySelector( '[data-bb-offer]' ) ) || badgesInMoney() ) {
		soon();
	}
} )();
