<?php
/**
 * How many of a bundle the shop could actually build right now.
 *
 * A stock feed can tell a merchant the navy 3XL has forty left. Knowing what a
 * bundle is MADE OF turns that into the sentence the shopper needs: you can
 * build eight of these packs, and the navy 3XL is what runs out first.
 *
 * The arithmetic is floor( available / per bundle ) across every component,
 * reduced to the tightest. What makes it worth its own file is everything that
 * must NOT count:
 *
 *   - Optional rows. The shopper declines them, so a sold-out extra is a
 *     smaller bundle, never an unbuildable one.
 *   - Anything unmeasured. A product that does not manage stock, or takes
 *     backorders, tells us nothing about a ceiling. Not knowing is not zero.
 *
 * And one thing that must count once, not twice: two rows can draw on the SAME
 * product, and a bundle wanting two mugs in one row and three in another needs
 * five mugs. Computing rows independently and taking the minimum reports more
 * bundles than the shop can fulfil, which is the direction that oversells.
 *
 * The figure is the MOST that could be built. Where the shopper picks (a
 * variable row's allowed variations, a Builder choice slot's pool) they would
 * pick the roomiest, so the roomiest is what counts.
 *
 * This lives in the free build on purpose. It is stock truth, not a feature:
 * every bundle has components and every component can run out.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

// ---------------------------------------------------------------------------
// Integrity: does every stored component still exist?
// ---------------------------------------------------------------------------

/**
 * The rows whose product reference no longer points at a published product.
 *
 * A bundle is saved valid and then DECAYS: a component is trashed with one
 * click, drafted, or hard-deleted by Empty Trash or the 30-day purge. Nothing
 * re-validates the stored reference, and wc_get_product() resolves a trashed
 * or drafted post as happily as a published one, so before this check the
 * page kept selling the dead item at full price (GH #42).
 *
 * Rows a module answers for (choice slots, build-a-box) draw on a pool rather
 * than the stored product_id and are not judged here; their own validation
 * owns what is inside the pool. Optional rows ARE reported, flagged as such:
 * a dead item is treated exactly like a sold-out one, so a dead optional row
 * drops out of the page and the bundle keeps selling, while a dead required
 * row stops the sale (bundle_boss_dead_required_rows()). The earlier rule
 * stopped the whole bundle for any dead row, which took a bundle off sale
 * over one retired extra.
 *
 * Status reads go through get_post_status()/get_post(), which sit on the
 * object cache — no product objects are built, so shop loops stay cheap.
 *
 * @param WC_Product $bundle
 * @return array<int, array{product_id:int, status:string, optional:bool}> Keyed
 *               by row index. status is the post status, or 'deleted' when
 *               nothing remains.
 */
function bundle_boss_dead_component_rows( WC_Product $bundle ): array {
	if ( ! $bundle->is_type( 'bundle' ) || ! method_exists( $bundle, 'get_bundle_items' ) ) {
		return array();
	}

	$dead   = array();
	$pro_on = bundle_boss_pro_items_on();
	foreach ( (array) $bundle->get_bundle_items() as $index => $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		if ( 'choice' === ( $item['source'] ?? 'fixed' ) ) {
			// A choice slot, Pick many or Build a box is drawn and priced by
			// Pro. Without it the slot has nothing to offer, so it is treated
			// as an item the shop no longer sells: required, the bundle stops;
			// optional, the slot leaves the page and the rest sells on.
			if ( ! $pro_on ) {
				$dead[ $index ] = array(
					'product_id' => 0,
					'status'     => 'needs_pro',
					'optional'   => ! empty( $item['optional'] ),
					'label'      => (string) ( $item['slot_label'] ?? '' ),
					'mode'       => (string) ( $item['select_mode'] ?? 'one' ),
				);
			}
			continue;
		}
		$product_id = (int) ( $item['product_id'] ?? 0 );
		if ( ! $product_id ) {
			continue; // nothing stored, nothing to judge
		}
		$optional = ! empty( $item['optional'] );

		$status = get_post_status( $product_id );
		if ( false === $status ) {
			$dead[ $index ] = array(
				'product_id' => $product_id,
				'status'     => 'deleted',
				'optional'   => $optional,
			);
			continue;
		}
		if ( 'publish' !== $status ) {
			$dead[ $index ] = array(
				'product_id' => $product_id,
				'status'     => $status,
				'optional'   => $optional,
			);
			continue;
		}
		// A variation row is only as alive as its parent product.
		if ( 'product_variation' === get_post_type( $product_id ) ) {
			$parent = (int) get_post_field( 'post_parent', $product_id );
			if ( $parent && 'publish' !== get_post_status( $parent ) ) {
				$dead[ $index ] = array(
					'product_id' => $product_id,
					'status'     => (string) ( get_post_status( $parent ) ?: 'deleted' ),
					'optional'   => $optional,
				);
				continue;
			}
		}
		// A product that cannot carry an answer the shop set for this row is
		// held, and a held item is treated like one the shop no longer sells:
		// required, it stops the sale; optional, it drops off the page. It is
		// never sold without the answer the bundle says it includes.
		if ( function_exists( 'bundle_boss_unit_held' ) && bundle_boss_unit_row_sets_answers( $item ) ) {
			$component = wc_get_product( $product_id );
			if ( $component && bundle_boss_unit_held( $component, $item ) ) {
				$dead[ $index ] = array(
					'product_id' => $product_id,
					'status'     => 'held',
					'optional'   => $optional,
				);
			}
		}
	}

	return $dead;
}

/**
 * Whether this site can draw and sell a bundle's Pro items: choice slots,
 * Pick many and Build a box.
 *
 * Asks the licence, never whether a Pro function exists. PHP declares every
 * top-level function in a file before running it, so the Pro builder file's
 * early return on an unlicensed site still leaves its functions defined. A
 * shop whose Pro licence had lapsed kept the Pro files, passed every
 * function_exists() test, and showed shoppers a choice slot stuck on
 * "Loading options…" (the demo's marmalade case, 5 Nov 2026).
 */
function bundle_boss_pro_items_on(): bool {
	return function_exists( 'bundle_boss_builder_enabled' ) && bundle_boss_builder_enabled();
}

/**
 * The dead rows a bundle cannot sell without: the ones that are not optional.
 *
 * A required item the shop no longer sells leaves nothing sane to sell, the
 * same as a required item that has sold out, so these stop the bundle. Dead
 * optional rows are left out: they drop off the page like a sold-out extra.
 *
 * @param WC_Product $bundle
 * @return array<int, array{product_id:int, status:string, optional:bool}>
 */
function bundle_boss_dead_required_rows( WC_Product $bundle ): array {
	return array_filter(
		bundle_boss_dead_component_rows( $bundle ),
		static function ( array $row ): bool {
			return empty( $row['optional'] );
		}
	);
}

/**
 * Units of a product available to sell, or null when nothing caps it.
 *
 * Null and 0 are deliberately different answers. Null is "no ceiling we can
 * see" (unmanaged stock, or backorders the merchant has agreed to take); 0 is
 * "measured, and there are none". Collapsing them puts a false out-of-stock on
 * the great majority of shops, which do not manage stock at all.
 */
function bundle_boss_units_available( WC_Product $product ): ?int {
	if ( ! $product->is_in_stock() ) {
		return 0;
	}
	if ( ! $product->managing_stock() || $product->backorders_allowed() ) {
		return null;
	}
	$qty = $product->get_stock_quantity();

	return null === $qty ? null : max( 0, (int) $qty );
}

/**
 * Whether a variation is one the merchant left on offer for this row.
 *
 * Mirrors the allowlist check the add-to-cart validator runs
 * (bundle_boss_validate_selections), so a variation counted here is one that
 * would actually be accepted. Both sides are sanitised: stored allowlists are
 * already slugs, and sanitising a slug again changes nothing, but an imported
 * or hand-built bundle may carry raw values.
 */
function bundle_boss_variation_is_allowed( WC_Product_Variation $variation, array $allowed ): bool {
	if ( empty( $allowed ) ) {
		return true;
	}
	foreach ( $variation->get_variation_attributes() as $attr_key => $value ) {
		$slug = str_replace( 'attribute_', '', $attr_key );
		$list = array_filter( array_map( 'sanitize_title', (array) ( $allowed[ $slug ] ?? array() ) ) );
		if ( empty( $list ) ) {
			continue; // this attribute is unrestricted
		}
		if ( '' === (string) $value ) {
			continue; // an "any" variation satisfies whatever is allowed
		}
		if ( ! in_array( sanitize_title( (string) $value ), $list, true ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Units available for a variable row: the roomiest variation still on offer,
 * because that is the one a shopper chasing quantity would pick.
 *
 * Two shapes, and the difference matters. When the PARENT manages stock every
 * variation draws one shared pool, so narrowing which variations are offered
 * changes nothing about how many there are. When variations manage their own,
 * each is a separate pile and the best pile wins.
 *
 * Returns null when nothing caps the row, and null again when the allowlist
 * matches no variation at all: that is a misconfigured row, and reporting zero
 * would dress a configuration fault up as an out-of-stock.
 */
function bundle_boss_variable_units_available( WC_Product $product, array $allowed ): ?int {
	if ( $product->managing_stock() ) {
		return bundle_boss_units_available( $product );
	}

	$best    = 0;
	$matched = 0;
	foreach ( $product->get_children() as $child_id ) {
		$variation = wc_get_product( $child_id );
		if ( ! $variation instanceof WC_Product_Variation || 'publish' !== $variation->get_status() ) {
			continue;
		}
		if ( ! bundle_boss_variation_is_allowed( $variation, $allowed ) ) {
			continue;
		}
		++$matched;
		$units = bundle_boss_units_available( $variation );
		if ( null === $units ) {
			return null; // one uncapped option is enough to uncap the row
		}
		$best = max( $best, $units );
	}

	return $matched > 0 ? $best : null;
}

/**
 * What one row needs and what it can draw on.
 *
 * Returns [ pool key, units available (null = uncapped), units per bundle ], or
 * null when the row cannot be measured and must drop out of the calculation.
 *
 * The pool key is what stops the same stock being counted twice: rows sharing a
 * key are added together before the division, so two rows on one product spend
 * one pool. A row a module owns gets its own key, since a choice slot's answer
 * is about a pool of candidates rather than a single product.
 */
function bundle_boss_buildable_row( array $item, int $index ): ?array {
	if ( ! empty( $item['optional'] ) ) {
		return null; // declined, so it can never be the limit
	}

	$per_bundle = max( 1, (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 ) );

	/**
	 * Let a module answer for a row it owns. The Builder's choice slots and
	 * build-a-box draw on a pool of candidate products rather than the single
	 * product_id stored on the row, so only it can say what is available.
	 *
	 * Return an int for a ceiling, or null for "no ceiling I can see". The free
	 * build has no subscriber, so an unresolvable row simply drops out.
	 *
	 * @param bool|int|null $units False to fall through to the ordinary paths.
	 * @param array         $item  The stored bundle item row.
	 */
	$owned = apply_filters( 'bundle_boss_buildable_row_units', false, $item, $index );
	if ( false !== $owned ) {
		return array( 'slot:' . $index, null === $owned ? null : max( 0, (int) $owned ), $per_bundle );
	}

	if ( 'choice' === ( $item['source'] ?? 'fixed' ) ) {
		return null; // a choice slot nobody claimed: unmeasurable, not empty
	}

	$product_id = (int) ( $item['product_id'] ?? 0 );
	$product    = $product_id ? wc_get_product( $product_id ) : null;
	if ( ! $product instanceof WC_Product ) {
		return null; // a deleted component is a broken bundle, not a sold-out one
	}

	$units = $product->is_type( 'variable' )
		? bundle_boss_variable_units_available( $product, (array) ( $item['allowed_attributes'] ?? array() ) )
		: bundle_boss_units_available( $product );

	return array( 'product:' . $product_id, $units, $per_bundle );
}

/**
 * How many of this bundle the shop could build, and what stops the next one.
 *
 * @param WC_Product $bundle
 * @return array{max:?int,limiter:?array} max null = nothing caps it.
 */
function bundle_boss_buildable_report( WC_Product $bundle ): array {
	$none = array(
		'max'     => null,
		'limiter' => null,
	);

	if ( ! $bundle->is_type( 'bundle' ) || ! method_exists( $bundle, 'get_bundle_items' ) ) {
		return $none;
	}

	// Gather the rows into pools first. Rows sharing a product share its
	// stock, so their needs add up before anything is divided.
	$pools = array();
	foreach ( (array) $bundle->get_bundle_items() as $index => $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$row = bundle_boss_buildable_row( $item, (int) $index );
		if ( null === $row ) {
			continue;
		}
		list( $key, $units, $per_bundle ) = $row;

		if ( ! isset( $pools[ $key ] ) ) {
			$pools[ $key ] = array(
				'units'      => $units,
				'per_bundle' => 0,
				'item'       => $item,
			);
		}
		$pools[ $key ]['per_bundle'] += $per_bundle;
	}

	// The bundle's own stock cap is one more pool: a limited run of 20 gift
	// sets is 20 however deep the component shelves are.
	$own = bundle_boss_units_available( $bundle );
	if ( null !== $own ) {
		$pools[ 'bundle:' . $bundle->get_id() ] = array(
			'units'      => $own,
			'per_bundle' => 1,
			'item'       => array( 'product_id' => $bundle->get_id() ),
		);
	}

	$max     = null;
	$limiter = null;
	foreach ( $pools as $pool ) {
		if ( null === $pool['units'] ) {
			continue; // nothing measured here, so nothing to cap
		}
		$possible = intdiv( $pool['units'], $pool['per_bundle'] );
		if ( null === $max || $possible < $max ) {
			$max     = $possible;
			$product = wc_get_product( (int) ( $pool['item']['product_id'] ?? 0 ) );
			$limiter = array(
				'product_id' => (int) ( $pool['item']['product_id'] ?? 0 ),
				'name'       => $product ? $product->get_name() : '',
				'available'  => (int) $pool['units'],
				'per_bundle' => (int) $pool['per_bundle'],
			);
		}
	}

	/**
	 * Filter the finished report, so a shop with stock rules of its own (a
	 * warehouse reservation, a made-to-order component) can correct it.
	 *
	 * @param array      $report
	 * @param WC_Product $bundle
	 */
	return apply_filters(
		'bundle_boss_buildable_report',
		array(
			'max'     => $max,
			'limiter' => $limiter,
		),
		$bundle
	);
}

/**
 * Just the number, for callers that do not care what caused it.
 */
function bundle_boss_buildable_quantity( WC_Product $bundle ): ?int {
	return bundle_boss_buildable_report( $bundle )['max'];
}

// ---------------------------------------------------------------------------
// Storefront
// ---------------------------------------------------------------------------

/**
 * Above how many buildable bundles the shopper is told nothing.
 *
 * "Enough stock for 900" is not scarcity, it is noise, and a shop that quietly
 * publishes its stock depth to anyone who loads a page has given something
 * away for nothing. Ten is the point where the number starts meaning
 * something; a merchant who disagrees changes it.
 */
function bundle_boss_buildable_notice_threshold( WC_Product $bundle ): int {
	return (int) apply_filters( 'bundle_boss_buildable_notice_threshold', 10, $bundle );
}

/**
 * The shopper's line, or '' when there is nothing worth saying.
 *
 * Deliberately does NOT name the component that runs out. The shopper cannot
 * act on it, and a public page listing which line the shop is short of is the
 * merchant's business rather than the customer's.
 */
function bundle_boss_buildable_notice_html( WC_Product $bundle ): string {
	$max = bundle_boss_buildable_report( $bundle )['max'];

	if ( null === $max || $max > bundle_boss_buildable_notice_threshold( $bundle ) ) {
		return '';
	}

	if ( 0 === $max ) {
		// Note for whoever reads this next: we do NOT stop the page here, the
		// way the sold-out guard in the template does. That guard tests the
		// same predicate the cart refuses on, so page and cart cannot
		// disagree. This one can: the Pro rules engine hides items based on
		// what the shopper picks, and a hidden item never blocks the add, so a
		// bundle whose only empty component is one the shopper will never see
		// is still buyable. Nothing knows that until they have chosen. Saying
		// what we can see and leaving the configurator alone is the honest
		// half; the validator remains the authority.
		$text = __( 'Some items in this bundle have sold out, so it cannot be made up right now.', 'bundle-boss' );
	} else {
		$noun = bundle_boss_bundle_noun( $bundle, $max > 1 );
		$text = sprintf(
			/* translators: 1: how many can still be built, 2: the bundle noun, e.g. "boxes" */
			_n( 'Only enough stock left for %1$d %2$s.', 'Only enough stock left for %1$d %2$s.', $max, 'bundle-boss' ),
			$max,
			$noun
		);
	}

	return '<p class="bb-buildable-notice' . ( 0 === $max ? ' bb-buildable-none' : '' ) . '">'
		. esc_html( apply_filters( 'bundle_boss_buildable_notice_text', $text, $max, $bundle ) )
		. '</p>';
}

// ---------------------------------------------------------------------------
// Admin
// ---------------------------------------------------------------------------

/**
 * The merchant's version, which is the one with the answer in it.
 *
 * A stock feed can tell them the navy 3XL has forty left. This tells them the
 * thing they actually want to know: how many packs that is, and which line to
 * reorder to get the next one. It names the component precisely because the
 * merchant is the one who can do something about it.
 */
function bundle_boss_buildable_admin_note( WC_Product $bundle ): string {
	if ( ! $bundle->is_type( 'bundle' ) || ! $bundle->get_bundle_items() ) {
		return '';
	}

	$report = bundle_boss_buildable_report( $bundle );
	$max    = $report['max'];

	if ( null === $max ) {
		return '<p class="description bb-buildable-note">'
			. esc_html__( 'Nothing in this bundle manages stock, so there is no limit on how many you can sell.', 'bundle-boss' )
			. '</p>';
	}

	$limiter = $report['limiter'];
	$name    = $limiter['name'] ? $limiter['name'] : __( 'a component', 'bundle-boss' );

	$headline = 0 === $max
		? __( 'Today\'s stock will not make up a single one of these.', 'bundle-boss' )
		: sprintf(
			/* translators: %d: how many bundles today's component stock will make */
			_n( 'Today\'s stock will make %d of these.', 'Today\'s stock will make %d of these.', $max, 'bundle-boss' ),
			$max
		);

	$detail = $limiter['product_id'] === $bundle->get_id()
		? __( 'The limit is this bundle\'s own stock, not its components.', 'bundle-boss' )
		: sprintf(
			/* translators: 1: product name, 2: units in stock, 3: units each bundle uses */
			__( '%1$s runs out first: %2$d in stock, %3$d used per bundle.', 'bundle-boss' ),
			$name,
			$limiter['available'],
			$limiter['per_bundle']
		);

	return '<p class="description bb-buildable-note' . ( 0 === $max ? ' bb-buildable-none' : '' ) . '"><strong>'
		. esc_html( $headline ) . '</strong> ' . esc_html( $detail ) . '</p>';
}
