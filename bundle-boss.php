<?php
/**
 * Plugin Name: BundleBoss - Product Bundles, Mix and Match & Build a Box for WooCommerce
 * Plugin URI:  https://bossmage.com/bundleboss/
 * Description: Flexible WooCommerce product bundles. The admin fixes the products and quantities, and customers configure each unit independently.
 * Version:     6.12.5
 * Author:      Stefanos Konstantinou
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bundle-boss
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * WC requires at least: 8.0
 * WC tested up to: 11.3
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

	define( 'BUNDLE_BOSS_VERSION', '6.12.5' );
	define( 'BUNDLE_BOSS_PATH', plugin_dir_path( __FILE__ ) );
	define( 'BUNDLE_BOSS_URL', plugin_dir_url( __FILE__ ) );
	define( 'BUNDLE_BOSS_FILE', __FILE__ );

	// First, so a shopper's add to cart answers from inside its own output
	// buffer: text other plugins print later in the request cannot spoil the
	// JSON (see the file).
	require BUNDLE_BOSS_PATH . 'includes/ajax-output.php';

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

	/** Whether our own /languages folder carries a translation for this locale. */
	function bundle_boss_ships_locale( string $locale ): bool {
		$base = BUNDLE_BOSS_PATH . 'languages/bundle-boss-' . $locale;
		return '' !== $locale && ( is_readable( $base . '.mo' ) || is_readable( $base . '.l10n.php' ) );
	}

	/**
	 * The folder WordPress loads our text domain from (lang_dir_for_domain):
	 * our own /languages for a locale we ship, whatever a language pack holds.
	 *
	 * @param string|false $path   The folder WordPress chose, or false.
	 * @param string       $domain Text domain.
	 * @param string       $locale Locale.
	 * @return string|false
	 */
	function bundle_boss_own_translations_dir( $path, $domain, $locale ) {
		if ( 'bundle-boss' !== $domain || ! bundle_boss_ships_locale( (string) $locale ) ) {
			return $path;
		}
		return BUNDLE_BOSS_PATH . 'languages/';
	}

	/**
	 * The file WordPress loads (load_textdomain_mofile): when it reaches for a
	 * language pack's file in a locale we ship, ours loads instead.
	 *
	 * @param string $mofile Path to the .mo file WordPress is loading.
	 * @param string $domain Text domain.
	 * @return string
	 */
	function bundle_boss_own_translations_mofile( $mofile, $domain ) {
		if ( 'bundle-boss' !== $domain || ! is_string( $mofile ) ) {
			return $mofile;
		}
		$name = basename( $mofile, '.mo' );
		if ( wp_normalize_path( dirname( $mofile ) ) !== wp_normalize_path( WP_LANG_DIR . '/plugins' ) || ! str_starts_with( $name, 'bundle-boss-' ) ) {
			return $mofile;
		}
		$locale = substr( $name, strlen( 'bundle-boss-' ) );
		return bundle_boss_ships_locale( $locale ) ? BUNDLE_BOSS_PATH . 'languages/' . $name . '.mo' : $mofile;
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

	/**
	 * Without WooCommerce: what is missing and the one step that fixes it,
	 * for someone who can take it. Installed but off: Activate WooCommerce.
	 * Not installed: Install WooCommerce. Shown to anyone who can manage
	 * plugins, never on the front of the shop.
	 */
	function bundle_boss_needs_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( isset( $_GET['page'] ) && 'bundle-boss' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is, nothing acted on.
			return; // The page below says it already.
		}
		echo '<div class="notice notice-warning">' . bundle_boss_needs_woocommerce_html() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}

	/**
	 * BundleBoss's own address still answers without WooCommerce. Freemius's
	 * "Complete activation" link, a bookmark or an old tab all lead to
	 * admin.php?page=bundle-boss; with no page there WordPress said "Sorry, you
	 * are not allowed to access this page". A page outside the menu now says
	 * what is missing instead.
	 */
	function bundle_boss_needs_woocommerce_menu() {
		$hook = add_submenu_page(
			'',
			'BundleBoss',
			'BundleBoss',
			'activate_plugins',
			'bundle-boss',
			function () {
				echo '<div class="wrap"><h1>BundleBoss</h1>' . bundle_boss_needs_woocommerce_html() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			}
		);
		// A page outside the menu gets no title of its own: the tab read "‹ Site".
		add_action(
			'load-' . $hook,
			function () {
				$GLOBALS['title'] = 'BundleBoss'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the admin header reads it.
			}
		);
	}

	/**
	 * The sentence and its button, escaped.
	 *
	 * @return string
	 */
	function bundle_boss_needs_woocommerce_html() {
		$file = 'woocommerce/woocommerce.php';
		$link = '';
		if ( file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
			$link = sprintf(
				'<a class="button button-primary" href="%s">%s</a>',
				esc_url( wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file ) ),
				esc_html__( 'Activate WooCommerce', 'bundle-boss' )
			);
		} elseif ( current_user_can( 'install_plugins' ) ) {
			$link = sprintf(
				'<a class="button button-primary" href="%s">%s</a>',
				esc_url( wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=woocommerce' ), 'install-plugin_woocommerce' ) ),
				esc_html__( 'Install WooCommerce', 'bundle-boss' )
			);
		}
		return '<p>' . esc_html__( 'BundleBoss works inside WooCommerce, so it needs WooCommerce installed and active.', 'bundle-boss' ) . '</p>'
			. ( '' !== $link ? '<p>' . $link . '</p>' : '' );
	}

	function bundle_boss_init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', 'bundle_boss_needs_woocommerce_notice' );
			add_action( 'admin_menu', 'bundle_boss_needs_woocommerce_menu' );
			return;
		}

		// Translations: our own file under /languages loads for every locale it
		// carries. WordPress prefers a wp.org language pack (WP_LANG_DIR wins),
		// but a pack holds only the strings of the build hosted there, so letting
		// it win would turn every other string in that locale back into English.
		// A locale we do not ship still gets the pack. Registered on init, not
		// earlier: WP 6.7 flags any translation loaded before init as too early.
		add_action(
			'init',
			function () {
				load_plugin_textdomain( 'bundle-boss', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
			}
		);
		// WordPress 6.7 and later load translations just in time, from the
		// folder this filter names.
		add_filter( 'lang_dir_for_domain', 'bundle_boss_own_translations_dir', 10, 3 );
		// WordPress 6.4 to 6.6: load_plugin_textdomain() loads the pack itself
		// before any folder is asked for, so the pack's file is swapped for ours
		// at the load.
		add_filter( 'load_textdomain_mofile', 'bundle_boss_own_translations_mofile', 10, 2 );

		require BUNDLE_BOSS_PATH . 'includes/class-bundle-boss-product-bundle.php';
		require BUNDLE_BOSS_PATH . 'includes/product-type.php';
		require BUNDLE_BOSS_PATH . 'includes/multilingual.php';
		require BUNDLE_BOSS_PATH . 'includes/admin.php';
		// A fixed price over a count the shopper chooses: told, never changed.
		require BUNDLE_BOSS_PATH . 'includes/fixed-range.php';
		require BUNDLE_BOSS_PATH . 'includes/bundle-wizard.php';
		// The unified bundle preview panel: Draft (unsaved form state, via the
		// wizard's draft-less apply+render engine) and Last saved, one metabox.
		require BUNDLE_BOSS_PATH . 'includes/editor-preview.php';
		require BUNDLE_BOSS_PATH . 'includes/onboarding.php';
		// The "Your first bundle" checklist on the landing (needs onboarding.php's
		// bundle probe; its storefront and checkout flags load on every request).
		require BUNDLE_BOSS_PATH . 'includes/first-run.php';
		// BundleBoss's own plumbing (pricing, variation maths, swatches), all
		// free. Loaded here at plugins_loaded prio 20, AFTER any old
		// engine-shipping AddOnBoss would have booted its engine copy at prio 5,
		// so the function_exists guards inside can stand these copies down
		// instead of the unguarded engine fataling on a redeclare.
		require BUNDLE_BOSS_PATH . 'includes/pricing.php';
		// A bundle's prices under a currency plugin's page-cache mode.
		require BUNDLE_BOSS_PATH . 'includes/page-cache-prices.php';
		require BUNDLE_BOSS_PATH . 'includes/coupons.php';
		require BUNDLE_BOSS_PATH . 'includes/variations.php';
		require BUNDLE_BOSS_PATH . 'includes/swatches.php';
		// The house contract for product choices. Free, and inert until another
		// plugin answers it - see includes/unit-choices.php for why it lives here
		// rather than in a shared tree.
		require BUNDLE_BOSS_PATH . 'includes/unit-choices.php';
		require BUNDLE_BOSS_PATH . 'includes/buildable.php';
		require BUNDLE_BOSS_PATH . 'includes/frontend.php';
		require BUNDLE_BOSS_PATH . 'includes/cart.php';
		require BUNDLE_BOSS_PATH . 'includes/after-add.php';
		// Frequently bought together: the block on a product page, free. Its
		// cart row is Pro (includes/builder/fbt-cart__premium_only.php).
		require BUNDLE_BOSS_PATH . 'includes/fbt.php';
		// Buy one, get one set on a product: the same-product offer is free; the
		// other types are Pro (includes/builder/offers__premium_only.php).
		require BUNDLE_BOSS_PATH . 'includes/offers.php';
		// Order again works an offer and a bought-together price out from today.
		require BUNDLE_BOSS_PATH . 'includes/offers-reorder.php';
		require BUNDLE_BOSS_PATH . 'includes/blocks.php';
		require BUNDLE_BOSS_PATH . 'includes/compatibility.php';
		require BUNDLE_BOSS_PATH . 'includes/orders.php';
		// Itemise on the order: free since 6.8.5. A stock system or ERP that reads
		// one order line per product (with its EAN) cannot take a bundle as one line.
		require BUNDLE_BOSS_PATH . 'includes/itemise-order.php';
		require BUNDLE_BOSS_PATH . 'includes/downloads.php';
		require BUNDLE_BOSS_PATH . 'includes/export.php';
		require BUNDLE_BOSS_PATH . 'includes/bossmage-family-menu.php';
		require BUNDLE_BOSS_PATH . 'includes/admin-menu.php';
		require BUNDLE_BOSS_PATH . 'includes/tools-page.php';
		require BUNDLE_BOSS_PATH . 'includes/whats-new.php';
		require BUNDLE_BOSS_PATH . 'includes/upgrades.php';
		require BUNDLE_BOSS_PATH . 'includes/fbt-settings.php';
		require BUNDLE_BOSS_PATH . 'includes/offers-list.php';
		require BUNDLE_BOSS_PATH . 'includes/review-prompt.php';

		// The Builder module (choice slots) — Pro. The directory is absent
		// in the free build (Freemius strips it); presence + plan are both
		// checked inside builder.php via bundle_boss_builder_enabled().
		if ( bundle_boss_premium_code_present() ) {
			require BUNDLE_BOSS_PATH . 'includes/builder/builder__premium_only.php';
		}
	}
}
