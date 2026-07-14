<?php
/**
 * Bundle Boss — the guided bundle wizard.
 *
 * A genuine step-by-step wizard for creating a bundle, alongside (not instead
 * of) the product editor. It asks one thing at a time — name, then products,
 * then look, then price — with a progress bar and Back/Continue, and finishes
 * on a review step that shows a live preview and creates the real product.
 *
 * Two principles hold this together:
 *
 * 1. ONE SAVE LAYER, TWO FRONT DOORS. The wizard never reimplements saving. On
 *    the final step it maps its choices to the exact $_POST the product editor
 *    posts and calls the same bundle_boss_save_product_meta(). A bundle built
 *    here is byte-for-byte a bundle built by hand.
 *
 * 2. DRAFT-LESS PREVIEW. The review step's preview is the real front-end
 *    component rendered for an UNSAVED, in-memory bundle — no draft products are
 *    ever created. The HTML is returned over AJAX and shown CSS-isolated in an
 *    iframe. Static by design (shows how it looks; not yet interactive).
 *
 * BUILT TO EXTEND. Core handles name/products/layout/pricing. Two filters let a
 * feature (choice slots first, then grid/gift/etc.) contribute without touching
 * this file: `bundle_boss_wizard_preview_product` and
 * `bundle_boss_wizard_save_fields`, plus a small JS seam (window.bbWizard + the
 * bb-wizard-ready event + a .bb-wiz-extra slot inside the Products step).
 */

defined( 'ABSPATH' ) || exit;

// -----------------------------------------------------------------
// Menu + assets.
// -----------------------------------------------------------------

add_action( 'admin_menu', 'bundle_boss_wizard_menu' );
function bundle_boss_wizard_menu(): void {
	add_submenu_page(
		'edit.php?post_type=product',
		__( 'Create a bundle', 'bundle-boss' ),
		__( 'Create a bundle', 'bundle-boss' ) . ' <span class="awaiting-mod" style="background:#DE3F26;">' . esc_html__( 'New', 'bundle-boss' ) . '</span>',
		'edit_products',
		'bundle-boss-wizard',
		'bundle_boss_wizard_render_page'
	);
}

add_action( 'admin_enqueue_scripts', 'bundle_boss_wizard_enqueue' );
function bundle_boss_wizard_enqueue( string $hook ): void {
	if ( 'product_page_bundle-boss-wizard' !== $hook ) {
		return;
	}
	wp_enqueue_script( 'wc-enhanced-select' );
	wp_enqueue_style( 'woocommerce_admin_styles' );
	wp_enqueue_media(); // the standard picker for the optional main image + gallery
}

// -----------------------------------------------------------------
// Contextual entry: the moment a merchant picks "Bundle" as the product type
// on the editor, offer the guided wizard (or let them carry on manually). This
// is where a merchant looks to make a bundle, so it is where the wizard should
// introduce itself — dismissible, once per session, never in the way.
// -----------------------------------------------------------------

add_action( 'admin_footer-post-new.php', 'bundle_boss_wizard_entry_prompt' );
add_action( 'admin_footer-post.php', 'bundle_boss_wizard_entry_prompt' );
function bundle_boss_wizard_entry_prompt(): void {
	$screen = get_current_screen();
	if ( ! $screen || 'product' !== $screen->post_type || ! current_user_can( 'edit_products' ) ) {
		return;
	}
	// One-time nudge only: once the merchant has used the wizard or dismissed
	// this, never show it again. It stays available under Products > Create a bundle.
	if ( get_user_meta( get_current_user_id(), 'bundle_boss_wizard_prompt_seen', true ) ) {
		return;
	}
	$url        = admin_url( 'edit.php?post_type=product&page=bundle-boss-wizard' );
	$seen_nonce = wp_create_nonce( 'bundle_boss_wizard_seen' );
	$ajax       = admin_url( 'admin-ajax.php' );
	?>
	<div id="bbw-entry" class="bbw-entry" hidden role="dialog" aria-modal="true" aria-labelledby="bbw-entry-h">
		<div class="bbw-entry-box">
			<button type="button" class="bbw-entry-x" aria-label="<?php esc_attr_e( 'Close', 'bundle-boss' ); ?>">&times;</button>
			<span class="dashicons dashicons-superhero-alt bbw-entry-icon" aria-hidden="true"></span>
			<h2 id="bbw-entry-h"><?php esc_html_e( 'Want a hand building this bundle?', 'bundle-boss' ); ?></h2>
			<p><?php esc_html_e( 'The guided wizard sets everything up for you: pick what you are making and add your products. Or set it up yourself with the editor below.', 'bundle-boss' ); ?></p>
			<div class="bbw-entry-actions">
				<a class="bbw-entry-btn bbw-entry-btn--primary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Use the guided wizard', 'bundle-boss' ); ?></a>
				<button type="button" class="bbw-entry-btn bbw-entry-dismiss"><?php esc_html_e( "I'll set it up myself", 'bundle-boss' ); ?></button>
			</div>
		</div>
	</div>
	<style>
		.bbw-entry { position: fixed; inset: 0; z-index: 100000; background: rgba(20,26,40,.45); display: flex; align-items: center; justify-content: center; padding: 20px; }
		.bbw-entry-box { position: relative; background: #fff; border-radius: 16px; max-width: 460px; width: 100%; padding: 34px 34px 30px; text-align: center; box-shadow: 0 20px 60px rgba(0,0,0,.3); animation: bbw-pop .2s ease; }
		@keyframes bbw-pop { from { opacity: 0; transform: translateY(10px) scale(.98); } to { opacity: 1; transform: none; } }
		.bbw-entry-icon { font-size: 40px; width: 40px; height: 40px; color: #DE3F26; }
		.bbw-entry-box h2 { font-size: 21px; font-weight: 800; margin: 12px 0 8px; color: #14161a; }
		.bbw-entry-box p { color: #646970; font-size: 14px; line-height: 1.55; margin: 0 0 22px; }
		.bbw-entry-actions { display: flex; flex-direction: column; gap: 10px; }
		.bbw-entry-btn { border-radius: 10px; padding: 12px 20px; font-size: 15px; font-weight: 700; cursor: pointer; border: 2px solid #d7dae0; background: #fff; color: #50575e; text-decoration: none; }
		.bbw-entry-btn--primary { background: #DE3F26; border-color: #DE3F26; color: #fff; }
		.bbw-entry-btn--primary:hover { background: #B5311B; }
		.bbw-entry-dismiss:hover { border-color: #8a8f98; }
		.bbw-entry-x { position: absolute; top: 12px; right: 14px; border: 0; background: transparent; font-size: 24px; line-height: 1; color: #9aa0a8; cursor: pointer; }
		.bbw-entry-x:hover { color: #1d2327; }
	</style>
	<script>
		( function () {
			var modal = document.getElementById( 'bbw-entry' );
			if ( ! modal ) { return; }
			var opened = false;
			function markSeen() {
				var body = new URLSearchParams();
				body.set( 'action', 'bundle_boss_wizard_seen' ); body.set( 'nonce', <?php echo wp_json_encode( $seen_nonce ); ?> );
				fetch( <?php echo wp_json_encode( $ajax ); ?>, { method: 'POST', body: body, credentials: 'same-origin' } );
			}
			function close() { modal.hidden = true; markSeen(); } // remembered for good, not just this session
			function open() { if ( opened ) { return; } opened = true; modal.hidden = false; }
			var sel = document.getElementById( 'product-type' );
			if ( sel ) { sel.addEventListener( 'change', function () { if ( this.value === 'bundle' ) { open(); } } ); }
			modal.querySelector( '.bbw-entry-x' ).addEventListener( 'click', close );
			modal.querySelector( '.bbw-entry-dismiss' ).addEventListener( 'click', close );
			modal.addEventListener( 'click', function ( e ) { if ( e.target === modal ) { close(); } } );
		} )();
	</script>
	<?php
}

/** Remember, for good, that this merchant has seen the wizard prompt. */
add_action( 'wp_ajax_bundle_boss_wizard_seen', 'bundle_boss_wizard_mark_seen' );
function bundle_boss_wizard_mark_seen(): void {
	if ( current_user_can( 'edit_products' ) && check_ajax_referer( 'bundle_boss_wizard_seen', 'nonce', false ) ) {
		update_user_meta( get_current_user_id(), 'bundle_boss_wizard_prompt_seen', 1 );
	}
	wp_send_json_success();
}

// -----------------------------------------------------------------
// The page — a recipe-first, assistive wizard (pick what you are making, we'll set it up).
// -----------------------------------------------------------------

function bundle_boss_wizard_render_page(): void {
	if ( ! current_user_can( 'edit_products' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'bundle-boss' ) );
	}
	// They've found the wizard — no need to keep nudging them toward it.
	update_user_meta( get_current_user_id(), 'bundle_boss_wizard_prompt_seen', 1 );
	$nonce   = wp_create_nonce( 'bundle_boss_wizard' );

	// Edit mode: ?edit=<id> (nonce-gated) prefills the wizard from a saved bundle.
	$edit_id  = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below.
	$edit_cfg = null;
	if ( $edit_id
		&& isset( $_GET['_wpnonce'] )
		&& wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'bundle_boss_wizard_edit_' . $edit_id )
	) {
		$eb = wc_get_product( $edit_id );
		if ( $eb instanceof Bundle_Boss_Product_Bundle && current_user_can( 'edit_product', $edit_id ) ) {
			$edit_cfg = bundle_boss_wizard_edit_config( $eb );
		}
	}
	if ( null === $edit_cfg ) {
		$edit_id = 0;
	}

	$recipes = bundle_boss_wizard_recipes();
	$steps   = array(
		'recipe'   => __( 'Start', 'bundle-boss' ),
		'products' => __( 'Products', 'bundle-boss' ),
		'review'   => __( 'Review', 'bundle-boss' ),
	);
	$currency = get_woocommerce_currency_symbol();
	?>
	<div class="bbw-wrap">
		<div class="bbw<?php echo $edit_id ? ' bbw-editing' : ''; ?>">
			<div class="bbw-progress" role="list" aria-label="<?php esc_attr_e( 'Steps', 'bundle-boss' ); ?>">
				<?php $i = 1; foreach ( $steps as $key => $label ) : ?>
					<div class="bbw-pstep" data-step="<?php echo esc_attr( $key ); ?>">
						<span class="bbw-pdot"><?php echo (int) $i; ?></span>
						<span class="bbw-plabel"><?php echo esc_html( $label ); ?></span>
					</div>
					<?php ++$i; ?>
				<?php endforeach; ?>
			</div>

			<div class="bbw-card">
				<?php /* Step 1 — recipe: WHAT are you making. This does the thinking. */ ?>
				<section class="bbw-step is-active" data-step="recipe">
					<h2 class="bbw-title"><?php esc_html_e( 'What are you creating?', 'bundle-boss' ); ?></h2>
					<p class="bbw-sub"><?php esc_html_e( 'Pick a starting point. We set it up for you, so you just add your products.', 'bundle-boss' ); ?></p>
					<div class="bbw-recipes">
						<?php foreach ( $recipes as $id => $r ) : ?>
							<button type="button" class="bbw-recipe" data-recipe="<?php echo esc_attr( $id ); ?>" data-defaults="<?php echo esc_attr( wp_json_encode( $r['defaults'] ) ); ?>" data-noun="<?php echo esc_attr( $r['noun'] ?? '' ); ?>">
								<?php if ( ! empty( $r['svg'] ) ) : // a recipe may bring its own glyph when no dashicon fits (there is no gift dashicon) ?>
									<svg class="bbw-recipe-svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="<?php echo esc_attr( $r['svg'] ); ?>"/></svg>
								<?php else : ?>
									<span class="dashicons dashicons-<?php echo esc_attr( $r['icon'] ?? 'products' ); ?>"></span>
								<?php endif; ?>
								<span class="bbw-recipe-name"><?php echo esc_html( $r['label'] ); ?></span>
								<span class="bbw-recipe-desc"><?php echo esc_html( $r['desc'] ); ?></span>
							</button>
						<?php endforeach; ?>
					</div>
				</section>

					<p class="bbw-feedback"><?php esc_html_e( 'The wizard is new. Found something confusing or missing?', 'bundle-boss' ); ?> <a href="https://wordpress.org/support/plugin/bundle-boss/" target="_blank" rel="noopener"><?php esc_html_e( 'Tell us in the support forum.', 'bundle-boss' ); ?></a></p>
				<?php /* Step 2 — products: the one thing only the merchant can decide. */ ?>
				<section class="bbw-step" data-step="products">
					<p class="bbw-eyebrow" hidden></p>
						<h2 class="bbw-title"><?php echo esc_html( $edit_id ? __( "This bundle's products", 'bundle-boss' ) : __( 'Add your products', 'bundle-boss' ) ); ?></h2>
					<?php if ( $edit_id ) : ?>
						<p class="bbw-sub"><?php esc_html_e( 'Add products with the search, remove with the cross. A customer choice keeps its whole setup, and everything you do not touch is kept exactly as it is.', 'bundle-boss' ); ?></p>
					<?php else : ?>
						<p class="bbw-sub bbw-recipe-hint"></p>
					<?php endif; ?>
					<div class="bb-wiz-fixed">
						<?php // The group label only shows when an alternative (a choice section) exists — extensions flag that with .bb-has-choice on the step. ?>
						<h3 class="bb-wiz-group-title"><?php esc_html_e( 'Always in the bundle', 'bundle-boss' ); ?></h3>
						<p class="bb-wiz-group-sub"><?php esc_html_e( 'Everyone gets these.', 'bundle-boss' ); ?></p>
						<select class="bb-wiz-search" style="width: 100%;"></select>
						<ul class="bb-wiz-items"></ul>
					</div>
					<?php // Extension point: features (e.g. choice slots) render extra controls here. ?>
					<div class="bb-wiz-extra"></div>
				</section>

				<?php /* Step 3 — review: everything pre-filled; name it and create. */ ?>
				<section class="bbw-step" data-step="review">
					<p class="bbw-eyebrow" hidden></p>
						<h2 class="bbw-title"><?php echo esc_html( $edit_id ? __( 'Review and save', 'bundle-boss' ) : __( 'Review and create', 'bundle-boss' ) ); ?></h2>
					<?php if ( $edit_id ) : ?>
						<p class="bbw-sub"><?php esc_html_e( 'Change what you need and save. Anything the wizard does not show is kept exactly as it is.', 'bundle-boss' ); ?></p>
					<?php else : ?>
						<p class="bbw-sub"><?php echo esc_html( $edit_id
							? __( 'Check the details and save. You can fine-tune everything in the editor afterwards.', 'bundle-boss' )
							: __( 'Check the details and add any finishing touches. The wizard gets the essentials in place, and you land in the full editor next, where you can add or adjust anything.', 'bundle-boss' )
						); ?></p>
					<?php endif; ?>
					<?php // Visible labels outside every field: a pre-filled unlabeled input reads as a decision already made, and gets skipped. ?>
					<div class="bbw-field">
						<label class="bbw-set-label" for="bbw-name"><?php esc_html_e( 'Bundle name', 'bundle-boss' ); ?></label>
						<input type="text" id="bbw-name" class="bbw-input" autocomplete="off">
					</div>
					<div class="bbw-field">
						<label class="bbw-set-label" for="bbw-desc"><?php esc_html_e( 'Short description', 'bundle-boss' ); ?> <span class="bbw-optional"><?php esc_html_e( 'optional', 'bundle-boss' ); ?></span></label>
						<textarea id="bbw-desc" class="bbw-input bbw-textarea" rows="2" placeholder="<?php esc_attr_e( 'Shown next to the price on the product page.', 'bundle-boss' ); ?>"></textarea>
					</div>
					<div class="bbw-field">
						<label class="bbw-set-label" for="bbw-longdesc"><?php esc_html_e( 'Full description', 'bundle-boss' ); ?> <span class="bbw-optional"><?php esc_html_e( 'optional', 'bundle-boss' ); ?></span></label>
						<textarea id="bbw-longdesc" class="bbw-input bbw-textarea" rows="3" placeholder="<?php esc_attr_e( 'The main description lower down the product page.', 'bundle-boss' ); ?>"></textarea>
					</div>
					<div class="bbw-field">
						<label class="bbw-set-label" for="bbw-cats"><?php esc_html_e( 'Categories', 'bundle-boss' ); ?> <span class="bbw-optional"><?php esc_html_e( 'optional', 'bundle-boss' ); ?></span></label>
						<select id="bbw-cats" class="bbw-input" multiple style="width: 100%;">
							<?php foreach ( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 400 ) ) as $bbw_cat ) : ?>
								<?php if ( $bbw_cat instanceof WP_Term ) : ?>
									<option value="<?php echo esc_attr( $bbw_cat->term_id ); ?>"><?php echo esc_html( $bbw_cat->name ); ?></option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="bbw-field">
						<span class="bbw-set-label"><?php esc_html_e( 'Images', 'bundle-boss' ); ?> <span class="bbw-optional"><?php esc_html_e( 'optional', 'bundle-boss' ); ?></span></span>
						<div class="bbw-images">
							<button type="button" class="bbw-btn bbw-btn--ghost bbw-btn--sm" id="bbw-image"><?php esc_html_e( 'Set main image', 'bundle-boss' ); ?></button>
							<button type="button" class="bbw-btn bbw-btn--ghost bbw-btn--sm" id="bbw-gallery"><?php esc_html_e( 'Add gallery images', 'bundle-boss' ); ?></button>
							<div class="bbw-thumbs" id="bbw-thumbs" title="<?php esc_attr_e( 'Click an image to remove it', 'bundle-boss' ); ?>"></div>
						</div>
					</div>
					<div class="bbw-settings">
						<div class="bbw-set">
							<span class="bbw-set-label"><?php esc_html_e( 'Layout', 'bundle-boss' ); ?></span>
							<div class="bbw-seg" id="bbw-layout">
								<?php $bbw_first = true; ?>
								<?php foreach ( bundle_boss_wizard_layouts() as $bbw_val => $bbw_label ) : ?>
									<button type="button" data-value="<?php echo esc_attr( $bbw_val ); ?>"<?php echo $bbw_first ? ' class="is-on"' : ''; ?>><?php echo esc_html( $bbw_label ); ?></button>
									<?php $bbw_first = false; ?>
								<?php endforeach; ?>
							</div>
						</div>
						<div class="bbw-set">
							<span class="bbw-set-label"><?php esc_html_e( 'Price', 'bundle-boss' ); ?></span>
							<span class="bbw-price">
								<select id="bbw-price-mode" class="bbw-price-mode">
									<option value="discount"><?php esc_html_e( 'A percentage off', 'bundle-boss' ); ?></option>
									<option value="amount"><?php echo esc_html( sprintf( /* translators: %s: currency symbol */ __( 'A set %s amount off', 'bundle-boss' ), $currency ) ); ?></option>
									<option value="fixed"><?php esc_html_e( 'One fixed price', 'bundle-boss' ); ?></option>
								</select>
								<span class="bbw-price-field" data-mode="discount"><input type="number" id="bbw-discount" min="0" max="100" value="10"> %</span>
								<span class="bbw-price-field" data-mode="amount"><?php echo esc_html( $currency ); ?>&nbsp;<input type="number" id="bbw-amount" min="0" step="0.01" placeholder="0.00"></span>
								<span class="bbw-price-field" data-mode="fixed"><?php echo esc_html( $currency ); ?>&nbsp;<input type="number" id="bbw-fixed" min="0" step="0.01" placeholder="0.00"></span>
							</span>
						</div>
						<div class="bbw-set bbw-set--tiers">
							<span class="bbw-set-label"><?php esc_html_e( 'Quantity breaks', 'bundle-boss' ); ?> <span class="bbw-optional"><?php esc_html_e( 'optional', 'bundle-boss' ); ?></span></span>
							<span class="bbw-tiers-wrap">
								<span class="bbw-tiers" id="bbw-tiers"></span>
								<button type="button" class="bbw-btn bbw-btn--ghost bbw-btn--sm" id="bbw-tier-add">+ <?php esc_html_e( 'Add a break', 'bundle-boss' ); ?></button>
							</span>
						</div>
						<div class="bbw-set">
							<span class="bbw-set-label"><?php esc_html_e( 'Multiple items', 'bundle-boss' ); ?></span>
							<select id="bbw-unit-layout" class="bbw-price-mode">
								<?php
								$bbw_unit_layouts = apply_filters(
									'bundle_boss_unit_layout_options',
									array(
										'stacked' => __( 'Stacked', 'bundle-boss' ),
										'cards'   => __( 'Compact cards', 'bundle-boss' ),
										'table'   => __( 'Table', 'bundle-boss' ),
									)
								);
								foreach ( $bbw_unit_layouts as $bbw_ul_val => $bbw_ul_label ) {
									printf( '<option value="%s">%s</option>', esc_attr( $bbw_ul_val ), esc_html( $bbw_ul_label ) );
								}
								?>
							</select>
							<span class="bbw-optional"><?php esc_html_e( 'only changes items a customer can buy several of', 'bundle-boss' ); ?></span>
						</div>
						<div class="bbw-set" id="bbw-tiles-set" hidden>
							<span class="bbw-set-label"><?php esc_html_e( 'Colour tiles', 'bundle-boss' ); ?></span>
							<select id="bbw-tile-style" class="bbw-price-mode">
								<option value="swatch"><?php esc_html_e( 'Swatches', 'bundle-boss' ); ?></option>
								<option value="swatch_name"><?php esc_html_e( 'Swatches + names', 'bundle-boss' ); ?></option>
								<option value="name"><?php esc_html_e( 'Names', 'bundle-boss' ); ?></option>
								<option value="photo"><?php esc_html_e( 'Photos', 'bundle-boss' ); ?></option>
							</select>
						</div>
						<div class="bbw-set">
							<span class="bbw-set-label"><?php esc_html_e( 'Main image', 'bundle-boss' ); ?></span>
							<select id="bbw-image-mode" class="bbw-price-mode">
								<option value="show"><?php esc_html_e( 'Show', 'bundle-boss' ); ?></option>
								<?php do_action( 'bundle_boss_main_image_options', '' ); // Pro adds "Update from the chosen colour" (hero) ?>
								<option value="hide"><?php esc_html_e( 'Hide', 'bundle-boss' ); ?></option>
							</select>
						</div>
						<div class="bbw-set">
							<span class="bbw-set-label"><?php esc_html_e( 'Shop button', 'bundle-boss' ); ?></span>
							<input type="text" id="bbw-shop-button" class="bbw-input" maxlength="40" autocomplete="off" placeholder="<?php esc_attr_e( 'Auto (fits the bundle)', 'bundle-boss' ); ?>">
							<span class="bbw-optional"><?php esc_html_e( 'label on shop listings; blank picks one to fit', 'bundle-boss' ); ?></span>
						</div>
						<?php // The whole-bundle features. Premium-gated server-side, so the free build renders nothing here (no teasers). ?>
						<?php if ( function_exists( 'bundle_boss_gift_mode_enabled' ) && bundle_boss_gift_mode_enabled() ) : ?>
						<div class="bbw-set">
							<span class="bbw-set-label"><?php esc_html_e( 'Gift options', 'bundle-boss' ); ?></span>
							<div class="bbw-seg" id="bbw-gift-toggle">
								<button type="button" data-value="off" class="is-on"><?php esc_html_e( 'Off', 'bundle-boss' ); ?></button>
								<button type="button" data-value="on"><?php esc_html_e( 'On', 'bundle-boss' ); ?></button>
							</div>
							<span class="bbw-feature-field" id="bbw-gift-fee-wrap" hidden>
								<?php esc_html_e( 'Wrap fee', 'bundle-boss' ); ?> <?php echo esc_html( $currency ); ?>&nbsp;<input type="number" id="bbw-gift-fee" class="bbw-mini" min="0" step="0.01" placeholder="0.00">
							</span>
						</div>
						<?php endif; ?>
						<?php if ( function_exists( 'bundle_boss_bogo_enabled' ) && bundle_boss_bogo_enabled() ) : ?>
						<div class="bbw-set">
							<span class="bbw-set-label"><?php esc_html_e( 'Offer', 'bundle-boss' ); ?></span>
							<div class="bbw-seg" id="bbw-bogo-toggle">
								<button type="button" data-value="off" class="is-on"><?php esc_html_e( 'None', 'bundle-boss' ); ?></button>
								<button type="button" data-value="on"><?php esc_html_e( 'Buy X, get Y', 'bundle-boss' ); ?></button>
							</div>
							<span class="bbw-feature-field" id="bbw-bogo-fields" hidden>
								<?php esc_html_e( 'Buy', 'bundle-boss' ); ?> <input type="number" id="bbw-bogo-buy" class="bbw-mini" min="1" value="1">
								<?php esc_html_e( 'get', 'bundle-boss' ); ?> <input type="number" id="bbw-bogo-get" class="bbw-mini" min="1" value="1">
								<?php esc_html_e( 'at', 'bundle-boss' ); ?> <input type="number" id="bbw-bogo-disc" class="bbw-mini" min="0" max="100" value="100"> <?php esc_html_e( '% off', 'bundle-boss' ); ?>
							</span>
						</div>
						<?php endif; ?>
					</div>
					<div class="bbw-review">
						<div class="bb-wiz-preview-empty"><?php esc_html_e( 'Building your preview…', 'bundle-boss' ); ?></div>
						<iframe class="bb-wiz-preview" title="<?php esc_attr_e( 'Bundle preview', 'bundle-boss' ); ?>" hidden></iframe>
					</div>
				</section>
			</div>

			<div class="bbw-nav">
				<button type="button" class="bbw-btn bbw-btn--ghost" id="bbw-back" hidden><?php esc_html_e( 'Back', 'bundle-boss' ); ?></button>
				<a href="#" class="bbw-finish" id="bbw-finish" hidden><?php esc_html_e( 'Finish in the editor instead', 'bundle-boss' ); ?></a>
				<span class="bbw-status" role="status"></span>
				<button type="button" class="bbw-btn bbw-btn--ghost" id="bbw-draft" hidden><?php esc_html_e( 'Save as draft', 'bundle-boss' ); ?></button>
				<button type="button" class="bbw-btn bbw-btn--primary" id="bbw-next" hidden><?php esc_html_e( 'Continue', 'bundle-boss' ); ?></button>
			</div>
		</div>
	</div>

	<style>
		#wpcontent { background: #f6f7fb; }
		.bbw-wrap { max-width: 860px; margin: 8px auto 40px; }
		.bbw-progress { display: flex; align-items: flex-start; justify-content: center; gap: 60px; margin: 8px 8px 22px; position: relative; }
		.bbw-progress::before { content: ""; position: absolute; top: 15px; left: 25%; right: 25%; height: 2px; background: #e3e5ea; z-index: 0; }
		.bbw-pstep { display: flex; flex-direction: column; align-items: center; gap: 6px; position: relative; z-index: 1; }
		.bbw-pdot { width: 32px; height: 32px; border-radius: 50%; background: #fff; border: 2px solid #d7dae0; color: #8a8f98; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; transition: all .2s; }
		.bbw-plabel { font-size: 12px; color: #8a8f98; font-weight: 600; }
		.bbw-pstep.is-done .bbw-pdot { background: #DE3F26; border-color: #DE3F26; color: #fff; }
		.bbw-pstep.is-current .bbw-pdot { border-color: #DE3F26; color: #DE3F26; box-shadow: 0 0 0 4px rgba(222,63,38,.14); }
		.bbw-pstep.is-current .bbw-plabel, .bbw-pstep.is-done .bbw-plabel { color: #1d2327; }
		.bbw-card { background: #fff; border: 1px solid #e6e7eb; border-radius: 16px; padding: 44px 48px; box-shadow: 0 6px 24px rgba(20,30,60,.06); }
		.bbw-step { display: none; animation: bbw-in .28s ease; }
		.bbw-step.is-active { display: block; }
		@keyframes bbw-in { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
		.bbw-eyebrow { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #DE3F26; margin: 0 0 6px; }
		.bbw-title { font-size: 26px; font-weight: 800; margin: 0 0 6px; color: #14161a; line-height: 1.2; }
		.bbw-title:focus { outline: none; }
		.bbw-sub { font-size: 15px; color: #646970; margin: 0 0 26px; max-width: 580px; line-height: 1.55; }
		.bbw-recipes { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
		.bbw-feedback { margin: 18px 2px 0; font-size: 12px; color: #8a8f98; }
		.bbw-feedback a { color: #DE3F26; }
		.bbw-recipe { text-align: left; background: #fff; border: 2px solid #e3e5ea; border-radius: 14px; padding: 22px; cursor: pointer; display: flex; flex-direction: column; gap: 6px; transition: all .15s; }
		.bbw-recipe:hover { border-color: #DE3F26; transform: translateY(-2px); box-shadow: 0 8px 20px rgba(222,63,38,.14); }
		.bbw-recipe .dashicons { font-size: 30px; width: 30px; height: 30px; color: #646970; margin-bottom: 6px; transition: color .15s; }
		.bbw-recipe-svg { width: 30px; height: 30px; color: #646970; margin-bottom: 6px; transition: color .15s; }
			.bbw-recipe:hover .dashicons, .bbw-recipe:hover .bbw-recipe-svg { color: #DE3F26; }
		.bbw-recipe-name { font-weight: 800; font-size: 17px; color: #14161a; }
		.bbw-recipe-desc { font-size: 13px; color: #6b7280; line-height: 1.5; }
		.bbw-field { margin-bottom: 16px; }
		.bbw-field .bbw-set-label { display: block; margin-bottom: 6px; }
		.bbw-optional { text-transform: none; letter-spacing: 0; font-weight: 500; color: #a7aaad; }
		.bbw-wrap .bbw-input { width: 100%; font-size: 18px; padding: 14px 16px; border: 2px solid #dcdfe4; border-radius: 12px; outline: none; transition: border-color .15s; }
		.bbw-textarea { font-size: 14px; padding: 10px 12px; resize: vertical; }
		.bbw-images { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
		.bbw-btn--sm { padding: 8px 14px; font-size: 13px; }
		.bbw-thumbs { display: flex; gap: 6px; flex-wrap: wrap; }
		.bbw-thumbs img { width: 44px; height: 44px; object-fit: cover; border-radius: 8px; border: 2px solid #dcdfe4; cursor: pointer; }
		.bbw-thumbs img.is-main { border-color: #DE3F26; }
		.bbw-wrap .bbw-input:focus { border-color: #DE3F26; }
		.bb-wiz-search + .select2-container .select2-selection { min-height: 46px; border-radius: 10px !important; border-color: #dcdfe4 !important; }
		.bb-wiz-search + .select2-container .select2-selection__rendered { line-height: 44px !important; }
		.bb-wiz-group-title { display: none; font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: #50575e; margin: 0 0 2px; }
		.bb-wiz-group-sub { display: none; font-size: 13px; color: #8a8f98; margin: 0 0 10px; }
		.bb-has-choice .bb-wiz-group-title, .bb-has-choice .bb-wiz-group-sub { display: block; }
		.bb-wiz-items { margin: 16px 0 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 10px; }
		.bb-wiz-item { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; border: 1px solid #e6e7eb; border-radius: 12px; padding: 10px 14px; background: #fbfbfd; }
		.bb-wiz-slot-note { flex: 1 0 100%; font-size: 12px; color: #8a8f98; line-height: 1.4; }
		.bb-wiz-slot-note a { color: #646970; }
		.bb-wiz-slot-note a:hover { color: #DE3F26; }
		.bb-wiz-item .bb-wiz-name { font-weight: 600; margin-right: auto; }
		.bb-wiz-qty { display: inline-flex; align-items: center; gap: 6px; color: #646970; font-size: 13px; white-space: nowrap; }
		.bb-wiz-qty-cap { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #8a8f98; }
		.bbw-wrap .bb-wiz-qty-input { width: 52px; height: auto; padding: 6px 8px; border: 1px solid #dcdfe4; border-radius: 6px; font-size: 14px; text-align: center; }
		.bb-wiz-qty--range { color: #8a8f94; font-weight: 600; }
		.bb-wiz-item select { border: 1px solid #dcdfe4; border-radius: 8px; padding: 6px 28px 6px 8px; font-size: 13px; max-width: none; }
		.bb-wiz-item .bb-wiz-remove { border: 0; background: transparent; color: #9aa0a8; cursor: pointer; font-size: 20px; line-height: 1; }
		.bb-wiz-item .bb-wiz-remove:hover { color: #b32d2e; }
		/* Edit mode: adding/removing products AND adding a new choice slot all
		   work; the extension controls (the choice-slot builder) stay visible. */
		.bbw-editing .bbw-feedback { display: none; } /* the create-flow feedback ask reads as clutter mid-edit */
		.bb-wiz-tag { font-size: 12px; font-weight: 600; color: #646970; background: #f0f0f1; border-radius: 999px; padding: 3px 10px; white-space: nowrap; }
		/* One setting per row, labels aligned in a fixed column — a calm,
		   consistent rhythm instead of the flex-wrap packing controls in
		   wherever they fit (which read as cramped). */
		.bbw-settings { display: flex; flex-direction: column; gap: 18px; margin: 12px 0 24px; }
		.bbw-set { display: flex; align-items: center; gap: 16px; }
		.bbw-settings .bbw-set-label { flex: 0 0 116px; }
		.bbw-set[hidden] { display: none; } /* the display:flex above would defeat the hidden attribute */
		.bbw-feature-field { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; color: #14161a; font-size: 13px; }
		.bbw-feature-field[hidden] { display: none; }
		.bbw-wrap .bbw-mini { width: 64px; height: auto; padding: 8px 10px; border: 1px solid #dcdfe4; border-radius: 8px; font-size: 14px; }
		.bbw-set--tiers { align-items: flex-start; }
		.bbw-tiers-wrap { display: flex; flex-direction: column; gap: 8px; align-items: flex-start; }
		.bbw-tiers { display: flex; flex-direction: column; gap: 8px; align-items: flex-start; }
		.bbw-tier-row { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: #14161a; }
		.bbw-tier-row .bbw-tier-rm { border: 0; background: transparent; color: #9aa0a8; cursor: pointer; font-size: 18px; line-height: 1; }
		.bbw-tier-row .bbw-tier-rm:hover { color: #b32d2e; }
		.bbw-set-label { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #8a8f98; }
		.bbw-seg { display: inline-flex; border: 1px solid #dcdfe4; border-radius: 9px; overflow: hidden; }
		.bbw-seg button { border: 0; background: #fff; padding: 8px 16px; cursor: pointer; font-weight: 600; font-size: 13px; color: #50575e; }
		.bbw-seg button.is-on { background: #DE3F26; color: #fff; }
		.bbw-price { display: inline-flex; align-items: center; gap: 12px; }
		.bbw-price-field { display: none; align-items: center; font-weight: 600; color: #14161a; }
		.bbw-price-field.is-on { display: inline-flex; }
		.bbw-price-field input { width: 92px; padding: 8px 10px; border: 1px solid #dcdfe4; border-radius: 8px; font-size: 14px; }
		/* Scoped under .bbw-wrap so this beats WordPress admin's .wp-core-ui
		   select rule (specificity 0,1,1), which otherwise flattens the radius
		   and vertical padding back to the native look. */
		.bbw-wrap select.bbw-price-mode { -webkit-appearance: none; -moz-appearance: none; appearance: none; height: auto; min-height: 0; line-height: 1.4; padding: 9px 34px 9px 12px; border: 1px solid #dcdfe4; border-radius: 10px; font-size: 14px; color: #14161a; background-color: #fff; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%23646970' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 12px center; cursor: pointer; transition: border-color .15s, box-shadow .15s; }
		.bbw-wrap select.bbw-price-mode:hover { border-color: #b7bcc2; }
		.bbw-wrap select.bbw-price-mode:focus { outline: none; border-color: #DE3F26; box-shadow: 0 0 0 3px rgba(222,63,38,.14); }
		#bbw-tier-add { padding: 6px 12px; font-size: 13px; font-weight: 600; border-width: 1px; border-radius: 8px; }
		.bbw-review { border: 1px solid #e6e7eb; border-radius: 12px; overflow: hidden; background: #fff; min-height: 380px; }
		.bb-wiz-preview { width: 100%; height: 520px; border: 0; display: block; background: #fff; }
		.bbw-editing .bb-wiz-preview { height: 720px; } /* the edit preview is the full themed page — give it room */
		.bb-wiz-preview-empty { padding: 80px 24px; text-align: center; color: #9aa0a8; }
		.bbw-nav { display: flex; align-items: center; gap: 16px; margin: 22px 8px 0; min-height: 48px; }
		.bbw-finish { color: #646970; font-size: 13px; text-decoration: none; }
		.bbw-finish:hover { color: #DE3F26; text-decoration: underline; }
		.bbw-status { color: #646970; font-size: 13px; margin-left: auto; }
		/* The gate message ("Add at least one product to continue") was easy to
		   miss as small grey text: when it blocks the step it speaks up. */
		.bbw-status.bbw-status-block { color: #B5311B; font-weight: 600; animation: bbw-nudge .35s ease; }
		@keyframes bbw-nudge { 0% { transform: translateX(0); } 30% { transform: translateX(-4px); } 60% { transform: translateX(3px); } 100% { transform: translateX(0); } }
		@media (prefers-reduced-motion: reduce) { .bbw-status.bbw-status-block { animation: none; } }
		.bbw-btn { border-radius: 10px; padding: 12px 26px; font-size: 15px; font-weight: 700; cursor: pointer; border: 2px solid transparent; }
		.bbw-btn--primary { background: #DE3F26; color: #fff; }
		.bbw-btn--primary { margin-left: auto; }
		.bbw-btn--primary:hover { background: #B5311B; }
		.bbw-btn--primary:disabled { background: #E7B3A8; cursor: default; }
		.bbw-btn--ghost { background: transparent; color: #50575e; border-color: #d7dae0; }
		.bbw-btn--ghost:hover { border-color: #8a8f98; }
		@media (max-width: 782px) { .bbw-card { padding: 28px 22px; } .bbw-recipes { grid-template-columns: 1fr; } .bbw-plabel { display: none; } .bbw-progress { margin-top: 24px; } }
	</style>

	<script>
		( function () {
			var CFG = {
				nonce: <?php echo wp_json_encode( $nonce ); ?>,
				ajax: <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,
				search: <?php echo wp_json_encode( wp_create_nonce( 'search-products' ) ); ?>,
				editId: <?php echo wp_json_encode( $edit_id ); ?>,
				editCfg: <?php echo wp_json_encode( $edit_cfg ); ?>,
				editPermalink: <?php echo wp_json_encode( $edit_id ? get_permalink( $edit_id ) : '' ); ?>,
				editorUrl: <?php echo wp_json_encode( $edit_id ? admin_url( 'post.php?post=' . $edit_id . '&action=edit' ) : '' ); ?>
			};
			var STEPS = [ 'recipe', 'products', 'review' ];
			var state = { name: '', desc: '', longDesc: '', categories: [], imageId: 0, imageUrl: '', gallery: [], items: [], layout: 'list', unitLayout: 'stacked', imageMode: 'show', shopButton: '', tileStyle: 'swatch_name', priceMode: 'discount', discount: 10, amount: 0, fixed: 0, tiers: [], recipe: '', recipeLabel: '', giftOn: false, giftFee: '', bogoOn: false, bogoBuy: 1, bogoGet: 1, bogoDiscount: 100 };
			var cur = 0, previewDirty = true, nameTouched = false, busy = false, booted = false;
			var $ = function ( s, r ) { return ( r || document ).querySelector( s ); };
			var $$ = function ( s, r ) { return Array.prototype.slice.call( ( r || document ).querySelectorAll( s ) ); };
			// A clean product title from a WooCommerce search label: drop our
			// "· has options (size, colour…)" variable-product marker and a
			// trailing "(SKU)" / "(#id)", so the item row and the suggested
			// bundle name show just the name, not the search cruft.
			function bbwCleanName( text ) {
				return ( text || '' ).replace( /\s*·\s*has options[\s\S]*$/i, '' ).replace( /\s*\([^()]*\)\s*$/, '' ).trim();
			}
			var itemsEl = $( '.bb-wiz-items' ), previewEl = $( '.bb-wiz-preview' ), emptyEl = $( '.bb-wiz-preview-empty' ),
				nextBtn = $( '#bbw-next' ), backBtn = $( '#bbw-back' ), statusEl = $( '.bbw-status' ), hintEl = $( '.bbw-recipe-hint' ), finishEl = $( '#bbw-finish' ), draftBtn = $( '#bbw-draft' );
			var t = <?php echo wp_json_encode( array(
				'continue' => __( 'Continue', 'bundle-boss' ),
				'publish'  => __( 'Publish bundle', 'bundle-boss' ),
				'saving'   => __( 'Saving…', 'bundle-boss' ),
				'need'     => __( 'Add at least one product to continue.', 'bundle-boss' ),
				'creating' => __( 'Creating…', 'bundle-boss' ),
				'building' => __( 'Building your preview…', 'bundle-boss' ),
				'perr'     => __( 'Could not build the preview.', 'bundle-boss' ),
				'cerr'     => __( 'Could not create the bundle.', 'bundle-boss' ),
				'hintDisc' => __( 'These are sold together at a discount. Add the products that go in it.', 'bundle-boss' ),
				'hintFix'  => __( 'These are sold together for one price. Add the products that go in it.', 'bundle-boss' ),
				'hintBogo' => __( 'Add the product your offer runs on. You set "buy how many, get how many" next.', 'bundle-boss' ),
				'hintKit'  => __( 'Add the products customers choose from to build their kit.', 'bundle-boss' ),
				'hintGift' => __( 'Add the products that go in the gift set.', 'bundle-boss' ),
				'hintBox'  => __( 'Add the products customers can pick from to fill their box.', 'bundle-boss' ),
				'toFixed'  => __( 'or one fixed price', 'bundle-boss' ),
				'toDisc'   => __( 'or a percentage off', 'bundle-boss' ),
				'bundle'   => __( 'Bundle', 'bundle-boss' ),
				'chooseImages' => __( 'Choose images', 'bundle-boss' ),
				'saveChanges'  => __( 'Save changes', 'bundle-boss' ),
				'included'     => __( 'Included', 'bundle-boss' ),
				'optional'     => __( 'Optional', 'bundle-boss' ),
				'choiceTag'    => __( 'Customers choose one', 'bundle-boss' ),
				/* translators: %d: how many products the customer picks */
				'choiceTagN'   => __( 'Customers choose %d', 'bundle-boss' ),
				'slotNote'     => __( 'This choice can only be edited in the full editor.', 'bundle-boss' ),
				'openEditor'   => __( 'Open the editor', 'bundle-boss' ),
				'qtyLabel'     => __( 'Qty', 'bundle-boss' )
			) ); ?>;

			// Edit mode: the wizard opens on a saved bundle. Its state is seeded
			// from the product, the recipe step is skipped, and saving updates the
			// same product in place (losslessly, via the hydration layer).
			if ( CFG.editId ) {
				Object.assign( state, CFG.editCfg || {} );
				state.recipeNoun = t.bundle;
				nameTouched = true; // never overwrite a real bundle's name with a suggestion
			}

			function showStep( i ) {
				cur = Math.max( 0, Math.min( STEPS.length - 1, i ) );
				var key = STEPS[ cur ];
				$$( '.bbw-step' ).forEach( function ( s ) { s.classList.toggle( 'is-active', s.dataset.step === key ); } );
				// Carry the chosen recipe forward as an eyebrow, so later steps remind
				// the merchant what they are building (create flow only).
				$$( '.bbw-eyebrow' ).forEach( function ( e ) { e.textContent = state.recipeLabel || ''; e.hidden = ! state.recipeLabel; } );
				$$( '.bbw-pstep' ).forEach( function ( s, idx ) {
					s.classList.toggle( 'is-current', idx === cur );
					s.classList.toggle( 'is-done', idx < cur );
					if ( idx === cur ) { s.setAttribute( 'aria-current', 'step' ); } else { s.removeAttribute( 'aria-current' ); }
				} );
				// Move focus to the new step's heading so keyboard and screen-reader
				// users land where the step begins (not on the initial page load).
				if ( booted ) {
					var heading = $( '.bbw-step[data-step="' + key + '"] .bbw-title' );
					if ( heading ) { heading.setAttribute( 'tabindex', '-1' ); heading.focus( { preventScroll: false } ); }
				}
				backBtn.hidden = CFG.editId ? cur <= 1 : cur === 0; // editing starts past the recipe step
				// The recipe step advances by picking a card, so no Continue there.
				nextBtn.hidden = key === 'recipe';
				// Escape hatch: once there's something to save, offer to bail to the
				// editor. On the review step the real Save-as-draft button takes over.
				// When editing, the link is always there and simply opens the editor.
				finishEl.hidden = CFG.editId ? false : ( key === 'recipe' || key === 'review' || state.items.length === 0 );
				draftBtn.hidden = key !== 'review' || !! CFG.editId; // no draft juggling on a live bundle
				nextBtn.textContent = key === 'review' ? ( CFG.editId ? t.saveChanges : t.publish ) : t.continue;
				statusEl.textContent = '';
				statusEl.classList.remove( 'bbw-status-block' );
				if ( key === 'review' ) { suggestName(); renderPreview(); }
			}

			// --- recipes: the pick that pre-configures everything ---
			$$( '.bbw-recipe' ).forEach( function ( card ) {
				card.addEventListener( 'click', function () {
					var picked  = card.dataset.recipe;
					var changed = !! state.recipe && state.recipe !== picked;
					// A different recipe starts its products step fresh — otherwise
					// items picked under the old recipe ride along invisibly.
					if ( changed ) { state.items.length = 0; renderItems(); }
					// A recipe OWNS its feature set: clear the feature flags to a clean
					// baseline before applying this recipe's defaults, so picking Gift
					// then BOGO (or vice-versa) can't leave the first one stuck on.
					state.giftOn = false; state.giftFee = '';
					state.bogoOn = false; state.bogoBuy = 1; state.bogoGet = 1; state.bogoDiscount = 100;
					var d = {};
					try { d = JSON.parse( card.dataset.defaults || '{}' ); } catch ( e ) {}
					Object.assign( state, d );
					state.recipe = picked;
					state.recipeNoun = card.dataset.noun || t.bundle;
						state.recipeLabel = ( card.querySelector( '.bbw-recipe-name' ) || {} ).textContent.trim() || '';
					previewDirty = true;
					// reflect the recipe in the review controls + the products hint
					syncControls();
					var recipeHint = { bogo: t.hintBogo, kit: t.hintKit, gift: t.hintGift, box: t.hintBox };
					hintEl.textContent = recipeHint[ state.recipe ] || ( state.priceMode === 'fixed' ? t.hintFix : t.hintDisc );
					showStep( 1 );
					// Tell extensions which recipe was chosen (build-a-box reshapes the
					// step; on `changed` they also clear their own step UI).
					document.dispatchEvent( new CustomEvent( 'bb-wizard-recipe', { detail: { recipe: picked, changed: changed } } ) );
				} );
			} );

			function syncControls() {
				$$( '#bbw-layout button' ).forEach( function ( b ) { b.classList.toggle( 'is-on', b.dataset.value === state.layout ); } );
				$$( '.bbw-price-field' ).forEach( function ( f ) { f.classList.toggle( 'is-on', f.dataset.mode === state.priceMode ); } );
				$( '#bbw-price-mode' ).value = state.priceMode;
				$( '#bbw-discount' ).value = state.discount;
				$( '#bbw-unit-layout' ).value = state.unitLayout;
				$( '#bbw-image-mode' ).value = state.imageMode;
				$( '#bbw-shop-button' ).value = state.shopButton;
				$( '#bbw-tile-style' ).value = state.tileStyle;
				// Colour tiles only mean something on the Quantity grid unit layout.
				$( '#bbw-tiles-set' ).hidden = state.unitLayout !== 'grid';
				// The whole-bundle features (controls exist on Pro only).
				if ( $( '#bbw-gift-toggle' ) ) {
					$$( '#bbw-gift-toggle button' ).forEach( function ( b ) { b.classList.toggle( 'is-on', ( b.dataset.value === 'on' ) === !! state.giftOn ); } );
					$( '#bbw-gift-fee-wrap' ).hidden = ! state.giftOn;
					$( '#bbw-gift-fee' ).value = state.giftFee || '';
				}
				if ( $( '#bbw-bogo-toggle' ) ) {
					$$( '#bbw-bogo-toggle button' ).forEach( function ( b ) { b.classList.toggle( 'is-on', ( b.dataset.value === 'on' ) === !! state.bogoOn ); } );
					$( '#bbw-bogo-fields' ).hidden = ! state.bogoOn;
					$( '#bbw-bogo-buy' ).value = state.bogoBuy || 1;
					$( '#bbw-bogo-get' ).value = state.bogoGet || 1;
					$( '#bbw-bogo-disc' ).value = ( state.bogoDiscount === 0 || state.bogoDiscount ) ? state.bogoDiscount : 100;
				}
			}

			function canLeave( key ) {
				if ( key === 'products' && state.items.length === 0 ) {
					// The message was there all along, in quiet grey, and read as
					// the button doing nothing. Blocking gets the emphatic class
					// (colour + a nudge), re-triggered on every blocked click.
					statusEl.textContent = t.need;
					statusEl.classList.remove( 'bbw-status-block' );
					void statusEl.offsetWidth; // restart the nudge animation
					statusEl.classList.add( 'bbw-status-block' );
					return false;
				}
				statusEl.classList.remove( 'bbw-status-block' );
				return true;
			}
			nextBtn.addEventListener( 'click', function () {
				var key = STEPS[ cur ];
				if ( ! canLeave( key ) ) { return; }
				if ( key === 'review' ) { publish( false ); return; }
				showStep( cur + 1 );
			} );
			backBtn.addEventListener( 'click', function () { showStep( cur - 1 ); } );

			// Escape hatch — save what you have as a draft and open the full editor.
			// When editing, the product already exists: the link simply opens it.
			finishEl.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				if ( CFG.editId ) { window.location.href = CFG.editorUrl; return; }
				if ( busy || ! state.items.length ) { return; }
				busy = true;
				var nameInput = $( '#bbw-name' );
				if ( nameInput && nameInput.value ) { state.name = nameInput.value; }
				if ( ! state.name ) { // draft gets a real title, not "New bundle"
					var firstP = ( state.items.find( function ( x ) { return x.type === 'product'; } ) || {} ).name || '';
					state.name = firstP ? ( firstP + ' ' + ( state.recipeNoun || t.bundle ) ) : '';
				}
				statusEl.textContent = t.creating;
				var body = new URLSearchParams();
				body.set( 'action', 'bundle_boss_wizard_publish' ); body.set( 'nonce', CFG.nonce ); body.set( 'config', JSON.stringify( state ) ); body.set( 'status', 'draft' );
				fetch( CFG.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } ).then( function ( res ) {
					if ( res && res.success && res.data && res.data.edit ) { window.location.href = res.data.edit; }
					else { statusEl.textContent = ( res && res.data && res.data.message ) || t.cerr; busy = false; }
				} ).catch( function () { statusEl.textContent = t.cerr; busy = false; } );
			} );

			// --- products ---
			function renderItems() {
				itemsEl.innerHTML = '';
				state.items.forEach( function ( it, i ) {
					// Choice slots: extensions manage their own UI in create mode; in
					// EDIT mode EXISTING slots (those carrying an opaque row) render as
					// removable rows here. A NEW slot being built has no row yet — it
					// lives in the choice-builder UI below, so skip it here to avoid
					// showing an empty duplicate.
					var isChoice = it.type === 'choice';
					var isExistingSlot = isChoice && it.row;
					if ( it.type && it.type !== 'product' && ! ( CFG.editId && isExistingSlot ) ) { return; }
					var li = document.createElement( 'li' );
					li.className = 'bb-wiz-item';
					// Qty cell: editable for a fixed item; a read-only chip for an
					// editor-set range (a "customer can buy several" item), which
					// the wizard shows but never flattens.
					var qtyCell = isChoice ? '' : ( it.qtyRange
						? '<span class="bb-wiz-qty bb-wiz-qty--range" title="<?php echo esc_attr__( 'This item has a quantity range, set in the editor.', 'bundle-boss' ); ?>"><span class="bb-wiz-qty-cap">' + t.qtyLabel + '</span>' + ( it.qty || 1 ) + '+</span>'
						: '<span class="bb-wiz-qty"><span class="bb-wiz-qty-cap">' + t.qtyLabel + '</span><input type="number" class="bb-wiz-qty-input" min="1" step="1" value="' + ( it.qty || 1 ) + '"></span>' );
					li.innerHTML = '<span class="bb-wiz-name"></span>' + qtyCell +
						( isChoice
							? '<span class="bb-wiz-tag"></span>'
							: '<select class="bb-wiz-role"><option value="included"><?php echo esc_js( __( 'Included', 'bundle-boss' ) ); ?></option><option value="optional"><?php echo esc_js( __( 'Optional', 'bundle-boss' ) ); ?></option></select>' ) +
						'<button type="button" class="bb-wiz-remove" aria-label="Remove">&times;</button>';
					li.querySelector( '.bb-wiz-name' ).textContent = it.name || t.bundle;
					if ( isChoice ) {
						// A pick-many (box) choice shows its count; pick-one shows "one".
						var tagText = t.choiceTag;
						if ( it.row && ( it.row.select_mode === 'box' || ( parseInt( it.row.box_max, 10 ) || 0 ) > 1 ) ) {
							var pickN = Math.max( parseInt( it.row.box_min, 10 ) || 0, parseInt( it.row.box_max, 10 ) || 0 );
							if ( pickN > 1 ) { tagText = t.choiceTagN.replace( '%d', pickN ); }
						}
						li.querySelector( '.bb-wiz-tag' ).textContent = tagText;
						// An existing choice can carry options, limits or pack sizes the
						// wizard does not show, so it is edited in the full editor, not here.
						if ( isExistingSlot ) {
							var note = document.createElement( 'span' );
							note.className = 'bb-wiz-slot-note';
							note.textContent = t.slotNote + ' ';
							if ( CFG.editorUrl ) {
								var a = document.createElement( 'a' );
								a.href = CFG.editorUrl; a.target = '_blank'; a.rel = 'noopener';
								a.textContent = t.openEditor;
								note.appendChild( a );
							}
							li.appendChild( note );
						}
					} else {
						li.querySelector( '.bb-wiz-role' ).value = it.role;
						li.querySelector( '.bb-wiz-role' ).addEventListener( 'change', function ( e ) { state.items[ i ].role = e.target.value; previewDirty = true; } );
						var qi = li.querySelector( '.bb-wiz-qty-input' );
						if ( qi ) { qi.addEventListener( 'input', function ( e ) { state.items[ i ].qty = Math.max( 1, parseInt( e.target.value, 10 ) || 1 ); previewDirty = true; } ); }
					}
					li.querySelector( '.bb-wiz-remove' ).addEventListener( 'click', function () { state.items.splice( i, 1 ); renderItems(); previewDirty = true; } );
					itemsEl.appendChild( li );
				} );
				if ( finishEl ) { finishEl.hidden = ( STEPS[ cur ] === 'recipe' || state.items.length === 0 ); }
			}
			jQuery( '.bb-wiz-search' ).selectWoo( {
				ajax: { url: CFG.ajax, dataType: 'json', delay: 250,
					data: function ( params ) { return { term: params.term, action: 'woocommerce_json_search_products', security: CFG.search, exclude_type: 'bundle', bb_wizard: 1 }; },
					processResults: function ( data ) { var r = []; jQuery.each( data, function ( id, text ) { r.push( { id: id, text: text } ); } ); return { results: r }; } },
				placeholder: '<?php echo esc_js( __( 'Search for a product…', 'bundle-boss' ) ); ?>', minimumInputLength: 1
			} ).on( 'select2:select', function ( e ) {
				var d = e.params.data;
				if ( ! state.items.some( function ( x ) { return String( x.id ) === String( d.id ); } ) ) {
					state.items.push( { id: d.id, name: bbwCleanName( d.text ), role: 'included', type: 'product' } );
					renderItems(); previewDirty = true;
				}
				jQuery( this ).val( null ).trigger( 'change' );
			} );

			// --- review: name + compact controls ---
			function suggestName() {
				if ( CFG.editId || nameTouched || $( '#bbw-name' ).value ) { return; }
				var first = ( state.items.find( function ( x ) { return x.type === 'product'; } ) || {} ).name || '';
				$( '#bbw-name' ).value = first ? ( first + ' ' + state.recipeNoun ) : state.recipeNoun;
			}
			$( '#bbw-name' ).addEventListener( 'input', function ( e ) { nameTouched = true; state.name = e.target.value; } );
			$( '#bbw-desc' ).addEventListener( 'input', function ( e ) { state.desc = e.target.value; } );
			$( '#bbw-longdesc' ).addEventListener( 'input', function ( e ) { state.longDesc = e.target.value; } );
			jQuery( '#bbw-cats' ).selectWoo( { placeholder: '<?php echo esc_js( __( 'Choose one or more…', 'bundle-boss' ) ); ?>', width: '100%', closeOnSelect: false } )
				.on( 'change', function () { state.categories = ( jQuery( this ).val() || [] ).map( function ( v ) { return parseInt( v, 10 ); } ); } );

			// Optional main image + gallery via the standard WordPress picker.
			function renderThumbs() {
				var box = $( '#bbw-thumbs' );
				box.innerHTML = '';
				function thumb( url, isMain, onRemove ) {
					var im = document.createElement( 'img' );
					im.src = url; if ( isMain ) { im.className = 'is-main'; }
					im.addEventListener( 'click', onRemove );
					box.appendChild( im );
				}
				if ( state.imageId ) { thumb( state.imageUrl, true, function () { state.imageId = 0; state.imageUrl = ''; renderThumbs(); } ); }
				state.gallery.forEach( function ( g, i ) { thumb( g.url, false, function () { state.gallery.splice( i, 1 ); renderThumbs(); } ); } );
			}
			function pickMedia( multiple, onPick ) {
				if ( ! window.wp || ! wp.media ) { return; }
				var frame = wp.media( { title: t.chooseImages, multiple: multiple, library: { type: 'image' } } );
				frame.on( 'select', function () { onPick( frame.state().get( 'selection' ).toJSON() ); } );
				frame.open();
			}
			$( '#bbw-image' ).addEventListener( 'click', function () {
				pickMedia( false, function ( sel ) {
					if ( sel[ 0 ] ) { state.imageId = sel[ 0 ].id; state.imageUrl = ( sel[ 0 ].sizes && sel[ 0 ].sizes.thumbnail ? sel[ 0 ].sizes.thumbnail.url : sel[ 0 ].url ); renderThumbs(); }
				} );
			} );
			$( '#bbw-gallery' ).addEventListener( 'click', function () {
				pickMedia( true, function ( sel ) {
					sel.forEach( function ( a ) {
						if ( a.id !== state.imageId && ! state.gallery.some( function ( g ) { return g.id === a.id; } ) ) {
							state.gallery.push( { id: a.id, url: ( a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url ) } );
						}
					} );
					renderThumbs();
				} );
			} );
			$$( '#bbw-layout button' ).forEach( function ( b ) {
				b.addEventListener( 'click', function () { state.layout = b.dataset.value; syncControls(); previewDirty = true; renderPreview(); } );
			} );
			$( '#bbw-price-mode' ).addEventListener( 'change', function ( e ) { state.priceMode = e.target.value; syncControls(); previewDirty = true; renderPreview(); } );
			$( '#bbw-unit-layout' ).addEventListener( 'change', function ( e ) { state.unitLayout = e.target.value; syncControls(); previewDirty = true; renderPreview(); } );
			$( '#bbw-tile-style' ).addEventListener( 'change', function ( e ) { state.tileStyle = e.target.value; previewDirty = true; renderPreview(); } );
			$( '#bbw-image-mode' ).addEventListener( 'change', function ( e ) { state.imageMode = e.target.value; previewDirty = true; renderPreview(); } );
			$( '#bbw-shop-button' ).addEventListener( 'input', function ( e ) { state.shopButton = e.target.value; } );
			// The whole-bundle features (Pro): toggles re-render, values mark dirty.
			if ( $( '#bbw-gift-toggle' ) ) {
				$$( '#bbw-gift-toggle button' ).forEach( function ( b ) {
					b.addEventListener( 'click', function () { state.giftOn = b.dataset.value === 'on'; syncControls(); previewDirty = true; renderPreview(); } );
				} );
				$( '#bbw-gift-fee' ).addEventListener( 'input', function ( e ) { state.giftFee = e.target.value; previewDirty = true; } );
				$( '#bbw-gift-fee' ).addEventListener( 'change', renderPreview );
			}
			if ( $( '#bbw-bogo-toggle' ) ) {
				$$( '#bbw-bogo-toggle button' ).forEach( function ( b ) {
					b.addEventListener( 'click', function () { state.bogoOn = b.dataset.value === 'on'; syncControls(); previewDirty = true; renderPreview(); } );
				} );
				[ [ '#bbw-bogo-buy', 'bogoBuy' ], [ '#bbw-bogo-get', 'bogoGet' ], [ '#bbw-bogo-disc', 'bogoDiscount' ] ].forEach( function ( pair ) {
					$( pair[ 0 ] ).addEventListener( 'input', function ( e ) { state[ pair[ 1 ] ] = e.target.value; previewDirty = true; } );
					$( pair[ 0 ] ).addEventListener( 'change', renderPreview );
				} );
			}
			// Quantity breaks (core price tiers): "buy N+, save X%".
			function renderTiers() {
				var box = $( '#bbw-tiers' );
				box.innerHTML = '';
				state.tiers.forEach( function ( t, i ) {
					var row = document.createElement( 'span' );
					row.className = 'bbw-tier-row';
					row.innerHTML = '<?php echo esc_js( __( 'Buy', 'bundle-boss' ) ); ?> <input type="number" class="bbw-mini t-min" min="2" step="1" value="' + ( t.minQty || 2 ) + '">+ <?php echo esc_js( __( 'save', 'bundle-boss' ) ); ?> <input type="number" class="bbw-mini t-pct" min="1" max="100" step="1" value="' + ( t.discount || 5 ) + '">% <button type="button" class="bbw-tier-rm" aria-label="<?php echo esc_attr__( 'Remove', 'bundle-boss' ); ?>">&times;</button>';
					row.querySelector( '.t-min' ).addEventListener( 'input', function ( e ) { state.tiers[ i ].minQty = Math.max( 2, parseInt( e.target.value, 10 ) || 2 ); previewDirty = true; } );
					row.querySelector( '.t-pct' ).addEventListener( 'input', function ( e ) { state.tiers[ i ].discount = Math.max( 0, Math.min( 100, parseFloat( e.target.value ) || 0 ) ); previewDirty = true; } );
					row.querySelector( '.bbw-tier-rm' ).addEventListener( 'click', function () { state.tiers.splice( i, 1 ); renderTiers(); previewDirty = true; } );
					box.appendChild( row );
				} );
			}
			$( '#bbw-tier-add' ).addEventListener( 'click', function () { state.tiers.push( { minQty: 2, discount: 5 } ); renderTiers(); previewDirty = true; } );
			$( '#bbw-discount' ).addEventListener( 'input', function ( e ) { state.discount = e.target.value; previewDirty = true; } );
			$( '#bbw-amount' ).addEventListener( 'input', function ( e ) { state.amount = e.target.value; previewDirty = true; } );
			$( '#bbw-fixed' ).addEventListener( 'input', function ( e ) { state.fixed = e.target.value; previewDirty = true; } );
			$( '#bbw-discount' ).addEventListener( 'change', renderPreview );
			$( '#bbw-amount' ).addEventListener( 'change', renderPreview );
			$( '#bbw-fixed' ).addEventListener( 'change', renderPreview );
			$( '#bbw-name' ).addEventListener( 'change', function () { previewDirty = true; } );

			function renderPreview() {
				if ( STEPS[ cur ] !== 'review' ) { return; }
				if ( ! previewDirty && ( previewEl.srcdoc || previewEl.src ) ) { return; }
				state.name = $( '#bbw-name' ).value;
				emptyEl.hidden = false; previewEl.hidden = true; emptyEl.textContent = t.building;
				if ( CFG.editId ) {
					// Editing: preview the WHOLE themed product page, with the pending
					// changes injected into it — so you see the bundle in context
					// (header, title, tabs, related) and layout/pricing update live.
					var eb = new URLSearchParams();
					eb.set( 'action', 'bundle_boss_wizard_full_preview' ); eb.set( 'nonce', CFG.nonce ); eb.set( 'config', JSON.stringify( state ) ); eb.set( 'edit_id', CFG.editId );
					fetch( CFG.ajax, { method: 'POST', body: eb, credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } ).then( function ( res ) {
						if ( res && res.success && res.data && res.data.url ) {
							emptyEl.hidden = true; previewEl.hidden = false;
							previewEl.removeAttribute( 'srcdoc' );
							previewEl.src = res.data.url;
							previewDirty = false;
						} else { emptyEl.textContent = ( res && res.data && res.data.message ) || t.perr; }
					} ).catch( function () { emptyEl.textContent = t.perr; } );
					return;
				}
				var body = new URLSearchParams();
				body.set( 'action', 'bundle_boss_wizard_preview' ); body.set( 'nonce', CFG.nonce ); body.set( 'config', JSON.stringify( state ) );
				fetch( CFG.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } ).then( function ( res ) {
					if ( res && res.success && res.data && typeof res.data.html === 'string' ) { emptyEl.hidden = true; previewEl.hidden = false; previewEl.srcdoc = res.data.html; previewDirty = false; }
					else { emptyEl.textContent = ( res && res.data && res.data.message ) || t.perr; }
				} ).catch( function () { emptyEl.textContent = t.perr; } );
			}

			function publish( asDraft ) {
				if ( busy ) { return; }
				busy = true;
				state.name = $( '#bbw-name' ).value;
				statusEl.textContent = asDraft ? t.saving : t.creating; nextBtn.disabled = true; draftBtn.disabled = true;
				var body = new URLSearchParams();
				body.set( 'action', 'bundle_boss_wizard_publish' ); body.set( 'nonce', CFG.nonce ); body.set( 'config', JSON.stringify( state ) );
				if ( CFG.editId ) { body.set( 'edit_id', CFG.editId ); }
				if ( asDraft ) { body.set( 'status', 'draft' ); }
				fetch( CFG.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } ).then( function ( res ) {
					if ( res && res.success && res.data && res.data.edit ) { window.location.href = res.data.edit; }
					else { statusEl.textContent = ( res && res.data && res.data.message ) || t.cerr; nextBtn.disabled = false; draftBtn.disabled = false; busy = false; }
				} ).catch( function () { statusEl.textContent = t.cerr; nextBtn.disabled = false; draftBtn.disabled = false; busy = false; } );
			}
			draftBtn.addEventListener( 'click', function () { publish( true ); } );

			// Extension seam (unchanged API): features add controls into .bb-wiz-extra
			// inside the Products step and push entries onto state.items.
			window.bbWizard = { state: state, refresh: function () { renderItems(); previewDirty = true; }, extra: $( '.bb-wiz-extra' ), searchNonce: CFG.search, ajax: CFG.ajax, cleanName: bbwCleanName };
			document.dispatchEvent( new CustomEvent( 'bb-wizard-ready' ) );

			if ( CFG.editId ) {
				// Prefill the review controls from the seeded state and start past
				// the recipe step (editing is not choosing a starting point).
				var rp = $( '.bbw-pstep[data-step="recipe"]' );
				if ( rp ) { rp.style.display = 'none'; }
				$( '#bbw-name' ).value = state.name || '';
				$( '#bbw-desc' ).value = state.desc || '';
				$( '#bbw-longdesc' ).value = state.longDesc || '';
				$( '#bbw-amount' ).value = state.amount || '';
				$( '#bbw-fixed' ).value = state.fixed || '';
				if ( state.categories && state.categories.length ) {
					jQuery( '#bbw-cats' ).val( state.categories.map( String ) ).trigger( 'change' );
				}
				finishEl.textContent = <?php echo wp_json_encode( __( 'Open in the full editor', 'bundle-boss' ) ); ?>;
				finishEl.href = CFG.editorUrl;
				syncControls();
				renderThumbs();
				renderItems();
				renderTiers();
				showStep( 1 );
			} else {
				showStep( 0 );
			}
			booted = true;
		} )();
	</script>
	<?php
}

// -----------------------------------------------------------------
// Recipes — the heart of the wizard. Instead of a blank form, the merchant
// picks WHAT they are making and the recipe pre-configures the rest (layout,
// pricing, structure), so they mostly just add products. Filterable, so a
// feature registers its own recipe (build-a-box, BOGO, gift) exactly like the
// choice-slot step plugs into the save/preview seams.
//
// A recipe: label, one-line desc, dashicon, and `defaults` merged into the
// wizard state on pick. `premium` recipes only appear when the builder is
// active (the file that registers them is stripped from the free build).
// -----------------------------------------------------------------

function bundle_boss_wizard_recipes(): array {
	$recipes = array(
		'discount' => array(
			'label'    => __( 'Discounted set', 'bundle-boss' ),
			'desc'     => __( 'A few products sold together for a percentage off.', 'bundle-boss' ),
			'svg'      => 'M6.9 4.6a2.9 2.9 0 1 0 0 5.8 2.9 2.9 0 0 0 0-5.8zM17.1 13.6a2.9 2.9 0 1 0 0 5.8 2.9 2.9 0 0 0 0-5.8zM17.5 3.3 3.9 19.5l2.1 1.8L19.6 5.1z', // a percent sign: the one true discount glyph (no dashicon exists for it)
			'noun'     => __( 'Set', 'bundle-boss' ),
			'defaults' => array( 'priceMode' => 'discount', 'discount' => 10, 'layout' => 'list' ),
		),
		'fixed'    => array(
			'label'    => __( 'Fixed-price kit', 'bundle-boss' ),
			'desc'     => __( 'A set of products for one simple price.', 'bundle-boss' ),
			'icon'     => 'tag', // a price tag is a fixed printed price
			'noun'     => __( 'Kit', 'bundle-boss' ),
			'defaults' => array( 'priceMode' => 'fixed', 'layout' => 'list' ),
		),
	);

	/**
	 * Register a recipe. Each is
	 * [ label, desc, icon, defaults[], (optional) noun ].
	 */
	return (array) apply_filters( 'bundle_boss_wizard_recipes', $recipes );
}

// -----------------------------------------------------------------
// Config → in-memory product (for the preview) and config → $_POST (for the
// save). These two mappers are the extension points: a feature filters them to
// add its own behaviour without editing this file.
// -----------------------------------------------------------------

/** Sanitised item rows { product_id, quantity, min/max, optional } from the wizard config. */
function bundle_boss_wizard_items( array $config ): array {
	$items = array();
	foreach ( (array) ( $config['items'] ?? array() ) as $it ) {
		$pid = (int) ( $it['id'] ?? 0 );
		if ( ! $pid ) {
			continue;
		}
		$qty     = max( 1, (int) ( $it['qty'] ?? 1 ) );
		$items[] = array(
			'product_id'   => $pid,
			'quantity'     => $qty,
			'min_quantity' => $qty,
			'max_quantity' => $qty,
			'optional'     => ( 'optional' === ( $it['role'] ?? 'included' ) ),
		);
	}
	return $items;
}

/**
 * Whether the config has anything to build. Fixed products count natively;
 * extension-owned entries (choice slots, boxes) vote through the filter, so a
 * choice-only or box-only bundle isn't wrongly rejected as empty.
 */
function bundle_boss_wizard_has_items( array $config ): bool {
	$has = ! empty( bundle_boss_wizard_items( $config ) );
	return (bool) apply_filters( 'bundle_boss_wizard_has_items', $has, $config );
}

/** The wizard's pricing mode, coerced to one the editor understands. */
function bundle_boss_wizard_price_mode( array $config ): string {
	$mode = (string) ( $config['priceMode'] ?? 'discount' );
	return in_array( $mode, array( 'discount', 'amount', 'fixed' ), true ) ? $mode : 'discount';
}

/**
 * Layouts the wizard offers, as [ value => label ] — DERIVED from the one
 * layout registry (bundle_boss_layout_choices), filtered to layouts whose
 * static_preview flag says they render truthfully without their JavaScript.
 * Nothing is declared here: register a layout once in the registry and the
 * editor, the wizard and renderability all pick it up together. The wizard
 * filter remains for deliberate overrides only.
 */
function bundle_boss_wizard_layouts(): array {
	// Every registered layout is offered. The JS-driven layouts (Stepper,
	// Configurator) render meaningfully under the previewing flag — verified:
	// the template prints their static shells with the items visible — so the
	// old static_preview gate no longer holds anything back.
	$layouts = array();
	foreach ( bundle_boss_layout_choices() as $value => $choice ) {
		$layouts[ $value ] = (string) ( $choice['label'] ?? $value );
	}
	return (array) apply_filters( 'bundle_boss_wizard_layouts', $layouts );
}

/** The wizard's layout, coerced to one that is actually offered. */
function bundle_boss_wizard_layout( array $config ): string {
	$layout = (string) ( $config['layout'] ?? 'list' );
	return array_key_exists( $layout, bundle_boss_wizard_layouts() ) ? $layout : 'list';
}

/** Build an UNSAVED bundle object from the wizard config, for the live preview. */
function bundle_boss_wizard_preview_product( array $config ): Bundle_Boss_Product_Bundle {
	$product = new Bundle_Boss_Product_Bundle();
	$product->set_name( '' !== ( $config['name'] ?? '' ) ? sanitize_text_field( $config['name'] ) : __( 'Your bundle', 'bundle-boss' ) );
	$layout = bundle_boss_wizard_layout( $config );
	$product->set_bundle_items( bundle_boss_wizard_items( $config ) );
	$product->set_bundle_layout( $layout );
	$product->set_bundle_unit_layout( in_array( $config['unitLayout'] ?? '', array( 'stacked', 'cards', 'table', 'grid' ), true ) ? $config['unitLayout'] : 'stacked' );
	$product->set_bundle_grid_tile_style( in_array( $config['tileStyle'] ?? '', array( 'swatch', 'swatch_name', 'name', 'photo' ), true ) ? $config['tileStyle'] : 'swatch_name' );
	$product->update_meta_data( '_bundle_main_image_mode', in_array( $config['imageMode'] ?? '', array( 'hero', 'hide' ), true ) ? $config['imageMode'] : 'show' );
	$product->update_meta_data( '_bundle_shop_button_text', sanitize_text_field( (string) ( $config['shopButton'] ?? '' ) ) );
	// The chosen main image, so the preview can mock the page anatomy with it.
	$preview_image = absint( $config['imageId'] ?? 0 );
	if ( $preview_image && 'attachment' === get_post_type( $preview_image ) ) {
		$product->set_image_id( $preview_image );
	}

	$mode = bundle_boss_wizard_price_mode( $config );
	$product->set_bundle_pricing_mode( $mode );
	if ( 'fixed' === $mode ) {
		$product->set_bundle_fixed_price( max( 0, (float) ( $config['fixed'] ?? 0 ) ) );
	} elseif ( 'amount' === $mode ) {
		$product->set_bundle_discount_amount( max( 0, (float) ( $config['amount'] ?? 0 ) ) );
	} else {
		$product->set_bundle_discount( max( 0, min( 100, (float) ( $config['discount'] ?? 0 ) ) ) );
	}

	// Extension seam: a feature (choice slots, grid, …) shapes the preview here.
	return apply_filters( 'bundle_boss_wizard_preview_product', $product, $config );
}

/**
 * The bundle_items rows for an EDIT session's item list. An item that carries
 * its opaque hydrated `row` passes through untouched (choice slots keep their
 * whole config, products keep their personalisation) apart from the one field
 * the wizard exposes, the included/optional role. A newly added product (no
 * row yet) becomes the same simple row the create flow posts. An empty result
 * means "leave the bundle's items alone" — the caller keeps the hydrated set.
 *
 * @return array<int,array<string,mixed>>
 */
function bundle_boss_wizard_edit_item_rows( array $config ): array {
	$rows = array();
	foreach ( (array) ( $config['items'] ?? array() ) as $it ) {
		if ( ! is_array( $it ) ) {
			continue;
		}
		if ( ! empty( $it['row'] ) && is_array( $it['row'] ) ) {
			$row = $it['row'];
			if ( ( $it['type'] ?? 'product' ) === 'product' ) {
				if ( ( $it['role'] ?? 'included' ) === 'optional' ) {
					$row['optional'] = 'yes';
				} else {
					unset( $row['optional'] );
				}
				// Fixed quantity is wizard-editable; a range rides through
				// untouched (editor-owned), so we only rewrite non-range items.
				if ( empty( $it['qtyRange'] ) && isset( $it['qty'] ) ) {
					$q                   = max( 1, (int) $it['qty'] );
					$row['quantity']     = $q;
					$row['min_quantity'] = $q;
					$row['max_quantity'] = $q;
				}
			}
			$rows[] = $row;
			continue;
		}
		$pid = absint( $it['id'] ?? 0 );
		if ( ! $pid ) {
			// A NEW slot added while editing (a choice group with options but no
			// opaque row): a feature converts it to a real bundle_items row.
			$slot = apply_filters( 'bundle_boss_wizard_edit_slot_row', null, $it );
			if ( is_array( $slot ) ) {
				$rows[] = $slot;
			}
			continue;
		}
		$q       = max( 1, (int) ( $it['qty'] ?? 1 ) );
		$rows[] = array(
			'product_id'   => $pid,
			'min_quantity' => $q,
			'max_quantity' => $q,
			'optional'     => ( ( $it['role'] ?? '' ) === 'optional' ) ? 'yes' : '',
		);
	}
	return $rows;
}

/**
 * The edit-mode preview: the saved bundle with the wizard's PENDING changes
 * applied to a fresh in-memory instance — the same hydrate-then-overlay the
 * real save uses, minus the save. The bundle's own items (choice slots,
 * personalisation) render untouched while layout/pricing/name reflect the
 * wizard's current state.
 */
function bundle_boss_wizard_edit_preview_product( Bundle_Boss_Product_Bundle $existing, array $config ): Bundle_Boss_Product_Bundle {
	$hydrated = bundle_boss_hydrate_post_from_bundle( $existing );
	$wizard   = bundle_boss_wizard_save_fields( $config );
	// Items: the edit session's list (opaque rows + any new products). An
	// empty list means the config carried none — keep the bundle's own.
	$rows = bundle_boss_wizard_edit_item_rows( $config );
	if ( $rows ) {
		$wizard['bundle_items']       = $rows;
		$wizard['bundle_items_count'] = count( $rows );
	} else {
		unset( $wizard['bundle_items'], $wizard['bundle_items_count'] );
	}

	$saved_post = $_POST;
	/** Documented on the save path below: features veto their own keys. */
	$_POST   = apply_filters( 'bundle_boss_wizard_edit_post', array_merge( $hydrated, $wizard ), $config, $existing->get_id() ); // phpcs:ignore WordPress.Security.NonceVerification
	$preview = wc_get_product_object( 'bundle', $existing->get_id() ); // a fresh instance, never saved
	bundle_boss_apply_posted_product_meta( $preview );
	$_POST = $saved_post;

	if ( '' !== ( $config['name'] ?? '' ) ) {
		$preview->set_name( sanitize_text_field( $config['name'] ) );
	}
	// The same feature seam the create preview uses (gift badge, BOGO banner).
	// Flag the edit context so the choice/box preview handlers stand down —
	// their slots are already materialised above via the item rows, and adding
	// them again would double-render the slot in the preview.
	$config['_editing'] = true;
	return apply_filters( 'bundle_boss_wizard_preview_product', $preview, $config );
}

/** The $_POST the product editor expects, built from the wizard config, for the save. */
function bundle_boss_wizard_save_fields( array $config ): array {
	$mode   = bundle_boss_wizard_price_mode( $config );
	$items  = bundle_boss_wizard_items( $config );
	// bundle_items expects string flags; mirror the editor's row shape. Carry
	// the per-item quantity through (bundle_boss_wizard_items set it) — do not
	// re-flatten it to 1.
	$rows   = array();
	foreach ( $items as $it ) {
		$rows[] = array(
			'product_id'   => $it['product_id'],
			'quantity'     => $it['quantity'],
			'min_quantity' => $it['min_quantity'],
			'max_quantity' => $it['max_quantity'],
			'optional'     => $it['optional'] ? 'yes' : '',
		);
	}
	$layout      = bundle_boss_wizard_layout( $config );
	$unit_layout = in_array( $config['unitLayout'] ?? '', array( 'stacked', 'cards', 'table', 'grid' ), true ) ? $config['unitLayout'] : 'stacked';
	$image_mode  = in_array( $config['imageMode'] ?? '', array( 'show', 'hero', 'hide' ), true ) ? $config['imageMode'] : 'show';
	$tile_style  = in_array( $config['tileStyle'] ?? '', array( 'swatch', 'swatch_name', 'name', 'photo' ), true ) ? $config['tileStyle'] : 'swatch_name';
	$fields = array(
		'product-type'            => 'bundle',
		'_bundle_layout'          => $layout,
		'_bundle_unit_layout'     => $unit_layout,
		'_bundle_main_image_mode' => $image_mode,
		'_bundle_shop_button_text' => sanitize_text_field( (string) ( $config['shopButton'] ?? '' ) ),
		'_bundle_grid_tile_style' => $tile_style,
		'_bundle_pricing_mode' => $mode,
		'_bundle_discount'        => 'discount' === $mode ? (float) ( $config['discount'] ?? 0 ) : 0,
		'_bundle_discount_amount' => 'amount' === $mode ? (float) ( $config['amount'] ?? 0 ) : 0,
		'_bundle_fixed_price'     => 'fixed' === $mode ? (float) ( $config['fixed'] ?? 0 ) : 0,
		'bundle_items_count'   => count( $rows ),
		'bundle_items'         => $rows,
	);

	// Quantity breaks (core price tiers). Emitted whenever the config carries
	// the key — always, in a real session — so an empty set clears them on edit.
	if ( array_key_exists( 'tiers', $config ) ) {
		$tiers = array();
		foreach ( (array) $config['tiers'] as $t ) {
			$min = (int) ( $t['minQty'] ?? 0 );
			$pct = (float) ( $t['discount'] ?? 0 );
			if ( $min >= 2 && $pct > 0 ) {
				$tiers[] = array( 'min_qty' => $min, 'discount_pct' => min( 100.0, $pct ) );
			}
		}
		$fields['_bundle_price_tiers'] = $tiers;
	}

	// Extension seam: a feature adds its own posted fields here.
	return apply_filters( 'bundle_boss_wizard_save_fields', $fields, $config );
}

// -----------------------------------------------------------------
// AJAX: preview (no product saved) and publish (creates the real product).
// -----------------------------------------------------------------

add_action( 'wp_ajax_bundle_boss_wizard_preview', 'bundle_boss_wizard_ajax_preview' );
function bundle_boss_wizard_ajax_preview(): void {
	$config  = bundle_boss_wizard_read_config();
	$edit_id = absint( wp_unslash( $_POST['edit_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read_config() verified the wizard nonce.

	if ( $edit_id ) {
		// Editing: preview the REAL bundle with the pending changes overlaid in
		// memory — full fidelity (choice slots, personalisation, tiers all
		// render), pending layout/pricing reflected, nothing saved.
		$existing = wc_get_product( $edit_id );
		if ( ! $existing || ! $existing->is_type( 'bundle' ) || ! current_user_can( 'edit_product', $edit_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That bundle could not be previewed.', 'bundle-boss' ) ) );
		}
		$preview = bundle_boss_wizard_edit_preview_product( $existing, $config );
	} else {
		if ( ! bundle_boss_wizard_has_items( $config ) ) {
			wp_send_json_error( array( 'message' => __( 'Add a product first.', 'bundle-boss' ) ) );
		}
		$preview = bundle_boss_wizard_preview_product( $config );
	}

	// Swap the global $product so the front-end template renders our in-memory
	// bundle, capture it, then restore — nothing is persisted. The previewing
	// flag lets renderers swap JS-driven parts for static ones (e.g. choice
	// slots print their option cards instead of "Loading options…").
	$prev_global        = $GLOBALS['product'] ?? null;
	$GLOBALS['product'] = $preview;
	bundle_boss_wizard_previewing( true );
	ob_start();
	wc_get_template( 'single-product/add-to-cart/bundle.php' );
	$component = (string) ob_get_clean();
	bundle_boss_wizard_previewing( false );
	$GLOBALS['product'] = $prev_global;

	$image_id = (int) $preview->get_image_id();
	wp_send_json_success(
		array(
			'html' => bundle_boss_wizard_preview_document(
				$component,
				bundle_boss_effective_layout( $preview ),
				array(
					'image_mode' => in_array( $config['imageMode'] ?? '', array( 'show', 'hero', 'hide' ), true ) ? $config['imageMode'] : 'show',
					'image_url'  => $image_id ? (string) wp_get_attachment_image_url( $image_id, 'medium' ) : '',
				)
			),
		)
	);
}

/**
 * The bundle component CSS (bundle.css + cart.css), read once per request for
 * inlining into the preview iframe. Uses WP_Filesystem — the approved reader —
 * so no direct file function and no linked stylesheet the sniffs would flag.
 */
function bundle_boss_wizard_preview_css(): string {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	global $wp_filesystem;
	WP_Filesystem();
	$cache = '';
	// The premium layout/feature styles ship in their own files; inline them
	// when present so Configurator/Stepper/box previews aren't unstyled. The
	// free build simply doesn't have them.
	foreach ( array( 'css/bundle.css', 'css/cart.css', 'css/configurator__premium_only.css', 'css/build-a-box__premium_only.css' ) as $rel ) {
		$path = BUNDLE_BOSS_PATH . $rel;
		if ( $wp_filesystem && $wp_filesystem->exists( $path ) ) {
			$cache .= (string) $wp_filesystem->get_contents( $path ) . "\n";
		}
	}
	return $cache;
}

/** Wrap the component HTML in a minimal, CSS-isolated document for the iframe. */
/**
 * The layout's own front-end script, inlined for the preview iframe. The Pro
 * layouts are progressive enhancements — without their JS they deliberately
 * degrade to a plain list, which made the preview misrepresent them (all
 * cards stacked, no pills, no panes). Both scripts are small, vanilla and
 * dependency-free, so running the real thing inside the preview document
 * shows the layout truthfully. Empty for layouts that need no script, and in
 * the free build the premium files simply don't exist.
 */
function bundle_boss_wizard_preview_layout_js( string $layout ): string {
	$files = array(
		'stepper'      => 'js/stepper__premium_only.js',
		'configurator' => 'js/configurator__premium_only.js',
	);
	if ( ! isset( $files[ $layout ] ) ) {
		return '';
	}
	$path = BUNDLE_BOSS_PATH . $files[ $layout ];
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	global $wp_filesystem;
	WP_Filesystem();
	if ( ! $wp_filesystem || ! $wp_filesystem->exists( $path ) ) {
		return '';
	}
	// The configurator formats money off these globals (with safe fallbacks).
	$stubs = 'window.bundleBoss = window.bundleBoss || ' . wp_json_encode(
		array(
			'currencySymbol' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES ),
			'decimals'       => wc_get_price_decimals(),
		)
	) . ';window.bundleBossConfigurator = window.bundleBossConfigurator || { i18n: {} };';
	return '<script>' . $stubs . (string) $wp_filesystem->get_contents( $path ) . '</script>';
}

function bundle_boss_wizard_preview_document( string $component, string $layout = '', array $args = array() ): string {
	$brand = function_exists( 'bundle_boss_brand_colour_css' ) ? bundle_boss_brand_colour_css() : '';

	$doc  = '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8">';
	$doc .= '<meta name="viewport" content="width=device-width, initial-scale=1">';
	// The bundle component's stylesheets, INLINED: the preview is a self-contained
	// iframe document, so its CSS is embedded, not linked. A linked sheet cannot be
	// enqueued into an iframe; inlining is the correct delivery here.
	$doc .= '<style>' . bundle_boss_wizard_preview_css() . '</style>';
	// Static preview: hide the interactive total + add-to-cart bar (it is
	// JS-driven and would read a misleading zero), and mute any live controls.
	$doc .= '<style>img{max-width:100%;height:auto;} body{margin:0;padding:22px;background:#fff;color:#1d2327;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;} .bundle-summary,.bb-order-tray{display:none!important;} a,button,input,select{pointer-events:none;} .bb-stepper-nav .bb-step-pill,.bb-stepper-controls button{pointer-events:auto;} .bb-wiz-note{margin-top:18px;padding:10px 14px;border-radius:8px;background:#f0f6fc;color:#3c5a78;font-size:13px;text-align:center;}</style>';
	if ( '' !== $brand ) {
		$doc .= '<style>' . wp_strip_all_tags( $brand ) . '</style>';
	}
	// Let features add head assets to the preview iframe (e.g. build-a-box CSS).
	$doc .= (string) apply_filters( 'bundle_boss_wizard_preview_head', '', $component );
	// The configurator's container query would collapse it to its mobile
	// bottom-sheet inside the narrow preview iframe — which reads as a broken
	// overlay, not a layout. Pin the preview to the layout's signature
	// two-pane desktop arrangement instead.
	if ( 'configurator' === $layout ) {
		$doc .= '<style>.bb-configurator{grid-template-columns:minmax(0,1fr) 260px !important;gap:16px !important;}'
			. '.bb-config-aside{position:static !important;margin:0 !important;bottom:auto !important;}'
			. '.bb-config-panel{border-radius:14px !important;box-shadow:0 6px 24px rgba(20,16,41,.10) !important;}</style>';
	}
	$note = '<div class="bb-wiz-note">' . esc_html__( 'This is a preview of how the bundle looks. Prices, options and Add to cart work on the live product.', 'bundle-boss' ) . '</div>';

	// The main product image is part of the PAGE, not the bundle component, so
	// the preview mocks the page anatomy: image beside the component when shown,
	// full-width component when hidden — making the Main image control's effect
	// visible instead of appearing to do nothing.
	$image_mode = (string) ( $args['image_mode'] ?? 'show' );
	$image_url  = (string) ( $args['image_url'] ?? '' );
	$body       = $component;
	if ( 'hide' !== $image_mode && '' !== $image_url ) {
		$caption = 'hero' === $image_mode
			? '<div class="bb-wiz-hero-cap">' . esc_html__( 'Swaps to match the chosen colour', 'bundle-boss' ) . '</div>'
			: '';
		$doc  .= '<style>.bb-wiz-page{display:grid;grid-template-columns:230px minmax(0,1fr);gap:20px;align-items:start;}'
			. '.bb-wiz-hero img{width:100%;height:auto;border-radius:10px;}'
			. '.bb-wiz-hero-cap{margin-top:6px;font-size:12px;color:#787c82;text-align:center;}'
			. '@media (max-width:640px){.bb-wiz-page{grid-template-columns:1fr;}}</style>';
		$body = '<div class="bb-wiz-page"><div class="bb-wiz-hero"><img src="' . esc_url( $image_url ) . '" alt="">' . $caption . '</div><div class="bb-wiz-comp">' . $component . '</div></div>';
	}

	$doc .= '</head><body class="woocommerce woocommerce-page single-product">' . $body . $note;
	// The Pro layouts are JS-driven progressive enhancements; run the real
	// layout script so the preview shows the layout, not its no-JS fallback.
	$doc .= bundle_boss_wizard_preview_layout_js( $layout );
	$doc .= '</body></html>';
	return $doc;
}

// -----------------------------------------------------------------
// Full-page edit preview: the wizard's Review step can show the WHOLE themed
// product page (header, title, tabs, related) with the pending changes
// injected, so the merchant sees the bundle in context — not just the builder
// component. The config is stashed in a short-lived transient keyed by a
// token; the iframe loads the real product URL with that token, and the
// front-end hook below overlays the pending state in memory for that one
// render. Nothing is saved; only a user who can edit the product can preview.
// -----------------------------------------------------------------

add_action( 'wp_ajax_bundle_boss_wizard_full_preview', 'bundle_boss_wizard_ajax_full_preview' );
function bundle_boss_wizard_ajax_full_preview(): void {
	check_ajax_referer( 'bundle_boss_wizard', 'nonce' );
	$config   = bundle_boss_wizard_read_config();
	$edit_id  = absint( wp_unslash( $_POST['edit_id'] ?? 0 ) );
	$existing = $edit_id ? wc_get_product( $edit_id ) : null;
	if ( ! $existing || ! $existing->is_type( 'bundle' ) || ! current_user_can( 'edit_product', $edit_id ) ) {
		wp_send_json_error( array( 'message' => __( 'That bundle could not be previewed.', 'bundle-boss' ) ) );
	}
	$token = wp_generate_password( 20, false );
	set_transient( 'bb_wiz_prev_' . $token, array( 'edit_id' => $edit_id, 'config' => $config, 'user' => get_current_user_id() ), 5 * MINUTE_IN_SECONDS );
	// The cache-buster forces the iframe to reload on each change.
	$url = add_query_arg( array( 'bb_wizard_preview' => $token, 'bbv' => time() ), get_permalink( $edit_id ) );
	wp_send_json_success( array( 'url' => $url ) );
}

add_action( 'wp', 'bundle_boss_wizard_full_preview_boot' );
function bundle_boss_wizard_full_preview_boot(): void {
	if ( is_admin() || empty( $_GET['bb_wizard_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- token is validated against a transient below.
		return;
	}
	$token = sanitize_key( wp_unslash( $_GET['bb_wizard_preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$data  = get_transient( 'bb_wiz_prev_' . $token );
	if ( ! is_array( $data ) || empty( $data['edit_id'] ) ) {
		return;
	}
	$edit_id = (int) $data['edit_id'];
	// Only the user who created the preview, and only if they can edit it.
	if ( (int) ( $data['user'] ?? 0 ) !== get_current_user_id() || ! current_user_can( 'edit_product', $edit_id ) ) {
		return;
	}
	if ( (int) get_queried_object_id() !== $edit_id ) {
		return;
	}
	$existing = wc_get_product( $edit_id );
	if ( ! $existing || ! $existing->is_type( 'bundle' ) ) {
		return;
	}
	// Belt and suspenders: never let any cache layer store this authenticated,
	// unsaved-preview response, and keep it out of search results.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	add_filter( 'wp_robots', 'wp_robots_no_robots' );

	$overlaid = bundle_boss_wizard_edit_preview_product( $existing, (array) ( $data['config'] ?? array() ) );

	// Swap the global product to the overlaid one for the summary/price/builder,
	// and the title for the H1, during this render only.
	add_action(
		'the_post',
		function ( $post ) use ( $edit_id, $overlaid ) {
			if ( (int) $post->ID === $edit_id ) {
				$GLOBALS['product'] = $overlaid;
			}
		},
		11
	);
	add_filter(
		'the_title',
		function ( $title, $id = 0 ) use ( $edit_id, $overlaid ) {
			return ( (int) $id === $edit_id ) ? $overlaid->get_name() : $title;
		},
		10,
		2
	);
	add_filter( 'show_admin_bar', '__return_false' );
	add_action( 'wp_footer', 'bundle_boss_wizard_full_preview_banner' );
}

/** A small "preview" ribbon so the merchant knows this page is not saved yet. */
function bundle_boss_wizard_full_preview_banner(): void {
	?>
	<div style="position:fixed;left:0;right:0;bottom:0;z-index:99999;background:#14161a;color:#fff;font:600 13px/1.4 -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;text-align:center;padding:9px 14px;">
		<?php esc_html_e( 'Preview of your unsaved changes. Nothing here is live yet.', 'bundle-boss' ); ?>
	</div>
	<?php
}

add_action( 'wp_ajax_bundle_boss_wizard_publish', 'bundle_boss_wizard_ajax_publish' );
function bundle_boss_wizard_ajax_publish(): void {
	check_ajax_referer( 'bundle_boss_wizard', 'nonce' );
	$config  = bundle_boss_wizard_read_config();
	$edit_id = absint( wp_unslash( $_POST['edit_id'] ?? 0 ) );

	// EDIT MODE: update an existing bundle in place, losslessly. Anything the
	// wizard does not expose (tiers, gift, BOGO, rules, choice-slot and
	// personalisation detail) is carried through the hydration layer untouched.
	// The edit branch runs BEFORE the create "has items" guard: that guard
	// counts fixed products only, but a bundle can be all choice slots (a kit,
	// a box, the workwear Mix & Match), which edit represents as read-through
	// rows — so the edit guard checks the rows that will actually be saved.
	if ( $edit_id ) {
		$existing = wc_get_product( $edit_id );
		if ( ! $existing || ! $existing->is_type( 'bundle' ) || ! current_user_can( 'edit_product', $edit_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That bundle could not be edited.', 'bundle-boss' ) ) );
		}
		// The bundle must still contain something after the edit: either the
		// session's rows (fixed + slots), or — when the config carried no item
		// list at all (defensive) — the bundle's own preserved items.
		$will_have_items = bundle_boss_wizard_edit_item_rows( $config ) || $existing->get_bundle_items();
		if ( ! $will_have_items ) {
			wp_send_json_error( array( 'message' => __( 'A bundle needs at least one product.', 'bundle-boss' ) ) );
		}
		bundle_boss_wizard_save_edit( $edit_id, $config );
		// Back to the products list (where "Edit in wizard" lives), with a notice.
		wp_send_json_success( array( 'edit' => admin_url( 'edit.php?post_type=product&bb_wizard_saved=' . $edit_id ) ) );
	}

	if ( ! bundle_boss_wizard_has_items( $config ) ) {
		wp_send_json_error( array( 'message' => __( 'Add a product first.', 'bundle-boss' ) ) );
	}

	// The real product is created only now — never before. "Finish in the
	// editor" bails out of the wizard with what you have: it saves a DRAFT (not
	// live yet) and opens the editor to complete it, so nothing is lost.
	$status = ( isset( $_POST['status'] ) && 'draft' === $_POST['status'] ) ? 'draft' : 'publish';
	$name   = '' !== ( $config['name'] ?? '' ) ? sanitize_text_field( $config['name'] ) : __( 'New bundle', 'bundle-boss' );
	$id     = wp_insert_post(
		array(
			'post_title'   => $name,
			'post_excerpt' => sanitize_textarea_field( $config['desc'] ?? '' ), // the short description
			'post_content' => wp_kses_post( $config['longDesc'] ?? '' ),        // the full description
			'post_type'    => 'product',
			'post_status'  => $status,
		),
		true
	);
	if ( is_wp_error( $id ) || ! $id ) {
		wp_send_json_error( array( 'message' => __( 'Could not create the product.', 'bundle-boss' ) ) );
	}
	wp_set_object_terms( $id, 'bundle', 'product_type' );
	bundle_boss_wizard_apply_categories( $id, $config );

	// Optional finishing touches: main image + gallery (real attachments only).
	$image_id = absint( $config['imageId'] ?? 0 );
	if ( $image_id && 'attachment' === get_post_type( $image_id ) ) {
		set_post_thumbnail( $id, $image_id );
	}
	$gallery = array();
	foreach ( (array) ( $config['gallery'] ?? array() ) as $g ) {
		$gid = absint( is_array( $g ) ? ( $g['id'] ?? 0 ) : $g );
		if ( $gid && $gid !== $image_id && 'attachment' === get_post_type( $gid ) && ! in_array( $gid, $gallery, true ) ) {
			$gallery[] = $gid;
		}
	}
	if ( $gallery ) {
		update_post_meta( $id, '_product_image_gallery', implode( ',', $gallery ) );
	}

	// Feed the editor's own save the wizard's fields — one save layer.
	$saved_post = $_POST;
	$_POST      = bundle_boss_wizard_save_fields( $config );
	// The image ids must ride the POST too: WooCommerce's own image handler
	// (hooked on woocommerce_process_product_meta below) writes the gallery
	// UNCONDITIONALLY from the posted value, so without these keys it wiped
	// the gallery meta written above back to an empty string. The thumbnail
	// key is isset-guarded on WC's side, which is why only the gallery
	// vanished.
	if ( $image_id ) {
		$_POST['_thumbnail_id'] = $image_id;
	}
	$_POST['product_image_gallery'] = implode( ',', $gallery );
	bundle_boss_save_product_meta( $id );
	// Fire the editor's post-save action exactly as the editor does — with BOTH
	// args. WooCommerce's WC_Meta_Box_Product_Data::save( $post_id, $post )
	// requires two parameters, so the one-arg form fatals in admin-ajax (HTTP
	// 500 AFTER the product was created: the browser reported failure and a
	// retry duplicated the product). CLI tests never see that handler — it only
	// hooks in admin contexts — which is why this needed a live-browser test.
	do_action( 'woocommerce_process_product_meta', $id, get_post( $id ) );
	$_POST = $saved_post;

	if ( ! get_user_meta( get_current_user_id(), 'bundle_boss_wizard_feedback_seen', true ) ) {
		set_transient( 'bundle_boss_wizard_created_' . get_current_user_id(), 1, 5 * MINUTE_IN_SECONDS );
	}

	// Build the editor URL directly — get_edit_post_link() can return null or an
	// entity-escaped URL in an AJAX context, which breaks the redirect.
	wp_send_json_success( array( 'edit' => admin_url( 'post.php?post=' . $id . '&action=edit' ) ) );
}

/**
 * Update an existing bundle from a wizard edit, without data loss. The bundle's
 * COMPLETE current form is rebuilt via bundle_boss_hydrate_post_from_bundle(),
 * the wizard's own fields are overlaid on top, and the exact editor save hooks
 * run — so the whole-bundle settings the wizard exposes (name, layout, pricing,
 * discount) change while everything it does not expose is preserved.
 *
 * The wizard's simplified item rows are deliberately NOT overlaid: they cannot
 * represent choice slots or per-item personalisation, so the bundle keeps its
 * own stored items. (Item-list editing in the wizard is a later step.)
 */
/**
 * Set the bundle's product categories from the wizard config. The key is
 * always present in a real session (seeded from the bundle on edit, empty on
 * create), so this owns the categories; an absent key is treated as "don't
 * touch" for safety. Invalid/nonexistent term ids are dropped.
 */
function bundle_boss_wizard_apply_categories( int $id, array $config ): void {
	if ( ! array_key_exists( 'categories', $config ) ) {
		return;
	}
	$cats = array();
	foreach ( (array) $config['categories'] as $term_id ) {
		$term_id = absint( $term_id );
		if ( $term_id && term_exists( $term_id, 'product_cat' ) && ! in_array( $term_id, $cats, true ) ) {
			$cats[] = $term_id;
		}
	}
	wp_set_object_terms( $id, $cats, 'product_cat' );
}

function bundle_boss_wizard_save_edit( int $edit_id, array $config ): void {
	$existing = wc_get_product( $edit_id );
	if ( ! $existing || ! $existing->is_type( 'bundle' ) ) {
		return;
	}

	$name    = '' !== ( $config['name'] ?? '' ) ? sanitize_text_field( $config['name'] ) : $existing->get_name();
	$post_up = array(
		'ID'           => $edit_id,
		'post_title'   => $name,
		'post_excerpt' => sanitize_textarea_field( $config['desc'] ?? '' ),
	);
	// Long description: only when the wizard carried the key (it always does in
	// a real session, seeded from the bundle), so a partial config can't wipe it.
	if ( array_key_exists( 'longDesc', $config ) ) {
		$post_up['post_content'] = wp_kses_post( $config['longDesc'] );
	}
	bundle_boss_wizard_apply_categories( $edit_id, $config );
	wp_update_post(
		$post_up
	);

	// Images: the wizard's state was SEEDED from the bundle, so what comes back
	// is the merchant's whole intent — an empty value is a deliberate removal,
	// not an untouched field.
	$image_id = absint( $config['imageId'] ?? 0 );
	if ( $image_id && 'attachment' === get_post_type( $image_id ) ) {
		set_post_thumbnail( $edit_id, $image_id );
	} elseif ( 0 === $image_id ) {
		delete_post_thumbnail( $edit_id );
	}
	$gallery = array();
	foreach ( (array) ( $config['gallery'] ?? array() ) as $g ) {
		$gid = absint( is_array( $g ) ? ( $g['id'] ?? 0 ) : $g );
		if ( $gid && $gid !== $image_id && 'attachment' === get_post_type( $gid ) && ! in_array( $gid, $gallery, true ) ) {
			$gallery[] = $gid;
		}
	}
	update_post_meta( $edit_id, '_product_image_gallery', implode( ',', $gallery ) );

	$hydrated = bundle_boss_hydrate_post_from_bundle( $existing );
	$wizard   = bundle_boss_wizard_save_fields( $config );
	// Items: rebuild from the edit session's list. Existing items pass through
	// as their opaque hydrated rows (slot config and personalisation intact,
	// only the included/optional role is wizard-mutable), removed items drop,
	// added products join as simple rows. An empty list is defensive "leave
	// the items alone".
	$rows = bundle_boss_wizard_edit_item_rows( $config );
	if ( $rows ) {
		$wizard['bundle_items']       = $rows;
		$wizard['bundle_items_count'] = count( $rows );
	} else {
		unset( $wizard['bundle_items'], $wizard['bundle_items_count'] );
	}

	$saved_post = $_POST;
	/**
	 * The complete form about to be saved: hydrated state overlaid with the
	 * wizard's fields. A feature whose ON/OFF lives in an isset() checkbox
	 * (gift, BOGO) cannot be turned OFF by overriding a value — the key must
	 * be REMOVED — so features hook here to veto their own keys.
	 *
	 * @param array<string,mixed> $post    The merged form.
	 * @param array<string,mixed> $config  The wizard state.
	 * @param int                 $edit_id The bundle being saved.
	 */
	$_POST = apply_filters( 'bundle_boss_wizard_edit_post', array_merge( $hydrated, $wizard ), $config, $edit_id ); // phpcs:ignore WordPress.Security.NonceVerification
	// The image ids must ride the POST: in admin requests WooCommerce's own
	// meta-box save (hooked on the action below) writes the gallery
	// UNCONDITIONALLY from the posted value — absent keys would wipe it.
	if ( $image_id ) {
		$_POST['_thumbnail_id'] = $image_id;
	}
	$_POST['product_image_gallery'] = implode( ',', $gallery );
	do_action( 'woocommerce_process_product_meta', $edit_id, get_post( $edit_id ) );
	$obj = wc_get_product( $edit_id );
	do_action( 'woocommerce_admin_process_product_object', $obj );
	$obj->save();
	$_POST = $saved_post;
}

/**
 * Build the wizard's front-end config from a saved bundle, to prefill the steps
 * when editing. Whole-bundle settings map straight across; items map to the
 * wizard's simple {id,name,role} model for display. A choice slot shows as its
 * label and is flagged fixed — not editable in the wizard yet, but visible so
 * the merchant sees the whole bundle.
 *
 * @return array<string,mixed>
 */
function bundle_boss_wizard_edit_config( Bundle_Boss_Product_Bundle $bundle ): array {
	// Each display item carries its COMPLETE raw editor row (the hydrated
	// form), passed through the wizard untouched. That opacity is what makes
	// item add/remove safe: a slot's whole config and an item's personalisation
	// ride inside their own row.
	$rows  = bundle_boss_hydrate_item_rows( $bundle );
	$items = array();
	$r     = 0;
	foreach ( (array) $bundle->get_bundle_items() as $it ) {
		$is_choice = ( $it['source'] ?? '' ) === 'choice';
		$pid       = (int) ( $it['product_id'] ?? 0 );
		if ( ! $is_choice && ! $pid ) {
			continue; // mirrors the hydrator's skip, keeps rows aligned
		}
		$row = $rows[ $r++ ] ?? null;
		if ( $is_choice ) {
			$items[] = array(
				'id'   => 0,
				'name' => (string) ( $it['slot_label'] ?? __( 'Customers choose one', 'bundle-boss' ) ),
				'role' => 'included',
				'type' => 'choice',
				'row'  => $row,
			);
			continue;
		}
		$p       = $pid ? wc_get_product( $pid ) : null;
		$min     = (int) ( $it['min_quantity'] ?? 1 );
		$max     = (int) ( $it['max_quantity'] ?? 0 );
		$items[] = array(
			'id'       => $pid,
			'name'     => $p ? $p->get_name() : '',
			'role'     => ! empty( $it['optional'] ) ? 'optional' : 'included',
			'type'     => 'product',
			'qty'      => max( 1, $min ),
			// A range (min≠max, a "customer can buy several" item) is an editor
			// thing; the wizard shows it read-only and never flattens it.
			'qtyRange' => ( $max > 0 && $max !== $min ),
			'row'      => $row,
		);
	}

	$thumb   = (int) $bundle->get_image_id();
	$gallery = array();
	foreach ( $bundle->get_gallery_image_ids() as $gid ) {
		$gallery[] = array( 'id' => (int) $gid, 'url' => (string) wp_get_attachment_image_url( (int) $gid, 'thumbnail' ) );
	}

	$cat_ids = wp_get_post_terms( $bundle->get_id(), 'product_cat', array( 'fields' => 'ids' ) );
	$config  = array(
		'name'       => $bundle->get_name(),
		'desc'       => $bundle->get_short_description(),
		'longDesc'   => $bundle->get_description(),
		'categories' => is_wp_error( $cat_ids ) ? array() : array_map( 'intval', $cat_ids ),
		'imageId'    => $thumb,
		'imageUrl'  => $thumb ? (string) wp_get_attachment_image_url( $thumb, 'medium' ) : '',
		'gallery'   => $gallery,
		'items'      => $items,
		'layout'     => $bundle->get_bundle_layout(),
		'unitLayout' => $bundle->get_bundle_unit_layout(),
		'imageMode'  => (string) ( $bundle->get_meta( '_bundle_main_image_mode' ) ?: 'show' ),
		'shopButton' => (string) $bundle->get_meta( '_bundle_shop_button_text' ),
		'tileStyle'  => $bundle->get_bundle_grid_tile_style(),
		'priceMode'  => $bundle->get_bundle_pricing_mode(),
		'discount'  => (float) $bundle->get_bundle_discount(),
		'amount'    => (float) $bundle->get_bundle_discount_amount(),
		'fixed'     => (float) $bundle->get_bundle_fixed_price(),
		'tiers'     => array_values(
			array_map(
				static function ( $t ) {
					return array( 'minQty' => (int) ( $t['min_qty'] ?? 0 ), 'discount' => (float) ( $t['discount_pct'] ?? 0 ) );
				},
				(array) $bundle->get_bundle_price_tiers()
			)
		),
		'recipe'    => '', // editing, not choosing a starting point
	);

	/**
	 * Features contribute their own state to the edit prefill (gift, BOGO, …),
	 * mirroring their save + hydrate seams so the wizard reflects the bundle.
	 *
	 * @param array<string,mixed>        $config The wizard state so far.
	 * @param Bundle_Boss_Product_Bundle $bundle The bundle being edited.
	 */
	return apply_filters( 'bundle_boss_wizard_edit_config', $config, $bundle );
}

// "Bundle updated" notice on the products list after a wizard edit.
add_action( 'admin_notices', 'bundle_boss_wizard_saved_notice' );

function bundle_boss_wizard_saved_notice(): void {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'edit-product' !== $screen->id || empty( $_GET['bb_wizard_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice.
		return;
	}
	$product = wc_get_product( absint( $_GET['bb_wizard_saved'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! $product ) {
		return;
	}
	printf(
		'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
		esc_html(
			sprintf(
				/* translators: %s: bundle name */
				__( '"%s" was updated.', 'bundle-boss' ),
				$product->get_name()
			)
		)
	);
}

// "Edit in wizard" row action on bundle products in the Products list.
add_filter( 'post_row_actions', 'bundle_boss_wizard_edit_row_action', 10, 2 );

function bundle_boss_wizard_edit_row_action( array $actions, WP_Post $post ): array {
	if ( 'product' !== $post->post_type || ! current_user_can( 'edit_product', $post->ID ) ) {
		return $actions;
	}
	$product = wc_get_product( $post->ID );
	if ( ! $product || ! $product->is_type( 'bundle' ) ) {
		return $actions;
	}
	$url = wp_nonce_url(
		admin_url( 'edit.php?post_type=product&page=bundle-boss-wizard&edit=' . $post->ID ),
		'bundle_boss_wizard_edit_' . $post->ID
	);
	$actions['bb_edit_wizard'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Edit in wizard', 'bundle-boss' ) . '</a>';
	return $actions;
}

/**
 * Label variable products in the wizard's product searches, so you know when
 * you are adding something whose options customers will configure. Applies
 * only to searches carrying our flag (never the editor's own searches).
 */
add_filter( 'woocommerce_json_search_found_products', 'bundle_boss_wizard_search_labels' );
function bundle_boss_wizard_search_labels( array $products ): array {
	// This filter runs inside WooCommerce's product-search AJAX; verify the
	// same nonce that authorised the search before consulting our flag.
	if ( ! check_ajax_referer( 'search-products', 'security', false ) || empty( $_GET['bb_wizard'] ) ) {
		return $products;
	}
	foreach ( $products as $id => $name ) {
		$p = wc_get_product( $id );
		if ( $p && $p->is_type( 'variable' ) ) {
			/* translators: %s: product label from the WooCommerce search */
			$products[ $id ] = sprintf( __( '%s · has options (size, colour…)', 'bundle-boss' ), $name );
		}
	}
	return $products;
}

/**
 * Whether the wizard preview is rendering right now. Renderers consult this to
 * substitute static markup for JS-driven parts (the preview iframe runs no JS).
 */
function bundle_boss_wizard_previewing( ?bool $set = null ): bool {
	static $on = false;
	if ( null !== $set ) {
		$on = $set;
	}
	return $on;
}

/**
 * A one-time feedback nudge after the FIRST wizard-created bundle: shown on
 * the editor screen the wizard lands on, dismissible, never repeated. Asks
 * for feedback in the wp.org forum (never for reviews).
 */
add_action( 'admin_notices', 'bundle_boss_wizard_feedback_notice' );
function bundle_boss_wizard_feedback_notice(): void {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'product' !== $screen->id || ! get_transient( 'bundle_boss_wizard_created_' . get_current_user_id() ) ) {
		return;
	}
	if ( get_user_meta( get_current_user_id(), 'bundle_boss_wizard_feedback_seen', true ) ) {
		return;
	}
	update_user_meta( get_current_user_id(), 'bundle_boss_wizard_feedback_seen', 1 );
	delete_transient( 'bundle_boss_wizard_created_' . get_current_user_id() );
	?>
	<div class="notice notice-info is-dismissible">
		<p>
			<?php esc_html_e( 'You just made your first bundle with the new wizard. If anything felt confusing or missing, we would honestly like to hear it.', 'bundle-boss' ); ?>
			<a href="https://wordpress.org/support/plugin/bundle-boss/" target="_blank" rel="noopener"><?php esc_html_e( 'Share feedback in the support forum', 'bundle-boss' ); ?></a>
		</p>
	</div>
	<?php
}

/** Guarded, decoded wizard config from the request. */
function bundle_boss_wizard_read_config(): array {
	if ( ! current_user_can( 'edit_products' ) || ! check_ajax_referer( 'bundle_boss_wizard', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'bundle-boss' ) ), 403 );
	}
	$raw = isset( $_POST['config'] ) ? json_decode( wp_unslash( $_POST['config'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded + sanitised per field by the mappers.
	return is_array( $raw ) ? $raw : array();
}
