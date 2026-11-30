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
// "Show repeated items as": the choices, and what a new bundle opens on.
// -----------------------------------------------------------------

/**
 * The ways repeated items can be shown, in the order the editor offers them.
 * Pro puts the quantity grid first.
 *
 * @return array<string,string> Value => label.
 */
function bundle_boss_unit_layout_choices(): array {
	return (array) apply_filters(
		'bundle_boss_unit_layout_options',
		array(
			'stacked' => __( 'Stacked', 'bundle-boss' ),
			'cards'   => __( 'Compact cards', 'bundle-boss' ),
			'table'   => __( 'Table', 'bundle-boss' ),
		)
	);
}

/**
 * The picture, the one-line hint and any badge for each layout card, shared by
 * the bundle editor and the wizard so both show the same choice the same way.
 */
function bundle_boss_layout_card_meta(): array {
	return array(
		'compact'      => array(
			'hint'   => __( 'One tidy row per item.', 'bundle-boss' ),
			'wf'     => '<svg viewBox="0 0 100 52"><rect class="wfb" x="8" y="7" width="9" height="9" rx="1.5"/><rect class="wfr" x="21" y="9.5" width="44" height="4" rx="2"/><rect class="wfr" x="80" y="9.5" width="12" height="4" rx="2"/><rect class="wfr" x="8" y="21.5" width="9" height="9" rx="1.5"/><rect class="wfr" x="21" y="24" width="36" height="4" rx="2"/><rect class="wfr" x="80" y="24" width="12" height="4" rx="2"/><rect class="wfr" x="8" y="36" width="9" height="9" rx="1.5"/><rect class="wfr" x="21" y="38.5" width="40" height="4" rx="2"/><rect class="wfr" x="80" y="38.5" width="12" height="4" rx="2"/></svg>',
			'badges' => array_filter( array( bundle_boss_layouts_are_new() ? __( 'New', 'bundle-boss' ) : '', __( 'Recommended', 'bundle-boss' ) ) ),
		),
		'side'         => array(
			'hint'   => __( 'Photos joined by plus signs.', 'bundle-boss' ),
			'wf'     => '<svg viewBox="0 0 100 52"><rect class="wfb" x="8" y="12" width="22" height="22" rx="3"/><path class="wfp" d="M35 23h6M38 20v6"/><rect class="wfr" x="46" y="12" width="22" height="22" rx="3"/><path class="wfp" d="M73 23h6M76 20v6"/><rect class="wfr" x="84" y="12" width="8" height="22" rx="2"/><rect class="wfr" x="8" y="38" width="22" height="3" rx="1.5"/><rect class="wfr" x="46" y="38" width="22" height="3" rx="1.5"/></svg>',
			'badges' => array_filter( array( bundle_boss_layouts_are_new() ? __( 'New', 'bundle-boss' ) : '' ) ),
		),
		'list'         => array(
			'hint' => __( 'Rows, top to bottom.', 'bundle-boss' ),
			'wf'   => '<svg viewBox="0 0 100 52"><rect class="wfb" x="8" y="7" width="84" height="10" rx="2"/><rect class="wfr" x="8" y="22" width="84" height="10" rx="2"/><rect class="wfr" x="8" y="37" width="84" height="10" rx="2"/></svg>',
		),
		'grid'         => array(
			'hint' => __( 'Photo forward, side by side.', 'bundle-boss' ),
			'wf'   => '<svg viewBox="0 0 100 52"><rect class="wfb" x="8" y="6" width="39" height="19" rx="2"/><rect class="wfr" x="53" y="6" width="39" height="19" rx="2"/><rect class="wfr" x="8" y="29" width="39" height="19" rx="2"/><rect class="wfr" x="53" y="29" width="39" height="19" rx="2"/></svg>',
		),
		'stepper'      => array(
			'hint' => __( 'One decision at a time.', 'bundle-boss' ),
			'wf'   => '<svg viewBox="0 0 100 52"><circle class="wfb" cx="14" cy="12" r="5"/><rect class="wfb" x="24" y="8" width="60" height="8" rx="2"/><circle class="wfr" cx="14" cy="28" r="5"/><rect class="wfr" x="24" y="24" width="60" height="8" rx="2"/><circle class="wfr" cx="14" cy="44" r="5"/><rect class="wfr" x="24" y="40" width="60" height="8" rx="2"/></svg>',
		),
		'configurator' => array(
			'hint' => __( 'Options left, order rail right.', 'bundle-boss' ),
			'wf'   => '<svg viewBox="0 0 100 52"><rect class="wfr" x="8" y="6" width="55" height="12" rx="2"/><rect class="wfr" x="8" y="22" width="55" height="12" rx="2"/><rect class="wfr" x="8" y="38" width="55" height="10" rx="2"/><rect class="wfb" x="69" y="6" width="23" height="42" rx="3"/></svg>',
		),
	);
}

/**
 * The layout a bundle being created opens on: Slim list, the one the editor
 * recommends, in the free plugin and Pro alike (6 Nov 2026). A bundle that
 * already exists keeps what it has, including one saved before layouts were
 * stored, which reads as List exactly as its page has always drawn it.
 */
function bundle_boss_new_bundle_layout(): string {
	$layout = (string) apply_filters( 'bundle_boss_new_bundle_layout', 'compact' );
	return array_key_exists( $layout, bundle_boss_layout_choices() ) ? $layout : 'list';
}

/**
 * The layout the editor shows chosen: what the bundle stores, or for a bundle
 * not yet saved the new-bundle default.
 *
 * @param WC_Product|false|null $product The product being edited.
 * @param WP_Post|int|null      $post    Its post.
 */
function bundle_boss_editor_layout( $product, $post ): string {
	if ( 'auto-draft' === get_post_status( $post ) ) {
		return bundle_boss_new_bundle_layout();
	}
	return $product instanceof Bundle_Boss_Product_Bundle ? $product->get_bundle_layout() : 'list';
}

/**
 * How a bundle being created shows repeated items: the quantity grid where it
 * is offered (Pro), otherwise Stacked.
 */
function bundle_boss_new_bundle_unit_layout(): string {
	return isset( bundle_boss_unit_layout_choices()['grid'] ) ? 'grid' : 'stacked';
}

/**
 * What the editor calls a choice row's kind, for a slot saved without a name.
 *
 * @param string $mode 'one', 'many' or 'box'.
 */
function bundle_boss_choice_mode_name( string $mode ): string {
	$names = array(
		'one'  => __( 'Pick one', 'bundle-boss' ),
		'many' => __( 'Pick many', 'bundle-boss' ),
		'box'  => __( 'Build a box', 'bundle-boss' ),
	);
	return $names[ $mode ] ?? $names['one'];
}

/**
 * A Pro item on a site without Pro: drawn as a locked row that says what it
 * is, and kept. The free editor has no controls for a choice slot, so it used
 * to fall through to an empty product search, and Update then dropped the row
 * and everything set on it. The hidden field carries only the row's stored
 * index; the save puts the stored row back, never anything from the form.
 * Remove still takes it out, as for any row.
 *
 * @param int|string $index Row index.
 * @param array      $item  The stored row.
 */
function bundle_boss_render_kept_pro_row( $index, array $item ) {
	$label = (string) ( $item['slot_label'] ?? '' );
	$kind  = bundle_boss_choice_mode_name( (string) ( $item['select_mode'] ?? 'one' ) );
	?>
	<div class="bundle-boss-item-row bb-row-kept" data-index="<?php echo esc_attr( $index ); ?>">
		<span class="bundle-boss-item-handle">&#9776;</span>
		<span class="bb-row-kept-text">
			<strong><?php echo esc_html( '' !== $label ? $label : $kind ); ?></strong>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: the kind of item (Pick one, Pick many, Build a box) */
					__( '%1$s · needs BundleBoss Pro. Kept as it is; shoppers do not see it until Pro is active.', 'bundle-boss' ),
					$kind
				)
			);
			?>
		</span>
		<input type="hidden" name="bundle_items[<?php echo esc_attr( $index ); ?>][bb_kept_row]" value="<?php echo esc_attr( $index ); ?>">
		<button type="button" class="bb-row-trash bundle-boss-remove-item"
				aria-label="<?php esc_attr_e( 'Remove product', 'bundle-boss' ); ?>"
				title="<?php esc_attr_e( 'Remove product', 'bundle-boss' ); ?>">
			<span class="dashicons dashicons-trash" aria-hidden="true"></span>
		</button>
	</div>
	<?php
}

/**
 * The unit layout the editor shows chosen: what the bundle stores, or for a
 * bundle not yet saved the new-bundle default. A bundle saved before the
 * setting existed stores nothing and keeps Stacked, as its page has always
 * drawn it; only a bundle being created opens on the grid.
 *
 * @param WC_Product|false|null $product The product being edited.
 * @param WP_Post|int|null      $post    Its post.
 */
function bundle_boss_editor_unit_layout( $product, $post ): string {
	if ( $product instanceof Bundle_Boss_Product_Bundle && '' !== (string) $product->get_meta( '_bundle_unit_layout' ) ) {
		return $product->get_bundle_unit_layout();
	}
	return 'auto-draft' === get_post_status( $post ) ? bundle_boss_new_bundle_unit_layout() : 'stacked';
}

// -----------------------------------------------------------------
// Render the Bundle Items panel
// -----------------------------------------------------------------

add_action( 'woocommerce_product_data_panels', 'bundle_boss_render_items_panel' );

function bundle_boss_render_items_panel() {
	global $post;
	$product      = wc_get_product( $post->ID );
	$bundle_items = ( $product && $product->is_type( 'bundle' ) ) ? $product->get_bundle_items() : array();
	$layout       = bundle_boss_editor_layout( $product, $post );
	$unit_layout  = bundle_boss_editor_unit_layout( $product, $post );
	$grid_tile    = ( $product && $product->is_type( 'bundle' ) ) ? $product->get_bundle_grid_tile_style() : 'swatch_name';
	$main_image   = ( $product && $product->is_type( 'bundle' ) ) ? bundle_boss_main_image_mode( $product ) : 'show';
	$builder_width = ( $product && $product->is_type( 'bundle' ) ) ? bundle_boss_builder_width( $product ) : 'column';
	?>
	<div id="bundle_items_data" class="panel woocommerce_options_panel">
		<div class="options_group">

			<p class="description bundle-boss-items-intro">
				<?php esc_html_e( 'Add products to this bundle. For variable products, customers configure each unit independently.', 'bundle-boss' ); ?>
				<?php if ( 'auto-draft' === get_post_status( $post ) ) : // a permanent, quiet door to the wizard while CREATING (it builds a new bundle, so it is hidden when editing an existing one) ?>
					<a class="bundle-boss-wizard-link" href="<?php echo esc_url( bundle_boss_wizard_url() ); ?>"><?php esc_html_e( 'Prefer a guided setup? Use the bundle wizard.', 'bundle-boss' ); ?></a>
				<?php endif; ?>
			</p>
			<?php
			// Count of the item rows being submitted, so the save can detect a POST
			// that PHP truncated under a low max_input_vars (which silently drops
			// trailing fields on a very large bundle). Rendered before the rows so it
			// survives truncation; left empty and set by JS to the live count on
			// submit, so it never false-positives when scripts are off.
			?>
			<?php
			// How many of this bundle today's component stock will actually
			// make, and which line runs out first. A stock feed tells a
			// merchant the navy 3XL has forty left; this is the sentence they
			// were trying to work out from it. Silent on a bundle with no
			// items, since there is nothing to count yet.
			if ( $product instanceof WC_Product ) {
				echo bundle_boss_buildable_admin_note( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped at source.
			}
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
					<?php esc_html_e( '+ Add product', 'bundle-boss' ); ?>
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

// -----------------------------------------------------------------
// Render the Bundle Display panel: how the bundle looks on its page.
// Its own tab (his call, 2026-07-18): the fold at the bottom of the
// items panel was too easy to miss, and layouts are a headline
// feature, not a footnote.
// -----------------------------------------------------------------

add_action( 'woocommerce_product_data_panels', 'bundle_boss_render_display_panel' );

function bundle_boss_render_display_panel() {
	global $post;
	$product     = wc_get_product( $post->ID );
	$is_bundle   = $product && $product->is_type( 'bundle' );
	$layout      = bundle_boss_editor_layout( $product, $post );
	$unit_layout = bundle_boss_editor_unit_layout( $product, $post );
	$grid_tile   = $is_bundle ? $product->get_bundle_grid_tile_style() : 'swatch_name';
	$main_image  = $is_bundle ? bundle_boss_main_image_mode( $product ) : 'show';
	$builder_width = $is_bundle ? bundle_boss_builder_width( $product ) : 'column';
	?>
	<div id="bundle_display_data" class="panel woocommerce_options_panel">
		<div class="bb-display-body">

				<div class="bb-disp-block">
					<span class="bb-rex-h"><?php esc_html_e( 'Layout', 'bundle-boss' ); ?>
						<?php bundle_boss_help_tip( apply_filters( 'bundle_boss_layout_help', __( 'How the items are arranged on the product page.', 'bundle-boss' ) ) ); ?>
					</span>
					<select name="_bundle_layout" id="_bundle_layout" class="bb-select-carded" aria-label="<?php esc_attr_e( 'Layout', 'bundle-boss' ); ?>">
						<?php foreach ( bundle_boss_layout_choices() as $bb_layout_value => $bb_layout_choice ) : ?>
							<option value="<?php echo esc_attr( $bb_layout_value ); ?>" <?php selected( $layout, $bb_layout_value ); ?>><?php echo esc_html( $bb_layout_choice['label'] ?? $bb_layout_value ); ?></option>
						<?php endforeach; ?>
						<?php do_action( 'bundle_boss_layout_options', $layout ); // back-compat: add-ons that inject raw options ?>
					</select>
					<?php
					bundle_boss_select_cards(
						'_bundle_layout',
						wp_list_pluck( bundle_boss_layout_choices(), 'label' ),
						bundle_boss_layout_card_meta()
					);
					// Photo row is for a set with nothing to choose (one rule, the
					// same one the shop page reads in bundle_boss_effective_layout).
					// Saved with choices, it says what shoppers see instead.
					$bb_side_falls_back = $is_bundle && $product instanceof Bundle_Boss_Product_Bundle && ! $product->has_nothing_to_choose();
					printf(
						'<p class="bb-layout-note" data-when="side" data-applies="%s"%s>%s</p>',
						$bb_side_falls_back ? '1' : '0',
						( 'side' === $layout && $bb_side_falls_back ) ? '' : ' hidden',
						esc_html__( 'This bundle has things to choose, so shoppers see it as Slim list.', 'bundle-boss' )
					);
					?>
				</div>

				<div class="bb-disp-block bb-needs-variable bb-disp-units">
					<span class="bb-rex-h"><?php esc_html_e( 'Show repeated items as', 'bundle-boss' ); ?>
						<span class="bb-where-tag"><?php esc_html_e( 'for products with choices, in a range or a box', 'bundle-boss' ); ?></span>
						<?php bundle_boss_help_tip( __( 'How a customer sets the options for each unit when buying several of the same product.', 'bundle-boss' ) . ' ' . __( 'In a box with the Gallery, Accordion or Order pad look, Table opens each product to the table and the other choices open the quantity grid.', 'bundle-boss' ) ); ?>
					</span>
					<select name="_bundle_unit_layout" id="_bundle_unit_layout" class="bb-select-carded" aria-label="<?php esc_attr_e( 'Show repeated items as', 'bundle-boss' ); ?>">
						<?php
						$bb_unit_layouts = bundle_boss_unit_layout_choices();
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
					<?php
					bundle_boss_select_cards(
						'_bundle_unit_layout',
						$bb_unit_layouts,
						array(
							'stacked' => array(
								'hint' => __( 'A picker per unit, stacked.', 'bundle-boss' ),
								'wf'   => '<svg viewBox="0 0 100 52"><rect class="wfr" x="8" y="6" width="62" height="10" rx="2"/><rect class="wfb" x="74" y="6" width="18" height="10" rx="2"/><rect class="wfr" x="8" y="21" width="62" height="10" rx="2"/><rect class="wfb" x="74" y="21" width="18" height="10" rx="2"/><rect class="wfr" x="8" y="36" width="62" height="10" rx="2"/><rect class="wfb" x="74" y="36" width="18" height="10" rx="2"/></svg>',
							),
							'cards'   => array(
								'hint' => __( 'Tight cards, side by side.', 'bundle-boss' ),
								'wf'   => '<svg viewBox="0 0 100 52"><rect class="wfb" x="8" y="10" width="26" height="32" rx="2"/><rect class="wfr" x="38" y="10" width="26" height="32" rx="2"/><rect class="wfr" x="68" y="10" width="26" height="32" rx="2"/></svg>',
							),
							'table'   => array(
								'hint' => __( 'Everything in rows.', 'bundle-boss' ),
								'wf'   => '<svg viewBox="0 0 100 52"><rect class="wfr" x="8" y="8" width="84" height="8" rx="2"/><rect class="wfr" x="8" y="21" width="84" height="8" rx="2"/><rect class="wfr" x="8" y="34" width="84" height="8" rx="2"/></svg>',
							),
							'grid'    => array(
								'hint' => __( 'Colour by size, a qty in each cell.', 'bundle-boss' ),
								'wf'   => '<svg viewBox="0 0 100 52"><rect class="wfb" x="8" y="6" width="20" height="8" rx="1"/><rect class="wfr" x="32" y="6" width="18" height="8" rx="1"/><rect class="wfr" x="54" y="6" width="18" height="8" rx="1"/><rect class="wfr" x="76" y="6" width="16" height="8" rx="1"/><rect class="wfr" x="8" y="18" width="20" height="8" rx="1"/><rect class="wfb" x="32" y="18" width="18" height="8" rx="1"/><rect class="wfr" x="54" y="18" width="18" height="8" rx="1"/><rect class="wfr" x="76" y="18" width="16" height="8" rx="1"/><rect class="wfr" x="8" y="30" width="20" height="8" rx="1"/><rect class="wfr" x="32" y="30" width="18" height="8" rx="1"/><rect class="wfb" x="54" y="30" width="18" height="8" rx="1"/><rect class="wfr" x="76" y="30" width="16" height="8" rx="1"/></svg>',
							),
						)
					);
					// A box picks its look under "How shoppers pick"; this sets what
					// a Gallery, Accordion or Order pad box opens each product to
					// (Table, or the quantity grid for every other choice). A box
					// with the Simple look has no rows to open, so with nothing else
					// reading it admin.js dims the choice and shows this line. Every
					// choice stays on offer whatever the bundle holds.
					echo '<p class="bb-disp-units-note">' . esc_html__( 'Not used by a box with the Simple look.', 'bundle-boss' ) . '</p>';
					do_action( 'bundle_boss_layout_settings', $grid_tile );
					?>
				</div>

				<div class="bb-disp-block">
					<span class="bb-rex-h"><?php esc_html_e( 'On the bundle page', 'bundle-boss' ); ?></span>
					<label class="bb-sw-line" for="_bundle_link_items">
						<input type="checkbox" name="_bundle_link_items" id="_bundle_link_items" value="yes"
							<?php checked( 'yes', $product ? $product->get_meta( '_bundle_link_items' ) : '' ); ?> />
						<span><?php esc_html_e( 'Link items to their product pages', 'bundle-boss' ); ?></span>
						<?php bundle_boss_help_tip( __( 'Each item\'s page opens in a new tab, so the bundle in progress is not lost.', 'bundle-boss' ) ); ?>
					</label>
					<label class="bb-sw-line" for="_bundle_show_regular">
						<input type="checkbox" name="_bundle_show_regular" id="_bundle_show_regular" value="yes"
							<?php checked( 'yes', $product ? $product->get_meta( '_bundle_show_regular' ) : '' ); ?> />
						<span><?php esc_html_e( 'Show the regular price of items on sale', 'bundle-boss' ); ?></span>
						<?php bundle_boss_help_tip( __( 'An item with a sale price shows its regular price crossed out beside it, as on its own page.', 'bundle-boss' ) ); ?>
					</label>
					<label class="bb-sw-line" for="_bundle_show_sku">
						<input type="checkbox" name="_bundle_show_sku" id="_bundle_show_sku" value="yes"
							<?php checked( 'yes', $product ? $product->get_meta( '_bundle_show_sku' ) : '' ); ?> />
						<span><?php esc_html_e( 'Show each item\'s SKU', 'bundle-boss' ); ?></span>
						<?php bundle_boss_help_tip( __( 'Each item shows its SKU under its name. An item with variations shows the SKU of the one chosen.', 'bundle-boss' ) ); ?>
					</label>
					<label class="bb-sw-line" for="_bundle_summary_edit">
						<input type="checkbox" name="_bundle_summary_edit" id="_bundle_summary_edit" value="yes"
							<?php checked( 'yes', $product ? $product->get_meta( '_bundle_summary_edit' ) : '' ); ?> />
						<span><?php esc_html_e( 'Let shoppers change quantities and remove items in the summary', 'bundle-boss' ); ?></span>
						<?php bundle_boss_help_tip( __( 'Each line under What\'s inside gets − and + for its quantity, and an optional item gets × to take it out.', 'bundle-boss' ) ); ?>
					</label>
					<label class="bb-sw-line" for="_bundle_item_lines">
						<input type="checkbox" name="_bundle_item_lines" id="_bundle_item_lines" value="yes"
							<?php checked( bundle_boss_show_item_lines( $product ) ); ?> />
						<span><?php esc_html_e( 'Show a short line under each item', 'bundle-boss' ); ?></span>
						<span class="bb-where-tag"><?php esc_html_e( 'Slim list and Photo row', 'bundle-boss' ); ?></span>
						<?php bundle_boss_help_tip( __( 'The first words of each item\'s short description, on one line under its name. An item without one shows its name alone.', 'bundle-boss' ) ); ?>
					</label>
					<span class="bb-field-line">
						<label for="_bundle_buy_note"><?php esc_html_e( 'Line under the button', 'bundle-boss' ); ?></label>
						<input type="text" name="_bundle_buy_note" id="_bundle_buy_note" maxlength="120" class="regular-text"
							value="<?php echo esc_attr( $product ? (string) $product->get_meta( '_bundle_buy_note' ) : '' ); ?>"
							placeholder="<?php esc_attr_e( 'Gift wrapped in one box', 'bundle-boss' ); ?>" />
						<?php bundle_boss_help_tip( __( 'A short line under the add button, in your own words. Leave it empty to show nothing.', 'bundle-boss' ) ); ?>
					</span>
					<span class="bb-field-line">
						<label for="_bundle_main_image_mode"><?php esc_html_e( 'Main product photo', 'bundle-boss' ); ?></label>
						<select name="_bundle_main_image_mode" id="_bundle_main_image_mode" class="bb-seg-auto">
							<option value="show" <?php selected( $main_image, 'show' ); ?>><?php esc_html_e( 'Show', 'bundle-boss' ); ?></option>
							<?php do_action( 'bundle_boss_main_image_options', $main_image ); ?>
							<option value="hide" <?php selected( $main_image, 'hide' ); ?>><?php esc_html_e( 'Hide', 'bundle-boss' ); ?></option>
						</select>
						<?php bundle_boss_help_tip( __( 'Hide suits bundles where the items below show their own photos.', 'bundle-boss' ) ); ?>
						</span>
						<span class="bb-field-line">
							<label for="_bundle_builder_width"><?php esc_html_e( 'Where items appear', 'bundle-boss' ); ?></label>
							<select name="_bundle_builder_width" id="_bundle_builder_width" class="bb-seg-auto">
								<option value="column" <?php selected( $builder_width, 'column' ); ?>><?php esc_html_e( 'With the product details', 'bundle-boss' ); ?></option>
								<option value="full" <?php selected( $builder_width, 'full' ); ?>><?php esc_html_e( 'Below, across the full page', 'bundle-boss' ); ?></option>
							</select>
							<?php bundle_boss_help_tip( __( 'WooCommerce shows the items in the column next to the product details, which is about a third of the page. A bundle with a lot to choose from can take the full width below instead. The photo, title, price and description stay where they are.', 'bundle-boss' ) ); ?>
					</span>
					<span class="bb-field-line">
						<label for="_bundle_shop_button_text"><?php esc_html_e( 'Shop button', 'bundle-boss' ); ?></label>
						<input type="text" name="_bundle_shop_button_text" id="_bundle_shop_button_text"
							value="<?php echo esc_attr( $product ? $product->get_meta( '_bundle_shop_button_text' ) : '' ); ?>"
							placeholder="<?php echo esc_attr( ( $product && $product->is_type( 'bundle' ) ) ? $product->get_default_shop_button_label() : __( 'Select options', 'bundle-boss' ) ); ?>"
							maxlength="40" />
						<?php bundle_boss_help_tip( __( 'On shop and category listings, the button opens the bundle\'s page when there is something to choose, and adds it to the cart when there is nothing to choose. Leave blank for an automatic label.', 'bundle-boss' ) ); ?>
					</span>
				</div>

		</div>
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
		'https://bossmage.com/bundleboss/?utm_source=plugin&utm_medium=bundle-editor&utm_campaign=upgrade#pricing'
	);
	?>
	<p class="bundle-boss-pro-hint" style="margin:8px 0 0;padding:10px 12px;background:#f6f7f7;border-left:3px solid #2271b1;border-radius:3px;color:#50575e;font-size:13px;line-height:1.5;">
		<?php esc_html_e( 'Pro adds choice slots, build-a-box, per-item personalisation, the Step by step and Configurator layouts, and offers across products, such as 3 for 2 on a category.', 'bundle-boss' ); ?>
		<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See BundleBoss Pro', 'bundle-boss' ); ?></a>
	</p>
	<?php
}

function bundle_boss_render_item_row( $index, array $item = array() ) {
	if ( 'choice' === ( $item['source'] ?? 'fixed' ) && ! bundle_boss_pro_items_on() ) {
		bundle_boss_render_kept_pro_row( $index, $item );
		return;
	}
	$product_id  = (int) ( $item['product_id'] ?? 0 );
	$min_qty     = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
	$max_qty     = (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 1 );
	$optional    = ! empty( $item['optional'] );
	$allowed     = $item['allowed_attributes'] ?? array();
	$var_display = $item['variation_display'] ?? 'pills';
	$p           = $product_id ? wc_get_product( $product_id ) : null;
	$is_variable = $p && $p->is_type( 'variable' );
	// A simple product can have per-unit choices too, if another plugin answers
	// for it, so the options controls stay visible for one. Empty for a variable
	// product by contract, which is why the two are kept apart below.
	$bb_axes     = $p ? bundle_boss_unit_choices( $p ) : array();
	$bb_has_sets = (bool) $bb_axes;
	// Products with no per-unit options have nothing to restrict or display.
	$hide_options = $p && ! $is_variable && ! $bb_has_sets;
	?>
	<div class="bundle-boss-item-row" data-index="<?php echo esc_attr( $index ); ?>">
		<span class="bundle-boss-item-handle">&#9776;</span>

		<?php if ( $p ) : ?>
			<span class="bb-row-thumb"><?php echo $p->get_image( array( 34, 34 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WC returns escaped markup. ?></span>
		<?php endif; ?>

		<span class="bundle-boss-select-wrap">
			<select name="bundle_items[<?php echo esc_attr( $index ); ?>][product_id]"
					class="bundle-boss-product-select bundle-boss-product-search">
				<?php if ( $p ) : ?>
					<option value="<?php echo esc_attr( $product_id ); ?>" selected>
						<?php
						// A row can outlive its product's publish state. Say so
						// on the row itself, so the merchant is not left staring
						// at an ordinary-looking item shoppers cannot buy.
						$bb_state = '';
						if ( 'trash' === $p->get_status() ) {
							$bb_state = ' · ' . __( 'in the trash', 'bundle-boss' );
						} elseif ( 'publish' !== $p->get_status() ) {
							$bb_state = ' · ' . __( 'not published', 'bundle-boss' );
						}
						echo esc_html( sprintf( '%s (#%d)%s', $p->get_name(), $product_id, $bb_state ) );
						?>
					</option>
				<?php elseif ( $product_id ) : ?>
					<?php
					// The product this row pointed at was deleted outright.
					// Keeping the id in the option means Update keeps the row
					// instead of silently stripping it, and the label says what
					// happened instead of faking an empty search box. The
					// merchant removes the row or picks a replacement; until
					// then a required row stops the bundle, and an optional
					// row simply drops off the page, as sold-out rows do.
					?>
					<option value="<?php echo esc_attr( $product_id ); ?>" selected>
						<?php echo esc_html( sprintf( /* translators: %d: the deleted product's old id */ __( 'This product no longer exists (#%d)', 'bundle-boss' ), $product_id ) ); ?>
					</option>
				<?php endif; ?>
			</select>
		</span>

		<?php
		// The row wears a painted summary; the inputs live in the fold's
		// Quantity section, as the mockup draws it. JS keeps the chip live.
		if ( $min_qty === $max_qty && $max_qty > 0 ) {
			/* translators: %d: quantity */
			$bb_qty_chip = sprintf( __( 'Qty %d', 'bundle-boss' ), $min_qty );
		} elseif ( $max_qty > 0 ) {
			/* translators: 1: minimum quantity, 2: maximum quantity */
			$bb_qty_chip = sprintf( __( '%1$d to %2$d', 'bundle-boss' ), $min_qty, $max_qty );
		} else {
			/* translators: %d: minimum quantity */
			$bb_qty_chip = sprintf( __( '%d or more', 'bundle-boss' ), $min_qty );
		}
		?>
		<span class="bb-row-qtychip"><?php echo esc_html( $bb_qty_chip ); ?></span>
		<?php $bb_note = (string) ( $item['note'] ?? '' ); ?>
		<span class="bb-row-qtychip bb-row-notechip"<?php echo '' === $bb_note ? ' hidden' : ''; ?>><?php echo esc_html_x( 'Note', 'a chip on a bundle item that has a note for shoppers', 'bundle-boss' ); ?></span>

		<button type="button" class="bb-row-more" aria-expanded="false">
			<?php esc_html_e( 'More options', 'bundle-boss' ); ?>
		</button>

		<button type="button" class="bb-row-trash bundle-boss-remove-item"
				aria-label="<?php esc_attr_e( 'Remove product', 'bundle-boss' ); ?>"
				title="<?php esc_attr_e( 'Remove product', 'bundle-boss' ); ?>">
			<span class="dashicons dashicons-trash" aria-hidden="true"></span>
		</button>

		<div class="bb-row-extra" hidden>
			<div class="bb-rex-grid">
				<div>
					<span class="bb-rex-h"><?php esc_html_e( 'Quantity', 'bundle-boss' ); ?></span>
					<span class="bb-rex-line">
						<label for="bundle_items_<?php echo esc_attr( $index ); ?>_qty"><?php esc_html_e( 'Qty', 'bundle-boss' ); ?></label>
						<input type="number"
								id="bundle_items_<?php echo esc_attr( $index ); ?>_qty"
								name="bundle_items[<?php echo esc_attr( $index ); ?>][min_quantity]"
								class="bundle-boss-min-qty"
								value="<?php echo esc_attr( $min_qty ); ?>"
								min="1" step="1">
						<label><?php esc_html_e( 'Up to', 'bundle-boss' ); ?></label>
						<input type="number"
								name="bundle_items[<?php echo esc_attr( $index ); ?>][max_quantity]"
								class="bundle-boss-max-qty"
								value="<?php echo esc_attr( $max_qty ?: '' ); ?>"
								placeholder="&#8734;"
								min="0" step="1">
						<?php bundle_boss_help_tip( __( 'Set Up to above Qty to let the customer choose how many; leave it blank for no limit.', 'bundle-boss' ) ); ?>
					</span>
					<label class="bb-sw-line bundle-boss-optional-label bb-extra-field">
						<input type="checkbox"
								name="bundle_items[<?php echo esc_attr( $index ); ?>][optional]"
								value="1"
								<?php checked( $optional ); ?>>
						<span><?php esc_html_e( 'Shopper can skip this item', 'bundle-boss' ); ?></span>
					</label>
					<div class="bb-note-field">
						<label for="bundle_items_<?php echo esc_attr( $index ); ?>_note"><?php esc_html_e( 'Note for shoppers', 'bundle-boss' ); ?> <span class="bb-note-opt"><?php esc_html_e( '(optional)', 'bundle-boss' ); ?></span></label>
						<textarea id="bundle_items_<?php echo esc_attr( $index ); ?>_note"
								name="bundle_items[<?php echo esc_attr( $index ); ?>][note]"
								class="bundle-boss-item-note" rows="2"
								maxlength="<?php echo esc_attr( BUNDLE_BOSS_ITEM_NOTE_MAX ); ?>"
								placeholder="<?php esc_attr_e( 'e.g. One kit per door opening. Openings over 3 m need two.', 'bundle-boss' ); ?>"><?php echo esc_textarea( $bb_note ); ?></textarea>
						<span class="bb-note-help">
							<span><?php esc_html_e( 'Shown above the quantity. Tell shoppers how many they need.', 'bundle-boss' ); ?></span>
							<span class="bb-note-count"><?php echo esc_html( sprintf( '%d / %d', function_exists( 'mb_strlen' ) ? mb_strlen( $bb_note ) : strlen( $bb_note ), BUNDLE_BOSS_ITEM_NOTE_MAX ) ); ?></span>
						</span>
						<div class="bb-note-preview"<?php echo '' === $bb_note ? ' hidden' : ''; ?>>
							<span class="bb-note-preview-h"><?php esc_html_e( 'Shoppers see', 'bundle-boss' ); ?></span>
							<p class="bb-item-note"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5"/><path d="M9 18h6"/><path d="M10 22h4"/></svg><span class="bb-note-preview-text"><?php echo esc_html( $bb_note ); ?></span></p>
						</div>
					</div>
				</div>

				<div>
					<span class="bb-rex-h"><?php esc_html_e( 'On the page', 'bundle-boss' ); ?></span>
					<label class="bb-sw-line bundle-boss-hideimg-label bb-extra-field">
						<input type="checkbox"
								name="bundle_items[<?php echo esc_attr( $index ); ?>][slot_hide_image]"
								value="1"
								<?php checked( ! empty( $item['slot_hide_image'] ) ); ?>>
						<span><?php esc_html_e( "Hide this item's photo", 'bundle-boss' ); ?></span>
					</label>
					<label class="bb-sw-line bundle-boss-hideprice-label bb-extra-field">
						<input type="checkbox"
								name="bundle_items[<?php echo esc_attr( $index ); ?>][hide_item_prices]"
								value="1"
								<?php checked( ! empty( $item['hide_item_prices'] ) ); ?>>
						<span><?php esc_html_e( "Hide this item's price (the bundle total still shows)", 'bundle-boss' ); ?></span>
					</label>
					<span class="bundle-boss-display-label bb-extra-field<?php echo $hide_options ? ' is-hidden' : ''; ?>">
						<?php esc_html_e( 'Show the options as', 'bundle-boss' ); ?>
						<span class="bb-seg" data-for-name="bundle_items[<?php echo esc_attr( $index ); ?>][variation_display]">
							<button type="button" data-value="pills" class="<?php echo 'pills' === $var_display ? 'is-on' : ''; ?>"><?php esc_html_e( 'Buttons', 'bundle-boss' ); ?></button>
							<button type="button" data-value="dropdown" class="<?php echo 'dropdown' === $var_display ? 'is-on' : ''; ?>"><?php esc_html_e( 'Dropdown', 'bundle-boss' ); ?></button>
						</span>
						<select name="bundle_items[<?php echo esc_attr( $index ); ?>][variation_display]"
								class="bundle-boss-var-display bb-seg-carried">
							<option value="pills" <?php selected( $var_display, 'pills' ); ?>><?php esc_html_e( 'Buttons', 'bundle-boss' ); ?></option>
							<option value="dropdown" <?php selected( $var_display, 'dropdown' ); ?>><?php esc_html_e( 'Dropdown', 'bundle-boss' ); ?></option>
						</select>
					</span>
				</div>

				<?php
				// A row with per-unit choices (a variable product, or an optioned
				// simple) counts toward the "variable only" admin controls
				// (Multiple items, Colour tiles) — admin.js counts non-empty
				// wraps to toggle bb-has-variable.
				$bb_unit_choices = $is_variable || $bb_has_sets;
				?>
				<div class="bb-rex-full bundle-boss-allowed-variations-wrap<?php echo $bb_unit_choices ? '' : ' is-empty'; ?>"
					data-index="<?php echo esc_attr( $index ); ?>">
					<?php
					if ( $is_variable ) {
						bundle_boss_render_allowed_variations( $index, $p, $allowed );
					} elseif ( $bb_has_sets ) {
						echo bundle_boss_optioned_simple_note( $bb_axes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
						/**
						 * Per-row option restrictions (Pro): offer only some options
						 * of a set in this bundle, or switch a set off for this row.
						 */
						do_action( 'bundle_boss_item_option_restrictions', $index, $item, $p );
					}
					?>
				</div>

				<div class="bb-rex-full">
					<?php
					/**
					 * Append per-item fields (Builder: personalisation config). No-op with
					 * no subscriber; the row renders unchanged without it.
					 */
					do_action( 'bundle_boss_after_item_row_fields', $index, $item );
					?>
				</div>
			</div>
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
		. esc_html__( 'Options customers can pick', 'bundle-boss' )
		. ' <span class="bundle-boss-allowed-hint">'
		. esc_html__( '(leave all unselected to allow everything)', 'bundle-boss' )
		. '</span></p>';
	echo '<div class="bundle-boss-attr-row">';

	foreach ( $attributes as $attr_name => $options ) {
		$attr_slug = sanitize_title( $attr_name );
		$taxonomy  = strpos( $attr_name, 'pa_' ) === 0 ? $attr_name : '';
		$saved     = $allowed[ $attr_slug ] ?? array();

		$choices = array();
		foreach ( $options as $option_slug ) {
			$slug    = sanitize_title( $option_slug );
			$display = $option_slug;
			if ( $taxonomy ) {
				$term = get_term_by( 'slug', $slug, $taxonomy );
				if ( $term ) {
					$display = $term->name;
				}
			}
			$choices[ $slug ] = $display;
		}

		bundle_boss_attr_offer_lines(
			wc_attribute_label( $attr_name ),
			'bundle_items[' . $index . '][allowed_attributes][' . $attr_slug . '][]',
			$choices,
			array_map( 'sanitize_title', (array) $saved )
		);
	}

	echo '</div>'; // .bundle-boss-attr-row
}

/**
 * One quiet line per attribute, a checklist on demand (the approved mockup's
 * "Options offered" pattern). The line reads "All 15 offered" or "3 of 15
 * offered"; Change unfolds an inline panel with a search (when long), Offer
 * all, Clear, and plain checkboxes that post exactly as they always have.
 *
 * @param string $label   The attribute's display name.
 * @param string $field   The checkbox field name (array-style, "...[]").
 * @param array  $choices slug => display label.
 * @param array  $saved   Slugs currently ticked (empty = everything offered).
 */
function bundle_boss_attr_offer_lines( string $label, string $field, array $choices, array $saved ): void {
	$count       = count( $saved );
	$total       = count( $choices );
	$limited     = $count > 0 && $count < $total;
	$status_text = $limited
		/* translators: 1: offered count, 2: total options */
		? sprintf( __( '%1$d of %2$d offered', 'bundle-boss' ), $count, $total )
		/* translators: %d: total options */
		: sprintf( __( 'All %d offered', 'bundle-boss' ), $total );

	echo '<div class="bb-attr-wrap">';
	echo '<div class="bb-attr-line">';
	echo '<span class="bb-attr-name">' . esc_html( $label ) . '</span>';
	echo '<span class="bb-attr-sum' . ( $limited ? ' is-limited' : '' ) . '">' . esc_html( $status_text ) . '</span>';
	echo '<button type="button" class="button-link bb-attr-change">' . esc_html__( 'Change', 'bundle-boss' ) . '</button>';
	echo '</div>';

	echo '<div class="bb-attr-panel" hidden>';
	echo '<div class="bb-attr-tools">';
	if ( $total > 8 ) {
		echo '<input type="text" class="bb-attr-search" placeholder="' . esc_attr__( 'Filter…', 'bundle-boss' ) . '">';
	}
	echo '<button type="button" class="button-link bb-picker-all">' . esc_html__( 'Offer all', 'bundle-boss' ) . '</button>';
	echo '<button type="button" class="button-link bb-picker-none">' . esc_html__( 'Clear', 'bundle-boss' ) . '</button>';
	echo '</div>';

	echo '<div class="bb-checkgrid">';
	foreach ( $choices as $slug => $display ) {
		$is_checked = in_array( (string) $slug, $saved, true );
		echo '<label>';
		echo '<input type="checkbox" name="' . esc_attr( $field ) . '" value="' . esc_attr( $slug ) . '"'
			. checked( $is_checked, true, false ) . '>';
		echo '<span>' . esc_html( $display ) . '</span>';
		echo '</label>';
	}
	echo '</div>';

	echo '</div></div>'; // .bb-attr-panel / .bb-attr-wrap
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
			// The select stays the source of truth (the save path and the
			// show-if-mode wiring read it); bb-seg-auto dresses it as pills.
			woocommerce_wp_select(
				array(
					'id'      => '_bundle_pricing_mode',
					'label'   => __( 'How to price it', 'bundle-boss' ),
					'class'   => 'select bb-seg-auto',
					'options' => array(
						'discount' => __( 'A percentage off', 'bundle-boss' ),
						'amount'   => __( 'An amount off', 'bundle-boss' ),
						'fixed'    => __( 'One fixed price', 'bundle-boss' ),
					),
					'value'   => $pricing_mode,
				)
			);
			$bb_sym      = get_woocommerce_currency_symbol();
			$bb_pm_hints = array(
				'discount' => __( 'The chosen items added up, minus a percentage.', 'bundle-boss' ) . ' ' .
					/* translators: %s: currency symbol (an illustrative example) */
					sprintf( __( 'Items at %1$s50 with 10%% off sell for %1$s45.', 'bundle-boss' ), $bb_sym ),
				'amount'   => __( 'The chosen items added up, minus a set amount.', 'bundle-boss' ) . ' ' .
					/* translators: %s: currency symbol (an illustrative example) */
					sprintf( __( 'Items at %1$s50 with %1$s5 off sell for %1$s45.', 'bundle-boss' ), $bb_sym ),
				'fixed'    => __( 'The same price whatever the customer picks.', 'bundle-boss' ) . ' ' .
					/* translators: %s: currency symbol (an illustrative example) */
					sprintf( __( 'Items at %1$s50 can sell as one %1$s39.99 pack.', 'bundle-boss' ), $bb_sym ),
			);
			echo '<p class="form-field bb-pm-hint-row"><span class="bb-pm-hint">';
			foreach ( $bb_pm_hints as $bb_pm_mode => $bb_pm_hint ) {
				printf(
					'<span data-mode="%s"%s>%s</span>',
					esc_attr( $bb_pm_mode ),
					$bb_pm_mode === $pricing_mode ? '' : ' hidden',
					esc_html( $bb_pm_hint )
				);
			}
			echo '</span></p>';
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
						'step' => 'any',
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
			// A fixed price over a count the shopper chooses: said here, with the numbers.
			bundle_boss_fixed_range_editor( $product );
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

			// Modules add mode-specific pricing fields (slot options: the
			// fixed-mode bump switch). The bb-show-if-mode-* wrapper classes
			// let the mode toggle show and hide them natively.
			do_action( 'bundle_boss_pricing_mode_fields', $product );

			// The sale price and its dates belong to a fixed pack price, but
			// their one home is the Sale countdown timer row (moving them
			// would break where merchants learned to find them). Signage only.
			?>
			<p class="form-field bb-show-if-mode-fixed bb-sale-pointer">
				<label>&nbsp;</label>
				<span class="description"><?php esc_html_e( 'Running a sale? The sale price and its dates live on the Sale countdown timer row in Bundle Promotions.', 'bundle-boss' ); ?></span>
			</p>
		</div>

		<!-- Bulk discounts, in the open (the fold hid its own add button;
		     with Buy X get Y re-homed to Promotions it guarded one section). -->
		<div class="options_group bundle-boss-pricing-more">
			<p class="form-field bundle-boss-tiers-heading">
				<span class="bb-rex-h"><?php esc_html_e( 'Bulk discounts', 'bundle-boss' ); ?></span>
				<span class="description"><?php esc_html_e( 'Reward buying several bundles at once. With a percentage off, a bulk discount replaces it from that many bundles up; with one fixed price, it comes off that price. An amount off takes no bulk discount.', 'bundle-boss' ); ?></span>
			</p>
			<?php /* An amount off takes no bulk discount: the rows step aside (and are kept) while it is the mode. */ ?>
			<div class="bb-hide-if-mode-amount">
			<div id="bundle-boss-tiers">
				<?php foreach ( $tiers as $ti => $tier ) : ?>
				<div class="bundle-boss-tier-row">
					<span><?php esc_html_e( 'From', 'bundle-boss' ); ?></span>
					<input type="number"
							name="_bundle_price_tiers[<?php echo esc_attr( $ti ); ?>][min_qty]"
							value="<?php echo esc_attr( (int) $tier['min_qty'] ); ?>"
							min="2" step="1" class="bundle-boss-tier-qty">
					<span><?php esc_html_e( 'bundles,', 'bundle-boss' ); ?></span>
					<input type="number"
							name="_bundle_price_tiers[<?php echo esc_attr( $ti ); ?>][discount_pct]"
							value="<?php echo esc_attr( (float) $tier['discount_pct'] ); ?>"
							min="0" max="100" step="any" class="bundle-boss-tier-pct">
					<span><?php esc_html_e( '% off', 'bundle-boss' ); ?></span>
					<button type="button" class="bb-row-trash bundle-boss-remove-tier"
							aria-label="<?php esc_attr_e( 'Remove this bulk discount', 'bundle-boss' ); ?>"
							title="<?php esc_attr_e( 'Remove this bulk discount', 'bundle-boss' ); ?>">
						<span class="dashicons dashicons-trash" aria-hidden="true"></span>
					</button>
				</div>
				<?php endforeach; ?>
			</div>
			<p>
				<button type="button" class="button" id="bundle-boss-add-tier"><?php esc_html_e( '+ Add a bulk discount', 'bundle-boss' ); ?></button>
			</p>
			</div>

			<?php
			// Extra pricing sections from modules render here, in the open.
			do_action( 'bundle_boss_pricing_more_options', $product );
			?>
		</div>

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
					'description' => __( 'Pick a reduced or zero-rate class for goods taxed below the standard rate.', 'bundle-boss' ),
					'desc_tip'    => true,
					'options'     => wc_get_product_tax_class_options(),
					'value'       => $is_bundle ? $product->get_tax_class() : '',
				)
			);
			?>
		</div>

		<?php // Offered when the build carries the splitter, never on a licence. Every build carries it since 6.8.5 (includes/itemise-order.php), free included. ?>
		<?php if ( function_exists( 'bundle_boss_itemise_available' ) && bundle_boss_itemise_available() ) : ?>
		<!-- Itemise on the order (free since 6.8.5): an order/fulfilment setting, homed in Pricing
		     because each component posts as its own priced and taxed line, not on the
		     Display tab (it does not change the bundle page at all). Uses the house
		     .bb-sw-line switch so it matches every other on/off toggle in the editor. -->
		<div class="options_group">
			<label class="bb-sw-line" for="_bundle_boss_itemise_order">
				<input type="checkbox" name="_bundle_boss_itemise_order" id="_bundle_boss_itemise_order" value="yes"
					<?php checked( 'yes', $is_bundle ? $product->get_meta( '_bundle_boss_itemise_order' ) : '' ); ?> />
				<span><?php esc_html_e( 'Itemise on the order', 'bundle-boss' ); ?></span>
				<?php bundle_boss_help_tip( __( 'Record each component as its own priced and taxed order line, instead of one bundle line, so stock control and any ERP or POS integration can read native product lines. The shopper still buys and pays for the bundle as one; only the order record is itemised.', 'bundle-boss' ) ); ?>
			</label>
		</div>
		<?php endif; ?>

		<!-- Coupons: on the bundle rather than on every coupon, because the
		     alternative is adding this product to each coupon's exclusions and
		     remembering to on every coupon ever made. Homed in Pricing because
		     it decides money, not display. "Exclude" is the word WooCommerce
		     already uses everywhere coupons are limited (Exclude products,
		     Exclude sale items), so it is the word a merchant will scan for,
		     and the helper follows core's own shape for Exclude sale items:
		     what it does, then what each coupon type does. -->
		<div class="options_group">
			<label class="bb-sw-line" for="_bundle_boss_no_coupons">
				<input type="checkbox" name="_bundle_boss_no_coupons" id="_bundle_boss_no_coupons" value="yes"
					<?php checked( 'yes', $is_bundle ? $product->get_meta( '_bundle_boss_no_coupons' ) : '' ); ?> />
				<span><?php esc_html_e( 'Exclude from coupons', 'bundle-boss' ); ?></span>
				<?php bundle_boss_help_tip( __( 'Coupons will not discount this bundle. Percentage and fixed product coupons skip it, and a fixed cart discount comes off the other items in the cart instead. Useful when the bundle price is already discounted, so codes cannot stack on top.', 'bundle-boss' ) ); ?>
			</label>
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
	<div id="bundle_promotions_data" class="panel woocommerce_options_panel bb-promos">
		<p class="bb-promos-lede"><?php esc_html_e( 'Everything this bundle can offer on top of the products, always all on screen. A feature that is off is one calm line, so you always know what exists without anything shouting.', 'bundle-boss' ); ?></p>

		<?php
		// ── Sale countdown timer: a quiet row; its fields unfold on Edit ──
		$bb_cd_on      = '' !== (string) $raw_end;
		$bb_cd_summary = '';
		if ( $bb_cd_on ) {
			$bb_cd_ts = strtotime( (string) $raw_end );
			$bb_cd_summary = $bb_cd_ts
				/* translators: %s: the end date */
				? sprintf( __( 'Runs until %s.', 'bundle-boss' ), date_i18n( get_option( 'date_format' ), $bb_cd_ts ) )
				: __( 'Running.', 'bundle-boss' );
		}
		ob_start();
		?>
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
		<?php
		bundle_boss_promo_row(
			array(
				'icon'    => '⏱',
				'name'    => __( 'Sale countdown timer', 'bundle-boss' ),
				'desc'    => __( 'A live countdown bar on the product page while the sale is active.', 'bundle-boss' ),
				'on'      => $bb_cd_on,
				'summary' => $bb_cd_summary,
			),
			ob_get_clean()
		);

		// ── Bought separately: what the items cost one by one, under the price ──
		// Named as the shopper reads it ("Bought separately: £26.85"): "worth"
		// is the weaker word for a price comparison (BIS pricing guide 1.8.1).
		$bb_worth_on = $is_bundle && 'yes' === (string) $product->get_meta( '_bundle_worth_line' );
		bundle_boss_promo_row(
			array(
				'icon'        => "\u{1F3F7}\u{FE0F}",
				'name'        => __( 'Bought separately', 'bundle-boss' ),
				'desc'        => __( 'Under a fixed price, once every choice is made: what the items cost bought one by one, and what the shopper saves.', 'bundle-boss' ),
				'on'          => $bb_worth_on,
				'summary'     => $bb_worth_on ? __( 'Shown under the price.', 'bundle-boss' ) : '',
				'toggle_html' => '<label class="bb-qrow-toggle"><input type="checkbox" id="_bundle_worth_line" name="_bundle_worth_line" value="yes" ' . checked( $bb_worth_on, true, false ) . '></label>',
			)
		);

		// ── You might also like: hand picked bundles under this one ──
		$bb_rel_ids = $product ? array_filter( array_map( 'absint', (array) $product->get_meta( '_bundle_related_ids' ) ) ) : array();
		ob_start();
		?>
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
					foreach ( $bb_rel_ids as $rid ) {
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
		<?php
		bundle_boss_promo_row(
			array(
				'icon'    => '🧺',
				'name'    => __( 'You might also like', 'bundle-boss' ),
				'desc'    => __( 'Hand picked bundles shown in a carousel below this one.', 'bundle-boss' ),
				'on'      => count( $bb_rel_ids ) > 0,
				'summary' => count( $bb_rel_ids )
					/* translators: %d: number of related bundles */
					? sprintf( _n( '%d bundle suggested.', '%d bundles suggested.', count( $bb_rel_ids ), 'bundle-boss' ), count( $bb_rel_ids ) )
					: '',
			),
			ob_get_clean()
		);

		/**
		 * Modules add their own quiet rows here (gift options, whole-order
		 * personalisation) with bundle_boss_promo_row, so a feature that is
		 * off stays a visible calm line, never an absence.
		 */
		do_action( 'bundle_boss_promotion_rows', $product );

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
	$base = apply_filters( 'bundle_boss_docs_base_url', 'https://bossmage.com/docs/bundleboss/' );
	$url  = '' === $path ? $base : trailingslashit( $base ) . ltrim( $path, '/' );

	// The path is appended before the tag, never after: a query string in the
	// base would end up in the middle of the finished URL. And a site that
	// filters the base to its own documentation keeps its URL untouched.
	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( 'bossmage.com' !== $host && 'www.bossmage.com' !== $host ) {
		return $url;
	}

	return add_query_arg(
		array(
			'utm_source' => 'plugin',
			'utm_medium' => 'docs-link',
		),
		$url
	);
}

// A "Docs" link on the Plugins list row, where people instinctively look.
/**
 * The BundleBoss mark, sized by CSS, for admin surfaces that name the plugin.
 */
function bundle_boss_brand_mark(): string {
	return '<img class="bb-brand-mark" src="' . esc_url( plugins_url( 'img/plugin-icon.png', BUNDLE_BOSS_FILE ) ) . '" alt="" aria-hidden="true">';
}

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
	<div id="bundle_help_data" class="panel woocommerce_options_panel bb-promos">
		<p class="bb-promos-lede"><?php esc_html_e( 'Right where it is today. Guides, the wizard for a fresh start, and a line to us.', 'bundle-boss' ); ?></p>

		<div class="bb-qrow" data-name="<?php esc_attr_e( 'Wizard', 'bundle-boss' ); ?>">
			<span class="bb-qrow-icon" aria-hidden="true">🪄</span>
			<span class="bb-qrow-body">
				<span class="bb-qrow-name"><?php esc_html_e( 'Start a bundle with the wizard', 'bundle-boss' ); ?></span>
				<span class="bb-qrow-desc"><?php esc_html_e( 'A guided setup that builds a new bundle, the same bundle you would build here.', 'bundle-boss' ); ?></span>
			</span>
			<span class="bb-qrow-actions">
				<a class="button-link bb-qrow-open" href="<?php echo esc_url( bundle_boss_wizard_url() ); ?>"><?php esc_html_e( 'Open', 'bundle-boss' ); ?></a>
			</span>
		</div>

		<div class="bb-qrow" data-name="<?php esc_attr_e( 'Documentation', 'bundle-boss' ); ?>">
			<span class="bb-qrow-icon" aria-hidden="true">📖</span>
			<span class="bb-qrow-body">
				<span class="bb-qrow-name"><?php esc_html_e( 'Documentation', 'bundle-boss' ); ?></span>
				<span class="bb-qrow-desc"><?php esc_html_e( 'Every feature, with pictures. Opens in a new tab.', 'bundle-boss' ); ?></span>
			</span>
			<span class="bb-qrow-actions">
				<a class="button-link bb-qrow-open" href="<?php echo esc_url( bundle_boss_docs_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open', 'bundle-boss' ); ?></a>
			</span>
		</div>

		<div class="bb-qrow" data-name="<?php esc_attr_e( 'Guides', 'bundle-boss' ); ?>">
			<span class="bb-qrow-icon" aria-hidden="true">🧭</span>
			<span class="bb-qrow-body">
				<span class="bb-qrow-name"><?php esc_html_e( 'Guides & how-tos', 'bundle-boss' ); ?></span>
				<span class="bb-qrow-desc"><?php esc_html_e( 'Step-by-step help for every feature. Each link opens in a new tab.', 'bundle-boss' ); ?></span>
				<span class="bb-help-links">
					<?php foreach ( $links as $path => $label ) : ?>
						<a href="<?php echo esc_url( bundle_boss_docs_url( $path ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $label ); ?> <span aria-hidden="true">&#8599;</span></a>
					<?php endforeach; ?>
				</span>
			</span>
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
				'description' => __( 'Sets a stock count for the bundle itself so it cannot oversell.', 'bundle-boss' ),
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
/**
 * A posted decimal in the store's own notation. A raw (float) cast on
 * "59,99" silently drops the pennies on comma-decimal stores — the bug
 * class the mature bundle engines fixed repeatedly. Every posted money
 * or percent value routes through WooCommerce's formatter instead.
 */
function bundle_boss_posted_decimal( $raw ): float {
	return is_scalar( $raw ) ? (float) wc_format_decimal( wp_unslash( (string) $raw ) ) : 0.0;
}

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

// The bundle editor posts one field per option of every question on every
// slot, so a big bundle (several slots of real garments with many colours and
// sizes) passes PHP's max_input_vars and PHP silently drops every field after
// the limit: the rows still arrive, but whatever sits late in them, such as the
// Other product options card's rules, does not, and the save keeps the old
// value. On submit the editor packs every bundle_items field into one JSON
// field (js/admin.js); this unpacks it back into $_POST['bundle_items'] before
// any save reads it, so the size of a bundle no longer decides what is saved.
add_action( 'admin_init', 'bundle_boss_unpack_posted_items', 1 );

function bundle_boss_unpack_posted_items(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- only reshapes the posted fields; the product save verifies its own nonce before anything is written.
	if ( ! isset( $_POST['bundle_boss_items_packed'] ) || ! current_user_can( 'edit_products' ) ) {
		return;
	}
	$pairs = json_decode( (string) wp_unslash( $_POST['bundle_boss_items_packed'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded here; every value is sanitized by the save that reads it.
	unset( $_POST['bundle_boss_items_packed'] );
	if ( ! is_array( $pairs ) ) {
		return;
	}
	$fields = bundle_boss_unpack_fields( $pairs );
	if ( isset( $fields['bundle_items'] ) && is_array( $fields['bundle_items'] ) ) {
		$_POST['bundle_items'] = wp_slash( $fields['bundle_items'] );
	}
	// phpcs:enable
}

/**
 * Rebuild nested form fields from [name, value] pairs the way PHP parses a
 * posted form ("a[b][c]" nests, "a[b][]" appends), without parse_str(), which
 * is held to the same max_input_vars limit this exists to get round.
 *
 * @param array $pairs List of [field name, value].
 * @return array
 */
function bundle_boss_unpack_fields( array $pairs ): array {
	$out = array();
	foreach ( array_slice( $pairs, 0, 50000 ) as $pair ) {
		if ( ! is_array( $pair ) || 2 !== count( $pair ) || ! is_string( $pair[0] ) || ! is_scalar( $pair[1] ) ) {
			continue;
		}
		if ( ! preg_match( '/^([^\[\]]+)((?:\[[^\[\]]*\])*)$/', $pair[0], $m ) ) {
			continue;
		}
		$keys = array( $m[1] );
		if ( '' !== $m[2] && preg_match_all( '/\[([^\[\]]*)\]/', $m[2], $km ) ) {
			$keys = array_merge( $keys, $km[1] );
		}
		$ref  =& $out;
		$last = count( $keys ) - 1;
		foreach ( $keys as $i => $k ) {
			if ( $i === $last ) {
				if ( '' === $k ) {
					$ref[] = (string) $pair[1];
				} else {
					$ref[ $k ] = (string) $pair[1];
				}
				break;
			}
			if ( '' === $k ) {
				$ref[] = array();
				end( $ref );
				$k = key( $ref );
			}
			if ( ! isset( $ref[ $k ] ) || ! is_array( $ref[ $k ] ) ) {
				$ref[ $k ] = array();
			}
			$ref =& $ref[ $k ];
		}
		unset( $ref );
	}
	return $out;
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

	// Slim list and Photo row: the item's one line (on unless switched off), and
	// the shop's own line under the button (any layout, empty shows nothing).
	$product->update_meta_data( '_bundle_item_lines', isset( $_POST['_bundle_item_lines'] ) ? 'yes' : 'no' );
	$product->update_meta_data( '_bundle_buy_note', mb_substr( sanitize_text_field( wp_unslash( $_POST['_bundle_buy_note'] ?? '' ) ), 0, 120 ) );

	// Main product image behaviour on the configurator page (show / hero / hide).
	$main_image_mode = sanitize_key( wp_unslash( $_POST['_bundle_main_image_mode'] ?? 'show' ) );
	$product->update_meta_data( '_bundle_main_image_mode', in_array( $main_image_mode, array( 'hero', 'hide' ), true ) ? $main_image_mode : 'show' );

	// How much of the page the builder gets: the summary column beside the
	// photo (default, unchanged) or the full content width under it. Only the
	// known value switches it, so an unexpected post leaves the page as it was.
	$builder_width_post = sanitize_key( wp_unslash( $_POST['_bundle_builder_width'] ?? 'column' ) );
	$product->update_meta_data( '_bundle_builder_width', 'full' === $builder_width_post ? 'full' : 'column' );

	// Item names linking to their own product pages (opt-in, off by default).
	$product->update_meta_data( '_bundle_link_items', isset( $_POST['_bundle_link_items'] ) ? 'yes' : '' );
	// Each item's regular price beside its sale price, and its SKU (opt-in, off by default).
	$product->update_meta_data( '_bundle_show_regular', isset( $_POST['_bundle_show_regular'] ) ? 'yes' : '' );
	$product->update_meta_data( '_bundle_show_sku', isset( $_POST['_bundle_show_sku'] ) ? 'yes' : '' );
	// Quantities and removes on the summary's lines (opt-in, off by default).
	$product->update_meta_data( '_bundle_summary_edit', isset( $_POST['_bundle_summary_edit'] ) ? 'yes' : '' );

	// Itemise on the order (Pro): record components as their own priced + taxed
	// order lines. Same isset() checkbox shape, and only read when the toggle was
	// on screen to post it, so a build without the splitter leaves whatever a
	// merchant stored while they had it exactly as it was.
	if ( function_exists( 'bundle_boss_itemise_available' ) && bundle_boss_itemise_available() ) {
		$product->update_meta_data( '_bundle_boss_itemise_order', isset( $_POST['_bundle_boss_itemise_order'] ) ? 'yes' : '' );
	}

	// Exclude from coupons. Same isset() checkbox shape as above.
	$product->update_meta_data( '_bundle_boss_no_coupons', isset( $_POST['_bundle_boss_no_coupons'] ) ? 'yes' : '' );

	// Shop / archive button label. Blank falls back to the smart default
	// derived from the bundle's shape (see get_default_shop_button_label()).
	$shop_button = isset( $_POST['_bundle_shop_button_text'] ) ? sanitize_text_field( wp_unslash( $_POST['_bundle_shop_button_text'] ) ) : '';
	$product->update_meta_data( '_bundle_shop_button_text', $shop_button );

	// Weight mode (WC core saves the weight/dimensions fields themselves).
	$product->set_bundle_weight_mode( 'manual' === sanitize_key( wp_unslash( $_POST['_bundle_weight_mode'] ?? '' ) ) ? 'manual' : 'auto' );

	// Pricing mode + fixed price.
	$pricing_mode = sanitize_key( wp_unslash( $_POST['_bundle_pricing_mode'] ?? '' ) );
	$product->set_bundle_pricing_mode( $pricing_mode ); // setter coerces to discount | amount | fixed
	$fixed_price = isset( $_POST['_bundle_fixed_price'] ) ? bundle_boss_posted_decimal( $_POST['_bundle_fixed_price'] ) : 0;
	$product->set_bundle_fixed_price( max( 0, $fixed_price ) );
	$discount_amount = isset( $_POST['_bundle_discount_amount'] ) ? bundle_boss_posted_decimal( $_POST['_bundle_discount_amount'] ) : 0;
	$product->set_bundle_discount_amount( max( 0, $discount_amount ) );
	// A fixed-price bundle with no price would sell for nothing. The field is
	// required client-side; this flags the case server-side too (JS off / programmatic)
	// so the merchant sees a warning after the save completes.
	if ( 'fixed' === $pricing_mode && $fixed_price <= 0 ) {
		set_transient( 'bundle_boss_fixed_price_empty_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
	}
	// "This is intended", for a fixed price over a count that varies.
	bundle_boss_fixed_range_save( $product );

	// Base discount.
	$discount = isset( $_POST['_bundle_discount'] ) ? bundle_boss_posted_decimal( $_POST['_bundle_discount'] ) : 0;
	$discount = max( 0, min( 100, $discount ) );
	$product->set_bundle_discount( $discount );

	// Price tiers.
	$raw_tiers = isset( $_POST['_bundle_price_tiers'] ) && is_array( $_POST['_bundle_price_tiers'] )
		? map_deep( wp_unslash( $_POST['_bundle_price_tiers'] ), 'sanitize_text_field' ) : array();
	$tiers     = array();
	foreach ( $raw_tiers as $t ) {
		$min_qty      = max( 2, (int) ( $t['min_qty'] ?? 2 ) );
		$discount_pct = max( 0, min( 100, bundle_boss_posted_decimal( $t['discount_pct'] ?? 0 ) ) );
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
	$product->update_meta_data( '_bundle_worth_line', isset( $_POST['_bundle_worth_line'] ) ? 'yes' : '' );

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

	// Money values inside item rows arrive in the store's decimal notation;
	// normalise them once here so every later cast reads dots.
	foreach ( $raw_items as &$bb_it ) {
		if ( isset( $bb_it['choice_discount'] ) && '' !== $bb_it['choice_discount'] ) {
			$bb_it['choice_discount'] = (string) bundle_boss_posted_decimal( $bb_it['choice_discount'] );
		}
		foreach ( array( 'box_sizes' => 'price', 'box_discount_tiers' => 'discount_pct' ) as $bb_list => $bb_key ) {
			if ( ! empty( $bb_it[ $bb_list ] ) && is_array( $bb_it[ $bb_list ] ) ) {
				foreach ( $bb_it[ $bb_list ] as &$bb_row ) {
					if ( isset( $bb_row[ $bb_key ] ) && '' !== $bb_row[ $bb_key ] ) {
						$bb_row[ $bb_key ] = (string) bundle_boss_posted_decimal( $bb_row[ $bb_key ] );
					}
				}
				unset( $bb_row );
			}
		}
	}
	unset( $bb_it );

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

	$items  = array();
	$stored = (array) $product->get_bundle_items();
	foreach ( $raw_items as $item ) {
		// A Pro item this site cannot run was drawn as a kept row: it goes
		// back exactly as it was stored, read from the bundle, never from the
		// form. Without this, Update on an unlicensed site deleted it.
		if ( is_array( $item ) && isset( $item['bb_kept_row'] ) && ! bundle_boss_pro_items_on() ) {
			$kept = $stored[ (int) $item['bb_kept_row'] ] ?? null;
			if ( is_array( $kept ) && 'choice' === ( $kept['source'] ?? 'fixed' ) ) {
				$items[] = $kept;
			}
			continue;
		}
		$built = bundle_boss_posted_item_row( $item );
		if ( null === $built ) {
			continue;
		}
		// Modules may enrich the saved item (Builder: personalisation add-ons).
		// The bundle still holds what it stored until the loop is done.
		$items[] = apply_filters( 'bundle_boss_save_item', $built, $item, $product );
	}

	$product->set_bundle_items( $items );
	// phpcs:enable
}

/**
 * One posted editor row as the bundle stores it, before any module enriches
 * it: a row a module claims (a choice slot), or a fixed row built here. Null
 * for a row that stores nothing. The save enriches what this returns; the
 * questions card reads it as it stands, before the bundle is saved.
 *
 * @param mixed $item One posted row, unslashed and sanitized.
 * @return array|null
 */
function bundle_boss_posted_item_row( $item ): ?array {
	// Modules may claim and sanitize an entire raw row (e.g. choice slots).
	$claimed = apply_filters( 'bundle_boss_sanitize_item_row', null, $item );
	if ( is_array( $claimed ) ) {
		return $claimed;
	}

	$product_id = (int) ( $item['product_id'] ?? 0 );
	if ( ! $product_id ) {
		return null;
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

	return array(
		'product_id'         => $product_id,
		'quantity'           => $min_qty,
		'min_quantity'       => $min_qty,
		'max_quantity'       => $max_qty,
		'optional'           => $optional,
		'slot_hide_image'    => $hide_image,
		'hide_item_prices'   => ! empty( $item['hide_item_prices'] ),
		'allowed_attributes' => $allowed,
		'variation_display'  => $var_display,
		'note'               => bundle_boss_item_note_clean( $item['note'] ?? '' ),
	);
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
		'_bundle_buy_note'        => (string) $product->get_meta( '_bundle_buy_note' ),
		'_bundle_builder_width'   => (string) ( $product->get_meta( '_bundle_builder_width' ) ?: 'column' ),
		'_bundle_weight_mode'     => 'manual' === $product->get_bundle_weight_mode() ? 'manual' : 'auto',
		'_bundle_pricing_mode'    => $product->get_bundle_pricing_mode(),
		'_bundle_fixed_price'     => $product->get_bundle_fixed_price(),
		// "This is intended", or a wizard edit would ask about the range again.
		'_bundle_fixed_range_ok'  => (string) $product->get_meta( '_bundle_fixed_range_ok' ),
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
	// On unless switched off, so a wizard edit keeps it as the bundle has it.
	if ( bundle_boss_show_item_lines( $product ) ) {
		$post['_bundle_item_lines'] = 'yes';
	}
	foreach ( array( '_bundle_show_regular', '_bundle_show_sku', '_bundle_summary_edit' ) as $bb_key ) {
		if ( 'yes' === (string) $product->get_meta( $bb_key ) ) {
			$post[ $bb_key ] = 'yes';
		}
	}
	if ( 'yes' === (string) $product->get_meta( '_bundle_boss_itemise_order' ) ) {
		$post['_bundle_boss_itemise_order'] = 'yes';
	}
	if ( 'yes' === (string) $product->get_meta( '_bundle_boss_no_coupons' ) ) {
		$post['_bundle_boss_no_coupons'] = 'yes';
	}
	// Same isset() checkbox shape for the sale-badge opt-out.
	if ( 'yes' === (string) $product->get_meta( '_bundle_hide_sale_badge' ) ) {
		$post['_bundle_hide_sale_badge'] = 'yes';
	}
	if ( 'yes' === (string) $product->get_meta( '_bundle_worth_line' ) ) {
		$post['_bundle_worth_line'] = 'yes';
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
			if ( ! empty( $item['note'] ) ) {
				$row['note'] = (string) $item['note'];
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

/**
 * A count the page writes live ("5 products"), in every plural form the
 * language has: Polish says "2 produkty" but "5 produktów", which a one/many
 * pair cannot. $say( $n ) returns the _n() line for $n. The page is handed
 * each different line once ('forms') and, for 0 to 199, which line that
 * number takes ('idx', one digit each); a number from 200 up reads as
 * 100 + its last two digits, which every language's plural rule treats alike.
 *
 * @param callable $say The _n() line for a number.
 * @return array{forms: string[], idx: string}
 */
function bundle_boss_count_forms( callable $say ): array {
	$forms = array();
	$idx   = '';
	for ( $n = 0; $n < 200; $n++ ) {
		$line = (string) $say( $n );
		$at   = array_search( $line, $forms, true );
		if ( false === $at ) {
			$at      = count( $forms );
			$forms[] = $line;
		}
		$idx .= (string) min( 9, (int) $at );
	}
	return array(
		'forms' => $forms,
		'idx'   => $idx,
	);
}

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
				// Nav summaries: the one-line state under each bundle tab.
				// The counts come in every plural form the language has (bundle_boss_count_forms).
				'sumProducts'   => bundle_boss_count_forms(
					static function ( $n ) {
						/* translators: %d: how many fixed products the bundle holds */
						return _n( '%d product', '%d products', $n, 'bundle-boss' );
					}
				),
				'sumPicklists'  => bundle_boss_count_forms(
					static function ( $n ) {
						/* translators: %d: how many pick lists (a slot the customer chooses from) the bundle holds */
						return _n( '%d pick list', '%d pick lists', $n, 'bundle-boss' );
					}
				),
				'sumOff'        => __( 'off', 'bundle-boss' ),
				'sumFixed'      => __( 'Fixed', 'bundle-boss' ),
				'sumTiers'      => bundle_boss_count_forms(
					static function ( $n ) {
						/* translators: %d: how many bulk discount rows the bundle has */
						return _n( '%d bulk discount', '%d bulk discounts', $n, 'bundle-boss' );
					}
				),
				'sumBogo'       => __( 'Buy X, get Y', 'bundle-boss' ),
				'sumRelated'    => __( 'related bundle', 'bundle-boss' ),
				'sumRelateds'   => __( 'related bundles', 'bundle-boss' ),
				'sumBadgeOff'   => __( 'sale badge hidden', 'bundle-boss' ),
				'sumMore'       => bundle_boss_count_forms(
					static function ( $n ) {
						/* translators: %d: how many more promotions are switched off and could be switched on, after the names of those that are on */
						return _n( '%d more available', '%d more available', $n, 'bundle-boss' );
					}
				),
				'sumNothingOn'  => __( 'Nothing on', 'bundle-boss' ),
				'sumAvailable'  => bundle_boss_count_forms(
					static function ( $n ) {
						/* translators: %d: how many promotions are switched off and could be switched on, after "Nothing on" */
						return _n( '%d available', '%d available', $n, 'bundle-boss' );
					}
				),
				'sumEdit'       => __( 'Edit', 'bundle-boss' ),
				'sumClose'      => __( 'Close', 'bundle-boss' ),
				/* translators: 1: offered count, 2: total options */
				'offeredOf'     => __( '%1$d of %2$d offered', 'bundle-boss' ),
				/* translators: %d: total options */
				'offeredAll'    => __( 'All %d offered', 'bundle-boss' ),
				'offeredNone'   => __( 'Not offered in this bundle.', 'bundle-boss' ),
				'change'        => __( 'Change', 'bundle-boss' ),
				'done'          => __( 'Done', 'bundle-boss' ),
				'swOn'          => __( 'On', 'bundle-boss' ),
				'swOff'         => __( 'Off', 'bundle-boss' ),
				'groupBundle'   => __( 'Bundle', 'bundle-boss' ),
				'groupProduct'  => __( 'Product', 'bundle-boss' ),
				'sumInStock'    => __( 'In stock', 'bundle-boss' ),
				'sumOutOfStock' => __( 'Out of stock', 'bundle-boss' ),
				'sumCap'        => __( 'cap', 'bundle-boss' ),
				'tierFrom'      => __( 'From', 'bundle-boss' ),
				'tierItems'     => __( 'bundles,', 'bundle-boss' ),
				'tierOff'       => __( '% off', 'bundle-boss' ),
				/* translators: %d: quantity */
				'chipQty'       => __( 'Qty %d', 'bundle-boss' ),
				/* translators: 1: minimum quantity, 2: maximum quantity */
				'chipRange'     => __( '%1$d to %2$d', 'bundle-boss' ),
				/* translators: %d: minimum quantity */
				'chipMin'       => __( '%d or more', 'bundle-boss' ),
				'sumPhotoHidden' => __( 'photo hidden', 'bundle-boss' ),
				// The Bundle Display tab carries "New" while the two layouts are new.
				'tabNew'         => bundle_boss_layouts_are_new() ? __( 'New', 'bundle-boss' ) : '',
				'cardNameSave'   => __( 'Use this card name', 'bundle-boss' ),
				'cardNameCancel' => __( 'Keep the name as it was', 'bundle-boss' ),
			),
			'weightUnit' => get_option( 'woocommerce_weight_unit', 'kg' ),
		)
	);

	wp_enqueue_style(
		'bundle-boss-admin',
		BUNDLE_BOSS_URL . 'css/admin.css',
		array(),
		bundle_boss_asset_version( 'css/admin.css' )
	);
}

/**
 * A card-picker that DRIVES an existing select: the shipped "How shoppers
 * pick" pattern applied to the dropdowns already here (the admin rethink).
 * The select keeps its name, value and change events, so every save path,
 * dependent toggle and hydrate behaviour is untouched; the cards are
 * signage on top, wired by admin.js. An option a module added through the
 * select's filter with no card meta still gets a plain card, so nothing
 * third party disappears.
 *
 * @param string $select_id The id of the select the cards drive.
 * @param array  $options   value => label, the SAME list the select renders.
 * @param array  $meta      value => [ 'hint' => string, 'wf' => inline svg ].
 */
function bundle_boss_select_cards( string $select_id, array $options, array $meta ): void {
	echo '<div class="bb-selcards" data-for="' . esc_attr( $select_id ) . '">';
	foreach ( $options as $value => $label ) {
		$m  = $meta[ $value ] ?? array();
		$wf = $m['wf'] ?? '<svg viewBox="0 0 100 52"><rect class="wfr" x="8" y="8" width="84" height="36" rx="3"/></svg>';
		echo '<button type="button" class="bb-look bb-selcard" data-value="' . esc_attr( $value ) . '">';
		echo '<span class="bb-look-tick" aria-hidden="true"></span>';
		echo '<span class="bb-look-wf">' . $wf . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG supplied by the call sites.
		echo '<span class="bb-look-name">' . esc_html( $label );
		foreach ( (array) ( $m['badges'] ?? array() ) as $bb_badge ) {
			echo ' <span class="bb-look-badge">' . esc_html( $bb_badge ) . '</span>';
		}
		echo '</span>';
		if ( ! empty( $m['hint'] ) ) {
			echo '<span class="bb-look-hint">' . esc_html( $m['hint'] ) . '</span>';
		}
		echo '</button>';
	}
	echo '</div>';
}

// The side-column preview rail (admin rethink, slice 4) is retired: the
// unified panel in includes/editor-preview.php carries both the draft AND
// the last-saved page, in the wide column where a storefront actually fits.

/**
 * A quiet feature row (the admin rethink): every whole-bundle feature stays
 * visible all the time. Off is one calm line, on carries a green edge and
 * its configured summary. The actions read Edit, then the switch, then a
 * small On/Off word, exactly as the approved mockup draws them.
 *
 * The switch is real in one of two ways:
 *  - toggle_html: the caller's own enabled checkbox, rendered verbatim and
 *    dressed as the switch by CSS, so it posts exactly as it always has.
 *  - no toggle_html (a feature whose on-ness is its data, like a countdown's
 *    end date): a headless switch button that admin.js wires to clear the
 *    editor's fields when switched off and restore them when switched back
 *    on, so "off" genuinely saves as off. Pass 'switch' => false for rows
 *    that are pure signage (the FBT pointer) and take no switch at all.
 *
 * @param array  $r           row_id, icon, name, desc, on, summary,
 *                            tag (string), toggle_html (a REAL control the
 *                            caller escaped), switch (false to omit),
 *                            edit_label ("Edit fields", "Edit rules").
 * @param string $editor_html The feature's field markup, captured verbatim.
 */
function bundle_boss_promo_row( array $r, string $editor_html = '' ): void {
	$on          = ! empty( $r['on'] );
	$has_switch  = ! array_key_exists( 'switch', $r ) || false !== $r['switch'];
	$has_control = ! empty( $r['toggle_html'] );
	echo '<div class="bb-qrow' . ( $on ? ' is-on' : '' ) . ( $has_switch || $has_control ? '' : ' is-pointer' ) . '" data-name="' . esc_attr( $r['name'] ?? '' ) . '">';
	echo '<span class="bb-qrow-icon" aria-hidden="true">' . esc_html( $r['icon'] ?? '' ) . '</span>';
	echo '<span class="bb-qrow-body">';
	echo '<span class="bb-qrow-name">' . esc_html( $r['name'] ?? '' );
	if ( ! empty( $r['tag'] ) ) {
		echo ' <span class="bb-where-tag">' . esc_html( $r['tag'] ) . '</span>';
	}
	echo '</span>';
	if ( ! empty( $r['desc'] ) ) {
		echo '<span class="bb-qrow-desc">' . esc_html( $r['desc'] ) . '</span>';
	}
	if ( ! empty( $r['summary'] ) ) {
		echo '<span class="bb-qrow-sum">' . esc_html( $r['summary'] ) . '</span>';
	}
	echo '</span>';
	echo '<span class="bb-qrow-actions">';
	if ( '' !== $editor_html ) {
		echo '<button type="button" class="button-link bb-qrow-edit">'
			. esc_html( ! empty( $r['edit_label'] ) ? $r['edit_label'] : __( 'Edit', 'bundle-boss' ) )
			. '</button>';
	}
	if ( $has_control ) {
		echo '<span class="bb-sw-shell">';
		echo $r['toggle_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a real form control the caller built with its own escaping.
		echo '</span>';
	} elseif ( $has_switch ) {
		echo '<button type="button" class="bb-sw' . ( $on ? ' is-on' : '' ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: feature name */ __( 'Toggle %s', 'bundle-boss' ), $r['name'] ?? '' ) ) . '"></button>';
	}
	if ( $has_control || $has_switch ) {
		echo '<span class="bb-sw-lab">' . ( $on ? esc_html__( 'On', 'bundle-boss' ) : esc_html__( 'Off', 'bundle-boss' ) ) . '</span>';
	}
	echo '</span></div>';
	if ( '' !== $editor_html ) {
		echo '<div class="bb-qedit" hidden>' . $editor_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- field markup captured from the panel with its own escaping.
	}
}

// -----------------------------------------------------------------
// AJAX: product search (used by Select2 in admin row)
// -----------------------------------------------------------------

// -----------------------------------------------------------------
// Admin notices: a bundle references a product that no longer exists
// (or is trashed / unpublished). Two moments: opening the bundle in
// the editor, and the moment a product inside bundles is trashed.
// -----------------------------------------------------------------

add_filter( 'display_post_states', 'bundle_boss_dead_component_post_state', 10, 2 );

/**
 * On the Products list, a bundle with a dead reference wears a state label in
 * the same slot WordPress uses for "Draft". The trash-time notice is seen
 * once by whoever did the trashing, and the editor notice only by whoever
 * opens the bundle; this is the standing signal in the screen merchants
 * actually live in, so a bundle cannot quietly stop selling for weeks.
 *
 * @param string[] $states
 * @param WP_Post  $post
 * @return string[]
 */
function bundle_boss_dead_component_post_state( $states, $post ) {
	if ( $post instanceof WP_Post && 'product' === $post->post_type
		&& function_exists( 'bundle_boss_dead_component_rows' ) ) {
		$product = wc_get_product( $post->ID );
		$dead    = ( $product && $product->is_type( 'bundle' ) ) ? bundle_boss_dead_component_rows( $product ) : array();
		if ( $dead ) {
			// A dead required item stops the sale; a dead optional one only
			// drops off the page, so the label must not claim the bundle is
			// off sale when it is still selling. An item held for want of the
			// answer the bundle includes is not missing, so it is not called so.
			$held = ! array_diff( array_column( $dead, 'status' ), array( 'held' ) );
			$pro  = ! array_diff( array_column( $dead, 'status' ), array( 'needs_pro' ) );
			if ( $pro ) {
				$states['bundle_boss_dead_component'] = bundle_boss_dead_required_rows( $product )
					? __( 'Unavailable: needs BundleBoss Pro', 'bundle-boss' )
					: __( 'An optional item needs BundleBoss Pro', 'bundle-boss' );
			} elseif ( bundle_boss_dead_required_rows( $product ) ) {
				$states['bundle_boss_dead_component'] = $held
					? __( 'Unavailable: an item is on hold', 'bundle-boss' )
					: __( 'Unavailable: an item is missing', 'bundle-boss' );
			} else {
				$states['bundle_boss_dead_component'] = $held
					? __( 'An optional item is on hold', 'bundle-boss' )
					: __( 'An optional item is missing', 'bundle-boss' );
			}
		}
	}
	return $states;
}

add_action( 'admin_notices', 'bundle_boss_dead_items_editor_notice' );

/**
 * On the bundle's own edit screen: name the rows whose product is gone, so
 * the merchant knows why the bundle stopped selling and which rows to fix.
 * Render-time, not save-time — stores decay into this state without a save.
 */
function bundle_boss_dead_items_editor_notice() {
	if ( ! function_exists( 'get_current_screen' ) || ! function_exists( 'bundle_boss_dead_component_rows' ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || 'product' !== $screen->id || empty( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen context.
		return;
	}
	$product = wc_get_product( absint( $_GET['post'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! $product || ! $product->is_type( 'bundle' ) ) {
		return;
	}
	$dead = bundle_boss_dead_component_rows( $product );
	if ( ! $dead ) {
		return;
	}

	// Required rows stop the sale; optional rows only drop off the page. Say
	// which is which, so a merchant is never told a selling bundle is off sale.
	$required = array();
	$optional = array();
	$gone     = false; // at least one row the shop has to restore or remove
	$pro      = false; // at least one Pro item this site cannot run
	foreach ( $dead as $row ) {
		if ( 'needs_pro' === $row['status'] ) {
			$pro  = true;
			$line = sprintf(
				/* translators: 1: what it is, 2: the detail in brackets, e.g. a price or a state */
				__( '%1$s (%2$s)', 'bundle-boss' ),
				'' !== ( $row['label'] ?? '' ) ? $row['label'] : bundle_boss_choice_mode_name( $row['mode'] ?? 'one' ),
				__( 'needs BundleBoss Pro', 'bundle-boss' )
			);
			if ( empty( $row['optional'] ) ) {
				$required[] = $line;
			} else {
				$optional[] = $line;
			}
			continue;
		}
		if ( 'held' !== $row['status'] ) {
			$gone = true;
		}
		if ( 'deleted' === $row['status'] ) {
			/* translators: %d: the deleted product's old id */
			$line = sprintf( __( 'a deleted product (was #%d)', 'bundle-boss' ), $row['product_id'] );
		} else {
			$name = get_the_title( $row['product_id'] );
			if ( 'held' === $row['status'] ) {
				$state = __( 'it does not offer the included answer', 'bundle-boss' );
			} else {
				$state = 'trash' === $row['status'] ? __( 'in the trash', 'bundle-boss' ) : __( 'not published', 'bundle-boss' );
			}
			/* translators: 1: what it is, 2: the detail in brackets, e.g. a price or a state */
			$line = sprintf( __( '%1$s (%2$s)', 'bundle-boss' ), $name ?: '#' . $row['product_id'], $state );
		}
		if ( empty( $row['optional'] ) ) {
			$required[] = $line;
		} else {
			$optional[] = $line;
		}
	}

	$sentences = array();
	if ( $required ) {
		/* translators: %s: list of the affected items */
		$sentences[] = sprintf( __( 'Shoppers cannot buy this bundle: it includes %s.', 'bundle-boss' ), implode( ', ', $required ) );
	}
	if ( $optional ) {
		/* translators: %s: list of the affected optional items */
		$sentences[] = sprintf( __( 'Shoppers no longer see the optional %s.', 'bundle-boss' ), implode( ', ', $optional ) );
		if ( ! $required ) {
			$sentences[] = __( 'The rest of the bundle still sells.', 'bundle-boss' );
		}
	}
	$fixes = array();
	if ( $pro ) {
		$fixes[] = __( 'Activate your BundleBoss Pro licence to sell it again. Updating the bundle keeps the item as it is.', 'bundle-boss' );
	}
	if ( $gone ) {
		$fixes[] = __( 'Restore the product, or remove it from the bundle and update.', 'bundle-boss' );
	} elseif ( ! $pro ) {
		$fixes[] = __( 'Under Other product options, choose an answer the product offers, or set the question to Not offered for it.', 'bundle-boss' );
	}
	printf(
		'<div class="notice notice-warning"><p><strong>%s</strong> %s %s</p></div>',
		esc_html__( 'BundleBoss:', 'bundle-boss' ),
		esc_html( implode( ' ', $sentences ) ),
		esc_html( implode( ' ', $fixes ) )
	);
}

add_action( 'trashed_post', 'bundle_boss_warn_on_trashed_component' );

/**
 * The moment a product is trashed, say which bundles it just switched off.
 * Without this the merchant tidies their catalogue and finds out from a
 * shopper that three bundles have quietly stopped selling.
 */
function bundle_boss_warn_on_trashed_component( $post_id ) {
	if ( 'product' !== get_post_type( $post_id ) || ! function_exists( 'wc_get_products' ) ) {
		return;
	}
	$bundles = wc_get_products(
		array(
			'type'   => 'bundle',
			'status' => 'publish',
			'limit'  => -1,
		)
	);
	// Where it was required, the bundle stops selling; where it was an
	// optional extra, the bundle sells on without it. Two lists, two messages.
	$hit      = array();
	$optional = array();
	foreach ( $bundles as $bundle ) {
		if ( ! method_exists( $bundle, 'get_bundle_items' ) ) {
			continue;
		}
		$as_required = false;
		$as_optional = false;
		foreach ( (array) $bundle->get_bundle_items() as $item ) {
			if ( is_array( $item ) && (int) ( $item['product_id'] ?? 0 ) === (int) $post_id ) {
				if ( empty( $item['optional'] ) ) {
					$as_required = true;
				} else {
					$as_optional = true;
				}
			}
		}
		if ( $as_required ) {
			$hit[] = $bundle->get_name();
		} elseif ( $as_optional && ! bundle_boss_dead_required_rows( $bundle ) ) {
			// Only claim "still sells" for a bundle that does: one already
			// stopped by another missing item wears its own Products list label.
			$optional[] = $bundle->get_name();
		}
	}
	if ( $hit || $optional ) {
		set_transient(
			'bundle_boss_trashed_component_' . get_current_user_id(),
			array(
				'product'  => get_the_title( $post_id ),
				'bundles'  => array_slice( $hit, 0, 5 ),
				'more'     => max( 0, count( $hit ) - 5 ),
				'optional' => array_slice( $optional, 0, 5 ),
				'opt_more' => max( 0, count( $optional ) - 5 ),
			),
			MINUTE_IN_SECONDS * 5
		);
	}
}

add_action( 'admin_notices', 'bundle_boss_trashed_component_notice' );

function bundle_boss_trashed_component_notice() {
	$key  = 'bundle_boss_trashed_component_' . get_current_user_id();
	$info = get_transient( $key );
	if ( ! $info ) {
		return;
	}
	delete_transient( $key );

	$list = static function ( array $names, int $more ): string {
		$out = implode( ', ', array_map( 'esc_html', $names ) );
		if ( $more ) {
			/* translators: %d: how many further bundles are affected */
			$out .= ' ' . sprintf( esc_html__( 'and %d more', 'bundle-boss' ), $more );
		}
		return $out;
	};

	$sentences = array();
	if ( ! empty( $info['bundles'] ) ) {
		$sentences[] = sprintf(
			/* translators: 1: the trashed product's name, 2: the bundles it is part of */
			esc_html__( '%1$s is part of these bundles: %2$s. Shoppers cannot buy them until it is restored or removed from them.', 'bundle-boss' ),
			esc_html( $info['product'] ),
			$list( (array) $info['bundles'], (int) ( $info['more'] ?? 0 ) )
		);
	}
	if ( ! empty( $info['optional'] ) ) {
		$sentences[] = sprintf(
			/* translators: 1: the trashed product's name, 2: the bundles it was an optional extra in */
			esc_html__( '%1$s was an optional extra in: %2$s. Those bundles still sell without it.', 'bundle-boss' ),
			esc_html( $info['product'] ),
			$list( (array) $info['optional'], (int) ( $info['opt_more'] ?? 0 ) )
		);
	}
	printf(
		'<div class="notice notice-warning is-dismissible"><p><strong>%s</strong> %s</p></div>',
		esc_html__( 'BundleBoss:', 'bundle-boss' ),
		implode( ' ', $sentences ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part escaped above.
	);
}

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
		esc_html__( 'This bundle is set to "One fixed price" but the price is empty, so it would sell for nothing. Enter the price, or switch to "A percentage off the items".', 'bundle-boss' )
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

// A fixed-price box whose minimum sits below its maximum (a "choose 1 to 16"
// hamper selling 2 sweets at the full £19.99) is one case of a fixed price
// over a count that varies: includes/fixed-range.php says it beside the
// price, in the products list and once after the update.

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
			esc_html( bundle_boss_price_text( (float) $data[1] ) ),
			esc_html( bundle_boss_price_text( (float) $data[2] ) )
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
	if ( ! $product ) {
		wp_send_json_success( array( 'html' => '' ) );
	}

	if ( ! $product->is_type( 'variable' ) ) {
		// An optioned SIMPLE (Pro slot options) has per-unit choices too:
		// return its note so the row unlocks the same controls a variable
		// product does the moment it is picked, with no save round-trip.
		$bb_axes = bundle_boss_unit_choices( $product );
		wp_send_json_success( array( 'html' => $bb_axes ? bundle_boss_optioned_simple_note( $bb_axes ) : '' ) );
	}

	ob_start();
	bundle_boss_render_allowed_variations( $index, $product, array() );
	$html = ob_get_clean();

	wp_send_json_success( array( 'html' => $html ) );
}

/**
 * The note shown inside an item row's options box for a SIMPLE product whose
 * per-unit choices come from Pro option sets: names the sets and points at
 * the product, since there is nothing to restrict here (yet). Shared by the
 * row render and the live product-change ajax so both paths stay identical.
 */
function bundle_boss_optioned_simple_note( array $axes ): string {
	// Named by what the shopper is asked, never by whatever the answering plugin
	// happens to call its own storage. A merchant reading this row should not
	// have to know which plugin supplied the choices, only where to edit them.
	$names = implode( ', ', array_filter( wp_list_pluck( $axes, 'label' ) ) );
	return '<p class="bb-optioned-note">' . esc_html(
		sprintf(
			/* translators: %s: comma-separated names of the choices, e.g. "Colour, Size" */
			__( 'Per-unit choices come from this product: %s. Edit them on the product.', 'bundle-boss' ),
			$names
		)
	) . '</p>';
}

// -----------------------------------------------------------------
// A product in the bundle that no customer can buy (#201)
// -----------------------------------------------------------------

/**
 * The names of this bundle's products that a customer cannot buy: a variable
 * product with no variation for sale (none made, none priced or published), or
 * none left by the row's own limits. Each keeps the whole bundle out of the
 * basket, and the shop page can only say "currently unavailable".
 *
 * @return string[] Product names, each once, in the bundle's order.
 */
function bundle_boss_unbuyable_item_names( WC_Product $bundle ): array {
	if ( ! method_exists( $bundle, 'get_bundle_items' ) ) {
		return array();
	}
	$names = array();
	foreach ( (array) $bundle->get_bundle_items() as $item ) {
		if ( 'choice' === ( $item['source'] ?? '' ) ) {
			continue;
		}
		$p = wc_get_product( (int) ( $item['product_id'] ?? 0 ) );
		if ( ! $p || ! $p->is_type( 'variable' ) ) {
			continue;
		}
		$vars = bundle_boss_filter_variations( bundle_boss_slugify_variation_attributes( $p->get_available_variations() ), (array) ( $item['allowed_attributes'] ?? array() ) );
		if ( ! $vars ) {
			$names[ $p->get_id() ] = $p->get_name();
		}
	}
	return array_values( $names );
}

/** A warning on the bundle's edit screen while one of its products cannot be bought. */
function bundle_boss_admin_unbuyable_items_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'product' !== $screen->id || 'post' !== $screen->base ) {
		return;
	}
	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which product this screen shows.
	$bundle  = $post_id ? wc_get_product( $post_id ) : null;
	if ( ! $bundle || ! $bundle->is_type( 'bundle' ) ) {
		return;
	}
	$names = bundle_boss_unbuyable_item_names( $bundle );
	if ( ! $names ) {
		return;
	}
	$message = sprintf(
		/* translators: %s: one product name, or a list of them ("A, B and C") */
		_n(
			'%s has no variation a customer can buy, so this bundle cannot be added to the cart. Add its variations and their prices in WooCommerce.',
			'%s have no variation a customer can buy, so this bundle cannot be added to the cart. Add their variations and prices in WooCommerce.',
			count( $names ),
			'bundle-boss'
		),
		wp_sprintf_l( '%l', $names )
	);
	echo '<div class="notice notice-warning bb-unbuyable-notice"><p>' . esc_html( $message ) . '</p></div>';
}
add_action( 'admin_notices', 'bundle_boss_admin_unbuyable_items_notice' );
