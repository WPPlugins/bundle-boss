<?php
/**
 * The product's BundleBoss tab: the small controls its sections share, in the
 * same look as the offer editor. Chips with a search menu (in place of
 * WooCommerce's grey tokens), − n + steppers and segmented choices. Every
 * control is a real form field with the name the save already reads, so the
 * saved meta is exactly what it was.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/** A product as a chip shows it: name, price, stock, a small picture. */
function bundle_boss_pt_item( WC_Product $p ): array {
	$img   = $p->get_image_id();
	$stock = '';
	if ( ! $p->is_in_stock() ) {
		$stock = __( 'Out of stock', 'bundle-boss' );
	}
	$price = '' === $p->get_price() ? '' : html_entity_decode( bundle_boss_price_text( (float) $p->get_price() ), ENT_QUOTES, 'UTF-8' );
	return array(
		'id'    => $p->get_id(),
		'name'  => html_entity_decode( wp_strip_all_tags( $p->get_name() ), ENT_QUOTES, 'UTF-8' ),
		'meta'  => implode( ' · ', array_filter( array( $price, $stock ) ) ),
		'thumb' => $img ? (string) wp_get_attachment_image_url( $img, 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' ),
		'asks'  => function_exists( 'bundle_boss_offer_pro_gift_asks' ) && bundle_boss_offer_pro_gift_asks( $p ),
	);
}

/** One chip: picture, name, price, remove; its hidden field posts the id. */
function bundle_boss_pt_chip( array $it, string $input, bool $drag ): string {
	$h  = '<li class="bb-pt-chip"' . ( empty( $it['asks'] ) ? '' : ' data-asks="1"' ) . ( $drag ? ' draggable="true" tabindex="0"' : '' ) . ' data-id="' . esc_attr( (string) $it['id'] ) . '">';
	$h .= $drag ? '<span class="bb-pt-grip" aria-hidden="true"></span>' : '';
	$h .= '<span class="bb-pt-cimg"><img src="' . esc_url( $it['thumb'] ) . '" alt=""></span>';
	$h .= '<span class="bb-pt-ctxt"><b>' . esc_html( $it['name'] ) . '</b><small>' . esc_html( $it['meta'] ) . '</small></span>';
	/* translators: %s: a product name */
	$h .= '<button type="button" class="bb-pt-cx" aria-label="' . esc_attr( sprintf( __( 'Remove %s', 'bundle-boss' ), $it['name'] ) ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>';
	$h .= '<input type="hidden" name="' . esc_attr( $input ) . '" value="' . esc_attr( (string) $it['id'] ) . '">';
	return $h . '</li>';
}

/**
 * A chip list with its "+" button. $kind is what the search offers: 'fbt'
 * (anything sold here but an outside link) or 'gift' (one buyable thing).
 */
function bundle_boss_pt_picker( string $id, string $input, array $ids, string $kind, int $max, string $add, int $exclude ): string {
	$h = '<ul class="bb-pt-chips" id="' . esc_attr( $id ) . '" data-input="' . esc_attr( $input ) . '" data-kind="' . esc_attr( $kind ) . '" data-max="' . esc_attr( (string) $max ) . '" data-exclude="' . esc_attr( (string) $exclude ) . '">';
	foreach ( $ids as $pid ) {
		$p = wc_get_product( (int) $pid );
		if ( $p ) {
			$h .= bundle_boss_pt_chip( bundle_boss_pt_item( $p ), $input, $max > 1 );
		}
	}
	$h .= '</ul>';
	$h .= '<button type="button" class="bb-pt-qbtn" data-pt-menu="' . esc_attr( $id ) . '" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>' . esc_html( $add ) . '</button>';
	return $h;
}

/** A − n + stepper around a number field. */
function bundle_boss_pt_step( string $name, int $value, int $min, int $max, string $label, string $id = '' ): string {
	return '<span class="bb-pt-step">'
		. '<button type="button" data-d="-1" aria-label="' . esc_attr__( 'Fewer', 'bundle-boss' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>'
		. '<input type="number"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ' name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" min="' . esc_attr( (string) $min ) . '" max="' . esc_attr( (string) $max ) . '" step="1" aria-label="' . esc_attr( $label ) . '">'
		. '<button type="button" data-d="1" aria-label="' . esc_attr__( 'More', 'bundle-boss' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12M12 6v12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>'
		. '</span>';
}

/** One choice of a segmented control (the group wraps them). */
function bundle_boss_pt_seg_choice( string $name, string $value, string $current, string $words, bool $disabled = false ): string {
	return '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $current, $value, false ) . ( $disabled ? ' disabled' : '' ) . '><span>' . esc_html( $words ) . '</span></label>';
}

add_action( 'wp_ajax_bundle_boss_pt_find', 'bundle_boss_pt_ajax_find' );

/** The chip menu's search. */
function bundle_boss_pt_ajax_find() {
	check_ajax_referer( 'bundle_boss_pt', 'nonce' );
	if ( ! current_user_can( 'edit_products' ) ) {
		wp_send_json_error( null, 403 );
	}
	$q    = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) );
	$gift = 'gift' === sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) );
	$skip = array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['skip'] ?? '' ) ) ) );
	if ( '' !== $q ) {
		$ids = WC_Data_Store::load( 'product' )->search_products( $q, '', $gift, false, 30 );
	} else {
		$ids = wc_get_products( array( 'limit' => 12, 'status' => 'publish', 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids' ) );
	}
	// A free item is one buyable thing; a bought-together pick can be anything sold here.
	$never = $gift ? array( 'variable', 'grouped', 'external', 'bundle' ) : array( 'external', 'variation' );
	$out   = array();
	foreach ( array_unique( array_map( 'absint', (array) $ids ) ) as $pid ) {
		$p = $pid && ! in_array( $pid, $skip, true ) ? wc_get_product( $pid ) : null;
		if ( ! $p || in_array( $p->get_type(), $never, true ) ) {
			continue;
		}
		$out[] = bundle_boss_pt_item( $p );
		if ( count( $out ) >= 8 ) {
			break;
		}
	}
	wp_send_json_success( $out );
}

add_action( 'admin_enqueue_scripts', 'bundle_boss_pt_assets' );

function bundle_boss_pt_assets( $hook ) {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || 'product' !== get_post_type() ) {
		return;
	}
	bundle_boss_pt_enqueue();
}

/** The chips' look and script, wherever products are picked as chips. */
function bundle_boss_pt_enqueue() {
	wp_enqueue_style( 'bundle-boss-product-tab', BUNDLE_BOSS_URL . 'css/product-tab.css', array(), BUNDLE_BOSS_VERSION . '.' . (string) filemtime( BUNDLE_BOSS_PATH . 'css/product-tab.css' ) );
	wp_enqueue_script( 'bundle-boss-product-tab', BUNDLE_BOSS_URL . 'js/product-tab.js', array(), BUNDLE_BOSS_VERSION . '.' . (string) filemtime( BUNDLE_BOSS_PATH . 'js/product-tab.js' ), true );
	wp_localize_script(
		'bundle-boss-product-tab',
		'bbPt',
		array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'bundle_boss_pt' ),
			'words' => array(
				'search' => __( 'Search products', 'bundle-boss' ),
				'none'   => __( 'Nothing found.', 'bundle-boss' ),
				/* translators: %s: a product name */
				'remove' => __( 'Remove %s', 'bundle-boss' ),
			),
		)
	);
}
