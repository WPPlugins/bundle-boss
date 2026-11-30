<?php
/**
 * The "What's new" card at the top of the BundleBoss page: what this release
 * brings in a line or two of words and one button to the setting. Shown on
 * this page only, to each admin until they close it with ×;
 * closing is kept per user and per release. While the After adding notice
 * waits (includes/after-add.php), the page shows that instead: one new card
 * at a time.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/** The release the card is about, which keys its closing. A later release with news changes this. */
const BUNDLE_BOSS_WHATS_NEW = '6.8.0';

/** Whether the current admin still has the card to see. */
function bundle_boss_whats_new_due(): bool {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return false;
	}
	$due = BUNDLE_BOSS_WHATS_NEW !== get_user_meta( get_current_user_id(), 'bundle_boss_whats_new_closed', true );
	/**
	 * Whether to show the "What's new" card on the BundleBoss page.
	 *
	 * @param bool $due True until the current admin closes it.
	 */
	return (bool) apply_filters( 'bundle_boss_show_whats_new', $due );
}

/** The card. Called by the BundleBoss page under its tabs. */
function bundle_boss_whats_new_card(): void {
	if ( ! bundle_boss_whats_new_due() ) {
		return;
	}
	// Free gifts by spend are Pro: only a Pro shop hears about their new place.
	$pro = function_exists( 'bundle_boss_is_pro' ) && bundle_boss_is_pro();
	// The card's one action: Try it lands on the After adding setting, which
	// flashes (js/whats-new.js). Words only, no videos.
	$try   = bundle_boss_page_tab_url( 'tools' ) . '#bb-after-add';
	$close = wp_nonce_url( admin_url( 'admin-post.php?action=bundle_boss_whats_new_close' ), 'bundle_boss_whats_new_close' );
	?>
	<section class="bb-wn bb-wn--note" data-bb-wn aria-labelledby="bb-wn-title">
		<a class="bb-wn-x" href="<?php echo esc_url( $close ); ?>" aria-label="<?php esc_attr_e( 'Dismiss', 'bundle-boss' ); ?>">&times;</a>
		<div class="bb-wn-text">
			<?php
			// No version here: the card outlives its release (6.7.0 still
			// showed "New in 6.6.0"), and its news is new to anyone who has
			// not closed it. The release it is about only keys the closing.
			?>
			<p class="bb-wn-eye"><?php esc_html_e( 'What\'s new', 'bundle-boss' ); ?></p>
			<h2 id="bb-wn-title"><?php esc_html_e( 'Add to cart like any product', 'bundle-boss' ); ?></h2>
			<p class="bb-wn-where"><?php esc_html_e( 'A quantity box, and the same button after adding. Choose it in Tools > Appearance.', 'bundle-boss' ); ?></p>
			<?php if ( $pro ) : ?>
				<p class="bb-wn-where"><?php esc_html_e( 'Free gifts by spend now show at the top of the cart.', 'bundle-boss' ); ?></p>
			<?php endif; ?>
			<div class="bb-wn-btns">
				<a class="bb-wn-btn is-cta" href="<?php echo esc_url( $try ); ?>"><?php esc_html_e( 'Try it', 'bundle-boss' ); ?></a>
			</div>
		</div>
	</section>
	<?php
}

// × closes the card for this admin. The page's script sends it in the
// background (bb_js=1); without script the link reloads the page without it.
add_action( 'admin_post_bundle_boss_whats_new_close', 'bundle_boss_whats_new_close' );

function bundle_boss_whats_new_close(): void {
	check_admin_referer( 'bundle_boss_whats_new_close' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'bundle-boss' ), 403 );
	}
	update_user_meta( get_current_user_id(), 'bundle_boss_whats_new_closed', BUNDLE_BOSS_WHATS_NEW );
	if ( isset( $_GET['bb_js'] ) ) {
		wp_send_json_success();
	}
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=bundle-boss' ) );
	exit;
}
