<?php
defined( 'ABSPATH' ) || exit;

// -----------------------------------------------------------------
// Cart-line identity. CONFIGURABLE bundles get a per-add uuid so every
// configured box is its own independently-editable line (two boxes can
// differ by choices/personalisation even when they hash the same today).
// FIXED bundles are identical every time, so the uuid is stripped and
// WooCommerce's native merging sums them into one line with a quantity —
// the shopper sees "Tier Test Box ×3", not three copies of the same row.
// -----------------------------------------------------------------

add_filter(
	'woocommerce_add_cart_item_data',
	function ( $data ) {
		if ( ! empty( $data['bundle_boss'] ) ) {
			$bundle = wc_get_product( (int) ( $data['bundle_boss']['bundle_id'] ?? 0 ) );
			if ( ! $bundle || bundle_boss_bundle_is_configurable( $bundle ) ) {
				$data['bundle_boss']['unique'] = wp_generate_uuid4();
			} else {
				unset( $data['bundle_boss']['unique'] ); // authoritative: callers may have set one
			}
		}
		return $data;
	}
);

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
// -----------------------------------------------------------------

add_filter( 'woocommerce_add_cart_item_data', 'bundle_boss_require_configuration', 10, 2 );

function bundle_boss_require_configuration( $cart_item_data, $product_id ) {
	$product = wc_get_product( $product_id );
	if ( $product && $product->is_type( 'bundle' ) && empty( $cart_item_data['bundle_boss'] ) ) {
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

function bundle_boss_set_cart_item_price( $cart ) {
	if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
		return;
	}

	// Count how many of each bundle product are in the cart (for tiered
	// pricing). Sums line quantities — a single line with qty 3 counts as 3.
	$bundle_cart_counts = array();
	foreach ( $cart->get_cart() as $item ) {
		if ( ! empty( $item['bundle_boss']['bundle_id'] ) ) {
			$bid                        = (int) $item['bundle_boss']['bundle_id'];
			$bundle_cart_counts[ $bid ] = ( $bundle_cart_counts[ $bid ] ?? 0 ) + max( 1, (int) ( $item['quantity'] ?? 1 ) );
		}
	}

	foreach ( $cart->get_cart() as $item ) {
		if ( empty( $item['bundle_boss']['selections'] ) ) {
			continue;
		}
		$bid      = (int) ( $item['bundle_boss']['bundle_id'] ?? 0 );
		$cart_qty = $bundle_cart_counts[ $bid ] ?? 1;
		$bundle   = $bid ? wc_get_product( $bid ) : null;

		if ( $bundle && $bundle->is_type( 'bundle' ) && 'fixed' === $bundle->get_bundle_pricing_mode() ) {
			// Fixed pricing: the configured price — the promotion sale price
			// while the countdown window runs — with tier discounts (and
			// only tier discounts) applied on top.
			$price = $bundle->get_bundle_effective_fixed_price();
			$tier  = $bundle->get_tier_discount( $cart_qty );
			if ( $tier !== null && $tier > 0 ) {
				$price = round( $price * ( 1 - $tier / 100 ), wc_get_price_decimals() );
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
			$amount = $bundle->get_bundle_discount_amount();
			$price  = max( 0.0, round( $sum - $amount, wc_get_price_decimals() ) );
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
		$price = (float) apply_filters( 'bundle_boss_bundle_price', $price, $item['bundle_boss'], $bundle, max( 1, (int) ( $item['quantity'] ?? 1 ) ) );

		$item['data']->set_price( $price );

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
		$component = ! empty( $sel['variation_id'] )
			? wc_get_product( $sel['variation_id'] )
			: wc_get_product( $sel['product_id'] ?? 0 );

		$unit = $component ? (float) $component->get_price() : 0.0;

		// Modules may adjust a single selection's unit price (Builder:
		// per-slot choice discounts) before bundle-level pricing applies.
		$unit = (float) apply_filters( 'bundle_boss_selection_unit_price', $unit, $sel, $bundle );

		// A grid selection carries a quantity (one entry per chosen variation);
		// per-unit selections have no qty and count as a single unit.
		$total += $unit * max( 1, (int) ( $sel['qty'] ?? 1 ) );
	}
	return $total;
}

function bundle_boss_calc_selections_price( array $selections, float $discount, $bundle = null ): float {
	$total = bundle_boss_sum_selections( $selections, $bundle );
	$price = $discount > 0 ? round( $total * ( 1 - $discount / 100 ), wc_get_price_decimals() ) : $total;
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

		if ( ! $product || 'publish' !== get_post_status( $product->is_type( 'variation' ) ? $product->get_parent_id() : $pid ) ) {
			$messages[] = __( 'Sorry, a product in one of your bundles is no longer available. Please edit your cart and try again.', 'bundle-boss' );
			continue;
		}

		if ( ! $product->is_in_stock() ) {
			$messages[] = sprintf(
			/* translators: %s: product name */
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

	$full_sum = 0.0; // the components at full price, for the saving line below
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
				$tax          = str_replace( 'attribute_', '', $attr_slug );
				$term         = get_term_by( 'slug', $val, $tax );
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
				$price     = wc_price( bundle_boss_price_to_display( $var, (float) $var->get_price(), 'cart' ) );
				$full_sum += (float) $var->get_price() * $qty;
				$value     = $label ? $label . ' · ' . $price : $price;
				if ( $qty > 1 ) {
					// Grid line: show "each × N" alongside the chosen options.
					$value = ( $label ? $label . ' · ' : '' ) . sprintf(
						/* translators: 1: unit price, 2: quantity */
						__( '%1$s each × %2$d', 'bundle-boss' ),
						$price,
						$qty
					);
				}
			}
			$data[] = array(
				'name'  => $product->get_name(),
				'value' => $value,
			);
			$bb_comp_idx = count( $data ) - 1;
		} elseif ( ! empty( $sel['product_id'] ) ) {
			$product = wc_get_product( $sel['product_id'] );
			if ( $product ) {
				$bb_hide = isset( $sel['item_index'] ) && isset( $bb_hide_items[ (int) $sel['item_index'] ] );
				if ( $bb_hide ) {
					$bb_any_hidden = true;
					$value         = '× ' . $qty;
				} else {
					$price     = wc_price( bundle_boss_price_to_display( $product, (float) $product->get_price(), 'cart' ) );
					$full_sum += (float) $product->get_price() * $qty;
					$value     = $price;
					if ( $qty > 1 ) {
						$value = sprintf(
							/* translators: 1: unit price, 2: quantity */
							__( '%1$s each × %2$d', 'bundle-boss' ),
							$price,
							$qty
						);
					}
				}
				$data[] = array(
					'name'  => $product->get_name(),
					'value' => $value,
				);
				$bb_comp_idx = count( $data ) - 1;
			}
		}

		// Modules may append per-selection lines (Builder: personalisation
		// add-ons). Pass-through when nothing is hooked.
		$data = apply_filters( 'bundle_boss_selection_cart_lines', $data, $sel, $cart_item, $bb_comp_idx );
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
		// Keep bundle-level fees (e.g. a gift-wrap charge, the one hook on
		// bundle_boss_bundle_price) out of the saving: a fee sits in the price,
		// not the discount, exactly as the product page treats it. BOGO uses a
		// different filter, so its saving stays inside the line price.
		$bid    = (int) ( $cart_item['bundle_boss']['bundle_id'] ?? 0 );
		$bundle = $bid ? wc_get_product( $bid ) : null;
		$fee    = (float) apply_filters( 'bundle_boss_bundle_price', 0.0, $cart_item['bundle_boss'], $bundle );
		// A sized box's flat pack price arrives through that same filter, but
		// it is BASE PRICING, not a fee: leave it inside the line price so the
		// saving reads components minus pack price, not the whole component
		// sum. Mirrors the mode guard in bundle_boss_box_sized_flat_price
		// (fixed/amount modes never add the size price in the first place).
		$bb_price_mode_overrides = $bundle
			&& method_exists( $bundle, 'get_bundle_pricing_mode' )
			&& in_array( $bundle->get_bundle_pricing_mode(), array( 'fixed', 'amount' ), true );
		if ( ! $bb_price_mode_overrides ) {
			foreach ( (array) ( $cart_item['bundle_boss']['selections'] ?? array() ) as $bb_sel ) {
				if ( isset( $bb_sel['box_size_price'] ) ) {
					$fee -= (float) $bb_sel['box_size_price'];
				}
			}
		}
		$saving = round( $full_sum - ( $line_price - $fee ), wc_get_price_decimals() );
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
			$bb_saving_show = ( $bundle instanceof WC_Product )
				? bundle_boss_price_to_display( $bundle, $saving, 'cart' )
				: $saving;
			$data[] = array(
				'name'  => __( 'You save', 'bundle-boss' ),
				'value' => wp_strip_all_tags( wc_price( $bb_saving_show ) ),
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
			// printed a different basis from its own sibling.
			$bb_promo_saving = bundle_boss_price_to_display(
				$bb_hide_bndl,
				round( $bb_promo_base - $bb_promo_eff, wc_get_price_decimals() ),
				'cart'
			);
			$data[] = array(
				'name'  => __( 'You save', 'bundle-boss' ),
				'value' => wp_strip_all_tags( wc_price( $bb_promo_saving ) ),
			);
		}
	}

	return $data;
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

	$edit_link = ' <small>(<a href="' . esc_url( $edit_url ) . '" class="bundle-boss-edit-bundle">'
		. esc_html__( 'Edit', 'bundle-boss' )
		. '</a>)</small>';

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
		if ( empty( $sel['variation_id'] ) ) {
			continue;
		}
		$variation = wc_get_product( $sel['variation_id'] );
		if ( $variation ) {
			$prefill[ $sel['item_index'] ][ $sel['unit_index'] ] = $variation->get_variation_attributes();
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
	if ( ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'bb_add_one' ) ) {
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
