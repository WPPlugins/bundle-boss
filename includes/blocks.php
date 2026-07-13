<?php
/**
 * Cart & Checkout Blocks support.
 *
 * The server side needs no special handling: the Store API shares the
 * cart (pricing via woocommerce_before_calculate_totals), renders item
 * meta through woocommerce_get_item_data, links items through
 * woocommerce_cart_item_permalink, runs woocommerce_check_cart_items
 * for checkout revalidation and builds orders with the classic
 * create_order_line_items — all pinned by tests/Integration/StoreApiTest.
 *
 * What lives here is the part blocks can't inherit: the
 * progress-to-discount nudge, which the classic cart renders with a
 * PHP hook that block carts never fire. The tier data is exposed on
 * the Store API cart response under extensions['bundle-boss'], and a
 * small build-free script (js/blocks-cart.js) renders it into the
 * cart's ExperimentalOrderMeta slot.
 */

defined( 'ABSPATH' ) || exit;

// -----------------------------------------------------------------
// Expose tier-upsell data on the Store API cart response.
// -----------------------------------------------------------------

// woocommerce_blocks_loaded fires during plugins_loaded at priority 10
// — before this plugin boots at 20 — so by the time this file loads the
// action has usually already run. Register directly in that case.
if ( did_action( 'woocommerce_blocks_loaded' ) ) {
	bundle_boss_register_store_api_data();
} else {
	add_action( 'woocommerce_blocks_loaded', 'bundle_boss_register_store_api_data' );
}

function bundle_boss_register_store_api_data() {
	if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
		return;
	}

	woocommerce_store_api_register_endpoint_data(
		array(
			'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
			'namespace'       => 'bundle-boss',
			'data_callback'   => 'bundle_boss_store_api_cart_data',
			'schema_callback' => 'bundle_boss_store_api_cart_schema',
			'schema_type'     => ARRAY_A,
		)
	);
}

function bundle_boss_store_api_cart_data(): array {
	$upsells = array();
	foreach ( bundle_boss_tier_upsell_data() as $c ) {
		$upsells[] = array(
			'message'         => sprintf(
				/* translators: 1: quantity needed, 2: bundle name, 3: discount percentage */
				__( 'Add %1$d more %2$s to unlock %3$s%% off.', 'bundle-boss' ),
				(int) $c['needed'],
				$c['name'],
				rtrim( rtrim( number_format( (float) $c['pct'], 2 ), '0' ), '.' )
			),
			'url'             => $c['url'],
			'add_url'         => $c['add_url'],
			'percent'         => (int) $c['percent'],
			'add_label'       => __( '+ Add another like this', 'bundle-boss' ),
			'configure_label' => __( 'or configure a different one', 'bundle-boss' ),
		);
	}
	// Component-stock shortages: the block cart route runs no stock check on
	// display, so without this a bundle whose components drained after add stays
	// silent until checkout. js/blocks-cart.js renders these as a warning, to
	// match the classic cart's woocommerce_check_cart_items notices.
	$stock_warnings = function_exists( 'bundle_boss_cart_component_shortages' )
		? bundle_boss_cart_component_shortages()
		: array();

	// Frequently-bought-together offers for the cart (Pro). Empty in the free
	// build, where the function does not exist, so the block cart renders nothing.
	$fbt_offers = function_exists( 'bundle_boss_cart_fbt_offers_api' )
		? bundle_boss_cart_fbt_offers_api()
		: array();

	return array(
		'upsells'        => $upsells,
		'stock_warnings' => array_values( $stock_warnings ),
		'fbt_offers'     => $fbt_offers,
	);
}

function bundle_boss_store_api_cart_schema(): array {
	return array(
		'upsells'        => array(
			'description' => __( 'Tier-discount upsell callouts for bundles in the cart.', 'bundle-boss' ),
			'type'        => 'array',
			'readonly'    => true,
		),
		'stock_warnings' => array(
			'description' => __( 'Component-stock shortages for bundles in the cart.', 'bundle-boss' ),
			'type'        => 'array',
			'readonly'    => true,
		),
		'fbt_offers'     => array(
			'description' => __( 'Frequently-bought-together offers to show in the cart.', 'bundle-boss' ),
			'type'        => 'array',
			'readonly'    => true,
		),
	);
}

// -----------------------------------------------------------------
// Front-end assets for pages using the Cart block.
// -----------------------------------------------------------------

add_action( 'wp_enqueue_scripts', 'bundle_boss_blocks_cart_assets', 20 );

function bundle_boss_blocks_cart_assets() {
	if ( ! function_exists( 'has_block' ) || ! has_block( 'woocommerce/cart' ) ) {
		return;
	}

	wp_enqueue_script(
		'bundle-boss-blocks-cart',
		BUNDLE_BOSS_URL . 'js/blocks-cart.js',
		array( 'wp-element', 'wp-plugins', 'wc-blocks-checkout' ),
		bundle_boss_asset_version( 'js/blocks-cart.js' ),
		true
	);

	// The block cart renders our component item-data inline, separated by
	// " / " — a run-on wall for a multi-component bundle. The block row carries
	// no class we can target, so hand the script the bundle cart-item keys; it
	// tags those rows and the scoped CSS below stacks their component list.
	$bundle_keys = array();
	if ( WC()->cart ) {
		foreach ( WC()->cart->get_cart() as $key => $cart_item ) {
			if ( ! empty( $cart_item['bundle_boss'] ) ) {
				$bundle_keys[] = $key;
			}
		}
	}
	wp_localize_script(
		'bundle-boss-blocks-cart',
		'bundleBossBlockCart',
		array(
			'bundleKeys'  => $bundle_keys,
			'fbtTitle'    => __( 'Complete your order', 'bundle-boss' ),
			'fbtAddLabel' => __( 'Add', 'bundle-boss' ),
		)
	);

	wp_register_style( 'bundle-boss-blocks-cart', false, array(), BUNDLE_BOSS_VERSION );
	wp_enqueue_style( 'bundle-boss-blocks-cart' );
	wp_add_inline_style( 'bundle-boss-blocks-cart', bundle_boss_tier_upsell_css() );
	wp_add_inline_style( 'bundle-boss-blocks-cart', bundle_boss_block_cart_list_css() );
	wp_add_inline_style( 'bundle-boss-blocks-cart', bundle_boss_block_cart_warning_css() );
	wp_add_inline_style( 'bundle-boss-blocks-cart', bundle_boss_block_cart_upsell_css() );
	// The visible "(Edit)" beside a configurable bundle's name. The block
	// cart drops the classic "(Edit)" name suffix and links the name itself
	// to the edit URL instead; a name that is NOT configurable renders as
	// plain text (no anchor), so this selector self-gates. Drawn with CSS
	// only: injecting an element into the React-rendered anchor broke on a
	// newer blocks runtime (React reconciliation stripped the anchor).
	$bb_edit_label = addcslashes( ' (' . __( 'Edit', 'bundle-boss' ) . ')', "\"\\" );
	wp_add_inline_style(
		'bundle-boss-blocks-cart',
		'.bundle-boss-cart-item a.wc-block-components-product-name::after{content:"' . $bb_edit_label . '";font-size:.85em;font-weight:400;text-decoration:underline;white-space:nowrap;}'
	);
	// A bundle line already lists its components, size and saving; the block
	// cart printing the product's marketing short description on top is noise.
	wp_add_inline_style(
		'bundle-boss-blocks-cart',
		'.bundle-boss-cart-item .wc-block-components-product-metadata__description{display:none;}'
	);
}

/**
 * The "Complete your order" upsell shown in the block cart's order-meta slot:
 * a row of compact offer cards mirroring the classic cart surface. Harmless when
 * there are no offers (the free build never sends any).
 */
function bundle_boss_block_cart_upsell_css(): string {
	return '
	.bb-cart-upsell{margin:14px 0;padding:14px 16px;border:1px solid #e5e7eb;border-radius:12px;background:#f9fafb;}
	.bb-cart-upsell-title{margin:0 0 10px;font-size:15px;font-weight:700;}
	.bb-cart-upsell-row{display:flex;flex-wrap:wrap;gap:10px;}
	.bb-cart-upsell-item{display:flex;flex-direction:column;align-items:center;text-align:center;gap:5px;width:140px;padding:10px;border:1px solid #e5e7eb;border-radius:10px;background:#fff;}
	.bb-cart-upsell-img{width:72px;height:72px;object-fit:cover;border-radius:8px;background:#f3f4f6;}
	.bb-cart-upsell-name{font-size:12px;font-weight:600;line-height:1.3;}
	.bb-cart-upsell-price{font-size:12.5px;}
	.bb-cart-upsell-price del{color:#9ca3af;margin-right:4px;font-size:11.5px;}
	.bb-cart-upsell-save{font-size:11px;font-weight:700;color:#1a7f37;}
	.bb-cart-upsell-add{display:inline-block;margin-top:4px;padding:6px 14px;border-radius:6px;background:#2271b1;color:#fff;text-decoration:none;font-size:12.5px;font-weight:600;}
	.bb-cart-upsell-add:hover{background:#185a8d;color:#fff;}
	';
}

/**
 * The component-stock warning shown in the block cart's order-meta slot, styled
 * as a clear (but not alarming) callout so a shopper notices a bundle has gone
 * short before they reach checkout.
 */
function bundle_boss_block_cart_warning_css(): string {
	return '
	.bb-stock-warning{margin:12px 0;padding:10px 12px;border:1px solid #f0c36d;border-left-width:4px;border-radius:4px;background:#fdf6e7;color:#7a5b00;font-size:.9em;}
	.bb-stock-warning-line{margin:0;}
	.bb-stock-warning-line + .bb-stock-warning-line{margin-top:6px;}
	';
}

/**
 * Stack a bundle row's component item-data in the block cart instead of the
 * default inline " / "-joined run-on. Scoped to rows tagged .bundle-boss-cart-item
 * by js/blocks-cart.js so non-bundle products keep their native rendering.
 */
function bundle_boss_block_cart_list_css(): string {
	return '
	.wc-block-cart-items__row.bundle-boss-cart-item .wc-block-components-product-details{display:block;margin:4px 0 0;}
	.wc-block-cart-items__row.bundle-boss-cart-item .wc-block-components-product-details > span{display:block;margin:0 0 2px;}
	.wc-block-cart-items__row.bundle-boss-cart-item .wc-block-components-product-details > span > span[aria-hidden="true"]{display:none;}
	.wc-block-cart-items__row.bundle-boss-cart-item .wc-block-components-product-details__name{font-weight:600;}
	.wc-block-cart-items__row.bundle-boss-cart-item .wc-block-components-product-details__value{opacity:.72;}
	';
}
