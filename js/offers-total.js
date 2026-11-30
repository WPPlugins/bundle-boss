/**
 * The offer in the product page's running total.
 *
 * AddOnBoss asks window.addonBossTotalAdjust each time it draws the total
 * under a product's options or its quantity grid. This answers with what the
 * basket says the offer saves on exactly those choices: the page's form (or
 * the grid's order) is sent to bundle_boss_offer_total, which adds it to a
 * scratch copy of the shopper's basket and reads the saving off it. Until the
 * answer is back the total stands as it is; then AddOnBoss is asked to draw
 * again. Each answer is kept by what was asked, so going back to a quantity
 * already seen is instant.
 */
( function () {
	'use strict';
	var cfg = window.bundleBossOfferTotal;
	if ( ! cfg || ! window.FormData || ! window.fetch ) {
		return;
	}
	var answers = {};
	var wanted  = '';
	var timer   = 0;
	var basket  = 0; // which basket the answers are about: forget() moves it on

	/** What the Add button would send, text only (a file is never uploaded to ask). */
	function request( ctx ) {
		var src = null;
		if ( 'grid' === ctx.kind ) {
			src = 'function' === typeof ctx.form ? ctx.form() : null;
		} else {
			var form = document.querySelector( 'form.cart' );
			src = form ? new FormData( form ) : null;
		}
		if ( ! src ) {
			return null;
		}
		var fd = new FormData();
		var parts = [];
		src.forEach( function ( v, k ) {
			// Never add-to-cart: WooCommerce adds on that field wherever it is sent.
			if ( 'string' === typeof v && 'action' !== k && 'add-to-cart' !== k ) {
				fd.append( k, v );
				parts.push( encodeURIComponent( k ) + '=' + encodeURIComponent( v ) );
			}
		} );
		fd.append( 'action', 'bundle_boss_offer_total' );
		fd.append( 'bb_offer_pid', String( cfg.pid ) );
		fd.append( 'bb_offer_kind', 'grid' === ctx.kind ? 'grid' : 'page' );
		return { fd: fd, key: ctx.kind + '|' + parts.join( '&' ) };
	}

	/**
	 * An answer that comes back after the basket changed counted the old
	 * basket, and the order it was about has usually gone with the change:
	 * the quantity grid empties itself when its Add lands. It is dropped and
	 * nothing is drawn again for it. Drawn again, it was the grid's redraw
	 * that hid "3 items added to your cart" about half a second after it
	 * showed, whenever the name was still being asked about as Add was pressed.
	 */
	function ask( req ) {
		var asked = basket;
		window.fetch( cfg.ajax, { method: 'POST', body: req.fd, credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				return j && j.success && j.data ? j.data : null;
			} )
			.catch( function () {
				return null;
			} )
			.then( function ( got ) {
				if ( asked !== basket ) {
					return;
				}
				answers[ req.key ] = got;
				if ( req.key === wanted ) {
					document.dispatchEvent( new CustomEvent( 'addon-boss-total-adjust' ) );
				}
			} );
	}

	( window.addonBossTotalAdjust = window.addonBossTotalAdjust || [] ).push( function ( ctx ) {
		if ( ! ctx || ( ctx.productId && String( ctx.productId ) !== String( cfg.pid ) ) ) {
			return null;
		}
		var req = request( ctx );
		if ( ! req ) {
			return null;
		}
		if ( Object.prototype.hasOwnProperty.call( answers, req.key ) ) {
			return answers[ req.key ];
		}
		wanted = req.key;
		clearTimeout( timer );
		timer = setTimeout( function () {
			// Asked only about the order still on the page. The grid draws its
			// total once more on its way through an add, with the quantities
			// it is about to clear, and a question sent for those came back
			// about an order the grid no longer held (see ask()).
			var now = request( ctx );
			if ( now && now.key === req.key ) {
				ask( req );
			}
		}, 250 );
		return null;
	} );

	// The basket changed (an add without leaving the page): every answer counted the old one,
	// and so does any still on its way (see ask()).
	function forget() {
		answers = {};
		wanted  = '';
		basket++;
		clearTimeout( timer );
		document.dispatchEvent( new CustomEvent( 'addon-boss-total-adjust' ) );
	}
	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'added_to_cart removed_from_cart', forget );
	}
}() );
