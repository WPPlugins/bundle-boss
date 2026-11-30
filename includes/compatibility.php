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

// -----------------------------------------------------------------
// AddOnBoss's stylesheet, on a bundle page.
//
// AddOnBoss loads its options stylesheet only when the QUERIED product
// carries option sets, fields or positions. A bundle carries none of those
// itself: they live on its components. So a bundle whose components are
// optioned rendered their chips and grids with no AddOnBoss stylesheet at
// all, which is why the merchant's Colours screen appeared to do nothing to
// anyone selling through a bundle. The filter exists for exactly this, and
// answering it is BundleBoss's job, because only BundleBoss knows what a
// bundle's components are.
// -----------------------------------------------------------------

add_filter( 'addon_boss_standalone_has_extra', 'bundle_boss_addon_boss_needs_styles', 10, 2 );

function bundle_boss_addon_boss_needs_styles( $has, $product ) {
	if ( $has || ! $product instanceof WC_Product || ! $product->is_type( 'bundle' ) ) {
		return $has;
	}
	if ( ! method_exists( $product, 'get_bundle_items' ) || ! function_exists( 'addon_boss_standalone_option_sets' ) ) {
		return $has;
	}
	foreach ( (array) $product->get_bundle_items() as $bb_item ) {
		$bb_comp = wc_get_product( bundle_boss_localize_product_id( (int) ( $bb_item['product_id'] ?? 0 ) ) );
		if ( $bb_comp && addon_boss_standalone_option_sets( $bb_comp ) ) {
			return true;
		}
	}
	return $has;
}

// -----------------------------------------------------------------
// WP Rocket. Two of its optimisations broke a live shop's bundle page.
//
// "Delay JavaScript execution" holds every script until the shopper's first
// click, scroll or key press. A bundle cannot be configured without our
// scripts, so that first click only woke them: tapping a pack size did
// nothing and the shopper had to tap again.
//
// Its minified copies of our files are rebuilt only when its cache is
// cleared, and keep their URL across our updates. The shop above ran
// BundleBoss 6.4.1 while every shopper still got the September scripts and
// styles, so a removed bundle waited for the server instead of leaving at
// once (2.2s against 0.3s, measured on a copy of the shop).
//
// Both answers use WP Rocket's own API: the rocket_delay_js_exclusions
// filter (WP Rocket 3.9+; each entry is a pattern matched against the whole
// script tag, so 'bundle-boss' covers our files, its cached copies of them
// and our inline settings), and rocket_clean_minify() plus
// rocket_clean_domain(), which its docs pair to clear minified files and
// pages together. Both are no-ops without WP Rocket.
// -----------------------------------------------------------------

add_filter( 'rocket_delay_js_exclusions', 'bundle_boss_rocket_delay_js_exclusions' );

function bundle_boss_rocket_delay_js_exclusions( $excluded ) {
	$excluded   = (array) $excluded;
	$excluded[] = 'bundle-boss';
	return $excluded;
}

// Once per BundleBoss version: an update is not an activation, so this runs
// on the first request the new version serves, however it was installed.
add_action( 'wp_loaded', 'bundle_boss_rocket_refresh_after_update' );

function bundle_boss_rocket_refresh_after_update() {
	if ( ! function_exists( 'rocket_clean_minify' ) || ! function_exists( 'rocket_clean_domain' ) ) {
		return;
	}
	if ( BUNDLE_BOSS_VERSION === get_option( 'bundle_boss_rocket_cleaned_for' ) ) {
		return;
	}
	update_option( 'bundle_boss_rocket_cleaned_for', BUNDLE_BOSS_VERSION );
	rocket_clean_minify();
	rocket_clean_domain();
}

// -----------------------------------------------------------------
// Page-CSS reducers: WP Rocket's "Remove Unused CSS", LiteSpeed's UCSS,
// Perfmatters, FlyingPress and the like. Each fetches a page once, keeps
// only the rules that copy of it used, and serves those in place of every
// stylesheet. The side cart and the gifts are filled after the page loads,
// from the visitor's own basket (WooCommerce's cart fragments), and the
// copy was taken with an empty one: on a live shop 17 of the gifts' 48 rule
// groups were missing, so the side cart drew the gift pictures full size
// and the bar as a grey line (WP Rocket 3.24, 30 Nov 2026).
//
// No list of these plugins can be complete, and WP Rocket's own safelist
// (rocket_rucss_safelist) only reaches a page when its service next builds
// that page's CSS. So the page checks for itself: each of our two sheets
// ends with a rule for a class no page carries (.bb-sheet-offers,
// .bb-sheet-cart). With the whole file loaded, a test element of that class
// reads --bb-sheet: 1; after a reducer it reads nothing, and the file is
// loaded again, whole, with the lines WordPress printed beside it (the brand
// colour, the Mini-Cart block's Free) when the reducer emptied those. It goes
// back where WordPress printed it: just before those lines' own tag, which
// WP Rocket leaves in place, empty; else at the end of the head, after the
// theme's styles, as WordPress prints a plugin's. Without a reducer nothing
// loads and nothing changes.
//
// A speed plugin that loads stylesheets late instead ("Load CSS
// asynchronously": a preload, or media="print", swapped in when the file
// arrives) can leave the marker unread when the check runs. While such a tag
// is on the page the check looks once more when the page has loaded, by
// which time those files have arrived, so they are never fetched twice. The
// check runs once, or twice at most, and loads each file at most once.
// -----------------------------------------------------------------

add_action( 'wp_print_footer_scripts', 'bundle_boss_sheets_check', 11 );

/** The sheets this page printed, each with its address and the lines printed beside it. */
function bundle_boss_sheets_printed(): array {
	$styles = wp_styles();
	$out    = array();
	foreach ( array(
		'offers' => 'bundle-boss-offers',
		'cart'   => 'bundle-boss-cart',
	) as $key => $handle ) {
		$dep = $styles->registered[ $handle ] ?? null;
		if ( ! $dep || ! is_string( $dep->src ) || '' === $dep->src || ! in_array( $handle, (array) $styles->done, true ) ) {
			continue;
		}
		$after       = $styles->get_data( $handle, 'after' );
		$out[ $key ] = array(
			'url' => html_entity_decode( (string) $styles->_css_href( $dep->src, $dep->ver, $handle ), ENT_QUOTES ),
			'css' => is_array( $after ) ? implode( "\n", $after ) : '',
		);
	}
	return $out;
}

/** Load a sheet again, whole, where a page-CSS reducer cut it down (see above). */
function bundle_boss_sheets_check(): void {
	$sheets = bundle_boss_sheets_printed();
	if ( ! $sheets ) {
		return;
	}
	// The class is put together here, so the page itself never carries it.
	$js = '(function(d,w,s){function run(late){var b=d.body,k,i,v,l,a,t,wait=0;if(!b||!d.head||!w.getComputedStyle){return;}'
		. 'for(k in s){i=d.createElement("i");i.className="bb-"+"sheet-"+k;i.hidden=true;b.appendChild(i);'
		. 'v=String(w.getComputedStyle(i).getPropertyValue("--bb-sheet")).trim();b.removeChild(i);if(v){continue;}'
		. 'if(!late&&d.querySelector("link[rel=preload][as=style],link[rel=stylesheet][media=print]")){wait=1;continue;}'
		. 'l=d.createElement("link");l.rel="stylesheet";l.id="bundle-boss-"+k+"-whole-css";l.href=s[k].url;'
		. 'a=d.getElementById("bundle-boss-"+k+"-inline-css");if(a&&a.parentNode){a.parentNode.insertBefore(l,a);}else{d.head.appendChild(l);}'
		. 'if(s[k].css&&!(a&&a.textContent.trim())){t=d.createElement("style");t.id="bundle-boss-"+k+"-whole-inline-css";t.textContent=s[k].css;l.parentNode.insertBefore(t,l.nextSibling);}}'
		. 'if(wait){w.addEventListener("load",function(){run(1);});}}'
		. 'run("complete"===d.readyState);'
		. '})(document,window,' . wp_json_encode( $sheets, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ');';
	// The id names BundleBoss, so WP Rocket's "Delay JavaScript execution" leaves it to run at once (see above).
	wp_print_inline_script_tag( $js, array( 'id' => 'bundle-boss-sheets-js' ) );
}
