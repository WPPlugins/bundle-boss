<?php
/**
 * BundleBoss — a single, earned request for a WordPress.org review.
 *
 * Nothing annoys plugin users more than a review nag, so this is deliberately
 * quiet:
 *   - never in the Pro build (Pro arrives via Freemius; wp.org reviews are the
 *     free listing),
 *   - only after real use (a bundle created and a week lived with it),
 *   - only on BundleBoss's own admin screens, never store-wide,
 *   - retired forever the moment the merchant interacts with it, and it
 *     auto-retires after a few quiet showings even if ignored,
 *   - unhappy users are pointed at the support forum, not the review form, so
 *     problems get fixed instead of becoming one-star reviews.
 */

defined( 'ABSPATH' ) || exit;

/** Stamp when the merchant first creates a bundle: the "real use" clock. */
add_action(
	'woocommerce_process_product_meta_bundle',
	function () {
		if ( ! get_option( 'bundle_boss_first_bundle_time' ) ) {
			add_option( 'bundle_boss_first_bundle_time', time(), '', false );
		}
	},
	5
);

/**
 * Whether to make the (single) review request now: free build only, not
 * already settled, a bundle exists, and a week has passed since the first one.
 */
function bundle_boss_should_request_review(): bool {
	if ( function_exists( 'bundle_boss_is_pro' ) && bundle_boss_is_pro() ) {
		return false;
	}
	if ( 'done' === get_option( 'bundle_boss_review_state', 'new' ) ) {
		return false;
	}
	$first = (int) get_option( 'bundle_boss_first_bundle_time', 0 );
	return $first > 0 && ( time() - $first ) >= WEEK_IN_SECONDS;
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

	$review   = wp_nonce_url( add_query_arg( 'bundle_boss_review', 'yes' ), 'bundle_boss_review' );
	$feedback = wp_nonce_url( add_query_arg( 'bundle_boss_review', 'feedback' ), 'bundle_boss_review' );
	$dismiss  = wp_nonce_url( add_query_arg( 'bundle_boss_review', 'no' ), 'bundle_boss_review' );
	?>
	<div class="notice notice-info is-dismissible bundle-boss-review-notice">
		<p><?php esc_html_e( 'Enjoying BundleBoss? A quick review on WordPress.org genuinely helps a small plugin reach more shops. Not loving something? Tell us instead and we will help.', 'bundle-boss' ); ?></p>
		<p>
			<a href="<?php echo esc_url( $review ); ?>" class="button button-primary"><?php esc_html_e( 'Leave a review', 'bundle-boss' ); ?></a>
			<a href="<?php echo esc_url( $feedback ); ?>" class="button"><?php esc_html_e( 'I have feedback', 'bundle-boss' ); ?></a>
			<a href="<?php echo esc_url( $dismiss ); ?>" class="button-link"><?php esc_html_e( 'No thanks', 'bundle-boss' ); ?></a>
		</p>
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
