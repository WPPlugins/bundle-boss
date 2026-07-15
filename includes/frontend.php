<?php
defined( 'ABSPATH' ) || exit;

// -----------------------------------------------------------------
// "Bundle" badge above the product title on bundle product pages.
// -----------------------------------------------------------------

add_action(
	'woocommerce_single_product_summary',
	function () {
		global $product;
		if ( $product && $product->is_type( 'bundle' ) ) {
			echo '<span class="bundle-boss-product-badge">' . esc_html__( 'Bundle', 'bundle-boss' ) . '</span>';
		}
	},
	4
);

// -----------------------------------------------------------------
// Template loader — tell WC where to find our templates.
// -----------------------------------------------------------------

add_filter( 'woocommerce_locate_template', 'bundle_boss_locate_template', 10, 3 );

function bundle_boss_locate_template( $template, $template_name, $template_path ) {
	$plugin_template = BUNDLE_BOSS_PATH . 'templates/' . $template_name;
	if ( file_exists( $plugin_template ) ) {
		return $plugin_template;
	}
	return $template;
}

// -----------------------------------------------------------------
// Inject stock_quantity into each variation's JS data so the
// frontend picker can show low-stock badges and catch conflicts
// before the customer even submits.
// -----------------------------------------------------------------

add_filter( 'woocommerce_available_variation', 'bundle_boss_inject_variation_stock', 10, 3 );

function bundle_boss_inject_variation_stock( array $data, WC_Product_Variable $product, WC_Product_Variation $variation ): array {
	$data['bundle_boss_stock_qty'] = $variation->managing_stock() ? $variation->get_stock_quantity() : null;
	return $data;
}

// -----------------------------------------------------------------
// Enqueue frontend assets on bundle product pages.
// -----------------------------------------------------------------

add_action( 'wp_enqueue_scripts', 'bundle_boss_frontend_enqueue' );

// Cart/checkout get their own small stylesheet (the main bundle.css
// only loads on bundle product pages).
add_action( 'wp_enqueue_scripts', 'bundle_boss_cart_styles' );

function bundle_boss_cart_styles() {
	if ( ! function_exists( 'is_cart' ) ) {
		return;
	}

	$is_cart_page = is_cart() || is_checkout();

	// The component-list styling has to reach the mini-cart too, which can
	// render on any page. Load it on the cart/checkout, on a bundle's own
	// product page (the mini-cart refreshes there right after an add), and on
	// any page once a bundle is already sitting in the cart.
	$needs_styles = $is_cart_page;
	if ( ! $needs_styles && is_product() ) {
		$product      = wc_get_product( get_queried_object_id() );
		$needs_styles = $product && $product->is_type( 'bundle' );
	}
	if ( ! $needs_styles && WC()->cart ) {
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( ! empty( $cart_item['bundle_boss'] ) ) {
				$needs_styles = true;
				break;
			}
		}
	}

	if ( ! $needs_styles ) {
		return;
	}

	wp_enqueue_style(
		'bundle-boss-cart',
		BUNDLE_BOSS_URL . 'css/cart.css',
		array(),
		bundle_boss_asset_version( 'css/cart.css' )
	);

	$brand = bundle_boss_brand_colour_css();
	if ( '' !== $brand ) {
		wp_add_inline_style( 'bundle-boss-cart', $brand );
	}
	// The tier-upsell callout (rendered on woocommerce_before_cart) shares
	// this stylesheet instead of printing an inline style block. It only
	// renders on the cart, so only add its CSS there.
	if ( $is_cart_page ) {
		wp_add_inline_style( 'bundle-boss-cart', bundle_boss_tier_upsell_css() );
	}
}

/**
 * How a bundle's main product image behaves on the configurator page:
 * 'show' (default, unchanged) | 'hero' (the chosen colour swaps it) | 'hide'.
 */
function bundle_boss_main_image_mode( $product ): string {
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'bundle' ) ) {
		return 'show';
	}
	$mode = $product->get_meta( '_bundle_main_image_mode' );
	return in_array( $mode, array( 'hero', 'hide' ), true ) ? (string) $mode : 'show';
}

// Mark a bundle product page so the CSS can hide the main image, or the Builder
// JS can swap it from the chosen colour. A 'show' bundle adds no class, so an
// ordinary page is byte-identical to before.
add_filter( 'body_class', 'bundle_boss_main_image_body_class' );

function bundle_boss_main_image_body_class( $classes ) {
	if ( function_exists( 'is_product' ) && is_product() ) {
		$bb_product = wc_get_product( get_the_ID() );
		$mode       = bundle_boss_main_image_mode( $bb_product );
		// A bundle with NO images at all has nothing to show in the gallery
		// column; reflow like hide instead of reserving half the page for a
		// blank. A gallery without a featured image still counts as images.
		$no_image = $bb_product instanceof WC_Product
			&& $bb_product->is_type( 'bundle' )
			&& ! $bb_product->get_image_id()
			&& ! $bb_product->get_gallery_image_ids();
		if ( 'hide' === $mode || $no_image ) {
			$classes[] = 'bb-hide-main-image';
		} elseif ( 'hero' === $mode ) {
			$classes[] = 'bb-hero-main-image';
		}
	}
	return $classes;
}

/**
 * Whether any of a bundle's items is a choice slot (or build-a-box). Determined
 * purely from the stored data (source = choice), so the free build can detect a
 * Builder-only bundle even though the Builder's own helpers are not loaded.
 */
function bundle_boss_has_choice_items( array $items ): bool {
	foreach ( $items as $it ) {
		if ( is_array( $it ) && 'choice' === ( $it['source'] ?? '' ) ) {
			return true;
		}
	}
	return false;
}

function bundle_boss_frontend_enqueue() {
	if ( ! is_singular() ) {
		return;
	}
	global $post;
	$product = wc_get_product( $post->ID ?? 0 );
	if ( ! $product || ! $product->is_type( 'bundle' ) ) {
		return;
	}

	wp_enqueue_script(
		'bundle-boss-frontend',
		BUNDLE_BOSS_URL . 'js/bundle.js',
		array(),
		bundle_boss_asset_version( 'js/bundle.js' ),
		true
	);

	// Independent of bundle.js (no dependency on purpose), so if a script
	// conflict stops the builder initialising, this still loads and reveals a
	// clear message instead of leaving a silently disabled Add-to-cart button.
	wp_enqueue_script(
		'bundle-boss-init-guard',
		BUNDLE_BOSS_URL . 'js/init-guard.js',
		array(),
		bundle_boss_asset_version( 'js/init-guard.js' ),
		true
	);

	wp_localize_script(
		'bundle-boss-frontend',
		'bundleBoss',
		array(
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			'nonce'          => wp_create_nonce( 'bundle_boss_add_to_cart' ),
			'cartUrl'        => wc_get_cart_url(),
			'currencySymbol' => get_woocommerce_currency_symbol(),
			'decimals'       => wc_get_price_decimals(),
			'decimalSep'     => wc_get_price_decimal_separator(),
			'thousandSep'    => wc_get_price_thousand_separator(),
			'priceFormat'    => get_woocommerce_price_format(),
			'i18n'           => array(
				'unavailable'   => __( 'This combination is currently unavailable', 'bundle-boss' ),
				'youSave'       => __( 'You save', 'bundle-boss' ),
				/* translators: %s: the bundle's lowest possible price. */
				'fromPrice'     => __( 'From %s', 'bundle-boss' ),
				/* translators: %s: the bundle noun (Box, Kit, Bundle...). */
				'addToCart'     => __( 'Add %s to Cart', 'bundle-boss' ),
				'stockOne'      => __( 'Only 1 left', 'bundle-boss' ),
				'stockLow'      => __( 'Only {n} left', 'bundle-boss' ),
				'stockConflict' => __( 'Not enough stock for one or more of your selections.', 'bundle-boss' ),
				// Edit-mode / no-tray fallback notice.
				'addedToCart'   => __( 'Bundle added to your cart.', 'bundle-boss' ),
				'viewCart'      => __( 'View cart', 'bundle-boss' ),
				// Order tray. The %N$s tokens are filled by JS string-replace (not
				// sprintf), so any percent signs are literal. Nouns (box/bundle…)
				// are injected by JS from the product's setting, hence the %s.
				/* translators: %s: the top discount now unlocked. */
				'tierUnlocked'  => __( '%s% off unlocked', 'bundle-boss' ),
				/* translators: 1: extra boxes needed, 2: the noun (box/bundle…), 3: discount. Single-quoted so %N$s tokens survive PHP parsing. */
				'tierToUnlock'  => __( 'Add %1$s more %2$s to unlock %3$s% off', 'bundle-boss' ),
				/* translators: 1: extra boxes needed, 2: the noun (box/bundle…), 3: the next discount. */
				'tierReach'     => __( 'Add %1$s more %2$s to reach %3$s% off', 'bundle-boss' ),
				/* translators: %s: the noun, capitalised (Box/Bundle…). */
				'trayAdded'     => __( '%s added to your basket', 'bundle-boss' ),
				/* translators: %s: the noun, capitalised (Box/Bundle…). Shown after editing a box already in the basket. */
				'trayUpdated'   => __( '%s updated in your basket', 'bundle-boss' ),
				'editing'       => __( 'Editing', 'bundle-boss' ),
				'peekUpdate'    => __( 'Update', 'bundle-boss' ),
				/* translators: 1: count in basket, 2: the noun (boxes/bundles…), 3: running subtotal. */
				'trayBasket'    => __( 'Basket · %1$s %2$s · %3$s', 'bundle-boss' ),
				/* translators: %s: the running subtotal. */
				'trayCheckout'  => __( 'Checkout · %s', 'bundle-boss' ),
				'peekAdd'       => __( 'Add', 'bundle-boss' ),
				'checkout'      => __( 'Checkout', 'bundle-boss' ),
				/* translators: %s: number of items in the box. */
				'itemOne'       => __( '%s item', 'bundle-boss' ),
				/* translators: %s: number of items in the box. */
				'itemMany'      => __( '%s items', 'bundle-boss' ),
				/* translators: %s: the plural noun (boxes/bundles…). Heading of the added-box list. */
				'yourBoxes'     => __( 'Your %s', 'bundle-boss' ),
				'edit'          => __( 'Edit', 'bundle-boss' ),
				'decrease'      => __( 'Decrease quantity', 'bundle-boss' ),
				'increase'      => __( 'Increase quantity', 'bundle-boss' ),
				/* translators: %s: the singular noun (box/bundle…). */
				'removeBox'     => __( 'Remove %s', 'bundle-boss' ),
				'shareCopied'   => __( 'Link copied ✓', 'bundle-boss' ),
				'shareManual'   => __( 'Copy this link:', 'bundle-boss' ),
				'close'         => __( 'Close', 'bundle-boss' ),
				'viewLarger'    => __( 'View the design larger', 'bundle-boss' ),
				// Chooser resilience: the spinner must never dead-end.
				'loading'       => __( 'Loading options…', 'bundle-boss' ),
				'loadFailed'    => __( 'The options did not load.', 'bundle-boss' ),
				'tryAgain'      => __( 'Try again', 'bundle-boss' ),
			),
		)
	);

	wp_enqueue_style(
		'bundle-boss-frontend',
		BUNDLE_BOSS_URL . 'css/bundle.css',
		array(),
		bundle_boss_asset_version( 'css/bundle.css' )
	);

	// Apply the merchant's brand colour (Appearance setting) so the builder
	// matches their shop. No-op when unset, leaving the theme-friendly default.
	$brand = bundle_boss_brand_colour_css();
	if ( '' !== $brand ) {
		wp_add_inline_style( 'bundle-boss-frontend', $brand );
	}
}

// -----------------------------------------------------------------
// Brand colour: turn the saved accent into a :root override with
// derived light/dark shades, so the whole builder matches the shop.
// Empty option = no override = the default, theme-friendly palette.
// -----------------------------------------------------------------

function bundle_boss_brand_colour_css(): string {
	$hex = sanitize_hex_color( (string) get_option( 'bundle_boss_brand_colour', '' ) );
	if ( ! $hex ) {
		return '';
	}
	$bg   = bundle_boss_mix_hex( $hex, '#ffffff', 0.90 );
	$deep = bundle_boss_shade_hex( $hex, -0.28 );
	return sprintf(
		':root{--bb-accent:%1$s;--bb-accent-bg:%2$s;--bb-accent-deep:%3$s;--bb-link:%1$s;}',
		$hex,
		$bg,
		$deep
	);
}

/** Hex (#rgb or #rrggbb) to an [r, g, b] array. */
function bundle_boss_hex_rgb( string $hex ): array {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	return array(
		hexdec( substr( $hex, 0, 2 ) ),
		hexdec( substr( $hex, 2, 2 ) ),
		hexdec( substr( $hex, 4, 2 ) ),
	);
}

/** Mix two hex colours; $weight is how much of $b (0..1). */
function bundle_boss_mix_hex( string $a, string $b, float $weight ): string {
	$ca = bundle_boss_hex_rgb( $a );
	$cb = bundle_boss_hex_rgb( $b );
	return sprintf(
		'#%02x%02x%02x',
		(int) round( $ca[0] * ( 1 - $weight ) + $cb[0] * $weight ),
		(int) round( $ca[1] * ( 1 - $weight ) + $cb[1] * $weight ),
		(int) round( $ca[2] * ( 1 - $weight ) + $cb[2] * $weight )
	);
}

/** Lighten (positive $amount) or darken (negative) a hex colour by a fraction. */
function bundle_boss_shade_hex( string $hex, float $amount ): string {
	$rgb = bundle_boss_hex_rgb( $hex );
	foreach ( $rgb as $i => $c ) {
		$rgb[ $i ] = (int) max( 0, min( 255, round( $amount >= 0 ? $c + ( 255 - $c ) * $amount : $c * ( 1 + $amount ) ) ) );
	}
	return sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
}

// -----------------------------------------------------------------
// Helpers used by the template.
// -----------------------------------------------------------------

/**
 * The amount to *display* for a bundle-side price, in the store's chosen tax
 * basis (the "Display prices in the shop" setting). This is display only:
 * charging never reads it — the cart engine prices the line from the raw
 * component prices (see bundle_boss_set_cart_item_price) and WooCommerce
 * applies tax there. It mirrors what WC_Product::get_price_html() does for a
 * normal product, so a bundle's shown price reads in the same incl/excl-tax
 * basis as the rest of the catalogue instead of the raw stored figure.
 *
 * $ref is the product whose tax status/class applies: the component product
 * for an item price, the bundle itself for a box-size or whole-bundle price.
 * With taxes off (or a non-taxable product) WooCommerce returns the figure
 * unchanged, so this is a no-op on stores that do not charge tax.
 *
 * @param WC_Product $ref The product whose tax status/class governs the price.
 * @param float      $raw The raw stored price.
 * @return float The price to display, in the shop's tax basis.
 */
function bundle_boss_price_to_display( WC_Product $ref, float $raw, string $context = 'shop' ): float {
	if ( $raw <= 0 ) {
		return 0.0;
	}
	// WooCommerce has TWO display settings — "in the shop" and "during cart and
	// checkout" — and a store may set them differently, so the caller says which
	// one applies. Core reads the right option itself: 'cart' picks
	// woocommerce_tax_display_cart, anything else woocommerce_tax_display_shop.
	// We require WC 8.0 and display_context landed in 7.6, so it is always there.
	return (float) wc_get_price_to_display(
		$ref,
		array(
			'price'           => $raw,
			'qty'             => 1,
			'display_context' => $context,
		)
	);
}

/**
 * Filter variation data to only include variations whose attributes
 * are within the admin-set allowed set.
 */
function bundle_boss_filter_variations( array $variations, array $allowed ): array {
	if ( empty( $allowed ) ) {
		return $variations;
	}
	return array_values(
		array_filter(
			$variations,
			function ( $v ) use ( $allowed ) {
				foreach ( $v['attributes'] as $key => $value ) {
					$attr = str_replace( 'attribute_', '', $key );
					if ( isset( $allowed[ $attr ] ) && ! empty( $allowed[ $attr ] ) ) {
						if ( ! in_array( $value, $allowed[ $attr ], true ) ) {
							return false;
						}
					}
				}
				return true;
			}
		)
	);
}

/**
 * Normalise variation attribute values to slugs.
 *
 * get_available_variations() returns term slugs for global (taxonomy)
 * attributes but raw, case-preserved text for custom (product-level)
 * attributes (e.g. "White"). The configurator picker emits sanitize_title()
 * slugs and matches them by strict equality, both client-side (findVariation
 * in bundle.js) and in the allowlist filter above, so custom-attribute
 * variations never matched and showed "this combination is unavailable".
 * Slugging every value here fixes both paths and is a no-op for global
 * attributes, whose values are already slugs. Empty ("any") values stay the
 * wildcard the matcher expects.
 *
 * @param array $variations get_available_variations() output.
 * @return array
 */
function bundle_boss_slugify_variation_attributes( array $variations ): array {
	foreach ( $variations as &$variation ) {
		if ( empty( $variation['attributes'] ) || ! is_array( $variation['attributes'] ) ) {
			continue;
		}
		foreach ( $variation['attributes'] as $key => $value ) {
			$variation['attributes'][ $key ] = ( '' === $value || null === $value )
				? ''
				: sanitize_title( (string) $value );
		}
	}
	unset( $variation );
	return $variations;
}

// bundle_boss_get_edit_prefill is defined in cart.php (reads from single cart item)

// -----------------------------------------------------------------
// Stock helpers used by the AJAX handler.
// -----------------------------------------------------------------

/**
 * Count how many units of a specific variation (variation_id > 0) or
 * simple product are already committed inside bundle cart items,
 * skipping one cart item key (the item being replaced in edit mode).
 */
function bundle_boss_get_cart_selection_qty( int $variation_id, int $product_id, string $exclude_key = '' ): int {
	if ( ! WC()->cart ) {
		return 0;
	}
	$count = 0;
	foreach ( WC()->cart->get_cart() as $key => $item ) {
		if ( $key === $exclude_key || empty( $item['bundle_boss']['selections'] ) ) {
			continue;
		}
		// Each selection is needed once per bundle — multiply by line qty.
		$line_qty = max( 1, (int) ( $item['quantity'] ?? 1 ) );
		foreach ( $item['bundle_boss']['selections'] as $sel ) {
			if ( $variation_id > 0 ) {
				if ( (int) ( $sel['variation_id'] ?? 0 ) === $variation_id ) {
					$count += $line_qty;
				}
			} elseif ( (int) ( $sel['product_id'] ?? 0 ) === $product_id && empty( $sel['variation_id'] ) ) {
					$count += $line_qty;
			}
		}
	}
	return $count;
}

/** Build a readable "Black / Medium" label from a variation's attributes. */
function bundle_boss_variation_label( WC_Product_Variation $variation ): string {
	$parts = array();
	foreach ( $variation->get_variation_attributes() as $attr_slug => $val ) {
		$tax     = str_replace( 'attribute_', '', $attr_slug );
		$term    = get_term_by( 'slug', $val, $tax );
		$parts[] = $term ? $term->name : $val;
	}
	return implode( ' / ', $parts );
}

// -----------------------------------------------------------------
// AJAX: Add bundle to cart.
// -----------------------------------------------------------------

add_action( 'wp_ajax_bundle_boss_add_to_cart', 'bundle_boss_ajax_add_to_cart' );
add_action( 'wp_ajax_nopriv_bundle_boss_add_to_cart', 'bundle_boss_ajax_add_to_cart' );

add_action( 'wp_ajax_bundle_boss_update_line', 'bundle_boss_ajax_update_line' );
add_action( 'wp_ajax_nopriv_bundle_boss_update_line', 'bundle_boss_ajax_update_line' );

/**
 * Validate raw bundle selections against the stored bundle configuration
 * and live stock. Returns the validated selections array, or a WP_Error
 * describing the first problem found.
 *
 * Extracted from the AJAX handler so it can be unit-tested (wp_send_json
 * exits the process, which makes the handler itself untestable).
 *
 * @return array|WP_Error
 */
/**
 * Effective maximum units for a bundle item. A stored max_quantity of 0
 * means "no limit", resolved to a practical ceiling: 999 for simple
 * products, 20 for variable ones (every unit pre-renders a config row).
 */
function bundle_boss_item_effective_max( array $item, ?WC_Product $product = null ): int {
	$min = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
	$max = (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 1 );
	if ( $max > 0 ) {
		return max( $min, $max );
	}
	$cap = ( $product && $product->is_type( 'variable' ) ) ? 20 : 999;
	return max( $min, $cap );
}

function bundle_boss_validate_selections( WC_Product $product, array $raw_selections, string $edit_key = '' ) {
	$bundle_items      = $product->get_bundle_items();
	$validated         = array();
	$submission_counts = array(); // variation_id/product_id => units used in THIS submission

	// ---- Validate every selection against the stored bundle items ----
	foreach ( $bundle_items as $item_index => $item ) {
		$min_qty     = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
		$is_optional = ! empty( $item['optional'] );
		$allowed     = $item['allowed_attributes'] ?? array();

		// A module (the Pro rules engine) may hide a whole item based on another
		// item's choice. A hidden item is skipped entirely — its selections are
		// ignored and it never blocks the bundle, exactly like an excluded
		// optional item. No-op in the free build (no subscriber).
		if ( apply_filters( 'bundle_boss_skip_item', false, $item, $item_index, $raw_selections, $product ) ) {
			continue;
		}

		// Check if this optional item was explicitly excluded by the customer.
		// Must run before product resolution: an excluded choice slot has no
		// chosen product and that's fine.
		$excluded = $is_optional && isset( $raw_selections[ $item_index ]['included'] )
			&& $raw_selections[ $item_index ]['included'] === '0';
		if ( $excluded ) {
			continue;
		}
		if ( $is_optional && ! isset( $raw_selections[ $item_index ] ) ) {
			continue; // optional, nothing submitted = excluded
		}

		// A module may FULLY own this item's validation when the item spans more
		// than one product — the Builder's build-a-box / mix & match slot, where
		// the customer picks several different pool products, each with a quantity,
		// so there is no single resolved product to run the paths below. It returns
		// validated quantity-bearing entries ({ product_id, variation_id, item_index,
		// qty }), a WP_Error to reject, or null to fall through unchanged. No
		// subscriber (the free build, or any ordinary item) returns null.
		$owned = apply_filters(
			'bundle_boss_validate_item_selection',
			null,
			$item,
			$raw_selections[ $item_index ] ?? array(),
			$item_index,
			$edit_key
		);
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		if ( is_array( $owned ) ) {
			foreach ( $owned as $owned_entry ) {
				$validated[] = $owned_entry;
			}
			continue;
		}

		// Modules may resolve the item's product (Builder: the customer's
		// chosen product, pool-validated) or veto with a WP_Error.
		$item_product = apply_filters(
			'bundle_boss_resolve_item_product',
			wc_get_product( bundle_boss_localize_product_id( (int) $item['product_id'] ) ),
			$item,
			$raw_selections[ $item_index ] ?? array(),
			$item_index
		);
		if ( is_wp_error( $item_product ) ) {
			return $item_product;
		}
		if ( ! $item_product ) {
			return new WP_Error( 'bundle_boss', __( 'A bundle product could not be found.', 'bundle-boss' ) );
		}

		// Effective max needs the resolved product (unlimited caps differ
		// for simple vs variable products).
		$max_qty   = bundle_boss_item_effective_max( $item, $item_product );
		$has_range = $max_qty > $min_qty;

		// A module (the Pro quantity grid) may resolve this item's raw
		// selection into quantity-bearing entries — one { variation_id, qty }
		// per chosen variation — instead of per-unit slots. No subscriber (the
		// free build, or any non-grid item) returns null, and the per-unit loop
		// below runs exactly as before.
		$grid = apply_filters(
			'bundle_boss_resolve_item_selections',
			null,
			$item,
			$raw_selections[ $item_index ] ?? array(),
			$item_index,
			$item_product
		);
		if ( is_wp_error( $grid ) ) {
			return $grid;
		}
		if ( is_array( $grid ) ) {
			$grid_total = 0;
			foreach ( $grid as $grid_cand ) {
				$grid_total += max( 0, (int) ( $grid_cand['qty'] ?? 0 ) );
			}
			// Optional item with nothing chosen = excluded (mirrors the
			// per-unit optional handling above).
			if ( $is_optional && 0 === $grid_total ) {
				continue;
			}
			// The grid is not rendered per unit, so the per-unit "20" cap in
			// bundle_boss_item_effective_max does not apply: use the item's own
			// max (0 = unlimited).
			$grid_max = (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 0 );
			$resolved = bundle_boss_validate_grid_selections(
				$grid,
				$item_index,
				$item,
				$item_product,
				$min_qty,
				$grid_max,
				$submission_counts,
				$edit_key
			);
			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}
			foreach ( $resolved as $grid_entry ) {
				$validated[] = $grid_entry;
			}
			continue;
		}

		if ( $item_product->is_type( 'variable' ) ) {

			if ( $has_range ) {
				// Count how many units were actually submitted with a variation_id.
				$submitted = 0;
				for ( $u = 0; $u < $max_qty; $u++ ) {
					if ( ! empty( $raw_selections[ $item_index ][ $u ]['variation_id'] ) ) {
						++$submitted;
					}
				}
				if ( $submitted < $min_qty ) {
					return new WP_Error(
						'bundle_boss',
						sprintf(
						/* translators: 1: min qty, 2: product name */
							_n( 'Please select at least %1$d item for %2$s.', 'Please select at least %1$d items for %2$s.', $min_qty, 'bundle-boss' ),
							$min_qty,
							$item_product->get_name()
						)
					);
				}
			}

			$loop_max = $has_range ? $max_qty : $min_qty;

			for ( $unit = 0; $unit < $loop_max; $unit++ ) {
				$selection    = $raw_selections[ $item_index ][ $unit ] ?? array();
				$variation_id = (int) ( $selection['variation_id'] ?? 0 );

				if ( ! $variation_id ) {
					if ( $has_range && $unit >= $min_qty ) {
						continue; // customer chose fewer than max — OK
					}
					return new WP_Error(
						'bundle_boss',
						sprintf(
							/* translators: %s: product name */
							__( 'Please complete all selections for %s.', 'bundle-boss' ),
							$item_product->get_name()
						)
					);
				}

				$variation = wc_get_product( $variation_id );
				if ( ! $variation || $variation->get_parent_id() !== $item_product->get_id() ) {
					return new WP_Error( 'bundle_boss', __( 'Invalid variation selected.', 'bundle-boss' ) );
				}

				if ( ! $variation->is_in_stock() ) {
					return new WP_Error(
						'bundle_boss',
						sprintf(
							/* translators: 1: product name, 2: variation label */
							__( 'Sorry, "%1$s (%2$s)" is out of stock.', 'bundle-boss' ),
							$item_product->get_name(),
							bundle_boss_variation_label( $variation )
						)
					);
				}

				// Attribute allowlist check.
				foreach ( $variation->get_variation_attributes() as $attr_slug => $value ) {
					$slug = str_replace( 'attribute_', '', $attr_slug );
					if ( ! empty( $allowed[ $slug ] ) && ! in_array( sanitize_title( $value ), $allowed[ $slug ], true ) ) {
						return new WP_Error( 'bundle_boss', __( 'An invalid option was selected.', 'bundle-boss' ) );
					}
				}

				$submission_counts[ $variation_id ] = ( $submission_counts[ $variation_id ] ?? 0 ) + 1;

				if ( $variation->managing_stock() && ! $variation->backorders_allowed() ) {
					$stock_qty = $variation->get_stock_quantity();
					if ( $stock_qty !== null ) {
						$in_cart   = bundle_boss_get_cart_selection_qty( $variation_id, 0, $edit_key );
						$needed    = $submission_counts[ $variation_id ];
						$available = (int) $stock_qty - $in_cart;
						if ( $available < $needed ) {
							$label = bundle_boss_variation_label( $variation );
							return new WP_Error(
								'bundle_boss',
								max( 0, $available ) === 0
								/* translators: 1: product name, 2: variation label */
								? sprintf( __( 'Sorry, "%1$s (%2$s)" is out of stock.', 'bundle-boss' ), $item_product->get_name(), $label )
								/* translators: 1: available units, 2: product name, 3: variation label */
								: sprintf( __( 'Sorry, only %1$d of "%2$s (%3$s)" still available.', 'bundle-boss' ), max( 0, $available ), $item_product->get_name(), $label )
							);
						}
					}
				}

				$validated[] = array(
					'product_id'   => $item_product->get_id(),
					'variation_id' => $variation_id,
					'item_index'   => $item_index,
					'unit_index'   => $unit,
				);
			}
		} else {

			// Simple product.
			if ( ! $item_product->is_in_stock() ) {
				return new WP_Error(
					'bundle_boss',
					sprintf(
						/* translators: %s: product name */
						__( 'Sorry, "%s" is out of stock.', 'bundle-boss' ),
						$item_product->get_name()
					)
				);
			}

			$pid = $item_product->get_id();

			// Determine chosen qty for range-enabled simple items.
			if ( $has_range ) {
				$chosen_qty = max( $min_qty, min( $max_qty, (int) ( $raw_selections[ $item_index ]['simple_qty'] ?? $min_qty ) ) );
			} else {
				$chosen_qty = $min_qty;
			}

			for ( $unit = 0; $unit < $chosen_qty; $unit++ ) {
				$submission_counts[ $pid ] = ( $submission_counts[ $pid ] ?? 0 ) + 1;

				if ( $item_product->managing_stock() && ! $item_product->backorders_allowed() ) {
					$stock_qty = $item_product->get_stock_quantity();
					if ( $stock_qty !== null ) {
						$in_cart   = bundle_boss_get_cart_selection_qty( 0, $pid, $edit_key );
						$needed    = $submission_counts[ $pid ];
						$available = (int) $stock_qty - $in_cart;
						if ( $available < $needed ) {
							return new WP_Error(
								'bundle_boss',
								max( 0, $available ) === 0
								/* translators: %s: product name */
								? sprintf( __( 'Sorry, "%s" is out of stock.', 'bundle-boss' ), $item_product->get_name() )
								/* translators: 1: available units, 2: product name */
								: sprintf( __( 'Sorry, only %1$d of "%2$s" still available.', 'bundle-boss' ), max( 0, $available ), $item_product->get_name() )
							);
						}
					}
				}

				$validated[] = array(
					'product_id'   => $pid,
					'variation_id' => 0,
					'item_index'   => $item_index,
					'unit_index'   => $unit,
				);
			}
		}
	}

	// Modules may veto or adjust the validated set with cross-item
	// knowledge (Builder: compatibility rules across choice slots).
	$validated = apply_filters( 'bundle_boss_validated_selections', $validated, $product, $raw_selections );

	return $validated;
}

/**
 * Validate a quantity-bearing (grid) selection for one bundle item.
 *
 * The Pro quantity grid lets a customer split an item's quantity across
 * several variations, each with its own count. Candidates arrive as
 * [ [ 'variation_id' => int, 'qty' => int ], ... ] (parsed from the grid by
 * the Builder via the bundle_boss_resolve_item_selections filter); this
 * re-validates each on the server — variation ownership, the attribute
 * allowlist, and live stock (against other cart lines too) — and that the
 * total falls within the item's min/max. Returns quantity-bearing validated
 * entries ({ product_id, variation_id, item_index, qty }) or a WP_Error.
 *
 * @param array      $candidates
 * @param int        $item_index
 * @param array      $item
 * @param WC_Product $item_product
 * @param int        $min_qty
 * @param int        $max_qty            0 = no upper limit.
 * @param array      $submission_counts  By reference; per-variation tally across the whole submission.
 * @param string     $edit_key
 * @return array|WP_Error
 */
function bundle_boss_validate_grid_selections( array $candidates, int $item_index, array $item, WC_Product $item_product, int $min_qty, int $max_qty, array &$submission_counts, string $edit_key = '' ) {
	$allowed   = $item['allowed_attributes'] ?? array();
	$validated = array();
	$total     = 0;

	foreach ( $candidates as $cand ) {
		$variation_id = (int) ( $cand['variation_id'] ?? 0 );
		$qty          = max( 0, (int) ( $cand['qty'] ?? 0 ) );
		if ( ! $variation_id || $qty < 1 ) {
			continue; // empty cell
		}

		$variation = wc_get_product( $variation_id );
		if ( ! $variation || $variation->get_parent_id() !== $item_product->get_id() ) {
			return new WP_Error( 'bundle_boss', __( 'Invalid variation selected.', 'bundle-boss' ) );
		}

		// Attribute allowlist check (same rule as the per-unit path).
		foreach ( $variation->get_variation_attributes() as $attr_slug => $value ) {
			$slug = str_replace( 'attribute_', '', $attr_slug );
			if ( ! empty( $allowed[ $slug ] ) && ! in_array( sanitize_title( $value ), $allowed[ $slug ], true ) ) {
				return new WP_Error( 'bundle_boss', __( 'An invalid option was selected.', 'bundle-boss' ) );
			}
		}

		if ( ! $variation->is_in_stock() ) {
			return new WP_Error(
				'bundle_boss',
				sprintf(
					/* translators: 1: product name, 2: variation label */
					__( 'Sorry, "%1$s (%2$s)" is out of stock.', 'bundle-boss' ),
					$item_product->get_name(),
					bundle_boss_variation_label( $variation )
				)
			);
		}

		$submission_counts[ $variation_id ] = ( $submission_counts[ $variation_id ] ?? 0 ) + $qty;

		if ( $variation->managing_stock() && ! $variation->backorders_allowed() ) {
			$stock_qty = $variation->get_stock_quantity();
			if ( $stock_qty !== null ) {
				$in_cart   = bundle_boss_get_cart_selection_qty( $variation_id, 0, $edit_key );
				$needed    = $submission_counts[ $variation_id ];
				$available = (int) $stock_qty - $in_cart;
				if ( $available < $needed ) {
					$label = bundle_boss_variation_label( $variation );
					return new WP_Error(
						'bundle_boss',
						max( 0, $available ) === 0
						/* translators: 1: product name, 2: variation label */
						? sprintf( __( 'Sorry, "%1$s (%2$s)" is out of stock.', 'bundle-boss' ), $item_product->get_name(), $label )
						/* translators: 1: available units, 2: product name, 3: variation label */
						: sprintf( __( 'Sorry, only %1$d of "%2$s (%3$s)" still available.', 'bundle-boss' ), max( 0, $available ), $item_product->get_name(), $label )
					);
				}
			}
		}

		$total      += $qty;
		$validated[] = array(
			'product_id'   => $item_product->get_id(),
			'variation_id' => $variation_id,
			'item_index'   => $item_index,
			'qty'          => $qty,
		);
	}

	if ( $total < $min_qty ) {
		return new WP_Error(
			'bundle_boss',
			sprintf(
				/* translators: 1: minimum qty, 2: product name */
				_n( 'Please choose at least %1$d item for %2$s.', 'Please choose at least %1$d items for %2$s.', $min_qty, 'bundle-boss' ),
				$min_qty,
				$item_product->get_name()
			)
		);
	}
	if ( $max_qty > 0 && $total > $max_qty ) {
		return new WP_Error(
			'bundle_boss',
			sprintf(
				/* translators: 1: maximum qty, 2: product name */
				_n( 'Please choose at most %1$d item for %2$s.', 'Please choose at most %1$d items for %2$s.', $max_qty, 'bundle-boss' ),
				$max_qty,
				$item_product->get_name()
			)
		);
	}

	return $validated;
}

// -----------------------------------------------------------------
// Shareable build links — a build encoded as a URL-safe token
// (?bb_build=…). Stateless by design: nothing is stored server-side,
// so anonymous visitors can't write to the database and links never
// expire or need cleanup. The token is only a prefill; everything is
// re-validated against the live catalogue on render and at add-to-cart.
// -----------------------------------------------------------------

/**
 * Decode a build token into a normalized build array, or null when the
 * token is malformed or belongs to a different bundle.
 *
 * Token = base64url JSON: { v:1, b:bundle_id, i:{ index:{ c:chosen_id,
 * q:qty, x:1 (optional excluded), u:{ unit:{ attr_slug:value } } } } }
 *
 * @return array{items: array<int, array{chosen:int, qty:int, excluded:bool, units:array}>}|null
 */
function bundle_boss_decode_build_token( string $token, int $bundle_id ): ?array {
	if ( '' === $token || strlen( $token ) > 4000 ) {
		return null;
	}
	$json = base64_decode( strtr( $token, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding our own URL-safe share token, validated below.
	if ( false === $json ) {
		return null;
	}
	$data = json_decode( $json, true );
	if ( ! is_array( $data )
		|| 1 !== (int) ( $data['v'] ?? 0 )
		|| (int) ( $data['b'] ?? 0 ) !== $bundle_id
		|| ! is_array( $data['i'] ?? null )
	) {
		return null;
	}

	$items = array();
	foreach ( $data['i'] as $idx => $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		$norm = array(
			'chosen'   => absint( $entry['c'] ?? 0 ),
			'qty'      => absint( $entry['q'] ?? 0 ),
			'excluded' => ! empty( $entry['x'] ),
			'units'    => array(),
		);
		if ( is_array( $entry['u'] ?? null ) ) {
			foreach ( $entry['u'] as $unit => $attrs ) {
				if ( ! is_array( $attrs ) ) {
					continue;
				}
				foreach ( $attrs as $attr => $value ) {
					if ( ! is_string( $attr ) || ! is_string( $value ) ) {
						continue;
					}
					$norm['units'][ absint( $unit ) ][ 'attribute_' . sanitize_title( $attr ) ] = sanitize_title( $value );
				}
			}
		}
		$items[ absint( $idx ) ] = $norm;
	}
	return array( 'items' => $items );
}

/** Variation prefill in the edit-prefill shape: [index][unit] = attrs. */
function bundle_boss_get_share_prefill( array $build ): array {
	$prefill = array();
	foreach ( $build['items'] as $idx => $entry ) {
		if ( ! empty( $entry['units'] ) ) {
			$prefill[ $idx ] = $entry['units'];
		}
	}
	return $prefill;
}

/** Quantity prefill: [index => qty] for slots the build sets a qty on. */
function bundle_boss_get_share_qtys( array $build ): array {
	$qtys = array();
	foreach ( $build['items'] as $idx => $entry ) {
		if ( $entry['qty'] > 0 ) {
			$qtys[ $idx ] = $entry['qty'];
		}
	}
	return $qtys;
}

/** Included item indexes (everything the build doesn't mark excluded). */
function bundle_boss_get_share_included_items( array $build, array $bundle_items ): array {
	$included = array();
	foreach ( $bundle_items as $idx => $item ) {
		if ( empty( $build['items'][ $idx ]['excluded'] ) ) {
			$included[] = (int) $idx;
		}
	}
	return $included;
}

/** Chosen-product map [index => product_id] from a build. */
function bundle_boss_get_share_chosen( array $build ): array {
	$chosen = array();
	foreach ( $build['items'] as $idx => $entry ) {
		if ( $entry['chosen'] > 0 ) {
			$chosen[ $idx ] = $entry['chosen'];
		}
	}
	return $chosen;
}

/**
 * Natural size ordinal for a size label/slug, or null when unrecognised. Covers
 * XS..8XL (both "2XL" and "XXL" notations), the S/M/L words, and numeric/waist
 * sizes ("30", "32W"). Case- and separator-insensitive.
 */
function bundle_boss_size_rank( $value ): ?float {
	$s = str_replace( array( ' ', '-', '_' ), '', strtolower( trim( (string) $value ) ) );
	static $words = array(
		'xxs' => 5, 'xs' => 10, 'extrasmall' => 10, 's' => 20, 'small' => 20, 'sm' => 20,
		'm' => 30, 'medium' => 30, 'med' => 30, 'l' => 40, 'large' => 40, 'lg' => 40,
		'xl' => 50, 'extralarge' => 50, 'xxl' => 60, '2xl' => 60, 'xxxl' => 70, '3xl' => 70,
		'xxxxl' => 80, '4xl' => 80, 'xxxxxl' => 90, '5xl' => 90, '6xl' => 100, '7xl' => 110, '8xl' => 120,
		'onesize' => 900, 'os' => 900, 'freesize' => 900,
	);
	if ( isset( $words[ $s ] ) ) {
		return (float) $words[ $s ];
	}
	if ( preg_match( '/^(\d{1,3})w?$/', $s, $m ) ) {
		return 1000.0 + (float) $m[1]; // numeric / waist sizes, after the letter run
	}
	return null;
}

/**
 * Display-only ordering for a variable item's SIZE options in the configurator.
 * WooCommerce returns options in whatever order the merchant left them (often
 * alphabetical: "4XL, 5XL, Large, Medium, Small"), which reads wrong. When the
 * values are recognisably a size axis (most map to a size), reorder into the
 * natural run; unrecognised values keep their place, and non-size attributes are
 * returned untouched. NEVER modifies stored product data — only our render order.
 *
 * @param string[] $options Attribute option values.
 * @return string[]
 */
function bundle_boss_sort_size_options( array $options ): array {
	$n = count( $options );
	if ( $n < 3 ) {
		return $options; // too few to matter
	}
	$rows   = array();
	$ranked = 0;
	foreach ( array_values( $options ) as $i => $v ) {
		$r = bundle_boss_size_rank( $v );
		if ( null !== $r ) {
			++$ranked;
		}
		$rows[] = array( 'v' => $v, 'i' => $i, 'r' => $r );
	}
	// Only act when this really is a size axis (>= 60% recognised), so colour /
	// material / any other attribute is never reordered.
	if ( $ranked < (int) ceil( $n * 0.6 ) ) {
		return $options;
	}
	usort(
		$rows,
		static function ( $a, $b ) {
			$ra = null === $a['r'] ? PHP_FLOAT_MAX : $a['r'];
			$rb = null === $b['r'] ? PHP_FLOAT_MAX : $b['r'];
			return ( $ra === $rb ) ? ( $a['i'] <=> $b['i'] ) : ( $ra <=> $rb );
		}
	);
	return array_map( static function ( $row ) { return $row['v']; }, $rows );
}

/**
 * Apply size ordering to whichever axis of a variable item's attribute map is a
 * size axis (display-only). A `bundle_boss_auto_sort_sizes` filter (default on)
 * lets a site turn it off wholesale.
 *
 * @param array<string,string[]> $attributes attribute_slug => option values.
 * @return array<string,string[]>
 */
function bundle_boss_sort_size_axes( array $attributes ): array {
	if ( ! apply_filters( 'bundle_boss_auto_sort_sizes', true ) ) {
		return $attributes;
	}
	foreach ( $attributes as $slug => $opts ) {
		if ( is_array( $opts ) ) {
			$attributes[ $slug ] = bundle_boss_sort_size_options( $opts );
		}
	}
	return $attributes;
}

/**
 * Render the configuration UI for one bundle item product — the qty stepper,
 * "all the same" toggle and per-unit variation pickers (variable products),
 * or the simple-item price block. Used by the product page template for
 * fixed items and by the Builder's chooser endpoint for chosen products.
 *
 * @param int|string $item_index    Index within the bundle's items.
 * @param WC_Product $item_product  The (fixed or chosen) product to configure.
 * @param array      $item          The bundle item config row.
 * @param array      $prefill_units Edit/share prefill: unit => attribute map.
 * @param int        $prefill_qty   Edit/share quantity for simple range items
 *                                  (variable units restore via $prefill_units).
 */
function bundle_boss_render_item_config( $item_index, WC_Product $item_product, array $item, array $prefill_units = array(), int $prefill_qty = 0, string $unit_layout = 'stacked' ) {
	$min_qty   = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
	$max_qty   = bundle_boss_item_effective_max( $item, $item_product );
	$has_range = $max_qty > $min_qty;
	$allowed   = $item['allowed_attributes'] ?? array();
	$use_pills = ( ( $item['variation_display'] ?? 'pills' ) !== 'dropdown' );
	$is_var    = $item_product->is_type( 'variable' );

	// Opt-in per-bundle unit layouts, and only when an item is bought in
	// quantity (single-unit + simple items always render as the stacked card).
	$unit_table = ( 'table' === $unit_layout && $is_var && $max_qty > 1 );
	$unit_cards = ( 'cards' === $unit_layout && $is_var && $max_qty > 1 );
	// The grid is a different selection model rendered by the Builder; it
	// replaces the per-unit blocks. With no renderer hooked (the free build), a
	// 'grid' setting falls back to the stacked render, so nothing ever fatals.
	$unit_grid  = ( 'grid' === $unit_layout && $is_var && $max_qty > 1 && has_action( 'bundle_boss_render_quantity_grid' ) );

	if ( $is_var ) :
		$variations    = bundle_boss_slugify_variation_attributes( $item_product->get_available_variations() );
		$filtered_vars = bundle_boss_filter_variations( $variations, $allowed );
		$attributes    = bundle_boss_sort_size_axes( $item_product->get_variation_attributes() );

		if ( $has_range ) : ?>
	<div class="bundle-item-qty-control bb-qty-row">
		<span class="bb-qty-label"><?php esc_html_e( 'Quantity', 'bundle-boss' ); ?></span>
		<div class="bb-stepper">
			<button type="button" class="bb-qty-btn bb-qty-minus" aria-label="<?php esc_attr_e( 'Decrease quantity', 'bundle-boss' ); ?>">&#8722;</button>
			<input type="number"
					class="bundle-item-qty-spinner" aria-label="<?php esc_attr_e( 'Quantity', 'bundle-boss' ); ?>"
					value="<?php echo esc_attr( $min_qty ); ?>"
					min="<?php echo esc_attr( $min_qty ); ?>"
					max="<?php echo esc_attr( $max_qty ); ?>"
					step="1" readonly>
			<button type="button" class="bb-qty-btn bb-qty-plus" aria-label="<?php esc_attr_e( 'Increase quantity', 'bundle-boss' ); ?>">&#43;</button>
		</div>
	</div>
	<?php endif; ?>

		<?php if ( $max_qty > 1 ) : ?>
	<div class="bb-same-all-row">
		<label class="bb-toggle bb-same-all-toggle"
			title="<?php esc_attr_e( 'Configure once and every unit follows. Switch off afterwards to adjust single units.', 'bundle-boss' ); ?>">
			<input type="checkbox" class="bb-same-all-check">
			<span class="bb-toggle-track"><span class="bb-toggle-thumb"></span></span>
			<span class="bb-same-all-text"><?php esc_html_e( 'All the same', 'bundle-boss' ); ?></span>
		</label>
	</div>
	<?php endif; ?>

	<?php
	// Shared "Personalise all" options sit above the per-unit blocks (set once
	// for the whole set), for every multi-unit layout (stacked, cards, table).
	if ( $is_var && $max_qty > 1 ) {
		do_action( 'bundle_boss_item_fields', $item_index, $item, $item_product );
	}
	if ( $unit_grid ) :
			do_action( 'bundle_boss_render_quantity_grid', $item_index, $item_product, $item, $filtered_vars, $min_qty, $max_qty );
		elseif ( $unit_table ) :
		// Precompute each attribute's display options once; the header row and
		// every unit row read from this so the columns stay in lockstep. The
		// input names below are byte-identical to the stacked render, so cart,
		// order, validation and pricing are unaffected by the layout choice.
		$bb_attr_cols = array();
		foreach ( $attributes as $bb_attr_name => $bb_options ) {
			$bb_slug      = sanitize_title( $bb_attr_name );
			$bb_allowed   = ! empty( $allowed[ $bb_slug ] ) ? $allowed[ $bb_slug ] : array();
			$bb_disp_opts = empty( $bb_allowed )
				? $bb_options
				: array_filter( $bb_options, fn( $o ) => in_array( sanitize_title( $o ), $bb_allowed, true ) );
			$bb_is_tax    = taxonomy_exists( $bb_attr_name );
			$bb_labels    = array();
			$bb_swatches  = array();
			foreach ( $bb_disp_opts as $bb_opt ) {
				if ( $bb_is_tax ) {
					$bb_term              = get_term_by( 'slug', $bb_opt, $bb_attr_name );
					$bb_labels[ $bb_opt ] = $bb_term ? $bb_term->name : $bb_opt;
					if ( $bb_term ) {
						$bb_sw = get_term_meta( $bb_term->term_id, 'bundle_boss_swatch_colour', true );
						if ( $bb_sw ) {
							$bb_swatches[ $bb_opt ] = $bb_sw;
						}
					}
				} else {
					$bb_labels[ $bb_opt ] = $bb_opt;
				}
			}
			$bb_attr_cols[ $bb_attr_name ] = array(
				'slug'     => $bb_slug,
				'label'    => wc_attribute_label( $bb_attr_name ),
				'options'  => $bb_disp_opts,
				'labels'   => $bb_labels,
				'swatches' => $bb_swatches,
			);
		}
		?>
	<div class="bb-units-table-wrap">
	<table class="bundle-item-units bb-units-table"
		data-item-index="<?php echo esc_attr( $item_index ); ?>"
		data-product-id="<?php echo esc_attr( $item_product->get_id() ); ?>"
		data-variations="<?php echo esc_attr( wp_json_encode( $filtered_vars ) ); ?>"
		data-min-qty="<?php echo esc_attr( $min_qty ); ?>"
		data-max-qty="<?php echo esc_attr( $max_qty ); ?>">
		<thead>
			<tr>
				<th class="bb-col-num" scope="col">#</th>
				<?php foreach ( $bb_attr_cols as $bb_col ) : ?>
				<th class="bb-col-attr" scope="col"><?php echo esc_html( $bb_col['label'] ); ?></th>
				<?php endforeach; ?>
				<?php
				/** Per-unit personalisation column headers (Builder fills these; no-op otherwise). */
				do_action( 'bundle_boss_unit_field_headers', $item_index, $item, $item_product );
				?>
				<th class="bb-col-thumb" scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Preview', 'bundle-boss' ); ?></span></th>
				<th class="bb-col-price" scope="col"><?php esc_html_e( 'Price', 'bundle-boss' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			for ( $unit = 0; $unit < $max_qty; $unit++ ) :
				$unit_prefill = $prefill_units[ $unit ] ?? array();
				$is_extra     = $unit >= $min_qty;
				?>
			<tr class="bundle-item-unit <?php echo $is_extra ? 'bundle-unit-extra' : ''; ?>"
				data-unit="<?php echo esc_attr( $unit ); ?>"
				<?php echo $is_extra ? 'style="display:none;"' : ''; ?>>
				<td class="bb-col-num" data-label=""><?php echo esc_html( $unit + 1 ); ?></td>
				<?php
				foreach ( $bb_attr_cols as $bb_col ) :
					$attr_slug    = $bb_col['slug'];
					$display_opts = $bb_col['options'];
					$opt_labels   = $bb_col['labels'];
					$opt_swatches = $bb_col['swatches'];
					$selected_val = $unit_prefill[ 'attribute_' . $attr_slug ] ?? '';
					?>
				<td class="bb-cell-attr" data-label="<?php echo esc_attr( $bb_col['label'] ); ?>">
					<div class="bb-select-wrap">
						<select name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][<?php echo esc_attr( $unit ); ?>][attribute_<?php echo esc_attr( $attr_slug ); ?>]"
								class="bundle-attr-select bb-dropdown"
								data-attribute="attribute_<?php echo esc_attr( $attr_slug ); ?>">
							<option value=""><?php esc_html_e( 'Choose…', 'bundle-boss' ); ?></option>
							<?php foreach ( $display_opts as $opt ) : ?>
								<option value="<?php echo esc_attr( sanitize_title( $opt ) ); ?>"
									<?php selected( sanitize_title( $opt ), sanitize_title( $selected_val ) ); ?>>
									<?php echo esc_html( $opt_labels[ $opt ] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
				</td>
				<?php endforeach; ?>
				<?php
				/** Per-unit personalisation cells, one <td> per field (Builder; no-op otherwise). */
				do_action( 'bundle_boss_unit_fields', $item_index, $unit, $item, $item_product, 'table-cell' );
				?>
				<td class="bb-col-thumb" data-label="">
					<div class="bundle-unit-thumb bb-var-thumb"><img src="" alt="" style="display:none;"></div>
				</td>
				<td class="bb-col-price" data-label="<?php esc_attr_e( 'Price', 'bundle-boss' ); ?>">
					<div class="bundle-item-price bb-unit-price"></div>
					<div class="bundle-unit-stock bb-stock-badge" style="display:none;"></div>
					<input type="hidden"
							class="bundle-variation-id"
							name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][<?php echo esc_attr( $unit ); ?>][variation_id]"
							value="">
				</td>
			</tr>
			<?php endfor; ?>
		</tbody>
	</table>
	</div>
	<?php else : ?>
	<div class="bundle-item-units<?php echo $unit_cards ? ' bb-units-cards' : ''; ?>"
		data-item-index="<?php echo esc_attr( $item_index ); ?>"
		data-product-id="<?php echo esc_attr( $item_product->get_id() ); ?>"
		data-variations="<?php echo esc_attr( wp_json_encode( $filtered_vars ) ); ?>"
		data-min-qty="<?php echo esc_attr( $min_qty ); ?>"
		data-max-qty="<?php echo esc_attr( $max_qty ); ?>">

		<?php
		for ( $unit = 0; $unit < $max_qty; $unit++ ) :
			$unit_prefill = $prefill_units[ $unit ] ?? array();
			$is_extra     = $unit >= $min_qty;
			?>
		<div class="bundle-item-unit <?php echo $is_extra ? 'bundle-unit-extra' : ''; ?>"
			data-unit="<?php echo esc_attr( $unit ); ?>"
			<?php echo $is_extra ? 'style="display:none;"' : ''; ?>>

			<?php if ( $max_qty > 1 ) : ?>
			<div class="bb-unit-label"><?php /* translators: %d: unit number */ echo esc_html( sprintf( __( 'Item %d', 'bundle-boss' ), $unit + 1 ) ); ?></div>
			<?php endif; ?>

			<?php
			foreach ( $attributes as $attr_name => $options ) :
				$attr_slug    = sanitize_title( $attr_name );
				$allowed_opts = ! empty( $allowed[ $attr_slug ] ) ? $allowed[ $attr_slug ] : array();
				$display_opts = empty( $allowed_opts )
					? $options
					: array_filter( $options, fn( $o ) => in_array( sanitize_title( $o ), $allowed_opts, true ) );
				$selected_val = $unit_prefill[ 'attribute_' . $attr_slug ] ?? '';

				// Resolve taxonomy term slugs → display names (e.g. 'red' → 'Red')
				// and collect swatch colours where set on the term.
				$is_taxonomy  = taxonomy_exists( $attr_name );
				$opt_labels   = array();
				$opt_swatches = array();
				foreach ( $display_opts as $_opt ) {
					if ( $is_taxonomy ) {
						$_term               = get_term_by( 'slug', $_opt, $attr_name );
						$opt_labels[ $_opt ] = $_term ? $_term->name : $_opt;
						if ( $_term ) {
							$_sw = get_term_meta( $_term->term_id, 'bundle_boss_swatch_colour', true );
							if ( $_sw ) {
								$opt_swatches[ $_opt ] = $_sw;
							}
						}
					} else {
						$opt_labels[ $_opt ] = $_opt;
					}
				}
				?>
			<div class="bundle-item-attribute bb-attr-group">
				<span class="bb-attr-name"><?php echo esc_html( wc_attribute_label( $attr_name ) ); ?></span>

				<?php if ( $use_pills ) : ?>
				<select name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][<?php echo esc_attr( $unit ); ?>][attribute_<?php echo esc_attr( $attr_slug ); ?>]"
						class="bundle-attr-select"
						data-attribute="attribute_<?php echo esc_attr( $attr_slug ); ?>"
						style="display:none;">
					<option value=""></option>
					<?php foreach ( $display_opts as $opt ) : ?>
						<option value="<?php echo esc_attr( sanitize_title( $opt ) ); ?>"
							<?php selected( sanitize_title( $opt ), sanitize_title( $selected_val ) ); ?>>
							<?php echo esc_html( $opt_labels[ $opt ] ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<div class="bb-chips" data-for-select="attribute_<?php echo esc_attr( $attr_slug ); ?>">
					<?php
					foreach ( $display_opts as $opt ) :
						$slug    = sanitize_title( $opt );
						$is_sel  = $slug === sanitize_title( $selected_val );
						$swatch  = $opt_swatches[ $opt ] ?? '';
						if ( '' === $swatch ) {
							$swatch = bundle_boss_swatch_from_name( $opt_labels[ $opt ] ?? $opt );
						}
						$classes = 'bb-chip' . ( $swatch ? ' bb-chip--swatch' : '' ) . ( $is_sel ? ' is-selected' : '' );
						?>
					<button type="button"
							class="<?php echo esc_attr( $classes ); ?>"
							data-value="<?php echo esc_attr( $slug ); ?>"
							data-label="<?php echo esc_attr( $opt_labels[ $opt ] ); ?>"
							aria-label="<?php echo esc_attr( $opt_labels[ $opt ] ); ?>"
							aria-pressed="<?php echo $is_sel ? 'true' : 'false'; ?>">
						<?php if ( $swatch ) : ?>
						<span class="bb-swatch-dot" style="background:<?php echo esc_attr( $swatch ); ?>"></span>
						<?php else : ?>
							<?php echo esc_html( $opt_labels[ $opt ] ); ?>
						<?php endif; ?>
					</button>
					<?php endforeach; ?>
				</div>
				<?php else : ?>
				<div class="bb-select-wrap">
					<select name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][<?php echo esc_attr( $unit ); ?>][attribute_<?php echo esc_attr( $attr_slug ); ?>]"
							class="bundle-attr-select bb-dropdown"
							data-attribute="attribute_<?php echo esc_attr( $attr_slug ); ?>">
						<option value=""><?php esc_html_e( 'Choose…', 'bundle-boss' ); ?></option>
						<?php foreach ( $display_opts as $opt ) : ?>
							<option value="<?php echo esc_attr( sanitize_title( $opt ) ); ?>"
								<?php selected( sanitize_title( $opt ), sanitize_title( $selected_val ) ); ?>>
								<?php echo esc_html( $opt_labels[ $opt ] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
				<?php endif; ?>
			</div>
			<?php endforeach; ?>

			<?php
			/**
			 * Per-unit fields hook — Builder personalisation add-ons render here.
			 * No-op with no subscriber and when this item defines no add-ons.
			 */
			do_action( 'bundle_boss_unit_fields', $item_index, $unit, $item, $item_product );
			?>

			<div class="bb-unit-footer">
				<div class="bundle-unit-thumb bb-var-thumb">
					<img src="" alt="" style="display:none;">
				</div>
				<div class="bundle-item-price bb-unit-price"></div>
				<div class="bundle-unit-stock bb-stock-badge" style="display:none;"></div>
			</div>

			<input type="hidden"
					class="bundle-variation-id"
					name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][<?php echo esc_attr( $unit ); ?>][variation_id]"
					value="">

		</div>
		<?php endfor; ?>
	</div>
	<?php endif; ?>

		<?php
	else :
		// The figure the shop shows for this product, in the store's chosen tax
		// basis — so an item's price here reads exactly as it does on the shop
		// page, and the running total the JS sums out of data-unit-price agrees
		// with the bundle's own price. Charging never reads this: the cart
		// re-prices the line from the raw component prices server-side (see
		// bundle_boss_set_cart_item_price). Variable items already come through
		// WooCommerce's own tax-aware `display_price`, so they need no
		// equivalent here.
		$price       = bundle_boss_price_to_display( $item_product, (float) $item_product->get_price() );
		$initial_qty = $prefill_qty > 0
			? max( $min_qty, min( $max_qty, $prefill_qty ) )
			: $min_qty;
		?>
		<?php if ( $has_range ) : ?>
	<div class="bundle-item-qty-control bb-qty-row">
		<span class="bb-qty-label"><?php esc_html_e( 'Quantity', 'bundle-boss' ); ?></span>
		<div class="bb-stepper">
			<button type="button" class="bb-qty-btn bb-qty-minus" aria-label="<?php esc_attr_e( 'Decrease quantity', 'bundle-boss' ); ?>">&#8722;</button>
			<input type="number"
					class="bundle-item-qty-spinner" aria-label="<?php esc_attr_e( 'Quantity', 'bundle-boss' ); ?>"
					name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][simple_qty]"
					value="<?php echo esc_attr( $initial_qty ); ?>"
					min="<?php echo esc_attr( $min_qty ); ?>"
					max="<?php echo esc_attr( $max_qty ); ?>"
					step="1" readonly>
			<button type="button" class="bb-qty-btn bb-qty-plus" aria-label="<?php esc_attr_e( 'Increase quantity', 'bundle-boss' ); ?>">&#43;</button>
		</div>
	</div>
	<?php endif; ?>
	<div class="bundle-simple-item"
		data-unit-price="<?php echo esc_attr( $price ); ?>"
		data-min-quantity="<?php echo esc_attr( $min_qty ); ?>"
		data-max-quantity="<?php echo esc_attr( $max_qty ); ?>"
		data-quantity="<?php echo esc_attr( $initial_qty ); ?>">
		<div class="bundle-item-price bb-simple-price">
			<?php echo wp_kses_post( wc_price( $price * $initial_qty ) ); ?>
		</div>
	</div>
		<?php
	endif;

	/**
	 * Per-item fields hook: item-scope add-ons, and the only add-on hook for
	 * simple items (which have no per-unit rendering). Multi-unit variable items
	 * already render this above the units (shared options at the top), so fire it
	 * here only otherwise (simple or single-unit). No-op with no subscriber.
	 */
	if ( ! ( $is_var && $max_qty > 1 ) ) {
		do_action( 'bundle_boss_item_fields', $item_index, $item, $item_product );
	}
}

/**
 * Cheap per-bundle cart count (no totals recalc): how many of this bundle are
 * in the cart, summing line quantities. Used at render time to seed the tray's
 * building-state tier projection without the cost of calculate_totals().
 */
function bundle_boss_bundle_cart_count( int $bundle_id ): int {
	$count = 0;
	if ( WC()->cart ) {
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( (int) ( $item['bundle_boss']['bundle_id'] ?? 0 ) === $bundle_id ) {
				$count += max( 1, (int) ( $item['quantity'] ?? 1 ) );
			}
		}
	}
	return $count;
}

/**
 * Post-add "order so far" state for one bundle: how many of it are now in the
 * cart, the running subtotal for those lines, and the tier progress (the
 * discount currently unlocked + the next tier within reach). Powers the
 * product-page order tray, reusing the same per-bundle counting and tier
 * methods the cart pricing uses so the numbers always agree.
 */
/**
 * A short "what's inside" summary of a bundle line's selections: the total unit
 * count and the distinct product names, for the order-tray box rows. Defensive
 * about the varied selection shapes (simple units, choice slots, grid quantities).
 *
 * @return array{count:int,names:string[]}
 */
function bundle_boss_summarise_selections( array $selections ): array {
	$count = 0;
	$names = array();

	foreach ( $selections as $sel ) {
		if ( ! is_array( $sel ) ) {
			continue;
		}
		$pid = (int) ( $sel['variation_id'] ?? 0 );
		if ( ! $pid ) {
			$pid = (int) ( $sel['product_id'] ?? $sel['chosen_product_id'] ?? 0 );
		}
		if ( ! $pid ) {
			continue;
		}
		$count += max( 1, (int) ( $sel['qty'] ?? $sel['quantity'] ?? 1 ) );

		$product = wc_get_product( $pid );
		if ( $product ) {
			$name           = $product->is_type( 'variation' ) ? wp_strip_all_tags( $product->get_title() ) : $product->get_name();
			$names[ $name ] = true;
		}
	}

	return array(
		'count' => $count,
		'names' => array_keys( $names ),
	);
}

/**
 * The one line that tells two boxes of the same bundle apart: variation
 * values plus typed personalisation, resolved to labels and truncated.
 * "250g · STEFANOS" next to "1kg · MARIA" is identity without clutter;
 * a line with no options and no personalisation stays blank.
 */
function bundle_boss_line_detail( array $selections ): string {
	$bits = array();

	foreach ( $selections as $sel ) {
		$vid = (int) ( $sel['variation_id'] ?? 0 );
		if ( $vid ) {
			$v = wc_get_product( $vid );
			if ( $v ) {
				$flat = wc_get_formatted_variation( $v, true, false );
				if ( $flat ) { $bits[] = $flat; }
			}
		}
		// Validated selections store personalisation as entry rows
		// ({key,label,value,display,fee}) with display already resolved:
		// select keys to option labels, uploads to file names. A checkbox's
		// display is just "Yes", so its field label identifies it instead.
		foreach ( (array) ( $sel['addons'] ?? array() ) as $a ) {
			if ( ! is_array( $a ) ) { continue; }
			$display = trim( (string) ( $a['display'] ?? '' ) );
			if ( '' === $display ) { continue; }
			if ( '1' === (string) ( $a['value'] ?? '' ) && __( 'Yes', 'bundle-boss' ) === $display ) {
				$display = trim( (string) ( $a['label'] ?? '' ) ) ?: $display;
			}
			$bits[] = $display;
		}
	}

	$out = implode( ' · ', array_values( array_unique( array_filter( $bits ) ) ) );
	if ( function_exists( 'mb_substr' ) && mb_strlen( $out ) > 64 ) {
		$out = mb_substr( $out, 0, 61 ) . '...';
	}
	return $out;
}

function bundle_boss_bundle_cart_state( int $bundle_id ): array {
	$count    = 0;
	$subtotal = 0.0;
	$full     = 0.0; // the same boxes at full component price — powers "You save"
	$lines    = array();

	$bundle = wc_get_product( $bundle_id );
	$thumb  = ( $bundle && $bundle->get_image_id() )
		? (string) wp_get_attachment_image_url( $bundle->get_image_id(), 'woocommerce_thumbnail' )
		: '';

	if ( WC()->cart ) {
		// line_subtotal is only populated once totals are calculated, and
		// add_to_cart() doesn't do that itself — so recalc first (this also
		// runs our tier price filter, so the subtotal reflects the tier).
		WC()->cart->calculate_totals();

		// Every figure below has to land in the SAME tax basis, and in the one
		// the shop displays — the tray sits directly under the bundle's own
		// price, and the browser subtracts these two for "You save".
		// line_subtotal is always ex-tax, while the raw component prices follow
		// the store's "enter prices inclusive of tax" setting. On a tax-
		// inclusive store the two therefore disagreed by exactly the VAT, and
		// subtracting them left the VAT sitting in the saving. See
		// TrayTaxBasisTest.
		$show_incl = 'incl' === get_option( 'woocommerce_tax_display_shop' );

		foreach ( WC()->cart->get_cart() as $ckey => $item ) {
			if ( (int) ( $item['bundle_boss']['bundle_id'] ?? 0 ) !== $bundle_id ) {
				continue;
			}
			$line_qty = max( 1, (int) ( $item['quantity'] ?? 1 ) );
			// WooCommerce has already worked this line's tax out against the
			// real rates, so taking its figure keeps the tray penny-identical
			// to the cart instead of re-deriving the tax here.
			$line_sub = (float) ( $item['line_subtotal'] ?? 0 )
				+ ( $show_incl ? (float) ( $item['line_subtotal_tax'] ?? 0 ) : 0.0 );
			$count    += $line_qty;
			$subtotal += $line_sub;

			// Full price = the components at 0% discount, matching what the
			// building state shows as "was" — so the saving reads the same
			// before and after adding. Converted to the display basis for the
			// same reason as the subtotal above: these two get subtracted.
			if ( function_exists( 'bundle_boss_calc_selections_price' ) ) {
				$raw_full = bundle_boss_calc_selections_price( (array) ( $item['bundle_boss']['selections'] ?? array() ), 0.0, $bundle ) * $line_qty;
				$full    += ( $bundle instanceof WC_Product )
					? bundle_boss_price_to_display( $bundle, $raw_full )
					: $raw_full;
			}

			$summary = bundle_boss_summarise_selections( (array) ( $item['bundle_boss']['selections'] ?? array() ) );
			$lines[] = array(
				'key'        => (string) $ckey,
				'qty'        => $line_qty,
				'count'      => $summary['count'],
				'names'      => array_slice( $summary['names'], 0, 3 ),
				'detail'     => bundle_boss_line_detail( (array) ( $item['bundle_boss']['selections'] ?? array() ) ),
				'price_html' => html_entity_decode( wp_strip_all_tags( wc_price( $line_sub ) ), ENT_QUOTES, 'UTF-8' ),
				'thumb'      => $thumb,
				'edit_url'   => add_query_arg( array( 'bb_edit_key' => $ckey ), get_permalink( $bundle_id ) ),
			);
		}
	}

	$tier = array(
		'current_pct' => 0.0,
		'next'        => null,
		'percent'     => 0,
	);
	if ( $bundle && $bundle->is_type( 'bundle' ) ) {
		$current             = $bundle->get_tier_discount( $count );
		$tier['current_pct'] = ( null !== $current ) ? (float) $current : 0.0;

		$next = $bundle->get_next_tier( $count );
		if ( $next ) {
			$min_qty         = (int) $next['min_qty'];
			$tier['next']    = array(
				'needed' => max( 0, $min_qty - $count ),
				'pct'    => (float) $next['discount_pct'],
			);
			$tier['percent'] = $min_qty > 0 ? min( 100, (int) round( $count / $min_qty * 100 ) ) : 0;
		} elseif ( $tier['current_pct'] > 0 ) {
			$tier['percent'] = 100; // Top tier reached — bar full.
		}
	}

	return array(
		'count'         => $count,
		'subtotal'      => $subtotal,
		'full'          => $full,
		// Decode entities (wc_price yields "&pound;3.75") so the tray can set it
		// as plain textContent and still render the real symbol.
		'subtotal_html' => html_entity_decode( wp_strip_all_tags( wc_price( $subtotal ) ), ENT_QUOTES, 'UTF-8' ),
		'tier'          => $tier,
		'lines'         => $lines,
	);
}

/**
 * Whether a bundle gives the shopper any choice to make — choice/box slots,
 * optional items, quantity ranges, variable products, personalisation fields
 * or gift options. A NON-configurable ("fixed") bundle produces an identical
 * box every time, so identical adds merge into one basket line and the order
 * tray offers a quantity on that line rather than edit / build-a-new (there
 * is nothing to edit and nothing different to build).
 */
function bundle_boss_bundle_is_configurable( $product ): bool {
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'bundle' ) ) {
		return false;
	}

	$configurable = false;
	$items        = (array) $product->get_bundle_items();

	if ( function_exists( 'bundle_boss_has_choice_items' ) && bundle_boss_has_choice_items( $items ) ) {
		$configurable = true;
	}

	if ( ! $configurable ) {
		foreach ( $items as $item ) {
			$min = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
			$max = (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 1 );
			if ( ! empty( $item['optional'] ) || 0 === $max || $max > $min ) {
				$configurable = true;
				break;
			}
			// Personalisation: boxes differ by what's typed. Read the addons
			// straight off the stored item so the answer is IDENTICAL in every
			// context (storefront, AJAX, CLI, cron) — routing this through the
			// Pro helper made the verdict depend on which files were loaded,
			// and a context that misread "configurable" as "fixed" suppressed
			// edit links and invited fixed-style merging.
			if ( ! empty( $item['addons'] ) && is_array( $item['addons'] ) ) {
				$configurable = true;
				break;
			}
			$item_product = wc_get_product( bundle_boss_localize_product_id( (int) ( $item['product_id'] ?? 0 ) ) );
			if ( $item_product && $item_product->is_type( 'variable' ) ) {
				$configurable = true;
				break;
			}
		}
	}

	// Gift options are per-box choices too (message, wrap).
	if ( ! $configurable && 'yes' === $product->get_meta( '_bundle_gift_enabled' ) ) {
		$configurable = true;
	}

	// Whole-order personalisation is personalisation: two orders of the same
	// bundle differ by the logo uploaded against them, exactly as item-level
	// add-ons differ by the name typed on them. Read off the stored meta for
	// the same reason as the item addons above — the verdict must not depend on
	// which files a context happens to load.
	// Calling this "fixed" did real damage: identical adds merged into one
	// quantity-N line, which charged a once-only fee once per unit, and the
	// merged line got no edit link, so nobody could correct a wrong logo.
	if ( ! $configurable ) {
		$order_addons = $product->get_meta( '_bundle_order_addons' );
		if ( ! empty( $order_addons ) && is_array( $order_addons ) ) {
			$configurable = true;
		}
	}

	return (bool) apply_filters( 'bundle_boss_bundle_is_configurable', $configurable, $product );
}

/**
 * The shopper-facing noun for a bundle ("box", "bundle", "kit", "hamper"…),
 * so the order tray copy fits the shop. Merchant setting first (singular +
 * plural); otherwise auto: "box" for build-a-box/box-mode bundles, "bundle"
 * for everything else. Filterable via 'bundle_boss_noun'.
 *
 * @param WC_Product|null $product The bundle, for the auto default.
 * @param bool            $plural  Return the plural form.
 */
function bundle_boss_bundle_noun( $product = null, bool $plural = false ): string {
	$sing = trim( (string) get_option( 'bundle_boss_noun_singular', '' ) );
	$plur = trim( (string) get_option( 'bundle_boss_noun_plural', '' ) );

	if ( '' === $sing ) {
		$is_box = false;
		if ( $product instanceof WC_Product && $product->is_type( 'bundle' ) && function_exists( 'bundle_boss_item_is_box' ) ) {
			foreach ( (array) $product->get_bundle_items() as $it ) {
				if ( bundle_boss_item_is_box( $it ) ) {
					$is_box = true;
					break;
				}
			}
		}
		$sing = $is_box ? _x( 'box', 'bundle noun, singular', 'bundle-boss' ) : _x( 'bundle', 'bundle noun, singular', 'bundle-boss' );
		$plur = $is_box ? _x( 'boxes', 'bundle noun, plural', 'bundle-boss' ) : _x( 'bundles', 'bundle noun, plural', 'bundle-boss' );
	} elseif ( '' === $plur ) {
		$plur = $sing . 's';
	}

	return (string) apply_filters( 'bundle_boss_noun', $plural ? $plur : $sing, $plural, $product );
}

function bundle_boss_ajax_add_to_cart() {
	check_ajax_referer( 'bundle_boss_add_to_cart', 'nonce' );

	$bundle_id = absint( wp_unslash( $_POST['bundle_id'] ?? 0 ) );
	$product   = wc_get_product( $bundle_id );

	if ( ! $product || ! $product->is_type( 'bundle' ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid bundle.', 'bundle-boss' ) ) );
	}

	// Deep-sanitize on receipt (textarea-safe so multi-line add-on values
	// survive); each selection is then re-validated and type-cast in
	// bundle_boss_validate_selections().
	$raw_selections = map_deep( wp_unslash( $_POST['bundle_selections'] ?? array() ), 'sanitize_textarea_field' );
	if ( ! is_array( $raw_selections ) ) {
		wp_send_json_error( array( 'message' => __( 'No selections received.', 'bundle-boss' ) ) );
	}

	// Edit key — needed for cart stock counting so we don't penalise the
	// customer for stock already held by the item they're replacing.
	$edit_key = sanitize_text_field( wp_unslash( $_POST['edit_key'] ?? '' ) );

	$validated = bundle_boss_validate_selections( $product, $raw_selections, $edit_key );
	if ( is_wp_error( $validated ) ) {
		wp_send_json_error( array( 'message' => $validated->get_error_message() ) );
	}

	// ---- Developer hook: allow code to inspect/modify before cart add ----
	do_action( 'bundle_boss_before_add_to_cart', $bundle_id, $validated );

	// ---- Handle edit: remove the old single bundle cart item ----
	if ( $edit_key ) {
		WC()->cart->remove_cart_item( $edit_key );
	}

	// ---- Add the bundle (quantity: buy-more-bundles tier support) ----
	// Only meaningful on tiered bundles (the product page shows the stepper
	// there); clamped so a hand-crafted POST can't add an absurd quantity.
	$bundle_name = $product->get_name();
	$discount    = $product->get_bundle_discount();
	$qty         = max( 1, min( 999, absint( wp_unslash( $_POST['bundle_quantity'] ?? 1 ) ) ) );

	$added = WC()->cart->add_to_cart(
		$bundle_id,
		$qty,
		0,
		array(),
		array(
			'bundle_boss' => array(
				'bundle_id'   => $bundle_id,
				'bundle_name' => $bundle_name,
				'discount'    => $discount,
				'selections'  => $validated,
			),
		)
	);

	if ( ! $added ) {
		$notices = wc_get_notices( 'error' );
		$msg     = ! empty( $notices ) ? wp_strip_all_tags( $notices[0]['notice'] ) : __( 'Could not add bundle to cart.', 'bundle-boss' );
		wc_clear_notices();
		wp_send_json_error( array( 'message' => $msg ) );
	}

	// ---- Developer hook: fires after successful cart add ----
	do_action( 'bundle_boss_after_add_to_cart', $added, $bundle_id, $validated );

	// Fixed bundles: sweep any legacy duplicate lines (pre-merge carts have
	// per-line 'unique' ids whose old keys dodge WooCommerce's native merge),
	// so the tray state below never shows two identical rows. May absorb the
	// just-added line into an older one — cart_item_key is only consumed by
	// edit flows, which fixed bundles never enter.
	bundle_boss_consolidate_fixed_lines();

	// Line-level sanity cap: merging sums quantities, which can push a line
	// past the per-request clamp — cap it like every other quantity input.
	foreach ( WC()->cart->get_cart() as $bb_line_key => $bb_line ) {
		if ( (int) ( $bb_line['bundle_boss']['bundle_id'] ?? 0 ) === $bundle_id && (int) ( $bb_line['quantity'] ?? 0 ) > 999 ) {
			WC()->cart->set_quantity( $bb_line_key, 999, true );
		}
	}

	wp_send_json_success(
		array(
			'cart_url'      => wc_get_cart_url(),
			'cart_count'    => WC()->cart->get_cart_contents_count(),
			// The new line's key — edit mode swaps its stale key for this one
			// so a repeated Update replaces again instead of adding.
			'cart_item_key' => $added,
			'added_qty'     => $qty,
			// "Order so far" state for the product-page panel: running count,
			// subtotal and tier progress for this bundle.
			'bundle'        => bundle_boss_bundle_cart_state( $bundle_id ),
			/* translators: %s: bundle name */
			'message'       => sprintf( __( '"%s" has been added to your cart.', 'bundle-boss' ), $bundle_name ),
		)
	);
}

/**
 * Remove a box, or change its quantity, from the product-page order tray, then
 * return the refreshed cart state so the tray re-renders. Only ever touches a
 * bundle_boss line of the given bundle, verified by cart key.
 */
function bundle_boss_ajax_update_line() {
	check_ajax_referer( 'bundle_boss_add_to_cart', 'nonce' );

	$bundle_id = absint( wp_unslash( $_POST['bundle_id'] ?? 0 ) );
	$key       = sanitize_text_field( wp_unslash( $_POST['cart_key'] ?? '' ) );
	$op        = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
	$qty       = max( 0, min( 999, absint( wp_unslash( $_POST['qty'] ?? 0 ) ) ) );

	if ( ! WC()->cart || '' === $key ) {
		wp_send_json_error( array( 'message' => __( 'Could not update your basket.', 'bundle-boss' ) ) );
	}

	$item = WC()->cart->get_cart_item( $key );
	// Guard: only ever act on a bundle_boss line of THIS bundle. If the line is
	// already gone (removed in another tab), just re-sync instead of erroring.
	if ( ! $item || (int) ( $item['bundle_boss']['bundle_id'] ?? 0 ) !== $bundle_id ) {
		wp_send_json_success( array( 'bundle' => bundle_boss_bundle_cart_state( $bundle_id ) ) );
	}

	if ( 'remove' === $op || 0 === $qty ) {
		WC()->cart->remove_cart_item( $key );
	} else {
		$old_qty = max( 1, (int) ( $item['quantity'] ?? 1 ) );

		// Raising the quantity must respect component stock, exactly like
		// adding does. Apply, re-check the shared shortage source of truth,
		// and roll back with the message rather than letting the tray promise
		// boxes the components cannot fill (cart/checkout revalidation would
		// catch it later, but by then the tray has lied to the shopper).
		$before = ( $qty > $old_qty ) ? bundle_boss_cart_component_shortages() : array();
		WC()->cart->set_quantity( $key, $qty, true );
		if ( $qty > $old_qty ) {
			$new_shortages = array_diff( bundle_boss_cart_component_shortages(), $before );
			if ( $new_shortages ) {
				WC()->cart->set_quantity( $key, $old_qty, true );
				wp_send_json_error(
					array(
						'message' => reset( $new_shortages ),
						'bundle'  => bundle_boss_bundle_cart_state( $bundle_id ),
					)
				);
			}
		}
	}

	wp_send_json_success( array( 'bundle' => bundle_boss_bundle_cart_state( $bundle_id ) ) );
}

// -----------------------------------------------------------------
// Sale badge opt-out: a promoted bundle can hide the theme's Sale
// flash while keeping the countdown, the struck-through price and the
// on-sale state everywhere else.
// -----------------------------------------------------------------

add_filter( 'woocommerce_sale_flash', 'bundle_boss_maybe_hide_sale_flash', 20, 3 );

function bundle_boss_maybe_hide_sale_flash( $html, $post, $product ) {
	if ( $product instanceof WC_Product
		&& $product->is_type( 'bundle' )
		&& 'yes' === (string) $product->get_meta( '_bundle_hide_sale_badge' ) ) {
		return '';
	}
	return $html;
}
