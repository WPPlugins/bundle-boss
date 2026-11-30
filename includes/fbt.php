<?php
/**
 * Bundle Boss: Frequently Bought Together (FBT), the data, the pricing and the
 * add. Free.
 *
 * A "Frequently bought together" block on a product page: the shop picks a few
 * products to offer with this one, the shopper ticks the ones they want, and
 * the page's own Add to cart button adds them with the product, at an optional
 * small discount. Simple, variable and bundle pages all carry it.
 *
 * Deliberately SEPARATE from the bundle engine: FBT attaches to a product, does
 * not touch the configurator, the bundle cart payload or
 * bundle_boss_validate_selections, and prices its own cart lines through its
 * own hook. Gated by bundle_boss_fbt_enabled().
 *
 * Product meta (one shape for every product type):
 *   _bb_fbt_enabled      'yes' | ''   show the block on this product
 *   _bb_fbt_product_ids  int[]        products offered with it, in the shop's order
 *   _bb_fbt_discount     float        % off the offered products added with it
 *
 * A companion cart line carries an optional `bundle_boss_fbt` key
 * (`[ 'discount' => float, 'anchor' => int ]`) so the discount can be applied
 * and the line attributed.
 *
 * The cart row that offers the same products again in the cart is Pro
 * (includes/builder/fbt-cart__premium_only.php) and reads these helpers.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Feature gate: on by default; its own filter so it can be switched off.
 */
function bundle_boss_fbt_enabled(): bool {
	return (bool) apply_filters( 'bundle_boss_fbt_enabled', true );
}

if ( ! bundle_boss_fbt_enabled() ) {
	return;
}

// -----------------------------------------------------------------
// Shop settings (BundleBoss › Bought together). One option, so a new key
// never needs a migration: a missing key reads its default.
// -----------------------------------------------------------------

const BUNDLE_BOSS_FBT_SETTINGS = 'bundle_boss_fbt_settings';

/**
 * The shop's settings for bought together, defaults filled in. Pro adds its
 * own keys through the 'bundle_boss_fbt_settings_defaults' filter.
 *
 * @return array<string,mixed>
 */
function bundle_boss_fbt_settings(): array {
	$defaults = (array) apply_filters(
		'bundle_boss_fbt_settings_defaults',
		array(
			'on'  => 'yes', // the block shows on product pages
			'max' => 3,     // most rows a block shows
		)
	);
	$saved = get_option( BUNDLE_BOSS_FBT_SETTINGS, array() );
	return array_merge( $defaults, is_array( $saved ) ? $saved : array() );
}

/** One setting, by key. */
function bundle_boss_fbt_setting( string $key ) {
	$all = bundle_boss_fbt_settings();
	return $all[ $key ] ?? null;
}

/** Whether the shop shows bought together at all (the shop-wide switch). */
function bundle_boss_fbt_shop_on(): bool {
	return 'yes' === bundle_boss_fbt_setting( 'on' );
}

// -----------------------------------------------------------------
// Product settings.
// -----------------------------------------------------------------

/** The product types that can carry a block. */
function bundle_boss_fbt_anchor_types(): array {
	return (array) apply_filters( 'bundle_boss_fbt_anchor_types', array( 'simple', 'variable', 'bundle' ) );
}

/** Is a block switched on for this product? */
function bundle_boss_fbt_on( $product ): bool {
	if ( ! $product instanceof WC_Product
		|| ! in_array( $product->get_type(), bundle_boss_fbt_anchor_types(), true )
		|| ! bundle_boss_fbt_shop_on() ) {
		return false;
	}
	if ( 'yes' === $product->get_meta( '_bb_fbt_enabled' ) ) {
		return true;
	}
	/**
	 * Whether a product whose own block is off still shows one, because
	 * something else supplies its picks (Pro: the shop's category rules).
	 * Only ever asked of a product with no picks of its own.
	 *
	 * @param bool       $on      False.
	 * @param WC_Product $product The product.
	 */
	return ! bundle_boss_fbt_pick_ids( $product )
		&& (bool) apply_filters( 'bundle_boss_fbt_on_without_picks', false, $product );
}

/**
 * The products a product offers: its own picks when it has any, otherwise
 * whatever the shop's rules supply (Pro). A product's own picks always win.
 * Not filtered for sale.
 *
 * @return int[]
 */
function bundle_boss_fbt_offer_ids( $product ): array {
	$own = bundle_boss_fbt_pick_ids( $product );
	if ( $own || ! $product instanceof WC_Product ) {
		return $own;
	}
	/**
	 * Picks for a product that has none of its own (Pro: category rules).
	 *
	 * @param int[]      $ids     Empty.
	 * @param WC_Product $product The product.
	 */
	$ids = array_map( 'absint', (array) apply_filters( 'bundle_boss_fbt_rule_ids', array(), $product ) );
	return bundle_boss_fbt_ids_here( $ids, $product );
}

/**
 * Picked ids as the page offers them: on a storefront request each one is the
 * translation for the language being browsed (the French page offers the
 * French tea, in French, at its French link), and never the product itself
 * in any language. An editing screen gets the ids as stored.
 *
 * @param int[]      $ids     Stored ids.
 * @param WC_Product $product The product the block is on.
 * @return int[]
 */
function bundle_boss_fbt_ids_here( array $ids, WC_Product $product ): array {
	$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	if ( function_exists( 'bundle_boss_storefront_request' ) && bundle_boss_storefront_request() ) {
		$ids = array_values( array_unique( array_map( 'bundle_boss_localize_product_id', $ids ) ) );
	}
	$self = (int) $product->get_id();
	return array_values(
		array_filter(
			$ids,
			static function ( int $id ) use ( $self ): bool {
				return ! ( function_exists( 'bundle_boss_same_product' ) ? bundle_boss_same_product( $id, $self ) : $id === $self );
			}
		)
	);
}

/**
 * The products the shop picked, in its order, never the product itself. Not
 * filtered for sale: the editor shows every pick, the page decides.
 *
 * @return int[]
 */
function bundle_boss_fbt_pick_ids( $product ): array {
	if ( ! $product instanceof WC_Product ) {
		return array();
	}
	return bundle_boss_fbt_ids_here( (array) $product->get_meta( '_bb_fbt_product_ids' ), $product );
}

/**
 * How a picked product sits in the block:
 *   'add'  one tick adds it (a plain product);
 *   'pick' a tick plus its colour or size, chosen in the row (a product with
 *          variations whose every variation names all its options);
 *   'choose' its colour and size chosen in a window over the page (more
 *          choices than a row holds);
 *   'frame' chosen in a window over the page, its own page drawn there: its
 *          own questions (AddOnBoss and its kind), its quantity grid, a
 *          bundle's builder, a grouped product's items (includes/fbt-frame.php);
 *   'link' a link to its page, because it needs choices made there that the
 *          window cannot draw (another plugin's questions, a grid without its
 *          grid). The link keeps the deal (includes/fbt-link.php).
 * Empty when it is never offered (sold on another site, or a kind the block
 * does not know).
 */
function bundle_boss_fbt_row_kind( WC_Product $p ): string {
	if ( $p->is_type( 'external' ) ) {
		return '';
	}
	// Its own questions, its quantity grid, a bundle, a grouped product: the window.
	// (Options it can go without leave the row as it is: bundle_boss_fbt_more_options().)
	if ( '' !== bundle_boss_fbt_frame_way( $p ) ) {
		return 'frame';
	}
	// A quantity grid this build cannot draw (AddOnBoss without its grid): its
	// own page, never a tick that adds one bare with no colour or size. Its
	// link keeps the deal (includes/fbt-link.php).
	if ( 'grid' === (string) $p->get_meta( '_bundle_boss_order_layout' ) && $p->is_type( array( 'simple', 'variable' ) ) ) {
		return 'link';
	}
	if ( $p->is_type( 'simple' ) ) {
		// A product that asks questions the window cannot draw says so by not
		// supporting an add from a list: the shopper answers on its own page.
		return $p->supports( 'ajax_add_to_cart' ) ? 'add' : 'link';
	}
	if ( $p->is_type( 'variable' ) ) {
		if ( bundle_boss_fbt_variations( $p ) ) {
			return 'pick';
		}
		// More choices than a row holds (a tee in 16 colours and 4 sizes):
		// chosen in a window over the page, never on another page, so the
		// set price and the one button still take it.
		return bundle_boss_fbt_variations( $p, false ) ? 'choose' : 'link';
	}
	return (string) apply_filters( 'bundle_boss_fbt_row_kind', '', $p );
}

/**
 * Whether a product asks questions of its own on its page that an add from
 * somewhere else would skip (AddOnBoss required options and its kind).
 * WooCommerce's "ajax_add_to_cart" flag says this for a simple product but is
 * always off for a variable one, so it is asked here directly.
 */
function bundle_boss_fbt_asks_on_its_page( WC_Product $p ): bool {
	// A quantity grid always does: a colour and size for every line, even
	// when nothing on it is marked required. Added bare, it had neither.
	$asks = 'grid' === (string) $p->get_meta( '_bundle_boss_order_layout' )
		|| ( function_exists( 'addon_boss_listing_needs_choices' ) && addon_boss_listing_needs_choices( $p ) );
	return (bool) apply_filters( 'bundle_boss_fbt_asks_on_its_page', $asks, $p );
}

/**
 * Whether a product has options it can go without (AddOnBoss options, none of
 * them required, such as a logo at +£5 or a name on the back). Ticked, it goes
 * in as it is; its row also offers Add options, which opens its own page in
 * the window, so the shopper can have them. It added plain before, and the
 * shopper never learnt a logo or a name could be had.
 */
function bundle_boss_fbt_more_options( WC_Product $p ): bool {
	$more = $p->is_type( array( 'simple', 'variable' ) )
		&& 'grid' !== (string) $p->get_meta( '_bundle_boss_order_layout' )
		&& function_exists( 'addon_boss_standalone_option_sets' ) && function_exists( 'addon_boss_standalone_product_fields' )
		&& ( addon_boss_standalone_option_sets( $p ) || addon_boss_standalone_product_fields( $p ) )
		&& ! bundle_boss_fbt_asks_on_its_page( $p );
	/**
	 * Whether a product bought together has options it can go without, offered
	 * with Add options in its row.
	 *
	 * @param bool       $more Its options are all optional.
	 * @param WC_Product $p    The product.
	 */
	return (bool) apply_filters( 'bundle_boss_fbt_more_options', $more, $p );
}

/**
 * The variations a row can offer in place: in stock, priced, every option
 * named. An "any" option needs choosing on the product's page, and so does a
 * product that asks its own questions, so either makes the row a link (empty
 * here). So does a product with more choices than a row can hold.
 *
 * @return array<int,array{id:int,label:string,price:float,attrs:array}>
 */
/**
 * The choices a variable product is picked by, in the product's own order
 * ("Colour", then "Size"), each with only the values its offered variations
 * use. One select per axis reads as the product page does; one list of every
 * pair ("Navy, S … Black, L") does not.
 *
 * @return array<int,array{key:string,label:string,values:array<int,array{v:string,n:string}>}>
 */
function bundle_boss_fbt_axes( WC_Product $p, array $variations ): array {
	$axes = array();
	foreach ( array_keys( (array) $p->get_variation_attributes() ) as $name ) {
		$key           = 'attribute_' . sanitize_title( $name );
		$axes[ $key ] = array(
			'key'    => $key,
			'label'  => wc_attribute_label( $name, $p ),
			'values' => array(),
		);
	}
	foreach ( $variations as $v ) {
		foreach ( (array) ( $v['attrs'] ?? array() ) as $key => $value ) {
			if ( ! isset( $axes[ $key ] ) || '' === (string) $value ) {
				continue;
			}
			$tax  = substr( (string) $key, 10 );
			$term = taxonomy_exists( $tax ) ? get_term_by( 'slug', $value, $tax ) : null;
			$axes[ $key ]['values'][ (string) $value ] = array(
				'v' => (string) $value,
				'n' => $term ? $term->name : (string) $value,
			);
		}
	}
	$out = array();
	foreach ( $axes as $a ) {
		if ( $a['values'] ) {
			$a['values'] = array_values( $a['values'] );
			$out[]       = $a;
		}
	}
	return $out;
}

/**
 * A choice's name as a word inside a sentence: "Choose colour first". Lower
 * case, unless the language keeps nouns as written (German "Farbe wählen"):
 * the same switch "Choose your %s" on the bundle page reads.
 */
function bundle_boss_name_in_sentence( string $name ): string {
	/* translators: How a choice name is written inside "Choose your %s". Keep "lower" when your language writes it in lower case there; translate as "keep" when your language keeps nouns as written, e.g. German "Farbe". */
	if ( 'keep' === _x( 'lower', 'how a choice name is written inside Choose your %s', 'bundle-boss' ) ) {
		return $name;
	}
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
}

/** What to ask for, without an article: "colour", "colour and size". */
function bundle_boss_fbt_axes_words( array $axes ): string {
	$names = array();
	foreach ( $axes as $a ) {
		$names[] = bundle_boss_name_in_sentence( (string) $a['label'] );
	}
	return $names ? wp_sprintf_l( '%l', $names ) : __( 'an option', 'bundle-boss' );
}

/**
 * @param WC_Product $p      The product.
 * @param bool       $capped True for what a row holds in place (30 at most);
 *                           false for what the choose window offers.
 */
function bundle_boss_fbt_variations( WC_Product $p, bool $capped = true ): array {
	static $memo = array();
	$key = $p->get_id() . ( $capped ? ':row' : ':window' );
	if ( ! isset( $memo[ $key ] ) ) {
		$memo[ $key ] = bundle_boss_fbt_variations_read( $p, $capped );
	}
	return $memo[ $key ];
}

function bundle_boss_fbt_variations_read( WC_Product $p, bool $capped ): array {
	if ( ! $p->is_type( 'variable' ) || bundle_boss_fbt_asks_on_its_page( $p ) ) {
		return array();
	}
	$out = array();
	foreach ( $p->get_children() as $vid ) {
		$v = wc_get_product( $vid );
		if ( ! $v || ! $v->is_purchasable() || ! $v->is_in_stock() || (float) $v->get_price() <= 0 ) {
			continue;
		}
		$attrs = $v->get_variation_attributes();
		$words = array();
		foreach ( $attrs as $key => $value ) {
			if ( '' === (string) $value ) {
				return array(); // an "any" option: chosen on its page, not here
			}
			$tax     = substr( (string) $key, 10 ); // after "attribute_"
			$term    = taxonomy_exists( $tax ) ? get_term_by( 'slug', $value, $tax ) : null;
			$words[] = $term ? $term->name : $value;
		}
		$out[] = array(
			'id'    => $v->get_id(),
			'label' => implode( ', ', $words ),
			'price' => (float) $v->get_price(),
			'attrs' => $attrs,
		);
	}
	$cap = $capped
		? (int) apply_filters( 'bundle_boss_fbt_max_choices', 30, $p )
		// The window draws its choices from one list on the page: past this
		// many, the page would carry more than a window is worth.
		: (int) apply_filters( 'bundle_boss_fbt_max_window_choices', 600, $p );
	return count( $out ) > $cap ? array() : $out;
}

/**
 * Whether a picked product can be offered at all: published, not hidden from
 * the shop, in stock, priced above nothing where it has a price of its own,
 * and of a kind the block can show.
 */
function bundle_boss_fbt_offerable( WC_Product $p ): bool {
	if ( 'publish' !== $p->get_status() || 'hidden' === $p->get_catalog_visibility() || ! $p->is_in_stock() ) {
		return false;
	}
	$kind = bundle_boss_fbt_row_kind( $p );
	if ( '' === $kind ) {
		return false;
	}
	if ( 'add' === $kind && ( ! $p->is_purchasable() || (float) $p->get_price() <= 0 ) ) {
		return false;
	}
	// A link must lead somewhere the shopper can buy: a bundle the shop
	// cannot sell right now says "currently unavailable" on its page. A
	// grouped product is never purchasable itself; its items are.
	if ( in_array( $kind, array( 'link', 'frame' ), true ) && ! $p->is_type( 'grouped' ) && ! $p->is_purchasable() ) {
		return false;
	}
	return true;
}

/**
 * The picked products that can be offered, in the shop's order: every kind
 * (rows to tick, rows with a choice, links).
 *
 * @return int[]
 */
function bundle_boss_fbt_companion_ids( $product ): array {
	return array_values(
		array_filter(
			bundle_boss_fbt_offer_ids( $product ),
			static function ( $id ) {
				$p = wc_get_product( $id );
				return $p && bundle_boss_fbt_offerable( $p );
			}
		)
	);
}

/**
 * The ones a tick adds from this page (every kind but a link): the server's
 * list of what an add may bring along.
 *
 * @return int[]
 */
function bundle_boss_fbt_addable_ids( $product ): array {
	return array_values(
		array_filter(
			bundle_boss_fbt_companion_ids( $product ),
			static function ( $id ) {
				$p = wc_get_product( $id );
				return $p && in_array( bundle_boss_fbt_row_kind( $p ), array( 'add', 'pick', 'choose', 'frame' ), true );
			}
		)
	);
}

/** Flat discount % for the products added with this one (0 = none). */
function bundle_boss_fbt_discount( $product ): float {
	if ( ! $product instanceof WC_Product ) {
		return 0.0;
	}
	return min( 100.0, max( 0.0, (float) $product->get_meta( '_bb_fbt_discount' ) ) );
}

/**
 * Whether this product's page sells it through something other than the plain
 * add-to-cart form, so the block offers the companions only, with a button of
 * its own.
 *
 * AddOnBoss's quantity grid is the case that exists: it takes the form's place
 * on the page (colour by size quantities), so there is no plain "one of this"
 * for the block to add, and the shopper buys the product through the grid.
 * Asked of the product, never of the request, so the add handler reaches the
 * same answer the page drew. Filterable for any other page that does the same.
 */
function bundle_boss_fbt_companions_only( $product ): bool {
	$grid = $product instanceof WC_Product
		&& function_exists( 'addon_boss_product_uses_grid' )
		&& addon_boss_product_uses_grid( $product );
	return (bool) apply_filters( 'bundle_boss_fbt_companions_only', $grid, $product );
}

/**
 * Product ids in the basket right now (parents and variations), so the block
 * never offers what the shopper already has.
 *
 * @return array<int,true>
 */
function bundle_boss_fbt_in_cart(): array {
	$in = array();
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return $in;
	}
	foreach ( WC()->cart->get_cart() as $line ) {
		$in[ (int) ( $line['product_id'] ?? 0 ) ] = true;
		if ( ! empty( $line['variation_id'] ) ) {
			$in[ (int) $line['variation_id'] ] = true;
		}
	}
	return $in;
}

/**
 * Whether this product's page would mark one of its bought-together products
 * as already in this visitor's basket ("In your cart"). Such a page is the
 * visitor's own, so no page cache may keep it (bundle_boss_page_not_cacheable()).
 */
function bundle_boss_fbt_page_marks_in_cart( int $product_id ): bool {
	if ( ! $product_id || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
		return false;
	}
	$product = wc_get_product( $product_id );
	if ( ! $product || ! bundle_boss_fbt_on( $product ) ) {
		return false;
	}
	return (bool) array_intersect_key( array_flip( array_map( 'intval', bundle_boss_fbt_offer_ids( $product ) ) ), bundle_boss_fbt_in_cart() );
}

// -----------------------------------------------------------------
// Pricing: discount the companion lines added with their product. Computed
// from each product's own catalogue price (not the running cart price) so it
// never compounds across repeated total recalculations. No-op for any line
// that did not come from a block.
// -----------------------------------------------------------------

add_action( 'woocommerce_before_calculate_totals', 'bundle_boss_fbt_apply_discount', 20 );

/*
 * PRICED ON LOAD TOO. WooCommerce's side cart prints each line from the line's
 * own product, and the request that refreshes it rebuilds the cart from the
 * session without calculating totals: a line bought together read "1 x £18.00"
 * over a subtotal charging £16.20 (offers audit #12). After AddOnBoss's own
 * pass on load (20) and the bundle's (bundle_boss_price_bundles_on_load, 20),
 * which prices a bundle line afresh, so a bundle bought together takes its
 * discount here too, once.
 */
add_action( 'woocommerce_cart_loaded_from_session', 'bundle_boss_fbt_discount_on_load', 21 );

function bundle_boss_fbt_discount_on_load( $cart ) {
	bundle_boss_fbt_apply_discount( $cart, true );
}

/**
 * Everything in a basket, by product and variation id. An offer's free item
 * is not one bought: it never unlocks a lower price.
 *
 * @return array<int,true>
 */
function bundle_boss_fbt_bought_in( $cart ): array {
	$in_cart = array();
	foreach ( $cart->get_cart() as $item ) {
		if ( bundle_boss_fbt_is_offer_gift( $item ) ) {
			continue;
		}
		$in_cart[ (int) ( $item['product_id'] ?? 0 ) ] = true;
		if ( ! empty( $item['variation_id'] ) ) {
			$in_cart[ (int) $item['variation_id'] ] = true;
		}
	}
	return $in_cart;
}

function bundle_boss_fbt_apply_discount( $cart, bool $bundles = true ) {
	if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
		return;
	}

	$in_cart = bundle_boss_fbt_bought_in( $cart );

	foreach ( $cart->get_cart() as $item ) {
		$fbt = $item['bundle_boss_fbt'] ?? null;
		if ( ! is_array( $fbt ) ) {
			continue;
		}
		// A line whose options set its price (an extra chosen with its
		// questions answered): the options engine prices it, and the discount
		// comes off the product's own price inside it (below), so every option
		// stays charged in full. Priced here, the options would vanish.
		if ( bundle_boss_offer_priced_by_options( $item ) ) {
			continue;
		}

		// An FBT discount is a CONDITIONAL promise — "buy this with that and
		// save" — so the condition has to hold every time the cart is priced,
		// not just at the moment of adding. WooCommerce says the same about its
		// own conditional discount: a coupon restricted to a product stops
		// applying the instant that product leaves the basket. Without this, a
		// shopper adds the set, removes the anchor, and keeps the companion
		// cheap forever: Y at a discount without ever buying X.
		//
		// A line with no anchor recorded has nothing to check, so it keeps its
		// discount — repricing a basket that predates this is a worse surprise
		// than the leak it would close.
		$anchor = (int) ( $fbt['anchor'] ?? 0 );
		$source = ! empty( $item['variation_id'] ) ? wc_get_product( $item['variation_id'] ) : wc_get_product( $item['product_id'] ?? 0 );
		// A bundle bought together (from its link, which keeps the deal): the
		// bundle prices its line afresh on every pass (bundle_boss_set_cart_item_price,
		// priority 10) from what is in it, so that price is the base here, never
		// the product's own "from" price.
		$bundled = ! empty( $item['bundle_boss']['selections'] );
		if ( $bundled && ! $bundles ) {
			continue;
		}
		if ( $anchor && empty( $in_cart[ $anchor ] ) ) {
			// The set was broken up. Put the line back to its own price —
			// explicitly, because totals can be calculated more than once in a
			// request and an earlier pass may already have discounted it.
			if ( $source && ! $bundled ) {
				$item['data']->set_price( bundle_boss_fbt_line_price( $source ) );
			}
			continue;
		}
		// Clamp. This percentage rides on the cart LINE, which is session data,
		// and the arithmetic below turns anything over 100 into a NEGATIVE
		// price — the store paying the customer. The add handlers only ever
		// write a server-derived 0-100 (bundle_boss_fbt_discount clamps at the
		// meta), so this is not reachable through them; the repricer simply
		// must not depend on that being the only way a line can arrive.
		$pct = min( 100.0, max( 0.0, (float) ( $fbt['discount'] ?? 0 ) ) );
		if ( $pct <= 0 || ! $source ) {
			continue;
		}
		$read = bundle_boss_fbt_line_converted_as_read();
		$base = $bundled ? (float) $item['data']->get_price( $read ? 'edit' : 'view' ) : bundle_boss_fbt_line_price( $source );
		$item['data']->set_price( bundle_boss_round_money( $base * ( 1 - $pct / 100 ), $read ? bundle_boss_base_currency_decimals() : null ) );
	}
}

/**
 * True where the running currency plugin converts a cart line's price as it
 * is read (CURCY, WOOCS/FOX paid in the shopper's currency, YayCurrency): a
 * line is set in the shop's money there, and converted once.
 */
function bundle_boss_fbt_line_converted_as_read(): bool {
	return bundle_boss_currency_switched() && ! bundle_boss_cart_line_in_current_currency() && null === bundle_boss_display_only_rate();
}

/**
 * A product's own price, in the money a line bought together is set in.
 *
 * Where the plugin converts a line as it is read, that is the shop's money:
 * the price read with the plugin's conversion off (every other price filter,
 * a sale or a role price, still runs). Read converted and set on the line,
 * the plugin converted it again: a 24.50 euro cream, 13.33% off, was charged
 * ₺74.519,56 (CURCY 2.2.21, 16 Nov 2026). Everywhere else exactly the price
 * as read, as before.
 */
function bundle_boss_fbt_line_price( WC_Product $product ): float {
	if ( ! bundle_boss_fbt_line_converted_as_read() ) {
		return (float) $product->get_price();
	}
	return (float) bundle_boss_in_base_currency(
		static function () use ( $product ) {
			return $product->get_price();
		}
	);
}

/**
 * The options engine prices a line as base plus its options: on a line bought
 * together the discount takes its share off the base, while the product it
 * was bought with is still in the basket, and every option stays charged.
 * Priority 15: after AddOnBoss's own modules at 10 (a quantity break rewrites
 * the base), before an offer at 20.
 */
add_filter( 'addon_boss_line_price_parts', 'bundle_boss_fbt_option_parts', 15, 2 );

function bundle_boss_fbt_option_parts( $parts, $item ) {
	if ( ! is_array( $parts ) || ! is_array( $item ) || ! isset( $parts['base'] ) || ! is_array( $item['bundle_boss_fbt'] ?? null ) ) {
		return $parts;
	}
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return $parts;
	}
	$anchor = (int) ( $item['bundle_boss_fbt']['anchor'] ?? 0 );
	if ( $anchor && empty( bundle_boss_fbt_bought_in( WC()->cart )[ $anchor ] ) ) {
		return $parts; // the set was broken up: the product's own price
	}
	$pct = min( 100.0, max( 0.0, (float) ( $item['bundle_boss_fbt']['discount'] ?? 0 ) ) );
	if ( $pct > 0 ) {
		// The options engine prices the line in the money it is set in: the
		// shop's, where the plugin converts it as it is read. Rounded to the
		// shopper's decimals there, a 24.50 euro cream 13.33% off came to 21
		// euros in yen, ¥4.122 charged where ¥4.163 is meant (CURCY 2.2.21).
		$parts['base'] = bundle_boss_in_line_money(
			static function () use ( $parts, $pct ) {
				return bundle_boss_round_money( (float) $parts['base'] * ( 1 - $pct / 100 ) );
			}
		);
	}
	return $parts;
}

/**
 * Run a line's arithmetic in the money the line is set in: rounded to the
 * shop's decimals where the currency plugin converts the line as it is read
 * (CURCY, WOOCS/FOX paid in the shopper's currency, YayCurrency), as the
 * bundle line is (bundle_boss_set_cart_item_price()); exactly as before
 * everywhere else.
 *
 * @param callable $fn What to run.
 * @return mixed What it returns.
 */
function bundle_boss_in_line_money( callable $fn ) {
	if ( ! bundle_boss_fbt_line_converted_as_read() ) {
		return $fn();
	}
	$before                               = $GLOBALS['bundle_boss_line_decimals'] ?? null;
	$GLOBALS['bundle_boss_line_decimals'] = bundle_boss_base_currency_decimals();
	try {
		return $fn();
	} finally {
		if ( null === $before ) {
			unset( $GLOBALS['bundle_boss_line_decimals'] );
		} else {
			$GLOBALS['bundle_boss_line_decimals'] = $before;
		}
	}
}

/** An offer's free line (includes/offers.php): in the cart, but not bought. */
function bundle_boss_fbt_is_offer_gift( array $line ): bool {
	return function_exists( 'bundle_boss_offer_gift_meta' ) && null !== bundle_boss_offer_gift_meta( $line );
}

// -----------------------------------------------------------------
// The together price covers as many as were bought together: a companion
// line never has more units at the lower price than its product has in the
// basket. Raised past that, the extra units move to an ordinary line at their
// own price (each x qty = total holds on both; the companion line keeps its key).
// -----------------------------------------------------------------

foreach ( array( 'woocommerce_add_to_cart', 'woocommerce_after_cart_item_quantity_update', 'woocommerce_cart_item_removed', 'woocommerce_cart_item_restored', 'woocommerce_cart_loaded_from_session' ) as $bundle_boss_fbt_hook ) {
	add_action( $bundle_boss_fbt_hook, 'bundle_boss_fbt_fit_quantities', 25, 0 );
}
unset( $bundle_boss_fbt_hook );

function bundle_boss_fbt_fit_quantities() {
	static $busy = false;
	if ( $busy || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
		return;
	}
	$busy = true;
	$have = array(); // product or variation id => how many are bought
	foreach ( WC()->cart->get_cart() as $line ) {
		if ( bundle_boss_fbt_is_offer_gift( $line ) ) {
			continue;
		}
		$q = (int) ( $line['quantity'] ?? 0 );
		foreach ( array_unique( array_filter( array( (int) ( $line['product_id'] ?? 0 ), (int) ( $line['variation_id'] ?? 0 ) ) ) ) as $id ) {
			$have[ $id ] = ( $have[ $id ] ?? 0 ) + $q;
		}
	}
	$used = array(); // anchor : companion => units already at the together price
	foreach ( WC()->cart->get_cart() as $key => $line ) {
		$anchor = (int) ( $line['bundle_boss_fbt']['anchor'] ?? 0 );
		$cap    = $anchor ? (int) ( $have[ $anchor ] ?? 0 ) : 0;
		if ( $cap <= 0 ) {
			continue; // no anchor recorded, or the set broke: the repricer charges it in full
		}
		$pair = $anchor . ':' . (int) $line['product_id'] . ':' . (int) ( $line['variation_id'] ?? 0 );
		$room = max( 0, $cap - ( $used[ $pair ] ?? 0 ) );
		$q    = (int) $line['quantity'];
		if ( $q <= $room ) {
			$used[ $pair ] = ( $used[ $pair ] ?? 0 ) + $q;
			continue;
		}
		$over = $q - $room;
		if ( $room > 0 ) {
			WC()->cart->set_quantity( $key, $room, false );
		} else {
			WC()->cart->remove_cart_item( $key );
		}
		// The units over go on a line of their own at their own price, with
		// everything the line carries but the together price: its answers, its
		// grid's colour and size, what is in a bundle. Re-added bare, a name to
		// print or a colour was lost. Added outside the request, so nothing
		// posted with it is read twice.
		$data = array_diff_key( $line, array_flip( array( 'key', 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'data_hash', 'line_tax_data', 'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_tax', 'bundle_boss_fbt' ) ) );
		bundle_boss_fbt_with_request(
			array(),
			static function () use ( $line, $over, $data ) {
				WC()->cart->add_to_cart( (int) $line['product_id'], $over, (int) ( $line['variation_id'] ?? 0 ), (array) ( $line['variation'] ?? array() ), $data );
			}
		);
		$used[ $pair ] = ( $used[ $pair ] ?? 0 ) + $room;
	}
	$busy = false;
}

// -----------------------------------------------------------------
// A small note on a discounted line in the cart, so the price is explained.
// -----------------------------------------------------------------

add_filter( 'woocommerce_get_item_data', 'bundle_boss_fbt_cart_note', 10, 2 );

/**
 * Whether a line is charged at the together price now: it carries a discount,
 * and its main product is in the basket (not bought yet, or removed, and it is
 * at its own price, by the same test the repricer above applies).
 */
function bundle_boss_fbt_line_on( array $cart_item ): bool {
	$fbt = $cart_item['bundle_boss_fbt'] ?? null;
	if ( ! is_array( $fbt ) || empty( $fbt['discount'] ) ) {
		return false;
	}
	$anchor = (int) ( $fbt['anchor'] ?? 0 );
	if ( $anchor && function_exists( 'WC' ) && WC()->cart ) {
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( ! bundle_boss_fbt_is_offer_gift( $line ) && ( (int) ( $line['product_id'] ?? 0 ) === $anchor || (int) ( $line['variation_id'] ?? 0 ) === $anchor ) ) {
				return true;
			}
		}
		return false;
	}
	return true;
}

/**
 * A plain line's own price and what it is charged together, as entered: for
 * its struck price and the cart's "You save". Null where the line is priced
 * by its options or its bundle (their own figures say it), or not discounted.
 *
 * @return array{0:float,1:float}|null
 */
function bundle_boss_fbt_line_was( array $line ): ?array {
	if ( ! bundle_boss_fbt_line_on( $line ) || ! empty( $line['bundle_boss'] ) || bundle_boss_offer_priced_by_options( $line ) || empty( $line['data'] ) ) {
		return null;
	}
	$own = wc_get_product( ! empty( $line['variation_id'] ) ? (int) $line['variation_id'] : (int) $line['product_id'] );
	$was = $own ? (float) $own->get_price() : 0.0;
	$now = (float) $line['data']->get_price();
	return $was > $now ? array( $was, $now ) : null;
}

// The line shows its own price struck beside the together price: it showed
// £7.64 alone, the saving said nowhere (shopper walk, 23 Oct 2026).
add_filter( 'woocommerce_cart_item_price', 'bundle_boss_fbt_cart_price_html', 21, 2 );
add_filter( 'woocommerce_cart_item_subtotal', 'bundle_boss_fbt_cart_subtotal_html', 21, 2 );

function bundle_boss_fbt_cart_price_html( $html, $line ) {
	return bundle_boss_fbt_struck( (string) $html, (array) $line, 1 );
}

function bundle_boss_fbt_cart_subtotal_html( $html, $line ) {
	return bundle_boss_fbt_struck( (string) $html, (array) $line, max( 1, (int) ( $line['quantity'] ?? 1 ) ) );
}

function bundle_boss_fbt_struck( string $html, array $line, int $qty ): string {
	$w = bundle_boss_fbt_line_was( $line );
	if ( ! $w || false !== strpos( $html, '<del' ) ) {
		return $html;
	}
	$was = bundle_boss_round_money( bundle_boss_offer_cart_display( $line['data'], $w[0], $qty ) );
	return '<del aria-hidden="true">' . wp_kses_post( bundle_boss_price_one_basis( $was ) ) . '</del> ' . $html;
}

/**
 * What the bought-together lines save, as the cart shows prices (with or without VAT).
 *
 * @param string            $basis 'incl' or 'excl', or '' for the cart's.
 * @param array<string,true> $skip  Cart line keys already counted (a bundle line says its own whole saving).
 */
function bundle_boss_fbt_cart_saving( string $basis = '', array $skip = array() ): float {
	$save = 0.0;
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return 0.0;
	}
	foreach ( WC()->cart->get_cart() as $key => $line ) {
		if ( isset( $skip[ $key ] ) ) {
			continue;
		}
		$w = bundle_boss_fbt_line_was( $line );
		if ( $w ) {
			$q     = (int) $line['quantity'];
			$save += bundle_boss_round_money( bundle_boss_offer_cart_display( $line['data'], $w[0], $q, $basis ) ) - bundle_boss_round_money( bundle_boss_offer_cart_display( $line['data'], $w[1], $q, $basis ) );
		}
	}
	return bundle_boss_round_money( $save );
}

function bundle_boss_fbt_cart_note( $item_data, $cart_item ) {
	$fbt = $cart_item['bundle_boss_fbt'] ?? null;
	if ( ! is_array( $fbt ) || ! bundle_boss_fbt_line_on( (array) $cart_item ) ) {
		return $item_data;
	}
	$item_data[] = array(
		'key'   => __( 'Frequently bought together', 'bundle-boss' ),
		/* translators: %s: discount percentage */
		'value' => sprintf( __( '%s%% off', 'bundle-boss' ), rtrim( rtrim( number_format( (float) $fbt['discount'], 2 ), '0' ), '.' ) ),
	);
	return $item_data;
}

// -----------------------------------------------------------------
// The add: the ticked products ride along with the product the page's own
// button adds. Hooked on the add itself, so it works the same for the plain
// form, a theme's AJAX add and a bundle's own add, and only once the product
// actually went into the basket.
// -----------------------------------------------------------------

add_action( 'woocommerce_add_to_cart', 'bundle_boss_fbt_add_with_product', 20, 2 );

/**
 * True while the block is adding its own lines, so those adds never start
 * another round.
 */
function bundle_boss_fbt_adding( ?bool $set = null ): bool {
	static $adding = false;
	if ( null !== $set ) {
		$adding = $set;
	}
	return $adding;
}

function bundle_boss_fbt_add_with_product( $cart_item_key, $product_id ) {
	static $done = array();
	if ( bundle_boss_fbt_adding() ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the same storefront request as WooCommerce's own add-to-cart form, which carries no nonce: a guest nonce is shared by every visitor, so it would protect nothing. What may ride along, and at what price, is decided here from the product's own settings, never from the request.
	$anchor_id = absint( wp_unslash( $_POST['bb_fbt_anchor'] ?? 0 ) );
	if ( ! $anchor_id || (int) $product_id !== $anchor_id || isset( $done[ $anchor_id ] ) ) {
		return;
	}
	$picked = isset( $_POST['bb_fbt_items'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['bb_fbt_items'] ) ) : array();
	$chosen = isset( $_POST['bb_fbt_var'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['bb_fbt_var'] ) ) : array();
	// phpcs:enable
	$done[ $anchor_id ] = true;

	$anchor = wc_get_product( $anchor_id );
	if ( ! $anchor || ! $picked || ! bundle_boss_fbt_on( $anchor ) || bundle_boss_fbt_companions_only( $anchor ) ) {
		return;
	}
	bundle_boss_fbt_added_names( bundle_boss_fbt_add_companions( $anchor, $picked, $chosen, bundle_boss_fbt_posted_payloads() ) );
}

/**
 * What rode along with the add just made, so WooCommerce's own "added to your
 * cart" message can name it: one message, not two. Each add sets it afresh;
 * the message takes it, once.
 *
 * @param string[]|null $set Names to remember, or null to read.
 * @return string[]
 */
function bundle_boss_fbt_added_names( ?array $set = null ): array {
	static $names = array();
	if ( null !== $set ) {
		$names = $set;
	}
	return $names;
}

add_filter( 'woocommerce_add_to_cart_redirect', 'bundle_boss_fbt_add_then_redirect', 30, 2 );

/**
 * After the box's add, a fresh page: the product's own (or the cart, when the
 * shop goes there after an add). WooCommerce otherwise draws the product page
 * as the answer to the add itself, and Back from the cart to it sent the add
 * again: the product and every extra, one more each time. The added message
 * rides the session across.
 */
function bundle_boss_fbt_add_then_redirect( $url, $product = null ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- only read, to tell the box's add from any other.
	$anchor = absint( wp_unslash( $_POST['bb_fbt_anchor'] ?? 0 ) );
	$picked = ! empty( $_POST['bb_fbt_items'] );
	// phpcs:enable
	if ( $url || ! $anchor || ! $picked || ! $product instanceof WC_Product || $product->get_id() !== $anchor ) {
		return $url;
	}
	// A theme's AJAX add (Shoptimizer, and many more) posts the same form by
	// fetch and reads JSON back. WooCommerce sends the redirect to that fetch
	// too, so it got the product page instead: the cart and its count did not
	// change until a refresh, and the page was fetched once more for nothing
	// (seen live, 29 Oct 2026). Nothing goes into history there, so
	// there is no Back to guard.
	if ( ! bundle_boss_fbt_is_page_post() ) {
		return $url;
	}
	return 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ? wc_get_cart_url() : $product->get_permalink();
}

/**
 * True when this add is the browser posting the product page's form (a page
 * load that lands in history), false for a script's fetch or XHR.
 */
function bundle_boss_fbt_is_page_post(): bool {
	if ( wp_doing_ajax() || wp_is_json_request() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return false;
	}
	$with = isset( $_SERVER['HTTP_X_REQUESTED_WITH'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REQUESTED_WITH'] ) ) ) : '';
	if ( 'xmlhttprequest' === $with ) {
		return false;
	}
	// Sent by every current browser: "navigate" for a page load, "cors" or
	// "same-origin" for a script's fetch, with or without X-Requested-With.
	$mode = isset( $_SERVER['HTTP_SEC_FETCH_MODE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_MODE'] ) ) ) : '';
	return '' === $mode || 'navigate' === $mode;
}

add_filter( 'wc_add_to_cart_message_html', 'bundle_boss_fbt_added_message', 20 );

function bundle_boss_fbt_added_message( $message ) {
	$names = bundle_boss_fbt_added_names();
	if ( ! $names ) {
		return $message;
	}
	bundle_boss_fbt_added_names( array() ); // said once
	return $message . ' ' . esc_html(
		/* translators: %s: the names of the products added with this one */
		sprintf( __( 'Also added: %s.', 'bundle-boss' ), wp_sprintf( '%l', $names ) )
	);
}

/**
 * Add the ticked companions of a product. The product's own picks are the
 * authority on what may be added; the discount is the product's own setting.
 *
 * @param WC_Product $anchor The product they are bought with.
 * @param int[]      $picked Ticked product ids.
 * @param int[]      $chosen   Variation id chosen in a row, by product id.
 * @param string[]   $payloads The window's answers, as the extra's form sends them, by product id.
 * @return string[] Names of what went in.
 */
function bundle_boss_fbt_add_companions( WC_Product $anchor, array $picked, array $chosen, array $payloads = array() ): array {
	$allowed  = bundle_boss_fbt_addable_ids( $anchor );
	$discount = bundle_boss_fbt_discount( $anchor );
	$data     = $discount > 0 ? array( 'bundle_boss_fbt' => array( 'discount' => $discount, 'anchor' => $anchor->get_id() ) ) : array();
	$names    = array();

	bundle_boss_fbt_adding( true );
	try {
		foreach ( array_values( array_unique( array_map( 'absint', $picked ) ) ) as $cid ) {
			if ( ! in_array( $cid, $allowed, true ) ) {
				continue;
			}
			$p = wc_get_product( $cid );
			if ( ! $p ) {
				continue;
			}
			$kind = bundle_boss_fbt_row_kind( $p );
			if ( 'frame' === $kind ) {
				// Answered in the window: its own checks, then in with its answers.
				$name = bundle_boss_fbt_frame_add( $p, (string) ( $payloads[ $cid ] ?? '' ), $data );
				if ( is_wp_error( $name ) ) {
					wc_add_notice( $name->get_error_message(), 'error' );
				} else {
					$names[] = $name;
				}
				continue;
			}
			if ( '' !== (string) ( $payloads[ $cid ] ?? '' ) && bundle_boss_fbt_more_options( $p ) ) {
				// Options added in the window (Add options): in with them, as its form sends them.
				$name = bundle_boss_fbt_frame_add( $p, (string) $payloads[ $cid ], $data );
				if ( is_wp_error( $name ) ) {
					wc_add_notice( $name->get_error_message(), 'error' );
				} else {
					$names[] = $name;
				}
				continue;
			}
			if ( in_array( $kind, array( 'pick', 'choose' ), true ) ) {
				$vid = (int) ( $chosen[ $cid ] ?? 0 );
				$hit = null;
				foreach ( bundle_boss_fbt_variations( $p, false ) as $v ) {
					if ( $v['id'] === $vid ) {
						$hit = $v;
						break;
					}
				}
				if ( ! $hit ) {
					continue; // no choice made, or one that is not on offer
				}
				if ( WC()->cart->add_to_cart( $cid, 1, $vid, $hit['attrs'], $data ) ) {
					$names[] = $p->get_name() . ( '' !== $hit['label'] ? ' (' . $hit['label'] . ')' : '' );
				}
				continue;
			}
			if ( WC()->cart->add_to_cart( $cid, 1, 0, array(), $data ) ) {
				$names[] = $p->get_name();
			}
		}
	} finally {
		bundle_boss_fbt_adding( false );
	}

	return $names;
}

require_once __DIR__ . '/fbt-frame.php';
require_once __DIR__ . '/fbt-link.php';
require_once __DIR__ . '/fbt-admin.php';
require_once __DIR__ . '/fbt-frontend.php';
