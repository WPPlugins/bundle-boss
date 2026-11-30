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

	// Each line: whether an offer made it free, so the blocks say Free, not £0.00.
	woocommerce_store_api_register_endpoint_data(
		array(
			'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema::IDENTIFIER,
			'namespace'       => 'bundle-boss',
			'data_callback'   => 'bundle_boss_store_api_item_data',
			'schema_callback' => 'bundle_boss_store_api_item_schema',
			'schema_type'     => ARRAY_A,
		)
	);
}

function bundle_boss_store_api_item_data( $line = array() ): array {
	$free = false;
	if ( is_array( $line ) && function_exists( 'bundle_boss_offer_gift_meta' ) && bundle_boss_offer_gift_meta( $line ) && isset( $line['line_total'] ) ) {
		$free = (float) $line['line_total'] + (float) ( $line['line_tax'] ?? 0 ) <= 0;
	}
	// What kind of bundle line it is, from this line itself: the Cart block
	// tags each row from its own Store API line, so the "(Edit)" beside the
	// name lands only on a bundle that can be changed, whatever the rows'
	// order or a redraw does. A fixed set's name links to its page and gets
	// no "(Edit)", as in the classic cart.
	$bundle_line = '';
	if ( is_array( $line ) && ! empty( $line['bundle_boss'] ) ) {
		$bundle      = wc_get_product( (int) ( $line['bundle_boss']['bundle_id'] ?? 0 ) );
		$bundle_line = $bundle && bundle_boss_bundle_is_configurable( $bundle ) ? 'edit' : 'bundle';
	}
	return array(
		'offer_free'  => $free,
		'offer_nowas' => $free && function_exists( 'bundle_boss_offer_line_shows_was' ) && ! bundle_boss_offer_line_shows_was( $line ),
		'bundle_line' => $bundle_line,
	);
}

function bundle_boss_store_api_item_schema(): array {
	return array(
		'offer_free'  => array(
			'description' => __( 'Whether an offer made this line free.', 'bundle-boss' ),
			'type'        => 'boolean',
			'readonly'    => true,
		),
		'offer_nowas' => array(
			'description' => __( 'Whether this free line shows only Free, without its own price struck.', 'bundle-boss' ),
			'type'        => 'boolean',
			'readonly'    => true,
		),
		'bundle_line' => array(
			'description' => __( 'A bundle line: "edit" when the shopper can change it, "bundle" when it is fixed, empty for any other line.', 'bundle-boss' ),
			'type'        => 'string',
			'readonly'    => true,
		),
	);
}

// A bundle line's "Save" badge says the shop's own sale, nothing else. The
// Cart, Mini-Cart and Checkout blocks strike a line's regular price and draw
// "Save" from it, regular less price, and the line's price carries what the
// line adds on top of the bundle's price (its options, its setup), which its
// regular price does not. So, in the response only:
//  - a fixed price bundle: its regular price is the bundle's own Regular
//    plus what the line adds on top, so a £24.00 bundle on sale at £21.00
//    strikes £24.00 and says "Save £3.00", the sale the shop set, beside our
//    "You save: £5.85 by buying together", the items bought separately;
//  - a bundle the shopper builds: its stored regular price is the cheapest
//    build, a price this line was never sold at, so its regular and sale
//    prices are the price it is sold at, and no badge is drawn.
// The line's product (its sale state, which coupons and offers read) is
// left as it is. Every other product keeps WooCommerce's badge.
add_filter( 'rest_request_after_callbacks', 'bundle_boss_store_api_one_saving', 10, 3 );
// The cart the blocks first draw is put in the page by WooCommerce's
// hydration, which calls the route without the REST server: its own twin.
add_filter( 'woocommerce_hydration_request_after_callbacks', 'bundle_boss_store_api_one_saving', 10, 3 );

/**
 * @param mixed           $response The route's response.
 * @param array           $handler  The route handler.
 * @param WP_REST_Request $request  The request.
 * @return mixed
 */
function bundle_boss_store_api_one_saving( $response, $handler, $request ) {
	if ( ! $response instanceof WP_REST_Response || ! $request instanceof WP_REST_Request
		|| 0 !== strpos( (string) $request->get_route(), '/wc/store/' ) ) {
		return $response;
	}
	$data = $response->get_data();
	if ( ! is_array( $data ) || empty( $data['items'] ) || ! is_array( $data['items'] ) ) {
		return $response;
	}
	$changed = false;
	foreach ( $data['items'] as $i => $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$ours = isset( $item['extensions'] ) ? (array) $item['extensions'] : array();
		$line = isset( $ours['bundle-boss'] ) ? (array) $ours['bundle-boss'] : array();
		if ( empty( $line['bundle_line'] ) || ! isset( $item['prices'] ) ) {
			continue;
		}
		$data['items'][ $i ]['prices'] = bundle_boss_store_api_sold_at( $item['prices'], bundle_boss_store_api_line_sale( (string) ( $item['key'] ?? '' ) ) );
		$changed                       = true;
	}
	if ( $changed ) {
		$response->set_data( $data );
	}
	return $response;
}

/**
 * What one bundle on a cart line saves under the shop's own sale price, in
 * the cart's display basis: a fixed price bundle's Regular less its running
 * sale price. Zero for a bundle the shopper builds, a fixed bundle not on
 * sale, or a line not found.
 *
 * @param string $key The cart line's key.
 */
function bundle_boss_store_api_line_sale( string $key ): float {
	$line   = ( '' !== $key && function_exists( 'WC' ) && WC()->cart ) ? WC()->cart->get_cart_item( $key ) : array();
	$bid    = (int) ( $line['bundle_boss']['bundle_id'] ?? 0 );
	$bundle = $bid ? wc_get_product( $bid ) : null;
	if ( ! $bundle instanceof WC_Product || ! $bundle->is_type( 'bundle' ) || ! method_exists( $bundle, 'get_bundle_effective_fixed_price' )
		|| 'fixed' !== $bundle->get_bundle_pricing_mode() ) {
		return 0.0;
	}
	$base      = (float) $bundle->get_bundle_fixed_price();
	$effective = (float) $bundle->get_bundle_effective_fixed_price();
	if ( ! ( $effective > 0 && $effective < $base ) ) {
		return 0.0;
	}
	// The same conversion as the classic cart's sale saving row. The two are
	// the shop's money, rounded to its decimals before they are converted:
	// rounded to the yen's, a 4.50 euro sale read 5 euros, ¥883 where the
	// shopper saves ¥794 (at 176.53).
	return bundle_boss_round_money( bundle_boss_price_to_display( $bundle, bundle_boss_round_money( $base - $effective, bundle_boss_base_currency_decimals() ), 'cart', true ) );
}

/**
 * A line's Store API prices with its sale price set to the price it is sold
 * at and its regular price that plus $sale, the shop's own sale on it: a
 * block then strikes the bundle's own Regular (and what the line adds on top)
 * and says "Save" for the sale alone, or, with no sale, strikes nothing.
 *
 * @param array|object $prices The line's prices.
 * @param float        $sale   One bundle's sale saving, display basis (0: none).
 * @return array|object The same shape, changed.
 */
function bundle_boss_store_api_sold_at( $prices, float $sale = 0.0 ) {
	$was_object = is_object( $prices );
	$prices     = (array) $prices;
	if ( ! isset( $prices['price'] ) ) {
		return $was_object ? (object) $prices : $prices;
	}
	$minor                   = (int) ( $prices['currency_minor_unit'] ?? wc_get_price_decimals() );
	$prices['regular_price'] = (string) ( (int) $prices['price'] + (int) round( $sale * pow( 10, $minor ) ) );
	$prices['sale_price']    = $prices['price'];
	if ( isset( $prices['raw_prices'] ) ) {
		$raw_object = is_object( $prices['raw_prices'] );
		$raw        = (array) $prices['raw_prices'];
		if ( isset( $raw['price'] ) ) {
			$precision            = (int) ( $raw['precision'] ?? 6 );
			$raw['regular_price'] = (string) ( (int) $raw['price'] + (int) round( $sale * pow( 10, $precision ) ) );
			$raw['sale_price']    = $raw['price'];
		}
		$prices['raw_prices'] = $raw_object ? (object) $raw : $raw;
	}
	return $was_object ? (object) $prices : $prices;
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

	// Buy one, get one: the cart's "Add 1, free" for each line that has one.
	$offer_nudges = function_exists( 'bundle_boss_offer_block_nudges' ) ? bundle_boss_offer_block_nudges() : array();

	/**
	 * Gifts the shopper chooses from (Pro: "Choose a gift"), drawn as cards
	 * like the classic cart's. Each: key, heading, label, gifts [ name, img, was, now, url ].
	 */
	$offer_choices = (array) apply_filters( 'bundle_boss_offer_block_choices', array() );

	return array(
		'upsells'        => $upsells,
		'stock_warnings' => array_values( $stock_warnings ),
		'fbt_offers'     => $fbt_offers,
		'offer_nudges'   => $offer_nudges,
		'offer_choices'  => array_values( $offer_choices ),
		// The Checkout block's reminder of a gift still to be chosen.
		'offer_waiting'  => function_exists( 'bundle_boss_offer_block_waiting' ) ? bundle_boss_offer_block_waiting() : array(),
		// The offers' saving, as the classic cart's "You save" row says it.
		'offer_saving'   => function_exists( 'bundle_boss_offer_cart_saving' ) && bundle_boss_offer_cart_saving() > 0 ? bundle_boss_price_text( bundle_boss_offer_cart_saving() ) : '',
		// The returns rule the classic checkout says under its total (a spend
		// gift's, while its offer's Show to shoppers is on): the Checkout block
		// said none, so a shop on it never told the shopper before payment.
		'offer_returns'  => function_exists( 'bundle_boss_offer_checkout_returns' ) && WC()->cart ? bundle_boss_offer_checkout_returns( WC()->cart->get_cart() ) : array(),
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
		'offer_nudges'   => array(
			'description' => __( 'Free items the cart can add under a buy one, get one offer.', 'bundle-boss' ),
			'type'        => 'array',
			'readonly'    => true,
		),
		'offer_choices'  => array(
			'description' => __( 'Gifts the shopper can choose from under an offer.', 'bundle-boss' ),
			'type'        => 'array',
			'readonly'    => true,
		),
		'offer_waiting'  => array(
			'description' => __( 'A gift still to be chosen, said at the checkout.', 'bundle-boss' ),
			'type'        => array( 'object', 'array' ),
			'readonly'    => true,
		),
		'offer_saving'   => array(
			'description' => __( 'What the offers save, as a price.', 'bundle-boss' ),
			'type'        => 'string',
			'readonly'    => true,
		),
		// Read by code only, never shown: no new string to translate.
		'offer_returns'  => array(
			'description' => 'The returns rules said at checkout before payment, one per offer.',
			'type'        => 'array',
			'items'       => array( 'type' => 'string' ),
			'readonly'    => true,
		),
	);
}

// -----------------------------------------------------------------
// Front-end assets for pages using the Cart block.
// -----------------------------------------------------------------

add_action( 'wp_enqueue_scripts', 'bundle_boss_blocks_cart_assets', 20 );

function bundle_boss_blocks_cart_assets() {
	// The Checkout block runs the same script for one thing only: a gift still
	// to be chosen, said near the button.
	$checkout = function_exists( 'has_block' ) && has_block( 'woocommerce/checkout' );
	if ( ! function_exists( 'has_block' ) || ( ! has_block( 'woocommerce/cart' ) && ! $checkout ) ) {
		return;
	}

	wp_enqueue_script(
		'bundle-boss-blocks-cart',
		BUNDLE_BOSS_URL . 'js/blocks-cart.js',
		array( 'wp-element', 'wp-plugins', 'wp-data', 'wc-blocks-checkout' ),
		bundle_boss_asset_version( 'js/blocks-cart.js' ),
		true
	);

	// The block cart renders our component item-data inline, separated by
	// " / " — a run-on wall for a multi-component bundle. The block row carries
	// no class we can target, so hand the script the bundle cart-item keys; it
	// tags those rows and the scoped CSS below stacks their component list.
	// The keys are only the fallback for a blocks runtime without checkout
	// filters: the rows are tagged from their own Store API line otherwise.
	$bundle_keys = array();
	$edit_keys   = array();
	if ( WC()->cart ) {
		foreach ( WC()->cart->get_cart() as $key => $cart_item ) {
			if ( ! empty( $cart_item['bundle_boss'] ) ) {
				$bundle_keys[] = $key;
				if ( 'edit' === bundle_boss_store_api_item_data( $cart_item )['bundle_line'] ) {
					$edit_keys[] = $key;
				}
			}
		}
	}
	wp_localize_script(
		'bundle-boss-blocks-cart',
		'bundleBossBlockCart',
		array(
			'bundleKeys' => $bundle_keys,
			'editKeys'   => $edit_keys,
			'edit'       => __( 'Edit', 'bundle-boss' ),
			'where'     => $checkout && ! has_block( 'woocommerce/cart' ) ? 'checkout' : 'cart',
			'youSave'    => __( 'Total savings', 'bundle-boss' ),
		) + ( function_exists( 'bundle_boss_cart_row_labels' )
			? bundle_boss_cart_row_labels() + array( 'phone' => bundle_boss_cart_row_max( true ) )
			: array() )
	);

	wp_register_style( 'bundle-boss-blocks-cart', false, array(), BUNDLE_BOSS_VERSION );
	wp_enqueue_style( 'bundle-boss-blocks-cart' );
	// A line an offer made free: its "£0.00" reads Free (js/blocks-cart.js tags the row).
	$bb_free = addcslashes( __( 'Free', 'bundle-boss' ), "\"\\" );
	wp_add_inline_style(
		'bundle-boss-blocks-cart',
		'.bb-offer-free .wc-block-components-product-price__value{font-size:0 !important;}'
		. '.bb-offer-free .wc-block-components-product-price__value::after{content:"' . $bb_free . '";font-size:1rem;font-weight:600;}'
		// A spend gift whose offer shows no prices: Free alone, no struck price or "Save" badge.
		// Its "Previous price:" and "Discounted price:" go too, or a screen reader says them with nothing after the first.
		. '.bb-offer-nowas .wc-block-components-product-price__regular,.bb-offer-nowas .wc-block-components-product-price .screen-reader-text,.bb-offer-nowas .wc-block-components-sale-badge{display:none !important;}'
		. '.wc-block-components-order-summary-item.bb-offer-free .wc-block-components-product-price__value::after{font-size:.875rem;}'
		// A free line's quantity cannot be changed: it reads as a number, not a box to type in.
		. '.bb-offer-free .wc-block-components-quantity-selector:has(input[readonly]){border:0;box-shadow:none;background:none;width:auto;min-width:0;}'
		. '.bb-offer-free .wc-block-components-quantity-selector:has(input[readonly])::after{content:none;}'
		. '.bb-offer-free .wc-block-components-quantity-selector input[readonly]{width:auto;min-width:2ch;padding:0;text-align:left;border:0;box-shadow:none;background:none;pointer-events:none;-moz-appearance:textfield;}'
		// The gift cards at checkout sit inside the summary card, as its rows do (they ran to its edges).
		. '.wp-block-woocommerce-checkout-order-summary-block .bb-gt.is-checkout{margin:4px 16px 16px !important;}'
		. '.bb-offer-saving .wc-block-components-totals-item__label,.bb-offer-saving .wc-block-components-totals-item__value{font-weight:600;}'
		// The checkout's summary is a padded card; its order-meta slot is not.
		. '.wp-block-woocommerce-checkout-order-summary-block .bb-offer-saving{padding:12px 16px !important;box-sizing:border-box;}'
		. '.wp-block-woocommerce-checkout-order-summary-block .bb-offer-waiting{margin:0 16px 16px !important;}'
		// The returns rule under the total, drawn as the classic checkout's row (css/offers.css).
		. '.wp-block-woocommerce-checkout-order-summary-block .bb-offer-returns{margin:0 !important;padding:0 16px 12px;font-size:.875em;line-height:1.5;opacity:.8;}'
	);
	wp_add_inline_style( 'bundle-boss-blocks-cart', bundle_boss_tier_upsell_css() );
	wp_add_inline_style( 'bundle-boss-blocks-cart', bundle_boss_block_cart_list_css() );
	wp_add_inline_style( 'bundle-boss-blocks-cart', bundle_boss_block_cart_warning_css() );
	wp_add_inline_style( 'bundle-boss-blocks-cart', bundle_boss_block_cart_upsell_css() );
	// The visible "(Edit)" beside a configurable bundle's name. The block
	// cart drops the classic "(Edit)" name suffix and links the name itself
	// to the edit URL instead. Only a row its own line marks as one the
	// shopper can change wears .bundle-boss-cart-edit: a fixed set's name is
	// a link too (to its product page), and the word sat beside it when every
	// bundle row drew it (walk 3). Drawn with CSS only: injecting an element
	// into the React-rendered anchor broke on a newer blocks runtime (React
	// reconciliation stripped the anchor).
	$bb_edit_label = addcslashes( ' (' . __( 'Edit', 'bundle-boss' ) . ')', "\"\\" );
	wp_add_inline_style(
		'bundle-boss-blocks-cart',
		'.bundle-boss-cart-edit a.wc-block-components-product-name::after{content:"' . $bb_edit_label . '";font-size:.85em;font-weight:400;text-decoration:underline;white-space:nowrap;}'
	);
	// The Checkout block runs a line's details on in one row, " / " between
	// them; the "Make it a gift" heading ran on after "You save: £2.10 /".
	// As the classic checkout draws it: the heading on its own line, its
	// answers under it, and no " / " left at the end of the line before it.
	wp_add_inline_style(
		'bundle-boss-blocks-cart',
		'.wc-block-components-product-details > :has(> .wc-block-components-product-details__value .bb-cart-orderperso){display:block;}'
		. '.wc-block-components-product-details > :has(+ * > .wc-block-components-product-details__value .bb-cart-orderperso) > [aria-hidden="true"]:last-child,'
		. '.wc-block-components-product-details > :has(> .wc-block-components-product-details__value .bb-cart-orderperso) > [aria-hidden="true"]:last-child{display:none;}'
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
