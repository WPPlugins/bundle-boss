<?php
/**
 * The offer box: how an offer reads on the product page, under the price.
 * One renderer for the shop and for the offer editor's "Shoppers see"
 * preview (which passes a draft offer), so the two can never drift.
 *
 * Picture: the free item itself (the gift, or the product for "buy one get
 * one"), never a picture the shop uploads, so it always shows what goes into
 * the cart.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/**
 * A gift's page, knowing the offer: added there with its options, it goes in
 * free (or at the offer price) once the cart owes it. The marker is checked
 * against the cart, so it never makes anything else free.
 */
function bundle_boss_offer_gift_page( WC_Product $g, array $o ): string {
	$id = (int) ( $o['id'] ?? 0 );
	return $id ? (string) add_query_arg( 'bb_offer_gift', $id, $g->get_permalink() ) : $g->get_permalink();
}

/** A product's small picture: its own, a variation's parent's, or the placeholder. */
function bundle_boss_offer_box_thumb( ?WC_Product $p ): string {
	if ( ! $p ) {
		return '';
	}
	$img = (int) $p->get_image_id();
	if ( ! $img && $p->get_parent_id() ) {
		$parent = wc_get_product( $p->get_parent_id() );
		$img    = $parent ? (int) $parent->get_image_id() : 0;
	}
	return $img ? (string) wp_get_attachment_image_url( $img, bundle_boss_card_image_size() ) : (string) wc_placeholder_img_src( 'thumbnail' );
}

/** An amount as the shop shows prices (with or without VAT), from a catalogue price. */
function bundle_boss_offer_box_shown( WC_Product $p, float $base ): float {
	return bundle_boss_round_money( function_exists( 'bundle_boss_offer_cart_display' ) ? bundle_boss_offer_cart_display( $p, $base ) : $base );
}

/**
 * What basket lines of this product will show, added up, as [ the shop's
 * basis, the other one ]. $lines is [ [ price as entered, how many ], ... ].
 * Each line is taken as the basket takes it, VAT added or taken off the whole
 * line and then rounded: one unit's shown price, rounded and multiplied, quoted
 * two £12.99 mugs at £21.66 (2 x £10.83) where the basket shows £21.65.
 */
function bundle_boss_offer_box_lines( WC_Product $p, array $lines ): array {
	$basis = (string) get_option( 'woocommerce_tax_display_cart' );
	$out   = array( 0.0, 0.0 );
	foreach ( $lines as $line ) {
		list( $price, $qty ) = $line;
		if ( (int) $qty < 1 ) {
			continue;
		}
		$out[0] += bundle_boss_round_money( bundle_boss_offer_cart_display( $p, (float) $price, (int) $qty, $basis ) );
		$out[1] += bundle_boss_round_money( bundle_boss_offer_cart_display( $p, (float) $price, (int) $qty, 'incl' === $basis ? 'excl' : 'incl' ) );
	}
	return array( bundle_boss_round_money( $out[0] ), bundle_boss_round_money( $out[1] ) );
}

/** Whether the box writes its figures in both bases, for a VAT switch (Tax Switch for WooCommerce) to flip. */
function bundle_boss_offer_box_dual(): bool {
	return (bool) apply_filters( 'bundle_boss_offer_box_dual', function_exists( 'bundle_boss_fbt_dual' ) && bundle_boss_fbt_dual() && ! is_admin() );
}

/**
 * A box figure as markup, from bundle_boss_offer_box_lines(). Beside a VAT
 * switch both bases are written, each worked out from the lines: the switch's
 * own other basis is VAT put back on the rounded figure, a penny off the
 * basket in a shop that enters prices with VAT and shows them without (a
 * £4.35 gift read £4.36). Otherwise the plain text in the one basis shown.
 *
 * @param float[] $both [ the shop's basis, the other one ].
 */
function bundle_boss_offer_box_money( array $both ): string {
	if ( ! bundle_boss_offer_box_dual() ) {
		return esc_html( bundle_boss_price_text( (float) $both[0] ) );
	}
	return bundle_boss_price_both( (float) $both[0], (float) $both[1], 'incl' === get_option( 'woocommerce_tax_display_cart' ) );
}

/** "Until 30 Nov", "From 1 Nov", "1 Nov to 30 Nov", or ''. */
function bundle_boss_offer_box_dates( array $o ): string {
	$s = (int) $o['start'];
	$e = (int) $o['end'];
	$s = $s > time() ? $s : 0;
	// The end is stored as the midnight AFTER the last day (the offer runs all
	// of 30 Nov), so the last day is the second before it: "Until 30 Nov",
	// where the box said "Until 1 Dec".
	$e = $e > 0 ? $e - 1 : 0;
	if ( $s && $e ) {
		/* translators: 1: the first day, like "1 Nov", 2: the last day, like "30 Nov" */
		return sprintf( __( '%1$s to %2$s', 'bundle-boss' ), wp_date( 'j M', $s ), wp_date( 'j M', $e ) );
	}
	if ( $s ) {
		/* translators: %s: the first day, like "1 Nov" */
		return sprintf( __( 'Starts %s', 'bundle-boss' ), wp_date( 'j M', $s ) );
	}
	if ( $e ) {
		/* translators: %s: the last day, like "30 Nov" */
		return sprintf( __( 'Offer ends %s', 'bundle-boss' ), wp_date( 'j M', $e ) );
	}
	return '';
}

/** The price line for "buy one get one" on its own product. */
/**
 * Does a product carry options the shopper answers (a print position, a name)?
 * Their money is charged on every item, so a box must not quote the bare
 * product as the price of the deal.
 */
function bundle_boss_offer_product_has_options( WC_Product $p ): bool {
	$root = $p->get_parent_id() ? wc_get_product( $p->get_parent_id() ) : $p;
	$has  = false;
	if ( $root && function_exists( 'addon_boss_standalone_option_sets' ) && addon_boss_standalone_option_sets( $root ) ) {
		$has = true;
	} elseif ( $root && function_exists( 'addon_boss_standalone_product_fields' ) && addon_boss_standalone_product_fields( $root ) ) {
		$has = true;
	}
	/**
	 * Whether a product's offer box says options are charged on each item.
	 *
	 * @param bool       $has Whether it has options.
	 * @param WC_Product $p   The product.
	 */
	return (bool) apply_filters( 'bundle_boss_offer_product_has_options', $has, $p );
}

/**
 * Whether a product's options can add money. The box says "Options charged on
 * each item" only then: it said so on a team polo whose colour and size cost
 * nothing (offers audit #11). Another engine's options count as charging.
 */
function bundle_boss_offer_product_charges_options( WC_Product $p ): bool {
	if ( ! bundle_boss_offer_product_has_options( $p ) ) {
		return false;
	}
	$root    = $p->get_parent_id() ? wc_get_product( $p->get_parent_id() ) : $p;
	$charges = ! function_exists( 'addon_boss_standalone_option_sets' );
	if ( ! $charges && $root ) {
		foreach ( addon_boss_standalone_option_sets( $root ) as $set ) {
			// A set that is not a list of choices (a size table) sets the price itself.
			if ( 'choices' !== (string) ( $set['kind'] ?? 'choices' ) ) {
				$charges = true;
				break;
			}
			foreach ( (array) ( $set['options'] ?? array() ) as $opt ) {
				if ( is_array( $opt ) && 0.0 !== (float) ( $opt['delta'] ?? 0 ) ) {
					$charges = true;
					break 2;
				}
			}
		}
		$charges = $charges || ( function_exists( 'addon_boss_product_has_priced_extras' ) && addon_boss_product_has_priced_extras( $root ) );
	}
	/**
	 * Whether a product's options can add money (the offer box's "Options charged on each item").
	 *
	 * @param bool       $charges Whether they can.
	 * @param WC_Product $p       The product.
	 */
	return (bool) apply_filters( 'bundle_boss_offer_product_charges_options', $charges, $p );
}

function bundle_boss_offer_box_same_sub( array $o, WC_Product $vp ): string {
	$n = (int) $o['buy'] + (int) $o['get'];
	if ( ! $vp->is_type( 'variable' ) && '' !== $vp->get_price() && bundle_boss_offer_product_has_options( $vp ) ) {
		// Options change what each costs, so the box says what the deal saves.
		$base = (float) $vp->get_price();
		$full = bundle_boss_offer_box_lines( $vp, array( array( $base, (int) $o['get'] ) ) );
		$deal = bundle_boss_offer_box_lines( $vp, array( array( bundle_boss_offer_price_shown( $o, $base, $vp ), (int) $o['get'] ) ) );
		return sprintf(
			/* translators: 1: how many to add, 2: what the deal saves */
			esc_html__( 'Add %1$d, save %2$s', 'bundle-boss' ),
			$n,
			bundle_boss_offer_box_money( array( bundle_boss_round_money( $full[0] - $deal[0] ), bundle_boss_round_money( $full[1] - $deal[1] ) ) )
		);
	}
	if ( $vp->is_type( 'variable' ) || '' === $vp->get_price() ) {
		$words = bundle_boss_offer_reward_words( $o );
		return esc_html(
			1 === (int) $o['get']
				/* translators: 1: how many to add, 2: the reward, like "free" or "half price" */
				? sprintf( __( 'Add %1$d, one of them %2$s', 'bundle-boss' ), $n, $words )
				/* translators: 1: how many to add, 2: how many of them, 3: the reward, like "free" */
				: sprintf( __( 'Add %1$d, %2$d of them %3$s', 'bundle-boss' ), $n, (int) $o['get'], $words )
		);
	}
	$base = (float) $vp->get_price();
	// In the basket: the ones bought on one line, the ones the offer prices on another.
	$was = bundle_boss_offer_box_lines( $vp, array( array( $base, $n ) ) );
	$now = bundle_boss_offer_box_lines( $vp, array( array( $base, (int) $o['buy'] ), array( bundle_boss_offer_price_shown( $o, $base, $vp ), (int) $o['get'] ) ) );
	return sprintf(
		/* translators: 1: how many to add, 2: what they would cost, struck through, 3: what they cost with the offer */
		esc_html__( 'Add %1$d: %2$s %3$s', 'bundle-boss' ),
		$n,
		'<s>' . bundle_boss_offer_box_money( $was ) . '</s>',
		'<b>' . bundle_boss_offer_box_money( $now ) . '</b>'
	);
}

/** The price line for a gift: "£25.00 Free, added to your cart automatically". */
function bundle_boss_offer_box_gift_sub( array $o, WC_Product $g ): string {
	$base = (float) $g->get_price();
	$was  = bundle_boss_offer_box_lines( $g, array( array( $base, 1 ) ) );
	$now  = bundle_boss_offer_box_lines( $g, array( array( bundle_boss_offer_price_shown( $o, $base, $g ), 1 ) ) );
	$was  = '<s>' . bundle_boss_offer_box_money( $was ) . '</s>';
	$now  = '<b>' . ( $now[0] > 0 ? bundle_boss_offer_box_money( $now ) : esc_html__( 'Free', 'bundle-boss' ) ) . '</b>';
	// A gift with options of its own is chosen in the window, here or from the
	// cart (Pro, offers-gift-window__premium_only.php). "Choose its options
	// from your cart" sent the shopper to another page from the cart.
	if ( function_exists( 'bundle_boss_offer_pro_gift_asks' ) && bundle_boss_offer_pro_gift_asks( $g ) ) {
		/**
		 * The price line of a gift with options: the price struck, what it
		 * costs with the offer, and how it is chosen.
		 *
		 * @param string     $html Its line, the two figures alone.
		 * @param array      $o    The offer.
		 * @param WC_Product $g    The gift.
		 * @param string     $was  Its price, struck, as markup.
		 * @param string     $now  What it costs with the offer, as markup.
		 */
		return (string) apply_filters( 'bundle_boss_offer_box_gift_asks', $was . ' ' . $now, $o, $g, $was, $now );
	}
	$line = sprintf(
		/* translators: 1: its usual price, struck through, 2: what it costs with the offer, like "Free" */
		esc_html__( '%1$s %2$s, added to your cart automatically', 'bundle-boss' ),
		$was,
		$now
	);
	/**
	 * The price line of a gift that goes in by itself (Pro: Add options, for a
	 * gift whose options are all optional).
	 *
	 * @param string     $line Its line, as markup.
	 * @param array      $o    The offer.
	 * @param WC_Product $g    The gift.
	 */
	return (string) apply_filters( 'bundle_boss_offer_box_gift_line', $line, $o, $g );
}

/**
 * The box's parts, before markup: picture, headline, price line, gifts,
 * conditions and the details behind "Offer details".
 *
 * @param array $o      The offer (live, or a draft from the editor).
 * @param int   $viewed The product whose page it sits on (0: the offer's own).
 */
function bundle_boss_offer_box_parts( array $o, int $viewed = 0 ): array {
	$o      = array_merge( bundle_boss_offer_defaults(), $o );
	$type   = (string) $o['type'];
	$viewed = $viewed ?: (int) $o['product'];
	foreach ( (array) $o['buys'] as $b ) {
		if ( ! $viewed && 'product' === ( $b[0] ?? '' ) ) {
			$viewed = (int) $b[1];
		}
	}
	$vp       = $viewed ? wc_get_product( $viewed ) : null;
	$kinds    = array( 'other', 'abc', 'choice' );
	$gift_ids = 'choice' === $type ? array_values( array_filter( array_map( 'absint', (array) $o['gifts'] ) ) ) : ( in_array( $type, array( 'other', 'abc' ), true ) ? array_filter( array( (int) $o['gift'] ) ) : array() );
	$gifts    = array_values( array_filter( array_map( 'wc_get_product', $gift_ids ) ) );
	$sub      = '';
	$gone     = '';
	if ( 'same' === $type && $vp ) {
		$sub = bundle_boss_offer_box_same_sub( $o, $vp );
	} elseif ( 'mix' === $type ) {
		$sub = esc_html__( 'Discount applied in your cart', 'bundle-boss' );
	} elseif ( 'choice' === $type ) {
		$sub = bundle_boss_offer_gives_free( $o ) ? esc_html__( 'Choose it in your cart', 'bundle-boss' ) : esc_html__( 'Choose it in your cart, then add it', 'bundle-boss' );
	} elseif ( $gifts ) {
		$sub = bundle_boss_offer_box_gift_sub( $o, $gifts[0] );
		if ( ! $gifts[0]->is_in_stock() ) {
			/* translators: %s: the free item */
			$gone = sprintf( __( 'The %s is out of stock.', 'bundle-boss' ), bundle_boss_offer_item_name( $gifts[0] ) );
			$sub  = ''; // "goes into your cart with it" would promise what the cart cannot give
		}
	}
	$details = array();
	$opts    = $vp && bundle_boss_offer_product_charges_options( $vp );
	if ( 'same' === $type && $vp ) {
		// Returns price again what is kept (offers.php, bundle_boss_offer_return_sentences()).
		$unit = '' === $vp->get_price() ? 0.0 : (float) $vp->get_price();
		if ( $vp->is_type( 'variable' ) ) {
			// One price for every colour and size: the saving is that price's; several: said without a figure.
			$lo   = (float) $vp->get_variation_price( 'min' );
			$unit = abs( $lo - (float) $vp->get_variation_price( 'max' ) ) < 0.005 ? $lo : 0.0;
		}
		$save = $unit > 0 ? bundle_boss_round_money( bundle_boss_offer_box_shown( $vp, $unit ) - bundle_boss_offer_box_shown( $vp, bundle_boss_offer_price_shown( $o, $unit, $vp ) ) ) : 0.0;
		$details[] = $save > 0
			/* translators: %s: an amount of money */
			? sprintf( __( 'If you return an item and the rest no longer qualify for the offer, the %s saving is deducted from your refund.', 'bundle-boss' ), bundle_boss_price_text( $save ) )
			: __( 'If you return an item and the rest no longer qualify for the offer, the saving is deducted from your refund.', 'bundle-boss' );
	}

	/**
	 * What waits behind "Offer details": limits, the coupon rule, returns.
	 *
	 * @param string[] $details One plain sentence each.
	 * @param array    $o       The offer.
	 */
	$details = (array) apply_filters( 'bundle_boss_offer_box_details', $details, $o );
	// The free item and the gifts open their pages (in a new tab, so this page
	// is kept), unless the offer turns that off; the shopper's own product
	// needs no link to the page they are on. Each page knows the offer, so a
	// gift added there with its options goes in free once the cart owes it.
	$links = ! empty( $o['links'] ) && in_array( $type, $kinds, true );
	return array(
		'type'    => $type,
		'links'   => $links,
		'link'    => $links && in_array( $type, array( 'other', 'abc' ), true ) && $gifts ? bundle_boss_offer_gift_page( $gifts[0], $o ) : '',
		'name'    => $gifts ? bundle_boss_offer_item_name( $gifts[0] ) : '',
		'thumb'   => bundle_boss_offer_box_thumb( in_array( $type, $kinds, true ) ? ( $gifts[0] ?? null ) : $vp ),
		'gift'    => in_array( $type, $kinds, true ) && bundle_boss_offer_gives_free( $o ),
		'main'    => (string) apply_filters( 'bundle_boss_offer_box_main', bundle_boss_offer_label( $o ), $o ),
		'sub'     => $sub,
		'gone'    => $gone,
		'gifts'   => 'choice' === $type ? $gifts : array(),
		'cond'    => implode( ' · ', array_filter( array( bundle_boss_offer_box_dates( $o ), bundle_boss_offer_terms( $o ), $opts && in_array( $type, array( 'same', 'mix' ), true ) ? __( 'Options charged per item', 'bundle-boss' ) : '' ) ) ),
		'details' => array_values( array_filter( array_map( 'strval', $details ) ) ),
	);
}

/** The box's markup. $args: 'preview' (a draft in the editor), 'open' (details shown). */
function bundle_boss_offer_box( array $o, int $viewed = 0, array $args = array() ): string {
	$b    = bundle_boss_offer_box_parts( $o, $viewed );
	$args = array_merge( array( 'preview' => false, 'open' => false ), $args );
	$icon = $b['gift']
		? '<path d="M4 11h16v9H4zM3 7h18v4H3zM12 7v13M12 7c-2-4-6-3-5 0M12 7c2-4 6-3 5 0"/>'
		: '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.3"/>';
	// On a shop page, where the basket stands on the offer, under its price line
	// (includes/offers-front.php); js/offers-now.js asks again when the basket
	// changes without a new page. The basket's fingerprint says which basket it
	// was drawn for.
	$live = ! $args['preview'] && ! empty( $o['id'] ) && $viewed && '' === $b['gone'] && function_exists( 'bundle_boss_offer_page_progress' );
	$now  = $live ? bundle_boss_offer_page_progress( $o, $viewed ) : null;
	$cart = $live && function_exists( 'WC' ) && WC()->cart ? WC()->cart->get_cart_hash() : '';
	// Drawn for a basket, the line is that visitor's own ("2 in your cart"):
	// such a page is never one a page cache may keep for everyone. The script
	// still puts a kept page's line right for whoever it serves.
	if ( null !== $now && '' !== $cart && function_exists( 'bundle_boss_page_not_cacheable' ) ) {
		bundle_boss_page_not_cacheable();
	}
	// A page names the offer an empty basket is given, at the prices no code
	// beats (bundle_boss_offer_for_page()). Where a basket can make it another
	// (bundle_boss_offer_contested()), the box says it was drawn for no basket,
	// so the script asks for the visitor's own whenever their basket holds
	// something. Where a currency plugin runs, the box says the money it was
	// drawn in, and the script asks whenever it is not the visitor's.
	$money = $live && function_exists( 'bundle_boss_page_money_key' ) ? bundle_boss_page_money_key() : '';
	if ( '' !== $cart && $live && bundle_boss_offer_neutral_page() && bundle_boss_offer_contested( $viewed, $o ) ) {
		$cart = '';
	}
	$h    = '<div class="bb-obox' . ( $args['preview'] ? ' is-preview' : '' ) . ( '' !== $b['gone'] ? ' is-gone' : '' ) . '" data-type="' . esc_attr( $b['type'] ) . '"'
		. ( $live ? ' data-offer="' . esc_attr( (string) (int) $o['id'] ) . '" data-product="' . esc_attr( (string) $viewed ) . '" data-cart="' . esc_attr( $cart ) . '"' : '' )
		. ( '' !== $money ? ' data-bb-cur="' . esc_attr( $money ) . '"' : '' ) . '>';
	$th   = $b['thumb'] ? '<img src="' . esc_url( $b['thumb'] ) . '" alt="" loading="lazy" decoding="async">' : '';
	$mark = '<span class="bb-obox-mark" aria-hidden="true"><svg viewBox="0 0 24 24">' . $icon . '</svg></span>';
	$h   .= '' !== $b['link'] && ! $args['preview']
		? '<a class="bb-obox-th" href="' . esc_url( $b['link'] ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( $b['name'] ) . '">' . $th . $mark . '</a>'
		: '<span class="bb-obox-th">' . $th . $mark . '</span>';
	$h   .= '<div class="bb-obox-body"><div class="bb-obox-main">' . esc_html( $b['main'] ) . '</div>';
	if ( '' !== $b['sub'] ) {
		// The set's price gives way while the basket has the offer started.
		$h .= '<div class="bb-obox-sub"' . ( $now ? ' hidden' : '' ) . '>' . $b['sub'] . '</div>';
	}
	if ( $live ) {
		$h .= '<p class="bb-obox-now" aria-live="polite"' . ( $now ? '' : ' hidden' ) . '>' . bundle_boss_offer_now_html( $now ) . '</p>';
	}
	if ( $b['gifts'] ) {
		$h .= '<div class="bb-obox-gifts">';
		foreach ( array_slice( $b['gifts'], 0, 3 ) as $g ) {
			$out = ! $g->is_in_stock();
			$in  = '<img src="' . esc_url( bundle_boss_offer_box_thumb( $g ) ) . '" alt="" loading="lazy" decoding="async"><span>' . esc_html( bundle_boss_offer_item_name( $g ) ) . ( $out ? '<br>' . esc_html__( 'Sold out', 'bundle-boss' ) : '' ) . '</span>';
			$h  .= $b['links'] && ! $args['preview']
				? '<a class="bb-obox-gift' . ( $out ? ' is-out' : '' ) . '" href="' . esc_url( bundle_boss_offer_gift_page( $g, $o ) ) . '" target="_blank" rel="noopener">' . $in . '</a>'
				: '<span class="bb-obox-gift' . ( $out ? ' is-out' : '' ) . '">' . $in . '</span>';
		}
		if ( count( $b['gifts'] ) > 3 ) {
			/* translators: %d: how many more gifts there are to choose from */
			$h .= '<span class="bb-obox-gift is-more"><b>' . esc_html( sprintf( __( '+%d more', 'bundle-boss' ), count( $b['gifts'] ) - 3 ) ) . '</b></span>';
		}
		$h .= '</div>';
	}
	if ( '' !== $b['gone'] ) {
		$h .= '<p class="bb-obox-gone">' . esc_html( $b['gone'] ) . '</p>';
	}
	if ( '' !== $b['cond'] ) {
		$h .= '<p class="bb-obox-cond">' . esc_html( $b['cond'] ) . '</p>';
	}
	if ( $b['details'] ) {
		$h .= '<details class="bb-obox-more"' . ( $args['open'] ? ' open' : '' ) . '><summary>' . esc_html__( 'See details', 'bundle-boss' ) . '</summary><ul>';
		foreach ( $b['details'] as $d ) {
			$h .= '<li>' . esc_html( $d ) . '</li>';
		}
		$h .= '</ul></details>';
	}
	return $h . '</div></div>';
}
