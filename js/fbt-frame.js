/**
 * Inside the window an extra bought together is answered in: its own page,
 * drawn bare (includes/fbt-frame.php), opened from a product's box (js/fbt.js).
 *
 * The window's Add to this set asks for the answers: the form is read as its
 * own Add button would send it, checked and priced on the server as the
 * basket will charge it, and handed back to the box. As the shopper answers,
 * the window's price follows, and the running total under the options takes
 * the set saving off on a line of its own (window.addonBossTotalAdjust), so
 * every figure in the window is the one the till charges.
 *
 * The form never sends itself from here: Enter, or a theme's own button,
 * becomes Add to this set.
 */
( function () {
	'use strict';

	var cfg = window.bundleBossFbtFrame;
	if ( ! cfg || window.parent === window || ! window.fetch || ! window.FormData ) {
		return;
	}
	// The page in the window runs the shop's own scripts, its chat button
	// too: Tidio's sat over the window's choices and its Add gift (seen live,
	// 29 Oct 2026). Here it never shows.
	if ( window.bundleBossChatAside ) { window.bundleBossChatAside( 'frame', true ); }
	var origin  = window.location.origin;
	var answers = {};
	var wanted  = '';
	var timer   = 0;
	// A quantity grid's order, as its own Add button would send it: AddOnBoss
	// hands its reader to every plugin asked about its total (ctx.form).
	var gridForm = null;
	// How many of the product it is bought with the page has (the window tells):
	// as many units of the extra take the set price.
	var qty = 1;

	function say( msg ) {
		msg.bbFbtFrame = 1;
		try { window.parent.postMessage( msg, origin ); } catch ( e ) {}
	}

	function form() {
		return document.querySelector( 'form.cart' );
	}

	// The form as its Add button sends it, text only: a file goes up as it is
	// chosen, and the field naming it rides here.
	function read() {
		var f    = form();
		var grid = document.querySelector( '.bb-standalone-grid' );
		var box  = document.querySelector( 'form.bundle-boss-form' );
		// A bundle: what its own Add button would send.
		if ( box && 'function' === typeof window.bundleBossAddPayload ) {
			try { return window.bundleBossAddPayload( box ); } catch ( err ) { return ''; }
		}
		var src  = gridForm ? gridForm() : null;
		if ( ! src && grid ) {
			// Nothing ordered yet: the grid's own add answers why ("Please choose at least one").
			src = new FormData();
			src.append( 'nonce', grid.getAttribute( 'data-nonce' ) || '' );
		} else if ( ! src && f ) {
			src = new FormData( f );
		}
		if ( ! src ) {
			return '';
		}
		var parts = [];
		src.forEach( function ( v, k ) {
			if ( 'string' === typeof v && 'add-to-cart' !== k ) {
				parts.push( encodeURIComponent( k ) + '=' + encodeURIComponent( v ) );
			}
		} );
		return parts.join( '&' );
	}

	function ask( raw, check ) {
		var fd = new FormData();
		fd.append( 'action', 'bundle_boss_fbt_frame' );
		fd.append( 'bb_fbt_anchor', String( cfg.anchor ) );
		fd.append( 'bb_fbt_item', String( cfg.item ) );
		fd.append( 'bb_fbt_answers', raw );
		fd.append( 'bb_fbt_check', check ? 'add' : 'price' );
		fd.append( 'bb_fbt_where', cfg.where || '' );
		fd.append( 'bb_fbt_offer', String( cfg.offer || 0 ) );
		fd.append( 'bb_fbt_qty', String( qty ) );
		// Read as text: our JSON is found where it starts, even behind text
		// another plugin printed first; a body with none of ours reads as null.
		return window.fetch( cfg.ajax, { method: 'POST', body: fd, credentials: 'same-origin' } )
			.then( function ( r ) { return r.text(); } )
			.then( function ( text ) {
				try {
					return JSON.parse( text );
				} catch ( err ) {
					for ( var at = text.indexOf( '{"success":' ); at > -1; at = text.indexOf( '{"success":', at + 1 ) ) {
						try { return JSON.parse( text.slice( at ) ); } catch ( err2 ) { /* the next one */ }
					}
					return null;
				}
			} );
	}

	// The running price, kept by what was asked, so going back to answers
	// already seen is instant.
	function key( raw ) {
		return qty + '|' + raw;
	}

	function price() {
		var raw = read();
		var k   = key( raw );
		wanted  = k;
		if ( Object.prototype.hasOwnProperty.call( answers, k ) ) {
			told( k );
			return;
		}
		clearTimeout( timer );
		timer = setTimeout( function () {
			ask( raw, false )
				.then( function ( j ) { answers[ k ] = j && j.success && j.data ? j.data : null; } )
				.catch( function () { answers[ k ] = null; } )
				.then( function () { if ( k === wanted ) { told( k ); } } );
		}, 250 );
	}

	function told( k ) {
		var d = answers[ k ];
		if ( d ) {
			say( { type: 'price', pay: d.pay, regular: d.regular, alt: d.alt, ralt: d.ralt, img: d.img, extra: undefined === d.extra ? null : !! d.extra } );
		}
		document.dispatchEvent( new CustomEvent( 'addon-boss-total-adjust' ) );
	}

	// The total under the options: the set saving on a line of its own.
	( window.addonBossTotalAdjust = window.addonBossTotalAdjust || [] ).unshift( function ( ctx ) {
		if ( ctx && ctx.productId && String( ctx.productId ) !== String( cfg.item ) ) {
			return null;
		}
		if ( ctx && 'grid' === ctx.kind && 'function' === typeof ctx.form ) {
			gridForm = ctx.form;
		}
		var d = answers[ key( read() ) ];
		if ( undefined === d ) {
			price(); // asked again, with the answer, once the basket has priced it
			return null;
		}
		if ( ! d || ! ( parseFloat( d.save ) > 0 ) ) {
			return null;
		}
		return { save: d.save, saveOther: d.saveOther, label: cfg.label, saveLbl: cfg.saveLbl };
	} );

	function add() {
		var f = form();
		if ( f && 'function' === typeof f.reportValidity && ! f.reportValidity() ) {
			say( { type: 'invalid' } );
			return;
		}
		var raw = read();
		ask( raw, true )
			.then( function ( j ) {
				if ( j && j.success && j.data ) {
					answers[ key( raw ) ] = j.data;
					say( { type: 'done', answers: raw, pay: j.data.pay, regular: j.data.regular, alt: j.data.alt, ralt: j.data.ralt, img: j.data.img, words: j.data.words, extra: j.data.extra, vid: j.data.vid } );
				} else {
					say( { type: 'error', message: j && j.data && j.data.message ? j.data.message : '' } );
				}
			} )
			.catch( function () { say( { type: 'error', message: '' } ); } );
	}

	window.addEventListener( 'message', function ( e ) {
		if ( e.origin !== origin || e.source !== window.parent || ! e.data || ! e.data.bbFbtFrame ) {
			return;
		}
		if ( 'add' === e.data.type ) {
			add();
		}
		if ( 'qty' === e.data.type && parseInt( e.data.qty, 10 ) > 0 && parseInt( e.data.qty, 10 ) !== qty ) {
			qty = parseInt( e.data.qty, 10 );
			price();
		}
	} );

	// A link on the page (an item's name) opens beside the shop, never inside
	// the window, so the answers given here are kept.
	document.addEventListener( 'click', function ( e ) {
		var a = e.target && e.target.closest ? e.target.closest( 'a[href]' ) : null;
		if ( a && '#' !== ( a.getAttribute( 'href' ) || '' ).charAt( 0 ) && ! a.hasAttribute( 'download' ) ) {
			a.setAttribute( 'target', '_blank' );
			a.setAttribute( 'rel', 'noopener' );
		}
	}, true );

	// The form never sends itself from inside the window.
	document.addEventListener( 'submit', function ( e ) {
		if ( e.target === form() || ( e.target.matches && e.target.matches( 'form.bundle-boss-form' ) ) ) {
			e.preventDefault();
			e.stopImmediatePropagation();
			say( { type: 'submit' } );
		}
	}, true );

	function start() {
		var f = form();
		if ( f ) {
			f.addEventListener( 'change', price );
			f.addEventListener( 'input', price );
			// A variation chosen sets its fields without a change event of its own.
			if ( window.jQuery ) {
				window.jQuery( f ).on( 'found_variation reset_data', function () { setTimeout( price, 0 ); } );
				// A colour and size out of stock: the window's Add waits, as the page's own button does.
				window.jQuery( f ).on( 'found_variation', function ( e, v ) {
					say( { type: 'stock', out: !! v && ( false === v.is_in_stock || false === v.is_purchasable ) } );
				} ).on( 'reset_data hide_variation', function () { say( { type: 'stock', out: false } ); } );
			}
		}
		// A quantity grid has no form, and a bundle builds its own: their tiles,
		// picks and quantities change the order wherever they sit. Read after they redraw.
		if ( document.querySelector( '.bb-standalone-grid, form.bundle-boss-form' ) ) {
			[ 'input', 'change', 'click' ].forEach( function ( t ) {
				document.addEventListener( t, function () { setTimeout( price, 80 ); } );
			} );
		}
		say( { type: 'ready' } );
		price();
		// The window is as tall as the page in it: two selects left a tall empty
		// window. Told again as the page grows (a variation's stock line, an option shown).
		var wrap = document.querySelector( '.bb-fbt-frame' );
		var tall = 0;
		function size() {
			var h = wrap ? Math.ceil( wrap.getBoundingClientRect().bottom + window.pageYOffset + 16 ) : document.body.scrollHeight;
			if ( h !== tall ) {
				tall = h;
				say( { type: 'size', h: h } );
			}
		}
		size();
		if ( wrap && window.ResizeObserver ) {
			new window.ResizeObserver( size ).observe( wrap );
		}
		window.addEventListener( 'load', size );
	}

	// Escape closes the window from inside its page too, as it does from the window's own buttons.
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! e.defaultPrevented ) {
			say( { type: 'close' } );
		}
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
