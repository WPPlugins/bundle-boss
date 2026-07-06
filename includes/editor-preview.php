<?php
/**
 * Bundle Boss — live preview inside the product editor.
 *
 * A preview panel on the bundle edit screen that renders the CURRENT form
 * state, unsaved, through the same draft-less engine as the bundle wizard:
 * the serialized editor form is applied to an in-memory bundle via
 * bundle_boss_apply_posted_product_meta() (the exact mapping the real save
 * uses) and rendered with the real front-end template into a CSS-isolated
 * iframe. Change a layout, a discount, an item; see it, without saving.
 *
 * Nothing is persisted, ever: the product object never gets an id and the
 * wizard's previewing flag swaps JS-driven parts (choice slots) for static
 * markup. Modules keep working unmodified — their sanitize/save filters run
 * inside the shared apply(), and their preview-head hooks inject their CSS.
 */

defined( 'ABSPATH' ) || exit;

// -----------------------------------------------------------------
// The metabox. WooCommerce's type switcher shows/hides .show_if_bundle
// elements globally, so the panel appears exactly when the type is bundle.
// -----------------------------------------------------------------

add_action( 'add_meta_boxes_product', 'bundle_boss_editor_preview_box' );
function bundle_boss_editor_preview_box(): void {
	add_meta_box(
		'bundle-boss-live-preview',
		__( 'Bundle live preview', 'bundle-boss' ),
		'bundle_boss_editor_preview_render',
		'product',
		'normal',
		'default'
	);
}

add_filter( 'postbox_classes_product_bundle-boss-live-preview', 'bundle_boss_editor_preview_classes' );
function bundle_boss_editor_preview_classes( array $classes ): array {
	$classes[] = 'show_if_bundle';
	return $classes;
}

function bundle_boss_editor_preview_render(): void {
	wp_nonce_field( 'bundle_boss_editor_preview', 'bb_editor_preview_nonce' );
	?>
	<div class="bb-editor-preview">
		<p class="bb-editor-preview-bar">
			<button type="button" class="button" id="bb-editor-preview-refresh"><?php esc_html_e( 'Refresh preview', 'bundle-boss' ); ?></button>
			<span class="description"><?php esc_html_e( 'Shows the bundle as the form is set right now, before you save.', 'bundle-boss' ); ?></span>
		</p>
		<div class="bb-editor-preview-frame">
			<div class="bb-editor-preview-empty"><?php esc_html_e( 'Building your preview…', 'bundle-boss' ); ?></div>
			<iframe class="bb-editor-preview-iframe" title="<?php esc_attr_e( 'Bundle preview', 'bundle-boss' ); ?>" hidden></iframe>
		</div>
	</div>
	<style>
		.bb-editor-preview-bar { display: flex; align-items: center; gap: 10px; margin: 2px 0 10px; }
		.bb-editor-preview-frame { border: 1px solid #dcdcde; border-radius: 4px; background: #fff; }
		.bb-editor-preview-iframe { width: 100%; height: 560px; border: 0; display: block; }
		.bb-editor-preview-empty { padding: 60px 20px; text-align: center; color: #8c8f94; }
	</style>
	<script>
		( function () {
			var frame   = document.querySelector( '.bb-editor-preview-iframe' );
			var empty   = document.querySelector( '.bb-editor-preview-empty' );
			var busy    = false, queued = false, timer = null;

			function isBundle() {
				var sel = document.getElementById( 'product-type' );
				return sel && 'bundle' === sel.value;
			}
			function refresh() {
				if ( ! isBundle() ) { return; }
				if ( busy ) { queued = true; return; }
				busy = true;
				var body = new URLSearchParams( jQuery( 'form#post' ).serialize() );
				body.set( 'action', 'bundle_boss_editor_preview' );
				fetch( ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( res ) {
						if ( res && res.success && res.data && typeof res.data.html === 'string' ) {
							empty.hidden = true; frame.hidden = false; frame.srcdoc = res.data.html;
						} else {
							empty.hidden = false; frame.hidden = true;
							empty.textContent = ( res && res.data && res.data.message ) || '<?php echo esc_js( __( 'Could not build the preview.', 'bundle-boss' ) ); ?>';
						}
					} )
					.catch( function () { empty.hidden = false; frame.hidden = true; empty.textContent = '<?php echo esc_js( __( 'Could not build the preview.', 'bundle-boss' ) ); ?>'; } )
					.finally( function () { busy = false; if ( queued ) { queued = false; refresh(); } } );
			}
			function schedule() { clearTimeout( timer ); timer = setTimeout( refresh, 900 ); }

			document.getElementById( 'bb-editor-preview-refresh' ).addEventListener( 'click', refresh );
			// Any edit inside the product data box (items, layout, pricing, tabs
			// from modules) refreshes the preview after a quiet moment.
			var box = document.getElementById( 'woocommerce-product-data' );
			if ( box ) {
				box.addEventListener( 'change', schedule );
				box.addEventListener( 'input', schedule );
			}
			var typeSel = document.getElementById( 'product-type' );
			if ( typeSel ) { typeSel.addEventListener( 'change', function () { if ( isBundle() ) { schedule(); } } ); }
			if ( isBundle() ) { refresh(); }
		} )();
	</script>
	<?php
}

// -----------------------------------------------------------------
// The endpoint: current form state in, rendered bundle out, nothing saved.
// -----------------------------------------------------------------

add_action( 'wp_ajax_bundle_boss_editor_preview', 'bundle_boss_editor_preview_ajax' );
function bundle_boss_editor_preview_ajax(): void {
	if ( ! current_user_can( 'edit_products' ) || ! check_ajax_referer( 'bundle_boss_editor_preview', 'bb_editor_preview_nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'bundle-boss' ) ), 403 );
	}

	// The serialized form IS the save contract: apply it to an UNSAVED bundle
	// through the exact mapping the real save uses. No id, no persistence.
	$preview = new Bundle_Boss_Product_Bundle();
	bundle_boss_apply_posted_product_meta( $preview );
	$preview->recalculate_from_price();

	if ( ! $preview->get_bundle_items() ) {
		wp_send_json_error( array( 'message' => __( 'Add an item to see the preview.', 'bundle-boss' ) ) );
	}

	$note = bundle_boss_editor_preview_layout_note( $preview );

	$prev_global        = $GLOBALS['product'] ?? null;
	$GLOBALS['product'] = $preview;
	bundle_boss_wizard_previewing( true );
	ob_start();
	wc_get_template( 'single-product/add-to-cart/bundle.php' );
	$component = (string) ob_get_clean();
	bundle_boss_wizard_previewing( false );
	$GLOBALS['product'] = $prev_global;

	if ( '' !== $note ) {
		// Give the note its door: a direct link to the saved product page, where
		// the interactive layout runs for real (opens in a new tab).
		$pid   = absint( $_POST['post_ID'] ?? 0 );
		$state = $pid ? get_post_status( $pid ) : false;
		$link  = ( $state && 'auto-draft' !== $state ) ? get_permalink( $pid ) : '';
		if ( $link ) {
			$note .= ' ';
			$anchor = '<a href="' . esc_url( add_query_arg( 'preview', 'true', $link ) ) . '" target="_blank" rel="noopener" style="pointer-events:auto;">' . esc_html__( 'Open the product page', 'bundle-boss' ) . '</a>';
		} else {
			$anchor = '';
		}
		$component = '<div class="bb-wiz-note">' . esc_html( $note ) . $anchor . '</div>' . $component;
	}
	wp_send_json_success( array( 'html' => bundle_boss_wizard_preview_document( $component ) ) );
}

/**
 * JS-driven layouts (the registry marks them static_preview=false) cannot be
 * shown truthfully in a script-less snapshot: rather than render their broken
 * shell, swap the PREVIEW to the List view and say so plainly. Returns the
 * notice to print, or an empty string when the layout previews as itself.
 */
function bundle_boss_editor_preview_layout_note( Bundle_Boss_Product_Bundle $preview ): string {
	$layout  = $preview->get_bundle_layout();
	$choices = bundle_boss_layout_choices();
	if ( ! isset( $choices[ $layout ] ) || ! empty( $choices[ $layout ]['static_preview'] ) ) {
		return '';
	}
	$label = (string) ( $choices[ $layout ]['label'] ?? $layout );
	$preview->set_bundle_layout( 'list' );
	return sprintf(
		/* translators: 1: layout name, 2: layout name again */
		__( 'The %1$s layout is interactive, so this preview shows your items in the List view. Save and open the product page to see the real %2$s.', 'bundle-boss' ),
		$label,
		$label
	);
}
