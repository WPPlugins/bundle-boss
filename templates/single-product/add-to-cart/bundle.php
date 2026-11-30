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
// Asked of the licence: with Pro's files present and no licence, the Builder's
// functions still exist (see bundle_boss_pro_items_on()), and the old
// function_exists() test let the slot through to a chooser that never filled.
// Only a REQUIRED slot stops the page here; an optional one is left out of the
// test and leaves the page with the dead rows below, so the rest still sells.
$bb_kept_choice = array_diff_key(
	$bundle_items,
	function_exists( 'bundle_boss_dead_component_rows' )
		? array_filter( bundle_boss_dead_component_rows( $product ), static function ( $r ) { return ! empty( $r['optional'] ); } )
		: array()
);
if ( ! bundle_boss_pro_items_on() && bundle_boss_has_choice_items( $bb_kept_choice ) ) {
	// The same words and dress as every other bundle that cannot be bought
	// (a removed item, below): WooCommerce's own out-of-stock line, so the
	// theme styles it like a sold-out product. Neutral, no brand name; the
	// seller is told in wp-admin (the Products list and the editor notice).
	echo '<p class="stock out-of-stock">' . esc_html__( 'This bundle is currently unavailable.', 'bundle-boss' ) . '</p>';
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
	$bb_stock_html = wc_get_stock_html( $product );
	if ( '' === trim( $bb_stock_html ) ) {
		// Not purchasable for a reason stock can't express (a dead component,
		// an unfinished fixed price): wc_get_stock_html() is empty for an
		// in-stock product, and a page with no button and no explanation
		// reads as broken. Say the one thing the shopper can use, in Woo's
		// own out-of-stock dress so themes style it like any other product.
		$bb_stock_html = '<p class="stock out-of-stock">'
			. esc_html__( 'This bundle is currently unavailable.', 'bundle-boss' )
			. '</p>';
	}
	echo $bb_stock_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce's own template output, or the escaped line above.
	return;
}

// Rows whose product was trashed, drafted or deleted after the bundle was
// saved. A dead REQUIRED row made the bundle unpurchasable (the guard above);
// a dead OPTIONAL row leaves the page here, exactly like an extra that has
// sold out, so the rest of the bundle still sells and nobody can tick a
// product the shop has stopped selling. Taken out of the list once, before
// any hook sees it, so a layout that draws its own furniture from the rows
// (the stepper's step pills) matches the cards. Keys are kept: they are the
// row indexes the form posts back.
if ( function_exists( 'bundle_boss_dead_component_rows' ) ) {
	$bundle_items = array_diff_key( $bundle_items, bundle_boss_dead_component_rows( $product ) );
}

// What the component shelves will actually make, said before the shopper
// starts configuring rather than after they press the button. Silent unless
// the number is small enough to matter (see the threshold's comment), so the
// overwhelming majority of pages are unchanged.
echo bundle_boss_buildable_notice_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped at source.

$discount = $product->get_bundle_discount();
$layout   = bundle_boss_effective_layout( $product ); // 'list'/'grid' in core; add-ons may register more (e.g. step-by-step)
$unit_layout = $product->get_bundle_unit_layout();      // 'stacked' | 'table' (per-unit arrangement)
// A 0% rung is a minimum, not an offer: it never renders as one, in the
// server pills here or in the JS ladder (bbTiers applies the same filter).
// Only the tiers the cart applies: none in "An amount off" mode.
$tiers    = array_values( array_filter(
	$product->get_active_price_tiers(),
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

// The same three figures as the shopper reads them: the store's display tax
// basis, in the currency they picked. All three are stored figures that never
// pass through get_price(), so a currency switcher never converts them on its
// own, and the page sets them beside item prices it has already converted.
// Each one is shown in several places below and has to read the same in all.
$bb_fixed_show  = bundle_boss_price_to_display( $product, (float) $fixed_price, 'shop', true );
$bb_amount_show = bundle_boss_price_to_display( $product, (float) $discount_amount, 'shop', true );
$bb_from_now    = $product->get_current_from_price();
$bb_from_show   = null !== $bb_from_now
	? bundle_boss_price_to_display( $product, $bb_from_now, 'shop' )
	: bundle_boss_price_to_display( $product, (float) $product->get_from_price(), 'shop', true );

// How far a price as entered is from the same price as shown (1.2 for prices
// entered with 20% VAT and shown without it). The cart adds up prices as
// entered and rounds there; the page adds up prices as shown, so it puts each
// one back on the price as entered first (bbShown in js/bundle.js) and rounds
// where the cart rounds. Without it a shop that shows prices in the other basis
// quoted a penny off the basket on about one total in five. WooCommerce works
// VAT out to six decimal places, so the factor is read off a billion, where
// that leaves no trace, and printed in full. Only printed where the two differ.
$bb_shown_ref    = bundle_boss_price_to_display( $product, 1e9, 'shop' );
$bb_entry_factor = $bb_shown_ref > 0 ? 1e9 / $bb_shown_ref : 1.0;

// Compatibility rule edges (source → target) so the chooser only
// refreshes slots actually affected by a change.
$compat_edges = function_exists( 'bundle_boss_builder_get_rules' )
	? array_map(
		fn( $r ) => array(
			's'    => (int) $r['source_item'],
			't'    => (int) $r['target_item'],
			'mode' => 'limit' === ( $r['action'] ?? '' ) ? 'limit' : ( $r['mode'] ?? '' ),
		),
		bundle_boss_builder_get_rules( $product )
	)
	: array();

// Nothing of the shopper's basket is printed here: a page cache keeps this
// page for every visitor. What the basket already holds of this bundle (the
// "Your boxes" list, the tier projection's count) is asked for once the page
// has loaded (bundle_boss_page_cart_states(), bbAskCartState in js/bundle.js).

// Fixed vs configurable decides the tray's shape: a fixed bundle's boxes are
// identical, so its list is one quantity-bearing row (no edit, no build-a-new)
// and the building-state readback is skipped (the item cards ARE the contents).
$bb_is_configurable = bundle_boss_bundle_is_configurable( $product );

// Quantities and removes on What's inside (#169): off until the bundle ticks
// it under On the bundle page, so a bundle not ticked keeps its plain lines.
$bb_summary_edit = 'yes' === (string) $product->get_meta( '_bundle_summary_edit' );

// The shopper-facing noun (box/bundle/kit…), singular + plural — used by the
// pricing pills, the tray copy and the buttons so the page speaks one language.
$bb_noun        = bundle_boss_bundle_noun( $product );
$bb_noun_plural = bundle_boss_bundle_noun( $product, true );

// After adding to the cart (Tools > Appearance): 'ready' works like any
// product (How many?, the same live button, no reload, cards always open);
// 'list' is the page as it was (the bundles in the cart listed, Build a new
// bundle, cards fold). Edit mode keeps the cart line's quantity: a line of
// two identical boxes is edited as two.
$bb_after_ready = function_exists( 'bundle_boss_after_add_ready' ) ? bundle_boss_after_add_ready() : false;
$bb_edit_qty    = ( $is_edit && function_exists( 'bundle_boss_edit_line_qty' ) ) ? bundle_boss_edit_line_qty( $edit_key ) : 1;
// "Start another" only where the shopper picks the products (a choice slot, a
// box, an item to tick on or off): a kit of sizes and colours adds again with
// the same button, as any product does.
$bb_has_picks = bundle_boss_bundle_has_product_picks( $bundle_items );
?>
<form class="bundle-boss-form"
		id="bundle-boss-form"
		data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
		<?php
		// The shop's money format, for a page where our scripts' settings
		// never arrive (js/money.js). Escaped inside the function.
		echo bundle_boss_money_attr(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
		data-permalink="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>"
		data-noun-one="<?php echo esc_attr( bundle_boss_bundle_noun( $product, false ) ); ?>"
		data-noun-many="<?php echo esc_attr( bundle_boss_bundle_noun( $product, true ) ); ?>"
		data-configurable="<?php echo $bb_is_configurable ? '1' : '0'; ?>"
		data-bundle-name="<?php echo esc_attr( $product->get_name() ); ?>"
		data-layout="<?php echo esc_attr( $layout ); ?>"
		data-discount="<?php echo esc_attr( $discount ); ?>"
		data-pricing-mode="<?php echo esc_attr( $pricing_mode ); ?>"
		<?php if ( 'yes' === (string) $product->get_meta( '_bundle_show_regular' ) ) : ?>
		data-show-regular="1"
		<?php endif; ?>
		<?php if ( $bb_summary_edit ) : ?>
		data-summary-edit="1"
		<?php endif; ?>
		<?php
		// Display basis, all three. The JS builds the running total by summing
		// data-unit-price (already converted) and then subtracts/replaces it
		// with these — so a raw figure here would be subtracted from a
		// converted one and the tray would contradict the price above it.
		// Charging never reads these: the cart re-prices from the raw meta.
		?>
		data-from-price="<?php echo esc_attr( $bb_from_show ); ?>"
		data-fixed-price="<?php echo esc_attr( $bb_fixed_show ); ?>"
		<?php if ( 'yes' === (string) $product->get_meta( '_bundle_worth_line' ) ) : ?>
		data-worth-line="1"
		<?php endif; ?>
			data-discount-amount="<?php echo esc_attr( $bb_amount_show ); ?>"
		<?php if ( abs( $bb_entry_factor - 1.0 ) > 1e-9 ) : ?>
		data-entry-factor="<?php echo esc_attr( number_format( $bb_entry_factor, 16, '.', '' ) ); ?>"
		<?php endif; ?>
		data-tiers="<?php echo esc_attr( wp_json_encode( array_values( $tiers ) ) ); ?>"
		data-compat-edges="<?php echo esc_attr( wp_json_encode( $compat_edges ) ); ?>"
		data-edit-key="<?php echo esc_attr( $edit_key ); ?>"
		data-after-add="<?php echo $bb_after_ready ? 'ready' : 'list'; ?>"
		<?php if ( $is_edit || $share_build ) : ?>
		data-prefilled="1"
		<?php endif; ?>
		<?php
		// Modules add form data attributes (slot options: the bump-mode flag).
		foreach ( (array) apply_filters( 'bundle_boss_form_attributes', array(), $product ) as $bb_attr_name => $bb_attr_value ) {
			printf( ' %s="%s"', esc_attr( $bb_attr_name ), esc_attr( $bb_attr_value ) );
		}
		?>>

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
		<span class="bb-tier-pill" data-min="1">
			<?php /* translators: 1: the bundle noun (box, bundle…), 2: discount percentage */ echo esc_html( sprintf( __( '1 %1$s: %2$s%% off', 'bundle-boss' ), $bb_noun, $discount ) ); ?>
		</span>
		<?php endif; ?>
		<?php if ( 'amount' === $pricing_mode && $discount_amount > 0 ) : ?>
			<span class="bb-tier-pill" data-min="1">
				<?php /* translators: %s: formatted discount amount */ echo esc_html( sprintf( __( '%s off', 'bundle-boss' ), bundle_boss_price_text( $bb_amount_show ) ) ); ?>
			</span>
			<?php endif; ?>
			<?php foreach ( $tiers as $tier ) : ?>
		<span class="bb-tier-pill" data-min="<?php echo esc_attr( (int) $tier['min_qty'] ); ?>">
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

	<?php
	do_action( 'bundle_boss_before_bundle_items', $layout, $bundle_items );

	// What the shop set, said once where it applies: here for the whole
	// bundle when every row includes the same, otherwise under each row (or
	// on each item where a row's products differ). A bundle that sets
	// nothing prints nothing, not even a space: it shares the PHP block
	// above, so a bundle saved before this existed renders byte for byte
	// as it did.
	$bb_included = function_exists( 'bundle_boss_bundle_included' )
		? bundle_boss_bundle_included( $bundle_items )
		: array( 'bundle' => array(), 'rows' => array(), 'once' => array() );
	if ( $bb_included['bundle'] || $bb_included['once'] ) {
		// A one-off the basket charges on top says what it adds, where it is
		// listed, by the basket's own rule (cart.php): charged only where its
		// charge is hooked, and never inside a fixed price that includes it.
		$bb_once_fees = ( function_exists( 'bundle_boss_set_answers_once_fee' ) && function_exists( 'bundle_boss_set_answers_inside_fixed_price' ) && ! bundle_boss_set_answers_inside_fixed_price( $product ) )
			? (array) ( $bb_included['once_fees'] ?? array() )
			: array();
		echo '<div class="bb-inc-bundle">' . bundle_boss_included_html( $bb_included['bundle'] ) . bundle_boss_included_once_html( $bb_included['once'], $bb_once_fees ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both helpers escape every part they print.
	}
	?>

	<?php if ( in_array( $layout, array( 'compact', 'side' ), true ) ) : ?>
		<p class="bb-slim-head"><?php esc_html_e( 'In this bundle', 'bundle-boss' ); ?></p>
	<?php endif; ?>
	<div class="bundle-items bundle-layout-<?php echo esc_attr( $layout ); ?>">
		<?php
		foreach ( $bundle_items as $item_index => $item ) :
			// Builder choice slots have no fixed product — the customer picks one.
			$is_choice    = function_exists( 'bundle_boss_item_is_choice' ) && bundle_boss_item_is_choice( $item );
			// A build-a-box slot is a choice slot in box mode: the customer picks
			// several different products from the pool, not one. It needs its own
			// "Choose 6" wording, not the pick-one "Choose 1 option" wording.
			$is_box       = function_exists( 'bundle_boss_item_is_box' ) && bundle_boss_item_is_box( $item );
			// A Pick many slot toggles several pool products, one each: its
			// subtitle speaks in picks ("Add up to 2"), never the pick-one
			// "Choose 1 option" or the per-line quantity words.
			$is_many      = function_exists( 'bundle_boss_item_is_many' ) && bundle_boss_item_is_many( $item );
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
			// A slot set to keep its options on screen comes back from an edit
			// or a share link the way a pick left it: the list stays, the
			// choice is marked on its card, and the slot keeps its own photo
			// (the script opens the page that holds the choice).
			$bb_keep_open = $is_choice && ! empty( $item['keep_options_open'] );

			$min_qty     = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
			$max_qty     = (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 1 ); // 0 = no limit
			$is_optional = ! empty( $item['optional'] );
			$has_range   = 0 === $max_qty || $max_qty > $min_qty;
			// A concrete (non-choice) item whose product is entirely out of stock.
			// A variable product reports false here only when every variation is gone.
			$item_oos    = ! $is_choice && $item_product && ! $item_product->is_in_stock();
			// An optional item starts in or left out as the shop chose (Tools,
			// Appearance, Optional items; in unless changed). A cart edit or a
			// shared build restores the shopper's own choice instead.
			$is_included = ! $is_optional
				|| ( null === $edit_items
					? bundle_boss_optional_item_starts_included( $item, $product )
					: in_array( $item_index, $edit_items, true ) );
			// An out-of-stock optional item defaults to EXCLUDED, so the rest of the
			// bundle still sells instead of the whole thing being blocked.
			if ( $is_optional && $item_oos ) {
				$is_included = false;
			}
			?>
		<div class="bundle-item <?php echo $is_optional ? 'bundle-item-optional' : ''; ?> <?php echo ! $is_included ? 'bundle-item-excluded' : ''; ?> <?php echo $item_oos ? 'bundle-item-oos' : ''; ?> <?php echo ! empty( $item['hide_item_prices'] ) ? 'bb-item-price-hidden' : ''; ?>"
			data-item-index="<?php echo esc_attr( $item_index ); ?>"
			data-optional="<?php echo esc_attr( $is_optional ? '1' : '0' ); ?>"
			<?php
			// Edited from the cart: an optional item (in by default) that the
			// shopper took out before adding comes back as the summary left
			// it, a struck line with Add back (#169).
			if ( $bb_summary_edit && $is_optional && ! $is_included && null !== $edit_items && ! $item_oos ) :
				?>
			data-bb-dropped="1"
			<?php endif; ?>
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

			<?php // Cards always open (After adding: Ready to add again): the header is a plain heading, not a fold control. ?>
			<div class="bb-card-header"
				<?php if ( ! $bb_after_ready ) : ?>
				role="button"
				tabindex="0"
				aria-expanded="true"
				aria-controls="bb-card-body-<?php echo esc_attr( $item_index ); ?>"
				<?php endif; ?>>
				<div class="bb-card-header-left">
					<span class="bb-step" aria-hidden="true"><?php echo esc_html( $item_index + 1 ); ?></span>
					<div>
						<?php
					// Opt-in: the item's name, and the small arrow after it,
					// open the item's own product page in a new tab, so the
					// half-built bundle survives. One link to the keyboard
					// and a screen reader: the name, which says where it goes
					// (its title says it opens a new tab); the arrow is the
					// same link again for the mouse, so it is skipped.
					$bb_link_item = $product && 'yes' === $product->get_meta( '_bundle_link_items' )
						&& ( ( $item['source'] ?? '' ) !== 'choice' )
						&& $item_product instanceof WC_Product && $item_product->is_visible();
					$bb_link_href = '';
					$bb_link_tip  = '';
					if ( $bb_link_item ) {
						$bb_link_href = get_permalink( $item_product->get_id() );
						$bb_link_tip  = sprintf(
							/* translators: %s: what it is called, a product or an option */
							__( 'View %s in a new tab', 'bundle-boss' ),
							$display_name
						);
					}
					?>
					<div class="bb-item-name" id="bb-item-name-<?php echo esc_attr( $item_index ); ?>">
						<?php if ( $bb_link_item ) : ?>
							<a class="bb-name-link" href="<?php echo esc_url( $bb_link_href ); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr( $bb_link_tip ); ?>"><?php echo esc_html( $display_name ); ?></a>
							<a class="bb-view-link" href="<?php echo esc_url( $bb_link_href ); ?>"
								target="_blank" rel="noopener" tabindex="-1" aria-hidden="true"
								title="<?php echo esc_attr( $bb_link_tip ); ?>"><svg viewBox="0 0 12 12" width="10" height="10" aria-hidden="true" focusable="false"><path d="M4 2h6v6M10 2 3.5 8.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></a>
						<?php else : ?>
							<?php echo esc_html( $display_name ); ?>
						<?php endif; ?>
					</div>
						<?php
						// Slim list and Photo row say nothing where the count is one: "1 item"
						// under every name is noise in a row (the shopper sees one photo).
						$bb_meta_one = ! $is_box && ! $is_many && ! $is_choice && ! $has_range && 0 !== $max_qty && 1 === (int) $min_qty;
						?>
						<?php
						// A fixed count above one: Slim list writes it as the mockup does ("× 2"), the
						// other layouts keep their words ("2 items").
						$bb_meta_times = ! $is_box && ! $is_many && ! $is_choice && ! $has_range && 0 !== $max_qty && (int) $min_qty > 1 ? (int) $min_qty : 0;
						?>
						<div class="bb-item-meta<?php echo $bb_meta_one ? ' bb-meta-one' : ''; ?>"<?php echo $bb_meta_times ? ' data-bb-times="' . esc_attr( '× ' . $bb_meta_times ) . '"' : ''; ?>>
							<?php if ( $is_box && function_exists( 'bundle_boss_box_has_sizes' ) && bundle_boss_box_has_sizes( $item ) ) : ?>
								<?php
								// Display basis, like the size buttons this line restates.
									$bb_prices = array_map(
										static fn( $s ) => bundle_boss_price_to_display( $product, (float) $s['price'], 'shop', true ),
										bundle_boss_box_sizes( $item )
									);
								// One size, or several sizes at one price: a range whose ends
								// are equal reads as a mistake ("$170.00 to $170.00"), so it
								// prints the one figure.
								if ( min( $bb_prices ) === max( $bb_prices ) ) {
									echo esc_html(
										sprintf(
											/* translators: %s: the single size price */
											__( 'Choose a size · %s', 'bundle-boss' ),
											bundle_boss_price_text( min( $bb_prices ) )
										)
									);
								} else {
									echo esc_html(
										sprintf(
											/* translators: 1: lowest size price, 2: highest size price */
											__( 'Choose a size · %1$s to %2$s', 'bundle-boss' ),
											bundle_boss_price_text( min( $bb_prices ) ),
											bundle_boss_price_text( max( $bb_prices ) )
										)
									);
								}
								?>
							<?php elseif ( $is_box ) : ?>
									<?php
									// No fill instruction here: the box head below owns it,
									// built from the BOX's own min/max beside the live meter.
									// This line read the LINE quantity, so it said "Choose 1"
									// over a box asking for three, and duplicated the box
									// head's words when the two happened to agree.
									?>
								<?php elseif ( $is_many ) : ?>
								<?php
								// Min/Max are pick counts here (0 min = optional
								// extras, 0 max = no cap), stored on the same keys.
								if ( $min_qty > 0 && $max_qty > $min_qty ) {
									/* translators: 1: minimum picks, 2: maximum picks */
									echo esc_html( sprintf( __( 'Add %1$d to %2$d', 'bundle-boss' ), $min_qty, $max_qty ) );
								} elseif ( $min_qty > 0 && $max_qty === $min_qty ) {
									/* translators: %d: number of picks */
									echo esc_html( sprintf( __( 'Add %d', 'bundle-boss' ), $min_qty ) );
								} elseif ( $min_qty > 0 ) {
									/* translators: %d: minimum picks */
									echo esc_html( sprintf( __( 'Add at least %d', 'bundle-boss' ), $min_qty ) );
								} elseif ( $max_qty > 0 ) {
									/* translators: %d: maximum picks */
									echo esc_html( sprintf( __( 'Add up to %d', 'bundle-boss' ), $max_qty ) );
								} else {
									esc_html_e( 'Add as many as you like', 'bundle-boss' );
								}
								?>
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
								<?php /* translators: %d: how many items */ echo esc_html( sprintf( _n( '%d item', '%d items', $min_qty, 'bundle-boss' ), $min_qty ) ); ?>
							<?php endif; ?>
						</div>
						<?php
						// Slim list and Photo row: one line about the item, from its own short
						// description (the shop's words), shown only where there is one. A choice
						// or a box has no single product to describe until the shopper picks.
						if ( in_array( $layout, array( 'compact', 'side' ), true ) && ! $is_choice && ! $is_box && bundle_boss_show_item_lines( $product ) ) {
							$bb_item_line = bundle_boss_item_short_line( $item_product );
							if ( '' !== $bb_item_line ) {
								echo '<div class="bb-item-desc">' . esc_html( $bb_item_line ) . '</div>';
							}
							// A product with variants has no price until its options are picked
							// (bundle.js then writes the variant's into .bb-unit-price): the row
							// says what it starts from meanwhile, on the name line like any item's.
							$bb_lo = 0.0;
							$bb_hi = 0.0;
							if ( $item_product instanceof WC_Product_Variable ) {
								// Where the currency plugin prices each product as it loads (Price
								// Based on Country), the variation prices are the zone's already.
								$bb_conv = ! bundle_boss_cart_line_in_current_currency();
								$bb_lo   = bundle_boss_price_to_display( $item_product, (float) $item_product->get_variation_price( 'min', false ), 'shop', $bb_conv ) * max( 1, $min_qty );
								$bb_hi   = bundle_boss_price_to_display( $item_product, (float) $item_product->get_variation_price( 'max', false ), 'shop', $bb_conv ) * max( 1, $min_qty );
							} elseif ( function_exists( 'bundle_boss_unit_combinations' ) && function_exists( 'bundle_boss_unit_choice_context' ) ) {
								// A simple product given colour and size by another plugin prices each
								// combination (display basis already): the row starts from the cheapest
								// one a shopper can buy, as a variable product's does.
								$bb_combo_prices = array();
								foreach ( bundle_boss_unit_combinations( $item_product, bundle_boss_unit_choice_context( $item, $item_product ) ) as $bb_combo ) {
									if ( ! empty( $bb_combo['is_in_stock'] ) && isset( $bb_combo['display_price'] ) && (float) $bb_combo['display_price'] > 0 ) {
										$bb_combo_prices[] = (float) $bb_combo['display_price'];
									}
								}
								if ( $bb_combo_prices ) {
									$bb_lo = min( $bb_combo_prices ) * max( 1, $min_qty );
									$bb_hi = max( $bb_combo_prices ) * max( 1, $min_qty );
								}
							}
							// Not where the shop hid this item's prices: the row's "from" figure is a
							// price too, and it showed on a fixed-price kit set to show none.
							if ( $bb_lo > 0 && empty( $item['hide_item_prices'] ) ) {
								echo '<div class="bb-row-price">' . esc_html(
									abs( $bb_hi - $bb_lo ) < 0.005
										? bundle_boss_price_text( $bb_lo )
										/* translators: %s: the lowest price */
										: sprintf( __( 'From %s', 'bundle-boss' ), bundle_boss_price_text( $bb_lo ) )
								) . '</div>';
							}
						}
						?>
						<?php
						// Opt-in: the item's SKU (a fixed product, not a choice or a box, whose product is the shopper's).
						// A variable item with one unit shows its chosen variation's (js/bundle.js), even where the
						// product itself has none. The line waits, empty, until there is one to show; on a grid it
						// keeps its room on every card, so the cards in a row line up whether or not theirs has one.
						$bb_sku_on  = 'yes' === (string) $product->get_meta( '_bundle_show_sku' );
						$bb_sku     = $bb_sku_on && ! $is_choice && ! $is_box && $item_product instanceof WC_Product ? (string) $item_product->get_sku() : '';
						$bb_sku_var = $bb_sku_on && ! $is_choice && ! $is_box && $item_product instanceof WC_Product && function_exists( 'bundle_boss_variations_have_sku' ) && bundle_boss_variations_have_sku( $item_product );
						if ( $bb_sku_on && ( '' !== $bb_sku || $bb_sku_var || 'grid' === $layout ) ) :
							?>
						<div class="bb-item-sku<?php echo '' === $bb_sku ? ' is-empty' : ''; ?>" data-bb-sku="<?php echo esc_attr( $bb_sku ); ?>"<?php echo '' !== $bb_sku ? ' title="' . esc_attr( $bb_sku ) . '"' : ''; ?>><?php echo esc_html__( 'SKU:', 'woocommerce' ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own label. ?> <span class="bb-sku-val"><?php echo esc_html( $bb_sku ); ?></span></div>
						<?php endif; ?>
					</div>
				</div>
				<?php if ( $item_oos ) : ?>
				<span class="bb-oos-badge"><?php esc_html_e( 'Out of stock', 'bundle-boss' ); ?></span>
				<?php elseif ( $is_optional ) : ?>
				<label class="bb-toggle">
					<input type="checkbox" class="bundle-item-include-toggle" <?php checked( $is_included ); ?>
							aria-label="<?php /* translators: %s: bundle item name */ echo esc_attr( sprintf( __( 'Include %s', 'bundle-boss' ), $display_name ) ); ?>">
					<span class="bb-toggle-track"><span class="bb-toggle-thumb"></span></span>
					<?php
					// Slim list says what the switch does to this item ("Include Fig Chutney"), as its
					// own row reads; the other layouts keep their short word beside a card's name.
					/* translators: %s: bundle item name */
					$bb_toggle_off = 'compact' === $layout ? sprintf( __( 'Include %s', 'bundle-boss' ), $display_name ) : __( 'Add', 'bundle-boss' );
					// A checkbox keeps one label whichever way it is ticked (the box shows the
					// state); the other layouts' switch says its state in words.
					$bb_toggle_on  = 'compact' === $layout ? $bb_toggle_off : __( 'Included', 'bundle-boss' );
					?>
					<span class="bb-toggle-text"
						data-on="<?php echo esc_attr( $bb_toggle_on ); ?>"
						data-off="<?php echo esc_attr( $bb_toggle_off ); ?>"><?php echo esc_html( $is_included ? $bb_toggle_on : $bb_toggle_off ); ?></span>
				</label>
				<?php endif; ?>
				<?php if ( ! $bb_after_ready ) : ?>
				<span class="bb-card-chevron" aria-hidden="true"></span>
				<?php endif; ?>
			</div>

			<div class="bb-card-summary"></div>

			<div class="bb-card-body bundle-item-inner" id="bb-card-body-<?php echo esc_attr( $item_index ); ?>">

				<?php
				// Hide this item's single image column when the merchant chose to
				// (any item type), OR when it is a build-a-box slot — a box renders a
				// grid of product cards that each carry their own image.
				$slot_hide_image = ! empty( $item['slot_hide_image'] ) || $is_box;
				$bb_bar_photo    = false;
				?>
				<?php if ( ! $slot_hide_image ) : ?>
				<div class="bundle-item-image bb-product-image">
					<?php
					if ( $is_choice ) :
						// Three states: chosen product's photo, the
						// merchant's slot image, or the quiet dashed tile.
						$slot_image_id = absint( $item['slot_image_id'] ?? 0 );
						// The step's own picture: the merchant's slot image, else
						// the empty state that folds the column away.
						// The whole picture, as the cards draw theirs, so the
						// step keeps one shape before and after a pick.
						$bb_step_at  = 'grid' === $layout ? 'step_grid' : 'step';
						$bb_own_pic  = bundle_boss_card_photo( $slot_image_id, $bb_step_at );
						$bb_own_img  = $bb_own_pic['src'];
						$bb_own_full = $slot_image_id ? wp_get_attachment_image_url( $slot_image_id, 'large' ) : '';
						$bb_own_has  = (bool) $bb_own_img;
						if ( ! $bb_own_has ) {
							$bb_own_img  = wc_placeholder_img_src( 'woocommerce_thumbnail' );
							$bb_own_full = '';
						}
						// A step with no picture of its own keeps its width when
						// something is picked: the chosen bar carries the photo,
						// rather than a photo column opening beside the list (on
						// a phone it squeezed the bar into half the width). Only
						// where that column sits beside the step; the grid
						// layout's photo is the card's top panel.
						$bb_bar_photo    = ! $bb_own_has && in_array( $layout, array( 'list', 'stepper' ), true );
						$bb_thumb_chosen = $chosen_product && ! $bb_keep_open && ! $bb_bar_photo && $chosen_product->get_image_id();
						$slot_alt        = '';
						if ( $bb_thumb_chosen ) {
							$slot_pic     = bundle_boss_card_photo( (int) $chosen_product->get_image_id(), $bb_step_at );
							$slot_full    = wp_get_attachment_image_url( $chosen_product->get_image_id(), 'large' );
							$slot_alt     = $chosen_product->get_name();
							$slot_has_img = true;
							if ( '' === $slot_pic['src'] ) {
								$slot_pic = array( 'src' => wc_placeholder_img_src( 'woocommerce_thumbnail' ) );
							}
						} else {
							$slot_pic     = $bb_own_has ? $bb_own_pic : array( 'src' => $bb_own_img );
							$slot_full    = $bb_own_full;
							$slot_has_img = $bb_own_has;
						}
						?>
					<img<?php echo bundle_boss_card_photo_attrs( $slot_pic ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
						alt="" class="bb-choice-thumb-img skip-lazy<?php echo $slot_has_img ? '' : ' bb-thumb-empty'; ?>"
						<?php
						// A restored choice records the step's own picture, as a
						// live pick does, so Change can put it back and a bar that
						// shows its own photo can hand the step its picture back.
						if ( $bb_thumb_chosen ) :
							?>
						data-bb-orig-saved="1"
						data-bb-orig-src="<?php echo esc_url( $bb_own_img ); ?>"
						data-bb-orig-srcset="<?php echo esc_attr( $bb_own_has ? $bb_own_pic['srcset'] : '' ); ?>"
						data-bb-orig-sizes="<?php echo esc_attr( $bb_own_has ? $bb_own_pic['sizes'] : '' ); ?>"
						data-bb-orig-full="<?php echo esc_url( $bb_own_full ); ?>"
						data-bb-orig-empty="<?php echo $bb_own_has ? '0' : '1'; ?>"
						<?php endif; ?>
						<?php if ( $slot_has_img && $slot_full ) : ?>
						data-full="<?php echo esc_url( $slot_full ); ?>"
						data-alt="<?php echo esc_attr( $slot_alt ); ?>"
						role="button" tabindex="0"
						aria-label="<?php esc_attr_e( 'View the design larger', 'bundle-boss' ); ?>"
						<?php endif; ?>>
					<?php
					elseif ( $item_product->get_image_id() ) :
						$bb_item_photo = bundle_boss_item_photo_html( $item_product, 'grid' === $layout ? 'step_grid' : 'step' );
						?>
						<?php echo '' !== $bb_item_photo ? $bb_item_photo : wp_kses_post( $item_product->get_image( 'medium' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_url() and esc_attr() in bundle_boss_item_photo_html(). ?>
					<?php else : ?>
						<span class="bb-noimg" aria-hidden="true"><?php echo esc_html( mb_substr( $item_product->get_name(), 0, 1 ) ); ?></span>
					<?php endif; ?>
				</div>
				<?php endif; ?>

				<div class="bundle-item-details bb-controls">
					<?php
					// This row's Included line, when the bundle did not say it for
					// every row at once. Where the row's products differ, each item
					// says its own, so the row hands that down to its renderer. The
					// choice test shares this block so a row with nothing included
					// prints exactly the whitespace it always did.
					$bb_inc_row = $bb_included['rows'][ $item_index ] ?? null;
					if ( $bb_inc_row && ! $bb_included['bundle'] ) {
						if ( null === $bb_inc_row['shared'] ) {
							$item['bb_inc_each'] = $bb_inc_row['groups'];
						} elseif ( $bb_inc_row['shared'] ) {
							echo bundle_boss_included_html( $bb_inc_row['shared'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the helper escapes every part it prints.
						}
					}
					if ( $is_choice ) :
						?>
						<?php
						// Edit/share restores render server-side — hand the hero
						// swap its full-size image so it can apply on load.
						$hero_src = ( ! empty( $item['slot_hero'] ) && $chosen_product && $chosen_product->get_image_id() )
							? wp_get_attachment_image_url( $chosen_product->get_image_id(), 'woocommerce_single' )
							: '';
						?>
					<?php
						// The shop's note for the slot, above whatever draws the choices.
						$bb_slot_note = bundle_boss_item_note( $item );
						if ( '' !== $bb_slot_note ) {
							echo bundle_boss_item_note_html( $bb_slot_note, (int) $item_index ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
						}
						// A Pro module may render this choice slot's body in place of the
						// pick-one chooser (build-a-box shows a pool of products with
						// quantity steppers). Returns true when handled; a pick-one slot,
						// or the free build, leaves the chooser below untouched.
						// $product (the bundle) rides along so a module can render its
						// prices in the store's tax basis: a box's size prices are
						// merchant-typed flat amounts, and the bundle is what the line
						// is finally priced and taxed as.
						$bb_slot_handled = (bool) apply_filters( 'bundle_boss_render_choice_slot_body', false, $item_index, $item, $product );
						// The same Card size vocabulary as the box grid, computed inline
						// with the same whitelist: this template ships in the free build,
						// where the box module's helper does not exist. No class for
						// compact, so every slot saved before the choice renders as ever.
						$bb_pick_size = in_array( $item['card_size'] ?? '', array( 'comfortable', 'large' ), true ) ? $item['card_size'] : '';
						if ( ! $bb_slot_handled ) :
						?>
						<div class="bb-chooser<?php echo $bb_pick_size ? ' bb-cards-' . esc_attr( $bb_pick_size ) : ''; ?><?php echo bundle_boss_card_photo_fills( $item ) ? ' bb-photos-fill' : ''; ?>" data-item-index="<?php echo esc_attr( $item_index ); ?>"
						<?php echo $hero_src ? 'data-hero-src="' . esc_url( $hero_src ) . '"' : ''; ?>
						<?php echo $bb_keep_open ? 'data-keep-open="1"' : ''; ?>>
						<input type="hidden" class="bundle-choice-chosen-id"
								value="<?php echo esc_attr( $chosen_product ? $chosen_product->get_id() : '' ); ?>">

						<div class="bb-chooser-search" hidden>
							<input type="search" class="bb-chooser-search-input"
									placeholder="<?php esc_attr_e( 'Search options…', 'bundle-boss' ); ?>"
									aria-label="<?php esc_attr_e( 'Search options', 'bundle-boss' ); ?>">
						</div>

						<div class="bb-chooser-grid" aria-live="polite" <?php echo ( $chosen_product && ! $bb_keep_open ) ? 'hidden' : ''; ?>>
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

						<div class="bb-chosen-bar<?php echo $bb_bar_photo ? ' bb-chosen-bar--photo' : ''; ?>" <?php echo ( $chosen_product && ! $bb_keep_open ) ? '' : 'hidden'; ?>>
							<?php
							// The whole picture the card showed, drawn at the bar's size.
							$chosen_pic = bundle_boss_card_photo( $chosen_product ? (int) $chosen_product->get_image_id() : 0, 'bar' );
							// An empty src is not an absent src: the browser resolves ""
							// against the document and re-requests the whole page, once
							// per slot. Carry the placeholder and hide it, exactly as
							// the slot thumbnail above already does.
							$chosen_has_img = '' !== $chosen_pic['src'];
							if ( ! $chosen_has_img ) {
								$chosen_pic = array( 'src' => wc_placeholder_img_src( 'woocommerce_thumbnail' ) );
							}
							?>
							<img<?php echo bundle_boss_card_photo_attrs( $chosen_pic ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?> alt=""
								class="bb-chosen-thumb skip-lazy<?php echo $chosen_has_img ? '' : ' bb-thumb-empty'; ?>"
								<?php
								// Where the bar's photo shows, it opens larger, as the
								// step's photo does.
								if ( $chosen_has_img ) :
									?>
								data-full="<?php echo esc_url( wp_get_attachment_image_url( $chosen_product->get_image_id(), 'large' ) ); ?>"
								data-alt="<?php echo esc_attr( $chosen_product->get_name() ); ?>"
								role="button" tabindex="0"
								aria-label="<?php esc_attr_e( 'View the design larger', 'bundle-boss' ); ?>"
								<?php endif; ?>>
							<span class="bb-chosen-name"><?php echo $chosen_product ? esc_html( $chosen_product->get_name() ) : ''; ?></span>
							<?php
						// Fixed-price bundles suppress the per-item price (the pack
						// costs the pack price), matching the candidate cards; so
						// does a slot that hides its item prices. Other modes show
						// a range that honours the slot's option restrictions, not
						// the product's full spread.
						$bb_chosen_price_html = '';
						if ( $chosen_product && 'fixed' !== $pricing_mode && empty( $item['hide_item_prices'] ) ) {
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
					<?php
					// A module may ask something on the slot's own card, after
					// what the slot sells (Pro: a question the shop set to be
					// answered on each slot). Nothing hooked prints nothing.
					do_action( 'bundle_boss_after_item_controls', $item_index, $item, $product );
					?>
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

		<?php if ( $is_edit && $bb_edit_qty > 1 ) : // A merged cart line: the edit covers all of it, said plainly. ?>
		<p class="bb-tray-editing">
			<?php
			/* translators: 1: how many identical bundles the cart line holds, 2: the shop's word for them, plural (boxes, bundles). */
			echo esc_html( sprintf( __( 'Editing %1$d identical %2$s', 'bundle-boss' ), $bb_edit_qty, $bb_noun_plural ) );
			?>
		</p>
		<?php endif; ?>

		<?php // Confirmation strip — shown only once a box has been added (the "added" state). ?>
		<div class="bb-tray-confirm" hidden style="display: none !important;" aria-live="polite">
			<span class="bb-tray-check" aria-hidden="true"><svg viewBox="0 0 16 16" width="13" height="13" focusable="false"><path d="M2.5 8.5l3.2 3.4L13.5 4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
			<span class="bb-tray-confirm-text"></span>
		</div>
		<?php if ( $bb_after_ready ) : // "1 bundle in your cart": a count, never money. Filled from the add's answer. ?>
		<p class="bb-tray-count" hidden style="display: none !important;"></p>
		<?php endif; ?>
		<?php // Pro: "You've qualified for a free gift: choose your gift." on the add that reached one. Filled from the add's answer. ?>
		<p class="bb-tray-unlock" hidden style="display: none !important;" aria-live="polite"></p>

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

		<?php // "Your boxes": the running, editable list of boxes in the basket. Rows are rendered by JS from the cart state (asked for after the page loads when the basket already holds some), each with edit / quantity / remove. ?>
		<?php if ( ! $bb_after_ready ) : // Ready to add again draws no list here: editing stays in the cart, through its Edit link. ?>
		<div class="bb-your-boxes" hidden style="display: none !important;"></div>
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
				// The script replaces this with the form's own figures, so it
				// opens on exactly those, never on the raw stored price.
				$bb_from = $product->get_from_price();
				if ( 'fixed' === $pricing_mode ) {
					echo wp_kses_post( wc_price( $bb_fixed_show ) );
				} elseif ( $bb_from > 0 ) {
					/* translators: %s: the bundle's lowest possible price. */
					printf( esc_html__( 'From %s', 'bundle-boss' ), wp_kses_post( wc_price( $bb_from_show ) ) );
				} else {
					echo wp_kses_post( wc_price( 0 ) );
				}
				?></span>
			</div>
			<div class="bundle-savings" style="display:none;"></div>
		</div>

		<?php // Added-state total, a RESTATEMENT of the same figure (not a second live total): "Cart · N boxes · £X". Shown only once added; the building total above is hidden then, so only one total is ever visible. ?>
		<p class="bb-tray-basket" hidden style="display: none !important;"></p>
		<?php // The saving on those boxes vs full component price — same figure the building state shows, restated. ?>
		<p class="bb-tray-saving" hidden style="display: none !important;"></p>

		<?php // How many: "N identical" bundles in one add, on every bundle. Edit mode opens on the cart line's quantity. ?>
		<div class="bb-bundle-qty" data-min="1">
			<span class="bb-qty-label"><?php esc_html_e( 'How many?', 'bundle-boss' ); ?></span>
			<div class="bb-qty-stepper">
				<button type="button" class="bb-qty-btn bb-qty-dec" aria-label="<?php esc_attr_e( 'Decrease quantity', 'bundle-boss' ); ?>">&minus;</button>
				<input type="number" class="bb-qty-input" name="bundle_quantity" value="<?php echo esc_attr( $bb_edit_qty ); ?>" min="1" step="1" inputmode="numeric" aria-label="<?php esc_attr_e( 'Bundle quantity', 'bundle-boss' ); ?>">
				<button type="button" class="bb-qty-btn bb-qty-inc" aria-label="<?php esc_attr_e( 'Increase quantity', 'bundle-boss' ); ?>">+</button>
			</div>
		</div>

		<?php
		// Action row. Building: just the Add button. Added (swapped in by JS): the
		// primary becomes "Add another <noun>" (the goal-gradient driver, never
		// disabled), then "Build a new <noun>" to reset, then quiet basket/checkout
		// links. Server-rendered with the noun so labels are correct without JS.
		?>
		<div class="bb-tray-cta">
			<button type="submit" class="button alt bundle-add-to-cart" disabled>
				<?php
				// The button follows the shop's word: Add Box to cart on a
				// sweets store, Add Bundle to cart by default.
				$bb_noun_btn = function_exists( 'mb_substr' )
					? mb_strtoupper( mb_substr( $bb_noun, 0, 1 ) ) . mb_substr( $bb_noun, 1 )
					: ucfirst( $bb_noun );
				if ( $is_edit && $bb_edit_qty > 1 ) {
					/* translators: 1: how many identical bundles the cart line holds, 2: the shop's word for them, plural (boxes, bundles). */
					printf( esc_html__( 'Update %1$d %2$s', 'bundle-boss' ), (int) $bb_edit_qty, esc_html( $bb_noun_plural ) );
				} elseif ( $is_edit ) {
					/* translators: %s: the bundle noun (Box, Kit, Bundle...). */
					printf( esc_html__( 'Update %s', 'bundle-boss' ), esc_html( $bb_noun_btn ) );
				} else {
					/* translators: %s: the bundle noun (Box, Kit, Bundle...). */
					printf( esc_html__( 'Add %s to cart', 'bundle-boss' ), esc_html( $bb_noun_btn ) );
				}
				?>
			</button>
			<?php if ( $bb_is_configurable && ! $bb_after_ready ) : // A fixed bundle has nothing different to build - quantity on its row covers "more". ?>
			<button type="button" class="button bb-build-new" hidden style="display: none !important;">
				<?php /* translators: %s: the bundle noun (box, bundle, kit…). */ echo esc_html( sprintf( __( 'Build a new %s', 'bundle-boss' ), $bb_noun ) ); ?>
			</button>
			<?php endif; ?>
			<span class="bb-tray-links" hidden style="display: none !important;">
				<a class="bb-tray-viewbasket" href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'View cart', 'bundle-boss' ); ?></a>
				<a class="bb-tray-checkout" href="<?php echo esc_url( wc_get_checkout_url() ); ?>"><?php esc_html_e( 'Checkout', 'bundle-boss' ); ?></a>
			</span>
			<?php if ( $bb_after_ready && $bb_has_picks ) : // Only after adding, and only where the shopper picks which products go in. ?>
			<button type="button" class="bb-start-another" hidden style="display: none !important;">
				<?php /* translators: %s: the shop's word for one bundle (bundle, box, kit). */ echo esc_html( sprintf( __( 'Start another %s', 'bundle-boss' ), $bb_noun ) ); ?>
			</button>
			<p class="bb-tray-cleared" hidden style="display: none !important;" aria-live="polite">
				<?php // The picks were cleared, never the cart: the bundle added stays in it. ?>
				<span class="bb-tray-cleared-text"><?php esc_html_e( 'Picks cleared', 'bundle-boss' ); ?></span>
				<span aria-hidden="true">&middot;</span>
				<button type="button" class="bb-tray-undo"><?php esc_html_e( 'Undo', 'bundle-boss' ); ?></button>
			</p>
			<?php endif; ?>
		</div>
		<?php
		// The shop's own line under the button ("Gift wrapped in one box"), any
		// layout; nothing shows until the shop writes one.
		$bb_buy_note = trim( (string) $product->get_meta( '_bundle_buy_note' ) );
		if ( '' !== $bb_buy_note ) :
			?>
		<p class="bb-buy-note"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 8.5 12 4l9 4.5v7L12 20l-9-4.5z"/><path d="M3 8.5 12 13l9-4.5M12 13v7"/></svg><span><?php echo esc_html( $bb_buy_note ); ?></span></p>
		<?php endif; ?>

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
			<?php
			foreach ( $related_products as $rp ) :
				// Nothing to choose (a fixed bundle, a simple product): its
				// card adds it in place, as a shop card does. Anything with a
				// choice opens its page, as before.
				if ( $rp->supports( 'ajax_add_to_cart' ) && $rp->is_purchasable() && $rp->is_in_stock() ) :
					wp_enqueue_script( 'wc-add-to-cart' );
					?>
			<div class="bb-related-card bb-related-card--adds">
				<a href="<?php echo esc_url( get_permalink( $rp->get_id() ) ); ?>" class="bb-related-link">
					<div class="bb-related-img">
						<?php echo wp_kses_post( $rp->get_image( bundle_boss_card_image_size( 'comfortable' ) ) ); ?>
					</div>
					<div class="bb-related-info">
						<div class="bb-related-name"><?php echo esc_html( $rp->get_name() ); ?></div>
						<div class="bb-related-price"><?php echo wp_kses_post( $rp->get_price_html() ); ?></div>
					</div>
				</a>
				<a href="<?php echo esc_url( $rp->add_to_cart_url() ); ?>" class="bb-related-cta add_to_cart_button ajax_add_to_cart" data-quantity="1" data-product_id="<?php echo esc_attr( (string) $rp->get_id() ); ?>" aria-label="<?php echo esc_attr( wp_strip_all_tags( html_entity_decode( (string) $rp->add_to_cart_description(), ENT_QUOTES, 'UTF-8' ) ) ); ?>" data-bb-added="<?php esc_attr_e( '✓ Added', 'bundle-boss' ); ?>" data-bb-view="<?php esc_attr_e( 'View cart', 'bundle-boss' ); ?>" data-bb-cart="<?php echo esc_url( wc_get_cart_url() ); ?>" rel="nofollow"><?php echo esc_html( $rp->add_to_cart_text() ); ?></a>
			</div>
					<?php
					continue;
				endif;
				?>
			<a href="<?php echo esc_url( get_permalink( $rp->get_id() ) ); ?>" class="bb-related-card">
				<div class="bb-related-img">
					<?php echo wp_kses_post( $rp->get_image( bundle_boss_card_image_size( 'comfortable' ) ) ); ?>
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
