<?php
/**
 * Bought together: a link row keeps the deal.
 *
 * What cannot be chosen in the window (a quantity grid, a bundle, a grouped
 * product, another plugin's questions) is a link to its own page. The link
 * used to lose the set price: added from its page, the extra cost its full
 * price. The link now says what it is bought with (?bb_fbt_with=<product>);
 * the page says so in a line linking back, the add carries the set price, and
 * a form add returns to the product it is bought with. The discount still
 * holds only while that product is in the basket (bundle_boss_fbt_apply_discount).
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/** A link row's page, knowing what it is bought with. */
function bundle_boss_fbt_link_url( WC_Product $p, int $anchor ): string {
	return (string) add_query_arg( 'bb_fbt_with', $anchor, $p->get_permalink() );
}

/**
 * What a page or an add is bought together with, when the link said so and it
 * is real: that product's box offers this one (directly, or as one of a
 * grouped product's items). Null otherwise, so the marker never discounts
 * anything else.
 *
 * @param int $pid The product on the page, or being added.
 * @return array{anchor:WC_Product,discount:float}|null
 */
function bundle_boss_fbt_link_request( int $pid ): ?array {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a marker checked against the product's own picks below; it carries no price of its own.
	$aid = isset( $_REQUEST['bb_fbt_with'] ) ? absint( wp_unslash( $_REQUEST['bb_fbt_with'] ) ) : 0;
	if ( ! $aid || ! $pid || $aid === $pid ) {
		return null;
	}
	$anchor = wc_get_product( $aid );
	if ( ! $anchor || ! bundle_boss_fbt_on( $anchor ) ) {
		return null;
	}
	foreach ( bundle_boss_fbt_companion_ids( $anchor ) as $cid ) {
		$c = (int) $cid === $pid ? null : wc_get_product( (int) $cid );
		if ( (int) $cid === $pid || ( $c && $c->is_type( 'grouped' ) && in_array( $pid, array_map( 'intval', $c->get_children() ), true ) ) ) {
			return array(
				'anchor'   => $anchor,
				'discount' => bundle_boss_fbt_discount( $anchor ),
			);
		}
	}
	return null;
}

/** The line on the page: what it is bought with (a link back), and the saving. */
function bundle_boss_fbt_link_say( array $r ): string {
	$with = '<a href="' . esc_url( $r['anchor']->get_permalink() ) . '">' . esc_html( $r['anchor']->get_name() ) . '</a>';
	/* translators: %s: the product the extra is bought with */
	$say = sprintf( esc_html__( 'Bought together with %s', 'bundle-boss' ), $with );
	if ( $r['discount'] > 0 ) {
		/* translators: %s: discount percentage */
		$say .= ' · ' . esc_html( sprintf( __( '%s%% off', 'bundle-boss' ), rtrim( rtrim( number_format( $r['discount'], 2 ), '0' ), '.' ) ) );
	}
	return '<p class="bb-fbt-with">' . $say . '</p>';
}

/**
 * The line and the marker, once per page, wherever the page sells from: a
 * product form, a quantity grid (AddOnBoss sends a grid's marked fields with
 * its add), a bundle's own form (its marked fields ride its add).
 */
function bundle_boss_fbt_link_print( WC_Product $p, bool $line, bool $field ): void {
	static $said = array();
	$r = bundle_boss_fbt_link_request( $p->get_id() );
	if ( ! $r ) {
		return;
	}
	if ( $line && empty( $said[ $p->get_id() ] ) ) {
		$said[ $p->get_id() ] = true;
		echo bundle_boss_fbt_link_say( $r ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above.
	}
	if ( $field ) {
		echo '<input type="hidden" name="bb_fbt_with" value="' . esc_attr( (string) $r['anchor']->get_id() ) . '" data-bb-add-field data-bb-cart-field>';
	}
}

add_action( 'woocommerce_before_add_to_cart_form', 'bundle_boss_fbt_link_form_line', 5 );

function bundle_boss_fbt_link_form_line() {
	global $product;
	if ( $product instanceof WC_Product ) {
		bundle_boss_fbt_link_print( $product, true, false );
	}
}

add_action( 'woocommerce_before_add_to_cart_button', 'bundle_boss_fbt_link_form_field', 6 );

function bundle_boss_fbt_link_form_field() {
	global $product;
	if ( $product instanceof WC_Product ) {
		bundle_boss_fbt_link_print( $product, true, true );
	}
}

add_action( 'addon_boss_grid_options_top', 'bundle_boss_fbt_link_grid', 5 );

function bundle_boss_fbt_link_grid( $product ) {
	if ( $product instanceof WC_Product ) {
		bundle_boss_fbt_link_print( $product, true, true );
	}
}

add_action( 'bundle_boss_before_items', 'bundle_boss_fbt_link_bundle', 5 );

function bundle_boss_fbt_link_bundle( $product ) {
	if ( $product instanceof WC_Product ) {
		bundle_boss_fbt_link_print( $product, true, true );
	}
}

add_action( 'wp_enqueue_scripts', 'bundle_boss_fbt_link_style', 22 );

function bundle_boss_fbt_link_style() {
	if ( function_exists( 'is_product' ) && is_product() && bundle_boss_fbt_link_request( (int) get_queried_object_id() ) ) {
		wp_enqueue_style( 'bundle-boss-fbt', BUNDLE_BOSS_URL . 'css/fbt.css', array(), bundle_boss_asset_version( 'css/fbt.css' ) );
	}
}

add_filter( 'woocommerce_add_cart_item_data', 'bundle_boss_fbt_link_mark', 25, 2 );

/** An add from that page goes in at the set price (while its product is in the basket). */
function bundle_boss_fbt_link_mark( $data, $pid = 0 ) {
	if ( ! is_array( $data ) || bundle_boss_fbt_adding() || isset( $data['bundle_boss_fbt'] ) ) {
		return $data;
	}
	$r = bundle_boss_fbt_link_request( (int) $pid );
	if ( $r && $r['discount'] > 0 ) {
		$data['bundle_boss_fbt'] = array(
			'discount' => $r['discount'],
			'anchor'   => $r['anchor']->get_id(),
		);
	}
	return $data;
}

add_filter( 'woocommerce_add_to_cart_redirect', 'bundle_boss_fbt_link_back', 20, 2 );

/**
 * A form add from that page goes back to the product it is bought with. Not a
 * script's add (a theme adding without a reload, #206): it reads its own
 * answer back, and a redirect gave it an empty page.
 */
function bundle_boss_fbt_link_back( $url, $product = null ) {
	$r = $product instanceof WC_Product && ! bundle_boss_add_in_background() ? bundle_boss_fbt_link_request( $product->get_id() ) : null;
	return $r ? $r['anchor']->get_permalink() : $url;
}
