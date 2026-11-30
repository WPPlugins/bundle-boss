<?php
/**
 * BundleBoss tools page — WooCommerce → BundleBoss.
 * Export, import (with a per-bundle resolution report), and the
 * delete-data-on-uninstall setting.
 */

defined( 'ABSPATH' ) || exit;

const BUNDLE_BOSS_UNINSTALL_OPTION = 'bundle_boss_delete_on_uninstall';

/**
 * The BundleBoss page's tabs, in order, slug => label. The first is where the
 * page opens. A feature adds its own tab with the 'bundle_boss_page_tabs'
 * filter and draws it on the 'bundle_boss_page_tab_{slug}' action; Tools is
 * drawn here.
 *
 * @return array<string,string>
 */
function bundle_boss_page_tabs(): array {
	$tabs = (array) apply_filters( 'bundle_boss_page_tabs', array() );
	$tabs['tools'] = __( 'Tools', 'bundle-boss' );
	return $tabs;
}

/** The tab being shown: the one asked for, else the first. */
function bundle_boss_page_tab(): string {
	$tabs = bundle_boss_page_tabs();
	$ask  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
	return isset( $tabs[ $ask ] ) ? $ask : (string) array_key_first( $tabs );
}

/** A link to one of the page's tabs. */
function bundle_boss_page_tab_url( string $tab ): string {
	return add_query_arg( 'tab', $tab, admin_url( 'admin.php?page=bundle-boss' ) );
}

// The page now lives at the TOP-LEVEL BundleBoss menu (admin-menu.php renders
// it at slug 'bundle-boss'); the old WooCommerce submenu slug redirects so
// bookmarks and the Freemius return URLs keep working.
add_action( 'admin_init', 'bundle_boss_tools_legacy_redirect' );

function bundle_boss_tools_legacy_redirect(): void {
	if ( is_admin() && isset( $_GET['page'] ) && 'bundle-boss-tools' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		wp_safe_redirect( admin_url( 'admin.php?page=bundle-boss' ) );
		exit;
	}
}

// -----------------------------------------------------------------
// Export download
// -----------------------------------------------------------------

add_action( 'admin_post_bundle_boss_export', 'bundle_boss_handle_export' );

function bundle_boss_handle_export() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'bundle-boss' ) );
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
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'bundle-boss' ) );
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
	wp_safe_redirect( admin_url( 'admin.php?page=bundle-boss' ) );
	exit;
}

// -----------------------------------------------------------------
// Settings save (uninstall behaviour)
// -----------------------------------------------------------------

add_action( 'admin_post_bundle_boss_save_settings', 'bundle_boss_handle_save_settings' );

function bundle_boss_handle_save_settings() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'bundle-boss' ) );
	}
	check_admin_referer( 'bundle_boss_save_settings' );
	bundle_boss_save_data_fields();
	set_transient( 'bundle_boss_settings_saved_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=bundle-boss' ) );
	exit;
}

/** The Data card: what uninstalling does. Callers verify the nonce. */
function bundle_boss_save_data_fields(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by the caller.
	update_option( BUNDLE_BOSS_UNINSTALL_OPTION, empty( $_POST['delete_on_uninstall'] ) ? 'no' : 'yes' );
}

/*
 * The Tools page's ONE Save. Appearance and Data are one form with one Save
 * bar pinned to the foot of the window; each card keeps its own nonce, and
 * this saves every card whose nonce arrived. The two single-card handlers
 * above and below stay for anything that still posts to them.
 */
add_action( 'admin_post_bundle_boss_save_tools', 'bundle_boss_handle_save_tools' );

function bundle_boss_handle_save_tools() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'bundle-boss' ) );
	}
	$bb_saved = false;
	if ( isset( $_POST['bb_appearance_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bb_appearance_nonce'] ) ), 'bundle_boss_save_appearance' ) ) {
		bundle_boss_save_appearance_fields();
		$bb_saved = true;
	}
	if ( isset( $_POST['bb_data_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bb_data_nonce'] ) ), 'bundle_boss_save_settings' ) ) {
		bundle_boss_save_data_fields();
		$bb_saved = true;
	}
	if ( ! $bb_saved ) {
		wp_die( esc_html__( 'The link you followed has expired.', 'bundle-boss' ) );
	}
	set_transient( 'bundle_boss_settings_saved_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
	wp_safe_redirect( bundle_boss_page_tab_url( 'tools' ) );
	exit;
}

add_action( 'admin_post_bundle_boss_save_appearance', 'bundle_boss_handle_save_appearance' );

function bundle_boss_handle_save_appearance() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'bundle-boss' ) );
	}
	check_admin_referer( 'bundle_boss_save_appearance' );
	bundle_boss_save_appearance_fields();
	set_transient( 'bundle_boss_settings_saved_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=bundle-boss' ) );
	exit;
}

/** The Appearance card: brand colour, bundle word, corner style. Callers verify the nonce. */
function bundle_boss_save_appearance_fields(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by the caller.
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

	// Corner style: how round the builder's boxes and pills are.
	$bb_corner = isset( $_POST['bb_corner_style'] ) ? sanitize_key( wp_unslash( $_POST['bb_corner_style'] ) ) : 'rounded';
	if ( in_array( $bb_corner, array( 'soft', 'square' ), true ) ) {
		update_option( 'bundle_boss_corner_style', $bb_corner );
	} else {
		delete_option( 'bundle_boss_corner_style' ); // 'rounded' is the default, stored as absence.
	}

	// Colours from Qode / VillaTheme swatch plugins: off unless ticked,
	// stored as absence when off so a shop that never saw it reads as before.
	if ( ! empty( $_POST['bb_swatch_plugins'] ) ) {
		update_option( 'bundle_boss_swatch_plugin_colours', 'yes' );
	} else {
		delete_option( 'bundle_boss_swatch_plugin_colours' );
	}

	// Two switches that start ON. An unticked box posts nothing, so each rides
	// with a hidden marker and moves only when its own form sent it: a form
	// that never drew the switch (a test, an older page) must not read as
	// "turned off". Both stored as absence when on, the default.
	if ( isset( $_POST['bb_bundle_label_shown'] ) ) {
		if ( ! empty( $_POST['bb_bundle_label'] ) ) {
			delete_option( 'bundle_boss_hide_bundle_label' );
		} else {
			update_option( 'bundle_boss_hide_bundle_label', 'yes' );
		}
	}
	if ( isset( $_POST['bb_optional_start_shown'] ) ) {
		if ( ! empty( $_POST['bb_optional_start'] ) ) {
			delete_option( 'bundle_boss_optional_start' );
		} else {
			update_option( 'bundle_boss_optional_start', 'out' );
		}
	}

	// After adding to the cart: ready to add again, or list the bundles in
	// the cart. Stored either way: absence means "not chosen yet" to the
	// upgrade step (includes/after-add.php).
	if ( isset( $_POST['bb_after_add'] ) ) {
		$bb_after = sanitize_key( wp_unslash( $_POST['bb_after_add'] ) );
		if ( in_array( $bb_after, bundle_boss_after_add_modes(), true ) ) {
			update_option( BUNDLE_BOSS_AFTER_ADD_OPTION, $bb_after );
			// The shop has made its choice, whichever it is: the one-time
			// notice is spent, so switching back later never brings it back.
			if ( get_option( 'bundle_boss_after_add_notice' ) && function_exists( 'bundle_boss_after_add_news_heard' ) ) {
				bundle_boss_after_add_news_heard();
			}
			delete_option( 'bundle_boss_after_add_notice' );
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing
}

// Page assets: the admin design-system stylesheet (the same file the Option
// sets screen wears) plus WordPress's own colour picker for the brand field.
add_action( 'admin_enqueue_scripts', 'bundle_boss_tools_assets' );

function bundle_boss_tools_assets( string $hook ): void {
	// The Tools page lives at the 'bundle-boss' slug. Its hook suffix is
	// '{parent}_page_bundle-boss' ('bossmage_page_bundle-boss' now it nests under
	// the BossMage family menu, 'toplevel_page_bundle-boss' when it was top-level).
	// Match the suffix so the stylesheet loads wherever the page is parented.
	if ( '_page_bundle-boss' !== substr( (string) $hook, -17 ) ) {
		return;
	}
	wp_enqueue_style(
		'bundle-boss-tools',
		BUNDLE_BOSS_URL . 'css/admin.css',
		array(),
		BUNDLE_BOSS_VERSION . '.' . (string) filemtime( BUNDLE_BOSS_PATH . 'css/admin.css' )
	);
	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_script( 'wp-color-picker' );
	if ( ( function_exists( 'bundle_boss_whats_new_due' ) && bundle_boss_whats_new_due() ) || ( function_exists( 'bundle_boss_after_add_notice_due' ) && bundle_boss_after_add_notice_due() ) ) {
		wp_enqueue_script( 'bundle-boss-whats-new', BUNDLE_BOSS_URL . 'js/whats-new.js', array(), BUNDLE_BOSS_VERSION, true );
	}
	$bb_js = <<<'JS'
jQuery( function ( $ ) {
	// Each tab's one Save bar says when something on it is not saved yet.
	function bbDirty( e ) {
		var form = e && e.target && e.target.closest ? e.target.closest( '.bb-tools-settings' ) : null;
		var bar = form && form.querySelector( '.bb-savebar' );
		var note = bar && bar.querySelector( '.bb-savebar-note' );
		if ( note ) { bar.classList.add( 'is-dirty' ); note.textContent = note.getAttribute( 'data-dirty' ) || ''; }
	}
	document.querySelectorAll( '.bb-tools-settings' ).forEach( function ( form ) {
		form.addEventListener( 'input', bbDirty );
		form.addEventListener( 'change', bbDirty );
		// A switch row says On or Off, and wears its on look, as it flips.
		form.addEventListener( 'change', function ( e ) {
			var box = e.target;
			if ( ! box.matches || ! box.matches( '.bb-sw-shell input[type="checkbox"]' ) ) { return; }
			var row = box.closest( '.bb-qrow' );
			var lab = row && row.querySelector( '.bb-sw-lab' );
			if ( row ) { row.classList.toggle( 'is-on', box.checked ); }
			if ( lab ) { lab.textContent = lab.getAttribute( box.checked ? 'data-on' : 'data-off' ) || lab.textContent; }
		} );
	} );
	// The colour picker sets its field from script, which fires no input event.
	$( '.bb-colour-field' ).each( function () {
		var field = this;
		$( field ).wpColorPicker( { change: function () { bbDirty( { target: field } ); }, clear: function () { bbDirty( { target: field } ); } } );
	} );

	// Tabs switch in place: no reload, no jump. Each link still works without script.
	var tabs = Array.prototype.slice.call( document.querySelectorAll( '.bb-pagetab[data-tab]' ) );
	var crumb = document.querySelector( '.bb-optsets-head .bb-crumb' );
	var first = document.querySelector( '.bb-pagetab.is-current' );
	var home = { tab: first ? first.getAttribute( 'data-tab' ) : '', url: window.location.href };
	function bbShow( tab, focus ) {
		tabs.forEach( function ( t ) {
			var on = t === tab;
			t.classList.toggle( 'is-current', on );
			t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			t.setAttribute( 'tabindex', on ? '0' : '-1' );
			var p = document.getElementById( t.getAttribute( 'aria-controls' ) );
			if ( p ) { p.hidden = ! on; }
		} );
		var pane = document.getElementById( tab.getAttribute( 'aria-controls' ) );
		if ( crumb && pane ) { crumb.textContent = '/ ' + pane.getAttribute( 'data-label' ); }
		var url = tab.getAttribute( 'data-tab' ) === home.tab ? home.url : tab.href;
		if ( window.history && history.replaceState ) { history.replaceState( null, '', url ); }
		if ( focus ) { tab.focus(); }
		// A tab drawn on demand (the Offers list) fetches itself when first shown.
		document.dispatchEvent( new CustomEvent( 'bundle_boss:tab_shown', { detail: { tab: tab.getAttribute( 'data-tab' ) } } ) );
	}
	tabs.forEach( function ( tab, i ) {
		tab.addEventListener( 'click', function ( e ) {
			if ( e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || 0 !== e.button ) { return; }
			if ( ! document.getElementById( tab.getAttribute( 'aria-controls' ) ) ) { return; }
			e.preventDefault();
			bbShow( tab, false );
		} );
		tab.addEventListener( 'keydown', function ( e ) {
			var n = 'ArrowRight' === e.key ? 1 : ( 'ArrowLeft' === e.key ? -1 : 0 );
			if ( 'Home' === e.key ) { n = -i; }
			if ( 'End' === e.key ) { n = tabs.length - 1 - i; }
			if ( ! n ) { return; }
			e.preventDefault();
			bbShow( tabs[ ( i + n + tabs.length ) % tabs.length ], true );
		} );
	} );

	// Bundle word: the live example line rewrites as the merchant types,
	// falling back to the placeholders when the fields are empty.
	var sing = document.getElementById( 'bb-noun-singular' );
	var plur = document.getElementById( 'bb-noun-plural' );
	var pills = document.querySelectorAll( '.bb-expill[data-tpl]' );
	function bbWordExample() {
		var s = ( sing.value.trim() || sing.placeholder );
		var p = ( plur.value.trim() || plur.placeholder );
		pills.forEach( function ( pill ) {
			var word = 'plural' === pill.dataset.word ? p : s.charAt( 0 ).toUpperCase() + s.slice( 1 );
			pill.textContent = pill.dataset.tpl.replace( '%s', word );
		} );
	}
	if ( sing && plur && pills.length ) {
		sing.addEventListener( 'input', bbWordExample );
		plur.addEventListener( 'input', bbWordExample );
		bbWordExample();
	}

	// Data: surface the consequence while the destructive toggle is on.
	var del = document.getElementById( 'bb-del-uninstall' );
	var warn = document.getElementById( 'bb-datawarn' );
	if ( del && warn ) {
		del.addEventListener( 'change', function () {
			warn.classList.toggle( 'is-on', del.checked );
		} );
	}
} );
JS;
	wp_add_inline_script( 'wp-color-picker', $bb_js );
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
	$bb_edition = ( function_exists( 'bundle_boss_is_pro' ) && bundle_boss_is_pro() )
		? __( 'Pro', 'bundle-boss' )
		: __( 'Free', 'bundle-boss' );
	$bb_tabs = bundle_boss_page_tabs();
	$bb_tab  = bundle_boss_page_tab();
	/**
	 * The tabs new in this release: a small New on the tab. Emptied once they
	 * have settled in. The release's news itself is the "What's new" card.
	 *
	 * @param string[] $slugs Tab slugs.
	 */
	$bb_new = (array) apply_filters( 'bundle_boss_new_tabs', array( 'offers', 'fbt' ) );
	?>
	<div class="wrap bb-tools">
		<h1 class="screen-reader-text"><?php esc_html_e( 'BundleBoss Tools', 'bundle-boss' ); ?></h1>

		<div class="bb-optsets-head">
			<span class="bb-brandmark"><?php echo bundle_boss_brand_mark(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static safe markup. ?>BundleBoss</span>
			<span class="bb-crumb">/ <?php echo esc_html( $bb_tabs[ $bb_tab ] ); ?></span>
			<span class="bb-head-spacer"></span>
			<span class="bb-ver-pill"><?php echo esc_html( $bb_edition . ' · ' . BUNDLE_BOSS_VERSION ); ?></span>
		</div>
		<?php if ( count( $bb_tabs ) > 1 ) : ?>
			<nav class="bb-pagetabs" role="tablist" aria-label="<?php esc_attr_e( 'BundleBoss', 'bundle-boss' ); ?>">
				<?php foreach ( $bb_tabs as $bb_slug => $bb_label ) : ?>
					<a class="bb-pagetab<?php echo $bb_slug === $bb_tab ? ' is-current' : ''; ?>" role="tab" id="bb-tab-<?php echo esc_attr( $bb_slug ); ?>" aria-controls="bb-pane-<?php echo esc_attr( $bb_slug ); ?>" aria-selected="<?php echo $bb_slug === $bb_tab ? 'true' : 'false'; ?>" tabindex="<?php echo $bb_slug === $bb_tab ? '0' : '-1'; ?>" data-tab="<?php echo esc_attr( $bb_slug ); ?>" href="<?php echo esc_url( bundle_boss_page_tab_url( $bb_slug ) ); ?>"><?php echo esc_html( $bb_label ); ?><?php if ( in_array( $bb_slug, $bb_new, true ) ) : ?> <span class="bb-tab-new"><?php echo esc_html_x( 'New', 'a tag on a feature new in this release', 'bundle-boss' ); ?></span><?php endif; ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>

		<?php
		// One "new" card at a time: while the After adding notice waits, it is
		// the news; the release card comes back once it has gone.
		if ( ! bundle_boss_after_add_notice_due() ) {
			bundle_boss_whats_new_card();
		}
		?>

		<?php bundle_boss_after_add_notice_card(); ?>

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
						/* translators: 1: the created-count phrase (e.g. "3 bundles created"), 2: the updated-count phrase (e.g. "1 updated") */
						esc_html__( 'Import finished: %1$s, %2$s.', 'bundle-boss' ),
						esc_html( sprintf(
							/* translators: %d: how many bundles the import created */
							_n( '%d bundle created', '%d bundles created', $created, 'bundle-boss' ),
							(int) $created
						) ),
						esc_html( sprintf(
							/* translators: %d: how many bundles the import updated */
							_n( '%d updated', '%d updated', $updated, 'bundle-boss' ),
							(int) $updated
						) )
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
		// Every tab is drawn once and switched in place, so moving between
		// them never reloads the page or jumps it to the top.
		foreach ( array_keys( $bb_tabs ) as $bb_slug ) {
			if ( 'tools' === $bb_slug ) {
				continue;
			}
			echo '<div class="bb-tabpane" id="bb-pane-' . esc_attr( $bb_slug ) . '" role="tabpanel" aria-labelledby="bb-tab-' . esc_attr( $bb_slug ) . '" data-label="' . esc_attr( $bb_tabs[ $bb_slug ] ) . '"' . ( $bb_slug === $bb_tab ? '' : ' hidden' ) . '>';
			/**
			 * Draws one of the page's own tabs.
			 */
			do_action( 'bundle_boss_page_tab_' . $bb_slug );
			echo '</div>';
		}
		echo '<div class="bb-tabpane" id="bb-pane-tools" role="tabpanel" aria-labelledby="bb-tab-tools" data-label="' . esc_attr( $bb_tabs['tools'] ) . '"' . ( 'tools' === $bb_tab ? '' : ' hidden' ) . '>';
		// A new store's way to its first bundle (GitHub #95), with the bundle tools: never
		// above the Offers or Bought together tabs, which are not about bundles.
		bundle_boss_firstrun_card();
		echo '<p class="bb-lede">' . esc_html__( 'Back up and move your bundles, and control how they look on your storefront.', 'bundle-boss' ) . '</p>';

		// Upgrade prompt for free-build users only. The wp.org build strips Freemius,
		// so the free build has no in-plugin path to Pro; this gives one. Shown only
		// on this (the plugin's own) settings page, never site-wide, per wp.org
		// guideline 11. Hidden once Pro is active.
		if ( ! function_exists( 'bundle_boss_is_pro' ) || ! bundle_boss_is_pro() ) :
			$bb_pricing_url = apply_filters(
				'bundle_boss_pricing_url',
				'https://bossmage.com/bundleboss/?utm_source=plugin&utm_medium=tools-page&utm_campaign=upgrade#pricing'
			);
			?>
			<div class="bb-toolcard bb-procard bundle-boss-pro-cta">
				<div class="bb-toolcard-body">
					<h2><?php esc_html_e( 'Upgrade to BundleBoss Pro', 'bundle-boss' ); ?></h2>
					<p class="bb-sub"><?php esc_html_e( 'You are on the free version. Pro adds the power features:', 'bundle-boss' ); ?></p>
					<ul>
						<li><?php esc_html_e( 'Step by step and Configurator layouts, and build a box', 'bundle-boss' ); ?></li>
						<li><?php esc_html_e( 'Choice slots with compatibility rules', 'bundle-boss' ); ?></li>
						<li><?php esc_html_e( 'Per-item personalisation and file uploads', 'bundle-boss' ); ?></li>
						<li><?php esc_html_e( 'The variation quantity grid (order by size and colour)', 'bundle-boss' ); ?></li>
						<li><?php esc_html_e( 'Offers across products (3 for 2 on a category, a free gift) and gift mode', 'bundle-boss' ); ?></li>
					</ul>
					<a href="<?php echo esc_url( $bb_pricing_url ); ?>" target="_blank" rel="noopener" class="button button-primary">
						<?php esc_html_e( 'See Pro plans', 'bundle-boss' ); ?>
					</a>
				</div>
			</div>
		<?php endif; ?>

		<div class="bb-tools-row">
			<section class="bb-toolcard">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<div class="bb-toolcard-body">
						<h2><?php esc_html_e( 'Export', 'bundle-boss' ); ?></h2>
						<div class="bb-stat">
							<b><?php echo (int) $bundle_count; ?></b>
							<span><?php echo esc_html( _n( 'bundle on this store', 'bundles on this store', $bundle_count, 'bundle-boss' ) ); ?></span>
						</div>
						<p class="bb-sub"><?php esc_html_e( 'Download them all as one portable JSON file: items, choice pools, rules, pricing and promotions. Use it as a backup, or to move bundles to another site.', 'bundle-boss' ); ?></p>
					</div>
					<div class="bb-toolcard-foot">
						<input type="hidden" name="action" value="bundle_boss_export">
						<?php wp_nonce_field( 'bundle_boss_export' ); ?>
						<?php submit_button( __( 'Download export', 'bundle-boss' ), 'secondary', 'submit', false ); ?>
						<span class="bb-quiet"><?php echo esc_html( sprintf( 'bundle-boss-export-%s.json', gmdate( 'Y-m-d' ) ) ); ?></span>
					</div>
				</form>
			</section>

			<section class="bb-toolcard">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<div class="bb-toolcard-body">
						<h2><?php esc_html_e( 'Import', 'bundle-boss' ); ?></h2>
						<p class="bb-sub"><?php esc_html_e( 'Upload a BundleBoss export. Existing bundles are updated, new ones are created as drafts.', 'bundle-boss' ); ?></p>
						<div class="bb-filerow">
							<input type="file" name="bundle_boss_file" accept=".json,application/json" required>
						</div>
						<details class="bb-fold">
							<summary><?php esc_html_e( 'How matching works', 'bundle-boss' ); ?></summary>
							<p><?php esc_html_e( 'Bundles are matched by slug: existing ones are updated, new ones are created, and each keeps the status it was exported with (published, draft or private). Products are matched by SKU, then slug. Images are re-linked when the same file exists in this media library (always true when restoring on the same site); they are never downloaded. Anything that cannot be found on this site is reported after the import, never guessed.', 'bundle-boss' ); ?></p>
						</details>
					</div>
					<div class="bb-toolcard-foot">
						<input type="hidden" name="action" value="bundle_boss_import">
						<?php wp_nonce_field( 'bundle_boss_import' ); ?>
						<?php submit_button( __( 'Import', 'bundle-boss' ), 'primary', 'submit', false ); ?>
					</div>
				</form>
			</section>
		</div>

		<?php
		// Modules add their own tool sections (Builder: competitor migration).
		do_action( 'bundle_boss_tools_sections' );
		?>

		<?php // Appearance and Data: one form, one Save bar that stays in reach. ?>
		<form method="post" class="bb-tools-settings" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bundle_boss_save_tools">
		<section class="bb-toolcard">
				<?php wp_nonce_field( 'bundle_boss_save_appearance', 'bb_appearance_nonce' ); ?>
				<div class="bb-toolcard-body">
					<h2><?php esc_html_e( 'Appearance', 'bundle-boss' ); ?></h2>
					<p class="bb-sub"><?php esc_html_e( 'How your bundle pages look and speak on the storefront.', 'bundle-boss' ); ?></p>

					<div class="bb-fgroup">
						<div class="bb-flabel">
							<label for="bb-brand-colour"><?php esc_html_e( 'Brand colour', 'bundle-boss' ); ?></label>
							<p class="bb-fdesc"><?php esc_html_e( 'The accent used across the builder: buttons, highlights and links. Leave it empty for the default, which is built to sit cleanly on any theme.', 'bundle-boss' ); ?></p>
						</div>
						<div class="bb-fcontrol">
							<input type="text" id="bb-brand-colour" class="bb-colour-field" name="brand_colour" value="<?php echo esc_attr( get_option( 'bundle_boss_brand_colour', '' ) ); ?>">
						</div>
					</div>

					<div class="bb-fgroup">
						<div class="bb-flabel">
							<label for="bb-noun-singular"><?php esc_html_e( 'Bundle word', 'bundle-boss' ); ?></label>
							<p class="bb-fdesc"><?php esc_html_e( 'What your shoppers call one of these: "box", "kit", "hamper", "case". Leave empty for automatic: "box" for build-a-box bundles, "bundle" for everything else.', 'bundle-boss' ); ?></p>
						</div>
						<div class="bb-fcontrol">
							<div class="bb-wordrow">
								<label><?php esc_html_e( 'Singular', 'bundle-boss' ); ?>
									<input type="text" id="bb-noun-singular" name="bb_noun_singular" maxlength="30" placeholder="<?php esc_attr_e( 'box', 'bundle-boss' ); ?>" value="<?php echo esc_attr( get_option( 'bundle_boss_noun_singular', '' ) ); ?>">
								</label>
								<label><?php esc_html_e( 'Plural', 'bundle-boss' ); ?>
									<input type="text" id="bb-noun-plural" name="bb_noun_plural" maxlength="30" placeholder="<?php esc_attr_e( 'boxes', 'bundle-boss' ); ?>" value="<?php echo esc_attr( get_option( 'bundle_boss_noun_plural', '' ) ); ?>">
								</label>
							</div>
							<div class="bb-example">
								<span class="bb-exlabel"><?php esc_html_e( 'Your shoppers see', 'bundle-boss' ); ?></span>
								<?php /* translators: %s: the merchant's plural bundle word ("boxes") */ ?>
								<span class="bb-expill" data-word="plural" data-tpl="<?php echo esc_attr( __( '2+ %s: 10% off', 'bundle-boss' ) ); ?>"></span>
								<?php /* translators: %s: the merchant's singular bundle word, capitalised ("Box") */ ?>
								<span class="bb-expill" data-word="singular" data-tpl="<?php echo esc_attr( __( '%s added to your cart', 'bundle-boss' ) ); ?>"></span>
							</div>
						</div>
					</div>

					<div class="bb-fgroup">
						<div class="bb-flabel">
							<label class="bb-flabel-title" for="bb-bundle-label"><?php esc_html_e( 'Bundle label', 'bundle-boss' ); ?></label>
							<p class="bb-fdesc"><?php esc_html_e( 'The small label that marks a bundle on your shop\'s product cards and above its title on its own page.', 'bundle-boss' ); ?></p>
						</div>
						<div class="bb-fcontrol">
							<input type="hidden" name="bb_bundle_label_shown" value="1">
							<label class="bb-swatch-plugins-row">
								<span class="bb-sw-shell"><input type="checkbox" id="bb-bundle-label" name="bb_bundle_label" value="1" <?php checked( 'yes' !== get_option( 'bundle_boss_hide_bundle_label', '' ) ); ?>></span>
								<span><?php esc_html_e( 'Show it', 'bundle-boss' ); ?></span>
							</label>
						</div>
					</div>

					<?php
					$bb_corner = (string) get_option( 'bundle_boss_corner_style', 'rounded' );
					// The mini wireframes preview the merchant's own accent.
					$bb_accent  = (string) ( get_option( 'bundle_boss_brand_colour' ) ?: '#7c3aed' );
					$bb_corners = array(
						'rounded' => array( __( 'Rounded', 'bundle-boss' ), __( 'Friendly, the default', 'bundle-boss' ) ),
						'soft'    => array( __( 'Soft', 'bundle-boss' ), __( 'Sits between the two', 'bundle-boss' ) ),
						'square'  => array( __( 'Square', 'bundle-boss' ), __( 'Sharp and technical', 'bundle-boss' ) ),
					);
					?>
					<div class="bb-fgroup">
						<div class="bb-flabel">
							<span class="bb-flabel-title"><?php esc_html_e( 'Corner style', 'bundle-boss' ); ?></span>
							<p class="bb-fdesc"><?php esc_html_e( 'How round the builder\'s cards, buttons and chips are. Colour swatches stay round whatever you pick.', 'bundle-boss' ); ?></p>
						</div>
						<div class="bb-fcontrol">
							<div class="bb-cornerpick">
								<?php foreach ( $bb_corners as $bb_value => $bb_texts ) : ?>
									<label class="bb-corner bb-corner--<?php echo esc_attr( $bb_value ); ?>">
										<input type="radio" name="bb_corner_style" value="<?php echo esc_attr( $bb_value ); ?>" <?php checked( $bb_corner, $bb_value ); ?>>
										<span class="bb-corner-wf">
											<span class="bb-wfcard">
												<span class="bb-wfchip">M</span>
												<span class="bb-wfdot"></span>
												<span class="bb-wfbtn" style="background:<?php echo esc_attr( $bb_accent ); ?>"></span>
											</span>
										</span>
										<span class="bb-corner-name"><?php echo esc_html( $bb_texts[0] ); ?></span>
										<span class="bb-corner-hint"><?php echo esc_html( $bb_texts[1] ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
					</div>

					<div class="bb-fgroup">
						<div class="bb-flabel">
							<label class="bb-flabel-title" for="bb-swatch-plugins"><?php esc_html_e( 'Colours from your swatch plugin', 'bundle-boss' ); ?></label>
							<p class="bb-fdesc"><?php esc_html_e( 'Show the colours you set in Qode or VillaTheme Variation Swatches as dots in your bundles, as on your product pages.', 'bundle-boss' ); ?></p>
						</div>
						<div class="bb-fcontrol">
							<label class="bb-swatch-plugins-row">
								<span class="bb-sw-shell"><input type="checkbox" id="bb-swatch-plugins" name="bb_swatch_plugins" value="1" <?php checked( bundle_boss_more_swatch_plugins_on() ); ?>></span>
								<span><?php esc_html_e( 'Show them as dots', 'bundle-boss' ); ?></span>
							</label>
						</div>
					</div>

					<?php
					$bb_after_mode = bundle_boss_after_add_mode();
					$bb_after      = array(
						'ready' => array( __( 'Ready to add again', 'bundle-boss' ), __( 'Works like any product: a quantity box, the same button after adding, no reload. Item cards stay open.', 'bundle-boss' ) ),
						'list'  => array(
							__( 'List the bundles in the cart', 'bundle-boss' ),
							// In the shop's own word, and its button as the page names it ("Build a new box").
							sprintf(
								/* translators: 1: the shop's word for its bundles, plural (bundles, boxes), 2: the page's button, e.g. "Build a new box". */
								__( 'Shows the %1$s already in the cart and a %2$s button. Item cards fold.', 'bundle-boss' ),
								bundle_boss_bundle_noun( null, true ),
								/* translators: %s: the bundle noun (box, bundle, kit…). */
								sprintf( __( 'Build a new %s', 'bundle-boss' ), bundle_boss_bundle_noun() )
							),
						),
					);
					?>
					<div class="bb-fgroup" id="bb-after-add" tabindex="-1">
						<div class="bb-flabel">
							<span class="bb-flabel-title"><?php esc_html_e( 'After adding to the cart', 'bundle-boss' ); ?></span>
							<p class="bb-fdesc"><?php esc_html_e( 'What the bundle page does once a bundle is in the cart.', 'bundle-boss' ); ?></p>
						</div>
						<div class="bb-fcontrol">
							<div class="bb-cornerpick bb-afterpick" role="radiogroup" aria-label="<?php esc_attr_e( 'After adding to the cart', 'bundle-boss' ); ?>">
								<?php foreach ( $bb_after as $bb_value => $bb_texts ) : ?>
									<label class="bb-corner bb-after bb-after--<?php echo esc_attr( $bb_value ); ?>">
										<input type="radio" name="bb_after_add" value="<?php echo esc_attr( $bb_value ); ?>" <?php checked( $bb_after_mode, $bb_value ); ?>>
										<?php // A small drawing of what the shopper sees right after adding. ?>
										<span class="bb-corner-wf bb-after-wf" aria-hidden="true">
											<span class="bb-awf">
												<span class="bb-awf-ok"><i></i><b></b></span>
												<?php if ( 'ready' === $bb_value ) : ?>
													<span class="bb-awf-qty"><b></b><span class="bb-awf-step"><i></i><i></i><i></i></span></span>
													<span class="bb-awf-btn" style="background:<?php echo esc_attr( $bb_accent ); ?>"></span>
													<span class="bb-awf-links"><b></b><b></b></span>
												<?php else : ?>
													<span class="bb-awf-row"><i></i><b></b><b></b></span>
													<span class="bb-awf-row"><i></i><b></b><b></b></span>
													<span class="bb-awf-btn bb-awf-btn--new" style="background:<?php echo esc_attr( $bb_accent ); ?>"></span>
												<?php endif; ?>
											</span>
										</span>
										<span class="bb-corner-name"><?php echo esc_html( $bb_texts[0] ); ?></span>
										<span class="bb-corner-hint"><?php echo esc_html( $bb_texts[1] ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
					</div>

					<div class="bb-fgroup">
						<div class="bb-flabel">
							<label class="bb-flabel-title" for="bb-optional-start"><?php esc_html_e( 'Optional items', 'bundle-boss' ); ?></label>
							<p class="bb-fdesc"><?php esc_html_e( 'Items a shopper can leave out of a bundle. Turn this off to start them left out, so shoppers add the ones they want.', 'bundle-boss' ); ?></p>
						</div>
						<div class="bb-fcontrol">
							<input type="hidden" name="bb_optional_start_shown" value="1">
							<label class="bb-swatch-plugins-row">
								<span class="bb-sw-shell"><input type="checkbox" id="bb-optional-start" name="bb_optional_start" value="1" <?php checked( 'out' !== get_option( 'bundle_boss_optional_start', '' ) ); ?>></span>
								<span><?php esc_html_e( 'Start them included', 'bundle-boss' ); ?></span>
							</label>
						</div>
					</div>
				</div>
		</section>

		<section class="bb-toolcard">
				<?php wp_nonce_field( 'bundle_boss_save_settings', 'bb_data_nonce' ); ?>
				<div class="bb-toolcard-body">
					<h2><?php esc_html_e( 'Data', 'bundle-boss' ); ?></h2>
					<div class="bb-datarow">
						<input type="checkbox" id="bb-del-uninstall" name="delete_on_uninstall" value="1" <?php checked( $delete_on_uninstall ); ?>>
						<div>
							<label for="bb-del-uninstall"><?php esc_html_e( 'Delete all BundleBoss data when the plugin is uninstalled', 'bundle-boss' ); ?></label>
							<p class="bb-fdesc"><?php esc_html_e( 'Off by default. Deactivating or uninstalling normally keeps every bundle safe. Turn this on only if you want uninstalling to permanently remove all bundle products, their configuration and plugin settings.', 'bundle-boss' ); ?></p>
						</div>
					</div>
					<div class="bb-datawarn<?php echo $delete_on_uninstall ? ' is-on' : ''; ?>" id="bb-datawarn">
						<?php
						printf(
							/* translators: %d: bundle count */
							esc_html( _n( 'Uninstalling will permanently delete your %d bundle and every setting. Download an export first.', 'Uninstalling will permanently delete all %d bundles and every setting. Download an export first.', $bundle_count, 'bundle-boss' ) ),
							(int) $bundle_count
						);
						?>
					</div>
				</div>
		</section>
			<div class="bb-savebar">
				<span class="bb-savebar-note" aria-live="polite" data-dirty="<?php esc_attr_e( 'You have unsaved changes', 'bundle-boss' ); ?>"></span>
				<button type="submit" class="button bb-cta"><?php esc_html_e( 'Save changes', 'bundle-boss' ); ?></button>
			</div>
		</form>
		</div>
	</div>
	<?php
}
