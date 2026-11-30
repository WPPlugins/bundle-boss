<?php
/**
 * A fixed price over a count that varies: told, never changed.
 *
 * A bundle at one fixed price whose shopper can choose how many items go in
 * charges the same for the fewest as for the most. A live shop priced a vape
 * cartridge bundle at $200 with the cartridge's quantity 1 or more: $200 for
 * one cartridge, or for twenty. Many shops set it up this way by mistake, and
 * some mean it ("choose 3 to 5 for £30", a free extra). So BundleBoss never
 * changes a price or a rule: it says so, with the numbers, where the shop
 * will see it, and the shop can mark a bundle as intended.
 *
 * Where it shows: the bundle editor, beside the price (with the ways out),
 * a line under the price in the products list, and one notice after the
 * update that counts the bundles, for shop managers only. Never on the
 * storefront.
 *
 * Every other bundle plugin checked allows it silently; WooCommerce Product
 * Bundles and Mix and Match only say in their docs to price each item or to
 * set the minimum to the maximum, the two ways out offered here.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/**
 * How many items a shopper can end up with across a bundle's rows, as far
 * as the fixed price covers them. A Pick many slot is left out: its picks
 * are charged on top. A box sold by sizes is left out: its sizes carry
 * their own counts and prices. A row the shopper can skip counts from zero.
 *
 * @param array $items The bundle's rows (_bundle_items).
 * @return array{min:int,max:int} The fewest and the most; max 0 when there is no limit.
 */
function bundle_boss_fixed_range_counts( array $items ): array {
	$lo   = 0;
	$hi   = 0;
	$open = false;
	foreach ( $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$mode = 'choice' === ( $item['source'] ?? 'fixed' ) ? (string) ( $item['select_mode'] ?? 'one' ) : '';
		if ( 'many' === $mode || ( 'box' === $mode && ! empty( $item['box_sizes'] ) ) ) {
			continue;
		}
		if ( 'box' === $mode ) {
			$min = max( 0, (int) ( $item['box_min'] ?? 0 ) );
			$max = max( 0, (int) ( $item['box_max'] ?? 0 ) );
		} else {
			$min = max( 0, (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 ) );
			$max = max( 0, (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 1 ) );
		}
		$lo += empty( $item['optional'] ) ? $min : 0;
		if ( 0 === $max ) {
			$open = true;
		} else {
			$hi += max( $min, $max );
		}
	}
	return array(
		'min' => $lo,
		'max' => $open ? 0 : $hi,
	);
}

/**
 * The count a fixed-price bundle charges the same for, when it varies: the
 * fewest and the most, and the price. Null for a bundle that is not at a
 * fixed price, whose count is fixed (only the mix varies), or that the shop
 * marked as intended for these very numbers.
 *
 * @param WC_Product $bundle      The bundle.
 * @param bool       $even_if_ok  True to ignore the shop's "intended" mark.
 * @return array{min:int,max:int,price:float,key:string}|null
 */
function bundle_boss_fixed_range_flag( $bundle, bool $even_if_ok = false ): ?array {
	if ( ! $bundle instanceof WC_Product
		|| ! $bundle->is_type( 'bundle' )
		|| ! method_exists( $bundle, 'get_bundle_pricing_mode' )
		|| 'fixed' !== $bundle->get_bundle_pricing_mode() ) {
		return null;
	}
	$range = bundle_boss_fixed_range_counts( $bundle->get_bundle_items() );
	if ( $range['max'] > 0 && $range['max'] === $range['min'] ) {
		return null;
	}
	$price = (float) $bundle->get_bundle_fixed_price();
	$key   = bundle_boss_fixed_range_key( $price, $range['min'], $range['max'] );
	if ( ! $even_if_ok && (string) $bundle->get_meta( '_bundle_fixed_range_ok' ) === $key ) {
		return null;
	}
	return $range + array(
		'price' => $price,
		'key'   => $key,
	);
}

/**
 * What "intended" was said about: the price and the count. Change either
 * and the bundle is told again.
 */
function bundle_boss_fixed_range_key( float $price, int $min, int $max ): string {
	return wc_format_decimal( $price, 2 ) . '|' . $min . '|' . $max;
}

/**
 * The one sentence, with the numbers.
 *
 * @param array{min:int,max:int,price:float} $flag From bundle_boss_fixed_range_flag().
 */
function bundle_boss_fixed_range_sentence( array $flag ): string {
	$price = html_entity_decode( wp_strip_all_tags( wc_price( (float) $flag['price'] ) ), ENT_QUOTES, 'UTF-8' );
	if ( 0 === (int) $flag['max'] ) {
		/* translators: 1: the bundle's fixed price, 2: the fewest items a shopper can choose */
		return sprintf( __( 'Shoppers pay %1$s whether they choose %2$d or as many as they like.', 'bundle-boss' ), $price, (int) $flag['min'] );
	}
	/* translators: 1: the bundle's fixed price, 2: the fewest items a shopper can choose, 3: the most */
	return sprintf( __( 'Shoppers pay %1$s whether they choose %2$d or %3$d items.', 'bundle-boss' ), $price, (int) $flag['min'], (int) $flag['max'] );
}

// -----------------------------------------------------------------
// The editor: beside the price, with the ways out.
// -----------------------------------------------------------------

/**
 * The warning under the fixed price field. Drawn for every bundle, hidden
 * when nothing varies, so the editor's script can show it as the rows and
 * the price change (js/admin.js, bbFixedRange).
 *
 * @param WC_Product|null $product The bundle being edited.
 */
function bundle_boss_fixed_range_editor( $product ): void {
	$is_bundle = $product instanceof WC_Product && $product->is_type( 'bundle' );
	$flag      = $is_bundle ? bundle_boss_fixed_range_flag( $product, true ) : null;
	$ok        = $is_bundle ? (string) $product->get_meta( '_bundle_fixed_range_ok' ) : '';
	$shown     = $flag && $ok !== $flag['key'];
	?>
	<div class="bb-show-if-mode-fixed bb-range-wrap">
		<div class="bb-range-warn" role="status"<?php echo $shown ? '' : ' hidden'; ?>
			data-fmt="<?php echo esc_attr( html_entity_decode( sprintf( get_woocommerce_price_format(), get_woocommerce_currency_symbol(), '%s' ), ENT_QUOTES, 'UTF-8' ) ); ?>"
			data-dec="<?php echo esc_attr( wc_get_price_decimal_separator() ); ?>"
			data-thou="<?php echo esc_attr( wc_get_price_thousand_separator() ); ?>"
			data-dp="<?php echo esc_attr( (string) wc_get_price_decimals() ); ?>"
			data-say-range="<?php /* translators: 1: the bundle's fixed price, 2: the fewest items a shopper can choose, 3: the most */ echo esc_attr__( 'Shoppers pay %1$s whether they choose %2$d or %3$d items.', 'bundle-boss' ); ?>"
			data-say-open="<?php /* translators: 1: the bundle's fixed price, 2: the fewest items a shopper can choose */ echo esc_attr__( 'Shoppers pay %1$s whether they choose %2$d or as many as they like.', 'bundle-boss' ); ?>"
			data-say-require="<?php /* translators: %d: how many items the bundle will always hold */ echo esc_attr__( 'Always %d items', 'bundle-boss' ); ?>">
			<p class="bb-range-say"><?php echo $flag ? esc_html( bundle_boss_fixed_range_sentence( $flag ) ) : ''; ?></p>
			<p class="bb-range-do">
				<button type="button" class="bb-range-btn bb-range-require"<?php echo $flag && $flag['max'] > 0 ? '' : ' hidden'; ?>><?php /* translators: %d: how many items the bundle will always hold */ echo esc_html( sprintf( __( 'Always %d items', 'bundle-boss' ), $flag ? (int) $flag['max'] : 0 ) ); ?></button>
				<button type="button" class="bb-range-btn bb-range-each"><?php esc_html_e( 'Price each item', 'bundle-boss' ); ?></button>
				<button type="button" class="bb-range-quiet bb-range-ok"><?php esc_html_e( 'This is intended', 'bundle-boss' ); ?></button>
			</p>
		</div>
		<input type="hidden" name="_bundle_fixed_range_ok" value="<?php echo esc_attr( $ok ); ?>">
	</div>
	<?php
}

/**
 * Keep the shop's "intended" mark, for the numbers it was given on.
 *
 * @param WC_Product $product The bundle being saved.
 */
function bundle_boss_fixed_range_save( $product ): void {
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the product form's nonce before its save hooks run.
	$ok = isset( $_POST['_bundle_fixed_range_ok'] ) ? sanitize_text_field( wp_unslash( $_POST['_bundle_fixed_range_ok'] ) ) : '';
	if ( preg_match( '/^\d+(\.\d+)?\|\d+\|\d+$/', $ok ) ) {
		$product->update_meta_data( '_bundle_fixed_range_ok', $ok );
	} else {
		$product->delete_meta_data( '_bundle_fixed_range_ok' );
	}
}

// -----------------------------------------------------------------
// The products list: a line under the price.
// -----------------------------------------------------------------

add_action( 'manage_product_posts_custom_column', 'bundle_boss_fixed_range_list_line', 20, 2 );

/**
 * Under a flagged bundle's price in the products list: "Same price for 1 to
 * 20 items", linked to the place it is fixed.
 *
 * @param string $column  The column being drawn.
 * @param int    $post_id The product.
 */
function bundle_boss_fixed_range_list_line( $column, $post_id ): void {
	if ( 'price' !== $column || ! current_user_can( 'edit_product', $post_id ) ) {
		return;
	}
	$flag = bundle_boss_fixed_range_flag( wc_get_product( $post_id ) );
	if ( ! $flag ) {
		return;
	}
	$text = 0 === $flag['max']
		/* translators: %d: the fewest items a shopper can choose */
		? sprintf( __( 'Same price for %d or more items', 'bundle-boss' ), $flag['min'] )
		/* translators: 1: the fewest items a shopper can choose, 2: the most */
		: sprintf( __( 'Same price for %1$d to %2$d items', 'bundle-boss' ), $flag['min'], $flag['max'] );
	// Styled inline: the products list loads none of our stylesheets.
	printf(
		'<div class="bb-range-flag" style="margin-top:3px;font-size:12px;line-height:1.4"><a href="%s" style="color:#996800">%s</a></div>',
		esc_url( get_edit_post_link( $post_id ) . '#bundle_pricing_data' ),
		esc_html( $text )
	);
}

// -----------------------------------------------------------------
// One notice after the update, counting the bundles.
// -----------------------------------------------------------------

/**
 * Every bundle the shop has not marked that charges one price for a count
 * that varies. Read from the stored rows only, no product is built: a shop
 * with a thousand bundles pays a thousand meta reads, once, on its own
 * admin screens.
 *
 * @return int[] Bundle ids.
 */
function bundle_boss_fixed_range_bundle_ids(): array {
	$ids = get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin only, once per page at most.
			'meta_query'     => array(
				array(
					'key'   => '_bundle_pricing_mode',
					'value' => 'fixed',
				),
			),
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the same.
			'tax_query'      => array(
				array(
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => 'bundle',
				),
			),
		)
	);
	$flagged = array();
	foreach ( $ids as $id ) {
		$items = get_post_meta( (int) $id, '_bundle_items', true );
		$range = bundle_boss_fixed_range_counts( is_array( $items ) ? $items : array() );
		if ( $range['max'] > 0 && $range['max'] === $range['min'] ) {
			continue;
		}
		$key = bundle_boss_fixed_range_key( (float) get_post_meta( (int) $id, '_bundle_fixed_price', true ), $range['min'], $range['max'] );
		if ( (string) get_post_meta( (int) $id, '_bundle_fixed_range_ok', true ) !== $key ) {
			$flagged[] = (int) $id;
		}
	}
	return $flagged;
}

/** Whether this user has put the notice away. */
function bundle_boss_fixed_range_notice_done( int $user_id ): bool {
	return (bool) get_user_meta( $user_id, 'bundle_boss_fixed_range_notice', true );
}

add_action( 'admin_notices', 'bundle_boss_fixed_range_notice' );

/**
 * The notice: shop managers only, on admin screens only, until put away.
 * The editor and the products list keep saying it bundle by bundle.
 */
function bundle_boss_fixed_range_notice(): void {
	if ( ! current_user_can( 'manage_woocommerce' ) || bundle_boss_fixed_range_notice_done( get_current_user_id() ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && 'product' === $screen->id ) {
		return; // The editor says it beside the price.
	}
	$ids = bundle_boss_fixed_range_bundle_ids();
	if ( ! $ids ) {
		return;
	}
	// A bundle and its translations are one bundle to the merchant (WPML).
	$count = count( array_unique( array_map( 'bundle_boss_original_id', array_map( 'intval', $ids ) ) ) );
	$link  = add_query_arg(
		array(
			'post_type'       => 'product',
			'product_type'    => 'bundle',
			'bb_fixed_range'  => 1,
		),
		admin_url( 'edit.php' )
	);
	printf(
		'<div class="notice notice-warning is-dismissible bb-range-notice" data-nonce="%1$s"><p>%2$s <a href="%3$s">%4$s</a></p></div>',
		esc_attr( wp_create_nonce( 'bundle_boss_fixed_range_notice' ) ),
		esc_html(
			sprintf(
				/* translators: %d: how many bundles */
				_n( '%d bundle charges the same price however many items a shopper picks.', '%d bundles charge the same price however many items a shopper picks.', $count, 'bundle-boss' ),
				$count
			)
		),
		esc_url( $link ),
		esc_html( _n( 'Review the bundle', 'Review the bundles', $count, 'bundle-boss' ) )
	);
	?>
	<script>
	( function () {
		var n = document.querySelector( '.bb-range-notice' );
		if ( ! n ) { return; }
		// Core adds the close button after load, so listen on the notice.
		n.addEventListener( 'click', function ( e ) {
			if ( ! e.target.closest( '.notice-dismiss' ) ) { return; }
			var body = new FormData();
			body.append( 'action', 'bundle_boss_fixed_range_notice' );
			body.append( '_ajax_nonce', n.getAttribute( 'data-nonce' ) );
			fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', credentials: 'same-origin', body: body } );
		} );
	} )();
	</script>
	<?php
}

add_action( 'wp_ajax_bundle_boss_fixed_range_notice', 'bundle_boss_fixed_range_notice_dismiss' );

/** The notice's close button: put away for this user, for good. */
function bundle_boss_fixed_range_notice_dismiss(): void {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( '', '', array( 'response' => 403 ) );
	}
	check_ajax_referer( 'bundle_boss_fixed_range_notice' );
	update_user_meta( get_current_user_id(), 'bundle_boss_fixed_range_notice', 1 );
	wp_send_json_success();
}

add_action( 'pre_get_posts', 'bundle_boss_fixed_range_list_filter' );

/**
 * The notice's link: the products list narrowed to the bundles it counted.
 *
 * @param WP_Query $query The admin list's query.
 */
function bundle_boss_fixed_range_list_filter( $query ): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only list filter.
	if ( ! is_admin() || ! $query->is_main_query() || empty( $_GET['bb_fixed_range'] ) || 'product' !== $query->get( 'post_type' ) ) {
		return;
	}
	$ids = bundle_boss_fixed_range_bundle_ids();
	$query->set( 'post__in', $ids ? $ids : array( 0 ) );
}
