<?php
/**
 * Bundle Boss FBT admin. Free.
 *
 * Simple and variable products: a "BundleBoss" tab in Product data, where the
 * shop turns the block on, picks the products to offer and sets an optional
 * discount. A bundle keeps its own Bundle Promotions tab, where the same
 * settings are one more quiet row ("Frequently bought together"), so a bundle
 * never grows a second tab.
 *
 * Both write the same product meta (_bb_fbt_*). The bundle row posts under
 * names of its own (_bb_fbt_b_*): both panels are always in the editor's form,
 * whatever the product type, and only the panel that matches the saved type
 * is read.
 *
 * The picker is WooCommerce's own product search (wc-enhanced-select is on
 * the product editor already), with products sold on another site left out.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/product-tab.php';

add_filter( 'woocommerce_product_data_tabs', 'bundle_boss_fbt_admin_tab' );

function bundle_boss_fbt_admin_tab( $tabs ) {
	$tabs['bundle_boss_fbt'] = array(
		'label'    => __( 'BundleBoss', 'bundle-boss' ),
		'target'   => 'bundle_boss_fbt_data',
		'class'    => array( 'show_if_simple', 'show_if_variable' ),
		'priority' => 90,
	);
	return $tabs;
}

/**
 * The picker and the discount, shared by the product tab and the bundle row.
 *
 * @param WC_Product|null $product The product being edited.
 * @param string          $prefix  Field name prefix: _bb_fbt_ or _bb_fbt_b_.
 */
function bundle_boss_fbt_admin_fields( $product, string $prefix ): string {
	$id       = $product ? $product->get_id() : 0;
	$discount = $product ? (float) $product->get_meta( '_bb_fbt_discount' ) : 0.0;
	$key      = trim( $prefix, '_' );
	$h        = '<div class="bb-pt-row is-top"><span class="bb-pt-lab">' . esc_html__( 'Products to offer', 'bundle-boss' ) . '</span><div class="bb-pt-ctl is-col">';
	$h       .= bundle_boss_pt_picker( 'bb-pt-' . $key, $prefix . 'product_ids[]', bundle_boss_fbt_pick_ids( $product ), 'fbt', 12, __( 'Add product', 'bundle-boss' ), $id );
	$h       .= '</div></div>';
	$h       .= '<div class="bb-pt-row"><label class="bb-pt-lab" for="' . esc_attr( $prefix ) . 'discount">' . esc_html__( 'Discount', 'bundle-boss' ) . '</label><div class="bb-pt-ctl">';
	$h       .= '<span class="bb-pt-inp"><input type="number" id="' . esc_attr( $prefix ) . 'discount" name="' . esc_attr( $prefix ) . 'discount" value="' . esc_attr( $discount > 0 ? wc_format_decimal( $discount ) : '' ) . '" min="0" max="100" step="any" placeholder="0"><span>%</span></span>';
	$h       .= '<span class="bb-pt-unit">' . esc_html__( 'off the extras when added together', 'bundle-boss' ) . '</span>';
	$h       .= '</div></div>';
	// The same switch, in the same words, as a bundle's items have.
	$h       .= '<div class="bb-pt-row"><span class="bb-pt-lab"></span><div class="bb-pt-ctl"><label class="bb-sw-line" for="' . esc_attr( $prefix ) . 'link_items">'
		. '<input type="checkbox" id="' . esc_attr( $prefix ) . 'link_items" name="' . esc_attr( $prefix ) . 'link_items" value="yes"' . checked( bundle_boss_fbt_links_on( $product ), true, false ) . '> '
		. '<span>' . esc_html__( 'Link items to their product pages', 'bundle-boss' ) . '</span></label>'
		. '<span class="bb-pt-unit">' . esc_html__( 'Each opens in a new tab, so the page in progress is not lost.', 'bundle-boss' ) . '</span></div></div>';
	$h       .= '<p class="bb-pt-hint">' . esc_html__( 'Two to four work best; extras start unticked.', 'bundle-boss' ) . '</p>';
	return $h;
}

/** Whether a product's bought-together names link to their pages: on unless the shop turned it off. */
function bundle_boss_fbt_links_on( $product ): bool {
	return ! ( $product instanceof WC_Product ) || 'no' !== (string) $product->get_meta( '_bb_fbt_link_items' );
}

add_action( 'woocommerce_product_data_panels', 'bundle_boss_fbt_admin_panel' );

function bundle_boss_fbt_admin_panel() {
	global $post;
	$product = $post ? wc_get_product( $post->ID ) : null;
	$enabled = $product && 'yes' === $product->get_meta( '_bb_fbt_enabled' );
	// The cart row (Pro) offers the same products again in the cart; the line
	// only says so where that row exists.
	$cart = function_exists( 'bundle_boss_cart_fbt_offers' );
	?>
	<div id="bundle_boss_fbt_data" class="panel woocommerce_options_panel">
		<div class="options_group bb-fbt-panel">
			<h3 class="bb-ptab-h"><?php esc_html_e( 'Frequently bought together', 'bundle-boss' ); ?></h3>

			<div class="bb-fbt-toggle">
				<span class="bb-fbt-toggle-copy">
					<b><?php esc_html_e( 'Offer products with this one', 'bundle-boss' ); ?></b>
					<small><?php $cart ? esc_html_e( 'Under Add to cart, and again in the cart.', 'bundle-boss' ) : esc_html_e( 'In a box under Add to cart.', 'bundle-boss' ); ?></small>
				</span>
				<label class="bb-sw-line bb-fbt-sw">
					<input type="checkbox" id="_bb_fbt_enabled" name="_bb_fbt_enabled" value="yes" <?php checked( $enabled ); ?>>
					<span class="bb-sw-lab"><?php $enabled ? esc_html_e( 'On', 'bundle-boss' ) : esc_html_e( 'Off', 'bundle-boss' ); ?></span>
				</label>
			</div>

			<div class="bb-fbt-fields<?php echo $enabled ? '' : ' is-off'; ?>" id="bb-fbt-fields">
				<?php echo bundle_boss_fbt_admin_fields( $product, '_bb_fbt_' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with its own escaping. ?>
			</div>
			<script>
			jQuery( function ( $ ) {
				$( '#_bb_fbt_enabled' ).on( 'change', function () {
					$( '#bb-fbt-fields' ).toggleClass( 'is-off', ! this.checked );
					$( this ).siblings( '.bb-sw-lab' ).text( this.checked
						? '<?php echo esc_js( __( 'On', 'bundle-boss' ) ); ?>'
						: '<?php echo esc_js( __( 'Off', 'bundle-boss' ) ); ?>' );
				} );
			} );
			</script>
		</div>
		<?php do_action( 'bundle_boss_product_tab_after', $product ); ?>
	</div>
	<?php
}

// The bundle's row, last in its Bundle Promotions list.
add_action( 'bundle_boss_promotion_rows', 'bundle_boss_fbt_promo_row', 40 );

function bundle_boss_fbt_promo_row( $product ) {
	if ( ! function_exists( 'bundle_boss_promo_row' ) ) {
		return;
	}
	$on    = $product && 'yes' === $product->get_meta( '_bb_fbt_enabled' );
	$picks = $product ? bundle_boss_fbt_pick_ids( $product ) : array();
	$names = array();
	foreach ( array_slice( $picks, 0, 3 ) as $cid ) {
		$cp = wc_get_product( $cid );
		if ( $cp ) {
			$names[] = $cp->get_name();
		}
	}
	$noun = function_exists( 'bundle_boss_bundle_noun' ) ? bundle_boss_bundle_noun( $product ) : _x( 'bundle', 'bundle noun, singular', 'bundle-boss' );

	bundle_boss_promo_row(
		array(
			'icon'        => "\u{1F91D}",
			'name'        => __( 'Frequently bought together', 'bundle-boss' ),
			/* translators: %s: the bundle noun (box, bundle, kit…) */
			'desc'        => sprintf( __( 'A few products shoppers can tick to add with this %s, right above its Total.', 'bundle-boss' ), $noun ),
			'on'          => $on,
			'summary'     => $on && $names ? implode( ', ', $names ) . ( count( $picks ) > 3 ? ' +' . ( count( $picks ) - 3 ) : '' ) : '',
			'toggle_html' => '<label class="bb-qrow-toggle"><input type="checkbox" id="_bb_fbt_b_enabled" name="_bb_fbt_b_enabled" value="yes" ' . checked( $on, true, false ) . '></label>',
		),
		bundle_boss_fbt_admin_fields( $product, '_bb_fbt_b_' )
	);
}

// Save at priority 20 (after the core product save), on a fresh instance.
add_action( 'woocommerce_process_product_meta', 'bundle_boss_fbt_admin_save', 20 );

function bundle_boss_fbt_admin_save( $post_id ) {
	$product = wc_get_product( $post_id );
	if ( ! $product || ! in_array( $product->get_type(), bundle_boss_fbt_anchor_types(), true ) ) {
		return;
	}
	// The panel that matches the saved type is the one the shop was looking at.
	$p = $product->is_type( 'bundle' ) ? '_bb_fbt_b_' : '_bb_fbt_';
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the product-edit nonce before woocommerce_process_product_meta fires.
	$product->update_meta_data( '_bb_fbt_enabled', isset( $_POST[ $p . 'enabled' ] ) ? 'yes' : '' );
	$ids = isset( $_POST[ $p . 'product_ids' ] ) ? array_map( 'absint', (array) wp_unslash( $_POST[ $p . 'product_ids' ] ) ) : array();
	$product->update_meta_data( '_bb_fbt_product_ids', array_values( array_diff( array_unique( array_filter( $ids ) ), array( (int) $post_id ) ) ) );
	$product->update_meta_data( '_bb_fbt_discount', min( 100.0, max( 0.0, (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_POST[ $p . 'discount' ] ?? '0' ) ) ) ) ) );
	// Kept as yes or no, so a product saved before the switch existed reads as on.
	$product->update_meta_data( '_bb_fbt_link_items', isset( $_POST[ $p . 'link_items' ] ) ? 'yes' : 'no' );
	// phpcs:enable
	$product->save();
}

// The bundle wizard re-saves a bundle from what it reads back: give it this
// row's keys, so an edit through the wizard never turns the block off.
add_filter( 'bundle_boss_hydrate_post', 'bundle_boss_fbt_hydrate_post', 10, 2 );

function bundle_boss_fbt_hydrate_post( array $post, $product ): array {
	if ( 'yes' === (string) $product->get_meta( '_bb_fbt_enabled' ) ) {
		$post['_bb_fbt_b_enabled'] = 'yes'; // checkbox: the key only when on
	}
	$ids = bundle_boss_fbt_pick_ids( $product );
	if ( $ids ) {
		$post['_bb_fbt_b_product_ids'] = $ids;
	}
	$post['_bb_fbt_b_discount'] = bundle_boss_fbt_discount( $product );
	if ( bundle_boss_fbt_links_on( $product ) ) {
		$post['_bb_fbt_b_link_items'] = 'yes'; // checkbox: the key only when on
	}
	return $post;
}
