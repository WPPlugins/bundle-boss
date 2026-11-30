<?php
/**
 * Offers: buy one, get one, set on a product.
 *
 * Every offer is one private `bb_offer` post with its settings in one meta
 * row. Posts, not product meta or one shared option, because the Offers list
 * reads every offer (set on a product or shop-wide) in a single query, and an
 * order that uses an offer counts that use on the offer's own post instead of
 * rewriting a shared option two checkouts could race on. The cart never runs
 * that query: it reads a compact index of the switched-on offers, one
 * autoloaded option rebuilt on every save.
 *
 * The free units ride on their own cart line, marked as the offer's, at the
 * offer's price. The line the shopper paid for is never repriced, so each x
 * qty = total holds on both lines, tax and coupons work on real prices, and
 * the order carries the same two lines a refund can read.
 *
 * Same product (free): the cart offers the free units ("Add 1, free"); they
 * shrink when fewer are bought and go when none are. Other types are Pro
 * (includes/builder/offers__premium_only.php), through the filters below.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'bundle_boss_offer_register' );

function bundle_boss_offer_register() {
	register_post_type(
		'bb_offer',
		array(
			'labels'          => array( 'name' => __( 'Offers', 'bundle-boss' ) ),
			'public'          => false,
			'show_ui'         => false,
			'show_in_rest'    => false,
			'rewrite'         => false,
			'query_var'       => false,
			'capability_type' => 'product',
			'map_meta_cap'    => true,
			'supports'        => array( 'title' ),
		)
	);
}

/** Every setting an offer has, with its default. */
function bundle_boss_offer_defaults(): array {
	return array(
		'type'         => 'same',   // which engine prices it (Pro adds more)
		'scope'        => 'product', // set on one product, or shop-wide
		'product'      => 0,        // the product it is set on
		'buy'          => 1,
		'get'          => 1,
		'gift'         => 0,        // the free item, when it is not the product itself
		'reward'       => 'free',   // free, pct (Pro adds a fixed price)
		'pct'          => 50.0,
		'fixed'        => 0.0,
		'limit'        => 'every',  // once per order, or for every set bought
		'cap'          => 0,        // most free items per order; 0 = no cap
		'on'           => false,
		'badge'        => true,     // a badge on the product's card in the shop
		'start'        => 0,
		'end'          => 0,
		'per_customer' => 0,
		'stop_after'   => 0,
		'returns'      => 'choice',
		'returns_show' => true,       // the returns rule to shoppers: checkout, the order page, its emails; the order screen always keeps it
		'buys'       => array(),    // shop-wide (Pro): [ kind, id ] of product, cat, tag or brand
		'match'        => 'any',      // any of them, or all of them (Buy A + B, get C)
		'gifts'        => array(),    // Choose a gift (Pro): the products to pick from
		'pick'         => 'cheapest', // which go free in a mix: the cheapest or the dearest
		'pairs'        => 'any',      // same product: any colour pairs up, or the same colour only
		'coupons'      => 'yes',      // codes too: yes (both apply), best (the bigger saving), no (the offer only)
		'name'         => '',         // a shop-wide offer's own name in the list
		'links'        => true,       // the free item and the gifts open their pages, in a new tab
		'trigger'      => 'products', // Choose a gift (Pro): earned by the products bought, or by the cart's spend
		'tiers'        => array(),    // by spend: up to three [ at, picks, gifts ] (offers-tiers__premium_only.php)
		'stack'        => 'each',     // by spend: gifts from each tier reached, or the highest only
		'look'         => 'pic',      // by spend: the cart's bar with gift pictures, or simple
		'empty'        => false,      // by spend: the bar shows on an empty cart too
		'show_on'      => array(),    // by spend: also a line on product and/or shop pages (off until ticked)
		'at_checkout'  => true,       // by spend: a gift earned and not chosen is chosen at checkout
		'show_worth'   => true,       // by spend: each gift's own price, struck, before Free
	);
}

/** An offer's settings, each one checked and in range. */
function bundle_boss_offer_clean( array $o ): array {
	$d = bundle_boss_offer_defaults();
	$o = array_merge( $d, array_intersect_key( $o, $d ) );
	$o['type']         = sanitize_key( (string) $o['type'] ) ?: 'same';
	$o['scope']        = 'shop' === $o['scope'] ? 'shop' : 'product';
	$o['product']      = absint( $o['product'] );
	$o['buy']          = max( 1, min( 99, (int) $o['buy'] ) );
	$o['get']          = max( 1, min( 99, (int) $o['get'] ) );
	$o['gift']         = absint( $o['gift'] );
	$o['reward']       = in_array( $o['reward'], array( 'free', 'pct', 'fixed' ), true ) ? $o['reward'] : 'free';
	$o['pct']          = min( 100.0, max( 0.0, (float) $o['pct'] ) );
	$o['fixed']        = max( 0.0, (float) $o['fixed'] );
	$o['limit']        = 'once' === $o['limit'] ? 'once' : 'every';
	$o['cap']          = max( 0, min( 999, (int) $o['cap'] ) );
	$o['on']           = (bool) $o['on'];
	$o['badge']        = (bool) $o['badge'];
	$o['links']        = (bool) $o['links'];
	$o['start']        = absint( $o['start'] );
	$o['end']          = absint( $o['end'] );
	$o['per_customer'] = absint( $o['per_customer'] );
	$o['stop_after']   = absint( $o['stop_after'] );
	$o['returns']      = sanitize_key( (string) $o['returns'] ) ?: 'choice';
	$o['returns_show'] = (bool) $o['returns_show'];
	$buys              = array();
	foreach ( (array) $o['buys'] as $b ) {
		$b    = (array) $b;
		$kind = sanitize_key( (string) ( $b[0] ?? ( $b['kind'] ?? '' ) ) );
		$bid  = absint( $b[1] ?? ( $b['id'] ?? 0 ) );
		if ( $bid && in_array( $kind, array( 'product', 'cat', 'tag', 'brand' ), true ) ) {
			$buys[] = array( $kind, $bid );
		}
	}
	$o['buys']    = array_slice( $buys, 0, 50 );
	$o['match']   = 'all' === $o['match'] ? 'all' : 'any';
	$o['gifts']   = array_slice( array_values( array_filter( array_map( 'absint', (array) $o['gifts'] ) ) ), 0, 6 );
	$o['pick']    = 'dearest' === $o['pick'] ? 'dearest' : 'cheapest';
	$o['pairs']   = 'same' === $o['pairs'] ? 'same' : 'any';
	$o['coupons'] = in_array( $o['coupons'], array( 'no', 'best' ), true ) ? $o['coupons'] : 'yes';
	$o['name']    = sanitize_text_field( (string) $o['name'] );
	$o['trigger'] = 'spend' === $o['trigger'] ? 'spend' : 'products';
	$o['tiers']   = (array) $o['tiers'];
	$o['stack']   = 'best' === $o['stack'] ? 'best' : 'each';
	$o['look']    = 'simple' === $o['look'] ? 'simple' : 'pic';
	$o['empty']   = (bool) $o['empty'];
	/** An offer's settings once checked (Pro checks the spend tiers). */
	return (array) apply_filters( 'bundle_boss_offer_cleaned', $o );
}

/** One offer by id, or null. */
function bundle_boss_offer_get( int $id ): ?array {
	if ( $id <= 0 || 'bb_offer' !== get_post_type( $id ) ) {
		return null;
	}
	$o = get_post_meta( $id, '_bb_offer', true );
	if ( ! is_array( $o ) ) {
		return null;
	}
	$o       = bundle_boss_offer_clean( $o );
	$o['id'] = $id;
	if ( function_exists( 'bundle_boss_storefront_request' ) && has_filter( 'wpml_object_id' ) && bundle_boss_storefront_request() ) {
		$o = bundle_boss_offer_in_language( $o );
	}
	return $o;
}

/** Save an offer (new when $id is 0); returns its id. */
function bundle_boss_offer_save( array $o, int $id = 0 ): int {
	$o     = bundle_boss_offer_clean( $o );
	$title = wp_strip_all_tags( bundle_boss_offer_label( $o ) );
	if ( $id > 0 && 'bb_offer' === get_post_type( $id ) ) {
		$post = array( 'ID' => $id, 'post_title' => $title );
		// Switched on from its product: an archived offer comes back to the list.
		if ( ! empty( $o['on'] ) && 'bb_archived' === get_post_status( $id ) ) {
			$post['post_status'] = 'publish';
		}
		wp_update_post( $post );
	} else {
		$id = (int) wp_insert_post(
			array(
				'post_type'   => 'bb_offer',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
	}
	if ( $id <= 0 ) {
		return 0;
	}
	update_post_meta( $id, '_bb_offer', $o );
	update_post_meta( $id, '_bb_offer_product', (int) $o['product'] );
	bundle_boss_offer_reindex();
	return $id;
}

/**
 * Change the offer set on a product (creating it the first time); returns its
 * id. Only the settings passed change.
 */
function bundle_boss_offer_save_for_product( WC_Product $product, array $changes ): int {
	$pid      = $product->get_id();
	$id       = (int) get_post_meta( $pid, '_bb_offer_id', true );
	$existing = $id ? bundle_boss_offer_get( $id ) : null;
	// A product copied before its offer id was left behind on duplicate still
	// points at the original's offer: never re-point another product's offer.
	if ( ! $existing || 'product' !== $existing['scope'] || (int) $existing['product'] !== $pid ) {
		$id       = 0;
		$existing = bundle_boss_offer_defaults();
	}
	unset( $existing['id'] );
	$o            = array_merge( $existing, $changes );
	$o['scope']   = 'product';
	$o['product'] = $pid;
	$id           = bundle_boss_offer_save( $o, $id );
	if ( $id ) {
		update_post_meta( $pid, '_bb_offer_id', $id );
	}
	return $id;
}

/** A product's copy starts with no offer: the original's stays the original's. */
add_filter( 'woocommerce_duplicate_product_exclude_meta', 'bundle_boss_offer_duplicate_exclude' );

function bundle_boss_offer_duplicate_exclude( $keys ) {
	$keys   = (array) $keys;
	$keys[] = '_bb_offer_id';
	return $keys;
}

// -----------------------------------------------------------------
// The index the cart reads: every switched-on offer, one autoloaded option.
// -----------------------------------------------------------------

function bundle_boss_offer_reindex(): void {
	$ids   = get_posts(
		array(
			'post_type'        => 'bb_offer',
			'post_status'      => 'publish',
			'numberposts'      => -1,
			'fields'           => 'ids',
			'no_found_rows'    => true,
		)
	);
	$index = array();
	foreach ( $ids as $id ) {
		$o = bundle_boss_offer_get( (int) $id );
		if ( $o && $o['on'] ) {
			$index[ (int) $id ] = $o;
		}
	}
	update_option( 'bundle_boss_offer_index', $index, true );
	bundle_boss_offer_owner_reset();
	bundle_boss_offer_live_reset();
}

/**
 * The live list is rebuilt once after each update. It is only rebuilt when
 * an offer is saved or deleted, so an offer saved by an older version kept
 * the shape that version gave it, and a setting added since read as missing.
 * An update is not an activation: this runs on the first request after it.
 */
add_action( 'init', 'bundle_boss_offer_reindex_on_update', 20 );

function bundle_boss_offer_reindex_on_update(): void {
	if ( (string) get_option( 'bundle_boss_offer_index_version' ) === BUNDLE_BOSS_VERSION ) {
		return;
	}
	update_option( 'bundle_boss_offer_index_version', BUNDLE_BOSS_VERSION, true );
	if ( false !== get_option( 'bundle_boss_offer_index', false ) ) {
		bundle_boss_offer_reindex();
	}
}

add_action( 'deleted_post', 'bundle_boss_offer_reindex_on_delete', 10, 2 );
add_action( 'trashed_post', 'bundle_boss_offer_reindex_on_delete' );

function bundle_boss_offer_reindex_on_delete( $post_id, $post = null ) {
	$type = $post instanceof WP_Post ? $post->post_type : get_post_type( $post_id );
	if ( 'bb_offer' === $type ) {
		bundle_boss_offer_reindex();
	}
}

/**
 * A product deleted for good takes its own offer with it: left behind, it
 * sat in the cart's index with nothing to run on. (In the Trash, the offer
 * waits: restoring the product brings it back.)
 */
add_action( 'before_delete_post', 'bundle_boss_offer_delete_with_product', 10, 2 );

function bundle_boss_offer_delete_with_product( $post_id, $post = null ) {
	$type = $post instanceof WP_Post ? $post->post_type : get_post_type( $post_id );
	if ( 'product' !== $type ) {
		return;
	}
	$id = (int) get_post_meta( (int) $post_id, '_bb_offer_id', true );
	$o  = $id ? bundle_boss_offer_get( $id ) : null;
	if ( $o && 'product' === $o['scope'] && (int) $o['product'] === (int) $post_id ) {
		wp_delete_post( $id, true ); // deleted_post reindexes
	}
}

/** Every switched-on offer, by id. */
function bundle_boss_offers_on(): array {
	$index = get_option( 'bundle_boss_offer_index', array() );
	$index = is_array( $index ) ? $index : array();
	if ( $index && function_exists( 'bundle_boss_storefront_request' ) && has_filter( 'wpml_object_id' ) && bundle_boss_storefront_request() ) {
		// A shopper meets every offer in the language they browse in: the
		// offer set on the English coffee covers the French coffee in a French
		// basket, and gives the French gift. Worked out once per language and
		// index (WPML, Polylang; WPML sandbox, 24 Nov 2026: a French basket of
		// three coffees got nothing free).
		static $here = array();
		$lang = (string) apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop filter, also answered by Polylang.
		$sig  = $lang . '|' . md5( (string) wp_json_encode( $index ) );
		if ( ! isset( $here[ $sig ] ) ) {
			$here[ $sig ] = array_map( 'bundle_boss_offer_in_language', $index );
		}
		return $here[ $sig ];
	}
	return $index;
}

/**
 * An offer with every product and term it names read as the language being
 * browsed knows them: the product it is set on, the free item, the gifts to
 * choose from, a shop-wide offer's products, categories, tags and brands,
 * and each spend tier's gifts. What it costs and how it counts never change.
 *
 * @param mixed $o A stored offer.
 * @return mixed
 */
function bundle_boss_offer_in_language( $o ) {
	if ( ! is_array( $o ) || ! function_exists( 'bundle_boss_localize_product_id' ) ) {
		return $o;
	}
	foreach ( array( 'product', 'gift' ) as $key ) {
		if ( ! empty( $o[ $key ] ) ) {
			$o[ $key ] = bundle_boss_localize_product_id( (int) $o[ $key ] );
		}
	}
	if ( ! empty( $o['gifts'] ) && is_array( $o['gifts'] ) ) {
		$o['gifts'] = array_map(
			static function ( $id ) {
				return bundle_boss_localize_product_id( (int) $id );
			},
			$o['gifts']
		);
	}
	if ( ! empty( $o['buys'] ) && is_array( $o['buys'] ) ) {
		foreach ( $o['buys'] as $i => $t ) {
			if ( ! is_array( $t ) || ! isset( $t[0], $t[1] ) ) {
				continue;
			}
			if ( 'product' === $t[0] ) {
				$o['buys'][ $i ][1] = bundle_boss_localize_product_id( (int) $t[1] );
			} else {
				$tax = array( 'cat' => 'product_cat', 'tag' => 'product_tag', 'brand' => 'product_brand' )[ (string) $t[0] ] ?? '';
				if ( '' !== $tax ) {
					$o['buys'][ $i ][1] = bundle_boss_localize_term_id( (int) $t[1], $tax );
				}
			}
		}
	}
	if ( ! empty( $o['tiers'] ) && is_array( $o['tiers'] ) ) {
		foreach ( $o['tiers'] as $i => $tier ) {
			if ( is_array( $tier ) && ! empty( $tier['gifts'] ) && is_array( $tier['gifts'] ) ) {
				$o['tiers'][ $i ]['gifts'] = array_map(
					static function ( $id ) {
						return bundle_boss_localize_product_id( (int) $id );
					},
					$tier['gifts']
				);
			}
		}
	}
	return $o;
}

/** The offer types this build prices. The free build prices the same product. */
function bundle_boss_offer_types(): array {
	return array_values( (array) apply_filters( 'bundle_boss_offer_types', array( 'same' ) ) );
}

/** The rewards this build gives: free, or a % off. */
function bundle_boss_offer_rewards(): array {
	return array_values( (array) apply_filters( 'bundle_boss_offer_rewards', array( 'free', 'pct' ) ) );
}

/** The product the free units are of: the product itself, unless Pro says otherwise. */
function bundle_boss_offer_gift_id( array $o ): int {
	return (int) apply_filters( 'bundle_boss_offer_gift_id', 'same' === $o['type'] ? (int) $o['product'] : 0, $o );
}

/**
 * Running right now: switched on, a type and reward this build prices, and
 * both the product and the free item on sale and in stock. An offer whose
 * free item ran out stays quiet everywhere rather than promise what the cart
 * cannot give.
 */
function bundle_boss_offer_is_live( array $o ): bool {
	// Asked for every offer on every cart change: worked out once per request,
	// and again whenever an offer, a product or its stock changes.
	static $memo = array();
	if ( ! empty( $o['__reset'] ) ) {
		$memo = array();
		return false;
	}
	$sig = md5( (string) wp_json_encode( $o ) . '|' . implode( ',', bundle_boss_offer_types() ) . '|' . implode( ',', bundle_boss_offer_rewards() ) . '|' . (int) bundle_boss_offer_pro_rules() );
	if ( ! isset( $memo[ $sig ] ) ) {
		$memo[ $sig ] = bundle_boss_offer_check_live( $o );
	}
	return $memo[ $sig ];
}

/** Forget what is running (an offer, a product or its stock changed). */
function bundle_boss_offer_live_reset() {
	bundle_boss_offer_is_live( array( '__reset' => 1 ) );
}

foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock', 'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status', 'woocommerce_update_product', 'woocommerce_update_product_variation' ) as $bundle_boss_offer_hook ) {
	add_action( $bundle_boss_offer_hook, 'bundle_boss_offer_live_reset', 99, 0 );
}
unset( $bundle_boss_offer_hook );

/** Settings only Pro carries out: dates, use limits and the coupon rule. */
function bundle_boss_offer_needs_pro( array $o ): bool {
	return ! empty( $o['start'] ) || ! empty( $o['end'] ) || ! empty( $o['stop_after'] ) || ! empty( $o['per_customer'] ) || 'yes' !== ( $o['coupons'] ?? 'yes' );
}

/** True where those settings are carried out (Pro says so). */
function bundle_boss_offer_pro_rules(): bool {
	return (bool) apply_filters( 'bundle_boss_offer_pro_rules', false );
}

/**
 * Every setting the offer has is honoured here. An offer saved with an end
 * date, a use limit or a coupon rule does not run where those cannot be kept:
 * an offer that outlives its end date would promise what the shop withdrew.
 */
function bundle_boss_offer_honoured( array $o ): bool {
	return ! bundle_boss_offer_needs_pro( $o ) || bundle_boss_offer_pro_rules();
}

/**
 * @param array $o          The offer.
 * @param bool  $gift_stock Whether the free item must be in stock: false asks
 *                          whether only its stock keeps the offer from running.
 */
function bundle_boss_offer_check_live( array $o, bool $gift_stock = true ): bool {
	if ( empty( $o['on'] ) ) {
		return false;
	}
	if ( ! in_array( $o['type'], bundle_boss_offer_types(), true ) || ! in_array( $o['reward'], bundle_boss_offer_rewards(), true ) || ! bundle_boss_offer_honoured( $o ) ) {
		return false;
	}
	$gift = bundle_boss_offer_gift_id( $o );
	foreach ( array( (int) $o['product'], $gift ) as $i => $pid ) {
		if ( ! $pid && 'shop' === $o['scope'] ) {
			continue; // shop-wide: no one product to check; Pro checks its own
		}
		$p = $pid ? wc_get_product( $pid ) : null;
		if ( ! $p || 'publish' !== get_post_status( $p->get_parent_id() ?: $p->get_id() ) || ! $p->is_purchasable() ) {
			return false;
		}
		if ( ! $p->is_in_stock() && ( $gift_stock || 1 !== $i || $pid === (int) $o['product'] ) ) {
			return false;
		}
	}
	return (bool) apply_filters( 'bundle_boss_offer_is_live', true, $o );
}

/**
 * The offer a product would show but for its free item running out, when the
 * free item is another product (Pro). Its page says the free item has run out
 * rather than drop the offer without a word (a shopper who came for the deal),
 * and the basket says the same under the product. Null when none.
 */
function bundle_boss_offer_gone_for_product( int $product_id ): ?array {
	if ( $product_id <= 0 || bundle_boss_offer_for_product( $product_id ) ) {
		return null;
	}
	$line = array( 'product_id' => $product_id, 'variation_id' => 0 );
	foreach ( bundle_boss_offers_on() as $id => $o ) {
		$o['id'] = (int) $id;
		// More of the same runs out with the product itself: only a free item that is another product.
		$gid = bundle_boss_offer_gift_id( $o );
		if ( ! $gid || $gid === (int) $o['product'] ) {
			continue;
		}
		$mine = 'product' === $o['scope'] ? (int) $o['product'] === $product_id : bundle_boss_offer_covers( $o, $line );
		$gift = wc_get_product( $gid );
		if ( $mine && $gift && ! $gift->is_in_stock() && bundle_boss_offer_check_live( $o, false ) ) {
			return $o;
		}
	}
	return null;
}

/**
 * The live offer set on a product (its parent, for a variation), or null.
 *
 * Never on a bundle: a bundle prices itself and the basket applies no offer
 * to it, so an offer left on one (set before the product became a bundle)
 * showed "Buy 2, get 1 at 20% off: £167.97" over a basket charging £179.97.
 */
function bundle_boss_offer_for_product( int $product_id ): ?array {
	if ( $product_id <= 0 ) {
		return null;
	}
	$p = wc_get_product( $product_id );
	if ( $p instanceof WC_Product && $p->is_type( 'bundle' ) ) {
		return null;
	}
	/**
	 * Whether this product's offers stand aside for now (another way of selling
	 * it has taken over the product), on its page and in the basket.
	 *
	 * @param bool $paused     False by default.
	 * @param int  $product_id The product.
	 */
	if ( apply_filters( 'bundle_boss_offer_product_paused', false, $product_id ) ) {
		return null;
	}
	// The offer the cart would give it, by the cart's own rule (the bigger
	// saving owns the line): a tee with its own "Buy 2, get 1 half price" in a
	// "3 for 2, cheapest free" category showed the one and was charged the
	// other, its running total naming the wrong deal (docs walk, 23 Oct 2026).
	if ( $p instanceof WC_Product ) {
		$own = bundle_boss_offer_owner( array( 'product_id' => $product_id, 'variation_id' => 0, 'quantity' => 1, 'data' => $p ) );
		$won = $own ? bundle_boss_offer_on( $own ) : null;
		if ( $won ) {
			$won['id'] = $own;
			if ( bundle_boss_offer_is_live( $won ) ) {
				return $won;
			}
		}
	}
	foreach ( bundle_boss_offers_on() as $id => $o ) {
		if ( 'product' === $o['scope'] && bundle_boss_same_product( (int) $o['product'], (int) $product_id ) ) {
			$o['id'] = (int) $id;
			return bundle_boss_offer_is_live( $o ) ? $o : null;
		}
	}
	/**
	 * A shop-wide offer that covers this product (Pro), when it has none of its own.
	 *
	 * @param array|null $o          The offer, or null.
	 * @param int        $product_id The product.
	 */
	$o = apply_filters( 'bundle_boss_offer_for_product', null, $product_id );
	return is_array( $o ) ? $o : null;
}

/**
 * Whether this request draws a page (a page cache may keep it for everyone),
 * not an answer to one visitor's script.
 */
function bundle_boss_offer_page_drawing(): bool {
	return ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! is_admin()
		&& ! ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() );
}

/**
 * Whether this request draws a page that names the offer an empty basket
 * gets: a page for a guest. A signed-in shopper's page is no page cache's to
 * keep for others, so it names their own straight away, as before.
 */
function bundle_boss_offer_neutral_page(): bool {
	return bundle_boss_offer_page_drawing() && ! is_user_logged_in();
}

/**
 * The offer a page names for a product: on a page, the one an empty basket
 * would be given; in an answer to a visitor's script, their own.
 *
 * Where two offers cover a product, the basket decides which one it gives
 * (bundle_boss_offer_owner(): the one it is fewest items from), and a code
 * in it can beat a "Better deal only" offer (Pro). A page named the offer
 * the first visitor's basket chose, with the prices their code left, and a
 * page cache kept that for every visitor. The page is the same for everyone
 * now; the box's script asks for the visitor's own once the page has loaded
 * (js/offers-now.js), where their basket can name another.
 */
function bundle_boss_offer_for_page( int $product_id ): ?array {
	if ( ! bundle_boss_offer_neutral_page() ) {
		return bundle_boss_offer_for_product( $product_id );
	}
	return bundle_boss_offer_as_page( 'bundle_boss_offer_for_product', $product_id );
}

/**
 * Run $fn as a page draws an offer: the offers ranked as for an empty basket
 * (bundle_boss_offer_owner()), and no code in the basket beating one (Pro:
 * bundle_boss_offer_raw()). Only on a page; an answer to a visitor's script
 * is theirs.
 *
 * @param callable $fn   What to run.
 * @param mixed    ...$a Its arguments.
 * @return mixed What it returns.
 */
function bundle_boss_offer_as_page( callable $fn, ...$a ) {
	if ( ! bundle_boss_offer_neutral_page() ) {
		return $fn( ...$a );
	}
	$GLOBALS['bundle_boss_offer_neutral'] = 1 + (int) ( $GLOBALS['bundle_boss_offer_neutral'] ?? 0 );
	$raw                                  = function_exists( 'bundle_boss_offer_raw' ) ? bundle_boss_offer_raw() : null;
	if ( null !== $raw ) {
		bundle_boss_offer_raw( true );
	}
	try {
		return $fn( ...$a );
	} finally {
		if ( null !== $raw ) {
			bundle_boss_offer_raw( $raw );
		}
		$GLOBALS['bundle_boss_offer_neutral'] = max( 0, (int) $GLOBALS['bundle_boss_offer_neutral'] - 1 );
	}
}

/**
 * Whether a visitor's basket can make this product's page name another offer,
 * or price this one otherwise, than the one an empty basket names: more than
 * one live offer covers it, or the offer gives way to a code that saves more
 * (Pro, "Better deal only"). Asked of the product and its offers only, so the
 * answer is the same for every visitor.
 *
 * @param int        $product_id The product.
 * @param array|null $o          The offer its page names.
 */
function bundle_boss_offer_contested( int $product_id, ?array $o ): bool {
	if ( $o && 'best' === ( $o['coupons'] ?? 'yes' ) ) {
		return true;
	}
	// Asked for every card on a shop page: once a product a request.
	static $memo = array();
	$sig         = $product_id . ':' . count( bundle_boss_offers_on() );
	if ( isset( $memo[ $sig ] ) ) {
		return $memo[ $sig ];
	}
	$p = wc_get_product( $product_id );
	if ( ! $p instanceof WC_Product ) {
		return false;
	}
	$line = array( 'product_id' => $product_id, 'variation_id' => 0, 'quantity' => 1, 'data' => $p );
	$n    = 0;
	foreach ( bundle_boss_offers_on() as $id => $each ) {
		$each['id'] = (int) $id;
		if ( bundle_boss_offer_covers( $each, $line ) && bundle_boss_offer_is_live( $each ) && ++$n > 1 ) {
			break;
		}
	}
	$memo[ $sig ] = $n > 1;
	return $memo[ $sig ];
}

/** A switched-on offer by id from the index (live or not), or null. */
function bundle_boss_offer_on( int $id ): ?array {
	$all = bundle_boss_offers_on();
	if ( empty( $all[ $id ] ) ) {
		return null;
	}
	$o       = $all[ $id ];
	$o['id'] = $id;
	return $o;
}

/** How many free (or discounted) items buying this many earns. */
function bundle_boss_offer_earned( array $o, int $bought ): int {
	$sets = intdiv( max( 0, $bought ), max( 1, (int) $o['buy'] ) );
	if ( 'once' === $o['limit'] ) {
		$sets = min( 1, $sets );
	}
	$free = $sets * max( 1, (int) $o['get'] );
	if ( (int) $o['cap'] > 0 ) {
		$free = min( $free, (int) $o['cap'] );
	}
	return (int) apply_filters( 'bundle_boss_offer_earned', $free, $o, $bought );
}

/** What one free item costs under the offer, from its own price. Never more than that price. */
function bundle_boss_offer_price( array $o, float $base ): float {
	if ( 'free' === $o['reward'] ) {
		$price = 0.0;
	} elseif ( 'pct' === $o['reward'] ) {
		$price = bundle_boss_round_money( $base * ( 1 - (float) $o['pct'] / 100 ) );
	} else {
		$price = (float) apply_filters( 'bundle_boss_offer_reward_price', $base, $o, $base );
	}
	/**
	 * What one free item costs right now (Pro: a code that saves more under
	 * "Better deal only" puts it back at its own price).
	 */
	return (float) apply_filters( 'bundle_boss_offer_unit_price', max( 0.0, min( $base, $price ) ), $o, $base );
}

/**
 * What one item an offer prices costs, as the basket charges it, from its
 * price as the page shows it. Where the currency plugin converts a line as it
 * is read, the basket takes the offer off the shop's price, rounds there and
 * converts once (bundle_boss_offer_price_lines()): taken off the lira price,
 * a 7.45 euro mug's half-price unit read ₺220,67 over a basket charging
 * ₺220,97. Everywhere else bundle_boss_offer_price() of the shown price.
 */
function bundle_boss_offer_price_shown( array $o, float $shown, WC_Product $p ): float {
	if ( 'free' !== $o['reward'] && function_exists( 'bundle_boss_fbt_line_converted_as_read' ) && bundle_boss_fbt_line_converted_as_read() ) {
		$base = bundle_boss_fbt_line_price( $p );
		if ( $base > 0 ) {
			$before                               = $GLOBALS['bundle_boss_line_decimals'] ?? null;
			$GLOBALS['bundle_boss_line_decimals'] = bundle_boss_base_currency_decimals();
			try {
				$unit = bundle_boss_offer_price( $o, $base );
			} finally {
				if ( null === $before ) {
					unset( $GLOBALS['bundle_boss_line_decimals'] );
				} else {
					$GLOBALS['bundle_boss_line_decimals'] = $before;
				}
			}
			return min( $shown, bundle_boss_price_in_active_currency( $p, $unit ) );
		}
	}
	return bundle_boss_offer_price( $o, $shown );
}

/** A name or label as plain text: no tags, and no entities left for a second escape to print. */
function bundle_boss_offer_plain( string $s ): string {
	return html_entity_decode( wp_strip_all_tags( $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * A gift's name as the shopper needs it: a set colour and size named in full.
 * WooCommerce puts a variation's choices in its name only when there are two
 * at most, so a tee set to Blue, M, Slim read as the bare tee and the shopper
 * never knew which one was coming (offers audit #9). And when it does, it joins
 * them with a dash: "Get Ribbed Beanie - Black free". So a variation is always
 * the product's own name with every choice it is set to: "Ribbed Beanie (Black)".
 */
function bundle_boss_offer_item_name( WC_Product $p ): string {
	$name = $p->get_name();
	if ( $p->is_type( 'variation' ) ) {
		$name = $p->get_title();
		$more = trim( wp_strip_all_tags( wc_get_formatted_variation( $p, true, false, false ) ) );
		if ( '' !== $more ) {
			$name .= ' (' . $more . ')';
		}
	}
	return bundle_boss_offer_plain( $name );
}

/** True when the offer leaves nothing to pay: free, 100% off, or a fixed price of nothing. */
function bundle_boss_offer_gives_free( array $o ): bool {
	return 'free' === $o['reward'] || ( 'pct' === $o['reward'] && (float) $o['pct'] >= 100 ) || ( 'fixed' === $o['reward'] && (float) $o['fixed'] <= 0 );
}

/** "free", "half price", "at 25% off". */
function bundle_boss_offer_reward_words( array $o ): string {
	// Nothing to pay reads "free", never "for £0.00" or "at 100% off".
	if ( ( 'pct' === $o['reward'] && (float) $o['pct'] >= 100 ) || ( 'fixed' === $o['reward'] && (float) $o['fixed'] <= 0 ) ) {
		return __( 'free', 'bundle-boss' );
	}
	if ( 'pct' === $o['reward'] ) {
		$pct = (float) $o['pct'];
		if ( 50.0 === $pct ) {
			return __( 'half price', 'bundle-boss' );
		}
		/* translators: %s: a percentage, like 25 */
		return sprintf( __( 'at %s%% off', 'bundle-boss' ), rtrim( rtrim( number_format( $pct, 2 ), '0' ), '.' ) );
	}
	if ( 'free' === $o['reward'] ) {
		return __( 'free', 'bundle-boss' );
	}
	return (string) apply_filters( 'bundle_boss_offer_reward_words', '', $o );
}

/** The offer in one short line: "Buy 1, get 1 free". */
function bundle_boss_offer_label( array $o ): string {
	// Named from its own settings in every build, so the list reads the same
	// even where an offer of this kind does not run (it says "Not running").
	$gift = ! empty( $o['gift'] ) && (int) $o['gift'] !== (int) $o['product'] ? wc_get_product( (int) $o['gift'] ) : null;
	if ( $gift ) {
		$name = bundle_boss_offer_item_name( $gift );
		$label = 1 < (int) $o['buy']
			/* translators: 1: how many to buy, 2: the free item, 3: the reward, like "free" */
			? sprintf( __( 'Buy %1$d, get %2$s %3$s', 'bundle-boss' ), (int) $o['buy'], $name, bundle_boss_offer_reward_words( $o ) )
			/* translators: 1: the free item, 2: the reward, like "free" or "half price" */
			: sprintf( __( 'Get %1$s %2$s', 'bundle-boss' ), $name, bundle_boss_offer_reward_words( $o ) );
		return (string) apply_filters( 'bundle_boss_offer_label', $label, $o );
	}
	// Worded the way shops word them: "Buy 1, get 1 free", "3 for 2", "Buy 1,
	// get the 2nd half price" (Ocado, Superdrug, Morrisons; research 23 Oct).
	$buy = (int) $o['buy'];
	$get = (int) $o['get'];
	if ( bundle_boss_offer_gives_free( $o ) ) {
		$label = 1 === $buy && 1 === $get
			? __( 'Buy 1, get 1 free', 'bundle-boss' )
			/* translators: 1: how many they take home, 2: how many they pay for, like "3 for 2" */
			: sprintf( __( '%1$d for %2$d', 'bundle-boss' ), $buy + $get, $buy );
	} elseif ( 1 === $buy && 1 === $get ) {
		/* translators: %s: the reward, like "half price", "at 25% off" or "for £5.00" */
		$label = sprintf( __( 'Buy 1, get the 2nd %s', 'bundle-boss' ), bundle_boss_offer_reward_words( $o ) );
	} else {
		$label = sprintf(
			/* translators: 1: how many to buy, 2: how many come with them, 3: the reward, like "half price" */
			__( 'Buy %1$d, get %2$d %3$s', 'bundle-boss' ),
			$buy,
			$get,
			bundle_boss_offer_reward_words( $o )
		);
	}
	return (string) apply_filters( 'bundle_boss_offer_label', $label, $o );
}

/** The rule under the label: "Up to 2 free per order · No code needed". */
function bundle_boss_offer_terms( array $o ): string {
	$parts = array();
	if ( 'once' === $o['limit'] ) {
		$parts[] = __( 'Once per order', 'bundle-boss' );
	} else {
		// It repeats with every set bought: said by no big shop, only the limit is (research 25 Oct).
		if ( (int) $o['cap'] > 0 ) {
			// "Up to 2 per order" read as two units in all, where two go free.
			/* translators: 1: the most items at the deal in one order, 2: the deal, e.g. "free", "half price", "at 15% off" */
			$parts[] = sprintf( _n( 'Up to %1$d %2$s per order', 'Up to %1$d %2$s per order', (int) $o['cap'], 'bundle-boss' ), (int) $o['cap'], bundle_boss_offer_reward_words( $o ) );
		}
	}
	$parts[] = __( 'No code needed', 'bundle-boss' );
	return implode( ' · ', (array) apply_filters( 'bundle_boss_offer_terms', $parts, $o ) );
}

// -----------------------------------------------------------------
// The cart: which lines are bought, which are the offer's free ones.
// -----------------------------------------------------------------

/** The offer data a cart line carries, when it is an offer's free line. */
function bundle_boss_offer_gift_meta( array $line ): ?array {
	$m = $line['bundle_boss_offer'] ?? null;
	return ( is_array( $m ) && ! empty( $m['gift'] ) && ! empty( $m['id'] ) ) ? $m : null;
}

/** How many of the offer's product the shopper is buying (its free lines not counted). */
function bundle_boss_offer_bought( array $o ): int {
	$n = 0;
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return 0;
	}
	foreach ( WC()->cart->get_cart() as $line ) {
		if ( ! bundle_boss_offer_gift_meta( $line ) && bundle_boss_offer_owner( $line ) === (int) $o['id'] ) {
			$n += (int) $line['quantity'];
		}
	}
	return (int) apply_filters( 'bundle_boss_offer_bought', $n, $o );
}

/** The offer's free lines in the cart, key => line. */
function bundle_boss_offer_gift_lines( int $offer_id ): array {
	$out = array();
	foreach ( WC()->cart->get_cart() as $key => $line ) {
		$m = bundle_boss_offer_gift_meta( $line );
		if ( $m && (int) $m['id'] === $offer_id ) {
			$out[ $key ] = $line;
		}
	}
	return $out;
}

/** The catalogue price of what a cart line holds (never the line's own, which an offer sets). */
function bundle_boss_offer_line_base( array $line ): float {
	$src = wc_get_product( ! empty( $line['variation_id'] ) ? (int) $line['variation_id'] : (int) $line['product_id'] );
	return $src ? (float) $src->get_price() : 0.0;
}

/**
 * The option sets a simple product's quantity grid is drawn from (AddOnBoss):
 * its axes, colour first and size next, and which of them is the colour. Every
 * grid line is the same product with no variation, so these answers are what
 * tells one unit from another.
 *
 * @return array{axes:string[],colour:string}
 */
function bundle_boss_offer_grid_sets( int $pid ): array {
	static $memo = array();
	if ( ! isset( $memo[ $pid ] ) ) {
		$p    = wc_get_product( $pid );
		$sets = array(
			'axes'   => array(),
			'colour' => '',
		);
		if ( $p && ! $p->is_type( 'variable' ) && function_exists( 'addon_boss_grid_split_sets' ) ) {
			$split        = (array) addon_boss_grid_split_sets( $p );
			$rank         = array_column( (array) ( $split['all'] ?? array() ), 'rank', 'sid' );
			$sets['axes'] = array_values( array_map( 'strval', (array) ( $split['matrix_ids'] ?? array() ) ) );
			foreach ( $sets['axes'] as $sid ) {
				if ( 0 === (int) ( $rank[ $sid ] ?? -1 ) ) {
					$sets['colour'] = $sid; // the set the grid reads as colour
					break;
				}
			}
			if ( '' === $sets['colour'] && 2 === count( $sets['axes'] ) ) {
				$sets['colour'] = $sets['axes'][0]; // the grid's colour place, whatever the set is called
			}
		}
		/**
		 * The option sets a product's quantity grid is drawn from.
		 *
		 * @param array           $sets    'axes' (set ids) and 'colour' (one of them, or '').
		 * @param WC_Product|null $product The product.
		 */
		$memo[ $pid ] = (array) apply_filters( 'bundle_boss_offer_grid_sets', $sets, $p ? $p : null );
	}
	return $memo[ $pid ] + array(
		'axes'   => array(),
		'colour' => '',
	);
}

/** True when a product comes in colours an offer can pair by: its variations, or its grid's colour. */
function bundle_boss_offer_has_colours( $product ): bool {
	if ( ! $product instanceof WC_Product ) {
		return false;
	}
	return $product->is_type( 'variable' ) || '' !== bundle_boss_offer_grid_sets( $product->get_id() )['colour'];
}

/** A line's answer to one option set (its key, as the options engine stored it), or ''. */
function bundle_boss_offer_answer( array $line, string $sid ): string {
	foreach ( (array) ( $line[ bundle_boss_offer_aob_keys()['opts'] ] ?? array() ) as $s ) {
		if ( is_array( $s ) && $sid === (string) ( $s['set'] ?? '' ) ) {
			return (string) ( $s['key'] ?? '' );
		}
	}
	return '';
}

/**
 * What one unit of a line is worth when the offer picks the cheapest (or the
 * dearest) to make free: the product's own price, plus what its grid answers
 * add. A grid unit IS its colour and size, so an XL at +£2 is the dearer one,
 * though WooCommerce prices both at the product's £30.
 */
function bundle_boss_offer_unit_worth( array $line ): float {
	$worth = bundle_boss_offer_line_base( $line );
	if ( ! empty( $line['variation_id'] ) ) {
		return $worth;
	}
	$axes = bundle_boss_offer_grid_sets( (int) $line['product_id'] )['axes'];
	if ( ! $axes ) {
		return $worth;
	}
	foreach ( (array) ( $line[ bundle_boss_offer_aob_keys()['opts'] ] ?? array() ) as $s ) {
		if ( ! is_array( $s ) || ! empty( $s['once'] ) || 'set' === ( $s['basis'] ?? '' ) || 'set' === ( $s['table_basis'] ?? '' ) ) {
			continue;
		}
		if ( in_array( (string) ( $s['set'] ?? '' ), $axes, true ) ) {
			$worth += (float) ( $s['delta'] ?? 0 );
		}
	}
	return $worth;
}

/** True while this request is changing the cart itself, so its own changes do not loop. */
function bundle_boss_offer_busy( ?bool $set = null ): bool {
	static $busy = false;
	if ( null !== $set ) {
		$busy = $set;
	}
	return $busy;
}

/**
 * Keep every offer's free lines within what the cart has earned: fewer bought
 * shrinks them, none bought takes them away. Runs after every change to the
 * cart and when a saved cart is loaded (an offer may have ended since).
 */
function bundle_boss_offer_reconcile() {
	if ( bundle_boss_offer_busy() || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
		return; // an empty cart has nothing to keep in step (and every page view loads one)
	}
	static $depth = 0;
	bundle_boss_offer_busy( true );
	++$depth;
	// A change the shopper made: what went with the last one has been said.
	// Only on the outermost pass: one the engine runs inside it (adding a free
	// line) must never clear what this change has just said.
	if ( 1 === $depth && in_array( current_filter(), array( 'woocommerce_add_to_cart', 'woocommerce_cart_item_removed', 'woocommerce_after_cart_item_quantity_update', 'woocommerce_cart_item_restored' ), true ) && WC()->session ) {
		WC()->session->set( 'bb_offer_went', array() );
	}
	// A line that moves from one offer to another (two socks' "2nd half price"
	// giving way to "3 for 2" when a third is added) is let go by the first
	// pass and taken by the next: so again, until nothing changes (at most
	// three passes). One pass left the three socks at full price.
	$sig = static function (): string {
		$out = array();
		foreach ( WC()->cart->get_cart() as $k => $l ) {
			$out[] = $k . ':' . (int) $l['quantity'];
		}
		return implode( ',', $out );
	};
	for ( $pass = 0; $pass < 3; $pass++ ) {
		$before = $sig();
		bundle_boss_offer_owner_reset();
		$ids = array();
		foreach ( WC()->cart->get_cart() as $line ) {
			$m = bundle_boss_offer_gift_meta( $line );
			if ( $m ) {
				$ids[ (int) $m['id'] ] = true;
			}
		}
		foreach ( bundle_boss_offers_on() as $id => $o ) {
			$o['id'] = (int) $id;
			if ( isset( $ids[ $o['id'] ] ) || bundle_boss_offer_is_live( $o ) ) {
				bundle_boss_offer_fit( $o );
			}
		}
		if ( $sig() === $before ) {
			break;
		}
	}
	bundle_boss_offer_owner_reset();
	--$depth;
	bundle_boss_offer_busy( false );
}

/** Trim one offer's free lines to what is earned; Pro adds a gift that comes by itself. */
function bundle_boss_offer_fit( array $o ) {
	/** An offer kept in step its own way (Pro: a spend offer, after the cart's totals). */
	if ( apply_filters( 'bundle_boss_offer_fits_itself', false, $o ) ) {
		return;
	}
	$live = bundle_boss_offer_is_live( $o );
	$have = 0;
	foreach ( bundle_boss_offer_gift_lines( (int) $o['id'] ) as $line ) {
		$have += (int) $line['quantity'];
	}
	if ( ! $live ) {
		// An offer that ended leaves its free lines charged in full (see the
		// pricing below) rather than vanish from under the shopper.
		return;
	}
	if ( apply_filters( 'bundle_boss_offer_adds_itself', false, $o ) ) {
		$earned = bundle_boss_offer_earned( $o, bundle_boss_offer_bought( $o ) );
		$had    = $have;
		if ( $have > $earned ) {
			$lines = bundle_boss_offer_gift_lines( (int) $o['id'] );
			$first = $lines ? reset( $lines ) : null;
			bundle_boss_offer_trim( $o, $lines, $have - $earned );
			$have = $earned;
			// Said when the offer no longer applies at all; a smaller quantity that
			// trims one of several free items leaves the deal standing, and the line shows it.
			if ( $earned <= 0 && $first && ! empty( $first['data'] ) && $first['data'] instanceof WC_Product ) {
				bundle_boss_offer_say_went( $o, $first['data'] );
			}
		}
		do_action( 'bundle_boss_offer_fit', $o, $earned, $have, $had );
		return;
	}
	bundle_boss_offer_fit_pool( $o );
}

/**
 * Said when an offer's item leaves with what earned it: by a removal or a
 * smaller quantity, whatever kind of gift (one went silently, and a 33% off
 * bulb was called free). The Cart block hears it through its nudges: a
 * notice added inside its Store API call never reaches it.
 */
function bundle_boss_offer_say_went( array $o, WC_Product $g ) {
	$name = bundle_boss_offer_item_name( $g );
	$say  = bundle_boss_offer_gives_free( $o )
		/* translators: %s: the free item */
		? sprintf( __( 'The free %s was removed from your cart because the offer no longer applies.', 'bundle-boss' ), $name )
		/* translators: %s: the item the offer gave */
		: sprintf( __( 'The %s was removed from your cart because its offer no longer applies.', 'bundle-boss' ), $name );
	$rest = ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( method_exists( WC(), 'is_rest_api_request' ) && WC()->is_rest_api_request() );
	if ( $rest && WC()->session ) {
		$went                    = (array) WC()->session->get( 'bb_offer_went', array() );
		$went[ (int) $o['id'] ] = $say;
		WC()->session->set( 'bb_offer_went', $went );
		return;
	}
	if ( function_exists( 'wc_add_notice' ) && ! wc_has_notice( $say, 'notice' ) ) {
		wc_add_notice( $say, 'notice' );
	}
}

add_filter( 'bundle_boss_offer_block_nudges', 'bundle_boss_offer_block_went' );

/** What came out with the last change, said once in the Cart block. */
function bundle_boss_offer_block_went( $nudges ) {
	// Kept until the cart next changes (bundle_boss_offer_reconcile): the block
	// reads the cart more than once after an update, and a message cleared on
	// the first read never reached the shopper (shopper walk, 25 Oct 2026).
	$went = function_exists( 'WC' ) && WC()->session ? (array) WC()->session->get( 'bb_offer_went', array() ) : array();
	if ( $went ) {
		foreach ( $went as $id => $say ) {
			$nudges[] = array( 'key' => 'went-' . (int) $id, 'name' => '', 'say' => (string) $say, 'btn' => '', 'url' => '' );
		}
	}
	return $nudges;
}

/**
 * The units an offer makes free out of the shopper's own: grouped (each
 * product on its own for "same product", or all together for a mix), each
 * group split into paid and free, and the order's cap shared across groups.
 */
function bundle_boss_offer_fit_pool( array $o, int $depth = 0 ) {
	$id     = (int) $o['id'];
	$again  = false;
	$groups = array();
	foreach ( WC()->cart->get_cart() as $key => $line ) {
		$m = bundle_boss_offer_gift_meta( $line );
		if ( $m ) {
			if ( (int) $m['id'] === $id ) {
				$groups[ bundle_boss_offer_group( $o, $line ) ]['gift'][ $key ] = $line;
			}
			continue;
		}
		if ( bundle_boss_offer_owner( $line ) === $id ) {
			$groups[ bundle_boss_offer_group( $o, $line ) ]['paid'][ $key ] = $line;
		}
	}
	// "Once per order" is one set in the whole order; a cap is a number of
	// free units in the whole order. Both are shared out across the groups.
	$left          = 'once' === $o['limit'] ? max( 1, (int) $o['get'] ) : ( (int) $o['cap'] > 0 ? (int) $o['cap'] : PHP_INT_MAX );
	$each          = $o;
	$each['limit'] = 'every';
	$each['cap']   = 0;
	foreach ( $groups as $g ) {
		$paid   = $g['paid'] ?? array();
		$gifts  = $g['gift'] ?? array();
		$bought = 0;
		$have   = 0;
		foreach ( $paid as $line ) {
			$bought += (int) $line['quantity'];
		}
		foreach ( $gifts as $line ) {
			$have += (int) $line['quantity'];
		}
		$earned = min( $left, bundle_boss_offer_earned( $each, $bought ) );
		if ( $have > $earned ) {
			// The shopper's own units go back to paid; the split is then worked out afresh.
			$again = bundle_boss_offer_trim( $o, $gifts, $have - $earned ) > 0 || $again;
			$have  = $earned;
		} else {
			$need  = bundle_boss_offer_free_of_total( $each, $bought + $have, $left ) - $have;
			$have += bundle_boss_offer_move_to_free( $o, $paid, $need );
		}
		$left -= $have;
	}
	if ( $again && $depth < 1 ) {
		bundle_boss_offer_fit_pool( $o, $depth + 1 );
	}
}

/**
 * Take $over units off an offer's free lines; the ones the offer favours stay
 * free. A unit the offer added (a gift) leaves the cart; a unit that was the
 * shopper's own, moved onto the free line by the split, goes back to a paid
 * line: the set broke, the shopper's item did not. Returns how many went back.
 */
function bundle_boss_offer_trim( array $o, array $lines, int $over ): int {
	$back = 0;
	$dear = 'dearest' === ( $o['pick'] ?? 'cheapest' );
	uasort(
		$lines,
		static function ( $a, $b ) use ( $dear ) {
			// What the offer added leaves first; the shopper's own units last.
			$own = ( bundle_boss_offer_own_count( $a ) > 0 ) <=> ( bundle_boss_offer_own_count( $b ) > 0 );
			if ( 0 !== $own ) {
				return $own;
			}
			$c = bundle_boss_offer_unit_worth( $b ) <=> bundle_boss_offer_unit_worth( $a );
			return $dear ? -$c : $c;
		}
	);
	foreach ( $lines as $key => $line ) {
		if ( $over <= 0 ) {
			break;
		}
		$q      = (int) $line['quantity'];
		$take   = min( $q, $over );
		$extras = (array) bundle_boss_offer_line_extras( $line );
		// Of the units leaving, the ones the offer added go first; the shopper's own go back to paid.
		$own    = bundle_boss_offer_own_count( $line );
		$home   = max( 0, $take - ( $q - $own ) );
		// The last units' own names go with them; the rest stay on the free line.
		list( $stays, $goes ) = bundle_boss_offer_names_split( $extras, $q - $take, $take );
		if ( $take >= $q ) {
			WC()->cart->remove_cart_item( $key );
		} else {
			WC()->cart->set_quantity( $key, $q - $take, false );
			if ( isset( $line['bundle_boss_offer']['own_n'] ) ) {
				WC()->cart->cart_contents[ $key ]['bundle_boss_offer']['own_n'] = $own - $home;
			}
			if ( bundle_boss_offer_has_per_item( $extras ) ) {
				$fk                                      = bundle_boss_offer_aob_keys()['fields'];
				WC()->cart->cart_contents[ $key ][ $fk ] = $stays[ $fk ];
			}
		}
		if ( $home > 0 ) {
			bundle_boss_offer_return_units( $line, $home, $goes );
			$back += $home;
		}
		$over -= $take;
	}
	return $back;
}

/**
 * How many of $total units the offer makes free: the most that the rest,
 * bought, still earn, and never more than $limit. Buy 1 get 1 with 2 in the
 * cart: 1 free, 1 paid.
 */
function bundle_boss_offer_free_of_total( array $o, int $total, int $limit = PHP_INT_MAX ): int {
	for ( $g = min( max( 0, $total ), $limit ); $g > 0; $g-- ) {
		if ( $g <= bundle_boss_offer_earned( $o, $total - $g ) ) {
			return $g;
		}
	}
	return 0;
}

/** A cart line that is only the product: no options, bundle or other plugin data riding on it. */
function bundle_boss_offer_plain_line( array $line ): bool {
	return array() === bundle_boss_offer_line_extras( $line );
}

/**
 * What a line carries besides the product, ready to be given to another unit
 * of it: the shopper's option answers (print position, a name, an upload by
 * reference), so a free or cheaper unit is the same item as the one bought.
 * Only data the cart knows how to copy is copied: AddOnBoss's answers, and any
 * key a plugin adds through the filter. Anything else returns null, and the
 * line is never split (the cart asks the shopper to choose the free one).
 */
function bundle_boss_offer_line_extras( array $line ): ?array {
	$core = array( 'key', 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'data_hash', 'line_tax_data', 'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_tax', 'bundle_boss_offer' );
	$copy = bundle_boss_offer_copyable_keys();
	// YayCurrency's are notes it writes on every line as the basket is read
	// (its currency and rate), not part of the item: unknown, they kept every
	// line whole, so a buy one, get one free made nothing free with it
	// installed, in the shop's own currency too (two Demo Cables €24,00 under
	// "Add 2: €12,00", YayCurrency 3.3.5, 16 Nov 2026). The free unit goes
	// without them and they are written on it again as it is read.
	/**
	 * Cart item keys a free unit leaves behind rather than copy: what belonged to
	 * how the bought unit was added (a bought-together ride-along discount), not
	 * to the item itself, and a currency plugin's notes. The line still splits;
	 * the free unit goes without.
	 *
	 * @param string[] $drop The keys.
	 */
	$drop  = (array) apply_filters( 'bundle_boss_offer_droppable_keys', array( 'bundle_boss_fbt', 'yay_currency_code', 'yay_currency_rate' ) );
	$extra = array();
	foreach ( $line as $k => $v ) {
		if ( in_array( $k, $core, true ) || in_array( $k, $drop, true ) ) {
			continue;
		}
		if ( ! in_array( $k, $copy, true ) ) {
			return null;
		}
		$extra[ $k ] = $v;
	}
	return $extra;
}

/**
 * AddOnBoss's cart keys, by what they hold. Its constants when it is loaded;
 * the same strings otherwise, so a line keeps its answers whichever loads first.
 */
function bundle_boss_offer_aob_keys(): array {
	$keys = array(
		'opts'   => array( 'ADDON_BOSS_STANDALONE_OPTIONS_KEY', 'bundle_boss_standalone_options' ),
		'upload' => array( 'ADDON_BOSS_STANDALONE_UPLOAD_KEY', 'bundle_boss_standalone_upload' ),
		'fields' => array( 'ADDON_BOSS_PRODUCT_FIELDS_KEY', 'bundle_boss_product_fields' ),
		'pos'    => array( 'ADDON_BOSS_POSITIONS_KEY', 'bundle_boss_positions' ),
		'prev'   => array( 'ADDON_BOSS_PREVIEW_KEY', 'bundle_boss_preview' ),
	);
	$out = array();
	foreach ( $keys as $what => $k ) {
		$out[ $what ] = defined( $k[0] ) ? (string) constant( $k[0] ) : $k[1];
	}
	return $out;
}

/** Cart item keys an offer may copy onto the free unit of a line. */
function bundle_boss_offer_copyable_keys(): array {
	/**
	 * Cart item keys an offer may copy onto the free unit of a line.
	 *
	 * @param string[] $copy The keys.
	 */
	return (array) apply_filters( 'bundle_boss_offer_copyable_keys', array_values( bundle_boss_offer_aob_keys() ) );
}

/** True when a field snapshot is one shirt's own answer (a per-item repeat: one name per unit). */
function bundle_boss_offer_is_per_item( $snap ): bool {
	return is_array( $snap ) && ! empty( $snap['spread'] ) && (int) ( $snap['instance'] ?? 0 ) > 0;
}

/** True when what a line carries holds one answer per unit (a name per shirt). */
function bundle_boss_offer_has_per_item( array $extras ): bool {
	foreach ( (array) ( $extras[ bundle_boss_offer_aob_keys()['fields'] ] ?? array() ) as $s ) {
		if ( bundle_boss_offer_is_per_item( $s ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Share a line's per-unit answers between the units that stay and the units
 * that move: the first $keep keep theirs, the next $move take theirs along,
 * numbered from one on their new line. Everything else is the same for both.
 * Returns [ what stays, what moves ].
 */
function bundle_boss_offer_names_split( array $extras, int $keep, int $move ): array {
	$fk = bundle_boss_offer_aob_keys()['fields'];
	if ( empty( $extras[ $fk ] ) || ! is_array( $extras[ $fk ] ) ) {
		return array( $extras, $extras );
	}
	$stay = array();
	$go   = array();
	foreach ( $extras[ $fk ] as $s ) {
		if ( ! bundle_boss_offer_is_per_item( $s ) ) {
			$stay[] = $s;
			$go[]   = $s;
			continue;
		}
		$i = (int) $s['instance'];
		if ( $i <= $keep ) {
			$stay[] = $s;
		} elseif ( $i <= $keep + $move ) {
			$s['instance'] = $i - $keep;
			$go[]          = $s;
		}
	}
	$a        = $extras;
	$b        = $extras;
	$a[ $fk ] = $stay;
	$b[ $fk ] = $go;
	return array( $a, $b );
}

/** The same item apart from its per-unit answers: two lines that are one job. */
function bundle_boss_offer_same_job( array $a, array $b ): bool {
	$fk   = bundle_boss_offer_aob_keys()['fields'];
	$bare = static function ( array $x ) use ( $fk ) {
		if ( isset( $x[ $fk ] ) && is_array( $x[ $fk ] ) ) {
			$x[ $fk ] = array_values(
				array_filter(
					$x[ $fk ],
					static function ( $s ) {
						return ! bundle_boss_offer_is_per_item( $s );
					}
				)
			);
		}
		ksort( $x );
		return $x;
	};
	return $bare( $a ) == $bare( $b ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- answers compared by value, floats and ints alike.
}

/**
 * A line's option money, read from its answers the way AddOnBoss prices them
 * (addon_boss_price_standalone_options): 'unit' rides on every unit (an option,
 * a print per item, one shirt's own name); 'once' is the line's whole-job money
 * (a setup, a print "once for the order", a logo tidy-up, an adjustment once).
 */
function bundle_boss_offer_option_money( array $line ): array {
	$k     = bundle_boss_offer_aob_keys();
	$qty   = max( 1, (int) ( $line['quantity'] ?? 1 ) );
	$unit  = 0.0;
	$named = 0.0;
	$once  = 0.0;
	foreach ( (array) ( $line[ $k['opts'] ] ?? array() ) as $s ) {
		$once += (float) ( $s['adj_once'] ?? 0 );
		if ( 'set' === ( $s['table_basis'] ?? '' ) || 'set' === ( $s['basis'] ?? '' ) ) {
			continue; // the price it sets is the base, not an option
		}
		if ( ! empty( $s['once'] ) ) {
			$once += (float) ( $s['delta'] ?? 0 );
		} else {
			$unit += (float) ( $s['delta'] ?? 0 );
		}
	}
	foreach ( (array) ( $line[ $k['fields'] ] ?? array() ) as $f ) {
		$fee = (float) ( $f['fee'] ?? 0 );
		if ( 0.0 === $fee ) {
			continue;
		}
		if ( bundle_boss_offer_is_per_item( $f ) ) {
			if ( (int) $f['instance'] <= $qty ) {
				$named += $fee; // one shirt's own name: per unit, spread over the line
			}
		} elseif ( 'once' === ( $f['fee_mode'] ?? 'unit' ) || ! empty( $f['spread'] ) ) {
			$once += $fee;
		} else {
			$unit += $fee;
		}
	}
	foreach ( (array) ( $line[ $k['pos'] ] ?? array() ) as $p ) {
		$fee = (float) ( $p['fee'] ?? 0 );
		if ( 'once' === ( $p['fee_mode'] ?? 'once' ) ) {
			$once += $fee;
		} else {
			$unit += $fee;
		}
		$once += (float) ( $p['help_fee'] ?? 0 );
	}
	return array(
		'unit' => $unit + $named / $qty,
		'once' => $once,
	);
}

/** Cart line key => the money its options add to each unit, as priced this request (once money left out). */
function bundle_boss_offer_seen_fees( ?string $key = null, ?float $fees = null ): array {
	static $seen = array();
	if ( null !== $key && null !== $fees ) {
		$seen[ $key ] = $fees;
	}
	return $seen;
}

/**
 * The money a line's options add to each unit (a print position, a name): what
 * a free unit of it still pays, and what a returned one refunds on top of its
 * share. Never the line's whole-job money (a setup charged once for the order),
 * and never touched by an offer, which takes off the product's own price only.
 * Read from the price the options engine worked out this request, or from the
 * answers themselves before it has run (a mini-cart drawn before totals).
 */
function bundle_boss_offer_line_fees( array $line ): float {
	if ( array() === (array) bundle_boss_offer_line_extras( $line ) ) {
		return 0.0;
	}
	$seen = bundle_boss_offer_seen_fees();
	$key  = (string) ( $line['key'] ?? '' );
	if ( '' !== $key && isset( $seen[ $key ] ) ) {
		return max( 0.0, (float) $seen[ $key ] );
	}
	$k = bundle_boss_offer_aob_keys();
	if ( ! empty( $line[ $k['opts'] ] ) || ! empty( $line[ $k['fields'] ] ) || ! empty( $line[ $k['pos'] ] ) ) {
		return max( 0.0, bundle_boss_offer_option_money( $line )['unit'] );
	}
	// Another plugin's answers: what it priced the line at, less the product's own share.
	if ( empty( $line['data'] ) || ! $line['data'] instanceof WC_Product ) {
		return 0.0;
	}
	$base = bundle_boss_offer_money_base( $line );
	$m    = bundle_boss_offer_gift_meta( $line );
	$o    = $m ? bundle_boss_offer_on( (int) $m['id'] ) : null;
	$own  = ( $o && bundle_boss_offer_is_live( $o ) ) ? bundle_boss_offer_price( $o, $base ) : $base;
	return max( 0.0, (float) $line['data']->get_price() - $own );
}

/**
 * The price the offer works from: the product's own, or the price an option
 * sets in its place (a price table that sets the whole price), as the options
 * engine last priced the line.
 */
function bundle_boss_offer_money_base( array $line ): float {
	$seen = bundle_boss_offer_seen_base();
	$k    = (string) ( $line['key'] ?? '' );
	return ( '' !== $k && isset( $seen[ $k ] ) ) ? (float) $seen[ $k ] : bundle_boss_offer_line_base( $line );
}

/** Cart line key => the base the options engine priced it from, this request. */
function bundle_boss_offer_seen_base( ?string $key = null, ?float $base = null ): array {
	static $seen = array();
	if ( null !== $key && null !== $base ) {
		$seen[ $key ] = $base;
	}
	return $seen;
}

/** True when the options engine sets this line's price itself (its answers carry money). */
function bundle_boss_offer_priced_by_options( array $line ): bool {
	$priced = false;
	if ( function_exists( 'addon_boss_price_standalone_options' ) && empty( $line['bundle_boss'] ) ) {
		foreach ( array( 'ADDON_BOSS_STANDALONE_OPTIONS_KEY', 'ADDON_BOSS_PRODUCT_FIELDS_KEY', 'ADDON_BOSS_POSITIONS_KEY' ) as $c ) {
			if ( defined( $c ) && ! empty( $line[ constant( $c ) ] ) ) {
				$priced = true;
			}
		}
		$priced = $priced || (bool) apply_filters( 'addon_boss_price_line_forced', false, $line ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- AddOnBoss's own filter, asked the same way AddOnBoss asks it.
	}
	/**
	 * Whether an options engine prices this line itself (base plus options,
	 * passing the base through addon_boss_line_price_parts for the offer).
	 *
	 * @param bool  $priced Whether it does.
	 * @param array $line   The cart line.
	 */
	return (bool) apply_filters( 'bundle_boss_offer_priced_by_options', $priced, $line );
}

/**
 * The options engine prices a line as base plus its options: on a free or
 * cheaper unit the offer takes its share off the base, and every option stays
 * charged in full.
 */
// Priority 20: AFTER AddOnBoss's own modules at 10 (a quantity break rewrites
// the base there), so the offer comes off the banded price and never sits under
// it. AddOnBoss loads after BundleBoss, so at an equal priority it would win.
add_filter( 'addon_boss_line_price_parts', 'bundle_boss_offer_option_parts', 20, 4 );

function bundle_boss_offer_option_parts( $parts, $item, $base_product = null, $qty = 0 ) {
	if ( ! is_array( $parts ) || ! is_array( $item ) || ! isset( $parts['base'] ) ) {
		return $parts;
	}
	$qty  = max( 1, (int) ( $qty ? $qty : ( $item['quantity'] ?? 1 ) ) );
	$once = bundle_boss_offer_option_money( $item )['once'] / $qty;
	$m    = bundle_boss_offer_gift_meta( $item );
	$o    = $m ? bundle_boss_offer_on( (int) $m['id'] ) : null;
	$drop = 0.0;
	if ( ! empty( $item['key'] ) ) {
		bundle_boss_offer_seen_base( (string) $item['key'], (float) $parts['base'] );
	}
	if ( $o && bundle_boss_offer_is_live( $o ) ) {
		// In the money the options engine sets the line in (bundle_boss_in_line_money()).
		$parts['base'] = bundle_boss_in_line_money(
			static function () use ( $o, $parts ) {
				return bundle_boss_offer_price( $o, (float) $parts['base'] );
			}
		);
		if ( ! empty( $m['copy'] ) && ! bundle_boss_offer_pays_once( $item ) ) {
			// A free unit made from the shopper's own line is the same job: its
			// whole-job money (a print set up once for the order) is paid on the
			// line it came from, and is never charged again here.
			$parts['spread_fees'] = max( 0.0, (float) ( $parts['spread_fees'] ?? 0 ) - $once );
			$drop                 = $once;
			$once                 = 0.0;
		}
	}
	if ( ! empty( $item['key'] ) ) {
		bundle_boss_offer_seen_fees( (string) $item['key'], (float) ( $parts['unit_fees'] ?? 0 ) + (float) ( $parts['position_fees'] ?? 0 ) + max( 0.0, (float) ( $parts['spread_fees'] ?? 0 ) - $once ) );
		bundle_boss_offer_seen_dropped( (string) $item['key'], $drop );
	}
	return $parts;
}

/** Cart line key => the whole-job money per unit a free copy leaves to another line, as priced this request. */
function bundle_boss_offer_seen_dropped( ?string $key = null, ?float $once = null ): array {
	static $seen = array();
	if ( null !== $key && null !== $once ) {
		$seen[ $key ] = $once;
	}
	return $seen;
}

/**
 * Whether a line pays its job's whole-job money (a setup, a name charged once
 * for the order). A line the shopper bought always does. A free copy of it does
 * only when no bought line of the same job is left to pay it, and then only
 * the first such copy: so the money is charged exactly once, even when the
 * whole line that carried it went free (the quantity grid puts the order's
 * one-off on its first line alone, and that line may be the cheapest).
 */
function bundle_boss_offer_pays_once( array $line ): bool {
	$m = bundle_boss_offer_gift_meta( $line );
	if ( ! $m || empty( $m['copy'] ) ) {
		return true;
	}
	$mine = bundle_boss_offer_line_extras( $line );
	if ( null === $mine || ! function_exists( 'WC' ) || ! WC()->cart ) {
		return false;
	}
	$first = null;
	foreach ( WC()->cart->get_cart() as $key => $l ) {
		if ( (int) $l['product_id'] !== (int) $line['product_id'] || (int) ( $l['variation_id'] ?? 0 ) !== (int) ( $line['variation_id'] ?? 0 ) || (array) ( $l['variation'] ?? array() ) !== (array) ( $line['variation'] ?? array() ) ) {
			continue;
		}
		$theirs = bundle_boss_offer_line_extras( $l );
		if ( null === $theirs || ! bundle_boss_offer_same_job( $theirs, $mine ) ) {
			continue;
		}
		$lm = bundle_boss_offer_gift_meta( $l );
		if ( ! $lm || empty( $lm['copy'] ) ) {
			return false; // a line of the job that is not a copy pays it
		}
		$first = $first ?? (string) $key;
	}
	return '' === (string) ( $line['key'] ?? '' ) || (string) $line['key'] === $first;
}

/** The whole-job money one unit of a free copy pays, when it is the line that pays it (else 0). */
function bundle_boss_offer_once_here( array $line ): float {
	$m = bundle_boss_offer_gift_meta( $line );
	if ( ! $m || empty( $m['copy'] ) || ! bundle_boss_offer_pays_once( $line ) ) {
		return 0.0;
	}
	return max( 0.0, bundle_boss_offer_option_money( $line )['once'] / max( 1, (int) ( $line['quantity'] ?? 1 ) ) );
}

/**
 * Add a line the offer engine builds itself (a free unit, a unit going back to
 * paid). Answers it carries were checked when the shopper first added them,
 * so they are handed through as they are, never re-read from this request.
 */
function bundle_boss_offer_add_line( int $pid, int $qty, int $vid, array $attrs, array $data ) {
	bundle_boss_offer_copying( $data );
	try {
		return WC()->cart->add_to_cart( $pid, $qty, $vid, $attrs, $data );
	} catch ( Exception $e ) {
		return false;
	} finally {
		bundle_boss_offer_copying( null, true );
	}
}

/** The answers a line the engine is adding right now must carry, or null outside such an add. */
function bundle_boss_offer_copying( ?array $data = null, bool $done = false ): ?array {
	static $now = null;
	if ( $done ) {
		$now = null;
	} elseif ( null !== $data ) {
		$now = $data;
	}
	return $now;
}

/**
 * An options engine reads the request it runs in (a mockup parked for the
 * product, the answers just posted). A line the offer engine builds during the
 * shopper's own add would pick those up in place of the answers it was given,
 * and a free unit of SAM's shirt would carry TOM's mockup. So after every
 * other filter, such a line carries exactly what was handed over: those keys,
 * and none it was not given.
 */
add_filter( 'woocommerce_add_cart_item_data', 'bundle_boss_offer_keep_copied', 999 );

function bundle_boss_offer_keep_copied( $data ) {
	$now = bundle_boss_offer_copying();
	if ( null === $now || ! is_array( $data ) ) {
		return $data;
	}
	foreach ( bundle_boss_offer_copyable_keys() as $k ) {
		if ( array_key_exists( $k, $now ) ) {
			$data[ $k ] = $now[ $k ];
		} else {
			unset( $data[ $k ] );
		}
	}
	return $data;
}

/**
 * $take of a free line's units go back to paid: onto the shopper's own line of
 * the same job when there is one (one line, one setup, its names in order),
 * otherwise as a line of their own.
 */
function bundle_boss_offer_return_units( array $line, int $take, array $extras ): void {
	$pid = (int) $line['product_id'];
	$vid = (int) ( $line['variation_id'] ?? 0 );
	$fk  = bundle_boss_offer_aob_keys()['fields'];
	foreach ( WC()->cart->get_cart() as $key => $l ) {
		if ( bundle_boss_offer_gift_meta( $l ) || (int) $l['product_id'] !== $pid || (int) ( $l['variation_id'] ?? 0 ) !== $vid || (array) ( $l['variation'] ?? array() ) !== (array) ( $line['variation'] ?? array() ) ) {
			continue;
		}
		$theirs = bundle_boss_offer_line_extras( $l );
		if ( null === $theirs || ! bundle_boss_offer_same_job( $theirs, $extras ) ) {
			continue;
		}
		$k = (int) $l['quantity'];
		if ( isset( $extras[ $fk ] ) && is_array( $extras[ $fk ] ) && bundle_boss_offer_has_per_item( $extras ) ) {
			list( $mine ) = bundle_boss_offer_names_split( $theirs, $k, 0 );
			$names        = (array) ( $mine[ $fk ] ?? array() );
			foreach ( $extras[ $fk ] as $s ) {
				if ( bundle_boss_offer_is_per_item( $s ) ) {
					$s['instance'] = (int) $s['instance'] + $k;
					$names[]       = $s;
				}
			}
			WC()->cart->cart_contents[ $key ][ $fk ] = $names;
		}
		WC()->cart->set_quantity( $key, $k + $take, false );
		return;
	}
	bundle_boss_offer_add_line( $pid, $take, $vid, (array) ( $line['variation'] ?? array() ), $extras );
}

/**
 * Move $need units from the shopper's paid lines onto the offer's free line
 * (the cheapest first, or the dearest when the offer says so). Only plain
 * lines move: a line carrying options keeps them, and the cart offers the
 * free one instead. Returns how many moved.
 */
function bundle_boss_offer_move_to_free( array $o, array $paid, int $need ): int {
	$moved = 0;
	$paid  = array_filter(
		$paid,
		static function ( $l ) {
			return null !== bundle_boss_offer_line_extras( $l );
		}
	);
	if ( $need <= 0 || ! $paid ) {
		return 0;
	}
	$dear = 'dearest' === ( $o['pick'] ?? 'cheapest' );
	uasort(
		$paid,
		static function ( $a, $b ) use ( $dear ) {
			$c = bundle_boss_offer_unit_worth( $a ) <=> bundle_boss_offer_unit_worth( $b );
			return $dear ? -$c : $c;
		}
	);
	foreach ( $paid as $key => $line ) {
		if ( $need <= 0 ) {
			break;
		}
		$q    = (int) $line['quantity'];
		$move = min( $q, $need );
		$pid  = (int) $line['product_id'];
		$vid  = (int) ( $line['variation_id'] ?? 0 );
		$attr = (array) ( $line['variation'] ?? array() );
		$data = (array) bundle_boss_offer_line_extras( $line );
		$fk   = bundle_boss_offer_aob_keys()['fields'];
		$per  = bundle_boss_offer_has_per_item( $data );
		// The moving units take their own names (the line's last ones); the rest stay.
		list( $stays, $goes ) = bundle_boss_offer_names_split( $data, $q - $move, $move );
		if ( $move >= $q ) {
			WC()->cart->remove_cart_item( $key );
		} else {
			WC()->cart->set_quantity( $key, $q - $move, false );
			if ( $per ) {
				WC()->cart->cart_contents[ $key ][ $fk ] = $stays[ $fk ];
			}
		}
		// A plain unit joins a plain free line of the same item already there (one
		// the nudge added), counted as the shopper's own: two "Mug · Free · 1"
		// lines read as a mistake (shopper walk, 23 Oct 2026).
		$join = array() === $data ? bundle_boss_offer_plain_free_line( (int) $o['id'], $pid, $vid ) : '';
		if ( '' !== $join ) {
			$own = bundle_boss_offer_own_count( WC()->cart->cart_contents[ $join ] );
			WC()->cart->set_quantity( $join, (int) WC()->cart->cart_contents[ $join ]['quantity'] + $move, false );
			WC()->cart->cart_contents[ $join ]['bundle_boss_offer']['own_n'] = $own + $move;
			$moved += $move;
			$need  -= $move;
			continue;
		}
		// Marked as the shopper's own: should the set break, it goes back to paid.
		// It carries the line's own answers, so it is the same item, made free, and
		// a copy: the line's whole-job money (a setup) is charged once, on the paid
		// part when one is left, else on this copy (bundle_boss_offer_pays_once).
		$added = bundle_boss_offer_add_line( $pid, $move, $vid, $attr, array_merge( $goes, array( 'bundle_boss_offer' => array( 'id' => (int) $o['id'], 'gift' => 1, 'own' => 1, 'copy' => 1 ) ) ) );
		if ( ! $added ) {
			// The free line could not go in (stock, a plugin refused): put the paid ones back.
			if ( $move >= $q ) {
				bundle_boss_offer_add_line( $pid, $q, $vid, $attr, $data );
			} else {
				WC()->cart->set_quantity( $key, $q, false );
				if ( $per ) {
					WC()->cart->cart_contents[ $key ][ $fk ] = $data[ $fk ];
				}
			}
			break;
		}
		$moved += $move;
		$need  -= $move;
	}
	return $moved;
}

/** How many units of a free line are the shopper's own (they go back to paid if the set breaks); the rest the offer added. */
function bundle_boss_offer_own_count( array $line ): int {
	$m = (array) ( $line['bundle_boss_offer'] ?? array() );
	if ( isset( $m['own_n'] ) ) {
		return max( 0, min( (int) $line['quantity'], (int) $m['own_n'] ) );
	}
	return empty( $m['own'] ) ? 0 : (int) $line['quantity'];
}

/** The offer's free line of this item carrying nothing of its own (no answers, no names), or ''. */
function bundle_boss_offer_plain_free_line( int $id, int $pid, int $vid ): string {
	foreach ( bundle_boss_offer_gift_lines( $id ) as $key => $l ) {
		if ( (int) $l['product_id'] === $pid && (int) ( $l['variation_id'] ?? 0 ) === $vid && array() === bundle_boss_offer_line_extras( $l ) ) {
			return (string) $key;
		}
	}
	return '';
}

/** Which units count together: each product on its own (each colour, for "same colour only"), or the whole set for a mix. */
function bundle_boss_offer_group( array $o, array $line ): string {
	$g = (string) (int) $line['product_id'];
	if ( 'same' === ( $o['pairs'] ?? 'any' ) ) {
		$vid    = (int) ( $line['variation_id'] ?? 0 );
		$colour = $vid ? '' : bundle_boss_offer_grid_sets( (int) $line['product_id'] )['colour'];
		// A grid line is the product itself: its colour is its answer to the grid's colour set.
		$g .= '' !== $colour ? ':' . $colour . '=' . bundle_boss_offer_answer( $line, $colour ) : ':' . $vid;
	}
	return (string) apply_filters( 'bundle_boss_offer_group', $g, $o, $line );
}

/** Does this offer cover this cart line (before any other offer claims it)? */
function bundle_boss_offer_covers( array $o, array $line ): bool {
	$covers = 'product' === $o['scope'] && bundle_boss_same_product( (int) $line['product_id'], (int) $o['product'] );
	return (bool) apply_filters( 'bundle_boss_offer_covers', $covers, $o, $line );
}

/** How good an offer is for one unit of this price, from 0 to 1: the share of the money it takes off. */
function bundle_boss_offer_rate( array $o, float $base ): float {
	$buy  = max( 1, (int) $o['buy'] );
	$get  = max( 1, (int) $o['get'] );
	$off  = $base > 0 ? ( $base - bundle_boss_offer_price( $o, $base ) ) / $base : 0.0;
	$rate = $get / ( $buy + $get ) * $off;
	return (float) apply_filters( 'bundle_boss_offer_rate', $rate, $o, $base );
}

/**
 * The one offer a bought line belongs to: of the live offers that cover it,
 * the one that saves the shopper most, the lower id on a tie. A line never
 * counts towards two offers.
 */
function bundle_boss_offer_owner( array $line ): int {
	static $memo = array();
	if ( ! empty( $line['__reset'] ) ) {
		$memo = array();
		return 0;
	}
	if ( bundle_boss_offer_foreign( $line ) ) {
		return 0; // priced by the plugin that put it there
	}
	// A page ranks them as for an empty basket (bundle_boss_offer_as_page()):
	// what it names is the same for every visitor.
	$neutral = ! empty( $GLOBALS['bundle_boss_offer_neutral'] );
	$sig     = ( $neutral ? 'page:' : '' ) . (int) ( $line['product_id'] ?? 0 ) . ':' . (int) ( $line['variation_id'] ?? 0 );
	if ( isset( $memo[ $sig ] ) ) {
		return $memo[ $sig ];
	}
	$best = 0;
	$top  = -1.0;
	$won  = -1;
	$base = bundle_boss_offer_line_base( $line );
	foreach ( bundle_boss_offers_on() as $id => $o ) {
		$o['id'] = (int) $id;
		if ( ! bundle_boss_offer_covers( $o, $line ) || ! bundle_boss_offer_is_live( $o ) ) {
			continue;
		}
		// The one the cart gives first: earned now, else the fewest items away.
		// Two socks earn their "2nd half price" now, and a shop-wide "3 for 2"
		// that waits for a third took the line and saved nothing (merchant walk,
		// 25 Oct 2026); with none in the cart, the page names the half price,
		// which two would earn. Then the bigger saving, then the lower id.
		$miss = $neutral ? bundle_boss_offer_missing_from_empty( $o ) : bundle_boss_offer_missing( $o );
		$r    = bundle_boss_offer_rate( $o, $base );
		if ( $won < 0 || $miss < $won || ( $miss === $won && ( $r > $top + 1e-9 || ( abs( $r - $top ) <= 1e-9 && (int) $id < $best ) ) ) ) {
			$won  = $miss;
			$top  = $r;
			$best = (int) $id;
		}
	}
	$memo[ $sig ] = $best;
	return $best;
}

/**
 * Whether the cart as it is already holds enough for this offer to take money
 * off, counted over every line it covers, whichever offer owns them: two of a
 * product earn "Buy 1, get the 2nd half price"; "3 for 2" waits for a third.
 */
function bundle_boss_offer_applies_now( array $o ): bool {
	return 0 === bundle_boss_offer_missing( $o );
}

/**
 * How many more items the cart needs before this offer takes money off: 0
 * when it already does. Counted over every line it covers, whichever offer
 * owns them.
 */
function bundle_boss_offer_missing( array $o ): int {
	$need = in_array( (string) ( $o['type'] ?? 'same' ), array( 'same', 'mix' ), true )
		? max( 1, (int) $o['buy'] ) + max( 1, (int) $o['get'] ) // the free one is one of them
		: max( 1, (int) $o['buy'] ); // the free one is another product
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return 'abc' === ( $o['type'] ?? '' ) ? max( 1, count( (array) ( $o['buys'] ?? array() ) ) ) : $need;
	}
	$n    = 0;
	$seen = array();
	foreach ( WC()->cart->get_cart() as $line ) {
		// A unit a "same product" or mix offer made free is still one the shopper
		// bought (the half price sock moved onto a free line), so it counts for any
		// offer that covers it; a gift of another product never does.
		$m = bundle_boss_offer_gift_meta( $line );
		if ( $m ) {
			$mo = bundle_boss_offer_on( (int) $m['id'] );
			if ( ! $mo || ! in_array( (string) ( $mo['type'] ?? '' ), array( 'same', 'mix' ), true ) ) {
				continue;
			}
		}
		if ( bundle_boss_offer_foreign( $line ) || ! bundle_boss_offer_covers( $o, $line ) ) {
			continue;
		}
		$n                                   += (int) $line['quantity'];
		$seen[ bundle_boss_original_id( (int) $line['product_id'] ) ] = true;
	}
	if ( 'abc' === ( $o['type'] ?? '' ) ) {
		$miss = 0;
		foreach ( (array) ( $o['buys'] ?? array() ) as $b ) {
			if ( 'product' === ( $b[0] ?? '' ) ? empty( $seen[ bundle_boss_original_id( (int) ( $b[1] ?? 0 ) ) ] ) : 0 === $n ) {
				++$miss;
			}
		}
	} else {
		$miss = max( 0, $need - $n );
	}
	/**
	 * How many more items the cart needs before this offer applies.
	 *
	 * @param int   $miss Items still to add; 0 when it applies now.
	 * @param array $o    The offer.
	 * @param int   $n    Units in the cart it covers.
	 */
	return max( 0, (int) apply_filters( 'bundle_boss_offer_missing', $miss, $o, $n ) );
}

/**
 * How many items an empty basket needs before this offer takes money off:
 * bundle_boss_offer_missing() as it answers with nothing in the basket.
 */
function bundle_boss_offer_missing_from_empty( array $o ): int {
	if ( 'abc' === ( $o['type'] ?? '' ) ) {
		$miss = count( (array) ( $o['buys'] ?? array() ) );
	} else {
		$miss = in_array( (string) ( $o['type'] ?? 'same' ), array( 'same', 'mix' ), true )
			? max( 1, (int) $o['buy'] ) + max( 1, (int) $o['get'] )
			: max( 1, (int) $o['buy'] );
	}
	/** This filter is documented in bundle_boss_offer_missing(). */
	return max( 0, (int) apply_filters( 'bundle_boss_offer_missing', $miss, $o, 0 ) );
}

/**
 * A line another plugin owns as part of something bigger (a bundle's or a
 * composite's child, a smart bundle's item): it never counts towards an offer.
 */
function bundle_boss_offer_foreign( array $line ): bool {
	foreach ( array( 'bundled_by', 'composite_parent', 'woosb_parent_id', 'wooco_parent_id', 'mnm_container' ) as $k ) {
		if ( ! empty( $line[ $k ] ) ) {
			return true;
		}
	}
	return (bool) apply_filters( 'bundle_boss_offer_foreign_line', false, $line );
}

/** Forget which line belongs to which offer (the offers changed, or the cart is being worked out again). */
function bundle_boss_offer_owner_reset() {
	bundle_boss_offer_owner( array( '__reset' => 1 ) );
}

foreach ( array( 'woocommerce_add_to_cart', 'woocommerce_cart_item_removed', 'woocommerce_after_cart_item_quantity_update', 'woocommerce_cart_item_restored', 'woocommerce_cart_loaded_from_session' ) as $bundle_boss_offer_hook ) {
	add_action( $bundle_boss_offer_hook, 'bundle_boss_offer_reconcile', 30, 0 );
}
unset( $bundle_boss_offer_hook );

/**
 * What the cart can offer next to a bought line, or null. Either free items
 * already earned ("Add 1, free"), or how many more to buy to earn the next
 * ones ("Add 2 for £12": the paid one and the free one together). Only for
 * offers whose free items the shopper adds; a gift that adds itself has none.
 */
function bundle_boss_offer_nudge_for( string $key ): ?array {
	$line = ( $key && WC()->cart ) ? WC()->cart->get_cart_item( $key ) : null;
	if ( ! $line || bundle_boss_offer_gift_meta( $line ) ) {
		return null;
	}
	$o = bundle_boss_offer_for_product( (int) $line['product_id'] );
	if ( ! $o || 'shop' === $o['scope'] || apply_filters( 'bundle_boss_offer_adds_itself', false, $o ) ) {
		return null; // a shop-wide offer splits by itself; a nudge per line would repeat across the set
	}
	// Counted as the cart splits it: within the line's own group (each colour on
	// its own for "same colour only"), with the order's cap shared across groups.
	// A code that saves more has put the offer aside (Pro, "Better deal only"):
	// one more earns nothing, so nothing here promises it.
	if ( function_exists( 'bundle_boss_offer_beaten_by' ) && bundle_boss_offer_beaten_by( $o ) ) {
		return null;
	}
	$group  = bundle_boss_offer_group( $o, $line );
	// Once per group: a garment ordered in several sizes is several lines of
	// one group, and each repeated the same "Add 3 more, get another one free"
	// (a live shop's hoodies, one line per size). The group's first line says it.
	foreach ( WC()->cart->get_cart() as $k => $l ) {
		if ( ! bundle_boss_offer_gift_meta( $l ) && (int) $l['product_id'] === (int) $line['product_id'] && bundle_boss_offer_group( $o, $l ) === $group ) {
			if ( (string) $k !== $key ) {
				return null;
			}
			break;
		}
	}
	$bought = 0;
	$have   = 0;
	$others = 0;
	foreach ( WC()->cart->get_cart() as $l ) {
		$m = bundle_boss_offer_gift_meta( $l );
		if ( $m ) {
			if ( (int) $m['id'] === (int) $o['id'] ) {
				if ( bundle_boss_offer_group( $o, $l ) === $group ) {
					$have += (int) $l['quantity'];
				} else {
					$others += (int) $l['quantity'];
				}
			}
			continue;
		}
		if ( bundle_boss_offer_owner( $l ) === (int) $o['id'] && bundle_boss_offer_group( $o, $l ) === $group ) {
			$bought += (int) $l['quantity'];
		}
	}
	$each          = $o;
	$each['limit'] = 'every';
	$each['cap']   = 0;
	$left          = 'once' === $o['limit'] ? max( 1, (int) $o['get'] ) : ( (int) $o['cap'] > 0 ? (int) $o['cap'] : PHP_INT_MAX );
	$left          = max( 0, $left - $others );
	$earned        = min( $left, bundle_boss_offer_earned( $each, $bought ) );

	// Priced as the cart shows prices, each item rounded before it is multiplied.
	$pick = bundle_boss_offer_free_choice( $o, $line );
	if ( null === $pick[3] ) {
		// Answers the cart cannot copy: no free one could ever be made of this
		// line, so nothing here promises one.
		return null;
	}
	$fp    = wc_get_product( $pick[1] ? $pick[1] : $pick[0] );
	$fbase = bundle_boss_offer_money_base( (array) $pick[4] ); // the price the line is priced from (a quantity break included)
	// Options ride on every unit, the free one too, charged in full; a setup
	// charged once for the order was paid on the line and is not counted again.
	$fees = bundle_boss_offer_line_fees( $line );
	// One name per shirt: the free shirt's own name is typed on its page.
	$ask = bundle_boss_offer_has_per_item( (array) $pick[3] );
	if ( $earned > $have ) {
		$q = $earned - $have;
		// A whole line priced as the cart prices it (from the line total, as WooCommerce does when prices are entered with VAT).
		$cost = $fp ? bundle_boss_round_money( bundle_boss_offer_cart_display( $fp, ( bundle_boss_offer_price( $o, $fbase ) + $fees ) * $q ) ) : 0.0;
		return array( 'offer' => $o, 'paid' => 0, 'free' => $q, 'qty' => $q, 'cost' => $cost, 'had' => $have, 'fees' => $fees, 'ask' => $ask );
	}
	for ( $n = 1; $n <= max( 1, (int) $o['buy'] ); $n++ ) {
		$more = min( $left, bundle_boss_offer_earned( $each, $bought + $n ) ) - $earned;
		if ( $more > 0 ) {
			$lbase     = bundle_boss_offer_money_base( $line );
			$paid1     = empty( $line['data'] ) ? $lbase : bundle_boss_round_money( bundle_boss_offer_cart_display( $line['data'], $lbase + $fees ) );
			$paid_line = empty( $line['data'] ) ? $paid1 * $n : bundle_boss_round_money( bundle_boss_offer_cart_display( $line['data'], ( $lbase + $fees ) * $n ) );
			$free_line = $fp ? bundle_boss_round_money( bundle_boss_offer_cart_display( $fp, ( bundle_boss_offer_price( $o, $fbase ) + $fees ) * $more ) ) : 0.0;
			return array( 'offer' => $o, 'paid' => $n, 'free' => $more, 'qty' => $n + $more, 'cost' => bundle_boss_round_money( $paid_line + $free_line ), 'had' => $have, 'fees' => $fees, 'ask' => $ask );
		}
	}
	return null;
}

/** A cart link that changes the visitor's cart (take, add back, choose a gift): it carries a nonce. */
function bundle_boss_offer_link( array $args ): string {
	return add_query_arg( array_merge( $args, array( '_bbn' => wp_create_nonce( 'bb_offer_link' ) ) ), wc_get_cart_url() );
}

/** The link was made for this visitor (guests: WooCommerce ties the nonce to their session). */
function bundle_boss_offer_link_ok(): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce check.
	$n = isset( $_GET['_bbn'] ) ? sanitize_text_field( wp_unslash( $_GET['_bbn'] ) ) : '';
	return '' !== $n && false !== wp_verify_nonce( $n, 'bb_offer_link' );
}

/** The shopper takes what the nudge offers: the paid ones onto their line, the free ones onto the offer's. */
function bundle_boss_offer_take( string $key ): bool {
	$n = bundle_boss_offer_nudge_for( $key );
	if ( ! $n ) {
		return false;
	}
	$line = WC()->cart->get_cart_item( $key );
	if ( $n['paid'] > 0 ) {
		WC()->cart->set_quantity( $key, (int) $line['quantity'] + $n['paid'] );
	}
	return bundle_boss_offer_add_free( $n['offer'], bundle_boss_offer_free_choice( $n['offer'], $line ), $n['free'] );
}

/**
 * Which of the product goes free: the one on the shopper's line, unless a
 * cheaper one of the same product is in the cart (then the cheaper does).
 */
function bundle_boss_offer_free_choice( array $o, array $line ): array {
	$best  = $line;
	$low   = bundle_boss_offer_unit_worth( $line );
	$group = bundle_boss_offer_group( $o, $line );
	foreach ( WC()->cart->get_cart() as $other ) {
		// Only one the free unit could pair with: same product, same group ("same colour only" keeps colours apart).
		if ( bundle_boss_offer_gift_meta( $other ) || (int) $other['product_id'] !== (int) $o['product'] || bundle_boss_offer_group( $o, $other ) !== $group ) {
			continue;
		}
		$p = bundle_boss_offer_unit_worth( $other );
		if ( $p < $low ) {
			$low  = $p;
			$best = $other;
		}
	}
	return array( (int) $best['product_id'], (int) ( $best['variation_id'] ?? 0 ), (array) ( $best['variation'] ?? array() ), bundle_boss_offer_line_extras( $best ), $best );
}

/** Put $qty free items of this product (and colour) on the offer's own line. */
function bundle_boss_offer_add_free( array $o, array $what, int $qty ): bool {
	if ( $qty <= 0 ) {
		return false;
	}
	list( $pid, $vid, $attrs ) = $what;
	$data = array_key_exists( 3, $what ) ? $what[3] : array();
	if ( null === $data || bundle_boss_offer_has_per_item( (array) $data ) ) {
		return false; // answers the cart cannot copy, or a name per shirt: the free one is chosen on its page
	}
	$meta = array( 'id' => (int) $o['id'], 'gift' => 1 );
	if ( array() !== (array) $data ) {
		$meta['copy'] = 1; // the same job as the line it copies: its setup is not charged again
	}
	// A plain free line of the item already there takes these too: one line, its
	// own units counted apart (bundle_boss_offer_own_count()).
	$join = array() === (array) $data ? bundle_boss_offer_plain_free_line( (int) $o['id'], (int) $pid, (int) $vid ) : '';
	if ( '' !== $join ) {
		$own = bundle_boss_offer_own_count( WC()->cart->cart_contents[ $join ] );
		bundle_boss_offer_busy( true );
		WC()->cart->set_quantity( $join, (int) WC()->cart->cart_contents[ $join ]['quantity'] + $qty, false );
		WC()->cart->cart_contents[ $join ]['bundle_boss_offer']['own_n'] = $own;
		bundle_boss_offer_busy( false );
		bundle_boss_offer_reconcile();
		return true;
	}
	bundle_boss_offer_busy( true );
	$key = bundle_boss_offer_add_line( $pid, $qty, $vid, $attrs, array_merge( (array) $data, array( 'bundle_boss_offer' => $meta ) ) );
	bundle_boss_offer_busy( false );
	bundle_boss_offer_reconcile();
	return (bool) $key;
}

// -----------------------------------------------------------------
// Pricing: a free line costs what the offer says, from the item's own
// price each time (so repeated totals never compound), and only while the
// offer runs. A line left from an offer that ended costs its full price.
// -----------------------------------------------------------------

add_action( 'woocommerce_before_calculate_totals', 'bundle_boss_offer_price_lines', 30 );

function bundle_boss_offer_price_lines( $cart ) {
	if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
		return;
	}
	foreach ( $cart->get_cart() as $line ) {
		$m = bundle_boss_offer_gift_meta( $line );
		if ( ! $m || empty( $line['data'] ) ) {
			continue;
		}
		if ( bundle_boss_offer_priced_by_options( $line ) ) {
			// Priced by the options engine: the offer took its share off the base there.
			bundle_boss_offer_was_price( $line );
			continue;
		}
		$o = bundle_boss_offer_on( (int) $m['id'] );
		// Where the currency plugin converts a line as it is read (CURCY,
		// WOOCS/FOX paid in the shopper's currency, YayCurrency), the line is
		// set in the shop's money, rounded to its decimals, and converted once,
		// as bundles and bought-together lines are. Set from the converted
		// price, a 7.45 euro mug's half-price unit (₺220,67) was converted
		// again: two mugs ₺13.513,90 under "Add 2: ₺662,01" (16 Nov 2026).
		if ( function_exists( 'bundle_boss_fbt_line_converted_as_read' ) && bundle_boss_fbt_line_converted_as_read() ) {
			$src  = wc_get_product( ! empty( $line['variation_id'] ) ? (int) $line['variation_id'] : (int) $line['product_id'] );
			$base = $src ? bundle_boss_fbt_line_price( $src ) : 0.0;
			$before                               = $GLOBALS['bundle_boss_line_decimals'] ?? null;
			$GLOBALS['bundle_boss_line_decimals'] = bundle_boss_base_currency_decimals();
			try {
				$line['data']->set_price( ( $o && bundle_boss_offer_is_live( $o ) ) ? bundle_boss_offer_price( $o, $base ) : $base );
			} finally {
				if ( null === $before ) {
					unset( $GLOBALS['bundle_boss_line_decimals'] );
				} else {
					$GLOBALS['bundle_boss_line_decimals'] = $before;
				}
			}
			continue;
		}
		$base = bundle_boss_offer_line_base( $line );
		$line['data']->set_price( ( $o && bundle_boss_offer_is_live( $o ) ) ? bundle_boss_offer_price( $o, $base ) : $base );
	}
}

/**
 * The "was" price the Cart block strikes through, on a free copy that leaves
 * its whole-job money to another line. AddOnBoss (2.7.0 on) writes each line's
 * regular price with every fee it worked out, that money included, so the
 * block counted the setup in the saving: "Save £33" on a £30 hoodie made
 * free. Taken back out, the saving is the offer's alone. A regular price the
 * options engine never rewrote (the product's own) is left as it is.
 */
function bundle_boss_offer_was_price( array $line ): void {
	$drop = (float) ( bundle_boss_offer_seen_dropped()[ (string) ( $line['key'] ?? '' ) ] ?? 0 );
	$p    = $line['data'] ?? null;
	if ( $drop <= 0 || ! $p instanceof WC_Product || '' === (string) $p->get_regular_price() ) {
		return;
	}
	$src = wc_get_product( ! empty( $line['variation_id'] ) ? (int) $line['variation_id'] : (int) $line['product_id'] );
	// Worked in the money the line is set in, as the options engine set it:
	// read as stored ('edit') under a currency switcher, and the dropped money
	// (the options engine's own figure, in the shop's money) converted where
	// the line is set in the shopper's currency. Read as WooCommerce reads it,
	// a plugin that converts a line as it is read had already converted the
	// regular price, the 3 euros came off the lira and the plugin converted
	// the result again: ₺129.670,50 struck over ₺236,96 for a "was" of
	// ₺2.014,17 (a 30 euro hoodie, a 4 euro print, a 3 euro name, at 59.2403).
	$ctx = bundle_boss_currency_switched() ? 'edit' : 'view';
	$reg = (float) $p->get_regular_price( $ctx );
	$now = (float) $p->get_price( $ctx );
	if ( ! $src || bundle_boss_round_money( $reg ) === bundle_boss_round_money( (float) $src->get_regular_price( $ctx ) ) ) {
		return;
	}
	$drop = bundle_boss_charge_amount( $drop, $src, 'fee' );
	if ( $reg - $drop < $now - 0.005 ) {
		return;
	}
	$was  = $reg - $drop;
	$sale = bundle_boss_round_money( $was ) > bundle_boss_round_money( $now );
	$p->set_regular_price( $sale ? $was : $now );
	$p->set_sale_price( $sale ? $now : '' );
}

/** A free line's quantity follows the offer, never typed. */
add_filter( 'woocommerce_store_api_product_quantity_editable', 'bundle_boss_offer_qty_editable', 10, 3 );

function bundle_boss_offer_qty_editable( $editable, $product, $cart_item = null ) {
	return ( is_array( $cart_item ) && bundle_boss_offer_gift_meta( $cart_item ) ) ? false : $editable;
}

add_filter( 'woocommerce_cart_item_quantity', 'bundle_boss_offer_qty_text', 20, 3 );

function bundle_boss_offer_qty_text( $html, $key, $line ) {
	return bundle_boss_offer_gift_meta( (array) $line ) ? '<span class="bb-offer-qty">' . (int) $line['quantity'] . '</span>' : $html;
}

// -----------------------------------------------------------------
// What the cart, checkout and order say about a free line.
// -----------------------------------------------------------------

/** The note on a free line: "Buy 1, get 1 free" (Pro: "Free with Galaxy S25"). */
function bundle_boss_offer_gift_note( array $o, array $line = array() ): string {
	return (string) apply_filters( 'bundle_boss_offer_gift_note', bundle_boss_offer_label( $o ), $o, $line );
}

/** True when this free copy leaves its job's whole-job money to another line, while the offer runs. */
function bundle_boss_offer_leaves_once( array $line ): bool {
	$m = bundle_boss_offer_gift_meta( $line );
	$o = $m ? bundle_boss_offer_on( (int) $m['id'] ) : null;
	return $o && ! empty( $m['copy'] ) && bundle_boss_offer_is_live( $o ) && ! bundle_boss_offer_pays_once( $line );
}

/**
 * The names of the rows the options engine prints for a line's whole-job
 * money: a field charged once ("Name on the back"), a choice charged once,
 * a print position charged once.
 */
function bundle_boss_offer_once_labels( array $line ): array {
	$k   = bundle_boss_offer_aob_keys();
	$out = array();
	foreach ( (array) ( $line[ $k['fields'] ] ?? array() ) as $f ) {
		if ( is_array( $f ) && 0.0 !== (float) ( $f['fee'] ?? 0 ) && ! bundle_boss_offer_is_per_item( $f ) && ( 'once' === ( $f['fee_mode'] ?? 'unit' ) || ! empty( $f['spread'] ) ) ) {
			$out[] = (string) ( $f['label'] ?? '' );
		}
	}
	foreach ( (array) ( $line[ $k['opts'] ] ?? array() ) as $s ) {
		if ( is_array( $s ) && ! empty( $s['once'] ) && 0.0 !== (float) ( $s['delta'] ?? 0 ) ) {
			$out[] = (string) ( $s['set_name'] ?? '' );
		}
	}
	foreach ( (array) ( $line[ $k['pos'] ] ?? array() ) as $p ) {
		if ( is_array( $p ) && 'once' === ( $p['fee_mode'] ?? 'once' ) && 0.0 !== (float) ( $p['fee'] ?? 0 ) ) {
			$out[] = (string) ( $p['name'] ?? '' );
		}
	}
	return array_values( array_filter( array_unique( $out ) ) );
}

/** A row's words without the charge the options engine put after them: "SMITH (+£3.00)" reads "SMITH". */
function bundle_boss_offer_unpriced( string $value ): string {
	return (string) preg_replace( '/\s*\((?:[+\-]|\x{2212})\x{2060}?[^()]*\)\s*$/u', '', $value );
}

/**
 * A free copy that leaves the order's one-off to another line still carries
 * the answer (the name is printed on it too), but not its charge: "Name on the
 * back: SMITH (+£3.00)" there read as paid twice. The charge shows once, on
 * the line that pays it. After the options engine's rows (fields at 10, print
 * positions at 12).
 */
add_filter( 'woocommerce_get_item_data', 'bundle_boss_offer_once_rows', 13, 2 );

function bundle_boss_offer_once_rows( $data, $line ) {
	if ( ! is_array( $data ) || ! is_array( $line ) || ! bundle_boss_offer_leaves_once( $line ) ) {
		return $data;
	}
	$labels = bundle_boss_offer_once_labels( $line );
	foreach ( $data as $i => $row ) {
		if ( ! is_array( $row ) || ! in_array( (string) ( $row['name'] ?? ( $row['key'] ?? '' ) ), $labels, true ) ) {
			continue;
		}
		foreach ( array( 'value', 'display' ) as $f ) {
			if ( isset( $row[ $f ] ) && is_string( $row[ $f ] ) ) {
				$data[ $i ][ $f ] = bundle_boss_offer_unpriced( $row[ $f ] );
			}
		}
	}
	return $data;
}

/** The order line says the same: the answer, without the charge another line pays. */
add_action( 'woocommerce_checkout_create_order_line_item', 'bundle_boss_offer_once_order_rows', 13, 3 );

function bundle_boss_offer_once_order_rows( $item, $key, $values ) {
	if ( ! $item instanceof WC_Order_Item_Product || ! is_array( $values ) || ! bundle_boss_offer_leaves_once( $values ) ) {
		return;
	}
	$labels = bundle_boss_offer_once_labels( $values );
	foreach ( $item->get_meta_data() as $meta ) {
		$d = $meta->get_data();
		if ( in_array( (string) $d['key'], $labels, true ) && is_string( $d['value'] ) ) {
			$meta->value = bundle_boss_offer_unpriced( $d['value'] );
		}
	}
}

add_filter( 'woocommerce_get_item_data', 'bundle_boss_offer_item_data', 15, 2 );

function bundle_boss_offer_item_data( $data, $line ) {
	$m = bundle_boss_offer_gift_meta( (array) $line );
	$o = $m ? bundle_boss_offer_on( (int) $m['id'] ) : null;
	if ( $o && bundle_boss_offer_is_live( $o ) ) {
		$note   = bundle_boss_offer_gift_note( $o, (array) $line );
		$data[] = array(
			'key'     => __( 'Offer', 'bundle-boss' ),
			'value'   => $note,
			// Drawn as a small gift chip on the cart, mini-cart, checkout and the
			// Cart and Checkout blocks; plain "Offer: …" wherever a span is not kept.
			// A short note stays on one line: "Free gift with £250 / spend" broke inside its pill on a phone.
			'display' => '<span class="bb-offer-chip' . ( in_array( $o['type'], array( 'same', 'mix' ), true ) ? ' is-deal' : '' ) . ( function_exists( 'mb_strlen' ) && mb_strlen( $note ) <= 28 ? ' is-short' : '' ) . '">' . esc_html( $note ) . '</span>',
		);
		if ( bundle_boss_offer_line_fees( (array) $line ) > 0 ) {
			$data[] = array(
				'key'     => __( 'Options', 'bundle-boss' ),
				'value'   => __( 'Charged per item', 'bundle-boss' ),
				'display' => '<span class="bb-offer-optnote">' . esc_html__( 'Charged per item', 'bundle-boss' ) . '</span>',
			);
		}
	}
	return $data;
}

/**
 * A line's price as the cart shows prices (with or without VAT), or on the
 * side $basis names. Worked out for the whole line, as WooCommerce works out
 * a line's tax: two half-price £13.99 hoodies entered with VAT are £14.00,
 * so £11.67 without it, not twice £5.83.
 */
function bundle_boss_offer_cart_display( WC_Product $p, float $amount, int $qty = 1, string $basis = '' ): float {
	$args  = array( 'price' => $amount, 'qty' => max( 1, $qty ) );
	$basis = '' !== $basis ? $basis : (string) get_option( 'woocommerce_tax_display_cart' );
	return (float) ( 'excl' === $basis ? wc_get_price_excluding_tax( $p, $args ) : wc_get_price_including_tax( $p, $args ) );
}

add_filter( 'woocommerce_cart_item_price', 'bundle_boss_offer_cart_price_html', 20, 2 );
add_filter( 'woocommerce_cart_item_subtotal', 'bundle_boss_offer_cart_subtotal_html', 20, 2 );

function bundle_boss_offer_cart_price_html( $html, $line ) {
	return bundle_boss_offer_struck( $html, (array) $line, 1 );
}

function bundle_boss_offer_cart_subtotal_html( $html, $line ) {
	return bundle_boss_offer_struck( $html, (array) $line, max( 1, (int) ( $line['quantity'] ?? 1 ) ) );
}

/** "<del>£25.00</del> Free" or "<del>£12.00</del> £6.00" on a free line while the offer runs. */
function bundle_boss_offer_struck( $html, array $line, int $qty ) {
	$m = bundle_boss_offer_gift_meta( $line );
	$o = $m ? bundle_boss_offer_on( (int) $m['id'] ) : null;
	if ( ! $o || ! bundle_boss_offer_is_live( $o ) || empty( $line['data'] ) ) {
		return $html;
	}
	$base = bundle_boss_offer_money_base( $line );
	$pay  = bundle_boss_offer_price( $o, $base );
	if ( $pay >= $base ) {
		return $html;
	}
	// Options stay charged on a free item: "£19.00 struck, Free + £4.00". So
	// does the order's one-off when this line is the one paying it.
	$fees = bundle_boss_offer_line_fees( $line ) + bundle_boss_offer_once_here( $line );
	$was  = bundle_boss_price_one_basis( bundle_boss_round_money( bundle_boss_offer_cart_display( $line['data'], $base + $fees, $qty ) ) );
	if ( $pay <= 0 ) {
		$now = '<span class="bb-offer-free">' . esc_html__( 'Free', 'bundle-boss' ) . '</span>';
		if ( $fees > 0 ) {
			$now .= ' + ' . bundle_boss_price_one_basis( bundle_boss_round_money( bundle_boss_offer_cart_display( $line['data'], $fees, $qty ) ) );
		}
	} else {
		$now = bundle_boss_price_one_basis( bundle_boss_round_money( bundle_boss_offer_cart_display( $line['data'], $pay + $fees, $qty ) ) );
	}
	$shows = bundle_boss_offer_line_shows_was( $line, $o );
	if ( ! $shows && ( $pay > 0 || $fees <= 0 ) ) {
		return $now; // one part, nothing to keep apart
	}
	// One span around the parts: a theme that lays the price cell out as a
	// row (display: flex, as Shoptimizer's cart does on a phone) drops the
	// plain spaces between the cell's own parts, "$45.00Free". Inside the
	// span they stay one run of text, spaces and all.
	return '<span class="bb-offer-struck">' . ( $shows ? '<del>' . $was . '</del> ' : '' ) . $now . '</span>';
}

/**
 * Whether an offer's line shows its own price struck beside what it costs
 * now. Yes, unless the offer says no (a spend gift whose offer has "Show what
 * the gift is worth" off): then it says Free alone.
 *
 * @param array      $line A cart line.
 * @param array|null $o    The line's offer, when already looked up.
 */
function bundle_boss_offer_line_shows_was( array $line, ?array $o = null ): bool {
	if ( null === $o ) {
		$m = bundle_boss_offer_gift_meta( $line );
		$o = $m ? bundle_boss_offer_on( (int) $m['id'] ) : null;
	}
	/**
	 * Whether an offer's line shows its own price struck.
	 *
	 * @param bool       $show Yes by default.
	 * @param array|null $o    The line's offer.
	 * @param array      $line The cart line.
	 */
	return (bool) apply_filters( 'bundle_boss_offer_shows_was', true, $o, $line );
}

/**
 * What the cart's offers save, as the cart shows prices (or as the product
 * pages do: $shop), or on the side $basis names ('incl' or 'excl').
 *
 * Line by line, each side rounded as the basket rounds it, then taken apart:
 * a £13.99 hoodie at half price is charged £7.00, so it saves £6.99 with VAT,
 * where half of £13.99 rounded on its own read £7.00 and the page sat a
 * penny under the basket.
 */
function bundle_boss_offer_cart_saving( bool $shop = false, string $basis = '' ): float {
	$save = 0.0;
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return 0.0;
	}
	if ( '' === $basis ) {
		$basis = (string) get_option( $shop ? 'woocommerce_tax_display_shop' : 'woocommerce_tax_display_cart' );
	}
	// A bundle line's own "You save" counts too, the figure the line shows
	// (walk 4: the lines said £2.10, £1.60, £4.60 and the total said only the
	// offers). That figure is the line's whole saving, measured from its items'
	// full prices to what the line costs, so an offer or a bought-together
	// discount on the same line is already in it: such a line is counted once,
	// by its own figure. Said in the cart's basis, so only for the cart's.
	$counted = array();
	if ( ! $shop && function_exists( 'bundle_boss_cart_line_saving' ) && (string) get_option( 'woocommerce_tax_display_cart' ) === $basis ) {
		foreach ( WC()->cart->get_cart() as $key => $line ) {
			if ( empty( $line['bundle_boss']['selections'] ) || empty( $line['data'] ) ) {
				continue;
			}
			$line_save = bundle_boss_cart_line_saving( $line );
			if ( null !== $line_save && $line_save > 0 ) {
				$save            += $line_save;
				$counted[ $key ] = true;
			}
		}
	}
	foreach ( WC()->cart->get_cart() as $key => $line ) {
		if ( isset( $counted[ $key ] ) ) {
			continue;
		}
		$m = bundle_boss_offer_gift_meta( $line );
		$o = $m ? bundle_boss_offer_on( (int) $m['id'] ) : null;
		if ( ! $o || ! bundle_boss_offer_is_live( $o ) || empty( $line['data'] ) ) {
			continue;
		}
		$base  = bundle_boss_offer_money_base( $line );
		$qty   = (int) $line['quantity'];
		$save += bundle_boss_round_money( bundle_boss_offer_cart_display( $line['data'], $base, $qty, $basis ) )
			- bundle_boss_round_money( bundle_boss_offer_cart_display( $line['data'], bundle_boss_offer_price( $o, $base ), $qty, $basis ) );
	}
	// What buying together saves counts too: one "You save" for the basket.
	// (The cart's own row, not a product page's offer total, which counts the offer alone.)
	$save += ! $shop && function_exists( 'bundle_boss_fbt_cart_saving' ) ? bundle_boss_fbt_cart_saving( $basis, $counted ) : 0.0;
	return bundle_boss_round_money( $save );
}

add_action( 'woocommerce_cart_totals_after_order_total', 'bundle_boss_offer_saving_row' );
add_action( 'woocommerce_review_order_after_order_total', 'bundle_boss_offer_saving_row' );

function bundle_boss_offer_saving_row() {
	$save = bundle_boss_offer_cart_saving();
	if ( $save <= 0 ) {
		return;
	}
	echo '<tr class="bb-offer-saving"><th>' . esc_html__( 'Total savings', 'bundle-boss' ) . '</th><td data-title="' . esc_attr__( 'Total savings', 'bundle-boss' ) . '">' . wp_kses_post( bundle_boss_price_one_basis( $save ) ) . '</td></tr>';
}

// The saving goes on with the order: the cart and the checkout said "You save
// £112.79", and the thank-you page and the email said nothing (shopper walk,
// 23 Oct 2026). Kept as the cart showed it, and said under the order's total.
add_action( 'woocommerce_checkout_create_order', 'bundle_boss_offer_order_saving', 21 );
add_action( 'woocommerce_store_api_checkout_update_order_meta', 'bundle_boss_offer_order_saving', 21 );

function bundle_boss_offer_order_saving( $order ) {
	$save = bundle_boss_offer_cart_saving();
	if ( $save > 0 ) {
		$order->update_meta_data( '_bb_offer_you_save', $save );
	} else {
		$order->delete_meta_data( '_bb_offer_you_save' );
	}
}

add_filter( 'woocommerce_get_order_item_totals', 'bundle_boss_offer_order_saving_row', 20, 2 );

function bundle_boss_offer_order_saving_row( $rows, $order ) {
	$save = $order instanceof WC_Order ? (float) $order->get_meta( '_bb_offer_you_save' ) : 0.0;
	if ( $save <= 0 ) {
		return $rows;
	}
	$out = array();
	foreach ( (array) $rows as $k => $row ) {
		$out[ $k ] = $row;
		if ( 'order_total' === $k ) {
			$out['bb_offer_saving'] = array(
				'label' => __( 'Total savings:', 'bundle-boss' ),
				'value' => wc_price( $save, array( 'currency' => $order->get_currency() ) ),
			);
		}
	}
	return $out;
}

// A free line says Free on the order, the thank-you page and the email, as the
// cart said it, never "£0.00".
add_filter( 'woocommerce_order_formatted_line_subtotal', 'bundle_boss_offer_order_free_line', 20, 3 );

function bundle_boss_offer_order_free_line( $subtotal, $item, $order ) {
	if ( $item instanceof WC_Order_Item_Product && $item->get_meta( '_bb_offer_gift' ) && (float) $item->get_total() <= 0 && (float) $item->get_total_tax() <= 0 ) {
		return esc_html__( 'Free', 'bundle-boss' );
	}
	return $subtotal;
}

// -----------------------------------------------------------------
// The order: the free line keeps its offer, its worth and its note.
// -----------------------------------------------------------------

add_action( 'woocommerce_checkout_create_order_line_item', 'bundle_boss_offer_order_item_meta', 10, 4 );

function bundle_boss_offer_order_item_meta( $item, $key, $values, $order ) {
	$m = bundle_boss_offer_gift_meta( (array) $values );
	if ( ! $m ) {
		return;
	}
	// Exactly as the pricing decides: only a line the running offer made cheaper
	// is the offer's on the order. A line charged in full (the offer paused or
	// ended since, or a code saved more) is an ordinary line: no offer named, no
	// use counted, and Order again buys it again as it was bought.
	$o    = bundle_boss_offer_on( (int) $m['id'] );
	$base = bundle_boss_offer_money_base( (array) $values );
	if ( ! $o || ! bundle_boss_offer_is_live( $o ) || bundle_boss_offer_price( $o, $base ) >= $base ) {
		return;
	}
	$fees = bundle_boss_round_money( bundle_boss_offer_line_fees( (array) $values ) );
	$item->add_meta_data( '_bb_offer_id', (int) $m['id'], true );
	$item->add_meta_data( '_bb_offer_gift', 1, true );
	if ( bundle_boss_offer_own_count( (array) $values ) > 0 ) {
		// The shopper's own pick that the offer made free (a 3 for 2): Order again buys it again.
		$item->add_meta_data( '_bb_offer_own', 1, true );
	}
	$item->add_meta_data( '_bb_offer_worth', $base + $fees, true );
	$item->add_meta_data( __( 'Offer', 'bundle-boss' ), bundle_boss_offer_gift_note( $o, (array) $values ), true );
	// A deal on one product: what a return takes off when the rest no longer make
	// the deal (the saving, as the shopper was told). An order placed before 6.6.0
	// keeps the share it was promised (_bb_offer_refund_one); a gift follows the
	// offer's returns rule instead.
	if ( 'same' === ( $o['type'] ?? 'same' ) ) {
		$item->add_meta_data( '_bb_offer_take_back', bundle_boss_offer_shown_saving( $o, (array) $values ), true );
	}
	if ( $fees > 0 ) {
		$item->add_meta_data( '_bb_offer_fees', $fees, true );
	}
	$item->add_meta_data( '_bb_offer_saving', bundle_boss_round_money( $base - bundle_boss_offer_price( $o, $base ) ), true );
}

/** What one free item saves, as the cart shows prices. */
function bundle_boss_offer_shown_saving( array $o, array $line ): float {
	$base = bundle_boss_offer_money_base( $line ); // the price paid: a table-priced sign saves its £68, not its £10 base
	$p    = $line['data'] ?? null;
	if ( ! $p instanceof WC_Product ) {
		return bundle_boss_round_money( $base - bundle_boss_offer_price( $o, $base ) );
	}
	return bundle_boss_round_money( bundle_boss_round_money( bundle_boss_offer_cart_display( $p, $base ) ) - bundle_boss_round_money( bundle_boss_offer_cart_display( $p, bundle_boss_offer_price( $o, $base ) ) ) );
}

/** The offer's own bookkeeping stays off the order screen; its "Offer" line and the note below stay. */
add_filter( 'woocommerce_hidden_order_itemmeta', 'bundle_boss_offer_hidden_meta' );

function bundle_boss_offer_hidden_meta( $keys ) {
	return array_merge( (array) $keys, array( '_bb_offer_id', '_bb_offer_gift', '_bb_offer_own', '_bb_offer_worth', '_bb_offer_refund_one', '_bb_offer_refund_other', '_bb_offer_take_back', '_bb_offer_saving', '_bb_offer_fees' ) );
}

/** The shop's order screen: what one item of a set refunds, beside its line. */
add_action( 'woocommerce_after_order_itemmeta', 'bundle_boss_offer_admin_item_note', 10, 3 );

function bundle_boss_offer_admin_item_note( $item_id, $item, $product ) {
	if ( ! $item instanceof WC_Order_Item_Product || ! $item->get_meta( '_bb_offer_gift' ) ) {
		return;
	}
	$one  = (float) $item->get_meta( '_bb_offer_refund_one' );
	$take = (float) $item->get_meta( '_bb_offer_take_back' );
	$say  = '';
	// The figures were recorded at checkout in the money the shopper paid, and
	// this screen runs in the shop's own: a lira order's saving read "take
	// $355.44 off" for ₺355,44. They are printed in the order's currency.
	$cur = bundle_boss_order_item_currency( $item );
	if ( $take > 0 ) {
		/* translators: %s: an amount of money */
		$say = sprintf( __( 'If one comes back and the rest no longer make the deal, take %s off its refund.', 'bundle-boss' ), bundle_boss_price_text( $take, $cur ) );
	} elseif ( $one > 0 ) {
		$say = $item->get_meta( '_bb_offer_refund_other' )
			/* translators: %s: an amount of money */
			? sprintf( __( 'If one item of the deal comes back, its share is %s; any other one, its full price.', 'bundle-boss' ), bundle_boss_price_text( $one, $cur ) )
			/* translators: %s: an amount of money */
			: sprintf( __( 'If one item of the deal comes back, its share is %s.', 'bundle-boss' ), bundle_boss_price_text( $one, $cur ) );
	} else {
		$offer = bundle_boss_offer_get( (int) $item->get_meta( '_bb_offer_id' ) );
		$save  = (float) $item->get_meta( '_bb_offer_saving' );
		if ( $offer && 'mix' === $offer['type'] && $save > 0 ) {
			/* translators: %s: an amount of money */
			$say = sprintf( __( 'If one comes back and the rest no longer make the deal, take %s off its refund.', 'bundle-boss' ), bundle_boss_price_text( $save, $cur ) );
		}
	}
	$msg = (string) apply_filters( 'bundle_boss_offer_admin_refund_note', $say, $item );
	if ( '' !== $msg ) {
		echo '<p class="bb-offer-refund-note">' . esc_html( $msg ) . '</p>';
	}
}

// -----------------------------------------------------------------
// Returns, said before the order is placed and kept on it: what one item
// of a deal refunds. Money a shop owes back is never a paid extra.
// -----------------------------------------------------------------

/** One sentence per offer in the cart (or on an order), by offer id. */
function bundle_boss_offer_return_sentences( array $lines ): array {
	$out = array();
	foreach ( $lines as $line ) {
		$m = bundle_boss_offer_gift_meta( (array) $line );
		$o = $m ? bundle_boss_offer_on( (int) $m['id'] ) : null;
		if ( ! $o || isset( $out[ $o['id'] ] ) || ! bundle_boss_offer_is_live( $o ) ) {
			continue;
		}
		$say = '';
		if ( 'same' === $o['type'] && ! empty( $line['data'] ) && $line['data'] instanceof WC_Product ) {
			// What is kept is priced again: a deal the rest no longer make takes
			// its saving off the refund, as Amazon does and as a gift's "keep it
			// and we take ... off" says. A share of the deal per item (until 6.6.0)
			// refunded £10.39 of a 3 for 2 whose other two then cost full price.
			$save = bundle_boss_offer_shown_saving( $o, (array) $line );
			if ( $save > 0 ) {
				/* translators: 1: the product, 2: an amount of money */
				$say = sprintf( __( 'If you return the %1$s and the rest no longer qualify for the offer, the %2$s saving is deducted from your refund.', 'bundle-boss' ), bundle_boss_offer_plain( $line['data']->get_title() ), bundle_boss_price_text( $save ) ); // the product, never the colour that went free
			}
		}
		/** An offer's returns sentence (Pro: other kinds; a spend offer's names every gift, so it gets every line). */
		$say = (string) apply_filters( 'bundle_boss_offer_return_sentence', $say, $o, (array) $line, $lines );
		if ( '' !== $say ) {
			$out[ $o['id'] ] = $say;
		}
	}
	return $out;
}

add_action( 'woocommerce_review_order_after_order_total', 'bundle_boss_offer_returns_row', 20 );

function bundle_boss_offer_returns_row() {
	$says = bundle_boss_offer_checkout_returns( WC()->cart ? WC()->cart->get_cart() : array() );
	if ( $says ) {
		// One offer's rule a line, and a rule of several lines (a spend offer's tiers) keeps its breaks.
		echo '<tr class="bb-offer-returns"><td colspan="2">' . nl2br( esc_html( implode( "\n", $says ) ) ) . '</td></tr>';
	}
}

/**
 * The returns rules the checkout says before payment, one per offer. The
 * classic checkout's row and the Checkout block (Store API, offer_returns)
 * say the same words.
 *
 * @param array $lines The cart's lines.
 * @return string[]
 */
function bundle_boss_offer_checkout_returns( array $lines ): array {
	$says = bundle_boss_offer_return_sentences( $lines );
	// An offer can keep its rule from shoppers (Show to shoppers, off):
	// not at checkout, nor on the order page or in its emails (below).
	foreach ( array_keys( $says ) as $oid ) {
		$o = bundle_boss_offer_on( (int) $oid );
		if ( $o && empty( $o['returns_show'] ) ) {
			unset( $says[ $oid ] );
			continue;
		}
		/**
		 * An offer's returns rule as the checkout says it. A spend offer's
		 * rule alone (Pro): its gifts are lines in the table just above, and
		 * the list of every gift and price ran to some 60 words on a phone.
		 * The order, its page and its emails keep the list.
		 */
		$says[ $oid ] = (string) apply_filters( 'bundle_boss_offer_return_checkout', $says[ $oid ], $o, $lines );
	}
	return array_values( array_filter( $says, 'strlen' ) );
}

add_filter( 'woocommerce_cart_hash', 'bundle_boss_offer_cart_hash', 20 );

/**
 * A change to an offer is a change to the basket, for the Cart and Checkout
 * blocks. They keep a copy of the cart in the browser and draw from it while
 * the basket's fingerprint (this hash, kept in a cookie) still matches it,
 * so a returns rule, a gift tier or a saving the shop changed stayed as it
 * was until the shopper changed the basket (seen on WordPress 7.2: the page
 * carried the new rule and the block drew the old one). With the live offers
 * in the fingerprint, their copy no longer matches and the block draws the
 * cart the server sent. An empty basket, or a shop with no offer on, keeps
 * WooCommerce's own hash.
 *
 * @param string $hash The basket's fingerprint.
 * @return string
 */
function bundle_boss_offer_cart_hash( $hash ) {
	if ( '' === (string) $hash ) {
		return $hash;
	}
	$index = get_option( 'bundle_boss_offer_index', array() );
	if ( ! is_array( $index ) || ! $index ) {
		return $hash;
	}
	return md5( $hash . '|' . md5( (string) wp_json_encode( $index ) ) );
}

add_action( 'woocommerce_checkout_create_order', 'bundle_boss_offer_order_returns', 20, 2 );
add_action( 'woocommerce_store_api_checkout_update_order_meta', 'bundle_boss_offer_order_returns', 20 );

/**
 * The returns rules the shopper is shown after the order: on its page, in My
 * account and in its emails. An offer with Show to shoppers off keeps its
 * rule out of all of them (the shop says it in its own returns policy); the
 * order screen's note beside each gift still tells staff the rule. Each rule
 * is kept with its offer's id (_bb_offer_returns_by), so a switch turned off
 * later is honoured on this order too.
 */
function bundle_boss_offer_order_returns( $order, $data = array() ) {
	$says = array();
	$by   = array();
	foreach ( bundle_boss_offer_return_sentences( WC()->cart ? WC()->cart->get_cart() : array() ) as $oid => $say ) {
		$o = bundle_boss_offer_on( (int) $oid );
		if ( $o && empty( $o['returns_show'] ) ) {
			continue;
		}
		$says[] = $say;
		$by[]   = (int) $oid;
	}
	if ( $says ) {
		$order->update_meta_data( '_bb_offer_returns', $says );
		$order->update_meta_data( '_bb_offer_returns_by', $by );
	} else {
		// A reused order keeps no promise its cart no longer makes.
		$order->delete_meta_data( '_bb_offer_returns' );
		$order->delete_meta_data( '_bb_offer_returns_by' );
	}
}

/**
 * The order's returns rules its shopper may see, each offer's Show to
 * shoppers as it is now. An order placed before 6.8.2 kept its rules without
 * their offers: its gift lines name them. When every one of those offers has
 * the switch off, none is shown; when any is unknown (deleted) or they
 * differ, every rule is shown, as before.
 *
 * @param WC_Order $order The order.
 * @return string[]
 */
function bundle_boss_offer_order_returns_shown( WC_Order $order ): array {
	$says = array_values( array_filter( array_map( 'strval', (array) $order->get_meta( '_bb_offer_returns' ) ), 'strlen' ) );
	if ( ! $says ) {
		return array();
	}
	$by = $order->get_meta( '_bb_offer_returns_by' );
	if ( is_array( $by ) && count( $by ) === count( $says ) ) {
		$out = array();
		foreach ( $says as $i => $say ) {
			$o = bundle_boss_offer_get( (int) $by[ $i ] );
			if ( ! $o || ! empty( $o['returns_show'] ) ) {
				$out[] = $say;
			}
		}
		return $out;
	}
	$shows = array();
	foreach ( $order->get_items() as $item ) {
		$oid = (int) $item->get_meta( '_bb_offer_id' );
		if ( ! $oid || ! $item->get_meta( '_bb_offer_gift' ) ) {
			continue;
		}
		$o = bundle_boss_offer_get( $oid );
		if ( ! $o ) {
			return $says;
		}
		$shows[ $oid ] = ! empty( $o['returns_show'] );
	}
	return ( $shows && ! in_array( true, $shows, true ) ) ? array() : $says;
}

add_action( 'woocommerce_order_details_after_order_table', 'bundle_boss_offer_order_returns_print' );
add_action( 'woocommerce_email_after_order_table', 'bundle_boss_offer_order_returns_print', 20 );

function bundle_boss_offer_order_returns_print( $order ) {
	$says = $order instanceof WC_Order ? bundle_boss_offer_order_returns_shown( $order ) : array();
	if ( $says ) {
		echo '<p class="bb-offer-returns">' . nl2br( esc_html( implode( "\n", array_map( 'strval', $says ) ) ) ) . '</p>'; // a line each, as at checkout
	}
}

require_once __DIR__ . '/offers-admin.php';
require_once __DIR__ . '/offers-box.php';
require_once __DIR__ . '/offers-front.php';
require_once __DIR__ . '/offers-total.php';
