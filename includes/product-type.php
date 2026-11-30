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

// The 'bundle' type slug is a shared namespace, and other people's code has
// opinions about it. Enfold special-cases it and instantiates the OFFICIAL
// Product Bundles extension's class directly, by name:
//
//     if( $product->get_type() == 'bundle' )
//         $product = new WC_Product_Bundle( $product->get_id() );
//
// (avia_add_cart_button() in enfold/config-woocommerce/config.php, hooked to
// woocommerce_after_shop_loop_item at 16. Verified against Kriesi's own
// mirror at 6.0.2 and live against Enfold 7.1.3.)
//
// On a shop running BundleBoss that class does not exist, so EVERY product
// listing containing a bundle died with a fatal: the shop page, search
// results, any products shortcode. Found on a customer's live shop.
//
// The alias hands that code our product class instead. It is deliberately
// NARROW, on two guards:
//
//  1. Only when avia_add_cart_button() itself exists - the precise function
//     that performs the instantiation. On every other theme nothing changes,
//     because the alias would not be harmless there: 112 public plugins
//     DETECT the official extension via class_exists('WC_Product_Bundle')
//     (Facebook for WooCommerce, Klarna Checkout, WPML among them), and a
//     blanket alias would tell all of them the extension is present.
//  2. Only when no real WC_Product_Bundle exists. The official extension
//     declares its class on plugins_loaded, before init, so on a shop that
//     genuinely runs it the alias never happens. class_exists() is left to
//     autoload on purpose, in case that plugin registers classes lazily.
//
// For detector code that runs behind guard 1 anyway (an Enfold shop also
// running Facebook for WooCommerce), Bundle_Boss_Product_Bundle carries
// get_bundle_price() and get_bundled_items() with the official signatures,
// so the two calls those detectors actually make land on real answers.
function bundle_boss_alias_official_bundle_class( ?bool $instantiator_present = null ): void {
	if ( null === $instantiator_present ) {
		$instantiator_present = function_exists( 'avia_add_cart_button' );
	}
	if ( ! $instantiator_present ) {
		return;
	}
	if ( ! class_exists( 'WC_Product_Bundle' ) && class_exists( 'Bundle_Boss_Product_Bundle' ) ) {
		class_alias( 'Bundle_Boss_Product_Bundle', 'WC_Product_Bundle' );
	}
}
// Hooked through a zero-argument wrapper: WordPress passes a legacy empty
// string to init callbacks, and letting it land in $instantiator_present
// would read as "the instantiator is absent" and switch the gate off for good.
add_action(
	'init',
	function () {
		bundle_boss_alias_official_bundle_class();
	},
	0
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
		$tabs['bundle_display']    = array(
			'label'    => __( 'Bundle Display', 'bundle-boss' ),
			'target'   => 'bundle_display_data',
			'class'    => array( 'show_if_bundle', 'bundle_display_tab' ),
			'priority' => 14,
		);
		$tabs['bundle_help']       = array(
			'label'    => __( 'Help', 'bundle-boss' ),
			'target'   => 'bundle_help_data',
			'class'    => array( 'show_if_bundle', 'bundle_help_tab' ),
			'priority' => 15, // closes the Bundle group, before WooCommerce's own tabs.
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
	global $product;

	// Inside a shop grid card the builder has no room and no business: some
	// themes and page builders print the single-product form in their cards
	// (Flatsome's catalogue "form" style, page-builder product grids), which for
	// a bundle is every pick list squeezed into the card. There the bundle shows
	// its shop button, which opens the product page where the builder belongs.
	if ( $product instanceof WC_Product && ! bundle_boss_form_belongs_here() ) {
		bundle_boss_card_button_owed( $product );
		return;
	}

	// A bundle set to the full-width builder renders its form BELOW the summary
	// instead of inside it, so the picking grid gets the content width while
	// the photo, title, price and description keep their usual two-column row.
	// Only the form moves: moving the whole summary would drag the title and
	// description out to 1400px with it, which is worse than the problem.
	//
	// The output is captured around this callback rather than inside the
	// template, because the template returns early on several paths (no items,
	// no Builder) and a buffer opened in there would be left dangling.
	$bb_defer = $product instanceof WC_Product
		&& function_exists( 'bundle_boss_builder_width' )
		&& 'full' === bundle_boss_builder_width( $product )
		&& ! doing_action( 'woocommerce_after_single_product_summary' );

	// Drawn by bundle_boss_render_bundle_form(): the template, inside a currency
	// plugin's refresh area where its page-cache mode asks for one.
	if ( ! $bb_defer ) {
		bundle_boss_render_bundle_form( $product );
		return;
	}

	ob_start();
	try {
		bundle_boss_render_bundle_form( $product );
	} finally {
		$GLOBALS['bundle_boss_deferred_form'] = ob_get_clean();
	}
}

/**
 * Whether the bundle's builder may draw where its add-to-cart hook just fired.
 * True on the product's own page, in a quick view (an AJAX request) and in any
 * single-product summary (a [product_page] block, a page builder's single
 * product widget); false inside a product loop item that is not one of those.
 * A loop item is open while woocommerce_before_shop_loop_item has fired more
 * often than woocommerce_after_shop_loop_item, or while one of the card's own
 * hooks is running.
 */
function bundle_boss_form_belongs_here(): bool {
	if ( wp_doing_ajax() || doing_action( 'woocommerce_single_product_summary' ) ) {
		return true;
	}
	$in_card = did_action( 'woocommerce_before_shop_loop_item' ) > did_action( 'woocommerce_after_shop_loop_item' );
	// A form printed from one of the card's own hooks runs after that hook was
	// counted (woocommerce_after_shop_loop_item is, by the time its callbacks
	// run), so the count alone would read the card as closed.
	foreach ( array( 'woocommerce_before_shop_loop_item', 'woocommerce_before_shop_loop_item_title', 'woocommerce_shop_loop_item_title', 'woocommerce_after_shop_loop_item_title', 'woocommerce_after_shop_loop_item' ) as $bb_card_hook ) {
		if ( doing_action( $bb_card_hook ) ) {
			$in_card = true;
			break;
		}
	}
	/**
	 * Filter whether a bundle draws its builder here.
	 *
	 * @param bool $belongs False inside a shop grid card, else true.
	 */
	return (bool) apply_filters( 'bundle_boss_form_belongs_here', ! $in_card );
}

/*
 * One button per card. Where the theme printed the form in place of its own
 * button (Flatsome's catalogue form style), the card has no button and gets the
 * bundle's; where the theme keeps its button and ALSO prints the form, it already
 * has one and a second would sit under it. The answer waits for the card to
 * close, because the theme's button can come before or after the form.
 */
add_action( 'woocommerce_before_shop_loop_item', 'bundle_boss_card_open', -9999 );
add_filter( 'woocommerce_loop_add_to_cart_link', 'bundle_boss_card_saw_button', PHP_INT_MAX, 2 );
add_action( 'woocommerce_after_shop_loop_item', 'bundle_boss_card_close', PHP_INT_MAX );

/** A new card: nothing seen, nothing owed. */
function bundle_boss_card_open(): void {
	$GLOBALS['bundle_boss_card_buttons'] = array();
	$GLOBALS['bundle_boss_card_owed']    = 0;
}

/**
 * Note each product whose shop button this card printed.
 *
 * @param string          $html    The button.
 * @param WC_Product|null $product Its product.
 */
function bundle_boss_card_saw_button( $html, $product = null ) {
	if ( $product instanceof WC_Product ) {
		$GLOBALS['bundle_boss_card_buttons'][ $product->get_id() ] = true;
	}
	return $html;
}

/** The bundle's builder was refused in this card: its button is owed unless the card prints one. */
function bundle_boss_card_button_owed( WC_Product $product ): void {
	if ( empty( $GLOBALS['bundle_boss_card_buttons'][ $product->get_id() ] ) ) {
		$GLOBALS['bundle_boss_card_owed'] = $product->get_id();
	}
}

/** The card is closing: print the owed button if the card still has none. */
function bundle_boss_card_close(): void {
	$id                               = (int) ( $GLOBALS['bundle_boss_card_owed'] ?? 0 );
	$GLOBALS['bundle_boss_card_owed'] = 0;
	if ( ! $id || ! empty( $GLOBALS['bundle_boss_card_buttons'][ $id ] ) ) {
		return;
	}
	// The card still holds its own product here (the loop sets it per card),
	// and the loop button reads that global, so it needs nothing set.
	$bb_card = $GLOBALS['product'] ?? null;
	if ( $bb_card instanceof WC_Product && $bb_card->get_id() === $id ) {
		woocommerce_template_loop_add_to_cart();
	}
}

// Print the deferred form after the summary column has closed. Priority 5 puts
// it above the tabs and the related products, which is where a shopper expects
// to carry on rather than at the very bottom of the page.
add_action( 'woocommerce_after_single_product_summary', 'bundle_boss_print_deferred_form', 5 );

function bundle_boss_print_deferred_form() {
	if ( empty( $GLOBALS['bundle_boss_deferred_form'] ) ) {
		return;
	}
	$bb_form = $GLOBALS['bundle_boss_deferred_form'];
	// Print once, so a theme that fires the action twice cannot double the form
	// (and with it every input name in it).
	$GLOBALS['bundle_boss_deferred_form'] = '';

	echo '<div class="bb-builder-full-row">';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- our own template's output, captured verbatim above; every value in it was escaped at the point it was written.
	echo $bb_form;
	echo '</div>';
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
	// The index names components in the shop's own language; a translated
	// component is the same goods (WPML).
	$lookup_id = function_exists( 'bundle_boss_original_id' ) ? bundle_boss_original_id( (int) $lookup_id ) : $lookup_id;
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
		/*
		 * 🛑 THE TWO COLOURS RIDE INLINE, AND THEY CARRY !important.
		 *
		 * This chip is the ONE thing we print inside somebody else's product
		 * card - shop loops, related products, page-builder shop widgets - so
		 * it is the one thing whose colours a theme or a builder repaints. A
		 * shop on Elementor Pro rendered it dark on dark in grids and related
		 * products, twice.
		 *
		 * A stylesheet rule cannot win that argument. `.bundle-boss-type-badge`
		 * is one class, while `.card .whatever span { color: X !important }` is
		 * one class PLUS a type, so it is more specific and takes the
		 * declaration even when ours is !important too. That is measured, not
		 * assumed: with the pair in the stylesheet,
		 * tests/e2e/loop-badge-legible.cjs drove four of six realistic builder
		 * rules to 1.00:1 contrast - unreadable.
		 *
		 * An !important declaration in a style ATTRIBUTE outranks every author
		 * stylesheet rule whatever its specificity, so this one cannot be lost.
		 *
		 * ⚠️ It locks WHO SETS the colour, not WHAT the colour is: the values
		 * still resolve through tokens, so a shop retints the chip by setting
		 * --bb-badge-bg / --bb-badge-fg and nothing here changes. The hex
		 * fallbacks keep it legible on a page our stylesheet never reached.
		 */
		// A shop that turned the label off (Tools, Appearance, Bundle label)
		// gets no chip, and nothing else on the card changes.
		if ( bundle_boss_bundle_label_shown( $product ) ) {
			$bb_badge_lock = 'background:var(--bb-badge-bg,var(--bb-ink,#111827))!important;color:var(--bb-badge-fg,var(--bb-surface,#fff))!important';
			echo '<span class="bundle-boss-type-badge" style="' . esc_attr( $bb_badge_lock ) . '">' . esc_html__( 'Bundle', 'bundle-boss' ) . '</span>';
		}
		// This hook running for a bundle IS proof a bundle is on the page,
		// whatever the URL-time asset gate concluded (builder shop modules and
		// shortcode listings render through their own queries, invisible to
		// it). It holds with the label off too: the card's price still needs
		// the stylesheet.
		bundle_boss_render_touched_a_bundle( $product );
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
