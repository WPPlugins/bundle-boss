/**
 * Frequently Bought Together: client behaviour. Free.
 *
 * On a product page the block is a box of its own under the product's form,
 * with its own button ("Add both to cart · £40.30"): pressed, it sends the
 * product's own form with the ticked rows riding along, so the product's
 * choices and the theme's add run as they do for Add to cart, which on its own
 * adds the product alone. Here we keep the button's words and total live,
 * paint a row's price when its colour or size changes, and fade the pictures
 * of what is not ticked. (Inside the form, where a page still draws it there,
 * the page's own button counts the ticks and express pay stands down.)
 *
 * On a bundle the block posts through the bundle's own add, and says what
 * goes in with it. On a page with no product form (a grid) the block is its
 * own form with its own button. Progressive enhancement throughout: without
 * this script the ticks still post and the server adds them.
 */
( function () {
	'use strict';

	var cfg = window.bundleBossFbt || {};

	// Where our settings never reach this script (an optimisation plugin
	// delaying or combining scripts), the block carries its words too
	// (data-bb-fbt-words): without them the button read "undefined · 40,20 €".
	// Settled when the blocks are wired, by which time a late settings
	// script has had its turn.
	function settle() {
		if ( window.bundleBossFbt ) {
			cfg = window.bundleBossFbt;
			return;
		}
		var el = document.querySelector( '[data-bb-fbt-words]' );
		if ( ! el ) {
			return;
		}
		try {
			var words = JSON.parse( el.getAttribute( 'data-bb-fbt-words' ) || '{}' );
			for ( var k in words ) {
				if ( Object.prototype.hasOwnProperty.call( words, k ) && undefined === cfg[ k ] ) {
					cfg[ k ] = words[ k ];
				}
			}
		} catch ( e ) {}
	}

	// A live nonce for one of our storefront actions (bb_fbt_add, and the
	// gift window's bundle_boss_offer_gift), from the background refresh the
	// bundle's own add uses: a page a cache kept, or a tab left open, can carry
	// one past its life (a day). Resolves '' when none comes back; the caller
	// then sends the page's own, as before.
	function freshNonce( action, ajaxUrl ) {
		var url = ajaxUrl || cfg.ajaxUrl || ( window.bundleBoss && window.bundleBoss.ajaxUrl ) || '';
		if ( ! url || ! window.fetch ) { return Promise.resolve( '' ); }
		return fetch( url, {
			method:      'POST',
			credentials: 'same-origin',
			headers:     { 'Content-Type': 'application/x-www-form-urlencoded' },
			body:        'action=bundle_boss_refresh_nonce&bb_nonce%5B%5D=' + encodeURIComponent( action )
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				var n = j && j.success && j.data && j.data.nonces ? j.data.nonces[ action ] : '';
				return 'string' === typeof n ? n : '';
			} )
			.catch( function () { return ''; } );
	}
	window.bundleBossFreshNonce = freshNonce;

	// Express pay buttons a product page can carry: WooPayments, the Stripe
	// gateway, PayPal Payments, Square. They buy the product alone, so they
	// stand down while anything is ticked.
	var WALLETS = [
		'#wcpay-payment-request-wrapper', '#wcpay-express-checkout-element', '.wcpay-express-checkout-wrapper',
		'#wcpay-payment-request-button-separator', '#wcpay-woopay-button',
		'#wc-stripe-payment-request-wrapper', '#wc-stripe-express-checkout-element', '#wc-stripe-payment-request-button-separator',
		'.ppc-button-wrapper', '#ppc-button-ppcp-gateway', '#ppc-button-applepay-container', '#ppc-button-googlepay-container',
		'#wc-square-digital-wallet'
	].join( ',' );

	function formatPrice( amount ) {
		// The shop's format: our settings when they arrived, else the block's
		// data-bb-money (js/money.js), read now rather than at load. It keeps
		// a 0-decimal store's zero and a blank thousands separator.
		var m   = window.bundleBossMoney( window.bundleBossFbt );
		var dec = m.shown; // the shopper's decimals, at a print-only plugin's rate (js/money.js)
		// Rounded as the server rounds it: settle the float hair at 15
		// significant digits, then take the half away from zero. toFixed alone
		// printed 8.325 as 8.32 where the basket charges 8.33.
		var f     = Math.pow( 10, dec );
		var v     = amount < 0 ? 0 : ( parseFloat( amount ) || 0 ) * m.rate;
		var n     = ( Math.floor( parseFloat( ( v * f ).toPrecision( 15 ) ) + 0.5 ) / f ).toFixed( dec );
		var parts = n.split( '.' );
		parts[0] = parts[0].replace( /\B(?=(\d{3})+(?!\d))/g, m.thousandSep );
		var num = parts.length > 1 ? parts.join( m.decimalSep ) : parts[0];
		return m.format.replace( '%1$s', m.symbol ).replace( '%2$s', num );
	}

	function esc( s ) {
		var d = document.createElement( 'i' );
		d.textContent = String( s );
		return d.innerHTML;
	}

	function fill( tpl, args ) {
		var i = 0;
		return String( tpl || '' ).replace( /%(\d)\$[sd]|%[sd]/g, function ( m, pos ) {
			var v = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
			return undefined === v ? '' : v;
		} );
	}

	function plural( one, many, n ) {
		return 1 === n ? ( one || many ) : many;
	}

	// A VAT switch (Tax Switch for WooCommerce) shows every price in both bases
	// and flips them with a class; a figure painted here joins in.
	function dualHTML( shown, alt ) {
		var shopIncl = 'incl' === cfg.taxBasis;
		var switched = false;
		try { switched = 'true' === String( window.localStorage.getItem( 'wdevs_tax_switch_is_switched' ) ).trim(); } catch ( err ) { switched = false; }
		var inclOn = shopIncl !== switched;
		var incl   = shopIncl ? shown : alt;
		var excl   = shopIncl ? alt : shown;
		return '<span class="wts-price-container"><span class="wts-price-wrapper">'
			+ '<span class="wts-price-incl ' + ( inclOn ? 'wts-active' : 'wts-inactive' ) + '">' + esc( formatPrice( incl ) ) + '</span>'
			+ '<span class="wts-price-excl ' + ( inclOn ? 'wts-inactive' : 'wts-active' ) + '">' + esc( formatPrice( excl ) ) + '</span>'
			+ '</span></span>';
	}

	// The chosen option of a row with colours or sizes, else the row itself.
	function source( row ) {
		// Options added in the window (Add options): their price is the row's.
		var op = row.querySelector( '.bb-fbt-optpay' );
		if ( op && op.value ) { return op; }
		var hv = row.querySelector( '.bb-fbt-var' );
		if ( hv ) { return hv.value ? hv : row.querySelector( '.bb-fbt-price' ); }
		var radio = row.querySelector( '.bb-fbt-opt input:checked' );
		if ( radio ) { return radio; }
		var sel = row.querySelector( '.bb-fbt-select' );
		if ( sel && sel.options[ sel.selectedIndex ] ) { return sel.options[ sel.selectedIndex ]; }
		return row.querySelector( '.bb-fbt-price' );
	}

	function payOf( row ) {
		return parseFloat( source( row ).getAttribute( 'data-pay' ) ) || 0;
	}

	function paintRowPrice( row ) {
		var src = source( row );
		var el  = row.querySelector( '.bb-fbt-price' );
		if ( ! src || ! el || src === el ) { return; }
		var pay = parseFloat( src.getAttribute( 'data-pay' ) ) || 0;
		var reg = parseFloat( src.getAttribute( 'data-regular' ) ) || 0;
		var alt = src.getAttribute( 'data-alt' );
		el.setAttribute( 'data-pay', pay );
		var payHTML = ( cfg.taxSwitch && null !== alt ) ? dualHTML( pay, parseFloat( alt ) || 0 ) : esc( formatPrice( pay ) );
		el.innerHTML = struckHTML( reg, pay, src.getAttribute( 'data-regular-alt' ) )
			+ '<span class="bb-fbt-pay">' + payHTML + '</span>';
	}

	// The struck own price beside a discounted one. Beside a VAT switch it is
	// written in both bases, so it flips with the rest; without its other
	// basis it is left out rather than shown in the wrong one.
	function struckHTML( reg, pay, ralt ) {
		if ( ! ( reg > pay ) ) { return ''; }
		if ( ! cfg.taxSwitch ) { return '<del>' + esc( formatPrice( reg ) ) + '</del> '; }
		return ( null !== ralt && undefined !== ralt && '' !== ralt ) ? '<del>' + dualHTML( reg, parseFloat( ralt ) || 0 ) + '</del> ' : '';
	}

	// THE PICTURE FOLLOWS THE CHOICE. A colour with a photo of its own shows
	// it in the strip above, so a shopper choosing Black sees black rather than
	// the product's main photo, without going to find the product. A choice
	// with none puts the main photo back.
	//
	// A lazy loader that rewrote the picture anyway (WP Rocket and others put
	// an empty placeholder in src and the real address in data-lazy-src) must
	// not have its placeholder kept as "the main photo": a tick put it back
	// and the picture went blank (seen live, 29 Oct 2026). So nothing
	// is touched until a choice brings a photo of its own, the main photo is
	// read from the loader's attribute, and a photo set here drops the
	// loader's attributes so it never swaps its own back in over ours.
	var LAZY_SRC = [ 'data-lazy-src', 'data-src', 'data-ll-src', 'data-lazy-original', 'data-orig-src', 'data-opt-src', 'data-lazyload' ];
	var LAZY_ALL = LAZY_SRC.concat( [ 'data-lazy-srcset', 'data-srcset', 'srcset', 'data-lazy-sizes', 'sizes' ] );
	function mainPhoto( img ) {
		for ( var i = 0; i < LAZY_SRC.length; i++ ) {
			var v = img.getAttribute( LAZY_SRC[ i ] );
			if ( v && 0 !== v.indexOf( 'data:' ) ) { return v; }
		}
		return img.getAttribute( 'src' ) || '';
	}
	function setThumb( img, src ) {
		if ( ! img.hasAttribute( 'data-img0' ) ) {
			if ( ! src ) { return; }
			img.setAttribute( 'data-img0', mainPhoto( img ) );
		}
		var want = src || img.getAttribute( 'data-img0' );
		if ( want && img.getAttribute( 'src' ) !== want ) {
			LAZY_ALL.forEach( function ( a ) { img.removeAttribute( a ); } );
			img.setAttribute( 'src', want );
		}
	}
	function paintThumb( row ) {
		var block = row.closest( '[data-bb-fbt]' );
		var img   = block ? block.querySelector( '[data-thumb="' + row.getAttribute( 'data-row' ) + '"] img' ) : null;
		if ( ! img ) { return; }
		var src = source( row );
		setThumb( img, src ? ( src.getAttribute( 'data-img' ) || '' ) : '' );
	}

	// THE CHOOSE WINDOW. An extra with more choices than its row holds (a tee
	// in sixteen colours and four sizes) is chosen in a window over the page,
	// never on another page: the set price and the box's one button still
	// take it. The browser's own modal dialog keeps focus inside and closes
	// on Escape; Back closes it too, as a shopper expects of an overlay. On a
	// phone it is a sheet from the bottom (fbt.css).
	var win = null;
	// Whether the last press was a key (Enter or Space), for where the focus
	// goes when the window opens.
	var winKeyed = false;
	document.addEventListener( 'keydown', function ( e ) { if ( 'Enter' === e.key || ' ' === e.key ) { winKeyed = true; } }, true );
	document.addEventListener( 'pointerdown', function () { winKeyed = false; }, true );

	function winPriceHTML( c ) {
		var pay = parseFloat( c.pay ) || 0;
		var reg = parseFloat( c.regular ) || 0;
		var payHTML = ( cfg.taxSwitch && null !== c.alt && undefined !== c.alt ) ? dualHTML( pay, parseFloat( c.alt ) || 0 ) : esc( formatPrice( pay ) );
		// An offer's free gift: the footer says Free beside its button. A price
		// shows only for options added to it, which are charged as usual; a
		// running price of the gift itself (£29.98 for two beanies, while the
		// cart takes one free) read as the gift's cost (shopper walk, 28 Oct 2026).
		if ( win && win.free && ( pay <= 0 || false === c.extra ) ) { return '<b>' + esc( win.free ) + '</b>'; }
		return struckHTML( reg, pay, c.ralt ) + '<b>' + payHTML + '</b>';
	}

	function winMake() {
		if ( win ) { return win; }
		var d = document.createElement( 'dialog' );
		d.className = 'bb-fbt-dlg';
		d.setAttribute( 'aria-labelledby', 'bb-fbt-dlg-name' );
		d.innerHTML = '<div class="bb-fbt-dlg-in">'
			+ '<div class="bb-fbt-dlg-head"><img class="bb-fbt-dlg-img" alt=""><div class="bb-fbt-dlg-t"><p class="bb-fbt-dlg-name" id="bb-fbt-dlg-name"></p><p class="bb-fbt-dlg-with"></p></div>'
			+ '<button type="button" class="bb-fbt-dlg-x" aria-label="' + esc( cfg.winClose || 'Close' ) + '">&times;</button></div>'
			+ '<div class="bb-fbt-dlg-body"><div class="bb-fbt-dlg-qs"></div></div>'
			+ '<div class="bb-fbt-dlg-foot"><p class="bb-fbt-dlg-price"></p><button type="button" class="button alt wp-element-button bb-fbt-dlg-add" disabled></button><p class="bb-fbt-dlg-need" aria-live="polite"></p></div>'
			+ '</div>';
		document.body.appendChild( d );
		win = { el: d, row: null, done: null, picks: {}, list: [], axes: [], pushed: false, frames: {}, frame: null, busy: false, said: '', fromHTML: '' };
		d.querySelector( '.bb-fbt-dlg-x' ).addEventListener( 'click', function () { winClose(); } );
		// A press on the dimmed page outside the window closes it.
		d.addEventListener( 'click', function ( e ) { if ( e.target === d ) { winClose(); } } );
		d.addEventListener( 'cancel', function ( e ) { e.preventDefault(); winClose(); } );
		window.addEventListener( 'message', frameHeard );
		d.querySelector( '.bb-fbt-dlg-add' ).addEventListener( 'click', function () {
			if ( win.frame ) { frameAdd(); return; }
			var hit = winHit();
			if ( ! hit || ! win.done ) { return; }
			var done = win.done;
			var words = win.axes.map( function ( a ) {
				var v = win.picks[ a.key ];
				var n = '';
				( a.values || [] ).forEach( function ( x ) { if ( String( x.v ) === String( v ) ) { n = x.n; } } );
				return n;
			} ).filter( Boolean );
			winClose();
			done( hit, words );
		} );
		d.querySelector( '.bb-fbt-dlg-body' ).addEventListener( 'click', function ( e ) {
			var b = e.target.closest ? e.target.closest( '.bb-fbt-dlg-v' ) : null;
			if ( ! b ) { return; }
			var key = b.getAttribute( 'data-axis' );
			var val = b.getAttribute( 'data-v' );
			win.picks[ key ] = val;
			win.clash = '';
			// A value that does not go with what is picked keeps this pick
			// and lets go of the others that clash, rather than refusing it,
			// and says so: "Navy isn't available in Adult". Let go in
			// silence, Navy simply went (shopper walk, 28 Oct 2026).
			Object.keys( win.picks ).forEach( function ( k ) {
				if ( k !== key && ! winFits( win.picks ) ) {
					if ( ! win.clash ) {
						win.clash = fill( cfg.winNotIn || '%1$s isn\'t available in %2$s.', [ winName( k, win.picks[ k ] ), winName( key, val ) ] );
					}
					delete win.picks[ k ];
				}
			} );
			winPaint();
			// The buttons were drawn afresh: keep the place on the one pressed.
			win.el.querySelectorAll( '.bb-fbt-dlg-v' ).forEach( function ( x ) {
				if ( x.getAttribute( 'data-axis' ) === key && x.getAttribute( 'data-v' ) === val ) { x.focus(); }
			} );
		} );
		window.addEventListener( 'popstate', function () {
			if ( win && win.el.open ) { win.pushed = false; winClose(); }
		} );
		return win;
	}

	// A value's name as its button shows it (Navy), from its axis and value.
	function winName( key, v ) {
		var n = String( v );
		win.axes.forEach( function ( a ) {
			if ( a.key !== key ) { return; }
			( a.values || [] ).forEach( function ( x ) { if ( String( x.v ) === String( v ) ) { n = x.n; } } );
		} );
		return n;
	}

	// Whether some choice on offer matches every pick made so far.
	function winFits( picks ) {
		return win.list.some( function ( c ) {
			return Object.keys( picks ).every( function ( k ) { return String( ( c.a || {} )[ k ] ) === String( picks[ k ] ); } );
		} );
	}

	function winHit() {
		if ( Object.keys( win.picks ).length < win.axes.length ) { return null; }
		var hit = null;
		win.list.forEach( function ( c ) {
			if ( hit ) { return; }
			var ok = win.axes.every( function ( a ) { return String( ( c.a || {} )[ a.key ] ) === String( win.picks[ a.key ] ); } );
			if ( ok ) { hit = c; }
		} );
		return hit;
	}

	function winPaint() {
		var d = win.el;
		var body = d.querySelector( '.bb-fbt-dlg-qs' );
		body.innerHTML = win.axes.map( function ( a ) {
			var chosen = '';
			var btns = ( a.values || [] ).map( function ( x ) {
				var on   = String( win.picks[ a.key ] ) === String( x.v );
				var test = {};
				Object.keys( win.picks ).forEach( function ( k ) { if ( k !== a.key ) { test[ k ] = win.picks[ k ]; } } );
				test[ a.key ] = x.v;
				if ( on ) { chosen = x.n; }
				return '<button type="button" class="bb-fbt-dlg-v' + ( on ? ' is-on' : '' ) + ( winFits( test ) ? '' : ' is-off' ) + '" data-axis="' + esc( a.key ) + '" data-v="' + esc( x.v ) + '" aria-pressed="' + ( on ? 'true' : 'false' ) + '">' + esc( x.n ) + '</button>';
			} ).join( '' );
			return '<div class="bb-fbt-dlg-q"><p class="bb-fbt-dlg-qt">' + esc( a.label ) + ( chosen ? ' <b>' + esc( chosen ) + '</b>' : '' ) + '</p>'
				+ '<div class="bb-fbt-dlg-vs" role="group" aria-label="' + esc( a.label ) + '">' + btns + '</div></div>';
		} ).join( '' );

		// The picture follows the picks: the first choice that matches them
		// and has a photo of its own, else the product's.
		var img = d.querySelector( '.bb-fbt-dlg-img' );
		var pic = '';
		win.list.forEach( function ( c ) {
			if ( pic || ! c.img ) { return; }
			var ok = Object.keys( win.picks ).every( function ( k ) { return String( ( c.a || {} )[ k ] ) === String( win.picks[ k ] ); } );
			if ( ok && Object.keys( win.picks ).length ) { pic = c.img; }
		} );
		img.src = pic || win.img;

		var hit = winHit();
		var add = d.querySelector( '.bb-fbt-dlg-add' );
		var price = d.querySelector( '.bb-fbt-dlg-price' );
		if ( hit ) {
			price.innerHTML = winPriceHTML( hit );
		} else {
			var fit = win.list.filter( function ( c ) {
				return Object.keys( win.picks ).every( function ( k ) { return String( ( c.a || {} )[ k ] ) === String( win.picks[ k ] ); } );
			} );
			var low = null;
			fit.forEach( function ( c ) { if ( ! low || ( parseFloat( c.pay ) || 0 ) < ( parseFloat( low.pay ) || 0 ) ) { low = c; } } );
			var ranged = fit.some( function ( c ) { return String( c.pay ) !== String( low ? low.pay : '' ); } );
			price.innerHTML = low ? ( ranged ? fill( cfg.from || 'From %s', [ winPriceHTML( low ) ] ) : winPriceHTML( low ) ) : '';
		}
		add.disabled = ! hit;
		d.querySelector( '.bb-fbt-dlg-need' ).textContent = hit ? '' : ( win.clash || win.need );
		d.querySelector( '.bb-fbt-dlg-need' ).classList.toggle( 'is-clash', ! hit && !! win.clash );
	}

	// What the window shows for a row: read from its .bb-fbt-win, its chosen
	// field (.bb-fbt-var, for Change) and its price. The cart's row builds
	// the same description itself (window.bundleBossFbtWindow).
	function specOf( row ) {
		var src  = row.querySelector( '.bb-fbt-win' );
		var hv   = row.querySelector( '.bb-fbt-var' );
		var pe   = row.querySelector( '.bb-fbt-price' );
		var spec = { name: '', img: '', need: '', frame: '', list: [], axes: [], chosen: hv ? hv.value : '', chosenImg: hv ? ( hv.getAttribute( 'data-img' ) || '' ) : '', fromHTML: pe ? pe.innerHTML : '' };
		if ( ! src ) { return spec; }
		try { spec.list = JSON.parse( src.getAttribute( 'data-choices' ) || '[]' ); } catch ( err ) { spec.list = []; }
		try { spec.axes = JSON.parse( src.getAttribute( 'data-axes' ) || '[]' ); } catch ( err ) { spec.axes = []; }
		spec.name  = src.getAttribute( 'data-name' ) || '';
		spec.img   = src.getAttribute( 'data-img' ) || '';
		spec.need  = src.getAttribute( 'data-need' ) || '';
		spec.frame = src.getAttribute( 'data-frame' ) || '';
		return spec;
	}

	function winOpen( spec, anchorName, done ) {
		var w = winMake();
		if ( ! spec || ( ! spec.frame && ! ( spec.list || [] ).length ) ) { return; }
		w.list = spec.list || [];
		w.axes = spec.axes || [];
		w.done = done;
		w.img  = spec.img || '';
		w.need = spec.need || '';
		w.opener = document.activeElement;
		// Reopened with Change: start from what was chosen.
		w.picks = {};
		if ( spec.chosen ) {
			w.list.forEach( function ( c ) {
				if ( String( c.id ) === String( spec.chosen ) ) { w.axes.forEach( function ( a ) { w.picks[ a.key ] = ( c.a || {} )[ a.key ]; } ); }
			} );
		}
		w.el.querySelector( '.bb-fbt-dlg-name' ).textContent = spec.name || '';
		w.free = spec.free || '';
		w.el.querySelector( '.bb-fbt-dlg-with' ).textContent = spec.withText || ( anchorName ? fill( cfg.winWith || '%s', [ anchorName ] ) : '' );
		w.el.querySelector( '.bb-fbt-dlg-add' ).textContent = spec.addLabel || cfg.winAdd || 'Add';
		w.frame = spec.frame ? frameFor( spec ) : null;
		w.el.classList.toggle( 'is-frame', !! w.frame );
		Object.keys( w.frames ).forEach( function ( k ) { w.frames[ k ].hidden = w.frames[ k ] !== w.frame; } );
		w.busy = false;
		w.said = '';
		w.clash = '';
		if ( w.frame ) {
			w.el.querySelector( '.bb-fbt-dlg-img' ).src = spec.chosenImg || w.img;
			w.fromHTML = spec.fromHTML || '';
			// How many of this product the page has: as many units of a grid's
			// order take the set price. Told now, and again once the frame is ready.
			w.frame.bbQty = Math.max( 1, parseInt( spec.qty, 10 ) || 1 );
			frameQty( w.frame );
			frameSize( w.frame );
			framePaint();
		} else {
			winPaint();
		}
		document.documentElement.classList.add( 'bb-fbt-locked' );
		if ( window.bundleBossChatAside ) { window.bundleBossChatAside( 'fbt', true ); }
		if ( 'function' === typeof w.el.showModal ) { w.el.showModal(); } else { w.el.setAttribute( 'open', '' ); }
		try { window.history.pushState( { bbFbtWin: 1 }, '' ); w.pushed = true; } catch ( err ) { w.pushed = false; }
		// From the keyboard the focus lands on the first choice, so the next
		// key makes it. From a tap or a click it rests on the window itself:
		// a focused option wears the theme's ring and reads as chosen (Black
		// looked picked on open, shopper walk, 28 Oct 2026).
		var first = w.frame ? null : w.el.querySelector( '.bb-fbt-dlg-v' );
		if ( winKeyed || ! first ) {
			( first || w.el.querySelector( '.bb-fbt-dlg-x' ) ).focus();
		} else {
			w.el.setAttribute( 'tabindex', '-1' );
			w.el.focus( { preventScroll: true } );
		}
	}

	// THE WINDOW FOR AN EXTRA THAT ASKS ITS OWN QUESTIONS (a name to print, a
	// position, an upload): its own page, drawn bare in a frame
	// (includes/fbt-frame.php), where its options run as they do on its page.
	// One frame per page drawn (the extra, and where it is offered), kept once
	// opened, so Change finds every answer as it was left, uploads included.
	// It starts loading as the pointer or focus reaches Choose options, so it
	// is usually ready by the press.
	function frameFor( spec ) {
		var w  = winMake();
		var id = spec.frame;
		if ( w.frames[ id ] ) { return w.frames[ id ]; }
		var f = document.createElement( 'iframe' );
		f.className = 'bb-fbt-dlg-frame';
		f.hidden    = true;
		f.title     = spec.name || '';
		f.src       = spec.frame;
		f.bbReady   = false;
		f.bbPrice   = null;
		w.el.querySelector( '.bb-fbt-dlg-body' ).appendChild( f );
		w.frames[ id ] = f;
		return f;
	}

	function frameQty( f ) {
		if ( f && f.bbReady && f.contentWindow ) {
			f.contentWindow.postMessage( { bbFbtFrame: 1, type: 'qty', qty: f.bbQty || 1 }, window.location.origin );
		}
	}

	// A VAT switch pressed on this page is pressed in every window's page
	// too: a page loaded before the press kept its prices in the old basis,
	// its choices with VAT beside a total without.
	document.addEventListener( 'wdevs-tax-switch-changed', function ( e ) {
		if ( ! win ) { return; }
		Object.keys( win.frames ).forEach( function ( k ) {
			try {
				var d = win.frames[ k ].contentWindow.document;
				d.dispatchEvent( new CustomEvent( 'wdevs-tax-switch-changed', { detail: e.detail } ) );
			} catch ( err ) { /* a page still loading reads the switch itself */ }
		} );
	} );

	function frameSize( f ) {
		var h = f && f.bbH ? Math.max( 120, f.bbH ) : 0;
		win.el.classList.toggle( 'is-sized', !! h );
		if ( h ) { win.el.style.setProperty( '--bb-fbt-frame-h', h + 'px' ); }
	}

	function framePaint() {
		if ( ! win || ! win.frame ) { return; }
		var f   = win.frame;
		var add = win.el.querySelector( '.bb-fbt-dlg-add' );
		win.el.querySelector( '.bb-fbt-dlg-price' ).innerHTML = f.bbPrice ? winPriceHTML( f.bbPrice ) : win.fromHTML;
		add.disabled = ! f.bbReady || win.busy || !! f.bbOut;
		add.setAttribute( 'aria-busy', win.busy ? 'true' : 'false' );
		win.el.classList.toggle( 'is-loading', ! f.bbReady );
		win.el.querySelector( '.bb-fbt-dlg-need' ).textContent = win.said;
	}

	// Add to this set: the frame checks the answers as the basket will and
	// answers with them (frameHeard), or with what is missing.
	function frameAdd() {
		if ( ! win || ! win.frame || ! win.frame.bbReady || win.busy ) { return; }
		win.busy = true;
		win.said = '';
		framePaint();
		win.frame.contentWindow.postMessage( { bbFbtFrame: 1, type: 'add' }, window.location.origin );
	}

	function frameHeard( e ) {
		var m = e.data;
		if ( ! win || e.origin !== window.location.origin || ! m || ! m.bbFbtFrame ) { return; }
		var f = null;
		Object.keys( win.frames ).forEach( function ( k ) { if ( win.frames[ k ].contentWindow === e.source ) { f = win.frames[ k ]; } } );
		if ( ! f ) { return; }
		if ( 'ready' === m.type ) { f.bbReady = true; frameQty( f ); }
		// The page in the window says how tall it is: the window fits it, up to its most.
		if ( 'size' === m.type ) { f.bbH = parseInt( m.h, 10 ) || 0; if ( f === win.frame ) { frameSize( f ); } }
		if ( 'stock' === m.type ) { f.bbOut = !! m.out; }
		if ( 'price' === m.type ) {
			// New answers: what was missing before may be answered now.
			f.bbPrice = m;
			if ( f === win.frame && ! win.busy ) { win.said = ''; }
		}
		if ( 'price' === m.type && m.img && f === win.frame ) { win.el.querySelector( '.bb-fbt-dlg-img' ).src = m.img; }
		if ( f !== win.frame || ! win.el.open ) { return; }
		if ( 'close' === m.type ) { winClose(); return; }
		if ( 'submit' === m.type ) { frameAdd(); return; }
		if ( 'done' === m.type && win.busy ) {
			var done = win.done;
			win.busy = false;
			winClose();
			if ( done ) { done( { id: m.answers, pay: m.pay, regular: m.regular, alt: m.alt, ralt: m.ralt, img: m.img, extra: undefined === m.extra ? true : !! m.extra, vid: m.vid || 0 }, m.words ? [ m.words ] : [] ); }
			return;
		}
		if ( 'error' === m.type ) { win.busy = false; win.said = m.message || ''; }
		if ( 'invalid' === m.type ) { win.busy = false; }
		framePaint();
	}

	function winClose() {
		if ( ! win || ! win.el.open ) { return; }
		win.busy = false;
		if ( 'function' === typeof win.el.close ) { win.el.close(); } else { win.el.removeAttribute( 'open' ); }
		document.documentElement.classList.remove( 'bb-fbt-locked' );
		if ( window.bundleBossChatAside ) { window.bundleBossChatAside( 'fbt', false ); }
		// Closed by the cross, Escape or a press outside: take back the entry
		// the window put in the history, so Back still leaves the page.
		if ( win.pushed ) { win.pushed = false; try { window.history.back(); } catch ( err ) {} }
		if ( win.opener && win.opener.focus && document.contains( win.opener ) ) { win.opener.focus(); }
	}

	// What was chosen, on one line: the first two, then "+3 more" (the whole of
	// it is in the window, on Change).
	function shortWords( words ) {
		var parts = words.join( ' · ' ).split( ' · ' ).filter( function ( w ) { return '' !== w; } );
		if ( parts.length <= 3 ) { return parts.join( ' · ' ); }
		var rest = parts.length - 2;
		return parts.slice( 0, 2 ).join( ' · ' ) + ' · ' + fill( cfg.more || '+%d more', [ rest ] );
	}

	// A chosen line's price, kept on its field for the row and the total.
	function keepHit( el, hit ) {
		el.value = hit.id;
		el.setAttribute( 'data-pay', hit.pay );
		el.setAttribute( 'data-regular', hit.regular );
		if ( null !== hit.alt && undefined !== hit.alt ) { el.setAttribute( 'data-alt', hit.alt ); } else { el.removeAttribute( 'data-alt' ); }
		if ( null !== hit.ralt && undefined !== hit.ralt ) { el.setAttribute( 'data-regular-alt', hit.ralt ); } else { el.removeAttribute( 'data-regular-alt' ); }
		if ( hit.img ) { el.setAttribute( 'data-img', hit.img ); } else { el.removeAttribute( 'data-img' ); }
	}

	// The row after a choice in the window: ticked, saying what was chosen,
	// with Change to open it again.
	function winSettle( row, hit, words ) {
		var hv = row.querySelector( '.bb-fbt-var' );
		keepHit( hv, hit );
		var meta = row.querySelector( '.bb-fbt-chosen' );
		var say  = meta.querySelector( '.bb-fbt-said' );
		if ( ! say ) {
			say = document.createElement( 'span' );
			say.className = 'bb-fbt-said';
			meta.insertBefore( say, meta.firstChild );
		}
		say.textContent = shortWords( words );
		var btn = meta.querySelector( '.bb-fbt-choose' );
		btn.textContent = cfg.winChange || 'Change';
		btn.classList.add( 'is-change' );
		if ( cfg.changeFor ) { btn.setAttribute( 'aria-label', fill( cfg.changeFor, [ ( row.querySelector( '.bb-fbt-win' ) || row ).getAttribute( 'data-name' ) || '' ] ) ); }
		var cb = row.querySelector( '.bb-fbt-check' );
		cb.disabled = false;
		cb.checked  = true;
		paintRowPrice( row );
		cb.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		btn.focus();
	}

	// The row after Add options: with options added, ticked, saying what they
	// are, with Change, and priced with them; its own colour and size step
	// aside (they are in the window now). Left without one, it is ticked as it
	// is, at the colour and size picked there, and Add options stays.
	function optSettle( row, hit, words ) {
		var op   = row.querySelector( '.bb-fbt-optpay' );
		var more = row.querySelector( '.bb-fbt-more' );
		var say  = more.querySelector( '.bb-fbt-said' );
		var btn  = more.querySelector( '.bb-fbt-addopts' );
		var src  = more.querySelector( '.bb-fbt-win' );
		if ( ! btn.hasAttribute( 'data-add' ) ) {
			btn.setAttribute( 'data-add', btn.textContent );
			btn.setAttribute( 'data-add-label', btn.getAttribute( 'aria-label' ) || '' );
		}
		if ( hit.extra ) {
			keepHit( op, hit );
			say.textContent = shortWords( words );
			say.hidden = false;
			btn.textContent = cfg.winChange || 'Change';
			btn.classList.add( 'is-change' );
			if ( cfg.changeFor ) { btn.setAttribute( 'aria-label', fill( cfg.changeFor, [ src ? src.getAttribute( 'data-name' ) || '' : '' ] ) ); }
			row.classList.add( 'is-opted' );
		} else {
			op.value = '';
			say.textContent = '';
			say.hidden = true;
			btn.textContent = btn.getAttribute( 'data-add' );
			btn.classList.remove( 'is-change' );
			btn.setAttribute( 'aria-label', btn.getAttribute( 'data-add-label' ) );
			row.classList.remove( 'is-opted' );
			pickIn( row, hit.vid );
		}
		var cb = row.querySelector( '.bb-fbt-check' );
		cb.disabled = false;
		cb.checked  = true;
		paintRowPrice( row );
		paintThumb( row );
		cb.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		btn.focus();
	}

	// A colour and size chosen in the window, set on the row's own controls.
	function pickIn( row, vid ) {
		if ( ! vid ) { return; }
		var radio = row.querySelector( '.bb-fbt-opt input[value="' + vid + '"]' );
		if ( radio ) { radio.checked = true; return; }
		var sel = row.querySelector( '.bb-fbt-select' );
		if ( sel && sel.querySelector( 'option[value="' + vid + '"]' ) ) { sel.value = String( vid ); return; }
		var axes = row.querySelector( '.bb-fbt-axes' );
		if ( ! axes ) { return; }
		var list = [];
		try { list = JSON.parse( axes.getAttribute( 'data-choices' ) || '[]' ); } catch ( err ) { list = []; }
		list.forEach( function ( c ) {
			if ( String( c.id ) !== String( vid ) ) { return; }
			axes.querySelectorAll( '.bb-fbt-axis' ).forEach( function ( sl ) { sl.value = ( c.a || {} )[ sl.getAttribute( 'data-axis' ) ] || ''; } );
			keepHit( axes.querySelector( '.bb-fbt-var' ), c );
		} );
	}

	// The page's own button keeps its own words; what the block adds rides in
	// a span of its own at the end, so a theme's icon or markup inside the
	// button is never rewritten.
	function setSuffix( btn, text, html ) {
		if ( ! btn ) { return; }
		var span = btn.querySelector( '.bb-fbt-more' );
		if ( ! text ) {
			if ( span ) { span.parentNode.removeChild( span ); }
			return;
		}
		if ( ! span ) {
			span = document.createElement( 'span' );
			span.className = 'bb-fbt-more';
			btn.appendChild( span );
		}
		if ( html ) { span.innerHTML = html; } else { span.textContent = text; }
	}

	// The product form a box under it belongs to: the nearest one up the page,
	// since a theme can wrap the form and the box in their own columns.
	function productForm( block ) {
		var scope = block.parentElement;
		while ( scope && scope !== document.body ) {
			var f = scope.querySelector( 'form.cart' );
			if ( f ) { return f; }
			scope = scope.parentElement;
		}
		return null;
	}

	// What the box's button sends: copies of the ticked rows' fields put
	// inside the product form, so they ride the product's own add. The
	// product's own Add to cart, pressed by the shopper, takes them out first.
	function clearCopies( form ) {
		if ( ! form ) { return; }
		form.querySelectorAll( '.bb-fbt-copy' ).forEach( function ( el ) { el.parentNode.removeChild( el ); } );
	}

	function copyInto( block, form ) {
		clearCopies( form );
		block.querySelectorAll( 'input[name], select[name]' ).forEach( function ( el ) {
			if ( el.disabled ) { return; }
			if ( ( 'checkbox' === el.type || 'radio' === el.type ) && ! el.checked ) { return; }
			var c = document.createElement( 'input' );
			c.type = 'hidden';
			c.className = 'bb-fbt-copy';
			c.name = el.name;
			c.value = el.value;
			form.appendChild( c );
		} );
	}

	function wire( block ) {
		if ( block.bbFbtWired ) { return; }
		block.bbFbtWired = true;

		var where = block.getAttribute( 'data-bb-fbt' );
		var box   = 'box' === where;
		var form  = 'alone' === where ? block : ( box ? productForm( block ) : block.closest( 'form' ) );
		var btn   = 'form' === where && form ? form.querySelector( '.single_add_to_cart_button' )
			: ( 'alone' === where || box ? block.querySelector( '.bb-fbt-add' ) : null );
		var main  = box && form ? form.querySelector( '.single_add_to_cart_button' ) : null;
		// A total on the box's button only where it is the basket's own figure.
		// A product with AddOnBoss options can carry charges this cannot see,
		// and AddOnBoss's own running total (.bb-standalone-total) says them:
		// where it states one, it is the product's figure. Where it states none
		// the options cannot move the price (AddOnBoss prints no receipt then,
		// from its fix of 9 Nov 2026), so the product's own price is the figure.
		// This used to ask for the options panel instead, and on a product whose
		// options were all free the button lost its price. A quantity grid with
		// no total is neither: no figure rather than a wrong one. Asked at each
		// paint, since a variable product's receipt joins once a variation is
		// chosen.
		function aobTotal() {
			return box && form ? form.querySelector( '.bb-standalone-total' ) : null;
		}
		function isPriced() {
			return ! ( box && form && ( aobTotal() || form.querySelector( '.bb-standalone-grid' ) ) );
		}
		var sum   = block.querySelector( '.bb-fbt-sum' );
		var note  = block.querySelector( '.bb-fbt-express' );
		var thisPrice = block.hasAttribute( 'data-this-price' ) ? parseFloat( block.getAttribute( 'data-this-price' ) ) : null;
		var thisAlt   = block.hasAttribute( 'data-this-alt' ) ? parseFloat( block.getAttribute( 'data-this-alt' ) ) : null;
		var pending   = [];
		// The box's own add: working (aria-busy) until the theme's AJAX add
		// answers, then "In your cart" until something new is ticked.
		var busy      = false;
		var added     = false;

		function rows() {
			return Array.prototype.slice.call( block.querySelectorAll( '.bb-fbt-row[data-row]' ) );
		}

		function paint() {
			var ticked = rows().filter( function ( r ) {
				var cb = r.querySelector( '.bb-fbt-check' );
				return cb && cb.checked;
			} );
			var n      = ticked.length;
			var extras = ticked.reduce( function ( s, r ) { return s + payOf( r ); }, 0 );

			rows().forEach( function ( r ) {
				var on = ticked.indexOf( r ) !== -1;
				r.classList.toggle( 'is-ticked', on );
				var thumb = block.querySelector( '[data-thumb="' + r.getAttribute( 'data-row' ) + '"]' );
				if ( thumb ) { thumb.classList.toggle( 'is-on', on ); }
			} );

			var thisEl = block.querySelector( '.bb-fbt-this-price' );
			if ( thisEl && ! cfg.taxSwitch && form && form.classList.contains( 'variations_form' ) ) {
				thisEl.textContent = ( null !== thisPrice && ! isNaN( thisPrice ) ) ? formatPrice( thisPrice ) : '';
			}

			if ( 'form' === where ) {
				var qtyEl = form ? form.querySelector( 'input.qty, input[name="quantity"]' ) : null;
				var qty   = qtyEl ? Math.max( 1, parseInt( qtyEl.value, 10 ) || 1 ) : 1;
				var text  = '';
				var html  = '';
				if ( n ) {
					var count = qty + n;
					text = ' · ' + fill( plural( cfg.itemsOne, cfg.items, count ), [ count ] );
					// The total only where it is the basket's own figure: one
					// basis on the page, the product's own price known.
					if ( null !== thisPrice && ! isNaN( thisPrice ) && ! cfg.taxSwitch ) {
						text += ' · ' + formatPrice( thisPrice * qty + extras );
					} else if ( null !== thisPrice && ! isNaN( thisPrice ) && null !== thisAlt && ! isNaN( thisAlt ) ) {
						// A VAT switch: the total in both bases, flipped with the rest of the page.
						var alts = ticked.map( function ( r ) { var a = source( r ).getAttribute( 'data-alt' ); return null === a ? NaN : parseFloat( a ); } );
						if ( alts.every( function ( a ) { return ! isNaN( a ); } ) ) {
							var altSum = alts.reduce( function ( s, a ) { return s + a; }, 0 );
							html = esc( text ) + ' · ' + dualHTML( thisPrice * qty + extras, thisAlt * qty + altSum );
						}
					}
				}
				setSuffix( btn, text, html );
			} else if ( box ) {
				var bq    = form ? form.querySelector( 'input.qty, input[name="quantity"]' ) : null;
				var bqty  = bq ? Math.max( 1, parseInt( bq.value, 10 ) || 1 ) : 1;
				var all   = bqty + n;
				// "All" only when every row is ticked: four rows with three ticked
				// said "Add all 3" (shopper walk, 23 Oct 2026). Two is "both", as
				// Amazon's box says it.
				var every = n === rows().length;
				var label = ! n ? ( cfg.chooseItems || '' ) : ( 2 === all ? cfg.addBoth : ( every ? fill( cfg.addAll, [ all ] ) : fill( plural( cfg.addLabelOne, cfg.addLabel, all ), [ all ] ) ) );
				var money = '';
				// With AddOnBoss options, its own total is the product's figure
				// (choices, quantity and charges in), when it states one.
				var priced   = isPriced();
				var grandBox = ! priced ? aobTotal() : null;
				var grand    = grandBox && undefined !== grandBox.dataset.grand ? parseFloat( grandBox.dataset.grand ) : NaN;
				if ( n && ! priced && ! cfg.taxSwitch && ! isNaN( grand ) ) {
					money = ' · ' + esc( formatPrice( grand + extras ) );
				}
				if ( n && priced && null !== thisPrice && ! isNaN( thisPrice ) ) {
					if ( ! cfg.taxSwitch ) {
						money = ' · ' + esc( formatPrice( thisPrice * bqty + extras ) );
					} else if ( null !== thisAlt && ! isNaN( thisAlt ) ) {
						var balts = ticked.map( function ( r ) { var a = source( r ).getAttribute( 'data-alt' ); return null === a ? NaN : parseFloat( a ); } );
						if ( balts.every( function ( a ) { return ! isNaN( a ); } ) ) {
							money = ' · ' + dualHTML( thisPrice * bqty + extras, thisAlt * bqty + balts.reduce( function ( s, a ) { return s + a; }, 0 ) );
						}
					}
				}
				if ( btn ) {
					if ( n ) { added = false; }
					btn.disabled = busy || ! n || ! main;
					btn.classList.toggle( 'is-busy', busy );
					btn.classList.toggle( 'is-done', ! n && added );
					if ( busy ) { btn.setAttribute( 'aria-busy', 'true' ); } else { btn.removeAttribute( 'aria-busy' ); }
					// The figure is one unbroken part after the words, and goes where
					// the two would take more than one line (js/money.js), so a line
					// never starts with its dot.
					if ( money && window.bundleBossPriceLead ) { money = window.bundleBossPriceLead( btn ) + money.slice( 3 ); }
					btn.innerHTML = ( ! n && added && cfg.inCart ) ? esc( cfg.inCart ) : esc( label ) + ( money ? '<span class="bb-btn-price">' + money + '</span>' : '' );
					if ( window.bundleBossKeepOneLine ) {
						window.bundleBossKeepOneLine( btn, function () { return btn.querySelectorAll( '.bb-btn-price' ); } );
					}
				}
			} else if ( 'bundle' === where ) {
				if ( sum ) {
					sum.hidden = ! n;
					if ( n ) {
						sum.textContent = fill( plural( cfg.withNounOne, cfg.withNoun, n ), [ n, block.getAttribute( 'data-noun' ) || '', formatPrice( extras ) ] );
					}
				}
				// The bundle's Add brings the ticked extras too, so its Total
				// says them (js/bundle.js bbFbtExtra): their sum, as this box
				// shows them, and in the other VAT basis when each one's is known.
				var fxAlts = ticked.map( function ( r ) { var a = source( r ).getAttribute( 'data-alt' ); return null === a ? NaN : parseFloat( a ); } );
				var fxAlt  = fxAlts.every( function ( a ) { return ! isNaN( a ); } ) ? fxAlts.reduce( function ( s, a ) { return s + a; }, 0 ) : NaN;
				// And what they cost bought separately, each at the own price
				// this box strikes beside its "with the bundle" price: the
				// bundle's "Bought separately" counts them there, so it less
				// the Total is the saving of buying them together.
				var fxOwn    = ticked.reduce( function ( s, r ) { var src = source( r ); return s + Math.max( payOf( r ), parseFloat( src.getAttribute( 'data-regular' ) ) || 0 ); }, 0 );
				var fxOwnAlt = ticked.map( function ( r ) {
					var src = source( r );
					var ra  = src.getAttribute( 'data-regular-alt' );
					var a   = src.getAttribute( 'data-alt' );
					return ( parseFloat( src.getAttribute( 'data-regular' ) ) || 0 ) > payOf( r ) ? ( null === ra ? NaN : parseFloat( ra ) ) : ( null === a ? NaN : parseFloat( a ) );
				} );
				var fxOwnAltSum = fxOwnAlt.every( function ( a ) { return ! isNaN( a ); } ) ? fxOwnAlt.reduce( function ( s, a ) { return s + a; }, 0 ) : NaN;
				var fxWas  = [ 'data-bb-extra', 'data-bb-extra-alt', 'data-bb-extra-own', 'data-bb-extra-own-alt' ].map( function ( k ) { return block.getAttribute( k ); } ).join( '|' );
				block.setAttribute( 'data-bb-extra', String( n ? extras : 0 ) );
				if ( n && ! isNaN( fxAlt ) ) { block.setAttribute( 'data-bb-extra-alt', String( fxAlt ) ); } else { block.removeAttribute( 'data-bb-extra-alt' ); }
				block.setAttribute( 'data-bb-extra-own', String( n ? fxOwn : 0 ) );
				if ( n && ! isNaN( fxOwnAltSum ) ) { block.setAttribute( 'data-bb-extra-own-alt', String( fxOwnAltSum ) ); } else { block.removeAttribute( 'data-bb-extra-own-alt' ); }
				if ( form && fxWas !== [ 'data-bb-extra', 'data-bb-extra-alt', 'data-bb-extra-own', 'data-bb-extra-own-alt' ].map( function ( k ) { return block.getAttribute( k ); } ).join( '|' ) ) {
					form.dispatchEvent( new CustomEvent( 'bb-fbt-extras' ) );
				}
			} else if ( 'alone' === where ) {
				if ( btn ) {
					btn.disabled = ! n;
					if ( n ) { btn.textContent = fill( plural( cfg.addLabelOne, cfg.addLabel, n ), [ n ] ); }
				}
				if ( sum ) {
					sum.hidden = ! n;
					if ( n ) { sum.textContent = fill( plural( cfg.itemsOne, cfg.items, n ), [ n ] ) + ' · ' + formatPrice( extras ); }
				}
			}

			// Express pay buys the product alone: where the ticks ride the
			// product's own add, it stands down while anything is ticked, and
			// the block says why it went. A box's ticks go with its own button.
			if ( 'form' === where ) {
				var wallets = document.querySelector( WALLETS );
				document.body.classList.toggle( 'bb-fbt-ticked', !! n );
				if ( note ) { note.hidden = ! ( n && wallets ); }
			}
		}

		// What was ticked when the button was pressed, so a confirmed add can
		// say which went in.
		function snapshot() {
			pending = rows().filter( function ( r ) {
				var cb = r.querySelector( '.bb-fbt-check' );
				return cb && cb.checked;
			} );
		}

		// An add that did not reload the page (a bundle, a theme's AJAX add):
		// the rows that went in say so and stop posting, so a second add
		// does not bring them again.
		function settle() {
			var was = busy;
			busy = false;
			if ( ! pending.length ) {
				if ( was ) { paint(); }
				return;
			}
			added = box;
			pending.forEach( function ( r ) {
				r.removeAttribute( 'data-row' );
				r.classList.remove( 'is-ticked' );
				r.classList.add( 'is-in' );
				var lead = r.querySelector( '.bb-fbt-lead' );
				if ( lead ) { lead.innerHTML = '<span class="bb-fbt-in" aria-hidden="true"></span>'; }
				r.querySelectorAll( 'input, select' ).forEach( function ( el ) { el.disabled = true; } );
				var meta = r.querySelector( '.bb-fbt-meta' );
				if ( ! meta ) {
					meta = document.createElement( 'span' );
					meta.className = 'bb-fbt-meta';
					r.querySelector( '.bb-fbt-main' ).appendChild( meta );
				}
				meta.textContent = cfg.inCart || '';
				var price = r.querySelector( '.bb-fbt-price' );
				if ( price ) { price.parentNode.removeChild( price ); }
			} );
			pending = [];
			clearCopies( box ? form : null );
			paint();
		}

		// An extra answered on its own page starts loading it on the way to
		// Choose options, so the window is ready by the press.
		[ 'pointerover', 'focusin' ].forEach( function ( type ) {
			block.addEventListener( type, function ( e ) {
				var b   = e.target && e.target.closest ? e.target.closest( '.bb-fbt-choose, .bb-fbt-addopts' ) : null;
				var row = b ? b.closest( '.bb-fbt-row' ) : null;
				var src = row ? row.querySelector( '.bb-fbt-win[data-frame]' ) : null;
				if ( src ) { frameFor( specOf( row ) ); }
			} );
		} );

		// Add options (and its Change) open the extra's own page in the window.
		block.addEventListener( 'click', function ( e ) {
			var b = e.target && e.target.closest ? e.target.closest( '.bb-fbt-addopts' ) : null;
			if ( ! b ) { return; }
			e.preventDefault();
			var row  = b.closest( '.bb-fbt-row' );
			var spec = specOf( row );
			var q    = productForm( block ) ? productForm( block ).querySelector( 'input.qty, input[name="quantity"]' ) : null;
			spec.qty = q ? q.value : 1;
			winOpen( spec, block.getAttribute( 'data-anchor-name' ) || '', function ( hit, words ) { optSettle( row, hit, words ); } );
		} );

		// Choose options (and Change) open the window for this row.
		block.addEventListener( 'click', function ( e ) {
			var b = e.target && e.target.closest ? e.target.closest( '.bb-fbt-choose' ) : null;
			if ( ! b ) { return; }
			e.preventDefault();
			var row  = b.closest( '.bb-fbt-row' );
			var spec = specOf( row );
			var q    = productForm( block ) ? productForm( block ).querySelector( 'input.qty, input[name="quantity"]' ) : null;
			spec.qty = q ? q.value : 1;
			winOpen( spec, block.getAttribute( 'data-anchor-name' ) || '', function ( hit, words ) { winSettle( row, hit, words ); } );
		} );

		block.addEventListener( 'change', function ( e ) {
			var t   = e.target;
			var row = t && t.closest ? t.closest( '.bb-fbt-row' ) : null;
			if ( ! row ) { return; }
			if ( t.matches( '.bb-fbt-axis' ) ) {
				// Colour and size chosen apart: the row is the variation both point to.
				var wrap = row.querySelector( '.bb-fbt-axes' );
				var hv   = row.querySelector( '.bb-fbt-var' );
				var want = {};
				var all  = true;
				row.querySelectorAll( '.bb-fbt-axis' ).forEach( function ( s ) {
					if ( ! s.value ) { all = false; }
					want[ s.getAttribute( 'data-axis' ) ] = s.value;
				} );
				var list = [];
				try { list = JSON.parse( wrap.getAttribute( 'data-choices' ) || '[]' ); } catch ( err ) { list = []; }
				var hit = null;
				if ( all ) {
					list.forEach( function ( c ) {
						if ( hit ) { return; }
						var ok = Object.keys( want ).every( function ( k ) { return String( ( c.a || {} )[ k ] ) === String( want[ k ] ); } );
						if ( ok ) { hit = c; }
					} );
				}
				var box = row.querySelector( '.bb-fbt-check' );
				if ( hit ) {
					hv.value = hit.id;
					hv.setAttribute( 'data-pay', hit.pay );
					hv.setAttribute( 'data-regular', hit.regular );
					if ( null !== hit.alt && undefined !== hit.alt ) { hv.setAttribute( 'data-alt', hit.alt ); } else { hv.removeAttribute( 'data-alt' ); }
					if ( null !== hit.ralt && undefined !== hit.ralt ) { hv.setAttribute( 'data-regular-alt', hit.ralt ); } else { hv.removeAttribute( 'data-regular-alt' ); }
					if ( hit.img ) { hv.setAttribute( 'data-img', hit.img ); } else { hv.removeAttribute( 'data-img' ); }
					if ( box ) { box.disabled = false; box.checked = true; }
				} else {
					hv.value = '';
					if ( box ) { box.checked = false; box.disabled = true; }
				}
				paintRowPrice( row );
			} else if ( t.matches( '.bb-fbt-opt input, .bb-fbt-select' ) ) {
				paintRowPrice( row );
				// Choosing a colour or size says "this one": tick it.
				var cb = row.querySelector( '.bb-fbt-check' );
				if ( cb && ! cb.checked ) { cb.checked = true; }
			}
			paintThumb( row );
			paint();
		} );

		// Its own form (a grid page) posts and loads the page again, so a
		// refusal cannot be retried the way an add by AJAX is: the nonce is
		// asked for first, then the form goes as it was. A nonce turned away
		// added nothing and said nothing (a page a cache kept, or a tab left
		// open, past the nonce's life). No answer: it goes with the
		// page's own, and the page says so if that is refused.
		if ( 'alone' === where ) {
			block.addEventListener( 'submit', function ( e ) {
				if ( block.bbNonceFresh ) { return; }
				e.preventDefault();
				block.bbNonceFresh = true;
				if ( btn ) { btn.setAttribute( 'aria-busy', 'true' ); }
				freshNonce( 'bb_fbt_add' ).then( function ( n ) {
					var field = block.querySelector( 'input[name="_wpnonce"]' );
					if ( n && field ) { field.value = n; }
					HTMLFormElement.prototype.submit.call( block );
				} );
			} );
		}

		if ( box && form && btn && main ) {
			btn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				snapshot();
				copyInto( block, form );
				// The product's own button, so its choices are checked and the
				// theme's add runs exactly as for Add to cart. The form submits
				// inside the click, so a missing choice (nothing sent) never
				// leaves the button waiting.
				var sent = false;
				var onSubmit = function () { sent = true; };
				form.addEventListener( 'submit', onSubmit );
				main.click();
				form.removeEventListener( 'submit', onSubmit );
				if ( sent ) { wait(); }
			} );
			// Working until the add answers: added_to_cart settles it; a theme
			// that marks its button "loading" and then stops without one (a
			// failed add) lets it go again, as does a page shown from Back.
			var shot = null;
			var sawLoading = false;
			var release = function () {
				if ( ! busy ) { return; }
				busy = false;
				paint();
			};
			var wait = function () {
				busy = true;
				added = false;
				sawLoading = main.classList.contains( 'loading' );
				paint();
				clearTimeout( shot );
				shot = setTimeout( release, 30000 );
			};
			if ( window.MutationObserver ) {
				new MutationObserver( function () {
					if ( ! busy ) { return; }
					if ( main.classList.contains( 'loading' ) ) { sawLoading = true; return; }
					// added_to_cart follows in the same turn when the add went in.
					if ( sawLoading ) { setTimeout( release, 0 ); }
				} ).observe( main, { attributes: true, attributeFilter: [ 'class' ] } );
			}
			window.addEventListener( 'pageshow', function ( e ) { if ( e.persisted ) { release(); } } );
			// The shopper pressing the product's own Add to cart (or Enter in its
			// form) buys the product alone: what a box press put in comes out.
			main.addEventListener( 'click', function ( e ) {
				if ( e.isTrusted ) { clearCopies( form ); pending = []; }
			}, true );
			// AddOnBoss says when its total changes: the button's total follows.
			form.addEventListener( 'bb-grand-change', paint );
		}
		if ( form && ( 'form' === where || box ) ) {
			form.addEventListener( 'change', function ( e ) {
				if ( e.target && e.target.matches && e.target.matches( 'input.qty, input[name="quantity"]' ) ) { paint(); }
			} );
			form.addEventListener( 'input', function ( e ) {
				if ( e.target && e.target.matches && e.target.matches( 'input.qty, input[name="quantity"]' ) ) { paint(); }
			} );
			if ( 'form' === where ) {
				form.addEventListener( 'submit', snapshot, true );
			}
			// A variable product's price is the chosen variation's: WooCommerce
			// announces it through jQuery events on the form.
			if ( window.jQuery && form.classList.contains( 'variations_form' ) ) {
				window.jQuery( form ).on( 'found_variation', function ( e, v ) {
					thisPrice = v && 'undefined' !== typeof v.display_price ? parseFloat( v.display_price ) : null;
					paint();
				} ).on( 'reset_data hide_variation', function () {
					thisPrice = null;
					paint();
				} );
			}
		}
		if ( 'bundle' === where && form ) {
			form.addEventListener( 'click', function ( e ) {
				if ( e.target && e.target.closest && e.target.closest( '.bundle-add-to-cart' ) ) { snapshot(); }
			}, true );
		}
		if ( window.jQuery ) {
			window.jQuery( document.body ).on( 'added_to_cart', settle );
		}

		// "This item" shows the colour picked on the product itself, from the
		// variation WooCommerce announces; clearing the choice puts it back.
		var thisImg = block.querySelector( '[data-thumb="this"] img' );
		if ( thisImg && window.jQuery && form && form.classList.contains( 'variations_form' ) ) {
			window.jQuery( form ).on( 'found_variation', function ( e, v ) {
				setThumb( thisImg, v && v.image ? ( v.image.thumb_src || v.image.src || '' ) : '' );
			} ).on( 'reset_data hide_variation', function () {
				setThumb( thisImg, '' );
			} );
		}

		rows().forEach( paintRowPrice );
		// A row whose first choice is not the main photo's colour shows its own.
		rows().forEach( paintThumb );
		paint();
	}

	function init() {
		settle();
		document.querySelectorAll( '[data-bb-fbt]' ).forEach( wire );
		askMoney();
	}

	// The visitor's own money on a page a cache kept (a currency plugin).
	// Each box says the money it was drawn in (data-bb-cur,
	// includes/page-cache-prices.php); a page cache kept the first visitor's,
	// and its prices and totals came in it. One request says the page's money,
	// and where this visitor's is another, the answer brings each box drawn in
	// theirs, put in place of one nothing has been ticked or pressed in yet.
	// A bundle's own box is drawn again with its form (js/bundle.js).
	// What the shopper has set in a box: its ticks and its choices.
	function boxNow( b ) {
		return Array.prototype.map.call( b.querySelectorAll( 'input:not([type="hidden"]), select' ), function ( el ) {
			return ( 'checkbox' === el.type || 'radio' === el.type ) ? ( el.checked ? '1' : '0' ) : el.value;
		} ).join( '|' );
	}

	function askMoney() {
		var boxes = Array.prototype.filter.call( document.querySelectorAll( '[data-bb-fbt][data-bb-cur]' ), function ( b ) {
			if ( b.bbMoneyAsked || ( b.closest && b.closest( '.bundle-boss-form' ) ) ) { return false; }
			b.bbMoneyAsked = true;
			b.bbMoneyAskedAs = boxNow( b );
			return true;
		} );
		var url = cfg.ajaxUrl || ( window.bundleBoss && window.bundleBoss.ajaxUrl ) || '';
		if ( ! boxes.length || ! url || ! window.fetch ) { return; }
		var keyOf = function ( b ) {
			var a = b.querySelector( 'input[name="bb_fbt_anchor"]' );
			return ( a ? a.value : '' ) + ':' + b.getAttribute( 'data-bb-fbt' );
		};
		var body = 'action=bundle_boss_refresh_nonce&bb_cur=' + encodeURIComponent( boxes[ 0 ].getAttribute( 'data-bb-cur' ) || '' );
		boxes.forEach( function ( b ) { body += '&bb_fbt%5B%5D=' + encodeURIComponent( keyOf( b ) ); } );
		fetch( url, {
			method:      'POST',
			credentials: 'same-origin',
			headers:     { 'Content-Type': 'application/x-www-form-urlencoded' },
			body:        body
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				var d = j && j.success && j.data ? j.data : null;
				if ( ! d || ! d.fbt || ! d.money ) { return; }
				// Every box on the page in one money, or none moved: the
				// settings the figures are written with are the page's.
				var ok = boxes.every( function ( b ) {
					return d.fbt[ keyOf( b ) ] && b.parentNode && ! b.bbStarted && ! b.contains( document.activeElement )
						&& ! b.querySelector( '.bb-fbt-check:checked' ) && b.bbMoneyAskedAs === boxNow( b );
				} );
				if ( ! ok ) { return; }
				boxes.forEach( function ( b ) {
					var t = document.createElement( 'template' );
					t.innerHTML = d.fbt[ keyOf( b ) ];
					var next = t.content.querySelector( '[data-bb-fbt]' );
					if ( ! next ) { return; }
					next.bbMoneyAsked = true;
					b.parentNode.replaceChild( next, b );
				} );
				// Every box on the page in the visitor's money: the settings follow.
				var behind = Array.prototype.some.call( document.querySelectorAll( '[data-bb-fbt]' ), function ( el ) {
					var at = el.closest( '[data-bb-cur]' );
					return ! at || at.getAttribute( 'data-bb-cur' ) !== d.cur;
				} );
				if ( ! behind && window.bundleBossFbt ) {
					[ 'currencySymbol', 'decimals', 'decimalSep', 'thousandSep', 'priceFormat', 'rate', 'shownDecimals' ].forEach( function ( k ) {
						if ( undefined === d.money[ k ] ) { delete window.bundleBossFbt[ k ]; } else { window.bundleBossFbt[ k ] = d.money[ k ]; }
					} );
				}
				document.querySelectorAll( '[data-bb-fbt]' ).forEach( wire );
			} )
			.catch( function () {} );
	}

	// A box the shopper has started on is never put back.
	[ 'click', 'keydown', 'input', 'change' ].forEach( function ( type ) {
		document.addEventListener( type, function ( e ) {
			if ( false === e.isTrusted || ! e.target || ! e.target.closest ) { return; }
			var b = e.target.closest( '[data-bb-fbt][data-bb-cur]' );
			if ( b && ( 'keydown' !== type || e.target.closest( 'input, select, textarea, button, [role="button"], [tabindex]' ) ) ) { b.bbStarted = true; }
		}, true );
	} );

	// The same window for the cart's "Add to your order" row (Pro: the classic
	// row and the Cart block's), which describes each extra itself:
	// { name, img, need, frame, list, axes, chosen, fromHTML, addLabel }, and for
	// an offer's gift (Pro) free and withText, the words its price and line say. done(hit,
	// words) gets the choice: a variation, or the answers as the form sends them.
	window.bundleBossFbtWindow = {
		open: function ( spec, anchorName, done ) { winOpen( spec, anchorName, done ); },
		warm: function ( spec ) { if ( spec && spec.frame ) { frameFor( spec ); } }
	};

	if ( 'loading' !== document.readyState ) {
		init();
	} else {
		document.addEventListener( 'DOMContentLoaded', init );
	}
	// A bundle form that arrives later (a quick view) reports when it is ready.
	document.addEventListener( 'bundle_boss:form_ready', init );
}() );
