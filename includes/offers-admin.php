<?php
/**
 * The product's BundleBoss tab: "Buy one, get one" (free, half price or any price off), under Frequently
 * bought together. The deal reads as one sentence, "Buy 1, get 1 free", and
 * the summary beside the switch says it back as the shopper will see it.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

add_action( 'bundle_boss_product_tab_after', 'bundle_boss_offer_admin_section' );

function bundle_boss_offer_admin_section( $product ) {
	if ( ! $product instanceof WC_Product || $product->is_type( 'bundle' ) ) {
		return;
	}
	$id = (int) get_post_meta( $product->get_id(), '_bb_offer_id', true );
	$o  = ( $id ? bundle_boss_offer_get( $id ) : null ) ?: bundle_boss_offer_defaults();
	$on = ! empty( $o['on'] );
	?>
	<div class="options_group bb-fbt-panel bb-offer-panel" id="bb-offer-panel"
		data-tpl="<?php echo esc_attr( /* translators: 1: how many to buy, 2: how many come with them, 3: the reward, like "free" or "half price" */ __( 'Buy %1$d, get %2$d %3$s', 'bundle-boss' ) ); ?>"
		data-one-free="<?php esc_attr_e( 'Buy 1, get 1 free', 'bundle-boss' ); ?>"
		data-n-for="<?php echo esc_attr( /* translators: 1: how many they take home, 2: how many they pay for, like "3 for 2" */ __( '%1$d for %2$d', 'bundle-boss' ) ); ?>"
		data-second="<?php echo esc_attr( /* translators: %s: the reward, like "half price", "at 25% off" or "for £5.00" */ __( 'Buy 1, get the 2nd %s', 'bundle-boss' ) ); ?>"
		data-free="<?php esc_attr_e( 'free', 'bundle-boss' ); ?>"
		data-half="<?php esc_attr_e( 'half price', 'bundle-boss' ); ?>"
		data-pct="<?php echo esc_attr( /* translators: %s: a percentage, like 25 */ __( 'at %s%% off', 'bundle-boss' ) ); ?>">
		<h3 class="bb-ptab-h"><?php esc_html_e( 'Buy one, get one', 'bundle-boss' ); ?></h3>

		<div class="bb-fbt-toggle">
			<span class="bb-fbt-toggle-copy">
				<b id="bb-offer-say"><?php echo esc_html( bundle_boss_offer_label( $o ) ); ?></b>
				<small><?php esc_html_e( 'Shown by the price, on the product’s card in the shop, in the cart and on the order.', 'bundle-boss' ); ?></small>
			</span>
			<label class="bb-sw-line bb-fbt-sw">
				<input type="checkbox" id="_bb_offer_on" name="_bb_offer_on" value="yes" <?php checked( $on ); ?>>
				<span class="bb-sw-lab"><?php $on ? esc_html_e( 'On', 'bundle-boss' ) : esc_html_e( 'Off', 'bundle-boss' ); ?></span>
			</label>
		</div>

		<div class="bb-fbt-fields bb-offer-fields<?php echo $on ? '' : ' is-off'; ?>" id="bb-offer-fields">
			<div class="bb-pt-row bb-offer-deal">
				<span class="bb-pt-lab"><?php esc_html_e( 'Deal', 'bundle-boss' ); ?></span>
				<div class="bb-pt-ctl">
					<span class="bb-pt-unit"><?php esc_html_e( 'Buy', 'bundle-boss' ); ?></span>
					<?php echo bundle_boss_pt_step( '_bb_offer_buy', max( 1, (int) $o['buy'] ), 1, 99, __( 'How many to buy', 'bundle-boss' ), '_bb_offer_buy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with its own escaping. ?>
					<span class="bb-pt-unit"><?php esc_html_e( 'get', 'bundle-boss' ); ?></span>
					<?php echo bundle_boss_pt_step( '_bb_offer_get', max( 1, (int) $o['get'] ), 1, 99, __( 'How many come with them', 'bundle-boss' ), '_bb_offer_get' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with its own escaping. ?>
				</div>
			</div>
			<div class="bb-pt-row bb-offer-reward">
				<span class="bb-pt-lab"><?php esc_html_e( 'Reward', 'bundle-boss' ); ?></span>
				<div class="bb-pt-ctl">
					<span class="bb-pt-seg" role="radiogroup" aria-label="<?php esc_attr_e( 'At what price', 'bundle-boss' ); ?>">
						<?php
						if ( ! in_array( $o['reward'], bundle_boss_offer_rewards(), true ) ) {
							// A reward this build does not list stays as saved: a disabled choice posts nothing.
							echo bundle_boss_pt_seg_choice( '_bb_offer_reward', $o['reward'], $o['reward'], __( 'as saved', 'bundle-boss' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with its own escaping.
						}
						echo bundle_boss_pt_seg_choice( '_bb_offer_reward', 'free', $o['reward'], __( 'Free', 'bundle-boss' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with its own escaping.
						echo bundle_boss_pt_seg_choice( '_bb_offer_reward', 'pct', $o['reward'], __( '% off', 'bundle-boss' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with its own escaping.
						/** More rewards, as segment choices (Pro: a set price). */
						do_action( 'bundle_boss_offer_admin_rewards', $o );
						?>
					</span>
					<span class="bb-pt-inp bb-offer-pct"<?php echo 'pct' === $o['reward'] ? '' : ' hidden'; ?>><input type="number" id="_bb_offer_pct" name="_bb_offer_pct" min="1" max="99" step="any" value="<?php echo esc_attr( wc_format_decimal( (float) $o['pct'] ) ); ?>" aria-label="<?php esc_attr_e( 'Percentage off', 'bundle-boss' ); ?>"><span>%</span></span>
					<?php do_action( 'bundle_boss_offer_admin_reward_fields', $o ); ?>
				</div>
			</div>
			<?php do_action( 'bundle_boss_offer_admin_after_deal', $o, $product ); ?>
			<div class="bb-pt-row bb-offer-often">
				<span class="bb-pt-lab"><?php esc_html_e( 'How often', 'bundle-boss' ); ?></span>
				<div class="bb-pt-ctl">
					<span class="bb-pt-seg" role="radiogroup" aria-label="<?php esc_attr_e( 'How often', 'bundle-boss' ); ?>">
						<?php
						echo bundle_boss_pt_seg_choice( '_bb_offer_limit', 'once', $o['limit'], __( 'Once per order', 'bundle-boss' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with its own escaping.
						echo bundle_boss_pt_seg_choice( '_bb_offer_limit', 'every', 'once' === $o['limit'] ? 'once' : 'every', __( 'With every one bought', 'bundle-boss' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with its own escaping.
						?>
					</span>
					<span class="bb-offer-cap bb-pt-nowrap"<?php echo 'once' === $o['limit'] ? ' hidden' : ''; ?>>
						<span class="bb-pt-unit"><?php esc_html_e( 'up to', 'bundle-boss' ); ?></span>
						<span class="bb-pt-inp"><input type="number" id="_bb_offer_cap" name="_bb_offer_cap" min="0" max="999" step="1" value="<?php echo esc_attr( (int) $o['cap'] ? (int) $o['cap'] : '' ); ?>" placeholder="<?php esc_attr_e( 'any', 'bundle-boss' ); ?>" aria-label="<?php esc_attr_e( 'Most per order', 'bundle-boss' ); ?>"></span>
						<span class="bb-pt-unit"><?php esc_html_e( 'per order', 'bundle-boss' ); ?></span>
					</span>
				</div>
			</div>
			<div class="bb-pt-row bb-offer-badge-row">
				<span class="bb-pt-lab"><?php esc_html_e( 'Shop page', 'bundle-boss' ); ?></span>
				<div class="bb-pt-ctl"><label class="bb-pt-swl"><input type="checkbox" class="bb-pt-sw" id="_bb_offer_badge" name="_bb_offer_badge" value="yes" <?php checked( ! empty( $o['badge'] ) ); ?>><?php esc_html_e( 'A badge on the product’s card', 'bundle-boss' ); ?></label></div>
			</div>
			<?php do_action( 'bundle_boss_offer_admin_more', $o, $product ); ?>
		</div>
	</div>
	<?php
	bundle_boss_offer_admin_script();
}

/** The switch, the % field, the cap and the summary, kept in step as the shop edits. */
function bundle_boss_offer_admin_script() {
	?>
	<script>
	jQuery( function ( $ ) {
		var $p = $( '#bb-offer-panel' );
		function say() {
			var r = $p.find( 'input[name="_bb_offer_reward"]:checked' ).val() || '', pct = parseFloat( $( '#_bb_offer_pct' ).val() ) || 0, words;
			if ( 'pct' === r ) {
				words = 50 === pct ? $p.data( 'half' ) : String( $p.data( 'pct' ) ).replace( '%s', String( pct ) ).replace( '%%', '%' );
			} else if ( 'free' === r ) {
				words = $p.data( 'free' );
			} else {
				var $r = $p.find( 'input[name="_bb_offer_reward"]:checked' );
				words = $r.attr( 'data-words' ) || $r.next( 'span' ).text().toLowerCase();
			}
			// The same words the label is built from (bundle_boss_offer_label):
			// "Buy 1, get 1 free", "3 for 2", "Buy 1, get the 2nd half price".
			var buy = parseInt( $( '#_bb_offer_buy' ).val(), 10 ) || 1, get = parseInt( $( '#_bb_offer_get' ).val(), 10 ) || 1;
			var free = 'free' === r || ( 'pct' === r && pct >= 100 ), line;
			if ( free ) {
				line = 1 === buy && 1 === get ? String( $p.data( 'one-free' ) ) : String( $p.data( 'n-for' ) ).replace( '%1$d', String( buy + get ) ).replace( '%2$d', String( buy ) );
			} else if ( 1 === buy && 1 === get ) {
				line = String( $p.data( 'second' ) ).replace( '%s', words );
			} else {
				line = String( $p.data( 'tpl' ) ).replace( '%1$d', String( buy ) ).replace( '%2$d', String( get ) ).replace( '%3$s', words );
			}
			$( '#bb-offer-say' ).text( line );
			$p.find( '.bb-offer-pct' ).prop( 'hidden', 'pct' !== r );
			$p.find( '.bb-offer-cap' ).prop( 'hidden', 'once' === $p.find( 'input[name="_bb_offer_limit"]:checked' ).val() );
			$p.trigger( 'bb-offer-said', [ r ] );
		}
		$p.on( 'input change', 'input, select', say );
		$( '#_bb_offer_on' ).on( 'change', function () {
			$( '#bb-offer-fields' ).toggleClass( 'is-off', ! this.checked );
			$( this ).siblings( '.bb-sw-lab' ).text( this.checked
				? '<?php echo esc_js( __( 'On', 'bundle-boss' ) ); ?>'
				: '<?php echo esc_js( __( 'Off', 'bundle-boss' ) ); ?>' );
		} );
	} );
	</script>
	<?php
}

add_action( 'woocommerce_process_product_meta', 'bundle_boss_offer_admin_save', 25 );

function bundle_boss_offer_admin_save( $post_id ) {
	$product = wc_get_product( $post_id );
	if ( ! $product || $product->is_type( 'bundle' ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the product-edit nonce before woocommerce_process_product_meta fires.
	if ( ! isset( $_POST['_bb_offer_buy'] ) ) {
		return; // the section was not on the screen that saved
	}
	$on = isset( $_POST['_bb_offer_on'] );
	if ( ! $on && ! (int) get_post_meta( $post_id, '_bb_offer_id', true ) ) {
		return; // never write an offer the shop did not switch on
	}
	$changes = array(
		'on'    => $on,
		'buy'   => absint( wp_unslash( $_POST['_bb_offer_buy'] ?? 1 ) ),
		'get'   => absint( wp_unslash( $_POST['_bb_offer_get'] ?? 1 ) ),
		'pct'   => (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['_bb_offer_pct'] ?? '50' ) ) ),
		'limit' => 'once' === sanitize_key( wp_unslash( $_POST['_bb_offer_limit'] ?? 'every' ) ) ? 'once' : 'every',
		'cap'   => absint( wp_unslash( $_POST['_bb_offer_cap'] ?? 0 ) ),
		'badge' => isset( $_POST['_bb_offer_badge'] ),
	);
	// Only what this screen showed changes. A reward it does not list posts
	// nothing and stays as saved; every setting it does not show (dates, limits,
	// the coupon rule, a gift) is kept by the merge in the save below.
	$reward = isset( $_POST['_bb_offer_reward'] ) ? sanitize_key( wp_unslash( $_POST['_bb_offer_reward'] ) ) : '';
	if ( in_array( $reward, bundle_boss_offer_rewards(), true ) ) {
		$changes['reward'] = $reward;
	}
	// phpcs:enable
	bundle_boss_offer_save_for_product( $product, (array) apply_filters( 'bundle_boss_offer_admin_posted', $changes, $product ) );
}
