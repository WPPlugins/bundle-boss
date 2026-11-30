<?php
/**
 * Uninstall cleanup.
 *
 * Freemius owns the uninstall event (their SDK reports uninstall
 * feedback), so a root uninstall.php is not allowed in deployments —
 * the same logic runs through the SDK's after_uninstall hook instead
 * (registered in bundle_boss_fs()).
 *
 * Behaviour is unchanged: plugin-level options and transients always
 * go; store data (bundle products and their meta) is kept UNLESS the
 * merchant explicitly opted in to a full wipe — and order item meta is
 * never touched (it's part of their order history).
 */

defined( 'ABSPATH' ) || exit;

function bundle_boss_uninstall_cleanup() {
	// ---- Opt-in destructive wipe: bundle products + their meta ----
	if ( 'yes' === get_option( 'bundle_boss_delete_on_uninstall', 'no' ) ) {
		// WooCommerce isn't loaded during uninstall — work at the WP layer.
		$bundle_ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'product_type',
						'field'    => 'slug',
						'terms'    => 'bundle',
					),
				),
			)
		);

		foreach ( $bundle_ids as $bundle_id ) {
			wp_delete_post( $bundle_id, true ); // force delete; post meta goes with it
		}
	}

	// ---- Always: plugin-level options and transients ------------------
	delete_option( 'bundle_boss_component_index' );
	delete_option( 'bundle_boss_index_has_wizard_bundles' );
	delete_option( 'bundle_boss_delete_on_uninstall' );
	delete_option( 'bundle_boss_onboarding' );
	delete_option( 'bundle_boss_firstrun' );
	delete_option( 'bundle_boss_firstrun_seen' );
	delete_option( 'bundle_boss_firstrun_ordered' );
	delete_option( 'bundle_boss_swatch_meta_migrated' );
	delete_option( 'bundle_boss_hide_bundle_label' );
	delete_option( 'bundle_boss_optional_start' );

	global $wpdb;
	$like         = $wpdb->esc_like( '_transient_bundle_boss_' ) . '%';
	$like_timeout = $wpdb->esc_like( '_transient_timeout_bundle_boss_' ) . '%';
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time transient cleanup on uninstall.
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like,
			$like_timeout
		)
	);
}
