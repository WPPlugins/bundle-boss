/**
 * The shop's money format, for every script that writes a price. Free.
 *
 * WordPress hands each script the format in its settings (window.bundleBoss,
 * window.bundleBossFbt). Where those never reach the script (an optimisation
 * plugin delaying, deferring, combining or moving scripts, or a page builder
 * printing the bundle late) the format comes from the data-bb-money attribute
 * the server prints on each bundle form and FBT block. Our scripts used to
 * write UK money then, and a euro shop showed its bundle prices in pounds.
 *
 * Read when a price is written, not when a script loads: a script in the
 * page's head runs before the form exists. With neither source the figure is
 * written plain, with no symbol: never in another shop's currency.
 *
 * window.bundleBossMoney( settings, el ) returns
 * { symbol, decimals, decimalSep, thousandSep, format, rate, shown, lineRate, lineDecimals }.
 *
 * rate and shown are for a currency plugin that converts a price only as it
 * is printed (WOOCS/FOX with multiple currencies at checkout off): the
 * figures are worked out in the shop's money at its decimals, and each is
 * printed at that rate in the shopper's decimals (shown). Everywhere else
 * rate is 1 and shown is decimals, so a figure prints as worked out.
 *
 * lineRate and lineDecimals are for a currency plugin that converts the
 * bundle line as it is read (WOOCS/FOX paid in the shopper's currency, CURCY,
 * YayCurrency): the basket rounds a percentage or amount off in the shop's
 * money (lineDecimals) and the plugin converts the line at lineRate. Zero
 * everywhere else.
 */
( function () {
	'use strict';

	if ( 'function' === typeof window.bundleBossMoney ) {
		return;
	}

	var PLAIN = { symbol: '', decimals: 2, decimalSep: '.', thousandSep: '', format: '%2$s', rate: 1, shown: 2, lineRate: 0, lineDecimals: 2 };

	// The bundle settings name them currencySymbol and priceFormat; the FBT
	// settings used symbol and format.
	function read( s ) {
		if ( ! s || 'object' !== typeof s ) {
			return null;
		}
		var format = 'string' === typeof s.priceFormat ? s.priceFormat : s.format;
		if ( 'string' !== typeof format || -1 === format.indexOf( '%2$s' ) ) {
			return null;
		}
		var symbol = 'string' === typeof s.currencySymbol ? s.currencySymbol : s.symbol;
		// wp_localize_script hands every value over as a string. Written out
		// rather than "|| 2": ZERO is falsy in JS, and a 0-decimal store (yen,
		// forint, króna) would print ¥9,499.00 for ¥9,499.
		var d = parseInt( s.decimals, 10 );
		d = ( isNaN( d ) || d < 0 ) ? 2 : d;
		var shown = parseInt( s.shownDecimals, 10 );
		var rate  = parseFloat( s.rate );
		var line  = parseFloat( s.lineRate );
		var lineD = parseInt( s.lineDecimals, 10 );
		return {
			symbol: 'string' === typeof symbol ? symbol : '',
			decimals: d,
			shown: ( isNaN( shown ) || shown < 0 ) ? d : shown,
			rate: ( rate > 0 && isFinite( rate ) ) ? rate : 1,
			lineRate: ( line > 0 && isFinite( line ) ) ? line : 0,
			lineDecimals: ( isNaN( lineD ) || lineD < 0 ) ? d : lineD,
			decimalSep: ( 'string' === typeof s.decimalSep && '' !== s.decimalSep ) ? s.decimalSep : '.',
			// A blank thousands separator is a real setting (1160, not 1,160).
			thousandSep: 'string' === typeof s.thousandSep ? s.thousandSep : '',
			format: format
		};
	}

	// The nearest root's attribute, else the page's first. Parsed once a root.
	function fromPage( el ) {
		var node = ( el && el.closest && el.closest( '[data-bb-money]' ) ) || document.querySelector( '[data-bb-money]' );
		if ( ! node ) {
			return null;
		}
		if ( undefined === node.bbMoney ) {
			try {
				node.bbMoney = read( JSON.parse( node.getAttribute( 'data-bb-money' ) || '' ) );
			} catch ( e ) {
				node.bbMoney = null;
			}
		}
		return node.bbMoney;
	}

	window.bundleBossMoney = function ( settings, el ) {
		return read( settings ) || fromPage( el ) || PLAIN;
	};

	// WORDS AND A PRICE ON ONE LINE, OR THE WORDS ALONE. A button that says
	// "Add Bundle to cart · €91,00" must never break before its price: a
	// shop's theme uppercased the words, spaced the letters and blocked every
	// span in a submit button, and the price fell to a second line that began
	// with its dot (seen live, 11 Nov 2026). Each price part is one unbroken
	// run (CSS); here the button is measured as the shopper's browser lays it
	// out (the theme's font, size and spacing included, nothing guessed) and,
	// while its words and parts take more than one line, the last part still
	// shown goes (data-bb-cut, hidden in CSS), as a narrow column drops the
	// price. Asked again whenever the words, the width or the fonts change;
	// a button not laid out yet (a closed step) is left as it is until then.
	function lines( box ) {
		var mids = [];
		var walk = document.createTreeWalker( box, NodeFilter.SHOW_TEXT );
		for ( var n = walk.nextNode(); n; n = walk.nextNode() ) {
			if ( ! /\S/.test( n.data ) ) { continue; }
			var r = document.createRange();
			r.selectNodeContents( n );
			Array.prototype.forEach.call( r.getClientRects(), function ( c ) {
				if ( c.width > 0.5 && c.height > 0 ) { mids.push( { mid: c.top + c.height / 2, half: c.height / 2 } ); }
			} );
		}
		return mids;
	}
	function oneLine( box ) {
		var m = lines( box );
		return m.every( function ( c ) { return Math.abs( c.mid - m[0].mid ) < Math.max( c.half, m[0].half ); } );
	}
	window.bundleBossOneLine = function ( box, parts ) {
		if ( ! box || ! box.getClientRects().length ) {
			return;
		}
		parts = Array.prototype.filter.call( parts || [], function ( p ) { return p && box.contains( p ); } );
		parts.forEach( function ( p ) { p.removeAttribute( 'data-bb-cut' ); } );
		for ( var i = parts.length - 1; i >= 0 && ! oneLine( box ); i-- ) {
			parts[ i ].setAttribute( 'data-bb-cut', '' );
		}
	};
	// What goes before a price put after a button's words: " · ". Where the
	// price lands straight in a flex or grid box (a theme that lays its
	// buttons out so), it is an item of its own and its leading space is
	// dropped ("CART· €91,00"), so the space is one that is kept.
	window.bundleBossPriceLead = function ( host ) {
		var d = host && 1 === host.nodeType ? window.getComputedStyle( host ).display : '';
		return /flex|grid/.test( d ) ? '\u00a0\u00b7 ' : ' \u00b7 ';
	};
	// The same, kept up: now, on every change of the button's width, and once
	// the page's fonts have arrived (a web font is wider or narrower than the
	// fallback the first measure saw).
	window.bundleBossKeepOneLine = function ( box, partsOf ) {
		if ( ! box || box.bbOneLine ) {
			if ( box && box.bbOneLine ) { box.bbOneLine(); }
			return;
		}
		var fit = function () { window.bundleBossOneLine( box, partsOf() ); };
		box.bbOneLine = fit;
		fit();
		if ( window.ResizeObserver ) {
			var width = -1;
			new ResizeObserver( function ( seen ) {
				var w = Math.round( seen[0].contentRect.width );
				if ( w !== width ) { width = w; fit(); }
			} ).observe( box );
		}
		if ( document.fonts && document.fonts.ready ) {
			document.fonts.ready.then( fit );
			if ( document.fonts.addEventListener ) { document.fonts.addEventListener( 'loadingdone', fit ); }
		}
	};

	// CHAT STEPS ASIDE. A shop's chat button (Tidio, Intercom, WhatsApp and
	// the rest) sits fixed at the bottom corner, above nearly everything:
	// over a window of ours it covered the choices and the button that adds
	// them (seen live, 29 Oct 2026). While one of our windows or sheets is
	// open it is hidden, and back as it closes. Each window says when it opens
	// and closes, by its own name, so one closing never brings the chat back
	// over another still open.
	var CHAT = [
		'#tidio-chat', '#tidio-chat-iframe',
		'.intercom-lightweight-app', '#intercom-container', '.intercom-launcher', 'iframe.intercom-launcher-frame',
		'.crisp-client', '#crisp-chatbox',
		'iframe[title="chat widget"]', '.widget-visible',
		'#chat-widget-container', '#livechat-compact-container', '#livechat-full',
		'iframe#launcher', '#launcher[data-product]', 'iframe[title="Button to launch messaging window"]', 'iframe[title="Messaging window"]', '.zopim',
		'#hubspot-messages-iframe-container',
		'.fb_dialog', '.fb-customerchat', '.fb_customer_chat_bounce_in_v2',
		'#fc_frame', '#fc_widget',
		'#drift-widget-container', '#drift-frame-controller', '#drift-frame-chat',
		'#gorgias-chat-container',
		'.ht-ctc', '.ht_ctc_chat_style', '.joinchat', '.qlwapp', '.wa__btn_popup', '.wa__popup_chat_box', '#whatsapp-button',
		'#chat-application', '#olark-wrapper', 'jdiv', '#chatra', '#userlike', '#brevo-conversations', '#sib-conversations', '.zsiq_floatmain', '#zsiq_float'
	];
	var asideBy = {};
	window.bundleBossChatAside = function ( who, on ) {
		if ( ! document.getElementById( 'bb-chat-aside' ) && ( document.head || document.body ) ) {
			var st = document.createElement( 'style' );
			st.id = 'bb-chat-aside';
			st.textContent = CHAT.map( function ( s ) { return 'html.bb-chat-aside ' + s; } ).join( ',' )
				+ '{visibility:hidden!important;opacity:0!important;pointer-events:none!important}';
			( document.head || document.body ).appendChild( st );
		}
		if ( on ) { asideBy[ who ] = 1; } else { delete asideBy[ who ]; }
		var any = Object.keys( asideBy ).length > 0;
		document.documentElement.classList.toggle( 'bb-chat-aside', any );
		if ( ! document.body || 'frame' === who ) {
			return; // the window's own page (a frame): nothing is open there
		}
		var open = Object.keys( asideBy ).filter( function ( k ) { return 'frame' !== k; } ).length > 0;
		// One class a shop can hide anything else by while a window is open:
		// body.bb-modal-open .my-floating-bar { display: none; }
		document.body.classList.toggle( 'bb-modal-open', open );
		// A window over the page (not the phone sheet, which leaves the page
		// in use beside it and keeps the bundle's own bar).
		open = !! ( asideBy.fbt || asideBy.lightbox );
		if ( open && ! floated.length && ! rescan ) {
			keep = lastPress || document.activeElement;
			floatAside();
			// Chat widgets and notices that mount late (after a first visit's tap).
			rescan = setTimeout( function () { rescan = 0; if ( document.body.classList.contains( 'bb-modal-open' ) ) { floatAside(); } }, 1000 );
		} else if ( ! open ) {
			clearTimeout( rescan );
			rescan = 0;
			floatBack();
		}
	};

	// ANYTHING ELSE FLOATING STEPS ASIDE TOO. The shop asked for its own
	// notice bar to go while a gift's window is open, not only its chat
	// (seen live, 29 Oct 2026). Every other element fixed to the screen (or
	// sticky and stuck) is hidden while one of our windows is open, and put
	// back exactly as it was as it closes. Never our windows, nor whatever the
	// window was opened from: a side cart drawer is fixed too, and must stay.
	var OURS     = '.bb-fbt-dlg, .bb-sheet, .bb-lightbox, .bb-preview-modal, .bb-box-peek, .bb-box-peek-scrim';
	var floated  = [];
	var rescan   = 0;
	var keep     = null;
	var lastPress = null;
	document.addEventListener( 'pointerdown', function ( e ) { lastPress = e.target; }, true );
	document.addEventListener( 'keydown', function () { lastPress = null; }, true );

	function floating( el, c ) {
		if ( 'fixed' === c.position ) { return true; }
		if ( 'sticky' !== c.position ) { return false; }
		var top = parseFloat( c.top );
		return ! isNaN( top ) && Math.abs( el.getBoundingClientRect().top - top ) < 1;
	}
	function floatAside() {
		var all = document.body.getElementsByTagName( '*' );
		for ( var i = 0; i < all.length; i++ ) {
			var el = all[ i ];
			if ( el.hasAttribute( 'data-bb-aside' ) || /^(SCRIPT|STYLE|LINK|META|NOSCRIPT|TEMPLATE|DIALOG)$/.test( el.tagName ) ) { continue; }
			if ( el.closest( OURS ) || ( keep && el.contains && el.contains( keep ) ) ) { continue; }
			var c = window.getComputedStyle( el );
			if ( 'none' === c.display || 'hidden' === c.visibility || ! floating( el, c ) ) { continue; }
			var r = el.getBoundingClientRect();
			if ( ! r.width || ! r.height ) { continue; }
			el.setAttribute( 'data-bb-aside', el.style.getPropertyValue( 'visibility' ) + '|' + el.style.getPropertyPriority( 'visibility' ) );
			el.style.setProperty( 'visibility', 'hidden', 'important' );
			floated.push( el );
		}
	}
	function floatBack() {
		floated.forEach( function ( el ) {
			var was = ( el.getAttribute( 'data-bb-aside' ) || '|' ).split( '|' );
			if ( was[ 0 ] ) { el.style.setProperty( 'visibility', was[ 0 ], was[ 1 ] || '' ); } else { el.style.removeProperty( 'visibility' ); }
			el.removeAttribute( 'data-bb-aside' );
		} );
		floated = [];
		keep    = null;
	}
}() );
