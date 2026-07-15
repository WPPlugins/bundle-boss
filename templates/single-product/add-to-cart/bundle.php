<?php
/**
 * Bundle add-to-cart template.
 * WooCommerce loads this automatically for products of type 'bundle'.
 *
 * @var Bundle_Boss_Product_Bundle $product  Available from WC global.
 */
defined( 'ABSPATH' ) || exit;

// This template is rendered inside wc_get_template()'s function scope, so the
// variables below are local, not globals; and its $_GET/$_POST reads are
// read-only prefill that is re-validated at add-to-cart. Silence those two
// false positives for the whole template.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended

global $product;

$bundle_items = $product->get_bundle_items();
if ( empty( $bundle_items ) ) {
	echo '<p>' . esc_html__( 'This bundle has no products configured yet.', 'bundle-boss' ) . '</p>';
	return;
}

// A choice-slot / build-a-box bundle can only be configured by the Builder (Pro).
// If the Builder is not active (e.g. Pro was deactivated on a store that had built
// such bundles), we cannot render a working configurator, so show a clear message
// rather than a broken, partial form that could sell an incomplete bundle.
if ( ! function_exists( 'bundle_boss_item_is_choice' ) && bundle_boss_has_choice_items( $bundle_items ) ) {
	// Customer-facing copy stays neutral (no brand name) so the shop doesn't
	// surface our plugin to its shoppers; the seller is told separately, in wp-admin.
	echo '<p class="bundle-boss-init-error">' . esc_html__( 'Sorry, this product is currently unavailable. Please contact the shop.', 'bundle-boss' ) . '</p>';
	return;
}

// A bundle that manages its own stock and has sold out cannot be bought: WC_Cart
// refuses the add with "Sorry, this product cannot be purchased." Guard on the
// SAME predicate the cart refuses on, so the page and the cart can never
// disagree — the bug this replaces was them disagreeing, and the shopper only
// finding out after configuring the whole bundle and pressing the button.
//
// Everything else already knew: the wrapper carries WC's "outofstock" class, the
// JSON-LD says schema.org/OutOfStock, and the shop loop drops to "Read more" via
// add_to_cart_text(). This page was the last one still looking buyable. A stock
// cap is how a merchant sells a limited run, so selling out is the expected end
// state, not an edge case.
//
// wc_get_stock_html() is WooCommerce's own, so the wording, markup and the
// merchant's "stock display format" setting match every other product type. A
// bundle not managing stock is always in stock and purchasable, so it never
// reaches this and renders exactly as before.
//
// A preview stands down: the wizard's product is unsaved, so exists() is false
// and with it is_purchasable() — nothing to do with stock — and a merchant
// previewing a sold-out bundle still needs to see their layout.
if ( ! bundle_boss_wizard_previewing() && ! $product->is_purchasable() ) {
	echo wc_get_stock_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce's own template output.
	return;
}

$discount = $product->get_bundle_discount();
$layout   = bundle_boss_effective_layout( $product ); // 'list'/'grid' in core; add-ons may register more (e.g. step-by-step)
$unit_layout = $product->get_bundle_unit_layout();      // 'stacked' | 'table' (per-unit arrangement)
// A 0% rung is a minimum, not an offer: it never renders as one, in the
// server pills here or in the JS ladder (bbTiers applies the same filter).
$tiers    = array_values( array_filter(
	$product->get_bundle_price_tiers(),
	function ( $bb_tier ) { return (float) ( $bb_tier['discount_pct'] ?? 0 ) > 0; }
) );
$is_edit  = isset( $_GET['bb_edit_key'] ) && ! empty( $_GET['bb_edit_key'] );
$edit_key = $is_edit ? sanitize_text_field( wp_unslash( $_GET['bb_edit_key'] ) ) : '';

// Shared build link (?bb_build=token) — same prefill machinery as edit
// mode, sourced from the URL instead of a cart line. Edit wins when both
// are present. A stale or malformed token degrades to a fresh page.
$share_token = isset( $_GET['bb_build'] ) ? sanitize_text_field( wp_unslash( $_GET['bb_build'] ) ) : '';
$share_build = ( ! $is_edit && $share_token )
	? bundle_boss_decode_build_token( $share_token, $product->get_id() )
	: null;

$prefill      = array();
$prefill_qtys = array();
// Item indexes the restored state actually contains — an optional item
// missing from this list was excluded and must come back excluded.
$edit_items = null;
// Chosen product per choice slot to restore server-side.
$restore_chosen = array();

if ( $is_edit ) {
	$prefill      = bundle_boss_get_edit_prefill( $edit_key );
	$prefill_qtys = bundle_boss_get_edit_qtys( $edit_key );
	$edit_items   = bundle_boss_get_edit_included_items( $edit_key );
	if ( function_exists( 'bundle_boss_builder_get_edit_chosen' ) ) {
		$restore_chosen = bundle_boss_builder_get_edit_chosen( $edit_key );
	}
} elseif ( $share_build ) {
	$prefill        = bundle_boss_get_share_prefill( $share_build );
	$prefill_qtys   = bundle_boss_get_share_qtys( $share_build );
	$edit_items     = bundle_boss_get_share_included_items( $share_build, $bundle_items );
	$restore_chosen = bundle_boss_get_share_chosen( $share_build );
}

$sale_end_str   = $product->get_meta( '_bundle_sale_end' );
$sale_start_str = $product->get_meta( '_bundle_sale_start' );
$sale_end_ts    = $sale_end_str ? strtotime( $sale_end_str ) : 0;
$sale_start_ts  = $sale_start_str ? strtotime( $sale_start_str ) : 0;
$now_ts         = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- sale fields are site-local naive datetimes; pairs with strtotime() on them.
$sale_active    = $sale_end_ts > $now_ts && ( ! $sale_start_ts || $sale_start_ts <= $now_ts );
// Progress bar reference: explicit start, else the anchor recorded when
// the sale was saved. Without either the bar has no meaning and is hidden.
$sale_anchor_str = $product->get_meta( '_bundle_sale_anchor' );
$sale_bar_ts     = $sale_start_ts ?: ( $sale_anchor_str ? (int) strtotime( $sale_anchor_str ) : 0 );

$related_ids = array_values(
	array_filter(
		array_map(
			'bundle_boss_localize_product_id',
			array_map( 'absint', (array) $product->get_meta( '_bundle_related_ids' ) )
		)
	)
);
?>

<?php
if ( $sale_active ) :
	$elapsed_pct = ( $sale_bar_ts && $sale_end_ts > $sale_bar_ts )
		? min( 100, max( 0, ( $now_ts - $sale_bar_ts ) / ( $sale_end_ts - $sale_bar_ts ) * 100 ) )
		: 0;
	?>
<div class="bb-sale-ending"
	data-end="<?php echo esc_attr( $sale_end_ts ); ?>"
	data-start="<?php echo esc_attr( $sale_bar_ts ); ?>">
	<div class="bb-sale-label"><?php esc_html_e( 'Sale Ending in', 'bundle-boss' ); ?></div>
	<?php if ( $sale_bar_ts && $sale_end_ts > $sale_bar_ts ) : ?>
	<div class="bb-sale-bar"><div class="bb-sale-bar-fill" style="width:<?php echo esc_attr( $elapsed_pct ); ?>%"></div></div>
	<?php endif; ?>
	<div class="bb-countdown">
		<span class="bb-cd-seg"><span class="bb-cd-val bb-cd-days">00</span><span class="bb-cd-unit"><?php esc_html_e( 'Days', 'bundle-boss' ); ?></span></span>
		<span class="bb-cd-sep">:</span>
		<span class="bb-cd-seg"><span class="bb-cd-val bb-cd-hours">00</span><span class="bb-cd-unit"><?php esc_html_e( 'Hrs', 'bundle-boss' ); ?></span></span>
		<span class="bb-cd-sep">:</span>
		<span class="bb-cd-seg"><span class="bb-cd-val bb-cd-mins">00</span><span class="bb-cd-unit"><?php esc_html_e( 'Min', 'bundle-boss' ); ?></span></span>
		<span class="bb-cd-sep">:</span>
		<span class="bb-cd-seg"><span class="bb-cd-val bb-cd-secs">00</span><span class="bb-cd-unit"><?php esc_html_e( 'Sec', 'bundle-boss' ); ?></span></span>
	</div>
</div>
<?php endif; ?>

<?php
$pricing_mode    = $product->get_bundle_pricing_mode();
// The effective price is window-aware: the promotion sale price while the
// countdown runs, the base fixed price otherwise.
$fixed_price     = $product->get_bundle_effective_fixed_price();
$discount_amount = $product->get_bundle_discount_amount();

// Compatibility rule edges (source → target) so the chooser only
// refreshes slots actually affected by a change.
$compat_edges = function_exists( 'bundle_boss_builder_get_rules' )
	? array_map(
		fn( $r ) => array(
			's'    => (int) $r['source_item'],
			't'    => (int) $r['target_item'],
			'mode' => 'limit' === ( $r['action'] ?? '' ) ? 'limit' : $r['mode'],
		),
		bundle_boss_builder_get_rules( $product )
	)
	: array();

// Boxes of this bundle already in the basket. Seeds the tray's tier projection
// AND (when non-zero) the initial "Your boxes" list, so a page load — fresh,
// edit mode, or after "Build a new box" — shows the running order immediately.
$bb_cart_count = bundle_boss_bundle_cart_count( $product->get_id() );

// Fixed vs configurable decides the tray's shape: a fixed bundle's boxes are
// identical, so its list is one quantity-bearing row (no edit, no build-a-new)
// and the building-state readback is skipped (the item cards ARE the contents).
$bb_is_configurable = bundle_boss_bundle_is_configurable( $product );

// The shopper-facing noun (box/bundle/kit…), singular + plural — used by the
// pricing pills, the tray copy and the buttons so the page speaks one language.
$bb_noun        = bundle_boss_bundle_noun( $product );
$bb_noun_plural = bundle_boss_bundle_noun( $product, true );
?>
<form class="bundle-boss-form"
		id="bundle-boss-form"
		data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
		data-permalink="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>"
		data-noun-one="<?php echo esc_attr( bundle_boss_bundle_noun( $product, false ) ); ?>"
		data-noun-many="<?php echo esc_attr( bundle_boss_bundle_noun( $product, true ) ); ?>"
		data-cart-count="<?php echo esc_attr( $bb_cart_count ); ?>"
		data-configurable="<?php echo $bb_is_configurable ? '1' : '0'; ?>"
		data-bundle-name="<?php echo esc_attr( $product->get_name() ); ?>"
		data-layout="<?php echo esc_attr( $layout ); ?>"
		data-discount="<?php echo esc_attr( $discount ); ?>"
		data-pricing-mode="<?php echo esc_attr( $pricing_mode ); ?>"
		<?php
		// Display basis, all three. The JS builds the running total by summing
		// data-unit-price (already converted) and then subtracts/replaces it
		// with these — so a raw figure here would be subtracted from a
		// converted one and the tray would contradict the price above it.
		// Charging never reads these: the cart re-prices from the raw meta.
		?>
		data-from-price="<?php echo esc_attr( bundle_boss_price_to_display( $product, (float) $product->get_from_price() ) ); ?>"
		data-fixed-price="<?php echo esc_attr( bundle_boss_price_to_display( $product, (float) $fixed_price ) ); ?>"
			data-discount-amount="<?php echo esc_attr( bundle_boss_price_to_display( $product, (float) $discount_amount ) ); ?>"
		data-tiers="<?php echo esc_attr( wp_json_encode( array_values( $tiers ) ) ); ?>"
		data-compat-edges="<?php echo esc_attr( wp_json_encode( $compat_edges ) ); ?>"
		data-edit-key="<?php echo esc_attr( $edit_key ); ?>">

	<?php wp_nonce_field( 'bundle_boss_add_to_cart', 'bundle_boss_nonce' ); ?>

	<?php
	// Two-column shell: builder on the left, order tray on the right. On list/grid
	// layouts at desktop width the tray becomes a sticky rail (see CSS); on narrow
	// screens and on Pro layouts (configurator etc.) these wrappers collapse to
	// display:contents, leaving the original single-column flow untouched.
	?>
	<div class="bb-form-cols">
	<div class="bb-build-col">

	<?php if ( ( 'discount' === $pricing_mode && $discount > 0 ) || ( 'amount' === $pricing_mode && $discount_amount > 0 ) || ! empty( $tiers ) ) : ?>
	<div class="bb-tiers">
		<?php if ( 'discount' === $pricing_mode && $discount > 0 ) : ?>
		<span class="bb-tier-pill">
			<?php /* translators: 1: the bundle noun (box, bundle…), 2: discount percentage */ echo esc_html( sprintf( __( '1 %1$s: %2$s%% off', 'bundle-boss' ), $bb_noun, $discount ) ); ?>
		</span>
		<?php endif; ?>
		<?php if ( 'amount' === $pricing_mode && $discount_amount > 0 ) : ?>
			<span class="bb-tier-pill">
				<?php /* translators: %s: formatted discount amount */ echo esc_html( sprintf( __( '%s off', 'bundle-boss' ), wp_strip_all_tags( wc_price( $discount_amount ) ) ) ); ?>
			</span>
			<?php endif; ?>
			<?php foreach ( $tiers as $tier ) : ?>
		<span class="bb-tier-pill">
			<?php /* translators: 1: bundle quantity, 2: the plural noun (boxes, bundles…), 3: discount percentage */ echo esc_html( sprintf( __( '%1$d+ %2$s: %3$s%% off', 'bundle-boss' ), (int) $tier['min_qty'], $bb_noun_plural, (float) $tier['discount_pct'] ) ); ?>
		</span>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>

	<?php
	// Promo banner slot (Builder: the BOGO offer) — at the top, by the pricing
	// pills, where the deal is actually seen before the customer configures.
	do_action( 'bundle_boss_before_items', $product );
	?>

	<?php do_action( 'bundle_boss_before_bundle_items', $layout, $bundle_items ); ?>

	<div class="bundle-items bundle-layout-<?php echo esc_attr( $layout ); ?>">
		<?php
		foreach ( $bundle_items as $item_index => $item ) :
			// Builder choice slots have no fixed product — the customer picks one.
			$is_choice    = function_exists( 'bundle_boss_item_is_choice' ) && bundle_boss_item_is_choice( $item );
			// A build-a-box slot is a choice slot in box mode: the customer picks
			// several different products from the pool, not one. It needs its own
			// "Choose 6" wording, not the pick-one "Choose 1 option" wording.
			$is_box       = function_exists( 'bundle_boss_item_is_box' ) && bundle_boss_item_is_box( $item );
			$item_product = $is_choice ? null : wc_get_product( bundle_boss_localize_product_id( (int) $item['product_id'] ) );
			if ( ! $is_choice && ! $item_product ) {
				continue;
			}

			$display_name = $is_choice
				? ( ( $item['slot_label'] ?? '' ) ?: __( 'Your choice', 'bundle-boss' ) )
				: $item_product->get_name();

			// Edit/share restore: re-render the previously chosen product
			// for choice slots when it is still in the pool.
			$chosen_product = null;
			if ( $is_choice && $restore_chosen && function_exists( 'bundle_boss_get_choice_pool' ) ) {
				$chosen_id = $restore_chosen[ $item_index ] ?? 0;
				if ( $chosen_id && in_array( $chosen_id, bundle_boss_get_choice_pool( $item ), true ) ) {
					$chosen_product = wc_get_product( $chosen_id );
				}
			}

			$min_qty     = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
			$max_qty     = (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 1 ); // 0 = no limit
			$is_optional = ! empty( $item['optional'] );
			$has_range   = 0 === $max_qty || $max_qty > $min_qty;
			// A concrete (non-choice) item whose product is entirely out of stock.
			// A variable product reports false here only when every variation is gone.
			$item_oos    = ! $is_choice && $item_product && ! $item_product->is_in_stock();
			// Optional items default to included; in edit mode the cart line decides.
			$is_included = ! $is_optional
				|| null === $edit_items
				|| in_array( $item_index, $edit_items, true );
			// An out-of-stock optional item defaults to EXCLUDED, so the rest of the
			// bundle still sells instead of the whole thing being blocked.
			if ( $is_optional && $item_oos ) {
				$is_included = false;
			}
			?>
		<div class="bundle-item <?php echo $is_optional ? 'bundle-item-optional' : ''; ?> <?php echo ! $is_included ? 'bundle-item-excluded' : ''; ?> <?php echo $item_oos ? 'bundle-item-oos' : ''; ?> <?php echo ! empty( $item['hide_item_prices'] ) ? 'bb-item-price-hidden' : ''; ?>"
			data-item-index="<?php echo esc_attr( $item_index ); ?>"
			data-optional="<?php echo esc_attr( $is_optional ? '1' : '0' ); ?>"
			data-choice="<?php echo $is_choice ? '1' : '0'; ?>"
			<?php if ( ! $is_choice ) : ?>
			data-product-id="<?php echo esc_attr( $item_product->get_id() ); ?>"
			<?php endif; ?>
			<?php if ( $is_choice && (float) ( $item['choice_discount'] ?? 0 ) > 0 ) : ?>
			data-choice-discount="<?php echo esc_attr( (float) $item['choice_discount'] ); ?>"
			<?php endif; ?>
			<?php if ( $is_choice && ! empty( $item['slot_hero'] ) ) : ?>
			data-hero="1"
			<?php endif; ?>
			role="group"
			aria-labelledby="bb-item-name-<?php echo esc_attr( $item_index ); ?>">

			<div class="bb-card-header"
				role="button"
				tabindex="0"
				aria-expanded="true"
				aria-controls="bb-card-body-<?php echo esc_attr( $item_index ); ?>">
				<div class="bb-card-header-left">
					<span class="bb-step" aria-hidden="true"><?php echo esc_html( $item_index + 1 ); ?></span>
					<div>
						<?php
					// Opt-in: a small arrow after the name opens the item's
					// own product page in a new tab. The name itself stays
					// plain text, so nobody navigates away by accident and
					// the half-built bundle survives.
					$bb_link_item = $product && 'yes' === $product->get_meta( '_bundle_link_items' )
						&& ( ( $item['source'] ?? '' ) !== 'choice' )
						&& $item_product instanceof WC_Product && $item_product->is_visible();
					?>
					<div class="bb-item-name" id="bb-item-name-<?php echo esc_attr( $item_index ); ?>">
						<?php echo esc_html( $display_name ); ?>
						<?php if ( $bb_link_item ) : ?>
							<a class="bb-view-link" href="<?php echo esc_url( get_permalink( $item_product->get_id() ) ); ?>"
								target="_blank" rel="noopener"
								aria-label="<?php /* translators: %s: product name */ echo esc_attr( sprintf( __( 'View %s in a new tab', 'bundle-boss' ), $display_name ) ); ?>" title="<?php /* translators: %s: product name */ echo esc_attr( sprintf( __( 'View %s in a new tab', 'bundle-boss' ), $display_name ) ); ?>"><svg viewBox="0 0 12 12" width="10" height="10" aria-hidden="true" focusable="false"><path d="M4 2h6v6M10 2 3.5 8.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></a>
						<?php endif; ?>
					</div>
						<div class="bb-item-meta">
							<?php if ( $is_box && function_exists( 'bundle_boss_box_has_sizes' ) && bundle_boss_box_has_sizes( $item ) ) : ?>
								<?php
								// Display basis, like the size buttons this line restates.
									$bb_prices = array_map(
										static fn( $s ) => bundle_boss_price_to_display( $product, (float) $s['price'] ),
										bundle_boss_box_sizes( $item )
									);
								echo esc_html(
									sprintf(
										/* translators: 1: lowest size price, 2: highest size price */
										__( 'Choose a size · %1$s to %2$s', 'bundle-boss' ),
										wp_strip_all_tags( wc_price( min( $bb_prices ) ) ),
										wp_strip_all_tags( wc_price( max( $bb_prices ) ) )
									)
								);
								?>
							<?php elseif ( $is_box ) : ?>
									<?php echo esc_html( bundle_boss_box_size_label( $min_qty, $max_qty ) ); ?>
								<?php elseif ( $is_choice && 0 === $max_qty ) : ?>
								<?php /* translators: %d: minimum quantity of the chosen product */ echo esc_html( sprintf( __( 'Choose 1 option · quantity %d or more', 'bundle-boss' ), $min_qty ) ); ?>
							<?php elseif ( $is_choice && $has_range ) : ?>
								<?php /* translators: 1: min, 2: max quantity of the chosen product */ echo esc_html( sprintf( __( 'Choose 1 option · quantity %1$d to %2$d', 'bundle-boss' ), $min_qty, $max_qty ) ); ?>
							<?php elseif ( $is_choice && $min_qty > 1 ) : ?>
								<?php /* translators: %d: fixed quantity of the chosen product */ echo esc_html( sprintf( __( 'Choose 1 option · quantity %d', 'bundle-boss' ), $min_qty ) ); ?>
							<?php elseif ( $is_choice ) : ?>
								<?php esc_html_e( 'Choose 1 option', 'bundle-boss' ); ?>
							<?php elseif ( 0 === $max_qty ) : ?>
								<?php /* translators: %d: minimum quantity */ echo esc_html( sprintf( __( 'Choose %d or more', 'bundle-boss' ), $min_qty ) ); ?>
							<?php elseif ( $has_range ) : ?>
								<?php /* translators: 1: minimum quantity, 2: maximum quantity */ echo esc_html( sprintf( __( 'Choose %1$d to %2$d', 'bundle-boss' ), $min_qty, $max_qty ) ); ?>
							<?php else : ?>
								<?php /* translators: %d: item quantity */ echo esc_html( sprintf( _n( '%d item', '%d items', $min_qty, 'bundle-boss' ), $min_qty ) ); ?>
							<?php endif; ?>
						</div>
					</div>
				</div>
				<?php if ( $item_oos ) : ?>
				<span class="bb-oos-badge"><?php esc_html_e( 'Out of stock', 'bundle-boss' ); ?></span>
				<?php elseif ( $is_optional ) : ?>
				<label class="bb-toggle">
					<input type="checkbox" class="bundle-item-include-toggle" <?php checked( $is_included ); ?>
							aria-label="<?php /* translators: %s: bundle item name */ echo esc_attr( sprintf( __( 'Include %s', 'bundle-boss' ), $display_name ) ); ?>">
					<span class="bb-toggle-track"><span class="bb-toggle-thumb"></span></span>
					<span class="bb-toggle-text"
						data-on="<?php esc_attr_e( 'Included', 'bundle-boss' ); ?>"
						data-off="<?php esc_attr_e( 'Add', 'bundle-boss' ); ?>"><?php echo $is_included ? esc_html__( 'Included', 'bundle-boss' ) : esc_html__( 'Add', 'bundle-boss' ); ?></span>
				</label>
				<?php endif; ?>
				<span class="bb-card-chevron" aria-hidden="true"></span>
			</div>

			<div class="bb-card-summary"></div>

			<div class="bb-card-body bundle-item-inner" id="bb-card-body-<?php echo esc_attr( $item_index ); ?>">

				<?php
				// Hide this item's single image column when the merchant chose to
				// (any item type), OR when it is a build-a-box slot — a box renders a
				// grid of product cards that each carry their own image.
				$slot_hide_image = ! empty( $item['slot_hide_image'] ) || $is_box;
				?>
				<?php if ( ! $slot_hide_image ) : ?>
				<div class="bundle-item-image bb-product-image">
					<?php
					if ( $is_choice ) :
						// Three states: chosen product's photo, the
						// merchant's slot image, or the quiet dashed tile.
						$slot_image_id = absint( $item['slot_image_id'] ?? 0 );
						$slot_full = '';
						$slot_alt  = '';
						if ( $chosen_product && $chosen_product->get_image_id() ) {
							$slot_img     = wp_get_attachment_image_url( $chosen_product->get_image_id(), 'woocommerce_thumbnail' );
							$slot_full    = wp_get_attachment_image_url( $chosen_product->get_image_id(), 'large' );
							$slot_alt     = $chosen_product->get_name();
							$slot_has_img = true;
						} elseif ( $slot_image_id ) {
							$slot_img     = wp_get_attachment_image_url( $slot_image_id, 'woocommerce_thumbnail' );
							$slot_full    = wp_get_attachment_image_url( $slot_image_id, 'large' );
							$slot_has_img = (bool) $slot_img;
						} else {
							$slot_img     = wc_placeholder_img_src( 'woocommerce_thumbnail' );
							$slot_has_img = false;
						}
						?>
					<img src="<?php echo esc_url( $slot_img ); ?>"
						alt="" class="bb-choice-thumb-img<?php echo $slot_has_img ? '' : ' bb-thumb-empty'; ?>"
						<?php if ( $slot_has_img && $slot_full ) : ?>
						data-full="<?php echo esc_url( $slot_full ); ?>"
						data-alt="<?php echo esc_attr( $slot_alt ); ?>"
						role="button" tabindex="0"
						aria-label="<?php esc_attr_e( 'View the design larger', 'bundle-boss' ); ?>"
						<?php endif; ?>>
					<?php elseif ( $item_product->get_image_id() ) : ?>
						<?php echo wp_kses_post( $item_product->get_image( 'woocommerce_thumbnail' ) ); ?>
					<?php else : ?>
						<span class="bb-noimg" aria-hidden="true"><?php echo esc_html( mb_substr( $item_product->get_name(), 0, 1 ) ); ?></span>
					<?php endif; ?>
				</div>
				<?php endif; ?>

				<div class="bundle-item-details bb-controls">
					<?php if ( $is_choice ) : ?>
						<?php
						// Edit/share restores render server-side — hand the hero
						// swap its full-size image so it can apply on load.
						$hero_src = ( ! empty( $item['slot_hero'] ) && $chosen_product && $chosen_product->get_image_id() )
							? wp_get_attachment_image_url( $chosen_product->get_image_id(), 'woocommerce_single' )
							: '';
						?>
					<?php
						// A Pro module may render this choice slot's body in place of the
						// pick-one chooser (build-a-box shows a pool of products with
						// quantity steppers). Returns true when handled; a pick-one slot,
						// or the free build, leaves the chooser below untouched.
						// $product (the bundle) rides along so a module can render its
						// prices in the store's tax basis: a box's size prices are
						// merchant-typed flat amounts, and the bundle is what the line
						// is finally priced and taxed as.
						$bb_slot_handled = (bool) apply_filters( 'bundle_boss_render_choice_slot_body', false, $item_index, $item, $product );
						if ( ! $bb_slot_handled ) :
						?>
						<div class="bb-chooser" data-item-index="<?php echo esc_attr( $item_index ); ?>"
						<?php echo $hero_src ? 'data-hero-src="' . esc_url( $hero_src ) . '"' : ''; ?>>
						<input type="hidden" class="bundle-choice-chosen-id"
								value="<?php echo esc_attr( $chosen_product ? $chosen_product->get_id() : '' ); ?>">

						<div class="bb-chooser-search" hidden>
							<input type="search" class="bb-chooser-search-input"
									placeholder="<?php esc_attr_e( 'Search options…', 'bundle-boss' ); ?>"
									aria-label="<?php esc_attr_e( 'Search options', 'bundle-boss' ); ?>">
						</div>

						<div class="bb-chooser-grid" aria-live="polite" <?php echo $chosen_product ? 'hidden' : ''; ?>>
							<span class="bb-chooser-loading"><?php esc_html_e( 'Loading options…', 'bundle-boss' ); ?></span>
						</div>
						<?php
						// First paint: emit the initial option cards inline so the chooser fills
						// instantly, with no "Loading options…" round-trip. The JS uses this on load
						// and still fetches for search, paging and cross-slot compatibility. Builder-
						// only (the payload builder is Pro); a large pool still inlines only page one.
						// Skipped when a choice is already restored (edit / share render server-side).
						if ( ! $chosen_product && function_exists( 'bundle_boss_choice_candidates_payload' ) ) {
							$bb_inline = bundle_boss_choice_candidates_payload( $product, $item_index, $item );
							if ( ! empty( $bb_inline['candidates'] ) ) {
								echo '<script type="application/json" class="bb-chooser-data">'
									. wp_json_encode( $bb_inline, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT )
									. '</script>';
							}
						}
						?>

						<div class="bb-chooser-pager" hidden>
							<button type="button" class="bb-chooser-prev" aria-label="<?php esc_attr_e( 'Previous page', 'bundle-boss' ); ?>">&larr;</button>
							<span class="bb-chooser-page"></span>
							<button type="button" class="bb-chooser-next" aria-label="<?php esc_attr_e( 'Next page', 'bundle-boss' ); ?>">&rarr;</button>
						</div>

						<div class="bb-chosen-bar" <?php echo $chosen_product ? '' : 'hidden'; ?>>
							<?php
							$chosen_img = $chosen_product && $chosen_product->get_image_id()
								? wp_get_attachment_image_url( $chosen_product->get_image_id(), 'woocommerce_thumbnail' )
								: '';
							?>
							<img src="<?php echo esc_url( $chosen_img ); ?>" alt="" class="bb-chosen-thumb">
							<span class="bb-chosen-name"><?php echo $chosen_product ? esc_html( $chosen_product->get_name() ) : ''; ?></span>
							<?php
						// Fixed-price bundles suppress the per-item price (the pack
						// costs the pack price), matching the candidate cards; other
						// modes show a range that honours the slot's option
						// restrictions, not the product's full spread.
						$bb_chosen_price_html = '';
						if ( $chosen_product && 'fixed' !== $pricing_mode ) {
							$bb_chosen_price_html = function_exists( 'bundle_boss_choice_price_for_item' )
								? bundle_boss_choice_price_for_item( $chosen_product, $item )[1]
								: $chosen_product->get_price_html();
						}
						?>
						<span class="bb-chosen-price"><?php echo wp_kses_post( $bb_chosen_price_html ); ?></span>
							<span class="bb-compat-warn" hidden></span>
							<button type="button" class="button bb-chooser-change"><?php esc_html_e( 'Change', 'bundle-boss' ); ?></button>
						</div>

						<div class="bb-chooser-notice" hidden></div>

						<div class="bb-chosen-config">
						<?php
						if ( $chosen_product ) {
							bundle_boss_render_item_config( $item_index, $chosen_product, $item, $prefill[ $item_index ] ?? array(), $prefill_qtys[ $item_index ] ?? 0, $unit_layout );
						}
						?>
						</div>
					</div>
					<?php endif; // bundle_boss_render_choice_slot_body ?>
					<?php else : ?>
						<?php bundle_boss_render_item_config( $item_index, $item_product, $item, $prefill[ $item_index ] ?? array(), $prefill_qtys[ $item_index ] ?? 0, $unit_layout ); ?>
					<?php endif; ?>
				</div><!-- .bb-controls -->
			</div><!-- .bb-card-body -->
		</div><!-- .bundle-item -->
		<?php endforeach; ?>
	</div><!-- .bundle-items -->

	<?php do_action( 'bundle_boss_after_bundle_items', $layout, $bundle_items, $product ); ?>

	</div><!-- .bb-build-col -->
	<div class="bb-tray-col">

	<?php
	// Every hidden element below pairs the attribute with an inline
	// display:none !important. Site CSS routinely sets display on buttons
	// with !important and out-specifies any stylesheet rule of ours, which
	// painted "hidden" controls; only an inline important is uncontestable.
	// bbSetHidden() in bundle.js manages attribute + inline style together.
	?>
	<div class="bb-order-tray" data-state="building">

		<?php // Confirmation strip — shown only once a box has been added (the "added" state). ?>
		<div class="bb-tray-confirm" hidden style="display: none !important;" aria-live="polite">
			<span class="bb-tray-check" aria-hidden="true"><svg viewBox="0 0 16 16" width="13" height="13" focusable="false"><path d="M2.5 8.5l3.2 3.4L13.5 4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
			<span class="bb-tray-confirm-text"></span>
		</div>

		<?php // Tier progress — a SINGLE instance shared by both states. Starts hidden; JS reveals it once there's something in the basket (building) or after an add. ?>
		<div class="bb-tray-tier" hidden style="display: none !important;">
			<div class="bb-tier-bar"><i class="bb-tier-bar-fill"></i></div>
			<p class="bb-tier-line"></p>
			<p class="bb-tier-sub" hidden style="display: none !important;"></p>
		</div>

		<?php // "In your box" — the live readback of what you're picking (count, thumbnails, grouped list). Configurable builds only; a fixed bundle's contents are the item cards above. ?>
		<?php if ( $bb_is_configurable ) : ?>
		<div class="bb-tray-box">
			<div class="bb-box-head">
				<span class="bb-box-lbl"><?php /* translators: %s: the bundle noun (box, bundle, kit…). */ echo esc_html( sprintf( __( 'In your %s', 'bundle-boss' ), $bb_noun ) ); ?></span>
				<span class="bb-box-count"></span>
			</div>
			<div class="bb-box-thumbs" aria-hidden="true"></div>
			<details class="bb-build-recap" hidden style="display: none !important;">
				<summary><?php esc_html_e( "What's inside", 'bundle-boss' ); ?></summary>
				<ul class="bb-recap-list"></ul>
			</details>
		</div>
		<?php endif; ?>

		<?php // "Your boxes": the running, editable list of boxes in the basket. Rows are rendered by JS from the cart state (initial state below when the basket already holds some), each with edit / quantity / remove. ?>
		<div class="bb-your-boxes" hidden style="display: none !important;"></div>
		<?php if ( $bb_cart_count > 0 ) : ?>
		<script type="application/json" class="bb-cart-state"><?php echo wp_json_encode( bundle_boss_bundle_cart_state( $product->get_id() ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
		<?php endif; ?>

		<?php
		// Commit-point options (Pro): gift mode renders here, right before the
		// Total and the Add button, so the gift note sits where the customer
		// finishes the order (it used to hide below the Add button). Modules hook
		// bundle_boss_tray_options; any fee they add folds into the Total below.
		do_action( 'bundle_boss_tray_options', $product );
		?>

		<div class="bb-summary-totals">
			<?php // Always present (hidden); any saving source — %-discount, tiers, or a Pro promo like BOGO — reveals "was X / you save Y". ?>
			<div class="bundle-original-total" style="display:none;"></div>
			<div class="bb-total-row">
				<span class="bundle-total-label"><?php esc_html_e( 'Total', 'bundle-boss' ); ?></span>
				<span class="bundle-total-amount"><?php
				// Before anything is picked, £0.00 reads broken; open on the
				// From price instead (JS takes over from the first change).
				$bb_from = $product->get_from_price();
				if ( 'fixed' === $pricing_mode ) {
					echo wp_kses_post( wc_price( (float) $fixed_price ) );
				} elseif ( $bb_from > 0 ) {
					/* translators: %s: the bundle's lowest possible price. */
					printf( esc_html__( 'From %s', 'bundle-boss' ), wp_kses_post( wc_price( $bb_from ) ) );
				} else {
					echo wp_kses_post( wc_price( 0 ) );
				}
				?></span>
			</div>
			<div class="bundle-savings" style="display:none;"></div>
		</div>

		<?php // Added-state total, a RESTATEMENT of the same figure (not a second live total): "Basket · N boxes · £X". Shown only once added; the building total above is hidden then, so only one total is ever visible. ?>
		<p class="bb-tray-basket" hidden style="display: none !important;"></p>
		<?php // The saving on those boxes vs full component price — same figure the building state shows, restated. ?>
		<p class="bb-tray-saving" hidden style="display: none !important;"></p>

		<?php // Buy-more quantity (tiered bundles only): "N identical" boxes in one add. ?>
		<?php if ( ! empty( $tiers ) ) : ?>
		<div class="bb-bundle-qty" data-min="1">
			<span class="bb-qty-label"><?php esc_html_e( 'How many?', 'bundle-boss' ); ?></span>
			<div class="bb-qty-stepper">
				<button type="button" class="bb-qty-btn bb-qty-dec" aria-label="<?php esc_attr_e( 'Decrease quantity', 'bundle-boss' ); ?>">&minus;</button>
				<input type="number" class="bb-qty-input" name="bundle_quantity" value="1" min="1" step="1" inputmode="numeric" aria-label="<?php esc_attr_e( 'Bundle quantity', 'bundle-boss' ); ?>">
				<button type="button" class="bb-qty-btn bb-qty-inc" aria-label="<?php esc_attr_e( 'Increase quantity', 'bundle-boss' ); ?>">+</button>
			</div>
		</div>
		<?php endif; ?>

		<?php
		// Action row. Building: just the Add button. Added (swapped in by JS): the
		// primary becomes "Add another <noun>" (the goal-gradient driver, never
		// disabled), then "Build a new <noun>" to reset, then quiet basket/checkout
		// links. Server-rendered with the noun so labels are correct without JS.
		?>
		<div class="bb-tray-cta">
			<button type="submit" class="button alt bundle-add-to-cart" disabled>
				<?php
				// The button follows the shop's word: Add Box to Cart on a
				// sweets store, Add Bundle to Cart by default.
				$bb_noun_btn = function_exists( 'mb_substr' )
					? mb_strtoupper( mb_substr( $bb_noun, 0, 1 ) ) . mb_substr( $bb_noun, 1 )
					: ucfirst( $bb_noun );
				if ( $is_edit ) {
					/* translators: %s: the bundle noun (Box, Kit, Bundle...). */
					printf( esc_html__( 'Update %s', 'bundle-boss' ), esc_html( $bb_noun_btn ) );
				} else {
					/* translators: %s: the bundle noun (Box, Kit, Bundle...). */
					printf( esc_html__( 'Add %s to Cart', 'bundle-boss' ), esc_html( $bb_noun_btn ) );
				}
				?>
			</button>
			<?php if ( $bb_is_configurable ) : // A fixed bundle has nothing different to build - quantity on its row covers "more". ?>
			<button type="button" class="button bb-build-new" hidden style="display: none !important;">
				<?php /* translators: %s: the bundle noun (box, bundle, kit…). */ echo esc_html( sprintf( __( 'Build a new %s', 'bundle-boss' ), $bb_noun ) ); ?>
			</button>
			<?php endif; ?>
			<span class="bb-tray-links" hidden style="display: none !important;">
				<a class="bb-tray-viewbasket" href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'View basket', 'bundle-boss' ); ?></a>
				<a class="bb-tray-checkout" href="<?php echo esc_url( wc_get_checkout_url() ); ?>"><?php esc_html_e( 'Checkout', 'bundle-boss' ); ?></a>
			</span>
		</div>

		<?php
		// The builder is JavaScript-driven and the Add button is enabled by JS.
		// If a script conflict stops the builder initialising, init-guard.js reveals
		// this notice so the customer sees why, instead of a silently dead button.
		// The <noscript> copy covers JavaScript being switched off entirely.
		?>
		<p class="bundle-boss-init-error" hidden style="display: none !important;" role="alert">
			<?php esc_html_e( 'The bundle builder could not load. Please refresh the page; if it keeps happening, get in touch and we will help.', 'bundle-boss' ); ?>
		</p>
		<noscript>
			<p class="bundle-boss-init-error">
				<?php esc_html_e( 'This bundle builder needs JavaScript enabled to choose options and add it to your cart.', 'bundle-boss' ); ?>
			</p>
		</noscript>
	</div><!-- .bb-order-tray -->

	<?php
	// Modules may add post-summary UI (Builder: the share-build button).
	do_action( 'bundle_boss_after_summary', $product );
	?>

	<div class="bundle-stock-notice" style="display:none;"></div>
	<div class="bundle-boss-success-notice" style="display:none;"></div>
	<div class="bundle-boss-notices" style="display:none;"></div>

	<?php
	// Sticky peek bar: shown fixed at the viewport bottom only while the full tray
	// is scrolled out of view (JS + IntersectionObserver), so the running total
	// and next action are always to hand on a long build without covering it.
	?>
	<div class="bb-tray-peek" hidden style="display: none !important;">
		<div class="bb-peek-tier"<?php echo empty( $tiers ) ? ' hidden style="display: none !important;"' : ''; ?>><i></i></div>
		<div class="bb-peek-row">
			<span class="bb-peek-info"></span>
			<button type="button" class="button alt bb-peek-cta"></button>
		</div>
	</div>

	</div><!-- .bb-tray-col -->
	</div><!-- .bb-form-cols -->

</form>

<?php
if ( ! empty( $related_ids ) ) :
	$related_products = array_filter( array_map( 'wc_get_product', $related_ids ) );
	$related_products = array_filter( $related_products, fn( $rp ) => $rp && $rp->is_visible() );
	?>
<div class="bb-related">
	<div class="bb-related-header">
		<h3 class="bb-related-title"><?php esc_html_e( 'You Might Also Like', 'bundle-boss' ); ?></h3>
		<div class="bb-related-nav">
			<button type="button" class="bb-related-prev" aria-label="<?php esc_attr_e( 'Previous', 'bundle-boss' ); ?>">&#8592;</button>
			<button type="button" class="bb-related-next" aria-label="<?php esc_attr_e( 'Next', 'bundle-boss' ); ?>">&#8594;</button>
		</div>
	</div>
	<div class="bb-related-viewport">
		<div class="bb-related-track">
			<?php foreach ( $related_products as $rp ) : ?>
			<a href="<?php echo esc_url( get_permalink( $rp->get_id() ) ); ?>" class="bb-related-card">
				<div class="bb-related-img">
					<?php echo wp_kses_post( $rp->get_image( 'woocommerce_thumbnail' ) ); ?>
				</div>
				<div class="bb-related-info">
					<div class="bb-related-name"><?php echo esc_html( $rp->get_name() ); ?></div>
					<div class="bb-related-price"><?php echo wp_kses_post( $rp->get_price_html() ); ?></div>
				</div>
				<span class="bb-related-cta"><?php esc_html_e( 'Configure →', 'bundle-boss' ); ?></span>
			</a>
			<?php endforeach; ?>
		</div>
	</div>
</div>
<?php endif; ?>
