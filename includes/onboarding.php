<?php
/**
 * Onboarding: first-bundle pointer tour.
 *
 * A WordPress-pointer tour that walks a new merchant from the products
 * list through creating, pricing and publishing their first bundle.
 *
 * Two layers decide whether the tour appears:
 *
 *  - Site level: the `bundle_boss_onboarding` option. Armed ('pending')
 *    the first time an admin screen loads after activation — but only
 *    if the site has no bundle products yet, so updates and reinstalls
 *    on a working store never see the tour. Flips to 'done' as soon as
 *    a bundle exists.
 *  - User level: WordPress's own dismissed_wp_pointers meta. Closing,
 *    skipping or finishing the tour dismisses it for that user through
 *    core's dismiss-wp-pointer endpoint; no custom AJAX.
 */

defined( 'ABSPATH' ) || exit;

const BUNDLE_BOSS_TOUR_POINTER = 'bundle_boss_tour';

/** Whether the site still qualifies for the first-bundle tour. */
function bundle_boss_onboarding_pending(): bool {
	// Escape hatch for support ("re-run the tour") and dev preview.
	$forced = apply_filters( 'bundle_boss_show_tour', null );
	if ( null !== $forced ) {
		return (bool) $forced;
	}

	$state = get_option( 'bundle_boss_onboarding' );

	if ( 'done' === $state ) {
		return false;
	}

	// Unarmed or pending: pointless (and self-healing) once any bundle
	// exists — manual creation, import and demo seeds all count.
	if ( bundle_boss_site_has_bundle() ) {
		update_option( 'bundle_boss_onboarding', 'done' );
		return false;
	}

	if ( ! $state ) {
		update_option( 'bundle_boss_onboarding', 'pending' );
	}

	return true;
}

/** Cheapest possible "does any bundle product exist" probe. */
function bundle_boss_site_has_bundle(): bool {
	$found = get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- single-row existence probe on admin screens only.
				array(
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => 'bundle',
				),
			),
		)
	);
	return ! empty( $found );
}

add_action( 'admin_enqueue_scripts', 'bundle_boss_onboarding_enqueue' );

function bundle_boss_onboarding_enqueue( $hook ) {
	// The tour only lives on the products list and the product editor. Both
	// are detected via the screen, which is set by the time
	// admin_enqueue_scripts fires: the global $post is not reliable on
	// post-new.php at enqueue time, and the screen also spares reading any
	// request parameters here.
	$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$on_list   = 'edit.php' === $hook && $screen && 'edit-product' === $screen->id;
	$on_editor = $screen && 'post' === $screen->base && 'product' === (string) $screen->post_type;
	if ( ! $on_list && ! $on_editor ) {
		return;
	}

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	$dismissed = explode( ',', (string) get_user_meta( get_current_user_id(), 'dismissed_wp_pointers', true ) );
	if ( in_array( BUNDLE_BOSS_TOUR_POINTER, $dismissed, true ) ) {
		return;
	}

	if ( ! bundle_boss_onboarding_pending() ) {
		return;
	}

	wp_enqueue_style( 'wp-pointer' );
	// wp-pointer mis-computes the arrow's horizontal offset for the second and
	// later left/right-edge pointers in a sequence: it lands mid-bubble, over
	// the text, instead of on the edge pointing at the target. The vertical
	// position is computed correctly, so pin only the horizontal edge.
	wp_add_inline_style(
		'wp-pointer',
		'.bb-tour-pointer.wp-pointer-left .wp-pointer-arrow{left:0!important;right:auto!important;}' .
		'.bb-tour-pointer.wp-pointer-right .wp-pointer-arrow{left:auto!important;right:0!important;}'
	);
	wp_enqueue_script(
		'bundle-boss-onboarding',
		BUNDLE_BOSS_URL . 'js/onboarding.js',
		array( 'jquery', 'wp-pointer' ),
		bundle_boss_asset_version( 'js/onboarding.js' ),
		true
	);

	wp_localize_script(
		'bundle-boss-onboarding',
		'bundleBossTour',
		array(
			'pointerId' => BUNDLE_BOSS_TOUR_POINTER,
			'screen'    => $on_list ? 'list' : 'editor',
			// A new product starts the tour at its type. An existing product of
			// another type was opened to edit it, not to make a bundle: the
			// type step's bubble sat over its own panels (another plugin's
			// Product options among them), so there the tour waits until the
			// merchant makes it a Bundle, and picks up at its items.
			'fresh'     => 'post-new.php' === $hook ? '1' : '',
			'addNewUrl' => admin_url( 'post-new.php?post_type=product' ),
			'i18n'      => array(
				'next'   => __( 'Next', 'bundle-boss' ),
				'finish' => __( 'Got it', 'bundle-boss' ),
				'skip'   => __( 'Skip tour', 'bundle-boss' ),
				'start'  => __( 'Add a product', 'bundle-boss' ),
			),
			'steps'     => $on_list ? bundle_boss_tour_list_steps() : bundle_boss_tour_editor_steps(),
		)
	);
}

/** Single invitation pointer on the products list. */
function bundle_boss_tour_list_steps(): array {
	return array(
		array(
			'target'   => '.page-title-action',
			'position' => array(
				'edge'  => 'top',
				'align' => 'left',
			),
			'title'    => __( 'Create your first bundle', 'bundle-boss' ),
			'content'  => __( 'BundleBoss is ready. Add a new product, pick the Bundle type, and this short tour will walk you through the rest.', 'bundle-boss' ),
			'navigate' => true,
		),
	);
}

/** The four-step tour on the product editor. */
function bundle_boss_tour_editor_steps(): array {
	return array(
		array(
			'target'   => '#product-type',
			// Sit ABOVE the select: a native dropdown opens downward, so a bubble
			// below it (edge 'top') covers the options and blocks the choice.
			'position' => array(
				'edge'  => 'bottom',
				'align' => 'left',
			),
			'title'    => __( 'Pick the Bundle type', 'bundle-boss' ),
			'content'  => __( 'Choose “Bundle” here. The product data tabs below switch to bundle mode the moment you do.', 'bundle-boss' ),
			// Advancing makes no sense until the type really is bundle —
			// the next anchors are hidden before that.
			'waitFor'  => 'bundle-type',
		),
		array(
			'target'   => '.bundle_items_tab a',
			'position' => array(
				'edge'  => 'left',
				'align' => 'middle',
			),
			'title'    => __( 'Add your items', 'bundle-boss' ),
			'content'  => __( 'Bundle Items is where the bundle takes shape: search for products, set quantities, and mark items optional if shoppers may leave them out.', 'bundle-boss' ),
		),
		array(
			'target'   => '.bundle_pricing_tab a',
			'position' => array(
				'edge'  => 'left',
				'align' => 'middle',
			),
			'title'    => __( 'Decide the price', 'bundle-boss' ),
			'content'  => __( 'Bundle Pricing sets the cost: a percentage off the items added up, a set amount off, or one fixed price for the whole bundle.', 'bundle-boss' ),
		),
		array(
			'target'   => '#publish',
			'position' => array(
				'edge'  => 'right',
				'align' => 'middle',
			),
			'title'    => __( 'Publish it', 'bundle-boss' ),
			'content'  => __( 'That’s it. Publish, and your product page shows the finished bundle automatically. Every screen here has “?” tips when you need detail.', 'bundle-boss' ),
		),
	);
}
