<?php
/**
 * What a bundle page does after a shopper adds a bundle to the cart, and how
 * identical bundles share one cart line.
 *
 * One shop-wide choice (Tools > Appearance, "After adding to the cart"):
 *   - 'ready' (Ready to add again): the page works like any product. A
 *     quantity box, the same live button after adding, no reload, item cards
 *     stay open.
 *   - 'list' (List the bundles in the cart): the 6.7.0 page. The bundles
 *     already in the cart are listed under the button, "Build a new bundle"
 *     reloads, item cards fold.
 *
 * A shop that used BundleBoss before this choice existed keeps 'list' until it
 * chooses; a new install starts on 'ready'.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/** The option that holds the choice. */
const BUNDLE_BOSS_AFTER_ADD_OPTION = 'bundle_boss_after_add';

/** The two choices, in the order the settings card shows them. */
function bundle_boss_after_add_modes(): array {
	return array( 'ready', 'list' );
}

/** The shop's choice: 'ready' or 'list'. Anything else stored reads as 'ready'. */
function bundle_boss_after_add_mode(): string {
	$mode = (string) get_option( BUNDLE_BOSS_AFTER_ADD_OPTION, 'ready' );
	$mode = in_array( $mode, bundle_boss_after_add_modes(), true ) ? $mode : 'ready';
	/**
	 * What a bundle page does after an add: 'ready' or 'list'.
	 *
	 * @param string $mode The shop's choice.
	 */
	$mode = (string) apply_filters( 'bundle_boss_after_add_mode', $mode );
	return in_array( $mode, bundle_boss_after_add_modes(), true ) ? $mode : 'ready';
}

/** True when bundle pages work like any product. */
function bundle_boss_after_add_ready(): bool {
	return 'ready' === bundle_boss_after_add_mode();
}

/** Whether this shop already has BundleBoss data: one bundle product, in any state. */
function bundle_boss_has_bundle_data(): bool {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-off, bounded, indexed read, run once per shop.
	$found = $wpdb->get_var(
		"SELECT p.ID FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
		 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_type'
		 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = 'bundle'
		 WHERE p.post_type = 'product' AND p.post_status <> 'auto-draft'
		 LIMIT 1"
	);
	return ! empty( $found );
}

/**
 * Upgrade step, run on load (an update never runs activation). The first load
 * of this version sets the choice once: a shop whose stored version is older
 * (or that stored none, as every version before this one) and that already
 * has bundles keeps the list it has today and is told about the new way once;
 * a new install starts on 'ready'. A choice already stored is never touched.
 */
function bundle_boss_upgrade_after_add_default(): void {
	$stored = (string) get_option( 'bundle_boss_version', '' );
	if ( false === get_option( BUNDLE_BOSS_AFTER_ADD_OPTION, false ) ) {
		$older = '' === $stored || version_compare( $stored, BUNDLE_BOSS_VERSION, '<' );
		if ( $older && bundle_boss_has_bundle_data() ) {
			update_option( BUNDLE_BOSS_AFTER_ADD_OPTION, 'list' );
			update_option( 'bundle_boss_after_add_notice', 1, false );
		} else {
			update_option( BUNDLE_BOSS_AFTER_ADD_OPTION, 'ready' );
		}
	}
	if ( BUNDLE_BOSS_VERSION !== $stored ) {
		update_option( 'bundle_boss_version', BUNDLE_BOSS_VERSION );
	}
}

// -----------------------------------------------------------------
// The one-time notice for a shop left on the list after the update.
// -----------------------------------------------------------------

/** Whether the current admin still has the notice to see. */
function bundle_boss_after_add_notice_due(): bool {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return false;
	}
	if ( 'list' !== bundle_boss_after_add_mode() || ! get_option( 'bundle_boss_after_add_notice' ) ) {
		return false;
	}
	return ! get_user_meta( get_current_user_id(), 'bundle_boss_after_add_notice_closed', true );
}

/** The notice card, in the "What's new" card's style. Called by the BundleBoss page. */
function bundle_boss_after_add_notice_card(): void {
	if ( ! bundle_boss_after_add_notice_due() ) {
		// "Not now" without script came back here: its one line, this once.
		if ( isset( $_GET['bb_aa_later'] ) && current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display flag only.
			echo '<p class="bb-wn-later" role="status">' . esc_html( bundle_boss_after_add_later_line() ) . '</p>';
		}
		return;
	}
	$try   = bundle_boss_page_tab_url( 'tools' ) . '#bb-after-add';
	$close = wp_nonce_url( admin_url( 'admin-post.php?action=bundle_boss_after_add_notice_close' ), 'bundle_boss_after_add_notice_close' );
	?>
	<section class="bb-wn bb-wn--note" data-bb-wn aria-labelledby="bb-aa-title">
		<div class="bb-wn-text">
			<p class="bb-wn-eye"><?php echo esc_html_x( 'New', 'a tag on a feature new in this release', 'bundle-boss' ); ?></p>
			<h2 id="bb-aa-title"><?php esc_html_e( 'Bundle pages can work like any product', 'bundle-boss' ); ?></h2>
			<p class="bb-wn-where"><?php esc_html_e( 'A quantity box, the same button after adding, and no reload. Your bundle pages stay as they are until you choose it.', 'bundle-boss' ); ?></p>
			<div class="bb-wn-btns">
				<a class="bb-wn-btn is-cta" href="<?php echo esc_url( $try ); ?>"><?php esc_html_e( 'Try it', 'bundle-boss' ); ?></a>
				<a class="bb-wn-btn bb-wn-close" href="<?php echo esc_url( $close ); ?>" data-bb-later="<?php echo esc_attr( bundle_boss_after_add_later_line() ); ?>"><?php esc_html_e( 'Not now', 'bundle-boss' ); ?></a>
			</div>
		</div>
	</section>
	<?php
}

/**
 * The notice and the "What's new" card tell the same news. An admin who has
 * answered the notice (Not now, or a choice saved) is not told it again by
 * the card once the notice has gone.
 */
function bundle_boss_after_add_news_heard(): void {
	if ( defined( 'BUNDLE_BOSS_WHATS_NEW' ) ) {
		update_user_meta( get_current_user_id(), 'bundle_boss_whats_new_closed', BUNDLE_BOSS_WHATS_NEW );
	}
}

// "Not now" closes the notice for this admin. The page's script sends it in
// the background (bb_js=1); without script the link reloads the page.
add_action( 'admin_post_bundle_boss_after_add_notice_close', 'bundle_boss_after_add_notice_close' );

function bundle_boss_after_add_notice_close(): void {
	check_admin_referer( 'bundle_boss_after_add_notice_close' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'bundle-boss' ), 403 );
	}
	update_user_meta( get_current_user_id(), 'bundle_boss_after_add_notice_closed', 1 );
	bundle_boss_after_add_news_heard();
	if ( isset( $_GET['bb_js'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified above.
		wp_send_json_success();
	}
	// Back where it was closed, with the one line that says where the choice lives.
	wp_safe_redirect( add_query_arg( 'bb_aa_later', '1', wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=bundle-boss' ) ) );
	exit;
}

/** What "Not now" leaves behind, once: where the choice can be made later. */
function bundle_boss_after_add_later_line(): string {
	return __( 'Change it any time in Tools > Appearance.', 'bundle-boss' );
}

// -----------------------------------------------------------------
// One cart line for identical bundles.
// -----------------------------------------------------------------

/**
 * Whether a bundle line must keep a cart line of its own: anything the
 * shopper typed or uploaded, gift details, or a fee taken once per line.
 * Merging such a line would put one child's name on two shirts, or take a
 * setup fee once where two lines take it twice, changing the total.
 *
 * @param array $bb The line's bundle_boss data.
 */
function bundle_boss_line_keeps_own_line( array $bb ): bool {
	$keep = ! empty( $bb['gift'] ) || ! empty( $bb['order_addons'] ) || bundle_boss_payload_has_own_line_data( (array) ( $bb['selections'] ?? array() ) );
	/**
	 * Whether a bundle cart line keeps its own line instead of merging with an
	 * identical one.
	 *
	 * @param bool  $keep True for typed text, uploads, gift details and once-per-line fees.
	 * @param array $bb   The line's bundle_boss data.
	 */
	return (bool) apply_filters( 'bundle_boss_line_keeps_own_line', $keep, $bb );
}

/** Walk a selections tree for typed answers, uploads and once-per-line fees. */
function bundle_boss_payload_has_own_line_data( array $tree ): bool {
	foreach ( $tree as $key => $value ) {
		if ( 'addons' === $key && ! empty( $value ) ) {
			return true; // typed text and uploads (personalisation).
		}
		if ( in_array( $key, array( 'once', 'extra_once', 'url', 'file', 'upload', 'uploads' ), true ) && ! empty( $value ) ) {
			return true;
		}
		if ( is_array( $value ) && bundle_boss_payload_has_own_line_data( $value ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Cart-line identity. Two adds of the same bundle with the same picks share
 * one line and its quantity adds up, as WooCommerce does for any product: the
 * per-add id is left off so WooCommerce's own key matches. A line that must
 * keep its own (see above) gets a fresh id. Runs after every module has put
 * its data on the line (gift, order personalisation, offers).
 */
function bundle_boss_cart_line_identity( $data ) {
	if ( ! is_array( $data ) || empty( $data['bundle_boss'] ) || ! is_array( $data['bundle_boss'] ) ) {
		return $data;
	}
	$bundle = wc_get_product( (int) ( $data['bundle_boss']['bundle_id'] ?? 0 ) );
	if ( ! $bundle || bundle_boss_line_keeps_own_line( $data['bundle_boss'] ) ) {
		$data['bundle_boss']['unique'] = wp_generate_uuid4();
	} else {
		unset( $data['bundle_boss']['unique'] ); // authoritative: callers may have set one
	}
	return $data;
}
add_filter( 'woocommerce_add_cart_item_data', 'bundle_boss_cart_line_identity', 900 );

/** How many of this cart line there are, for an edit page: 1 when the key is unknown. */
function bundle_boss_edit_line_qty( string $key ): int {
	if ( '' === $key || ! function_exists( 'WC' ) || ! WC()->cart ) {
		return 1;
	}
	$item = WC()->cart->get_cart_item( $key );
	return max( 1, (int) ( $item['quantity'] ?? 1 ) );
}

/**
 * The cart's word after an edit is saved: "Bundle updated." Where the changed
 * bundle now matches a line already in the cart, WooCommerce makes the two
 * one line, and the line the shopper edited seemed to vanish; the notice
 * says where it went: "Bundle updated and joined the matching one in your
 * cart (5 in all)."
 *
 * @param WC_Product $product The bundle.
 * @param string     $key     The cart key the add returned.
 * @param int        $qty     How many the edit saved.
 */
function bundle_boss_edit_saved_notice( $product, string $key, int $qty ): void {
	if ( ! function_exists( 'wc_add_notice' ) || ! WC()->cart ) {
		return;
	}
	$noun = bundle_boss_bundle_noun( $product );
	$noun = mb_strtoupper( mb_substr( $noun, 0, 1 ) ) . mb_substr( $noun, 1 );
	$line = '' !== $key ? WC()->cart->get_cart_item( $key ) : array();
	$now  = (int) ( $line['quantity'] ?? 0 );
	if ( $now > $qty ) {
		wc_add_notice(
			esc_html(
				sprintf(
					/* translators: 1: the shop's word for one bundle, capitalised (Bundle, Box, Kit), 2: how many of it the cart line now holds. */
					_n( '%1$s updated and joined the matching one in your cart (%2$d in all).', '%1$s updated and joined the matching one in your cart (%2$d in all).', $now, 'bundle-boss' ),
					$noun,
					$now
				)
			),
			'success'
		);
		return;
	}
	wc_add_notice(
		esc_html(
			sprintf(
				/* translators: %s: the shop's word for one bundle, capitalised (Bundle, Box, Kit). */
				__( '%s updated.', 'bundle-boss' ),
				$noun
			)
		),
		'success'
	);
}

/** "1 bundle in your cart": the count line, in the shop's own word. */
function bundle_boss_in_cart_line( int $count, $product = null ): string {
	return sprintf(
		/* translators: 1: how many of this bundle are in the cart, 2: the shop's word for it (bundle, box, kit), singular or plural to match. */
		_n( '%1$d %2$s in your cart', '%1$d %2$s in your cart', $count, 'bundle-boss' ),
		$count,
		bundle_boss_bundle_noun( $product, 1 !== $count )
	);
}
