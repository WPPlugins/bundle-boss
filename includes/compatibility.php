<?php
/**
 * Third-party compatibility shims.
 *
 * Express-checkout buttons ("Buy with PayPal", Apple/Google Pay) try
 * to purchase a product straight from its page — impossible for a
 * bundle, which has to be configured first. The generic guard in
 * cart.php already refuses any unconfigured add with a clear message;
 * the filters here go one better and stop the buttons from rendering
 * on bundle pages at all, so shoppers never see a button that cannot
 * work.
 *
 * Both filters are vendor-provided and verified against the plugins'
 * own sources: PayPal Payments excludes only external/grouped types by
 * default, and Stripe's express checkout explicitly whitelists the
 * 'bundle' type slug (added for the official Product Bundles plugin,
 * whose slug we share). Each shim is a no-op when the gateway isn't
 * installed.
 */

defined( 'ABSPATH' ) || exit;

// PayPal Payments: no smart buttons / Pay Later messages on bundles.
add_filter(
	'woocommerce_paypal_payments_product_supports_payment_request_button',
	function ( $enabled, $product ) {
		if ( $product instanceof WC_Product && $product->is_type( 'bundle' ) ) {
			return false;
		}
		return $enabled;
	},
	10,
	2
);

// Stripe: take 'bundle' out of the express-checkout whitelist ON THE
// PRODUCT PAGE only. Stripe checks this list in two places — the
// product-page button (must go: nothing configured yet) and
// allowed_items_in_cart() for the cart/checkout buttons (must stay:
// a bundle in the cart is already configured and fine to express-pay).
add_filter( 'wc_stripe_payment_request_supported_types', 'bundle_boss_stripe_express_types' );

function bundle_boss_stripe_express_types( $types ) {
	$on_product_page = is_product()
		|| ( function_exists( 'wc_post_content_has_shortcode' ) && wc_post_content_has_shortcode( 'product_page' ) );
	if ( ! $on_product_page ) {
		return $types;
	}
	return array_values( array_diff( (array) $types, array( 'bundle' ) ) );
}
