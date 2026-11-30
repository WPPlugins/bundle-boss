<?php
/**
 * Bought together: an extra that asks its own questions, answered in a window.
 *
 * A product with options of its own (AddOnBoss and its kind: a name to print,
 * a position, an upload) cannot be ticked bare, and a link to its page lost
 * the set price and the box's one button. Its own page now opens in a window
 * over this one, drawn bare (its form and nothing else), where its options
 * run exactly as they do on its page, uploads included. The answers ride back
 * into the box as the form would send them, are checked here as WooCommerce
 * checks an add, and go in with the product at the set price: the discount
 * comes off the product's own price, and every option stays charged.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether a product is chosen in the window, its own page drawn there: its
 * options, its quantity grid (many colours and sizes at once, each a line of
 * its own), a bundle's builder, a grouped product's items. A grid this build
 * cannot draw is not.
 */
function bundle_boss_fbt_frames( WC_Product $p ): bool {
	return '' !== bundle_boss_fbt_window_way( $p );
}

/**
 * How a product opened in the window is added: its frame way (it must be
 * answered there), or 'form' for a product whose options are all optional,
 * opened with Add options (bundle_boss_fbt_more_options()).
 */
function bundle_boss_fbt_window_way( WC_Product $p ): string {
	$way = bundle_boss_fbt_frame_way( $p );
	return '' === $way && bundle_boss_fbt_more_options( $p ) ? 'form' : $way;
}

/**
 * How a product chosen in the window is added: 'grid' (its quantity grid's own
 * add), 'bundle' (the bundle's own add), 'grouped' (each of its items), 'form'
 * (its add-to-cart form, with its own questions); '' when it is not chosen there.
 */
function bundle_boss_fbt_frame_way( WC_Product $p ): string {
	$way = '';
	if ( $p->is_type( 'bundle' ) ) {
		$way = 'bundle';
	} elseif ( $p->is_type( 'grouped' ) ) {
		// Only with an item that can be bought.
		foreach ( $p->get_children() as $c ) {
			$cp  = wc_get_product( $c );
			$way = $cp && $cp->is_purchasable() && $cp->is_in_stock() ? 'grouped' : $way;
		}
	} elseif ( $p->is_type( array( 'simple', 'variable' ) ) ) {
		if ( bundle_boss_fbt_is_grid( $p ) ) {
			$way = 'grid';
		} elseif (
			bundle_boss_fbt_asks_on_its_page( $p )
			// Questions another plugin asks on its page (it says so by not
			// supporting an add from a list), or a choice left to "any".
			|| ( $p->is_type( 'simple' ) && ! $p->supports( 'ajax_add_to_cart' ) )
			|| ( $p->is_type( 'variable' ) && ! bundle_boss_fbt_variations( $p, false ) )
			// More colours and sizes than a row holds, and options it can go
			// without: its own page, where both are chosen at once. One window.
			|| ( $p->is_type( 'variable' ) && ! bundle_boss_fbt_variations( $p ) && bundle_boss_fbt_more_options( $p ) )
		) {
			$way = 'form';
		}
	}
	/**
	 * How a product bought together is chosen in the window: 'grid', 'bundle',
	 * 'grouped', 'form'; or '' to send the shopper to its page instead (a link
	 * that keeps the deal).
	 *
	 * @param string     $way The way.
	 * @param WC_Product $p   The product.
	 */
	return (string) apply_filters( 'bundle_boss_fbt_frame_way', $way, $p );
}

/** Whether a product sells through AddOnBoss's quantity grid here. */
function bundle_boss_fbt_is_grid( WC_Product $p ): bool {
	$grid = function_exists( 'addon_boss_product_uses_grid' ) && function_exists( 'addon_boss_ajax_grid_add' ) && addon_boss_product_uses_grid( $p );
	/**
	 * Whether a product sells through a quantity grid that adds by
	 * bundle_boss_fbt_grid_handler.
	 *
	 * @param bool       $grid Whether it does.
	 * @param WC_Product $p    The product.
	 */
	return (bool) apply_filters( 'bundle_boss_fbt_is_grid', $grid, $p );
}

/** The grid's own add, which answers in JSON: AddOnBoss's, unless another stands in. */
function bundle_boss_fbt_grid_handler(): callable {
	$h = apply_filters( 'bundle_boss_fbt_grid_handler', 'addon_boss_ajax_grid_add' );
	return is_callable( $h ) ? $h : '__return_null';
}

/** The products a window's order goes in as: itself, or a grouped product's items. */
function bundle_boss_fbt_frame_ids( WC_Product $p ): array {
	return $p->is_type( 'grouped' ) ? array_map( 'intval', $p->get_children() ) : array( $p->get_id() );
}

/**
 * Add a window's order the way its own page adds it, as its own button would,
 * with each line marked as bought together: a grid through the grid's add, a
 * bundle through the bundle's add, a grouped product's items one by one, each
 * past its own checks.
 *
 * @param WC_Product $p    The product chosen in the window.
 * @param array      $post The window's answers (bundle_boss_fbt_frame_payload()).
 * @param array      $data What each line carries besides (the bundle_boss_fbt mark), or none.
 * @return array{0:bool,1:string} Whether anything went in, and the page's own words when not.
 */
function bundle_boss_fbt_own_add( WC_Product $p, array $post, array $data ): array {
	$way  = bundle_boss_fbt_frame_way( $p );
	$ids  = bundle_boss_fbt_frame_ids( $p );
	$mark = static function ( $d, $pid ) use ( $ids, $data ) {
		if ( is_array( $d ) && in_array( (int) $pid, $ids, true ) && ! isset( $d['bundle_boss_fbt'] ) ) {
			$d = array_merge( $d, $data );
		}
		return $d;
	};
	if ( $data ) {
		add_filter( 'woocommerce_add_cart_item_data', $mark, 26, 2 );
	}
	try {
		if ( 'grouped' === $way ) {
			return bundle_boss_fbt_grouped_add( $p, $post );
		}
		if ( 'grid' === $way ) {
			$post['product_id'] = $p->get_id();
			$handler            = bundle_boss_fbt_grid_handler();
		} else {
			$post['bundle_id'] = $p->get_id();
			$handler           = 'bundle_boss_ajax_add_to_cart';
		}
		$json = bundle_boss_fbt_with_request(
			$post,
			static function () use ( $handler ) {
				return bundle_boss_json_through( $handler );
			}
		);
	} finally {
		remove_filter( 'woocommerce_add_cart_item_data', $mark, 26 );
	}
	$ok  = is_array( $json ) && ! empty( $json['success'] ) && ( ! empty( $json['data']['added'] ) || ! empty( $json['data']['cart_item_key'] ) );
	$say = is_array( $json ) && isset( $json['data']['message'] ) && empty( $json['success'] ) ? trim( wp_strip_all_tags( (string) $json['data']['message'] ) ) : '';
	return array( $ok, $say );
}

/**
 * A grouped product's items, as its form adds them: each with a quantity,
 * past its own checks. The first refusal's words come back.
 *
 * @return array{0:bool,1:string}
 */
function bundle_boss_fbt_grouped_add( WC_Product $p, array $post ): array {
	$asked = isset( $post['quantity'] ) && is_array( $post['quantity'] ) ? $post['quantity'] : array();
	$items = array_map( 'intval', $p->get_children() );
	$added = false;
	$say   = '';
	foreach ( $asked as $cid => $q ) {
		$cid = (int) $cid;
		$q   = min( 999, max( 0, (int) $q ) );
		$c   = $q && in_array( $cid, $items, true ) ? wc_get_product( $cid ) : null;
		if ( ! $c || ! $c->is_purchasable() ) {
			continue;
		}
		$kept = wc_get_notices();
		wc_clear_notices();
		$ok = bundle_boss_fbt_with_request(
			$post,
			static function () use ( $cid, $q ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own check, run as its form handler runs it.
				return apply_filters( 'woocommerce_add_to_cart_validation', true, $cid, $q ) && false !== WC()->cart->add_to_cart( $cid, $q );
			}
		);
		$errors = wc_get_notices( 'error' );
		wc_set_notices( $kept );
		$added = $added || $ok;
		if ( ! $ok && '' === $say && $errors ) {
			$say = trim( wp_strip_all_tags( (string) ( $errors[0]['notice'] ?? '' ) ) );
		}
	}
	if ( ! $added && '' === $say ) {
		/* translators: %d: how many different products the customer must add */
		$say = sprintf( _n( 'Pick at least %d product', 'Pick at least %d products', 1, 'bundle-boss' ), 1 );
	}
	return array( $added, $say );
}

/**
 * The product's own page, drawn bare for the window: opened from a product's
 * box ($where ''), or from the cart's row ('cart', Pro), each offering it on
 * its own terms.
 */
function bundle_boss_fbt_frame_url( WC_Product $p, int $anchor, string $where = '' ): string {
	$args = array( 'bb_frame' => $anchor );
	if ( '' !== $where ) {
		$args['bb_where'] = $where;
	}
	return (string) add_query_arg( $args, $p->get_permalink() );
}

/** The product the window was opened from, when this request draws a page inside it; else 0. */
function bundle_boss_fbt_framed(): int {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which way to draw a public page.
	return isset( $_GET['bb_frame'] ) ? absint( wp_unslash( $_GET['bb_frame'] ) ) : 0;
}

/**
 * Where the window was opened: '' a product's box, 'cart' the cart's row, and
 * for an offer's gift with options (Pro) 'gift' a product's offer box,
 * 'giftcart' the gift waiting in the cart.
 */
function bundle_boss_fbt_framed_where(): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, as above.
	return bundle_boss_fbt_where_word( sanitize_key( (string) wp_unslash( $_GET['bb_where'] ?? '' ) ) );
}

/** The same, as the window's own page posts it back. */
function bundle_boss_fbt_framed_where_posted(): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only, as above.
	return bundle_boss_fbt_where_word( sanitize_key( (string) wp_unslash( $_POST['bb_fbt_where'] ?? '' ) ) );
}

function bundle_boss_fbt_where_word( string $where ): string {
	$where = sanitize_key( $where );
	return in_array( $where, array( 'cart', 'gift', 'giftcart' ), true ) ? $where : '';
}

/**
 * The terms an extra is answered on: offered by the product's own box, at its
 * discount; or, through the filter, by another place that offers it (the
 * cart's row). Null when it is not on offer there.
 *
 * @return array{discount:float}|null
 */
function bundle_boss_fbt_frame_offer( WC_Product $anchor, WC_Product $p, string $where ): ?array {
	$offer = null;
	if ( '' === $where && bundle_boss_fbt_frames( $p ) && bundle_boss_fbt_on( $anchor ) && in_array( $p->get_id(), bundle_boss_fbt_addable_ids( $anchor ), true ) ) {
		$offer = array( 'discount' => bundle_boss_fbt_discount( $anchor ) );
	}
	/**
	 * The terms an extra is answered on in the window, by where it was opened.
	 *
	 * @param array|null $offer  array( 'discount' => float ), or null when not on offer.
	 * @param WC_Product $anchor The product it is bought with.
	 * @param WC_Product $p      The extra.
	 * @param string     $where  '' a product's box; 'cart' the cart's row.
	 */
	$offer = apply_filters( 'bundle_boss_fbt_frame_offer', $offer, $anchor, $p, $where );
	return is_array( $offer ) ? array( 'discount' => min( 100.0, max( 0.0, (float) ( $offer['discount'] ?? 0 ) ) ) ) : null;
}

/**
 * What a row chosen in the window starts at, as the set prices it and the
 * shop shows prices (or in the other basis): a bundle's lowest price, a
 * grouped product's cheapest item, a product's cheapest choice.
 */
function bundle_boss_fbt_frame_from( WC_Product $p, float $discount, bool $other = false ): float {
	if ( $p->is_type( 'grouped' ) ) {
		$low = null;
		foreach ( $p->get_children() as $cid ) {
			$c = wc_get_product( $cid );
			if ( $c && $c->is_purchasable() && $c->is_in_stock() && (float) $c->get_price() > 0 ) {
				$v   = bundle_boss_fbt_line_shown( $c, $discount, $other );
				$low = null === $low ? $v : min( $low, $v );
			}
		}
		return (float) $low;
	}
	if ( $p->is_type( 'bundle' ) ) {
		$open = ! function_exists( 'bundle_boss_bundle_is_configurable' ) || bundle_boss_bundle_is_configurable( $p );
		$raw  = bundle_boss_fbt_bundle_price( $p, $open ); // in the shopper's currency
		if ( $discount > 0 ) {
			$raw = bundle_boss_round_money( $raw * ( 1 - $discount / 100 ) );
		}
		if ( $other ) {
			$raw = 'incl' === get_option( 'woocommerce_tax_display_shop', 'incl' )
				? (float) wc_get_price_excluding_tax( $p, array( 'price' => $raw ) )
				: (float) wc_get_price_including_tax( $p, array( 'price' => $raw ) );
		} else {
			$raw = (float) wc_get_price_to_display( $p, array( 'price' => $raw ) );
		}
		return bundle_boss_round_money( $raw );
	}
	return bundle_boss_fbt_line_shown( bundle_boss_fbt_cheapest( $p ), $discount, $other );
}

/** The cheapest way to buy it: the cheapest choice of a product with choices. */
function bundle_boss_fbt_cheapest( WC_Product $p ): WC_Product {
	if ( $p->is_type( 'variable' ) ) {
		$prices = (array) ( $p->get_variation_prices()['price'] ?? array() );
		asort( $prices );
		$v = $prices ? wc_get_product( (int) key( $prices ) ) : null;
		if ( $v ) {
			return $v;
		}
	}
	return $p;
}

// -----------------------------------------------------------------
// The page in the window: the product's form, nothing else.
// -----------------------------------------------------------------

add_filter( 'show_admin_bar', 'bundle_boss_fbt_frame_no_bar', 99 );

function bundle_boss_fbt_frame_no_bar( $show ) {
	return bundle_boss_fbt_framed() ? false : $show;
}

add_filter( 'template_include', 'bundle_boss_fbt_frame_template', 99 );

function bundle_boss_fbt_frame_template( $template ) {
	if ( ! bundle_boss_fbt_framed() || ! function_exists( 'is_product' ) || ! is_product() ) {
		return $template;
	}
	$p = wc_get_product( get_queried_object_id() );
	return $p && bundle_boss_fbt_frames( $p ) ? BUNDLE_BOSS_PATH . 'templates/fbt-frame.php' : $template;
}

// The window's page is the product's own page drawn another way: never a
// page of its own to a search engine.
add_filter( 'wp_robots', 'bundle_boss_fbt_frame_robots' );

function bundle_boss_fbt_frame_robots( $robots ) {
	if ( bundle_boss_fbt_framed() ) {
		$robots['noindex'] = true;
	}
	return $robots;
}

add_action( 'wp_enqueue_scripts', 'bundle_boss_fbt_frame_enqueue', 30 );

function bundle_boss_fbt_frame_enqueue() {
	$anchor = bundle_boss_fbt_framed();
	if ( ! $anchor || ! function_exists( 'is_product' ) || ! is_product() ) {
		return;
	}
	$p = wc_get_product( get_queried_object_id() );
	if ( ! $p || ! bundle_boss_fbt_frames( $p ) ) {
		return;
	}
	bundle_boss_register_money_script(); // its chat-aside: the shop's chat button never shows in the window
	wp_enqueue_script( 'bundle-boss-fbt-frame', BUNDLE_BOSS_URL . 'js/fbt-frame.js', array( 'bundle-boss-money' ), bundle_boss_asset_version( 'js/fbt-frame.js' ), true );
	wp_localize_script(
		'bundle-boss-fbt-frame',
		'bundleBossFbtFrame',
		array(
			'ajax'    => bundle_boss_storefront_ajax_url(),
			'anchor'  => $anchor,
			'item'    => $p->get_id(),
			'where'   => bundle_boss_fbt_framed_where(),
			// An offer's gift (Pro): which offer, so its price is the offer's.
			'offer'   => in_array( bundle_boss_fbt_framed_where(), array( 'gift', 'giftcart' ), true ) ? absint( wp_unslash( $_GET['bb_offer_gift'] ?? 0 ) ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
			'free'    => __( 'Free', 'bundle-boss' ),
			'label'   => in_array( bundle_boss_fbt_framed_where(), array( 'gift', 'giftcart' ), true ) ? __( 'Free gift', 'bundle-boss' ) : __( 'Bought together', 'bundle-boss' ),
			'saveLbl' => __( 'You save', 'bundle-boss' ),
		)
	);
	wp_enqueue_style( 'bundle-boss-fbt-frame', BUNDLE_BOSS_URL . 'css/fbt-frame.css', array(), bundle_boss_asset_version( 'css/fbt-frame.css' ) );
}

// -----------------------------------------------------------------
// The answers: read as the form sends them, checked as WooCommerce checks an
// add, priced as the basket prices them.
// -----------------------------------------------------------------

/**
 * The answers as the product's form sends them, without anything only the
 * box decides: what to add, how many, and what it is bought with.
 *
 * @param string $raw The form, URL-encoded.
 * @return array The fields, unslashed.
 */
function bundle_boss_fbt_frame_payload( string $raw, string $way = 'form' ): array {
	$post = array();
	if ( '' !== $raw && strlen( $raw ) <= 262144 ) {
		parse_str( $raw, $post );
	}
	// Never the product being added, a line being edited or replaced, or an
	// offer's marker: those are the box's say. A bundle keeps its choices, a
	// grouped product how many of each item.
	$box = array( 'add-to-cart', 'product_id', 'action', 'bb_edit_line', 'edit_key', '_wpnonce', 'bundle_id', 'bb_offer_gift' );
	if ( 'bundle' !== $way ) {
		$box[] = 'bundle_selections';
	}
	if ( 'grouped' !== $way ) {
		$box[] = 'quantity';
	}
	foreach ( array_keys( $post ) as $k ) {
		if ( in_array( (string) $k, $box, true ) || 0 === strpos( (string) $k, 'bb_fbt' ) ) {
			unset( $post[ $k ] );
		}
	}
	if ( 'form' === $way ) {
		$post['quantity'] = 1;
	}
	return $post;
}

/**
 * Run something as if the request had carried these fields, as the product's
 * own form sends them, and put the real request back after.
 *
 * @param array    $post The fields, unslashed.
 * @param callable $fn   What to run.
 * @return mixed What it returned.
 */
function bundle_boss_fbt_with_request( array $post, callable $fn ) {
	// phpcs:disable WordPress.Security.NonceVerification -- the real request is kept and put back as it was.
	$was_post    = $_POST;
	$was_request = $_REQUEST;
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- the form's fields stand in for the request, slashed as WordPress slashes it, and are put back after.
	$_POST    = wp_slash( $post );
	$_REQUEST = $_POST;
	try {
		return $fn();
	} finally {
		$_POST    = $was_post;
		$_REQUEST = $was_request;
	}
	// phpcs:enable
}

/**
 * The choice the answers make, and, asked to check, whether the product's
 * own checks pass them: the add WooCommerce's form would make.
 *
 * @param WC_Product $p     The extra.
 * @param array      $post  The answers (bundle_boss_fbt_frame_payload()).
 * @param bool       $check Run the product's own checks.
 * @return array{vid:int,attrs:array}|WP_Error
 */
function bundle_boss_fbt_frame_line( WC_Product $p, array $post, bool $check ) {
	$vid   = 0;
	$attrs = array();
	if ( $p->is_type( 'variable' ) ) {
		$vid = absint( $post['variation_id'] ?? 0 );
		$v   = $vid ? wc_get_product( $vid ) : null;
		if ( ! $v || $v->get_parent_id() !== $p->get_id() || ! $v->is_purchasable() || ! $v->is_in_stock() ) {
			$axes = array();
			foreach ( array_keys( $p->get_variation_attributes() ) as $name ) {
				$axes[] = array( 'label' => wc_attribute_label( $name, $p ) );
			}
			/* translators: %s: what to choose, e.g. "size" or "colour and size" */
			return new WP_Error( 'bb_pick_first', sprintf( __( 'Choose %s first.', 'bundle-boss' ), bundle_boss_fbt_axes_words( $axes ) ) );
		}
		foreach ( $v->get_variation_attributes() as $name => $val ) {
			$attrs[ $name ] = '' === $val ? wc_clean( (string) ( $post[ $name ] ?? '' ) ) : $val;
		}
	}
	if ( ! $check ) {
		return array( 'vid' => $vid, 'attrs' => $attrs );
	}
	$said = bundle_boss_fbt_with_request(
		$post,
		static function () use ( $p, $vid, $attrs ) {
			$kept = wc_get_notices();
			wc_clear_notices();
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own check, run as its form handler runs it.
			$passed = (bool) apply_filters( 'woocommerce_add_to_cart_validation', true, $p->get_id(), 1, $vid, $attrs );
			$errors = wc_get_notices( 'error' );
			wc_set_notices( $kept );
			return array( $passed, $errors );
		}
	);
	if ( ! $said[0] ) {
		$first = $said[1] ? (string) ( $said[1][0]['notice'] ?? '' ) : '';
		$first = trim( wp_strip_all_tags( $first ) );
		return new WP_Error( 'bb_answers', '' !== $first ? $first : __( 'That item could not be added.', 'bundle-boss' ) );
	}
	return array( 'vid' => $vid, 'attrs' => $attrs );
}

/**
 * What a line's answers say, values only: "White, M · Left chest logo · SAM".
 * A ticked box says what was ticked, never a bare "Yes", and an answer's price
 * is left to the row's own price beside it.
 */
function bundle_boss_fbt_frame_words( array $line ): string {
	unset( $line['bundle_boss_fbt'] ); // the row says its own saving
	// A bundle says what is in it, by name: its basket notes are each item's price.
	if ( ! empty( $line['bundle_boss']['selections'] ) && is_array( $line['bundle_boss']['selections'] ) ) {
		$names = array();
		foreach ( $line['bundle_boss']['selections'] as $s ) {
			$item = is_array( $s ) ? wc_get_product( (int) ( ! empty( $s['variation_id'] ) ? $s['variation_id'] : ( $s['product_id'] ?? 0 ) ) ) : null;
			if ( $item ) {
				$q       = max( 1, (int) ( $s['qty'] ?? 1 ) );
				$name    = wp_strip_all_tags( $item->get_name() );
				/* translators: 1: what was chosen, e.g. "White, M", 2: how many */
				$names[] = 1 < $q ? sprintf( __( '%1$s × %2$d', 'bundle-boss' ), $name, $q ) : $name;
			}
		}
		return implode( ' · ', array_slice( $names, 0, 6 ) );
	}
	$ticks = array();
	foreach ( (array) ( $line[ bundle_boss_offer_aob_keys()['fields'] ] ?? array() ) as $s ) {
		if ( is_array( $s ) && 'checkbox' === ( $s['type'] ?? '' ) && '' !== (string) ( $s['label'] ?? '' ) ) {
			$ticks[ (string) $s['label'] ] = true;
		}
	}
	$words = array();
	if ( ! empty( $line['variation'] ) ) {
		$chosen = trim( wp_strip_all_tags( wc_get_formatted_variation( (array) $line['variation'], true, false ) ) );
		if ( '' !== $chosen ) {
			$words[] = $chosen;
		}
	}
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, asked as its cart asks it.
	foreach ( (array) apply_filters( 'woocommerce_get_item_data', array(), $line ) as $row ) {
		$name = trim( wp_strip_all_tags( html_entity_decode( (string) ( $row['key'] ?? ( $row['name'] ?? '' ) ), ENT_QUOTES ) ) );
		$text = trim( wp_strip_all_tags( html_entity_decode( (string) ( $row['display'] ?? ( $row['value'] ?? '' ) ), ENT_QUOTES ) ) );
		// "Front (+£4.00)": the price is the row's, beside it.
		$text = trim( (string) preg_replace( '/\s*\(\s*[+\x{2212}-][^()]*\d[^()]*\)\s*$/u', '', $text ) );
		if ( isset( $ticks[ $name ] ) ) {
			$text = $name;
		}
		if ( '' !== $text ) {
			$words[] = $text;
		}
	}
	return implode( ' · ', array_slice( $words, 0, 6 ) );
}

/** Whether a line carries answers of its own (its options), beyond its colour and size. */
function bundle_boss_fbt_frame_has_extras( array $line ): bool {
	unset( $line['bundle_boss_fbt'] );
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, asked as its cart asks it.
	return array() !== (array) apply_filters( 'woocommerce_get_item_data', array(), $line );
}

/**
 * What the extra comes to with these answers, as the basket will charge it:
 * worked out on a scratch basket holding it twice, at the set price and at its
 * own, so the window and the box show exactly what the till does.
 *
 * @param WC_Product $anchor The product the box is on.
 * @param int        $cid    The extra.
 * @param string     $raw    Its form, URL-encoded.
 * @param bool       $check  Run the product's own checks (the add); false for a running price.
 * @param string     $where  Where the window was opened (bundle_boss_fbt_frame_offer()).
 * @return array{pay:float,regular:float,save:float,alt:?float,ralt:?float,saveOther:?float,words:string,img:string}|WP_Error
 */
function bundle_boss_fbt_frame_answer( WC_Product $anchor, int $cid, string $raw, bool $check, string $where = '', int $qty = 1 ) {
	$p     = $cid ? wc_get_product( $cid ) : null;
	$offer = $p && bundle_boss_fbt_frames( $p ) ? bundle_boss_fbt_frame_offer( $anchor, $p, $where ) : null;
	if ( ! $offer ) {
		return new WP_Error( 'bb_not_offered', __( 'That item is no longer on offer.', 'bundle-boss' ) );
	}
	$way  = bundle_boss_fbt_window_way( $p );
	$post = bundle_boss_fbt_frame_payload( $raw, $way );
	if ( 'form' !== $way ) {
		return bundle_boss_fbt_own_answer( $anchor, $p, $post, $offer['discount'], $qty );
	}
	$line = bundle_boss_fbt_frame_line( $p, $post, $check );
	if ( is_wp_error( $line ) ) {
		return $line;
	}
	$discount = $offer['discount'];
	$got      = bundle_boss_scratch_cart(
		static function ( WC_Cart $scratch ) use ( $p, $post, $line, $discount ) {
			$keys = bundle_boss_fbt_with_request(
				$post,
				static function () use ( $scratch, $p, $line, $discount ) {
					// No product is recorded as bought with it, so the scratch line
					// keeps the discount without the box's product in the basket.
					$set = $discount > 0 ? $scratch->add_to_cart( $p->get_id(), 1, $line['vid'], $line['attrs'], array( 'bundle_boss_fbt' => array( 'discount' => $discount ) ) ) : false;
					$own = $scratch->add_to_cart( $p->get_id(), 1, $line['vid'], $line['attrs'] );
					return array( $set ? $set : $own, $own ? $own : $set );
				}
			);
			if ( ! $keys[0] ) {
				return null;
			}
			$scratch->calculate_totals();
			$set   = $scratch->get_cart_item( $keys[0] );
			$own   = $scratch->get_cart_item( $keys[1] );
			$shown = static function ( array $l, bool $other = false ): float {
				$raw = (float) $l['data']->get_price();
				if ( ! $other ) {
					return bundle_boss_round_money( (float) wc_get_price_to_display( $l['data'], array( 'price' => $raw ) ) );
				}
				return bundle_boss_round_money(
					'incl' === get_option( 'woocommerce_tax_display_shop', 'incl' )
						? (float) wc_get_price_excluding_tax( $l['data'], array( 'price' => $raw ) )
						: (float) wc_get_price_including_tax( $l['data'], array( 'price' => $raw ) )
				);
			};
			$pay     = $shown( $set );
			$regular = $own ? max( $pay, $shown( $own ) ) : $pay;
			$dual    = bundle_boss_fbt_dual();
			$alt     = $dual ? $shown( $set, true ) : null;
			$img_id  = $line['vid'] ? (int) get_post_thumbnail_id( $line['vid'] ) : 0;
			return array(
				'pay'       => $pay,
				'regular'   => $regular,
				'save'      => bundle_boss_round_money( $regular - $pay ),
				'alt'       => $alt,
				'ralt'      => $dual ? max( (float) $alt, $own ? $shown( $own, true ) : 0.0 ) : null,
				'saveOther' => $dual && $own ? bundle_boss_round_money( max( 0.0, $shown( $own, true ) - (float) $alt ) ) : null,
				'words'     => bundle_boss_fbt_frame_words( $set ),
				// Whether any option was answered, beyond its colour and size: a
				// row opened with Add options and left without one stays plain.
				'extra'     => bundle_boss_fbt_frame_has_extras( $set ),
				'vid'       => (int) $line['vid'],
				'img'       => $img_id ? (string) wp_get_attachment_image_url( $img_id, bundle_boss_card_image_size() ) : '',
			);
		},
		false
	);
	return is_array( $got ) ? $got : new WP_Error( 'bb_add_failed', __( 'That item could not be added.', 'bundle-boss' ) );
}

/**
 * A basket line's money as the shop shows it, the whole line ($qty units),
 * in the shop's basis or the other one.
 */
function bundle_boss_fbt_line_money( array $l, bool $other = false, int $qty = 1 ): float {
	$args = array(
		'price' => (float) $l['data']->get_price(),
		'qty'   => max( 1, $qty ),
	);
	if ( ! $other ) {
		return bundle_boss_round_money( (float) wc_get_price_to_display( $l['data'], $args ) );
	}
	return bundle_boss_round_money(
		'incl' === get_option( 'woocommerce_tax_display_shop', 'incl' )
			? (float) wc_get_price_excluding_tax( $l['data'], $args )
			: (float) wc_get_price_including_tax( $l['data'], $args )
	);
}

/**
 * What a window's order comes to bought together (a grid's, a bundle's, a
 * grouped product's), as the basket will charge it: on a scratch basket
 * holding the product it is bought with (as many as the page has, so as many
 * units take the set price as the basket allows), then the order through the
 * page's own add. Once more without the set price, for what it costs on its own.
 *
 * @return array{pay:float,regular:float,save:float,alt:?float,ralt:?float,saveOther:?float,words:string,img:string}|WP_Error
 */
function bundle_boss_fbt_own_answer( WC_Product $anchor, WC_Product $p, array $post, float $discount, int $qty ) {
	$ids = bundle_boss_fbt_frame_ids( $p );
	$run = static function ( bool $set ) use ( $anchor, $p, $ids, $post, $discount, $qty ) {
		return bundle_boss_scratch_cart(
			static function ( WC_Cart $scratch ) use ( $set, $anchor, $p, $ids, $post, $discount, $qty ) {
				$data = array();
				if ( $set && $discount > 0 ) {
					$a  = bundle_boss_fbt_cheapest( $anchor );
					$in = bundle_boss_fbt_with_request(
						array(),
						static function () use ( $scratch, $a, $qty ) {
							bundle_boss_fbt_adding( true );
							try {
								return $a->get_parent_id()
									? $scratch->add_to_cart( $a->get_parent_id(), max( 1, $qty ), $a->get_id(), $a->get_variation_attributes() )
									: $scratch->add_to_cart( $a->get_id(), max( 1, $qty ) );
							} finally {
								bundle_boss_fbt_adding( false );
							}
						}
					);
					// A product that cannot go in bare (a bundle) is not counted: then
					// the set price is shown on every unit, as with no product recorded.
					$data = array( 'bundle_boss_fbt' => $in ? array( 'discount' => $discount, 'anchor' => $anchor->get_id() ) : array( 'discount' => $discount ) );
				}
				list( $ok, $say ) = bundle_boss_fbt_own_add( $p, $post, $data );
				if ( ! $ok ) {
					return new WP_Error( 'bb_answers', '' !== $say ? $say : __( 'That item could not be added.', 'bundle-boss' ) );
				}
				bundle_boss_fbt_fit_quantities();
				$scratch->calculate_totals();
				$out = array(
					'pay'   => 0.0,
					'alt'   => 0.0,
					'words' => array(),
					'img'   => '',
				);
				foreach ( $scratch->get_cart() as $l ) {
					if ( ! in_array( (int) $l['product_id'], $ids, true ) ) {
						continue;
					}
					$q           = (int) $l['quantity'];
					$out['pay'] += bundle_boss_fbt_line_money( $l, false, $q );
					$out['alt'] += bundle_boss_fbt_line_money( $l, true, $q );
					// One line's choices read "White, S" (a grouped product's item, its
					// name); the same choice split by the together price reads as one.
					$w = str_replace( ' · ', ', ', bundle_boss_fbt_frame_words( $l ) );
					$w = '' === $w && 1 < count( $ids ) ? wp_strip_all_tags( $l['data']->get_name() ) : $w;
					$out['words'][ $w ] = ( $out['words'][ $w ] ?? 0 ) + $q;
					if ( '' === $out['img'] && ! empty( $l['variation_id'] ) ) {
						$img_id     = (int) get_post_thumbnail_id( (int) $l['variation_id'] );
						$out['img'] = $img_id ? (string) wp_get_attachment_image_url( $img_id, bundle_boss_card_image_size() ) : '';
					}
				}
				return $out;
			},
			false
		);
	};
	$set = $run( true );
	if ( ! is_array( $set ) ) {
		return $set instanceof WP_Error ? $set : new WP_Error( 'bb_add_failed', __( 'That item could not be added.', 'bundle-boss' ) );
	}
	$own     = $discount > 0 ? $run( false ) : $set;
	$pay     = bundle_boss_round_money( $set['pay'] );
	$regular = is_array( $own ) ? max( $pay, bundle_boss_round_money( $own['pay'] ) ) : $pay;
	$dual    = bundle_boss_fbt_dual();
	$words   = array();
	foreach ( $set['words'] as $w => $q ) {
		if ( 1 === count( $set['words'] ) && 1 === $q && '' !== (string) $w ) {
			$words[] = (string) $w; // one of one: what it is says it all
			break;
		}
		/* translators: 1: what was chosen, e.g. "White, M", 2: how many */
		$words[] = '' !== (string) $w ? sprintf( __( '%1$s × %2$d', 'bundle-boss' ), $w, $q ) : (string) $q;
	}
	return array(
		'pay'       => $pay,
		'regular'   => $regular,
		'save'      => bundle_boss_round_money( $regular - $pay ),
		'alt'       => $dual ? bundle_boss_round_money( $set['alt'] ) : null,
		'ralt'      => $dual ? bundle_boss_round_money( max( $set['alt'], is_array( $own ) ? $own['alt'] : 0.0 ) ) : null,
		'saveOther' => $dual && is_array( $own ) ? bundle_boss_round_money( max( 0.0, $own['alt'] - $set['alt'] ) ) : null,
		'words'     => implode( ' · ', array_slice( $words, 0, 6 ) ),
		'img'       => $set['img'],
	);
}

/**
 * Add an extra with its answers, at the set price. The product's own checks
 * run first, as on its page; if they refuse, nothing is added and their words
 * come back.
 *
 * @param array $also Fields the server adds after the answers are read (an
 *                    offer's gift marker), never taken from the answers.
 * @return string|WP_Error The name it went in under, or why it did not.
 */
function bundle_boss_fbt_frame_add( WC_Product $p, string $raw, array $data, array $also = array() ) {
	$way  = bundle_boss_fbt_window_way( $p );
	$post = array_merge( bundle_boss_fbt_frame_payload( $raw, $way ), $also );
	if ( 'form' !== $way ) {
		// A grid's, a bundle's or a grouped product's order, through its page's
		// own add: every line marked as bought together.
		list( $ok, $say ) = bundle_boss_fbt_own_add( $p, $post, $data );
		return $ok ? $p->get_name() : new WP_Error( 'bb_answers', '' !== $say ? $say : __( 'That item could not be added.', 'bundle-boss' ) );
	}
	$line = bundle_boss_fbt_frame_line( $p, $post, true );
	if ( is_wp_error( $line ) ) {
		return $line;
	}
	$key = bundle_boss_fbt_with_request(
		$post,
		static function () use ( $p, $line, $data ) {
			return WC()->cart->add_to_cart( $p->get_id(), 1, $line['vid'], $line['attrs'], $data );
		}
	);
	if ( ! $key ) {
		return new WP_Error( 'bb_add_failed', __( 'That item could not be added.', 'bundle-boss' ) );
	}
	$label = $line['attrs'] ? trim( wp_strip_all_tags( wc_get_formatted_variation( $line['attrs'], true, false ) ) ) : '';
	return $p->get_name() . ( '' !== $label ? ' (' . $label . ')' : '' );
}

/**
 * The window's answers as the box posts them, by product id.
 *
 * @return array<int,string>
 */
function bundle_boss_fbt_posted_payloads(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the storefront add the box rides; see bundle_boss_fbt_add_with_product().
	$out = array();
	if ( isset( $_POST['bb_fbt_payload'] ) && is_array( $_POST['bb_fbt_payload'] ) ) {
		foreach ( wp_unslash( $_POST['bb_fbt_payload'] ) as $cid => $raw ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a form to be parsed; each field is the product's own engine's to sanitise, as on its page.
			if ( is_string( $raw ) ) {
				$out[ absint( $cid ) ] = $raw;
			}
		}
	}
	// phpcs:enable
	return $out;
}

// The window asks as the shopper answers (a running price) and when Add to
// this set is pressed (the checks too). It changes nothing for anyone, so it
// carries no nonce, as the offer's look-ahead (includes/offers-total.php).
add_action( 'wp_ajax_bundle_boss_fbt_frame', 'bundle_boss_fbt_frame_ajax' );
add_action( 'wp_ajax_nopriv_bundle_boss_fbt_frame', 'bundle_boss_fbt_frame_ajax' );

function bundle_boss_fbt_frame_ajax() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- read-only, see above.
	$anchor = wc_get_product( absint( $_POST['bb_fbt_anchor'] ?? 0 ) );
	$cid    = absint( $_POST['bb_fbt_item'] ?? 0 );
	$raw    = isset( $_POST['bb_fbt_answers'] ) && is_string( $_POST['bb_fbt_answers'] ) ? wp_unslash( $_POST['bb_fbt_answers'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a form to be parsed, as above.
	$check  = 'add' === sanitize_key( wp_unslash( $_POST['bb_fbt_check'] ?? '' ) );
	$where  = bundle_boss_fbt_framed_where_posted();
	$offer  = absint( $_POST['bb_fbt_offer'] ?? 0 );
	// How many of the product it is bought with: the page's own quantity, or
	// from the cart, what the cart holds. As many units take the set price.
	$qty = min( 999, max( 1, absint( $_POST['bb_fbt_qty'] ?? 1 ) ) );
	// phpcs:enable
	if ( 'cart' === $where && $anchor && WC()->cart ) {
		$qty = 0;
		foreach ( WC()->cart->get_cart() as $l ) {
			$qty += (int) $l['product_id'] === $anchor->get_id() && ! bundle_boss_fbt_is_offer_gift( $l ) ? (int) $l['quantity'] : 0;
		}
		$qty = max( 1, $qty );
	}
	$none = new WP_Error( 'bb_not_offered', __( 'That item is no longer on offer.', 'bundle-boss' ) );
	if ( in_array( $where, array( 'gift', 'giftcart' ), true ) ) {
		/**
		 * An offer's gift with options, chosen in the window (Pro): what it comes
		 * to as the cart will charge it.
		 *
		 * @param array|WP_Error $got    The answer; an error until something answers.
		 * @param WC_Product     $anchor The product it is bought with.
		 * @param int            $cid    The gift's product.
		 * @param string         $raw    Its form, URL-encoded.
		 * @param bool           $check  Its own checks too (the add).
		 * @param int            $qty    How many of the product the page has.
		 * @param int            $offer  The offer.
		 */
		$got = $anchor ? apply_filters( 'bundle_boss_fbt_gift_answer', $none, $anchor, $cid, $raw, $check, $qty, $offer ) : $none;
	} else {
		$got = $anchor ? bundle_boss_fbt_frame_answer( $anchor, $cid, $raw, $check, $where, $qty ) : $none;
	}
	if ( is_wp_error( $got ) ) {
		wp_send_json_error( array( 'message' => $got->get_error_message() ) );
	}
	wp_send_json_success( $got );
}
