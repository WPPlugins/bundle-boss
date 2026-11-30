<?php
/**
 * Bundle Boss: the "Bought together" tab on the BundleBoss page (free).
 *
 * The shop-wide side of frequently bought together: one switch for the block,
 * how many rows it shows, and the fixed promise that nothing starts ticked.
 * Each product's own picks live on the product (its BundleBoss tab, or a
 * bundle's Promotions). Pro adds its cards (the cart row and category rules)
 * through the hooks below; the free build draws none of them.
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'bundle_boss_fbt_settings' ) ) {
	return; // bought together is switched off in code
}

add_filter( 'bundle_boss_page_tabs', 'bundle_boss_fbt_page_tab', 20 );

function bundle_boss_fbt_page_tab( array $tabs ): array {
	$tabs['fbt'] = __( 'Bought together', 'bundle-boss' );
	return $tabs;
}

add_action( 'admin_post_bundle_boss_save_fbt', 'bundle_boss_handle_save_fbt' );

function bundle_boss_handle_save_fbt() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'bundle-boss' ) );
	}
	check_admin_referer( 'bundle_boss_save_fbt', 'bb_fbt_nonce' );
	$s        = bundle_boss_fbt_settings();
	$s['on']  = empty( $_POST['fbt_on'] ) ? 'no' : 'yes';
	$s['max'] = max( 1, min( 4, absint( $_POST['fbt_max'] ?? 3 ) ) );
	/**
	 * The settings about to be saved; Pro reads its own posted fields here.
	 * The nonce has been checked.
	 *
	 * @param array $s The settings.
	 */
	$s = (array) apply_filters( 'bundle_boss_fbt_settings_save', $s );
	update_option( BUNDLE_BOSS_FBT_SETTINGS, $s );
	set_transient( 'bundle_boss_settings_saved_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
	wp_safe_redirect( bundle_boss_page_tab_url( 'fbt' ) );
	exit;
}

add_action( 'bundle_boss_page_tab_fbt', 'bundle_boss_render_fbt_tab' );

function bundle_boss_render_fbt_tab() {
	$s   = bundle_boss_fbt_settings();
	$on  = 'yes' === $s['on'];
	$max = (int) $s['max'];
	?>
	<form method="post" class="bb-tools-settings bb-fbt-settings" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="bundle_boss_save_fbt">
		<?php wp_nonce_field( 'bundle_boss_save_fbt', 'bb_fbt_nonce' ); ?>

		<div class="bb-qrow bb-qrow--page<?php echo $on ? ' is-on' : ''; ?>">
			<span class="bb-qrow-icon" aria-hidden="true">🤝</span>
			<span class="bb-qrow-body">
				<label class="bb-qrow-name" for="bb-fbt-on"><?php esc_html_e( 'Frequently bought together', 'bundle-boss' ); ?></label>
				<span class="bb-qrow-desc"><?php esc_html_e( 'In a box under Add to cart on simple and variable pages, above the Total on bundle pages. Each product sets its own picks in its BundleBoss tab.', 'bundle-boss' ); ?></span>
			</span>
			<span class="bb-qrow-actions">
				<span class="bb-sw-shell"><input type="checkbox" id="bb-fbt-on" name="fbt_on" value="1" <?php checked( $on ); ?>></span>
				<span class="bb-sw-lab" data-on="<?php esc_attr_e( 'On', 'bundle-boss' ); ?>" data-off="<?php esc_attr_e( 'Off', 'bundle-boss' ); ?>"><?php echo $on ? esc_html__( 'On', 'bundle-boss' ) : esc_html__( 'Off', 'bundle-boss' ); ?></span>
			</span>
		</div>

		<?php
		/**
		 * More switches under the block's own (Pro: the cart row).
		 *
		 * @param array $s The settings.
		 */
		do_action( 'bundle_boss_fbt_settings_rows', $s );

		/**
		 * More cards on the tab (Pro: category rules).
		 *
		 * @param array $s The settings.
		 */
		do_action( 'bundle_boss_fbt_settings_cards', $s );
		?>

		<section class="bb-toolcard bb-fbt-rows">
			<div class="bb-toolcard-body">
				<div class="bb-setrow">
					<label for="bb-fbt-max"><?php esc_html_e( 'Most shown', 'bundle-boss' ); ?></label>
					<select id="bb-fbt-max" name="fbt_max">
						<?php for ( $i = 1; $i <= 4; $i++ ) : ?>
							<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( $max, $i ); ?>><?php echo esc_html( (string) $i ); ?></option>
						<?php endfor; ?>
					</select>
				</div>
				<div class="bb-setrow">
					<span><?php esc_html_e( 'Extras start', 'bundle-boss' ); ?></span>
					<span class="bb-setrow-v"><?php esc_html_e( 'Unticked, always', 'bundle-boss' ); ?></span>
				</div>
			</div>
		</section>

		<div class="bb-savebar">
			<span class="bb-savebar-note" aria-live="polite" data-dirty="<?php esc_attr_e( 'You have unsaved changes', 'bundle-boss' ); ?>"></span>
			<button type="submit" class="button bb-cta"><?php esc_html_e( 'Save changes', 'bundle-boss' ); ?></button>
		</div>
	</form>
	<?php
}
