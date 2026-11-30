/* BundleBoss: the product's BundleBoss tab. Chips picked from a search menu,
   reordered by dragging or Alt+arrow, − n + steppers. Each chip carries the
   hidden field the save already reads, in the order shown. */
( function () {
	'use strict';
	var cfg = window.bbPt;
	if ( ! cfg ) { return; }
	var W = cfg.words, menu = null, search = null, list = null, target = null, opener = null, timer = 0, seq = 0, items = [];

	function esc( s ) { return String( s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); }
	function changed( el ) { el.dispatchEvent( new Event( 'change', { bubbles: true } ) ); }

	function build() {
		menu = document.createElement( 'div' );
		menu.className = 'bb-pt-menu';
		menu.hidden = true;
		menu.setAttribute( 'role', 'dialog' );
		menu.innerHTML = '<label class="bb-pt-msearch"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M16 16l4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><input type="search" autocomplete="off"></label><div class="bb-pt-mlist" role="listbox"></div>';
		document.body.appendChild( menu );
		search = menu.querySelector( 'input' );
		search.placeholder = W.search;
		search.setAttribute( 'aria-label', W.search );
		list = menu.querySelector( '.bb-pt-mlist' );
		search.addEventListener( 'input', function () {
			clearTimeout( timer );
			timer = setTimeout( function () { find( search.value.trim() ); }, 220 );
		} );
		search.addEventListener( 'keydown', function ( e ) {
			// The product form must never submit from the search box.
			if ( 'Enter' === e.key ) { e.preventDefault(); var b = list.querySelector( 'button' ); if ( b ) { b.click(); } }
		} );
		list.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '[data-pick]' );
			if ( ! b ) { return; }
			var id = b.getAttribute( 'data-pick' );
			var it = items.filter( function ( x ) { return String( x.id ) === id; } )[ 0 ];
			if ( it ) { add( it ); }
			close( true );
		} );
		menu.addEventListener( 'keydown', function ( e ) {
			var btns = Array.prototype.slice.call( list.querySelectorAll( 'button' ) );
			var i = btns.indexOf( document.activeElement );
			if ( 'Escape' === e.key ) { e.preventDefault(); close( true ); return; }
			if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				e.preventDefault();
				if ( ! btns.length ) { return; }
				var n = 'ArrowDown' === e.key ? i + 1 : i - 1;
				if ( n < 0 ) { search.focus(); return; }
				btns[ Math.min( n, btns.length - 1 ) ].focus();
			}
		} );
		document.addEventListener( 'mousedown', function ( e ) {
			if ( ! menu.hidden && ! menu.contains( e.target ) && ! e.target.closest( '[data-pt-menu]' ) ) { close( false ); }
		} );
	}
	function taken() {
		return Array.prototype.map.call( target.querySelectorAll( '.bb-pt-chip' ), function ( c ) { return c.getAttribute( 'data-id' ); } ).concat( [ target.getAttribute( 'data-exclude' ) ] ).join( ',' );
	}
	function find( q ) {
		var mine = ++seq;
		var body = new URLSearchParams( { action: 'bundle_boss_pt_find', nonce: cfg.nonce, q: q, kind: target.getAttribute( 'data-kind' ), skip: 1 === +target.getAttribute( 'data-max' ) ? target.getAttribute( 'data-exclude' ) : taken() } );
		fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) { return r.json(); } ).then( function ( r ) {
			if ( mine !== seq || ! r || ! r.success ) { return; }
			items = r.data;
			list.innerHTML = items.length ? items.map( function ( it ) {
				return '<button type="button" role="option" data-pick="' + esc( it.id ) + '"><span class="bb-pt-cimg"><img src="' + esc( it.thumb ) + '" alt=""></span><span>' + esc( it.name ) + '</span><small>' + esc( it.meta ) + '</small></button>';
			} ).join( '' ) : '<p class="bb-pt-mnone">' + esc( W.none ) + '</p>';
		} );
	}
	function open( btn ) {
		if ( ! menu ) { build(); }
		opener = btn;
		target = document.getElementById( btn.getAttribute( 'data-pt-menu' ) );
		btn.setAttribute( 'aria-expanded', 'true' );
		var r = btn.getBoundingClientRect();
		menu.style.left = Math.max( 8, Math.min( r.left + window.scrollX, window.scrollX + document.documentElement.clientWidth - 348 ) ) + 'px';
		menu.style.top = ( r.bottom + window.scrollY + 4 ) + 'px';
		menu.hidden = false;
		search.value = '';
		list.innerHTML = '';
		find( '' );
		search.focus();
	}
	function close( back ) {
		if ( ! menu || menu.hidden ) { return; }
		menu.hidden = true;
		if ( opener ) {
			opener.setAttribute( 'aria-expanded', 'false' );
			if ( back ) { opener.focus(); }
		}
	}
	function add( it ) {
		var max = parseInt( target.getAttribute( 'data-max' ), 10 ) || 99;
		if ( 1 === max ) { target.innerHTML = ''; }
		if ( target.querySelectorAll( '.bb-pt-chip' ).length >= max ) { return; }
		var drag = max > 1;
		var li = document.createElement( 'li' );
		li.className = 'bb-pt-chip';
		li.setAttribute( 'data-id', it.id );
		if ( it.asks ) { li.setAttribute( 'data-asks', '1' ); }
		if ( drag ) { li.setAttribute( 'draggable', 'true' ); li.tabIndex = 0; }
		li.innerHTML = ( drag ? '<span class="bb-pt-grip" aria-hidden="true"></span>' : '' )
			+ '<span class="bb-pt-cimg"><img src="' + esc( it.thumb ) + '" alt=""></span>'
			+ '<span class="bb-pt-ctxt"><b>' + esc( it.name ) + '</b><small>' + esc( it.meta ) + '</small></span>'
			+ '<button type="button" class="bb-pt-cx" aria-label="' + esc( String( W.remove ).replace( '%s', it.name ) ) + '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>'
			+ '<input type="hidden" name="' + esc( target.getAttribute( 'data-input' ) ) + '" value="' + esc( it.id ) + '">';
		target.appendChild( li );
		changed( li.querySelector( 'input' ) );
	}

	document.addEventListener( 'click', function ( e ) {
		var m = e.target.closest( '[data-pt-menu]' );
		if ( m ) { e.preventDefault(); open( m ); return; }
		var x = e.target.closest( '.bb-pt-cx' );
		if ( x ) {
			e.preventDefault();
			var chip = x.closest( '.bb-pt-chip' ), ul = chip.parentNode;
			var next = chip.nextElementSibling || chip.previousElementSibling;
			chip.remove();
			changed( ul );
			var back = next ? next.querySelector( '.bb-pt-cx' ) : document.querySelector( '[data-pt-menu="' + ul.id + '"]' );
			if ( back ) { back.focus(); }
			return;
		}
		var b = e.target.closest( '.bb-pt-step button' );
		if ( b ) {
			e.preventDefault();
			var inp = b.parentNode.querySelector( 'input' );
			var n = ( parseInt( inp.value, 10 ) || 0 ) + parseInt( b.getAttribute( 'data-d' ), 10 );
			inp.value = Math.max( parseInt( inp.min, 10 ) || 0, Math.min( parseInt( inp.max, 10 ) || 999, n ) );
			changed( inp );
		}
	} );

	// Reorder: drag, or Alt + arrow on a focused chip.
	var dragged = null;
	document.addEventListener( 'dragstart', function ( e ) {
		var c = e.target.closest && e.target.closest( '.bb-pt-chip[draggable]' );
		if ( ! c ) { return; }
		dragged = c;
		c.classList.add( 'is-dragging' );
		e.dataTransfer.effectAllowed = 'move';
		e.dataTransfer.setData( 'text/plain', c.getAttribute( 'data-id' ) );
	} );
	document.addEventListener( 'dragover', function ( e ) {
		if ( ! dragged ) { return; }
		var over = e.target.closest && e.target.closest( '.bb-pt-chip' );
		if ( ! over || over === dragged || over.parentNode !== dragged.parentNode ) { return; }
		e.preventDefault();
		var r = over.getBoundingClientRect();
		over.parentNode.insertBefore( dragged, e.clientY > r.top + r.height / 2 ? over.nextSibling : over );
	} );
	document.addEventListener( 'dragend', function () {
		if ( ! dragged ) { return; }
		dragged.classList.remove( 'is-dragging' );
		changed( dragged.parentNode );
		dragged = null;
	} );
	document.addEventListener( 'keydown', function ( e ) {
		var c = e.target.classList && e.target.classList.contains( 'bb-pt-chip' ) ? e.target : null;
		if ( ! c || ! e.altKey || ( 'ArrowUp' !== e.key && 'ArrowDown' !== e.key ) ) { return; }
		e.preventDefault();
		var sib = 'ArrowUp' === e.key ? c.previousElementSibling : c.nextElementSibling;
		if ( ! sib ) { return; }
		c.parentNode.insertBefore( c, 'ArrowUp' === e.key ? sib : sib.nextSibling );
		c.focus();
		changed( c.parentNode );
	} );
	// A link to one part of the product (an offer's name in the Offers list) ends in
	// its id, #bb-offer-panel: open the product data tab that holds it, then show the box.
	// On load, after WooCommerce has opened its first tab.
	window.addEventListener( 'load', function () {
		var id    = location.hash.slice( 1 );
		var el    = /^[\w-]+$/.test( id ) ? document.getElementById( id ) : null;
		var panel = el && el.closest( '.woocommerce_options_panel' );
		var tab   = panel && document.querySelector( 'ul.wc-tabs a[href="#' + panel.id + '"]' );
		if ( ! tab ) { return; }
		tab.click();
		// Show the whole Product data box, its tabs with it: scrolled to the offer
		// itself, the tabs went off the top and the product looked as if it had
		// lost every other option (25 Oct 2026).
		// The browser's own jump to the anchor also scrolls boxes that hide their
		// overflow (WooCommerce's .panel-wrap): it left the tabs and panels some
		// 3,000px up inside an empty-looking box. Put every one back at its top.
		var box = panel.closest( '#woocommerce-product-data' ) || el;
		for ( var n = el.parentElement; n && n !== document.body; n = n.parentElement ) {
			if ( n.scrollTop ) { n.scrollTop = 0; }
			if ( n.scrollLeft ) { n.scrollLeft = 0; }
		}
		box.scrollIntoView( { block: 'start' } );
		window.scrollBy( 0, -48 );
	} );
}() );
