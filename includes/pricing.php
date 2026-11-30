<?php
/**
 * Pricing helpers - FREE (shipped in both builds).
 *
 * BundleBoss's own copy of the pricing plumbing it needs, lifted from the
 * retired shared options engine (shared/options-engine/pricing.php). The
 * function_exists guards are a coexistence courtesy for a dev machine that
 * still loads an old engine-shipping AddOnBoss (whose engine copy declares
 * these same names unguarded at plugins_loaded priority 5, before this file
 * loads at priority 20) - they are not an invitation to load this file twice.
 *
 * price_to_display is called by free bundle code (frontend, cart, the product
 * class, the add-to-cart template), so it must never live in a Pro-only module.
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'bundle_boss_price_to_display' ) ) {
	/**
	 * The amount to *display* for a bundle-side price, in the store's chosen tax
	 * basis (the "Display prices in the shop" setting). This is display only:
	 * charging never reads it - the cart engine prices the line from the raw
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
	function bundle_boss_price_to_display( WC_Product $ref, float $raw, string $context = 'shop', bool $convert = false ): float {
		if ( $raw <= 0 ) {
			return 0.0;
		}
		// A currency switcher (WOOCS, Aelia, FOX, WPML-MC) converts a product's
		// get_price() through the woocommerce_product_get_price filter, but a figure
		// the plugin computes itself - a fixed bundle price, a box-size price, a fee -
		// never passes through get_price(), so it stays in base currency and reads
		// with the active symbol against the wrong number (a GBP 20 fixed bundle
		// shown as "EUR 20" while the cart correctly charges EUR 40). Convert it the
		// same way the switcher converts a product price, and ONLY when one is active
		// (the active currency differs from the store base); with nothing converting
		// this is a no-op, so every ordinary store is untouched. A caller that already
		// hands over a get_price()-derived (already converted) figure leaves $convert
		// false so it is never converted twice.
		if ( $convert ) {
			$raw = bundle_boss_price_in_active_currency( $ref, $raw );
		}
		// WooCommerce has TWO display settings - "in the shop" and "during cart and
		// checkout" - and a store may set them differently, so the caller says which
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
}

if ( ! function_exists( 'bundle_boss_round_money' ) ) {
	/**
	 * Money rounded to the store's decimals the way the arithmetic meant it.
	 *
	 * A price worked out in floating point lands a hair either side of the
	 * figure it means: 1.30 x 0.95 is 1.2349999999999999, meant 1.235. PHP's
	 * round() up to 8.3 settled that hair first (at 15 significant digits) and
	 * took the meant half away from zero, 1.24. PHP 8.4 rounds the hair itself,
	 * 1.23, so the same bundle would charge a penny less on a newer server.
	 * This settles the hair the same way on every PHP, and the page rounds
	 * with the same rule (roundMoney in js/bundle.js), so the price the page
	 * quotes is the price the basket charges.
	 *
	 * @param float|int|string $amount   The amount.
	 * @param int|null         $decimals Places to round to; the money's decimals when null
	 *                                   (bundle_boss_money_decimals()).
	 * @return float
	 */
	function bundle_boss_round_money( $amount, ?int $decimals = null ): float {
		$amount   = (float) $amount;
		$decimals = null === $decimals ? bundle_boss_money_decimals() : $decimals;
		if ( 0.0 === $amount || ! is_finite( $amount ) ) {
			return $amount;
		}
		$settle = 14 - (int) floor( log10( abs( $amount ) ) );
		if ( $settle > $decimals ) {
			$amount = round( $amount, $settle );
		}
		return round( $amount, $decimals );
	}
}

if ( ! function_exists( 'bundle_boss_minor_units' ) ) {
	/**
	 * An amount in whole minor units (pence, cents) once rounded the money way,
	 * for comparing two prices exactly: 8.33 * 3 and 24.99 are the same price,
	 * but not always the same float.
	 *
	 * @param float|int|string $amount The amount.
	 * @return int
	 */
	function bundle_boss_minor_units( $amount ): int {
		return (int) round( bundle_boss_round_money( $amount ) * pow( 10, wc_get_price_decimals() ) );
	}
}

if ( ! function_exists( 'bundle_boss_line_bundle_charges' ) ) {
	/**
	 * The bundle-level part of a line's charges: gift wrap, a whole-order
	 * personalisation fee, option bumps charged on top. Everything that rides
	 * the bundle_boss_bundle_price seam, less a sized box's pack price, which
	 * is base pricing rather than a charge.
	 *
	 * The order tray needs this part on its own. Its full price is re-summed
	 * through the additive seam, so it already carries the add-on fees, and
	 * adding those again would count them twice. What it never carried is
	 * this part, so each of these charges came straight off its saving.
	 *
	 * Returned PER UNIT of the line, because that is what a line price is.
	 *
	 * @param array           $cart_item The cart line.
	 * @param WC_Product|null $bundle    The bundle product, if it resolves.
	 * @return float
	 */
	function bundle_boss_line_bundle_charges( array $cart_item, $bundle ): float {
		if ( empty( $cart_item['bundle_boss'] ) ) {
			return 0.0;
		}
		$line_qty = max( 1, (int) ( $cart_item['quantity'] ?? 1 ) );

		// Bundle-level fees: gift wrap, a whole-order logo setup. Pass the LINE
		// quantity exactly as the charge path does, because a whole-order fee
		// divides itself across the units: at qty 3 the per-unit share is a
		// third. Dropping the argument leaves the handler at qty 1, so the whole
		// fee stands against a per-unit price and the saving overstates.
		$charges = (float) apply_filters( 'bundle_boss_bundle_price', 0.0, $cart_item['bundle_boss'], $bundle, $line_qty );

		// A sized box's flat pack price arrives through that same filter, but it
		// is BASE PRICING, not a fee: it stays inside the line price so the
		// saving reads components minus pack price rather than the whole
		// component sum. Only FIXED mode leaves it alone; amount mode ADDS the
		// size price (bundle_boss_box_sized_flat_price re-adds it), so amount's
		// box_size_price comes back out here like discount mode's, or the saving
		// overstates by the entire pack price.
		$mode_overrides = $bundle
			&& method_exists( $bundle, 'get_bundle_pricing_mode' )
			&& 'fixed' === $bundle->get_bundle_pricing_mode();
		if ( ! $mode_overrides ) {
			foreach ( (array) ( $cart_item['bundle_boss']['selections'] ?? array() ) as $sel ) {
				if ( isset( $sel['box_size_price'] ) ) {
					$charges -= (float) $sel['box_size_price'];
				}
			}
		}

		return $charges;
	}
}

if ( ! function_exists( 'bundle_boss_line_charges' ) ) {
	/**
	 * What of this line's price is an added CHARGE rather than a discount.
	 *
	 * Every place that shows a saving has the same job: take the charges back
	 * off before comparing the full price with what is being paid, or a charge
	 * reads as a smaller discount. The cart's "You save" takes all of them out
	 * here. The order tray takes the bundle-level part only, because its full
	 * price already carries the add-on fees (bundle_boss_line_bundle_charges).
	 *
	 * Returned PER UNIT of the line, because that is what a line price is.
	 *
	 * @param array           $cart_item The cart line.
	 * @param WC_Product|null $bundle    The bundle product, if it resolves.
	 * @return float
	 */
	function bundle_boss_line_charges( array $cart_item, $bundle ): float {
		if ( empty( $cart_item['bundle_boss'] ) ) {
			return 0.0;
		}
		$charges = bundle_boss_line_bundle_charges( $cart_item, $bundle );

		// Personalisation (a name embroidered on a shirt) is charged on top
		// through the ADDITIVE cart-item-price seam, so it sits inside the line
		// price but outside the fees above. Left there it eats the saving: a
		// £120 bundle discounted to £96 with a £5 name printed "You save £19",
		// because the £5 read as if the discount had shrunk. BOGO rides the same
		// seam deliberately and IS a discount, so it stays in.
		$charges += (float) apply_filters(
			'bundle_boss_cart_item_addon_fees',
			0.0,
			(array) ( $cart_item['bundle_boss']['selections'] ?? array() ),
			$bundle
		);

		return $charges;
	}
}

// -----------------------------------------------------------------
// Money in the shopper's currency.
//
// BundleBoss keeps money of its own: a bundle's fixed price, an amount off,
// a pack size's price, a fee. It is entered in the shop's base currency, and
// no currency plugin knows it exists, so every place that hands one of these
// to WooCommerce or prints it converts it here, through one function. With no
// currency plugin running, the shopper's currency is the base currency and
// every function below returns exactly what it is given.
//
// Currency plugins price a cart line in one of two ways, and the bundle line
// has to follow the one running:
//  - Convert on read (WOOCS/FOX, CURCY, YayCurrency): the plugin multiplies
//    whatever price sits on the line as WooCommerce reads it, so the line is
//    set in base currency and converted once, by the plugin.
//  - Leave a set price alone (Price Based on Country, WooCommerce
//    Multilingual & Multicurrency): the plugin prices each product as it
//    loads and never touches a price a third party set, so the line has to
//    be set in the shopper's currency already. Set in base, a Turkish
//    shopper was charged 91 lira for a 91 euro bundle (10 Nov 2026).
// -----------------------------------------------------------------

if ( ! function_exists( 'bundle_boss_currency_switched' ) ) {
	/**
	 * True when the shopper sees another currency than the shop's base one.
	 * False while bundle_boss_in_base_currency() runs: the money worked out
	 * there is the shop's own, whoever is visiting.
	 */
	function bundle_boss_currency_switched(): bool {
		return empty( $GLOBALS['bundle_boss_base_currency_depth'] )
			&& function_exists( 'get_woocommerce_currency' )
			&& get_option( 'woocommerce_currency' ) !== get_woocommerce_currency();
	}
}

if ( ! function_exists( 'bundle_boss_wcml_prices' ) ) {
	/**
	 * WooCommerce Multilingual & Multicurrency's price converter while its
	 * multicurrency is on (with WPML or on its own), or null.
	 *
	 * WCML converts a product's prices as they are read from the database
	 * (its get_post_metadata filter), so a price set on a cart line at run
	 * time is never converted, as under Price Based on Country.
	 *
	 * @return object|null A WCML_Multi_Currency_Prices.
	 */
	function bundle_boss_wcml_prices() {
		if ( ! function_exists( 'wcml_is_multi_currency_on' ) || ! wcml_is_multi_currency_on() ) {
			return null;
		}
		global $woocommerce_wpml;
		$currency = is_object( $woocommerce_wpml ) && isset( $woocommerce_wpml->multi_currency ) ? $woocommerce_wpml->multi_currency : null;
		$prices   = is_object( $currency ) && isset( $currency->prices ) ? $currency->prices : null;
		return is_object( $prices ) ? $prices : null;
	}
}

if ( ! function_exists( 'bundle_boss_wcpbc_zone' ) ) {
	/**
	 * The Price Based on Country pricing zone this request is priced in, or
	 * null with the plugin absent or the shopper in no zone.
	 *
	 * @return object|null A WCPBC_Pricing_Zone.
	 */
	function bundle_boss_wcpbc_zone() {
		if ( ! function_exists( 'wcpbc_the_zone' ) ) {
			return null;
		}
		$zone = wcpbc_the_zone();
		return ( is_object( $zone ) && is_callable( array( $zone, 'get_exchange_rate_price' ) ) ) ? $zone : null;
	}
}

if ( ! function_exists( 'bundle_boss_convert_amount' ) ) {
	/**
	 * One of BundleBoss's own stored amounts in the shopper's currency.
	 *
	 * The one conversion point. A figure that came from a product's get_price()
	 * has been converted by the currency plugin already and must never come
	 * through here; a percentage is not money and never does either.
	 *
	 * Price Based on Country converts at its zone's exchange rate, the way it
	 * converts a product's price. WooCommerce Multilingual & Multicurrency
	 * converts through its own wcml_raw_price_amount, rounding as it rounds a
	 * product's price. Any other plugin converts the way it converts a product
	 * price as it leaves get_price() (the route BundleBoss has always used for
	 * them). A plugin not covered answers through the filter.
	 *
	 * @param float           $amount  The stored figure, in base currency.
	 * @param string          $context 'price' (a price or an amount off, rounded
	 *                                 as the zone rounds a product's price) or
	 *                                 'fee' (a share of a charge, unrounded so
	 *                                 the line's units add back up to it).
	 * @param WC_Product|null $ref     The product the figure belongs to.
	 * @return float
	 */
	function bundle_boss_convert_amount( float $amount, string $context = 'price', ?WC_Product $ref = null ): float {
		if ( 0.0 === $amount || ! bundle_boss_currency_switched() ) {
			return $amount;
		}
		$converted = $amount;
		$zone      = bundle_boss_wcpbc_zone();
		$wcml      = null === $zone ? bundle_boss_wcml_prices() : null;
		if ( null !== $zone ) {
			$fee       = 'fee' === $context;
			$value     = (float) $zone->get_exchange_rate_price( abs( $amount ), ! $fee, $fee ? 'generic' : 'product', $ref );
			$converted = $amount < 0 ? -$value : $value;
		} elseif ( null !== $wcml ) {
			// A share of a fee unrounded (its rounding rules are for prices),
			// so the line's units add back up to it.
			$value     = ( 'fee' === $context && method_exists( $wcml, 'convert_price_amount' ) )
				? (float) $wcml->convert_price_amount( abs( $amount ) )
				: (float) apply_filters( 'wcml_raw_price_amount', abs( $amount ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WCML's own conversion, as it converts a product's price.
			$converted = $amount < 0 ? -$value : $value;
		} elseif ( $ref instanceof WC_Product ) {
			$converted = (float) apply_filters( 'woocommerce_product_get_price', $amount, $ref );
		}
		/**
		 * One of BundleBoss's own amounts in the shopper's currency, for a
		 * currency plugin the built-in routes do not cover.
		 *
		 * @param float           $converted The amount as converted so far.
		 * @param float           $amount    The stored amount, in base currency.
		 * @param string          $context   'price' or 'fee'.
		 * @param WC_Product|null $ref       The product it belongs to.
		 */
		return (float) apply_filters( 'bundle_boss_amount_in_current_currency', $converted, $amount, $context, $ref );
	}
}

if ( ! function_exists( 'bundle_boss_cart_line_in_current_currency' ) ) {
	/**
	 * True when the bundle line has to be set in the shopper's currency: a
	 * currency plugin is converting and it leaves a price set on a line alone
	 * (Price Based on Country, WooCommerce Multilingual & Multicurrency).
	 * False with no currency plugin, and for one that converts the line as it
	 * is read, where the line stays in base currency.
	 */
	function bundle_boss_cart_line_in_current_currency(): bool {
		if ( ! bundle_boss_currency_switched() ) {
			return false;
		}
		/**
		 * Whether the running currency plugin leaves the price BundleBoss sets
		 * on a cart line alone, so the line is set in the shopper's currency.
		 *
		 * @param bool $current True under Price Based on Country and WooCommerce
		 *                      Multilingual & Multicurrency.
		 */
		return (bool) apply_filters( 'bundle_boss_cart_line_in_current_currency', null !== bundle_boss_wcpbc_zone() || null !== bundle_boss_wcml_prices() );
	}
}

if ( ! function_exists( 'bundle_boss_charge_amount' ) ) {
	/**
	 * A stored amount in the money the bundle line is set in: converted where
	 * the line is set in the shopper's currency, as stored otherwise.
	 *
	 * @param float           $amount  The stored figure, in base currency.
	 * @param WC_Product|null $ref     The product it belongs to.
	 * @param string          $context As bundle_boss_convert_amount().
	 * @return float
	 */
	function bundle_boss_charge_amount( float $amount, ?WC_Product $ref = null, string $context = 'price' ): float {
		return bundle_boss_cart_line_in_current_currency() ? bundle_boss_convert_amount( $amount, $context, $ref ) : $amount;
	}
}

if ( ! function_exists( 'bundle_boss_price_in_active_currency' ) ) {
	/**
	 * A figure of our own in the shopper's currency, for showing it or for
	 * setting it beside a product price that is converted already.
	 *
	 * @param WC_Product $ref The product the figure belongs to.
	 * @param float      $raw The base-currency figure.
	 * @return float
	 */
	function bundle_boss_price_in_active_currency( WC_Product $ref, float $raw ): float {
		return bundle_boss_convert_amount( $raw, 'price', $ref );
	}
}

if ( ! function_exists( 'bundle_boss_base_price' ) ) {
	/**
	 * A component's price to CHARGE, in the money the bundle line is set in.
	 *
	 * Where a currency plugin converts the line as it is read, that is base
	 * currency: the raw edit-context price, so the sum is one clean base figure
	 * the plugin converts exactly once. Where the line is set in the shopper's
	 * currency (Price Based on Country), it is the price the shopper sees, the
	 * zone's own price, which is also what the product page adds up. With no
	 * currency plugin this is exactly get_price(), so sales, tax and role
	 * pricing are untouched. The bundle component sum reads every component
	 * through here, so the whole line follows one currency rule.
	 */
	function bundle_boss_base_price( WC_Product $product ): float {
		if ( bundle_boss_currency_switched() && ! bundle_boss_cart_line_in_current_currency() ) {
			return (float) $product->get_price( 'edit' );
		}
		return (float) $product->get_price();
	}
}

if ( ! function_exists( 'bundle_boss_currency_plugin_callbacks_off' ) ) {
	/**
	 * Take the running currency plugin's price conversion off WooCommerce's
	 * price hooks, for bundle_boss_in_base_currency(); hand the result to
	 * bundle_boss_currency_plugin_callbacks_on() to put it back.
	 *
	 * Each plugin converts in objects of its own, hooked on WooCommerce's
	 * filters: WOOCS/FOX, CURCY and YayCurrency multiply a price as it is
	 * read, WooCommerce Multilingual & Multicurrency as it is read from the
	 * database, and each sets the decimals of its currency. Only those
	 * objects' callbacks come off, so every other filter on a price (a sale,
	 * a role price, tax) runs as on any visit.
	 *
	 * @param string[]|null $only The hooks to take them off; WooCommerce's price hooks when null.
	 * @return array<int,array{0:string,1:int,2:array}> What came off: the hook, the priority, the callback's entry.
	 */
	function bundle_boss_currency_plugin_callbacks_off( ?array $only = null ): array {
		global $wp_filter;
		/**
		 * The classes whose callbacks put prices in the shopper's currency,
		 * taken off WooCommerce's price hooks while the shop's own money is
		 * worked out.
		 *
		 * @param string[] $classes
		 */
		$classes = (array) apply_filters(
			'bundle_boss_currency_plugin_classes',
			array(
				'WOOCS',                                           // WOOCS / FOX.
				'WOOMULTI_CURRENCY_F_Frontend_Price',              // CURCY.
				'WOOMULTI_CURRENCY_F_Frontend_Symbol',
				'WOOMULTI_CURRENCY_Frontend_Price',                // CURCY Premium.
				'WOOMULTI_CURRENCY_Frontend_Symbol',
				'Yay_Currency\Engine\FEPages\WooCommerceCurrency', // YayCurrency.
				'WCML_Multi_Currency_Prices',                      // WooCommerce Multilingual & Multicurrency.
			)
		);
		$hooks   = null !== $only ? $only : array(
			'woocommerce_product_get_price',
			'woocommerce_product_get_regular_price',
			'woocommerce_product_get_sale_price',
			'woocommerce_product_variation_get_price',
			'woocommerce_product_variation_get_regular_price',
			'woocommerce_product_variation_get_sale_price',
			'woocommerce_variation_prices_price',
			'woocommerce_variation_prices_regular_price',
			'woocommerce_variation_prices_sale_price',
			'woocommerce_variation_prices',
			'woocommerce_get_variation_regular_price',
			'woocommerce_get_variation_sale_price',
			'woocommerce_get_variation_prices_hash',
			'raw_woocommerce_price',
			'get_post_metadata',
			'wc_get_price_decimals',
			'pre_option_woocommerce_price_num_decimals',
			'option_woocommerce_price_num_decimals',
		);
		$off     = array();
		foreach ( $hooks as $hook ) {
			if ( empty( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof WP_Hook ) {
				continue;
			}
			foreach ( $wp_filter[ $hook ]->callbacks as $priority => $entries ) {
				foreach ( $entries as $entry ) {
					$fn = $entry['function'] ?? null;
					if ( ! is_array( $fn ) || ! isset( $fn[0] ) || ! is_object( $fn[0] ) ) {
						continue;
					}
					foreach ( $classes as $class ) {
						if ( $fn[0] instanceof $class ) {
							remove_filter( $hook, $fn, $priority );
							$off[] = array( $hook, (int) $priority, $entry );
							break;
						}
					}
				}
			}
		}
		return $off;
	}
}

if ( ! function_exists( 'bundle_boss_currency_plugin_callbacks_on' ) ) {
	/**
	 * Put back what bundle_boss_currency_plugin_callbacks_off() took off, where it was.
	 *
	 * @param array<int,array{0:string,1:int,2:array}> $off
	 */
	function bundle_boss_currency_plugin_callbacks_on( array $off ): void {
		foreach ( $off as $item ) {
			add_filter( $item[0], $item[2]['function'], $item[1], (int) ( $item[2]['accepted_args'] ?? 1 ) );
		}
	}
}

if ( ! function_exists( 'bundle_boss_base_price_hash' ) ) {
	/**
	 * WooCommerce keeps a variable product's prices under a hash of what
	 * shapes them, and a currency plugin adds its currency to that hash (one
	 * reads it from the shopper's cookie). While bundle_boss_in_base_currency()
	 * runs the prices are the shop's, so they are kept under a hash of their
	 * own: never the shopper's cached prices read as the shop's, and never the
	 * shop's prices left where the shopper's are looked up.
	 *
	 * @param array|string $hash
	 * @return array|string
	 */
	function bundle_boss_base_price_hash( $hash ) {
		if ( is_array( $hash ) ) {
			$hash[] = 'bundle_boss_base_currency';
			return $hash;
		}
		return $hash . 'bundle_boss_base_currency';
	}
}

if ( ! function_exists( 'bundle_boss_in_base_currency' ) ) {
	/**
	 * Run something with every price in the shop's base currency, whoever is
	 * visiting. A stored figure (a bundle's From price and the native price
	 * mirrored from it) is the shop's money, but it can be worked out during
	 * a shopper's visit (an upgrade run by the first visitor, a component
	 * saved while an order is placed). Under a pricing zone that read the
	 * zone's item prices and stored lira as euros; under WOOCS/FOX, CURCY,
	 * YayCurrency and WooCommerce Multilingual & Multicurrency it did the
	 * same, and the next card read the lira figure converted again
	 * (319,368 lira for a 91 euro bundle). Price Based on Country's own
	 * switch takes its zone off for the call and puts it back after; the
	 * other plugins' price conversion comes off WooCommerce's price hooks
	 * and goes back (bundle_boss_currency_plugin_callbacks_off()), and
	 * BundleBoss converts none of its own money meanwhile. Another currency
	 * plugin can do the same on the two actions.
	 *
	 * With the shop's own currency on screen nothing is switched: the call
	 * runs exactly as it always has.
	 *
	 * @param callable $fn What to run.
	 * @return mixed What it returns.
	 */
	function bundle_boss_in_base_currency( callable $fn ) {
		$switched = bundle_boss_currency_switched();
		$zone_off = $switched
			&& null !== bundle_boss_wcpbc_zone()
			&& is_callable( array( 'WCPBC_Frontend_Pricing', 'unset' ) )
			&& is_callable( array( 'WCPBC_Frontend_Pricing', 'init' ) );
		$off      = array();
		if ( $switched ) {
			$off = bundle_boss_currency_plugin_callbacks_off();
			// BundleBoss converts none of its own money meanwhile (bundle_boss_currency_switched()).
			$GLOBALS['bundle_boss_base_currency_depth'] = 1 + (int) ( $GLOBALS['bundle_boss_base_currency_depth'] ?? 0 );
			add_filter( 'woocommerce_get_variation_prices_hash', 'bundle_boss_base_price_hash', PHP_INT_MAX );
		}
		if ( $zone_off ) {
			WCPBC_Frontend_Pricing::unset();
		}
		/** Prices are about to be read in the shop's base currency (put back on bundle_boss_base_currency_end). */
		do_action( 'bundle_boss_base_currency_start' );
		try {
			return $fn();
		} finally {
			do_action( 'bundle_boss_base_currency_end' );
			if ( $zone_off ) {
				WCPBC_Frontend_Pricing::init();
			}
			if ( $switched ) {
				remove_filter( 'woocommerce_get_variation_prices_hash', 'bundle_boss_base_price_hash', PHP_INT_MAX );
				$GLOBALS['bundle_boss_base_currency_depth'] = max( 0, (int) $GLOBALS['bundle_boss_base_currency_depth'] - 1 );
				bundle_boss_currency_plugin_callbacks_on( $off );
			}
		}
	}
}

if ( ! function_exists( 'bundle_boss_base_currency_decimals' ) ) {
	/**
	 * The decimals of the shop's base currency, whichever currency the
	 * shopper sees: a yen shopper's prices have none, the euro shop's still
	 * have cents.
	 */
	function bundle_boss_base_currency_decimals(): int {
		return bundle_boss_currency_switched() ? (int) bundle_boss_in_base_currency( 'wc_get_price_decimals' ) : wc_get_price_decimals();
	}
}

if ( ! function_exists( 'bundle_boss_money_decimals' ) ) {
	/**
	 * The decimals money is rounded to where the caller names none: the
	 * shopper's currency's, except while bundle_boss_set_cart_item_price()
	 * prices a line in base currency for a plugin that converts the line as
	 * it is read (WOOCS/FOX, CURCY, YayCurrency). That line is the shop's
	 * money until the plugin converts it, so it is rounded as the shop rounds
	 * it: in yen, a 94.50 euro bundle was rounded to 95 euros first and
	 * charged 16,770 yen under a page saying 16,682.
	 *
	 * And under a plugin that converts a price only as it is printed
	 * (WOOCS/FOX paid in the shop's currency), where every figure worked out
	 * here is the shop's money until it is printed: in yen, the basket's
	 * 10.50 euro saving was rounded to 11 euros and read 1,942 yen where the
	 * shopper saves 1,854.
	 */
	function bundle_boss_money_decimals(): int {
		if ( isset( $GLOBALS['bundle_boss_line_decimals'] ) ) {
			return (int) $GLOBALS['bundle_boss_line_decimals'];
		}
		if ( function_exists( 'bundle_boss_display_only_rate' ) && null !== bundle_boss_display_only_rate() ) {
			return bundle_boss_base_currency_decimals();
		}
		return wc_get_price_decimals();
	}
}

if ( ! function_exists( 'bundle_boss_in_shop_currency' ) ) {
	/**
	 * Run something with the shop's own currency on screen, whoever is
	 * visiting: its prices (bundle_boss_in_base_currency()), and its code,
	 * symbol and decimals, for words written in the shop's money (the bundle
	 * editor's). A currency plugin keeps the shopper's currency on an admin
	 * request made by script (WOOCS/FOX keeps the one the visitor's address
	 * last chose): the editor's questions card, drawn in euros, was drawn
	 * again in yen when a row changed, "+¥618" for a 3.50 euro option and
	 * its sums at no rate at all.
	 *
	 * @param callable $fn What to run.
	 * @return mixed What it returns.
	 */
	function bundle_boss_in_shop_currency( callable $fn ) {
		if ( ! bundle_boss_currency_switched() ) {
			return $fn();
		}
		return bundle_boss_in_base_currency(
			static function () use ( $fn ) {
				$off  = bundle_boss_currency_plugin_callbacks_off(
					array( 'woocommerce_currency', 'woocommerce_currency_symbol', 'wc_price_args', 'woocommerce_price_format', 'wc_get_price_decimal_separator', 'wc_get_price_thousand_separator', 'formatted_woocommerce_price', 'wc_price' )
				);
				$base = static function () {
					return (string) get_option( 'woocommerce_currency' );
				};
				add_filter( 'woocommerce_currency', $base, PHP_INT_MAX );
				try {
					return $fn();
				} finally {
					remove_filter( 'woocommerce_currency', $base, PHP_INT_MAX );
					bundle_boss_currency_plugin_callbacks_on( $off );
				}
			}
		);
	}
}

// Price Based on Country prices the 'bundle' type as the Product Bundles
// extension's wherever its Pro add-on supports that type. A BundleBoss
// bundle's money is its own and is converted above, so the plugin is asked to
// leave the bundle's price alone and it is never converted twice.
add_filter( 'wc_price_based_country_should_filter_property', 'bundle_boss_wcpbc_skip_bundles', 10, 2 );

/**
 * @param bool       $filter  Whether Price Based on Country prices this product.
 * @param WC_Product $product The product.
 * @return bool
 */
function bundle_boss_wcpbc_skip_bundles( $filter, $product ) {
	return ( $product instanceof WC_Product && 'bundle' === $product->get_type() && method_exists( $product, 'get_bundle_pricing_mode' ) ) ? false : $filter;
}

// WooCommerce Multilingual & Multicurrency converts a product's stored prices
// as they are read. A bundle's are BundleBoss's own money, converted above,
// once, so the plugin is asked to leave them as stored: converted by both, a
// 91 euro bundle's price would be converted twice.
add_filter( 'wcml_price_custom_fields', 'bundle_boss_wcml_skip_bundles', 10, 2 );

/**
 * @param string[]|mixed $keys      The price meta keys WCML converts for this post.
 * @param int|mixed      $object_id The post.
 * @return string[]|mixed
 */
function bundle_boss_wcml_skip_bundles( $keys, $object_id = 0 ) {
	if ( ! is_array( $keys ) || ! $object_id || 'bundle' !== WC_Product_Factory::get_product_type( (int) $object_id ) ) {
		return $keys;
	}
	if ( ! is_a( (string) WC_Product_Factory::get_product_classname( (int) $object_id, 'bundle' ), 'Bundle_Boss_Product_Bundle', true ) ) {
		return $keys;
	}
	return array_values( array_diff( $keys, array( '_price', '_regular_price', '_sale_price' ) ) );
}

/**
 * wc_price() in the one basis the shop shows, for a price no VAT switch will
 * flip: a cart line, an option label, a value a script prints. A VAT switch
 * (Tax Switch for WooCommerce) wraps every wc_price() in both bases for its
 * toggle; where nothing toggles, or the tags are stripped, the two run
 * together ("£10.00£12.00"). It is asked to skip this one through its own
 * documented filter. Every other wc_price() filter, a currency switcher's
 * included, still runs.
 *
 * @param float  $amount   The amount.
 * @param string $currency A currency to print it in (an order's); the one on
 *                         screen when empty.
 */
function bundle_boss_price_one_basis( float $amount, string $currency = '' ): string {
	add_filter( 'wdevs_tax_switch_skip_next_price_wrap', 'bundle_boss_skip_vat_wrap' );
	$html = '' !== $currency ? wc_price( $amount, array( 'currency' => $currency ) ) : wc_price( $amount );
	remove_filter( 'wdevs_tax_switch_skip_next_price_wrap', 'bundle_boss_skip_vat_wrap' );
	return $html;
}

/**
 * The same price as plain text: "£12.00", never "&pound;12.00". wc_price()
 * writes the symbol as an HTML entity; text that is escaped again, set as a
 * script's textContent, sent through the Store API or put in a plain-text
 * email would show the entity itself.
 *
 * @param float  $amount   The amount.
 * @param string $currency A currency to print it in (an order's); the one on
 *                         screen when empty.
 */
function bundle_boss_price_text( float $amount, string $currency = '' ): string {
	return html_entity_decode( wp_strip_all_tags( bundle_boss_price_one_basis( $amount, $currency ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * The currency an order line was paid in, for a figure recorded at checkout
 * in the money the shopper paid: '' when it is unknown. The shop's order
 * screen runs in the shop's own currency, so a lira order's saving printed
 * there with the shop's symbol ("$355.44" for ₺355,44).
 *
 * @param WC_Order_Item $item The order line.
 */
function bundle_boss_order_item_currency( $item ): string {
	$order = ( $item instanceof WC_Order_Item ) ? $item->get_order() : null;
	return $order instanceof WC_Order ? (string) $order->get_currency() : '';
}

/**
 * A price in both VAT bases, for a VAT switch (Tax Switch for WooCommerce) to
 * flip, in the markup the switch writes. Each figure is the one worked out for
 * its basis: the switch's own other basis is VAT put back on the rounded
 * figure, a penny off the basket in a shop that enters prices with VAT and
 * shows them without (a £4.35 gift read £4.36).
 *
 * @param float $shown      In the basis the shop shows.
 * @param float $other      In the other basis.
 * @param bool  $incl_shown Whether the shop shows prices with VAT.
 */
function bundle_boss_price_both( float $shown, float $other, bool $incl_shown ): string {
	$side = static function ( string $basis, float $amount, bool $on ): string {
		return '<span class="wts-price-' . $basis . ' ' . ( $on ? 'wts-active' : 'wts-inactive' ) . '">' . wp_kses_post( bundle_boss_price_one_basis( $amount ) ) . '</span>';
	};
	return '<span class="wts-price-container"><span class="wts-price-wrapper">'
		. $side( 'incl', $incl_shown ? $shown : $other, $incl_shown )
		. $side( 'excl', $incl_shown ? $other : $shown, ! $incl_shown )
		. '</span></span>';
}

/** Answers the VAT switch's skip question while bundle_boss_price_one_basis() runs. */
function bundle_boss_skip_vat_wrap(): bool {
	return true;
}
