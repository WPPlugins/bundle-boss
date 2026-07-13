<?php
/**
 * BundleBoss tools page — WooCommerce → BundleBoss.
 * Export, import (with a per-bundle resolution report), and the
 * delete-data-on-uninstall setting.
 */

defined( 'ABSPATH' ) || exit;

const BUNDLE_BOSS_UNINSTALL_OPTION = 'bundle_boss_delete_on_uninstall';

add_action( 'admin_menu', 'bundle_boss_register_tools_page', 60 );

function bundle_boss_register_tools_page() {
	add_submenu_page(
		'woocommerce',
		__( 'BundleBoss', 'bundle-boss' ),
		__( 'BundleBoss', 'bundle-boss' ),
		'manage_woocommerce',
		'bundle-boss-tools',
		'bundle_boss_render_tools_page'
	);
}

// -----------------------------------------------------------------
// Export download
// -----------------------------------------------------------------

add_action( 'admin_post_bundle_boss_export', 'bundle_boss_handle_export' );

function bundle_boss_handle_export() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'bundle-boss' ) );
	}
	check_admin_referer( 'bundle_boss_export' );

	$doc      = bundle_boss_export_all();
	$filename = sprintf( 'bundle-boss-export-%s.json', gmdate( 'Y-m-d' ) );

	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=' . $filename );
	// JSON_PRESERVE_ZERO_FRACTION keeps whole-number floats (10.0) as floats
	// so a round trip is byte-faithful, not just semantically equal.
	echo wp_json_encode( $doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION );
	exit;
}

// -----------------------------------------------------------------
// Import upload
// -----------------------------------------------------------------

add_action( 'admin_post_bundle_boss_import', 'bundle_boss_handle_import' );

function bundle_boss_handle_import() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'bundle-boss' ) );
	}
	check_admin_referer( 'bundle_boss_import' );

	$result = null;
	$tmp_name = isset( $_FILES['bundle_boss_file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['bundle_boss_file']['tmp_name'] ) ) : '';
	if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
		$result = array(
			'ok'      => false,
			'message' => __( 'No file uploaded.', 'bundle-boss' ),
		);
	} else {
		// Read the verified upload through WP_Filesystem; the bytes are
		// validated as JSON on the next line.
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		global $wp_filesystem;
		WP_Filesystem();
		$raw    = $wp_filesystem ? $wp_filesystem->get_contents( $tmp_name ) : false;
		$doc    = json_decode( (string) $raw, true );
		$result = is_array( $doc )
			? bundle_boss_import( $doc )
			: array(
				'ok'      => false,
				'message' => __( 'The file is not valid JSON.', 'bundle-boss' ),
			);
	}

	set_transient( 'bundle_boss_import_result_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=bundle-boss-tools' ) );
	exit;
}

// -----------------------------------------------------------------
// Settings save (uninstall behaviour)
// -----------------------------------------------------------------

add_action( 'admin_post_bundle_boss_save_settings', 'bundle_boss_handle_save_settings' );

function bundle_boss_handle_save_settings() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'bundle-boss' ) );
	}
	check_admin_referer( 'bundle_boss_save_settings' );

	update_option( BUNDLE_BOSS_UNINSTALL_OPTION, empty( $_POST['delete_on_uninstall'] ) ? 'no' : 'yes' );

	set_transient( 'bundle_boss_settings_saved_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=bundle-boss-tools' ) );
	exit;
}

add_action( 'admin_post_bundle_boss_save_appearance', 'bundle_boss_handle_save_appearance' );

function bundle_boss_handle_save_appearance() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'bundle-boss' ) );
	}
	check_admin_referer( 'bundle_boss_save_appearance' );

	$colour = isset( $_POST['brand_colour'] ) ? sanitize_hex_color( wp_unslash( $_POST['brand_colour'] ) ) : '';
	if ( $colour ) {
		update_option( 'bundle_boss_brand_colour', $colour );
	} else {
		delete_option( 'bundle_boss_brand_colour' );
	}

	// The shopper-facing bundle word ("box", "kit", "hamper"…), singular and
	// plural. Empty = automatic (box for build-a-box bundles, bundle otherwise).
	foreach ( array( 'bb_noun_singular' => 'bundle_boss_noun_singular', 'bb_noun_plural' => 'bundle_boss_noun_plural' ) as $bb_field => $bb_option ) {
		$bb_word = isset( $_POST[ $bb_field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $bb_field ] ) ) : '';
		$bb_word = mb_substr( trim( $bb_word ), 0, 30 );
		if ( '' !== $bb_word ) {
			update_option( $bb_option, $bb_word );
		} else {
			delete_option( $bb_option );
		}
	}

	set_transient( 'bundle_boss_settings_saved_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=bundle-boss-tools' ) );
	exit;
}

// The brand-colour field uses WordPress's own colour picker.
add_action( 'admin_enqueue_scripts', 'bundle_boss_tools_assets' );

function bundle_boss_tools_assets(): void {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || false === strpos( (string) $screen->id, 'bundle-boss-tools' ) ) {
		return;
	}
	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_script( 'wp-color-picker' );
	wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){$(".bb-colour-field").wpColorPicker();});' );
}

// -----------------------------------------------------------------
// Page
// -----------------------------------------------------------------

function bundle_boss_render_tools_page() {
	// One-shot notices ride user-scoped transients set by the nonce-verified
	// handlers above, so this page reads no request parameters at all.
	$import_result = get_transient( 'bundle_boss_import_result_' . get_current_user_id() );
	if ( false !== $import_result ) {
		delete_transient( 'bundle_boss_import_result_' . get_current_user_id() );
	} else {
		$import_result = null;
	}
	$settings_saved = (bool) get_transient( 'bundle_boss_settings_saved_' . get_current_user_id() );
	if ( $settings_saved ) {
		delete_transient( 'bundle_boss_settings_saved_' . get_current_user_id() );
	}
	$delete_on_uninstall = 'yes' === get_option( BUNDLE_BOSS_UNINSTALL_OPTION, 'no' );
	$bundle_count        = count(
		wc_get_products(
			array(
				'type'   => 'bundle',
				'status' => array( 'publish', 'draft', 'private' ),
				'limit'  => -1,
				'return' => 'ids',
			)
		)
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'BundleBoss', 'bundle-boss' ); ?></h1>

		<?php if ( $settings_saved ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'bundle-boss' ); ?></p></div>
		<?php endif; ?>

		<?php if ( $import_result ) : ?>
			<?php if ( empty( $import_result['ok'] ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $import_result['message'] ?? __( 'Import failed.', 'bundle-boss' ) ); ?></p></div>
			<?php else : ?>
				<div class="notice notice-success"><p>
					<?php
					$created = count( array_filter( $import_result['bundles'], fn( $b ) => 'created' === $b['result'] ) );
					$updated = count( array_filter( $import_result['bundles'], fn( $b ) => 'updated' === $b['result'] ) );
					printf(
						/* translators: 1: created count, 2: updated count */
						esc_html__( 'Import finished: %1$d bundle(s) created, %2$d updated.', 'bundle-boss' ),
						(int) $created,
						(int) $updated
					);
					?>
				</p></div>
				<?php foreach ( $import_result['bundles'] as $report ) : ?>
					<?php if ( ! empty( $report['notes'] ) ) : ?>
					<div class="notice notice-warning"><p>
						<strong><?php echo esc_html( $report['name'] ); ?>:</strong><br>
						<?php echo wp_kses_post( implode( '<br>', array_map( 'esc_html', $report['notes'] ) ) ); ?>
					</p></div>
					<?php endif; ?>
				<?php endforeach; ?>
			<?php endif; ?>
		<?php endif; ?>

		<?php
		// Upgrade prompt for free-build users only. The wp.org build strips Freemius,
		// so the free build has no in-plugin path to Pro; this gives one. Shown only
		// on this (the plugin's own) settings page, never site-wide, per wp.org
		// guideline 11. Hidden once Pro is active.
		if ( ! function_exists( 'bundle_boss_is_pro' ) || ! bundle_boss_is_pro() ) :
			$bb_pricing_url = apply_filters(
				'bundle_boss_pricing_url',
				'https://getbundleboss.com/pricing/?utm_source=plugin&utm_medium=tools-page&utm_campaign=upgrade'
			);
			?>
			<div class="bundle-boss-pro-cta" style="border:1px solid #c3c4c7;border-left:4px solid #2271b1;border-radius:4px;background:#fff;padding:16px 20px;margin:16px 0 24px;max-width:760px;">
				<h2 style="margin-top:0;"><?php esc_html_e( 'Upgrade to BundleBoss Pro', 'bundle-boss' ); ?></h2>
				<p style="margin:0 0 8px;"><?php esc_html_e( 'You are on the free version. Pro adds the power features:', 'bundle-boss' ); ?></p>
				<ul style="margin:0 0 14px;padding-left:18px;list-style:disc;color:#3c434a;">
					<li><?php esc_html_e( 'Step-by-step Configurator and build-a-box (mix & match)', 'bundle-boss' ); ?></li>
					<li><?php esc_html_e( 'Choice slots with compatibility rules', 'bundle-boss' ); ?></li>
					<li><?php esc_html_e( 'Per-item personalisation and file uploads', 'bundle-boss' ); ?></li>
					<li><?php esc_html_e( 'The variation quantity grid (size runs)', 'bundle-boss' ); ?></li>
					<li><?php esc_html_e( 'Frequently bought together, Buy X Get Y, and gift mode', 'bundle-boss' ); ?></li>
				</ul>
				<a href="<?php echo esc_url( $bb_pricing_url ); ?>" target="_blank" rel="noopener" class="button button-primary">
					<?php esc_html_e( 'See Pro plans', 'bundle-boss' ); ?>
				</a>
			</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Export', 'bundle-boss' ); ?></h2>
		<p>
			<?php
			printf(
				/* translators: %d: bundle count */
				esc_html( _n( 'Download all %d bundle as a portable JSON file: items, choice pools, rules, pricing and promotions. Use it as a backup, or to move bundles to another site.', 'Download all %d bundles as a portable JSON file: items, choice pools, rules, pricing and promotions. Use it as a backup, or to move bundles to another site.', $bundle_count, 'bundle-boss' ) ),
				(int) $bundle_count
			);
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bundle_boss_export">
			<?php wp_nonce_field( 'bundle_boss_export' ); ?>
			<?php submit_button( __( 'Download export', 'bundle-boss' ), 'secondary', 'submit', false ); ?>
		</form>

		<hr style="margin:24px 0;">

		<h2><?php esc_html_e( 'Import', 'bundle-boss' ); ?></h2>
		<p><?php esc_html_e( 'Upload a BundleBoss export. Bundles are matched by slug: existing ones are updated, new ones are created as drafts of their exported status. Products are matched by SKU, then slug. Images are re-linked when the same file exists in this media library (always true when restoring on the same site); they are never downloaded. Anything that cannot be found on this site is reported below, never guessed.', 'bundle-boss' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="bundle_boss_import">
			<?php wp_nonce_field( 'bundle_boss_import' ); ?>
			<input type="file" name="bundle_boss_file" accept=".json,application/json" required>
			<?php submit_button( __( 'Import', 'bundle-boss' ), 'primary', 'submit', false ); ?>
		</form>

		<?php
		// Modules add their own tool sections (Builder: competitor migration).
		do_action( 'bundle_boss_tools_sections' );
		?>

		<hr style="margin:24px 0;">

		<h2><?php esc_html_e( 'Appearance', 'bundle-boss' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bundle_boss_save_appearance">
			<?php wp_nonce_field( 'bundle_boss_save_appearance' ); ?>
			<p>
				<label for="bb-brand-colour"><strong><?php esc_html_e( 'Brand colour', 'bundle-boss' ); ?></strong></label><br>
				<input type="text" id="bb-brand-colour" class="bb-colour-field" name="brand_colour" value="<?php echo esc_attr( get_option( 'bundle_boss_brand_colour', '' ) ); ?>">
			</p>
			<p class="description">
				<?php esc_html_e( 'The accent colour used across the bundle builder (buttons, highlights and links), so it matches your shop. Leave it empty for the default, which is built to sit cleanly on any theme. Use the Clear button to go back to it at any time.', 'bundle-boss' ); ?>
			</p>
			<p>
				<label for="bb-noun-singular"><strong><?php esc_html_e( 'Bundle word', 'bundle-boss' ); ?></strong></label><br>
				<input type="text" id="bb-noun-singular" name="bb_noun_singular" maxlength="30" placeholder="<?php esc_attr_e( 'box', 'bundle-boss' ); ?>" value="<?php echo esc_attr( get_option( 'bundle_boss_noun_singular', '' ) ); ?>">
				<input type="text" id="bb-noun-plural" name="bb_noun_plural" maxlength="30" placeholder="<?php esc_attr_e( 'boxes', 'bundle-boss' ); ?>" value="<?php echo esc_attr( get_option( 'bundle_boss_noun_plural', '' ) ); ?>" aria-label="<?php esc_attr_e( 'Bundle word, plural', 'bundle-boss' ); ?>">
			</p>
			<p class="description">
				<?php esc_html_e( 'What your shoppers call one of these, singular then plural: "box", "kit", "hamper", "case". It shapes the storefront wording: "Add another box", "2+ boxes: 10% off", "3 boxes in your basket". Leave empty for automatic: "box" for build-a-box bundles, "bundle" for everything else.', 'bundle-boss' ); ?>
			</p>
			<?php submit_button( __( 'Save appearance', 'bundle-boss' ) ); ?>
		</form>

		<hr style="margin:24px 0;">

		<h2><?php esc_html_e( 'Data', 'bundle-boss' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bundle_boss_save_settings">
			<?php wp_nonce_field( 'bundle_boss_save_settings' ); ?>
			<label>
				<input type="checkbox" name="delete_on_uninstall" value="1" <?php checked( $delete_on_uninstall ); ?>>
				<?php esc_html_e( 'Delete all BundleBoss data when the plugin is uninstalled', 'bundle-boss' ); ?>
			</label>
			<p class="description">
				<?php esc_html_e( 'Off by default. Deactivating or uninstalling normally keeps every bundle safe. Turn this on only if you want uninstalling to permanently remove all bundle products, their configuration and plugin settings. Download an export first.', 'bundle-boss' ); ?>
			</p>
			<?php submit_button( __( 'Save settings', 'bundle-boss' ) ); ?>
		</form>
	</div>
	<?php
}
