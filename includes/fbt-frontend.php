<?php
/**
 * Bundle Boss FBT front end: the "Frequently bought together" block. Free.
 *
 * On a simple or variable product the block is a box of its own under the
 * product's form, with its own button that adds the product with what is
 * ticked ("Add both to cart · £40.20"); the product's Add to cart adds the
 * product alone. Nothing starts ticked. A product with colours or sizes is
 * chosen in its row; one that needs choices made on its own page (a box, a
 * grouped product, a product with required options) is a link. Each name
 * opens its page in a new tab unless the shop turns that off. On a bundle the
 * block sits in the bundle's tray, above its Total, and rides the bundle's
 * own add.
 *
 * A page that sells the product through something other than the plain form
 * (AddOnBoss's quantity grid) has no form to sit in: there the block stands
 * alone with a button of its own and adds the companions only.
 */

defined( 'ABSPATH' ) || exit;

// -----------------------------------------------------------------
// Where it draws.
// -----------------------------------------------------------------

// Simple and variable: a box of its own right under the product's form, in
// the product's column, with its own button that adds the product and what
// is ticked ("Add both to cart"), the way shoppers know it from Amazon. The
// product's own Add to cart adds the product alone. Chosen 21 Oct 2026 over
// the block inside the form, whose ticks changed what Add to cart did.
add_action( 'woocommerce_after_add_to_cart_form', 'bundle_boss_fbt_render_in_form', 40 );

// A bundle: in the tray, right above its Total and Add button.
add_action( 'bundle_boss_tray_options', 'bundle_boss_fbt_render_in_bundle', 20 );

// A page that sells the product through a grid has no add-to-cart form: the
// block draws straight after the slot the form would have had.
add_action( 'woocommerce_single_product_summary', 'bundle_boss_fbt_render_alone', 31 );

function bundle_boss_fbt_render_in_form() {
	global $product;
	if ( ! $product instanceof WC_Product || ! $product->is_type( array( 'simple', 'variable' ) ) || bundle_boss_fbt_companions_only( $product ) ) {
		return;
	}
	bundle_boss_fbt_print_block( $product, 'box' );
}

function bundle_boss_fbt_render_in_bundle( $product ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: an edit of a box already in the basket changes that box, so nothing rides along.
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'bundle' ) || ! empty( $_GET['bb_edit_key'] ) ) {
		return;
	}
	bundle_boss_fbt_print_block( $product, 'bundle' );
}

function bundle_boss_fbt_render_alone() {
	global $product;
	if ( $product instanceof WC_Product && bundle_boss_fbt_companions_only( $product ) ) {
		bundle_boss_fbt_print_block( $product, 'alone' );
	}
}

/**
 * The rows the block shows for a product, in the shop's order, at most the
 * shop's maximum. A product already in the basket keeps its place and says
 * so; one that cannot be offered gives its place to the next pick.
 *
 * @return array<int,array<string,mixed>>
 */
function bundle_boss_fbt_rows( WC_Product $anchor ): array {
	$max      = max( 1, (int) apply_filters( 'bundle_boss_fbt_max_shown', (int) bundle_boss_fbt_setting( 'max' ), $anchor ) );
	$discount = bundle_boss_fbt_discount( $anchor );
	$in_cart  = bundle_boss_fbt_in_cart();
	$rows     = array();
	// The free item the product's own offer already gives (Pro: another
	// product free): never sold beside it at a price. The box offered the
	// beanie at £13.49 under "Get Ribbed Beanie (Black) free" (merchant walk, 25 Oct 2026).
	$given = 0;
	$o     = function_exists( 'bundle_boss_offer_for_page' ) ? bundle_boss_offer_for_page( $anchor->get_id() ) : null;
	if ( $o && 'same' !== $o['type'] && bundle_boss_offer_gives_free( $o ) ) {
		$g     = wc_get_product( bundle_boss_offer_gift_id( $o ) );
		$given = $g ? ( $g->get_parent_id() ? $g->get_parent_id() : $g->get_id() ) : 0;
	}
	foreach ( bundle_boss_fbt_companion_ids( $anchor ) as $cid ) {
		if ( count( $rows ) >= $max ) {
			break;
		}
		if ( $given && (int) $cid === $given ) {
			continue;
		}
		$p    = wc_get_product( $cid );
		$kind = bundle_boss_fbt_row_kind( $p );
		$row  = array(
			'id'      => $cid,
			'kind'    => $kind,
			'product' => $p,
			'in_cart' => isset( $in_cart[ $cid ] ),
			'img'     => $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), bundle_boss_card_image_size() ) : wc_placeholder_img_src( 'woocommerce_thumbnail' ),
		);
		if ( 'add' === $kind ) {
			$row['pay']     = bundle_boss_fbt_line_shown( $p, $discount );
			$row['regular'] = $discount > 0 ? bundle_boss_fbt_line_shown( $p, 0.0 ) : 0.0;
			$row['alt']     = bundle_boss_fbt_dual() ? bundle_boss_fbt_other_basis( $p, $discount ) : null;
			$row['ralt']    = bundle_boss_fbt_dual() ? bundle_boss_fbt_other_basis( $p, 0.0 ) : null;
		} elseif ( 'frame' === $kind ) {
			// Answered in a window drawing its own page; until then the row says
			// what it starts at, as the set prices it, before any option.
			$row['pay']     = bundle_boss_fbt_frame_from( $p, $discount );
			$row['regular'] = $discount > 0 ? bundle_boss_fbt_frame_from( $p, 0.0 ) : 0.0;
			$row['alt']     = bundle_boss_fbt_dual() ? bundle_boss_fbt_frame_from( $p, $discount, true ) : null;
			$row['ralt']    = bundle_boss_fbt_dual() ? bundle_boss_fbt_frame_from( $p, 0.0, true ) : null;
			$row['frame']   = bundle_boss_fbt_frame_url( $p, $anchor->get_id() );
			$row['ranged']  = true;
		} elseif ( 'pick' === $kind || 'choose' === $kind ) {
			$row['choices'] = array();
			$default        = bundle_boss_fbt_default_choice( $p );
			$vars           = bundle_boss_fbt_variations( $p, 'pick' === $kind );
			$row['axes']    = bundle_boss_fbt_axes( $p, $vars );
			foreach ( $vars as $v ) {
				$vp               = wc_get_product( $v['id'] );
				$row['choices'][] = array(
					'id'      => $v['id'],
					'a'       => (array) ( $v['attrs'] ?? array() ),
					'label'   => $v['label'],
					'pay'     => bundle_boss_fbt_line_shown( $vp, $discount ),
					'regular' => $discount > 0 ? bundle_boss_fbt_line_shown( $vp, 0.0 ) : 0.0,
					'alt'     => bundle_boss_fbt_dual() ? bundle_boss_fbt_other_basis( $vp, $discount ) : null,
					'ralt'    => bundle_boss_fbt_dual() ? bundle_boss_fbt_other_basis( $vp, 0.0 ) : null,
					'on'      => $v['id'] === $default,
					// The choice's own photo, so the picture shows the colour
					// picked rather than the product's main one. Empty when the
					// choice has none: the row keeps the product's photo.
					'img'     => $vp && $vp->get_image_id( 'edit' ) ? (string) wp_get_attachment_image_url( $vp->get_image_id( 'edit' ), bundle_boss_card_image_size() ) : '',
				);
			}
			if ( 'pick' === $kind && ! array_filter( wp_list_pluck( $row['choices'], 'on' ) ) ) {
				$row['choices'][0]['on'] = true;
			}
			$row['axis'] = bundle_boss_fbt_axis_name( $p );
			if ( 'choose' === $kind ) {
				// Nothing is chosen until the shopper chooses in the window; the
				// row says what it starts at, as the set prices it.
				$low = null;
				foreach ( $row['choices'] as $i => $c ) {
					$row['choices'][ $i ]['on'] = false;
					if ( null === $low || $c['pay'] < $row['choices'][ $low ]['pay'] ) {
						$low = $i;
					}
				}
				$row['from']    = $row['choices'][ $low ];
				$row['ranged']  = count( array_unique( wp_list_pluck( $row['choices'], 'pay' ) ) ) > 1;
			}
		}
		$rows[] = $row;
	}
	// "In your cart" is this visitor's own basket: a page that says it is never
	// one a page cache may keep for everyone (a bundle's tray and the grid page
	// draw the box too, past the product page's own check).
	if ( in_array( true, wp_list_pluck( $rows, 'in_cart' ), true ) && function_exists( 'bundle_boss_page_not_cacheable' ) ) {
		bundle_boss_page_not_cacheable();
	}
	return $rows;
}

/** The variation the product's own defaults point to, else none (0). */
function bundle_boss_fbt_default_choice( WC_Product $p ): int {
	$attrs = array();
	foreach ( (array) $p->get_default_attributes() as $k => $v ) {
		$attrs[ 'attribute_' . $k ] = $v;
	}
	return $attrs ? (int) ( new WC_Product_Data_Store_CPT() )->find_matching_product_variation( $p, $attrs ) : 0;
}

/**
 * The name of a product's one choosing axis ("Colour", "Size"), for the
 * row's control; empty when it has several.
 */
function bundle_boss_fbt_axis_name( WC_Product $p ): string {
	$attrs = array_keys( (array) $p->get_variation_attributes() );
	return 1 === count( $attrs ) ? wc_attribute_label( $attrs[0], $p ) : '';
}

/** How a link row reads, by what it leads to. */
function bundle_boss_fbt_link_label( WC_Product $p ): string {
	if ( $p->is_type( 'bundle' ) ) {
		$noun = function_exists( 'bundle_boss_bundle_noun' ) ? bundle_boss_bundle_noun( $p ) : _x( 'bundle', 'bundle noun, singular', 'bundle-boss' );
		$open = ! function_exists( 'bundle_boss_bundle_is_configurable' ) || bundle_boss_bundle_is_configurable( $p );
		return $open
			/* translators: %s: the bundle noun (box, bundle, kit…) */
			? sprintf( __( 'Build your %s', 'bundle-boss' ), $noun )
			/* translators: %s: the bundle noun (box, bundle, kit…) */
			: sprintf( __( 'See the %s', 'bundle-boss' ), $noun );
	}
	if ( $p->is_type( 'grouped' ) ) {
		return __( 'Choose items', 'bundle-boss' );
	}
	return __( 'Choose options', 'bundle-boss' );
}

/**
 * A link row's price, short enough for a narrow row: what it starts at, as
 * the shop shows prices ("From £9.00"), or the one price a fixed bundle has.
 */
function bundle_boss_fbt_link_price_html( WC_Product $p ): string {
	list( $low, $from ) = bundle_boss_fbt_link_low( $p );
	if ( $low <= 0 ) {
		return '';
	}
	return $from
		/* translators: %s: the lowest price */
		? sprintf( __( 'From %s', 'bundle-boss' ), wc_price( $low ) )
		: wc_price( $low );
}

/**
 * What a link row's product starts at, as the shop shows prices, and whether
 * that is a "from" price (a choice) or the one price it has.
 *
 * @return array{0:float,1:bool}
 */
/**
 * A bundle's price for a bought-together row, in the shopper's currency: its
 * From (the cheapest build) when it is put together on its page, else its
 * price. The From is stored in the shop's money and was printed as it was,
 * "From ₺91,00" for a 91 euro bundle; it is converted as its own card
 * converts it (its get_price_html()). A price the currency plugin leaves alone
 * on a bundle (Price Based on Country, WooCommerce Multilingual &
 * Multicurrency) is converted too.
 */
function bundle_boss_fbt_bundle_price( WC_Product $p, bool $open ): float {
	if ( $open && method_exists( $p, 'get_from_price' ) ) {
		$current = method_exists( $p, 'get_current_from_price' ) ? $p->get_current_from_price() : null;
		return null !== $current ? (float) $current : bundle_boss_price_in_active_currency( $p, (float) $p->get_from_price() );
	}
	$price = (float) $p->get_price();
	return bundle_boss_cart_line_in_current_currency() ? bundle_boss_price_in_active_currency( $p, $price ) : $price;
}

function bundle_boss_fbt_link_low( WC_Product $p ): array {
	$from = true;
	if ( $p->is_type( 'variable' ) ) {
		$low = (float) $p->get_variation_price( 'min', true );
	} elseif ( $p->is_type( 'grouped' ) ) {
		$low = 0.0;
		foreach ( $p->get_children() as $cid ) {
			$c = wc_get_product( $cid );
			if ( $c && $c->is_purchasable() && $c->is_in_stock() && (float) $c->get_price() > 0 ) {
				$shown = (float) wc_get_price_to_display( $c );
				$low   = $low > 0 ? min( $low, $shown ) : $shown;
			}
		}
	} elseif ( $p->is_type( 'bundle' ) ) {
		$open = ! function_exists( 'bundle_boss_bundle_is_configurable' ) || bundle_boss_bundle_is_configurable( $p );
		$raw  = bundle_boss_fbt_bundle_price( $p, $open );
		$low  = $raw > 0 ? (float) wc_get_price_to_display( $p, array( 'price' => $raw ) ) : 0.0;
		$from = $open;
	} else {
		$low = (float) wc_get_price_to_display( $p );
	}
	return array( $low, $from );
}

/** "★ 4.7 (96)" when the shop shows ratings and the product has some. */
function bundle_boss_fbt_rating_html( WC_Product $p ): string {
	if ( ! function_exists( 'wc_review_ratings_enabled' ) || ! wc_review_ratings_enabled() || $p->get_review_count() < 1 ) {
		return '';
	}
	$avg = (float) $p->get_average_rating();
	return '<span class="bb-fbt-rating" aria-label="' . esc_attr(
		/* translators: 1: average rating out of 5, 2: number of reviews */
		sprintf( _n( 'Rated %1$s out of 5 from %2$d review', 'Rated %1$s out of 5 from %2$d reviews', $p->get_review_count(), 'bundle-boss' ), wc_format_decimal( $avg, 1 ), $p->get_review_count() )
	) . '"><span aria-hidden="true">★ ' . esc_html( wc_format_localized_decimal( wc_format_decimal( $avg, 1 ) ) ) . ' (' . esc_html( (string) $p->get_review_count() ) . ')</span></span>';
}

/**
 * A price with its struck own price beside it when discounted. Beside a VAT
 * switch each figure is written in both bases as worked out ($alt, $regular_alt).
 */
function bundle_boss_fbt_price_html( float $pay, float $regular, ?float $alt = null, ?float $regular_alt = null ): string {
	$incl     = 'incl' === get_option( 'woocommerce_tax_display_shop', 'incl' );
	$pay_html = null !== $alt ? bundle_boss_price_both( $pay, $alt, $incl ) : wp_kses_post( wc_price( $pay ) );
	$reg_html = null !== $alt && null !== $regular_alt ? bundle_boss_price_both( $regular, $regular_alt, $incl ) : wp_kses_post( wc_price( $regular ) );
	return ( $regular > $pay ? '<del>' . $reg_html . '</del> ' : '' ) . '<span class="bb-fbt-pay">' . $pay_html . '</span>';
}

/**
 * Draw the block.
 *
 * @param WC_Product $product The product it sits on.
 * @param string     $where   'box' (its own box under the product form, with
 *                            a button that adds the product and the ticks),
 *                            'form' (inside the product form, the page's
 *                            button counting the ticks), 'bundle' (a bundle's
 *                            tray) or 'alone' (its own form, on a grid page).
 */
function bundle_boss_fbt_print_block( WC_Product $product, string $where ) {
	static $drawn = array();
	// Inside the window an extra is answered in, the box would offer extras
	// of the extra: it is never drawn there.
	if ( ! bundle_boss_fbt_on( $product ) || isset( $drawn[ $product->get_id() ] ) || bundle_boss_fbt_framed() ) {
		return;
	}
	$rows = bundle_boss_fbt_rows( $product );
	if ( ! $rows ) {
		return;
	}
	// A page builder can print the form twice; the block draws once.
	$drawn[ $product->get_id() ] = true;

	$alone   = 'alone' === $where;
	$in_form = in_array( $where, array( 'form', 'box' ), true );
	$links   = bundle_boss_fbt_links_on( $product );
	$field   = 'bundle' === $where ? ' data-bb-cart-field' : '';
	$this_p  = $in_form && $product->is_type( 'simple' ) ? bundle_boss_fbt_line_shown( $product, 0.0 ) : null;
	// The same figure in the other VAT basis, so a VAT switch can flip the button's total too.
	$this_a  = null !== $this_p && bundle_boss_fbt_dual() ? bundle_boss_fbt_other_basis( $product, 0.0 ) : null;
	$label_n = 'bundle' === $where && function_exists( 'bundle_boss_bundle_noun' ) ? bundle_boss_bundle_noun( $product ) : '';
	$tag     = $alone ? 'form' : 'div';

	printf(
		'<%1$s class="bb-fbt bb-fbt--%2$s"%3$s data-bb-fbt="%2$s"%4$s%5$s%6$s data-anchor-name="%7$s"%8$s%9$s%10$s>',
		$tag, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal, form or div.
		esc_attr( $where ),
		$alone ? ' method="post" action=""' : '',
		null !== $this_p ? ' data-this-price="' . esc_attr( $this_p ) . '"' : '',
		'' !== $label_n ? ' data-noun="' . esc_attr( $label_n ) . '"' : '',
		null !== $this_a ? ' data-this-alt="' . esc_attr( $this_a ) . '"' : '',
		esc_attr( $product->get_name() ),
		bundle_boss_money_attr(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		bundle_boss_fbt_words_attr(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		// The money it is drawn in, where a currency plugin runs: drawn again
		// in a visitor's own on a page a cache kept (includes/page-cache-prices.php).
		function_exists( 'bundle_boss_page_money_fbt_attr' ) ? bundle_boss_page_money_fbt_attr( $where, $product ) : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	);
	?>
		<p class="bb-fbt-title"><?php esc_html_e( 'Frequently bought together', 'bundle-boss' ); ?></p>
		<?php
		// Why the prices are struck, said where they are: the box showed "£8.99
		// £7.64" and only the cart said why (shopper walk, 23 Oct 2026).
		$bb_fbt_off = bundle_boss_fbt_discount( $product );
		if ( $bb_fbt_off > 0 ) :
			?>
			<p class="bb-fbt-deal">
				<?php
				/* translators: %s: a percentage, like "15" */
				echo esc_html( sprintf( __( 'Save %s%% when you buy them together', 'bundle-boss' ), wc_format_localized_decimal( (string) (float) $bb_fbt_off ) ) );
				?>
			</p>
		<?php endif; ?>

		<?php
		// The box's script swaps these pictures as choices change, so lazy
		// loaders (WP Rocket, LiteSpeed, EWWW, Jetpack, Smush) are asked to
		// leave them be; the browser's own lazy loading stays.
		$bb_fbt_img = ' class="skip-lazy no-lazyload" data-skip-lazy="1" data-no-lazy="1" alt="" loading="lazy"';
		?>
		<div class="bb-fbt-strip" aria-hidden="true">
			<?php if ( ! $alone ) : ?>
				<span class="bb-fbt-thumb is-on" data-thumb="this"><img src="<?php echo esc_url( $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), bundle_boss_card_image_size() ) : wc_placeholder_img_src( 'woocommerce_thumbnail' ) ); ?>"<?php echo $bb_fbt_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed string ?>></span>
			<?php endif; ?>
			<?php foreach ( $rows as $i => $r ) : ?>
				<?php if ( ! $alone || $i > 0 ) : ?><span class="bb-fbt-plus">+</span><?php endif; ?>
				<span class="bb-fbt-thumb<?php echo $r['in_cart'] ? ' is-on' : ''; ?>" data-thumb="<?php echo esc_attr( $r['id'] ); ?>"><img src="<?php echo esc_url( $r['img'] ); ?>"<?php echo $bb_fbt_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed string ?>></span>
			<?php endforeach; ?>
		</div>

		<ul class="bb-fbt-rows">
			<?php if ( ! $alone ) : ?>
				<li class="bb-fbt-row is-this">
					<span class="bb-fbt-lead" aria-hidden="true"><span class="bb-fbt-dot"></span></span>
					<span class="bb-fbt-main"><span class="bb-fbt-name"><b><?php esc_html_e( 'This item:', 'bundle-boss' ); ?></b> <?php echo esc_html( $product->get_name() ); ?></span></span>
					<?php if ( $in_form ) : // A variable product's price arrives with the chosen variation. ?><span class="bb-fbt-price bb-fbt-this-price"><?php echo null !== $this_p ? wp_kses_post( wc_price( $this_p ) ) : ''; ?></span><?php endif; ?>
				</li>
			<?php endif; ?>
			<?php
			foreach ( $rows as $r ) :
				$p   = $r['product'];
				$uid = 'bb-fbt-' . $product->get_id() . '-' . $r['id'];
				if ( 'link' === $r['kind'] ) :
					?>
				<li class="bb-fbt-row is-link">
					<a class="bb-fbt-link" href="<?php echo esc_url( bundle_boss_fbt_link_url( $p, $product->get_id() ) ); ?>"<?php echo 'bundle' === $where ? ' target="_blank" rel="noopener"' : ''; // A bundle being built is kept: its page opens beside it. ?>>
						<span class="bb-fbt-lead" aria-hidden="true"><span class="bb-fbt-chev"></span></span>
						<span class="bb-fbt-main">
							<span class="bb-fbt-name"><?php echo esc_html( $p->get_name() ); ?></span>
							<span class="bb-fbt-meta"><span class="bb-fbt-cta"><?php echo esc_html( bundle_boss_fbt_link_label( $p ) ); ?></span></span>
						</span>
						<span class="bb-fbt-price bb-fbt-price--from"><?php echo wp_kses_post( bundle_boss_fbt_link_price_html( $p ) ); ?></span>
					</a>
				</li>
					<?php
					continue;
				endif;
				if ( $r['in_cart'] ) :
					?>
				<li class="bb-fbt-row is-in">
					<span class="bb-fbt-lead" aria-hidden="true"><span class="bb-fbt-in"></span></span>
					<span class="bb-fbt-main">
						<span class="bb-fbt-name"><?php if ( $links ) : ?><a class="bb-fbt-goto" href="<?php echo esc_url( $p->get_permalink() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $p->get_name() ); ?></a><?php else : ?><?php echo esc_html( $p->get_name() ); ?><?php endif; ?></span>
						<span class="bb-fbt-meta"><?php esc_html_e( 'In your cart', 'bundle-boss' ); ?></span>
					</span>
				</li>
					<?php
					continue;
				endif;
				$first = 'pick' === $r['kind'] ? current( wp_list_filter( $r['choices'], array( 'on' => true ) ) ) : ( 'choose' === $r['kind'] ? $r['from'] : $r );
				?>
				<li class="bb-fbt-row" data-row="<?php echo esc_attr( $r['id'] ); ?>">
					<span class="bb-fbt-lead">
						<input type="checkbox" class="bb-fbt-check" id="<?php echo esc_attr( $uid ); ?>" name="bb_fbt_items[]" value="<?php echo esc_attr( $r['id'] ); ?>"<?php echo $links ? ' aria-label="' . esc_attr( $p->get_name() ) . '"' : ''; ?><?php echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal attribute. ?><?php disabled( 'choose' === $r['kind'] || 'frame' === $r['kind'] || ( 'pick' === $r['kind'] && count( $r['axes'] ) > 1 ) ); ?>>
					</span>
					<span class="bb-fbt-main">
						<?php if ( $links ) : // The name opens the item's page, in a new tab so this page is kept; the box ticks. ?>
							<span class="bb-fbt-name"><a class="bb-fbt-goto" href="<?php echo esc_url( $p->get_permalink() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $p->get_name() ); ?></a></span>
						<?php else : ?>
							<label class="bb-fbt-name" for="<?php echo esc_attr( $uid ); ?>"><?php echo esc_html( $p->get_name() ); ?></label>
						<?php endif; ?>
						<?php
						$rating = bundle_boss_fbt_rating_html( $p );
						if ( 'frame' === $r['kind'] ) :
							// Its own questions: Choose options opens its own page in a
							// window over this one (js/fbt.js), and the answers ride
							// back in a field of the row, as its form sends them.
							?>
							<span class="bb-fbt-meta bb-fbt-chosen">
								<button type="button" class="bb-fbt-choose" aria-haspopup="dialog" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: the product name */ __( 'Choose options for “%s”', 'bundle-boss' ), $p->get_name() ) ); ?>"><?php esc_html_e( 'Choose options', 'bundle-boss' ); ?></button>
								<span class="bb-fbt-win" hidden data-name="<?php echo esc_attr( $p->get_name() ); ?>" data-img="<?php echo esc_url( $r['img'] ); ?>" data-frame="<?php echo esc_url( $r['frame'] ); ?>"></span>
								<input type="hidden" class="bb-fbt-var" name="bb_fbt_payload[<?php echo esc_attr( $r['id'] ); ?>]" value=""<?php echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal attribute. ?>>
								<?php echo $rating; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above. ?>
							</span>
							<?php
						elseif ( 'choose' === $r['kind'] ) :
							// More choices than a row holds: Choose options opens them
							// in a window over this page (js/fbt.js), and the choice
							// rides back in the same field a row's own choice uses.
							$bb_list = array();
							foreach ( $r['choices'] as $c ) {
								$bb_list[] = array(
									'id'      => $c['id'],
									'a'       => $c['a'],
									'pay'     => $c['pay'],
									'regular' => $c['regular'],
									'alt'     => $c['alt'],
									'ralt'    => $c['ralt'],
									'img'     => $c['img'],
								);
							}
							?>
							<span class="bb-fbt-meta bb-fbt-chosen">
								<button type="button" class="bb-fbt-choose" aria-haspopup="dialog" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: the product name */ __( 'Choose options for “%s”', 'bundle-boss' ), $p->get_name() ) ); ?>"><?php esc_html_e( 'Choose options', 'bundle-boss' ); ?></button>
								<span class="bb-fbt-win" hidden data-name="<?php echo esc_attr( $p->get_name() ); ?>" data-img="<?php echo esc_url( $r['img'] ); ?>" data-axes="<?php echo esc_attr( (string) wp_json_encode( $r['axes'] ) ); ?>" data-choices="<?php echo esc_attr( (string) wp_json_encode( $bb_list ) ); ?>" data-need="<?php echo esc_attr( sprintf( /* translators: %s: what to choose, e.g. "size" or "colour and size" */ __( 'Choose %s first.', 'bundle-boss' ), bundle_boss_fbt_axes_words( $r['axes'] ) ) ); ?>"></span>
								<input type="hidden" class="bb-fbt-var" name="bb_fbt_var[<?php echo esc_attr( $r['id'] ); ?>]" value=""<?php echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal attribute. ?>>
								<?php echo $rating; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above. ?>
							</span>
							<?php
						elseif ( 'pick' === $r['kind'] ) :
							$pills = count( $r['choices'] ) <= 8 && '' !== $r['axis'];
							$multi = count( $r['axes'] ) > 1;
							?>
							<span class="bb-fbt-meta">
								<?php if ( $multi ) : ?>
									<?php
									// One select per choice (Colour, Size), as the product page asks;
									// the row is ticked once every choice is made.
									$bb_list = array();
									foreach ( $r['choices'] as $c ) {
										$bb_list[] = array(
											'id'      => $c['id'],
											'a'       => $c['a'],
											'pay'     => $c['pay'],
											'regular' => $c['regular'],
											'alt'     => $c['alt'],
											'ralt'    => $c['ralt'],
											'img'     => $c['img'],
										);
									}
									?>
									<span class="bb-fbt-axes" data-choices="<?php echo esc_attr( (string) wp_json_encode( $bb_list ) ); ?>">
										<?php foreach ( $r['axes'] as $ax ) : ?>
											<select class="bb-fbt-axis" data-axis="<?php echo esc_attr( $ax['key'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: the choice (Colour, Size), 2: the product name */ __( '%1$s for %2$s', 'bundle-boss' ), $ax['label'], $p->get_name() ) ); ?>"<?php echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal attribute. ?>>
												<option value=""><?php echo esc_html( $ax['label'] ); ?></option>
												<?php foreach ( $ax['values'] as $val ) : ?>
													<option value="<?php echo esc_attr( $val['v'] ); ?>"><?php echo esc_html( $val['n'] ); ?></option>
												<?php endforeach; ?>
											</select>
										<?php endforeach; ?>
										<input type="hidden" class="bb-fbt-var" name="bb_fbt_var[<?php echo esc_attr( $r['id'] ); ?>]" value=""<?php echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal attribute. ?>>
									</span>
								<?php elseif ( $pills ) : ?>
									<span class="bb-fbt-opts" role="radiogroup" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: the choice (Colour, Size), 2: the product name */ __( '%1$s for %2$s', 'bundle-boss' ), $r['axis'], $p->get_name() ) ); ?>">
										<?php foreach ( $r['choices'] as $c ) : ?>
											<label class="bb-fbt-opt"><input type="radio" name="bb_fbt_var[<?php echo esc_attr( $r['id'] ); ?>]" value="<?php echo esc_attr( $c['id'] ); ?>" data-pay="<?php echo esc_attr( $c['pay'] ); ?>" data-regular="<?php echo esc_attr( $c['regular'] ); ?>"<?php echo null !== $c['alt'] ? ' data-alt="' . esc_attr( $c['alt'] ) . '" data-regular-alt="' . esc_attr( $c['ralt'] ) . '"' : ''; ?><?php echo '' !== $c['img'] ? ' data-img="' . esc_url( $c['img'] ) . '"' : ''; ?><?php checked( $c['on'] ); ?><?php echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal attribute. ?>><span><?php echo esc_html( $c['label'] ); ?></span></label>
										<?php endforeach; ?>
									</span>
								<?php else : ?>
									<select class="bb-fbt-select" name="bb_fbt_var[<?php echo esc_attr( $r['id'] ); ?>]" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: the product name */ __( 'Options for %s', 'bundle-boss' ), $p->get_name() ) ); ?>"<?php echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal attribute. ?>>
										<?php foreach ( $r['choices'] as $c ) : ?>
											<option value="<?php echo esc_attr( $c['id'] ); ?>" data-pay="<?php echo esc_attr( $c['pay'] ); ?>" data-regular="<?php echo esc_attr( $c['regular'] ); ?>"<?php echo null !== $c['alt'] ? ' data-alt="' . esc_attr( $c['alt'] ) . '" data-regular-alt="' . esc_attr( $c['ralt'] ) . '"' : ''; ?><?php echo '' !== $c['img'] ? ' data-img="' . esc_url( $c['img'] ) . '"' : ''; ?><?php selected( $c['on'] ); ?>><?php echo esc_html( $c['label'] ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php endif; ?>
								<?php echo $rating; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above. ?>
							</span>
						<?php elseif ( '' !== $rating ) : ?>
							<span class="bb-fbt-meta"><?php echo $rating; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above. ?></span>
						<?php endif; ?>
						<?php
						if ( in_array( $r['kind'], array( 'add', 'pick' ), true ) && bundle_boss_fbt_more_options( $p ) ) :
							// Options it can go without (a logo, a name): ticked, it goes in as it
							// is; Add options opens its own page in the window (js/fbt.js), and
							// what was added rides back in a field of the row, as its form sends it.
							?>
							<span class="bb-fbt-meta bb-fbt-more">
								<span class="bb-fbt-said" hidden></span>
								<button type="button" class="bb-fbt-addopts" aria-haspopup="dialog" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: the product name */ __( 'Add options for “%s”', 'bundle-boss' ), $p->get_name() ) ); ?>"><?php esc_html_e( 'Add options', 'bundle-boss' ); ?></button>
								<span class="bb-fbt-win" hidden data-name="<?php echo esc_attr( $p->get_name() ); ?>" data-img="<?php echo esc_url( $r['img'] ); ?>" data-frame="<?php echo esc_url( bundle_boss_fbt_frame_url( $p, $product->get_id() ) ); ?>"></span>
								<input type="hidden" class="bb-fbt-optpay" name="bb_fbt_payload[<?php echo esc_attr( $r['id'] ); ?>]" value=""<?php echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal attribute. ?>>
							</span>
						<?php endif; ?>
					</span>
					<?php // data-regular: its own price, struck beside the price with this product; a bundle's "Bought separately" counts it there (js/fbt.js). ?>
					<span class="bb-fbt-price" data-pay="<?php echo esc_attr( $first['pay'] ); ?>" data-regular="<?php echo esc_attr( $first['regular'] ); ?>"<?php echo null !== $first['alt'] ? ' data-alt="' . esc_attr( $first['alt'] ) . '"' . ( null !== ( $first['ralt'] ?? null ) ? ' data-regular-alt="' . esc_attr( $first['ralt'] ) . '"' : '' ) : ''; ?>><?php
					$bb_ph = bundle_boss_fbt_price_html( (float) $first['pay'], (float) $first['regular'], $first['alt'] ?? null, $first['ralt'] ?? null );
					if ( in_array( $r['kind'], array( 'choose', 'frame' ), true ) && ! empty( $r['ranged'] ) ) {
						/* translators: %s: the lowest price */
						$bb_ph = sprintf( __( 'From %s', 'bundle-boss' ), $bb_ph );
					}
					echo $bb_ph; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_price output through wp_kses_post.
					?></span>
				</li>
			<?php endforeach; ?>
		</ul>

		<?php if ( 'bundle' === $where || $alone ) : ?>
			<p class="bb-fbt-sum" hidden></p>
		<?php endif; ?>
		<?php if ( 'form' === $where ) : // Only where the ticks ride the product's own add. ?>
			<p class="bb-fbt-express" hidden><?php esc_html_e( 'Express pay returns when nothing is ticked.', 'bundle-boss' ); ?></p>
		<?php endif; ?>

		<input type="hidden" name="bb_fbt_anchor" value="<?php echo esc_attr( $product->get_id() ); ?>"<?php echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal attribute. ?>>
		<?php if ( $alone ) : ?>
			<?php if ( bundle_boss_fbt_discount( $product ) > 0 ) : ?>
				<p class="bb-fbt-note"><?php esc_html_e( 'The discount applies once this item is in your cart.', 'bundle-boss' ); ?></p>
			<?php endif; ?>
			<button type="submit" class="button bb-fbt-add" disabled><?php esc_html_e( 'Add selected to cart', 'bundle-boss' ); ?></button>
			<input type="hidden" name="bb_fbt_add" value="1">
			<?php wp_nonce_field( 'bb_fbt_add' ); ?>
		<?php endif; ?>
		<?php if ( 'box' === $where ) : ?>
			<?php
			// Pressed, it sends the product's own form with the ticks riding
			// along, so the product's choices, its checks and the theme's add
			// all run as they do for Add to cart. Its words follow the ticks.
			?>
			<button type="button" class="button alt bb-fbt-add bb-fbt-go" disabled><?php esc_html_e( 'Choose items to buy together', 'bundle-boss' ); ?></button>
		<?php endif; ?>
	<?php
	echo '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a literal, form or div.
}

/**
 * Whether a VAT switch (Tax Switch for WooCommerce) shows prices in both
 * bases here. The script repaints the figures, so it paints both too.
 */
function bundle_boss_fbt_dual(): bool {
	return defined( 'WDEVS_TAX_SWITCH_VERSION' ) && function_exists( 'wc_tax_enabled' ) && wc_tax_enabled();
}

/**
 * What one of this product comes to in the basket, as the basket shows it.
 * The companion discount comes off the price as entered and is rounded there,
 * as the cart takes it, and that price is then shown in the shop's basis (or
 * the other one) and rounded. Each product is a basket line of its own, so a
 * total is these added up: taking the discount off the shown price instead,
 * and adding up unrounded figures, quoted a penny off the basket for a shop
 * that shows prices in the other VAT basis.
 */
function bundle_boss_fbt_line_shown( WC_Product $p, float $discount, bool $other = false ): float {
	$price = (float) $p->get_price();
	if ( $discount > 0 && bundle_boss_fbt_line_converted_as_read() ) {
		// The basket takes the discount in the shop's money, rounds there and
		// lets the plugin convert the line once (bundle_boss_fbt_apply_discount):
		// taken off the lira price, a 24.50 euro cream read ₺1.257,92 over a
		// basket charging ₺1.257,67.
		$price = bundle_boss_price_in_active_currency( $p, bundle_boss_round_money( bundle_boss_fbt_line_price( $p ) * ( 1 - $discount / 100 ), bundle_boss_base_currency_decimals() ) );
	} elseif ( $discount > 0 ) {
		$price = bundle_boss_round_money( $price * ( 1 - $discount / 100 ) );
	}
	if ( $other ) {
		$price = 'incl' === get_option( 'woocommerce_tax_display_shop', 'incl' )
			? (float) wc_get_price_excluding_tax( $p, array( 'price' => $price ) )
			: (float) wc_get_price_including_tax( $p, array( 'price' => $price ) );
	} else {
		$price = (float) wc_get_price_to_display( $p, array( 'price' => $price ) );
	}
	return bundle_boss_round_money( $price );
}

/**
 * A product's price in the basis the shop does not display, with the
 * companion discount taken off the way the basket takes it. Worked out per
 * product, so a basket mixing VAT rates still totals right.
 */
function bundle_boss_fbt_other_basis( WC_Product $p, float $discount ): float {
	return bundle_boss_fbt_line_shown( $p, $discount, true );
}

// -----------------------------------------------------------------
// The block's own button, on a page with no product form (a grid): the
// ticked companions only. The product itself is bought through the grid,
// and the companions take their discount once it is in the basket.
// -----------------------------------------------------------------

add_action( 'wp_loaded', 'bundle_boss_fbt_handle_add', 25 );

function bundle_boss_fbt_handle_add() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified immediately below.
	if ( empty( $_POST['bb_fbt_add'] ) || empty( $_POST['_wpnonce'] ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), 'bb_fbt_add' ) ) {
		// Nothing is added, and the page says so: it used to come back as if
		// nothing had been pressed. The block's script fetches a live nonce
		// before it sends (js/fbt.js), so this is a page without it.
		if ( function_exists( 'wc_add_notice' ) && function_exists( 'WC' ) && WC()->session ) {
			wc_add_notice( __( 'This page has expired. Refresh it and try again.', 'bundle-boss' ), 'error' );
		}
		return;
	}
	$anchor_id = absint( $_POST['bb_fbt_anchor'] ?? 0 );
	$picked    = isset( $_POST['bb_fbt_items'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['bb_fbt_items'] ) ) : array();
	$chosen    = isset( $_POST['bb_fbt_var'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['bb_fbt_var'] ) ) : array();
	// phpcs:enable

	$anchor = $anchor_id ? wc_get_product( $anchor_id ) : null;
	if ( ! $anchor || ! bundle_boss_fbt_on( $anchor ) ) {
		return;
	}

	$only  = bundle_boss_fbt_companions_only( $anchor );
	$added = 0;
	// A page whose form is the plain one never posts here (its block rides
	// the form's own add); kept for one that still does, so it adds the
	// product too.
	if ( ! $only && $anchor->is_type( 'simple' ) && $anchor->is_purchasable() && $anchor->is_in_stock() ) {
		bundle_boss_fbt_adding( true );
		try {
			if ( WC()->cart->add_to_cart( $anchor_id ) ) {
				++$added;
			}
		} finally {
			bundle_boss_fbt_adding( false );
		}
	}
	$added += count( bundle_boss_fbt_add_companions( $anchor, $picked, $chosen, bundle_boss_fbt_posted_payloads() ) );

	if ( $added > 0 ) {
		wc_add_notice(
			sprintf(
				/* translators: %d: number of items added */
				_n( '%d item added to your cart.', '%d items added to your cart.', $added, 'bundle-boss' ),
				$added
			),
			'success'
		);
	}
	// Companions only: back to the page, where the product is still to be
	// bought, not on to a basket that does not hold it yet.
	wp_safe_redirect( $only ? get_permalink( $anchor_id ) : wc_get_cart_url() );
	exit;
}

// -----------------------------------------------------------------
// Assets, only on a product page whose block draws.
// -----------------------------------------------------------------

add_action( 'wp_enqueue_scripts', 'bundle_boss_fbt_enqueue', 20 );

function bundle_boss_fbt_enqueue() {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) {
		return;
	}
	$product = wc_get_product( get_the_ID() );
	if ( ! $product || ! bundle_boss_fbt_on( $product ) || ! bundle_boss_fbt_companion_ids( $product ) ) {
		return;
	}
	bundle_boss_fbt_enqueue_assets();
}

/**
 * The block script's settings (window.bundleBossFbt): the shop's money format
 * (currencySymbol, decimals, both separators, priceFormat), which the block
 * carries too as data-bb-money, then how figures are painted and the words.
 */
function bundle_boss_fbt_script_settings(): array {
	return bundle_boss_money_format() + array(
		// A VAT switch runs here: figures are painted in both bases.
		'taxSwitch'   => bundle_boss_fbt_dual(),
		// Where a live nonce is asked for (its own form, on a grid page), and
		// the block drawn again in the visitor's currency on a kept page.
		'ajaxUrl'     => bundle_boss_storefront_ajax_url(),
		'taxBasis'    => get_option( 'woocommerce_tax_display_shop', 'incl' ),
		/* translators: %d: number of items the button adds */
		'items'       => _n( '%d item', '%d items', 2, 'bundle-boss' ),
		/* translators: %d: number of items the button adds */
		'itemsOne'    => _n( '%d item', '%d items', 1, 'bundle-boss' ),
		/* translators: 1: number of extras, 2: the bundle noun (box, bundle, kit…), 3: their price */
		'withNoun'    => _n( '%1$d extra with your %2$s: +%3$s', '%1$d extras with your %2$s: +%3$s', 2, 'bundle-boss' ),
		/* translators: 1: number of extras, 2: the bundle noun (box, bundle, kit…), 3: their price */
		'withNounOne' => _n( '%1$d extra with your %2$s: +%3$s', '%1$d extras with your %2$s: +%3$s', 1, 'bundle-boss' ),
		/* translators: %d: number of items the button adds */
		'addLabel'    => _n( 'Add %d item to cart', 'Add %d items to cart', 2, 'bundle-boss' ),
		/* translators: %d: number of items the button adds */
		'addLabelOne' => _n( 'Add %d item to cart', 'Add %d items to cart', 1, 'bundle-boss' ),
		'inCart'      => __( 'In your cart', 'bundle-boss' ),
		// The box's own button: this item and one more, or all of them.
		'addBoth'     => __( 'Add both to cart', 'bundle-boss' ),
		/* translators: %d: how many items the button adds, three or more */
		'addAll'      => _n( 'Add all %d to cart', 'Add all %d to cart', 3, 'bundle-boss' ),
		'chooseItems' => __( 'Choose items to buy together', 'bundle-boss' ),
		// The window an extra's choices open in.
		'winAdd'      => __( 'Add', 'bundle-boss' ),
		/* translators: %s: the product the extra is bought with */
		'winWith'     => __( 'Bought together with %s', 'bundle-boss' ),
		'winClose'    => __( 'Close', 'bundle-boss' ),
		/* translators: 1: a choice let go because it does not come in the other one picked, e.g. "Navy", 2: that other choice, e.g. "Adult". Reads "Navy isn't available in Adult." */
		'winNotIn'    => __( '%1$s isn\'t available in %2$s.', 'bundle-boss' ),
		'winChange'   => __( 'Change', 'bundle-boss' ),
		/* translators: %s: the product name */
		'changeFor'   => __( 'Change options for “%s”', 'bundle-boss' ),
		/* translators: %d: how many more choices were made than the row shows */
		'more'        => __( '+%d more', 'bundle-boss' ),
		/* translators: %s: the lowest price */

		'from'        => __( 'From %s', 'bundle-boss' ),
	);
}

/**
 * The block's words, on the block as data-bb-fbt-words with its leading
 * space. Where our settings never reach the script (an optimisation plugin
 * delaying or combining scripts) it reads them here: without them its button
 * read "undefined · 40,20 €". The money format is data-bb-money's.
 */
function bundle_boss_fbt_words_attr(): string {
	$words = array_diff_key( bundle_boss_fbt_script_settings(), bundle_boss_money_format() );
	return ' data-bb-fbt-words="' . esc_attr( (string) wp_json_encode( $words ) ) . '"';
}

/**
 * The block's script and style, with its window: on a product page whose
 * block draws, and wherever the cart's row offers an extra chosen in the
 * window (Pro).
 */
function bundle_boss_fbt_enqueue_assets() {
	if ( wp_script_is( 'bundle-boss-fbt', 'enqueued' ) ) {
		return;
	}
	bundle_boss_register_money_script();
	wp_enqueue_script( 'bundle-boss-fbt', BUNDLE_BOSS_URL . 'js/fbt.js', array( 'bundle-boss-money' ), bundle_boss_asset_version( 'js/fbt.js' ), true );
	wp_localize_script( 'bundle-boss-fbt', 'bundleBossFbt', bundle_boss_fbt_script_settings() );
	wp_enqueue_style( 'bundle-boss-fbt', BUNDLE_BOSS_URL . 'css/fbt.css', array(), bundle_boss_asset_version( 'css/fbt.css' ) );
}
