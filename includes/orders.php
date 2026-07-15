<?php
defined( 'ABSPATH' ) || exit;

// -----------------------------------------------------------------
// Save bundle meta to the WC order line item at checkout.
// Stores both hidden raw data and human-readable display lines.
// -----------------------------------------------------------------

add_action( 'woocommerce_checkout_create_order_line_item', 'bundle_boss_save_order_item_meta', 10, 4 );

function bundle_boss_save_order_item_meta( $item, $cart_item_key, $cart_item, $order ) {
	if ( empty( $cart_item['bundle_boss'] ) ) {
		return;
	}

	$meta = $cart_item['bundle_boss'];

	// Raw internal data (hidden from display).
	$item->add_meta_data( '_bundle_boss_bundle_name', $meta['bundle_name'] ?? '', true );
	$item->add_meta_data( '_bundle_boss_discount', $meta['discount'] ?? 0, true );
	$item->add_meta_data( '_bundle_boss_selections', $meta['selections'] ?? array(), true );

	// The two bundle-level options that carry MONEY: gift wrap and whole-order
	// personalisation both price through the bundle_boss_bundle_price seam,
	// which reads them off this array. Unsaved, a re-order rebuilt the line
	// without them and quietly charged less than the original order (their
	// human-readable lines were saved, so the loss was invisible on the order).
	if ( ! empty( $meta['gift'] ) ) {
		$item->add_meta_data( '_bundle_boss_gift', $meta['gift'], true );
	}
	if ( ! empty( $meta['order_addons'] ) ) {
		$item->add_meta_data( '_bundle_boss_order_addons', $meta['order_addons'], true );
	}

	// ---- Aggregate identical selections into pick-friendly contents ----
	// Keyed by variation_id (or product_id for simples):
	//   [ product_id, variation_id, sku, name, options, qty ]
	$contents = array();
	foreach ( $meta['selections'] ?? array() as $sel ) {
		$variation_id = (int) ( $sel['variation_id'] ?? 0 );
		$product_id   = (int) ( $sel['product_id'] ?? 0 );
		$base_key     = $variation_id ?: $product_id;
		if ( ! $base_key ) {
			continue;
		}
		// A grid selection carries a quantity; per-unit selections count as 1.
		$sel_qty = max( 1, (int) ( $sel['qty'] ?? 1 ) );
		// Per-unit personalisation (Builder) makes two same-variation units
		// distinct, so they must not aggregate. An add-on fingerprint is folded
		// into the key; the empty default (no add-ons) keeps the historical key.
		$key = $base_key . (string) apply_filters( 'bundle_boss_contents_fingerprint', '', $sel );

		if ( isset( $contents[ $key ] ) ) {
			$contents[ $key ]['qty'] += $sel_qty;
			continue;
		}

		$component = wc_get_product( $variation_id ?: $product_id );
		$parent    = $variation_id ? wc_get_product( $product_id ) : $component;
		if ( ! $component || ! $parent ) {
			continue;
		}

		$options = '';
		if ( $variation_id ) {
			$attr_parts = array();
			foreach ( $component->get_variation_attributes() as $attr_slug => $val ) {
				$tax          = str_replace( 'attribute_', '', $attr_slug );
				$term         = get_term_by( 'slug', $val, $tax );
				$attr_parts[] = $term ? $term->name : $val;
			}
			$options = implode( ' / ', $attr_parts );
		}

		$contents[ $key ] = array(
			'product_id'   => $product_id,
			'variation_id' => $variation_id,
			'sku'          => $component->get_sku() ?: $parent->get_sku(),
			'name'         => $parent->get_name(),
			'options'      => $options,
			'qty'          => $sel_qty,
			'downloadable' => $component->is_downloadable(),
		);

		// Carry per-unit personalisation onto the row for the pick list and
		// order detail. Only when present, so no-add-on orders are unchanged.
		if ( ! empty( $sel['addons'] ) ) {
			$contents[ $key ]['addons'] = $sel['addons'];
		}
	}
	$contents = array_values( $contents );
	$item->add_meta_data( '_bundle_boss_contents', $contents, true );

	// ---- Human-readable lines (order details, emails) — aggregated ----
	foreach ( $contents as $row ) {
		$value = $row['options'] ?: '';
		if ( $row['qty'] > 1 ) {
			$value .= ( $value ? ' ' : '' ) . '× ' . $row['qty'];
		}
		if ( $row['sku'] ) {
			$value .= ( $value ? ' · ' : '' ) . 'SKU: ' . $row['sku'];
		}
		foreach ( (array) ( $row['addons'] ?? array() ) as $bb_addon ) {
			// A "once for the set" field is stored on one unit but covers the
			// whole run, so say so — the warehouse packs from this line, and a
			// logo for all five shirts must not read as a logo for one.
			$bb_all = ( 'item' === ( $bb_addon['scope'] ?? '' ) )
				/* translators: %s: the component's name, e.g. "Polo Shirt" */
				? ' (' . sprintf( __( 'applies to every %s', 'bundle-boss' ), $row['name'] ) . ')'
				: '';
			$value .= ( $value ? ' · ' : '' ) . ( $bb_addon['label'] ?? '' ) . ': ' . ( $bb_addon['display'] ?? '' ) . $bb_all;
		}
		$item->add_meta_data( $row['name'], $value ?: '× 1' );
	}

	// Discount summary line (not relevant for fixed-price bundles).
	$bundle   = wc_get_product( (int) ( $meta['bundle_id'] ?? 0 ) );
	$is_fixed = $bundle && $bundle->is_type( 'bundle' ) && 'fixed' === $bundle->get_bundle_pricing_mode();
	$discount = (float) ( $meta['discount'] ?? 0 );
	if ( ! $is_fixed && $discount > 0 ) {
		$item->add_meta_data( __( 'Bundle discount', 'bundle-boss' ), $discount . '%' );
	}
}

// -----------------------------------------------------------------
// Hide internal meta keys from order item display.
// -----------------------------------------------------------------

add_filter(
	'woocommerce_hidden_order_itemmeta',
	function ( $hidden ) {
		return array_merge(
			$hidden,
			array(
				'_bundle_boss_bundle_name',
				'_bundle_boss_discount',
				'_bundle_boss_selections',
				'_bundle_boss_contents',
				'_bundle_boss_gift',
				'_bundle_boss_order_addons',
			)
		);
	}
);

// -----------------------------------------------------------------
// Admin order screen: pick list table under each bundle line item.
// Gives warehouse/fulfilment staff component SKUs and quantities
// at a glance, multiplied by the line quantity.
// -----------------------------------------------------------------

add_action( 'admin_enqueue_scripts', 'bundle_boss_pick_list_styles' );

/**
 * Enqueue the pick-list styling on the order edit screen (classic and HPOS)
 * rather than printing an inline style block.
 */
function bundle_boss_pick_list_styles() {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
		return;
	}
	wp_register_style( 'bundle-boss-pick-list', false, array(), BUNDLE_BOSS_VERSION );
	wp_enqueue_style( 'bundle-boss-pick-list' );
	wp_add_inline_style( 'bundle-boss-pick-list', bundle_boss_pick_list_css() );
}

/** Pick-list table CSS, shared by the order-screen enqueue above. */
function bundle_boss_pick_list_css(): string {
	return '.bundle-boss-pick-list { margin: 8px 0 4px; border: 1px solid #dfdfdf; border-radius: 4px; border-collapse: separate; border-spacing: 0; font-size: 12px; background: #fafafa; }'
		. '.bundle-boss-pick-list th, .bundle-boss-pick-list td { padding: 5px 10px; text-align: left; border-bottom: 1px solid #ececec; }'
		. '.bundle-boss-pick-list thead tr:first-child th { background: #f0f0f1; font-weight: 600; border-bottom: 1px solid #dfdfdf; }'
		. '.bundle-boss-pick-list thead tr:nth-child(2) th { color: #646970; font-weight: 600; text-transform: uppercase; font-size: 10px; letter-spacing: 0.04em; }'
		. '.bundle-boss-pick-list tbody tr:last-child td { border-bottom: none; }'
		. '.bundle-boss-pick-download { display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 9px; background: #e7f0fe; color: #2271b1; font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; }'
		. '.bundle-boss-pick-personalisation { display: block; margin-top: 3px; }'
		. '.bundle-boss-pick-addon { display: block; font-size: 11px; color: #1d2327; line-height: 1.5; }'
		. '.bundle-boss-pick-addon strong { color: #50575e; font-weight: 600; }'
		. '.wc-order-item-meta .display_meta th, table.display_meta th { white-space: nowrap; width: 1%; vertical-align: top; padding-right: 14px; }';
}

add_action( 'woocommerce_after_order_itemmeta', 'bundle_boss_render_admin_pick_list', 10, 3 );

function bundle_boss_render_admin_pick_list( $item_id, $item, $product ) {
	if ( ! is_admin() || ! is_a( $item, 'WC_Order_Item_Product' ) ) {
		return;
	}
	$contents = $item->get_meta( '_bundle_boss_contents' );
	if ( empty( $contents ) || ! is_array( $contents ) ) {
		return;
	}
	$line_qty = max( 1, (int) $item->get_quantity() );

	/**
	 * Fulfilment note slot above the pick list. Pro gift mode renders a gift
	 * callout here (recipient, message, wrap/receipt flags) so the warehouse note
	 * sits with the items to pick. No-op in the free build (no subscriber).
	 */
	do_action( 'bundle_boss_before_pick_list', $item );
	?>
	<table class="bundle-boss-pick-list" cellspacing="0">
		<thead>
			<tr>
				<th colspan="4"><?php esc_html_e( 'Bundle contents: pick list', 'bundle-boss' ); ?></th>
			</tr>
			<tr>
				<th><?php esc_html_e( 'SKU', 'bundle-boss' ); ?></th>
				<th><?php esc_html_e( 'Product', 'bundle-boss' ); ?></th>
				<th><?php esc_html_e( 'Options', 'bundle-boss' ); ?></th>
				<th><?php esc_html_e( 'Qty', 'bundle-boss' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			foreach ( $contents as $row ) :
				$pick_qty = (int) ( $row['qty'] ?? 1 ) * $line_qty;
				$edit_id  = (int) ( $row['product_id'] ?? 0 );
				?>
			<tr>
				<td><?php echo $row['sku'] ? esc_html( $row['sku'] ) : '&mdash;'; ?></td>
				<td>
					<?php if ( $edit_id ) : ?>
						<a href="<?php echo esc_url( get_edit_post_link( $edit_id ) ); ?>"><?php echo esc_html( $row['name'] ?? '' ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $row['name'] ?? '' ); ?>
					<?php endif; ?>
				</td>
				<td>
					<?php echo $row['options'] ? esc_html( $row['options'] ) : '&mdash;'; ?>
					<?php if ( ! empty( $row['downloadable'] ) ) : ?>
						<span class="bundle-boss-pick-download"><?php esc_html_e( 'download', 'bundle-boss' ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $row['addons'] ) && is_array( $row['addons'] ) ) : ?>
						<span class="bundle-boss-pick-personalisation">
							<?php foreach ( $row['addons'] as $bb_addon ) : ?>
								<span class="bundle-boss-pick-addon"><strong><?php echo esc_html( $bb_addon['label'] ?? '' ); ?>:</strong>
									<?php if ( ! empty( $bb_addon['url'] ) ) : ?>
										<a href="<?php echo esc_url( $bb_addon['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $bb_addon['display'] ?? '' ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $bb_addon['display'] ?? '' ); ?>
									<?php endif; ?>
									<?php if ( 'item' === ( $bb_addon['scope'] ?? '' ) ) : ?>
										<?php // Captured once for the whole run — the picker must not brand only the first one. ?>
										<span class="bundle-boss-pick-all"><?php
											/* translators: %s: the component's name, e.g. "Polo Shirt" */
											echo esc_html( sprintf( __( 'applies to every %s', 'bundle-boss' ), $row['name'] ) );
										?></span>
									<?php endif; ?>
								</span>
							<?php endforeach; ?>
						</span>
					<?php endif; ?>
				</td>
				<td><strong>× <?php echo esc_html( $pick_qty ); ?></strong></td>
			</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

// -----------------------------------------------------------------
// Reduce component variation/product stock when WC reduces stock.
// WC handles stock for the bundle product itself; we handle the
// individually selected variations inside it.
// -----------------------------------------------------------------

add_action( 'woocommerce_reduce_order_stock', 'bundle_boss_reduce_component_stock' );

function bundle_boss_reduce_component_stock( $order ) {
	bundle_boss_adjust_component_stock( $order, 'decrease' );
}

// -----------------------------------------------------------------
// Restore component stock when an order is cancelled / refunded.
// -----------------------------------------------------------------

add_action( 'woocommerce_restore_order_stock', 'bundle_boss_restore_component_stock' );

function bundle_boss_restore_component_stock( $order ) {
	bundle_boss_adjust_component_stock( $order, 'increase' );
}

// -----------------------------------------------------------------
// Restore component stock when a REFUND restocks.
//
// Refunds do not travel the path above. WooCommerce restocks a refund in
// wc_restock_refunded_items(), which never fires woocommerce_restore_order_stock
// and bails on any line whose own product is not managing stock:
//
//     if ( ! $item_stock_reduced || ! $qty_to_refund || ! $product || ! $product->managing_stock() ) {
//         continue;
//     }
//
// Our line's product is the BUNDLE, whose components manage stock rather than
// the bundle itself, so core skips it and its woocommerce_restock_refunded_item
// never fires for us either. There is no hook to catch, which is why this stayed
// invisible: every refund left the components permanently short, and the
// merchant's shelf drifted down until the shop refused to sell what it had.
// -----------------------------------------------------------------

add_action( 'woocommerce_refund_created', 'bundle_boss_restock_refunded_components', 10, 2 );

function bundle_boss_restock_refunded_components( $refund_id, $args ): void {
	// Restock unticked is the merchant saying the goods did not come back (a
	// damaged return, a goodwill refund). Inventing stock there is an oversell.
	if ( empty( $args['restock_items'] ) || empty( $args['line_items'] ) ) {
		return;
	}

	$refund = wc_get_order( $refund_id );
	$order  = $refund ? wc_get_order( $refund->get_parent_id() ) : null;
	if ( ! $order ) {
		return;
	}

	// If this order never took stock off the shelf, there is nothing to give
	// back, and handing some over would INVENT inventory the shop does not have
	// — it would then oversell it to somebody else. The per-line tally cannot
	// tell us this on its own: it is absent both for a line that predates the
	// tracking (stock WAS taken, by the old code, so a refund should restore)
	// and for one that never sold at all. WooCommerce knows the difference and
	// records it; wc_maybe_reduce_stock_levels() gates itself on this same flag.
	if ( ! $order->get_data_store()->get_stock_reduced( $order->get_id() ) ) {
		return;
	}

	$notes = array();
	foreach ( (array) $args['line_items'] as $item_id => $line ) {
		$qty  = absint( $line['qty'] ?? 0 );
		$item = $qty ? $order->get_item( (int) $item_id ) : null;
		if ( ! $item ) {
			continue;
		}
		// Never give back more than this line actually took.
		$units = min( $qty, bundle_boss_item_components_taken( $item ) );
		if ( $units > 0 ) {
			$notes = array_merge( $notes, bundle_boss_move_item_components( $item, 'increase', $units ) );
		}
	}

	bundle_boss_note_component_movement( $order, 'increase', $notes );
}

/**
 * The raw running tally on this line, or NULL when the line predates the
 * tracking entirely.
 *
 * Kept separate from bundle_boss_item_components_taken() because the two answer
 * different questions, and conflating them double-counted: the taken() fallback
 * below reports the line quantity for an untracked line, and using that as the
 * BASE of the first decrease recorded a 1-bundle sale as 2 taken.
 */
function bundle_boss_item_components_tally( $item ): ?int {
	$meta = $item->get_meta( '_bundle_boss_components_reduced' );
	if ( '' === $meta || null === $meta ) {
		return null;
	}
	return max( 0, (int) $meta );
}

/**
 * How many bundle units' worth of components this line has taken off the shelf,
 * and therefore the most that may ever be given back.
 *
 * Mirrors WooCommerce's own _reduced_stock bookkeeping. No tally means the line
 * predates this tracking, so fall back to the line quantity: an order placed
 * before the upgrade must still restore in full on cancel, exactly as it did
 * before.
 */
function bundle_boss_item_components_taken( $item ): int {
	$tally = bundle_boss_item_components_tally( $item );
	return null === $tally ? max( 1, (int) $item->get_quantity() ) : $tally;
}

/**
 * Move ONE order line's components by $units bundles, and return the note
 * fragments describing what moved.
 *
 * Split out from the whole-order walk because a refund moves a single line by a
 * PARTIAL quantity: refunding one box of three puts back one box of components,
 * not three and not none.
 */
function bundle_boss_move_item_components( $item, string $operation, int $units ): array {
	$notes      = array();
	$selections = $item->get_meta( '_bundle_boss_selections' );
	if ( $units < 1 || empty( $selections ) || ! is_array( $selections ) ) {
		return $notes;
	}

	// Aggregate: product/variation id => units needed. A grid selection
	// carries its own quantity (one entry standing for N units), so the
	// stock move must honour it — matching the cart's demand maths and the
	// "× N" the customer was shown. Per-unit selections have no qty and
	// count as a single unit each.
	$needed = array();
	foreach ( $selections as $sel ) {
		$pid = ! empty( $sel['variation_id'] ) ? (int) $sel['variation_id'] : (int) ( $sel['product_id'] ?? 0 );
		if ( $pid ) {
			$needed[ $pid ] = ( $needed[ $pid ] ?? 0 ) + $units * max( 1, (int) ( $sel['qty'] ?? 1 ) );
		}
	}

	foreach ( $needed as $pid => $qty ) {
		$product = wc_get_product( $pid );
		if ( ! $product || ! $product->managing_stock() ) {
			continue;
		}
		$from = (int) $product->get_stock_quantity();
		$new  = wc_update_product_stock( $product, $qty, $operation );
		if ( null === $new ) {
			continue;
		}
		$notes[] = $product->get_name() . ' ' . $from . '&rarr;' . (int) $new;

		// WooCommerce fires its low/out-of-stock admin notifications in
		// its own order-items path, which components never pass through:
		// a component drained purely by bundle sales would deplete
		// silently. Mirror core's thresholds so the shop owner gets the
		// same emails a direct sale would have produced.
		if ( 'decrease' === $operation ) {
			$fresh = wc_get_product( $pid );
			if ( (int) $new <= absint( get_option( 'woocommerce_no_stock_amount', 0 ) ) ) {
				do_action( 'woocommerce_no_stock', $fresh );
			} elseif ( (int) $new <= absint( wc_get_low_stock_amount( $fresh ) ) ) {
				do_action( 'woocommerce_low_stock', $fresh );
			}
		}
	}

	// Keep the running tally, so a later refund or cancel knows what is left to
	// give back and can never double-restore. A decrease counts up from the RAW
	// tally (nothing tracked yet means zero taken so far); a restore counts down
	// from what may be given back, which for a legacy line is its quantity.
	$tally = bundle_boss_item_components_tally( $item );
	$item->update_meta_data(
		'_bundle_boss_components_reduced',
		'decrease' === $operation
			? ( $tally ?? 0 ) + $units
			: max( 0, bundle_boss_item_components_taken( $item ) - $units )
	);
	$item->save();

	return $notes;
}

/**
 * One aggregated order note per adjustment, mirroring core's own "Stock levels
 * reduced" note, so the movement components make is visible on the order like
 * every other stock movement.
 */
function bundle_boss_note_component_movement( $order, string $operation, array $notes ): void {
	if ( ! $notes ) {
		return;
	}
	$order->add_order_note(
		( 'decrease' === $operation
			? __( 'Bundle component stock reduced:', 'bundle-boss' )
			: __( 'Bundle component stock restored:', 'bundle-boss' )
		) . ' ' . implode( ', ', $notes )
	);
}

/**
 * Adjust component stock for every bundle line in an order.
 * Each selection represents one unit per bundle, so the adjustment
 * is multiplied by the line quantity. Identical selections are
 * aggregated first so each product gets a single stock update.
 */
function bundle_boss_adjust_component_stock( $order, string $operation ): void {
	$notes = array();

	foreach ( $order->get_items() as $item ) {
		$units = max( 1, (int) $item->get_quantity() );
		if ( 'increase' === $operation ) {
			// Give back what this line still owes, not the whole line: a cancel
			// AFTER a partial refund must not restore the units the refund
			// already put back.
			$units = min( $units, bundle_boss_item_components_taken( $item ) );
		}
		$notes = array_merge( $notes, bundle_boss_move_item_components( $item, $operation, $units ) );
	}

	bundle_boss_note_component_movement( $order, $operation, $notes );
}
