<?php
/**
 * Plugin Name: BundleBoss - Product Bundles, Composite Products & Kit Builder for WooCommerce
 * Plugin URI:  https://getbundleboss.com
 * Description: Flexible WooCommerce product bundles. The admin fixes the products and quantities, and customers configure each unit independently.
 * Version:     4.14.0
 * Author:      Stefanos Konstantinou
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bundle-boss
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * WC requires at least: 8.0
 * WC tested up to: 10.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Single-copy guard + free->Pro handoff.
 *
 * The free build and the premium build share the same function names, so if
 * both are momentarily active the second copy would fatal with "cannot
 * redeclare". A runtime guard (an early return) is NOT enough: PHP hoists
 * top-level function declarations at COMPILE time, before any code runs, so
 * the functions are re-declared before the return could fire.
 *
 * The fix, per Freemius's integration snippet, is to keep the ENTIRE bootstrap
 * inside the else branch below. Functions declared inside a conditional are
 * not hoisted, so when a copy is already loaded we take the if branch — hand
 * this file's basename to the SDK via set_basename(), which deactivates the
 * duplicate and keeps one copy running in place — and skip the bootstrap (and
 * every declaration in it) entirely. Older free builds shipped without the
 * SDK; if it is absent we fall back to asking the user to keep one copy active.
 */
if ( function_exists( 'bundle_boss_fs' ) ) {
	if ( bundle_boss_fs() ) {
		bundle_boss_fs()->set_basename( false, __FILE__ );
	} else {
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-error"><p>';
				echo esc_html__( 'Two copies of BundleBoss are active (the free version and BundleBoss Premium). Please keep only one active: deactivate the free version on the Plugins screen. Your bundles are safe.', 'bundle-boss' );
				echo '</p></div>';
			}
		);
	}
} else {

	define( 'BUNDLE_BOSS_VERSION', '4.14.0' );
	define( 'BUNDLE_BOSS_PATH', plugin_dir_path( __FILE__ ) );
	define( 'BUNDLE_BOSS_URL', plugin_dir_url( __FILE__ ) );
	define( 'BUNDLE_BOSS_FILE', __FILE__ );

	/**
	 * Cache-busting version for enqueued assets: the plugin version in
	 * production, the file's mtime under WP_DEBUG so dev edits are picked
	 * up immediately without a version bump.
	 */
	function bundle_boss_asset_version( string $relative_path ): string {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$file  = BUNDLE_BOSS_PATH . $relative_path;
			$mtime = file_exists( $file ) ? filemtime( $file ) : 0;
			if ( $mtime ) {
				return BUNDLE_BOSS_VERSION . '.' . $mtime;
			}
		}
		return BUNDLE_BOSS_VERSION;
	}

	// Licensing (and the Freemius SDK behind it) initializes at include
	// time — the SDK expects to exist before plugins_loaded completes.
	// Everything WooCommerce-dependent keeps waiting for bundle_boss_init.
	require BUNDLE_BOSS_PATH . 'includes/licensing.php';
	bundle_boss_fs();

	// Declare WooCommerce compatibility.
	add_action(
		'before_woocommerce_init',
		function () {
			if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
			}
		}
	);

	// Boot after WooCommerce is loaded.
	add_action( 'plugins_loaded', 'bundle_boss_init', 20 );

	function bundle_boss_init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="error"><p><strong>BundleBoss</strong> requires WooCommerce to be active.</p></div>';
				}
			);
			return;
		}

		// Translations load automatically: wp.org language packs for the free build
		// under the plugin slug, so no manual load_plugin_textdomain() is needed.

		require BUNDLE_BOSS_PATH . 'includes/class-bundle-boss-product-bundle.php';
		require BUNDLE_BOSS_PATH . 'includes/product-type.php';
		require BUNDLE_BOSS_PATH . 'includes/multilingual.php';
		require BUNDLE_BOSS_PATH . 'includes/admin.php';
		require BUNDLE_BOSS_PATH . 'includes/bundle-wizard.php';
// Editor live-preview panel: built and verified, PARKED pending design thought
// (Stefanos, 2026-07-06). Re-enable by requiring includes/editor-preview.php.
// The apply/save split it introduced stays in use regardless.
		require BUNDLE_BOSS_PATH . 'includes/onboarding.php';
		require BUNDLE_BOSS_PATH . 'includes/swatches.php';
		require BUNDLE_BOSS_PATH . 'includes/frontend.php';
		require BUNDLE_BOSS_PATH . 'includes/cart.php';
		require BUNDLE_BOSS_PATH . 'includes/blocks.php';
		require BUNDLE_BOSS_PATH . 'includes/compatibility.php';
		require BUNDLE_BOSS_PATH . 'includes/orders.php';
		require BUNDLE_BOSS_PATH . 'includes/downloads.php';
		require BUNDLE_BOSS_PATH . 'includes/export.php';
		require BUNDLE_BOSS_PATH . 'includes/tools-page.php';
		require BUNDLE_BOSS_PATH . 'includes/review-prompt.php';

		// The Builder module (choice slots) — Pro. The directory is absent
		// in the free build (Freemius strips it); presence + plan are both
		// checked inside builder.php via bundle_boss_builder_enabled().
		if ( bundle_boss_premium_code_present() ) {
			require BUNDLE_BOSS_PATH . 'includes/builder/builder__premium_only.php';
		}
	}
}
