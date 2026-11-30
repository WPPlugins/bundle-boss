<?php
/**
 * The Offers tab on the BundleBoss page: every offer in one list, each with a
 * switch that pauses it without opening the product, and the shop-wide
 * switch for the badge on shop cards. Offers for one product are set on that
 * product; Pro adds "New offer" (offers for a category, tag or brand) and the
 * bundles' own Buy X, get Y rows through the hooks below.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/offers-list-query.php';
require_once __DIR__ . '/offers-list-view.php';

add_filter( 'bundle_boss_page_tabs', 'bundle_boss_offers_page_tab', 10 );

function bundle_boss_offers_page_tab( array $tabs ): array {
	$tabs['offers'] = __( 'Offers', 'bundle-boss' );
	return $tabs;
}

/** Badges on shop cards, shop-wide: on unless switched off here. */
function bundle_boss_offer_badges_on(): bool {
	return 'no' !== get_option( 'bundle_boss_offer_badges', 'yes' );
}

/** The kind of offer, in a few words; a kind this build does not run is just "Offer". */
function bundle_boss_offer_type_words( array $o ): string {
	$words = (array) apply_filters( 'bundle_boss_offer_type_words', array( 'same' => __( 'Buy one, get one', 'bundle-boss' ) ) );
	return (string) ( $words[ bundle_boss_offer_kind( $o ) ] ?? __( 'Offer', 'bundle-boss' ) );
}

/** The kind the list names and filters an offer by: its type, or one Pro names more closely (free gifts by spend). */
function bundle_boss_offer_kind( array $o ): string {
	return (string) apply_filters( 'bundle_boss_offer_kind', (string) ( $o['type'] ?? '' ), $o );
}

/** Where the offer stands: [ key, words ]. */
function bundle_boss_offer_status( array $o ): array {
	$now = time();
	if ( empty( $o['on'] ) ) {
		return array( 'paused', __( 'Paused', 'bundle-boss' ) );
	}
	if ( ! in_array( $o['type'], bundle_boss_offer_types(), true ) || ! in_array( $o['reward'], bundle_boss_offer_rewards(), true ) || ! bundle_boss_offer_honoured( $o ) ) {
		return array( 'paused', __( 'Not running', 'bundle-boss' ) ); // a kind, or a setting, this build does not carry out
	}
	if ( ! bundle_boss_offer_items_published( $o ) ) {
		return array( 'paused', __( 'Not running', 'bundle-boss' ) ); // its product or free item is a draft, private or in the Trash: the cart never runs it
	}
	if ( $o['end'] && $now >= (int) $o['end'] ) {
		return array( 'ended', __( 'Ended', 'bundle-boss' ) );
	}
	if ( $o['stop_after'] && ! empty( $o['id'] ) && (int) get_post_meta( (int) $o['id'], '_bb_offer_uses', true ) >= (int) $o['stop_after'] ) {
		return array( 'ended', __( 'Ended', 'bundle-boss' ) );
	}
	if ( $o['start'] && $now < (int) $o['start'] ) {
		/* translators: %s: a date, like "1 Nov" */
		return array( 'starts', sprintf( __( 'Starts %s', 'bundle-boss' ), wp_date( 'j M', (int) $o['start'] ) ) );
	}
	return array( 'active', __( 'Running', 'bundle-boss' ) );
}

/** The offer's product and free item are on sale (published), as the cart needs them. */
function bundle_boss_offer_items_published( array $o ): bool {
	foreach ( array( (int) ( $o['product'] ?? 0 ), bundle_boss_offer_gift_id( $o ) ) as $pid ) {
		if ( ! $pid ) {
			continue; // shop-wide: no one product
		}
		$p = wc_get_product( $pid );
		if ( ! $p || 'publish' !== get_post_status( $p->get_parent_id() ?: $p->get_id() ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Listed in the Offers list. A product's own offer goes with its product: gone
 * with a deleted product, and out of the list while the product is in the
 * Trash (it read "Running" there, and its link opened WordPress's "in the
 * Trash" page). Restored, it is back. Shop-wide offers are listed only where
 * they can run.
 */
function bundle_boss_offer_listable( array $o ): bool {
	if ( 'shop' === ( $o['scope'] ?? '' ) ) {
		return (bool) has_filter( 'bundle_boss_offer_covers' );
	}
	$pid = (int) ( $o['product'] ?? 0 );
	return $pid && wc_get_product( $pid ) && 'trash' !== get_post_status( $pid );
}

/** Every offer, newest first. */
function bundle_boss_offers_all(): array {
	$out = array();
	$ids = get_posts(
		array(
			'post_type'        => 'bb_offer',
			'post_status'      => 'publish',
			'numberposts'      => 500,
			'fields'           => 'ids',
			'no_found_rows'    => true,
		)
	);
	foreach ( $ids as $id ) {
		$o = bundle_boss_offer_get( (int) $id );
		if ( $o && bundle_boss_offer_listable( $o ) ) {
			$out[] = $o;
		}
	}
	return $out;
}

/** One row of the list: [ offer, type, on, on-note, status key, status words, switch on?, edit url, offer id ]. */
function bundle_boss_offer_row( array $o ): array {
	$st = bundle_boss_offer_status( $o );
	if ( 'product' === $o['scope'] ) {
		$p    = wc_get_product( (int) $o['product'] );
		$name = $p ? bundle_boss_offer_plain( $p->get_name() ) : '';
		$edit = $p ? (string) get_edit_post_link( $p->get_id(), 'raw' ) : '';
		$edit = '' !== $edit ? $edit . '#bb-offer-panel' : ''; // opens the BundleBoss tab, where the offer is
		$on   = $name;
		$note = __( 'Set on the product', 'bundle-boss' );
		$what = '' !== $o['name'] ? $o['name'] : $name . ': ' . bundle_boss_offer_label( $o );
	} else {
		$edit = (string) apply_filters( 'bundle_boss_offer_edit_url', '', $o );
		$on   = (string) apply_filters( 'bundle_boss_offer_on_words', '', $o );
		$note = __( 'Set here', 'bundle-boss' );
		$what = '' !== $o['name'] ? $o['name'] : bundle_boss_offer_label( $o );
	}
	return array(
		'what'   => $what,
		'type'   => bundle_boss_offer_type_words( $o ),
		'on'     => $on,
		'note'   => $note,
		'st'     => $st[0],
		'status' => $st[1],
		'switch' => ! empty( $o['on'] ),
		'edit'   => $edit,
		'id'     => (int) $o['id'],
	);
}

add_action( 'wp_ajax_bundle_boss_offer_toggle', 'bundle_boss_offer_ajax_toggle' );

/** The list's switch: pause or run one offer, and say its new status. */
function bundle_boss_offer_ajax_toggle() {
	check_ajax_referer( 'bundle_boss_offer_toggle', 'nonce' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'bundle-boss' ) ), 403 );
	}
	$id = absint( $_POST['offer'] ?? 0 );
	$o  = bundle_boss_offer_get( $id );
	if ( ! $o ) {
		wp_send_json_error( array( 'message' => __( 'That offer is gone. Reload the page.', 'bundle-boss' ) ), 404 );
	}
	$o['on'] = '1' === sanitize_text_field( wp_unslash( $_POST['on'] ?? '' ) );
	bundle_boss_offer_save( $o, $id );
	$o  = bundle_boss_offer_get( $id );
	$st = bundle_boss_offer_status( $o );
	wp_send_json_success( array( 'on' => ! empty( $o['on'] ), 'st' => $st[0], 'status' => $st[1] ) );
}

add_action( 'wp_ajax_bundle_boss_offer_badges', 'bundle_boss_offer_ajax_badges' );

/** The badge switch: on or off for the whole shop, saved as it is pressed. */
function bundle_boss_offer_ajax_badges() {
	check_ajax_referer( 'bundle_boss_offer_toggle', 'nonce' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'bundle-boss' ) ), 403 );
	}
	$on = '1' === sanitize_text_field( wp_unslash( $_POST['on'] ?? '' ) );
	update_option( 'bundle_boss_offer_badges', $on ? 'yes' : 'no' );
	wp_send_json_success( array( 'on' => $on, 'status' => $on ? __( 'On', 'bundle-boss' ) : __( 'Off', 'bundle-boss' ) ) );
}

add_action( 'bundle_boss_page_tab_offers', 'bundle_boss_render_offers_tab' );

function bundle_boss_render_offers_tab() {
	/**
	 * Draw another screen in the tab instead of the list (Pro: the offer
	 * editor). Return true when drawn.
	 */
	if ( apply_filters( 'bundle_boss_offers_screen', false ) ) {
		return;
	}
	$badges = bundle_boss_offer_badges_on();
	?>
	<div class="bb-offers-head">
		<h2 class="bb-offers-h"><?php esc_html_e( 'Offers', 'bundle-boss' ); ?></h2>
		<?php do_action( 'bundle_boss_offers_head_actions' ); ?>
	</div>
	<?php if ( get_transient( 'bundle_boss_offer_deleted_' . get_current_user_id() ) ) : ?>
		<?php delete_transient( 'bundle_boss_offer_deleted_' . get_current_user_id() ); ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Offer deleted.', 'bundle-boss' ); ?></p></div>
	<?php endif; ?>

	<?php
	// The list is built only when the Offers tab is the one open. Opened from
	// another tab, it is fetched the first time the tab is shown: a shop with
	// hundreds of offers does not pay for them on every BundleBoss page load.
	if ( 'offers' === bundle_boss_page_tab() ) {
		bundle_boss_offers_block( bundle_boss_offers_view( bundle_boss_offers_request() ) );
	} else {
		echo '<div id="bb-offers-block" data-bb-offers-lazy="' . esc_url( bundle_boss_page_tab_url( 'offers' ) ) . '"><p class="bb-offers-loading">' . esc_html__( 'Loading offers…', 'bundle-boss' ) . '</p></div>';
	}
	?>

	<div class="bb-qrow bb-qrow--page bb-offers-badges<?php echo $badges ? ' is-on' : ''; ?>">
		<span class="bb-qrow-icon" aria-hidden="true">🏷️</span>
		<span class="bb-qrow-body">
			<span class="bb-qrow-name"><?php esc_html_e( 'Offer badge on shop pages', 'bundle-boss' ); ?></span>
			<span class="bb-qrow-desc"><?php esc_html_e( 'Only on products in a running offer, naming the offer.', 'bundle-boss' ); ?></span>
		</span>
		<span class="bb-qrow-actions">
			<button type="button" class="bb-offer-switch" role="switch" aria-checked="<?php echo $badges ? 'true' : 'false'; ?>" data-setting="badges" aria-label="<?php esc_attr_e( 'Offer badge on shop pages', 'bundle-boss' ); ?>">
				<span class="bb-offer-switch-track" aria-hidden="true"></span>
				<span class="bb-offer-switch-lab" data-on="<?php esc_attr_e( 'On', 'bundle-boss' ); ?>" data-off="<?php esc_attr_e( 'Off', 'bundle-boss' ); ?>"><?php echo $badges ? esc_html__( 'On', 'bundle-boss' ) : esc_html__( 'Off', 'bundle-boss' ); ?></span>
			</button>
		</span>
	</div>
	<p class="bb-offers-live screen-reader-text" aria-live="polite" data-nonce="<?php echo esc_attr( wp_create_nonce( 'bundle_boss_offer_toggle' ) ); ?>"></p>
	<?php
	bundle_boss_offers_list_script();
}

/** The list itself (or "No offers yet"), in the block the script swaps in place. */
function bundle_boss_offers_block( array $v ): void {
	echo '<div id="bb-offers-block">';
	if ( ! $v['any'] && ! $v['bundles'] && '' === $v['s'] ) {
		echo '<div class="bb-offers-empty"><b>' . esc_html__( 'No offers yet', 'bundle-boss' ) . '</b><span>' . esc_html__( 'Set an offer on any product, in its BundleBoss tab.', 'bundle-boss' ) . '</span></div>';
	} else {
		bundle_boss_offers_pane( $v );
	}
	echo '</div>';
}

/**
 * The list alone, as asked for (search, filters, page): what the script swaps
 * in when a filter changes or the tab is first opened, instead of fetching the
 * whole admin page again.
 */
add_action( 'wp_ajax_bundle_boss_offers_pane', 'bundle_boss_offers_ajax_pane' );

function bundle_boss_offers_ajax_pane() {
	check_ajax_referer( 'bundle_boss_offer_toggle', 'nonce' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( '', 403 );
	}
	bundle_boss_offers_block( bundle_boss_offers_view( bundle_boss_offers_request() ) );
	wp_die();
}

/** The list's script: switches, search, filters, pages, bulk and row actions, all in place. */
function bundle_boss_offers_list_script() {
	?>
	<script>
	( function () {
		var live = document.querySelector( '.bb-offers-live' );
		if ( ! live ) { return; }
		var nonce = live.getAttribute( 'data-nonce' );
		function pane() { return document.getElementById( 'bb-offers-pane' ); }
		function post( data ) {
			data.nonce = nonce;
			var body = new URLSearchParams();
			Object.keys( data ).forEach( function ( k ) {
				[].concat( data[ k ] ).forEach( function ( v ) { body.append( Array.isArray( data[ k ] ) ? k + '[]' : k, v ); } );
			} );
			return fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) { return r.json(); } );
		}
		// The list alone for a page address: its search, filters and page, from the list's own endpoint.
		function paneUrl( url ) {
			var u = new URL( url, window.location.href ), q = new URLSearchParams();
			u.searchParams.forEach( function ( v, k ) { if ( 'page' !== k && 'tab' !== k ) { q.set( k, v ); } } );
			q.set( 'action', 'bundle_boss_offers_pane' );
			q.set( 'nonce', nonce );
			return ajaxurl + '?' + q.toString();
		}
		// Swap the list for the one at url: same page, same scroll, the address follows.
		var seq = 0;
		function narrow( url, say, quiet ) {
			var block = document.getElementById( 'bb-offers-block' ); if ( ! block ) { return; }
			var mine = ++seq, y = window.scrollY;
			var fo = document.activeElement, keep = fo && fo.getAttribute( 'data-offer' ) ? '[data-offer="' + fo.getAttribute( 'data-offer' ) + '"]' : ( fo && fo.matches && fo.matches( '[data-bb-offers-search]' ) ? '[data-bb-offers-search]' : null );
			var p = pane(); if ( p ) { p.classList.add( 'is-busy' ); }
			fetch( paneUrl( url ), { credentials: 'same-origin' } ).then( function ( r ) { return r.text(); } ).then( function ( html ) {
				if ( mine !== seq ) { return; }
				var doc = new DOMParser().parseFromString( html, 'text/html' );
				var next = doc.getElementById( 'bb-offers-block' );
				if ( ! next ) { window.location.href = url; return; }
				block.replaceWith( next );
				var np = pane();
				if ( keep && next.querySelector( keep ) ) { next.querySelector( keep ).focus(); }
				if ( ! quiet ) { history.replaceState( history.state, '', ( np && np.getAttribute( 'data-url' ) ) || url ); }
				window.scrollTo( 0, y );
				var c = next.querySelector( '.bb-offers-count' );
				if ( ! quiet || say ) { live.textContent = ( say ? say + ' ' : '' ) + ( c ? c.textContent : '' ); }
			} ).catch( function () { window.location.href = url; } );
		}
		// Opened from another tab: the list is fetched the first time the tab is shown.
		function lazy() {
			var block = document.getElementById( 'bb-offers-block' );
			var url = block && block.getAttribute( 'data-bb-offers-lazy' );
			if ( url && ! block.closest( '[hidden]' ) ) { block.removeAttribute( 'data-bb-offers-lazy' ); narrow( url, '', true ); }
		}
		document.addEventListener( 'bundle_boss:tab_shown', lazy );
		lazy();
		function refresh( say ) { var p = pane(); if ( p ) { narrow( p.getAttribute( 'data-url' ), say ); } }
		function picked() { var p = pane(); return p ? [].map.call( p.querySelectorAll( '[data-bb-offers-pick]:checked' ), function ( c ) { return c.value; } ) : []; }
		function syncBulk() {
			var p = pane(); if ( ! p ) { return; }
			var ids = picked(), all = p.querySelector( '[data-bb-offers-all]' ), acts = p.querySelector( '[data-bb-offers-acts]' ), lab = p.querySelector( '[data-bb-offers-picked]' );
			var boxes = p.querySelectorAll( '[data-bb-offers-pick]' );
			if ( all ) { all.checked = ids.length > 0 && ids.length === boxes.length; all.indeterminate = ids.length > 0 && ids.length < boxes.length; }
			if ( acts ) { acts.hidden = ! ids.length; }
			if ( lab ) { lab.textContent = ids.length ? <?php /* translators: %d: how many offers are ticked */ echo wp_json_encode( __( '%d selected', 'bundle-boss' ) ); ?>.replace( '%d', ids.length ) : <?php echo wp_json_encode( __( 'Select', 'bundle-boss' ) ); ?>; }
		}
		function closeMenus( except ) {
			document.querySelectorAll( '.bb-offers-pop:not([hidden])' ).forEach( function ( m ) {
				if ( m !== except ) { m.hidden = true; var b = m.parentNode.querySelector( '.bb-offers-more' ); if ( b ) { b.setAttribute( 'aria-expanded', 'false' ); } }
			} );
		}
		function act( ids, todo ) {
			post( { action: 'bundle_boss_offers_do', 'do': todo, offers: ids } ).then( function ( r ) {
				if ( ! r || ! r.success ) { live.textContent = ( r && r.data && r.data.message ) || ''; return; }
				refresh( r.data.say );
			} );
		}
		document.addEventListener( 'click', function ( e ) {
			var nav = e.target.closest( '#bb-offers-pane [data-bb-offers-nav], #bb-offers-pane [data-bb-offers-pages] a' );
			if ( nav && ! e.metaKey && ! e.ctrlKey && ! e.shiftKey ) { e.preventDefault(); narrow( nav.href ); return; }
			var more = e.target.closest( '.bb-offers-more' );
			if ( more ) {
				var pop = more.parentNode.querySelector( '.bb-offers-pop' );
				closeMenus( pop );
				pop.hidden = ! pop.hidden;
				more.setAttribute( 'aria-expanded', pop.hidden ? 'false' : 'true' );
				if ( ! pop.hidden ) { pop.querySelector( 'button' ).focus(); }
				return;
			}
			var item = e.target.closest( '[data-bb-do]' );
			if ( item ) {
				var id = item.closest( 'tr' ).getAttribute( 'data-offer-row' ), todo = item.getAttribute( 'data-bb-do' );
				if ( 'delete' === todo && ! item.hasAttribute( 'data-sure' ) ) {
					item.setAttribute( 'data-sure', '1' );
					item.textContent = <?php echo wp_json_encode( __( 'Press again to delete for good', 'bundle-boss' ) ); ?>;
					return;
				}
				closeMenus();
				act( [ id ], todo );
				return;
			}
			if ( ! e.target.closest( '.bb-offers-menu' ) ) { closeMenus(); }
			var bulk = e.target.closest( '[data-bb-bulk]' );
			if ( bulk ) {
				var todo2 = bulk.getAttribute( 'data-bb-bulk' ), ids = picked();
				if ( ! ids.length ) { return; }
				if ( 'delete' === todo2 ) {
					var p = pane(), sure = p.querySelector( '[data-bb-offers-sure]' );
					sure.querySelector( '[data-bb-offers-sure-say]' ).textContent = <?php /* translators: %d: how many offers will be deleted */ echo wp_json_encode( __( 'Delete %d offers for good?', 'bundle-boss' ) ); ?>.replace( '%d', ids.length );
					sure.hidden = false;
					p.querySelector( '[data-bb-offers-acts]' ).hidden = true;
					sure.querySelector( '[data-bb-sure="no"]' ).focus();
					return;
				}
				act( ids, todo2 );
				return;
			}
			var s = e.target.closest( '[data-bb-sure]' );
			if ( s ) {
				if ( 'yes' === s.getAttribute( 'data-bb-sure' ) ) { act( picked(), 'delete' ); }
				else { s.closest( '[data-bb-offers-sure]' ).hidden = true; syncBulk(); }
				return;
			}
			var b = e.target.closest( '.bb-offer-switch' );
			if ( ! b || b.disabled ) { return; }
			var on = 'true' !== b.getAttribute( 'aria-checked' );
			var badges = 'badges' === b.getAttribute( 'data-setting' );
			b.disabled = true;
			post( { action: badges ? 'bundle_boss_offer_badges' : 'bundle_boss_offer_toggle', offer: b.getAttribute( 'data-offer' ) || '', on: on ? '1' : '0' } ).then( function ( r ) {
				b.disabled = false;
				if ( ! r || ! r.success ) { live.textContent = ( r && r.data && r.data.message ) || ''; return; }
				b.setAttribute( 'aria-checked', r.data.on ? 'true' : 'false' );
				var lab = b.querySelector( '.bb-offer-switch-lab' );
				lab.textContent = lab.getAttribute( r.data.on ? 'data-on' : 'data-off' );
				if ( badges ) {
					b.closest( '.bb-qrow' ).classList.toggle( 'is-on', !! r.data.on );
					live.textContent = b.getAttribute( 'aria-label' ) + ': ' + r.data.status;
				} else {
					var st = b.closest( 'tr' ).querySelector( '.bb-offer-st' );
					st.className = 'bb-offer-st is-' + r.data.st;
					st.textContent = r.data.status;
					refresh( b.getAttribute( 'aria-label' ) + ': ' + r.data.status + '.' );
				}
			} ).catch( function () { b.disabled = false; } );
		} );
		function formUrl( f ) {
			var u = new URL( f.getAttribute( 'action' ), window.location.href );
			new FormData( f ).forEach( function ( v, k ) { if ( v ) { u.searchParams.set( k, v ); } } );
			return u.href;
		}
		document.addEventListener( 'change', function ( e ) {
			if ( e.target.matches( '[data-bb-offers-all]' ) ) {
				pane().querySelectorAll( '[data-bb-offers-pick]' ).forEach( function ( c ) { c.checked = e.target.checked; } );
				syncBulk();
			} else if ( e.target.matches( '[data-bb-offers-pick]' ) ) {
				syncBulk();
			} else if ( e.target.matches( '[data-bb-offers-type]' ) ) {
				narrow( formUrl( e.target.form ) );
			}
		} );
		document.addEventListener( 'submit', function ( e ) {
			var f = e.target.closest( '[data-bb-offers-form]' );
			if ( ! f ) { return; }
			e.preventDefault();
			narrow( formUrl( f ) );
		} );
		// Typing narrows the rows on this page at once; Enter asks the whole list.
		document.addEventListener( 'input', function ( e ) {
			if ( ! e.target.matches( '[data-bb-offers-search]' ) ) { return; }
			var p = pane(), q = e.target.value.trim().toLowerCase(), words = q.split( /\s+/ ).filter( Boolean ), shown = 0;
			p.querySelectorAll( 'tr[data-search]' ).forEach( function ( tr ) {
				var t = tr.getAttribute( 'data-search' ) || '', hit = words.every( function ( w ) { return t.indexOf( w ) > -1; } );
				tr.hidden = ! hit;
				if ( hit && tr.hasAttribute( 'data-offer-row' ) ) { shown++; }
			} );
			var hint = p.querySelector( '[data-bb-offers-hint]' ), none = p.querySelector( '[data-bb-offers-none]' );
			if ( hint ) { hint.hidden = ! q; }
			if ( none ) { none.hidden = ! q || shown > 0; }
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' !== e.key ) { return; }
			var open = document.querySelector( '.bb-offers-pop:not([hidden])' );
			if ( open ) { var b = open.parentNode.querySelector( '.bb-offers-more' ); closeMenus(); if ( b ) { b.focus(); } }
		} );
	} )();
	</script>
	<?php
}
