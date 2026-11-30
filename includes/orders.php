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
	$bb_bundle = wc_get_product( (int) ( $meta['bundle_id'] ?? 0 ) );
	$contents  = array();
	// A fixed price that charges answers beside it: what each answer adds
	// and the one "Option surcharges" line, worked out as the basket does
	// (bundle_boss_snap_surcharge), so the order says what was taken.
	$bb_modes     = bundle_boss_surcharge_modes( $bb_bundle );
	$bb_surcharge = 0.0;
	$bb_row_parts = array(); // each row's option words, where one of them is charged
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

		// The basket counts an answer's charge on a selection without a
		// variation (an option set's product), per unit, times its quantity.
		if ( ! $variation_id ) {
			foreach ( (array) ( $sel['options'] ?? array() ) as $bb_snap ) {
				$bb_surcharge += bundle_boss_snap_surcharge( (array) $bb_snap, $bb_modes ) * $sel_qty;
			}
		}

		if ( isset( $contents[ $key ] ) ) {
			$contents[ $key ]['qty'] += $sel_qty;
			continue;
		}

		$component = wc_get_product( $variation_id ?: $product_id );
		$parent    = $variation_id ? wc_get_product( $product_id ) : $component;
		if ( ! $component || ! $parent ) {
			continue;
		}

		$options  = '';
		$bb_asks  = array();
		$opt_fees = array();
		if ( $variation_id ) {
			$attr_parts = array();
			foreach ( $component->get_variation_attributes() as $attr_slug => $val ) {
				$tax          = str_replace( 'attribute_', '', $attr_slug );
				$term         = get_term_by( 'slug', $val, $tax );
				$attr_parts[] = $term ? $term->name : $val;
			}
			$options = implode( ' / ', $attr_parts );
		} elseif ( ! empty( $sel['options'] ) ) {
			// Slot options (Pro): the snapshot labels name the combination on
			// the pick list ("Navy / 4XL"), like a variation's attributes. An
			// answer to one of the bundle's questions is listed with its
			// question instead, and one taken once for the whole bundle gets
			// a line of its own below: it is no one item's.
			$bb_q_axes = bundle_boss_selection_question_axes( $bb_bundle, $sel, $component );
			$opt_parts = array();
			foreach ( (array) $sel['options'] as $bb_snap ) {
				$bb_snap       = (array) $bb_snap;
				$bb_snap_label = bundle_boss_unit_snapshot_words( $bb_snap );
				// A quiet gate rides the record (answers) and is never
				// printed: the positions it unlocked are.
				if ( '' === $bb_snap_label || array_key_exists( 'once', $bb_snap ) || ! empty( $bb_snap['quiet'] ) ) {
					continue;
				}
				// What this answer adds on top of the bundle's price, per item:
				// kept only where it adds something, so other orders keep
				// the shape they always had.
				$bb_snap_fee  = bundle_boss_snap_surcharge( $bb_snap, $bb_modes );
				$bb_snap_axis = sanitize_title( (string) ( $bb_snap['axis'] ?? '' ) );
				if ( isset( $bb_q_axes[ $bb_snap_axis ] ) ) {
					$bb_ask = array(
						'q'     => '' !== $bb_q_axes[ $bb_snap_axis ] ? $bb_q_axes[ $bb_snap_axis ] : (string) ( $bb_snap['group'] ?? '' ),
						'label' => $bb_snap_label,
					);
					if ( $bb_snap_fee > 0 ) {
						$bb_ask['charge'] = $bb_snap_fee;
					}
					$bb_asks[] = $bb_ask;
					continue;
				}
				$opt_parts[] = $bb_snap_label;
				if ( $bb_snap_fee > 0 ) {
					$opt_fees[ $bb_snap_label ] = $bb_snap_fee;
				}
			}
			$options = implode( ' / ', $opt_parts );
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
		// The same for the answers to the bundle's questions.
		if ( $bb_asks ) {
			$contents[ $key ]['asks'] = $bb_asks;
		}
		// What the options named above add on top of the bundle's price, per item.
		if ( ! empty( $opt_fees ) ) {
			$contents[ $key ]['option_charges'] = $opt_fees;
		}
		$bb_row_parts[ $key ] = $opt_fees ? $opt_parts : array();
		// And every answer as it was recorded, for what reads this row by
		// machine rather than by eye: a bundle split into lines of its own
		// puts them on the item's line, and a supplier's order reads from
		// them which colour and size to send. Rows only merge when their
		// answers match, so the first pick's answers are every pick's.
		if ( ! empty( $sel['options'] ) && is_array( $sel['options'] ) ) {
			$contents[ $key ]['answers'] = array_values( $sel['options'] );
		}
	}
	$contents     = array_values( $contents );
	$bb_row_parts = array_values( $bb_row_parts );

	// What each answer added, beside it, and the one line they add up to,
	// worded as the basket worded it: "+£16.35" for the three shirts' right
	// breast print, then "Option surcharges: +£27.75". The figures are kept
	// with the order (the pick list reads them, never works them out again
	// in another currency or tax setting), and only where every answer's
	// figure adds up to the line to the penny; otherwise the line alone.
	$bb_surcharge_text = '';
	if ( $bb_bundle && ( $bb_modes['on_top'] || $bb_modes['extras'] ) && $bb_surcharge > 0 ) {
		$bb_money          = function ( float $amount ) use ( $bb_bundle ): float {
			return bundle_boss_round_money( bundle_boss_price_to_display( $bb_bundle, $amount, 'cart', true ) );
		};
		$bb_surcharge_text = '+' . bundle_boss_price_text( $bb_money( $bb_surcharge ) );
		$bb_parts          = 0;
		$bb_texts          = array();
		foreach ( $contents as $bb_i => $bb_row ) {
			$bb_n = max( 1, (int) $bb_row['qty'] );
			foreach ( (array) ( $bb_row['asks'] ?? array() ) as $bb_j => $bb_ask ) {
				if ( ! empty( $bb_ask['charge'] ) ) {
					$bb_fee                           = $bb_money( (float) $bb_ask['charge'] * $bb_n );
					$bb_parts                        += bundle_boss_minor_units( $bb_fee );
					$bb_texts[ $bb_i ]['asks'][ $bb_j ] = '+' . bundle_boss_price_text( $bb_fee );
				}
			}
			foreach ( (array) ( $bb_row['option_charges'] ?? array() ) as $bb_label => $bb_unit_fee ) {
				$bb_fee                                  = $bb_money( (float) $bb_unit_fee * $bb_n );
				$bb_parts                               += bundle_boss_minor_units( $bb_fee );
				$bb_texts[ $bb_i ]['options'][ $bb_label ] = '+' . bundle_boss_price_text( $bb_fee );
			}
		}
		if ( $bb_parts === bundle_boss_minor_units( $bb_money( $bb_surcharge ) ) ) {
			foreach ( $bb_texts as $bb_i => $bb_text ) {
				foreach ( (array) ( $bb_text['asks'] ?? array() ) as $bb_j => $bb_t ) {
					$contents[ $bb_i ]['asks'][ $bb_j ]['charge_text'] = $bb_t;
				}
				if ( ! empty( $bb_text['options'] ) ) {
					$bb_shown = array();
					foreach ( (array) ( $bb_row_parts[ $bb_i ] ?? array() ) as $bb_part ) {
						$bb_shown[] = isset( $bb_text['options'][ $bb_part ] ) ? $bb_part . ' (' . $bb_text['options'][ $bb_part ] . ')' : $bb_part;
					}
					$contents[ $bb_i ]['options_shown'] = implode( ' / ', $bb_shown );
				}
			}
		}
		$item->add_meta_data( '_bundle_boss_option_surcharge', bundle_boss_round_money( $bb_surcharge ), true );
	}
	$item->add_meta_data( '_bundle_boss_contents', $contents, true );

	// ---- Human-readable lines (order details, emails) — aggregated ----
	// One "Pack size" row when a sized box set the price, a "Selected items"
	// count, then one "Item" row per pick: the quantity always said, the
	// variation joined with a dash. The old shape — a meta row per pick keyed
	// by the full product name, quantity only above one — ran together into a
	// wall on mobile, and variable picks showed no quantity at all (a live
	// shop's first orders, 2026-08-22).
	$bb_size_label = '';
	foreach ( $meta['selections'] ?? array() as $bb_sel ) {
		if ( ! empty( $bb_sel['box_size_label'] ) ) {
			$bb_size_label = (string) $bb_sel['box_size_label'];
			break;
		}
	}
	if ( '' !== $bb_size_label ) {
		$item->add_meta_data( __( 'Pack size', 'bundle-boss' ), $bb_size_label );
	}

	// One meta row PER PICK, under one repeated "Item" key. Markup inside a
	// meta value does not survive every renderer (WooCommerce's newer email
	// template strips tags from values), but separate meta rows get a line
	// each in every template: a bullet in the order page's own meta list, a
	// line in both email templates, a line in the plain-text email.
	// The count is of items, one bundle's worth: a box of two totes holds 2,
	// not the 1 product it is made of (the walk read "Selected items: 1"
	// over "T172 Tote × 2 per box").
	if ( $contents ) {
		$bb_count = 0;
		foreach ( $contents as $bb_row ) {
			$bb_count += max( 1, (int) ( $bb_row['qty'] ?? 1 ) );
		}
		$item->add_meta_data( __( 'Selected items', 'bundle-boss' ), (string) $bb_count );
	}
	// A line of several identical bundles: every count is per bundle ("× 2 per
	// box", "× 1 per box"), so the order and its emails never read as the
	// line's total. The pick list multiplies by the line's quantity itself.
	$bb_line_qty = max( 1, (int) ( $cart_item['quantity'] ?? $item->get_quantity() ) );
	$bb_per      = $bb_line_qty > 1 ? bundle_boss_bundle_noun( $bb_bundle ) : '';
	foreach ( $contents as $row ) {
		$bb_line = $row['name'];
		if ( $row['options'] ) {
			$bb_line .= ' - ' . ( $row['options_shown'] ?? $row['options'] );
		}
		$bb_line .= ' ' . bundle_boss_cart_per_bundle( '× ' . max( 1, (int) $row['qty'] ), max( 1, (int) $row['qty'] ), $bb_per, true );
		foreach ( (array) ( $row['asks'] ?? array() ) as $bb_ask ) {
			$bb_line .= ' · ' . $bb_ask['q'] . ': ' . $bb_ask['label'] . ( isset( $bb_ask['charge_text'] ) ? ' (' . $bb_ask['charge_text'] . ')' : '' );
		}
		if ( $row['sku'] ) {
			$bb_line .= ' · SKU: ' . $row['sku'];
		}
		foreach ( (array) ( $row['addons'] ?? array() ) as $bb_addon ) {
			// A "once for the set" field is stored on one unit but covers the
			// whole run, so say so — the warehouse packs from this line, and a
			// logo for all five shirts must not read as a logo for one.
			$bb_all = ( 'item' === ( $bb_addon['scope'] ?? '' ) )
				/* translators: %s: the component's name, e.g. "Polo Shirt" */
				? ' (' . sprintf( __( 'applies to every %s', 'bundle-boss' ), $row['name'] ) . ')'
				: '';
			$bb_line .= ' · ' . ( $bb_addon['label'] ?? '' ) . ': ' . ( $bb_addon['display'] ?? '' ) . $bb_all;
		}
		$item->add_meta_data( __( 'Item', 'bundle-boss' ), $bb_line );
	}

	// The one line the answers' charges add up to, as the basket said it, so
	// the order explains the price above the bundle's own (BB #160).
	if ( '' !== $bb_surcharge_text ) {
		$item->add_meta_data( __( 'Option surcharges', 'bundle-boss' ), $bb_surcharge_text );
	}

	// An answer taken once for the whole bundle (an artwork setup) is said
	// once, with the question it answers, as the basket says it: on no item.
	// Its charge rides beside it where the line took one.
	$bb_once_priced = $bb_bundle && function_exists( 'bundle_boss_set_answers_once_fee' ) && ! bundle_boss_set_answers_inside_fixed_price( $bb_bundle );
	// The customer's own one-off is charged where their answers are on top.
	$bb_once_picks = $bb_bundle && function_exists( 'bundle_boss_option_picks_on_top_active' ) && bundle_boss_option_picks_on_top_active( $bb_bundle );
	foreach ( bundle_boss_line_once_answers( $meta ) as $bb_once ) {
		$bb_once_value = $bb_once['label'];
		if ( ( $bb_once_priced || ( $bb_once_picks && empty( $bb_once['shop'] ) ) ) && $bb_once['amount'] > 0 ) {
			$bb_once_value .= ' · ' . sprintf(
				/* translators: %s: the one-off charge with its sign, e.g. +£8.00 */
				__( '%s once', 'bundle-boss' ),
				'+' . bundle_boss_price_text( bundle_boss_price_to_display( $bb_bundle, $bb_once['amount'], 'cart', true ) )
			);
		}
		$item->add_meta_data( '' !== $bb_once['heading'] ? $bb_once['heading'] : $bb_once['label'], $bb_once_value );
	}

	// The line's saving, as the cart's row said it, basis and all: "You save:
	// £5.85 by buying together", "£3.20 on 2 boxes by buying together" for a
	// line of two. Never the bare rate: "10%" beside a line where the 10% came
	// off the items only (not the names or the setup) read as 10% of the line.
	// The rate stays where no amount was said (a hidden price).
	$bundle      = $bb_bundle;
	$is_fixed    = $bundle && $bundle->is_type( 'bundle' ) && 'fixed' === $bundle->get_bundle_pricing_mode();
	$discount    = (float) ( $meta['discount'] ?? 0 );
	$bb_save_row = function_exists( 'bundle_boss_cart_line_saving_row' ) ? bundle_boss_cart_line_saving_row( (array) $cart_item ) : null;
	if ( null !== $bb_save_row && (float) $bb_save_row['bb_amount'] > 0 ) {
		$item->add_meta_data( (string) $bb_save_row['name'], (string) $bb_save_row['value'] );
	} elseif ( ! $is_fixed && $discount > 0 ) {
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
				// The answers' charges on top of a fixed price, as one stored
				// figure; the order says it in words beside it.
				'_bundle_boss_option_surcharge',
				// The component-stock tally (how many units' worth this line
				// has taken off the shelf). Written on the first stock
				// movement, after this list was first drawn up, and it
				// rendered raw on the admin order item panel until it joined:
				// bookkeeping, not something anyone reads there.
				'_bundle_boss_components_reduced',
				// A split order's component lines: which bundle they came from
				// and what was chosen for each. Bookkeeping for the supplier
				// seam and the pick list; they rendered raw on the admin order
				// panel until they joined.
				'_bundle_boss_group',
				'_bundle_boss_group_id',
				'_bundle_boss_group_key',
				'_bundle_boss_answers',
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
		// The count never breaks: in a narrow column "×" sat over "1".
		. '.bundle-boss-pick-list td:last-child, .bundle-boss-pick-list th:last-child { white-space: nowrap; }'
		. '.bundle-boss-pick-download { display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 9px; background: #e7f0fe; color: #2271b1; font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; }'
		. '.bundle-boss-pick-personalisation { display: block; margin-top: 3px; }'
		. '.bundle-boss-pick-addon { display: block; font-size: 11px; color: #1d2327; line-height: 1.5; }'
		. '.bundle-boss-pick-addon strong { color: #50575e; font-weight: 600; }'
		. '.wc-order-item-meta .display_meta th, table.display_meta th { white-space: nowrap; width: 1%; vertical-align: top; padding-right: 14px; }';
}

/**
 * The one-offs a bundle line carries (an artwork setup), for its pick list:
 * the question, and the answer with its charge as the order's rows say it
 * ("Set up new artwork · +£15.00 once"). No figure inside a fixed price that
 * includes it, where nothing was charged for it.
 *
 * @param WC_Order_Item_Product $item The order line.
 * @return array<int,array{q:string,text:string}>
 */
function bundle_boss_pick_list_once_rows( $item ): array {
	if ( ! function_exists( 'bundle_boss_line_once_answers' ) || ! is_a( $item, 'WC_Order_Item_Product' ) ) {
		return array();
	}
	$selections = $item->get_meta( '_bundle_boss_selections' );
	if ( empty( $selections ) || ! is_array( $selections ) ) {
		return array();
	}
	$bundle   = $item->get_product();
	$inside   = $bundle && function_exists( 'bundle_boss_set_answers_inside_fixed_price' ) && bundle_boss_set_answers_inside_fixed_price( $bundle );
	$picks    = $inside && function_exists( 'bundle_boss_option_picks_on_top_active' ) && bundle_boss_option_picks_on_top_active( $bundle );
	$order    = $item->get_order();
	$currency = $order ? $order->get_currency() : '';
	// The stored charge is the shop's money. An order paid in another currency
	// took it converted: printed with the order's symbol, a lira order's 8 euro
	// setup read "+₺8.00 once" where the order took ₺473,92. Its own row,
	// written at checkout as the basket said it, has the figure it took.
	$foreign  = '' !== $currency && (string) get_option( 'woocommerce_currency' ) !== $currency;
	$rows     = array();
	foreach ( bundle_boss_line_once_answers( array( 'selections' => $selections ) ) as $once ) {
		$text    = (string) $once['label'];
		$q       = '' !== $once['heading'] ? (string) $once['heading'] : (string) $once['label'];
		$charged = ! $inside || ( $picks && empty( $once['shop'] ) );
		if ( $charged && $once['amount'] > 0 ) {
			$said = $foreign ? (string) $item->get_meta( $q ) : '';
			if ( '' !== $said && 0 === strpos( $said, $text . ' · ' ) ) {
				$text = $said;
			} else {
				$text .= ' · ' . sprintf(
					/* translators: %s: the one-off charge with its sign, e.g. +£8.00 */
					__( '%s once', 'bundle-boss' ),
					// Without that row, the stored figure in the shop's own currency.
					'+' . html_entity_decode( wp_strip_all_tags( wc_price( (float) $once['amount'], array( 'currency' => $foreign ? (string) get_option( 'woocommerce_currency' ) : $currency ) ) ), ENT_QUOTES, 'UTF-8' )
				);
			}
		}
		$rows[] = array(
			'q'    => $q,
			'text' => $text,
		);
	}
	return $rows;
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

	// An empty cell stays empty, as WooCommerce leaves an item's missing SKU
	// or meta unsaid (it printed a long dash), and a column no row fills is
	// not drawn at all: three plain socks have nothing under Options.
	$bb_has_sku  = false;
	$bb_has_opts = false;
	foreach ( $contents as $row ) {
		$bb_has_sku  = $bb_has_sku || ! empty( $row['sku'] );
		$bb_has_opts = $bb_has_opts || ! empty( $row['options'] ) || ! empty( $row['downloadable'] ) || ! empty( $row['asks'] ) || ! empty( $row['addons'] );
	}
	$bb_cols = 2 + (int) $bb_has_sku + (int) $bb_has_opts;
	?>
	<table class="bundle-boss-pick-list" cellspacing="0">
		<thead>
			<tr>
				<th colspan="<?php echo esc_attr( (string) $bb_cols ); ?>"><?php esc_html_e( 'Bundle contents: pick list', 'bundle-boss' ); ?></th>
			</tr>
			<tr>
				<?php if ( $bb_has_sku ) : ?>
					<th><?php esc_html_e( 'SKU', 'bundle-boss' ); ?></th>
				<?php endif; ?>
				<th><?php esc_html_e( 'Product', 'bundle-boss' ); ?></th>
				<?php if ( $bb_has_opts ) : ?>
					<th><?php esc_html_e( 'Options', 'bundle-boss' ); ?></th>
				<?php endif; ?>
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
				<?php if ( $bb_has_sku ) : ?>
					<td><?php echo esc_html( (string) ( $row['sku'] ?? '' ) ); ?></td>
				<?php endif; ?>
				<td>
					<?php if ( $edit_id ) : ?>
						<a href="<?php echo esc_url( get_edit_post_link( $edit_id ) ); ?>"><?php echo esc_html( $row['name'] ?? '' ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $row['name'] ?? '' ); ?>
					<?php endif; ?>
				</td>
				<?php if ( $bb_has_opts ) : ?>
				<td>
					<?php echo ! empty( $row['options'] ) ? esc_html( $row['options_shown'] ?? $row['options'] ) : ''; ?>
					<?php if ( ! empty( $row['downloadable'] ) ) : ?>
						<span class="bundle-boss-pick-download"><?php esc_html_e( 'download', 'bundle-boss' ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $row['asks'] ) && is_array( $row['asks'] ) ) : ?>
						<span class="bundle-boss-pick-personalisation">
							<?php foreach ( $row['asks'] as $bb_ask ) : ?>
								<span class="bundle-boss-pick-addon"><strong><?php echo esc_html( $bb_ask['q'] ?? '' ); ?>:</strong> <?php echo esc_html( ( $bb_ask['label'] ?? '' ) . ( isset( $bb_ask['charge_text'] ) ? ' (' . $bb_ask['charge_text'] . ')' : '' ) ); ?></span>
							<?php endforeach; ?>
						</span>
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
											// In brackets, as the order's own row says it.
											/* translators: %s: the component's name, e.g. "Polo Shirt" */
											echo esc_html( '(' . sprintf( __( 'applies to every %s', 'bundle-boss' ), $row['name'] ) . ')' );
										?></span>
									<?php endif; ?>
								</span>
							<?php endforeach; ?>
						</span>
					<?php endif; ?>
				</td>
				<?php endif; ?>
				<td><strong>× <?php echo esc_html( $pick_qty ); ?></strong></td>
			</tr>
			<?php endforeach; ?>
			<?php
			// A one-off for the whole bundle (an artwork setup) is work the
			// print room does: it goes on the pick list once, with the line,
			// as the order's own rows say it (walk 4: only the rows had it).
			foreach ( bundle_boss_pick_list_once_rows( $item ) as $bb_once_row ) :
				?>
			<tr class="bundle-boss-pick-once">
				<td colspan="<?php echo esc_attr( (string) $bb_cols ); ?>"><span class="bundle-boss-pick-addon"><strong><?php echo esc_html( $bb_once_row['q'] ); ?>:</strong> <?php echo esc_html( $bb_once_row['text'] ); ?></span></td>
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
	$notes = array();

	// An itemised bundle records its components as their own native order lines,
	// which WooCommerce reduces and restores on its own. Skip our component-stock
	// move for such a line, or the same units come off the shelf twice.
	if ( $item->get_meta( '_bundle_boss_itemised' ) ) {
		return $notes;
	}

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
			? __( 'Stock reduced for bundle contents:', 'bundle-boss' )
			: __( 'Stock restored for bundle contents:', 'bundle-boss' )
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
