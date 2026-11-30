<?php
/**
 * Bundle Boss — the bundle preview panel on the product edit screen.
 *
 * One panel, two tabs. Draft renders the CURRENT form state, unsaved,
 * through the same draft-less engine as the bundle wizard: the serialized
 * editor form is applied to an in-memory bundle via
 * bundle_boss_apply_posted_product_meta() (the exact mapping the real save
 * uses) and rendered with the real front-end template into a CSS-isolated
 * iframe, main product photo included, following every edit after a quiet
 * moment. Last saved shows the real product page, so what shoppers see now
 * is one tab away. A Desktop/Phone switch applies to both.
 *
 * Nothing is persisted by previewing, ever: the product object never gets
 * an id and the wizard's previewing flag swaps JS-driven parts (choice
 * slots) for static markup. Modules keep working unmodified — their
 * sanitize/save filters run inside the shared apply(), and their
 * preview-head hooks inject their CSS.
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
		__( 'Bundle preview', 'bundle-boss' ),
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

// The Last saved tab is the real page in an iframe; the flag below keeps the
// admin bar out of the frame so it reads as the shopper's page, nothing else.
add_action( 'after_setup_theme', 'bundle_boss_editor_preview_frame_bar' );
function bundle_boss_editor_preview_frame_bar(): void {
	if ( isset( $_GET['bb_epv'] ) && current_user_can( 'edit_products' ) ) {
		add_filter( 'show_admin_bar', '__return_false' );
	}
}

function bundle_boss_editor_preview_render( $post ): void {
	wp_nonce_field( 'bundle_boss_editor_preview', 'bb_editor_preview_nonce' );
	$saved_url = $post ? get_preview_post_link( $post ) : '';
	if ( $saved_url ) {
		$saved_url = add_query_arg( 'bb_epv', '1', $saved_url );
	}
	?>
	<div class="bb-epv" data-saved-url="<?php echo esc_url( (string) $saved_url ); ?>">
		<div class="bb-epv-bar">
			<span class="bb-epv-seg bb-epv-tabs" role="tablist">
				<button type="button" class="is-on" data-tab="draft" role="tab" aria-selected="true"><?php esc_html_e( 'Draft', 'bundle-boss' ); ?></button>
				<button type="button" data-tab="saved" role="tab" aria-selected="false"><?php esc_html_e( 'Last saved', 'bundle-boss' ); ?></button>
			</span>
			<span class="bb-epv-seg bb-epv-devs">
				<button type="button" class="is-on" data-dev="desktop"><?php esc_html_e( 'Desktop', 'bundle-boss' ); ?></button>
				<button type="button" data-dev="phone"><?php esc_html_e( 'Phone', 'bundle-boss' ); ?></button>
			</span>
			<span class="bb-epv-status"><span class="bb-epv-dot" hidden></span><span class="bb-epv-status-text"><?php esc_html_e( 'Shows the bundle as the form is set right now, before you save.', 'bundle-boss' ); ?></span></span>
			<?php if ( $saved_url ) : ?>
				<a class="bb-epv-open" href="<?php echo esc_url( $saved_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the product page', 'bundle-boss' ); ?> ↗</a>
			<?php endif; ?>
		</div>
		<div class="bb-epv-stage is-draft is-desktop">
			<div class="bb-epv-empty"><?php esc_html_e( 'Building your preview…', 'bundle-boss' ); ?></div>
			<iframe class="bb-epv-frame bb-epv-frame-draft" title="<?php esc_attr_e( 'Bundle preview', 'bundle-boss' ); ?>" hidden></iframe>
			<iframe class="bb-epv-frame bb-epv-frame-saved" title="<?php esc_attr_e( 'Bundle preview', 'bundle-boss' ); ?>" loading="lazy" hidden></iframe>
			<div class="bb-epv-nosave" hidden><?php esc_html_e( 'Save the bundle once and its page previews here.', 'bundle-boss' ); ?></div>
		</div>
	</div>
	<style>
		.bb-epv-bar { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin: 2px 0 12px; }
		.bb-epv-seg { display: inline-flex; border: 1px solid #dcdcde; border-radius: 8px; overflow: hidden; }
		.bb-epv-seg button { appearance: none; border: 0; border-right: 1px solid #dcdcde; background: #fff; color: #1d2327; font: inherit; font-size: 12.5px; padding: 5px 14px; cursor: pointer; }
		.bb-epv-seg button:last-child { border-right: 0; }
		.bb-epv-seg button:focus-visible { outline: 2px solid #d8321f; outline-offset: -2px; }
		.bb-epv-tabs button.is-on { background: #d8321f; color: #fff; font-weight: 600; }
		.bb-epv-devs button.is-on { background: #1d2327; color: #fff; font-weight: 600; }
		.bb-epv-status { color: #646970; font-size: 12px; display: inline-flex; align-items: center; gap: 6px; min-width: 0; }
		.bb-epv-dot { width: 7px; height: 7px; border-radius: 50%; background: #00a32a; flex: none; }
		.bb-epv-dot.is-busy { background: #dba617; }
		.bb-epv-open { margin-left: auto; font-size: 12.5px; text-decoration: none; }
		.bb-epv-stage { border: 1px solid #dcdcde; border-radius: 10px; background: #fff; overflow: hidden; }
		.bb-epv-frame { border: 0; display: block; width: 100%; height: 620px; }
		.bb-epv-stage [hidden] { display: none; }
		.bb-epv-stage.is-phone { background: #f6f7f7; }
		.bb-epv-stage.is-phone .bb-epv-frame { width: 390px; margin: 16px auto; border: 1px solid #dcdcde; border-radius: 14px; background: #fff; height: 640px; }
		.bb-epv-empty, .bb-epv-nosave { padding: 60px 20px; text-align: center; color: #8c8f94; }
	</style>
	<script>
		( function () {
			var root    = document.querySelector( '.bb-epv' );
			if ( ! root ) { return; }
			var stage   = root.querySelector( '.bb-epv-stage' );
			var draftF  = root.querySelector( '.bb-epv-frame-draft' );
			var savedF  = root.querySelector( '.bb-epv-frame-saved' );
			var empty   = root.querySelector( '.bb-epv-empty' );
			var nosave  = root.querySelector( '.bb-epv-nosave' );
			var dot     = root.querySelector( '.bb-epv-dot' );
			var stText  = root.querySelector( '.bb-epv-status-text' );
			var savedUrl = root.getAttribute( 'data-saved-url' ) || '';
			var tab     = 'draft';
			var savedLoaded = false;
			var busy = false, queued = false, timer = null, rendered = false;

			var I18N = {
				updating: '<?php echo esc_js( __( 'Updating…', 'bundle-boss' ) ); ?>',
				updated:  '<?php echo esc_js( __( 'Updated just now', 'bundle-boss' ) ); ?>',
				failed:   '<?php echo esc_js( __( 'Could not build the preview.', 'bundle-boss' ) ); ?>'
			};

			function isBundle() {
				var sel = document.getElementById( 'product-type' );
				return sel && 'bundle' === sel.value;
			}
			function show( which ) {
				empty.hidden  = 'empty' !== which;
				draftF.hidden = 'draft' !== which;
				savedF.hidden = 'saved' !== which;
				nosave.hidden = 'nosave' !== which;
			}
			function status( text, busyDot ) {
				stText.textContent = text;
				dot.hidden = false;
				dot.classList.toggle( 'is-busy', !! busyDot );
			}
			// The frame hugs its content: no white void under a short render, no
			// double scrollbar over a long one. Re-measured after images settle.
			function fit( f ) {
				try {
					var d = f.contentDocument;
					if ( ! d || ! d.documentElement ) { return; }
					// scrollHeight never reads below the current frame height, so
					// collapse first or the frame can only ever grow.
					f.style.height = '80px';
					var h = Math.max( d.documentElement.scrollHeight, d.body ? d.body.scrollHeight : 0 );
					var cap = stage.classList.contains( 'is-phone' ) ? 680 : 780;
					f.style.height = Math.min( cap, Math.max( 260, h + 2 ) ) + 'px';
				} catch ( err ) {}
			}
			function fitSoon( f ) {
				fit( f );
				setTimeout( function () { fit( f ); }, 700 );
			}
			draftF.addEventListener( 'load', function () { fitSoon( draftF ); } );
			savedF.addEventListener( 'load', function () { fitSoon( savedF ); } );
			function refresh() {
				if ( ! isBundle() || 'draft' !== tab ) { return; }
				if ( busy ) { queued = true; return; }
				busy = true;
				status( I18N.updating, true );
				var body = new URLSearchParams( jQuery( 'form#post' ).serialize() );
				body.set( 'action', 'bundle_boss_editor_preview' );
				fetch( ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( res ) {
						if ( res && res.success && res.data && typeof res.data.html === 'string' ) {
							draftF.srcdoc = res.data.html;
							rendered = true;
							show( 'draft' );
							status( I18N.updated, false );
						} else {
							show( 'empty' );
							empty.textContent = ( res && res.data && res.data.message ) || I18N.failed;
							dot.hidden = true;
						}
					} )
					.catch( function () { show( 'empty' ); empty.textContent = I18N.failed; dot.hidden = true; } )
					.finally( function () { busy = false; if ( queued ) { queued = false; refresh(); } } );
			}
			function schedule() { clearTimeout( timer ); timer = setTimeout( refresh, 1100 ); }

			function setTab( next ) {
				tab = next;
				root.querySelectorAll( '.bb-epv-tabs button' ).forEach( function ( b ) {
					var on = b.getAttribute( 'data-tab' ) === next;
					b.classList.toggle( 'is-on', on );
					b.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				} );
				if ( 'saved' === next ) {
					if ( ! savedUrl ) { show( 'nosave' ); dot.hidden = true; stText.textContent = ''; return; }
					if ( ! savedLoaded ) { savedF.src = savedUrl + '&bbpv=' + Date.now(); savedLoaded = true; }
					show( 'saved' );
					dot.hidden = true;
					stText.textContent = '';
				} else {
					show( rendered ? 'draft' : 'empty' );
					if ( ! rendered ) { refresh(); } else { status( I18N.updated, false ); }
				}
			}

			root.querySelector( '.bb-epv-tabs' ).addEventListener( 'click', function ( e ) {
				var b = e.target.closest( 'button[data-tab]' );
				if ( b ) { setTab( b.getAttribute( 'data-tab' ) ); }
			} );
			root.querySelector( '.bb-epv-devs' ).addEventListener( 'click', function ( e ) {
				var b = e.target.closest( 'button[data-dev]' );
				if ( ! b ) { return; }
				root.querySelectorAll( '.bb-epv-devs button' ).forEach( function ( x ) { x.classList.toggle( 'is-on', x === b ); } );
				stage.classList.toggle( 'is-phone', 'phone' === b.getAttribute( 'data-dev' ) );
				stage.classList.toggle( 'is-desktop', 'desktop' === b.getAttribute( 'data-dev' ) );
				fitSoon( 'saved' === tab ? savedF : draftF );
			} );

			// Any edit refreshes the draft after a quiet moment: fine-grained
			// inside the product data box (typing included), and on committed
			// changes anywhere else on the form (title, featured image controls).
			var box = document.getElementById( 'woocommerce-product-data' );
			if ( box ) {
				box.addEventListener( 'change', schedule );
				box.addEventListener( 'input', schedule );
			}
			var form = document.getElementById( 'post' );
			if ( form ) { form.addEventListener( 'change', schedule ); }
			var imgBox = document.getElementById( 'postimagediv' );
			if ( imgBox && window.MutationObserver ) {
				new MutationObserver( schedule ).observe( imgBox, { childList: true, subtree: true } );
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
		wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'bundle-boss' ) ), 403 );
	}
	// The editor's money is the shop's, as the screen the preview sits on: a
	// currency plugin keeps the shopper's currency on a request made by script
	// (WOOCS/FOX drew it in yen at its print rate). Drawn again inside, where
	// the shop's currency is on screen.
	if ( bundle_boss_currency_switched() ) {
		bundle_boss_in_shop_currency( __FUNCTION__ );
		return;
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
			$note  .= ' ';
			$anchor = '<a href="' . esc_url( add_query_arg( 'preview', 'true', $link ) ) . '" target="_blank" rel="noopener" style="pointer-events:auto;">' . esc_html__( 'Open the product page', 'bundle-boss' ) . '</a>';
		} else {
			$anchor = '';
		}
		$component = '<div class="bb-wiz-note">' . esc_html( $note ) . $anchor . '</div>' . $component;
	}

	// The page anatomy the wizard preview already mocks: the DRAFT's featured
	// image beside the component, honouring the Main product photo setting as
	// posted — so picking a photo or hiding it shows its effect before saving.
	$image_id  = absint( $_POST['_thumbnail_id'] ?? 0 );
	$image_url = $image_id > 0 ? (string) wp_get_attachment_image_url( $image_id, 'woocommerce_single' ) : '';
	$mode      = (string) ( $preview->get_meta( '_bundle_main_image_mode' ) ?: 'show' );

	wp_send_json_success(
		array(
			'html' => bundle_boss_wizard_preview_document(
				$component,
				$preview->get_bundle_layout(),
				array(
					'image_mode' => $mode,
					'image_url'  => $image_url,
				)
			),
		)
	);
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
