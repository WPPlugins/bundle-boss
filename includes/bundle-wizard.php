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
		__( 'Create a bundle', 'bundle-boss' ) . ' <span class="awaiting-mod" style="background:#2271b1;">' . esc_html__( 'New', 'bundle-boss' ) . '</span>',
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
		.bbw-entry-icon { font-size: 40px; width: 40px; height: 40px; color: #2271b1; }
		.bbw-entry-box h2 { font-size: 21px; font-weight: 800; margin: 12px 0 8px; color: #14161a; }
		.bbw-entry-box p { color: #646970; font-size: 14px; line-height: 1.55; margin: 0 0 22px; }
		.bbw-entry-actions { display: flex; flex-direction: column; gap: 10px; }
		.bbw-entry-btn { border-radius: 10px; padding: 12px 20px; font-size: 15px; font-weight: 700; cursor: pointer; border: 2px solid #d7dae0; background: #fff; color: #50575e; text-decoration: none; }
		.bbw-entry-btn--primary { background: #2271b1; border-color: #2271b1; color: #fff; }
		.bbw-entry-btn--primary:hover { background: #185a92; }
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
	$recipes = bundle_boss_wizard_recipes();
	$steps   = array(
		'recipe'   => __( 'Start', 'bundle-boss' ),
		'products' => __( 'Products', 'bundle-boss' ),
		'review'   => __( 'Review', 'bundle-boss' ),
	);
	$currency = get_woocommerce_currency_symbol();
	?>
	<div class="bbw-wrap">
		<div class="bbw">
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
					<h2 class="bbw-title"><?php esc_html_e( 'Add your products', 'bundle-boss' ); ?></h2>
					<p class="bbw-sub bbw-recipe-hint"></p>
					<div class="bb-wiz-fixed">
						<?php // The group label only shows when an alternative (a choice section) exists — extensions flag that with .bb-has-choice on the step. ?>
						<h3 class="bb-wiz-group-title"><?php esc_html_e( 'Always included', 'bundle-boss' ); ?></h3>
						<p class="bb-wiz-group-sub"><?php esc_html_e( 'Products every customer gets.', 'bundle-boss' ); ?></p>
						<select class="bb-wiz-search" style="width: 100%;"></select>
						<ul class="bb-wiz-items"></ul>
					</div>
					<?php // Extension point: features (e.g. choice slots) render extra controls here. ?>
					<div class="bb-wiz-extra"></div>
				</section>

				<?php /* Step 3 — review: everything pre-filled; name it and create. */ ?>
				<section class="bbw-step" data-step="review">
					<h2 class="bbw-title"><?php esc_html_e( 'Review and create', 'bundle-boss' ); ?></h2>
					<p class="bbw-sub"><?php esc_html_e( 'Check the details, add any finishing touches, and create it. You can fine-tune everything in the editor afterwards.', 'bundle-boss' ); ?></p>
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
		.bbw-pstep.is-done .bbw-pdot { background: #2271b1; border-color: #2271b1; color: #fff; }
		.bbw-pstep.is-current .bbw-pdot { border-color: #2271b1; color: #2271b1; box-shadow: 0 0 0 4px rgba(34,113,177,.12); }
		.bbw-pstep.is-current .bbw-plabel, .bbw-pstep.is-done .bbw-plabel { color: #1d2327; }
		.bbw-card { background: #fff; border: 1px solid #e6e7eb; border-radius: 16px; padding: 44px 48px; box-shadow: 0 6px 24px rgba(20,30,60,.06); }
		.bbw-step { display: none; animation: bbw-in .28s ease; }
		.bbw-step.is-active { display: block; }
		@keyframes bbw-in { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
		.bbw-title { font-size: 26px; font-weight: 800; margin: 0 0 6px; color: #14161a; line-height: 1.2; }
		.bbw-title:focus { outline: none; }
		.bbw-sub { font-size: 15px; color: #646970; margin: 0 0 26px; max-width: 580px; line-height: 1.55; }
		.bbw-recipes { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
		.bbw-feedback { margin: 18px 2px 0; font-size: 12px; color: #8a8f98; }
		.bbw-feedback a { color: #2271b1; }
		.bbw-recipe { text-align: left; background: #fff; border: 2px solid #e3e5ea; border-radius: 14px; padding: 22px; cursor: pointer; display: flex; flex-direction: column; gap: 6px; transition: all .15s; }
		.bbw-recipe:hover { border-color: #2271b1; transform: translateY(-2px); box-shadow: 0 8px 20px rgba(34,113,177,.12); }
		.bbw-recipe .dashicons { font-size: 30px; width: 30px; height: 30px; color: #2271b1; margin-bottom: 6px; }
		.bbw-recipe-svg { width: 30px; height: 30px; color: #2271b1; margin-bottom: 6px; }
		.bbw-recipe-name { font-weight: 800; font-size: 17px; color: #14161a; }
		.bbw-recipe-desc { font-size: 13px; color: #6b7280; line-height: 1.5; }
		.bbw-field { margin-bottom: 16px; }
		.bbw-field .bbw-set-label { display: block; margin-bottom: 6px; }
		.bbw-optional { text-transform: none; letter-spacing: 0; font-weight: 500; color: #a7aaad; }
		.bbw-input { width: 100%; font-size: 18px; padding: 14px 16px; border: 2px solid #dcdfe4; border-radius: 12px; outline: none; transition: border-color .15s; }
		.bbw-textarea { font-size: 14px; padding: 10px 12px; resize: vertical; }
		.bbw-images { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
		.bbw-btn--sm { padding: 8px 14px; font-size: 13px; }
		.bbw-thumbs { display: flex; gap: 6px; flex-wrap: wrap; }
		.bbw-thumbs img { width: 44px; height: 44px; object-fit: cover; border-radius: 8px; border: 2px solid #dcdfe4; cursor: pointer; }
		.bbw-thumbs img.is-main { border-color: #2271b1; }
		.bbw-input:focus { border-color: #2271b1; }
		.bb-wiz-search + .select2-container .select2-selection { min-height: 46px; border-radius: 10px !important; border-color: #dcdfe4 !important; }
		.bb-wiz-search + .select2-container .select2-selection__rendered { line-height: 44px !important; }
		.bb-wiz-group-title { display: none; font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: #50575e; margin: 0 0 2px; }
		.bb-wiz-group-sub { display: none; font-size: 13px; color: #8a8f98; margin: 0 0 10px; }
		.bb-has-choice .bb-wiz-group-title, .bb-has-choice .bb-wiz-group-sub { display: block; }
		.bb-wiz-items { margin: 16px 0 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 10px; }
		.bb-wiz-item { display: flex; align-items: center; gap: 12px; border: 1px solid #e6e7eb; border-radius: 12px; padding: 10px 14px; background: #fbfbfd; }
		.bb-wiz-item .bb-wiz-name { font-weight: 600; margin-right: auto; }
		.bb-wiz-item select { border: 1px solid #dcdfe4; border-radius: 8px; padding: 6px 28px 6px 8px; font-size: 13px; max-width: none; }
		.bb-wiz-item .bb-wiz-remove { border: 0; background: transparent; color: #9aa0a8; cursor: pointer; font-size: 20px; line-height: 1; }
		.bb-wiz-item .bb-wiz-remove:hover { color: #b32d2e; }
		.bbw-settings { display: flex; flex-wrap: wrap; gap: 30px; margin-bottom: 20px; }
		.bbw-set { display: flex; align-items: center; gap: 12px; }
		.bbw-set-label { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #8a8f98; }
		.bbw-seg { display: inline-flex; border: 1px solid #dcdfe4; border-radius: 9px; overflow: hidden; }
		.bbw-seg button { border: 0; background: #fff; padding: 8px 16px; cursor: pointer; font-weight: 600; font-size: 13px; color: #50575e; }
		.bbw-seg button.is-on { background: #2271b1; color: #fff; }
		.bbw-price { display: inline-flex; align-items: center; gap: 12px; }
		.bbw-price-field { display: none; align-items: center; font-weight: 600; color: #14161a; }
		.bbw-price-field.is-on { display: inline-flex; }
		.bbw-price-field input { width: 92px; padding: 8px 10px; border: 1px solid #dcdfe4; border-radius: 8px; font-size: 14px; }
		.bbw-price-mode { padding: 8px 10px; border: 1px solid #dcdfe4; border-radius: 8px; font-size: 14px; background: #fff; }
		.bbw-review { border: 1px solid #e6e7eb; border-radius: 12px; overflow: hidden; background: #fff; min-height: 380px; }
		.bb-wiz-preview { width: 100%; height: 520px; border: 0; display: block; background: #fff; }
		.bb-wiz-preview-empty { padding: 80px 24px; text-align: center; color: #9aa0a8; }
		.bbw-nav { display: flex; align-items: center; gap: 16px; margin: 22px 8px 0; min-height: 48px; }
		.bbw-finish { color: #646970; font-size: 13px; text-decoration: none; }
		.bbw-finish:hover { color: #2271b1; text-decoration: underline; }
		.bbw-status { color: #646970; font-size: 13px; margin-left: auto; }
		.bbw-btn { border-radius: 10px; padding: 12px 26px; font-size: 15px; font-weight: 700; cursor: pointer; border: 2px solid transparent; }
		.bbw-btn--primary { background: #2271b1; color: #fff; }
		.bbw-nav .bbw-btn--primary:not([hidden]) ~ .bbw-status { margin-left: 0; }
		.bbw-btn--primary { margin-left: auto; }
		.bbw-btn--primary:hover { background: #185a92; }
		.bbw-btn--primary:disabled { background: #a7b6c6; cursor: default; }
		.bbw-btn--ghost { background: transparent; color: #50575e; border-color: #d7dae0; }
		.bbw-btn--ghost:hover { border-color: #8a8f98; }
		@media (max-width: 782px) { .bbw-card { padding: 28px 22px; } .bbw-recipes { grid-template-columns: 1fr; } .bbw-plabel { display: none; } .bbw-progress { margin-top: 24px; } }
	</style>

	<script>
		( function () {
			var CFG = { nonce: <?php echo wp_json_encode( $nonce ); ?>, ajax: <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, search: <?php echo wp_json_encode( wp_create_nonce( 'search-products' ) ); ?> };
			var STEPS = [ 'recipe', 'products', 'review' ];
			var state = { name: '', desc: '', imageId: 0, imageUrl: '', gallery: [], items: [], layout: 'list', priceMode: 'discount', discount: 10, amount: 0, fixed: 0, recipe: '' };
			var cur = 0, previewDirty = true, nameTouched = false, busy = false, booted = false;
			var $ = function ( s, r ) { return ( r || document ).querySelector( s ); };
			var $$ = function ( s, r ) { return Array.prototype.slice.call( ( r || document ).querySelectorAll( s ) ); };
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
				'hintDisc' => __( 'These will be sold together at a discount. Add the products that go in it.', 'bundle-boss' ),
				'hintFix'  => __( 'These will be sold together for one price. Add the products that go in it.', 'bundle-boss' ),
				'toFixed'  => __( 'or one fixed price', 'bundle-boss' ),
				'toDisc'   => __( 'or a percentage off', 'bundle-boss' ),
				'bundle'   => __( 'Bundle', 'bundle-boss' ),
				'chooseImages' => __( 'Choose images', 'bundle-boss' )
			) ); ?>;

			function showStep( i ) {
				cur = Math.max( 0, Math.min( STEPS.length - 1, i ) );
				var key = STEPS[ cur ];
				$$( '.bbw-step' ).forEach( function ( s ) { s.classList.toggle( 'is-active', s.dataset.step === key ); } );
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
				backBtn.hidden = cur === 0;
				// The recipe step advances by picking a card, so no Continue there.
				nextBtn.hidden = key === 'recipe';
				// Escape hatch: once there's something to save, offer to bail to the
				// editor. On the review step the real Save-as-draft button takes over.
				finishEl.hidden = ( key === 'recipe' || key === 'review' || state.items.length === 0 );
				draftBtn.hidden = key !== 'review';
				nextBtn.textContent = key === 'review' ? t.publish : t.continue;
				statusEl.textContent = '';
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
					var d = {};
					try { d = JSON.parse( card.dataset.defaults || '{}' ); } catch ( e ) {}
					Object.assign( state, d );
					state.recipe = picked;
					state.recipeNoun = card.dataset.noun || t.bundle;
					previewDirty = true;
					// reflect the recipe in the review controls + the products hint
					syncControls();
					hintEl.textContent = state.priceMode === 'fixed' ? t.hintFix : t.hintDisc;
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
			}

			function canLeave( key ) {
				if ( key === 'products' && state.items.length === 0 ) { statusEl.textContent = t.need; return false; }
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
			finishEl.addEventListener( 'click', function ( e ) {
				e.preventDefault();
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
					if ( it.type && it.type !== 'product' ) { return; }
					var li = document.createElement( 'li' );
					li.className = 'bb-wiz-item';
					li.innerHTML = '<span class="bb-wiz-name"></span>' +
						'<select class="bb-wiz-role"><option value="included"><?php echo esc_js( __( 'Always included', 'bundle-boss' ) ); ?></option><option value="optional"><?php echo esc_js( __( 'Optional', 'bundle-boss' ) ); ?></option></select>' +
						'<button type="button" class="bb-wiz-remove" aria-label="Remove">&times;</button>';
					li.querySelector( '.bb-wiz-name' ).textContent = it.name;
					li.querySelector( '.bb-wiz-role' ).value = it.role;
					li.querySelector( '.bb-wiz-role' ).addEventListener( 'change', function ( e ) { state.items[ i ].role = e.target.value; previewDirty = true; } );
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
					state.items.push( { id: d.id, name: ( d.text || '' ).replace( /\s*\(#\d+\).*$/, '' ), role: 'included', type: 'product' } );
					renderItems(); previewDirty = true;
				}
				jQuery( this ).val( null ).trigger( 'change' );
			} );

			// --- review: name + compact controls ---
			function suggestName() {
				if ( nameTouched || $( '#bbw-name' ).value ) { return; }
				var first = ( state.items.find( function ( x ) { return x.type === 'product'; } ) || {} ).name || '';
				$( '#bbw-name' ).value = first ? ( first + ' ' + state.recipeNoun ) : state.recipeNoun;
			}
			$( '#bbw-name' ).addEventListener( 'input', function ( e ) { nameTouched = true; state.name = e.target.value; } );
			$( '#bbw-desc' ).addEventListener( 'input', function ( e ) { state.desc = e.target.value; } );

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
			$( '#bbw-discount' ).addEventListener( 'input', function ( e ) { state.discount = e.target.value; previewDirty = true; } );
			$( '#bbw-amount' ).addEventListener( 'input', function ( e ) { state.amount = e.target.value; previewDirty = true; } );
			$( '#bbw-fixed' ).addEventListener( 'input', function ( e ) { state.fixed = e.target.value; previewDirty = true; } );
			$( '#bbw-discount' ).addEventListener( 'change', renderPreview );
			$( '#bbw-amount' ).addEventListener( 'change', renderPreview );
			$( '#bbw-fixed' ).addEventListener( 'change', renderPreview );
			$( '#bbw-name' ).addEventListener( 'change', function () { previewDirty = true; } );

			function renderPreview() {
				if ( STEPS[ cur ] !== 'review' ) { return; }
				if ( ! previewDirty && previewEl.srcdoc ) { return; }
				state.name = $( '#bbw-name' ).value;
				emptyEl.hidden = false; previewEl.hidden = true; emptyEl.textContent = t.building;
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
				if ( asDraft ) { body.set( 'status', 'draft' ); }
				fetch( CFG.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } ).then( function ( res ) {
					if ( res && res.success && res.data && res.data.edit ) { window.location.href = res.data.edit; }
					else { statusEl.textContent = ( res && res.data && res.data.message ) || t.cerr; nextBtn.disabled = false; draftBtn.disabled = false; busy = false; }
				} ).catch( function () { statusEl.textContent = t.cerr; nextBtn.disabled = false; draftBtn.disabled = false; busy = false; } );
			}
			draftBtn.addEventListener( 'click', function () { publish( true ); } );

			// Extension seam (unchanged API): features add controls into .bb-wiz-extra
			// inside the Products step and push entries onto state.items.
			window.bbWizard = { state: state, refresh: function () { renderItems(); previewDirty = true; }, extra: $( '.bb-wiz-extra' ), searchNonce: CFG.search, ajax: CFG.ajax };
			document.dispatchEvent( new CustomEvent( 'bb-wizard-ready' ) );

			showStep( 0 );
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
		$items[] = array(
			'product_id'   => $pid,
			'quantity'     => 1,
			'min_quantity' => 1,
			'max_quantity' => 1,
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
	$layouts = array();
	foreach ( bundle_boss_layout_choices() as $value => $choice ) {
		if ( ! empty( $choice['static_preview'] ) ) {
			$layouts[ $value ] = (string) ( $choice['label'] ?? $value );
		}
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

/** The $_POST the product editor expects, built from the wizard config, for the save. */
function bundle_boss_wizard_save_fields( array $config ): array {
	$mode   = bundle_boss_wizard_price_mode( $config );
	$items  = bundle_boss_wizard_items( $config );
	// bundle_items expects string flags; mirror the editor's row shape.
	$rows   = array();
	foreach ( $items as $it ) {
		$rows[] = array(
			'product_id'   => $it['product_id'],
			'min_quantity' => 1,
			'max_quantity' => 1,
			'optional'     => $it['optional'] ? 'yes' : '',
		);
	}
	$layout = bundle_boss_wizard_layout( $config );
	$fields = array(
		'product-type'         => 'bundle',
		'_bundle_layout'       => $layout,
		'_bundle_pricing_mode' => $mode,
		'_bundle_discount'        => 'discount' === $mode ? (float) ( $config['discount'] ?? 0 ) : 0,
		'_bundle_discount_amount' => 'amount' === $mode ? (float) ( $config['amount'] ?? 0 ) : 0,
		'_bundle_fixed_price'     => 'fixed' === $mode ? (float) ( $config['fixed'] ?? 0 ) : 0,
		'bundle_items_count'   => count( $rows ),
		'bundle_items'         => $rows,
	);

	// Extension seam: a feature adds its own posted fields here.
	return apply_filters( 'bundle_boss_wizard_save_fields', $fields, $config );
}

// -----------------------------------------------------------------
// AJAX: preview (no product saved) and publish (creates the real product).
// -----------------------------------------------------------------

add_action( 'wp_ajax_bundle_boss_wizard_preview', 'bundle_boss_wizard_ajax_preview' );
function bundle_boss_wizard_ajax_preview(): void {
	$config = bundle_boss_wizard_read_config();
	if ( ! bundle_boss_wizard_has_items( $config ) ) {
		wp_send_json_error( array( 'message' => __( 'Add a product first.', 'bundle-boss' ) ) );
	}

	$preview = bundle_boss_wizard_preview_product( $config );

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

	wp_send_json_success( array( 'html' => bundle_boss_wizard_preview_document( $component ) ) );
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
	foreach ( array( 'css/bundle.css', 'css/cart.css' ) as $rel ) {
		$path = BUNDLE_BOSS_PATH . $rel;
		if ( $wp_filesystem && $wp_filesystem->exists( $path ) ) {
			$cache .= (string) $wp_filesystem->get_contents( $path ) . "\n";
		}
	}
	return $cache;
}

/** Wrap the component HTML in a minimal, CSS-isolated document for the iframe. */
function bundle_boss_wizard_preview_document( string $component ): string {
	$brand = function_exists( 'bundle_boss_brand_colour_css' ) ? bundle_boss_brand_colour_css() : '';

	$doc  = '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8">';
	$doc .= '<meta name="viewport" content="width=device-width, initial-scale=1">';
	// The bundle component's stylesheets, INLINED: the preview is a self-contained
	// iframe document, so its CSS is embedded, not linked. A linked sheet cannot be
	// enqueued into an iframe; inlining is the correct delivery here.
	$doc .= '<style>' . bundle_boss_wizard_preview_css() . '</style>';
	// Static preview: hide the interactive total + add-to-cart bar (it is
	// JS-driven and would read a misleading zero), and mute any live controls.
	$doc .= '<style>img{max-width:100%;height:auto;} body{margin:0;padding:22px;background:#fff;color:#1d2327;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;} .bundle-summary{display:none!important;} a,button,input,select{pointer-events:none;} .bb-wiz-note{margin-top:18px;padding:10px 14px;border-radius:8px;background:#f0f6fc;color:#3c5a78;font-size:13px;text-align:center;}</style>';
	if ( '' !== $brand ) {
		$doc .= '<style>' . wp_strip_all_tags( $brand ) . '</style>';
	}
	// Let features add head assets to the preview iframe (e.g. build-a-box CSS).
	$doc .= (string) apply_filters( 'bundle_boss_wizard_preview_head', '', $component );
	$note = '<div class="bb-wiz-note">' . esc_html__( 'This is a preview of how the bundle looks. Prices, options and Add to cart work on the live product.', 'bundle-boss' ) . '</div>';
	$doc .= '</head><body class="woocommerce woocommerce-page single-product">' . $component . $note . '</body></html>';
	return $doc;
}

add_action( 'wp_ajax_bundle_boss_wizard_publish', 'bundle_boss_wizard_ajax_publish' );
function bundle_boss_wizard_ajax_publish(): void {
	check_ajax_referer( 'bundle_boss_wizard', 'nonce' );
	$config = bundle_boss_wizard_read_config();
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
			'post_type'    => 'product',
			'post_status'  => $status,
		),
		true
	);
	if ( is_wp_error( $id ) || ! $id ) {
		wp_send_json_error( array( 'message' => __( 'Could not create the product.', 'bundle-boss' ) ) );
	}
	wp_set_object_terms( $id, 'bundle', 'product_type' );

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
