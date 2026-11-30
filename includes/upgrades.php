<?php
/**
 * One-off fixes that stored data needs after an update. An update never runs
 * activation, so these run on load: each works in batches and marks itself
 * done, and a shop that never opens its admin is fixed by its first visitor.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'bundle_boss_run_upgrades', 30 );

function bundle_boss_run_upgrades(): void {
	// What a bundle page does after an add: set once, before anything else
	// can create a bundle on this load (includes/after-add.php).
	if ( function_exists( 'bundle_boss_upgrade_after_add_default' ) ) {
		bundle_boss_upgrade_after_add_default();
	}
	$level = (int) get_option( 'bundle_boss_upgrade_level', 0 );
	if ( $level < 1 ) {
		bundle_boss_upgrade_from_prices();
		return;
	}
	if ( $level < 2 ) {
		bundle_boss_upgrade_fee_from_prices();
		return;
	}
	if ( $level < 3 ) {
		bundle_boss_upgrade_priceless_bundles();
	}
}

/**
 * 6.11.4: a bundle with no From price still stored the price its product had
 * before (a type change, an import, a catalogue sync), and catalogue sorting
 * and the price filter read that stored figure: a live shop's empty test
 * bundle sorted as $1,399.97. Work the From price out again for every bundle
 * that stores none but has a stored price, and save, so the stored price
 * mirrors it (empty when there is still nothing to price). 50 at a time,
 * oldest first; the cursor survives between requests.
 */
function bundle_boss_upgrade_priceless_bundles(): void {
	$after = (int) get_option( 'bundle_boss_upgrade_priceless_after', 0 );
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-off, bounded, indexed read.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
			 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_type'
			 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = 'bundle'
			 INNER JOIN {$wpdb->postmeta} pr ON pr.post_id = p.ID AND pr.meta_key = '_price' AND pr.meta_value <> ''
			 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_bundle_from_price'
			 WHERE p.post_type = 'product' AND p.ID > %d AND ( m.meta_value IS NULL OR m.meta_value = '' OR m.meta_value + 0 = 0 )
			 ORDER BY p.ID ASC LIMIT 50",
			$after
		)
	);
	foreach ( $ids as $id ) {
		$bundle = wc_get_product( (int) $id );
		if ( $bundle && method_exists( $bundle, 'recalculate_from_price' ) ) {
			$bundle->recalculate_from_price();
			// save(), not only the meta: the stored price mirrors the From price.
			$bundle->save();
			wc_delete_product_transients( (int) $id );
		}
		$after = (int) $id;
	}
	if ( count( $ids ) < 50 ) {
		update_option( 'bundle_boss_upgrade_level', 3 );
		delete_option( 'bundle_boss_upgrade_priceless_after' );
		return;
	}
	update_option( 'bundle_boss_upgrade_priceless_after', $after, false );
}

/**
 * 6.6.1: a bundle whose every item can be skipped stored no From price, so its
 * shop card read "Configure to see price". Recalculate the bundles that store
 * none, 50 at a time, oldest first; the cursor survives between requests.
 */
function bundle_boss_upgrade_from_prices(): void {
	$after = (int) get_option( 'bundle_boss_upgrade_from_after', 0 );
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-off, bounded, indexed read.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
			 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_type'
			 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = 'bundle'
			 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_bundle_from_price'
			 WHERE p.post_type = 'product' AND p.ID > %d AND ( m.meta_value IS NULL OR m.meta_value = '' OR m.meta_value + 0 = 0 )
			 ORDER BY p.ID ASC LIMIT 50",
			$after
		)
	);
	foreach ( $ids as $id ) {
		$bundle = wc_get_product( (int) $id );
		if ( $bundle && method_exists( $bundle, 'recalculate_from_price' ) ) {
			$bundle->recalculate_from_price();
			$bundle->save_meta_data();
			wc_delete_product_transients( (int) $id );
		}
		$after = (int) $id;
	}
	if ( count( $ids ) < 50 ) {
		update_option( 'bundle_boss_upgrade_level', 1 );
		delete_option( 'bundle_boss_upgrade_from_after' );
		return;
	}
	update_option( 'bundle_boss_upgrade_from_after', $after, false );
}

/**
 * Next release: a From price leaves out no fee every build pays (a required
 * typed name at £2.50 on each garment). Recalculate the bundles that carry
 * any personalisation field, on a row or in the order block, 50 at a time,
 * oldest first; the cursor survives between requests.
 */
function bundle_boss_upgrade_fee_from_prices(): void {
	$after = (int) get_option( 'bundle_boss_upgrade_fees_after', 0 );
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-off, bounded, indexed read.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
			 WHERE p.post_type = 'product' AND p.ID > %d
			 AND ( ( m.meta_key = '_bundle_items' AND m.meta_value LIKE %s ) OR ( m.meta_key = '_bundle_order_addons' AND m.meta_value LIKE %s ) )
			 ORDER BY p.ID ASC LIMIT 50",
			$after,
			'%' . $wpdb->esc_like( 's:6:"addons";a:' ) . '%',
			'%' . $wpdb->esc_like( 's:3:"fee";' ) . '%'
		)
	);
	foreach ( $ids as $id ) {
		$bundle = wc_get_product( (int) $id );
		if ( $bundle && method_exists( $bundle, 'recalculate_from_price' ) ) {
			$bundle->recalculate_from_price();
			// save(), not only the meta: the native price mirrors the From price.
			$bundle->save();
			wc_delete_product_transients( (int) $id );
		}
		$after = (int) $id;
	}
	if ( count( $ids ) < 50 ) {
		update_option( 'bundle_boss_upgrade_level', 2 );
		delete_option( 'bundle_boss_upgrade_fees_after' );
		return;
	}
	update_option( 'bundle_boss_upgrade_fees_after', $after, false );
}
