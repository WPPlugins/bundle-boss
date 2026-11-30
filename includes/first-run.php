<?php
/**
 * First run: the "Your first bundle" checklist on the BundleBoss landing.
 *
 * A new install lands on BundleBoss / Tools, which leads with backup, import
 * and appearance settings: nothing on it says how to make a first bundle
 * (GitHub #95). This card does, in the same shape as AddOnBoss's
 * first-product checklist, so the two plugins greet a new shop alike:
 *
 *   1. Make your first bundle  - ticks when any bundle product exists
 *   2. See it on your shop     - ticks on the first storefront render
 *   3. Place a test order      - ticks when an order line is a bundle
 *
 * Step 1 reads the store directly, so it self-heals whatever route the shop
 * took (wizard, editor, import). Steps 2 and 3 are one-time flags written at
 * the moment the thing happens, because asking "has any order ever held a
 * bundle" on every admin load would be a scan nothing should pay for.
 *
 * Only NEW stores ever see it. The first time the landing is drawn, the card
 * arms itself if the store has no bundle yet and stands down for good if it
 * already has one, so an update never drops a checklist on a working shop.
 * Dismissal is one option write and permanent. Every option is named in
 * includes/uninstall.php.
 */

defined( 'ABSPATH' ) || exit;

/** 'on' = armed for a new store, 'off' = stood down for good (dismissed, or the store already had bundles). */
const BUNDLE_BOSS_FIRSTRUN = 'bundle_boss_firstrun';

/** Step 2's flag: the id of the first bundle whose page drew its builder. */
const BUNDLE_BOSS_FIRSTRUN_SEEN = 'bundle_boss_firstrun_seen';

/** Step 3's flag: set once an order line carrying a bundle exists. */
const BUNDLE_BOSS_FIRSTRUN_ORDERED = 'bundle_boss_firstrun_ordered';

/**
 * Whether the checklist is in play for this store. The first call decides
 * once and for all: no bundle yet arms it, any bundle stands it down.
 */
function bundle_boss_firstrun_active(): bool {
	$state = get_option( BUNDLE_BOSS_FIRSTRUN );
	if ( 'on' === $state ) {
		return true;
	}
	if ( 'off' === $state ) {
		return false;
	}
	$armed = ! bundle_boss_site_has_bundle();
	update_option( BUNDLE_BOSS_FIRSTRUN, $armed ? 'on' : 'off', false );
	return $armed;
}

/** One published bundle's id, or 0 when none is live yet. */
function bundle_boss_firstrun_published_bundle_id(): int {
	$found = get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- single-row existence probe on one admin screen only.
				array(
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => 'bundle',
				),
			),
		)
	);
	return $found ? (int) $found[0] : 0;
}

/**
 * The three steps with their live state. Each carries its one next action as
 * plain words and a URL; an action that cannot be resolved yet (step 2
 * before anything is published) is simply absent until it can.
 *
 * @return array<int,array{id:string,done:bool,title:string,sub:string,act:string,url:string}>
 */
function bundle_boss_firstrun_steps(): array {
	$made_done    = bundle_boss_site_has_bundle();
	$seen_done    = (bool) get_option( BUNDLE_BOSS_FIRSTRUN_SEEN );
	$ordered_done = (bool) get_option( BUNDLE_BOSS_FIRSTRUN_ORDERED );

	$pid      = $made_done ? bundle_boss_firstrun_published_bundle_id() : 0;
	$view_url = $pid > 0 ? (string) get_permalink( $pid ) : '';

	return array(
		array(
			'id'    => 'made',
			'done'  => $made_done,
			'title' => __( 'Make your first bundle', 'bundle-boss' ),
			'sub'   => __( 'The guided set-up walks you through it: products, saving, done.', 'bundle-boss' ),
			'act'   => __( 'Create your first bundle', 'bundle-boss' ),
			'url'   => admin_url( 'admin.php?page=bundle-boss-wizard' ),
		),
		array(
			'id'    => 'seen',
			'done'  => $seen_done,
			'title' => __( 'See it on your shop', 'bundle-boss' ),
			'sub'   => '' !== $view_url || $seen_done ? '' : __( 'Once your bundle is published, its page link appears here.', 'bundle-boss' ),
			'act'   => __( 'View your bundle', 'bundle-boss' ),
			'url'   => $view_url,
		),
		array(
			'id'    => 'ordered',
			'done'  => $ordered_done,
			'title' => __( 'Place a test order', 'bundle-boss' ),
			'sub'   => __( 'Order it like a shopper would; any test payment will do.', 'bundle-boss' ),
			'act'   => __( 'Order it yourself', 'bundle-boss' ),
			'url'   => $view_url,
		),
	);
}

/**
 * The checklist card, drawn at the top of the BundleBoss landing. The first
 * open step's action is the card's one primary button.
 */
function bundle_boss_firstrun_card(): void {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! bundle_boss_firstrun_active() ) {
		return;
	}
	$steps    = bundle_boss_firstrun_steps();
	$done     = count( array_filter( array_column( $steps, 'done' ) ) );
	$all_done = count( $steps ) === $done;
	$dismiss  = wp_nonce_url( admin_url( 'admin-post.php?action=bundle_boss_dismiss_firstrun' ), 'bundle_boss_dismiss_firstrun' );

	echo '<section class="bb-toolcard bb-firstrun" data-bb-firstrun>';
	echo '<div class="bb-firstrun-head"><h2>' . esc_html__( 'Your first bundle', 'bundle-boss' ) . '</h2>';
	echo '<span class="bb-firstrun-count">' . esc_html(
		sprintf(
			/* translators: 1: steps done, 2: steps in total */
			__( '%1$d of %2$d done', 'bundle-boss' ),
			$done,
			count( $steps )
		)
	) . '</span>';
	echo '<a class="bb-firstrun-x" href="' . esc_url( $dismiss ) . '" aria-label="' . esc_attr__( 'Dismiss this guide for good', 'bundle-boss' ) . '">&#10005;</a>';
	echo '</div>';

	echo '<ol class="bb-firstrun-steps">';
	$lead = true;
	foreach ( $steps as $step ) {
		echo '<li class="bb-frstep' . ( $step['done'] ? ' is-done' : '' ) . '" data-bb-step="' . esc_attr( $step['id'] ) . '">';
		echo '<span class="bb-frtick" aria-hidden="true">' . ( $step['done'] ? '&#10003;' : '' ) . '</span>';
		echo '<span class="bb-frcopy"><span class="bb-frtitle">' . esc_html( $step['title'] ) . '</span>';
		if ( ! $step['done'] && '' !== $step['sub'] ) {
			echo '<span class="bb-frsub">' . esc_html( $step['sub'] ) . '</span>';
		}
		echo '</span>';
		if ( ! $step['done'] && '' !== $step['url'] ) {
			$external = 'made' !== $step['id'];
			echo '<a class="button bb-frnext' . ( $lead ? ' bb-cta' : '' ) . '" href="' . esc_url( $step['url'] ) . '"' . ( $external ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $step['act'] ) . '</a>';
		}
		if ( ! $step['done'] ) {
			$lead = false;
		}
		echo '</li>';
	}
	echo '</ol>';
	if ( $all_done ) {
		echo '<p class="bb-firstrun-donenote">' . esc_html__( 'All three done: your bundle is live and selling. Dismiss this guide whenever you like.', 'bundle-boss' ) . '</p>';
	}
	echo '</section>';
}

/** Dismiss for good: one option write, swept by the uninstall cleanup. */
function bundle_boss_handle_dismiss_firstrun(): void {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'bundle-boss' ) );
	}
	check_admin_referer( 'bundle_boss_dismiss_firstrun' );
	update_option( BUNDLE_BOSS_FIRSTRUN, 'off', false );
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=bundle-boss' ) );
	exit;
}
add_action( 'admin_post_bundle_boss_dismiss_firstrun', 'bundle_boss_handle_dismiss_firstrun' );

/**
 * Step 2's flag: the first time a bundle's own page draws its builder. Rides
 * the product type's add-to-cart action, which both classic and block themes
 * fire for a bundle, and writes exactly once ever.
 */
function bundle_boss_firstrun_note_render(): void {
	if ( get_option( BUNDLE_BOSS_FIRSTRUN_SEEN ) || 'on' !== get_option( BUNDLE_BOSS_FIRSTRUN ) ) {
		return;
	}
	global $product;
	if ( ! $product instanceof WC_Product || 'publish' !== get_post_status( $product->get_id() ) ) {
		return;
	}
	update_option( BUNDLE_BOSS_FIRSTRUN_SEEN, $product->get_id(), false );
}
add_action( 'woocommerce_bundle_add_to_cart', 'bundle_boss_firstrun_note_render', 5 );

/**
 * Step 3's flag: a PLACED order holding a bundle. Not the line-item hook: block
 * checkout builds a draft order (and its lines) the moment the checkout page
 * loads, so ticking there would mark "Place a test order" done for a shop that
 * only opened checkout. These two hooks fire once the order is really placed,
 * classic and block checkout respectively.
 *
 * @param int|WC_Order $order_or_id The order, or its id (classic checkout passes the id first).
 */
function bundle_boss_firstrun_note_order( $order_or_id ): void {
	if ( get_option( BUNDLE_BOSS_FIRSTRUN_ORDERED ) || 'on' !== get_option( BUNDLE_BOSS_FIRSTRUN ) ) {
		return;
	}
	$order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order( $order_or_id );
	if ( ! $order instanceof WC_Order ) {
		return;
	}
	foreach ( $order->get_items() as $item ) {
		// Written for every bundle line (orders.php), so its presence is the signal.
		if ( $item->meta_exists( '_bundle_boss_bundle_name' ) ) {
			update_option( BUNDLE_BOSS_FIRSTRUN_ORDERED, '1', false );
			return;
		}
	}
}
add_action( 'woocommerce_checkout_order_processed', 'bundle_boss_firstrun_note_order', 20, 1 );
add_action( 'woocommerce_store_api_checkout_order_processed', 'bundle_boss_firstrun_note_order', 20, 1 );
