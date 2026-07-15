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
		return is_array( $items ) ? $items : array();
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
		return is_array( $defs ) ? $defs : array();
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
		$tiers = $this->get_bundle_price_tiers();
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
		foreach ( $this->get_bundle_price_tiers() as $tier ) {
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
		// Fixed pricing: the from-price IS the fixed price.
		if ( 'fixed' === $this->get_bundle_pricing_mode() ) {
			$fixed = $this->get_bundle_fixed_price();
			$fixed = (float) apply_filters( 'bundle_boss_from_price', round( $fixed, wc_get_price_decimals() ), $this );
			$this->update_meta_data( '_bundle_from_price', $fixed );
			$this->sync_native_price( $fixed );
			$this->sync_native_sale();
			return;
		}

		$total = 0.0;
		foreach ( $this->get_bundle_items() as $item ) {
			// Optional items don't contribute to from-price — customer may skip them.
			if ( ! empty( $item['optional'] ) ) {
				continue;
			}
			// Use min_quantity for the cheapest possible bundle total.
			$qty = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );

			// Modules may supply the item's cheapest unit price (Builder:
			// the cheapest candidate in a choice slot, slot discount applied).
			$module_min = apply_filters( 'bundle_boss_item_unit_min_price', null, $item );
			if ( null !== $module_min ) {
				$total += (float) $module_min * $qty;
				continue;
			}

			$product = wc_get_product( $item['product_id'] );
			if ( ! $product ) {
				continue;
			}
			$allowed = $item['allowed_attributes'] ?? array();

			if ( $product->is_type( 'variable' ) ) {
				$prices = $product->get_variation_prices()['price'] ?? array();
				if ( empty( $prices ) ) {
					continue;
				}
				$min    = ! empty( $allowed )
					? $this->min_price_for_allowed( $product, $allowed )
					: (float) min( $prices );
				$total += $min * $qty;
			} else {
				$total += (float) $product->get_price() * $qty;
			}
		}

		if ( 'amount' === $this->get_bundle_pricing_mode() ) {
			$total = max( 0.0, $total - $this->get_bundle_discount_amount() );
		} else {
			$discount = $this->get_bundle_discount();
			if ( $discount > 0 ) {
				$total = $total * ( 1 - $discount / 100 );
			}
		}

		$total = (float) apply_filters( 'bundle_boss_from_price', round( $total, wc_get_price_decimals() ), $this );
		$this->update_meta_data( '_bundle_from_price', $total );
		$this->sync_native_price( $total );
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
				if ( isset( $allowed[ $attr ] ) && ! empty( $allowed[ $attr ] ) && ! in_array( $value, $allowed[ $attr ], true ) ) {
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
		$from_display = bundle_boss_price_to_display( $this, $from );
		$suffix       = $this->get_price_suffix( $from, 1 );
		$price_html   = wc_price( $from_display );
		// Fixed pricing: the bundle costs exactly this — no "From" prefix.
		// A running promotion shows as a strike-through pair, live at
		// request time (no stale stored copy at the window boundary).
		if ( 'fixed' === $this->get_bundle_pricing_mode() ) {
			$effective = $this->get_bundle_effective_fixed_price();
			if ( $effective > 0 && $effective < $from ) {
				$effective_display = bundle_boss_price_to_display( $this, $effective );
				return '<span class="bundle-boss-fixed-price">' . wc_format_sale_price( $from_display, $effective_display ) . $suffix . '</span>';
			}
			return '<span class="bundle-boss-fixed-price">' . $price_html . $suffix . '</span>';
		}
		return '<span class="bundle-boss-from-price">' . esc_html__( 'From', 'bundle-boss' ) . ' ' . $price_html . $suffix . '</span>';
	}

	// -----------------------------------------------------------------
	// Shop / archive button
	// -----------------------------------------------------------------

	/**
	 * The shop-loop button label. A bundle is put together on its own page
	 * (you cannot one-click-add an unconfigured bundle), so like a variable
	 * product it needs an action label that links to the page, not the base
	 * WC_Product default of "Read more" (which reads like a blog link and
	 * renders as a muted text link on many themes instead of a real button).
	 *
	 * The button URL is already the permalink and the bundle does not support
	 * AJAX add-to-cart, so the click simply opens the product page — the same
	 * behaviour a variable product's "Select options" button has.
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
	 *   - a fixed set of items (pick the variants) => "Choose options"
	 *
	 * Read purely from the stored item data (source / select_mode / box_sizes),
	 * so it is correct in the free build too, where the Builder's own helpers
	 * are not loaded.
	 */
	public function get_default_shop_button_label(): string {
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
		return __( 'Choose options', 'bundle-boss' );
	}

	/**
	 * Describe the button for screen readers, matching the visible label so a
	 * bundle never announces the base "Read more".
	 */
	public function add_to_cart_description() {
		/* translators: 1: the button label (e.g. "Choose options"), 2: product name. */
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
		if ( '' !== $price && null !== $price ) {
			return $price;
		}
		return $this->get_from_price() ?: '';
	}
}
