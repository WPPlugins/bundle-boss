<?php
defined( 'ABSPATH' ) || exit;

/**
 * Whether a bundle wears its small "Bundle" label: on the shop's product
 * cards and above its title on its own page. Tools, Appearance, Bundle label.
 * Shown unless the shop turned it off; stored as absence when shown, so a
 * shop that never opened the setting keeps the label it always had.
 *
 * @param WC_Product|null $product The bundle the label would mark.
 */
function bundle_boss_bundle_label_shown( $product = null ): bool {
	$shown = 'yes' !== get_option( 'bundle_boss_hide_bundle_label', '' );
	return (bool) apply_filters( 'bundle_boss_show_bundle_label', $shown, $product );
}

/**
 * Whether an optional item is in the bundle when its page opens (a shopper
 * can take it out), or starts left out (a shopper adds the ones they want).
 * Tools, Appearance, Optional items. In unless the shop chose otherwise;
 * stored as absence when in, so a shop that never opened the setting keeps
 * the pages it always had. A cart edit or a shared build always restores
 * what the shopper chose, whatever this says.
 *
 * @param array           $item    The bundle item, as stored.
 * @param WC_Product|null $product The bundle.
 */
function bundle_boss_optional_item_starts_included( array $item = array(), $product = null ): bool {
	$in = 'out' !== get_option( 'bundle_boss_optional_start', '' );
	return (bool) apply_filters( 'bundle_boss_optional_item_starts_included', $in, $item, $product );
}

// -----------------------------------------------------------------
// "Bundle" badge above the product title on bundle product pages.
// -----------------------------------------------------------------

add_action(
	'woocommerce_single_product_summary',
	function () {
		global $product;
		if ( $product && $product->is_type( 'bundle' ) && bundle_boss_bundle_label_shown( $product ) ) {
			// The shop's own word (Tools, Bundle word) when it set one, so a
			// shop selling "kits" is not badged "Bundle" over "Add Kit to
			// cart". A shop that set nothing keeps the badge it always had.
			$bb_badge = __( 'Bundle', 'bundle-boss' );
			if ( '' !== trim( (string) get_option( 'bundle_boss_noun_singular', '' ) ) ) {
				$bb_word  = bundle_boss_bundle_noun( $product );
				$bb_badge = function_exists( 'mb_strtoupper' )
					? mb_strtoupper( mb_substr( $bb_word, 0, 1 ) ) . mb_substr( $bb_word, 1 )
					: ucfirst( $bb_word );
			}
			echo '<span class="bundle-boss-product-badge">' . esc_html( $bb_badge ) . '</span>';
		}
	},
	4
);

// -----------------------------------------------------------------
// Template loader — tell WC where to find our templates.
// -----------------------------------------------------------------

add_filter( 'woocommerce_locate_template', 'bundle_boss_locate_template', 10, 3 );

function bundle_boss_locate_template( $template, $template_name, $template_path ) {
	$plugin_template = BUNDLE_BOSS_PATH . 'templates/' . $template_name;
	if ( file_exists( $plugin_template ) ) {
		return $plugin_template;
	}
	return $template;
}

// -----------------------------------------------------------------
// Never jump to the basket on a BundleBoss add. A bundle, a quantity grid or an
// optioned/field product is a configure-and-add experience; sending the shopper
// to the basket loses that context and their place to order more. So whatever
// the store's "redirect to cart after add" setting, keep them on the product
// page for BundleBoss products (the grid's own ajax add stays put separately).
// Regular products are untouched.
//
// The page it opens is a fresh one, a plain visit after the add, so a refresh
// or Back never sends the add again. An add a script makes (a theme adding
// without a reload) is never redirected: the script reads its own answer back,
// and a redirect gave it an empty page (#206). Choices that stay on screen
// after an add belong to the plugin that owns the product, which adds without
// a reload: a bundle's "After adding to the cart" (includes/after-add.php) and
// AddOnBoss's own "Keep the choices after Add to cart", set per product. A
// bundle with nothing to choose added from a list is not configured on a page:
// it adds in place, as any product added from a list does.
// -----------------------------------------------------------------

add_filter( 'woocommerce_add_to_cart_redirect', 'bundle_boss_keep_add_on_page', 20 );

function bundle_boss_keep_add_on_page( $url ) {
	// Only after an add: WooCommerce also asks this filter, while it draws a
	// page, for the cart address its shop cards' script links to. On a page
	// drawn again after a refused add, whose request still names the product,
	// that "View cart" link went to the product's page (#206).
	if ( ! did_action( 'woocommerce_add_to_cart' ) || bundle_boss_add_in_background() ) {
		return $url;
	}
	$product = bundle_boss_add_kept_on_page();
	if ( ! $product ) {
		return $url;
	}
	// A bundle with nothing to choose, added by its shop card's link (where
	// WooCommerce's own add without a reload is off), is bought like a simple
	// product from a list: it adds in place (class-bundle-boss-product-bundle.php).
	// The shopper stays on the list with WooCommerce's added notice, on a fresh
	// copy of it so a refresh never adds it again, or goes to the cart when
	// the shop sends shoppers there, as its card's add without a reload does.
	if ( ! bundle_boss_request_is_post() && method_exists( $product, 'has_nothing_to_choose' ) && $product->has_nothing_to_choose() ) {
		if ( $url || 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ) {
			return $url;
		}
		return remove_query_arg( array( 'add-to-cart', 'quantity' ) );
	}
	$perma = get_permalink( $product->get_id() );
	return $perma ? $perma : $url;
}

/**
 * The product this request adds, when BundleBoss keeps its add on the
 * product's own page (a bundle, a quantity grid, a product with options);
 * null for any other.
 */
function bundle_boss_add_kept_on_page(): ?WC_Product {
	$pid = isset( $_REQUEST['add-to-cart'] ) ? absint( wp_unslash( $_REQUEST['add-to-cart'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WooCommerce verified the add-to-cart request upstream; this reads a product id only.
	if ( ! $pid && isset( $_REQUEST['product_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
		$pid = absint( wp_unslash( $_REQUEST['product_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
	}
	$product = $pid ? wc_get_product( $pid ) : null;
	return $product && bundle_boss_product_is_configurable( $product ) ? $product : null;
}

/** True when this request is a form's post (a page load), not a plain visit. */
function bundle_boss_request_is_post(): bool {
	return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
}

/**
 * Whether this add is a script's (a theme or plugin adding without a reload),
 * rather than the browser posting the product page. A script reads its own
 * answer back (a notice, the mini cart); a redirect to a page gave it an empty
 * one, so the theme's side cart opened without the new line, or nothing at all
 * said the add had worked.
 *
 * - admin-ajax: WoodMart's add from the product page posts the form there as
 *   action woodmart_ajax_add_to_cart. WooCommerce's own wc-ajax requests count
 *   as ajax too.
 * - Blocksy posts the form by fetch to the product's own address with
 *   blocksy_add_to_cart=yes, and only says it is ajax later, when it answers.
 * - The REST API, the Store API among it.
 * - Anything the browser marks as a script's: X-Requested-With, a JSON Accept,
 *   or a fetch (every current browser sends Sec-Fetch-Mode "navigate" for a
 *   page load, "cors" or "same-origin" for a fetch).
 */
function bundle_boss_add_in_background(): bool {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only read, to tell a script's add from the page's own.
	if ( wp_doing_ajax() || isset( $_GET['wc-ajax'] ) || isset( $_REQUEST['blocksy_add_to_cart'] ) ) {
		return true;
	}
	if ( isset( $_REQUEST['action'] ) && 'woodmart_ajax_add_to_cart' === $_REQUEST['action'] ) {
		return true;
	}
	// The REST API is not known as such until after WooCommerce has added
	// (REST_REQUEST is defined later in the request), so its address is read.
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || isset( $_GET['rest_route'] ) || false !== strpos( $uri, '/' . trailingslashit( rest_get_url_prefix() ) ) ) {
		return true;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( wp_is_json_request() ) {
		return true;
	}
	$with = isset( $_SERVER['HTTP_X_REQUESTED_WITH'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REQUESTED_WITH'] ) ) ) : '';
	if ( 'xmlhttprequest' === $with ) {
		return true;
	}
	$mode = isset( $_SERVER['HTTP_SEC_FETCH_MODE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_MODE'] ) ) ) : '';
	return '' !== $mode && 'navigate' !== $mode;
}

/**
 * Whether this product needs configuring before it can be bought, which is what
 * turns the shop-loop button from "Add to cart" into "Choose options".
 *
 * A bundle always does. Anything ELSE that needs configuring needs it on its own
 * product page, which is not a bundle's business, so that half of the question
 * is asked rather than answered here. With nobody answering, a plain product is
 * a plain product and the loop button is the one WooCommerce would have shown.
 */
function bundle_boss_product_is_configurable( $product ): bool {
	if ( ! $product instanceof WC_Product ) {
		return false;
	}
	if ( $product->is_type( 'bundle' ) ) {
		return true;
	}
	return (bool) apply_filters( 'boss_product_is_configurable', false, $product );
}

// -----------------------------------------------------------------
// Inject stock_quantity into each variation's JS data so the
// frontend picker can show low-stock badges and catch conflicts
// before the customer even submits.
// -----------------------------------------------------------------

add_filter( 'woocommerce_available_variation', 'bundle_boss_inject_variation_stock', 10, 3 );

function bundle_boss_inject_variation_stock( array $data, WC_Product_Variable $product, WC_Product_Variation $variation ): array {
	$data['bundle_boss_stock_qty'] = $variation->managing_stock() ? $variation->get_stock_quantity() : null;
	return $data;
}

// -----------------------------------------------------------------
// Enqueue frontend assets on bundle product pages.
// -----------------------------------------------------------------

add_action( 'wp_enqueue_scripts', 'bundle_boss_frontend_enqueue' );

// Cart/checkout get their own small stylesheet (the main bundle.css
// only loads on bundle product pages).
add_action( 'wp_enqueue_scripts', 'bundle_boss_cart_styles' );
// Any other page that shows a mini cart: told by the time the page's head is
// printed (a theme's header cart), else by its footer (a cart widget in a
// sidebar, a mini cart a theme draws in the page), where it is printed.
add_action( 'wp_enqueue_scripts', 'bundle_boss_mini_cart_styles', 100 );
add_action( 'wp_footer', 'bundle_boss_mini_cart_styles', 1 );
add_filter( 'render_block_woocommerce/mini-cart', 'bundle_boss_mini_cart_block_seen' );

function bundle_boss_cart_styles() {
	if ( ! function_exists( 'is_cart' ) ) {
		return;
	}

	$is_cart_page = is_cart() || is_checkout();

	// The component-list styling has to reach the mini-cart too, which can
	// render on any page. Load it on the cart/checkout, on a bundle's own
	// product page (the mini-cart refreshes there right after an add), and on
	// any page once a bundle is already sitting in the cart: a theme's side
	// cart drawn by its own script (no cart fragments, no WooCommerce mini
	// cart) shows it there. Any other page that shows a mini cart gets it
	// below, whatever the basket holds, so a page a cache keeps has it too.
	$needs_styles = $is_cart_page;
	if ( ! $needs_styles && is_product() ) {
		$product      = wc_get_product( get_queried_object_id() );
		$needs_styles = $product && $product->is_type( 'bundle' );
	}
	if ( ! $needs_styles && WC()->cart ) {
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( ! empty( $cart_item['bundle_boss'] ) ) {
				$needs_styles = true;
				break;
			}
		}
	}

	if ( $needs_styles ) {
		bundle_boss_enqueue_cart_styles( $is_cart_page );
	}
}

/**
 * The stylesheet on a page that shows a mini cart, whatever the visitor's
 * basket holds.
 *
 * It loaded only once a bundle sat in the visitor's basket (it still does,
 * above), so a page cache kept whichever the first visitor's basket decided:
 * the next visitor with a bundle in theirs opened the side cart on a kept
 * page with none, its bundle's contents in one unstyled run. A page that
 * shows a mini cart now has it whatever the basket: one WooCommerce's cart
 * fragments fill (a theme's header cart, the Cart widget, a side cart
 * plugin), one drawn in the page, or the Mini-Cart block. 2.7 KB (1.1 KB
 * gzipped).
 */
function bundle_boss_mini_cart_styles(): void {
	if ( ! function_exists( 'is_cart' ) || wp_style_is( 'bundle-boss-cart', 'enqueued' ) || wp_style_is( 'bundle-boss-cart', 'done' ) ) {
		return;
	}
	$shows = wp_script_is( 'wc-cart-fragments', 'enqueued' ) || did_action( 'woocommerce_before_mini_cart' ) || ! empty( $GLOBALS['bundle_boss_mini_cart_block'] );
	/**
	 * Whether this page shows a mini cart, and so the bundle lines' styles
	 * (css/cart.css). For a side cart that neither uses WooCommerce's cart
	 * fragments nor draws WooCommerce's mini cart.
	 *
	 * @param bool $shows
	 */
	if ( apply_filters( 'bundle_boss_page_shows_mini_cart', $shows ) ) {
		bundle_boss_enqueue_cart_styles( false );
	}
}

/** The Mini-Cart block is on the page (a block theme draws its header before the head is printed). */
function bundle_boss_mini_cart_block_seen( $html ) {
	$GLOBALS['bundle_boss_mini_cart_block'] = true;
	return $html;
}

/**
 * Queue css/cart.css with the shop's brand colour and corners; on the cart
 * and checkout, the tier upsell callout's too.
 */
function bundle_boss_enqueue_cart_styles( bool $is_cart_page ): void {
	wp_enqueue_style(
		'bundle-boss-cart',
		BUNDLE_BOSS_URL . 'css/cart.css',
		array(),
		bundle_boss_asset_version( 'css/cart.css' )
	);

	$brand = bundle_boss_brand_colour_css() . bundle_boss_corner_style_css();
	if ( '' !== $brand ) {
		wp_add_inline_style( 'bundle-boss-cart', $brand );
	}
	// The tier-upsell callout (rendered on woocommerce_before_cart) shares
	// this stylesheet instead of printing an inline style block. It only
	// renders on the cart, so only add its CSS there.
	if ( $is_cart_page ) {
		wp_add_inline_style( 'bundle-boss-cart', bundle_boss_tier_upsell_css() );
	}
	/** The cart's stylesheet is queued: styles of its own can join it (Pro). */
	do_action( 'bundle_boss_cart_styles_enqueued' );
}

/**
 * How a bundle's main product image behaves on the configurator page:
 * 'show' (default, unchanged) | 'hero' (the chosen colour swaps it) | 'hide'.
 */
/**
 * How much of the page the builder gets: 'column' (default, the summary column
 * beside the photo, exactly as before) or 'full' (the whole content width,
 * under the photo). Only the known value switches it, so stored rubbish or an
 * older export leaves the page laid out the way it already was.
 */
function bundle_boss_builder_width( $product ): string {
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'bundle' ) ) {
		return 'column';
	}
	return 'full' === $product->get_meta( '_bundle_builder_width' ) ? 'full' : 'column';
}

/**
 * The image size a bundle card asks for: always one that keeps the photo's
 * shape. WooCommerce's catalogue thumbnail is cropped to a square on many
 * shops (Products > Thumbnail cropping 1:1), so a tall garment photo lost
 * its collar and hem before the card drew it, and no card setting could
 * bring them back (a live shop, Oct 2026). 'medium' keeps the shape at up
 * to 300px, enough for compact cards, chips and tiles; the product-page
 * size, also uncropped, for cards drawn larger.
 *
 * @param string $card_size compact | comfortable | large.
 */
function bundle_boss_card_image_size( string $card_size = 'compact' ): string {
	return 'compact' === $card_size ? 'medium' : 'woocommerce_single';
}

/**
 * The photo a Pick one or Pick many card shows, and the step and chosen bar
 * once a card is picked: the whole picture. The shop's thumbnail size is
 * cropped square by default, so a photo of any other shape lost its edges on
 * the card; the single product size is never cropped. The smaller copies of
 * the same shape ride along (srcset) with the width the photo is drawn at
 * (sizes), so the browser fetches one near that width, sharp on a retina
 * screen and light on a small card.
 *
 * @param int    $image_id The attachment.
 * @param string $where    Where it is drawn: a card size ('compact', 'comfortable',
 *                         'large'), a card in the Slim list ('slim'), the step's photo ('step', or 'step_grid' in the
 *                         grid layout) or the chosen bar ('bar').
 * @return array{src:string,srcset:string,sizes:string} Empty strings for no photo.
 */
function bundle_boss_card_photo( int $image_id, string $where = 'compact' ): array {
	$photo = array(
		'src'    => '',
		'srcset' => '',
		'sizes'  => '',
	);
	if ( $image_id <= 0 ) {
		return $photo;
	}
	$src = wp_get_attachment_image_url( $image_id, 'woocommerce_single' );
	if ( ! $src ) {
		return $photo;
	}
	// The widths the stylesheet draws each at, measured: a compact card's
	// photo is 72px square; a comfortable card is about 175px on a computer
	// and half the page on a phone, a large one about 255px and the page's
	// width; the step's photo is a 116px square beside the list, or the top
	// of a card in the grid layout; the chosen bar's is 104px. In the Slim
	// list every card is a cell of the row's own grid, whatever its size
	// setting: at least 150px wide, so always under 300px (one more column
	// would fit), and three to a row on a phone, a third of the screen at
	// most (measured 71 to 203px from 320 to 1920 wide, 21 Nov 2026; it
	// claimed 72px and a card fetched its 100px copy for a 150px photo).
	$widths          = array(
		'compact'     => '72px',
		'slim'        => '(max-width: 600px) 34vw, 300px',
		'comfortable' => '(max-width: 600px) 50vw, 200px',
		'large'       => '(max-width: 600px) 90vw, 280px',
		'step'        => '116px',
		'step_grid'   => '(max-width: 600px) 90vw, 340px',
		'bar'         => '104px',
	);
	$photo['src']    = (string) $src;
	$photo['srcset'] = (string) wp_get_attachment_image_srcset( $image_id, 'woocommerce_single' );
	$photo['sizes']  = '' !== $photo['srcset'] ? ( $widths[ $where ] ?? $widths['compact'] ) : '';
	return $photo;
}

/**
 * The src, srcset and sizes attributes for a photo from bundle_boss_card_photo(),
 * escaped, each with its leading space, and the marks that keep a page
 * optimiser's lazy loader off it (bundle_boss_no_lazy_attrs()). Empty for no
 * photo. The tag also needs the skip-lazy class.
 *
 * @param array{src:string,srcset:string,sizes:string} $photo The photo.
 */
function bundle_boss_card_photo_attrs( array $photo ): string {
	if ( '' === (string) ( $photo['src'] ?? '' ) ) {
		return '';
	}
	$attrs = ' src="' . esc_url( (string) $photo['src'] ) . '"';
	if ( '' !== (string) ( $photo['srcset'] ?? '' ) ) {
		$attrs .= ' srcset="' . esc_attr( (string) $photo['srcset'] ) . '" sizes="' . esc_attr( (string) $photo['sizes'] ) . '"';
	}
	return $attrs . bundle_boss_no_lazy_attrs();
}

/**
 * The marks that keep script lazy loaders (a theme's, LiteSpeed Cache's,
 * WP Rocket's and the like) off one of our photos, each with its leading
 * space; the tag carries the skip-lazy class beside them. Such a loader parks
 * the photo behind a placeholder until its own script runs: inside a card it
 * showed a grey panel on a live Flatsome shop, and on a photo our script
 * swaps (the pick, the chosen colour) the loader can put its stale copy back
 * over ours. The browser's own loading="lazy" is untouched: it never swaps.
 *
 * @return string
 */
function bundle_boss_no_lazy_attrs(): string {
	return ' data-no-lazy="1" data-skip-lazy="1"';
}

/**
 * The item's photo beside (or above) its choices: the product's own image,
 * drawn here rather than through wp_get_attachment_image(), whose attribute
 * filter is where themes hang their lazy loaders (bundle_boss_no_lazy_attrs()).
 *
 * @param WC_Product $product The item.
 * @param string     $where   The size the card draws it at (bundle_boss_card_photo()).
 * @return string The tag, or '' when the product has no image.
 */
function bundle_boss_item_photo_html( WC_Product $product, string $where ): string {
	$photo = bundle_boss_card_photo( (int) $product->get_image_id(), $where );
	if ( '' === $photo['src'] ) {
		return '';
	}
	return '<img' . bundle_boss_card_photo_attrs( $photo ) . ' class="bb-item-photo skip-lazy" alt="' . esc_attr( $product->get_name() ) . '" loading="lazy" decoding="async">';
}

/**
 * Whether a Pick one or Pick many row crops its card photos to fill the
 * square ("Fill the square") instead of showing the whole photo, the
 * default. Lives here because the Pick one template ships in the free
 * build; a slot saved before the choice existed shows the whole photo.
 *
 * @param array $item The bundle item.
 */
function bundle_boss_card_photo_fills( array $item ): bool {
	return 'fill' === ( $item['card_photo'] ?? '' );
}

/**
 * Slim list and Photo row show a short line under each item, from the item's
 * own short description. On unless the bundle switches it off (Display tab);
 * List and Grid never read it, so bundles on them are unchanged.
 *
 * @param WC_Product $bundle The bundle.
 */
function bundle_boss_show_item_lines( $bundle ): bool {
	return ! ( $bundle instanceof WC_Product ) || 'no' !== $bundle->get_meta( '_bundle_item_lines' );
}

/**
 * The item's one line: its short description as plain text, whitespace
 * folded, cut at a word near 140 characters (the row shows one line and ends
 * it with an ellipsis; the cut only keeps the markup small). Empty when the
 * product has none, so the row shows the name alone.
 *
 * @param WC_Product|null $item_product The item's product.
 */
function bundle_boss_item_short_line( $item_product ): string {
	if ( ! $item_product instanceof WC_Product ) {
		return '';
	}
	$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $item_product->get_short_description() ) ) );
	if ( '' === $text && $item_product->get_parent_id() ) {
		$parent = wc_get_product( $item_product->get_parent_id() );
		$text   = $parent ? trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $parent->get_short_description() ) ) ) : '';
	}
	if ( '' === $text || mb_strlen( $text ) <= 200 ) {
		return $text;
	}
	// Whole sentences while they fit, so the line never stops mid-thought; one
	// sentence longer than that is cut at a word.
	$out = '';
	foreach ( preg_split( '/(?<=[.!?])\s+/u', $text ) as $sentence ) {
		if ( mb_strlen( $out . ' ' . $sentence ) > 200 ) {
			break;
		}
		$out = trim( $out . ' ' . $sentence );
	}
	return '' !== $out ? $out : wp_html_excerpt( $text, 200, '…' );
}

function bundle_boss_main_image_mode( $product ): string {
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'bundle' ) ) {
		return 'show';
	}
	$mode = $product->get_meta( '_bundle_main_image_mode' );
	return in_array( $mode, array( 'hero', 'hide' ), true ) ? (string) $mode : 'show';
}

// Mark a bundle product page so the CSS can hide the main image, or the Builder
// JS can swap it from the chosen colour. A 'show' bundle adds no class, so an
// ordinary page is byte-identical to before.
add_filter( 'body_class', 'bundle_boss_main_image_body_class' );

function bundle_boss_main_image_body_class( $classes ) {
	if ( function_exists( 'is_product' ) && is_product() ) {
		$bb_product = wc_get_product( get_the_ID() );
		$mode       = bundle_boss_main_image_mode( $bb_product );
		// A bundle with NO images at all has nothing to show in the gallery
		// column; reflow like hide instead of reserving half the page for a
		// blank. A gallery without a featured image still counts as images.
		$no_image = $bb_product instanceof WC_Product
			&& $bb_product->is_type( 'bundle' )
			&& ! $bb_product->get_image_id()
			&& ! $bb_product->get_gallery_image_ids();
		if ( 'hide' === $mode || $no_image ) {
			$classes[] = 'bb-hide-main-image';
			// With no image at all a theme may print no gallery to hide, and the
			// details take the row anyway (css/bundle.css).
			if ( $no_image ) {
				$classes[] = 'bb-no-main-image';
			}
		} elseif ( 'hero' === $mode ) {
			$classes[] = 'bb-hero-main-image';
		}
		// The builder can also take the full content width under the photo. A
		// bundle left on the default adds no class, so its page is byte-identical
		// to before; only a merchant who chose 'full' gets the new layout.
		if ( 'full' === bundle_boss_builder_width( $bb_product ) ) {
			$classes[] = 'bb-builder-full';
		}
	}
	return $classes;
}

/**
 * Whether any of a bundle's items is a choice slot (or build-a-box). Determined
 * purely from the stored data (source = choice), so the free build can detect a
 * Builder-only bundle even though the Builder's own helpers are not loaded.
 */
function bundle_boss_has_choice_items( array $items ): bool {
	foreach ( $items as $it ) {
		if ( is_array( $it ) && 'choice' === ( $it['source'] ?? '' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether the shopper picks which products go in: a choice slot or a Build a
 * Box (source = choice), or an optional item to tick on or off. A kit whose
 * only choices are each item's size, colour or quantity is not one, nor is a
 * fixed set: the next one of those is the same products again, so "Start
 * another" has nothing to clear. Read off the stored items, as above, so the
 * free build and Pro give the same answer.
 */
function bundle_boss_bundle_has_product_picks( array $items ): bool {
	foreach ( $items as $it ) {
		if ( ! is_array( $it ) ) {
			continue;
		}
		if ( 'choice' === ( $it['source'] ?? '' ) || ! empty( $it['optional'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The kill switch for the listing assets.
 *
 * On by default: a bundle a customer cannot add is a lost sale, and we cannot
 * enumerate the plugins that inject one. But this widens what loads on a shop
 * page, and a store that suffers for it — an optimiser that mangles the extra
 * files, a listing where the weight is not worth it — should not have to wait
 * for a release from us. One line in wp-config.php puts them back exactly
 * where they were before this change:
 *
 *     define( 'BUNDLE_BOSS_LISTING_ASSETS', false );
 *
 * A bundle's own page is unaffected either way. That path is untouched by all
 * of this and keeps working with the switch off.
 *
 * @return bool
 */
function bundle_boss_listing_assets_enabled() {
	if ( defined( 'BUNDLE_BOSS_LISTING_ASSETS' ) ) {
		return (bool) BUNDLE_BOSS_LISTING_ASSETS;
	}
	return true;
}

/**
 * Whether a bundle's configurator can appear on this page.
 *
 * A bundle's own page is the obvious case. The one that is easy to miss, and
 * that cost a live shop every bundle sale, is a LISTING: quick-view modals and
 * AJAX filters fetch a bundle's configurator and drop it into the shop page.
 * That markup ships the Add button disabled for our JavaScript to enable, and
 * the fetched response carries no scripts of its own — so if our assets are
 * not already on the listing, nothing can ever wake the button and the
 * customer is left with a dead control and no explanation.
 *
 * @return bool
 */
function bundle_boss_page_may_show_a_bundle() {
	$may = false;

	if ( is_singular() ) {
		global $post;
		$product = wc_get_product( $post->ID ?? 0 );
		$may     = $product && $product->is_type( 'bundle' );
	}

	// A shop, category or tag listing that has at least one bundle in it. We
	// pay the asset cost only where a bundle is genuinely reachable.
	//
	// Deliberately NOT wc_get_product() per row: this runs on every shop page
	// load, before the loop has warmed any cache, and a big catalogue would
	// mean instantiating a product object for every product on the page just
	// to ask its type. Product type is a taxonomy, so one term query answers
	// it for the whole page.
	if ( ! $may && bundle_boss_listing_assets_enabled()
		&& function_exists( 'is_woocommerce' ) && is_woocommerce() ) {
		global $wp_query;
		$listed = ( $wp_query && ! empty( $wp_query->posts ) ) ? $wp_query->posts : array();
		$ids    = array();
		foreach ( $listed as $entry ) {
			$entry_id = is_object( $entry ) ? (int) ( $entry->ID ?? 0 ) : (int) $entry;
			if ( $entry_id ) {
				$ids[] = $entry_id;
			}
		}

		if ( $ids ) {
			$types = wp_get_object_terms( $ids, 'product_type', array( 'fields' => 'names' ) );
			$may   = ! is_wp_error( $types ) && in_array( 'bundle', (array) $types, true );
		}
	}

	/**
	 * Filter whether the storefront assets load on this page.
	 *
	 * A theme or quick-view plugin can pull a bundle into somewhere we cannot
	 * predict (a widget, a cross-sell rail, a page builder module). This is the
	 * hook that lets a site say so.
	 *
	 * @param bool $may Whether a bundle configurator can appear here.
	 */
	return (bool) apply_filters( 'bundle_boss_page_may_show_a_bundle', $may );
}

function bundle_boss_frontend_enqueue() {
	if ( ! bundle_boss_page_may_show_a_bundle() ) {
		return;
	}
	bundle_boss_enqueue_storefront_assets();
}

/**
 * A bundle's markup just RENDERED on this page, wherever the URL said we
 * were. Called from the pieces of loop-card markup only we print (the
 * "Bundle" badge, a bundle's price HTML), because they are the one honest
 * signal that survives every host: a page builder's shop module (Divi,
 * Elementor), a [products] shortcode on a plain page, a widget, a
 * cross-sell rail. Those render products through their own queries, so the
 * URL-time gate above — which reads the MAIN query — cannot see them, and
 * on such a page a quick view injected a configurator no script could ever
 * wake (found live: a shop whose whole storefront was a builder page).
 *
 * Late is fine: our scripts are footer scripts, and WordPress prints
 * late-enqueued styles in the footer. The one cost is the listing styling
 * arriving at the footer instead of the head, only on pages the URL gate
 * missed.
 *
 * @param WC_Product|null $bundle The bundle whose markup rendered, when the
 *                                caller knows it. A listing can hold several,
 *                                each needing different extras, and none of
 *                                them is the page's own product.
 */
function bundle_boss_render_touched_a_bundle( $bundle = null ) {
	// Only while a real page is being built for a visitor. wp_head has not
	// fired in admin screens, REST/AJAX fragments, emails, cron or WP-CLI,
	// so this one check excludes every context that has no page to carry
	// the assets (a fragment's host page enqueues for itself when our
	// badge or price renders there).
	if ( ! did_action( 'wp_head' ) || did_action( 'wp_footer' ) ) {
		return;
	}

	if ( ! wp_script_is( 'bundle-boss-frontend', 'enqueued' ) ) {
		bundle_boss_enqueue_storefront_assets();
	}

	/**
	 * A bundle rendered on the current page and the core storefront assets
	 * are enqueued. Premium modules hook this to bring their own assets on
	 * pages the URL-time gate could not predict; it fires per bundle
	 * rendered, so listeners must be idempotent (wp_enqueue_* already is).
	 *
	 * @param WC_Product|null $bundle The bundle that rendered, when known.
	 */
	do_action( 'bundle_boss_bundle_rendered', $bundle instanceof WC_Product ? $bundle : null );
}

/**
 * Whether the Tax Switch plugin shows this page's prices in both bases, and
 * the rate between them.
 *
 * Decided here rather than from the plugin's script: its compatibility object
 * only loads beside certain add-on plugins, while its server side wraps every
 * price in both bases regardless. A shop running it beside AddOnBoss alone got
 * dual prices everywhere except the figures our script paints, the bundle
 * total among them, which stayed in one basis whichever way the switch stood.
 * Off when the plugin is absent, taxes are off, or the product carries no tax.
 *
 * @return array{on:bool,rate?:float}
 */
function bundle_boss_wts_config(): array {
	if ( ! defined( 'WDEVS_TAX_SWITCH_VERSION' ) || ! function_exists( 'wc_tax_enabled' ) || ! wc_tax_enabled() ) {
		return array( 'on' => false );
	}
	$product = function_exists( 'is_product' ) && is_product() ? wc_get_product( get_queried_object_id() ) : null;
	if ( $product && 'taxable' !== $product->get_tax_status() ) {
		return array( 'on' => false );
	}
	$rate = array_sum( array_map( 'floatval', array_column( WC_Tax::get_base_tax_rates( $product ? $product->get_tax_class() : '' ), 'rate' ) ) );
	return array(
		'on'   => $rate > 0,
		'rate' => $rate,
	);
}

/**
 * The shop's money format, as our scripts write a price: the symbol, the
 * precision, both separators and where the symbol sits. The scripts write
 * prices as text, so the symbol ("&euro;" from WooCommerce) and the format
 * ("%2$s&nbsp;%1$s") arrive decoded.
 *
 * It reaches the scripts twice: in the settings WordPress prints beside them
 * (bundleBoss, bundleBossFbt), and on every bundle form and FBT block as
 * data-bb-money (bundle_boss_money_attr()), read by js/money.js where those
 * settings never arrive: an optimisation plugin delaying, deferring,
 * combining or moving scripts, or a page builder printing the bundle late.
 * The scripts used to write UK money then, and a euro shop showed its bundle
 * prices in pounds.
 *
 * @return array{currencySymbol:string,decimals:int,decimalSep:string,thousandSep:string,priceFormat:string,rate?:float,shownDecimals?:int,lineRate?:float,lineDecimals?:int}
 */
function bundle_boss_money_format(): array {
	$format = array(
		'currencySymbol' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
		'decimals'       => wc_get_price_decimals(),
		'decimalSep'     => html_entity_decode( wc_get_price_decimal_separator(), ENT_QUOTES, 'UTF-8' ),
		'thousandSep'    => html_entity_decode( wc_get_price_thousand_separator(), ENT_QUOTES, 'UTF-8' ),
		'priceFormat'    => html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' ),
	);
	// A currency plugin that converts a price only as it is printed (WOOCS/FOX
	// with "is multiple allowed" off: the shopper sees lira, the shop is paid
	// in euros) leaves every figure our scripts add up in the shop's money, so
	// the page printed "Total ₺91,00" for a 91 euro bundle under a title of
	// ₺5.390,87. The scripts keep the shop's decimals for the arithmetic, as
	// the basket does, and print each figure at the plugin's rate in the
	// shopper's decimals, as the plugin prints the shop's prices. Absent for
	// every other shop.
	$rate = bundle_boss_display_only_rate();
	if ( null !== $rate ) {
		$format['rate']          = $rate;
		$format['shownDecimals'] = $format['decimals'];
		$format['decimals']      = bundle_boss_base_currency_decimals();
	}
	// A plugin that converts the bundle line as it is read (WOOCS/FOX paid in
	// the shopper's currency, CURCY, YayCurrency) is handed the line in the
	// shop's money, rounded to the shop's decimals (bundle_boss_set_cart_item_price()),
	// and converts it once. The page took a percentage off the converted items
	// and rounded in lira: ₺5.391,07 over a basket charging ₺5.390,87. The
	// scripts round a percentage or amount off where the basket does, in the
	// shop's money at the line's rate (bbAsCharged in js/bundle.js). Absent
	// for every other shop.
	$line = bundle_boss_line_rate();
	if ( null !== $line ) {
		$format['lineRate']     = $line;
		$format['lineDecimals'] = bundle_boss_base_currency_decimals();
	}
	return $format;
}

/**
 * The rate a currency plugin converts the bundle line at when it converts the
 * line as it is read, or null: with the shop's own currency on screen, under a
 * plugin that leaves the line in the shopper's currency (Price Based on
 * Country, WooCommerce Multilingual & Multicurrency) and under one that
 * converts only as it prints (bundle_boss_display_only_rate()).
 *
 * Read off the plugin itself, the way it converts a product's price: a large
 * round figure converted and divided back, so a plugin that rounds what it
 * converts still gives its exact rate.
 */
function bundle_boss_line_rate(): ?float {
	if ( ! bundle_boss_currency_switched() || bundle_boss_cart_line_in_current_currency() || null !== bundle_boss_display_only_rate() ) {
		return null;
	}
	$probe = 1000000.0;
	$rate  = bundle_boss_convert_amount( $probe, 'price', new WC_Product_Simple() ) / $probe;
	/**
	 * The rate the running currency plugin converts the bundle line at, where
	 * it converts the line as it is read; null where it leaves the line alone.
	 *
	 * @param float|null $rate
	 */
	$rate = apply_filters( 'bundle_boss_line_rate', $rate > 0 && 1.0 !== $rate ? $rate : null );
	return is_numeric( $rate ) && (float) $rate > 0 ? (float) $rate : null;
}

/**
 * The rate a currency plugin prints prices at when it converts them only as
 * they are printed, never as they are worked out (WOOCS/FOX with multiple
 * currencies at checkout off), or null.
 */
function bundle_boss_display_only_rate(): ?float {
	if ( ! bundle_boss_currency_switched() ) {
		return null;
	}
	$rate  = null;
	$woocs = $GLOBALS['WOOCS'] ?? null;
	if ( is_object( $woocs ) && empty( $woocs->is_multiple_allowed ) && isset( $woocs->current_currency, $woocs->default_currency )
		&& $woocs->current_currency !== $woocs->default_currency && method_exists( $woocs, 'get_currencies' ) ) {
		$currencies = (array) $woocs->get_currencies();
		$rate       = (float) ( $currencies[ $woocs->current_currency ]['rate'] ?? 0 );
	}
	/**
	 * The rate prices are printed at, for a currency plugin that converts a
	 * price only as it is printed; null where prices are worked out in the
	 * shopper's currency already.
	 *
	 * @param float|null $rate
	 */
	$rate = apply_filters( 'bundle_boss_display_only_rate', $rate > 0 ? $rate : null );
	return is_numeric( $rate ) && (float) $rate > 0 ? (float) $rate : null;
}

/** The data-bb-money attribute for a root our scripts paint prices in, with its leading space. */
function bundle_boss_money_attr(): string {
	return ' data-bb-money="' . esc_attr( (string) wp_json_encode( bundle_boss_money_format() ) ) . '"';
}

/** js/money.js: the one reader of the money format, a dependency of every script that writes a price. */
function bundle_boss_register_money_script(): void {
	if ( ! wp_script_is( 'bundle-boss-money', 'registered' ) ) {
		wp_register_script( 'bundle-boss-money', BUNDLE_BOSS_URL . 'js/money.js', array(), bundle_boss_asset_version( 'js/money.js' ), true );
	}
}

function bundle_boss_enqueue_storefront_assets() {
	bundle_boss_register_money_script();
	wp_enqueue_script(
		'bundle-boss-frontend',
		BUNDLE_BOSS_URL . 'js/bundle.js',
		array( 'bundle-boss-money' ),
		bundle_boss_asset_version( 'js/bundle.js' ),
		true
	);

	// Independent of bundle.js (no dependency on purpose), so if a script
	// conflict stops the builder initialising, this still loads and reveals a
	// clear message instead of leaving a silently disabled Add-to-cart button.
	wp_enqueue_script(
		'bundle-boss-init-guard',
		BUNDLE_BOSS_URL . 'js/init-guard.js',
		array(),
		bundle_boss_asset_version( 'js/init-guard.js' ),
		true
	);

	wp_localize_script(
		'bundle-boss-frontend',
		'bundleBoss',
		bundle_boss_money_format() + array(
			// Relative, as WooCommerce's own: an absolute address on another
			// host or scheme than the page (a language's own domain, http
			// behind https) is a cross-origin call the browser refuses.
			'ajaxUrl'        => bundle_boss_storefront_ajax_url(),
			'nonce'          => wp_create_nonce( 'bundle_boss_add_to_cart' ),
			'cartUrl'        => wc_get_cart_url(),
			// Which basis the figures we localize are in ('incl' | 'excl').
			// A VAT-toggle plugin needs it to build the other basis for the
			// prices our JS paints after page load.
			'taxBasis'       => get_option( 'woocommerce_tax_display_shop', 'incl' ),
			// Whether that toggle runs here, and its rate (see the function).
			'wts'            => bundle_boss_wts_config(),
			'i18n'           => array(
				'unavailable'   => __( 'This combination is currently unavailable', 'bundle-boss' ),
				'youSave'       => __( 'You save', 'bundle-boss' ),
				// A saving names its basis, and the figure it is measured from
				// is said in words, never struck: a strike reads as the
				// product's own former price (ASA, Origin Sleep 2026).
				/* translators: %s: what the shopper saves against buying the bundle's items one by one, e.g. "£5.85". */
				'saveTogether'  => __( 'You save %s by buying together', 'bundle-boss' ),
				/* translators: %s: what the bundle's items cost bought one by one, e.g. "£26.85". */
				'boughtSep'     => __( 'Bought separately: %s', 'bundle-boss' ),
				/* translators: %s: the bundle's lowest possible price. */
				'fromPrice'     => __( 'From %s', 'bundle-boss' ),
				/* translators: %s: the bundle noun (Box, Kit, Bundle...). */
				'addToCart'     => __( 'Add %s to cart', 'bundle-boss' ),
				'stockOne'      => __( 'Only 1 left', 'bundle-boss' ),
				'stockLow'      => __( 'Only {n} left', 'bundle-boss' ),
				'stockConflict' => __( 'Not enough stock for one or more of your selections.', 'bundle-boss' ),
				// A press of Add while the build is unfinished marks each choice
				// still to make where it sits (bbSayWhy): "Choose your size" after
				// its name. The name comes from the shop, written in lower case
				// unless whyChooseCase says to keep it as shown. "your" rather
				// than "a": no guessing a/an from a shop's own names ("a uniform",
				// "an hour"), and one sentence for translators instead of three.
				/* translators: %s: the name of a choice still to make, as a word in the sentence, e.g. "colour", "print position". */
				'whyChooseYour' => __( 'Choose your %s', 'bundle-boss' ),
				/* translators: How a choice name is written inside "Choose your %s". Keep "lower" when your language writes it in lower case there; translate as "keep" when your language keeps nouns as written, e.g. German "Farbe". */
				'whyChooseCase' => _x( 'lower', 'how a choice name is written inside Choose your %s', 'bundle-boss' ),
				// A required box left empty is said the same way (bbSayEmptyField).
				/* translators: %s: the name of a box the shopper has to fill in, as a word in the sentence, e.g. "name on this garment". Written like the name in "Choose your %s". */
				'whyEnterYour'  => __( 'Enter your %s', 'bundle-boss' ),
				'whyAddFile'    => __( 'Add a file', 'bundle-boss' ),
				'whyTick'       => __( 'Tick this box', 'bundle-boss' ),
				'whyFillIn'     => __( 'Fill this in', 'bundle-boss' ),
				// One live region says, once per press, how many are left and
				// where the first one is.
				/* translators: %s: how many choices are still to make in the whole bundle, e.g. 1 */
				'whyCountOne'   => _n( '%s choice still needed.', '%s choices still needed.', 1, 'bundle-boss' ),
				/* translators: %s: how many choices are still to make in the whole bundle, e.g. 3 */
				'whyCountMany'  => _n( '%s choice still needed.', '%s choices still needed.', 2, 'bundle-boss' ),
				/* translators: 1: where the first missing choice is, e.g. "Everyday Tee" or "Everyday Tee, Item 1"; 2: what to do there, e.g. "Choose your size" */
				'whyAt'         => __( '%1$s: %2$s.', 'bundle-boss' ),
				/* translators: 1: the item's product name, e.g. "Everyday Tee"; 2: which of its rows, e.g. "Item 2" */
				'whyAtUnit'     => __( '%1$s, %2$s', 'bundle-boss' ),
				/* translators: %d: which item, counting from one */
				'whyItem'       => __( 'Item %d', 'bundle-boss' ),
				/* translators: %s: how many more the shopper still has to choose for this item, e.g. 3 */
				'whyMoreOne'    => _n( '%s still to choose', '%s still to choose', 1, 'bundle-boss' ),
				/* translators: %s: how many more the shopper still has to choose for this item, e.g. 3 */
				'whyMoreMany'   => _n( '%s still to choose', '%s still to choose', 2, 'bundle-boss' ),
				/* translators: %s: how many more than this item allows the shopper has chosen, e.g. 2 */
				'whyOver'       => __( '%s too many', 'bundle-boss' ),
				/* translators: %s: the bundle noun, e.g. bundle, box, kit */
				'whyChoose'     => __( 'Choose one to add your %s.', 'bundle-boss' ),
				/* translators: %s: the bundle noun, e.g. bundle, box, kit */
				'whyFinish'     => __( 'Finish this item to add your %s.', 'bundle-boss' ),
				/* translators: %s: the bundle noun, e.g. bundle, box, kit */
				'whyEmpty'      => __( 'Add at least one item to your %s.', 'bundle-boss' ),
				// Failure notices for the add-to-cart call. Previously raw
				// English literals in the JS, which no locale could reach.
				'addFailed'     => __( 'The bundle could not be added to the cart. Please try again.', 'bundle-boss' ),
				// When the add's answer cannot be read, by what happened: no
				// answer at all (a cart change), a security block (401/403/429),
				// a full reply that something else on the shop broke while the
				// cart shows no add, or an add the cart cannot confirm either
				// way (no answer, a gateway timeout: it may still go in).
				'unreachable'   => __( 'We couldn\'t reach the shop. Check your connection and try again.', 'bundle-boss' ),
				'blocked'       => __( 'The shop\'s security blocked this request. Please try again in a moment.', 'bundle-boss' ),
				'addStopped'    => __( 'Something on the shop stopped the bundle being added. Please try again, or contact the shop.', 'bundle-boss' ),
				'addUnconfirmed' => __( 'We couldn\'t confirm the add. Check your cart before trying again.', 'bundle-boss' ),
				'updateFailed'  => __( 'Could not update your cart.', 'bundle-boss' ),
				// Edit-mode / no-tray fallback notice.
				'addedToCart'   => __( 'Bundle added to your cart.', 'bundle-boss' ),
				'viewCart'      => __( 'View cart', 'bundle-boss' ),
				// Order tray. The %N$s tokens are filled by JS string-replace (not
				// sprintf), so any percent signs are literal. Nouns (box/bundle…)
				// are injected by JS from the product's setting, hence the %s.
				/* translators: %s: the discount percentage reached */
				'tierUnlocked'  => __( '%s% off unlocked', 'bundle-boss' ),
				/* translators: 1: extra boxes needed, 2: the noun (box/bundle…), 3: discount. Single-quoted so %N$s tokens survive PHP parsing. */
				'tierToUnlock'  => __( 'Add %1$s more %2$s to unlock %3$s% off', 'bundle-boss' ),
				/* translators: 1: extra boxes needed, 2: the noun (box/bundle…), 3: the next discount. */
				'tierReach'     => __( 'Add %1$s more %2$s to reach %3$s% off', 'bundle-boss' ),
				/* translators: %s: the merchant's singular bundle word, capitalised ("Box") */
				'trayAdded'     => __( '%s added to your cart', 'bundle-boss' ),
				/* translators: %s: the merchant's singular bundle word, capitalised ("Box") Shown after editing a box already in the basket. */
				'trayUpdated'   => __( '%s updated in your cart', 'bundle-boss' ),
				'editing'       => __( 'Editing', 'bundle-boss' ),
				'peekUpdate'    => __( 'Update', 'bundle-boss' ),
				// Ready to add again: the button while the add runs.
				'adding'        => __( 'Adding…', 'bundle-boss' ),
				/* translators: %s: the bundle noun (Box, Kit, Bundle...). */
				'updateOne'     => __( 'Update %s', 'bundle-boss' ),
				/* translators: 1: how many identical bundles the cart line holds, 2: the shop's word for them, plural (boxes, bundles). */
				'updateMany'    => __( 'Update %1$d %2$s', 'bundle-boss' ),
				/* translators: 1: count in basket, 2: the noun (boxes/bundles…), 3: running subtotal. */
				'trayBasket'    => __( 'Cart · %1$s %2$s · %3$s', 'bundle-boss' ),
				/* translators: %s: the running subtotal. */
				'trayCheckout'  => __( 'Checkout · %s', 'bundle-boss' ),
				'peekAdd'       => __( 'Add', 'bundle-boss' ),
				// Slim list and Photo row: what Add reads while a choice is still to make.
				'selectOptions' => __( 'Select options', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words for the same state on its own variable products.
				// The bar under the page, when How many? is above one: how
				// many bundles the total pays for, in the shop's word.
				/* translators: 1: how many bundles (How many?, 2 or more), 2: the shop's word for them, plural (bundles, boxes), 3: their total price. Reads "2 bundles · £34.20". */
				'peekMany'      => _n( '%1$d %2$s · %3$s', '%1$d %2$s · %3$s', 2, 'bundle-boss' ),
				'checkout'      => __( 'Checkout', 'bundle-boss' ),
				/* translators: %s: number of items in the box. */
				'itemOne'       => __( '%s item', 'bundle-boss' ),
				/* translators: %s: number of items in the box. */
				'itemMany'      => __( '%s items', 'bundle-boss' ),
				// The summary's own controls on each What's inside line,
				// worded as WooCommerce's cart words them.
				/* translators: %s: the item's name. */
				'recapLess'     => __( 'Reduce quantity of %s', 'bundle-boss' ),
				/* translators: %s: the item's name. */
				'recapMore'     => __( 'Increase quantity of %s', 'bundle-boss' ),
				/* translators: %s: the item's name. */
				'recapRemove'   => __( 'Remove %s', 'bundle-boss' ),
				'recapAddBack'  => __( 'Add back', 'bundle-boss' ),
				/* translators: %s: the item's name. */
				'recapAddBackOf' => __( 'Add back %s', 'bundle-boss' ),
				/* translators: %s: Quantity. */
				'recapQtyOf'    => __( '%s quantity', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words.
				// Said to a screen reader after a press on the summary.
				/* translators: %s: the item's name, taken out of the bundle from its summary. */
				'recapRemoved'  => __( 'Removed: %s', 'bundle-boss' ),
				/* translators: %s: the item's name, put back into the bundle from its summary. */
				'recapBack'     => __( 'Added back: %s', 'bundle-boss' ),
				/* translators: %s: what one item of a line comes to, its answers included, e.g. "£16.45". */
				'eachPrice'     => __( '%s each', 'bundle-boss' ),
				// An item on sale, read aloud in WooCommerce's own words.
				/* translators: %s: Original price. */
				'wasPrice'      => __( 'Original price was: %s.', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words.
				/* translators: %s: Current price. */
				'nowPrice'      => __( 'Current price is: %s.', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words.
				/* translators: %s: the plural noun (boxes/bundles…). Heading of the added-box list. */
				'yourBoxes'     => __( 'Your %s', 'bundle-boss' ),
				'edit'          => __( 'Edit', 'bundle-boss' ),
				'decrease'      => __( 'Decrease quantity', 'bundle-boss' ),
				'increase'      => __( 'Increase quantity', 'bundle-boss' ),
				/* translators: %s: the singular noun (box/bundle…). */
				'removeBox'     => __( 'Remove %s', 'bundle-boss' ),
				'removeWord'    => __( 'Remove', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own word.
				'shareCopied'   => __( 'Link copied ✓', 'bundle-boss' ),
				'shareManual'   => __( 'Copy this link:', 'bundle-boss' ),
				'close'         => __( 'Close', 'bundle-boss' ),
				'viewLarger'    => __( 'View the design larger', 'bundle-boss' ),
				// Chooser resilience: the spinner must never dead-end.
				'loading'       => __( 'Loading options…', 'bundle-boss' ),
				'loadFailed'    => __( 'The options did not load.', 'bundle-boss' ),
				'tryAgain'      => __( 'Try again', 'bundle-boss' ),
				// Large lists: the page bar and the category buttons.
				'prevPage'      => __( 'Previous page', 'bundle-boss' ),
				'nextPage'      => __( 'Next page', 'bundle-boss' ),
				'pages'         => __( 'Pages', 'bundle-boss' ),
				/* translators: %s: a page number. */
				'pageN'         => __( 'Page %s', 'bundle-boss' ),
				/* translators: 1: number of the first option on this page, 2: number of the last option on this page, 3: how many options there are. */
				'rangeShort'    => __( '%1$s to %2$s of %3$s', 'bundle-boss' ),
				/* translators: 1: number of the first option on this page, 2: number of the last option on this page, 3: how many options there are. */
				'rangeLong'     => __( 'Showing %1$s to %2$s of %3$s', 'bundle-boss' ),
				'allOptions'    => __( 'All', 'bundle-boss' ),
				'filterByCat'   => __( 'Filter by category', 'bundle-boss' ),
				// Chooser cards and the slot upload. The script carried these
				// as English fallbacks only, so every locale showed them in
				// English ("OUT OF STOCK" on a Spanish shop's greyed card).
				'outOfStock'    => __( 'Out of stock', 'bundle-boss' ),
				/* translators: %s: the name of an item the bundle needs */
				'soldOutItem'   => __( 'Sorry, "%s" is out of stock.', 'bundle-boss' ),
				'noOptions'     => __( 'No options found.', 'bundle-boss' ),
				'chooseAgain'   => __( 'Please choose again.', 'bundle-boss' ),
				'mayNotFit'     => __( 'Check compatibility', 'bundle-boss' ),
				'uploading'     => __( 'Uploading…', 'bundle-boss' ),
				'uploadFailed'  => __( 'Upload failed', 'bundle-boss' ),
				'removeFile'    => __( 'Remove file', 'bundle-boss' ),
				// A file field's chip once its file is up: the file's picture,
				// name and size, and this word.
				'fileReady'     => __( 'Ready', 'bundle-boss' ),
				// A photo field (Accepts: Photos only) given something else,
				// with the types that field takes, as its rules line says them.
				/* translators: %s: the file types the field takes, e.g. "JPG, PNG, GIF or WebP" */
				'photoOnly'     => __( 'Please choose a photo: %s.', 'bundle-boss' ),
				// An empty photo field, said beside it on a press of Add.
				'whyAddPhoto'   => __( 'Add your photo to continue', 'bundle-boss' ),
				// One line naming every choice still to make, in page order,
				// under Add and on the sticky bar: "Still to choose: Size, frame, photo".
				/* translators: %s: the choices still to make, in page order, joined as stillJoin joins them, e.g. "Size, frame, photo" */
				'whyStill'      => __( 'Still to choose: %s', 'bundle-boss' ),
				/* translators: A photo still to add, as one name in the list after "Still to choose:", e.g. "Size, frame, photo". */
				'stillPhoto'    => _x( 'photo', 'a photo still to add, in the Still to choose list', 'bundle-boss' ),
				// How that list is joined, a pair at a time, in the shop's
				// language: a comma in English, another mark in another.
				/* translators: 1: the choices still to make so far, e.g. "Size, frame", 2: the next one, e.g. "photo" */
				'stillJoin'     => _x( '%1$s, %2$s', 'joins the choices in the Still to choose list', 'bundle-boss' ),
			),
		)
	);

	wp_enqueue_style(
		'bundle-boss-frontend',
		BUNDLE_BOSS_URL . 'css/bundle.css',
		array(),
		bundle_boss_asset_version( 'css/bundle.css' )
	);

	// Apply the merchant's brand colour (Appearance setting) so the builder
	// matches their shop. No-op when unset, leaving the theme-friendly default.
	$brand = bundle_boss_brand_colour_css() . bundle_boss_corner_style_css();
	if ( '' !== $brand ) {
		wp_add_inline_style( 'bundle-boss-frontend', $brand );
	}
}

// -----------------------------------------------------------------
// Brand colour: turn the saved accent into a :root override with
// derived light/dark shades, so the whole builder matches the shop.
// Empty option = no override = the default, theme-friendly palette.
// -----------------------------------------------------------------

function bundle_boss_brand_colour_css(): string {
	$hex = sanitize_hex_color( (string) get_option( 'bundle_boss_brand_colour', '' ) );
	if ( ! $hex ) {
		return '';
	}
	$bg   = bundle_boss_mix_hex( $hex, '#ffffff', 0.90 );
	$deep = bundle_boss_shade_hex( $hex, -0.28 );
	// :root:root, not :root. AddOnBoss's options.css carries the same
	// variables with the default purple and loads AFTER this line on a
	// bundle page, so a plain :root here lost to it by source order: a
	// live shop's orange bundle turned purple on the questions panel and
	// the picked-product border. The doubled selector outranks any plain
	// :root rule whatever loads later, and still yields to the shop's own
	// CSS if it targets an element.
	// The "done" states follow the brand too: a finished step's number and
	// outline, the progress bar, "3 / 3", a chosen price, "You save", the
	// on switch. They were a fixed green, which on an orange shop read as a
	// second brand (a live shop asked for them in its colour). A shop with
	// no brand colour keeps the green.
	$line = bundle_boss_mix_hex( $hex, '#ffffff', 0.60 );
	return sprintf(
		':root:root{--bb-accent:%1$s;--bb-accent-bg:%2$s;--bb-accent-deep:%3$s;--bb-link:%1$s;'
		. '--bb-success:%3$s;--bb-success-bg:%2$s;--bb-success-border:%4$s;--bb-success-bright:%1$s;'
		. '--bb-done:%1$s;--bb-done-border:%4$s;--bb-done-text:%3$s;}',
		$hex,
		$bg,
		$deep,
		$line
	);
}

// -----------------------------------------------------------------
// Corner style: how round the builder's boxes and pills are. One
// merchant choice (Rounded default | Soft | Square) turns the whole
// builder's feel from friendly to sharp, without any CSS. Empty or
// 'rounded' = no override = the default look. Colour dots always stay
// round whatever the setting, because a colour dot is a dot.
// -----------------------------------------------------------------

function bundle_boss_corner_style_css(): string {
	$style = (string) get_option( 'bundle_boss_corner_style', '' );
	if ( 'soft' !== $style && 'square' !== $style ) {
		return '';
	}
	$r = 'square' === $style ? '3px' : '7px';

	// The "box" components (cards, panels, cells, inputs, buttons, the tray)
	// and the "pill" components (chips, tier pills, steppers) get the chosen
	// radius; the colour dots are re-asserted round AFTER, so source order
	// keeps them circular even though they share the .bb-chip base.
	$boxes = '.bundle-item,.bundle-item>:first-child,.bundle-item>:last-child,'
		. '.bundle-item--collapsed>.bb-card-header,.bb-card-header,.bb-box,'
		. '.bb-quantity-grid,.bb-grid-cell,.bb-grid-tile,.bb-grid-panel,.bb-grid-qty,'
		. '.bb-order-tray,.bb-config-panel,.bb-config-aside,.bb-units-table,.bb-units-table-wrap,'
		. '.bundle-item-unit,.bb-unit-card,.bundle-attr-select,.bb-dropdown,'
		. '.bundle-add-to-cart,.bb-add-to-cart,.single_add_to_cart_button,.bb-tray-btn';
	$pills = '.bb-chip,.bb-tier-pill,.bb-pill,.bb-opt-chip,.bb-grid-add,.bb-grid-step,.bb-step';
	$dots  = '.bb-chip--swatch,.bb-opt-dot,.bb-swatch-dot,.bb-grid-tile-swatch';

	return sprintf(
		'%1$s{border-radius:%2$s !important;}%3$s{border-radius:%2$s !important;}%4$s{border-radius:50%% !important;}',
		$boxes,
		$r,
		$pills,
		$dots
	);
}

/** Hex (#rgb or #rrggbb) to an [r, g, b] array. */
function bundle_boss_hex_rgb( string $hex ): array {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	return array(
		hexdec( substr( $hex, 0, 2 ) ),
		hexdec( substr( $hex, 2, 2 ) ),
		hexdec( substr( $hex, 4, 2 ) ),
	);
}

/** Mix two hex colours; $weight is how much of $b (0..1). */
function bundle_boss_mix_hex( string $a, string $b, float $weight ): string {
	$ca = bundle_boss_hex_rgb( $a );
	$cb = bundle_boss_hex_rgb( $b );
	return sprintf(
		'#%02x%02x%02x',
		(int) round( $ca[0] * ( 1 - $weight ) + $cb[0] * $weight ),
		(int) round( $ca[1] * ( 1 - $weight ) + $cb[1] * $weight ),
		(int) round( $ca[2] * ( 1 - $weight ) + $cb[2] * $weight )
	);
}

/** Lighten (positive $amount) or darken (negative) a hex colour by a fraction. */
function bundle_boss_shade_hex( string $hex, float $amount ): string {
	$rgb = bundle_boss_hex_rgb( $hex );
	foreach ( $rgb as $i => $c ) {
		$rgb[ $i ] = (int) max( 0, min( 255, round( $amount >= 0 ? $c + ( 255 - $c ) * $amount : $c * ( 1 + $amount ) ) ) );
	}
	return sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
}

// -----------------------------------------------------------------
// Helpers used by the template.
// -----------------------------------------------------------------

// bundle_boss_price_to_display lives in includes/pricing.php - a free helper.

// bundle_boss_filter_variations and bundle_boss_slugify_variation_attributes
// live in includes/variations.php - free helpers the configurator and the
// quantity grid share.

// bundle_boss_get_edit_prefill is defined in cart.php (reads from single cart item)

// -----------------------------------------------------------------
// Stock helpers used by the AJAX handler.
// -----------------------------------------------------------------

/**
 * Count how many units of a specific variation (variation_id > 0) or
 * simple product are already committed inside bundle cart items,
 * skipping one cart item key (the item being replaced in edit mode).
 */
function bundle_boss_get_cart_selection_qty( int $variation_id, int $product_id, string $exclude_key = '' ): int {
	if ( ! WC()->cart ) {
		return 0;
	}
	$count = 0;
	foreach ( WC()->cart->get_cart() as $key => $item ) {
		if ( $key === $exclude_key || empty( $item['bundle_boss']['selections'] ) ) {
			continue;
		}
		// Each selection is needed once per bundle, times the quantity it
		// carries: a box or grid entry holds several units in one selection.
		// The same sum the cart and checkout re-check makes, so a box the
		// basket cannot honour is refused when it is added, not at the till.
		$line_qty = max( 1, (int) ( $item['quantity'] ?? 1 ) );
		foreach ( $item['bundle_boss']['selections'] as $sel ) {
			$units = $line_qty * max( 1, (int) ( $sel['qty'] ?? 1 ) );
			if ( $variation_id > 0 ) {
				if ( (int) ( $sel['variation_id'] ?? 0 ) === $variation_id ) {
					$count += $units;
				}
			} elseif ( (int) ( $sel['product_id'] ?? 0 ) === $product_id && empty( $sel['variation_id'] ) ) {
					$count += $units;
			}
		}
	}
	return $count;
}

/** Build a readable "Black / Medium" label from a variation's attributes. */
function bundle_boss_variation_label( WC_Product_Variation $variation ): string {
	$parts = array();
	foreach ( $variation->get_variation_attributes() as $attr_slug => $val ) {
		$tax     = str_replace( 'attribute_', '', $attr_slug );
		$term    = get_term_by( 'slug', $val, $tax );
		$parts[] = $term ? $term->name : $val;
	}
	return implode( ' / ', $parts );
}

// -----------------------------------------------------------------
// AJAX: Add bundle to cart.
// -----------------------------------------------------------------

add_action( 'wp_ajax_bundle_boss_add_to_cart', 'bundle_boss_ajax_add_to_cart' );
add_action( 'wp_ajax_nopriv_bundle_boss_add_to_cart', 'bundle_boss_ajax_add_to_cart' );

add_action( 'wp_ajax_bundle_boss_update_line', 'bundle_boss_ajax_update_line' );
add_action( 'wp_ajax_nopriv_bundle_boss_update_line', 'bundle_boss_ajax_update_line' );

add_action( 'wp_ajax_bundle_boss_refresh_nonce', 'bundle_boss_ajax_refresh_nonce' );
add_action( 'wp_ajax_nopriv_bundle_boss_refresh_nonce', 'bundle_boss_ajax_refresh_nonce' );

/**
 * Mint a live add-to-cart nonce. A page served from a cache older than the
 * nonce lifetime carries a dead one, so admin-ajax answers every add with a
 * bare -1; the storefront JS calls this and retries once instead of showing
 * the shopper an error. Handing a nonce to same-origin JS is safe: a
 * cross-site page can post here but can never read the response.
 */
function bundle_boss_ajax_refresh_nonce() {
	$out = array( 'nonce' => wp_create_nonce( 'bundle_boss_add_to_cart' ) );
	// The bundles on the page whose state the page asks for: what this
	// shopper's own basket holds of each (see bundle_boss_page_cart_states()).
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only: the visitor's own basket, answered to same-origin JS only.
	$ids = isset( $_POST['bb_state'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['bb_state'] ) ) : array();
	if ( $ids ) {
		$out['states'] = (object) bundle_boss_page_cart_states( $ids );
	}
	// Live nonces for the page's other forms, by action: each one's script
	// asks again when its own was turned away (bundle_boss_fresh_nonces()).
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- this mints nonces for same-origin JS; nothing is changed.
	$actions = isset( $_POST['bb_nonce'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['bb_nonce'] ) ) : array();
	if ( $actions ) {
		$out['nonces'] = (object) bundle_boss_fresh_nonces( $actions );
	}
	// The money the page was drawn in, where a currency plugin runs: the
	// forms drawn again in this visitor's (includes/page-cache-prices.php).
	if ( function_exists( 'bundle_boss_page_money_answer' ) ) {
		$out += bundle_boss_page_money_answer();
	}
	wp_send_json_success( $out );
}

/**
 * The storefront actions whose nonce a page's script may ask for again:
 * besides the add's own, each form a page cache can keep for longer than a
 * nonce lives (a guest's nonce for these is every guest's: WooCommerce ties
 * only its own actions to a guest's session, so a kept page's nonce fails
 * once it is too old), or a tab left open as long. Without one, the form was
 * turned away with a bare -1, or with nothing at all: Frequently bought
 * together's own form on a grid page added nothing and said nothing.
 *
 * @return string[]
 */
function bundle_boss_refreshable_nonces(): array {
	/**
	 * The storefront nonce actions a page's script may ask for afresh
	 * through bundle_boss_refresh_nonce.
	 *
	 * @param string[] $actions
	 */
	return array_values( array_filter( (array) apply_filters( 'bundle_boss_refreshable_nonces', array( 'bb_fbt_add', 'bundle_boss_offer_gift', 'bb_cart_row' ) ), 'is_string' ) );
}

/**
 * A live nonce for each action asked for that may be asked for, keyed by
 * action; any other action is left out.
 *
 * @param string[] $actions
 * @return array<string,string>
 */
function bundle_boss_fresh_nonces( array $actions ): array {
	$out = array();
	foreach ( array_intersect( array_unique( $actions ), bundle_boss_refreshable_nonces() ) as $action ) {
		$out[ $action ] = wp_create_nonce( $action );
	}
	return $out;
}

/**
 * What this shopper's basket holds of each bundle on a page, keyed by bundle
 * id; a bundle with none in the basket is left out.
 *
 * The page itself never carries it. Printed into the HTML, a page cache saved
 * one shopper's basket with the page and served it to every visitor: their
 * "Your bundles" list, its Edit links and the tray's count, on a shop whose
 * own basket was empty (W3 Total Cache, Disk: Enhanced, a live shop). The page
 * is the same for everyone now, and its script asks for this after it loads.
 *
 * @param int[] $ids Bundle ids on the page.
 * @return array<int,array>
 */
function bundle_boss_page_cart_states( array $ids ): array {
	$states = array();
	if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
		return $states;
	}
	foreach ( array_slice( array_values( array_unique( array_filter( $ids ) ) ), 0, 20 ) as $id ) {
		if ( bundle_boss_bundle_cart_count( $id ) > 0 ) {
			$state = bundle_boss_bundle_cart_state( $id );
			// "1 bundle in your cart" (Ready to add again), as an add's answer says it.
			if ( function_exists( 'bundle_boss_in_cart_line' ) ) {
				$state['countLine'] = bundle_boss_in_cart_line( (int) $state['count'], wc_get_product( $id ) );
			}
			$states[ $id ] = $state;
		}
	}
	return $states;
}

/*
 * Asking for the state (or for the page's forms in the visitor's money, see
 * bundle_boss_page_money_answer()) reads the basket and changes nothing, so
 * the request saves nothing either. Working the state out recalculates the totals, and
 * where they come out differently from those saved (a price changed since, a
 * gift line put right), WooCommerce's session would save this request's copy
 * of the basket at the end: a copy read when it began. The ask runs as the
 * page loads, so an Add pressed meanwhile could be lost under it. The same
 * hold the offer look-ahead keeps (includes/offers-total.php).
 */
add_action( 'setup_theme', 'bundle_boss_page_state_writes_nothing', 0 );

function bundle_boss_page_state_writes_nothing(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- only compared, to recognise the read.
	if ( ! wp_doing_ajax() || ! isset( $_REQUEST['action'] ) || ! ( isset( $_POST['bb_state'] ) || isset( $_POST['bb_cur'] ) ) || 'bundle_boss_refresh_nonce' !== $_REQUEST['action'] ) {
		return;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended
	add_filter( 'update_user_metadata', 'bundle_boss_offer_total_keep_saved_cart', 10, 3 );
	add_filter( 'add_user_metadata', 'bundle_boss_offer_total_keep_saved_cart', 10, 3 );
	add_action( 'shutdown', 'bundle_boss_offer_total_save_nothing', 19 );
}

/**
 * Tell page caches not to keep this response: it carries something of the
 * visitor's own session. The constant is what W3 Total Cache, WP Rocket,
 * LiteSpeed Cache and Cache Enabler read when they decide whether to store a
 * page; the headers are for a cache in front of WordPress, while they can
 * still be sent.
 */
function bundle_boss_page_not_cacheable(): void {
	// The constant cannot be read back as this request's own answer once a
	// test run has defined it, so the request also says so here.
	$GLOBALS['bundle_boss_page_not_cacheable'] = true;
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the page caches' own constant, read by name.
	}
	if ( ! headers_sent() ) {
		nocache_headers();
	}
}

/*
 * A product page that prints the visitor's own session is never one a cache
 * may keep for everyone:
 * - a bundle opened from the basket to edit (?bb_edit_key): it opens on that
 *   basket line's picks, names and quantity;
 * - a page opened to choose a gift the basket owes (?bb_offer_gift, Pro);
 * - a page about to print a notice: "X has been added to your cart" after an
 *   add that comes back to the product page (WooCommerce's own add without
 *   AJAX, and Frequently bought together's), meant for the shopper who added;
 * - a page whose Frequently bought together box marks a product as already in
 *   this basket (bundle_boss_fbt_rows() says so again where it draws).
 */
add_action( 'template_redirect', 'bundle_boss_session_pages_not_cached', 0 );

function bundle_boss_session_pages_not_cached(): void {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only tested for presence.
	$session_page = ! empty( $_GET['bb_edit_key'] ) || ! empty( $_GET['bb_offer_gift'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( ! $session_page && function_exists( 'wc_notice_count' ) && function_exists( 'WC' ) && WC()->session ) {
		$session_page = wc_notice_count() > 0;
	}
	if ( ! $session_page && function_exists( 'bundle_boss_fbt_page_marks_in_cart' ) ) {
		$session_page = bundle_boss_fbt_page_marks_in_cart( (int) get_queried_object_id() );
	}
	if ( $session_page ) {
		bundle_boss_page_not_cacheable();
	}
}

/**
 * The mini-cart fragments, in the exact shape WooCommerce's own
 * get_refreshed_fragments endpoint returns them.
 *
 * Included with every successful add/update response so the storefront can
 * paint the mini-cart from the SAME request instead of firing a second
 * dynamic request afterwards. On a slow host each dynamic request costs
 * seconds, and the shopper pays the second one after every single add. The
 * woocommerce_add_to_cart_fragments filter runs here just as it does in
 * core, so theme and plugin fragments (drawers, counters, loyalty widgets)
 * ride along unchanged.
 *
 * @return array{fragments:array<string,string>,cart_hash:string}|array{}
 */
function bundle_boss_cart_fragments_payload(): array {
	if ( ! function_exists( 'woocommerce_mini_cart' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
		return array();
	}
	ob_start();
	woocommerce_mini_cart();
	$bb_mini = ob_get_clean();

	return array(
		'fragments' => apply_filters(
			'woocommerce_add_to_cart_fragments',
			array(
				'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $bb_mini . '</div>',
			)
		),
		'cart_hash' => WC()->cart->get_cart_hash(),
	);
}

/**
 * Validate raw bundle selections against the stored bundle configuration
 * and live stock. Returns the validated selections array, or a WP_Error
 * describing the first problem found.
 *
 * Extracted from the AJAX handler so it can be unit-tested (wp_send_json
 * exits the process, which makes the handler itself untestable).
 *
 * @return array|WP_Error
 */
/**
 * Effective maximum units for a bundle item. A stored max_quantity of 0
 * means "no limit", resolved to a practical ceiling: 999 for simple
 * products, 20 for variable ones (every unit pre-renders a config row).
 */
function bundle_boss_item_effective_max( array $item, ?WC_Product $product = null ): int {
	$min = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
	$max = (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 1 );
	if ( $max > 0 ) {
		return max( $min, $max );
	}
	$cap = ( $product && $product->is_type( 'variable' ) ) ? 20 : 999;
	return max( $min, $cap );
}

function bundle_boss_validate_selections( WC_Product $product, array $raw_selections, string $edit_key = '' ) {
	$bundle_items      = $product->get_bundle_items();
	$validated         = array();
	$submission_counts = array(); // variation_id/product_id => units used in THIS submission

	// ---- Validate every selection against the stored bundle items ----
	foreach ( $bundle_items as $item_index => $item ) {
		// The row carries its position from here on, so an answer the customer
		// gave on this slot alone (Pro) reaches this slot's items and no other.
		if ( is_array( $item ) ) {
			$item['_bb_row'] = $item_index;
		}
		$min_qty     = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
		$is_optional = ! empty( $item['optional'] );
		$allowed     = $item['allowed_attributes'] ?? array();

		// A module (the Pro rules engine) may hide a whole item based on another
		// item's choice. A hidden item is skipped entirely — its selections are
		// ignored and it never blocks the bundle, exactly like an excluded
		// optional item. No-op in the free build (no subscriber).
		if ( apply_filters( 'bundle_boss_skip_item', false, $item, $item_index, $raw_selections, $product ) ) {
			continue;
		}

		// Check if this optional item was explicitly excluded by the customer.
		// Must run before product resolution: an excluded choice slot has no
		// chosen product and that's fine.
		$excluded = $is_optional && isset( $raw_selections[ $item_index ]['included'] )
			&& $raw_selections[ $item_index ]['included'] === '0';
		if ( $excluded ) {
			continue;
		}
		if ( $is_optional && ! isset( $raw_selections[ $item_index ] ) ) {
			continue; // optional, nothing submitted = excluded
		}

		// A module may FULLY own this item's validation when the item spans more
		// than one product — the Builder's build-a-box / mix & match slot, where
		// the customer picks several different pool products, each with a quantity,
		// so there is no single resolved product to run the paths below. It returns
		// validated quantity-bearing entries ({ product_id, variation_id, item_index,
		// qty }), a WP_Error to reject, or null to fall through unchanged. No
		// subscriber (the free build, or any ordinary item) returns null.
		$owned = apply_filters(
			'bundle_boss_validate_item_selection',
			null,
			$item,
			$raw_selections[ $item_index ] ?? array(),
			$item_index,
			$edit_key
		);
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		if ( is_array( $owned ) ) {
			foreach ( $owned as $owned_entry ) {
				$validated[] = $owned_entry;
			}
			continue;
		}

		// Modules may resolve the item's product (Builder: the customer's
		// chosen product, pool-validated) or veto with a WP_Error.
		$item_product = apply_filters(
			'bundle_boss_resolve_item_product',
			wc_get_product( bundle_boss_localize_product_id( (int) $item['product_id'] ) ),
			$item,
			$raw_selections[ $item_index ] ?? array(),
			$item_index
		);
		if ( is_wp_error( $item_product ) ) {
			return $item_product;
		}
		// Gone entirely, or resolved but no longer published: wc_get_product()
		// hands back trashed and drafted posts as happily as live ones, so the
		// status check is what keeps a dead component out of the cart. The
		// purchasability gate already made the page unavailable; this is the
		// backstop for the race where the product dies between page load and
		// the click.
		if ( ! $item_product || 'publish' !== $item_product->get_status() ) {
			return new WP_Error( 'bundle_boss', __( 'An item in this bundle is no longer available. Please refresh the page.', 'bundle-boss' ) );
		}

		// Effective max needs the resolved product (unlimited caps differ
		// for simple vs variable products).
		$max_qty   = bundle_boss_item_effective_max( $item, $item_product );
		$has_range = $max_qty > $min_qty;

		// A module (the Pro quantity grid) may resolve this item's raw
		// selection into quantity-bearing entries — one { variation_id, qty }
		// per chosen variation — instead of per-unit slots. No subscriber (the
		// free build, or any non-grid item) returns null, and the per-unit loop
		// below runs exactly as before.
		$grid = apply_filters(
			'bundle_boss_resolve_item_selections',
			null,
			$item,
			$raw_selections[ $item_index ] ?? array(),
			$item_index,
			$item_product
		);
		if ( is_wp_error( $grid ) ) {
			return $grid;
		}
		if ( is_array( $grid ) ) {
			$grid_total = 0;
			foreach ( $grid as $grid_cand ) {
				$grid_total += max( 0, (int) ( $grid_cand['qty'] ?? 0 ) );
			}
			// Optional item with nothing chosen = excluded (mirrors the
			// per-unit optional handling above).
			if ( $is_optional && 0 === $grid_total ) {
				continue;
			}
			// The grid is not rendered per unit, so the per-unit "20" cap in
			// bundle_boss_item_effective_max does not apply: use the item's own
			// max (0 = unlimited).
			$grid_max = (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 0 );
			$resolved = bundle_boss_validate_grid_selections(
				$grid,
				$item_index,
				$item,
				$item_product,
				$min_qty,
				$grid_max,
				$submission_counts,
				$edit_key
			);
			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}
			// Volume tier on the grid TOTAL (bulk configurator): reuse the
			// build-a-box quantity-break engine. Stamp the matching % on each
			// grid pick so the neutral bundle_boss_selection_unit_price seam
			// applies it per unit — cart == page, mixed per-size prices honoured,
			// and no tier stamped when none applies (entry shape unchanged).
			$grid_pct = function_exists( 'bundle_boss_box_tier_pct' )
				? bundle_boss_box_tier_pct( $item, $grid_total )
				: 0.0;
			foreach ( $resolved as $grid_entry ) {
				if ( $grid_pct > 0 ) {
					$grid_entry['box_discount_pct'] = $grid_pct;
				}
				$validated[] = $grid_entry;
			}
			continue;
		}

		if ( $item_product->is_type( 'variable' ) ) {

			if ( $has_range ) {
				// Count how many units were actually submitted with a variation_id.
				$submitted = 0;
				for ( $u = 0; $u < $max_qty; $u++ ) {
					if ( ! empty( $raw_selections[ $item_index ][ $u ]['variation_id'] ) ) {
						++$submitted;
					}
				}
				if ( $submitted < $min_qty ) {
					return new WP_Error(
						'bundle_boss',
						sprintf(
						/* translators: 1: min qty, 2: product name */
							_n( 'Please select at least %1$d item for %2$s.', 'Please select at least %1$d items for %2$s.', $min_qty, 'bundle-boss' ),
							$min_qty,
							$item_product->get_name()
						)
					);
				}
			}

			$loop_max = $has_range ? $max_qty : $min_qty;

			for ( $unit = 0; $unit < $loop_max; $unit++ ) {
				$selection    = $raw_selections[ $item_index ][ $unit ] ?? array();
				$variation_id = (int) ( $selection['variation_id'] ?? 0 );

				if ( ! $variation_id ) {
					if ( $has_range && $unit >= $min_qty ) {
						continue; // customer chose fewer than max — OK
					}
					return new WP_Error(
						'bundle_boss',
						sprintf(
							/* translators: %s: what it is called, a product or an option */
							__( 'Please complete all selections for %s.', 'bundle-boss' ),
							$item_product->get_name()
						)
					);
				}

				$variation = wc_get_product( $variation_id );
				if ( ! $variation || $variation->get_parent_id() !== $item_product->get_id() ) {
					return new WP_Error( 'bundle_boss', __( 'Invalid variation selected.', 'bundle-boss' ) );
				}
				// A variation switched off (private) is off sale. The page no
				// longer offers it, so only a page loaded before the switch
				// can send it.
				if ( 'publish' !== $variation->get_status() ) {
					return new WP_Error( 'bundle_boss', __( 'An item in this bundle is no longer available. Please refresh the page.', 'bundle-boss' ) );
				}

				if ( ! $variation->is_in_stock() ) {
					return new WP_Error(
						'bundle_boss',
						sprintf(
							/* translators: 1: product name, 2: variation label */
							__( 'Sorry, "%1$s (%2$s)" is out of stock.', 'bundle-boss' ),
							$item_product->get_name(),
							bundle_boss_variation_label( $variation )
						)
					);
				}

				// Attribute allowlist check.
				foreach ( $variation->get_variation_attributes() as $attr_slug => $value ) {
					$slug = str_replace( 'attribute_', '', $attr_slug );
					if ( ! empty( $allowed[ $slug ] ) && ! in_array( sanitize_title( $value ), $allowed[ $slug ], true ) ) {
						return new WP_Error( 'bundle_boss', __( 'An invalid option was selected.', 'bundle-boss' ) );
					}
				}

				$submission_counts[ $variation_id ] = ( $submission_counts[ $variation_id ] ?? 0 ) + 1;

				if ( $variation->managing_stock() && ! $variation->backorders_allowed() ) {
					$stock_qty = $variation->get_stock_quantity();
					if ( $stock_qty !== null ) {
						$in_cart   = bundle_boss_get_cart_selection_qty( $variation_id, 0, $edit_key );
						$needed    = $submission_counts[ $variation_id ];
						$available = (int) $stock_qty - $in_cart;
						if ( $available < $needed ) {
							$label = bundle_boss_variation_label( $variation );
							return new WP_Error(
								'bundle_boss',
								max( 0, $available ) === 0
								/* translators: 1: product name, 2: variation label */
								? sprintf( __( 'Sorry, "%1$s (%2$s)" is out of stock.', 'bundle-boss' ), $item_product->get_name(), $label )
								/* translators: 1: available units, 2: product name, 3: variation label */
								: sprintf( __( 'Sorry, only %1$d of "%2$s (%3$s)" still available.', 'bundle-boss' ), max( 0, $available ), $item_product->get_name(), $label )
							);
						}
					}
				}

				$validated[] = array(
					'product_id'   => $item_product->get_id(),
					'variation_id' => $variation_id,
					'item_index'   => $item_index,
					'unit_index'   => $unit,
				);
			}
		} else {

			// Simple product.
			if ( ! $item_product->is_in_stock() ) {
				return new WP_Error(
					'bundle_boss',
					sprintf(
						/* translators: %s: what it is called, a product or an option */
						__( 'Sorry, "%s" is out of stock.', 'bundle-boss' ),
						$item_product->get_name()
					)
				);
			}

			$pid = $item_product->get_id();

			// Determine chosen qty for range-enabled simple items.
			if ( $has_range ) {
				$chosen_qty = max( $min_qty, min( $max_qty, (int) ( $raw_selections[ $item_index ]['simple_qty'] ?? $min_qty ) ) );
			} else {
				$chosen_qty = $min_qty;
			}

			for ( $unit = 0; $unit < $chosen_qty; $unit++ ) {
				$submission_counts[ $pid ] = ( $submission_counts[ $pid ] ?? 0 ) + 1;

				if ( $item_product->managing_stock() && ! $item_product->backorders_allowed() ) {
					$stock_qty = $item_product->get_stock_quantity();
					if ( $stock_qty !== null ) {
						$in_cart   = bundle_boss_get_cart_selection_qty( 0, $pid, $edit_key );
						$needed    = $submission_counts[ $pid ];
						$available = (int) $stock_qty - $in_cart;
						if ( $available < $needed ) {
							return new WP_Error(
								'bundle_boss',
								max( 0, $available ) === 0
								/* translators: %s: what it is called, a product or an option */
								? sprintf( __( 'Sorry, "%s" is out of stock.', 'bundle-boss' ), $item_product->get_name() )
								/* translators: 1: available units, 2: product name */
								: sprintf( __( 'Sorry, only %1$d of "%2$s" still available.', 'bundle-boss' ), max( 0, $available ), $item_product->get_name() )
							);
						}
					}
				}

				$validated[] = array(
					'product_id'   => $pid,
					'variation_id' => 0,
					'item_index'   => $item_index,
					'unit_index'   => $unit,
				);
			}
		}
	}

	// Modules may veto or adjust the validated set with cross-item
	// knowledge (Builder: compatibility rules across choice slots).
	$validated = apply_filters( 'bundle_boss_validated_selections', $validated, $product, $raw_selections );

	return $validated;
}

/**
 * Validate a quantity-bearing (grid) selection for one bundle item.
 *
 * The Pro quantity grid lets a customer split an item's quantity across
 * several variations, each with its own count. Candidates arrive as
 * [ [ 'variation_id' => int, 'qty' => int ], ... ] (parsed from the grid by
 * the Builder via the bundle_boss_resolve_item_selections filter); this
 * re-validates each on the server — variation ownership, the attribute
 * allowlist, and live stock (against other cart lines too) — and that the
 * total falls within the item's min/max. Returns quantity-bearing validated
 * entries ({ product_id, variation_id, item_index, qty }) or a WP_Error.
 *
 * @param array      $candidates
 * @param int        $item_index
 * @param array      $item
 * @param WC_Product $item_product
 * @param int        $min_qty
 * @param int        $max_qty            0 = no upper limit.
 * @param array      $submission_counts  By reference; per-variation tally across the whole submission.
 * @param string     $edit_key
 * @return array|WP_Error
 */
function bundle_boss_validate_grid_selections( array $candidates, int $item_index, array $item, WC_Product $item_product, int $min_qty, int $max_qty, array &$submission_counts, string $edit_key = '' ) {
	$allowed   = $item['allowed_attributes'] ?? array();
	$validated = array();
	$total     = 0;

	foreach ( $candidates as $cand ) {
		$variation_id = (int) ( $cand['variation_id'] ?? 0 );
		$qty          = max( 0, (int) ( $cand['qty'] ?? 0 ) );
		if ( ! $variation_id || $qty < 1 ) {
			continue; // empty cell
		}

		if ( $variation_id < 0 ) {
			// A virtual combination (Pro slot options renders optioned SIMPLE
			// products through the grid): no WC_Product behind the id. A module
			// vouches for the id by returning its option snapshots, or rejects
			// it; an unclaimed id fails exactly like an unknown variation. All
			// combinations draw on the parent product's one stock pool, checked
			// the same way the per-unit simple branch checks it.
			$snapshots = apply_filters( 'bundle_boss_resolve_virtual_grid_candidate', null, $variation_id, $item_product, $item );
			if ( is_wp_error( $snapshots ) ) {
				return $snapshots;
			}
			if ( ! is_array( $snapshots ) ) {
				return new WP_Error( 'bundle_boss', __( 'Invalid variation selected.', 'bundle-boss' ) );
			}
			if ( ! $item_product->is_in_stock() ) {
				return new WP_Error(
					'bundle_boss',
					sprintf(
						/* translators: %s: what it is called, a product or an option */
						__( 'Sorry, "%s" is out of stock.', 'bundle-boss' ),
						$item_product->get_name()
					)
				);
			}
			$pid                       = $item_product->get_id();
			$submission_counts[ $pid ] = ( $submission_counts[ $pid ] ?? 0 ) + $qty;
			if ( $item_product->managing_stock() && ! $item_product->backorders_allowed() ) {
				$stock_qty = $item_product->get_stock_quantity();
				if ( null !== $stock_qty ) {
					$in_cart   = bundle_boss_get_cart_selection_qty( 0, $pid, $edit_key );
					$needed    = $submission_counts[ $pid ];
					$available = (int) $stock_qty - $in_cart;
					if ( $available < $needed ) {
						return new WP_Error(
							'bundle_boss',
							max( 0, $available ) === 0
							/* translators: %s: what it is called, a product or an option */
							? sprintf( __( 'Sorry, "%s" is out of stock.', 'bundle-boss' ), $item_product->get_name() )
							/* translators: 1: available units, 2: product name */
							: sprintf( __( 'Sorry, only %1$d of "%2$s" still available.', 'bundle-boss' ), max( 0, $available ), $item_product->get_name() )
						);
					}
				}
			}
			$total      += $qty;
			$validated[] = array(
				'product_id'    => $pid,
				'variation_id'  => 0,
				'item_index'    => $item_index,
				'qty'           => $qty,
				'options'       => $snapshots,
				'bb_virtual_id' => $variation_id,
			);
			continue;
		}

		$variation = wc_get_product( $variation_id );
		if ( ! $variation || $variation->get_parent_id() !== $item_product->get_id() ) {
			return new WP_Error( 'bundle_boss', __( 'Invalid variation selected.', 'bundle-boss' ) );
		}
		// Switched off after the page loaded (same rule as the per-unit path).
		if ( 'publish' !== $variation->get_status() ) {
			return new WP_Error( 'bundle_boss', __( 'An item in this bundle is no longer available. Please refresh the page.', 'bundle-boss' ) );
		}

		// Attribute allowlist check (same rule as the per-unit path).
		foreach ( $variation->get_variation_attributes() as $attr_slug => $value ) {
			$slug = str_replace( 'attribute_', '', $attr_slug );
			if ( ! empty( $allowed[ $slug ] ) && ! in_array( sanitize_title( $value ), $allowed[ $slug ], true ) ) {
				return new WP_Error( 'bundle_boss', __( 'An invalid option was selected.', 'bundle-boss' ) );
			}
		}

		if ( ! $variation->is_in_stock() ) {
			return new WP_Error(
				'bundle_boss',
				sprintf(
					/* translators: 1: product name, 2: variation label */
					__( 'Sorry, "%1$s (%2$s)" is out of stock.', 'bundle-boss' ),
					$item_product->get_name(),
					bundle_boss_variation_label( $variation )
				)
			);
		}

		$submission_counts[ $variation_id ] = ( $submission_counts[ $variation_id ] ?? 0 ) + $qty;

		if ( $variation->managing_stock() && ! $variation->backorders_allowed() ) {
			$stock_qty = $variation->get_stock_quantity();
			if ( $stock_qty !== null ) {
				$in_cart   = bundle_boss_get_cart_selection_qty( $variation_id, 0, $edit_key );
				$needed    = $submission_counts[ $variation_id ];
				$available = (int) $stock_qty - $in_cart;
				if ( $available < $needed ) {
					$label = bundle_boss_variation_label( $variation );
					return new WP_Error(
						'bundle_boss',
						max( 0, $available ) === 0
						/* translators: 1: product name, 2: variation label */
						? sprintf( __( 'Sorry, "%1$s (%2$s)" is out of stock.', 'bundle-boss' ), $item_product->get_name(), $label )
						/* translators: 1: available units, 2: product name, 3: variation label */
						: sprintf( __( 'Sorry, only %1$d of "%2$s (%3$s)" still available.', 'bundle-boss' ), max( 0, $available ), $item_product->get_name(), $label )
					);
				}
			}
		}

		$total      += $qty;
		$validated[] = array(
			'product_id'   => $item_product->get_id(),
			'variation_id' => $variation_id,
			'item_index'   => $item_index,
			'qty'          => $qty,
		);
	}

	if ( $total < $min_qty ) {
		return new WP_Error(
			'bundle_boss',
			sprintf(
				/* translators: 1: minimum qty, 2: product name */
				_n( 'Please choose at least %1$d item for %2$s.', 'Please choose at least %1$d items for %2$s.', $min_qty, 'bundle-boss' ),
				$min_qty,
				$item_product->get_name()
			)
		);
	}
	if ( $max_qty > 0 && $total > $max_qty ) {
		return new WP_Error(
			'bundle_boss',
			sprintf(
				/* translators: 1: maximum qty, 2: product name */
				_n( 'Please choose at most %1$d item for %2$s.', 'Please choose at most %1$d items for %2$s.', $max_qty, 'bundle-boss' ),
				$max_qty,
				$item_product->get_name()
			)
		);
	}

	return $validated;
}

// -----------------------------------------------------------------
// Shareable build links — a build encoded as a URL-safe token
// (?bb_build=…). Stateless by design: nothing is stored server-side,
// so anonymous visitors can't write to the database and links never
// expire or need cleanup. The token is only a prefill; everything is
// re-validated against the live catalogue on render and at add-to-cart.
// -----------------------------------------------------------------

/**
 * Decode a build token into a normalized build array, or null when the
 * token is malformed or belongs to a different bundle.
 *
 * Token = base64url JSON: { v:1, b:bundle_id, i:{ index:{ c:chosen_id,
 * q:qty, x:1 (optional excluded), u:{ unit:{ attr_slug:value } } } } }
 *
 * @return array{items: array<int, array{chosen:int, qty:int, excluded:bool, units:array}>}|null
 */
function bundle_boss_decode_build_token( string $token, int $bundle_id ): ?array {
	if ( '' === $token || strlen( $token ) > 4000 ) {
		return null;
	}
	$json = base64_decode( strtr( $token, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding our own URL-safe share token, validated below.
	if ( false === $json ) {
		return null;
	}
	$data = json_decode( $json, true );
	if ( ! is_array( $data )
		|| 1 !== (int) ( $data['v'] ?? 0 )
		|| (int) ( $data['b'] ?? 0 ) !== $bundle_id
		|| ! is_array( $data['i'] ?? null )
	) {
		return null;
	}

	$items = array();
	foreach ( $data['i'] as $idx => $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		$norm = array(
			'chosen'   => absint( $entry['c'] ?? 0 ),
			'qty'      => absint( $entry['q'] ?? 0 ),
			'excluded' => ! empty( $entry['x'] ),
			'units'    => array(),
		);
		if ( is_array( $entry['u'] ?? null ) ) {
			foreach ( $entry['u'] as $unit => $attrs ) {
				if ( ! is_array( $attrs ) ) {
					continue;
				}
				foreach ( $attrs as $attr => $value ) {
					if ( ! is_string( $attr ) || ! is_string( $value ) ) {
						continue;
					}
					$norm['units'][ absint( $unit ) ][ 'attribute_' . sanitize_title( $attr ) ] = sanitize_title( $value );
				}
			}
		}
		$items[ absint( $idx ) ] = $norm;
	}
	return array( 'items' => $items );
}

/** Variation prefill in the edit-prefill shape: [index][unit] = attrs. */
function bundle_boss_get_share_prefill( array $build ): array {
	$prefill = array();
	foreach ( $build['items'] as $idx => $entry ) {
		if ( ! empty( $entry['units'] ) ) {
			$prefill[ $idx ] = $entry['units'];
		}
	}
	return $prefill;
}

/** Quantity prefill: [index => qty] for slots the build sets a qty on. */
function bundle_boss_get_share_qtys( array $build ): array {
	$qtys = array();
	foreach ( $build['items'] as $idx => $entry ) {
		if ( $entry['qty'] > 0 ) {
			$qtys[ $idx ] = $entry['qty'];
		}
	}
	return $qtys;
}

/** Included item indexes (everything the build doesn't mark excluded). */
function bundle_boss_get_share_included_items( array $build, array $bundle_items ): array {
	$included = array();
	foreach ( $bundle_items as $idx => $item ) {
		if ( empty( $build['items'][ $idx ]['excluded'] ) ) {
			$included[] = (int) $idx;
		}
	}
	return $included;
}

/** Chosen-product map [index => product_id] from a build. */
function bundle_boss_get_share_chosen( array $build ): array {
	$chosen = array();
	foreach ( $build['items'] as $idx => $entry ) {
		if ( $entry['chosen'] > 0 ) {
			$chosen[ $idx ] = $entry['chosen'];
		}
	}
	return $chosen;
}

/**
 * Natural size ordinal for a size label/slug, or null when unrecognised. Covers
 * XS..8XL (both "2XL" and "XXL" notations), the S/M/L words, numeric/waist
 * sizes ("30", "32W") and combined runs ("S-M", "L/XL", "8-10"), which a garment
 * shop sells as one line whenever a size spans two. Case-insensitive.
 */
function bundle_boss_size_rank( $value ): ?float {
	$s = strtolower( trim( (string) $value ) );
	// "XX-Large", "3X-Large", "X Small" are ONE size written in two words, and
	// a size's slug is often exactly that ("xx-large"). Joined before the run
	// split below, which would otherwise read "xx-large" as "xx" and "large"
	// and rank it as L (seen on a live shop: S M L 2XL 3XL 4XL 5XL XL).
	$s = (string) preg_replace( '~\b(\d?x+|extra)[\s_-]+(large|small)\b~', '$1$2', $s );

	static $words = array(
		'xxs' => 5, 'xs' => 10, 'extrasmall' => 10, 's' => 20, 'small' => 20, 'sm' => 20,
		'm' => 30, 'medium' => 30, 'med' => 30, 'l' => 40, 'large' => 40, 'lg' => 40,
		'xl' => 50, 'extralarge' => 50, 'xxl' => 60, '2xl' => 60, 'xxxl' => 70, '3xl' => 70,
		'xxxxl' => 80, '4xl' => 80, 'xxxxxl' => 90, '5xl' => 90, '6xl' => 100, '7xl' => 110, '8xl' => 120,
		'onesize' => 900, 'os' => 900, 'freesize' => 900,
	);
	// The spelled-out forms, once joined above.
	static $spelled = array(
		'2xs'      => 5,
		'xxsmall'  => 5,
		'xsmall'   => 10,
		'xlarge'   => 50,
		'xxlarge'  => 60,
		'2xlarge'  => 60,
		'xxxlarge' => 70,
		'3xlarge'  => 70,
		'4xlarge'  => 80,
		'5xlarge'  => 90,
		'6xlarge'  => 100,
		'7xlarge'  => 110,
		'8xlarge'  => 120,
	);
	$known = $words + $spelled;

	$one = static function ( string $part ) use ( $known ): ?float {
		$part = str_replace( array( ' ', '-', '_' ), '', $part );
		if ( isset( $known[ $part ] ) ) {
			return (float) $known[ $part ];
		}
		if ( preg_match( '/^(\d{1,3})w?$/', $part, $m ) ) {
			return 1000.0 + (float) $m[1]; // numeric / waist sizes, after the letter run
		}
		return null;
	};

	// A combined run ranks where it STARTS, so "L/XL" lands between "S/M" and
	// "XXL" instead of at the end of the ladder. Splitting first also stops the
	// separator being swallowed into a false match: "L-XL" collapsed to "lxl",
	// which is nothing, while "8-10" collapsed to the number 810.
	$parts = preg_split( '~\s*(?:[/\x{2013}\x{2014}]|(?<=[a-z])-(?=[a-z])|(?<=\d)\s*-\s*(?=\d)|\bto\b)\s*~u', $s ) ?: array();
	$parts = array_values( array_filter( array_map( 'trim', $parts ), static fn( $x ) => '' !== $x ) );
	if ( count( $parts ) > 1 ) {
		$ranks = array_filter( array_map( $one, $parts ), static fn( $r ) => null !== $r );
		if ( $ranks ) {
			return (float) min( $ranks );
		}
		return null;
	}

	return $one( $s );
}

/**
 * Display-only ordering for a variable item's SIZE options in the configurator.
 * WooCommerce returns options in whatever order the merchant left them (often
 * alphabetical: "4XL, 5XL, Large, Medium, Small"), which reads wrong. When the
 * values are recognisably a size axis (most map to a size), reorder into the
 * natural run; unrecognised values keep their place, and non-size attributes are
 * returned untouched. NEVER modifies stored product data — only our render order.
 *
 * @param string[] $options Attribute option values.
 * @return string[]
 */
function bundle_boss_sort_size_options( array $options ): array {
	$n = count( $options );
	if ( $n < 3 ) {
		return $options; // too few to matter
	}
	$rows   = array();
	$ranked = 0;
	foreach ( array_values( $options ) as $i => $v ) {
		$r = bundle_boss_size_rank( $v );
		if ( null !== $r ) {
			++$ranked;
		}
		$rows[] = array( 'v' => $v, 'i' => $i, 'r' => $r );
	}
	// Only act when this really is a size axis (>= 60% recognised), so colour /
	// material / any other attribute is never reordered.
	if ( $ranked < (int) ceil( $n * 0.6 ) ) {
		return $options;
	}
	usort(
		$rows,
		static function ( $a, $b ) {
			$ra = null === $a['r'] ? PHP_FLOAT_MAX : $a['r'];
			$rb = null === $b['r'] ? PHP_FLOAT_MAX : $b['r'];
			return ( $ra === $rb ) ? ( $a['i'] <=> $b['i'] ) : ( $ra <=> $rb );
		}
	);
	return array_map( static function ( $row ) { return $row['v']; }, $rows );
}

/**
 * Apply size ordering to whichever axis of a variable item's attribute map is a
 * size axis (display-only). A `bundle_boss_auto_sort_sizes` filter (default on)
 * lets a site turn it off wholesale.
 *
 * @param array<string,string[]> $attributes attribute_slug => option values.
 * @return array<string,string[]>
 */
function bundle_boss_sort_size_axes( array $attributes ): array {
	if ( ! apply_filters( 'bundle_boss_auto_sort_sizes', true ) ) {
		return $attributes;
	}
	foreach ( $attributes as $slug => $opts ) {
		if ( is_array( $opts ) ) {
			$attributes[ $slug ] = bundle_boss_sort_size_options( $opts );
		}
	}
	return $attributes;
}

/**
 * The product's own default for one attribute, when this bundle row offers it.
 *
 * A row can offer fewer choices than the product has, so the default may not
 * be one of them. Answering with a value the row does not list would leave the
 * control pointing at nothing, so an unoffered default is no answer at all.
 *
 * @param array  $defaults  attribute_{slug} => value, from the product's default form values.
 * @param string $attr_slug The attribute this row asks about.
 * @param array  $offered   The values this row lists.
 * @return string The offered value matching the default, or ''.
 */
function bundle_boss_offered_default( array $defaults, string $attr_slug, array $offered ): string {
	$want = (string) ( $defaults[ 'attribute_' . $attr_slug ] ?? '' );
	if ( '' === $want ) {
		return '';
	}
	foreach ( $offered as $opt ) {
		if ( sanitize_title( (string) $opt ) === sanitize_title( $want ) ) {
			return (string) $opt;
		}
	}
	return '';
}

/** The tick the Included lines carry. */
function bundle_boss_included_tick(): string {
	return '<svg class="bb-inc-tick" width="14" height="14" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M3.5 8.5l3 3 6-7" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

/**
 * The Included line for a bundle or a row: "Included on every item: Left
 * chest embroidery", one per answer the shop set.
 *
 * An answer whose set shows shoppers pictures carries its picture, and the
 * line opens it larger in place. It is a details element, so it opens on any
 * theme with no script, and a keyboard reaches it like a button.
 *
 * @param array $included Question => label, image (bundle_boss_unit_included()).
 */
function bundle_boss_included_html( array $included ): string {
	$html = '';
	foreach ( $included as $answer ) {
		$label = (string) ( $answer['label'] ?? '' );
		if ( '' === $label ) {
			continue;
		}
		$notes   = (array) ( $answer['notes'] ?? array() );
		$several = bundle_boss_included_several_html( (array) ( $answer['parts'] ?? array() ), $notes );
		if ( '' !== $several ) {
			$html .= $several;
			continue;
		}
		/* translators: %s: an answer the shop set for every item, e.g. Left chest embroidery */
		$words = sprintf( esc_html__( 'Included on every item: %s', 'bundle-boss' ), '<strong>' . esc_html( $label ) . '</strong>' );
		$image = (string) ( $answer['image'] ?? '' );
		// What it is, in the shop's own words (BB #162): the note the answer
		// carries on the product's own page, under its name.
		$note = bundle_boss_included_note( implode( "\n", array_values( $notes ) ) );
		if ( '' === $image ) {
			// The words sit in one span, so the label and its answer flow as one line.
			$html .= '<p class="bb-inc">' . bundle_boss_included_tick() . ' <span class="bb-inc-t"><span>' . $words . '</span>' . $note . '</span></p>';
			continue;
		}
		$html .= '<div class="bb-inc bb-inc-has-pic">'
			. '<span class="bb-inc-pic"><img src="' . esc_url( $image ) . '" alt="" width="46" height="46" loading="lazy"></span>'
			. '<span class="bb-inc-t"><span>' . $words . '</span>' . $note . bundle_boss_included_view( $image, $label ) . '</span>'
			. '</div>';
	}
	return $html;
}

/**
 * "View image", the one control on an included answer: it opens the
 * picture larger in place (a details element, so no script and no theme's
 * lightbox). Only these words toggle, so the answer's note, which can carry
 * a link and run to sixty words, is neither the control's name nor a place
 * that opens the picture when tapped (BB #162).
 *
 * @param string $image The picture's address.
 * @param string $label The answer's words, the larger picture's alt text.
 */
function bundle_boss_included_view( string $image, string $label ): string {
	return '<details class="bb-inc-view"><summary class="bb-inc-more"><span class="bb-inc-see">' . esc_html__( 'View image', 'bundle-boss' ) . '</span>'
		. '<span class="bb-inc-hide">' . esc_html__( 'Hide image', 'bundle-boss' ) . '</span></summary>'
		. '<img class="bb-inc-zoom" src="' . esc_url( $image ) . '" alt="' . esc_attr( $label ) . '" loading="lazy"></details>';
}

/**
 * Several answers to one question, each with its picture: side by side under
 * one "Included on every item:", each opening its picture in place like the
 * single line does. Answers with no picture share one "Also included:" line.
 * With no picture at all it is the plain line, so nothing here.
 *
 * @param array<int,array{label:string,image:string}> $parts From bundle_boss_unit_clean_parts().
 */
function bundle_boss_included_several_html( array $parts, array $notes = array() ): string {
	$pics  = '';
	$plain = array();
	foreach ( $parts as $part ) {
		$label = (string) ( $part['label'] ?? '' );
		$image = (string) ( $part['image'] ?? '' );
		if ( '' === $label ) {
			continue;
		}
		if ( '' === $image ) {
			$plain[] = $label;
			continue;
		}
		$pics .= '<div class="bb-inc-unit">'
			. '<span class="bb-inc-pic"><img src="' . esc_url( $image ) . '" alt="" width="46" height="46" loading="lazy"></span>'
			. '<span class="bb-inc-t"><strong>' . esc_html( $label ) . '</strong>' . bundle_boss_included_note( (string) ( $notes[ $label ] ?? '' ) )
			. bundle_boss_included_view( $image, $label ) . '</span>'
			. '</div>';
	}
	if ( '' === $pics ) {
		return '';
	}
	$also = '';
	if ( $plain ) {
		/* translators: %s: the answers the shop set for every item that have no picture, e.g. Additional print, Sleeve print */
		$also = '<p class="bb-inc-also">' . sprintf( esc_html__( 'Also included: %s', 'bundle-boss' ), '<strong>' . esc_html( implode( ', ', $plain ) ) . '</strong>' ) . '</p>';
		// Each with its note, named, so no sentence belongs to nobody.
		foreach ( $plain as $label ) {
			if ( '' !== (string) ( $notes[ $label ] ?? '' ) ) {
				$also .= '<p class="bb-inc-also bb-inc-also-note"><strong>' . esc_html( $label ) . '</strong> ' . bundle_boss_included_note( (string) $notes[ $label ] ) . '</p>';
			}
		}
	}
	return '<div class="bb-inc bb-inc-several"><p class="bb-inc-head">' . bundle_boss_included_tick()
		. ' <span>' . esc_html__( 'Included on every item:', 'bundle-boss' ) . '</span></p>'
		. '<div class="bb-inc-grid">' . $pics . '</div>' . $also . '</div>';
}

/**
 * An included answer's note as a line under its name: the shop's words, kept
 * to what reads inside one line of text (bold, italics, links, line breaks),
 * its paragraphs and list items each starting a new line. Empty for none.
 *
 * @param string $note The note's HTML, as the answering plugin gave it.
 */
function bundle_boss_included_note( string $note ): string {
	$note = preg_replace( '#\s*(</p>|</li>|<br\s*/?>)\s*#i', '<br>', $note );
	$note = trim( (string) wp_kses(
		(string) $note,
		array(
			'a'      => array( 'href' => true, 'target' => true, 'rel' => true ),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'br'     => array(),
		)
	) );
	$note = preg_replace( '#^(<br>\s*)+|(\s*<br>)+$#i', '', str_replace( "\n", '<br>', $note ) );
	return '' === trim( wp_strip_all_tags( (string) $note ) ) ? '' : '<span class="bb-inc-note">' . $note . '</span>';
}

/**
 * The one-off answers a bundle includes, said once for it: "Included once
 * for the bundle: Set up new artwork". Not on any item, so never said as if
 * it were.
 *
 * Where the basket charges it on top, its charge is said beside it, as the
 * basket says it: "Set up new artwork, +£15.00". A fixed price that includes
 * it passes no charge, and none is shown.
 *
 * @param array<string,string> $once Question => the answer's words.
 * @param array<string,float>  $fees Question => its charge as shown, for the ones charged on top.
 */
function bundle_boss_included_once_html( array $once, array $fees = array() ): string {
	$html = '';
	foreach ( $once as $q => $label ) {
		$fee = (float) ( $fees[ $q ] ?? 0 );
		if ( $fee > 0 ) {
			$words = sprintf(
				/* translators: 1: an answer the shop set that is done once for the whole bundle, e.g. Set up new artwork, 2: what it adds, once, with its sign, e.g. +£15.00 */
				esc_html__( 'Included once for the bundle: %1$s, %2$s', 'bundle-boss' ),
				'<strong>' . esc_html( (string) $label ) . '</strong>',
				'<span class="bb-inc-fee">' . esc_html( '+' . bundle_boss_price_text( $fee ) ) . '</span>'
			);
		} else {
			/* translators: %s: an answer the shop set that is done once for the whole bundle, e.g. Set up new artwork */
			$words = sprintf( esc_html__( 'Included once for the bundle: %s', 'bundle-boss' ), '<strong>' . esc_html( (string) $label ) . '</strong>' );
		}
		$html .= '<p class="bb-inc">' . bundle_boss_included_tick() . ' <span class="bb-inc-t"><span>' . $words . '</span></span></p>';
	}
	return $html;
}

/**
 * What one item includes, said on the item itself when the items of its row
 * differ: "Included: Large back print", and for a question the others answer
 * that this item does not carry at all, "Not on this item: Print". An answer
 * the item carries but is not said here (one charged once per order, said
 * once for the bundle) is not one it lacks: $answered names every question
 * the item answers, however charged.
 *
 * @param array                $included Question => label (bundle_boss_unit_included()).
 * @param array<string,string> $groups   Question => heading, every priced question its row answers.
 * @param array<string,true>   $answered Question => true, every question this item answers (bundle_boss_unit_answered_questions()).
 */
function bundle_boss_included_item_html( array $included, array $groups, array $answered = array() ): string {
	$html = '';
	foreach ( $included as $answer ) {
		/* translators: %s: an answer the shop set for this item, e.g. Left chest embroidery */
		$words = sprintf( esc_html__( 'Included: %s', 'bundle-boss' ), '<strong>' . esc_html( (string) $answer['label'] ) . '</strong>' );
		// One span beside the tick: on a narrow card the answer wraps under its label, not in a column of its own.
		$html .= '<span class="bb-inc-item">' . bundle_boss_included_tick() . ' <span>' . $words . '</span></span>';
	}
	foreach ( array_diff_key( $groups, $included, $answered ) as $group ) {
		/* translators: %s: a question the other items answer that this one does not, e.g. Print */
		$html .= '<span class="bb-inc-item is-plain">' . sprintf( esc_html__( 'Not on this item: %s', 'bundle-boss' ), esc_html( (string) $group ) ) . '</span>';
	}
	return $html;
}

/**
 * True when a variable product has a variation with a SKU of its own, so a
 * bundle showing SKUs has one to show once that variation is chosen, even
 * where the product itself has none.
 *
 * @param WC_Product $product The item's product.
 */
function bundle_boss_variations_have_sku( WC_Product $product ): bool {
	if ( ! $product->is_type( 'variable' ) ) {
		return false;
	}
	foreach ( $product->get_children() as $vid ) {
		$variation = wc_get_product( $vid );
		if ( $variation && '' !== (string) $variation->get_sku( 'edit' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Render the configuration UI for one bundle item product — the qty stepper,
 * "all the same" toggle and per-unit variation pickers (variable products),
 * or the simple-item price block. Used by the product page template for
 * fixed items and by the Builder's chooser endpoint for chosen products.
 *
 * @param int|string $item_index    Index within the bundle's items.
 * @param WC_Product $item_product  The (fixed or chosen) product to configure.
 * @param array      $item          The bundle item config row.
 * @param array      $prefill_units Edit/share prefill: unit => attribute map.
 * @param int        $prefill_qty   Edit/share quantity for simple range items
 *                                  (variable units restore via $prefill_units).
 */
function bundle_boss_render_item_config( $item_index, WC_Product $item_product, array $item, array $prefill_units = array(), int $prefill_qty = 0, string $unit_layout = 'stacked' ) {
	$min_qty   = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
	$max_qty   = bundle_boss_item_effective_max( $item, $item_product );
	$has_range = $max_qty > $min_qty;
	$allowed   = $item['allowed_attributes'] ?? array();
	$use_pills = ( ( $item['variation_display'] ?? 'pills' ) !== 'dropdown' );
	$is_var = $item_product->is_type( 'variable' );

	// A SIMPLE component can still have choices, if another plugin answers the
	// house contract for this product (see includes/unit-choices.php). What comes
	// back enters this SAME per-unit flow through synthetic attributes and
	// combination entries: nothing exists in the database, and with nobody
	// answering, a simple component is the plain quantity stepper it always was.
	// The contract caps a bundle unit at two axes, so an answer with more never
	// explodes into a cartesian the browser cannot draw. The rest belong on the
	// product's own page, which is not a bundle's business.
	$bb_ctx      = bundle_boss_unit_choice_context( $item, $item_product );
	$bb_virtual  = bundle_boss_unit_choices( $item_product, $bb_ctx );
	$has_choices = $is_var || $bb_virtual;

	/*
	 * What this item opens on when nothing has been chosen yet.
	 *
	 * A merchant who set a default variation on the product meant it, and a
	 * bundle that ignores it opens with every item blank. On a fixed or
	 * percentage price that means the page cannot show a price at all until the
	 * buyer has worked through every row, so the one number the whole bundle
	 * exists to communicate is replaced by "configure to see price". A four-item
	 * kit of bottles that each come in three sizes is twelve taps before anybody
	 * learns what it costs.
	 *
	 * Deliberately BELOW the edit and share prefill, which stays the winner: a
	 * prefill is one specific past configuration a customer is returning to,
	 * while a default is a general preference. Restoring somebody's saved basket
	 * and then overwriting it with the shop's favourite size would be worse than
	 * the blank it replaces.
	 */
	$bb_defaults = array();
	if ( $is_var && method_exists( $item_product, 'get_default_attributes' ) ) {
		foreach ( (array) $item_product->get_default_attributes() as $bb_key => $bb_val ) {
			if ( '' === (string) $bb_val ) {
				continue;
			}
			$bb_defaults[ 'attribute_' . sanitize_title( (string) $bb_key ) ] = (string) $bb_val;
		}
	}

	// Opt-in per-bundle unit layouts, and only when an item is bought in
	// quantity (single-unit + plain simple items always render stacked).
	$unit_table = ( 'table' === $unit_layout && $has_choices && $max_qty > 1 );
	$unit_cards = ( 'cards' === $unit_layout && $has_choices && $max_qty > 1 );
	// The grid is a different selection model rendered by the Builder; it
	// replaces the per-unit blocks. With no renderer hooked (the free build), a
	// 'grid' setting falls back to the stacked render, so nothing ever fatals.
	$unit_grid  = ( 'grid' === $unit_layout && $has_choices && $max_qty > 1 && has_action( 'bundle_boss_render_quantity_grid' ) );

	// The shop's own note for this item ("One kit per door opening"), above its
	// quantity: quiet, and nothing at all when the shop wrote none. The quantity
	// box names it for screen readers (aria-describedby).
	$bb_note    = bundle_boss_item_note( $item );
	$bb_note_id = '' !== $bb_note ? 'bb-item-note-' . $item_index : '';
	// A choice slot draws its note once at the top of the slot, above the
	// cards, so it shows before a pick and in every choice layout; the
	// quantity here still points at it.
	if ( '' !== $bb_note && 'choice' !== ( $item['source'] ?? '' ) ) {
		echo bundle_boss_item_note_html( $bb_note, (int) $item_index ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	}

	// A one-off answer the shop set (an artwork setup) is the line's, not a
	// unit's, so it is in no price below. The page's running total reads it
	// from here and takes it once for the bundle, whichever items carry it.
	$bb_once = bundle_boss_unit_once_attr( $item_product, $item );
	if ( '' !== $bb_once ) {
		echo '<span class="bb-once" hidden' . $bb_once . '></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the attribute is built with esc_attr() in bundle_boss_unit_once_attr().
	}
	// A pick-one slot whose products differ in what the shop set: the one
	// picked says its own, the way each box card does.
	if ( ! empty( $item['bb_inc_each'] ) ) {
		echo '<div class="bb-inc-items">' . bundle_boss_included_item_html( bundle_boss_unit_included( $item_product, $item ), (array) $item['bb_inc_each'], bundle_boss_unit_answered_questions( $item_product, $item ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the helper escapes every part it prints.
	}

	if ( $has_choices ) :
		if ( $is_var ) {
			$variations    = bundle_boss_slugify_variation_attributes( $item_product->get_available_variations() );
			$filtered_vars = bundle_boss_filter_variations( $variations, $allowed );
			$attributes    = bundle_boss_sort_size_axes( $item_product->get_variation_attributes() );
			// Nothing here a customer can buy (#201): a variable product with no
			// variation for sale, or none left by this row's limits. Every choice
			// could only end in "unavailable", so the row says so once and draws
			// none of them (css/bundle.css); the page counts the item as owed and
			// points Add at this line (js/bundle.js, .bb-item-none).
			if ( empty( $filtered_vars ) ) {
				echo '<p class="bb-item-none" role="status">' . esc_html__( 'This product is currently unavailable.', 'bundle-boss' ) . '</p>';
			}
		} else {
			// Answered: pre-slugified by construction (option keys ARE the
			// values), and this bundle row's restrictions travelled out in the
			// context, so what comes back is already narrowed to what it offers.
			$variations    = bundle_boss_unit_combinations( $item_product, $bb_ctx );
			$filtered_vars = $variations;
			$attributes    = array();
			foreach ( $bb_virtual as $bb_axis_name => $bb_axis ) {
				$attributes[ $bb_axis_name ] = $bb_axis['options'];
			}
		}
		// An answer the shop set rides every unit, picked or not. The page
		// counts a unit's own charge once the unit is complete; until then this
		// is its share, so a fixed-price bundle that charges answers on top
		// shows its full price from the start instead of climbing as garments
		// are chosen. Zero (and unprinted) for a row that sets none. The
		// charge is stored in the shop's money and the price beside it is read
		// in the shopper's, so it is converted as the basket converts it: a
		// 3.50 euro print read ₺3,50 where the basket charges ₺207,34.
		$bb_units_fixed = $is_var ? 0.0 : bundle_boss_price_in_active_currency( $item_product, bundle_boss_unit_fixed_charge( $item_product, $item ) );
		$bb_units_fixed = $bb_units_fixed
			? bundle_boss_round_money( bundle_boss_price_to_display( $item_product, (float) $item_product->get_price() + $bb_units_fixed ) - bundle_boss_price_to_display( $item_product, (float) $item_product->get_price() ) )
			: 0.0;

		if ( $has_range ) : ?>
	<div class="bundle-item-qty-control bb-qty-row">
		<span class="bb-qty-label"><?php esc_html_e( 'Quantity', 'bundle-boss' ); ?></span>
		<div class="bb-stepper">
			<button type="button" class="bb-qty-btn bb-qty-minus" aria-label="<?php esc_attr_e( 'Decrease quantity', 'bundle-boss' ); ?>">&#8722;</button>
			<input type="number"
					class="bundle-item-qty-spinner" aria-label="<?php esc_attr_e( 'Quantity', 'bundle-boss' ); ?>"<?php echo $bb_note_id ? ' aria-describedby="' . esc_attr( $bb_note_id ) . '"' : ''; ?>
					value="<?php echo esc_attr( $min_qty ); ?>"
					min="<?php echo esc_attr( $min_qty ); ?>"
					max="<?php echo esc_attr( $max_qty ); ?>"
					step="1" inputmode="numeric">
			<button type="button" class="bb-qty-btn bb-qty-plus" aria-label="<?php esc_attr_e( 'Increase quantity', 'bundle-boss' ); ?>">&#43;</button>
		</div>
	</div>
	<?php endif; ?>

		<?php
		if ( $max_qty > 1 ) :
			// Nothing to make the same until there are two: the switch shows
			// from the second unit on (js/bundle.js, bbSameAllShown()).
			?>
	<div class="bb-same-all-row"<?php echo $min_qty < 2 ? ' hidden' : ''; ?>>
		<label class="bb-toggle bb-same-all-toggle"
			title="<?php esc_attr_e( 'Configure once and every unit follows. Switch off afterwards to adjust single units.', 'bundle-boss' ); ?>">
			<input type="checkbox" class="bb-same-all-check">
			<span class="bb-toggle-track"><span class="bb-toggle-thumb"></span></span>
			<span class="bb-same-all-text"><?php esc_html_e( 'All the same', 'bundle-boss' ); ?></span>
		</label>
	</div>
	<?php endif; ?>

	<?php
	// One choice and more than one of it: there is nothing to tell apart, so
	// the page shows the choice once and the quantity beside its price, not
	// a numbered row per item and an "All the same" switch that can change
	// nothing (twenty bags drew twenty identical rows). Every unit is still
	// in the form, answered, exactly as before: only what is shown changes
	// (css/bundle.css, [data-bb-one-choice]), stacked, as cards or as a
	// table. A row whose items each carry their own field (a name to print)
	// keeps its rows: that is where the customer answers it. The quantity
	// grid is its own model: a single cell already reads as one choice.
	$bb_one_choice = ! $unit_grid && $max_qty > 1 && 1 === count( $filtered_vars ) && ! empty( $attributes );
	if ( $bb_one_choice ) {
		foreach ( $attributes as $bb_one_name => $bb_one_opts ) {
			$bb_one_allowed = ! empty( $allowed[ sanitize_title( $bb_one_name ) ] ) ? $allowed[ sanitize_title( $bb_one_name ) ] : array();
			$bb_one_shown   = empty( $bb_one_allowed )
				? $bb_one_opts
				: array_filter( $bb_one_opts, fn( $o ) => in_array( sanitize_title( $o ), $bb_one_allowed, true ) );
			if ( 1 !== count( $bb_one_shown ) ) {
				$bb_one_choice = false;
				break;
			}
		}
	}
	if ( ! $unit_grid ) {
		ob_start();
	}
	if ( $unit_grid ) :
			do_action( 'bundle_boss_render_quantity_grid', $item_index, $item_product, $item, $filtered_vars, $min_qty, $max_qty );
		elseif ( $unit_table ) :
		// Precompute each attribute's display options once; the header row and
		// every unit row read from this so the columns stay in lockstep. The
		// input names below are byte-identical to the stacked render, so cart,
		// order, validation and pricing are unaffected by the layout choice.
		$bb_attr_cols = array();
		foreach ( $attributes as $bb_attr_name => $bb_options ) {
			$bb_slug      = sanitize_title( $bb_attr_name );
			$bb_allowed   = ! empty( $allowed[ $bb_slug ] ) ? $allowed[ $bb_slug ] : array();
			$bb_disp_opts = empty( $bb_allowed )
				? $bb_options
				: array_filter( $bb_options, fn( $o ) => in_array( sanitize_title( $o ), $bb_allowed, true ) );
			$bb_is_tax    = taxonomy_exists( $bb_attr_name );
			$bb_labels    = array();
			$bb_swatches  = array();
			foreach ( $bb_disp_opts as $bb_opt ) {
				if ( $bb_is_tax ) {
					$bb_term              = get_term_by( 'slug', $bb_opt, $bb_attr_name );
					$bb_labels[ $bb_opt ] = $bb_term ? $bb_term->name : $bb_opt;
					if ( $bb_term ) {
						$bb_sw = bundle_boss_term_swatch_colour( (int) $bb_term->term_id, (int) $item_product->get_id(), (string) $bb_attr_name );
						if ( $bb_sw ) {
							$bb_swatches[ $bb_opt ] = $bb_sw;
						}
					}
				} else {
					$bb_labels[ $bb_opt ] = $bb_opt;
					$bb_sw                = bundle_boss_local_swatch_colour( (int) $item_product->get_id(), (string) $bb_attr_name, (string) $bb_opt );
					if ( $bb_sw ) {
						$bb_swatches[ $bb_opt ] = $bb_sw;
					}
				}
			}
			// Modules may supply labels/swatches for non-taxonomy axes
			// (slot options: virtual attributes keyed by option keys).
			$bb_labels   = apply_filters( 'bundle_boss_attr_option_labels', $bb_labels, $bb_attr_name, $item_product );
			$bb_swatches = apply_filters( 'bundle_boss_attr_option_swatches', $bb_swatches, $bb_attr_name, $item_product );
			$bb_attr_cols[ $bb_attr_name ] = array(
				'slug'     => $bb_slug,
				'label'    => wc_attribute_label( $bb_attr_name ),
				'options'  => $bb_disp_opts,
				'labels'   => $bb_labels,
				'swatches' => $bb_swatches,
			);
		}
		?>
	<div class="bb-units-table-wrap">
	<table class="bundle-item-units bb-units-table"
		data-item-index="<?php echo esc_attr( $item_index ); ?>"
		data-product-id="<?php echo esc_attr( $item_product->get_id() ); ?>"
		data-variations="<?php echo esc_attr( wp_json_encode( $filtered_vars ) ); ?>"
		data-min-qty="<?php echo esc_attr( $min_qty ); ?>"
		data-max-qty="<?php echo esc_attr( $max_qty ); ?>"
		data-prefill-qty="<?php echo esc_attr( max( 0, (int) $prefill_qty ) ); ?>"<?php echo $bb_units_fixed ? ' data-bb-fixed="' . esc_attr( $bb_units_fixed ) . '"' : ''; ?><?php echo function_exists( 'bundle_boss_qty_price_breaks_attr' ) ? bundle_boss_qty_price_breaks_attr( $item_product, $item ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr(). ?>>
		<thead>
			<tr>
				<th class="bb-col-num" scope="col">#</th>
				<?php foreach ( $bb_attr_cols as $bb_col ) : ?>
				<th class="bb-col-attr" scope="col"><?php echo esc_html( $bb_col['label'] ); ?></th>
				<?php endforeach; ?>
				<?php
				/** Per-unit personalisation column headers (Builder fills these; no-op otherwise). */
				do_action( 'bundle_boss_unit_field_headers', $item_index, $item, $item_product );
				?>
				<th class="bb-col-thumb" scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Preview', 'bundle-boss' ); ?></span></th>
				<th class="bb-col-price" scope="col"><?php esc_html_e( 'Price', 'bundle-boss' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			for ( $unit = 0; $unit < $max_qty; $unit++ ) :
				$unit_prefill = $prefill_units[ $unit ] ?? array();
				$is_extra     = $unit >= $min_qty;
				?>
			<tr class="bundle-item-unit <?php echo $is_extra ? 'bundle-unit-extra' : ''; ?>"
				data-unit="<?php echo esc_attr( $unit ); ?>"
				<?php echo $is_extra ? 'style="display:none;"' : ''; ?>>
				<td class="bb-col-num" data-label=""><?php echo esc_html( $unit + 1 ); ?></td>
				<?php
				foreach ( $bb_attr_cols as $bb_col ) :
					$attr_slug    = $bb_col['slug'];
					$display_opts = $bb_col['options'];
					$opt_labels   = $bb_col['labels'];
					$opt_swatches = $bb_col['swatches'];
					$selected_val = $unit_prefill[ 'attribute_' . $attr_slug ] ?? '';
				// Then the product's own default variation, when this row offers it.
				if ( '' === $selected_val ) {
					$selected_val = bundle_boss_offered_default( $bb_defaults, $attr_slug, $display_opts );
				}
				// A choice with exactly one offered answer is not a choice:
				// answer it. Merchants running one listing per colour leave
				// single-option dropdowns the shopper must still touch before
				// the bundle completes; with the value pre-set they only ever
				// touch the attributes that genuinely fork. Prefill (edit
				// from cart) still wins, and this rides the same markup path
				// the prefill already proves out.
				if ( '' === $selected_val && 1 === count( $display_opts ) ) {
					$selected_val = reset( $display_opts );
				}
					?>
				<td class="bb-cell-attr" data-label="<?php echo esc_attr( $bb_col['label'] ); ?>">
					<div class="bb-select-wrap">
						<select name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][<?php echo esc_attr( $unit ); ?>][attribute_<?php echo esc_attr( $attr_slug ); ?>]"
								class="bundle-attr-select bb-dropdown"
								data-attribute="attribute_<?php echo esc_attr( $attr_slug ); ?>">
							<option value=""><?php esc_html_e( 'Choose…', 'bundle-boss' ); ?></option>
							<?php foreach ( $display_opts as $opt ) : ?>
								<option value="<?php echo esc_attr( sanitize_title( $opt ) ); ?>"
									<?php selected( sanitize_title( $opt ), sanitize_title( $selected_val ) ); ?>>
									<?php echo esc_html( $opt_labels[ $opt ] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
				</td>
				<?php endforeach; ?>
				<?php
				/** Per-unit personalisation cells, one <td> per field (Builder; no-op otherwise). */
				ob_start();
				do_action( 'bundle_boss_unit_fields', $item_index, $unit, $item, $item_product, 'table-cell' );
				$bb_unit_fields = (string) ob_get_clean();
				if ( '' !== trim( $bb_unit_fields ) ) {
					$bb_one_choice = false;
				}
				echo $bb_unit_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the hook's own output, as it was printed before.
				?>
				<td class="bb-col-thumb" data-label="">
					<div class="bundle-unit-thumb bb-var-thumb"><img alt="" class="skip-lazy"<?php echo bundle_boss_no_lazy_attrs(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed string. ?> style="display:none;"></div>
				</td>
				<td class="bb-col-price" data-label="<?php esc_attr_e( 'Price', 'bundle-boss' ); ?>">
					<div class="bundle-item-price bb-unit-price"></div>
					<div class="bundle-unit-stock bb-stock-badge" style="display:none;"></div>
					<input type="hidden"
							class="bundle-variation-id"
							name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][<?php echo esc_attr( $unit ); ?>][variation_id]"
							value="">
				</td>
			</tr>
			<?php endfor; ?>
		</tbody>
	</table>
	</div>
	<?php else : ?>
	<div class="bundle-item-units<?php echo $unit_cards ? ' bb-units-cards' : ''; ?>"
		data-item-index="<?php echo esc_attr( $item_index ); ?>"
		data-product-id="<?php echo esc_attr( $item_product->get_id() ); ?>"
		data-variations="<?php echo esc_attr( wp_json_encode( $filtered_vars ) ); ?>"
		data-min-qty="<?php echo esc_attr( $min_qty ); ?>"
		data-max-qty="<?php echo esc_attr( $max_qty ); ?>"
		data-prefill-qty="<?php echo esc_attr( max( 0, (int) $prefill_qty ) ); ?>"<?php echo $min_qty < 2 ? ' data-bb-one' : ''; // One unit: "Item 1" says nothing, so it shows from the second (css/bundle.css). ?><?php echo $bb_units_fixed ? ' data-bb-fixed="' . esc_attr( $bb_units_fixed ) . '"' : ''; ?><?php echo function_exists( 'bundle_boss_qty_price_breaks_attr' ) ? bundle_boss_qty_price_breaks_attr( $item_product, $item ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr(). ?>>

		<?php
		for ( $unit = 0; $unit < $max_qty; $unit++ ) :
			$unit_prefill = $prefill_units[ $unit ] ?? array();
			$is_extra     = $unit >= $min_qty;
			?>
		<div class="bundle-item-unit <?php echo $is_extra ? 'bundle-unit-extra' : ''; ?>"
			data-unit="<?php echo esc_attr( $unit ); ?>"
			<?php echo $is_extra ? 'style="display:none;"' : ''; ?>>

			<?php if ( $max_qty > 1 ) : ?>
			<div class="bb-unit-label"><?php /* translators: %d: which item, counting from one */ echo esc_html( sprintf( __( 'Item %d', 'bundle-boss' ), $unit + 1 ) ); ?></div>
			<?php endif; ?>

			<?php
			foreach ( $attributes as $attr_name => $options ) :
				$attr_slug    = sanitize_title( $attr_name );
				$allowed_opts = ! empty( $allowed[ $attr_slug ] ) ? $allowed[ $attr_slug ] : array();
				$display_opts = empty( $allowed_opts )
					? $options
					: array_filter( $options, fn( $o ) => in_array( sanitize_title( $o ), $allowed_opts, true ) );
				$selected_val = $unit_prefill[ 'attribute_' . $attr_slug ] ?? '';
				// Then the product's own default variation, when this row offers it.
				if ( '' === $selected_val ) {
					$selected_val = bundle_boss_offered_default( $bb_defaults, $attr_slug, $display_opts );
				}
				// A choice with exactly one offered answer is not a choice:
				// answer it. Merchants running one listing per colour leave
				// single-option dropdowns the shopper must still touch before
				// the bundle completes; with the value pre-set they only ever
				// touch the attributes that genuinely fork. Prefill (edit
				// from cart) still wins, and this rides the same markup path
				// the prefill already proves out.
				if ( '' === $selected_val && 1 === count( $display_opts ) ) {
					$selected_val = reset( $display_opts );
				}

				// Resolve taxonomy term slugs → display names (e.g. 'red' → 'Red')
				// and collect swatch colours where set on the term.
				$is_taxonomy  = taxonomy_exists( $attr_name );
				$opt_labels   = array();
				$opt_swatches = array();
				foreach ( $display_opts as $_opt ) {
					if ( $is_taxonomy ) {
						$_term               = get_term_by( 'slug', $_opt, $attr_name );
						$opt_labels[ $_opt ] = $_term ? $_term->name : $_opt;
						if ( $_term ) {
							$_sw = bundle_boss_term_swatch_colour( (int) $_term->term_id, (int) $item_product->get_id(), (string) $attr_name );
							if ( $_sw ) {
								$opt_swatches[ $_opt ] = $_sw;
							}
						}
					} else {
						$opt_labels[ $_opt ] = $_opt;
						$_sw                 = bundle_boss_local_swatch_colour( (int) $item_product->get_id(), (string) $attr_name, (string) $_opt );
						if ( $_sw ) {
							$opt_swatches[ $_opt ] = $_sw;
						}
					}
				}
				// Modules may supply labels/swatches for non-taxonomy axes
				// (slot options: virtual attributes keyed by option keys).
				$opt_labels   = apply_filters( 'bundle_boss_attr_option_labels', $opt_labels, $attr_name, $item_product );
				$opt_swatches = apply_filters( 'bundle_boss_attr_option_swatches', $opt_swatches, $attr_name, $item_product );
				// The list's dots, decided for the whole list: guessed from a
				// name only on a colour, never a few dots among words.
				$bb_list_labels = array();
				foreach ( $display_opts as $_opt ) {
					$bb_list_labels[ $_opt ] = (string) ( $opt_labels[ $_opt ] ?? $_opt );
				}
				$bb_list_dots = $use_pills
					? bundle_boss_list_swatches(
						$bb_list_labels,
						(array) $opt_swatches,
						bundle_boss_is_colour_attribute( (string) $attr_name, (string) wc_attribute_label( $attr_name ), (string) ( $bb_virtual[ $attr_name ]['label'] ?? '' ), (string) ( $bb_virtual[ $attr_name ]['heading'] ?? '' ) )
							&& ! bundle_boss_swatch_type_declared( (int) $item_product->get_id(), (string) $attr_name ),
						(array) ( $bb_virtual[ $attr_name ]['no_swatch'] ?? array() )
					)
					: array();
				?>
			<div class="bundle-item-attribute bb-attr-group">
				<span class="bb-attr-name"><?php echo esc_html( wc_attribute_label( $attr_name ) ); ?></span>

				<?php if ( $use_pills ) : ?>
				<select name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][<?php echo esc_attr( $unit ); ?>][attribute_<?php echo esc_attr( $attr_slug ); ?>]"
						class="bundle-attr-select"
						data-attribute="attribute_<?php echo esc_attr( $attr_slug ); ?>"
						style="display:none;">
					<option value=""></option>
					<?php foreach ( $display_opts as $opt ) : ?>
						<option value="<?php echo esc_attr( sanitize_title( $opt ) ); ?>"
							<?php selected( sanitize_title( $opt ), sanitize_title( $selected_val ) ); ?>>
							<?php echo esc_html( $opt_labels[ $opt ] ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<div class="bb-chips" data-for-select="attribute_<?php echo esc_attr( $attr_slug ); ?>">
					<?php
					foreach ( $display_opts as $opt ) :
						$slug    = sanitize_title( $opt );
						$is_sel  = $slug === sanitize_title( $selected_val );
						$swatch  = (string) ( $bb_list_dots[ $opt ] ?? '' );
						$classes = 'bb-chip' . ( $swatch ? ' bb-chip--swatch' : '' ) . ( $is_sel ? ' is-selected' : '' );
						?>
					<button type="button"
							class="<?php echo esc_attr( $classes ); ?>"
							data-value="<?php echo esc_attr( $slug ); ?>"
							data-label="<?php echo esc_attr( $opt_labels[ $opt ] ); ?>"
							aria-label="<?php echo esc_attr( $opt_labels[ $opt ] ); ?>"
							aria-pressed="<?php echo $is_sel ? 'true' : 'false'; ?>">
						<?php if ( $swatch ) : ?>
						<span class="bb-swatch-dot" style="background:<?php echo esc_attr( $swatch ); ?>"></span>
						<?php else : ?>
							<?php echo esc_html( $opt_labels[ $opt ] ); ?>
						<?php endif; ?>
					</button>
					<?php endforeach; ?>
				</div>
				<?php else : ?>
				<div class="bb-select-wrap">
					<select name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][<?php echo esc_attr( $unit ); ?>][attribute_<?php echo esc_attr( $attr_slug ); ?>]"
							class="bundle-attr-select bb-dropdown"
							data-attribute="attribute_<?php echo esc_attr( $attr_slug ); ?>">
						<option value=""><?php esc_html_e( 'Choose…', 'bundle-boss' ); ?></option>
						<?php foreach ( $display_opts as $opt ) : ?>
							<option value="<?php echo esc_attr( sanitize_title( $opt ) ); ?>"
								<?php selected( sanitize_title( $opt ), sanitize_title( $selected_val ) ); ?>>
								<?php echo esc_html( $opt_labels[ $opt ] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
				<?php endif; ?>
			</div>
			<?php endforeach; ?>

			<?php
			/**
			 * Per-unit fields hook — Builder personalisation add-ons render here.
			 * No-op with no subscriber and when this item defines no add-ons.
			 */
			ob_start();
			do_action( 'bundle_boss_unit_fields', $item_index, $unit, $item, $item_product );
			$bb_unit_fields = (string) ob_get_clean();
			if ( '' !== trim( $bb_unit_fields ) ) {
				$bb_one_choice = false;
			}
			echo $bb_unit_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the hook's own output, as it was printed before.
			?>

			<div class="bb-unit-footer">
				<div class="bundle-unit-thumb bb-var-thumb">
					<img alt="" class="skip-lazy"<?php echo bundle_boss_no_lazy_attrs(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed string. ?> style="display:none;">
				</div>
				<div class="bundle-item-price bb-unit-price"></div>
				<div class="bundle-unit-stock bb-stock-badge" style="display:none;"></div>
			</div>

			<input type="hidden"
					class="bundle-variation-id"
					name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][<?php echo esc_attr( $unit ); ?>][variation_id]"
					value="">

		</div>
		<?php endfor; ?>
	</div>
	<?php endif; ?>
	<?php
	if ( ! $unit_grid ) {
		$bb_units_html = (string) ob_get_clean();
		if ( $bb_one_choice ) {
			$bb_units_html = (string) preg_replace( '/<(div|table) class="bundle-item-units\b/', '<$1 data-bb-one-choice class="bundle-item-units', $bb_units_html, 1 );
		}
		echo $bb_units_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the markup above, each value escaped where it is printed.
	}
	?>

		<?php
	else :
		// The figure the shop shows for this product, in the store's chosen tax
		// basis — so an item's price here reads exactly as it does on the shop
		// page, and the running total the JS sums out of data-unit-price agrees
		// with the bundle's own price. Charging never reads this: the cart
		// re-prices the line from the raw component prices server-side (see
		// bundle_boss_set_cart_item_price). Variable items already come through
		// WooCommerce's own tax-aware `display_price`, so they need no
		// equivalent here.
		// An answer the shop set for this row rides every unit and is charged
		// with it, so it is in the figure shown (zero for a row that sets none).
		// Its own share rides beside it, the way a combination carries its
		// bump, for a fixed-price bundle that charges answers on top. Stored
		// in the shop's money, it is converted before it joins the price as
		// read: a 6 euro mug with a 3.50 print said ₺358,94 where the basket
		// charges ₺562,78.
		$bb_fixed    = bundle_boss_price_in_active_currency( $item_product, bundle_boss_unit_fixed_charge( $item_product, $item ) );
		$price       = bundle_boss_price_to_display( $item_product, (float) $item_product->get_price() + $bb_fixed );
		// On sale: the regular price as the shop shows it, for a bundle set to show it crossed out (js/bundle.js draws it).
		$bb_regular  = $item_product->is_on_sale() ? bundle_boss_price_to_display( $item_product, (float) $item_product->get_regular_price() + $bb_fixed ) : 0.0;
		$bb_fixed    = $bb_fixed
			? bundle_boss_round_money( $price - bundle_boss_price_to_display( $item_product, (float) $item_product->get_price() ) )
			: 0.0;
		$initial_qty = $prefill_qty > 0
			? max( $min_qty, min( $max_qty, $prefill_qty ) )
			: $min_qty;
		?>
		<?php if ( $has_range ) : ?>
	<div class="bundle-item-qty-control bb-qty-row">
		<span class="bb-qty-label"><?php esc_html_e( 'Quantity', 'bundle-boss' ); ?></span>
		<div class="bb-stepper">
			<button type="button" class="bb-qty-btn bb-qty-minus" aria-label="<?php esc_attr_e( 'Decrease quantity', 'bundle-boss' ); ?>">&#8722;</button>
			<input type="number"
					class="bundle-item-qty-spinner" aria-label="<?php esc_attr_e( 'Quantity', 'bundle-boss' ); ?>"<?php echo $bb_note_id ? ' aria-describedby="' . esc_attr( $bb_note_id ) . '"' : ''; ?>
					name="bundle_selections[<?php echo esc_attr( $item_index ); ?>][simple_qty]"
					value="<?php echo esc_attr( $initial_qty ); ?>"
					min="<?php echo esc_attr( $min_qty ); ?>"
					max="<?php echo esc_attr( $max_qty ); ?>"
					step="1" inputmode="numeric">
			<button type="button" class="bb-qty-btn bb-qty-plus" aria-label="<?php esc_attr_e( 'Increase quantity', 'bundle-boss' ); ?>">&#43;</button>
		</div>
	</div>
	<?php endif; ?>
	<div class="bundle-simple-item"
		data-unit-price="<?php echo esc_attr( $price ); ?>"
<?php if ( $bb_regular > $price ) : ?>
		data-regular-price="<?php echo esc_attr( $bb_regular ); ?>"
<?php endif; ?>
<?php /* At the margin so an item with no set answer prints the bytes it always did. */ if ( $bb_fixed ) : ?>
		data-bb-delta="<?php echo esc_attr( $bb_fixed ); ?>"
<?php endif; ?>
		data-min-quantity="<?php echo esc_attr( $min_qty ); ?>"
		data-max-quantity="<?php echo esc_attr( $max_qty ); ?>"
		data-quantity="<?php echo esc_attr( $initial_qty ); ?>"<?php echo function_exists( 'bundle_boss_qty_price_breaks_attr' ) ? bundle_boss_qty_price_breaks_attr( $item_product, $item ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr(). ?>>
		<div class="bundle-item-price bb-simple-price"><?php echo wp_kses_post( wc_price( $price * $initial_qty ) ); ?></div>
	</div>
		<?php
	endif;

	/**
	 * Per-item fields hook: item-scope add-ons ("Personalise all" on an item
	 * bought in quantity), and the only add-on hook for simple items (which
	 * have no per-unit rendering). It fires once, after the item's own choices,
	 * in every layout: the customer picks colour and size first, then
	 * personalises the set (#85). One call site also keeps the fields from
	 * printing twice, which once left the basket with only the second copy's
	 * answers (#73). No-op with no subscriber.
	 */
	do_action( 'bundle_boss_item_fields', $item_index, $item, $item_product );
}

/**
 * Cheap per-bundle cart count (no totals recalc): how many of this bundle are
 * in the cart, summing line quantities. Used at render time to seed the tray's
 * building-state tier projection without the cost of calculate_totals().
 */
function bundle_boss_bundle_cart_count( int $bundle_id ): int {
	$count = 0;
	if ( WC()->cart ) {
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( (int) ( $item['bundle_boss']['bundle_id'] ?? 0 ) === $bundle_id ) {
				$count += max( 1, (int) ( $item['quantity'] ?? 1 ) );
			}
		}
	}
	return $count;
}

/**
 * Post-add "order so far" state for one bundle: how many of it are now in the
 * cart, the running subtotal for those lines, and the tier progress (the
 * discount currently unlocked + the next tier within reach). Powers the
 * product-page order tray, reusing the same per-bundle counting and tier
 * methods the cart pricing uses so the numbers always agree.
 */
/**
 * A short "what's inside" summary of a bundle line's selections: the total unit
 * count and the distinct product names, for the order-tray box rows. Defensive
 * about the varied selection shapes (simple units, choice slots, grid quantities).
 *
 * @return array{count:int,names:string[]}
 */
function bundle_boss_summarise_selections( array $selections ): array {
	$count = 0;
	$names = array();

	foreach ( $selections as $sel ) {
		if ( ! is_array( $sel ) ) {
			continue;
		}
		$pid = (int) ( $sel['variation_id'] ?? 0 );
		if ( ! $pid ) {
			$pid = (int) ( $sel['product_id'] ?? $sel['chosen_product_id'] ?? 0 );
		}
		if ( ! $pid ) {
			continue;
		}
		$count += max( 1, (int) ( $sel['qty'] ?? $sel['quantity'] ?? 1 ) );

		$product = wc_get_product( $pid );
		if ( $product ) {
			$name           = $product->is_type( 'variation' ) ? wp_strip_all_tags( $product->get_title() ) : $product->get_name();
			$names[ $name ] = true;
		}
	}

	return array(
		'count' => $count,
		'names' => array_keys( $names ),
	);
}

/**
 * The one line that tells two boxes of the same bundle apart: variation
 * values plus typed personalisation, resolved to labels and truncated.
 * "250g · STEFANOS" next to "1kg · MARIA" is identity without clutter;
 * a line with no options and no personalisation stays blank.
 */
function bundle_boss_line_detail( array $selections ): string {
	$bits = array();

	foreach ( $selections as $sel ) {
		$vid = (int) ( $sel['variation_id'] ?? 0 );
		if ( $vid ) {
			$v = wc_get_product( $vid );
			if ( $v ) {
				$flat = wc_get_formatted_variation( $v, true, false );
				if ( $flat ) { $bits[] = $flat; }
			}
		}
		// Validated selections store personalisation as entry rows
		// ({key,label,value,display,fee}) with display already resolved:
		// select keys to option labels, uploads to file names. A checkbox's
		// display is just "Yes", so its field label identifies it instead.
		foreach ( (array) ( $sel['addons'] ?? array() ) as $a ) {
			if ( ! is_array( $a ) ) { continue; }
			$display = trim( (string) ( $a['display'] ?? '' ) );
			if ( '' === $display ) { continue; }
			if ( '1' === (string) ( $a['value'] ?? '' ) && __( 'Yes', 'bundle-boss' ) === $display ) {
				$display = trim( (string) ( $a['label'] ?? '' ) ) ?: $display;
			}
			$bits[] = $display;
		}
	}

	$out = implode( ' · ', array_values( array_unique( array_filter( $bits ) ) ) );
	if ( function_exists( 'mb_substr' ) && mb_strlen( $out ) > 64 ) {
		$out = mb_substr( $out, 0, 61 ) . '...';
	}
	return $out;
}

function bundle_boss_bundle_cart_state( int $bundle_id ): array {
	$count    = 0;
	$subtotal = 0.0;
	$full     = 0.0; // the same boxes at full component price — powers "You save"
	$mark     = false; // whether $full counts the items' own markdowns (regular prices shown)
	$lines    = array();

	$bundle = wc_get_product( $bundle_id );
	$thumb  = ( $bundle && $bundle->get_image_id() )
		? (string) wp_get_attachment_image_url( $bundle->get_image_id(), bundle_boss_card_image_size() )
		: '';

	if ( WC()->cart ) {
		// line_subtotal is only populated once totals are calculated, and
		// add_to_cart() doesn't do that itself — so recalc first (this also
		// runs our tier price filter, so the subtotal reflects the tier).
		WC()->cart->calculate_totals();

		// Every figure below has to land in the SAME tax basis, and in the one
		// the shop displays — the tray sits directly under the bundle's own
		// price, and the browser subtracts these two for "You save".
		// line_subtotal is always ex-tax, while the raw component prices follow
		// the store's "enter prices inclusive of tax" setting. On a tax-
		// inclusive store the two therefore disagreed by exactly the VAT, and
		// subtracting them left the VAT sitting in the saving. See
		// TrayTaxBasisTest.
		$show_incl = 'incl' === get_option( 'woocommerce_tax_display_shop' );

		foreach ( WC()->cart->get_cart() as $ckey => $item ) {
			// A line that is not a bundle carries no bundle_id, which read as 0
			// and matched a request for bundle 0: an ordinary product was
			// summed as a bundle (and warned about its missing bundle data).
			if ( empty( $item['bundle_boss'] ) || (int) ( $item['bundle_boss']['bundle_id'] ?? 0 ) !== $bundle_id ) {
				continue;
			}
			$line_qty = max( 1, (int) ( $item['quantity'] ?? 1 ) );
			// WooCommerce has already worked this line's tax out against the
			// real rates, so taking its figure keeps the tray penny-identical
			// to the cart instead of re-deriving the tax here.
			$line_sub = (float) ( $item['line_subtotal'] ?? 0 )
				+ ( $show_incl ? (float) ( $item['line_subtotal_tax'] ?? 0 ) : 0.0 );
			$count    += $line_qty;
			$subtotal += $line_sub;

			// Full price = the components at 0% discount, matching what the
			// building state shows as "was" — so the saving reads the same
			// before and after adding. Converted to the display basis for the
			// same reason as the subtotal above: these two get subtracted.
			if ( function_exists( 'bundle_boss_calc_selections_price' ) ) {
				// calc_selections_price fires bundle_boss_cart_item_price, the
				// additive fee seam, so this sum already carries the add-on fees
				// exactly as the subtotal beside it does. Adding those again
				// counts them twice and invents a saving out of a fee, which
				// MoneyMatrixTest's "a fee never creates a saving" catches at
				// once. The bundle-level charges (gift wrap, a whole-order
				// personalisation fee, option bumps on top) never pass through
				// it, while the subtotal carries them, so they join here: left
				// out, £5 of gift wrap turned a £6 saving into "You save £1.00".
				//
				// A one-off a fixed price includes (an artwork setup) is never
				// charged, so neither sum carries it, yet it is part of what the
				// kit is worth bought separately: it joins the full price only,
				// or the saving undersells the bundle by the setup.
				//
				// A bundle that shows regular prices measures its saving from
				// them, as the page and the basket do (N11).
				$raw_mark = 0.0;
				foreach ( (array) ( $item['bundle_boss']['selections'] ?? array() ) as $bb_sel ) {
					$raw_mark += bundle_boss_selection_markdown( (array) $bb_sel, $bundle, 'edit' ) * max( 1, (int) ( $bb_sel['qty'] ?? 1 ) );
				}
				$mark = $mark || $raw_mark > 0;
				// The saving is the basket's own "You save" for this line, taken
				// from the rows the basket and the order print, so the tray can
				// never say a different figure. Rebuilt here from the component
				// sum, it left a box sold by the pack out of the full price (no
				// saving at all on a box bundle at 10% off) and read £2.00 where
				// the basket said £26.00 on a free gift box. No row, no saving.
				$bb_line_save = 0.0;
				foreach ( (array) bundle_boss_cart_item_data( array(), $item ) as $bb_row ) {
					if ( isset( $bb_row['bb_amount'] ) ) {
						$bb_line_save = (float) $bb_row['bb_amount'];
					}
				}
				$full += $line_sub + $bb_line_save;
			}

			$summary = bundle_boss_summarise_selections( (array) ( $item['bundle_boss']['selections'] ?? array() ) );
			$lines[] = array(
				'key'        => (string) $ckey,
				'qty'        => $line_qty,
				'count'      => $summary['count'],
				'names'      => array_slice( $summary['names'], 0, 3 ),
				'detail'     => bundle_boss_line_detail( (array) ( $item['bundle_boss']['selections'] ?? array() ) ),
				'price'      => $line_sub,
				'thumb'      => $thumb,
				'edit_url'   => add_query_arg( array( 'bb_edit_key' => $ckey ), get_permalink( $bundle_id ) ),
			);
		}
	}

	$tier = array(
		'current_pct' => 0.0,
		'next'        => null,
		'percent'     => 0,
	);
	if ( $bundle && $bundle->is_type( 'bundle' ) ) {
		$current             = $bundle->get_tier_discount( $count );
		$tier['current_pct'] = ( null !== $current ) ? (float) $current : 0.0;

		$next = $bundle->get_next_tier( $count );
		if ( $next ) {
			$min_qty         = (int) $next['min_qty'];
			$tier['next']    = array(
				'needed' => max( 0, $min_qty - $count ),
				'pct'    => (float) $next['discount_pct'],
			);
			$tier['percent'] = $min_qty > 0 ? min( 100, (int) round( $count / $min_qty * 100 ) ) : 0;
		} elseif ( $tier['current_pct'] > 0 ) {
			$tier['percent'] = 100; // Top tier reached — bar full.
		}
	}

	// Money leaves here as numbers, never as a formatted string. wc_price() is
	// filterable, and a price plugin may legitimately answer with more than one
	// figure -- a VAT toggle returns both bases and lets its own CSS show one.
	// Flattening that to text threw away the markup the CSS needed and welded
	// the figures together, so every row of a real shop's tray read
	// "£115.00£138.00". The tray formats once, on the client, from WooCommerce's
	// own currency settings (see formatPrice in js/bundle.js), which is also
	// what it already did for "You save" -- so this is one formatter for the
	// panel rather than two that can disagree.
	return array(
		'count'    => $count,
		'subtotal' => $subtotal,
		'full'     => $full,
		// The tray says a bare "You save" then: the markdowns are saved bought separately too.
		'mark'     => $mark,
		'tier'     => $tier,
		'lines'    => $lines,
	);
}

/**
 * Whether anything a shopper can do changes what one of this bundle costs.
 *
 * "From £22.99" promises a range. A set of a mug and a bauble, one of each,
 * with nothing to pick, has none: every shopper pays £22.99, so its shop card
 * and its page say "£22.99", the way a plain product's do (found building a
 * real gift shop, 9 Nov 2026). The price can move when a slot is picked from,
 * an item is optional or has a quantity range, an item has sizes or colours
 * (a variable product, or a simple product with its own options), an extra or
 * question charges (a fee on the field, or on any of its options), gift wrap
 * costs, or buying more is cheaper per bundle. A question that charges
 * nothing (one photo for the whole set, a gift note) leaves the price where it
 * is. Read off the stored bundle, like bundle_boss_bundle_is_configurable(),
 * so the free build and Pro give the same answer; a module with its own way
 * of moving the price answers through the filter.
 *
 * @param WC_Product $product The bundle.
 */
function bundle_boss_bundle_price_can_change( $product ): bool {
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'bundle' ) ) {
		return true;
	}
	$items  = (array) $product->get_bundle_items();
	$change = ! $items || bundle_boss_has_choice_items( $items );

	$charges = static function ( $defs ): bool {
		foreach ( (array) $defs as $def ) {
			if ( ! is_array( $def ) ) {
				continue;
			}
			if ( 0.0 !== (float) ( $def['fee'] ?? 0 ) ) {
				return true;
			}
			foreach ( (array) ( $def['options'] ?? array() ) as $opt ) {
				if ( is_array( $opt ) && 0.0 !== (float) ( $opt['fee'] ?? 0 ) ) {
					return true;
				}
			}
		}
		return false;
	};

	foreach ( $items as $item ) {
		if ( $change ) {
			break;
		}
		if ( ! is_array( $item ) ) {
			continue;
		}
		$min = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
		$max = (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 1 );
		if ( ! empty( $item['optional'] ) || 0 === $max || $max > $min || $charges( $item['addons'] ?? array() ) ) {
			$change = true;
			break;
		}
		$item_product = wc_get_product( bundle_boss_localize_product_id( (int) ( $item['product_id'] ?? 0 ) ) );
		if ( ! $item_product || $item_product->is_type( 'variable' )
			|| bundle_boss_unit_choices( $item_product, bundle_boss_unit_choice_context( $item, $item_product ) ) ) {
			$change = true;
		}
	}

	if ( ! $change && 'yes' === $product->get_meta( '_bundle_gift_enabled' ) && (float) $product->get_meta( '_bundle_gift_wrap_fee' ) > 0 ) {
		$change = true;
	}
	if ( ! $change && $charges( $product->get_meta( '_bundle_order_addons' ) ) ) {
		$change = true;
	}
	if ( ! $change && method_exists( $product, 'get_active_price_tiers' ) && $product->get_active_price_tiers() ) {
		$change = true;
	}

	/**
	 * Filter whether a bundle's price can change with the shopper's choices.
	 * False prints its price plain, without "From".
	 *
	 * @param bool       $change  Whether anything the shopper does moves the price.
	 * @param WC_Product $product The bundle.
	 */
	return (bool) apply_filters( 'bundle_boss_bundle_price_can_change', $change, $product );
}

/**
 * Whether a bundle gives the shopper any choice to make — choice/box slots,
 * optional items, quantity ranges, variable products, personalisation fields
 * or gift options. A NON-configurable ("fixed") bundle produces an identical
 * box every time, so identical adds merge into one basket line and the order
 * tray offers a quantity on that line rather than edit / build-a-new (there
 * is nothing to edit and nothing different to build).
 */
function bundle_boss_bundle_is_configurable( $product ): bool {
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'bundle' ) ) {
		return false;
	}

	$configurable = false;
	$items        = (array) $product->get_bundle_items();

	if ( function_exists( 'bundle_boss_has_choice_items' ) && bundle_boss_has_choice_items( $items ) ) {
		$configurable = true;
	}

	if ( ! $configurable ) {
		foreach ( $items as $item ) {
			$min = (int) ( $item['min_quantity'] ?? $item['quantity'] ?? 1 );
			$max = (int) ( $item['max_quantity'] ?? $item['quantity'] ?? 1 );
			if ( ! empty( $item['optional'] ) || 0 === $max || $max > $min ) {
				$configurable = true;
				break;
			}
			// Personalisation: boxes differ by what's typed. Read the addons
			// straight off the stored item so the answer is IDENTICAL in every
			// context (storefront, AJAX, CLI, cron) — routing this through the
			// Pro helper made the verdict depend on which files were loaded,
			// and a context that misread "configurable" as "fixed" suppressed
			// edit links and invited fixed-style merging.
			if ( ! empty( $item['addons'] ) && is_array( $item['addons'] ) ) {
				$configurable = true;
				break;
			}
			$item_product = wc_get_product( bundle_boss_localize_product_id( (int) ( $item['product_id'] ?? 0 ) ) );
			if ( $item_product && $item_product->is_type( 'variable' ) ) {
				$configurable = true;
				break;
			}
			// An ANSWERED simple is configurable too — two boxes differ by the
			// colour/size picked per unit, exactly as a variable item does.
			// Without this the cart merges different picks into one line and
			// suppresses the edit link (mirrors #169).
			if ( $item_product && bundle_boss_unit_choices( $item_product, bundle_boss_unit_choice_context( $item, $item_product ) ) ) {
				$configurable = true;
				break;
			}
		}
	}

	// Gift options are per-box choices too (message, wrap).
	if ( ! $configurable && 'yes' === $product->get_meta( '_bundle_gift_enabled' ) ) {
		$configurable = true;
	}

	// Whole-order personalisation is personalisation: two orders of the same
	// bundle differ by the logo uploaded against them, exactly as item-level
	// add-ons differ by the name typed on them. Read off the stored meta for
	// the same reason as the item addons above — the verdict must not depend on
	// which files a context happens to load.
	// Calling this "fixed" did real damage: identical adds merged into one
	// quantity-N line, which charged a once-only fee once per unit, and the
	// merged line got no edit link, so nobody could correct a wrong logo.
	if ( ! $configurable ) {
		$order_addons = $product->get_meta( '_bundle_order_addons' );
		if ( ! empty( $order_addons ) && is_array( $order_addons ) ) {
			$configurable = true;
		}
	}

	return (bool) apply_filters( 'bundle_boss_bundle_is_configurable', $configurable, $product );
}

/**
 * The shopper-facing noun for a bundle ("box", "bundle", "kit", "hamper"…),
 * so the order tray copy fits the shop. Merchant setting first (singular +
 * plural); otherwise auto: "box" for build-a-box/box-mode bundles, "bundle"
 * for everything else. Filterable via 'bundle_boss_noun'.
 *
 * @param WC_Product|null $product The bundle, for the auto default.
 * @param bool            $plural  Return the plural form.
 */
function bundle_boss_bundle_noun( $product = null, bool $plural = false ): string {
	$sing = trim( (string) get_option( 'bundle_boss_noun_singular', '' ) );
	$plur = trim( (string) get_option( 'bundle_boss_noun_plural', '' ) );

	if ( '' === $sing ) {
		$is_box = false;
		if ( $product instanceof WC_Product && $product->is_type( 'bundle' ) && function_exists( 'bundle_boss_item_is_box' ) ) {
			foreach ( (array) $product->get_bundle_items() as $it ) {
				if ( bundle_boss_item_is_box( $it ) ) {
					$is_box = true;
					break;
				}
			}
		}
		$sing = $is_box ? _x( 'box', 'bundle noun, singular', 'bundle-boss' ) : _x( 'bundle', 'bundle noun, singular', 'bundle-boss' );
		$plur = $is_box ? _x( 'boxes', 'bundle noun, plural', 'bundle-boss' ) : _x( 'bundles', 'bundle noun, plural', 'bundle-boss' );
	} elseif ( '' === $plur ) {
		$plur = $sing . 's';
	}

	return (string) apply_filters( 'bundle_boss_noun', $plural ? $plur : $sing, $plural, $product );
}

/**
 * One more line for the tray's "added to your cart", when the add says more
 * than itself. A bundle page adds through its own request, so WooCommerce's
 * added notice (and every clause other code puts on it) never runs there;
 * this is that clause's way onto the page. Empty for an ordinary add.
 *
 * @param int $bundle_id The bundle just added.
 * @param int $qty       How many were added.
 */
function bundle_boss_added_note( int $bundle_id, int $qty ): string {
	/**
	 * A line under the bundle page's "added to your cart". Pro: "You've
	 * qualified for a free gift: choose your gift." on the add that reached one.
	 *
	 * @param string $note      '' by default. A link and a span may be used.
	 * @param int    $bundle_id The bundle just added.
	 * @param int    $qty       How many were added.
	 */
	$note = (string) apply_filters( 'bundle_boss_added_note', '', $bundle_id, $qty );
	return wp_kses(
		$note,
		array(
			'a'    => array( 'href' => true ),
			'span' => array( 'class' => true ),
		)
	);
}

/**
 * A bundle's cart line data, from its validated selections: the one shape
 * every way into the cart builds (its own page, and a shop card's add of a
 * bundle with nothing to choose), so two adds of the same set are one line.
 *
 * @param WC_Product $product   The bundle.
 * @param array      $validated bundle_boss_validate_selections() output.
 */
function bundle_boss_cart_line_data( WC_Product $product, array $validated ): array {
	return array(
		'bundle_id'   => $product->get_id(),
		'bundle_name' => $product->get_name(),
		'discount'    => method_exists( $product, 'get_bundle_discount' ) ? $product->get_bundle_discount() : 0,
		'selections'  => $validated,
	);
}

function bundle_boss_ajax_add_to_cart() {
	check_ajax_referer( 'bundle_boss_add_to_cart', 'nonce' );

	$bundle_id = absint( wp_unslash( $_POST['bundle_id'] ?? 0 ) );
	$product   = wc_get_product( $bundle_id );

	if ( ! $product || ! $product->is_type( 'bundle' ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid bundle.', 'bundle-boss' ) ) );
	}

	/**
	 * Fires once the request is known to add this bundle and its nonce holds,
	 * before anything in it is validated. Pro reads the answers the customer
	 * gave once for the whole order here.
	 *
	 * @param WC_Product $product The bundle.
	 */
	do_action( 'bundle_boss_add_to_cart_request', $product );

	// Deep-sanitize on receipt (textarea-safe so multi-line add-on values
	// survive); each selection is then re-validated and type-cast in
	// bundle_boss_validate_selections().
	$raw_selections = map_deep( wp_unslash( $_POST['bundle_selections'] ?? array() ), 'sanitize_textarea_field' );
	if ( ! is_array( $raw_selections ) ) {
		wp_send_json_error( array( 'message' => __( 'No selections received.', 'bundle-boss' ) ) );
	}

	// Edit key — needed for cart stock counting so we don't penalise the
	// customer for stock already held by the item they're replacing.
	$edit_key = sanitize_text_field( wp_unslash( $_POST['edit_key'] ?? '' ) );

	$validated = bundle_boss_validate_selections( $product, $raw_selections, $edit_key );
	if ( is_wp_error( $validated ) ) {
		wp_send_json_error( array( 'message' => $validated->get_error_message() ) );
	}

	// ---- Developer hook: allow code to inspect/modify before cart add ----
	do_action( 'bundle_boss_before_add_to_cart', $bundle_id, $validated );

	// ---- Handle edit: remove the old single bundle cart item ----
	if ( $edit_key ) {
		WC()->cart->remove_cart_item( $edit_key );
	}

	// ---- Add the bundle (quantity: buy-more-bundles tier support) ----
	// Only meaningful on tiered bundles (the product page shows the stepper
	// there); clamped so a hand-crafted POST can't add an absurd quantity.
	$bundle_name = $product->get_name();
	$qty         = max( 1, min( 999, absint( wp_unslash( $_POST['bundle_quantity'] ?? 1 ) ) ) );

	$added = WC()->cart->add_to_cart(
		$bundle_id,
		$qty,
		0,
		array(),
		array(
			'bundle_boss' => bundle_boss_cart_line_data( $product, $validated ),
		)
	);

	if ( ! $added ) {
		$notices = wc_get_notices( 'error' );
		$msg     = ! empty( $notices ) ? wp_strip_all_tags( $notices[0]['notice'] ) : __( 'Could not add bundle to cart.', 'bundle-boss' );
		wc_clear_notices();
		wp_send_json_error( array( 'message' => $msg ) );
	}

	// ---- Developer hook: fires after successful cart add ----
	do_action( 'bundle_boss_after_add_to_cart', $added, $bundle_id, $validated );

	// Fixed bundles: sweep any legacy duplicate lines (pre-merge carts have
	// per-line 'unique' ids whose old keys dodge WooCommerce's native merge),
	// so the tray state below never shows two identical rows. May absorb the
	// just-added line into an older one — cart_item_key is only consumed by
	// edit flows, which fixed bundles never enter.
	bundle_boss_consolidate_fixed_lines();

	// Line-level sanity cap: merging sums quantities, which can push a line
	// past the per-request clamp — cap it like every other quantity input.
	foreach ( WC()->cart->get_cart() as $bb_line_key => $bb_line ) {
		if ( (int) ( $bb_line['bundle_boss']['bundle_id'] ?? 0 ) === $bundle_id && (int) ( $bb_line['quantity'] ?? 0 ) > 999 ) {
			WC()->cart->set_quantity( $bb_line_key, 999, true );
		}
	}

	// An edit saved from Ready to add again goes on to the cart, which says
	// so (walk 2, S6).
	if ( $edit_key && function_exists( 'bundle_boss_after_add_ready' ) && bundle_boss_after_add_ready() && function_exists( 'bundle_boss_edit_saved_notice' ) ) {
		bundle_boss_edit_saved_notice( $product, (string) $added, $qty );
	}

	$bb_state = bundle_boss_bundle_cart_state( $bundle_id );

	wp_send_json_success(
		array(
			'cart_url'      => wc_get_cart_url(),
			'cart_count'    => WC()->cart->get_cart_contents_count(),
			// "1 bundle in your cart" (Ready to add again): this bundle's
			// count across its lines, in the shop's word, plural by locale.
			'count_line'    => function_exists( 'bundle_boss_in_cart_line' ) ? bundle_boss_in_cart_line( (int) ( $bb_state['count'] ?? 0 ), $product ) : '',
			// Pro: the free gift this add reached, said under the tick line.
			'note'          => bundle_boss_added_note( $bundle_id, $qty ),
			// The new line's key — edit mode swaps its stale key for this one
			// so a repeated Update replaces again instead of adding.
			'cart_item_key' => $added,
			'added_qty'     => $qty,
			// "Order so far" state for the product-page panel: running count,
			// subtotal and tier progress for this bundle.
			'bundle'        => $bb_state,
			/* translators: %s: bundle name */
			'message'       => sprintf( __( '"%s" has been added to your cart.', 'bundle-boss' ), $bundle_name ),
		) + bundle_boss_cart_fragments_payload()
	);
}

/**
 * Remove a box, or change its quantity, from the product-page order tray, then
 * return the refreshed cart state so the tray re-renders. Only ever touches a
 * bundle_boss line of the given bundle, verified by cart key.
 */
function bundle_boss_ajax_update_line() {
	check_ajax_referer( 'bundle_boss_add_to_cart', 'nonce' );

	$bundle_id = absint( wp_unslash( $_POST['bundle_id'] ?? 0 ) );
	$key       = sanitize_text_field( wp_unslash( $_POST['cart_key'] ?? '' ) );
	$op        = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
	$qty       = max( 0, min( 999, absint( wp_unslash( $_POST['qty'] ?? 0 ) ) ) );

	if ( ! WC()->cart || '' === $key ) {
		wp_send_json_error( array( 'message' => __( 'Could not update your cart.', 'bundle-boss' ) ) );
	}

	$item = WC()->cart->get_cart_item( $key );
	// Guard: only ever act on a bundle_boss line of THIS bundle. If the line is
	// already gone (removed in another tab), just re-sync instead of erroring.
	// Fragments too: the mini-cart on THIS page is as stale as the tray was.
	if ( ! $item || (int) ( $item['bundle_boss']['bundle_id'] ?? 0 ) !== $bundle_id ) {
		wp_send_json_success(
			array( 'bundle' => bundle_boss_bundle_cart_state( $bundle_id ) ) + bundle_boss_cart_fragments_payload()
		);
	}

	if ( 'remove' === $op || 0 === $qty ) {
		WC()->cart->remove_cart_item( $key );
	} else {
		$old_qty = max( 1, (int) ( $item['quantity'] ?? 1 ) );

		// Raising the quantity must respect component stock, exactly like
		// adding does. Apply, re-check the shared shortage source of truth,
		// and roll back with the message rather than letting the tray promise
		// boxes the components cannot fill (cart/checkout revalidation would
		// catch it later, but by then the tray has lied to the shopper).
		$before = ( $qty > $old_qty ) ? bundle_boss_cart_component_shortages() : array();
		WC()->cart->set_quantity( $key, $qty, true );
		if ( $qty > $old_qty ) {
			$new_shortages = array_diff( bundle_boss_cart_component_shortages(), $before );
			if ( $new_shortages ) {
				WC()->cart->set_quantity( $key, $old_qty, true );
				wp_send_json_error(
					array(
						'message' => reset( $new_shortages ),
						'bundle'  => bundle_boss_bundle_cart_state( $bundle_id ),
					)
				);
			}
		}
	}

	wp_send_json_success(
		array( 'bundle' => bundle_boss_bundle_cart_state( $bundle_id ) ) + bundle_boss_cart_fragments_payload()
	);
}

// -----------------------------------------------------------------
// Sale badge opt-out: a promoted bundle can hide the theme's Sale
// flash while keeping the countdown, the struck-through price and the
// on-sale state everywhere else.
// -----------------------------------------------------------------

add_filter( 'woocommerce_sale_flash', 'bundle_boss_maybe_hide_sale_flash', 20, 3 );

function bundle_boss_maybe_hide_sale_flash( $html, $post, $product ) {
	if ( $product instanceof WC_Product
		&& $product->is_type( 'bundle' )
		&& 'yes' === (string) $product->get_meta( '_bundle_hide_sale_badge' ) ) {
		return '';
	}
	return $html;
}

/** The longest note a shop can write under a bundle item. */
const BUNDLE_BOSS_ITEM_NOTE_MAX = 250;

/**
 * A shop's note for a bundle item, as saved: plain text on one line, at most
 * 250 characters. Links and markup are dropped, as the shopper sees it as text.
 */
function bundle_boss_item_note_clean( $raw ): string {
	$note = trim( sanitize_text_field( (string) $raw ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $note, 0, BUNDLE_BOSS_ITEM_NOTE_MAX ) : substr( $note, 0, BUNDLE_BOSS_ITEM_NOTE_MAX );
}

/**
 * The note to show under a bundle item, or '' for none.
 *
 * @param array $item A saved bundle item.
 */
function bundle_boss_item_note_html( string $note, int $item_index ): string {
	return '<p class="bb-item-note" id="' . esc_attr( 'bb-item-note-' . $item_index ) . '"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5"/><path d="M9 18h6"/><path d="M10 22h4"/></svg><span>' . esc_html( $note ) . '</span></p>';
}

function bundle_boss_item_note( array $item ): string {
	/**
	 * The note shown above a bundle item's quantity.
	 *
	 * @param string $note The shop's note, or ''.
	 * @param array  $item The bundle item.
	 */
	return (string) apply_filters( 'bundle_boss_item_note', bundle_boss_item_note_clean( $item['note'] ?? '' ), $item );
}
