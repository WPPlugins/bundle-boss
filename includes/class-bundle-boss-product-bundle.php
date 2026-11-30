<?php
defined( 'ABSPATH' ) || exit;

/**
 * Bundle_Boss_Product_Bundle
 *
 * Extends WC_Product so bundles appear in the WooCommerce catalogue,
 * inherit price display, REST API, and order item handling.
 *
 * Bundle item shape:
 *   product_id          int
 *   quantity            int   (kept for backward compat; equals min_quantity when range not set)
 *   min_quantity        int   (minimum units customer must choose; default 1)
 *   max_quantity        int   (maximum units customer may choose; default = quantity)
 *   optional            bool  (customer may skip this slot entirely)
 *   allowed_attributes  array ( 'pa_colour' => ['black','grey'], ... )
 */
class Bundle_Boss_Product_Bundle extends WC_Product {

	protected $product_type = 'bundle';

	public function __construct( $product = 0 ) {
		parent::__construct( $product );
	}

	public function get_type() {
		return 'bundle';
	}

	// -----------------------------------------------------------------
	// Bundle items
	// -----------------------------------------------------------------

	public function get_bundle_items(): array {
		$items = $this->get_meta( '_bundle_items' );
		$items = is_array( $items ) ? $items : array();
		// A shopper reads the shop's words in the language they browse in;
		// the editing screens read them as stored (includes/multilingual.php).
		if ( $items && function_exists( 'bundle_boss_ml_shopper_request' ) && bundle_boss_ml_shopper_request() ) {
			$items = bundle_boss_ml_items_in_language( $items );
		}
		if ( $items && function_exists( 'bundle_boss_items_ids_in_language' ) && has_filter( 'wpml_object_id' ) && bundle_boss_storefront_request() ) {
			$items = bundle_boss_items_ids_in_language( $items );
		}
		return $items;
	}

	public function set_bundle_items( array $items ): void {
		$this->update_meta_data( '_bundle_items', $items );
	}

	// -----------------------------------------------------------------
	// Pricing mode: 'discount' (% off the sum of chosen items, default)
	// or 'fixed' (one set price for the bundle regardless of choices).
	// -----------------------------------------------------------------

	public function get_bundle_pricing_mode(): string {
		$mode = $this->get_meta( '_bundle_pricing_mode' );
		return in_array( $mode, array( 'fixed', 'amount' ), true ) ? $mode : 'discount';
	}

	public function set_bundle_pricing_mode( string $mode ): void {
		$this->update_meta_data( '_bundle_pricing_mode', in_array( $mode, array( 'fixed', 'amount' ), true ) ? $mode : 'discount' );
	}

	public function get_bundle_fixed_price(): float {
		return (float) $this->get_meta( '_bundle_fixed_price' );
	}

	public function set_bundle_fixed_price( float $price ): void {
		$this->update_meta_data( '_bundle_fixed_price', max( 0, $price ) );
	}

	public function get_bundle_sale_price(): float {
		return (float) $this->get_meta( '_bundle_sale_price' );
	}

	public function set_bundle_sale_price( float $price ): void {
		$this->update_meta_data( '_bundle_sale_price', max( 0, $price ) );
	}

	/**
	 * Whether the promotion window (the countdown's start/end) is running
	 * right now. Site-local naive datetimes, deliberately paired with
	 * strtotime(), exactly as the countdown template treats them.
	 */
	public function sale_window_active(): bool {
		$end = (string) $this->get_meta( '_bundle_sale_end' );
		if ( '' === $end ) {
			return false;
		}
		$start    = (string) $this->get_meta( '_bundle_sale_start' );
		$end_ts   = (int) strtotime( $end );
		$start_ts = $start ? (int) strtotime( $start ) : 0;
		$now      = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- naive site-local datetimes, paired with strtotime().
		return $end_ts > $now && ( ! $start_ts || $start_ts <= $now );
	}

	/**
	 * The fixed price to charge and show RIGHT NOW: the promotion's sale
	 * price while the countdown window runs (and undercuts the base), else
	 * the base fixed price. Deliberately never persisted — the window is
	 * time-based, so any stored copy would go stale at the boundary.
	 */
	public function get_bundle_effective_fixed_price(): float {
		$fixed = $this->get_bundle_fixed_price();
		if ( 'fixed' !== $this->get_bundle_pricing_mode() ) {
			return $fixed;
		}
		$sale = $this->get_bundle_sale_price();
		if ( $sale > 0 && $sale < $fixed && $this->sale_window_active() ) {
			return $sale;
		}
		return $fixed;
	}

	// -----------------------------------------------------------------
	// Discount amount (a fixed currency value off the sum, for 'amount' mode)
	// -----------------------------------------------------------------

	public function get_bundle_discount_amount(): float {
		return (float) $this->get_meta( '_bundle_discount_amount' );
	}

	public function set_bundle_discount_amount( float $amount ): void {
		$this->update_meta_data( '_bundle_discount_amount', max( 0, $amount ) );
	}

	// -----------------------------------------------------------------
	// Discount %  (0–100, applied at base quantity)
	// -----------------------------------------------------------------

	public function get_bundle_discount(): float {
		return (float) $this->get_meta( '_bundle_discount' );
	}

	public function set_bundle_discount( float $pct ): void {
		$this->update_meta_data( '_bundle_discount', $pct );
	}

	// -----------------------------------------------------------------
	// Shipping weight mode: 'auto' (sum of the chosen components'
	// weights, computed per cart line) or 'manual' (use the weight
	// set on the bundle's own Shipping tab). Default: auto.
	// -----------------------------------------------------------------

	public function get_bundle_weight_mode(): string {
		$mode = $this->get_meta( '_bundle_weight_mode' );
		return 'manual' === $mode ? 'manual' : 'auto';
	}

	public function set_bundle_weight_mode( string $mode ): void {
		$this->update_meta_data( '_bundle_weight_mode', 'manual' === $mode ? 'manual' : 'auto' );
	}

	// -----------------------------------------------------------------
	// Layout. Validated against the ONE schema whitelist
	// (bundle_boss_known_layouts) shared with the importer, so a layout added
	// there is accepted everywhere at once — and a Pro layout stored on a free
	// build is preserved, not rewritten (rendering falls back separately).
	// -----------------------------------------------------------------

	public function get_bundle_layout(): string {
		$layout = $this->get_meta( '_bundle_layout' );
		return in_array( $layout, bundle_boss_known_layouts(), true ) ? $layout : 'list';
	}

	public function set_bundle_layout( string $layout ): void {
		$this->update_meta_data( '_bundle_layout', in_array( $layout, bundle_boss_known_layouts(), true ) ? $layout : 'list' );
	}

	// -----------------------------------------------------------------
	// Unit layout: how the units of a multi-quantity item are arranged.
	// 'stacked' (default) = one card per unit; 'table' = one row per unit.
	// Orthogonal to the page layout above and purely presentational: the
	// inputs and payload are identical either way.
	// -----------------------------------------------------------------

	public function get_bundle_unit_layout(): string {
		$layout = $this->get_meta( '_bundle_unit_layout' );
		return in_array( $layout, array( 'stacked', 'cards', 'table', 'grid' ), true ) ? $layout : 'stacked';
	}

	public function set_bundle_unit_layout( string $layout ): void {
		$this->update_meta_data( '_bundle_unit_layout', in_array( $layout, array( 'stacked', 'cards', 'table', 'grid' ), true ) ? $layout : 'stacked' );
	}

	// Quantity-grid colour tiles: how the first attribute's options are shown
	// (swatch dot / colour name / product photo).
	public function get_bundle_grid_tile_style(): string {
		$style = $this->get_meta( '_bundle_grid_tile_style' );
		return in_array( $style, array( 'swatch', 'swatch_name', 'name', 'photo' ), true ) ? $style : 'swatch_name';
	}

	public function set_bundle_grid_tile_style( string $style ): void {
		$this->update_meta_data( '_bundle_grid_tile_style', in_array( $style, array( 'swatch', 'swatch_name', 'name', 'photo' ), true ) ? $style : 'swatch_name' );
	}

	// -----------------------------------------------------------------
	// Whole-order (bundle-level) personalisation add-ons. A kit of fields
	// configured ONCE on the bundle, shown ONCE at the end of the configurator
	// and applied to the WHOLE order (not a single component), then carried to
	// cart, order and the pick list. Same field-def shape as the per-item
	// add-ons, minus `scope` (these are implicitly order-scoped) and with
	// fee_mode limited to once|char (never per-unit). Empty by default, so a
	// bundle with none configured behaves exactly as before.
	// -----------------------------------------------------------------

	public function get_bundle_order_addons(): array {
		$defs = $this->get_meta( '_bundle_order_addons' );
		$defs = is_array( $defs ) ? $defs : array();
		if ( $defs && function_exists( 'bundle_boss_ml_shopper_request' ) && bundle_boss_ml_shopper_request() ) {
			$defs = bundle_boss_ml_fields_in_language( $defs );
		}
		return $defs;
	}

	public function set_bundle_order_addons( array $defs ): void {
		// ONE sanitiser for item and order add-ons, defined in the Pro
		// personalisation module. Absent in the free build, where order add-ons
		// can only arrive pre-sanitised (and deep-cleaned) through an import.
		if ( function_exists( 'bundle_boss_personalisation_sanitize_field_defs' ) ) {
			$defs = bundle_boss_personalisation_sanitize_field_defs( $defs );
		}
		// Enforce the order-scope shape: no per-field scope, and a charge is
		// taken once for the order or per letter, never per unit.
		foreach ( $defs as $i => $def ) {
			if ( ! is_array( $def ) ) {
				unset( $defs[ $i ] );
				continue;
			}
			unset( $defs[ $i ]['scope'] );
			if ( isset( $defs[ $i ]['fee_mode'] ) ) {
				$defs[ $i ]['fee_mode'] = ( 'char' === $defs[ $i ]['fee_mode'] ) ? 'char' : 'once';
			}
		}
		$defs = array_values( $defs );
		if ( empty( $defs ) ) {
			$this->delete_meta_data( '_bundle_order_addons' );
			return;
		}
		$this->update_meta_data( '_bundle_order_addons', $defs );
	}

	// -----------------------------------------------------------------
	// Price tiers  [ [ 'min_qty' => int, 'discount_pct' => float ], ... ]
	// When a customer has N of this bundle in their cart, the highest
	// matching tier discount replaces the base discount.
	// -----------------------------------------------------------------

	public function get_bundle_price_tiers(): array {
		$tiers = $this->get_meta( '_bundle_price_tiers' );
		return is_array( $tiers ) ? $tiers : array();
	}

	public function set_bundle_price_tiers( array $tiers ): void {
		$this->update_meta_data( '_bundle_price_tiers', $tiers );
	}

	/**
	 * The bulk discounts that apply to this bundle as it is priced now. In
	 * "An amount off" mode the cart prices the items' sum less the amount and
	 * never applies a tier, so none is active there and the shop must not
	 * advertise one (it used to draw "2+ bundles: 15% off" and charge the
	 * plain price). The stored tiers are kept: switch back to a percentage or
	 * a fixed price and they apply again.
	 */
	public function get_active_price_tiers(): array {
		return 'amount' === $this->get_bundle_pricing_mode() ? array() : $this->get_bundle_price_tiers();
	}

	/**
	 * Returns the effective discount % for a given cart quantity.
	 * Checks tiers first (highest matching wins); falls back to base discount.
	 */
	public function get_effective_discount( int $cart_qty = 1 ): float {
		$tier = $this->get_tier_discount( $cart_qty );
		if ( $tier !== null ) {
			return $tier;
		}
		return $this->get_bundle_discount();
	}

	/**
	 * Returns the matching tier discount % for a cart quantity, or null
	 * when no tier matches. Unlike get_effective_discount() this does NOT
	 * fall back to the base discount — needed for fixed pricing mode,
	 * where tiers apply on top of the fixed price but the base % doesn't.
	 */
	public function get_tier_discount( int $cart_qty = 1 ): ?float {
		$tiers = $this->get_active_price_tiers();
		if ( ! empty( $tiers ) ) {
			usort( $tiers, fn( $a, $b ) => (int) $b['min_qty'] <=> (int) $a['min_qty'] );
			foreach ( $tiers as $tier ) {
				if ( $cart_qty >= (int) $tier['min_qty'] ) {
					return (float) $tier['discount_pct'];
				}
			}
		}
		return null;
	}

	/**
	 * Returns the next tier the customer hasn't reached yet for a cart
	 * quantity — [ 'min_qty' => int, 'discount_pct' => float ] — or null
	 * when there is no higher tier. Tiers that wouldn't improve on the
	 * currently effective discount are skipped.
	 */
	public function get_next_tier( int $cart_qty = 1 ): ?array {
		// In fixed pricing mode only tiers discount the price — the base % is ignored.
		$current = 'fixed' === $this->get_bundle_pricing_mode()
			? ( $this->get_tier_discount( $cart_qty ) ?? 0.0 )
			: $this->get_effective_discount( $cart_qty );
		$next    = null;
		foreach ( $this->get_active_price_tiers() as $tier ) {
			$min = (int) $tier['min_qty'];
			$pct = (float) $tier['discount_pct'];
			if ( $min > $cart_qty && $pct > $current && ( null === $next || $min < $next['min_qty'] ) ) {
				$next = array(
					'min_qty'      => $min,
					'discount_pct' => $pct,
				);
			}
		}
		return $next;
	}

	// -----------------------------------------------------------------
	// "From £X" price
	// -----------------------------------------------------------------

	public function get_from_price(): float {
		return (float) $this->get_meta( '_bundle_from_price' );
	}

	public function recalculate_from_price(): void {
		// The stored From is the shop's money, whoever's visit works it out.
		bundle_boss_in_base_currency( array( $this, 'store_from_price' ) );
	}

	/** recalculate_from_price(), in the shop's base currency. */
	public function store_from_price(): void {
		// Fixed pricing: the from-price IS the fixed price.
		if ( 'fixed' === $this->get_bundle_pricing_mode() ) {
			$fixed = $this->get_bundle_fixed_price();
			$fixed = (float) apply_filters( 'bundle_boss_from_price', bundle_boss_round_money( $fixed ), $this );
			$this->update_meta_data( '_bundle_from_price', $fixed );
			$this->sync_native_price( $fixed );
			$this->sync_native_sale();
			return;
		}

		$total = $this->work_out_from_price( false );
		$this->update_meta_data( '_bundle_from_price', $total );
		$this->sync_native_price( $total );
	}

	/**
	 * What the cheapest build costs, the way the basket prices it: the
	 * stored From's arithmetic. In the shop's money (the stored From), or,
	 * with $current, in the money the line is set in: the zone's item prices
	 * and BundleBoss's own amounts converted, as the page and the basket work
	 * them out. Not a fixed price, which is its own figure.
	 */
	private function work_out_from_price( bool $current ): float {
		$build = $this->get_cheapest_build();
		$total = $build['total'];
		$units = $build['units'];
		$packs = $build['packs'];
		if ( $current ) {
			// A pack price is a stored figure; the items around it are priced
			// by the zone already.
			$converted = bundle_boss_charge_amount( $packs, $this );
			$total     = $total - $packs + $converted;
			$packs     = $converted;
		}

		// The bundle's discount never reaches a box sold by the pack: the
		// basket adds the pack price after it (bundle_boss_box_sized_flat_price),
		// so the From takes it off the rest and adds the pack back, or it
		// promises less than any build is charged.
		$rest = $total - $packs;
		if ( 'amount' === $this->get_bundle_pricing_mode() ) {
			$off  = $current ? bundle_boss_charge_amount( $this->get_bundle_discount_amount(), $this ) : $this->get_bundle_discount_amount();
			$rest = max( 0.0, $rest - $off );
		} else {
			$discount = $this->get_bundle_discount();
			if ( $discount > 0 ) {
				$rest = $rest * ( 1 - $discount / 100 );
			}
		}
		$total = $rest + $packs;

		return (float) apply_filters( 'bundle_boss_from_price', bundle_boss_round_money( $total ), $this, $units, $packs );
	}

	/**
	 * The From price in the shopper's currency where the currency plugin
	 * leaves the line in it (Price Based on Country), worked out from the
	 * zone's own item prices so it is exactly what the cheapest build is
	 * charged. The stored From converted whole was rounded in the shop's
	 * money first: 5,390.87 lira over a basket charging 5,391.07. Null with
	 * no such plugin, for a fixed price (its own figure, converted whole) and
	 * for a bundle with no From.
	 */
	public function get_current_from_price(): ?float {
		if ( 'fixed' === $this->get_bundle_pricing_mode() || $this->get_from_price() <= 0 || ! bundle_boss_cart_line_in_current_currency() ) {
			return null;
		}
		static $memo = array();
		static $busy = array();
		$key = $this->get_id() . '|' . get_woocommerce_currency();
		if ( isset( $busy[ $key ] ) ) {
			return null; // asked again while working it out (a filter reading the price): the stored one, converted.
		}
		if ( ! $this->get_id() || ! isset( $memo[ $key ] ) ) {
			$busy[ $key ] = true;
			$from         = $this->work_out_from_price( true );
			unset( $busy[ $key ] );
			if ( ! $this->get_id() ) {
				return $from > 0 ? $from : null;
			}
			$memo[ $key ] = $from;
		}
		return $memo[ $key ] > 0 ? $memo[ $key ] : null;
	}

	/**
	 * The cheapest build a shopper can buy, before the bundle's own pricing
	 * (percentage, amount off) and before offer modules: its total, and every
	 * unit in it at one price per unit (offer modules such as BOGO value the
	 * build from the unit list, the way the cart will). The From price is
	 * built on this, and so is the wizard's "would it sell for nothing" check.
	 *
	 * A box sold by the pack is in the total but not in the units: its pack
	 * price is not made of unit prices, so an offer has nothing in it to free.
	 * Its share of the total comes back as packs.
	 *
	 * @return array{total: float, units: float[], packs: float}
	 */
	public function get_cheapest_build(): array {
		$total = 0.0;
		// Every unit of the minimal build, one price per unit.
		$units = array();
		$packs = 0.0;
		// The skippable items, priced the same way, in case every item is one.
		$skippable = array();
		$required  = 0;
		foreach ( $this->get_bundle_items() as $item ) {
			if ( empty( $item['optional'] ) ) {
				++$required;
			}
			$unit = $this->item_unit_min_price( $item );
			if ( null === $unit ) {
				continue;
			}
			// Use min_quantity for the cheapest possible bundle total.
			$qty = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
			// A box without pack sizes is bought from its own minimum, the
			// figure its checks read. Saved from the editor the two agree; a box
			// whose min_quantity fell out of step showed a From price above
			// what the smallest box costs.
			if ( 'box' === ( $item['select_mode'] ?? '' ) && empty( $item['box_sizes'] ) && isset( $item['box_min'] ) ) {
				$qty = max( 1, (int) $item['box_min'] );
				// The box's own quantity break, where its minimum reaches one:
				// the basket takes it off every pick (bundle_boss_box_apply_break),
				// so a box of 4 with 25% off read "From £8.00" and charged £6.00.
				if ( function_exists( 'bundle_boss_box_tier_pct' ) ) {
					$unit *= 1 - bundle_boss_box_tier_pct( $item, $qty ) / 100;
				}
			}
			// The same test pricing uses (a size needs a count of at least 1),
			// where the Pro module that prices packs is loaded.
			// A product's own quantity price at this count, where the row takes
			// it (never beside Buy X Get Y, never in a fixed price): the basket
			// charges it (bundle_boss_qty_price_unit), so two caps at £8 for 2+
			// read "From" at £10 each. Simple products; a variable row keeps its
			// cheapest variation's own price.
			if ( $qty > 1 && function_exists( 'bundle_boss_qty_price_row_takes' ) && bundle_boss_qty_price_row_takes( $item, $this ) ) {
				$bb_qp_product = ! empty( $item['product_id'] ) ? wc_get_product( $item['product_id'] ) : null;
				if ( $bb_qp_product instanceof WC_Product && $bb_qp_product->is_type( 'simple' ) ) {
					$bb_band = bundle_boss_qty_price_band( $bb_qp_product, $qty );
					if ( null !== $bb_band ) {
						$bb_charge = bundle_boss_unit_fixed_charge( $bb_qp_product, $item );
						$unit     -= $bb_band['save'] + ( $bb_charge > 0 ? bundle_boss_qty_price_cut( $bb_charge, $bb_band['options_pct'] ) : 0.0 );
					}
				}
			}
			$is_pack = 'box' === ( $item['select_mode'] ?? '' ) && ( function_exists( 'bundle_boss_box_has_sizes' ) ? bundle_boss_box_has_sizes( $item ) : ! empty( $item['box_sizes'] ) );
			// Optional items don't contribute to from-price — customer may skip them.
			if ( ! empty( $item['optional'] ) ) {
				$skippable[] = array( $unit * $qty, $is_pack ? array() : array_fill( 0, $qty, $unit ), $is_pack ? $unit * $qty : 0.0 );
				continue;
			}
			$total += $unit * $qty;
			if ( $is_pack ) {
				$packs += $unit * $qty;
				continue;
			}
			$units = array_merge( $units, array_fill( 0, $qty, $unit ) );
		}
		// Every item skippable: a bundle cannot be bought empty, so the
		// cheapest one the shopper can buy is its cheapest item at its smallest
		// quantity. Before, the price came to nothing and the shop read
		// "Configure to see price" with no starting price at all.
		if ( 0 === $required && $skippable ) {
			// Cheapest as charged: the bundle's discount reaches an item but
			// never a pack, so a £20 pack can cost more than a £30 item at
			// 50% off. Fixed pricing ignores both, so any order will do.
			$mode    = $this->get_bundle_pricing_mode();
			$pct     = $this->get_bundle_discount();
			$off     = $this->get_bundle_discount_amount();
			$charged = static function ( array $s ) use ( $mode, $pct, $off ): float {
				$rest = (float) $s[0] - (float) $s[2];
				$rest = 'amount' === $mode ? max( 0.0, $rest - $off ) : ( 'fixed' === $mode ? $rest : $rest * ( 1 - $pct / 100 ) );
				return $rest + (float) $s[2];
			};
			usort( $skippable, static function ( $a, $b ) use ( $charged ) { return $charged( $a ) <=> $charged( $b ); } );
			$total = (float) $skippable[0][0];
			$units = $skippable[0][1];
			$packs = (float) $skippable[0][2];
		}
		return array( 'total' => $total, 'units' => $units, 'packs' => $packs );
	}

	/**
	 * The cheapest one unit of a bundle item can cost, or null when it cannot
	 * be priced (the product is gone, or a variable product has no prices).
	 */
	private function item_unit_min_price( array $item ): ?float {
		// Modules may supply the item's cheapest unit price (Builder:
		// the cheapest candidate in a choice slot, slot discount applied).
		$module_min = apply_filters( 'bundle_boss_item_unit_min_price', null, $item );
		if ( null !== $module_min ) {
			return (float) $module_min;
		}
		// A choice slot has no product of its own: on a shop without Pro nothing
		// above prices it, and it is left out of the From price.
		$product = wc_get_product( $item['product_id'] ?? 0 );
		if ( ! $product ) {
			return null;
		}
		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices()['price'] ?? array();
			if ( empty( $prices ) ) {
				return null;
			}
			$allowed = $item['allowed_attributes'] ?? array();
			return ! empty( $allowed )
				? $this->min_price_for_allowed( $product, $allowed )
				: (float) min( $prices );
		}
		// An answer the shop set for this row is on every unit, so the
		// cheapest build includes it (zero for a row that sets none).
		return (float) $product->get_price() + bundle_boss_unit_fixed_charge( $product, $item );
	}

	/**
	 * Mirror the bundle's effective price onto WooCommerce's native price
	 * props. Charging never reads these (the cart engine sets the live line
	 * price), but the Store API, catalog sorting/filtering and structured
	 * data all do — and nothing else keeps them true. Without the mirror, a
	 * stray write (a quick edit, an import) owns them forever: found live on
	 * a customer store charging £19.99 while the API and catalog said
	 * £22.99. Regular and price are set together so WooCommerce never
	 * mistakes the pair for a sale.
	 */
	private function sync_native_price( float $price ): void {
		if ( $price <= 0 ) {
			// An empty or unconfigured bundle keeps empty native props, so
			// get_price() stays '' and the catalog shows the configure hint,
			// never £0.00 — and a stray external write is cleaned, not kept.
			$this->set_regular_price( '' );
			$this->set_price( '' );
			return;
		}
		$this->set_regular_price( (string) $price );
		$this->set_price( (string) $price );
	}

	/**
	 * Mirror a configured promotion onto WooCommerce's native sale fields,
	 * so the on-sale badge, "on sale" queries and structured data follow
	 * for free and WooCommerce's own scheduled-sales machinery flips the
	 * stored price at the boundaries. The page and the cart never read
	 * these — they use get_bundle_effective_fixed_price(), which is
	 * window-precise per request.
	 */
	private function sync_native_sale(): void {
		$sale  = $this->get_bundle_sale_price();
		$fixed = $this->get_bundle_fixed_price();
		$end   = (string) $this->get_meta( '_bundle_sale_end' );

		if ( $sale > 0 && $sale < $fixed && '' !== $end ) {
			$start = (string) $this->get_meta( '_bundle_sale_start' );
			$this->set_sale_price( (string) $sale );
			$this->set_date_on_sale_from( $start ? (int) strtotime( $start ) : null );
			$this->set_date_on_sale_to( (int) strtotime( $end ) );
			// Let WooCommerce's own rule decide what the stored price is
			// right now (sale inside the window, regular outside it).
			if ( $this->is_on_sale( 'edit' ) ) {
				$this->set_price( (string) $sale );
			}
			return;
		}

		$this->set_sale_price( '' );
		$this->set_date_on_sale_from( null );
		$this->set_date_on_sale_to( null );
	}

	private function min_price_for_allowed( WC_Product_Variable $product, array $allowed ): float {
		$min = PHP_FLOAT_MAX;
		foreach ( $product->get_available_variations() as $v ) {
			$match = true;
			foreach ( $v['attributes'] as $key => $value ) {
				$attr = str_replace( 'attribute_', '', $key );
				// The allowlist holds slugs. A global attribute stores its slug
				// on the variation already, but a custom one stores its label
				// ("Fehér"), which never matched: no variation survived and the
				// From price fell to 0 (GH #49). Slug it, as the other callers do.
				if ( isset( $allowed[ $attr ] ) && ! empty( $allowed[ $attr ] ) && ! in_array( sanitize_title( (string) $value ), $allowed[ $attr ], true ) ) {
					$match = false;
					break;
				}
			}
			if ( $match ) {
				$price = (float) ( $v['display_price'] ?? 0 );
				if ( $price < $min ) {
					$min = $price;
				}
			}
		}
		return $min === PHP_FLOAT_MAX ? 0.0 : $min;
	}

	// -----------------------------------------------------------------
	// WC price display
	// -----------------------------------------------------------------

	public function get_price_html( $deprecated = '' ): string {
		// A bundle's price printing means a bundle is ON this page, wherever
		// the URL-time asset gate thought we were (builder shop modules,
		// shortcode listings, widgets). The helper no-ops everywhere that is
		// not a storefront page mid-render.
		if ( function_exists( 'bundle_boss_render_touched_a_bundle' ) ) {
			bundle_boss_render_touched_a_bundle( $this );
		}
		$html = $this->own_price_html();
		// A currency plugin's page-cache mode wraps every product's price to
		// ask for it again once a cached page loads (includes/page-cache-prices.php).
		return function_exists( 'bundle_boss_price_html_for_page_cache' ) ? bundle_boss_price_html_for_page_cache( $html, $this ) : $html;
	}

	/** The bundle's price as it prints, before any page-cache wrapper. */
	private function own_price_html(): string {
		$from = $this->get_from_price();
		if ( $from <= 0 ) {
			return '<span class="bundle-boss-no-price">' . esc_html__( 'Configure to see price', 'bundle-boss' ) . '</span>';
		}
		// Show the price in the store's chosen tax basis and carry its
		// "ex/inc VAT" suffix, exactly as a native product does — the raw
		// figure with a bare wc_price() honoured neither, so a bundle read
		// out of step with the rest of the catalogue on tax-display stores.
		// Charging is unaffected (the cart engine prices the line from the
		// raw component prices), so this is purely how the price reads.
		// Where the line is set in the shopper's currency, the From is the
		// cheapest build at the zone's prices, never the stored one converted.
		$current      = $this->get_current_from_price();
		$from_display = null !== $current ? bundle_boss_price_to_display( $this, $current, 'shop' ) : bundle_boss_price_to_display( $this, $from, 'shop', true );
		$suffix       = $this->get_price_suffix( $from, 1 );
		$price_html   = wc_price( $from_display );
		// Fixed pricing: the bundle costs exactly this — no "From" prefix.
		// A running promotion shows as a strike-through pair, live at
		// request time (no stale stored copy at the window boundary).
		if ( 'fixed' === $this->get_bundle_pricing_mode() ) {
			// The From price carries whatever the shop charges on top of the
			// fixed price (an included option priced per item, a one-off
			// setup). Compared with the promotion price it read as a sale: a
			// £45 kit with £18.50 on top printed "£63.50 struck, £45.00" over a
			// basket charging £63.50. A promotion is the base price against
			// the sale price, and the extras ride both sides.
			$base      = $this->get_bundle_fixed_price();
			$effective = $this->get_bundle_effective_fixed_price();
			if ( $effective > 0 && $effective < $base ) {
				$on_top = max( 0.0, $from - $base );
				// The shop's money, rounded to its own decimals before it is
				// converted, as the basket rounds the line: rounded to the
				// yen's, a 45.50 euro sale price read 46 euros, ¥8.120 over a
				// basket charging ¥8.032 (at 176.53).
				$effective_display = bundle_boss_price_to_display( $this, bundle_boss_round_money( $effective + $on_top, bundle_boss_base_currency_decimals() ), 'shop', true );
				return '<span class="bundle-boss-fixed-price">' . wc_format_sale_price( $from_display, $effective_display ) . $suffix . '</span>';
			}
			return '<span class="bundle-boss-fixed-price">' . $price_html . $suffix . '</span>';
		}
		// Nothing the shopper does moves the price (a fixed set, nothing to
		// pick, no charged extra): it is the price, not the least of a range.
		if ( function_exists( 'bundle_boss_bundle_price_can_change' ) && ! bundle_boss_bundle_price_can_change( $this ) ) {
			return '<span class="bundle-boss-fixed-price">' . $price_html . $suffix . '</span>';
		}
		// The bundle's id rides on it, so its own page can find this price
		// under its title and follow the build with it (bbTitlePrice in
		// js/bundle.js), never a card's in a list.
		return '<span class="bundle-boss-from-price" data-bb-price-for="' . (int) $this->get_id() . '">' . esc_html__( 'From', 'bundle-boss' ) . ' ' . $price_html . $suffix . '</span>';
	}

	// -----------------------------------------------------------------
	// Shop / archive button
	// -----------------------------------------------------------------

	/**
	 * Whether the bundle has nothing for the shopper to choose: the same set,
	 * the same price, every time (a fixed trio of socks). Such a bundle is
	 * bought like a simple product, from any list of products: its shop card
	 * says Add to cart and adds in place, and the cart line is built from its
	 * contents (bundle_boss_require_configuration()). A bundle with any choice
	 * (a variant, an optional item, a quantity, a question, a gift) is put
	 * together on its own page, as before. One verdict for both:
	 * bundle_boss_bundle_is_configurable(), which the cart's merging and edit
	 * link already read.
	 */
	public function has_nothing_to_choose(): bool {
		if ( ! function_exists( 'bundle_boss_bundle_is_configurable' ) || ! $this->get_bundle_items() ) {
			return false;
		}
		// A card asks several times (label, link, class, description): one
		// answer per shape of the bundle.
		$key = md5( (string) wp_json_encode( array( $this->get_id(), $this->get_bundle_items(), $this->get_meta( '_bundle_gift_enabled' ), $this->get_meta( '_bundle_order_addons' ) ) ) );
		if ( ! isset( $this->bb_nothing_to_choose[ $key ] ) ) {
			$this->bb_nothing_to_choose = array( $key => ! bundle_boss_bundle_is_configurable( $this ) );
		}
		return $this->bb_nothing_to_choose[ $key ];
	}

	/** @var array<string,bool> has_nothing_to_choose(), by the bundle's shape. */
	private $bb_nothing_to_choose = array();

	/**
	 * A bundle with nothing to choose adds from a list the way a simple
	 * product does: WooCommerce's loop and its Product button block read this
	 * flag to add in place instead of opening the page.
	 *
	 * @param string $feature The feature asked about.
	 */
	public function supports( $feature ) {
		if ( 'ajax_add_to_cart' === $feature ) {
			/** This filter is documented in woocommerce/includes/abstracts/abstract-wc-data.php */
			return (bool) apply_filters( 'woocommerce_product_supports', $this->has_nothing_to_choose(), $feature, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied as WC_Data::supports() applies it.
		}
		return parent::supports( $feature );
	}

	/**
	 * Where the shop card's button goes: the add itself for a bundle with
	 * nothing to choose (as a simple product's does, so it works with
	 * WooCommerce's AJAX add switched off too), its page for any other.
	 */
	public function add_to_cart_url() {
		$url = $this->get_permalink();
		if ( $this->has_nothing_to_choose() && $this->is_purchasable() && $this->is_in_stock() ) {
			$url = remove_query_arg(
				'added-to-cart',
				add_query_arg( array( 'add-to-cart' => $this->get_id() ), ( function_exists( 'is_feed' ) && is_feed() ) || ( function_exists( 'is_404' ) && is_404() ) ? $this->get_permalink() : '' )
			);
		}
		return apply_filters( 'woocommerce_product_add_to_cart_url', $url, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied as WC_Product_Simple applies it.
	}

	/**
	 * The shop-loop button label. A bundle with choices is put together on its
	 * own page (you cannot one-click-add an unconfigured bundle), so like a
	 * variable product it needs an action label that links to the page, not
	 * the base WC_Product default of "Read more" (which reads like a blog link
	 * and renders as a muted text link on many themes instead of a real
	 * button). A bundle with nothing to choose says Add to cart and adds.
	 */
	public function add_to_cart_text() {
		$text = ( $this->is_purchasable() && $this->is_in_stock() )
			? $this->get_shop_button_label()
			: __( 'Read more', 'bundle-boss' );

		/**
		 * Filter the shop/archive button label for a bundle.
		 *
		 * @param string                     $text    The button label.
		 * @param Bundle_Boss_Product_Bundle $product The bundle product.
		 */
		$text = (string) apply_filters( 'bundle_boss_add_to_cart_text', $text, $this );

		return apply_filters( 'woocommerce_product_add_to_cart_text', $text, $this );
	}

	/**
	 * The shop-loop button label to show: a merchant override if they typed one,
	 * otherwise a smart default that reflects what the bundle asks of the buyer.
	 */
	public function get_shop_button_label(): string {
		$custom = trim( (string) $this->get_meta( '_bundle_shop_button_text' ) );
		return '' !== $custom ? $custom : $this->get_default_shop_button_label();
	}

	/**
	 * Smart default button label from the bundle's shape:
	 *   - a build-a-box (a box-size slot)          => "Build your box"
	 *   - any other choose-from-a-pool slot        => "Build your bundle"
	 *   - a fixed set of items (pick the variants) => "Select options"
	 *   - nothing to choose at all                 => "Add to cart"
	 *
	 * Read purely from the stored item data (source / select_mode / box_sizes),
	 * so it is correct in the free build too, where the Builder's own helpers
	 * are not loaded.
	 */
	public function get_default_shop_button_label(): string {
		if ( $this->has_nothing_to_choose() ) {
			return __( 'Add to cart', 'woocommerce' ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words for its button.
		}
		$has_box    = false;
		$has_choice = false;
		foreach ( $this->get_bundle_items() as $it ) {
			if ( ! is_array( $it ) || 'choice' !== ( $it['source'] ?? '' ) ) {
				continue;
			}
			$has_choice = true;
			if ( 'box' === ( $it['select_mode'] ?? '' ) || ! empty( $it['box_sizes'] ) ) {
				$has_box = true;
				break;
			}
		}
		if ( $has_box ) {
			return __( 'Build your box', 'bundle-boss' );
		}
		if ( $has_choice ) {
			return __( 'Build your bundle', 'bundle-boss' );
		}
		return __( 'Select options', 'bundle-boss' );
	}

	/**
	 * Describe the button for screen readers, matching the visible label so a
	 * bundle never announces the base "Read more".
	 */
	public function add_to_cart_description() {
		if ( $this->has_nothing_to_choose() && $this->get_shop_button_label() === $this->get_default_shop_button_label() ) {
			// As a simple product says it.
			/* translators: %s: Product title */
			$text = sprintf( __( 'Add to cart: &ldquo;%s&rdquo;', 'woocommerce' ), $this->get_name() ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words for its button.
			return apply_filters( 'woocommerce_product_add_to_cart_description', $text, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied as WC_Product applies it.
		}
		/* translators: 1: the button label (e.g. "Select options"), 2: product name. */
		$text = sprintf( __( '%1$s for %2$s', 'bundle-boss' ), $this->get_shop_button_label(), $this->get_name() );

		return apply_filters( 'woocommerce_product_add_to_cart_description', $text, $this );
	}

	// -----------------------------------------------------------------
	// Purchasability — delegates to WC when managing stock for bundle cap
	// -----------------------------------------------------------------

	/**
	 * WC's own is_purchasable() ends in "'' !== $this->get_price()", and a bundle
	 * has no price of its own — it is computed from whatever the shopper
	 * configures — so a bundle whose from-price works out to nothing would be
	 * judged unbuyable. Dropping that one clause is the ONLY reason this override
	 * exists, so everything else has to match WC:
	 *
	 *   - the woocommerce_is_purchasable filter, which is how catalog-mode,
	 *     wholesale-only, B2B gating and request-a-quote plugins say "not for
	 *     sale". Skipping it left bundles on sale on a shop that had turned
	 *     selling off, while every other product type obeyed.
	 *   - the publish check (and WC's edit_post escape hatch, which is how a shop
	 *     manager tests a bundle before it goes live). Excluding only 'trash' let
	 *     a DRAFT bundle into the cart — and since the add-to-cart endpoint takes
	 *     a bundle_id straight from the request, an unpublished bundle only
	 *     needed its id guessed.
	 *
	 * The stock clause is ours on purpose: a bundle that manages its own stock
	 * and has sold out is not for sale. The product page reads this same
	 * predicate, so the page and the cart cannot disagree.
	 */
	public function is_purchasable(): bool {
		$purchasable = $this->exists()
			&& ( 'publish' === $this->get_status() || current_user_can( 'edit_post', $this->get_id() ) )
			&& ! ( $this->managing_stock() && ! $this->is_in_stock() );

		// A REQUIRED component trashed, drafted or deleted after this bundle
		// was saved makes the bundle not for sale, exactly as a required item
		// that has sold out does, through this same predicate so the page, the
		// shop loop and the cart all answer alike. wc_get_product() resolves a
		// trashed post as happily as a published one, so without this the dead
		// item kept rendering, and kept being CHARGED, at full price (GH #42).
		// A dead OPTIONAL row does not stop the sale: it drops off the page
		// like a sold-out extra. Deliberately no edit_post escape: previewing
		// a bundle must never put a dead product in a real cart.
		if ( $purchasable && function_exists( 'bundle_boss_dead_required_rows' )
			&& bundle_boss_dead_required_rows( $this ) ) {
			$purchasable = false;
		}

		// The price tolerance this override exists for belongs to AMOUNT mode,
		// whose figure genuinely does not exist until a shopper has configured
		// something. Fixed mode is the opposite case: the merchant has declared
		// one price for the whole bundle, so a blank one is an unfinished
		// product rather than a computed one, and WooCommerce's own rule applies
		// again. Core treats an empty price as "not for sale" (what "call for
		// price" relies on) and a typed 0 as genuinely free.
		//
		// Read the RAW meta, not get_bundle_fixed_price(): that casts to float,
		// which turns both '' and '0' into 0.0 and loses the only thing that
		// separates an unfinished bundle from a deliberate giveaway. Left
		// purchasable, the empty one reaches the cart and prices at nothing, so
		// the shop gives the bundle away and nobody reports it.
		if ( 'fixed' === $this->get_bundle_pricing_mode()
			&& '' === trim( (string) $this->get_meta( '_bundle_fixed_price' ) ) ) {
			$purchasable = false;
		}

		/** This filter is documented in woocommerce/includes/abstracts/abstract-wc-product.php */
		return (bool) apply_filters( 'woocommerce_is_purchasable', $purchasable, $this );
	}

	public function is_in_stock(): bool {
		if ( $this->managing_stock() ) {
			return parent::is_in_stock();
		}
		return true;
	}

	// Bundles have no single "price" of their own — fall back to the
	// from-price for sorting/filtering. BUT a price set at runtime
	// (the cart sets the configured bundle price via set_price()) must
	// win, otherwise cart line prices are silently discarded.
	public function get_price( $context = 'view' ) {
		$price = parent::get_price( $context );
		// No From price: nothing in the bundle can be priced yet (no items, or
		// none it can sell), and its page and cards read "Configure to see
		// price". It has no price to report either, whatever an import, a
		// catalogue sync or a type change left in the stored one: a live shop's
		// empty test bundle read "Configure to see price" while its schema and
		// a pay-later widget quoted the $1,399.97 the product carried before it
		// became a bundle. A cart line's own price is never touched.
		if ( 'view' === $context && ! $this->line_priced && $this->get_from_price() <= 0 ) {
			return '';
		}
		if ( '' === $price || null === $price ) {
			$price = $this->get_from_price() ?: '';
		}
		// A stored price is in the shop's base currency. Where the currency
		// plugin leaves a bundle's price alone (Price Based on Country), it is
		// converted here, for the Store API, product blocks and structured
		// data. Never a cart line's: the cart set that in the shopper's
		// currency already. With no currency plugin this is the figure as is.
		if ( 'view' === $context && '' !== $price && ! $this->line_priced && bundle_boss_cart_line_in_current_currency() ) {
			$current = $this->get_current_from_price();
			$price   = (string) ( null !== $current ? $current : bundle_boss_convert_amount( (float) $price, 'price', $this ) );
		}
		return $price;
	}

	/** Set on a cart line once the cart has priced it (bundle_boss_set_cart_item_price). */
	private $line_priced = false;

	/** The cart has set this line's price: get_price() returns it as set. */
	public function set_line_priced(): void {
		$this->line_priced = true;
	}

	// -----------------------------------------------------------------
	// Official Product Bundles read API, for code that reaches us through
	// the WC_Product_Bundle alias (see bundle_boss_alias_official_bundle_class).
	// Third-party integrations that detect that extension go on to call these
	// two, measured, not guessed: Facebook for WooCommerce prices a bundle via
	// get_bundle_price(); several others iterate get_bundled_items().
	// -----------------------------------------------------------------

	/**
	 * The official extension's signature. Its 'min' is the cheapest way to buy
	 * the bundle, which is exactly our from-price; we hold one figure, so 'max'
	 * answers the same rather than pretending to a spread we do not track.
	 *
	 * @param string $min_or_max 'min' or 'max' (official signature; both map to the from-price).
	 * @param bool   $display    Unused; kept for signature compatibility.
	 * @return float
	 */
	public function get_bundle_price( $min_or_max = 'min', $display = false ) {
		return $this->get_from_price();
	}

	/**
	 * The official extension returns its WC_Bundled_Item objects here. Our
	 * items are plain arrays with different semantics, so the honest answer to
	 * "which official bundled items does this product have" is none — an empty
	 * array iterates cleanly where a missing method would fatal.
	 *
	 * @return array
	 */
	public function get_bundled_items() {
		return array();
	}
}
