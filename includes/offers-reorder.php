<?php
/**
 * Order again, worked out from today.
 *
 * WooCommerce's "Order again" re-adds every line of a past order at today's
 * price. Left alone it would copy an offer's free line back in as a line
 * the shopper now pays for, and drop the bought-together price, because
 * neither lives on the order the way the cart needs it.
 *
 * So the old free lines are never copied: a free unit of the same product
 * goes back on its bought line, and today's offer decides again what is free
 * (the cart splits it by itself); a gift of another product is left for
 * today's offer to add, or not. A bought-together price comes back only when
 * the pairing still exists today, at today's discount. When anything is not
 * as it was, one notice says exactly what changed.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/** Mark the lines Order again has to work out afresh. */
add_filter( 'woocommerce_order_again_cart_item_data', 'bundle_boss_reorder_item_data', 20, 3 );

function bundle_boss_reorder_item_data( $data, $item, $order ) {
	if ( ! $item instanceof WC_Order_Item_Product ) {
		return $data;
	}
	if ( $item->get_meta( '_bb_offer_gift' ) ) {
		$data['bundle_boss_reorder'] = array(
			'gift' => (int) $item->get_meta( '_bb_offer_id' ),
			'own'  => (int) $item->get_meta( '_bb_offer_own' ),
			'name' => $item->get_name(),
		);
	} elseif ( (int) $item->get_meta( '_bb_fbt_anchor' ) ) {
		$data['bundle_boss_reorder'] = array(
			'fbt'  => (int) $item->get_meta( '_bb_fbt_anchor' ),
			'name' => $item->get_name(),
		);
	}
	return $data;
}

/** The rebuilt cart, before it is loaded: free lines folded or left out, bought-together prices checked. */
add_action( 'woocommerce_ordered_again', 'bundle_boss_reorder_rebuild', 10, 3 );

function bundle_boss_reorder_rebuild( $order_id, $items, &$cart ) {
	if ( ! is_array( $cart ) ) {
		return;
	}
	// The cart page this lands on prints what Order again says, block or not.
	if ( WC()->session ) {
		WC()->session->set( 'bundle_boss_reorder_notices', 1 );
	}
	$said    = array();
	$asks    = array();
	$offered = false;
	$before  = count( $cart );

	// What is being bought again, by product and variation.
	$bought = array();
	foreach ( $cart as $key => $line ) {
		if ( empty( $line['bundle_boss_reorder']['gift'] ) ) {
			$bought[ (int) $line['product_id'] ] = true;
			if ( ! empty( $line['variation_id'] ) ) {
				$bought[ (int) $line['variation_id'] ] = true;
			}
		}
	}

	foreach ( $cart as $key => $line ) {
		$r = $line['bundle_boss_reorder'] ?? null;
		if ( ! is_array( $r ) ) {
			continue;
		}
		unset( $cart[ $key ]['bundle_boss_reorder'] );

		if ( ! empty( $r['gift'] ) ) {
			$offered = true;
			unset( $cart[ $key ] );
			$o    = bundle_boss_offer_on( (int) $r['gift'] );
			$live = $o && bundle_boss_offer_is_live( $o );
			$home = bundle_boss_reorder_bought_line( $cart, $line );
			if ( $live && null !== $home ) {
				// The same product: its free units go back on the bought line, and
				// today's offer splits them out again.
				$cart[ $home ]['quantity'] += (int) $line['quantity'];
			} elseif ( $live && ( ! empty( $r['own'] ) || 'mix' === ( $o['type'] ?? '' ) || ( 'same' === ( $o['type'] ?? '' ) && (int) $o['product'] === (int) $line['product_id'] ) ) ) {
				// The shopper's own pick the offer made free (the same product with
				// answers no bought line has, or the cheapest of a 3 for 2): it stays
				// as an item of its own, and today's offer works it out again.
				unset( $line['bundle_boss_reorder'], $line['bundle_boss_offer'] );
				$cart[ $key ] = $line;
			} elseif ( ! $live ) {
				/* translators: %s: the product that was free in the old order */
				$said[] = sprintf( __( 'The offer has ended, so the free %s is not in this cart.', 'bundle-boss' ), $r['name'] );
			}
			// A live gift of another product: today's offer adds it with its
			// product. One with options of its own it never adds by itself (the
			// options are the shopper's to choose), so the notice says so rather
			// than leaving "today's offer is applied again" over a cart without it.
			$gp = $live && null === $home ? wc_get_product( (int) $line['product_id'] ) : null;
			if ( $gp && empty( $r['own'] ) && 'mix' !== ( $o['type'] ?? '' ) && function_exists( 'bundle_boss_fbt_asks_on_its_page' ) && bundle_boss_fbt_asks_on_its_page( $gp ) ) {
				$asks[] = bundle_boss_offer_gives_free( $o )
					/* translators: %s: the free item */
					? sprintf( __( 'Your free %s: choose its options', 'bundle-boss' ), $r['name'] ) . '.'
					/* translators: %s: the item the offer gives */
					: sprintf( __( 'Your %s from the offer: choose its options', 'bundle-boss' ), $r['name'] ) . '.';
			}
			continue;
		}

		if ( ! empty( $r['fbt'] ) ) {
			$anchor = wc_get_product( (int) $r['fbt'] );
			$own    = (int) ( $line['product_id'] ?? 0 );
			$pct    = $anchor ? bundle_boss_fbt_discount( $anchor ) : 0.0;
			$paired = $anchor && ! empty( $bought[ $anchor->get_id() ] ) && in_array( $own, bundle_boss_fbt_offer_ids( $anchor ), true );
			if ( $paired && $pct > 0 ) {
				$cart[ $key ]['bundle_boss_fbt'] = array(
					'discount' => $pct,
					'anchor'   => $anchor->get_id(),
				);
			} else {
				/* translators: %s: a product that was bought together at a lower price */
				$said[] = sprintf( __( '%s is back at its original price.', 'bundle-boss' ), $r['name'] );
			}
		}
	}

	// The marks above helped make each line's key; key the lines again without them,
	// so a later add of the same item joins its line instead of starting a second.
	$std   = array( 'key', 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'data_hash' );
	$keyed = array();
	foreach ( $cart as $line ) {
		$extra = array_diff_key( $line, array_flip( $std ) );
		$id    = WC()->cart->generate_cart_id( (int) $line['product_id'], (int) ( $line['variation_id'] ?? 0 ), (array) ( $line['variation'] ?? array() ), $extra );
		if ( isset( $keyed[ $id ] ) ) {
			$keyed[ $id ]['quantity'] += (int) $line['quantity'];
			continue;
		}
		$line['key']  = $id;
		$keyed[ $id ] = $line;
	}
	$cart = $keyed;

	// Lines this folded or left out are not "unavailable": WooCommerce counts
	// the order's lines against the cart's and would say so. Take them off its count.
	bundle_boss_reorder_folded( $before - count( $cart ) );

	if ( $offered || $said ) {
		$text = sprintf(
			/* translators: %s: the old order's number */
			__( 'Rebuilt from order #%s at today\'s prices.', 'bundle-boss' ),
			wc_get_order( $order_id ) ? wc_get_order( $order_id )->get_order_number() : $order_id
		);
		if ( $offered && ! $said ) {
			$text .= ' ' . __( 'Today\'s offer is applied again.', 'bundle-boss' );
		}
		if ( $said || $asks ) {
			$text .= ' ' . implode( ' ', array_merge( $said, array_unique( $asks ) ) );
		}
		wc_add_notice( esc_html( $text ), 'notice' );
	}
}

/**
 * The Cart block prints no session notices, so after Order again neither
 * WooCommerce's "filled with the items from your previous order" nor what
 * changed since showed on a shop whose cart page is the block; the classic
 * cart prints them as it always has. The block gets them the way
 * WooCommerce's own Store Notices block prints them, once, after Order again
 * only, so nothing else on a block cart changes.
 */
add_filter( 'render_block_woocommerce/cart', 'bundle_boss_reorder_block_notices' );

function bundle_boss_reorder_block_notices( $html ) {
	if ( ! function_exists( 'WC' ) || ! WC()->session || ! WC()->session->get( 'bundle_boss_reorder_notices' ) ) {
		return $html;
	}
	WC()->session->set( 'bundle_boss_reorder_notices', null );
	ob_start();
	woocommerce_output_all_notices();
	$notices = (string) ob_get_clean();
	return '' === trim( $notices ) ? $html : '<div class="wc-block-store-notices woocommerce">' . wc_kses_notice( $notices ) . '</div>' . $html;
}

// A classic cart prints them itself: the mark goes there, so a block cart
// seen later never prints notices that were not about Order again.
add_action( 'woocommerce_before_cart', 'bundle_boss_reorder_classic_seen' );

function bundle_boss_reorder_classic_seen() {
	// Only when it is there: a write marks the session to be saved.
	if ( function_exists( 'WC' ) && WC()->session && WC()->session->get( 'bundle_boss_reorder_notices' ) ) {
		WC()->session->set( 'bundle_boss_reorder_notices', null );
	}
}

/** The key of the rebuilt line that buys the same item as a free line, or null. */
function bundle_boss_reorder_bought_line( array $cart, array $gift ): ?string {
	// The same item means the same answers too: a free tee printed "SAM" goes
	// back on the bought tee printed "SAM", never on a plain one.
	$want = bundle_boss_reorder_answers( $gift );
	foreach ( $cart as $key => $line ) {
		if ( (int) $line['product_id'] === (int) $gift['product_id']
			&& (int) ( $line['variation_id'] ?? 0 ) === (int) ( $gift['variation_id'] ?? 0 )
			&& empty( $line['bundle_boss_reorder']['gift'] )
			&& empty( $line['bundle_boss_offer'] )
			&& bundle_boss_reorder_answers( $line ) === $want ) {
			return (string) $key;
		}
	}
	return null;
}

/** A line's option answers, comparable between two lines (empty for a plain line). */
function bundle_boss_reorder_answers( array $line ): string {
	$x = $line;
	unset( $x['bundle_boss_reorder'], $x['bundle_boss_offer'] );
	$e = bundle_boss_offer_line_extras( $x );
	if ( null === $e ) {
		$std = array( 'key', 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'data_hash', 'line_tax_data', 'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_tax' );
		$e   = array_diff_key( $x, array_flip( $std ) );
	}
	ksort( $e );
	return (string) wp_json_encode( $e );
}

/** Remember which product a bought-together line came with, so Order again can check the pairing. */
add_action( 'woocommerce_checkout_create_order_line_item', 'bundle_boss_reorder_fbt_meta', 10, 3 );

function bundle_boss_reorder_fbt_meta( $item, $key, $values ) {
	$anchor = (int) ( $values['bundle_boss_fbt']['anchor'] ?? 0 );
	if ( $anchor ) {
		$item->add_meta_data( '_bb_fbt_anchor', $anchor, true );
	}
}

add_filter( 'woocommerce_hidden_order_itemmeta', 'bundle_boss_reorder_hidden_meta' );

function bundle_boss_reorder_hidden_meta( $keys ) {
	$keys[] = '_bb_fbt_anchor';
	return $keys;
}

/** How many of the old order's lines Order again folded or left out on purpose (set once, read once). */
function bundle_boss_reorder_folded( ?int $set = null ): int {
	static $n = 0;
	if ( null !== $set ) {
		$n = max( 0, $set );
	}
	return $n;
}

add_filter( 'woocommerce_add_error', 'bundle_boss_reorder_unavailable_count' );

/** WooCommerce's "N items ... unavailable", less the lines folded on purpose; none left, no notice. */
function bundle_boss_reorder_unavailable_count( $message ) {
	$folded = bundle_boss_reorder_folded();
	if ( ! $folded || ! is_string( $message ) ) {
		return $message;
	}
	$say = static function ( int $n ): string {
		/* translators: %d item count */
		return sprintf( _n( '%d item from your previous order is currently unavailable and could not be added to your cart.', '%d items from your previous order are currently unavailable and could not be added to your cart.', $n, 'woocommerce' ), $n ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own sentence, matched to correct its count.
	};
	for ( $n = 1; $n <= 500; $n++ ) {
		if ( $say( $n ) === $message ) {
			bundle_boss_reorder_folded( 0 );
			$left = $n - $folded;
			return $left > 0 ? $say( $left ) : '';
		}
	}
	return $message;
}
