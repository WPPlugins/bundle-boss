<?php
/**
 * A bundle that never takes coupons.
 *
 * WHY THIS EXISTS. A bulk bundle's prices are already discounted, so a coupon
 * on top discounts a discount. WooCommerce's only answer is per COUPON: add the
 * bundle to every coupon's exclusions, remember to do it on every coupon ever
 * made, and the first forgotten one quietly stacks. The merchant who raised it
 * (A1 Terps, 2026-08-18) keeps a retail listing where coupons apply and a bulk
 * bundle where they must not, which is the shape every shop that discounts bulk
 * ends up with. So the exclusion lives on the BUNDLE, once, and covers every
 * coupon, current and future.
 *
 * HOW WOOCOMMERCE ACTUALLY DECIDES, read from source rather than remembered
 * (WC_Discounts::get_items_to_apply_coupon): a line is skipped only when it is
 * NOT valid for the product AND the coupon is NOT a cart coupon. So the two
 * coupon families need different handling:
 *
 *   PRODUCT COUPONS (percent, fixed_product) ask per line, and the
 *   `woocommerce_coupon_is_valid_for_product` filter answers. Returning false
 *   also feeds Woo's own whole-coupon check, so a coupon aimed only at this
 *   bundle is refused with Woo's own words, "not applicable to selected
 *   products", rather than applying and doing nothing.
 *
 *   CART COUPONS (fixed_cart) are valid for the cart as a whole, so the
 *   per-product answer never skips their lines. Since WooCommerce 8.8 the
 *   `woocommerce_coupon_get_items_to_apply` filter hands over the actual line
 *   list, carts and admin order recalculations alike, and this bundle's lines
 *   are lifted out of it: a basket-wide "£10 off" still works, spread over
 *   everything else, and this bundle's price does not move.
 *
 * On WooCommerce older than 8.8 (our floor is 8.0) that filter is never
 * called, so a narrower fallback does the same job for the cart on screen:
 * while an excluded bundle is in the basket, a cart coupon is answered valid
 * per LINE instead of for the whole cart, which puts every line except the
 * bundle back in. The one gap that leaves, admin order recalculation on a
 * pre-8.8 store, is accepted rather than papered over.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/** Where a bundle says no. One meta, read everywhere coupons are decided. */
const BUNDLE_BOSS_NO_COUPONS_META = '_bundle_boss_no_coupons';

/**
 * Does this product refuse coupons?
 *
 * Meta-led rather than type-led: the switch only renders on bundles, so the
 * meta only exists where it was offered, and reading it directly keeps this
 * working if the product object arrives as a different class (an order line's
 * product, a REST-loaded one) than the storefront's.
 *
 * @param mixed $product Whatever the filter handed us.
 */
function bundle_boss_product_refuses_coupons( $product ): bool {
	return $product instanceof WC_Product
		&& 'yes' === (string) $product->get_meta( BUNDLE_BOSS_NO_COUPONS_META );
}

/**
 * The per-line answer, which is the whole story for percent and fixed_product
 * coupons and the fallback half of it for cart coupons on old WooCommerce.
 *
 * Late (20), so a plugin that answered true earlier does not re-admit a line
 * the merchant has switched off.
 *
 * @param bool       $valid   What WooCommerce (or an earlier filter) decided.
 * @param WC_Product $product The line's product.
 * @param WC_Coupon  $coupon  The coupon being weighed.
 */
function bundle_boss_coupon_valid_for_product( $valid, $product, $coupon ) {
	if ( bundle_boss_product_refuses_coupons( $product ) ) {
		return false;
	}

	// The pre-8.8 fallback: a cart coupon that has just been told "not valid
	// for the cart" (below) must instead be told yes per line, or it would
	// apply to nothing instead of everything-but-the-bundle.
	if ( bundle_boss_cart_coupon_needs_line_answers( $coupon ) ) {
		return true;
	}

	return $valid;
}
add_filter( 'woocommerce_coupon_is_valid_for_product', 'bundle_boss_coupon_valid_for_product', 20, 3 );

/**
 * Lift excluded bundles out of a coupon's line list (WooCommerce 8.8+).
 *
 * This is the clean seam for cart coupons: it sees the real lines wherever the
 * discount is being worked out, the cart on screen or an order being
 * recalculated in wp-admin, and it never has to guess what the basket holds.
 *
 * @param array $items_to_apply Woo's chosen lines, each carrying ->product.
 * @return array The same lines, minus any bundle that refuses coupons.
 */
function bundle_boss_coupon_items_to_apply( $items_to_apply ) {
	if ( ! is_array( $items_to_apply ) ) {
		return $items_to_apply;
	}
	return array_values(
		array_filter(
			$items_to_apply,
			static function ( $item ) {
				return ! bundle_boss_product_refuses_coupons( $item->product ?? null );
			}
		)
	);
}
add_filter( 'woocommerce_coupon_get_items_to_apply', 'bundle_boss_coupon_items_to_apply', 20 );

/**
 * Whether a cart coupon needs per-line answers instead of its cart-wide yes.
 *
 * True only when ALL of: WooCommerce is older than 8.8 (newer ones are handled
 * whole by the items filter above), the coupon is a cart-type one, and the
 * basket on screen actually holds a bundle that refuses coupons. Anything
 * else, and this stands aside completely.
 *
 * @param mixed $coupon The coupon being weighed.
 */
function bundle_boss_cart_coupon_needs_line_answers( $coupon ): bool {
	if ( ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, '8.8', '>=' ) ) {
		return false;
	}
	return bundle_boss_cart_coupon_meets_refuser( $coupon );
}

/**
 * The version-free half of that question, split out so the suite can prove it
 * on whatever WooCommerce it runs, where the 8.8 gate above never opens.
 *
 * @param mixed $coupon The coupon being weighed.
 */
function bundle_boss_cart_coupon_meets_refuser( $coupon ): bool {
	if ( ! $coupon instanceof WC_Coupon || ! $coupon->is_type( wc_get_cart_coupon_types() ) ) {
		return false;
	}
	if ( null === WC()->cart ) {
		return false;
	}
	foreach ( WC()->cart->get_cart() as $line ) {
		if ( bundle_boss_product_refuses_coupons( $line['data'] ?? null ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The cart-wide answer for the pre-8.8 fallback: while an excluded bundle is
 * in the basket, a cart coupon is not valid "for the cart", it is valid per
 * line, and the per-line answer above says which.
 *
 * @param bool  $valid  Woo's answer, true for cart-type coupons.
 * @param mixed $coupon The coupon being weighed.
 */
function bundle_boss_coupon_valid_for_cart( $valid, $coupon ) {
	if ( bundle_boss_cart_coupon_needs_line_answers( $coupon ) ) {
		return false;
	}
	return $valid;
}
add_filter( 'woocommerce_coupon_is_valid_for_cart', 'bundle_boss_coupon_valid_for_cart', 20, 2 );
