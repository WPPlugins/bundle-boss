<?php
/**
 * Itemise on the order (free since 6.8.5; Pro-only before).
 *
 * Optionally records a bundle on the order as one native, individually priced
 * AND taxed line per component, instead of a single bundle line. Built for ERP
 * and stock integrations that read native product lines from the WooCommerce
 * REST API and cannot map a single bundle line to its parts.
 *
 * Opt-in per bundle (`_bundle_boss_itemise_order` = yes). Default OFF leaves the
 * order exactly as it has always been: one bundle line. When ON, the split is
 * revenue- and tax-neutral to the penny, the component lines carry a group
 * marker, and the original line stays as a zero-value grouping row so existing
 * readers of `_bundle_boss_contents` (pick list, re-order, downloads) keep
 * working during checkout; once the order is built, that emptied row is removed
 * (bundle_boss_finalise_itemised_order), leaving native product lines only. Component
 * stock is reduced once, natively, by the new lines (the grouping row is flagged so
 * our own component-stock move skips it).
 *
 * Free in every build since 6.8.5: a shop whose order system matches each line to a
 * product (by its EAN) could not take a bundle order at all without it, so it is not
 * an extra. Until 6.8.5 it was a Pro-only module under includes/builder/.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/**
 * Can this build offer the itemise choice at all? Always, since 6.8.5: the
 * splitter ships in every build, free included, and asks no licence. The editor
 * still asks this by name, so a build without the module (none today) would
 * simply not offer the choice.
 */
function bundle_boss_itemise_available(): bool {
	return true;
}

/**
 * Is this bundle set to itemise its components on the order?
 *
 * @param mixed $bundle A product (expected: the bundle).
 */
function bundle_boss_bundle_itemises_order( $bundle ): bool {
	if ( ! $bundle instanceof WC_Product ) {
		return false;
	}
	return 'yes' === $bundle->get_meta( '_bundle_boss_itemise_order' );
}

/**
 * Split an amount across weights in whole cents, summing EXACTLY to the amount
 * (largest-remainder apportionment). No penny is ever lost or invented, so the
 * component lines always reconcile to what the bundle line charged.
 *
 * @param float   $amount  Amount to split (e.g. 45.00). May be 0.
 * @param float[] $weights One non-negative weight per bucket.
 * @return float[] Per-bucket amounts, in bucket order, summing to $amount.
 */
function bundle_boss_distribute_amount( float $amount, array $weights ): array {
	$n = count( $weights );
	if ( 0 === $n ) {
		return array();
	}
	$cents   = (int) round( $amount * 100 );
	$weights = array_values( $weights );
	$total_w = array_sum( $weights );
	if ( $total_w <= 0 ) {
		$weights = array_fill( 0, $n, 1.0 );
		$total_w = (float) $n;
	}

	$floored   = array();
	$frac      = array();
	$allocated = 0;
	foreach ( $weights as $i => $w ) {
		$exact       = $cents * ( $w / $total_w );
		$floored[ $i ] = (int) floor( $exact );
		$frac[ $i ]    = $exact - floor( $exact );
		$allocated    += $floored[ $i ];
	}
	// Hand the leftover cents to the largest fractional parts, stable by index.
	$remainder = $cents - $allocated;
	$order     = array_keys( $frac );
	usort(
		$order,
		static function ( $a, $b ) use ( $frac ) {
			return ( $frac[ $b ] <=> $frac[ $a ] ) ?: ( $a <=> $b );
		}
	);
	foreach ( $order as $i ) {
		if ( $remainder <= 0 ) {
			break;
		}
		$floored[ $i ]++;
		$remainder--;
	}

	$out = array();
	foreach ( $weights as $i => $w ) {
		$out[ $i ] = (float) ( $floored[ $i ] / 100 );
	}
	return $out;
}

/**
 * Turn a bundle order line into native component lines at checkout. Runs at
 * priority 20, after the component snapshot is written (priority 10), reading it
 * back. Fires for classic and Store API checkout alike.
 *
 * @param WC_Order_Item_Product $item          The bundle line being created.
 * @param string                $cart_item_key Cart item key.
 * @param array                 $cart_item     Cart item data (authoritative money).
 * @param WC_Order              $order         The order being built.
 */
add_action( 'woocommerce_checkout_create_order_line_item', 'bundle_boss_itemise_order_line', 20, 4 );

function bundle_boss_itemise_order_line( $item, $cart_item_key, $cart_item, $order ): void {
	if ( empty( $cart_item['bundle_boss'] ) || ! ( $item instanceof WC_Order_Item_Product ) ) {
		return;
	}
	$bundle_id = (int) ( $cart_item['bundle_boss']['bundle_id'] ?? 0 );
	$bundle    = $bundle_id ? wc_get_product( $bundle_id ) : null;
	if ( ! $bundle || ! bundle_boss_bundle_itemises_order( $bundle ) ) {
		return;
	}

	$contents = $item->get_meta( '_bundle_boss_contents' );
	if ( empty( $contents ) || ! is_array( $contents ) ) {
		return;
	}

	// Resolve every component to a live product. If ANY is missing, bail and
	// leave the bundle line whole rather than emit a partial, unbalanced split.
	$rows = array();
	foreach ( $contents as $c ) {
		$pid = (int) ( ( $c['variation_id'] ?? 0 ) ?: ( $c['product_id'] ?? 0 ) );
		$p   = $pid ? wc_get_product( $pid ) : null;
		if ( ! $p ) {
			return;
		}
		$qty    = max( 1, (int) ( $c['qty'] ?? 1 ) );
		$rows[] = array(
			'product' => $p,
			'qty'     => $qty,
			'weight'  => max( 0.0, (float) wc_get_price_to_display( $p, array( 'price' => $p->get_price(), 'qty' => 1 ) ) ) * $qty,
			'answers' => array_values( array_filter( (array) ( $c['answers'] ?? array() ), 'is_array' ) ),
			'addons'  => array_values( array_filter( (array) ( $c['addons'] ?? array() ), 'is_array' ) ),
		);
	}

	$weights = array_map( static function ( $r ) { return $r['weight']; }, $rows );

	// Authoritative money comes from the CART line, which is fully calculated by
	// now (and set the same way for classic and block checkout).
	$sub_share = bundle_boss_distribute_amount( (float) ( $cart_item['line_subtotal'] ?? 0 ), $weights );
	$tot_share = bundle_boss_distribute_amount( (float) ( $cart_item['line_total'] ?? 0 ), $weights );

	$tax_data        = (array) ( $cart_item['line_tax_data'] ?? array() );
	$tax_total_share = array();
	$tax_sub_share   = array();
	foreach ( (array) ( $tax_data['total'] ?? array() ) as $rid => $amt ) {
		$tax_total_share[ $rid ] = bundle_boss_distribute_amount( (float) $amt, $weights );
	}
	foreach ( (array) ( $tax_data['subtotal'] ?? array() ) as $rid => $amt ) {
		$tax_sub_share[ $rid ] = bundle_boss_distribute_amount( (float) $amt, $weights );
	}

	$group_name = $item->get_name();
	$group_key  = wp_generate_uuid4();
	$tax_class  = $item->get_tax_class();
	// A bundle bought in quantity (one line, qty N) means N of each component; the
	// distributed price already covers the whole line, so only the qty scales.
	$bundle_qty = max( 1, (int) $item->get_quantity() );

	foreach ( $rows as $i => $r ) {
		$line = new WC_Order_Item_Product();
		$line->set_product( $r['product'] );
		$line->set_quantity( $r['qty'] * $bundle_qty );
		$line->set_subtotal( $sub_share[ $i ] );
		$line->set_total( $tot_share[ $i ] );
		$line->set_tax_class( $tax_class );

		$line_taxes = array( 'total' => array(), 'subtotal' => array() );
		foreach ( $tax_total_share as $rid => $shares ) {
			$line_taxes['total'][ $rid ] = $shares[ $i ];
		}
		foreach ( $tax_sub_share as $rid => $shares ) {
			$line_taxes['subtotal'][ $rid ] = $shares[ $i ];
		}
		$line->set_taxes( $line_taxes );

		$line->add_meta_data( '_bundle_boss_group', $group_name, true );
		$line->add_meta_data( '_bundle_boss_group_id', $bundle_id, true );
		$line->add_meta_data( '_bundle_boss_group_key', $group_key, true );

		// What was chosen for this item travels with it. The bundle line that
		// said "Colour: Charcoal, Size: L" is removed once the order is built,
		// so without these a split order named the gilet and nothing else: the
		// packer could not tell which size to pick, and a supplier's order could
		// not tell which code to send. Raw for machines, one row each for people.
		if ( $r['answers'] ) {
			$line->add_meta_data( '_bundle_boss_answers', $r['answers'], true );
			foreach ( $r['answers'] as $answer ) {
				$asked = (string) ( $answer['group'] ?? '' );
				$given = (string) ( $answer['label'] ?? '' );
				if ( '' !== $asked && '' !== $given ) {
					$line->add_meta_data( $asked, $given );
				}
			}
		}
		foreach ( $r['addons'] as $addon ) {
			$asked = (string) ( $addon['label'] ?? '' );
			$given = (string) ( $addon['display'] ?? '' );
			if ( '' !== $asked && '' !== $given ) {
				$line->add_meta_data( $asked, $given );
			}
		}

		$order->add_item( $line );
	}

	// Zero the bundle line so the order total during checkout is the component
	// lines alone (never doubled), and flag it. The finalise pass removes it once
	// the order is built, leaving a plain native product order that WooCommerce
	// reduces, refunds and re-orders on its own. Each component keeps
	// _bundle_boss_group, so the bundle identity is not lost.
	$item->set_subtotal( 0 );
	$item->set_total( 0 );
	$item->set_taxes( array( 'total' => array(), 'subtotal' => array() ) );
	$item->add_meta_data( '_bundle_boss_itemised', 1, true );
}

/**
 * Finalise an itemised order after checkout: restore penny-exact tax, then remove
 * the emptied bundle line so the order is a plain native product order.
 *
 * WooCommerce recomputes each line's tax independently and rounds per line, so a
 * split that does not divide cleanly can sum to a penny less than the group's net
 * taxed as one amount (what the single bundle line charged). This runs once after
 * the order is created (classic and block checkout): per itemised group it nudges
 * any residual onto the largest component line, then drops the zero-value bundle
 * line so WooCommerce reduces, refunds and re-orders the native component lines
 * itself, with no special-casing.
 *
 * @param int|WC_Order $order Order id (classic) or object (Store API).
 */
add_action( 'woocommerce_checkout_order_processed', 'bundle_boss_finalise_itemised_order', 20 );
add_action( 'woocommerce_store_api_checkout_order_processed', 'bundle_boss_finalise_itemised_order', 20 );

function bundle_boss_finalise_itemised_order( $order ): void {
	$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
	if ( ! $order ) {
		return;
	}

	// Gather each split's component lines (by shared key) and the emptied bundle
	// grouping lines to remove.
	$groups     = array();
	$containers = array();
	foreach ( $order->get_items() as $item_id => $item ) {
		$gk = (string) $item->get_meta( '_bundle_boss_group_key' );
		if ( '' !== $gk ) {
			$groups[ $gk ][] = $item;
		}
		if ( $item->get_meta( '_bundle_boss_itemised' ) ) {
			$containers[] = (int) $item_id;
		}
	}
	if ( empty( $groups ) ) {
		return;
	}

	$changed = false;
	foreach ( $groups as $lines ) {
		// The group's net, and the tax rates WooCommerce applied to it.
		$group_net = 0.0;
		$rate_ids  = array();
		foreach ( $lines as $line ) {
			$group_net += (float) $line->get_total();
			foreach ( (array) ( $line->get_taxes()['total'] ?? array() ) as $rid => $amt ) {
				$rate_ids[ (int) $rid ] = true;
			}
		}
		// The largest-total line absorbs any residual (least proportional impact).
		usort( $lines, static function ( $a, $b ) { return (float) $b->get_total() <=> (float) $a->get_total(); } );
		$anchor = $lines[0];

		foreach ( array_keys( $rate_ids ) as $rid ) {
			// The group's net taxed as ONE amount is what the single bundle line
			// was charged; the per-line recompute can differ by a rounding penny.
			$pct    = (float) WC_Tax::get_rate_percent_value( $rid );
			$target = wc_round_tax_total( $group_net * $pct / 100 );
			// WooCommerce totals the order tax by rounding EACH line first, so the
			// residual must be measured against the per-line-rounded sum, not the raw.
			$current = 0.0;
			foreach ( $lines as $line ) {
				$current += round( (float) ( $line->get_taxes()['total'][ $rid ] ?? 0 ), 2 );
			}
			$residual = round( $target - $current, 2 );
			if ( abs( $residual ) >= 0.01 ) {
				$t                     = $anchor->get_taxes();
				$t['total'][ $rid ]    = round( round( (float) ( $t['total'][ $rid ] ?? 0 ), 2 ) + $residual, 2 );
				$t['subtotal'][ $rid ] = round( round( (float) ( $t['subtotal'][ $rid ] ?? 0 ), 2 ) + $residual, 2 );
				$anchor->set_taxes( $t );
				$anchor->save();
				$changed = true;
			}
		}
	}

	// Drop the emptied bundle grouping lines, leaving native product lines only.
	foreach ( $containers as $cid ) {
		$order->remove_item( $cid );
		$changed = true;
	}

	if ( $changed ) {
		// Aggregate the line taxes into the order totals WITHOUT recomputing them
		// per line (which is what dropped the penny in the first place).
		$order->update_taxes();
		$order->calculate_totals( false );
		$order->save();
	}
}
