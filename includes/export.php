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
 * Format v2 (4.11): items travel WHOLE. Instead of a hand-picked field
 * list (v1 silently dropped everything the Builder era added: box mode
 * and bounds, size ladders, attribute rules, personalisation kits…),
 * the exporter copies the stored item array and only rewrites the
 * ID-bearing keys into portable references; the importer resolves the
 * references back and deep-sanitizes everything else. A new feature's
 * item keys therefore travel with no exporter change at all. Bundle
 * FEATURE META (BOGO, gift mode, tile style…) travels through one
 * classified list below — ExportImportTest fails the suite when a new
 * `_bundle_*` meta appears in the codebase without being classified,
 * so the list cannot silently rot again.
 *
 * Images travel as references (url + filename), never as files: import
 * re-links them when the same attachment exists in the destination
 * media library (always true for a same-site restore) and reports the
 * ones it could not find. Nothing is ever downloaded.
 */

defined( 'ABSPATH' ) || exit;

const BUNDLE_BOSS_EXPORT_FORMAT  = 'bundle-boss-export';
const BUNDLE_BOSS_EXPORT_VERSION = 2;

// -----------------------------------------------------------------
// Meta classification — ONE source of truth, guarded by a test.
//
// Every `_bundle_*` meta key in the codebase must appear in exactly
// one of the three lists below. ExportImportTest harvests the quoted
// literals from includes/ and fails when it finds an unclassified
// key, telling the author to decide: does it travel (exported), is it
// already carried by a dedicated document section (covered), or is it
// derived/runtime state that must not travel (runtime)?
// -----------------------------------------------------------------

/** Feature metas that travel verbatim in the document's `meta` section. */
function bundle_boss_export_meta_keys(): array {
	return array(
		'_bundle_bogo_enabled',
		'_bundle_bogo_buy',
		'_bundle_bogo_get',
		'_bundle_bogo_discount',
		'_bundle_gift_enabled',
		'_bundle_gift_wrap_fee',
		'_bundle_grid_tile_style',
		'_bundle_main_image_mode',
		'_bundle_builder_width',
		'_bundle_sold_individually',
		'_bundle_virtual',
		'_bundle_sale_anchor',
		'_bundle_link_items',
		'_bundle_show_regular',
		'_bundle_show_sku',
		'_bundle_summary_edit', // the summary's quantities and removes (#169)
		'_bundle_item_lines', // Slim list and Photo row: the item's one line ('no' = off)
		'_bundle_buy_note', // the shop's own line under the add button
		'_bundle_hide_sale_badge',
		'_bundle_worth_line', // bundle promotion: "Worth X separately" under a fixed price
		'_bundle_shop_button_text',
		'_bundle_share_enabled',
		'_bundle_bigger_box', // bundle promotion: offer the next pack size when the box is full ('no' = off)
		'_bundle_option_bump_mode', // slot options: fixed-price bump semantics (included | on_top)
		'_bundle_choice_prices', // extra prices on choices: as each product sets (product) | hide
		'_bundle_boss_itemise_order', // bundle setting: record components as their own priced + taxed order lines
		'_bundle_boss_no_coupons', // bundle setting: coupons never apply to this bundle
		'_bundle_fixed_range_ok', // "This is intended": a fixed price over a count that varies, for these numbers
	);
}

/** Metas already carried by a dedicated section (settings/items/rules/related). */
function bundle_boss_export_covered_meta_keys(): array {
	return array(
		'_bundle_items',
		'_bundle_layout',
		'_bundle_unit_layout',
		'_bundle_pricing_mode',
		'_bundle_discount',
		'_bundle_discount_amount',
		'_bundle_fixed_price',
		'_bundle_price_tiers',
		'_bundle_weight_mode',
		'_bundle_sale_start',
		'_bundle_sale_end',
		'_bundle_sale_price',
		'_bundle_manage_stock',
		'_bundle_stock',
		'_bundle_low_stock',
		'_bundle_compat_rules',
		'_bundle_related_ids',
		'_bundle_order_addons', // carried in the settings section (settings.order_addons)
		'_bundle_order_addons_title', // carried in the settings section (settings.order_addons_title)
		'_bundle_boss_product_options', // PRODUCT-level meta (slot-options attachment on component products, never on a bundle); slot-options portability ships as its own document section with the feature
		'_bundle_boss_order_layout', // PRODUCT-level meta (a variable product's "quantity grid" order layout choice, never on a bundle); travels with the product like the options attachment
		'_bundle_boss_grid_roles', // PRODUCT-level meta (which sets are the grid matrix vs whole-order, and their per-item/once charge); travels with the product like the options attachment
		'_bundle_boss_standalone_upload', // PRODUCT-level meta (the standalone artwork upload config on component products, never on a bundle); travels with the product like the options attachment
		'_bundle_boss_grid_personalise_label', // PRODUCT-level meta (the merchant's own heading over the whole-order extras); travels with the product like the options attachment
		'_bundle_boss_product_option_views', // PRODUCT-level meta (the product's named sides and their photos, which placements print on); travels with the product like the options attachment
		'_bundle_boss_card_name', // PRODUCT-level meta (a merchant-typed box-card display name on pool products and their variations, never on a bundle); travels with the product like the options attachment
	);
}

/** Derived or runtime state that must never travel. */
function bundle_boss_export_runtime_meta_keys(): array {
	return array(
		'_bundle_from_price',       // recomputed by recalculate_from_price() on import
		'_bundle_boss_bundle_name', // order line meta, not bundle config
		'_bundle_boss_contents',    // order line meta
		'_bundle_boss_discount',    // order line meta
		'_bundle_boss_option_surcharge', // order line meta
		'_bundle_boss_gift',        // order line meta
		'_bundle_boss_selections',  // order line meta
		'_bundle_boss_order_addons', // order line meta (whole-order personalisation)
		'_bundle_boss_order_addons_label', // order line meta: the heading those answers went under
		'_bundle_boss_components_reduced', // order line meta: how much stock this line still owes back
		'_bundle_boss_standalone_options', // order line meta (options picked on a product's own page)
		'_bundle_boss_product_fields', // order line meta (custom fields filled on a product's own page)
		'_bundle_boss_itemised',   // order line meta: marks the zeroed grouping line of an itemised bundle
		'_bundle_boss_group',      // order line meta: the bundle name a split component line belongs to
		'_bundle_boss_group_id',   // order line meta: the bundle id a split component line belongs to
		'_bundle_boss_group_key',  // order line meta: the split key a component line belongs to
		'_bundle_boss_answers',    // order line meta: what was chosen for a split component line
	);
}

/**
 * Item keys that carry attachment/product/term IDs and are rewritten
 * into portable references on export (and resolved back on import).
 * The completeness test asserts every `*_id`/`*_ids` item key read in
 * the admin/builder code is either in this list or consciously local.
 */
function bundle_boss_export_ref_item_keys(): array {
	return array( 'product_id', 'choice_product_ids', 'choice_exclude_ids', 'choice_category', 'choice_categories', 'box_size_overrides', 'slot_image_id' );
}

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

/** Portable reference for an attachment: url + filename, never the file. */
function bundle_boss_export_image_ref( int $attachment_id ): ?array {
	$url = $attachment_id ? wp_get_attachment_url( $attachment_id ) : '';
	if ( ! $url ) {
		return null;
	}
	$file = get_attached_file( $attachment_id );
	return array(
		'url'  => $url,
		'file' => $file ? wp_basename( $file ) : wp_basename( $url ),
	);
}

/**
 * One bundle item as a portable array: the stored item travels whole,
 * with only the ID-bearing keys rewritten into references.
 */
function bundle_boss_export_item( array $item ): array {
	$row = $item;

	$row['product'] = bundle_boss_export_product_ref( (int) ( $item['product_id'] ?? 0 ) );
	unset( $row['product_id'] );

	if ( array_key_exists( 'choice_product_ids', $item ) ) {
		$row['choice_products'] = array_values(
			array_filter(
				array_map(
					'bundle_boss_export_product_ref',
					array_map( 'intval', (array) $item['choice_product_ids'] )
				)
			)
		);
		unset( $row['choice_product_ids'] );
	}

	if ( array_key_exists( 'choice_exclude_ids', $item ) ) {
		$row['choice_excludes'] = array_values(
			array_filter(
				array_map(
					'bundle_boss_export_product_ref',
					array_map( 'intval', (array) $item['choice_exclude_ids'] )
				)
			)
		);
		unset( $row['choice_exclude_ids'] );
	}

	if ( ! empty( $item['choice_category'] ) ) {
		$row['choice_category'] = bundle_boss_export_term_ref( 'product_cat', (int) $item['choice_category'] );
	} else {
		unset( $row['choice_category'] );
	}

	if ( ! empty( $item['choice_categories'] ) ) {
		$row['choice_categories'] = array_values(
			array_filter(
				array_map(
					static function ( $t ) {
						return bundle_boss_export_term_ref( 'product_cat', (int) $t );
					},
					(array) $item['choice_categories']
				)
			)
		);
	}

	// Per-product size overrides are keyed by product ID: rewrite each
	// row to { product: ref, value } so it can re-key on the other side.
	if ( ! empty( $item['box_size_overrides'] ) && is_array( $item['box_size_overrides'] ) ) {
		$rows = array();
		foreach ( $item['box_size_overrides'] as $pid => $val ) {
			$ref = bundle_boss_export_product_ref( (int) $pid );
			if ( $ref ) {
				$rows[] = array(
					'product' => $ref,
					'value'   => $val,
				);
			}
		}
		$row['box_size_overrides'] = $rows;
	}

	// An expanded pool product is keyed by product id, and the variations it
	// removed are raw variation ids. Both are meaningless on another site, so
	// they travel as a product reference and as attribute combinations, the
	// same way everything else here does. Untranslated, an imported bundle
	// would silently prune whichever variations happened to hold those ids.
	if ( ! empty( $item['box_expand'] ) && is_array( $item['box_expand'] ) ) {
		$rows = array();
		foreach ( $item['box_expand'] as $pid => $conf ) {
			$ref = bundle_boss_export_product_ref( (int) $pid );
			if ( ! $ref || ! is_array( $conf ) ) {
				continue;
			}
			$combos = array();
			foreach ( (array) ( $conf['off_vars'] ?? array() ) as $vid ) {
				$variation = wc_get_product( (int) $vid );
				if ( ! $variation instanceof WC_Product_Variation ) {
					continue;
				}
				$attrs = array();
				foreach ( $variation->get_attributes() as $a => $v ) {
					$v = sanitize_title( (string) $v );
					if ( '' !== $v ) {
						$attrs[ sanitize_title( (string) $a ) ] = $v;
					}
				}
				if ( $attrs ) {
					$combos[] = $attrs;
				}
			}
			$rows[] = array(
				'product'    => $ref,
				'on'         => empty( $conf['on'] ) ? 0 : 1,
				'off_combos' => $combos,
				// Attribute slugs are already portable, so they travel as they are.
				'off_values' => (array) ( $conf['off_values'] ?? array() ),
			);
		}
		$row['box_expand'] = $rows;
	}

	if ( ! empty( $item['slot_image_id'] ) ) {
		$img = bundle_boss_export_image_ref( (int) $item['slot_image_id'] );
		if ( $img ) {
			$row['slot_image'] = $img;
		}
	}
	unset( $row['slot_image_id'] );

	return $row;
}

/** One bundle as a portable array. */
function bundle_boss_export_bundle( Bundle_Boss_Product_Bundle $bundle ): array {
	$items = array_map( 'bundle_boss_export_item', $bundle->get_bundle_items() );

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

	$meta = array();
	foreach ( bundle_boss_export_meta_keys() as $mk ) {
		$meta[ $mk ] = (string) $bundle->get_meta( $mk );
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
			'sale_price'   => $bundle->get_bundle_sale_price(),
			'manage_stock' => $bundle->managing_stock(),
			'stock'        => $bundle->managing_stock() ? (int) $bundle->get_stock_quantity() : null,
			'low_stock'    => $bundle->get_low_stock_amount() !== '' ? (int) $bundle->get_low_stock_amount() : null,
			// Whole-order personalisation field defs (Pro). Empty when unused, so
			// the section is present but inert for bundles without it.
			'order_addons'       => $bundle->get_bundle_order_addons(),
			// The seller's custom heading for that block (a plain meta, read
			// directly so this free file never touches the premium helper).
			'order_addons_title' => (string) $bundle->get_meta( '_bundle_order_addons_title' ),
		),
		'meta'              => $meta,
		'images'            => array(
			'main'    => bundle_boss_export_image_ref( (int) $bundle->get_image_id() ),
			'gallery' => array_values(
				array_filter(
					array_map(
						'bundle_boss_export_image_ref',
						array_map( 'intval', (array) $bundle->get_gallery_image_ids() )
					)
				)
			),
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
 * Resolve an image reference against THIS site's media library:
 * exact URL first (always hits on a same-site restore), then a
 * filename match. Returns 0 when nothing matches; files are never
 * downloaded.
 */
function bundle_boss_resolve_image_ref( $ref ): int {
	if ( ! is_array( $ref ) ) {
		return 0;
	}
	if ( ! empty( $ref['url'] ) ) {
		$id = attachment_url_to_postid( esc_url_raw( (string) $ref['url'] ) );
		if ( $id ) {
			return (int) $id;
		}
	}
	if ( ! empty( $ref['file'] ) ) {
		$file  = sanitize_file_name( wp_basename( (string) $ref['file'] ) );
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-initiated import, one lookup per image.
					array(
						'key'     => '_wp_attached_file',
						'value'   => $file,
						'compare' => 'LIKE',
					),
				),
			)
		);
		if ( $found ) {
			return (int) $found[0];
		}
	}
	return 0;
}

/**
 * Depth-capped deep sanitize for imported item fields: string values
 * are text-fielded, scalars keep their type, keys are slug-cleaned.
 * This is what lets unknown (future) item keys travel safely without
 * the importer growing a field list of its own.
 *
 * One key is kept as HTML: `content`, the body of an info block, which the
 * editor itself stores as safe HTML (wp_kses_post). Cleaned to plain text it
 * lost its bold and ran its paragraphs together (BB #161).
 */
function bundle_boss_import_clean( $value, int $depth = 0, string $key = '' ) {
	if ( $depth > 6 ) {
		return null;
	}
	if ( is_array( $value ) ) {
		$out = array();
		foreach ( $value as $k => $v ) {
			$ck = is_int( $k ) ? $k : preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) );
			if ( '' === $ck && ! is_int( $ck ) ) {
				continue;
			}
			$cv = bundle_boss_import_clean( $v, $depth + 1, (string) $ck );
			if ( null !== $cv ) {
				$out[ $ck ] = $cv;
			}
		}
		return $out;
	}
	if ( is_string( $value ) ) {
		return 'content' === $key ? wp_kses_post( $value ) : sanitize_text_field( $value );
	}
	if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
		return $value;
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

		// Everything the exporter passed through rides along after a deep
		// sanitize; the reference-bearing and strictly-validated keys are
		// stripped here and rebuilt below from their portable forms.
		$item = (array) bundle_boss_import_clean( $row );
		unset(
			$item['product'],
			$item['product_id'],
			$item['choice_products'],
			$item['choice_product_ids'],
			$item['choice_excludes'],
			$item['choice_exclude_ids'],
			$item['choice_category'],
			$item['choice_categories'],
			$item['box_size_overrides'],
			$item['box_expand'],
			$item['slot_image'],
			$item['slot_image_id'],
			$item['quantity'],
			$item['min_quantity'],
			$item['max_quantity'],
			$item['optional'],
			$item['allowed_attributes'],
			$item['variation_display'],
			$item['source'],
			$item['slot_label'],
			$item['choice_discount'],
			$item['slot_hide_image'],
			$item['slot_hero']
		);

		$item['quantity']           = max( 1, (int) ( $row['quantity'] ?? $min ) );
		$item['min_quantity']       = $min;
		$item['max_quantity']       = 0 === $max ? 0 : max( $min, $max );
		$item['optional']           = ! empty( $row['optional'] );
		$item['allowed_attributes'] = $allowed;
		$item['variation_display']  = ( ( $row['variation_display'] ?? '' ) === 'dropdown' ) ? 'dropdown' : 'pills';
		$item['product_id']         = 0;
		if ( isset( $row['note'] ) ) {
			$item['note'] = bundle_boss_item_note_clean( $row['note'] );
		}

		// Per-product size overrides: re-key each exported row onto the
		// product it resolves to here; unresolved rows are dropped loudly.
		if ( ! empty( $row['box_size_overrides'] ) && is_array( $row['box_size_overrides'] ) ) {
			$overrides = array();
			foreach ( $row['box_size_overrides'] as $ovr ) {
				if ( ! is_array( $ovr ) ) {
					continue;
				}
				$pid = bundle_boss_resolve_product_ref( $ovr['product'] ?? null );
				if ( $pid ) {
					$overrides[ $pid ] = bundle_boss_import_clean( $ovr['value'] ?? '' );
				} else {
					$item_notes[] = sprintf(
						/* translators: %s: what it is called, a product or an option */
						__( 'A size override was dropped: product "%s" was not found on this site.', 'bundle-boss' ),
						$ovr['product']['name'] ?? '?'
					);
				}
			}
			$item['box_size_overrides'] = $overrides;
		}

		// Expanded pool products: resolve the product, then re-find each removed
		// variation by its attribute combination on THIS site. A combination
		// that no longer exists is simply not pruned, which shows the merchant
		// one variation too many rather than silently removing a stranger's.
		if ( ! empty( $row['box_expand'] ) && is_array( $row['box_expand'] ) ) {
			$expand = array();
			foreach ( $row['box_expand'] as $xp ) {
				if ( ! is_array( $xp ) ) {
					continue;
				}
				$pid = bundle_boss_resolve_product_ref( $xp['product'] ?? null );
				if ( ! $pid ) {
					$item_notes[] = sprintf(
						/* translators: %s: what it is called, a product or an option */
						__( 'An expanded product was dropped: "%s" was not found on this site.', 'bundle-boss' ),
						$xp['product']['name'] ?? '?'
					);
					continue;
				}
				$off_vars = array();
				$parent   = wc_get_product( $pid );
				$combos   = (array) ( $xp['off_combos'] ?? array() );
				if ( $combos && $parent instanceof WC_Product_Variable ) {
					foreach ( $parent->get_children() as $child_id ) {
						$variation = wc_get_product( $child_id );
						if ( ! $variation instanceof WC_Product_Variation ) {
							continue;
						}
						$attrs = array();
						foreach ( $variation->get_attributes() as $a => $v ) {
							$v = sanitize_title( (string) $v );
							if ( '' !== $v ) {
								$attrs[ sanitize_title( (string) $a ) ] = $v;
							}
						}
						foreach ( $combos as $combo ) {
							$combo = array_map( 'sanitize_title', array_map( 'strval', (array) $combo ) );
							ksort( $combo );
							$mine = $attrs;
							ksort( $mine );
							if ( $combo === $mine ) {
								$off_vars[] = (int) $child_id;
								break;
							}
						}
					}
					if ( count( $off_vars ) < count( $combos ) ) {
						$item_notes[] = sprintf(
							/* translators: %s: what it is called, a product or an option */
							__( 'Some removed variations of "%s" no longer exist here, so they were not removed again.', 'bundle-boss' ),
							$xp['product']['name'] ?? '?'
						);
					}
				}
				$expand[ $pid ] = array(
					'on'         => empty( $xp['on'] ) ? 0 : 1,
					'off_vars'   => $off_vars,
					'off_values' => (array) ( $xp['off_values'] ?? array() ),
				);
			}
			if ( $expand ) {
				$item['box_expand'] = $expand;
			}
		}

		if ( ! empty( $row['slot_image'] ) ) {
			$img_id = bundle_boss_resolve_image_ref( $row['slot_image'] );
			if ( $img_id ) {
				$item['slot_image_id'] = $img_id;
			} else {
				$item['slot_image_id'] = 0;
				$item_notes[]          = sprintf(
					/* translators: %s: image filename */
					__( 'Slot image "%s" is not in this media library, so the slot has no image. Images are matched, never downloaded.', 'bundle-boss' ),
					$row['slot_image']['file'] ?? '?'
				);
			}
		}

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
						/* translators: %d: which item, counting from one */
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
			$categories = array();
			foreach ( (array) ( $row['choice_categories'] ?? array() ) as $cref ) {
				$resolved = bundle_boss_resolve_term_ref( $cref );
				if ( $resolved ) {
					$categories[] = $resolved['id'];
				} else {
					$item_notes[] = sprintf(
						/* translators: %s: category name */
						__( 'Category "%s" could not be resolved for a choice slot.', 'bundle-boss' ),
						$cref['name'] ?? '?'
					);
				}
			}
			if ( ! $pool && ! $category && ! $categories ) {
				$item_notes[] = sprintf(
					/* translators: %s: slot label */
					__( 'Choice slot "%s" has no products to offer after import. Review it.', 'bundle-boss' ),
					/* translators: %d: which item, counting from one */
					( $row['slot_label'] ?? '' ) ?: sprintf( __( 'Slot %d', 'bundle-boss' ), $i + 1 )
				);
			}
			$item['source']             = 'choice';
			$item['slot_label']         = sanitize_text_field( $row['slot_label'] ?? '' );
			$item['choice_product_ids'] = $pool;

			// Crossed-off products, only when the document carries the key
			// (legacy exports round-trip keyless). An unresolved reference
			// means the product does not exist on this site, so it cannot
			// be offered anyway; the exclusion is moot and drops silently.
			if ( array_key_exists( 'choice_excludes', $row ) ) {
				$excludes = array();
				foreach ( (array) $row['choice_excludes'] as $xref ) {
					$xid = bundle_boss_resolve_product_ref( $xref );
					if ( $xid ) {
						$excludes[] = $xid;
					}
				}
				$item['choice_exclude_ids'] = $excludes;
			}
			$item['choice_category']    = $category;
			if ( $categories ) {
				$item['choice_categories'] = $categories;
			}
			$item['choice_discount'] = max( 0, min( 100, (float) ( $row['choice_discount'] ?? 0 ) ) );
			$item['slot_hide_image'] = ! empty( $row['slot_hide_image'] );
			$item['slot_hero']       = ! empty( $row['slot_hero'] );
		} else {
			$pid = bundle_boss_resolve_product_ref( $row['product'] ?? null );
			if ( ! $pid ) {
				$item_notes[] = sprintf(
					/* translators: %s: what it is called, a product or an option */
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
				__( 'Rule removed: the tag or category "%s" does not exist on this site.', 'bundle-boss' ),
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
					__( 'Rule removed: the tag or category "%s" does not exist on this site.', 'bundle-boss' ),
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
	$bundle->set_bundle_sale_price( (float) ( $s['sale_price'] ?? 0 ) );

	// Whole-order personalisation field defs (Pro). Deep-cleaned like every other
	// imported structure; the setter re-sanitises and enforces the order-scope
	// shape (and is a no-op-safe empty in the free build).
	if ( isset( $s['order_addons'] ) && is_array( $s['order_addons'] ) ) {
		$bundle->set_bundle_order_addons( (array) bundle_boss_import_clean( $s['order_addons'] ) );
	}
	// The seller's custom heading for that block travels with it (a plain meta,
	// so it round-trips in the free build too and is simply unused until Pro).
	if ( isset( $s['order_addons_title'] ) ) {
		$bb_ot = sanitize_text_field( (string) $s['order_addons_title'] );
		if ( '' !== $bb_ot ) {
			$bundle->update_meta_data( '_bundle_order_addons_title', $bb_ot );
		} else {
			$bundle->delete_meta_data( '_bundle_order_addons_title' );
		}
	}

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

	// ---- Feature meta (v2 docs; a v1 doc has no meta section and
	// leaves whatever the destination bundle already stores) ---------
	$m = (array) ( $data['meta'] ?? array() );
	foreach ( bundle_boss_export_meta_keys() as $mk ) {
		if ( array_key_exists( $mk, $m ) ) {
			$bundle->update_meta_data( $mk, sanitize_text_field( (string) $m[ $mk ] ) );
		}
	}

	// ---- Images (v2 docs): re-link by url/filename, never download.
	// Unresolved references leave the destination's existing image
	// alone, so a same-site update can only keep or improve. ---------
	$imgs = (array) ( $data['images'] ?? array() );
	if ( ! empty( $imgs['main'] ) ) {
		$main_id = bundle_boss_resolve_image_ref( $imgs['main'] );
		if ( $main_id ) {
			$bundle->set_image_id( $main_id );
		} else {
			$item_notes[] = sprintf(
				/* translators: %s: image filename */
				__( 'Main image "%s" is not in this media library, so it was not set. Images are matched, never downloaded.', 'bundle-boss' ),
				$imgs['main']['file'] ?? '?'
			);
		}
	}
	if ( ! empty( $imgs['gallery'] ) && is_array( $imgs['gallery'] ) ) {
		$gallery  = array();
		$missing  = 0;
		foreach ( $imgs['gallery'] as $gref ) {
			$gid = bundle_boss_resolve_image_ref( $gref );
			if ( $gid ) {
				$gallery[] = $gid;
			} else {
				++$missing;
			}
		}
		if ( $gallery ) {
			$bundle->set_gallery_image_ids( $gallery );
		}
		if ( $missing ) {
			$item_notes[] = sprintf(
				/* translators: %d: number of images */
				_n( '%d gallery image is not in this media library and was skipped.', '%d gallery images are not in this media library and were skipped.', $missing, 'bundle-boss' ),
				$missing
			);
		}
	}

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
