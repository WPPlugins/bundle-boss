<?php
/**
 * Offers on the shop's pages: the line under a product's price, the badge on
 * its card, and the cart's "Add 1, free".
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/** The badge on a product's card: the offer named, or '' when none runs or the badge is off. */
function bundle_boss_offer_badge_text( int $product_id ): string {
	// On a page, the offer and prices an empty basket is given: the same card
	// for every visitor (bundle_boss_offer_for_page()); js/offers-now.js puts
	// a visitor's own on a card a basket can change.
	return (string) bundle_boss_offer_as_page(
		static function () use ( $product_id ): string {
			$o = bundle_boss_offer_for_product( $product_id );
			if ( ! $o || empty( $o['badge'] ) || ( function_exists( 'bundle_boss_offer_badges_on' ) && ! bundle_boss_offer_badges_on() ) ) {
				return '';
			}
			return (string) apply_filters( 'bundle_boss_offer_badge', bundle_boss_offer_badge_short( $o ), $o );
		}
	);
}

/**
 * The badge's words: the offer's short name, never cut off. Shops put the
 * short offer name on the card ("3 for 2", "Buy 1 Get 1 Free", "2nd half
 * price": Superdrug, Ocado) and keep the rest for the product page, and never
 * name the products on it. A name too long for a phone's card is said
 * shorter rather than cut ("Buy 2, get 1 half price" read "Buy 2, get 1 h…").
 */
function bundle_boss_offer_badge_short( array $o ): string {
	$label = bundle_boss_offer_label( $o );
	if ( mb_strlen( $label ) <= 18 && ( empty( $o['gift'] ) || (int) $o['gift'] === (int) $o['product'] ) ) {
		return $label;
	}
	if ( 'same' === $o['type'] && 1 === (int) $o['buy'] && 1 === (int) $o['get'] ) {
		if ( 'pct' === $o['reward'] ) {
			return 50.0 === (float) $o['pct']
				? __( '2nd half price', 'bundle-boss' )
				/* translators: %s: a percentage, like "15" */
				: sprintf( __( '2nd %s%% off', 'bundle-boss' ), wc_format_localized_decimal( (string) (float) $o['pct'] ) );
		}
		/* translators: %s: the deal, like "for £6.66" */
		return sprintf( __( '2nd %s', 'bundle-boss' ), bundle_boss_offer_reward_words( $o ) );
	}
	// A multibuy says what the set costs, as shops do: "3 for £30.00". A card
	// said "Multibuy offer", which told the shopper nothing (shopper walk, 23 Oct 2026).
	$p    = 'same' === $o['type'] ? wc_get_product( (int) $o['product'] ) : null;
	$unit = null;
	if ( $p && $p->is_type( 'variable' ) ) {
		// Every size at one price (the usual tee): that price. Prices that
		// differ have no one set price to say.
		$lo   = (float) $p->get_variation_price( 'min' );
		$unit = '' !== $p->get_price() && abs( $lo - (float) $p->get_variation_price( 'max' ) ) < 0.005 ? $lo : null;
	} elseif ( $p && '' !== $p->get_price() ) {
		$unit = (float) $p->get_price();
	}
	if ( null !== $unit ) {
		$show = static function ( float $price ) use ( $p ): float {
			return bundle_boss_round_money( (float) wc_get_price_to_display( $p, array( 'price' => $price ) ) );
		};
		$set  = $show( $unit ) * (int) $o['buy'] + $show( bundle_boss_offer_price_shown( $o, $unit, $p ) ) * (int) $o['get'];
		/* translators: 1: how many, 2: what they cost together, like "3 for £30.00" */
		$say = sprintf( __( '%1$d for %2$s', 'bundle-boss' ), (int) $o['buy'] + (int) $o['get'], bundle_boss_price_text( $set ) );
		if ( mb_strlen( $say ) <= 18 ) {
			return $say;
		}
	}
	return __( 'Offer', 'bundle-boss' );
}

// -----------------------------------------------------------------
// Product page: the offer named under the price.
// -----------------------------------------------------------------

add_action( 'woocommerce_single_product_summary', 'bundle_boss_offer_price_line', 11 );
// A theme that draws its own summary (Astra) prints the price itself; its own
// "after the price" hook keeps the line under the price there.
add_action( 'astra_woo_single_price_after', 'bundle_boss_offer_price_line', 5 );

function bundle_boss_offer_price_line() {
	if ( ! empty( $GLOBALS['bundle_boss_offer_box_done'] ) || ! in_the_loop() && ! is_singular( 'product' ) ) {
		return;
	}
	$GLOBALS['bundle_boss_offer_box_done'] = true;
	$p = wc_get_product( get_the_ID() );
	$o = $p ? bundle_boss_offer_page_offer( $p->get_id() ) : null;
	if ( ! $o ) {
		return;
	}
	echo bundle_boss_offer_page_box( $o, $p->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in bundle_boss_offer_box().
}

/**
 * The box on a product's page, at the prices no code in a basket beats
 * (Pro, "Better deal only"): the same box for every visitor. Where the
 * basket stands on it stays the visitor's own, and marks the page as theirs
 * (bundle_boss_offer_box()).
 */
function bundle_boss_offer_page_box( array $o, int $pid ): string {
	if ( ! bundle_boss_offer_neutral_page() || ! function_exists( 'bundle_boss_offer_raw' ) ) {
		return bundle_boss_offer_box( $o, $pid );
	}
	$was = bundle_boss_offer_raw();
	bundle_boss_offer_raw( true );
	try {
		return bundle_boss_offer_box( $o, $pid );
	} finally {
		bundle_boss_offer_raw( $was );
	}
}

/**
 * The offer a product's page shows, its assets queued: the one running, or
 * one whose free item ran out (said so in the box, never dropped silently).
 */
function bundle_boss_offer_page_offer( int $pid ): ?array {
	$o = bundle_boss_offer_for_page( $pid );
	if ( $o ) {
		bundle_boss_offer_enqueue_now();
	} else {
		$o = bundle_boss_offer_as_page( 'bundle_boss_offer_gone_for_product', $pid );
	}
	if ( $o ) {
		bundle_boss_offer_enqueue_style();
	}
	return $o;
}

/**
 * Block themes draw the product page from blocks, where the summary hooks
 * never run: the box follows the single product's own Price block instead.
 */
add_filter( 'render_block_woocommerce/product-price', 'bundle_boss_offer_block_price_box', 10, 3 );

function bundle_boss_offer_block_price_box( $html, $block, $instance = null ) {
	if ( ! empty( $GLOBALS['bundle_boss_offer_box_done'] ) || ! is_singular( 'product' ) ) {
		return $html;
	}
	$pid = ( $instance && isset( $instance->context['postId'] ) ) ? (int) $instance->context['postId'] : (int) get_the_ID();
	if ( $pid !== (int) get_queried_object_id() || ! empty( $block['attrs']['isDescendentOfQueryLoop'] ) ) {
		return $html;
	}
	$o = bundle_boss_offer_page_offer( $pid );
	if ( ! $o ) {
		return $html;
	}
	$GLOBALS['bundle_boss_offer_box_done'] = true;
	return $html . bundle_boss_offer_page_box( $o, $pid );
}

// -----------------------------------------------------------------
// Shop, category and search cards: a text badge naming the offer. Sits over
// the photo like WooCommerce's own Sale flash, so it never moves the card.
// -----------------------------------------------------------------

add_action( 'woocommerce_before_shop_loop_item_title', 'bundle_boss_offer_loop_badge', 9 );

function bundle_boss_offer_loop_badge() {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	echo bundle_boss_offer_badge_html( $product->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
}

/**
 * The card's badge as markup, or '': its short name behind a small mark, a
 * gift for an offer that gives another product and a price tag for a deal on
 * what is bought (the offer box's own two marks), the way shops pair a
 * sticker with the words (Boots' parcel, Argos' splat).
 */
function bundle_boss_offer_badge_html( int $pid ): string {
	$text = bundle_boss_offer_badge_text( $pid );
	$o    = bundle_boss_offer_for_page( $pid );
	// A card a visitor's basket can change (another offer, or a code that
	// beats this one) says so, the same for everyone: js/offers-now.js asks
	// for the visitor's own card where their basket holds something. Where a
	// currency plugin runs, a card says the money it was drawn in (its set
	// price is money), and the script asks for the visitor's own whatever
	// their basket holds.
	$money = $o && function_exists( 'bundle_boss_page_money_key' ) ? bundle_boss_page_money_key() : '';
	$ask   = $o && ( '' !== $money || bundle_boss_offer_contested( $pid, $o ) )
		? ' data-bb-offer="' . esc_attr( (string) $pid ) . '"' . ( '' !== $money ? ' data-bb-cur="' . esc_attr( $money ) . '"' : '' )
		: '';
	if ( '' !== $ask ) {
		bundle_boss_offer_enqueue_now();
	}
	if ( '' === $text ) {
		// Where another offer could still put a badge here: its place.
		return '' !== $ask ? '<span class="bb-offer-badge-slot"' . $ask . ' hidden></span>' : '';
	}
	$gift = $o && bundle_boss_offer_gives_free( $o ) && ( ! empty( $o['gifts'] ) || ( bundle_boss_offer_gift_id( $o ) && bundle_boss_offer_gift_id( $o ) !== (int) $o['product'] ) ); // a gift is free: an extra at a lower price wears the tag
	$icon = $gift
		? '<path d="M4 11h16v9H4zM3 7h18v4H3zM12 7v13M12 7c-2-4-6-3-5 0M12 7c2-4 6-3 5 0"/>'
		: '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.3"/>';
	return '<span class="bb-offer-badge' . ( $gift ? ' is-gift' : '' ) . '"' . $ask . '><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $icon . '</svg>' . esc_html( $text ) . '</span>';
}

add_filter( 'post_class', 'bundle_boss_offer_loop_class', 20, 3 );

function bundle_boss_offer_loop_class( $classes, $class = '', $post_id = 0 ) {
	// A card whose badge a visitor's own may fill in after load is placed for one too.
	if ( $post_id && 'product' === get_post_type( $post_id ) && ! is_singular( 'product' )
		&& ( '' !== bundle_boss_offer_badge_text( (int) $post_id ) || false !== strpos( bundle_boss_offer_badge_html( (int) $post_id ), 'data-bb-offer=' ) ) ) {
		$classes[] = 'bb-has-offer';
	}
	return $classes;
}

/** The block product grid (Product Collection, All Products): the same badge, in the image block. */
add_filter( 'render_block_woocommerce/product-image', 'bundle_boss_offer_block_badge', 10, 3 );

function bundle_boss_offer_block_badge( $html, $block, $instance = null ) {
	$pid = ( $instance && isset( $instance->context['postId'] ) ) ? (int) $instance->context['postId'] : 0;
	if ( ! $pid || ( is_singular( 'product' ) && (int) get_the_ID() === $pid ) ) {
		return $html;
	}
	$badge = bundle_boss_offer_badge_html( $pid );
	if ( '' === $badge ) {
		return $html;
	}
	bundle_boss_offer_enqueue_style();
	$pos   = strrpos( $html, '</div>' );
	return false === $pos ? $html . $badge : substr_replace( $html, $badge . '</div>', $pos, 6 );
}

// -----------------------------------------------------------------
// The cart: "Add 1 more, it's free" under the line it belongs to.
// -----------------------------------------------------------------

/** "Add 1 more, it’s free", or for a cheaper unit "Add 1 more, get it half price". */
function bundle_boss_offer_nudge_reward_say( array $o, int $q ): string {
	if ( bundle_boss_offer_gives_free( $o ) ) {
		/* translators: %d: how many more come free */
		return sprintf( _n( 'Add %d more for free', 'Add %d more for free', $q, 'bundle-boss' ), $q );
	}
	/* translators: 1: how many more to add, 2: the reward, like "half price" */
	return sprintf( _n( 'Add %1$d more, get it %2$s', 'Add %1$d more, get them %2$s', $q, 'bundle-boss' ), $q, bundle_boss_offer_reward_words( $o ) );
}

/**
 * What adding more earns, when some of what is added is paid: "Add 3 more,
 * one of them free". The free one is among those added: "get another one
 * free" read as a fourth on top of the three (23 Oct), as the offer box's own
 * "Add 3, one of them free" never did.
 */
function bundle_boss_offer_nudge_paid_say( array $n ): string {
	$q     = (int) $n['qty'];
	$free  = (int) $n['free'];
	$words = bundle_boss_offer_reward_words( $n['offer'] );
	if ( $free > 1 ) {
		/* translators: 1: how many more to add, 2: how many of those come with the deal, 3: the reward, like "free" */
		return sprintf( __( 'Add %1$d more, %2$d of them %3$s', 'bundle-boss' ), $q, $free, $words );
	}
	/* translators: 1: how many more to add (always more than one), 2: the reward, like "free" or "half price" */
	return sprintf( __( 'Add %1$d more, one of them %2$s', 'bundle-boss' ), $q, $words );
}

/** The nudge's words and button, or null. */
function bundle_boss_offer_nudge_words( string $key ): ?array {
	$n = bundle_boss_offer_nudge_for( $key );
	if ( ! $n ) {
		return null;
	}
	$q = (int) $n['qty'];
	if ( ! empty( $n['ask'] ) ) {
		// The line carries answers the cart cannot copy: the free one is chosen
		// on its page. When the next one is paid (a named pair already in), it
		// says so: "it's free" sent the shopper to add a shirt at full price.
		$line = WC()->cart->get_cart_item( $key );
		$say  = (int) $n['paid'] > 0 ? bundle_boss_offer_nudge_paid_say( $n ) : bundle_boss_offer_nudge_reward_say( $n['offer'], max( 1, (int) $n['free'] ) );
		return array(
			'say' => $say,
			'btn' => __( 'Choose options', 'bundle-boss' ),
			'url' => $line ? (string) get_permalink( (int) $line['product_id'] ) : wc_get_cart_url(),
		);
	}
	if ( 0 === (int) $n['paid'] && ! bundle_boss_offer_gives_free( $n['offer'] ) ) {
		// Every unit to add is a reward unit, at the offer's price (half price, say), never "free".
		$say = bundle_boss_offer_nudge_reward_say( $n['offer'], $q );
		/* translators: 1: how many more the button adds, 2: what they cost together */
		$btn = sprintf( _n( 'Add %1$d for %2$s', 'Add %1$d for %2$s', $q, 'bundle-boss' ), $q, bundle_boss_price_text( $n['cost'] ) );
	} elseif ( 0 === (int) $n['paid'] ) {
		$say = bundle_boss_offer_nudge_reward_say( $n['offer'], $q );
		$btn = $n['cost'] <= 0
			/* translators: %d: how many more the button adds, free */
			? sprintf( _n( 'Add %d, free', 'Add %d, free', $q, 'bundle-boss' ), $q )
			/* translators: 1: how many more the button adds, 2: what their options cost (the items are free) */
			: sprintf( _n( 'Add %1$d, options %2$s', 'Add %1$d, options %2$s', $q, 'bundle-boss' ), $q, bundle_boss_price_text( $n['cost'] ) );
	} else {
		$say = bundle_boss_offer_nudge_paid_say( $n );
		/* translators: 1: how many more the button adds, 2: what they cost together */
		$btn = sprintf( _n( 'Add %1$d for %2$s', 'Add %1$d for %2$s', $q, 'bundle-boss' ), $q, bundle_boss_price_text( $n['cost'] ) );
	}
	return array(
		'say' => $say,
		'btn' => $btn,
		'url' => bundle_boss_offer_link( array( 'bb_offer_take' => rawurlencode( $key ) ) ),
	);
}

add_action( 'woocommerce_after_cart_item_name', 'bundle_boss_offer_cart_nudge', 20, 2 );

function bundle_boss_offer_cart_nudge( $line, $key ) {
	$w = bundle_boss_offer_nudge_words( (string) $key );
	if ( $w ) {
		echo '<div class="bb-offer-nudge"><span>' . esc_html( $w['say'] ) . '</span> <a class="bb-offer-take" href="' . esc_url( $w['url'] ) . '">' . esc_html( $w['btn'] ) . '</a></div>';
		return;
	}
	$gone = is_array( $line ) && ! bundle_boss_offer_gift_meta( $line ) ? bundle_boss_offer_gone_for_product( (int) $line['product_id'] ) : null;
	if ( $gone ) {
		echo '<div class="bb-offer-nudge is-gone"><span>' . esc_html( bundle_boss_offer_gone_words( $gone ) ) . '</span></div>';
		return;
	}
	$p = is_array( $line ) ? bundle_boss_offer_cart_progress( $line, (string) $key ) : null;
	if ( $p ) {
		echo '<div class="bb-offer-nudge"><span>' . esc_html( $p['say'] ) . '</span>' . ( '' !== $p['btn'] ? ' <a class="bb-offer-take" href="' . esc_url( $p['url'] ) . '">' . esc_html( $p['btn'] ) . '</a>' : '' ) . '</div>';
	}
}

/** "The Phone Case is out of stock." for an offer whose free item ran out. */
function bundle_boss_offer_gone_words( array $o ): string {
	$g = wc_get_product( bundle_boss_offer_gift_id( $o ) );
	/* translators: %s: the free item */
	return $g ? sprintf( __( 'The %s is out of stock.', 'bundle-boss' ), bundle_boss_offer_item_name( $g ) ) : '';
}

// -----------------------------------------------------------------
// Where the shopper stands. The box under a product's price follows the
// basket, as its line in the basket does: "2 in your cart. Add 1 more, it's
// free", then "Offer earned". A gift still to be chosen is said at the
// checkout too, near the button, never in its way.
// -----------------------------------------------------------------

/**
 * Offers whose gift is owed but waits on the shopper: one to choose, or a
 * gift's own options (Pro). Offer ids.
 */
function bundle_boss_offer_waiting(): array {
	return array_values( array_unique( array_map( 'intval', (array) apply_filters( 'bundle_boss_offer_waiting', array() ) ) ) );
}

/**
 * Where the basket stands on an offer, for the box on its product's page:
 * what to say, and a button where the basket has one. Null when nothing of
 * the offer is in the basket.
 *
 * @return array{say:string,btn:string,url:string}|null
 */
function bundle_boss_offer_page_progress( array $o, int $pid ): ?array {
	if ( empty( $o['id'] ) || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
		return null;
	}
	$id = (int) $o['id'];
	if ( function_exists( 'bundle_boss_offer_pro_offer_back' ) ) {
		foreach ( bundle_boss_offer_pro_offer_back() as $back ) {
			if ( (int) $back['id'] === $id ) {
				$w = bundle_boss_offer_pro_back_words( $back );
				return array( 'say' => $w['say'], 'btn' => $w['btn'], 'url' => $w['url'] );
			}
		}
	}
	if ( in_array( $id, bundle_boss_offer_waiting(), true ) ) {
		return array(
			'say' => bundle_boss_offer_gives_free( $o ) ? __( 'You’ve qualified for a free gift. Choose it in your cart.', 'bundle-boss' ) : __( 'You’ve qualified for a gift. Choose it in your cart.', 'bundle-boss' ),
			'btn' => __( 'View cart', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words for its cart link.
			'url' => wc_get_cart_url(),
		);
	}
	$words = bundle_boss_offer_reward_words( $o );
	$have  = 0;
	$name  = '';
	foreach ( bundle_boss_offer_gift_lines( $id ) as $l ) {
		$have += (int) $l['quantity'];
		$name  = '' !== $name || empty( $l['data'] ) ? $name : bundle_boss_offer_item_name( $l['data'] );
	}
	if ( $have > 0 ) {
		$say = in_array( $o['type'], array( 'same', 'mix' ), true )
			/* translators: 1: how many, 2: the reward, like "free" or "half price" */
			? sprintf( _n( 'Offer applied: %1$d %2$s in your cart.', 'Offer applied: %1$d %2$s in your cart.', $have, 'bundle-boss' ), $have, $words )
			/* translators: 1: the free item, 2: the reward, like "free" or "half price" */
			: sprintf( __( 'Offer applied: %1$s %2$s in your cart.', 'bundle-boss' ), $name, $words );
		return array( 'say' => $say, 'btn' => '', 'url' => '' );
	}
	$bought = bundle_boss_offer_bought( $o );
	if ( $bought < 1 ) {
		return null;
	}
	/* translators: %d: how many of the offer's products are in the cart */
	$count = sprintf( _n( '%d in your cart.', '%d in your cart.', $bought, 'bundle-boss' ), $bought );
	if ( 'product' === $o['scope'] && 'same' === $o['type'] ) {
		// The basket's own nudge, counted as the basket counts it.
		foreach ( array_keys( WC()->cart->get_cart() ) as $key ) {
			$w = bundle_boss_offer_nudge_words( (string) $key );
			if ( $w && bundle_boss_offer_owner( WC()->cart->get_cart_item( $key ) ) === $id ) {
				// "Choose it on its page" is this page: the shopper is here already.
				$here = untrailingslashit( $w['url'] ) === untrailingslashit( (string) get_permalink( $pid ) );
				return array( 'say' => $count . ' ' . $w['say'], 'btn' => $here ? '' : $w['btn'], 'url' => $here ? '' : $w['url'] );
			}
		}
		return null;
	}
	if ( 'mix' === $o['type'] ) {
		$set  = max( 1, (int) $o['buy'] + (int) $o['get'] );
		$need = $set - $bought % $set;
		$say  = 'dearest' === $o['pick']
			/* translators: 1: how many more to add, 2: the reward, like "free" or "half price" */
			? sprintf( _n( 'Add %1$d more, the most expensive is %2$s', 'Add %1$d more, the most expensive is %2$s', $need, 'bundle-boss' ), $need, $words )
			/* translators: 1: how many more to add, 2: the reward, like "free" or "half price" */
			: sprintf( _n( 'Add %1$d more, the cheapest is %2$s', 'Add %1$d more, the cheapest is %2$s', $need, 'bundle-boss' ), $need, $words );
		// What counts, where the set has a page of its own (a category, a tag, a brand).
		$set_url = (string) apply_filters( 'bundle_boss_offer_set_url', '', $o );
		return array( 'say' => $count . ' ' . $say, 'short' => $say, 'btn' => '' !== $set_url ? __( 'Shop all products in this offer', 'bundle-boss' ) : '', 'url' => $set_url );
	}
	if ( 'abc' === $o['type'] ) {
		$in = array();
		foreach ( WC()->cart->get_cart() as $l ) {
			$in[ (int) $l['product_id'] ] = true;
		}
		$missing = array();
		$add     = null;
		foreach ( (array) $o['buys'] as $b ) {
			$p = 'product' === ( $b[0] ?? '' ) && empty( $in[ (int) $b[1] ] ) ? wc_get_product( (int) $b[1] ) : null;
			if ( $p ) {
				$missing[] = bundle_boss_offer_item_name( $p );
				$add       = $p;
			}
		}
		$g = wc_get_product( bundle_boss_offer_gift_id( $o ) );
		if ( $missing && $g ) {
			/* translators: 1: what is still to add, like "Stand" or "Stand and Cable", 2: the free item, 3: the reward, like "free" or "half price" */
			$say = sprintf( __( 'Add %1$s, get %2$s %3$s', 'bundle-boss' ), wp_sprintf( '%l', $missing ), bundle_boss_offer_item_name( $g ), $words );
			// One thing missing: a button for it. A plain item goes straight in; one with choices opens its page.
			$btn = '';
			$url = '';
			// Never a button for the product this page sells: its own Add to cart (or grid) is right here.
			if ( 1 === count( $missing ) && $add && $add->get_id() !== $pid && $add->is_purchasable() && $add->is_in_stock() ) {
				$plain = $add->is_type( 'simple' ) && ! ( function_exists( 'bundle_boss_fbt_asks_on_its_page' ) && bundle_boss_fbt_asks_on_its_page( $add ) );
				$btn   = $plain ? __( 'Add to cart', 'woocommerce' ) : __( 'Choose options', 'bundle-boss' ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words for its button.
				$url   = $plain ? add_query_arg( 'add-to-cart', $add->get_id(), wc_get_cart_url() ) : $add->get_permalink();
			}
			return array( 'say' => $say, 'short' => $say, 'btn' => $btn, 'url' => $url );
		}
	}
	return null;
}

/**
 * Under the first of a mix's or an A + B offer's lines in the cart, where it
 * stands, as the product's page says it: the cart said nothing (shopper walk,
 * 23 Oct 2026). [ say, btn, url ] or null.
 */
function bundle_boss_offer_cart_progress( array $line, string $key ): ?array {
	$id = bundle_boss_offer_gift_meta( $line ) ? 0 : bundle_boss_offer_owner( $line );
	$o  = $id ? bundle_boss_offer_on( $id ) : null;
	if ( ! $o || ! in_array( $o['type'], array( 'mix', 'abc' ), true ) || ! bundle_boss_offer_is_live( $o ) ) {
		return null;
	}
	foreach ( WC()->cart->get_cart() as $k => $l ) {
		if ( ! bundle_boss_offer_gift_meta( $l ) && bundle_boss_offer_owner( $l ) === $id ) {
			if ( (string) $k !== $key ) {
				return null; // said once, under the first
			}
			break;
		}
	}
	$o['id'] = $id;
	$now     = bundle_boss_offer_page_progress( $o, (int) $line['product_id'] );
	return $now && ! empty( $now['short'] ) ? array( 'say' => $now['short'], 'btn' => $now['btn'], 'url' => $now['url'] ) : null;
}

/** The box's "where you stand" line as markup. */
function bundle_boss_offer_now_html( ?array $now ): string {
	if ( ! $now ) {
		return '';
	}
	return esc_html( $now['say'] ) . ( '' !== $now['btn'] ? ' <a class="bb-offer-take bb-obox-now-btn" href="' . esc_url( $now['url'] ) . '">' . esc_html( $now['btn'] ) . '</a>' : '' );
}

/*
 * The line again after the basket changes without a new page (an add from a
 * theme's own button, Back to a kept page, a page a cache kept for everyone).
 * Read only: the visitor's session is left as it was.
 */
add_action( 'wp_ajax_bundle_boss_offer_now', 'bundle_boss_offer_now_ajax' );
add_action( 'wp_ajax_nopriv_bundle_boss_offer_now', 'bundle_boss_offer_now_ajax' );

function bundle_boss_offer_now_ajax() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only, nothing is changed.
	$pid = absint( $_GET['product'] ?? 0 );
	$oid = absint( $_GET['offer'] ?? 0 );
	$cur = isset( $_GET['cur'] ) && is_string( $_GET['cur'] ) ? sanitize_text_field( wp_unslash( $_GET['cur'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	// Only a product anyone may see: the answer can carry its whole box.
	if ( ! $pid || ! function_exists( 'WC' ) || ! WC()->cart || 'publish' !== get_post_status( $pid ) || post_password_required( $pid ) ) {
		wp_send_json_success( array( 'html' => '' ) );
	}
	// The box was drawn in another money than this visitor's (a page a cache kept).
	$money = function_exists( 'bundle_boss_page_money_key' ) ? bundle_boss_page_money_key() : '';
	$moved = '' !== $money && '' !== $cur && $cur !== $money;
	wp_send_json_success(
		bundle_boss_offer_read_only(
			static function () use ( $pid, $oid, $moved ): array {
				$o = bundle_boss_offer_for_product( $pid );
				if ( ! $o ) {
					return array( 'html' => '' );
				}
				// The page names the offer an empty basket is given, at the
				// prices no code beats (bundle_boss_offer_for_page()). This
				// visitor's basket names another, or holds a code that beats it
				// (Pro): their own box, for the script to put in its place.
				if ( $moved || (int) $o['id'] !== $oid || ( function_exists( 'bundle_boss_offer_beaten_by' ) && bundle_boss_offer_beaten_by( $o ) ) ) {
					return array(
						'html' => '',
						'box'  => bundle_boss_offer_box( $o, $pid ),
					);
				}
				return array( 'html' => bundle_boss_offer_now_html( bundle_boss_offer_page_progress( $o, $pid ) ) );
			}
		)
	);
}

/*
 * The cards' badges again, for a visitor whose basket holds something: a
 * card a basket can change (bundle_boss_offer_contested()) was drawn for an
 * empty one, the same for everyone (js/offers-now.js). Read only.
 */
add_action( 'wp_ajax_bundle_boss_offer_cards', 'bundle_boss_offer_cards_ajax' );
add_action( 'wp_ajax_nopriv_bundle_boss_offer_cards', 'bundle_boss_offer_cards_ajax' );

function bundle_boss_offer_cards_ajax() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, nothing is changed.
	$ids = isset( $_GET['p'] ) ? array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_GET['p'] ) ) ) ) ), 0, 60 ) : array();
	$out = bundle_boss_offer_read_only(
		static function () use ( $ids ): array {
			$out = array();
			foreach ( $ids as $id ) {
				if ( 'product' === get_post_type( $id ) && 'publish' === get_post_status( $id ) && ! post_password_required( $id ) ) {
					$out[ $id ] = bundle_boss_offer_badge_html( $id );
				}
			}
			return $out;
		}
	);
	wp_send_json_success( array( 'badges' => (object) $out ) );
}

/**
 * Run $fn, an answer read from the visitor's basket, leaving their session
 * as it was: working an offer out can mark the session changed when nothing
 * did, and a session saved at the end of a read could overwrite a change
 * made meanwhile (an add pressed while the page loads).
 *
 * @param callable $fn What to run.
 * @return mixed What it returns.
 */
function bundle_boss_offer_read_only( callable $fn ) {
	$dirty  = bundle_boss_offer_session_dirty();
	$before = function_exists( 'WC' ) && WC()->session && method_exists( WC()->session, 'get_session_data' ) ? WC()->session->get_session_data() : null;
	$out    = $fn();
	if ( null !== $dirty && null !== $before && WC()->session->get_session_data() == $before ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- arrays of the same values, compared by value.
		bundle_boss_offer_session_dirty( $dirty );
	}
	return $out;
}

/** The script that keeps the line in step, wherever a box is drawn. */
function bundle_boss_offer_enqueue_now() {
	if ( wp_script_is( 'bundle-boss-offer-now', 'enqueued' ) ) {
		return;
	}
	wp_enqueue_script( 'bundle-boss-offer-now', BUNDLE_BOSS_URL . 'js/offers-now.js', array(), bundle_boss_asset_version( 'js/offers-now.js' ), true );
	wp_localize_script( 'bundle-boss-offer-now', 'bundleBossOfferNow', array( 'ajax' => bundle_boss_storefront_ajax_url() ) );
}

// At the checkout, near the button: a gift still to be chosen.
add_action( 'woocommerce_review_order_before_submit', 'bundle_boss_offer_checkout_waiting' );

function bundle_boss_offer_checkout_waiting() {
	$link = ' <a href="' . esc_url( wc_get_cart_url() ) . '">' . esc_html__( 'View cart', 'woocommerce' ) . '</a>'; // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words for its cart link.
	// An offer this email has used up (Pro): said before Place order refuses it.
	foreach ( bundle_boss_offer_checkout_used() as $say ) {
		echo '<p class="bb-offer-waiting is-used" role="alert">' . esc_html( $say ) . $link . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $link is escaped above.
	}
	$say = bundle_boss_offer_waiting_words();
	if ( '' === $say ) {
		return;
	}
	echo '<p class="bb-offer-waiting">' . esc_html( $say ) . $link . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $link is escaped above.
}

/** What the checkout must say before the order goes (a used-up offer, Pro): plain sentences. */
function bundle_boss_offer_checkout_used(): array {
	return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'bundle_boss_offer_checkout_used', array() ) ) ) );
}

/**
 * What is still to be chosen, by name: "Not in your order yet: your free
 * Coffee Mug and your free Team Polo. Choose them in your cart." The checkout
 * said "Your gift is waiting" for two, naming neither (shopper walk, 23 Oct
 * 2026). '' when nothing waits.
 */
function bundle_boss_offer_waiting_words(): string {
	$names = array();
	foreach ( bundle_boss_offer_waiting() as $id ) {
		$o = bundle_boss_offer_on( $id );
		if ( ! $o ) {
			continue;
		}
		$free = bundle_boss_offer_gives_free( $o );
		$g    = 'choice' === $o['type'] ? null : wc_get_product( bundle_boss_offer_gift_id( $o ) );
		if ( ! $g ) {
			$names[] = $free ? __( 'your free gift', 'bundle-boss' ) : __( 'your gift', 'bundle-boss' );
			continue;
		}
		$names[] = $free
			/* translators: %s: the free item */
			? sprintf( __( 'your free %s', 'bundle-boss' ), bundle_boss_offer_item_name( $g ) )
			/* translators: %s: the item the offer gives */
			: sprintf( __( 'your %s from the offer', 'bundle-boss' ), bundle_boss_offer_item_name( $g ) );
	}
	if ( ! $names ) {
		return '';
	}
	$last = array_pop( $names );
	/* translators: 1: a list of items, 2: the last item */
	$list = $names ? sprintf( __( '%1$s and %2$s', 'bundle-boss' ), implode( ', ', $names ), $last ) : $last;
	/* translators: %s: what is still to be chosen, e.g. "your free Coffee Mug" */
	return sprintf( _n( 'Not in your order yet: %s. Choose it in your cart.', 'Not in your order yet: %s. Choose them in your cart.', count( $names ) + 1, 'bundle-boss' ), $list );
}

/** The Checkout block's copy of the reminder (drawn by js/blocks-cart.js). */
function bundle_boss_offer_block_waiting(): array {
	$say  = function_exists( 'WC' ) && WC()->cart ? bundle_boss_offer_waiting_words() : '';
	$used = function_exists( 'WC' ) && WC()->cart ? bundle_boss_offer_checkout_used() : array();
	if ( '' === $say && ! $used ) {
		return array();
	}
	return array(
		'say'  => $say,
		'used' => $used,
		'btn' => __( 'View cart', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words for its cart link.
		'url' => wc_get_cart_url(),
	);
}

/** Pressing the nudge: take what it offered, then back to the cart. */
add_action( 'wp_loaded', 'bundle_boss_offer_handle_take', 30 );

function bundle_boss_offer_handle_take() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked by bundle_boss_offer_link_ok() below.
	$key = isset( $_GET['bb_offer_take'] ) ? sanitize_text_field( wp_unslash( $_GET['bb_offer_take'] ) ) : '';
	if ( '' === $key || ! function_exists( 'WC' ) || ! WC()->cart ) {
		return;
	}
	if ( bundle_boss_offer_link_ok() ) {
		$n    = bundle_boss_offer_nudge_for( $key );
		$line = WC()->cart->get_cart_item( $key );
		// Said as WooCommerce says any add: the box's "Add 1 for £6.66" landed on
		// the cart with no word of what went in (shopper walk, 23 Oct 2026).
		if ( bundle_boss_offer_take( $key ) && $n && $line && function_exists( 'wc_add_to_cart_message' ) ) {
			wc_add_to_cart_message( array( (int) $line['product_id'] => (int) $n['paid'] + (int) $n['free'] ), true );
		}
	}
	wp_safe_redirect( wc_get_cart_url() );
	exit;
}

/** The Cart block's copy of the nudges (drawn by js/blocks-cart.js). */
function bundle_boss_offer_block_nudges(): array {
	$out = array();
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return $out;
	}
	foreach ( WC()->cart->get_cart() as $key => $line ) {
		$w    = bundle_boss_offer_nudge_words( (string) $key );
		$gone = $w || bundle_boss_offer_gift_meta( $line ) ? null : bundle_boss_offer_gone_for_product( (int) $line['product_id'] );
		if ( $gone ) {
			// The free item ran out: said under the product, with nothing to press.
			$w = array(
				'say' => bundle_boss_offer_gone_words( $gone ),
				'btn' => '',
				'url' => '',
			);
		}
		if ( ! $w && ! $gone ) {
			$w = bundle_boss_offer_cart_progress( $line, (string) $key ); // a mix's or an A + B offer's, under its first line
		}
		if ( $w ) {
			// Plain text for React, which prints entities as typed ("&pound;").
			$out[] = array(
				'key'  => (string) $key,
				'name' => bundle_boss_offer_item_name( $line['data'] ), // "Classic Crew Tee (Black, L)", as every offer line says it
				'say'  => html_entity_decode( $w['say'], ENT_QUOTES, 'UTF-8' ),
				'btn'  => html_entity_decode( $w['btn'], ENT_QUOTES, 'UTF-8' ),
				'url'  => $w['url'],
			);
		}
	}
	return (array) apply_filters( 'bundle_boss_offer_block_nudges', $out );
}

// -----------------------------------------------------------------
// Assets: one small stylesheet, only where an offer shows.
// -----------------------------------------------------------------

function bundle_boss_offer_enqueue_style() {
	wp_enqueue_style( 'bundle-boss-offers', BUNDLE_BOSS_URL . 'css/offers.css', array(), bundle_boss_asset_version( 'css/offers.css' ) );
}

add_action( 'wp_enqueue_scripts', 'bundle_boss_offer_enqueue', 20 );

function bundle_boss_offer_enqueue() {
	if ( ! bundle_boss_offers_on() ) {
		return;
	}
	if ( ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) || ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() )
		|| ( function_exists( 'has_block' ) && ( has_block( 'woocommerce/cart' ) || has_block( 'woocommerce/checkout' ) ) ) ) {
		bundle_boss_offer_enqueue_style();
	}
}
