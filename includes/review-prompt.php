<?php
/**
 * BundleBoss — a single, earned request for a WordPress.org review.
 *
 * Nothing annoys plugin users more than a review nag, so this is deliberately
 * quiet:
 *   - only once BundleBoss has made the shop money: a week after its first
 *     paid order that holds a bundle, and it says how many such orders there
 *     have been,
 *   - the same words for free and Pro shops (wp.org accepts reviews of Pro
 *     features), and the same two doors for happy and unhappy shops alike,
 *     because asking only the happy ones is cherry-picking under UK review law,
 *   - only on BundleBoss's own admin screens, never store-wide,
 *   - retired forever the moment the merchant interacts with it, and it
 *     auto-retires after a few quiet showings even if ignored,
 *   - unhappy users are pointed at the support forum, not the review form, so
 *     problems get fixed instead of becoming one-star reviews.
 */

defined( 'ABSPATH' ) || exit;

/**
 * The shop's paid orders that hold a bundle: how many, and when the first one
 * was placed (a UTC timestamp, 0 when there is none). Read from the orders
 * themselves rather than counted from now on, so a shop that has sold bundles
 * for months is asked at once with its true count, not a week after an update
 * with a count that starts at zero. A bundle line carries
 * _bundle_boss_bundle_name, the same signal the first-run guide and analytics
 * use. Cached for twelve hours: the figure is a courtesy, not a ledger.
 *
 * @return array{orders:int,first:int}
 */
function bundle_boss_review_sales(): array {
	$cached = get_transient( 'bundle_boss_review_sales' );
	if ( is_array( $cached ) && isset( $cached['orders'], $cached['first'] ) ) {
		return array(
			'orders' => (int) $cached['orders'],
			'first'  => (int) $cached['first'],
		);
	}

	global $wpdb;
	$paid     = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' );
	$statuses = array_map(
		static function ( $status ) {
			return 'wc-' . sanitize_key( $status );
		},
		$paid
	);
	$in       = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
	$items    = $wpdb->prefix . 'woocommerce_order_items';
	$meta     = $wpdb->prefix . 'woocommerce_order_itemmeta';
	$hpos     = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
		&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

	if ( $hpos ) {
		$orders = $wpdb->prefix . 'wc_orders';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery -- table names come from $wpdb->prefix; $in is a list of %s placeholders; cached above.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT o.id) AS orders, MIN(o.date_created_gmt) AS first FROM {$orders} o INNER JOIN {$items} i ON i.order_id = o.id INNER JOIN {$meta} m ON m.order_item_id = i.order_item_id WHERE m.meta_key = '_bundle_boss_bundle_name' AND o.type = 'shop_order' AND o.status IN ({$in})", $statuses ), ARRAY_A );
	} else {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery -- table names come from $wpdb; $in is a list of %s placeholders; cached above.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) AS orders, MIN(p.post_date_gmt) AS first FROM {$wpdb->posts} p INNER JOIN {$items} i ON i.order_id = p.ID INNER JOIN {$meta} m ON m.order_item_id = i.order_item_id WHERE m.meta_key = '_bundle_boss_bundle_name' AND p.post_type = 'shop_order' AND p.post_status IN ({$in})", $statuses ), ARRAY_A );
	}

	$sales = array(
		'orders' => (int) ( $row['orders'] ?? 0 ),
		'first'  => ! empty( $row['first'] ) ? (int) strtotime( $row['first'] . ' UTC' ) : 0,
	);
	set_transient( 'bundle_boss_review_sales', $sales, 12 * HOUR_IN_SECONDS );
	return $sales;
}

/**
 * Whether to make the (single) review request now: not already settled, and a
 * week has passed since the shop's first paid bundle order. Free and Pro alike.
 */
function bundle_boss_should_request_review(): bool {
	if ( 'done' === get_option( 'bundle_boss_review_state', 'new' ) ) {
		return false;
	}
	$sales = bundle_boss_review_sales();
	return $sales['orders'] > 0 && $sales['first'] > 0 && ( time() - $sales['first'] ) >= WEEK_IN_SECONDS;
}

/**
 * True only on BundleBoss's own pages: the Tools page, or the product editor
 * when the product is actually a bundle. Deliberately NOT the whole products
 * list or other products' editors — WordPress.org guideline 11 wants notices
 * kept contextual to the plugin, not sprayed across the admin.
 */
function bundle_boss_is_own_admin_screen(): bool {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen ) {
		return false;
	}
	if ( false !== strpos( (string) $screen->id, 'bundle-boss' ) ) {
		return true; // the BundleBoss Tools page is unambiguously ours.
	}
	if ( 'product' === $screen->id ) {
		global $post;
		$product = ( $post && function_exists( 'wc_get_product' ) ) ? wc_get_product( $post->ID ) : null;
		return $product instanceof WC_Product && $product->is_type( 'bundle' );
	}
	return false;
}

// Let the review/support redirects reach wordpress.org via wp_safe_redirect.
add_filter(
	'allowed_redirect_hosts',
	function ( $hosts ) {
		$hosts[] = 'wordpress.org';
		return $hosts;
	}
);

// Settle the request. Any choice retires it forever; "Leave a review" and
// "I have feedback" also send the merchant on to the right wp.org page.
add_action(
	'admin_init',
	function () {
		if ( ! isset( $_GET['bundle_boss_review'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		check_admin_referer( 'bundle_boss_review' );
		update_option( 'bundle_boss_review_state', 'done', false );

		$choice = sanitize_key( wp_unslash( $_GET['bundle_boss_review'] ) );
		if ( 'yes' === $choice ) {
			wp_safe_redirect( 'https://wordpress.org/support/plugin/bundle-boss/reviews/#new-post' );
			exit;
		}
		if ( 'feedback' === $choice ) {
			wp_safe_redirect( 'https://wordpress.org/support/plugin/bundle-boss/' );
			exit;
		}
		wp_safe_redirect( remove_query_arg( array( 'bundle_boss_review', '_wpnonce' ) ) );
		exit;
	}
);

// Persist the native "x" dismissal so the ask is final, exactly like clicking a
// button. Standard practice: a dismissed review notice never returns. Registered
// unconditionally because AJAX runs as its own request.
add_action(
	'wp_ajax_bundle_boss_review_dismiss',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		check_ajax_referer( 'bundle_boss_review_dismiss' );
		update_option( 'bundle_boss_review_state', 'done', false );
		wp_send_json_success();
	}
);

add_action( 'admin_notices', 'bundle_boss_render_review_notice' );

function bundle_boss_render_review_notice(): void {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	if ( ! bundle_boss_should_request_review() || ! bundle_boss_is_own_admin_screen() ) {
		return;
	}

	// Seen enough? Retire it on its own, even if never clicked.
	$shown = (int) get_option( 'bundle_boss_review_shown', 0 );
	if ( $shown >= 5 ) {
		update_option( 'bundle_boss_review_state', 'done', false );
		return;
	}
	update_option( 'bundle_boss_review_shown', $shown + 1, false );

	$sales = bundle_boss_review_sales();

	$review   = wp_nonce_url( add_query_arg( 'bundle_boss_review', 'yes' ), 'bundle_boss_review' );
	$feedback = wp_nonce_url( add_query_arg( 'bundle_boss_review', 'feedback' ), 'bundle_boss_review' );
	$dismiss  = wp_nonce_url( add_query_arg( 'bundle_boss_review', 'no' ), 'bundle_boss_review' );
	?>
	<div class="notice is-dismissible bundle-boss-review-notice">
		<span class="bb-review-mark" aria-hidden="true">&#9733;</span>
		<div class="bb-review-body">
			<span class="bb-review-fact"><?php esc_html_e( 'Bundle orders so far', 'bundle-boss' ); ?> <b><?php echo esc_html( number_format_i18n( $sales['orders'] ) ); ?></b></span>
			<p><strong><?php esc_html_e( 'Your bundles are selling.', 'bundle-boss' ); ?></strong> <?php esc_html_e( 'If BundleBoss has been good for your shop, a short review on WordPress.org helps other shops find it. If something isn\'t right, tell us in the support forum and we\'ll fix it.', 'bundle-boss' ); ?></p>
			<p class="bb-review-row">
				<a href="<?php echo esc_url( $review ); ?>" class="bb-review-btn is-cta"><?php esc_html_e( 'Leave a review', 'bundle-boss' ); ?></a>
				<a href="<?php echo esc_url( $feedback ); ?>" class="bb-review-btn"><?php esc_html_e( 'Something isn\'t right', 'bundle-boss' ); ?></a>
				<a href="<?php echo esc_url( $dismiss ); ?>" class="bb-review-quiet"><?php esc_html_e( 'No thanks', 'bundle-boss' ); ?></a>
			</p>
		</div>
	</div>
	<script>
	( function () {
		var n = document.querySelector( '.bundle-boss-review-notice' );
		if ( ! n ) { return; }
		// Core injects the "x" after load, so listen on the notice itself.
		n.addEventListener( 'click', function ( e ) {
			if ( ! e.target.classList.contains( 'notice-dismiss' ) ) { return; }
			var body = new FormData();
			body.append( 'action', 'bundle_boss_review_dismiss' );
			body.append( '_wpnonce', '<?php echo esc_js( wp_create_nonce( 'bundle_boss_review_dismiss' ) ); ?>' );
			if ( navigator.sendBeacon ) {
				navigator.sendBeacon( ajaxurl, body );
			} else {
				fetch( ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' } );
			}
		} );
	} )();
	</script>
	<?php
}
