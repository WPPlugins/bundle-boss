<?php
defined( 'ABSPATH' ) || exit;

// -----------------------------------------------------------------
// Cart-line identity lives in includes/after-add.php
// (bundle_boss_cart_line_identity): the same bundle with the same picks
// shares one line whose quantity adds up, fixed or configurable, unless
// the line carries typed text, an upload, gift details or a fee taken
// once per line, which keep a line of their own.
// -----------------------------------------------------------------

// -----------------------------------------------------------------
// Heal duplicate fixed-bundle lines. Lines added before fixed bundles
// merged (each carrying its own legacy 'unique' id), or after a
// merchant simplifies a configurable bundle to fixed, stay separate
// forever because their cart keys were hashed from that id. On every
// cart load (and after each tray add) the lines of a non-configurable
// bundle are folded into one, so the basket and the order tray always
// show a single quantity-bearing row.
// -----------------------------------------------------------------

function bundle_boss_consolidate_fixed_lines( $cart = null ): void {
	$cart = $cart instanceof WC_Cart ? $cart : ( WC()->cart ?? null );
	if ( ! $cart ) {
		return;
	}

	// Group by the line's ACTUAL payload (bundle id + selections + any module
	// data), not by bundle id alone — lines are only ever merged when they are
	// byte-identical boxes. A misclassified bundle (e.g. personalisation that a
	// context didn't load) can therefore never have differing configurations
	// collapsed into one; the classifier below only decides WHETHER fixed-style
	// merging applies at all, never WHAT counts as identical.
	$groups = array();
	foreach ( $cart->get_cart_contents() as $key => $item ) {
		$bid = (int) ( $item['bundle_boss']['bundle_id'] ?? 0 );
		if ( ! $bid ) {
			continue;
		}
		$sig = (array) $item['bundle_boss'];
		// A line that keeps its own (typed text, a gift, a once-per-line
		// fee) is never folded into another, identical or not.
		if ( function_exists( 'bundle_boss_line_keeps_own_line' ) && bundle_boss_line_keeps_own_line( $sig ) ) {
			continue;
		}
		unset( $sig['unique'] );
		$groups[ $bid . ':' . md5( (string) wp_json_encode( $sig ) ) ][] = $key;
	}

	foreach ( $groups as $group_key => $keys ) {
		if ( count( $keys ) < 2 ) {
			continue;
		}
		$bid    = (int) strtok( $group_key, ':' );
		$bundle = wc_get_product( $bid );
		if ( ! $bundle || ! $bundle->is_type( 'bundle' ) || bundle_boss_bundle_is_configurable( $bundle ) ) {
			continue;
		}
		// Identical boxes of a fixed bundle: keep the first, absorb the rest
		// into its quantity.
		$keep = array_shift( $keys );
		$qty  = (int) ( $cart->get_cart_item( $keep )['quantity'] ?? 1 );
		foreach ( $keys as $k ) {
			$qty += (int) ( $cart->get_cart_item( $k )['quantity'] ?? 1 );
			$cart->remove_cart_item( $k );
		}
		$cart->set_quantity( $keep, min( 999, $qty ), false );
	}
}

add_action( 'woocommerce_cart_loaded_from_session', 'bundle_boss_consolidate_fixed_lines', 20 );

// -----------------------------------------------------------------
// Dynamically set bundle price before totals are calculated.
// Recalculates from live variation prices each time so price
// stays current if the admin changes a product price.
// -----------------------------------------------------------------

// -----------------------------------------------------------------
// A bundle can only enter the cart configured. Anything that adds the
// product directly — express-checkout buttons, Store API add-item,
// "order again" — skips the configurator and would create a line with
// no components, no pick list and the wrong price. Throwing here makes
// WooCommerce surface the message as a normal cart notice.
//
// A bundle with nothing to choose is configured already: its contents are
// the whole answer. Added from a list (the shop card's Add to cart, the
// Product button block, Store API add-item), its line is built here from
// those contents, through the same validation and in the same shape as an
// add from its own page, so the two are one line and one price.
// -----------------------------------------------------------------

add_filter( 'woocommerce_add_cart_item_data', 'bundle_boss_require_configuration', 10, 2 );

function bundle_boss_require_configuration( $cart_item_data, $product_id ) {
	$product = wc_get_product( $product_id );
	if ( $product && $product->is_type( 'bundle' ) && empty( $cart_item_data['bundle_boss'] ) ) {
		// A bundle with nothing in it has nothing to choose either: the words
		// its own page says, never "choose its contents on the product page"
		// (?add-to-cart= on an empty test bundle).
		if ( method_exists( $product, 'get_bundle_items' ) && ! $product->get_bundle_items() ) {
			throw new Exception( esc_html__( 'This bundle has no products configured yet.', 'bundle-boss' ) );
		}
		if ( method_exists( $product, 'has_nothing_to_choose' ) && $product->has_nothing_to_choose() ) {
			$validated = bundle_boss_validate_selections( $product, array() );
			if ( is_wp_error( $validated ) ) {
				throw new Exception( esc_html( $validated->get_error_message() ) );
			}
			$cart_item_data                = (array) $cart_item_data;
			$cart_item_data['bundle_boss'] = bundle_boss_cart_line_data( $product, $validated );
			return $cart_item_data;
		}
		throw new Exception(
			esc_html__( 'This bundle needs to be configured first. Please choose its contents on the product page.', 'bundle-boss' )
		);
	}
	return $cart_item_data;
}

// "Order again" (My Account → Orders) re-adds a past order's items to the cart.
// WooCommerce re-adds the bundle product with no configuration, which the guard
// above would reject ("needs to be configured first"). Copy the bundle's stored
// selections back so re-ordering restores the exact configured bundle.
add_filter( 'woocommerce_order_again_cart_item_data', 'bundle_boss_order_again_cart_item_data', 10, 3 );

function bundle_boss_order_again_cart_item_data( $cart_item_data, $item, $order ) {
	$selections = $item->get_meta( '_bundle_boss_selections' );
	if ( empty( $selections ) || ! is_array( $selections ) ) {
		return $cart_item_data;
	}
	$cart_item_data['bundle_boss'] = array(
		'bundle_id'   => (int) $item->get_product_id(),
		'bundle_name' => (string) $item->get_meta( '_bundle_boss_bundle_name' ),
		'discount'    => (float) $item->get_meta( '_bundle_boss_discount' ),
		'selections'  => $selections,
		'unique'      => uniqid( 'reorder-', true ),
	);

	// Restore the bundle-level options that carry money. bundle_boss_bundle_price
	// reads these off the line, so dropping them re-orders the same bundle for
	// less than it cost the first time. Only set when present, so a line saved
	// before these were persisted re-orders exactly as it does today.
	$gift = $item->get_meta( '_bundle_boss_gift' );
	if ( ! empty( $gift ) ) {
		$cart_item_data['bundle_boss']['gift'] = $gift;
	}
	$order_addons = $item->get_meta( '_bundle_boss_order_addons' );
	if ( ! empty( $order_addons ) ) {
		$cart_item_data['bundle_boss']['order_addons'] = $order_addons;
	}
	return $cart_item_data;
}

add_action( 'woocommerce_before_calculate_totals', 'bundle_boss_set_cart_item_price', 10, 1 );

// PRICED ON LOAD TOO. A request that only rebuilds the cart from the session
// (WooCommerce's side-cart refresh, a page that prints the header mini cart)
// calculates no totals, so a bundle line kept its product's own "from" price:
// the mini cart read "1 × £56.40 · You save £12.10" under a line the cart
// charges £63.90 with £4.60 saved (names at £2.50 each were missing, and the
// saving counted them as a discount). The same pricing pass runs here, after
// identical lines are merged (20, above) and before the bought-together
// discount on load (21), so every surface reads the price the cart charges.
add_action( 'woocommerce_cart_loaded_from_session', 'bundle_boss_price_bundles_on_load', 20 );

function bundle_boss_price_bundles_on_load( $cart ) {
	if ( $cart instanceof WC_Cart ) {
		bundle_boss_set_cart_item_price( $cart );
	}
}

function bundle_boss_set_cart_item_price( $cart ) {
	if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
		return;
	}
	if ( ! bundle_boss_currency_switched() || bundle_boss_cart_line_in_current_currency() ) {
		bundle_boss_price_cart_lines( $cart );
		return;
	}
	// The line is set in base currency for a plugin that converts it as it
	// is read (WOOCS/FOX, CURCY, YayCurrency): the shop's money until then,
	// rounded to the shop's decimals, never the shopper's. A yen shopper sees
	// none, and a 94.50 euro bundle was rounded to 95 euros before the plugin
	// converted it (bundle_boss_money_decimals()).
	$before                               = $GLOBALS['bundle_boss_line_decimals'] ?? null;
	$GLOBALS['bundle_boss_line_decimals'] = bundle_boss_base_currency_decimals();
	try {
		bundle_boss_price_cart_lines( $cart );
	} finally {
		if ( null === $before ) {
			unset( $GLOBALS['bundle_boss_line_decimals'] );
		} else {
			$GLOBALS['bundle_boss_line_decimals'] = $before;
		}
	}
}

/** Price every bundle line in the cart (bundle_boss_set_cart_item_price()). */
function bundle_boss_price_cart_lines( $cart ) {
	// Count how many of each bundle product are in the cart (for tiered
	// pricing). Sums line quantities — a single line with qty 3 counts as 3.
	$bundle_cart_counts = array();
	foreach ( $cart->get_cart() as $item ) {
		if ( ! empty( $item['bundle_boss']['bundle_id'] ) ) {
			// One bundle in every language: the English and the French copy
			// count together towards its quantity breaks (WPML).
			$bid                        = bundle_boss_original_id( (int) $item['bundle_boss']['bundle_id'] );
			$bundle_cart_counts[ $bid ] = ( $bundle_cart_counts[ $bid ] ?? 0 ) + max( 1, (int) ( $item['quantity'] ?? 1 ) );
		}
	}

	foreach ( $cart->get_cart() as $item ) {
		if ( empty( $item['bundle_boss']['selections'] ) ) {
			continue;
		}
		$bid      = (int) ( $item['bundle_boss']['bundle_id'] ?? 0 );
		$cart_qty = $bundle_cart_counts[ bundle_boss_original_id( (int) $bid ) ] ?? 1;
		$bundle   = $bid ? wc_get_product( $bid ) : null;

		if ( $bundle && $bundle->is_type( 'bundle' ) && 'fixed' === $bundle->get_bundle_pricing_mode() ) {
			// Fixed pricing: the configured price — the promotion sale price
			// while the countdown window runs — with tier discounts (and
			// only tier discounts) applied on top.
			// In the money the line is set in: converted where the currency
			// plugin leaves the line alone (Price Based on Country).
			$price = bundle_boss_charge_amount( $bundle->get_bundle_effective_fixed_price(), $bundle );
			$tier  = $bundle->get_tier_discount( $cart_qty );
			if ( $tier !== null && $tier > 0 ) {
				$price = bundle_boss_round_money( $price * ( 1 - $tier / 100 ) );
			}
			$price = (float) apply_filters( 'bundle_boss_cart_item_price', $price, $item['bundle_boss']['selections'], $tier ?? 0.0, $bundle );
		} elseif ( $bundle && $bundle->is_type( 'bundle' ) && 'amount' === $bundle->get_bundle_pricing_mode() ) {
			// Amount pricing: the chosen items added up, minus a fixed currency
			// amount, floored at zero. Tiers (which are %) don't apply here.
			// The plain SUM, not calc_selections_price(): that helper fires the
			// additive bundle_boss_cart_item_price seam itself, so using it here
			// and then firing the seam again below charged every personalisation
			// fee twice (and compounded BOGO). The seam fires exactly once, after
			// the discount — matching the other two modes, where a fee is never
			// discounted.
			$sum    = bundle_boss_sum_selections( $item['bundle_boss']['selections'], $bundle );
			$amount = bundle_boss_charge_amount( $bundle->get_bundle_discount_amount(), $bundle );
			$price  = max( 0.0, bundle_boss_round_money( $sum - $amount ) );
			$price  = (float) apply_filters( 'bundle_boss_cart_item_price', $price, $item['bundle_boss']['selections'], 0.0, $bundle );
		} else {
			// get_effective_discount() is a bundle-only method: guard on the type
			// like the two branches above, not just on truthiness. A persisted
			// cart line can outlive its product's type (a merchant switches that
			// product from bundle to simple in place) — without this guard that
			// fatals the whole cart/checkout for the customer. Fall back to the
			// discount stored on the line when the product is no longer a bundle.
			$discount = ( $bundle && $bundle->is_type( 'bundle' ) )
				? $bundle->get_effective_discount( $cart_qty )
				: (float) ( $item['bundle_boss']['discount'] ?? 0 );
			$price    = bundle_boss_calc_selections_price( $item['bundle_boss']['selections'], $discount, $bundle );
		}

		// Bundle-level fee seam (Builder: gift wrap, etc.). No-op unless a module
		// hooks it; passes the whole bundle_boss cart data so a module can read
		// bundle-level options that don't live on the selections (a gift toggle).
		// The LINE quantity rides along because set_price() below sets a UNIT
		// price that WooCommerce multiplies by it: a per-box fee (gift wrap)
		// wants that multiplication, a once-for-the-order fee (a logo setup)
		// has to divide itself out of it.
		$before = $price;
		$price  = (float) apply_filters( 'bundle_boss_bundle_price', $price, $item['bundle_boss'], $bundle, max( 1, (int) ( $item['quantity'] ?? 1 ) ) );
		// Every charge on this seam is a stored figure (a pack price, gift
		// wrap, a one-off), so where the line is set in the shopper's currency
		// what they add is converted, once, here. Unrounded: a one-off spread
		// over the line's units has to add back up to itself.
		if ( $price !== $before && bundle_boss_cart_line_in_current_currency() ) {
			$price = $before + bundle_boss_charge_amount( $price - $before, $bundle instanceof WC_Product ? $bundle : null, 'fee' );
		}

		$item['data']->set_price( $price );
		// The line's price is set: get_price() on it never converts it again.
		if ( $item['data'] instanceof Bundle_Boss_Product_Bundle ) {
			$item['data']->set_line_priced();
		}

		// Shipping weight: in auto mode the bundle line weighs as much as
		// the components the customer picked (WC multiplies by line qty).
		if ( $bundle && $bundle->is_type( 'bundle' ) && 'auto' === $bundle->get_bundle_weight_mode() ) {
			$weight = 0.0;
			foreach ( $item['bundle_boss']['selections'] as $sel ) {
				$component = ! empty( $sel['variation_id'] )
					? wc_get_product( $sel['variation_id'] )
					: wc_get_product( $sel['product_id'] ?? 0 );
				if ( $component ) {
					$weight += (float) $component->get_weight() * max( 1, (int) ( $sel['qty'] ?? 1 ) );
				}
			}
			if ( $weight > 0 ) {
				$item['data']->set_weight( $weight );
			}
		}
	}
}

/**
 * A component's price in the store's BASE currency.
 *
 * get_price() returns the VIEW price, which a currency switcher (WOOCS, Aelia,
 * FOX, WPML multi-currency) has already converted to the active currency.
 * Summing those, setting the total on the bundle line and letting WooCommerce
 * re-read that line lets the switcher convert the whole thing AGAIN — a doubled
 * charge (the exact bug fixed for the standalone-options line, whose fee was
 * billed 134 instead of 74 under WOOCS). When the active currency differs from
 * the store's base we read the UNCONVERTED base (the 'edit' context bypasses
 * the price filters) so the sum is one clean base-currency figure the switcher
 * converts exactly once. When nothing is converting — every ordinary store, and
 * even a switcher store viewed in its base currency — active equals base and
 * this returns exactly get_price(), so sales, tax and role pricing are untouched.
 *
 */
// bundle_boss_base_price() lives in includes/pricing.php - a free helper, so
// every bundle price path keeps one currency rule.

/**
 * The chosen components added up, before any bundle-level pricing and before
 * the fee seam. Split out of bundle_boss_calc_selections_price() so a caller
 * that needs its own discount arithmetic (amount mode) can get the plain sum
 * without firing bundle_boss_cart_item_price — that filter is ADDITIVE (it is
 * how personalisation fees get charged), so firing it twice on one line
 * charges the fee twice.
 */
function bundle_boss_sum_selections( array $selections, $bundle = null ): float {
	$total = 0.0;
	foreach ( $selections as $sel ) {
		// A Pick-many extra never joins the bundle basis: it adds exactly its
		// own price on top (via the additive bundle_boss_cart_item_price
		// seam), so discounts, tier maths and BOGO all price the bundle
		// without it. Counting it here would discount it too.
		if ( ! empty( $sel['many_extra'] ) ) {
			continue;
		}
		$component = ! empty( $sel['variation_id'] )
			? wc_get_product( $sel['variation_id'] )
			: wc_get_product( $sel['product_id'] ?? 0 );

		// Base currency, never the switcher-converted view price: the sum is
		// set on the bundle line and WooCommerce re-reads it, so a converted
		// figure here would be converted a second time — a doubled charge.
		$unit = $component ? bundle_boss_base_price( $component ) : 0.0;

		// Modules may adjust a single selection's unit price (Builder:
		// per-slot choice discounts) before bundle-level pricing applies.
		$unit = (float) apply_filters( 'bundle_boss_selection_unit_price', $unit, $sel, $bundle );

		// A grid selection carries a quantity (one entry per chosen variation);
		// per-unit selections have no qty and count as a single unit.
		$total += $unit * max( 1, (int) ( $sel['qty'] ?? 1 ) );
	}
	return $total;
}

/**
 * What a module takes off one unit of a selection's shown price (Pro: the
 * product's own quantity price), in base currency. The basket rows subtract
 * it so each row reads what the line charges. 0 with nothing hooked.
 */
function bundle_boss_selection_unit_saving( array $sel, $bundle = null ): float {
	return max( 0.0, (float) apply_filters( 'bundle_boss_selection_unit_saving', 0.0, $sel, $bundle ) );
}

function bundle_boss_calc_selections_price( array $selections, float $discount, $bundle = null ): float {
	$total = bundle_boss_sum_selections( $selections, $bundle );
	$price = $discount > 0 ? bundle_boss_round_money( $total * ( 1 - $discount / 100 ) ) : $total;
	return (float) apply_filters( 'bundle_boss_cart_item_price', $price, $selections, $discount, $bundle );
}

// -----------------------------------------------------------------
// Re-validate component stock on the cart and checkout pages.
// Stock can change between add-to-cart and checkout (other shoppers,
// admin edits) — this blocks checkout instead of overselling.
// -----------------------------------------------------------------

add_action( 'woocommerce_check_cart_items', 'bundle_boss_validate_cart_component_stock' );

function bundle_boss_validate_cart_component_stock() {
	foreach ( bundle_boss_cart_component_shortages() as $message ) {
		wc_add_notice( $message, 'error' );
	}
}

/**
 * Component shortages across every bundle line in the cart, as ready-to-show
 * messages. One source of truth so the classic cart's error notices and the
 * block cart's on-page warning (surfaced via the Store API in blocks.php) can
 * never drift apart — the block cart route runs no stock check of its own, so
 * without this it would silently show an unfulfillable bundle until checkout.
 *
 * @return string[] Shortage messages; empty when every component can be met.
 */
function bundle_boss_cart_component_shortages(): array {
	$messages = array();
	if ( ! WC()->cart ) {
		return $messages;
	}

	// Aggregate demand per component across ALL bundle lines in the cart.
	$demand = array(); // product/variation id => units needed
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( empty( $item['bundle_boss']['selections'] ) ) {
			continue;
		}
		$line_qty = max( 1, (int) ( $item['quantity'] ?? 1 ) );
		foreach ( $item['bundle_boss']['selections'] as $sel ) {
			$pid = ! empty( $sel['variation_id'] ) ? (int) $sel['variation_id'] : (int) ( $sel['product_id'] ?? 0 );
			if ( $pid ) {
				// A grid selection demands line_qty * its own carried quantity.
				$demand[ $pid ] = ( $demand[ $pid ] ?? 0 ) + $line_qty * max( 1, (int) ( $sel['qty'] ?? 1 ) );
			}
		}
	}

	foreach ( $demand as $pid => $qty ) {
		$product = wc_get_product( $pid );

		// Gone, trashed, drafted, or (for a variation) switched off on its own
		// or through its parent: none of these can be sold, whatever the cart
		// line says. A variation's own status matters as well as its parent's,
		// because WooCommerce disables a single variation by making it private.
		$bb_dead = ! $product || 'publish' !== get_post_status( $pid )
			|| ( $product->is_type( 'variation' ) && 'publish' !== get_post_status( $product->get_parent_id() ) );
		if ( $bb_dead ) {
			$messages[] = __( 'Sorry, a product in one of your bundles is no longer available. Please edit your cart and try again.', 'bundle-boss' );
			continue;
		}

		if ( ! $product->is_in_stock() ) {
			$messages[] = sprintf(
			/* translators: %s: what it is called, a product or an option */
				__( 'Sorry, "%s" in your bundle is out of stock. Please edit your cart and try again.', 'bundle-boss' ),
				$product->get_name()
			);
			continue;
		}

		if ( $product->managing_stock() && ! $product->backorders_allowed() ) {
			$stock = $product->get_stock_quantity();
			if ( $stock !== null && (int) $stock < $qty ) {
				$messages[] = sprintf(
				/* translators: 1: product name, 2: available quantity */
					__( 'Sorry, we do not have enough "%1$s" in stock (%2$d available). Please reduce the quantity in your cart and try again.', 'bundle-boss' ),
					$product->get_name(),
					max( 0, (int) $stock )
				);
			}
		}
	}

	return $messages;
}

// -----------------------------------------------------------------
// Show selections as item data lines below the product name in cart.
// -----------------------------------------------------------------

/**
 * Give every cart meta row the 'key' the Store API reads.
 *
 * The classic cart backfills it from 'name' inside
 * wc_get_formatted_cart_item_data, which is why this went unseen: on the
 * classic cart every label was right. The Store API does not backfill, and a
 * block cart is what a NEW WooCommerce store gets by default, so each of our
 * rows printed its value with nothing beside it: the component names, the
 * option surcharges and both "You save" lines. AddOnBoss met this first and
 * keyed its own rows; this is BundleBoss's side of the same seam.
 *
 * Applied at the exits of OUR filters only. A row somebody else's plugin adds
 * is their row to label.
 *
 * @param array $data The filter's rows so far.
 * @return array The same rows, each carrying a key.
 */
function bundle_boss_cart_rows_keyed( $data ) {
	if ( ! is_array( $data ) ) {
		return $data;
	}
	foreach ( $data as &$bb_row ) {
		if ( is_array( $bb_row ) && ! isset( $bb_row['key'] ) && isset( $bb_row['name'] ) ) {
			$bb_row['key'] = $bb_row['name'];
		}
	}
	unset( $bb_row );
	return $data;
}

add_filter( 'woocommerce_get_item_data', 'bundle_boss_cart_item_data', 10, 2 );

function bundle_boss_cart_item_data( $data, $cart_item ) {
	if ( empty( $cart_item['bundle_boss']['selections'] ) ) {
		return $data;
	}

	// Group identical selections so five of the same tee read as "x 5" instead
	// of five separate lines. Grid selections already carry their own qty;
	// per-unit selections are qty 1 each, so identical ones combine here. Any
	// selection that differs (a different variation or personalisation) keeps
	// its own line.
	$groups = array();
	$order  = array();
	foreach ( $cart_item['bundle_boss']['selections'] as $sel ) {
		// Ignore qty and the per-unit position so identical units combine, but
		// keep the variation and any personalisation so differing units stay
		// separate (a tee with a printed name is not the same as a plain one).
		$sig = $sel;
		unset( $sig['qty'], $sig['unit_index'] );
		$key = md5( (string) wp_json_encode( $sig ) );
		if ( isset( $groups[ $key ] ) ) {
			$groups[ $key ]['qty'] += max( 1, (int) ( $sel['qty'] ?? 1 ) );
		} else {
			$groups[ $key ] = array( 'sel' => $sel, 'qty' => max( 1, (int) ( $sel['qty'] ?? 1 ) ) );
			$order[]        = $key;
		}
	}

	// Hide-prices: a box item configured to hide per-item prices (its cards
	// show none on the product page) must not leak them here either — this
	// filter feeds the classic cart, checkout AND the block cart via the
	// Store API. Resolve each selection's source item through its item_index;
	// when any price is hidden the aggregate "You save" line is skipped too,
	// because a sum over part of the components would misstate the saving.
	$bb_hide_items = array();
	$bb_hide_bid   = (int) ( $cart_item['bundle_boss']['bundle_id'] ?? 0 );
	$bb_hide_bndl  = $bb_hide_bid ? wc_get_product( $bb_hide_bid ) : null;
	if ( $bb_hide_bndl && $bb_hide_bndl->is_type( 'bundle' ) && method_exists( $bb_hide_bndl, 'get_bundle_items' ) ) {
		foreach ( $bb_hide_bndl->get_bundle_items() as $bb_hide_idx => $bb_hide_item ) {
			if ( ! empty( $bb_hide_item['hide_item_prices'] ) ) {
				$bb_hide_items[ (int) $bb_hide_idx ] = true;
			}
		}
	}
	$bb_any_hidden = false;

	// Slot options (Pro): a fixed-price bundle may charge option bumps ON TOP
	// (fee semantics). There the bumps leave the component prices and the
	// saving maths entirely and show as one surcharge line instead — exactly
	// how gift wrap presents. Free builds never take this branch.
	// A fixed price that includes the options still charges what the customer
	// added beside the shop's answers (BB #160): the same one surcharge line.
	// And where it charges every answer the customer gives on top, those join
	// the same line; the answers the shop includes stay in the price.
	$bb_charges         = bundle_boss_surcharge_modes( $bb_hide_bndl );
	$bb_bumps_on_top    = $bb_charges['on_top'];
	$bb_extras_inside   = $bb_charges['extras'];
	$bb_picks_on_top    = $bb_charges['picks'];
	$bb_surcharge_total = 0.0;
	// A fixed price is the price, whatever is picked: the items it lists carry
	// no part of the answers' money, so their answers show without figures.
	$bb_fixed_line = $bb_hide_bndl && $bb_hide_bndl->is_type( 'bundle' )
		&& method_exists( $bb_hide_bndl, 'get_bundle_pricing_mode' )
		&& 'fixed' === $bb_hide_bndl->get_bundle_pricing_mode();

	$full_sum = 0.0; // the components at full price, for the saving line below
	// The items' own markdowns in it (a bundle showing regular prices): a
	// saving the items give bought separately too, so not "by buying together".
	$bb_line_mark = 0.0;
	// A line of several identical bundles: every count below is per bundle
	// ("× 2 per box"), and the saving is the line's, all of them together.
	$bb_line_qty = max( 1, (int) ( $cart_item['quantity'] ?? 1 ) );
	$bb_per      = $bb_line_qty > 1 ? bundle_boss_bundle_noun( $bb_hide_bndl ) : '';
	foreach ( $order as $bb_group_key ) {
		$sel = $groups[ $bb_group_key ]['sel'];
		// A grid selection carries a quantity (one line per chosen variation);
		// per-unit selections combine into a count above.
		$qty = max( 1, (int) $groups[ $bb_group_key ]['qty'] );

		// Index of the component line this selection adds (-1 if none), so the
		// personalisation filter can fold its lines into that component rather
		// than append them as separate-looking cart rows.
		$bb_comp_idx = -1;

		if ( ! empty( $sel['variation_id'] ) ) {
			$var     = wc_get_product( $sel['variation_id'] );
			$product = wc_get_product( $sel['product_id'] );
			if ( ! $var || ! $product ) {
				continue;
			}
			$attr_parts = array();
			foreach ( $var->get_variation_attributes() as $attr_slug => $val ) {
				$tax  = str_replace( 'attribute_', '', $attr_slug );
				$term = get_term_by( 'slug', $val, $tax );
				// Named in the language being browsed: a line added on the
				// German page reads Blau there and Blue on the English one.
				// Display only; the line keeps the ids it was added with.
				if ( $term ) {
					$bb_term_here = get_term( bundle_boss_localize_term_id( (int) $term->term_id, $tax ), $tax );
					$term         = $bb_term_here instanceof WP_Term ? $bb_term_here : $term;
				}
				$attr_parts[] = $term ? $term->name : $val;
			}
			// Show the chosen options and the unit price, so every component
			// line carries a price (simple items below do the same) — unless
			// this selection's source item hides its prices.
			$label   = implode( ' / ', $attr_parts );
			$bb_hide = isset( $sel['item_index'] ) && isset( $bb_hide_items[ (int) $sel['item_index'] ] );
			if ( $bb_hide ) {
				$bb_any_hidden = true;
				$value         = $qty > 1
					? ( $label ? $label . ' · ' : '' ) . '× ' . $qty
					: ( $label ? $label : '× 1' );
			} else {
				// Shown in the cart's tax basis, like every other price on that
				// page: raw, this printed the inc-VAT figure next to
				// WooCommerce's own ex-VAT line total. $full_sum stays RAW —
				// it is arithmetic, not display, and the saving below subtracts
				// it from the equally-raw line price.
				$bb_var_unit = (float) $var->get_price()
					- bundle_boss_price_in_active_currency( $var, bundle_boss_selection_unit_saving( $sel, $bb_hide_bndl ) );
				// Its regular price above the sale price, where the bundle shows it.
				$bb_var_mark = bundle_boss_selection_markdown( $sel, $bb_hide_bndl );
				if ( empty( $sel['many_extra'] ) ) {
					// A Pick many pick is an added charge (it declares itself on
					// the add-on fees the saving takes off the line), not part of
					// the bundle's full price: counted here as well, the saving
					// it never gave was printed as one.
					$full_sum     += ( $bb_var_unit + $bb_var_mark ) * $qty;
					$bb_line_mark += $bb_var_mark * $qty;
				}
				// A grid line shows "each × N" alongside the chosen options,
				// where that multiplies out to what they cost.
				$value = bundle_boss_cart_count_value( $var, $bb_var_unit, $qty, $label, $bb_var_mark > 0 ? $bb_var_unit + $bb_var_mark : 0.0 );
			}
			$data[] = array(
				'name'  => bundle_boss_name_in_browsed_language( $product ),
				'value' => bundle_boss_cart_per_bundle( $value, $qty, $bb_per ),
			);
			$bb_comp_idx = count( $data ) - 1;
		} elseif ( ! empty( $sel['product_id'] ) ) {
			$product = wc_get_product( $sel['product_id'] );
			if ( $product ) {
				// Slot options (Pro) ride per-selection snapshots: their labels
				// name the combination like a variation's attributes do, and
				// their deltas are part of the unit price the shopper pays, so
				// both join the line. Free selections never carry the key.
				// An answer to one of the bundle's questions (Pro) is listed
				// under the item with its question instead, and an answer
				// taken once for the whole bundle is said once, below: the
				// unit carries it for the record, but it is no item's.
				$bb_q_axes    = bundle_boss_selection_question_axes( $bb_hide_bndl, $sel, $product );
				$bb_opt_parts = array();
				$bb_opt_delta = 0.0;
				$bb_asked     = array();
				foreach ( (array) ( $sel['options'] ?? array() ) as $bb_snap ) {
					$bb_snap = (array) $bb_snap;
					// A one-off is said once below; a quiet gate (a free answer
					// the shop set only to unlock other questions) is said
					// nowhere: the questions it unlocks are.
					if ( array_key_exists( 'once', $bb_snap ) || ! empty( $bb_snap['quiet'] ) ) {
						continue;
					}
					$bb_snap_label = bundle_boss_unit_snapshot_words( $bb_snap );
					$bb_snap_axis  = sanitize_title( (string) ( $bb_snap['axis'] ?? '' ) );
					// What the answer adds to the one surcharge line, and what
					// stays inside the item's own price.
					$bb_snap_charge      = bundle_boss_snap_surcharge( $bb_snap, $bb_charges );
					$bb_surcharge_total += $bb_snap_charge * $qty;
					if ( ! $bb_bumps_on_top && ! ( $bb_picks_on_top && empty( $bb_snap['shop'] ) ) ) {
						$bb_opt_delta += (float) ( $bb_snap['delta'] ?? 0 );
					}
					if ( '' !== $bb_snap_label && isset( $bb_q_axes[ $bb_snap_axis ] ) ) {
						$bb_asked[] = array(
							'q'     => '' !== $bb_q_axes[ $bb_snap_axis ] ? $bb_q_axes[ $bb_snap_axis ] : (string) ( $bb_snap['group'] ?? '' ),
							'label' => $bb_snap_label,
							'delta' => (float) ( $bb_snap['delta'] ?? 0 ),
						);
					} elseif ( '' !== $bb_snap_label ) {
						$bb_opt_parts[] = $bb_snap_label;
					}
				}
				$label   = implode( ' / ', $bb_opt_parts );
				$bb_hide = isset( $sel['item_index'] ) && isset( $bb_hide_items[ (int) $sel['item_index'] ] );
				if ( $bb_hide ) {
					$bb_any_hidden = true;
					$value         = $qty > 1
						? ( $label ? $label . ' · ' : '' ) . '× ' . $qty
						: ( $label ? $label : '× 1' );
				} else {
					// get_price() has already been converted by any currency
					// switcher; the delta is a stored figure in base currency, so
					// it is converted to match before the two are added. Without a
					// switcher this is the same number it always was.
					$bb_unit   = (float) $product->get_price()
						+ bundle_boss_price_in_active_currency( $product, $bb_opt_delta - bundle_boss_selection_unit_saving( $sel, $bb_hide_bndl ) );
					$bb_mark   = bundle_boss_selection_markdown( $sel, $bb_hide_bndl );
					if ( empty( $sel['many_extra'] ) ) {
						$full_sum     += ( $bb_unit + $bb_mark ) * $qty; // a Pick many pick is a charge, as above.
						$bb_line_mark += $bb_mark * $qty;
					}
					$value = bundle_boss_cart_count_value( $product, $bb_unit, $qty, $label, $bb_mark > 0 ? $bb_unit + $bb_mark : 0.0 );
				}
				$bb_row = array(
					'name'  => bundle_boss_name_in_browsed_language( $product ),
					'value' => bundle_boss_cart_per_bundle( $value, $qty, $bb_per ),
				);
				if ( $bb_asked ) {
					// What each answer adds as charged here (Pro: a quantity
					// break can take its share off them). As stored otherwise.
					$bb_asked = (array) apply_filters( 'bundle_boss_cart_asked_answers', $bb_asked, $sel, $bb_hide_bndl );
					// The item's own price and what each answer adds, only
					// where the item's price carries them.
					$bb_row = bundle_boss_cart_asked_row( $bb_row, $product, $label, $bb_asked, $qty, ( $bb_hide || $bb_bumps_on_top || $bb_fixed_line ) ? null : $bb_unit, $bb_per );
				}
				$data[]      = $bb_row;
				$bb_comp_idx = count( $data ) - 1;
			}
		}

		// Modules may append per-selection lines (Builder: personalisation
		// add-ons). Pass-through when nothing is hooked.
		$data = apply_filters( 'bundle_boss_selection_cart_lines', $data, $sel, $cart_item, $bb_comp_idx );
	}

	// The one surcharge line for on-top option bumps, so the visible lines
	// still add up to the line total (the charge itself rides the
	// bundle_boss_bundle_price seam like any other fee).
	if ( ( $bb_bumps_on_top || $bb_extras_inside ) && $bb_surcharge_total > 0 && $bb_hide_bndl ) {
		$data[] = array(
			'name'  => __( 'Option surcharges', 'bundle-boss' ),
			// A sum of stored deltas, never a get_price() figure, so it converts
			// here (the true) or a switcher would print a base-currency number
			// under the active currency's symbol.
			'value' => '+' . bundle_boss_price_text( bundle_boss_round_money( bundle_boss_price_to_display( $bb_hide_bndl, $bb_surcharge_total, 'cart', true ) ) ),
		);
	}

	// An answer the line takes once for the whole bundle (an artwork setup)
	// is said once, here, with the question it answers, and on no item: the
	// units carry it for the record, but it is no one item's, and the page
	// lists it once too. Its charge rides beside it, for the visible lines to
	// add up to the line total. No figure inside a fixed price that includes
	// it (that price already says so), and only where the charge itself is
	// hooked, so a figure is never shown for money not taken.
	$bb_once_priced = $bb_hide_bndl && function_exists( 'bundle_boss_set_answers_once_fee' ) && ! bundle_boss_set_answers_inside_fixed_price( $bb_hide_bndl );
	// Inside a fixed price the one-off is not charged but is still worth its
	// price, like an item: it says its price (no sign, nothing added) and the
	// saving below counts it, so "You save" is what buying separately costs.
	$bb_once_included = $bb_hide_bndl && function_exists( 'bundle_boss_line_included_once_worth' ) && bundle_boss_set_answers_inside_fixed_price( $bb_hide_bndl );
	foreach ( bundle_boss_line_once_answers( (array) $cart_item['bundle_boss'] ) as $bb_once ) {
		$bb_once_value = $bb_once['label'];
		// A one-off the customer chose is charged where their answers are.
		$bb_once_mine = $bb_picks_on_top && empty( $bb_once['shop'] );
		if ( ( $bb_once_priced || $bb_once_mine ) && $bb_once['amount'] > 0 ) {
			$bb_once_value .= ' · ' . sprintf(
				/* translators: %s: the one-off charge with its sign, e.g. +£8.00 */
				__( '%s once', 'bundle-boss' ),
				'+' . bundle_boss_price_text( bundle_boss_round_money( bundle_boss_price_to_display( $bb_hide_bndl, $bb_once['amount'], 'cart', true ) ) )
			);
		} elseif ( $bb_once_included && ! $bb_once_mine && $bb_once['amount'] > 0 && ! $bb_any_hidden ) {
			$bb_once_value .= ' · ' . bundle_boss_price_text( bundle_boss_round_money( bundle_boss_price_to_display( $bb_hide_bndl, $bb_once['amount'], 'cart', true ) ) );
		}
		$data[] = array(
			'name'  => '' !== $bb_once['heading'] ? $bb_once['heading'] : $bb_once['label'],
			'value' => $bb_once_value,
		);
	}

	// One clear saving line in money terms, whatever produced the discount: a
	// percentage, a set amount, a fixed price, a build-a-box quantity break, a
	// choice-slot discount or a multi-bundle tier. The components above show at
	// full price, so (full price - the live line price) is the whole saving and
	// makes the line total add up.
	$line_price = ( isset( $cart_item['data'] ) && is_object( $cart_item['data'] ) )
		? (float) $cart_item['data']->get_price()
		: null;
	// The Store API can build this item data BEFORE the bundle's live price
	// lands on the line (the block cart); a zero price here would turn the
	// saving into the whole pre-discount sum. No price yet, no saving line.
	// With any component price hidden, $full_sum covers only part of the
	// components, so the saving would misstate — skip it entirely.
	if ( null !== $line_price && $line_price > 0 && ! $bb_any_hidden ) {
		$bid    = (int) ( $cart_item['bundle_boss']['bundle_id'] ?? 0 );
		$bundle = $bid ? wc_get_product( $bid ) : null;
		$fee    = bundle_boss_line_charges( $cart_item, $bundle );
		// The full price and the line price have both been through any
		// currency switcher; the charges are stored figures that have not.
		// Taking a base-currency fee out of a converted line printed a saving
		// short by the difference: 7 where the shopper saves 12 at a rate of 2.
		// A no-op with no switcher running.
		if ( $bundle instanceof WC_Product ) {
			$fee = bundle_boss_price_in_active_currency( $bundle, $fee );
		}
		// A one-off the fixed price includes is worth its price bought
		// separately, though nothing is charged for it (its row above says so).
		$worth = function_exists( 'bundle_boss_line_included_once_worth' )
			? bundle_boss_line_included_once_worth( (array) $cart_item['bundle_boss'], $bundle, max( 1, (int) ( $cart_item['quantity'] ?? 1 ) ) )
			: 0.0;
		if ( $worth && $bundle instanceof WC_Product ) {
			$worth = bundle_boss_price_in_active_currency( $bundle, $worth );
		}
		$saving = bundle_boss_round_money( $full_sum + $worth - ( $line_price - $fee ) );
		if ( $saving > 0 ) {
			// "You save" to match the product page exactly, and a positive value
			// like the component lines above (no stray minus sign).
			//
			// The subtraction above is raw-minus-raw, so the figure is sound —
			// but it is money being SHOWN, so it converts here like the
			// component prices, against the bundle, which is what the line is
			// taxed as. Printed raw it understated the saving on a store that
			// enters prices ex tax and displays them inc: £20 where the shopper
			// sees £120 become £96 and saves £24.
			//
			// The figure is one bundle's; a line of several identical bundles
			// saves it on each, so the line says what the line saves, beside
			// the line's subtotal (two boxes: £1.14, never £0.57).
			$bb_saving_show = bundle_boss_round_money(
				bundle_boss_round_money(
					( $bundle instanceof WC_Product )
						? bundle_boss_price_to_display( $bundle, $saving, 'cart' )
						: $saving
				) * $bb_line_qty
			);
			// It names its basis: the items bought separately. Where the items'
			// own sale markdowns are counted in (regular prices shown), they
			// save that bought separately too, and the row says the bare figure.
			$bb_saving_text = bundle_boss_line_saving_text( $bb_saving_show, $bb_line_qty, $bb_hide_bndl );
			$data[]         = array(
				'name'  => __( 'You save', 'bundle-boss' ),
				'value'     => $bb_line_mark > 0 ? $bb_saving_text : bundle_boss_saving_together_text( $bb_saving_text ),
				// The figure itself, for the order to say it with its sign.
				'bb_amount' => $bb_saving_show,
			);
		}
	} elseif ( null !== $line_price && $line_price > 0 && $bb_any_hidden
		&& $bb_hide_bndl
		&& $bb_hide_bndl->is_type( 'bundle' )
		&& method_exists( $bb_hide_bndl, 'get_bundle_effective_fixed_price' )
		&& 'fixed' === $bb_hide_bndl->get_bundle_pricing_mode() ) {
		// Hidden component prices make the component sum unusable, but a
		// running promotion's saving is pack price against pack price — it
		// leaks nothing, so it still gets said.
		$bb_promo_base = $bb_hide_bndl->get_bundle_fixed_price();
		$bb_promo_eff  = $bb_hide_bndl->get_bundle_effective_fixed_price();
		if ( $bb_promo_eff < $bb_promo_base ) {
			// Both are raw stored pack prices, so the subtraction is sound —
			// but the result is money being SHOWN, in the same panel as the
			// saving above, so it converts the same way. Raw, this branch
			// printed a different basis from its own sibling. Stored figures
			// never meet a currency switcher either, so it converts to the
			// shopper's currency too (the true), rounded first to the shop's
			// decimals, never the shopper's: in yen a 4.50 euro sale read 5
			// euros, ¥883 where the shopper saves ¥794 (at 176.53).
			$bb_promo_saving = bundle_boss_round_money(
				bundle_boss_price_to_display(
					$bb_hide_bndl,
					bundle_boss_round_money( $bb_promo_base - $bb_promo_eff, bundle_boss_base_currency_decimals() ),
					'cart',
					true
				)
			);
			$data[] = array(
				'name'  => __( 'You save', 'bundle-boss' ),
				// The line's saving, every bundle on it, as above.
				'value'     => bundle_boss_line_saving_text( bundle_boss_round_money( $bb_promo_saving * $bb_line_qty ), $bb_line_qty, $bb_hide_bndl ),
				'bb_amount' => bundle_boss_round_money( $bb_promo_saving * $bb_line_qty ),
			);
		}
	}

	return bundle_boss_cart_rows_keyed( $data );
}

/**
 * A "You save" row's value with its basis named: "£5.85 by buying together",
 * the items bought separately less what the line costs. The row's name says
 * "You save"; a figure without its basis reads as a was-price (CAP: a
 * reference price can be "stating a specific amount saved").
 *
 * @param string $amount The saving as the row says it ("£5.85", "£3.20 on 2 boxes").
 */
function bundle_boss_saving_together_text( string $amount ): string {
	return sprintf(
		/* translators: %s: what a cart line saves against its items bought one by one, e.g. "£5.85" or "£3.20 on 2 boxes". Shown after the row's name "You save:". */
		__( '%s by buying together', 'bundle-boss' ),
		$amount
	);
}

/**
 * A line's saving, said for what the line holds: "£4.60" for one bundle,
 * "£3.20 on 2 boxes" for a line of two. Printed under the line's per-box
 * price, a bare "You save £3.20" read as each box's saving.
 *
 * @param float                 $amount The line's saving, shown basis.
 * @param int                   $qty    How many bundles the line holds.
 * @param WC_Product|null|false $bundle The bundle, for the shop's word for it.
 * @param string                $sign   Put before the figure ("−" on the order).
 */
function bundle_boss_line_saving_text( float $amount, int $qty, $bundle = null, string $sign = '' ): string {
	$money = $sign . bundle_boss_price_text( $amount );
	if ( $qty <= 1 ) {
		return $money;
	}
	return sprintf(
		/* translators: 1: the saving, e.g. "£3.20", 2: how many bundles the cart line holds, 3: the shop's word for them, plural (boxes, bundles, kits). Reads "£3.20 on 2 boxes". */
		_n( '%1$s on %2$d %3$s', '%1$s on %2$d %3$s', $qty, 'bundle-boss' ),
		$money,
		$qty,
		bundle_boss_bundle_noun( $bundle, true )
	);
}

/**
 * What the cart says a bundle line saves (the whole line, shown basis), or
 * null where it says nothing (a hidden price, no saving). Read from the
 * cart's own rows, so the order and its emails say the figure the shopper saw.
 *
 * @param array $cart_item The cart line.
 */
function bundle_boss_cart_line_saving( array $cart_item ): ?float {
	$row = bundle_boss_cart_line_saving_row( $cart_item );
	return null === $row ? null : (float) $row['bb_amount'];
}

/**
 * The cart's own "You save" row for a bundle line (name, value, bb_amount),
 * or null where it says none: the order writes it as the cart said it.
 *
 * @param array $cart_item The cart line.
 */
function bundle_boss_cart_line_saving_row( array $cart_item ): ?array {
	foreach ( (array) bundle_boss_cart_item_data( array(), $cart_item ) as $row ) {
		if ( is_array( $row ) && isset( $row['bb_amount'] ) ) {
			return $row;
		}
	}
	return null;
}

/**
 * A component's count on a cart line that holds several identical bundles,
 * said per bundle: "£1.40 each × 2 per box". Without it, "× 2" under a line
 * of two boxes read as two in all, and a packer packed half. One bundle on
 * the line, or one of the item in it: the value as it was.
 *
 * @param string $value  What the row says.
 * @param int    $qty    How many of the item one bundle holds.
 * @param string $per    The shop's word for one bundle, or '' on a line of one.
 * @param bool   $always Said for one of the item too ("× 1 per box"): the order's rows.
 */
function bundle_boss_cart_per_bundle( string $value, int $qty, string $per, bool $always = false ): string {
	if ( '' === $per || ( $qty <= 1 && ! $always ) ) {
		return $value;
	}
	return sprintf(
		/* translators: 1: a count in one bundle, e.g. "£1.40 each × 2", 2: the shop's word for one bundle (box, bundle, kit). Reads "£1.40 each × 2 per box". */
		__( '%1$s per %2$s', 'bundle-boss' ),
		$value,
		$per
	);
}

/**
 * A basket row's price for what it holds: "£13.50" for one, "£13.50 each × 2"
 * where that multiplies out to what the two cost, and "× 50 · £416.25" where
 * it does not. A price entered with VAT and shown without it (or the reverse)
 * rarely lands on a whole penny: £9.99 is £8.325 before VAT, shown £8.33, and
 * fifty of them are £416.25, not 50 × £8.33 = £416.50. The row then says what
 * the fifty cost instead of printing a sum that does not work.
 *
 * @param WC_Product $ref   The product whose tax status and class apply.
 * @param float      $unit  One item's raw price.
 * @param int        $qty   How many of it the row holds.
 * @param string     $label Its colour and size as the row names them, or ''.
 * @return string
 */
function bundle_boss_cart_count_value( WC_Product $ref, float $unit, int $qty, string $label, float $was = 0.0 ): string {
	$lead = '' !== $label ? $label . ' · ' : '';
	$each = bundle_boss_round_money( bundle_boss_price_to_display( $ref, $unit, 'cart' ) );
	// A bundle that shows regular prices: the item's regular price crossed
	// out before the price it sells at, as on the page (N11), so the struck
	// figures above "You save" add up to it.
	$was_each = $was > $unit ? bundle_boss_round_money( bundle_boss_price_to_display( $ref, $was, 'cart' ) ) : 0.0;
	$strike   = function ( float $was_shown, float $now_shown ): string {
		return '<del class="bb-cart-was" aria-hidden="true">' . bundle_boss_price_one_basis( $was_shown ) . '</del> '
			/* translators: %s: Original price. */
			. '<span class="screen-reader-text">' . esc_html( sprintf( __( 'Original price was: %s.', 'woocommerce' ), bundle_boss_price_text( $was_shown ) ) ) . '</span>' // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words.
			/* translators: %s: Current price. */
			. '<span class="screen-reader-text">' . esc_html( sprintf( __( 'Current price is: %s.', 'woocommerce' ), bundle_boss_price_text( $now_shown ) ) ) . '</span>'; // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words.
	};
	if ( $qty <= 1 ) {
		return $lead . ( $was_each > $each ? $strike( $was_each, $each ) : '' ) . bundle_boss_price_one_basis( $each );
	}
	$line = bundle_boss_round_money( bundle_boss_price_to_display( $ref, $unit * $qty, 'cart' ) );
	if ( bundle_boss_minor_units( $each * $qty ) === bundle_boss_minor_units( $line ) ) {
		return $lead . sprintf(
			/* translators: 1: unit price, 2: quantity */
			__( '%1$s each × %2$d', 'bundle-boss' ),
			( $was_each > $each ? $strike( $was_each, $each ) : '' ) . bundle_boss_price_one_basis( $each ),
			$qty
		);
	}
	$was_line = $was > $unit ? bundle_boss_round_money( bundle_boss_price_to_display( $ref, $was * $qty, 'cart' ) ) : 0.0;
	return $lead . '× ' . $qty . ' · ' . ( $was_line > $line ? $strike( $was_line, $line ) : '' ) . bundle_boss_price_one_basis( $line );
}

/**
 * The item's own markdown, per unit: its regular price (in India, its M.R.P.)
 * less the sale price it sells at, for a bundle set to show regular prices.
 * There the page strikes each item's regular price, the summary strikes each
 * line's, the bundle's struck total is what the items cost at their regular
 * prices and "You save" is measured from it, as Indian shops measure a combo
 * from the sum of its items' M.R.P.s; the basket says the same saving to the
 * penny (walk 2, N11). Zero for a bundle that does not show them (every shop
 * until it turns the switch on), for a choice or a box (their cards show no
 * regular price) and for a Pick many pick (a charge, not part of the price).
 *
 * @param array                 $sel     One selection.
 * @param WC_Product|null|false $bundle  The bundle.
 * @param string                $context 'view' as the basket reads prices, 'edit' for stored base figures.
 */
function bundle_boss_selection_markdown( array $sel, $bundle, string $context = 'view' ): float {
	if ( ! $bundle instanceof WC_Product || 'yes' !== (string) $bundle->get_meta( '_bundle_show_regular' ) || ! empty( $sel['many_extra'] ) ) {
		return 0.0;
	}
	$items = method_exists( $bundle, 'get_bundle_items' ) ? (array) $bundle->get_bundle_items() : array();
	$item  = isset( $sel['item_index'] ) ? ( $items[ (int) $sel['item_index'] ] ?? null ) : null;
	if ( ! is_array( $item ) || 'choice' === ( $item['source'] ?? 'fixed' ) ) {
		return 0.0;
	}
	$product = wc_get_product( (int) ( $sel['variation_id'] ?? 0 ) ?: (int) ( $sel['product_id'] ?? 0 ) );
	if ( ! $product instanceof WC_Product || ! $product->is_on_sale( $context ) ) {
		return 0.0;
	}
	return max( 0.0, (float) $product->get_regular_price( $context ) - (float) $product->get_price( $context ) );
}

/**
 * How a bundle charges the answers given to its items' options, beside its
 * price: on_top (a fixed price that charges every answer on top), extras (a
 * fixed price that includes the shop's answers and charges what the customer
 * adds beside them, BB #160) and picks (the same, and every answer the
 * customer gives is charged too). All false on a free build and wherever
 * the answers ride inside the items' prices.
 *
 * @param WC_Product|null|false $bundle The bundle.
 * @return array{on_top:bool,extras:bool,picks:bool}
 */
function bundle_boss_surcharge_modes( $bundle ): array {
	$on_top = $bundle && function_exists( 'bundle_boss_option_bumps_on_top_active' )
		&& bundle_boss_option_bumps_on_top_active( $bundle );
	$extras = $bundle && ! $on_top && function_exists( 'bundle_boss_set_answers_inside_fixed_price' )
		&& bundle_boss_set_answers_inside_fixed_price( $bundle );
	$picks  = $extras && function_exists( 'bundle_boss_option_picks_on_top_active' )
		&& bundle_boss_option_picks_on_top_active( $bundle );
	return array(
		'on_top' => $on_top,
		'extras' => $extras,
		'picks'  => $picks,
	);
}

/**
 * What one answer on one item adds to the bundle's one "Option surcharges"
 * line, per item, as a stored (base currency, untaxed) figure. The basket's
 * line and the order's are both this, summed over the items, so they agree
 * to the penny. A one-off or a quiet gate is no item's and adds nothing here.
 *
 * @param array $snap  One answer as the unit recorded it.
 * @param array $modes From bundle_boss_surcharge_modes().
 */
function bundle_boss_snap_surcharge( array $snap, array $modes ): float {
	if ( array_key_exists( 'once', $snap ) || ! empty( $snap['quiet'] ) ) {
		return 0.0;
	}
	$charge = 0.0;
	if ( ( ! empty( $modes['picks'] ) && empty( $snap['shop'] ) ) || ! empty( $modes['on_top'] ) ) {
		$charge += (float) ( $snap['delta'] ?? 0 );
	}
	if ( ! empty( $modes['extras'] ) ) {
		$charge += (float) ( $snap['extra_delta'] ?? 0 );
	}
	return $charge;
}

/**
 * One item's basket line in a bundle that asks questions (Pro): its colour
 * and size with what it costs on its own, a line for each answer with what
 * it adds, then what one item comes to, as the tray lists it. Every figure is
 * its own amount rounded on its own, and the parts are printed only where
 * those figures add up to what one item comes to, and that times the count
 * to what the items cost. Where they would not (a price entered with VAT and
 * shown without it rounds each part separately), and where the item's price
 * carries no answer (a fixed price, answers charged on top, prices hidden),
 * the answers are listed without figures under the line's own price.
 *
 * The block cart prints this without the cart's styles and on one line, so
 * the dots between the parts are real text: there they keep it a sentence.
 *
 * @param array      $row     The component row so far: name and value.
 * @param WC_Product $product The component.
 * @param string     $label   Its colour and size as the line names them.
 * @param array      $asked   The answers in the order asked: [ { q, label, delta } ].
 * @param int        $qty     How many of it the line holds.
 * @param float|null $unit    One item's raw price with its answers, or null where the price carries none.
 * @param string     $per     The shop's word for one bundle on a line of several ("× 2 per box"), or ''.
 * @return array The row, with its display.
 */
function bundle_boss_cart_asked_row( array $row, $product, string $label, array $asked, int $qty, ?float $unit, string $per = '' ): array {
	$sep  = '<span class="bb-cart-sep"> · </span>';
	$fees = array();
	$each = null;
	$own  = 0.0;
	if ( null !== $unit ) {
		$each     = bundle_boss_round_money( bundle_boss_price_to_display( $product, $unit, 'cart' ) );
		$raw_fees = 0.0;
		foreach ( $asked as $i => $answer ) {
			// The delta is a stored base-currency figure, like the one inside
			// $unit, so it converts the same way before it is shown.
			$raw        = bundle_boss_price_in_active_currency( $product, abs( (float) $answer['delta'] ) );
			$shown      = $raw > 0 ? bundle_boss_round_money( bundle_boss_price_to_display( $product, $raw, 'cart' ) ) : 0.0;
			$fees[ $i ] = $answer['delta'] < 0 ? -$shown : $shown;
			$raw_fees  += $answer['delta'] < 0 ? -$raw : $raw;
		}
		// The item's own price, rounded from its own figure like the answers.
		// Worked out as what is left of the rounded total, it printed a penny
		// off the price the item's card shows (£8.32 for a £9.99 shirt shown
		// without VAT, whose card says £8.33).
		$own   = bundle_boss_round_money( bundle_boss_price_to_display( $product, $unit - $raw_fees, 'cart' ) );
		$adds  = bundle_boss_minor_units( $own ) + array_sum( array_map( 'bundle_boss_minor_units', $fees ) ) === bundle_boss_minor_units( $each );
		$line  = bundle_boss_round_money( bundle_boss_price_to_display( $product, $unit * $qty, 'cart' ) );
		$times = $qty <= 1 || bundle_boss_minor_units( $each * $qty ) === bundle_boss_minor_units( $line );
		if ( $own < 0 || ! array_filter( $fees ) || ! $adds || ! $times ) {
			// Nothing to take apart, or parts that would not add up: the line
			// keeps its price as it was and the answers go without figures.
			$each = null;
			$fees = array();
		}
	}

	$head = null === $each
		? (string) ( $row['display'] ?? $row['value'] )
		: ( '' !== $label ? esc_html( $label ) . ' · ' : '' ) . bundle_boss_price_one_basis( $own );

	$lines = '';
	foreach ( $asked as $i => $answer ) {
		$line = '<span class="bb-cart-ask-q">' . esc_html( $answer['q'] ) . ':</span> ' . esc_html( $answer['label'] );
		if ( ! empty( $fees[ $i ] ) ) {
			$line .= ' · ' . ( $fees[ $i ] < 0 ? '−' : '+' ) . bundle_boss_price_one_basis( abs( $fees[ $i ] ) );
		}
		$lines .= '<span class="bb-cart-ask">' . $sep . $line . '</span>';
	}
	$display = $head . '<span class="bb-cart-asks">' . $lines . '</span>';

	if ( null !== $each ) {
		$sum = bundle_boss_price_one_basis( $each );
		if ( $qty > 1 ) {
			$sum = sprintf(
				/* translators: 1: unit price, 2: quantity */
				__( '%1$s each × %2$d', 'bundle-boss' ),
				$sum,
				$qty
			);
			$sum = bundle_boss_cart_per_bundle( $sum, $qty, $per );
		}
		$display .= '<span class="bb-cart-each">' . $sep . $sum . '</span>';
	}

	$row['display'] = $display;
	$row['value']   = wp_strip_all_tags( $display );
	return $row;
}

// Bundle rows get a class so the cart meta styling stays scoped.
add_filter(
	'woocommerce_cart_item_class',
	function ( $classes, $cart_item ) {
		if ( ! empty( $cart_item['bundle_boss'] ) ) {
			$classes .= ' bundle-boss-cart-item';
		}
		return $classes;
	},
	10,
	2
);

// -----------------------------------------------------------------
// Point the cart item's title link at the bundle in edit mode — in
// the classic cart, the mini-cart AND the block cart (the Store API
// item schema applies this same filter).
// -----------------------------------------------------------------

add_filter( 'woocommerce_cart_item_permalink', 'bundle_boss_cart_item_permalink', 10, 3 );

function bundle_boss_cart_item_permalink( $permalink, $cart_item, $cart_item_key ) {
	if ( empty( $permalink ) || empty( $cart_item['bundle_boss']['bundle_id'] ) ) {
		return $permalink;
	}
	// A fixed bundle has nothing to reconfigure — plain product link, no edit.
	$bundle = wc_get_product( (int) $cart_item['bundle_boss']['bundle_id'] );
	if ( ! $bundle || ! bundle_boss_bundle_is_configurable( $bundle ) ) {
		return $permalink;
	}
	return add_query_arg(
		'bb_edit_key',
		$cart_item_key,
		get_permalink( (int) $cart_item['bundle_boss']['bundle_id'] )
	);
}

// -----------------------------------------------------------------
// Add "Edit bundle" link to the cart item name.
// -----------------------------------------------------------------

add_filter( 'woocommerce_cart_item_name', 'bundle_boss_cart_item_name', 10, 3 );

function bundle_boss_cart_item_name( $name, $cart_item, $cart_item_key ) {
	// Show the edit link wherever the cart item name renders (the cart page and
	// the mini-cart), but never mid-checkout. The block cart links the item name
	// itself to the same edit URL via woocommerce_cart_item_permalink.
	if ( empty( $cart_item['bundle_boss'] ) || is_checkout() ) {
		return $name;
	}

	// A fixed bundle has nothing to reconfigure — no edit link anywhere.
	$bb_edit_bundle = wc_get_product( (int) $cart_item['bundle_boss']['bundle_id'] );
	if ( ! $bb_edit_bundle || ! bundle_boss_bundle_is_configurable( $bb_edit_bundle ) ) {
		return $name;
	}

	$edit_url = add_query_arg(
		array( 'bb_edit_key' => $cart_item_key ),
		get_permalink( (int) $cart_item['bundle_boss']['bundle_id'] )
	);

	// The brackets stay with the word: unwrapped, a narrow side cart broke
	// the line after "(" and left "Edit)" on a line of its own. The side
	// cart draws the whole name inside a link to the same edit page, and a
	// link inside a link is split apart by the browser, so there the word
	// is plain text inside that link.
	$bb_in_mini = did_action( 'woocommerce_before_mini_cart' ) > did_action( 'woocommerce_after_mini_cart' );
	$edit_link  = ' <small class="bb-cart-edit" style="white-space:nowrap">('
		. ( $bb_in_mini
			? '<span class="bundle-boss-edit-bundle">' . esc_html__( 'Edit', 'bundle-boss' ) . '</span>'
			: '<a href="' . esc_url( $edit_url ) . '" class="bundle-boss-edit-bundle">' . esc_html__( 'Edit', 'bundle-boss' ) . '</a>' )
		. ')</small>';

	// Append to the link — works for both plain-text and <a href> calls.
	return $name . $edit_link;
}

// -----------------------------------------------------------------
// Edit prefill helper — reads selections from the single cart item.
// $cart_item_key is the WC cart hash (passed as bb_edit_key in URL).
// -----------------------------------------------------------------

function bundle_boss_get_edit_prefill( string $cart_item_key ): array {
	if ( ! $cart_item_key || ! WC()->cart ) {
		return array();
	}
	$item = WC()->cart->get_cart_item( $cart_item_key );
	if ( empty( $item['bundle_boss']['selections'] ) ) {
		return array();
	}
	$prefill = array();
	foreach ( $item['bundle_boss']['selections'] as $sel ) {
		if ( ! empty( $sel['variation_id'] ) ) {
			$variation = wc_get_product( $sel['variation_id'] );
			// Grid variation picks carry no unit_index and restore via their own
			// prefill, so guard the per-unit write against a missing index.
			if ( $variation && isset( $sel['item_index'], $sel['unit_index'] ) ) {
				$prefill[ $sel['item_index'] ][ $sel['unit_index'] ] = $variation->get_variation_attributes();
			}
			continue;
		}
		// A per-unit selection with no variation may still carry a config a
		// module can restore as native attribute fields (slot options: virtual
		// option-set picks post attribute_bbset-<set>). Grid selections have no
		// unit_index and restore through their own prefill, so skip those.
		if ( ! isset( $sel['unit_index'] ) ) {
			continue;
		}
		$attrs = apply_filters( 'bundle_boss_edit_prefill_attributes', array(), $sel );
		if ( $attrs ) {
			$prefill[ $sel['item_index'] ][ $sel['unit_index'] ] = array_merge(
				$prefill[ $sel['item_index'] ][ $sel['unit_index'] ] ?? array(),
				$attrs
			);
		}
	}
	return $prefill;
}

/**
 * Units per item in the cart line being edited: [ item_index => qty ].
 * Drives quantity-stepper restore for simple range items (variation
 * units restore through bundle_boss_get_edit_prefill instead).
 */
function bundle_boss_get_edit_qtys( string $cart_item_key ): array {
	if ( ! $cart_item_key || ! WC()->cart ) {
		return array();
	}
	$item = WC()->cart->get_cart_item( $cart_item_key );
	if ( empty( $item['bundle_boss']['selections'] ) ) {
		return array();
	}
	$qtys = array();
	foreach ( $item['bundle_boss']['selections'] as $sel ) {
		$idx          = (int) $sel['item_index'];
		$qtys[ $idx ] = ( $qtys[ $idx ] ?? 0 ) + 1;
	}
	return $qtys;
}

/**
 * Item indexes present in the cart line being edited — an optional item
 * absent from this list was excluded by the customer. Returns null when
 * the edit key doesn't resolve (template falls back to defaults).
 */
function bundle_boss_get_edit_included_items( string $cart_item_key ): ?array {
	if ( ! $cart_item_key || ! WC()->cart ) {
		return null;
	}
	$item = WC()->cart->get_cart_item( $cart_item_key );
	if ( empty( $item['bundle_boss']['selections'] ) ) {
		return null;
	}
	return array_values(
		array_unique(
			array_map(
				'intval',
				array_column( $item['bundle_boss']['selections'], 'item_index' )
			)
		)
	);
}

// -----------------------------------------------------------------
// Progress-to-discount callout on the cart page.
// "Add 1 more to unlock 15% off" with a progress bar, driven by the
// bundle's quantity tiers. One callout per bundle with a reachable
// next tier.
// -----------------------------------------------------------------

/**
 * Increment the cart line quantity of the first line holding a bundle.
 * Returns true when a line was found and bumped. Stock problems surface
 * through the existing cart/checkout revalidation, same as a manual
 * quantity change.
 */
function bundle_boss_increment_bundle_line( int $bundle_id ): bool {
	if ( ! WC()->cart ) {
		return false;
	}
	foreach ( WC()->cart->get_cart() as $key => $item ) {
		if ( (int) ( $item['bundle_boss']['bundle_id'] ?? 0 ) === $bundle_id ) {
			WC()->cart->set_quantity( $key, (int) $item['quantity'] + 1 );
			return true;
		}
	}
	return false;
}

// "+1 same configuration" link on the upsell callout.
add_action( 'wp_loaded', 'bundle_boss_handle_add_one_more', 20 );

function bundle_boss_handle_add_one_more() {
	if ( empty( $_GET['bb_add_one'] ) || empty( $_GET['_wpnonce'] ) ) {
		return;
	}
	// wp_unslash before the nonce check, matching the other three places that
	// call wp_verify_nonce directly. sanitize_key already strips a backslash, so
	// this changes no outcome here. It is the documented rule because
	// wp_verify_nonce lives in pluggable.php: a drop-in replacement is not
	// obliged to repeat core's own cast and hash_equals on what it is handed,
	// so the caller owns the shape of what it passes in.
	if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'bb_add_one' ) ) {
		return;
	}
	bundle_boss_increment_bundle_line( absint( $_GET['bb_add_one'] ) );
	wp_safe_redirect( wc_get_cart_url() );
	exit;
}

/**
 * Tier-upsell callouts for every bundle in the cart that has a higher
 * tier within reach. Shared by the classic cart renderer below and the
 * Store API extension data (block cart).
 */
function bundle_boss_tier_upsell_data(): array {
	if ( ! WC()->cart ) {
		return array();
	}

	// Per-bundle quantities, same counting as the pricing logic.
	$counts = array();
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( ! empty( $item['bundle_boss']['bundle_id'] ) ) {
			$bid            = (int) $item['bundle_boss']['bundle_id'];
			$counts[ $bid ] = ( $counts[ $bid ] ?? 0 ) + max( 1, (int) ( $item['quantity'] ?? 1 ) );
		}
	}

	$callouts = array();
	foreach ( $counts as $bid => $qty ) {
		$bundle = wc_get_product( $bid );
		if ( ! $bundle || ! $bundle->is_type( 'bundle' ) ) {
			continue;
		}
		$next = $bundle->get_next_tier( $qty );
		if ( ! $next ) {
			continue;
		}
		$callouts[] = array(
			'name'    => $bundle->get_name(),
			'url'     => get_permalink( $bid ),
			// Raw URL (no entity-encoded ampersands): wp_nonce_url()'s
			// esc_url() output breaks when piped through JSON into the
			// block cart — "&#038;_wpnonce" parses as a fragment and the
			// nonce never arrives. Escaping happens at output instead.
			'add_url' => add_query_arg(
				array(
					'bb_add_one' => $bid,
					'_wpnonce'   => wp_create_nonce( 'bb_add_one' ),
				),
				wc_get_cart_url()
			),
			'needed'  => $next['min_qty'] - $qty,
			'pct'     => $next['discount_pct'],
			'percent' => min( 100, (int) round( $qty / $next['min_qty'] * 100 ) ),
		);
	}

	return $callouts;
}

/** The callout CSS, shared by the classic renderer and the block cart. */
function bundle_boss_tier_upsell_css(): string {
	return '.bb-upsell-callout{display:flex;flex-direction:column;gap:8px;background:#f0f7ee;border:1px solid #b6d7a8;border-radius:8px;padding:12px 16px;margin:0 0 16px;font-size:14px}'
		. '.bb-upsell-callout a{font-weight:600;text-decoration:underline}'
		. '.bb-upsell-bar{height:6px;background:#dbe9d3;border-radius:3px;overflow:hidden}'
		. '.bb-upsell-bar-fill{height:100%;background:#5b9a45;border-radius:3px;transition:width .3s}'
		. '.bb-upsell-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap}'
		. '.bb-upsell-add{display:inline-block;background:#5b9a45;color:#fff !important;border-radius:5px;padding:5px 12px;text-decoration:none !important;font-weight:600}'
		. '.bb-upsell-add:hover{background:#4d8439;color:#fff}'
		. '.bb-upsell-configure{font-weight:400 !important;color:#5f6f57}';
}

add_action( 'woocommerce_before_cart', 'bundle_boss_render_tier_upsell' );

function bundle_boss_render_tier_upsell() {
	$callouts = bundle_boss_tier_upsell_data();
	if ( empty( $callouts ) ) {
		return;
	}
	?>
	<?php foreach ( $callouts as $c ) : ?>
	<div class="bb-upsell-callout">
		<span>
			<?php
			printf(
				// (translators comment moved beside _n below)
				esc_html(
					/* translators: 1: quantity needed, 2: bundle name, 3: discount percentage */
					_n(
						'Add %1$d more %2$s to unlock %3$s%% off.',
						'Add %1$d more %2$s to unlock %3$s%% off.',
						$c['needed'],
						'bundle-boss'
					)
				),
				(int) $c['needed'],
				'<a href="' . esc_url( $c['url'] ) . '">' . esc_html( $c['name'] ) . '</a>',
				esc_html( rtrim( rtrim( number_format( $c['pct'], 2 ), '0' ), '.' ) )
			);
			?>
		</span>
		<span class="bb-upsell-bar"><span class="bb-upsell-bar-fill" style="width:<?php echo esc_attr( $c['percent'] ); ?>%"></span></span>
		<span class="bb-upsell-actions">
			<a class="bb-upsell-add" href="<?php echo esc_url( $c['add_url'] ); ?>">
				<?php esc_html_e( '+ Add another like this', 'bundle-boss' ); ?>
			</a>
			<a class="bb-upsell-configure" href="<?php echo esc_url( $c['url'] ); ?>">
				<?php esc_html_e( 'or configure a different one', 'bundle-boss' ); ?>
			</a>
		</span>
	</div>
		<?php
	endforeach;
}
