<?php
/**
 * A bundle's prices on a cached page, under a currency plugin's page-cache
 * mode - FREE (shipped in both builds).
 *
 * A page cache keeps one copy of a page, rendered in the shop's own money,
 * and hands it to every visitor. A currency plugin with a mode for that
 * (Price Based on Country's "Load products price in the background", CURCY's
 * "Use cache plugin", WOOCS/FOX's "I am using cache plugin on my site") prints
 * each product price inside a wrapper of its own, and after the cached page
 * loads its script asks the shop for those prices again, in the visitor's
 * currency, and puts the answers in the wrappers. The plugins add the wrapper
 * on woocommerce_get_price_html, which WooCommerce's own get_price_html()
 * applies and a bundle's never did: a Turkish shopper's cached home page
 * turned every product into lira and left the bundle at "From €91,00"
 * (Eliot Cosmetics, 11 Nov 2026, LiteSpeed Cache and Price Based on Country).
 *
 * Two things here:
 * - the bundle's price HTML goes through each such plugin's own wrapper
 *   (bundle_boss_price_html_for_page_cache(), from get_price_html()), only
 *   while that mode is on, so the answer for a bundle (its get_price_html()
 *   in the shopper's currency, converted as on any uncached visit) lands
 *   where the plugin looks for it;
 * - under Price Based on Country, the bundle's form is one of the plugin's
 *   refresh areas (its own mechanism for a plugin's content: the form is
 *   drawn again for the shopper's zone and put in place of the cached one),
 *   because every figure in it is the shop's money on a cached page. The
 *   form is only drawn again when the shopper's currency is not the one the
 *   page was cached in, and never once the shopper has started on it.
 *
 * With none of those modes on, nothing here changes a byte of the page.
 */

defined( 'ABSPATH' ) || exit;

/**
 * The classes whose woocommerce_get_price_html callback is a page-cache
 * mode's wrapper, and which a bundle's price is passed through. Each plugin
 * hooks its wrapper only while its mode is on, except WOOCS/FOX, which wraps
 * every price on every visit and refreshes the wrappers only in its cache
 * mode (asked of the plugin itself, below).
 *
 * @return string[]
 */
function bundle_boss_page_cache_price_classes(): array {
	/**
	 * The currency plugins whose page-cache wrapper a bundle's price goes
	 * through, by the class whose method is hooked on woocommerce_get_price_html.
	 *
	 * @param string[] $classes
	 */
	return (array) apply_filters(
		'bundle_boss_page_cache_price_classes',
		array(
			'WCPBC_Ajax_Geolocation',             // Price Based on Country, "Load products price in the background".
			'WOOMULTI_CURRENCY_F_Frontend_Cache', // CURCY, "Use cache plugin".
			'WOOMULTI_CURRENCY_Frontend_Cache',   // CURCY Premium.
			'WOOCS',                              // WOOCS / FOX, "I am using cache plugin on my site".
		)
	);
}

/**
 * A bundle's price HTML in each page-cache wrapper a currency plugin hooks,
 * in the order the plugins hooked them, as WooCommerce's get_price_html()
 * would have passed it. Only those callbacks run: every other filter on a
 * product's price HTML stays off a bundle's price, as it always has been.
 *
 * @param string     $html    The bundle's price HTML.
 * @param WC_Product $product The bundle.
 * @return string Unchanged where no such mode is on.
 */
function bundle_boss_price_html_for_page_cache( string $html, WC_Product $product ): string {
	global $wp_filter;
	$hook = $wp_filter['woocommerce_get_price_html'] ?? null;
	if ( '' === $html || ! $hook instanceof WP_Hook ) {
		return $html;
	}
	$classes = bundle_boss_page_cache_price_classes();
	foreach ( $hook->callbacks as $entries ) {
		foreach ( $entries as $entry ) {
			$fn    = $entry['function'] ?? null;
			$owner = is_array( $fn ) && isset( $fn[0] ) ? $fn[0] : null;
			if ( is_string( $fn ) && false !== strpos( $fn, '::' ) ) {
				$owner = strstr( $fn, '::', true );
			}
			if ( ( ! is_object( $owner ) && ! is_string( $owner ) ) || ! is_callable( $fn ) ) {
				continue;
			}
			foreach ( $classes as $class ) {
				if ( ! is_a( $owner, $class, true ) ) {
					continue;
				}
				// WOOCS/FOX wraps every price on every visit; a bundle's joins
				// only in the mode that redraws them.
				if ( is_a( $owner, 'WOOCS', true ) && ( ! is_object( $owner ) || empty( $owner->shop_is_cached ) ) ) {
					break;
				}
				$html = (string) call_user_func( $fn, $html, $product );
				break;
			}
		}
	}
	return $html;
}

// ---------------------------------------------------------------------
// The bundle's form, a refresh area of Price Based on Country's cache mode
// ---------------------------------------------------------------------

/** The refresh area's name: the plugin asks for its content through wc_price_based_country_ajax_geolocation_{name}_content. */
const BUNDLE_BOSS_PAGE_CACHE_AREA = 'bundle_boss_form';

/**
 * Whether the bundle form is drawn as a refresh area of Price Based on
 * Country's page-cache mode: the mode on, a page being drawn for the cache
 * (not an AJAX or REST answer), and a form that is the same for every
 * visitor (not a basket line being edited, not a shared build).
 */
function bundle_boss_form_is_page_cache_area(): bool {
	if ( ! is_callable( array( 'WCPBC_Ajax_Geolocation', 'is_enabled' ) ) || ! WCPBC_Ajax_Geolocation::is_enabled() ) {
		return false;
	}
	if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( function_exists( 'bundle_boss_wizard_previewing' ) && bundle_boss_wizard_previewing() ) ) {
		return false;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which form this page draws.
	return empty( $_GET['bb_edit_key'] ) && empty( $_GET['bb_build'] );
}

/**
 * The pricing zone the shopper is in, by the plugin's own id ('' outside a
 * zone). Two zones can share a currency at different rates or with prices
 * of their own, so the area says the zone it is drawn for as well.
 */
function bundle_boss_page_cache_zone(): string {
	$zone = function_exists( 'wcpbc_the_zone' ) ? wcpbc_the_zone() : null;
	return is_object( $zone ) && is_callable( array( $zone, 'get_id' ) ) ? (string) $zone->get_id() : '';
}

/**
 * The refresh area's opening tag, in Price Based on Country's markup
 * (.wc-price-based-country-refresh-area with data-area, data-id and the
 * options its script posts back), carrying the currency and the zone it is
 * drawn in.
 */
function bundle_boss_page_cache_area_open( int $product_id, string $currency, string $zone ): string {
	return sprintf(
		'<div class="wc-price-based-country-refresh-area bundle-boss-cache-area" data-area="%1$s" data-id="%2$d" data-options="%3$s">',
		esc_attr( BUNDLE_BOSS_PAGE_CACHE_AREA ),
		$product_id,
		esc_attr(
			(string) wp_json_encode(
				array(
					'id'       => $product_id,
					'currency' => $currency,
					'zone'     => $zone,
				)
			)
		)
	);
}

/**
 * Draw the bundle's form, inside a refresh area where the cache mode asks
 * for one (bundle_boss_form_is_page_cache_area()), as it always was elsewhere.
 *
 * @param WC_Product|mixed $product The global product the form is drawn for.
 */
function bundle_boss_render_bundle_form( $product ): void {
	$area = $product instanceof WC_Product && bundle_boss_form_is_page_cache_area();
	if ( $area ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		echo bundle_boss_page_cache_area_open( $product->get_id(), get_woocommerce_currency(), bundle_boss_page_cache_zone() );
	}
	// Where a currency plugin runs, the form says the money it was drawn in,
	// or the page is marked as the visitor's own (bundle_boss_page_money_form()).
	if ( '' !== bundle_boss_page_money_key() ) {
		ob_start();
		try {
			wc_get_template( 'single-product/add-to-cart/bundle.php' );
		} finally {
			$form = (string) ob_get_clean();
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template's own output, with one escaped attribute added.
		echo bundle_boss_page_money_form( $form, ! $area );
	} else {
		wc_get_template( 'single-product/add-to-cart/bundle.php' );
	}
	if ( $area ) {
		echo '</div>';
	}
}

/** The most bundle forms one answer draws: a page carries one or two, and the request is anyone's to send. */
const BUNDLE_BOSS_PAGE_CACHE_MAX_FORMS = 3;

add_filter( 'wc_price_based_country_ajax_geolocation_' . BUNDLE_BOSS_PAGE_CACHE_AREA . '_content', 'bundle_boss_page_cache_area_content', 10, 2 );

/**
 * The bundle form, drawn for the shopper's zone, for Price Based on
 * Country's script to put in place of the cached one. Nothing (the cached
 * form stays) when:
 * - the shopper is in the zone and currency the page was drawn in;
 * - the bundle is not public, or is not a bundle;
 * - the form holds parts a Pro layout wakes only as the page loads (step by
 *   step, the configurator, a build-a-box slot): drawn again they would not
 *   wake, so they keep the cached figures, which the basket never charges;
 * - the plugin keeps its answers for every guest (WCPBC_CACHE_AJAXGEO_RESPONSE)
 *   and this shopper's basket is not empty: the form carries the basket's
 *   own summary, which is no other guest's business.
 * One request draws each bundle once and at most BUNDLE_BOSS_PAGE_CACHE_MAX_FORMS
 * bundles (kept for the request in $GLOBALS['bundle_boss_page_cache_forms']):
 * the request is public, and a form is not a cheap thing to draw.
 *
 * @param string|mixed $content What another callback answered.
 * @param array|mixed  $options The area's options, as posted back: id, currency, zone.
 * @return string|mixed
 */
function bundle_boss_page_cache_area_content( $content, $options ) {
	$options = is_array( $options ) ? $options : array();
	$id      = absint( $options['id'] ?? 0 );
	$drawn   = is_string( $options['currency'] ?? null ) ? $options['currency'] : '';
	$zone    = is_scalar( $options['zone'] ?? null ) ? (string) $options['zone'] : '';
	if ( ! $id || '' === $drawn || ( get_woocommerce_currency() === $drawn && bundle_boss_page_cache_zone() === $zone ) ) {
		return $content;
	}
	// This request's forms, by bundle: each drawn once, and only so many.
	$drawn_forms = isset( $GLOBALS['bundle_boss_page_cache_forms'] ) && is_array( $GLOBALS['bundle_boss_page_cache_forms'] ) ? $GLOBALS['bundle_boss_page_cache_forms'] : array();
	if ( array_key_exists( $id, $drawn_forms ) ) {
		return $content; // a page asks once per bundle; a repeat is not a page's
	}
	if ( count( $drawn_forms ) >= BUNDLE_BOSS_PAGE_CACHE_MAX_FORMS ) {
		return $content;
	}
	$GLOBALS['bundle_boss_page_cache_forms'][ $id ] = '';

	$product = wc_get_product( $id );
	if ( ! $product instanceof Bundle_Boss_Product_Bundle || 'publish' !== get_post_status( $id ) || post_password_required( $id ) ) {
		return $content;
	}
	if ( defined( 'WCPBC_CACHE_AJAXGEO_RESPONSE' ) && WCPBC_CACHE_AJAXGEO_RESPONSE && function_exists( 'WC' ) && WC()->cart && ! WC()->cart->is_empty() ) {
		return $content;
	}
	// The template draws the global product, as on the product's own page; it is put back after.
	$prev               = $GLOBALS['product'] ?? null;
	$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own global, set for its template.
	ob_start();
	try {
		wc_get_template( 'single-product/add-to-cart/bundle.php' );
	} finally {
		$form               = (string) ob_get_clean();
		$GLOBALS['product'] = $prev; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- put back as it was.
	}
	if ( false === strpos( $form, 'bundle-boss-form' ) || preg_match( '/data-layout="(?:stepper|configurator)"|class="(?:[^"]*\s)?bb-box(?:\s[^"]*)?"/', $form ) ) {
		return $content;
	}
	$GLOBALS['bundle_boss_page_cache_forms'][ $id ] = bundle_boss_page_cache_area_open( $id, get_woocommerce_currency(), bundle_boss_page_cache_zone() ) . $form . '</div>';
	return $GLOBALS['bundle_boss_page_cache_forms'][ $id ];
}

// ---------------------------------------------------------------------
// The visitor's own money on a kept page, under any currency plugin
// ---------------------------------------------------------------------
//
// A currency plugin shows each visitor their own currency, and a bundle's
// form and a Frequently bought together box carry the money they were drawn
// in: the format our scripts write prices in (data-bb-money), and every
// figure they add up (the items' prices, From, a fixed price, an amount
// off). A page cache kept the first visitor's, and the next visitor saw the
// bundle's total, its saving and its prices in another visitor's currency
// (the basket still charged right). Only Price Based on Country's own cache
// mode drew the form again (above).
//
// Now, where a currency plugin runs, the form and the box say the money they
// were drawn in (data-bb-cur). Once the page has loaded, the request the page
// sends anyway for a live nonce (bundle_boss_refresh_nonce) says it, and
// where the visitor's money is another, the answer brings the form and the
// box drawn in theirs, for the scripts to put in place before the shopper has
// started on them (js/bundle.js, js/fbt.js). A form a Pro layout wakes only as
// the page loads cannot be put in place like that: a page carrying one is
// marked as the visitor's own instead, never kept for everyone. With no
// currency plugin running, nothing here changes a byte of the page.

/**
 * Whether a currency plugin runs that shows visitors more than one currency
 * (or, Price Based on Country, more than one set of prices): asked of the
 * shop's plugins and settings, never of the visitor, so every visitor's page
 * says the same. A plugin switched on with one currency changes nothing a
 * page cache could keep, so its pages stay as they were.
 *
 * Each plugin is asked for its own list, as it serves it:
 * - WOOCS/FOX: its get_currencies() (with fewer than two set, it serves its
 *   two built-in defaults, so it counts as several);
 * - CURCY: switched on in its settings, and get_currencies();
 * - YayCurrency: Helper::get_currencies_post_type();
 * - WooCommerce Multilingual & Multicurrency: multicurrency on, and its
 *   currency codes;
 * - Price Based on Country: any pricing zone (a zone can keep the shop's
 *   currency at prices of its own).
 * A plugin whose list cannot be read is taken as serving several.
 */
function bundle_boss_currency_plugin_running(): bool {
	$several = static function ( $list ): bool {
		return is_array( $list ) ? count( $list ) > 1 : true;
	};
	$on    = false;
	$woocs = $GLOBALS['WOOCS'] ?? null;
	if ( is_object( $woocs ) ) {                                                                          // WOOCS / FOX.
		$on = method_exists( $woocs, 'get_currencies' ) ? $several( $woocs->get_currencies() ) : true;
	}
	if ( ! $on && function_exists( 'wcml_is_multi_currency_on' ) && wcml_is_multi_currency_on() ) {        // WooCommerce Multilingual & Multicurrency.
		global $woocommerce_wpml;
		$mc = is_object( $woocommerce_wpml ) && isset( $woocommerce_wpml->multi_currency ) ? $woocommerce_wpml->multi_currency : null;
		$on = is_object( $mc ) && method_exists( $mc, 'get_currency_codes' ) ? $several( $mc->get_currency_codes() ) : true;
	}
	if ( ! $on && function_exists( 'wcpbc_the_zone' ) && class_exists( 'WC_Product_Price_Based_Country' ) ) { // Price Based on Country.
		$on = is_callable( array( 'WCPBC_Pricing_Zones', 'get_zones' ) ) ? (bool) WCPBC_Pricing_Zones::get_zones() : true;
	}
	if ( ! $on && class_exists( 'Yay_Currency\Helpers\YayCurrencyHelper' ) ) {                           // YayCurrency.
		$on = is_callable( array( 'Yay_Currency\Helpers\Helper', 'get_currencies_post_type' ) ) ? $several( \Yay_Currency\Helpers\Helper::get_currencies_post_type() ) : true;
	}
	if ( ! $on ) {
		// CURCY (and its Premium): only while switched on in its settings.
		foreach ( array( 'WOOMULTI_CURRENCY_F_Data', 'WOOMULTI_CURRENCY_Data' ) as $class ) {
			if ( class_exists( $class ) && is_callable( array( $class, 'get_ins' ) ) ) {
				$data = call_user_func( array( $class, 'get_ins' ) );
				$on   = is_object( $data ) && method_exists( $data, 'get_enable' ) && $data->get_enable()
					&& ( method_exists( $data, 'get_currencies' ) ? $several( $data->get_currencies() ) : true );
				break;
			}
		}
	}
	/**
	 * Whether a currency plugin runs that shows visitors more than one
	 * currency, so a bundle's form and a bought together box say the money
	 * they were drawn in, and are drawn again in the visitor's on a page a
	 * cache kept. Only for a plugin that prices a visitor in their own
	 * currency on the page's request for a live nonce (admin-ajax.php), as the
	 * five above do (each proven, 12 Nov 2026): under one that does not, the
	 * form would come back in the shop's money.
	 *
	 * @param bool $on
	 */
	return (bool) apply_filters( 'bundle_boss_currency_plugin_running', $on );
}

/**
 * The money this request draws in, where a currency plugin runs: the currency,
 * Price Based on Country's zone (two zones can share a currency at different
 * prices) and a print-only rate (WOOCS/FOX paying in the shop's currency).
 * '' where no currency plugin runs.
 */
function bundle_boss_page_money_key(): string {
	if ( ! bundle_boss_currency_plugin_running() ) {
		return '';
	}
	$key  = (string) get_woocommerce_currency();
	$zone = bundle_boss_page_cache_zone();
	if ( '' !== $zone ) {
		$key .= '/' . $zone;
	}
	$rate = bundle_boss_display_only_rate();
	if ( null !== $rate ) {
		$key .= '@' . $rate;
	}
	return $key;
}

/** Parts of a form a Pro layout wakes only as the page loads: drawn again later, they would not wake. */
const BUNDLE_BOSS_PAGE_MONEY_FIXED = '/data-layout="(?:stepper|configurator)"|class="(?:[^"]*\s)?(?:bb-box|bb-quantity-grid)(?:\s[^"]*)?"/';

/**
 * A drawn bundle form, where a currency plugin runs: with the money it was
 * drawn in (data-bb-cur), for the page's script to have it drawn again in a
 * visitor's own on a page a cache kept; or, where it cannot be (a Pro layout
 * that wakes only as the page loads, a shared build, a basket line being
 * edited), with the page marked as this visitor's own.
 *
 * @param string $form  The template's output.
 * @param bool   $stamp False where Price Based on Country's own refresh draws it again.
 * @return string
 */
function bundle_boss_page_money_form( string $form, bool $stamp ): string {
	$key = bundle_boss_page_money_key();
	if ( '' === $key || false === strpos( $form, 'bundle-boss-form' ) ) {
		return $form;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which form this page draws.
	$own = ! empty( $_GET['bb_edit_key'] ) || ! empty( $_GET['bb_build'] ) || ( function_exists( 'bundle_boss_wizard_previewing' ) && bundle_boss_wizard_previewing() );
	// One answer draws so many forms (BUNDLE_BOSS_PAGE_CACHE_MAX_FORMS): a
	// page with more could not have them all in one money.
	$GLOBALS['bundle_boss_page_money_forms'] = 1 + (int) ( $GLOBALS['bundle_boss_page_money_forms'] ?? 0 );
	$many                                    = $GLOBALS['bundle_boss_page_money_forms'] > BUNDLE_BOSS_PAGE_CACHE_MAX_FORMS;
	if ( $own || $many || preg_match( BUNDLE_BOSS_PAGE_MONEY_FIXED, $form ) ) {
		if ( bundle_boss_offer_page_drawing() ) {
			bundle_boss_page_not_cacheable();
		}
		return $form;
	}
	if ( ! $stamp ) {
		return $form;
	}
	return bundle_boss_page_money_stamp( $form, $key );
}

/** The form's opening tag with the money it was drawn in. */
function bundle_boss_page_money_stamp( string $form, string $key ): string {
	return (string) preg_replace( '/<form class="bundle-boss-form"/', '<form class="bundle-boss-form" data-bb-cur="' . esc_attr( $key ) . '"', $form, 1 );
}

/**
 * A bought together box's data-bb-cur, with its leading space, where a
 * currency plugin runs; a bundle's own box goes with its form. On a variable
 * product's page the box's total starts from the chosen variation's price,
 * which WooCommerce's own variation data gives in the money the page was
 * drawn in: a box drawn again could not put that right, so such a page is
 * marked as the visitor's own instead.
 */
function bundle_boss_page_money_fbt_attr( string $where, ?WC_Product $product = null ): string {
	$key = 'bundle' === $where ? '' : bundle_boss_page_money_key();
	if ( '' === $key ) {
		return '';
	}
	if ( $product && $product->is_type( 'variable' ) && in_array( $where, array( 'form', 'box' ), true ) ) {
		if ( bundle_boss_offer_page_drawing() ) {
			bundle_boss_page_not_cacheable();
		}
		return '';
	}
	return ' data-bb-cur="' . esc_attr( $key ) . '"';
}

/**
 * For the page's request for a live nonce (bundle_boss_ajax_refresh_nonce()):
 * where the page says the money it was drawn in (bb_cur) and the visitor's is
 * another, their money's format and the page's forms (bb_form[]: bundle ids)
 * and bought together boxes (bb_fbt[]: "product:where") drawn in theirs.
 * Nothing where the money is the same, or none was said.
 *
 * @return array{cur?:string,money?:array,forms?:object,fbt?:object}
 */
function bundle_boss_page_money_answer(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- read only: public products drawn in the visitor's own currency.
	$drawn = isset( $_POST['bb_cur'] ) && is_string( $_POST['bb_cur'] ) ? sanitize_text_field( wp_unslash( $_POST['bb_cur'] ) ) : '';
	if ( '' === $drawn ) {
		return array();
	}
	$now = bundle_boss_page_money_key();
	if ( '' === $now || $now === $drawn ) {
		return array();
	}
	$forms = isset( $_POST['bb_form'] ) ? array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['bb_form'] ) ) ) ) ), 0, BUNDLE_BOSS_PAGE_CACHE_MAX_FORMS ) : array();
	$boxes = isset( $_POST['bb_fbt'] ) ? array_slice( array_values( array_unique( array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['bb_fbt'] ) ) ) ), 0, BUNDLE_BOSS_PAGE_CACHE_MAX_FORMS ) : array();
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$out = array(
		'cur'   => $now,
		'money' => bundle_boss_money_format(),
		'forms' => array(),
		'fbt'   => array(),
	);
	foreach ( $forms as $id ) {
		$html = bundle_boss_page_money_draw_form( $id );
		if ( '' !== $html ) {
			$out['forms'][ $id ] = $html;
		}
	}
	foreach ( $boxes as $box ) {
		list( $id, $where ) = array_pad( explode( ':', $box, 2 ), 2, '' );
		$html               = bundle_boss_page_money_draw_fbt( absint( $id ), $where );
		if ( '' !== $html && false !== strpos( $html, 'data-bb-cur=' ) ) {
			$out['fbt'][ $box ] = $html;
		}
	}
	$out['forms'] = (object) $out['forms'];
	$out['fbt']   = (object) $out['fbt'];
	return $out;
}

/**
 * A public bundle's form (the form element alone) drawn in this visitor's
 * money, or '' where it would not wake drawn late (BUNDLE_BOSS_PAGE_MONEY_FIXED)
 * or is not one to draw.
 */
function bundle_boss_page_money_draw_form( int $id ): string {
	$product = $id ? wc_get_product( $id ) : null;
	if ( ! $product instanceof Bundle_Boss_Product_Bundle || 'publish' !== get_post_status( $id ) || post_password_required( $id ) ) {
		return '';
	}
	// The template draws the global product, as on the product's own page; it is put back after.
	$prev               = $GLOBALS['product'] ?? null;
	$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own global, set for its template.
	ob_start();
	try {
		wc_get_template( 'single-product/add-to-cart/bundle.php' );
	} finally {
		$form               = (string) ob_get_clean();
		$GLOBALS['product'] = $prev; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- put back as it was.
	}
	if ( ! preg_match( '/<form class="bundle-boss-form".*?<\/form>/s', $form, $m ) || preg_match( BUNDLE_BOSS_PAGE_MONEY_FIXED, $m[0] ) ) {
		return '';
	}
	return bundle_boss_page_money_stamp( $m[0], bundle_boss_page_money_key() );
}

/** A public product's bought together box ('form', 'box' or 'alone') drawn in this visitor's money, or ''. */
function bundle_boss_page_money_draw_fbt( int $id, string $where ): string {
	$product = $id ? wc_get_product( $id ) : null;
	if ( ! $product instanceof WC_Product || ! in_array( $where, array( 'form', 'box', 'alone' ), true ) || 'publish' !== get_post_status( $id ) || post_password_required( $id ) || ! function_exists( 'bundle_boss_fbt_print_block' ) ) {
		return '';
	}
	ob_start();
	bundle_boss_fbt_print_block( $product, $where );
	return trim( (string) ob_get_clean() );
}

/*
 * The plugins that put prices in a visitor's currency only on requests they
 * know: the page's request for a live nonce is one, so its forms are drawn in
 * the visitor's money (YayCurrency; WooCommerce Multilingual & Multicurrency).
 * So is every other request a shopper's page makes there that answers with a
 * price. Under YayCurrency 3.3.5 in lira each answered in the shop's euros:
 * the bought together window ("₺23,58" for a cream charged ₺1.396,89), a
 * choice slot's candidates and chosen form, the offer box drawn again and its
 * badges, and the mini cart Add and a line's stepper send back. Requests
 * with no price in the answer (stock caps, a gift added, an upload) are left
 * out. So did the page's offer saving (bundle_boss_offer_total: 12 where
 * the shopper saves ₺710,88).
 */
add_filter( 'yay_currency_detect_action_args', 'bundle_boss_currency_ajax_actions' );
add_filter( 'wcml_multi_currency_ajax_actions', 'bundle_boss_currency_ajax_actions' );

/**
 * The requests that answer with a price the shopper sees, among a currency
 * plugin's AJAX actions.
 *
 * @param array|mixed $actions The plugin's AJAX actions.
 * @return array|mixed
 */
function bundle_boss_currency_ajax_actions( $actions ) {
	if ( is_array( $actions ) ) {
		foreach ( array(
			'bundle_boss_refresh_nonce',
			'bundle_boss_fbt_frame',
			'bundle_boss_get_choice_candidates',
			'bundle_boss_get_choice_product_ui',
			'bundle_boss_offer_now',
			'bundle_boss_offer_cards',
			'bundle_boss_offer_total',
			'bundle_boss_add_to_cart',
			'bundle_boss_update_line',
		) as $action ) {
			$actions[] = $action;
		}
	}
	return $actions;
}
