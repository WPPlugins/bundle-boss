<?php
defined( 'ABSPATH' ) || exit;

/**
 * Echo a WooCommerce help tip. wc_help_tip() returns fully escaped
 * HTML; centralising the echo keeps every call site sniff-clean.
 *
 * @param string $text Plain-text tip content.
 */
function bundle_boss_help_tip( string $text ): void {
	echo wp_kses(
		wc_help_tip( $text ),
		array(
			'span' => array(
				'class'      => array(),
				'data-tip'   => array(),
				'tabindex'   => array(),
				'aria-label' => array(),
			),
		)
	);
}

// -----------------------------------------------------------------
// Product data tabs
// -----------------------------------------------------------------

// (tab registration lives in product-type.php)

// -----------------------------------------------------------------
// Render the Bundle Items panel
// -----------------------------------------------------------------

add_action( 'woocommerce_product_data_panels', 'bundle_boss_render_items_panel' );

function bundle_boss_render_items_panel() {
	global $post;
	$product      = wc_get_product( $post->ID );
	$bundle_items = ( $product && $product->is_type( 'bundle' ) ) ? $product->get_bundle_items() : array();
	$layout       = ( $product && $product->is_type( 'bundle' ) ) ? $product->get_bundle_layout() : 'list';
	$unit_layout  = ( $product && $product->is_type( 'bundle' ) ) ? $product->get_bundle_unit_layout() : 'stacked';
	$grid_tile    = ( $product && $product->is_type( 'bundle' ) ) ? $product->get_bundle_grid_tile_style() : 'swatch_name';
	$main_image   = ( $product && $product->is_type( 'bundle' ) ) ? bundle_boss_main_image_mode( $product ) : 'show';
	?>
	<div id="bundle_items_data" class="panel woocommerce_options_panel">
		<div class="options_group">

			<p class="description bundle-boss-items-intro">
				<?php esc_html_e( 'Add products to this bundle. For variable products, customers configure each unit independently.', 'bundle-boss' ); ?>
				<?php if ( 'auto-draft' === get_post_status( $post ) ) : // a permanent, quiet door to the wizard while CREATING (it builds a new bundle, so it is hidden when editing an existing one) ?>
					<a class="bundle-boss-wizard-link" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=bundle-boss-wizard' ) ); ?>"><?php esc_html_e( 'Prefer a guided setup? Use the bundle wizard.', 'bundle-boss' ); ?></a>
				<?php endif; ?>
			</p>
			<?php
			// Tuck the display controls behind a fold so a simple bundle (just
			// products and a discount) is not greeted by layout settings it does
			// not need. A bundle that already changed one opens expanded, so an
			// existing setting is never hidden when you come back to edit it.
			$bb_show_display = ( 'list' !== $layout ) || ( 'stacked' !== $unit_layout ) || ( 'show' !== $main_image )
				|| ( $product && 'yes' === $product->get_meta( '_bundle_link_items' ) );
			?>
			<details class="bundle-boss-display-options"<?php echo $bb_show_display ? ' open' : ''; ?>>
			<summary><?php esc_html_e( 'Display options', 'bundle-boss' ); ?></summary>
			<div class="bundle-boss-panel-header">
				<span class="bundle-boss-layout-wrap">
					<label for="_bundle_layout"><?php esc_html_e( 'Layout:', 'bundle-boss' ); ?></label>
					<?php bundle_boss_help_tip( apply_filters( 'bundle_boss_layout_help', __( 'How the items are arranged on the product page. List stacks them top to bottom; Grid shows them as cards side by side.', 'bundle-boss' ) ) ); ?>
					<select name="_bundle_layout" id="_bundle_layout">
						<?php foreach ( bundle_boss_layout_choices() as $bb_layout_value => $bb_layout_choice ) : ?>
							<option value="<?php echo esc_attr( $bb_layout_value ); ?>" <?php selected( $layout, $bb_layout_value ); ?>><?php echo esc_html( $bb_layout_choice['label'] ?? $bb_layout_value ); ?></option>
						<?php endforeach; ?>
						<?php do_action( 'bundle_boss_layout_options', $layout ); // back-compat: add-ons that inject raw options ?>
					</select>
				</span>
				<span class="bundle-boss-layout-wrap bb-needs-variable">
					<label for="_bundle_unit_layout"><?php esc_html_e( 'Multiple items:', 'bundle-boss' ); ?></label>
					<?php bundle_boss_help_tip( __( 'How an item a customer can buy several of is arranged. This only changes variable products with a quantity range; simple products and single-item slots always look the same. Stacked gives each unit its own card, Compact cards tightens that up, and Table lists the units as rows.', 'bundle-boss' ) ); ?>
					<select name="_bundle_unit_layout" id="_bundle_unit_layout">
						<?php
						$bb_unit_layouts = apply_filters(
							'bundle_boss_unit_layout_options',
							array(
								'stacked' => __( 'Stacked', 'bundle-boss' ),
								'cards'   => __( 'Compact cards', 'bundle-boss' ),
								'table'   => __( 'Table', 'bundle-boss' ),
							)
						);
						foreach ( $bb_unit_layouts as $bb_lv => $bb_ll ) {
							printf(
								'<option value="%s" %s>%s</option>',
								esc_attr( $bb_lv ),
								selected( $unit_layout, $bb_lv, false ),
								esc_html( $bb_ll )
							);
						}
						?>
					</select>
					<span class="bb-needs-variable-note"><?php esc_html_e( 'For variable products only.', 'bundle-boss' ); ?></span>
				</span>
				<?php do_action( 'bundle_boss_layout_settings', $grid_tile ); ?>
				<span class="bundle-boss-layout-wrap">
					<label for="_bundle_main_image_mode"><?php esc_html_e( 'Main image:', 'bundle-boss' ); ?></label>
					<?php bundle_boss_help_tip( __( 'The big product photo at the top of the page. Show keeps it. Hide removes it, handy when the items below already show their own photos. Update from the chosen colour swaps it to match what the customer picks.', 'bundle-boss' ) ); ?>
					<select name="_bundle_main_image_mode" id="_bundle_main_image_mode">
						<option value="show" <?php selected( $main_image, 'show' ); ?>><?php esc_html_e( 'Show', 'bundle-boss' ); ?></option>
						<?php do_action( 'bundle_boss_main_image_options', $main_image ); ?>
						<option value="hide" <?php selected( $main_image, 'hide' ); ?>><?php esc_html_e( 'Hide', 'bundle-boss' ); ?></option>
					</select>
				</span>
				<span class="bundle-boss-layout-wrap">
					<label for="_bundle_link_items">
						<input type="checkbox" name="_bundle_link_items" id="_bundle_link_items" value="yes"
							<?php checked( 'yes', $product ? $product->get_meta( '_bundle_link_items' ) : '' ); ?> />
						<?php esc_html_e( 'Link items to their product pages', 'bundle-boss' ); ?>
					</label>
					<?php bundle_boss_help_tip( __( 'Item names become links that open the product\'s own page in a new tab, so customers can check details without losing the bundle they are building.', 'bundle-boss' ) ); ?>
				</span>
				<span class="bundle-boss-layout-wrap">
					<label for="_bundle_shop_button_text"><?php esc_html_e( 'Shop button:', 'bundle-boss' ); ?></label>
					<?php bundle_boss_help_tip( __( 'The button label on shop and category listings. A bundle opens its own page to be put together, so the button links there instead of adding in one click. Leave blank to use a smart label that fits the bundle: "Build your box", "Build your bundle" or "Choose options".', 'bundle-boss' ) ); ?>
					<input type="text" name="_bundle_shop_button_text" id="_bundle_shop_button_text"
						value="<?php echo esc_attr( $product ? $product->get_meta( '_bundle_shop_button_text' ) : '' ); ?>"
						placeholder="<?php echo esc_attr( ( $product && $product->is_type( 'bundle' ) ) ? $product->get_default_shop_button_label() : __( 'Choose options', 'bundle-boss' ) ); ?>"
						maxlength="40" />
				</span>
			</div>
			</details>

			<?php
			// Count of the item rows being submitted, so the save can detect a POST
			// that PHP truncated under a low max_input_vars (which silently drops
			// trailing fields on a very large bundle). Rendered before the rows so it
			// survives truncation; left empty and set by JS to the live count on
			// submit, so it never false-positives when scripts are off.
			?>
			<input type="hidden" id="bundle_items_count" name="bundle_items_count" value="" />

			<?php
			// A place for controls that act on the LIST rather than add to it, so
			// they sit above the rows they govern. A "collapse everything" control
			// exists to save you scrolling, so putting it under the list (next to
			// the Add buttons, as it first shipped) means scrolling past the whole
			// thing to reach it, and mixes a view control in with create actions.
			// Empty and invisible until a module puts something here.
			?>
			<div class="bb-items-toolbar">
				<?php do_action( 'bundle_boss_items_toolbar' ); ?>
			</div>

			<div id="bundle-boss-items">
				<?php foreach ( $bundle_items as $index => $item ) : ?>
					<?php
					// Modules (e.g. the Builder) may render non-fixed row types.
					if ( ! apply_filters( 'bundle_boss_item_row_rendered', false, $index, $item ) ) {
						bundle_boss_render_item_row( $index, $item );
					}
					?>
				<?php endforeach; ?>
			</div>

			<p>
				<button type="button" class="button" id="bundle-boss-add-item">
					<?php esc_html_e( '+ Add Product', 'bundle-boss' ); ?>
				</button>
				<?php bundle_boss_help_tip( __( 'A product that is always part of the bundle. Customers pick its size/colour, not the product itself.', 'bundle-boss' ) ); ?>
				<?php do_action( 'bundle_boss_after_add_item_button' ); ?>
			</p>

			<?php
			// Modules render extra panel sections here (Builder: compatibility rules).
			do_action( 'bundle_boss_after_items_panel', $bundle_items );
			?>
		</div>

		<template id="bundle-boss-row-template">
			<?php bundle_boss_render_item_row( '__INDEX__', array() ); ?>
		</template>
	</div>
	<?php
}

// In-context upgrade callout in the bundle editor (free build only). One
// tasteful informational note - NOT a locked control - shown after the items
// panel, per wp.org guideline 11. Hidden once Pro is active.
add_action( 'bundle_boss_after_items_panel', 'bundle_boss_render_editor_pro_promo' );

function bundle_boss_render_editor_pro_promo( $bundle_items = array() ) {
	if ( function_exists( 'bundle_boss_is_pro' ) && bundle_boss_is_pro() ) {
		return; // Pro is active - nothing to upsell.
	}
	$url = apply_filters(
		'bundle_boss_pricing_url',
		'https://getbundleboss.com/pricing/?utm_source=plugin&utm_medium=bundle-editor&utm_campaign=upgrade'
	);
	?>
	<p class="bundle-boss-pro-hint" style="margin:8px 0 0;padding:10px 12px;background:#f6f7f7;border-left:3px solid #2271b1;border-radius:3px;color:#50575e;font-size:13px;line-height:1.5;">
		<?php esc_html_e( 'Pro adds choice slots, build-a-box, per-item personalisation, the step-by-step and full-page Configurator layouts, and frequently-bought-together / Buy X Get Y / gift offers.', 'bundle-boss' ); ?>
		<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See BundleBoss Pro', 'bundle-boss' ); ?></a>
	</p>
	<?php
}

function bundle_boss_render_item_row( $index, array $item = array() ) {
	$product_id  = (int) ( $item['product_id'] ?? 0 );
	$min_qty     = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
	$max_qty     = (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 1 );
	$optional    = ! empty( $item['optional'] );
	$allowed     = $item['allowed_attributes'] ?? array();
	$var_display = $item['variation_display'] ?? 'pills';
	$p           = $product_id ? wc_get_product( $product_id ) : null;
	$is_variable = $p && $p->is_type( 'variable' );
	// Simple products have no options to restrict or display — hide those controls.
	$hide_options = $p && ! $is_variable;
	?>
	<div class="bundle-boss-item-row" data-index="<?php echo esc_attr( $index ); ?>">
		<span class="bundle-boss-item-handle">&#9776;</span>

		<span class="bundle-boss-select-wrap">
			<select name="bundle_items[<?php echo esc_attr( $index ); ?>][product_id]"
					class="bundle-boss-product-select bundle-boss-product-search">
				<?php if ( $p ) : ?>
					<option value="<?php echo esc_attr( $product_id ); ?>" selected>
						<?php echo esc_html( sprintf( '%s (#%d)', $p->get_name(), $product_id ) ); ?>
					</option>
				<?php endif; ?>
			</select>
		</span>

		<span class="bb-row-qty">
			<label for="bundle_items_<?php echo esc_attr( $index ); ?>_qty"><?php esc_html_e( 'Qty', 'bundle-boss' ); ?></label>
			<input type="number"
					id="bundle_items_<?php echo esc_attr( $index ); ?>_qty"
					name="bundle_items[<?php echo esc_attr( $index ); ?>][min_quantity]"
					class="bundle-boss-min-qty"
					value="<?php echo esc_attr( $min_qty ); ?>"
					min="1" step="1">
			<label><?php esc_html_e( 'Max', 'bundle-boss' ); ?></label>
			<input type="number"
					name="bundle_items[<?php echo esc_attr( $index ); ?>][max_quantity]"
					class="bundle-boss-max-qty"
					value="<?php echo esc_attr( $max_qty ?: '' ); ?>"
					placeholder="&#8734;"
					min="0" step="1">
			<?php bundle_boss_help_tip( __( 'How many of this item are in the bundle. The same Qty and Max is a fixed amount; a higher Max lets the customer choose how many. Leave Max blank for no limit.', 'bundle-boss' ) ); ?>
		</span>

		<button type="button" class="bb-row-more" aria-expanded="false">
			<?php esc_html_e( 'More options', 'bundle-boss' ); ?>
		</button>

		<button type="button" class="bb-row-trash bundle-boss-remove-item"
				aria-label="<?php esc_attr_e( 'Remove product', 'bundle-boss' ); ?>"
				title="<?php esc_attr_e( 'Remove product', 'bundle-boss' ); ?>">
			<span class="dashicons dashicons-trash" aria-hidden="true"></span>
		</button>

		<div class="bb-row-extra" hidden>
			<label class="bundle-boss-optional-label bb-extra-field">
				<input type="checkbox"
						name="bundle_items[<?php echo esc_attr( $index ); ?>][optional]"
						value="1"
						<?php checked( $optional ); ?>>
				<?php esc_html_e( 'Optional (the customer can leave it out)', 'bundle-boss' ); ?>
			</label>

			<label class="bundle-boss-hideimg-label bb-extra-field">
				<input type="checkbox"
						name="bundle_items[<?php echo esc_attr( $index ); ?>][slot_hide_image]"
						value="1"
						<?php checked( ! empty( $item['slot_hide_image'] ) ); ?>>
				<?php esc_html_e( "Hide this item's image", 'bundle-boss' ); ?>
			</label>

			<label class="bundle-boss-hideprice-label bb-extra-field">
				<input type="checkbox"
						name="bundle_items[<?php echo esc_attr( $index ); ?>][hide_item_prices]"
						value="1"
						<?php checked( ! empty( $item['hide_item_prices'] ) ); ?>>
				<?php esc_html_e( "Hide this item's price (the bundle total still shows)", 'bundle-boss' ); ?>
			</label>

			<span class="bundle-boss-display-label bb-extra-field<?php echo $hide_options ? ' is-hidden' : ''; ?>">
				<?php esc_html_e( 'Show the options as', 'bundle-boss' ); ?>
				<select name="bundle_items[<?php echo esc_attr( $index ); ?>][variation_display]"
						class="bundle-boss-var-display">
					<option value="pills" <?php selected( $var_display, 'pills' ); ?>><?php esc_html_e( 'Buttons', 'bundle-boss' ); ?></option>
					<option value="dropdown" <?php selected( $var_display, 'dropdown' ); ?>><?php esc_html_e( 'Dropdown', 'bundle-boss' ); ?></option>
				</select>
			</span>

			<div class="bundle-boss-allowed-variations-wrap<?php echo $is_variable ? '' : ' is-empty'; ?>"
				data-index="<?php echo esc_attr( $index ); ?>">
				<?php
				if ( $is_variable ) {
					bundle_boss_render_allowed_variations( $index, $p, $allowed );
				}
				?>
			</div>

			<?php
			/**
			 * Append per-item fields (Builder: personalisation config). No-op with
			 * no subscriber; the row renders unchanged without it.
			 */
			do_action( 'bundle_boss_after_item_row_fields', $index, $item );
			?>
		</div>
	</div>
	<?php
}

function bundle_boss_render_allowed_variations( $index, WC_Product_Variable $product, array $allowed ) {
	$attributes = $product->get_variation_attributes();
	if ( empty( $attributes ) ) {
		return;
	}

	echo '<p class="bundle-boss-allowed-label">'
		. esc_html__( 'Restrict options', 'bundle-boss' )
		. ' <span class="bundle-boss-allowed-hint">'
		. esc_html__( '(leave all unselected to allow everything)', 'bundle-boss' )
		. '</span></p>';
	echo '<div class="bundle-boss-attr-row">';

	foreach ( $attributes as $attr_name => $options ) {
		$attr_slug   = sanitize_title( $attr_name );
		$taxonomy    = strpos( $attr_name, 'pa_' ) === 0 ? $attr_name : '';
		$saved       = $allowed[ $attr_slug ] ?? array();
		$count       = count( $saved );
		$status_text = $count > 0
			/* translators: %d: number of selected options */
			? sprintf( _n( '%d selected', '%d selected', $count, 'bundle-boss' ), $count )
			: esc_html__( 'all', 'bundle-boss' );
		$show_search = count( $options ) > 8;

		echo '<div class="bundle-boss-attr-picker-wrap">';

		// Trigger button
		echo '<button type="button" class="bundle-boss-picker-trigger" aria-haspopup="true" aria-expanded="false">';
		echo '<span class="bundle-boss-picker-attr-name">' . esc_html( wc_attribute_label( $attr_name ) ) . '</span>';
		echo '<span class="bundle-boss-picker-status' . ( $count > 0 ? ' has-selection' : '' ) . '">'
			. esc_html( $status_text ) . '</span>';
		echo '<span class="bundle-boss-picker-arrow"></span>';
		echo '</button>';

		// Dropdown panel (hidden by default)
		echo '<div class="bundle-boss-picker-dropdown" hidden>';

		if ( $show_search ) {
			echo '<div class="bundle-boss-picker-search-wrap">';
			echo '<input type="text" class="bundle-boss-picker-search" placeholder="'
				. esc_attr__( 'Filter…', 'bundle-boss' ) . '">';
			echo '</div>';
		}

		echo '<div class="bundle-boss-attr-options">';

		foreach ( $options as $option_slug ) {
			$slug    = sanitize_title( $option_slug );
			$display = $option_slug;
			if ( $taxonomy ) {
				$term = get_term_by( 'slug', $slug, $taxonomy );
				if ( $term ) {
					$display = $term->name;
				}
			}
			$is_checked = in_array( $slug, $saved, true );
			$field      = 'bundle_items[' . $index . '][allowed_attributes][' . $attr_slug . '][]';

			echo '<label class="bundle-boss-option' . ( $is_checked ? ' is-checked' : '' ) . '">';
			echo '<input type="checkbox" name="' . esc_attr( $field ) . '" value="' . esc_attr( $slug ) . '"'
				. checked( $is_checked, true, false ) . '>';
			echo '<span class="bundle-boss-option-check"></span>';
			echo '<span class="bundle-boss-option-label">' . esc_html( $display ) . '</span>';
			echo '</label>';
		}

		echo '</div></div></div>'; // .bundle-boss-attr-options / .bundle-boss-picker-dropdown / .bundle-boss-attr-picker-wrap
	}

	echo '</div>'; // .bundle-boss-attr-row
}

// -----------------------------------------------------------------
// Render the Bundle Pricing panel
// -----------------------------------------------------------------

add_action( 'woocommerce_product_data_panels', 'bundle_boss_render_pricing_panel' );

function bundle_boss_render_pricing_panel() {
	global $post;
	$product   = wc_get_product( $post->ID );
	$is_bundle = $product && $product->is_type( 'bundle' );
	$discount  = $is_bundle ? $product->get_bundle_discount() : 0;
	$tiers     = $is_bundle ? $product->get_bundle_price_tiers() : array();
	?>
	<div id="bundle_pricing_data" class="panel woocommerce_options_panel">

		<!-- Pricing mode + base discount / fixed price -->
		<div class="options_group">
			<?php
			$pricing_mode    = $is_bundle ? $product->get_bundle_pricing_mode() : 'discount';
			$fixed_price     = $is_bundle ? $product->get_bundle_fixed_price() : 0;
			$discount_amount = $is_bundle ? $product->get_bundle_discount_amount() : 0;
			woocommerce_wp_select(
				array(
					'id'          => '_bundle_pricing_mode',
					'label'       => __( 'How to price it', 'bundle-boss' ),
					'description' => __( 'A discount off the chosen items added up, or one fixed price whatever the customer picks.', 'bundle-boss' ),
					'desc_tip'    => true,
					'options'     => array(
						'discount' => __( 'A percentage off the items', 'bundle-boss' ),
						'amount'   => __( 'A set amount off the items', 'bundle-boss' ),
						'fixed'    => __( 'One fixed price', 'bundle-boss' ),
					),
					'value'       => $pricing_mode,
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'                => '_bundle_discount',
					'label'             => __( 'Bundle discount (%)', 'bundle-boss' ),
					'description'       => __( 'The price is the chosen items added up, minus this. 0 means no discount.', 'bundle-boss' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'custom_attributes' => array(
						'min'  => 0,
						'max'  => 100,
						'step' => 0.01,
					),
					'value'             => $discount,
					'wrapper_class'     => 'bb-show-if-mode-discount',
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'                => '_bundle_fixed_price',
					/* translators: %s: currency symbol */
					'label'             => sprintf( __( 'Bundle price (%s)', 'bundle-boss' ), get_woocommerce_currency_symbol() ),
					'description'       => __( 'The bundle always sells for this price, regardless of which options the customer chooses.', 'bundle-boss' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'custom_attributes' => array(
						'min'  => 0,
						'step' => 0.01,
					),
					'value'             => $fixed_price ?: '',
					'wrapper_class'     => 'bb-show-if-mode-fixed',
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'                => '_bundle_discount_amount',
					/* translators: %s: currency symbol */
					'label'             => sprintf( __( 'Amount off (%s)', 'bundle-boss' ), get_woocommerce_currency_symbol() ),
					'description'       => __( 'The price is the chosen items added up, minus this fixed amount. 0 means no discount.', 'bundle-boss' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'custom_attributes' => array(
						'min'  => 0,
						'step' => 0.01,
					),
					'value'             => $discount_amount ?: '',
					'wrapper_class'     => 'bb-show-if-mode-amount',
				)
			);
			?>
		</div>

		<details class="bundle-boss-pricing-more"<?php echo apply_filters( 'bundle_boss_pricing_more_open', ! empty( $tiers ), $product ) ? ' open' : ''; ?>>
		<summary><?php esc_html_e( 'More pricing options', 'bundle-boss' ); ?></summary>

		<!-- Quantity discounts (tiers) -->
		<div class="options_group">
			<p class="form-field bundle-boss-tiers-heading">
				<strong><?php esc_html_e( 'Bulk discounts', 'bundle-boss' ); ?></strong>
				<span class="description"><?php esc_html_e( 'Reward buying several bundles at once. Replaces the base discount in discount mode; applied to the fixed price otherwise.', 'bundle-boss' ); ?></span>
			</p>
			<div id="bundle-boss-tiers">
				<?php foreach ( $tiers as $ti => $tier ) : ?>
				<div class="bundle-boss-tier-row">
					<span><?php esc_html_e( 'Buy', 'bundle-boss' ); ?></span>
					<input type="number"
							name="_bundle_price_tiers[<?php echo esc_attr( $ti ); ?>][min_qty]"
							value="<?php echo esc_attr( (int) $tier['min_qty'] ); ?>"
							min="2" step="1" class="bundle-boss-tier-qty">
					<span><?php esc_html_e( 'or more:', 'bundle-boss' ); ?></span>
					<input type="number"
							name="_bundle_price_tiers[<?php echo esc_attr( $ti ); ?>][discount_pct]"
							value="<?php echo esc_attr( (float) $tier['discount_pct'] ); ?>"
							min="0" max="100" step="0.01" class="bundle-boss-tier-pct">
					<span>%</span>
					<button type="button" class="bb-row-trash bundle-boss-remove-tier"
							aria-label="<?php esc_attr_e( 'Remove tier', 'bundle-boss' ); ?>"
							title="<?php esc_attr_e( 'Remove tier', 'bundle-boss' ); ?>">
						<span class="dashicons dashicons-trash" aria-hidden="true"></span>
					</button>
				</div>
				<?php endforeach; ?>
			</div>
			<p>
				<button type="button" class="button" id="bundle-boss-add-tier"><?php esc_html_e( '+ Add Tier', 'bundle-boss' ); ?></button>
			</p>
		</div>

		<?php
		// Advanced pricing rules from modules (Builder: Buy X Get Y) render here,
		// folded with the bulk tiers, so the default Pricing view stays simple.
		do_action( 'bundle_boss_pricing_more_options', $product );
		?>
		</details>

		<!-- Tax. Bundles hide WooCommerce's General tab, so status + class live
		     here. The bundle line is taxed exactly like any product using these. -->
		<div class="options_group">
			<?php
			woocommerce_wp_select(
				array(
					'id'          => '_tax_status',
					'label'       => __( 'Tax status', 'bundle-boss' ),
					'description' => __( 'Whether the bundle is taxed. Choose "None" to make it tax-exempt.', 'bundle-boss' ),
					'desc_tip'    => true,
					'options'     => array(
						'taxable'  => __( 'Taxable', 'bundle-boss' ),
						'shipping' => __( 'Shipping only', 'bundle-boss' ),
						'none'     => _x( 'None', 'Tax status', 'bundle-boss' ),
					),
					'value'       => $is_bundle ? $product->get_tax_status() : 'taxable',
				)
			);
			woocommerce_wp_select(
				array(
					'id'          => '_tax_class',
					'label'       => __( 'Tax class', 'bundle-boss' ),
					'description' => __( 'Which tax-rate table applies. Pick a reduced or zero-rate class for goods taxed below the standard rate. WooCommerce then applies the right rate for each customer\'s country.', 'bundle-boss' ),
					'desc_tip'    => true,
					'options'     => wc_get_product_tax_class_options(),
					'value'       => $is_bundle ? $product->get_tax_class() : '',
				)
			);
			?>
		</div>

	</div>
	<?php
}

// -----------------------------------------------------------------
// Render the Bundle Promotions panel
// -----------------------------------------------------------------

add_action( 'woocommerce_product_data_panels', 'bundle_boss_render_promotions_panel' );

function bundle_boss_render_promotions_panel() {
	global $post;
	$product   = wc_get_product( $post->ID );
	$is_bundle = $product && $product->is_type( 'bundle' );

	// Stored as a single datetime string (YYYY-MM-DDTHH:MM or empty);
	// rendered with flatpickr (single field per moment).
	$raw_start = $is_bundle ? $product->get_meta( '_bundle_sale_start' ) : '';
	$raw_end   = $is_bundle ? $product->get_meta( '_bundle_sale_end' ) : '';
	?>
	<div id="bundle_promotions_data" class="panel woocommerce_options_panel">

		<!-- Sale countdown timer -->
		<div class="options_group">
			<p class="form-field bundle-boss-tiers-heading">
				<strong><?php esc_html_e( 'Sale Countdown Timer', 'bundle-boss' ); ?></strong>
				<span class="description"><?php esc_html_e( 'Shows a live countdown bar on the product page while the sale is active.', 'bundle-boss' ); ?></span>
			</p>

			<p class="form-field bb-datetime-field">
				<label><?php esc_html_e( 'Sale starts', 'bundle-boss' ); ?></label>
				<span class="bb-datetime-wrap">
					<input type="text" name="_bundle_sale_start"
							value="<?php echo esc_attr( $raw_start ); ?>"
							class="bb-datetime-input"
							placeholder="<?php esc_attr_e( 'Select date & time…', 'bundle-boss' ); ?>"
							autocomplete="off">
					<span class="description"><?php esc_html_e( 'Leave blank to start immediately.', 'bundle-boss' ); ?></span>
				</span>
			</p>

			<p class="form-field bb-datetime-field">
				<label><?php esc_html_e( 'Sale ends', 'bundle-boss' ); ?></label>
				<span class="bb-datetime-wrap">
					<input type="text" name="_bundle_sale_end"
							value="<?php echo esc_attr( $raw_end ); ?>"
							class="bb-datetime-input"
							placeholder="<?php esc_attr_e( 'Select date & time…', 'bundle-boss' ); ?>"
							autocomplete="off">
					<span class="description"><?php esc_html_e( 'Countdown runs to this moment.', 'bundle-boss' ); ?></span>
				</span>
			</p>

			<?php $bb_sale_price = ( $is_bundle && method_exists( $product, 'get_bundle_sale_price' ) ) ? $product->get_bundle_sale_price() : 0.0; ?>
			<p class="form-field">
				<label for="_bundle_sale_price">
					<?php
					/* translators: %s: currency symbol */
					printf( esc_html__( 'Sale price (%s)', 'bundle-boss' ), esc_html( get_woocommerce_currency_symbol() ) );
					?>
				</label>
				<input type="text" id="_bundle_sale_price" name="_bundle_sale_price" class="short wc_input_price"
						value="<?php echo esc_attr( $bb_sale_price > 0 ? wc_format_localized_price( $bb_sale_price ) : '' ); ?>">
				<span class="description"><?php esc_html_e( 'Charged instead of the fixed price while the countdown runs, and shown struck through against it. Fixed-price bundles only; leave blank for a countdown with no price change.', 'bundle-boss' ); ?></span>
			</p>

			<p class="form-field">
				<label for="_bundle_hide_sale_badge"><?php esc_html_e( 'Sale badge', 'bundle-boss' ); ?></label>
				<input type="checkbox" id="_bundle_hide_sale_badge" name="_bundle_hide_sale_badge" value="yes"
						<?php checked( $is_bundle && 'yes' === (string) $product->get_meta( '_bundle_hide_sale_badge' ) ); ?>>
				<span class="description"><?php esc_html_e( "Hide the shop's Sale flash on this bundle while the promotion runs. The countdown and the struck-through price stay.", 'bundle-boss' ); ?></span>
			</p>
		</div>

		<!-- You Might Also Like -->
		<div class="options_group">
			<p class="form-field bundle-boss-tiers-heading">
				<strong><?php esc_html_e( 'You Might Also Like', 'bundle-boss' ); ?></strong>
				<span class="description"><?php esc_html_e( 'Other bundles shown in a carousel below this product. Drives cross-sells between bundle pages.', 'bundle-boss' ); ?></span>
			</p>
			<p class="form-field">
				<label for="_bundle_related_ids"><?php esc_html_e( 'Related bundles', 'bundle-boss' ); ?></label>
				<select id="_bundle_related_ids"
						name="_bundle_related_ids[]"
						class="wc-product-search"
						multiple="multiple"
						style="width:50%;"
						data-placeholder="<?php esc_attr_e( 'Search for a bundle…', 'bundle-boss' ); ?>"
						data-action="woocommerce_json_search_products"
						data-exclude="<?php echo esc_attr( $post->ID ); ?>">
					<?php
					$related_ids = $product ? (array) $product->get_meta( '_bundle_related_ids' ) : array();
					foreach ( array_filter( array_map( 'absint', $related_ids ) ) as $rid ) {
						$rp = wc_get_product( $rid );
						if ( $rp ) {
							echo '<option value="' . esc_attr( $rid ) . '" selected>'
								. esc_html( $rp->get_name() . ' (#' . $rid . ')' )
								. '</option>';
						}
					}
					?>
				</select>
			</p>
		</div>

		<?php
		// Modules render extra pricing sections here (Builder: BOGO / Buy X Get Y).
		do_action( 'bundle_boss_after_pricing_panel', $product );
		?>

	</div>
	<?php
}

// -----------------------------------------------------------------
// Help tab: links to the online guides (free core)
// -----------------------------------------------------------------

/** Base URL of the public documentation, filterable for white-labelling. */
function bundle_boss_docs_url( string $path = '' ): string {
	$base = apply_filters( 'bundle_boss_docs_base_url', 'https://getbundleboss.com/docs/' );
	return '' === $path ? $base : trailingslashit( $base ) . ltrim( $path, '/' );
}

// A "Docs" link on the Plugins list row, where people instinctively look.
add_filter( 'plugin_action_links_' . plugin_basename( BUNDLE_BOSS_FILE ), 'bundle_boss_plugin_action_links' );

function bundle_boss_plugin_action_links( $links ) {
	$links[] = sprintf(
		'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
		esc_url( bundle_boss_docs_url() ),
		esc_html__( 'Docs', 'bundle-boss' )
	);
	return $links;
}

// A "Help" tab in the bundle product data panel (only shows for bundles via
// the show_if_bundle class on the tab). Opens a small panel of guide links so
// the docs are reachable from exactly where a merchant builds a bundle.
add_action( 'woocommerce_product_data_panels', 'bundle_boss_render_help_panel' );

function bundle_boss_render_help_panel() {
	$links = array(
		'getting-started/' => __( 'Build your first bundle', 'bundle-boss' ),
		'bundle-items/'    => __( 'Bundle items & quantities', 'bundle-boss' ),
		'pricing/'         => __( 'Pricing & discounts', 'bundle-boss' ),
		'layouts/'         => __( 'Layouts: which one to use', 'bundle-boss' ),
		'swatches/'        => __( 'Colour swatches', 'bundle-boss' ),
		'theming/'         => __( 'Colours & branding', 'bundle-boss' ),
	);
	// Add-ons (the Builder) append guides for their own features.
	$links = apply_filters( 'bundle_boss_help_links', $links );
	?>
	<div id="bundle_help_data" class="panel woocommerce_options_panel">
		<div class="options_group">
			<p class="form-field bundle-boss-tiers-heading">
				<strong><?php esc_html_e( 'Guides & how-tos', 'bundle-boss' ); ?></strong>
				<span class="description"><?php esc_html_e( 'Step-by-step help for every feature. Each link opens in a new tab.', 'bundle-boss' ); ?></span>
			</p>
			<ul class="bundle-boss-help-links">
				<?php foreach ( $links as $path => $label ) : ?>
					<li>
						<a href="<?php echo esc_url( bundle_boss_docs_url( $path ) ); ?>" target="_blank" rel="noopener noreferrer">
							<?php echo esc_html( $label ); ?> <span aria-hidden="true">&#8599;</span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="bundle-boss-help-cta">
				<a class="button" href="<?php echo esc_url( bundle_boss_docs_url() ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'See all guides', 'bundle-boss' ); ?>
				</a>
			</p>
		</div>
	</div>
	<?php
}

// -----------------------------------------------------------------
// Stock cap in the Inventory tab (its natural home — WooCommerce keeps all
// stock controls there; the General tab is hidden for bundles, see product-type.php).
// -----------------------------------------------------------------

add_action( 'woocommerce_product_options_inventory_product_data', 'bundle_boss_render_stock_cap' );

function bundle_boss_render_stock_cap() {
	global $post;
	$product          = wc_get_product( $post->ID );
	$is_bundle        = $product && $product->is_type( 'bundle' );
	$managing         = $is_bundle && $product->managing_stock();
	$stock_qty        = $managing ? (string) $product->get_stock_quantity() : '';
	$low_stock_amount = $is_bundle ? (string) $product->get_low_stock_amount() : '';
	?>
	<div class="options_group show_if_bundle">
		<?php
		woocommerce_wp_checkbox(
			array(
				'id'          => '_bundle_manage_stock',
				'label'       => __( 'Limit total bundles available', 'bundle-boss' ),
				'description' => __( 'Enable stock tracking for this bundle: prevents overselling.', 'bundle-boss' ),
				'desc_tip'    => true,
				'value'       => $managing ? 'yes' : 'no',
			)
		);
		// "Sold individually" — WC gates its own field to simple/variable and the
		// bundle hides it, so expose our own (saved via set_sold_individually). A
		// distinct name avoids the duplicate-name clash noted below.
		woocommerce_wp_checkbox(
			array(
				'id'          => '_bundle_sold_individually',
				'label'       => __( 'Sold individually', 'bundle-boss' ),
				'description' => __( 'Limit purchases to one of this bundle per order.', 'bundle-boss' ),
				'desc_tip'    => true,
				'value'       => ( $is_bundle && $product->is_sold_individually() ) ? 'yes' : 'no',
			)
		);
		?>
		<div id="bundle-boss-stock-cap-wrap" <?php echo $managing ? '' : 'style="display:none;"'; ?>>
			<?php
			// Field names deliberately differ from WC core's _stock / _low_stock_amount:
			// WC renders its (hidden) Inventory tab inputs in the same form, and
			// duplicate names mean the stale hidden value wins in $_POST.
			woocommerce_wp_text_input(
				array(
					'id'                => '_bundle_stock',
					'label'             => __( 'Stock quantity', 'bundle-boss' ),
					'description'       => __( 'Total number of this bundle that can be sold.', 'bundle-boss' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'custom_attributes' => array(
						'min'  => 0,
						'step' => 1,
					),
					'value'             => $stock_qty,
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'                => '_bundle_low_stock',
					'label'             => __( 'Low stock threshold', 'bundle-boss' ),
					'placeholder'       => (string) get_option( 'woocommerce_notify_low_stock_amount', 2 ),
					'description'       => __( 'Send a low stock notification when stock reaches this level. Leave blank to use the store default.', 'bundle-boss' ),
					'desc_tip'          => true,
					'type'              => 'number',
					'custom_attributes' => array(
						'min'  => -1,
						'step' => 1,
					),
					'value'             => $low_stock_amount,
				)
			);
			?>
		</div>
	</div>
	<?php
}

// -----------------------------------------------------------------
// Shipping tab: bundle weight mode
// -----------------------------------------------------------------

add_action( 'woocommerce_product_options_shipping', 'bundle_boss_render_weight_mode' );

function bundle_boss_render_weight_mode() {
	global $post;
	$product   = wc_get_product( $post->ID );
	$is_bundle = $product && $product->is_type( 'bundle' );
	echo '<div class="show_if_bundle">';
	// Virtual: a digital/service bundle with nothing to ship. The bundle hides
	// WooCommerce's top-of-page Virtual checkbox, so we expose it here.
	woocommerce_wp_checkbox(
		array(
			'id'          => '_bundle_virtual',
			'label'       => __( 'Virtual bundle', 'bundle-boss' ),
			'description' => __( 'A digital or service bundle with nothing to ship. Skips shipping and delivery.', 'bundle-boss' ),
			'value'       => ( $is_bundle && $product->is_virtual() ) ? 'yes' : 'no',
		)
	);
	woocommerce_wp_select(
		array(
			'id'          => '_bundle_weight_mode',
			'label'       => __( 'Bundle weight', 'bundle-boss' ),
			'description' => __( 'Automatic: shipping weight is the sum of the weights of the products the customer picked. Manual: always use the weight entered above.', 'bundle-boss' ),
			'desc_tip'    => true,
			'options'     => array(
				'auto'   => __( 'Automatic: sum of chosen products', 'bundle-boss' ),
				'manual' => __( 'Manual: use the weight set above', 'bundle-boss' ),
			),
			'value'       => $is_bundle ? $product->get_bundle_weight_mode() : 'auto',
		)
	);
	echo '</div>';
}

// -----------------------------------------------------------------
// Save
// -----------------------------------------------------------------

// Tax + virtual run on the product object during WooCommerce's own save, so core
// cannot override them afterwards. (Core only reads its standard _virtual field;
// the bundle's Virtual toggle uses a custom name to avoid a duplicate-id clash
// with the hidden top-of-page checkbox. The tax fields use WC's own _tax_status /
// _tax_class names, so core also saves them — we set them here too for safety.)
add_action( 'woocommerce_admin_process_product_object', 'bundle_boss_save_commerce_props' );

function bundle_boss_save_commerce_props( $product ) {
	if ( ! $product instanceof Bundle_Boss_Product_Bundle ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the product-edit nonce before this fires.
	$tax_status = isset( $_POST['_tax_status'] ) ? sanitize_key( wp_unslash( $_POST['_tax_status'] ) ) : 'taxable';
	$product->set_tax_status( in_array( $tax_status, array( 'taxable', 'shipping', 'none' ), true ) ? $tax_status : 'taxable' );
	$tax_class = isset( $_POST['_tax_class'] ) ? sanitize_title( wp_unslash( $_POST['_tax_class'] ) ) : '';
	$product->set_tax_class( in_array( $tax_class, array_keys( wc_get_product_tax_class_options() ), true ) ? $tax_class : '' );
	$product->set_virtual( ! empty( $_POST['_bundle_virtual'] ) );
	$product->set_sold_individually( ! empty( $_POST['_bundle_sold_individually'] ) );
	// phpcs:enable WordPress.Security.NonceVerification.Missing
}

// Hydrate: the mirror of the commerce save above, so wizard edit keeps a bundle's
// tax status/class, virtual flag and sold-individually setting instead of
// resetting them to defaults.
add_filter( 'bundle_boss_hydrate_post', 'bundle_boss_commerce_hydrate_post', 10, 2 );

function bundle_boss_commerce_hydrate_post( array $post, $product ): array {
	$post['_tax_status'] = $product->get_tax_status();
	$post['_tax_class']  = $product->get_tax_class();
	if ( $product->is_virtual() ) {
		$post['_bundle_virtual'] = '1'; // checkbox: emit only when on
	}
	if ( $product->get_sold_individually() ) {
		$post['_bundle_sold_individually'] = '1';
	}
	return $post;
}

// Core's empty-post check refuses to save a post whose title, content and
// excerpt are all empty, and the classic editor reloads with no explanation,
// discarding everything in the panels. A bundle configured in its Bundle
// Items panel is not an empty post: its items are its content. The editor JS
// blocks that submit up front with an explanation; this is the safety net for
// any path that slips past it, so a merchant's configuration is never eaten.
add_filter( 'wp_insert_post_empty_content', 'bundle_boss_items_are_content', 10, 2 );

function bundle_boss_items_are_content( $maybe_empty, $postarr ) {
	if ( ! $maybe_empty || 'product' !== ( $postarr['post_type'] ?? '' ) ) {
		return $maybe_empty;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only peek to classify the save; the product save path verifies its own nonces before anything is written.
	if ( ! empty( $_POST['bundle_items'] ) && 'bundle' === ( $_POST['product-type'] ?? '' ) ) {
		return false;
	}
	return $maybe_empty;
}

add_action( 'woocommerce_process_product_meta', 'bundle_boss_save_product_meta' );

function bundle_boss_save_product_meta( $post_id ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the product-edit nonce before woocommerce_process_product_meta fires.
	// On the first save of a NEW product whose type is being changed to "bundle",
	// wc_get_product() can return a stale cached object of the previous type
	// (e.g. WC_Product_Simple), so an is_type('bundle') guard wrongly bails and
	// drops the bundle items. Trust the posted product-type for this save; only
	// fall back to the stored type when none is posted (quick/bulk edit). Then
	// load a fresh bundle object so the object cache can't mislead us.
	$posted_type = isset( $_POST['product-type'] ) ? sanitize_key( wp_unslash( $_POST['product-type'] ) ) : '';
	if ( '' !== $posted_type ) {
		if ( 'bundle' !== $posted_type ) {
			return;
		}
	} else {
		$existing = wc_get_product( $post_id );
		if ( ! $existing || ! $existing->is_type( 'bundle' ) ) {
			return;
		}
	}
	$product = wc_get_product_object( 'bundle', $post_id );
	if ( ! $product ) {
		return;
	}

	bundle_boss_apply_posted_product_meta( $product );
	$product->recalculate_from_price();
	$product->save();
}

/**
 * Apply the posted bundle fields to a product object WITHOUT saving: the ONE
 * field mapping, shared by the real save above and the editor's live preview
 * (which applies the current form state to an UNSAVED product and renders
 * it). The caller decides persistence — and whether the object even has an id.
 */
function bundle_boss_apply_posted_product_meta( Bundle_Boss_Product_Bundle $product ): void {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- callers verify context (WooCommerce's product-save nonce, or the preview endpoint's own nonce).
	// Layout.
	$layout = isset( $_POST['_bundle_layout'] ) ? sanitize_text_field( wp_unslash( $_POST['_bundle_layout'] ) ) : 'list';
	$product->set_bundle_layout( $layout );

	// Unit layout (how a multi-quantity item is arranged: stacked cards or a table).
	$unit_layout = isset( $_POST['_bundle_unit_layout'] ) ? sanitize_text_field( wp_unslash( $_POST['_bundle_unit_layout'] ) ) : 'stacked';
	$product->set_bundle_unit_layout( $unit_layout );

	// Quantity-grid colour tiles (swatch / name / photo).
	$grid_tile = isset( $_POST['_bundle_grid_tile_style'] ) ? sanitize_text_field( wp_unslash( $_POST['_bundle_grid_tile_style'] ) ) : 'swatch_name';
	$product->set_bundle_grid_tile_style( $grid_tile );

	// Main product image behaviour on the configurator page (show / hero / hide).
	$main_image_mode = sanitize_key( wp_unslash( $_POST['_bundle_main_image_mode'] ?? 'show' ) );
	$product->update_meta_data( '_bundle_main_image_mode', in_array( $main_image_mode, array( 'hero', 'hide' ), true ) ? $main_image_mode : 'show' );

	// Item names linking to their own product pages (opt-in, off by default).
	$product->update_meta_data( '_bundle_link_items', isset( $_POST['_bundle_link_items'] ) ? 'yes' : '' );

	// Shop / archive button label. Blank falls back to the smart default
	// derived from the bundle's shape (see get_default_shop_button_label()).
	$shop_button = isset( $_POST['_bundle_shop_button_text'] ) ? sanitize_text_field( wp_unslash( $_POST['_bundle_shop_button_text'] ) ) : '';
	$product->update_meta_data( '_bundle_shop_button_text', $shop_button );

	// Weight mode (WC core saves the weight/dimensions fields themselves).
	$product->set_bundle_weight_mode( 'manual' === sanitize_key( wp_unslash( $_POST['_bundle_weight_mode'] ?? '' ) ) ? 'manual' : 'auto' );

	// Pricing mode + fixed price.
	$pricing_mode = sanitize_key( wp_unslash( $_POST['_bundle_pricing_mode'] ?? '' ) );
	$product->set_bundle_pricing_mode( $pricing_mode ); // setter coerces to discount | amount | fixed
	$fixed_price = isset( $_POST['_bundle_fixed_price'] ) ? (float) $_POST['_bundle_fixed_price'] : 0;
	$product->set_bundle_fixed_price( max( 0, $fixed_price ) );
	$discount_amount = isset( $_POST['_bundle_discount_amount'] ) ? (float) $_POST['_bundle_discount_amount'] : 0;
	$product->set_bundle_discount_amount( max( 0, $discount_amount ) );
	// A fixed-price bundle with no price would sell for nothing. The field is
	// required client-side; this flags the case server-side too (JS off / programmatic)
	// so the merchant sees a warning after the save completes.
	if ( 'fixed' === $pricing_mode && $fixed_price <= 0 ) {
		set_transient( 'bundle_boss_fixed_price_empty_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
	}

	// Base discount.
	$discount = isset( $_POST['_bundle_discount'] ) ? (float) $_POST['_bundle_discount'] : 0;
	$discount = max( 0, min( 100, $discount ) );
	$product->set_bundle_discount( $discount );

	// Price tiers.
	$raw_tiers = isset( $_POST['_bundle_price_tiers'] ) && is_array( $_POST['_bundle_price_tiers'] )
		? map_deep( wp_unslash( $_POST['_bundle_price_tiers'] ), 'sanitize_text_field' ) : array();
	$tiers     = array();
	foreach ( $raw_tiers as $t ) {
		$min_qty      = max( 2, (int) ( $t['min_qty'] ?? 2 ) );
		$discount_pct = max( 0, min( 100, (float) ( $t['discount_pct'] ?? 0 ) ) );
		$tiers[]      = array(
			'min_qty'      => $min_qty,
			'discount_pct' => $discount_pct,
		);
	}
	usort( $tiers, fn( $a, $b ) => $a['min_qty'] <=> $b['min_qty'] );
	$product->set_bundle_price_tiers( $tiers );

	// Sale period — single datetime string per field (flatpickr submits
	// YYYY-MM-DDTHH:MM); anything malformed is discarded.
	$bb_sanitize_datetime = function ( string $value ): string {
		$value = sanitize_text_field( $value );
		return preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ? $value : '';
	};
	$sale_start           = $bb_sanitize_datetime( sanitize_text_field( wp_unslash( $_POST['_bundle_sale_start'] ?? '' ) ) );
	$sale_end             = $bb_sanitize_datetime( sanitize_text_field( wp_unslash( $_POST['_bundle_sale_end'] ?? '' ) ) );
	$prev_end             = (string) $product->get_meta( '_bundle_sale_end' );
	$product->update_meta_data( '_bundle_sale_start', $sale_start );
	$product->update_meta_data( '_bundle_sale_end', $sale_end );

	// Promotion sale price: charged instead of the fixed price while the
	// countdown runs. Stored as a plain decimal; the engine ignores it for
	// non-fixed pricing modes.
	$product->set_bundle_sale_price( (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['_bundle_sale_price'] ?? '' ) ) ) );
	$product->update_meta_data( '_bundle_hide_sale_badge', isset( $_POST['_bundle_hide_sale_badge'] ) ? 'yes' : '' );

	// Progress-bar anchor: with an end but no explicit start, the bar
	// measures from the moment the sale went live — i.e. this save. Kept
	// across later saves while the same sale runs; cleared when a real
	// start exists or the sale is removed; re-anchored when a finished
	// sale is replaced by a new one.
	$anchor = (string) $product->get_meta( '_bundle_sale_anchor' );
	if ( ! $sale_end || $sale_start ) {
		$product->update_meta_data( '_bundle_sale_anchor', '' );
	} elseif ( ! $anchor || ( $prev_end && strtotime( $prev_end ) < current_time( 'timestamp' ) ) ) { // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- sale fields are site-local naive datetimes; this deliberately pairs with strtotime() on them.
		$product->update_meta_data( '_bundle_sale_anchor', current_time( 'Y-m-d\TH:i' ) );
	}

	// Related bundles.
	$related_raw = isset( $_POST['_bundle_related_ids'] ) ? map_deep( (array) wp_unslash( $_POST['_bundle_related_ids'] ), 'absint' ) : array();
	$related_ids = array_values( array_filter( array_map( 'absint', $related_raw ) ) );
	$product->update_meta_data( '_bundle_related_ids', $related_ids );

	// Bundle items.
	$raw_items = isset( $_POST['bundle_items'] ) && is_array( $_POST['bundle_items'] )
		? map_deep( wp_unslash( $_POST['bundle_items'] ), 'sanitize_textarea_field' ) : array();

	// Guard against a silently truncated POST. A very large bundle on a host with
	// a low max_input_vars can have trailing item rows dropped by PHP at request
	// parse time; persisting that would overwrite the saved bundle with a partial
	// set. The editor records how many rows it submitted (bundle_items_count, set
	// before the rows so it survives truncation); if fewer arrived, keep the saved
	// items and warn the merchant rather than save the truncated set.
	$expected_items = isset( $_POST['bundle_items_count'] ) ? (int) $_POST['bundle_items_count'] : 0;
	if ( $expected_items > 0 && count( $raw_items ) < $expected_items ) {
		set_transient(
			'bundle_boss_items_truncated_' . get_current_user_id(),
			array( count( $raw_items ), $expected_items ),
			MINUTE_IN_SECONDS
		);
		// The other fields set above are few and survive; the caller persists
		// them. The items must not be overwritten with the partial set (an
		// existing product keeps its saved items).
		return;
	}

	$items = array();
	foreach ( $raw_items as $item ) {
		// Modules may claim and sanitize an entire raw row (e.g. choice slots).
		$claimed = apply_filters( 'bundle_boss_sanitize_item_row', null, $item );
		if ( is_array( $claimed ) ) {
			$items[] = apply_filters( 'bundle_boss_save_item', $claimed, $item );
			continue;
		}

		$product_id = (int) ( $item['product_id'] ?? 0 );
		if ( ! $product_id ) {
			continue;
		}
		$min_qty = max( 1, (int) ( $item['min_quantity'] ?? 1 ) );
		// Blank (or 0) max means "no limit".
		$raw_max     = $item['max_quantity'] ?? '';
		$max_qty     = ( '' === $raw_max || 0 === (int) $raw_max ) ? 0 : max( $min_qty, (int) $raw_max );
		$optional    = ! empty( $item['optional'] );
		$hide_image  = ! empty( $item['slot_hide_image'] );
		$var_display = ( ( $item['variation_display'] ?? '' ) === 'dropdown' ) ? 'dropdown' : 'pills';

		$allowed = array();
		if ( ! empty( $item['allowed_attributes'] ) && is_array( $item['allowed_attributes'] ) ) {
			foreach ( $item['allowed_attributes'] as $attr_slug => $values ) {
				$attr_slug             = sanitize_title( $attr_slug );
				$allowed[ $attr_slug ] = array_map( 'sanitize_title', (array) $values );
			}
		}

		$built = array(
			'product_id'         => $product_id,
			'quantity'           => $min_qty,
			'min_quantity'       => $min_qty,
			'max_quantity'       => $max_qty,
			'optional'           => $optional,
			'slot_hide_image'    => $hide_image,
			'hide_item_prices'   => ! empty( $item['hide_item_prices'] ),
			'allowed_attributes' => $allowed,
			'variation_display'  => $var_display,
		);

		// Modules may enrich the saved item (Builder: personalisation add-ons).
		$items[] = apply_filters( 'bundle_boss_save_item', $built, $item );
	}

	$product->set_bundle_items( $items );
	// phpcs:enable
}

/**
 * Rebuild the COMPLETE editor $_POST from a saved bundle — the exact inverse of
 * bundle_boss_apply_posted_product_meta() above. The wizard's edit mode submits
 * this full form and overlays only the fields it changed, so re-saving an
 * existing bundle can never reset the settings the wizard doesn't expose
 * (tiers, weight mode, sale window, and — via the filter below — gift, BOGO,
 * FBT, conditional rules, choice slots). Every key apply_posted() reads, this
 * emits. RULE: any feature that adds a save field MUST add its hydrate key here
 * (its own file, via the filter), or wizard-edit will silently drop it.
 *
 * @return array<string,mixed> A $_POST-shaped array.
 */
function bundle_boss_hydrate_post_from_bundle( Bundle_Boss_Product_Bundle $product ): array {
	$post = array(
		'product-type'            => 'bundle',
		'_bundle_layout'          => $product->get_bundle_layout(),
		'_bundle_unit_layout'     => $product->get_bundle_unit_layout(),
		'_bundle_grid_tile_style' => $product->get_bundle_grid_tile_style(),
		'_bundle_main_image_mode' => (string) ( $product->get_meta( '_bundle_main_image_mode' ) ?: 'show' ),
		'_bundle_weight_mode'     => 'manual' === $product->get_bundle_weight_mode() ? 'manual' : 'auto',
		'_bundle_pricing_mode'    => $product->get_bundle_pricing_mode(),
		'_bundle_fixed_price'     => $product->get_bundle_fixed_price(),
		'_bundle_discount_amount' => $product->get_bundle_discount_amount(),
		'_bundle_discount'        => $product->get_bundle_discount(),
		'_bundle_sale_start'      => (string) $product->get_meta( '_bundle_sale_start' ),
		'_bundle_sale_end'        => (string) $product->get_meta( '_bundle_sale_end' ),
		'_bundle_sale_price'      => $product->get_bundle_sale_price(),
	);

	// link_items is an isset() checkbox on save: emit the key only when on.
	if ( 'yes' === (string) $product->get_meta( '_bundle_link_items' ) ) {
		$post['_bundle_link_items'] = 'yes';
	}
	// Same isset() checkbox shape for the sale-badge opt-out.
	if ( 'yes' === (string) $product->get_meta( '_bundle_hide_sale_badge' ) ) {
		$post['_bundle_hide_sale_badge'] = 'yes';
	}
	// Custom shop-button label, emitted only when the merchant set one, so
	// editing a bundle in the wizard keeps it (blank uses the smart default).
	$bb_shop_button = (string) $product->get_meta( '_bundle_shop_button_text' );
	if ( '' !== $bb_shop_button ) {
		$post['_bundle_shop_button_text'] = $bb_shop_button;
	}

	// Tiers: mirror the row shape apply_posted() expects; omit when none.
	$tiers = array();
	foreach ( (array) $product->get_bundle_price_tiers() as $t ) {
		$tiers[] = array(
			'min_qty'      => (int) ( $t['min_qty'] ?? 2 ),
			'discount_pct' => (float) ( $t['discount_pct'] ?? 0 ),
		);
	}
	if ( $tiers ) {
		$post['_bundle_price_tiers'] = $tiers;
	}

	$related = array_values( array_filter( array_map( 'absint', (array) $product->get_meta( '_bundle_related_ids' ) ) ) );
	if ( $related ) {
		$post['_bundle_related_ids'] = $related;
	}

	// Items: reverse each saved item into a bundle_items row. A module that
	// claimed a row on save (e.g. a choice slot) re-emits it via the filter.
	$rows                       = bundle_boss_hydrate_item_rows( $product );
	$post['bundle_items']       = $rows;
	$post['bundle_items_count'] = count( $rows );

	/**
	 * Premium features contribute their own posted keys here, each reading its
	 * saved meta — the mirror of its woocommerce_process_product_meta save, so
	 * wizard edit never drops a feature the core doesn't know about.
	 *
	 * @param array<string,mixed>          $post    The hydrated $_POST so far.
	 * @param Bundle_Boss_Product_Bundle   $product The saved bundle.
	 */
	return apply_filters( 'bundle_boss_hydrate_post', $post, $product );
}

/**
 * A saved bundle's items as the raw bundle_items rows the editor would post —
 * one COMPLETE, opaque row per item (choice slots via bundle_boss_hydrate_item_row,
 * personalisation via bundle_boss_hydrate_item_addons). Wizard edit carries these
 * rows through untouched, which is what makes item add/remove safe: an existing
 * item's slot config and add-ons ride inside its own row.
 *
 * @return array<int,array<string,mixed>>
 */
function bundle_boss_hydrate_item_rows( Bundle_Boss_Product_Bundle $product ): array {
	$rows = array();
	foreach ( (array) $product->get_bundle_items() as $item ) {
		$row = apply_filters( 'bundle_boss_hydrate_item_row', null, $item, $product );
		if ( ! is_array( $row ) ) {
			$pid = (int) ( $item['product_id'] ?? 0 );
			if ( ! $pid ) {
				continue;
			}
			$max = (int) ( $item['max_quantity'] ?? 0 );
			$row = array(
				'product_id'        => $pid,
				'min_quantity'      => (int) ( $item['min_quantity'] ?? 1 ),
				'max_quantity'      => $max > 0 ? $max : '', // blank means no limit
				'variation_display' => ( ( $item['variation_display'] ?? '' ) === 'dropdown' ) ? 'dropdown' : 'pills',
			);
			if ( ! empty( $item['optional'] ) ) {
				$row['optional'] = 'yes';
			}
			if ( ! empty( $item['slot_hide_image'] ) ) {
				$row['slot_hide_image'] = 'yes';
			}
			if ( ! empty( $item['hide_item_prices'] ) ) {
				$row['hide_item_prices'] = '1';
			}
			if ( ! empty( $item['allowed_attributes'] ) && is_array( $item['allowed_attributes'] ) ) {
				$row['allowed_attributes'] = $item['allowed_attributes'];
			}
		}
		// Enrichers (e.g. personalisation add-ons) add their own raw fields onto
		// the row, mirroring the bundle_boss_save_item pass that enriched it on save.
		$row    = apply_filters( 'bundle_boss_hydrate_item_addons', $row, $item, $product );
		$rows[] = $row;
	}
	return $rows;
}

// -----------------------------------------------------------------
// Stock cap: set props on WC's product object just before WC saves it.
// This hook fires inside WC_Meta_Box_Product_Data::save() after WC has
// applied its own (hidden, stale) Inventory tab fields — so our values
// win, get persisted in WC's single save(), and the product meta lookup
// table stays in sync. Avoids the "stock has not been updated because
// the value has changed since editing" error caused by out-of-band
// meta writes.
// -----------------------------------------------------------------

add_action( 'woocommerce_admin_process_product_object', 'bundle_boss_process_stock_props' );

function bundle_boss_process_stock_props( $product ) {
	if ( ! $product->is_type( 'bundle' ) ) {
		return;
	}

	if ( ! empty( $_POST['_bundle_manage_stock'] ) ) {
		$stock_qty = max( 0, absint( wp_unslash( $_POST['_bundle_stock'] ?? 0 ) ) );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $stock_qty );
		$product->set_stock_status( $stock_qty > 0 ? 'instock' : 'outofstock' );

		$low_stock_raw = trim( sanitize_text_field( wp_unslash( $_POST['_bundle_low_stock'] ?? '' ) ) );
		$product->set_low_stock_amount( $low_stock_raw !== '' ? (int) $low_stock_raw : '' );
	} else {
		$product->set_manage_stock( false );
		$product->set_stock_status( 'instock' );
	}
}
// phpcs:enable WordPress.Security.NonceVerification.Missing

// Hydrate: the mirror of the stock save above, so wizard edit keeps a bundle's
// stock management, quantity and low-stock threshold instead of clearing them.
add_filter( 'bundle_boss_hydrate_post', 'bundle_boss_stock_hydrate_post', 10, 2 );

function bundle_boss_stock_hydrate_post( array $post, $product ): array {
	if ( $product->get_manage_stock() ) {
		$post['_bundle_manage_stock'] = '1';
		$post['_bundle_stock']        = max( 0, (int) $product->get_stock_quantity() );
		$low                          = $product->get_low_stock_amount();
		$post['_bundle_low_stock']    = ( '' === $low || null === $low ) ? '' : (string) (int) $low;
	}
	// Unmanaged: omit the key so the save's else-branch leaves it unmanaged.
	return $post;
}

// -----------------------------------------------------------------
// Admin scripts + styles
// -----------------------------------------------------------------

add_action( 'admin_enqueue_scripts', 'bundle_boss_admin_enqueue' );

function bundle_boss_admin_enqueue( $hook ) {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		return;
	}
	global $post;
	if ( ! $post || $post->post_type !== 'product' ) {
		return;
	}

	wp_enqueue_script(
		'bundle-boss-flatpickr',
		BUNDLE_BOSS_URL . 'js/vendor/flatpickr.min.js',
		array(),
		'4.6.13',
		true
	);

	wp_enqueue_style(
		'bundle-boss-flatpickr',
		BUNDLE_BOSS_URL . 'css/vendor/flatpickr.min.css',
		array(),
		'4.6.13'
	);

	wp_enqueue_script(
		'bundle-boss-admin',
		BUNDLE_BOSS_URL . 'js/admin.js',
		array( 'jquery', 'select2', 'jquery-ui-sortable', 'bundle-boss-flatpickr' ),
		bundle_boss_asset_version( 'js/admin.js' ),
		true
	);

	wp_localize_script(
		'bundle-boss-admin',
		'bundleBossAdmin',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'bundle_boss_admin' ),
			'i18n'    => array(
				'searchProduct' => __( 'Search for a product…', 'bundle-boss' ),
				'all'           => __( 'all', 'bundle-boss' ),
				'confirmRemove' => __( 'Remove this item from the bundle?', 'bundle-boss' ),
				'nameFirst'     => __( 'Give the bundle a name before publishing. WordPress will not save a product with no name and no description, and everything set up below would be lost.', 'bundle-boss' ),
				'customerPicks' => __( 'Customer picks', 'bundle-boss' ),
				/* translators: %s: an option value, e.g. "100g" */
				'always'        => __( 'Always %s', 'bundle-boss' ),
				/* translators: %s: the option type, e.g. "Size" */
				'attrDefault'   => __( '%s: default', 'bundle-boss' ),
			),
		)
	);

	wp_enqueue_style(
		'bundle-boss-admin',
		BUNDLE_BOSS_URL . 'css/admin.css',
		array(),
		bundle_boss_asset_version( 'css/admin.css' )
	);
}

// -----------------------------------------------------------------
// AJAX: product search (used by Select2 in admin row)
// -----------------------------------------------------------------

// -----------------------------------------------------------------
// Admin notice: a Fixed-price bundle was saved with an empty price
// -----------------------------------------------------------------

add_action( 'admin_notices', 'bundle_boss_fixed_price_empty_notice' );

function bundle_boss_fixed_price_empty_notice() {
	$key = 'bundle_boss_fixed_price_empty_' . get_current_user_id();
	if ( ! get_transient( $key ) ) {
		return;
	}
	delete_transient( $key );
	printf(
		'<div class="notice notice-warning is-dismissible"><p><strong>%s</strong> %s</p></div>',
		esc_html__( 'BundleBoss:', 'bundle-boss' ),
		esc_html__( 'This bundle uses "Fixed bundle price" but the price is empty, so it would sell for nothing. Set a fixed price, or switch to "Percentage discount".', 'bundle-boss' )
	);
}

// -----------------------------------------------------------------
// Admin notice: the bundle POST was truncated (low max_input_vars)
// -----------------------------------------------------------------

add_action( 'admin_notices', 'bundle_boss_items_truncated_notice' );

function bundle_boss_items_truncated_notice() {
	$key  = 'bundle_boss_items_truncated_' . get_current_user_id();
	$data = get_transient( $key );
	if ( ! $data ) {
		return;
	}
	delete_transient( $key );
	$received = isset( $data[0] ) ? (int) $data[0] : 0;
	$expected = isset( $data[1] ) ? (int) $data[1] : 0;
	printf(
		'<div class="notice notice-error is-dismissible"><p><strong>%s</strong> %s</p></div>',
		esc_html__( 'BundleBoss:', 'bundle-boss' ),
		sprintf(
			/* translators: 1: number of items the server received, 2: number the editor sent */
			esc_html__( 'This bundle is too large for your server to save in one request (it received %1$d of %2$d items), so your change was not saved and the existing items were kept. Ask your host to raise the PHP "max_input_vars" setting, or split the bundle into fewer items.', 'bundle-boss' ),
			absint( $received ),
			absint( $expected )
		)
	);
}

// -----------------------------------------------------------------
// Admin notice: a fixed-price box whose minimum sits below its maximum
// lets customers check out under-filled at the full price (seen live:
// a "choose 1 to 16" hamper selling 2 sweets at the full £19.99).
// Almost always a misconfiguration — nudge, never block.
// -----------------------------------------------------------------

add_action( 'woocommerce_process_product_meta', 'bundle_boss_box_underfill_check', 30 );

function bundle_boss_box_underfill_check( $post_id ) {
	$product = wc_get_product( $post_id );
	if ( ! $product
		|| ! $product->is_type( 'bundle' )
		|| ! method_exists( $product, 'get_bundle_pricing_mode' )
		|| 'fixed' !== $product->get_bundle_pricing_mode() ) {
		return;
	}
	foreach ( $product->get_bundle_items() as $item ) {
		// Box bounds are pure item data, so this stays quiet (and safe) on
		// free builds where boxes never occur.
		$min = (int) ( $item['box_min'] ?? 0 );
		$max = (int) ( $item['box_max'] ?? 0 );
		if ( $max > 0 && $min > 0 && $min < $max ) {
			set_transient( 'bundle_boss_box_underfill_' . get_current_user_id(), array( $min, $max ), MINUTE_IN_SECONDS );
			return;
		}
	}
}

// -----------------------------------------------------------------
// Admin notice: a fixed-price bundle offering variation options whose
// prices span a wide range (and nothing restricting them) sells every
// option at the same price — seen live: a £20 bundle offering the same
// sweet at 100g (£1) and 1kg (£20). Warn with the range; the fix is
// the option restrictions on the slot (or a restriction on the item).
// -----------------------------------------------------------------

add_action( 'woocommerce_process_product_meta', 'bundle_boss_price_spread_check', 30 );

function bundle_boss_price_spread_check( $post_id ) {
	$product = wc_get_product( $post_id );
	if ( ! $product
		|| ! $product->is_type( 'bundle' )
		|| ! method_exists( $product, 'get_bundle_pricing_mode' )
		|| 'fixed' !== $product->get_bundle_pricing_mode() ) {
		return;
	}

	foreach ( $product->get_bundle_items() as $item ) {
		$allowed = (array) ( $item['allowed_attributes'] ?? array() );

		// Every product this item can put in front of the customer: the
		// fixed product, or a choice/box pool. Bounded for save-time cost.
		$pids = ! empty( $item['product_id'] )
			? array( (int) $item['product_id'] )
			: ( function_exists( 'bundle_boss_get_choice_pool' ) ? array_slice( bundle_boss_get_choice_pool( $item ), 0, 40 ) : array() );

		foreach ( $pids as $pid ) {
			$p = wc_get_product( $pid );
			if ( ! $p || ! $p->is_type( 'variable' ) ) {
				continue;
			}
			$min = null;
			$max = null;
			foreach ( $p->get_available_variations( 'objects' ) as $v ) {
				// Options the restriction already rules out don't count.
				$blocked = false;
				foreach ( $v->get_variation_attributes() as $attr_slug => $value ) {
					$slug = str_replace( 'attribute_', '', $attr_slug );
					if ( ! empty( $allowed[ $slug ] ) && ! in_array( sanitize_title( (string) $value ), $allowed[ $slug ], true ) ) {
						$blocked = true;
						break;
					}
				}
				if ( $blocked ) {
					continue;
				}
				$price = (float) $v->get_price();
				if ( $price <= 0 ) {
					continue;
				}
				$min = ( null === $min ) ? $price : min( $min, $price );
				$max = ( null === $max ) ? $price : max( $max, $price );
			}
			if ( null !== $min && $max >= 2 * $min ) {
				set_transient(
					'bundle_boss_price_spread_' . get_current_user_id(),
					array( $p->get_name(), $min, $max ),
					MINUTE_IN_SECONDS
				);
				return;
			}
		}
	}
}

add_action( 'admin_notices', 'bundle_boss_price_spread_notice' );

function bundle_boss_price_spread_notice() {
	$key  = 'bundle_boss_price_spread_' . get_current_user_id();
	$data = get_transient( $key );
	if ( ! $data ) {
		return;
	}
	delete_transient( $key );
	printf(
		'<div class="notice notice-warning is-dismissible"><p><strong>%s</strong> %s</p></div>',
		esc_html__( 'BundleBoss:', 'bundle-boss' ),
		sprintf(
			/* translators: 1: product name, 2: cheapest option price, 3: dearest option price */
			esc_html__( 'This bundle has one fixed price, but "%1$s" offers options priced from %2$s to %3$s, so a customer can pick any of them for the same bundle price. If that is not intended, restrict the options on that item (Options customers can pick).', 'bundle-boss' ),
			esc_html( $data[0] ),
			esc_html( wp_strip_all_tags( wc_price( (float) $data[1] ) ) ),
			esc_html( wp_strip_all_tags( wc_price( (float) $data[2] ) ) )
		)
	);
}

add_action( 'admin_notices', 'bundle_boss_box_underfill_notice' );

function bundle_boss_box_underfill_notice() {
	$key  = 'bundle_boss_box_underfill_' . get_current_user_id();
	$data = get_transient( $key );
	if ( ! $data ) {
		return;
	}
	delete_transient( $key );
	printf(
		'<div class="notice notice-warning is-dismissible"><p><strong>%s</strong> %s</p></div>',
		esc_html__( 'BundleBoss:', 'bundle-boss' ),
		sprintf(
			/* translators: 1: the box minimum, 2: the box maximum */
			esc_html__( 'This bundle has a fixed price but its box accepts %1$d to %2$d items, so a customer can check out under-filled at the full price. If the box should always be full, set Minimum items equal to the maximum.', 'bundle-boss' ),
			absint( $data[0] ),
			absint( $data[1] )
		)
	);
}

add_action( 'wp_ajax_bundle_boss_search_products', 'bundle_boss_ajax_search_products' );

function bundle_boss_search_products( string $term, int $page = 1 ): array {
	$term = trim( $term );
	// Whitespace-only input passes Select2's client-side minimum length;
	// without this guard an empty term would match the whole catalogue.
	if ( mb_strlen( $term ) < 2 ) {
		return array(
			'results' => array(),
			'more'    => false,
		);
	}

	// Match the product NAME, SKU, or (for an all-digits term) the product ID,
	// so the "#123" every picker label shows is itself searchable. WooCommerce's
	// default 's' search also matches the description/excerpt, so a short term
	// ("pa") pulls in products whose title does not contain it at all —
	// confusing in a name picker.
	$narrow = function ( $search, $wp_query ) use ( $term ) {
		if ( ! $wp_query->get( 'bb_picker_search' ) ) {
			return $search;
		}
		global $wpdb;
		$like   = '%' . $wpdb->esc_like( $term ) . '%';
		$id_sql = ctype_digit( $term ) ? $wpdb->prepare( " OR {$wpdb->posts}.ID = %d", (int) $term ) : '';
		return $wpdb->prepare(
			" AND ( {$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.ID IN "
			. "( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value LIKE %s )",
			$like,
			$like
		) . $id_sql . ' ) ';
	};
	add_filter( 'posts_search', $narrow, 10, 2 );

	$query = new WP_Query(
		array(
			'post_type'        => 'product',
			'post_status'      => 'publish',
			'posts_per_page'   => 30,
			'paged'            => max( 1, $page ),
			'orderby'          => 'title',
			'order'            => 'ASC',
			'fields'           => 'ids',
			's'                => $term,
			'bb_picker_search' => true,
			'tax_query'        => array(
				array(
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => array( 'simple', 'variable' ),
				),
			),
		)
	);

	remove_filter( 'posts_search', $narrow, 10 );

	$results = array();
	foreach ( $query->posts as $pid ) {
		$p = wc_get_product( $pid );
		if ( $p ) {
			$results[] = array(
				'id'   => $p->get_id(),
				'text' => sprintf( '%s (#%d, %s)', $p->get_name(), $p->get_id(), $p->get_type() ),
			);
		}
	}

	return array(
		'results' => $results,
		'more'    => max( 1, $page ) < (int) $query->max_num_pages,
	);
}

function bundle_boss_ajax_search_products() {
	check_ajax_referer( 'bundle_boss_admin', 'nonce' );
	if ( ! current_user_can( 'edit_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'bundle-boss' ) ), 403 );
	}

	$term = sanitize_text_field( wp_unslash( $_GET['term'] ?? '' ) );
	$page = absint( wp_unslash( $_GET['page'] ?? 1 ) );

	wp_send_json_success( bundle_boss_search_products( $term, $page ) );
}

// -----------------------------------------------------------------
// AJAX: load allowed-variations HTML when admin selects a product
// -----------------------------------------------------------------

add_action( 'wp_ajax_bundle_boss_get_variations_ui', 'bundle_boss_ajax_get_variations_ui' );

function bundle_boss_ajax_get_variations_ui() {
	check_ajax_referer( 'bundle_boss_admin', 'nonce' );
	if ( ! current_user_can( 'edit_products' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'bundle-boss' ) ), 403 );
	}

	$product_id = absint( wp_unslash( $_POST['product_id'] ?? 0 ) );
	$index      = sanitize_text_field( wp_unslash( $_POST['index'] ?? '0' ) );

	if ( ! $product_id ) {
		wp_send_json_success( array( 'html' => '' ) );
	}

	$product = wc_get_product( $product_id );
	if ( ! $product || ! $product->is_type( 'variable' ) ) {
		wp_send_json_success( array( 'html' => '' ) );
	}

	ob_start();
	bundle_boss_render_allowed_variations( $index, $product, array() );
	$html = ob_get_clean();

	wp_send_json_success( array( 'html' => $html ) );
}
