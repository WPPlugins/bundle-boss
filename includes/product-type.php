<?php
defined( 'ABSPATH' ) || exit;

// Register 'bundle' as a WooCommerce product type.
add_filter(
	'product_type_selector',
	function ( $types ) {
		$types['bundle'] = __( 'Bundle', 'bundle-boss' );
		return $types;
	}
);

// Load our product class when WC instantiates a bundle product.
add_filter(
	'woocommerce_product_class',
	function ( $classname, $product_type ) {
		if ( $product_type === 'bundle' ) {
			return 'Bundle_Boss_Product_Bundle';
		}
		return $classname;
	},
	10,
	2
);

// Show bundle products on the shop/archive page.
add_filter(
	'woocommerce_product_is_visible',
	function ( $visible, $product_id ) {
		$product = wc_get_product( $product_id );
		if ( $product && $product->is_type( 'bundle' ) ) {
			return $product->get_status() === 'publish';
		}
		return $visible;
	},
	10,
	2
);

// Add bundle to the list of product types WC queries on shop/archive.
add_filter(
	'woocommerce_product_data_tabs',
	function ( $tabs ) {
		$tabs['bundle_items']      = array(
			'label'    => __( 'Bundle Items', 'bundle-boss' ),
			'target'   => 'bundle_items_data',
			'class'    => array( 'show_if_bundle', 'bundle_items_tab' ),
			'priority' => 11,
		);
		$tabs['bundle_pricing']    = array(
			'label'    => __( 'Bundle Pricing', 'bundle-boss' ),
			'target'   => 'bundle_pricing_data',
			'class'    => array( 'show_if_bundle', 'bundle_pricing_tab' ),
			'priority' => 12,
		);
		$tabs['bundle_promotions'] = array(
			'label'    => __( 'Bundle Promotions', 'bundle-boss' ),
			'target'   => 'bundle_promotions_data',
			'class'    => array( 'show_if_bundle', 'bundle_promotions_tab' ),
			'priority' => 13,
		);
		$tabs['bundle_help']       = array(
			'label'    => __( 'Help', 'bundle-boss' ),
			'target'   => 'bundle_help_data',
			'class'    => array( 'show_if_bundle', 'bundle_help_tab' ),
			'priority' => 90, // sits last, after the configuration tabs.
		);
		return $tabs;
	}
);

// Hide irrelevant core tabs when bundle type is selected.
// Shipping stays visible: physical bundles need weight/dimensions. The General
// tab is hidden because a bundle has nothing to show there (its price lives in
// Bundle Pricing); the bundle stock cap now renders in Inventory, its natural
// home, so that tab stays visible.
add_filter(
	'woocommerce_product_data_tabs',
	function ( $tabs ) {
		// "Get more options" is WooCommerce's marketplace-suggestions tab: ads
		// for other extensions (including competitors). Hide it on bundles only,
		// leaving the store-wide setting untouched.
		$hide_for_bundle = array( 'general', 'variations', 'marketplace-suggestions' );
		foreach ( $hide_for_bundle as $tab ) {
			if ( isset( $tabs[ $tab ] ) ) {
				$tabs[ $tab ]['class'][] = 'hide_if_bundle';
			}
		}
		// The bundle stock cap renders in the Inventory tab; its default
		// show_if_* classes only cover core types, so opt the tab in for bundles.
		if ( isset( $tabs['inventory'] ) ) {
			$tabs['inventory']['class'][] = 'show_if_bundle';
				// Linked Products is intentionally NOT opted in for bundles: the tab has
				// no show_if_* classes natively, so it already shows for every product
				// type, bundles included. Adding show_if_bundle makes WooCommerce treat
				// it as bundle-ONLY and hides it from simple/variable/grouped/external,
				// which breaks grouped products whose children are managed in that tab.
		}
		return $tabs;
	},
	99 // run late, after WooCommerce has registered marketplace-suggestions
);

// Hook our template into WC's per-type add-to-cart action.
add_action( 'woocommerce_bundle_add_to_cart', 'bundle_boss_template_add_to_cart' );

function bundle_boss_template_add_to_cart() {
	wc_get_template( 'single-product/add-to-cart/bundle.php' );
}

// Recalculate from-price on save + keep the component index current.
add_action(
	'woocommerce_process_product_meta_bundle',
	function ( $post_id ) {
		$product = wc_get_product( $post_id );
		if ( $product ) {
			$product->recalculate_from_price();
			$product->save();
			bundle_boss_update_component_index( $product );
		}
	}
);

// -----------------------------------------------------------------
// Component → bundle index.
// Stored as an option: [ component_product_id => [ bundle_id, ... ] ].
// Lets component-update hooks find affected bundles without loading
// every bundle in the catalogue.
// -----------------------------------------------------------------

function bundle_boss_update_component_index( Bundle_Boss_Product_Bundle $bundle ): void {
	$index     = get_option( 'bundle_boss_component_index', array() );
	$bundle_id = $bundle->get_id();

	// Remove this bundle from every component entry, then re-add.
	foreach ( $index as $pid => $bundle_ids ) {
		$index[ $pid ] = array_values( array_diff( (array) $bundle_ids, array( $bundle_id ) ) );
		if ( empty( $index[ $pid ] ) ) {
			unset( $index[ $pid ] );
		}
	}
	foreach ( $bundle->get_bundle_items() as $item ) {
		$pid = (int) ( $item['product_id'] ?? 0 );
		if ( $pid ) {
			$index[ $pid ]   = (array) ( $index[ $pid ] ?? array() );
			$index[ $pid ][] = $bundle_id;
			$index[ $pid ]   = array_values( array_unique( $index[ $pid ] ) );
		}
	}
	update_option( 'bundle_boss_component_index', $index, false );
}

/**
 * Full index rebuild — used once as a fallback when the index option
 * doesn't exist yet (e.g. right after updating the plugin).
 */
function bundle_boss_rebuild_component_index(): array {
	$index   = array();
	$bundles = wc_get_products(
		array(
			'type'   => 'bundle',
			'limit'  => -1,
			'status' => array( 'publish', 'draft' ),
		)
	);
	foreach ( $bundles as $bundle ) {
		foreach ( $bundle->get_bundle_items() as $item ) {
			$pid = (int) ( $item['product_id'] ?? 0 );
			if ( $pid ) {
				$index[ $pid ][] = $bundle->get_id();
			}
		}
	}
	foreach ( $index as $pid => $ids ) {
		$index[ $pid ] = array_values( array_unique( $ids ) );
	}
	update_option( 'bundle_boss_component_index', $index, false );
	return $index;
}

// When a component product is updated, recalculate the from-price of any
// bundle that contains it so archive pages stay current.
add_action( 'woocommerce_update_product', 'bundle_boss_recalc_from_price_on_component_update' );

function bundle_boss_recalc_from_price_on_component_update( int $product_id ): void {
	static $running = false;
	if ( $running ) {
		return;
	}
	$product = wc_get_product( $product_id );
	if ( ! $product || $product->is_type( 'bundle' ) ) {
		return; // ignore bundle saves — handled by woocommerce_process_product_meta_bundle
	}

	$index = get_option( 'bundle_boss_component_index', null );
	if ( null === $index || ! is_array( $index ) ) {
		$index = bundle_boss_rebuild_component_index();
	}

	// Variations map to their parent product in bundle items.
	$lookup_id  = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product_id;
	$bundle_ids = (array) ( $index[ $lookup_id ] ?? array() );
	if ( empty( $bundle_ids ) ) {
		return;
	}

	$running = true;
	foreach ( $bundle_ids as $bid ) {
		$bundle = wc_get_product( $bid );
		if ( $bundle && $bundle->is_type( 'bundle' ) ) {
			$bundle->recalculate_from_price();
			$bundle->save();
		}
	}
	$running = false;
}

// "Bundle" badge on shop/archive product cards.
add_action( 'woocommerce_after_shop_loop_item_title', 'bundle_boss_shop_loop_badge', 5 );

function bundle_boss_shop_loop_badge(): void {
	global $product;
	if ( $product && $product->is_type( 'bundle' ) ) {
		echo '<span class="bundle-boss-type-badge">' . esc_html__( 'Bundle', 'bundle-boss' ) . '</span>';
	}
}

// Enqueue product editor JS that shows/hides bundle tabs.
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		global $post;
		if ( ! $post || $post->post_type !== 'product' ) {
			return;
		}
		wp_enqueue_script(
			'bundle-boss-product-type',
			BUNDLE_BOSS_URL . 'js/product-type.js',
			array( 'jquery' ),
			BUNDLE_BOSS_VERSION,
			true
		);
	}
);

// -----------------------------------------------------------------
// Quick edit / bulk edit price writes. The row editors write native
// price props directly, which for a bundle desyncs them from the
// engine's pricing (found live: £19.99 charged while the API and
// catalog said £22.99 after a quick edit). For a fixed-price bundle
// the typed price becomes the fixed price — least surprise. Every
// mode then recomputes, which restores the mirrored native price.
// -----------------------------------------------------------------

add_action( 'woocommerce_product_quick_edit_save', 'bundle_boss_row_edit_price_sync' );
add_action( 'woocommerce_product_bulk_edit_save', 'bundle_boss_row_edit_price_sync' );

function bundle_boss_row_edit_price_sync( $product ) {
	if ( ! $product instanceof Bundle_Boss_Product_Bundle ) {
		return;
	}
	if ( 'fixed' === $product->get_bundle_pricing_mode() ) {
		$typed = (float) $product->get_regular_price();
		if ( $typed > 0 && abs( $typed - $product->get_bundle_fixed_price() ) > 0.001 ) {
			$product->set_bundle_fixed_price( $typed );
		}
	}
	$product->recalculate_from_price();
	$product->save();
}
