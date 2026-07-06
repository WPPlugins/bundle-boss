<?php
/**
 * Bundle export / import — a portable JSON snapshot of bundle
 * configuration (items, choice pools, rules, pricing, promotions).
 *
 * Products and terms are referenced by id + sku/slug + name so an
 * export survives the trip to another site, where IDs differ: import
 * resolves each reference by SKU first, then slug, then id (id only
 * when the name still matches — a bare id on a different site is a
 * different product). Anything unresolved is dropped and reported,
 * never guessed.
 *
 * Images are deliberately out of scope (site-specific attachments);
 * the import report says so where it matters.
 */

defined( 'ABSPATH' ) || exit;

const BUNDLE_BOSS_EXPORT_FORMAT  = 'bundle-boss-export';
const BUNDLE_BOSS_EXPORT_VERSION = 1;

// -----------------------------------------------------------------
// Export
// -----------------------------------------------------------------

/** Portable reference for a product. */
function bundle_boss_export_product_ref( int $product_id ): ?array {
	$p = $product_id ? wc_get_product( $product_id ) : null;
	if ( ! $p ) {
		return null;
	}
	return array(
		'id'   => $p->get_id(),
		'sku'  => $p->get_sku(),
		'slug' => $p->get_slug(),
		'name' => $p->get_name(),
	);
}

/** Portable reference for a term. */
function bundle_boss_export_term_ref( string $taxonomy, int $term_id ): ?array {
	$term = $term_id ? get_term( $term_id, $taxonomy ) : null;
	if ( ! $term || is_wp_error( $term ) ) {
		return null;
	}
	return array(
		'tax'  => $taxonomy,
		'slug' => $term->slug,
		'name' => $term->name,
	);
}

/** One bundle as a portable array. */
function bundle_boss_export_bundle( Bundle_Boss_Product_Bundle $bundle ): array {
	$items = array();
	foreach ( $bundle->get_bundle_items() as $item ) {
		$row = array(
			'source'             => ( $item['source'] ?? 'fixed' ),
			'quantity'           => (int) ( $item['quantity'] ?? 1 ),
			'min_quantity'       => (int) ( $item['min_quantity'] ?? 1 ),
			'max_quantity'       => (int) ( $item['max_quantity'] ?? 1 ),
			'optional'           => ! empty( $item['optional'] ),
			'allowed_attributes' => $item['allowed_attributes'] ?? array(),
			'variation_display'  => $item['variation_display'] ?? 'pills',
			'product'            => bundle_boss_export_product_ref( (int) ( $item['product_id'] ?? 0 ) ),
		);
		if ( ( $item['source'] ?? '' ) === 'choice' ) {
			$row['slot_label']      = (string) ( $item['slot_label'] ?? '' );
			$row['choice_discount'] = (float) ( $item['choice_discount'] ?? 0 );
			$row['choice_products'] = array_values(
				array_filter(
					array_map(
						'bundle_boss_export_product_ref',
						array_map( 'intval', $item['choice_product_ids'] ?? array() )
					)
				)
			);
			$row['choice_category'] = bundle_boss_export_term_ref( 'product_cat', (int) ( $item['choice_category'] ?? 0 ) );
			// Note: slot_image_id stays local (attachment IDs don't travel;
			// the import page already documents that images aren't exported).
			$row['slot_hide_image'] = ! empty( $item['slot_hide_image'] );
			$row['slot_hero']       = ! empty( $item['slot_hero'] );
		}
		$items[] = $row;
	}

	$rules = array();
	if ( function_exists( 'bundle_boss_builder_get_rules' ) ) {
		foreach ( bundle_boss_builder_get_rules( $bundle ) as $rule ) {
			$out = array(
				'source_item' => (int) $rule['source_item'],
				'source_term' => bundle_boss_export_term_ref( $rule['source_tax'], (int) $rule['source_term'] ),
				'action'      => $rule['action'],
				'target_item' => (int) $rule['target_item'],
			);
			if ( 'limit' === $rule['action'] ) {
				$out['target_max'] = (int) $rule['target_max'];
			} else {
				$out['target_term'] = bundle_boss_export_term_ref( $rule['target_tax'], (int) $rule['target_term'] );
				$out['mode']        = $rule['mode'];
			}
			$rules[] = $out;
		}
	}

	return array(
		'name'              => $bundle->get_name(),
		'slug'              => $bundle->get_slug(),
		'status'            => $bundle->get_status(),
		'description'       => $bundle->get_description(),
		'short_description' => $bundle->get_short_description(),
		'settings'          => array(
			'layout'          => $bundle->get_bundle_layout(),
			'unit_layout'     => $bundle->get_bundle_unit_layout(),
			'pricing_mode'    => $bundle->get_bundle_pricing_mode(),
			'discount'        => $bundle->get_bundle_discount(),
			'discount_amount' => $bundle->get_bundle_discount_amount(),
			'fixed_price'     => $bundle->get_bundle_fixed_price(),
			'price_tiers'  => $bundle->get_bundle_price_tiers(),
			'weight_mode'  => $bundle->get_bundle_weight_mode(),
			'sale_start'   => (string) $bundle->get_meta( '_bundle_sale_start' ),
			'sale_end'     => (string) $bundle->get_meta( '_bundle_sale_end' ),
			'manage_stock' => $bundle->managing_stock(),
			'stock'        => $bundle->managing_stock() ? (int) $bundle->get_stock_quantity() : null,
			'low_stock'    => $bundle->get_low_stock_amount() !== '' ? (int) $bundle->get_low_stock_amount() : null,
		),
		'items'             => $items,
		'rules'             => $rules,
		'related'           => array_values(
			array_filter(
				array_map(
					'bundle_boss_export_product_ref',
					array_map( 'absint', (array) $bundle->get_meta( '_bundle_related_ids' ) )
				)
			)
		),
	);
}

/** Every bundle on the site as one export document. */
function bundle_boss_export_all(): array {
	$bundles = wc_get_products(
		array(
			'type'   => 'bundle',
			'status' => array( 'publish', 'draft', 'private' ),
			'limit'  => -1,
		)
	);

	return array(
		'format'         => BUNDLE_BOSS_EXPORT_FORMAT,
		'version'        => BUNDLE_BOSS_EXPORT_VERSION,
		'plugin_version' => BUNDLE_BOSS_VERSION,
		'exported_at'    => gmdate( 'c' ),
		'site'           => home_url(),
		'bundles'        => array_map( 'bundle_boss_export_bundle', $bundles ),
	);
}

// -----------------------------------------------------------------
// Import
// -----------------------------------------------------------------

/**
 * Resolve a portable product reference on THIS site.
 * SKU → slug → id-with-matching-name. Null when nothing matches.
 */
function bundle_boss_resolve_product_ref( $ref ): ?int {
	if ( ! is_array( $ref ) ) {
		return null;
	}
	if ( ! empty( $ref['sku'] ) ) {
		$id = wc_get_product_id_by_sku( (string) $ref['sku'] );
		if ( $id ) {
			return $id;
		}
	}
	if ( ! empty( $ref['slug'] ) ) {
		$post = get_page_by_path( sanitize_title( $ref['slug'] ), OBJECT, 'product' );
		if ( $post ) {
			return (int) $post->ID;
		}
	}
	if ( ! empty( $ref['id'] ) ) {
		$p = wc_get_product( (int) $ref['id'] );
		if ( $p && ! empty( $ref['name'] ) && $p->get_name() === $ref['name'] ) {
			return $p->get_id();
		}
	}
	return null;
}

/**
 * Resolve a portable term reference. product_tag / product_cat terms
 * are created when missing (they're cheap labels); pa_* attribute
 * terms are never created (they need attribute infrastructure).
 *
 * @return array{id:int, created:bool}|null
 */
function bundle_boss_resolve_term_ref( $ref ): ?array {
	if ( ! is_array( $ref ) || empty( $ref['tax'] ) || empty( $ref['slug'] ) || ! taxonomy_exists( $ref['tax'] ) ) {
		return null;
	}
	$term = get_term_by( 'slug', (string) $ref['slug'], (string) $ref['tax'] );
	if ( $term ) {
		return array(
			'id'      => (int) $term->term_id,
			'created' => false,
		);
	}
	if ( in_array( $ref['tax'], array( 'product_tag', 'product_cat' ), true ) ) {
		$created = wp_insert_term( (string) ( $ref['name'] ?: $ref['slug'] ), (string) $ref['tax'], array( 'slug' => (string) $ref['slug'] ) );
		if ( ! is_wp_error( $created ) ) {
			return array(
				'id'      => (int) $created['term_id'],
				'created' => true,
			);
		}
	}
	return null;
}

/**
 * Import one exported bundle. Matches an existing bundle by slug and
 * updates it; otherwise creates a new one. Returns a per-bundle report.
 */
function bundle_boss_import_bundle( array $data ): array {
	$slug     = sanitize_title( $data['slug'] ?? '' );
	$existing = $slug ? get_page_by_path( $slug, OBJECT, 'product' ) : null;

	if ( $existing ) {
		$bundle = wc_get_product( $existing->ID );
		if ( ! $bundle || ! $bundle->is_type( 'bundle' ) ) {
			return array(
				'name'   => $data['name'] ?? $slug,
				'result' => 'skipped',
				'notes'  => array( __( 'A non-bundle product already uses this slug.', 'bundle-boss' ) ),
			);
		}
		$result = 'updated';
	} else {
		$bundle = new Bundle_Boss_Product_Bundle();
		$result = 'created';
	}

	$bundle->set_name( sanitize_text_field( $data['name'] ?? $slug ) );
	if ( $slug ) {
		$bundle->set_slug( $slug );
	}
	$status = in_array( ( $data['status'] ?? 'draft' ), array( 'publish', 'draft', 'private' ), true ) ? $data['status'] : 'draft';
	$bundle->set_status( $status );
	$bundle->set_description( wp_kses_post( $data['description'] ?? '' ) );
	$bundle->set_short_description( wp_kses_post( $data['short_description'] ?? '' ) );

	// ---- Items --------------------------------------------------
	$items      = array();
	$item_notes = array();
	foreach ( (array) ( $data['items'] ?? array() ) as $i => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$is_choice = ( $row['source'] ?? '' ) === 'choice';
		$min       = max( 1, (int) ( $row['min_quantity'] ?? 1 ) );
		$max       = max( 0, (int) ( $row['max_quantity'] ?? 1 ) );

		$allowed = array();
		foreach ( (array) ( $row['allowed_attributes'] ?? array() ) as $attr => $vals ) {
			$allowed[ sanitize_title( $attr ) ] = array_map( 'sanitize_title', (array) $vals );
		}

		$item = array(
			'product_id'         => 0,
			'quantity'           => $min,
			'min_quantity'       => $min,
			'max_quantity'       => 0 === $max ? 0 : max( $min, $max ),
			'optional'           => ! empty( $row['optional'] ),
			'allowed_attributes' => $allowed,
			'variation_display'  => ( ( $row['variation_display'] ?? '' ) === 'dropdown' ) ? 'dropdown' : 'pills',
		);

		if ( $is_choice ) {
			$pool = array();
			foreach ( (array) ( $row['choice_products'] ?? array() ) as $ref ) {
				$pid = bundle_boss_resolve_product_ref( $ref );
				if ( $pid ) {
					$pool[] = $pid;
				} else {
					$item_notes[] = sprintf(
						/* translators: 1: product name, 2: slot label */
						__( 'Pool product "%1$s" not found on this site, so it was dropped from "%2$s".', 'bundle-boss' ),
						$ref['name'] ?? '?',
						/* translators: %d: item position */
						( $row['slot_label'] ?? '' ) ?: sprintf( __( 'Slot %d', 'bundle-boss' ), $i + 1 )
					);
				}
			}
			$category = 0;
			if ( ! empty( $row['choice_category'] ) ) {
				$resolved = bundle_boss_resolve_term_ref( $row['choice_category'] );
				if ( $resolved ) {
					$category = $resolved['id'];
				} else {
					$item_notes[] = sprintf(
						/* translators: %s: category name */
						__( 'Category "%s" could not be resolved for a choice slot.', 'bundle-boss' ),
						$row['choice_category']['name'] ?? '?'
					);
				}
			}
			if ( ! $pool && ! $category ) {
				$item_notes[] = sprintf(
					/* translators: %s: slot label */
					__( 'Choice slot "%s" has an empty pool after import. Review it.', 'bundle-boss' ),
					/* translators: %d: item position */
					( $row['slot_label'] ?? '' ) ?: sprintf( __( 'Slot %d', 'bundle-boss' ), $i + 1 )
				);
			}
			$item['source']             = 'choice';
			$item['slot_label']         = sanitize_text_field( $row['slot_label'] ?? '' );
			$item['choice_product_ids'] = $pool;
			$item['choice_category']    = $category;
			$item['choice_discount']    = max( 0, min( 100, (float) ( $row['choice_discount'] ?? 0 ) ) );
			$item['slot_hide_image']    = ! empty( $row['slot_hide_image'] );
			$item['slot_hero']          = ! empty( $row['slot_hero'] );
			$item['slot_image_id']      = 0; // attachment IDs don't travel between sites
		} else {
			$pid = bundle_boss_resolve_product_ref( $row['product'] ?? null );
			if ( ! $pid ) {
				$item_notes[] = sprintf(
					/* translators: %s: product name */
					__( 'Product "%s" not found on this site, so its bundle item was skipped.', 'bundle-boss' ),
					$row['product']['name'] ?? '?'
				);
				continue; // a fixed item without a product is meaningless
			}
			$item['source']     = 'fixed';
			$item['product_id'] = $pid;
		}

		$items[] = $item;
	}
	$bundle->set_bundle_items( $items );

	// ---- Rules (indexes refer to the EXPORTED item order; items are
	// imported in that order, with skipped fixed items leaving a hole —
	// drop any rule pointing at a hole rather than mis-wiring it) -----
	$rules = array();
	foreach ( (array) ( $data['rules'] ?? array() ) as $rule ) {
		if ( ! is_array( $rule ) ) {
			continue;
		}
		$src_idx = (int) ( $rule['source_item'] ?? -1 );
		$tgt_idx = (int) ( $rule['target_item'] ?? -1 );
		if ( ! isset( $items[ $src_idx ] ) || ! isset( $items[ $tgt_idx ] )
			|| count( $items ) !== count( (array) ( $data['items'] ?? array() ) ) ) {
			$item_notes[] = __( 'A rule was dropped because one of its slots did not import.', 'bundle-boss' );
			continue;
		}
		$source = bundle_boss_resolve_term_ref( $rule['source_term'] ?? null );
		if ( ! $source ) {
			$item_notes[] = sprintf(
				/* translators: %s: term name */
				__( 'Rule dropped: term "%s" could not be resolved.', 'bundle-boss' ),
				$rule['source_term']['name'] ?? '?'
			);
			continue;
		}
		if ( $source['created'] ) {
			/* translators: %s: term name */
			$item_notes[] = sprintf( __( 'Created missing term "%s".', 'bundle-boss' ), $rule['source_term']['name'] ?? '' );
		}

		$out = array(
			'source_item' => $src_idx,
			'source_tax'  => $rule['source_term']['tax'],
			'source_term' => $source['id'],
			'target_item' => $tgt_idx,
		);
		if ( ( $rule['action'] ?? '' ) === 'limit' ) {
			$max = absint( $rule['target_max'] ?? 0 );
			if ( ! $max ) {
				continue;
			}
			$out['action']     = 'limit';
			$out['target_max'] = $max;
		} else {
			$target = bundle_boss_resolve_term_ref( $rule['target_term'] ?? null );
			if ( ! $target ) {
				$item_notes[] = sprintf(
					/* translators: %s: term name */
					__( 'Rule dropped: term "%s" could not be resolved.', 'bundle-boss' ),
					$rule['target_term']['name'] ?? '?'
				);
				continue;
			}
			if ( $target['created'] ) {
				/* translators: %s: term name */
				$item_notes[] = sprintf( __( 'Created missing term "%s".', 'bundle-boss' ), $rule['target_term']['name'] ?? '' );
			}
			$out['action']      = ( ( $rule['action'] ?? '' ) === 'exclude' ) ? 'exclude' : 'restrict';
			$out['target_tax']  = $rule['target_term']['tax'];
			$out['target_term'] = $target['id'];
			$out['mode']        = ( ( $rule['mode'] ?? '' ) === 'warn' ) ? 'warn' : 'filter';
		}
		$rules[] = $out;
	}
	$bundle->update_meta_data( '_bundle_compat_rules', $rules );

	// ---- Settings ------------------------------------------------
	$s = (array) ( $data['settings'] ?? array() );
	// Validation lives in the setters (one whitelist each: the class coerces the
	// layout against bundle_boss_known_layouts and the mode against its own
	// list), so a layout or mode added there is importable with no change here.
	// This replaces two local whitelists that had already gone stale: one was
	// missing 'configurator', the other 'amount'.
	$bundle->set_bundle_layout( (string) ( $s['layout'] ?? 'list' ) );
	$bundle->set_bundle_unit_layout( (string) ( $s['unit_layout'] ?? 'stacked' ) );
	$bundle->set_bundle_pricing_mode( (string) ( $s['pricing_mode'] ?? 'discount' ) );
	$bundle->set_bundle_discount( max( 0, min( 100, (float) ( $s['discount'] ?? 0 ) ) ) );
	$bundle->set_bundle_discount_amount( max( 0, (float) ( $s['discount_amount'] ?? 0 ) ) );
	$bundle->set_bundle_fixed_price( max( 0, (float) ( $s['fixed_price'] ?? 0 ) ) );

	$tiers = array();
	foreach ( (array) ( $s['price_tiers'] ?? array() ) as $tier ) {
		if ( is_array( $tier ) && (int) ( $tier['min_qty'] ?? 0 ) >= 2 ) {
			$tiers[] = array(
				'min_qty'      => (int) $tier['min_qty'],
				'discount_pct' => max( 0, min( 100, (float) ( $tier['discount_pct'] ?? 0 ) ) ),
			);
		}
	}
	$bundle->set_bundle_price_tiers( $tiers );
	$bundle->set_bundle_weight_mode( in_array( ( $s['weight_mode'] ?? '' ), array( 'automatic', 'manual' ), true ) ? $s['weight_mode'] : 'automatic' );
	$bundle->update_meta_data( '_bundle_sale_start', sanitize_text_field( $s['sale_start'] ?? '' ) );
	$bundle->update_meta_data( '_bundle_sale_end', sanitize_text_field( $s['sale_end'] ?? '' ) );

	if ( ! empty( $s['manage_stock'] ) ) {
		$bundle->set_manage_stock( true );
		$bundle->set_stock_quantity( max( 0, (int) ( $s['stock'] ?? 0 ) ) );
		$bundle->set_stock_status( (int) ( $s['stock'] ?? 0 ) > 0 ? 'instock' : 'outofstock' );
		if ( null !== ( $s['low_stock'] ?? null ) ) {
			$bundle->set_low_stock_amount( (int) $s['low_stock'] );
		}
	} else {
		$bundle->set_manage_stock( false );
		$bundle->set_stock_status( 'instock' );
	}

	// ---- Related -------------------------------------------------
	$related = array();
	foreach ( (array) ( $data['related'] ?? array() ) as $ref ) {
		$pid = bundle_boss_resolve_product_ref( $ref );
		if ( $pid ) {
			$related[] = $pid;
		}
	}
	$bundle->update_meta_data( '_bundle_related_ids', $related );

	if ( method_exists( $bundle, 'recalculate_from_price' ) ) {
		$bundle->recalculate_from_price();
	}
	$bundle->save();

	return array(
		'name'   => $bundle->get_name(),
		'id'     => $bundle->get_id(),
		'result' => $result,
		'notes'  => $item_notes,
	);
}

/**
 * Import a full export document.
 *
 * @return array{ok:bool, message?:string, bundles?:array}
 */
function bundle_boss_import( array $doc ): array {
	if ( ( $doc['format'] ?? '' ) !== BUNDLE_BOSS_EXPORT_FORMAT ) {
		return array(
			'ok'      => false,
			'message' => __( 'This file is not a BundleBoss export.', 'bundle-boss' ),
		);
	}
	if ( (int) ( $doc['version'] ?? 0 ) > BUNDLE_BOSS_EXPORT_VERSION ) {
		return array(
			'ok'      => false,
			'message' => __( 'This export was made by a newer BundleBoss version. Update the plugin first.', 'bundle-boss' ),
		);
	}
	if ( empty( $doc['bundles'] ) || ! is_array( $doc['bundles'] ) ) {
		return array(
			'ok'      => false,
			'message' => __( 'The export contains no bundles.', 'bundle-boss' ),
		);
	}

	$reports = array();
	foreach ( $doc['bundles'] as $bundle_data ) {
		if ( is_array( $bundle_data ) ) {
			$reports[] = bundle_boss_import_bundle( $bundle_data );
		}
	}
	return array(
		'ok'      => true,
		'bundles' => $reports,
	);
}
