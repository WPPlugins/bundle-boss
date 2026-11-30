<?php
defined( 'ABSPATH' ) || exit;

// -----------------------------------------------------------------
// Attribute term swatch colours.
//
// Adds an optional "Swatch colour" field to every product attribute
// term (add/edit screens + list column). When a term has a colour,
// the bundle configurator renders a circular swatch instead of a
// text chip. Terms without a colour fall back to text chips.
// Stored as term meta: bundle_boss_swatch_colour (hex string).
//
// BundleBoss's own copy, lifted from the retired shared options engine
// (shared/options-engine/swatches.php). BundleBoss OWNS the admin field now;
// AddOnBoss's copy stands down when BundleBoss is active. The function_exists
// guards are a coexistence courtesy for a dev machine that still loads an old
// engine-shipping AddOnBoss (whose engine copy declares these same names
// unguarded at plugins_loaded priority 5, before this file loads at priority
// 20) - they are not an invitation to load this file twice. The hook
// registrations reference the functions by name, so WordPress deduplicates
// them if both copies register.
// -----------------------------------------------------------------

add_action( 'admin_init', 'bundle_boss_register_swatch_fields' );

/**
 * The colour to draw for an attribute term: the shop's own BundleBoss swatch,
 * else the colour a swatch plugin already holds for the same term.
 *
 * A shop that already paints its colours with a swatch plugin should not have
 * to type every colour a second time for its bundles: on a live shop, Fuschia
 * was a pink dot on the product page and a word inside the bundle, because the
 * colour sat in the swatch plugin's own term meta. Read, never written, and
 * only a valid hex is taken. In the order tried:
 *   - the product's own colours in Variation Swatches for WooCommerce
 *     (CartFlows), set on the product rather than on the colour: the same shop
 *     paints its colours there, so every dot in its bundles was a guess from
 *     the name and Fuschia (its spelling) was a word again;
 *   - cfvsw_color: the same plugin's colour on the term;
 *   - product_attribute_color: Variation Swatches for WooCommerce (GetWooPlugins)
 *     and the plugins that share its key;
 *   - color: WooCommerce's own term colour;
 *   - a picture the swatch plugins hold for the term (cfvsw_image,
 *     product_attribute_image), drawn in the round swatch.
 * A product that sets its own swatches for the attribute in CartFlows has the
 * last word, as on its own page: its colour or picture, or nothing.
 *
 * @param int    $term_id    Attribute term id.
 * @param int    $product_id The product the colour is drawn for (0: the term alone).
 * @param string $taxonomy   The term's attribute taxonomy, e.g. pa_colour.
 * @return string A CSS background (a hex colour, or a picture), or '' when no plugin holds one.
 */
function bundle_boss_term_swatch_colour( int $term_id, int $product_id = 0, string $taxonomy = '' ): string {
	$own = (string) get_term_meta( $term_id, 'bundle_boss_swatch_colour', true );
	if ( '' !== $own ) {
		return $own;
	}
	if ( $product_id && '' !== $taxonomy && '' !== bundle_boss_cfvsw_product_type( $product_id, 'cfvsw_product_attr_' . $taxonomy ) ) {
		return bundle_boss_cfvsw_product_colour( $product_id, 'cfvsw_product_attr_' . $taxonomy, (string) $term_id );
	}
	foreach ( array( 'cfvsw_color', 'product_attribute_color', 'color' ) as $key ) {
		$hex = sanitize_hex_color( (string) get_term_meta( $term_id, $key, true ) );
		if ( $hex ) {
			return $hex;
		}
	}
	foreach ( array( 'cfvsw_image', 'product_attribute_image' ) as $key ) {
		$picture = bundle_boss_swatch_picture( (int) get_term_meta( $term_id, $key, true ) );
		if ( '' !== $picture ) {
			return $picture;
		}
	}
	// Last, and only for a shop that asked: what the plugins below hold.
	return bundle_boss_more_swatch_plugins_on() ? bundle_boss_more_swatch_plugins_colour( $term_id, $product_id, $taxonomy ) : '';
}

/**
 * Whether the shop reads colours from the swatch plugins added in 6.11.1
 * (Tools > Appearance, "Colours from your swatch plugin"). Off unless the
 * shop turns it on: a shop running one of them has its bundles drawn in words
 * today, and an update must not redraw them unasked.
 *
 * @return bool
 */
function bundle_boss_more_swatch_plugins_on(): bool {
	return 'yes' === get_option( 'bundle_boss_swatch_plugin_colours', '' );
}

/**
 * The colour or picture Qode Variation Swatches or VillaTheme's Variation
 * Swatches holds for a term, drawn as that plugin draws it on the product
 * page. Read, never written; nothing is guessed from a name (VillaTheme
 * paints an empty colour from its name, BundleBoss says the name instead).
 *
 * @param int    $term_id    Attribute term id.
 * @param int    $product_id The product the colour is drawn for (0: the term alone).
 * @param string $taxonomy   The term's attribute taxonomy ('' to read it from the term).
 * @return string A CSS background (a colour, a two-tone, or a picture), or ''.
 */
function bundle_boss_more_swatch_plugins_colour( int $term_id, int $product_id = 0, string $taxonomy = '' ): string {
	if ( '' === $taxonomy ) {
		$term     = get_term( $term_id );
		$taxonomy = $term instanceof WP_Term ? (string) $term->taxonomy : '';
	}
	if ( 0 !== strpos( $taxonomy, 'pa_' ) ) {
		return '';
	}
	$swatch = bundle_boss_qode_swatch( $term_id, $taxonomy );
	return '' !== $swatch ? $swatch : bundle_boss_villatheme_swatch( $term_id, $product_id, $taxonomy );
}

/**
 * A shop attribute's type, as the swatch plugins set it on WooCommerce's
 * attribute (select, color, image, label, button...).
 *
 * @param string $taxonomy e.g. pa_shade.
 * @return string
 */
function bundle_boss_attribute_swatch_type( string $taxonomy ): string {
	if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
		return '';
	}
	foreach ( wc_get_attribute_taxonomies() as $tax ) {
		if ( wc_attribute_taxonomy_name( $tax->attribute_name ) === $taxonomy ) {
			return (string) $tax->attribute_type;
		}
	}
	return '';
}

/**
 * A colour as a swatch plugin stores it, made safe for a CSS background: a
 * hex, or rgb()/rgba() (Qode's picker has an alpha slider). '' otherwise.
 *
 * @param mixed $value The stored colour.
 * @return string
 */
function bundle_boss_swatch_plugin_css_colour( $value ): string {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	if ( preg_match( '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $value ) ) {
		return $value;
	}
	if ( preg_match( '/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(?:,\s*(?:0|1|0?\.\d+)\s*)?\)$/', $value ) ) {
		return $value;
	}
	return '';
}

/**
 * Qode Variation Swatches for WooCommerce: the attribute's type names the
 * term meta its page reads, qode_variation_swatches_for_woocommerce_<type>,
 * a colour for "color", a picture (attachment id) for "image". Any other type
 * draws no swatch there, so none here. A translated term (WPML) reads the
 * original's, as Qode does.
 *
 * @param int    $term_id  Attribute term id.
 * @param string $taxonomy The attribute taxonomy.
 * @return string
 */
function bundle_boss_qode_swatch( int $term_id, string $taxonomy ): string {
	$type = bundle_boss_attribute_swatch_type( $taxonomy );
	if ( 'color' !== $type && 'image' !== $type ) {
		return '';
	}
	$key   = 'qode_variation_swatches_for_woocommerce_' . $type;
	$value = get_term_meta( $term_id, $key, true );
	if ( '' === $value || null === $value ) {
		$original = (int) apply_filters( 'wpml_object_id', $term_id, $taxonomy, true, apply_filters( 'wpml_default_language', null ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop filters.
		$value    = $original && $original !== $term_id ? get_term_meta( $original, $key, true ) : $value;
	}
	if ( 'image' === $type ) {
		return bundle_boss_swatch_picture( (int) $value );
	}
	return bundle_boss_swatch_plugin_css_colour( $value );
}

/**
 * VillaTheme's Variation Swatches for WooCommerce
 * (product-variations-swatches-for-woocommerce). A product may set its own
 * type and colours for an attribute (post meta
 * _vi_woo_product_variation_swatches_product_attribute, an array or JSON:
 * attribute_type, attribute_colors, attribute_img_ids, keyed by the attribute
 * then the term id); else the attribute's type with the term's own
 * vi_wpvs_terms_params ( 'color' => [ colours ], 'img_id' => id ). A "color"
 * draws its one colour, or its first two as the house two-tone; an "image"
 * its picture; any other type no swatch.
 *
 * @param int    $term_id    Attribute term id.
 * @param int    $product_id The product (or variation) the colour is drawn for, 0 for none.
 * @param string $taxonomy   The attribute taxonomy.
 * @return string
 */
function bundle_boss_villatheme_swatch( int $term_id, int $product_id, string $taxonomy ): string {
	$term_meta = get_term_meta( $term_id, 'vi_wpvs_terms_params', true );
	$term_meta = is_array( $term_meta ) ? $term_meta : array();
	$colours   = $term_meta['color'] ?? array();
	$image     = $term_meta['img_id'] ?? 0;
	$type      = '';
	if ( $product_id ) {
		$parent  = (int) wp_get_post_parent_id( $product_id );
		$product = get_post_meta( $parent ? $parent : $product_id, '_vi_woo_product_variation_swatches_product_attribute', true );
		$product = is_string( $product ) ? json_decode( $product, true ) : $product;
		if ( is_array( $product ) && ! empty( $product['attribute_type'][ $taxonomy ] ) ) {
			$type    = (string) $product['attribute_type'][ $taxonomy ];
			$colours = $product['attribute_colors'][ $taxonomy ][ $term_id ] ?? $colours;
			$image   = $product['attribute_img_ids'][ $taxonomy ][ $term_id ] ?? $image;
		}
	}
	if ( '' === $type ) {
		$type = bundle_boss_attribute_swatch_type( $taxonomy );
	}
	if ( 'image' === $type ) {
		return bundle_boss_swatch_picture( (int) $image );
	}
	if ( 'color' !== $type ) {
		return '';
	}
	$colours = array_values( array_filter( array_map( 'bundle_boss_swatch_plugin_css_colour', (array) $colours ) ) );
	if ( ! $colours ) {
		return '';
	}
	return bundle_boss_swatch_css(
		array(
			'swatch'  => $colours[0],
			'swatch2' => $colours[1] ?? '',
		)
	);
}

/**
 * A picture as a swatch's CSS background: the photo filling the round
 * swatch, as the swatch plugins draw a picture swatch. '' for no picture.
 *
 * @param int $attachment_id The picture.
 * @return string
 */
function bundle_boss_swatch_picture( int $attachment_id ): string {
	// The whole picture (never a cropped size), filling the swatch by cover.
	$url = $attachment_id > 0 ? (string) wp_get_attachment_image_url( $attachment_id, 'medium' ) : '';
	// esc_url_raw() keeps no double quote, so nothing leaves the url("").
	$url = esc_url_raw( $url );
	return '' !== $url ? 'url("' . $url . '") center / cover no-repeat' : '';
}

/**
 * The swatch type a product declares for one attribute in Variation Swatches
 * for WooCommerce (CartFlows): color, image or label, '' for none. A product
 * that declares one has said how its choices look, so no colour is guessed
 * from their names.
 *
 * @param int    $product_id Product (or variation) id.
 * @param string $meta_key   cfvsw_product_attr_<taxonomy or attribute slug>.
 * @return string
 */
function bundle_boss_cfvsw_product_type( int $product_id, string $meta_key ): string {
	$parent = (int) wp_get_post_parent_id( $product_id );
	$meta   = get_post_meta( $parent ? $parent : $product_id, $meta_key, true );
	return is_array( $meta ) ? sanitize_key( (string) ( $meta['type'] ?? '' ) ) : '';
}

/**
 * The swatch Variation Swatches for WooCommerce (CartFlows) holds for one
 * option on one product, set on the product's own Swatches settings. Its post
 * meta per attribute: array( 'type' => 'color', <key> => array( 'color' => hex ) ),
 * or 'image' with array( 'image' => attachment id ), keyed by the term id for
 * a shop attribute and by the option's slug for one typed on the product. A
 * variation reads its parent's. A label type draws no swatch.
 *
 * @param int    $product_id Product (or variation) id.
 * @param string $meta_key   cfvsw_product_attr_<taxonomy or attribute slug>.
 * @param string $key        Term id, or the option's slug.
 * @return string A hex colour, or a picture (bundle_boss_swatch_picture()), or ''.
 */
function bundle_boss_cfvsw_product_colour( int $product_id, string $meta_key, string $key ): string {
	$parent = (int) wp_get_post_parent_id( $product_id );
	$meta   = get_post_meta( $parent ? $parent : $product_id, $meta_key, true );
	$type   = is_array( $meta ) ? (string) ( $meta['type'] ?? '' ) : '';
	if ( 'image' === $type ) {
		return bundle_boss_swatch_picture( (int) ( $meta[ $key ]['image'] ?? 0 ) );
	}
	if ( 'color' !== $type || empty( $meta[ $key ]['color'] ) ) {
		return '';
	}
	return (string) sanitize_hex_color( (string) $meta[ $key ]['color'] );
}

/**
 * The colour a swatch plugin holds for an option typed on the product itself
 * (a Colour attribute that is not one of the shop's attributes), or ''.
 *
 * @param int    $product_id Product (or variation) id.
 * @param string $attribute  The attribute's name, e.g. "Colour".
 * @param string $option     The option, e.g. "Navy Blue".
 * @return string Hex colour, or ''.
 */
function bundle_boss_local_swatch_colour( int $product_id, string $attribute, string $option ): string {
	if ( ! $product_id || '' === trim( $attribute ) || '' === trim( $option ) ) {
		return '';
	}
	return bundle_boss_cfvsw_product_colour( $product_id, 'cfvsw_product_attr_' . bundle_boss_cfvsw_slug( $attribute ), bundle_boss_cfvsw_slug( $option ) );
}

/** The CartFlows plugin's own slug: punctuation dropped, spaces to single dashes, lower case. */
function bundle_boss_cfvsw_slug( string $s ): string {
	return (string) preg_replace( '/-+/', '-', str_replace( ' ', '-', strtolower( trim( (string) preg_replace( '/[^\w\s]+/u', '', $s ) ) ) ) );
}

/**
 * Whether a product declares how one attribute's choices look in CartFlows
 * (colour, picture or label): then nothing is guessed from their names.
 *
 * @param int    $product_id Product (or variation) id.
 * @param string $attribute  The attribute: a taxonomy (pa_colour) or the name typed on the product.
 * @return bool
 */
function bundle_boss_swatch_type_declared( int $product_id, string $attribute ): bool {
	if ( ! $product_id || '' === trim( $attribute ) ) {
		return false;
	}
	$key = taxonomy_exists( $attribute ) ? $attribute : bundle_boss_cfvsw_slug( $attribute );
	return '' !== bundle_boss_cfvsw_product_type( $product_id, 'cfvsw_product_attr_' . $key );
}

if ( ! function_exists( 'bundle_boss_register_swatch_fields' ) ) {
	function bundle_boss_register_swatch_fields() {
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return;
		}
		foreach ( wc_get_attribute_taxonomies() as $tax ) {
			$taxonomy = wc_attribute_taxonomy_name( $tax->attribute_name );
			add_action( "{$taxonomy}_add_form_fields", 'bundle_boss_swatch_add_field' );
			add_action( "{$taxonomy}_edit_form_fields", 'bundle_boss_swatch_edit_field', 10, 2 );
			add_action( "created_{$taxonomy}", 'bundle_boss_save_swatch_field' );
			add_action( "edited_{$taxonomy}", 'bundle_boss_save_swatch_field' );
			add_filter( "manage_edit-{$taxonomy}_columns", 'bundle_boss_swatch_column' );
			add_filter( "manage_{$taxonomy}_custom_column", 'bundle_boss_swatch_column_content', 10, 3 );
		}
	}
}

// ── Add-term screen field ─────────────────────────────────────────

if ( ! function_exists( 'bundle_boss_swatch_add_field' ) ) {
	function bundle_boss_swatch_add_field() {
		?>
		<div class="form-field bb-swatch-field">
			<label for="bundle_boss_swatch_colour"><?php esc_html_e( 'Swatch colour', 'bundle-boss' ); ?></label>
			<input type="text" name="bundle_boss_swatch_colour" id="bundle_boss_swatch_colour" value=""
					class="bb-swatch-colour-input" data-default-color="">
			<p class="description">
				<?php esc_html_e( 'Optional. When set, BundleBoss shows a colour swatch instead of a text label for this option.', 'bundle-boss' ); ?>
			</p>
		</div>
		<?php
	}
}

// ── Edit-term screen field ────────────────────────────────────────

if ( ! function_exists( 'bundle_boss_swatch_edit_field' ) ) {
	function bundle_boss_swatch_edit_field( $term, $taxonomy ) {
		$colour = get_term_meta( $term->term_id, 'bundle_boss_swatch_colour', true );
		?>
		<tr class="form-field bb-swatch-field">
			<th scope="row"><label for="bundle_boss_swatch_colour"><?php esc_html_e( 'Swatch colour', 'bundle-boss' ); ?></label></th>
			<td>
				<input type="text" name="bundle_boss_swatch_colour" id="bundle_boss_swatch_colour"
						value="<?php echo esc_attr( $colour ); ?>"
						class="bb-swatch-colour-input" data-default-color="">
				<p class="description">
					<?php esc_html_e( 'Optional. When set, BundleBoss shows a colour swatch instead of a text label for this option. Clear the field to go back to text.', 'bundle-boss' ); ?>
				</p>
			</td>
		</tr>
		<?php
	}
}

// ── Save ──────────────────────────────────────────────────────────

if ( ! function_exists( 'bundle_boss_save_swatch_field' ) ) {
	function bundle_boss_save_swatch_field( $term_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- WordPress core verifies the term-edit nonce before these hooks fire.
		if ( ! isset( $_POST['bundle_boss_swatch_colour'] ) ) {
			return;
		}
		$colour = sanitize_hex_color( wp_unslash( $_POST['bundle_boss_swatch_colour'] ) );
		if ( $colour ) {
			update_term_meta( $term_id, 'bundle_boss_swatch_colour', $colour );
		} else {
			delete_term_meta( $term_id, 'bundle_boss_swatch_colour' );
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
}

// -----------------------------------------------------------------
// One-time migration: the swatch colour term meta key gained the full
// plugin prefix ( bb_swatch_colour -> bundle_boss_swatch_colour ). Runs
// once per site across the attribute taxonomies that can carry swatches.
// -----------------------------------------------------------------

add_action( 'admin_init', 'bundle_boss_migrate_swatch_meta_key' );

if ( ! function_exists( 'bundle_boss_migrate_swatch_meta_key' ) ) {
	function bundle_boss_migrate_swatch_meta_key() {
		if ( get_option( 'bundle_boss_swatch_meta_migrated' ) || ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return;
		}
		foreach ( wc_get_attribute_taxonomies() as $attr ) {
			$taxonomy = wc_attribute_taxonomy_name( $attr->attribute_name );
			$term_ids = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			);
			if ( is_wp_error( $term_ids ) ) {
				continue;
			}
			foreach ( $term_ids as $term_id ) {
				$old = get_term_meta( $term_id, 'bb_swatch_colour', true );
				if ( '' !== $old && '' === get_term_meta( $term_id, 'bundle_boss_swatch_colour', true ) ) {
					update_term_meta( $term_id, 'bundle_boss_swatch_colour', $old );
					delete_term_meta( $term_id, 'bb_swatch_colour' );
				}
			}
		}
		update_option( 'bundle_boss_swatch_meta_migrated', 1, false );
	}
}

// ── Terms list column ─────────────────────────────────────────────

if ( ! function_exists( 'bundle_boss_swatch_column' ) ) {
	function bundle_boss_swatch_column( $columns ) {
		// Insert the swatch column right before the name column.
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( 'name' === $key ) {
				$new['bb_swatch'] = __( 'Swatch', 'bundle-boss' );
			}
			$new[ $key ] = $label;
		}
		return $new;
	}
}

if ( ! function_exists( 'bundle_boss_swatch_column_content' ) ) {
	function bundle_boss_swatch_column_content( $content, $column_name, $term_id ) {
		if ( 'bb_swatch' !== $column_name ) {
			return $content;
		}
		$colour = get_term_meta( $term_id, 'bundle_boss_swatch_colour', true );
		if ( ! $colour ) {
			return ''; // No swatch: the cell stays empty (no long dash).
		}
		return '<span style="display:inline-block;width:22px;height:22px;border-radius:50%;'
			. 'background:' . esc_attr( $colour ) . ';'
			. 'box-shadow:inset 0 0 0 1px rgba(0,0,0,0.15);vertical-align:middle;"></span>';
	}
}

// ── Colour picker assets on term screens ──────────────────────────

add_action( 'admin_enqueue_scripts', 'bundle_boss_swatch_admin_assets' );

if ( ! function_exists( 'bundle_boss_swatch_admin_assets' ) ) {
	function bundle_boss_swatch_admin_assets( $hook ) {
		if ( ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) ) {
			return;
		}
		$screen   = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$taxonomy = $screen ? (string) $screen->taxonomy : '';
		if ( strpos( $taxonomy, 'pa_' ) !== 0 ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		wp_add_inline_script(
			'wp-color-picker',
			'
			jQuery( function ( $ ) {
				function initSwatchPickers() {
					$( ".bb-swatch-colour-input" ).not( ".wp-color-picker" ).wpColorPicker();
				}
				initSwatchPickers();
				// The add-term form is reset via AJAX after a term is created;
				// re-init in case WP re-renders the field.
				$( document ).ajaxComplete( function () {
					initSwatchPickers();
				} );
			} );
		'
		);
	}
}

if ( ! function_exists( 'bundle_boss_swatch_from_name' ) ) {
	/**
	 * Best-guess swatch colour (hex) from a colour NAME, so swatches fill in by
	 * themselves without the merchant setting one per option. Covers the common CSS
	 * and apparel colour names; a compound name ("Royal Blue", "Heather Grey") falls
	 * back to its base colour word. Returns '' when nothing matches, so callers
	 * degrade gracefully to the colour's label rather than an empty dot.
	 *
	 * @param string $name Colour option label, e.g. "Royal Blue".
	 * @return string Hex like "#1d4ed8", or '' if not recognised.
	 */
	function bundle_boss_swatch_from_name( string $name ): string {
		static $map = array(
			'black' => '#1f2430', 'jet' => '#1f2430', 'onyx' => '#1f2430',
			'white' => '#f7f7f4', 'ivory' => '#fffff0', 'cream' => '#f3ead3', 'eggshell' => '#f0ead6', 'snow' => '#f7f7f4',
			'grey' => '#9aa0a6', 'gray' => '#9aa0a6', 'charcoal' => '#36454f', 'slate' => '#475569', 'silver' => '#c7ccd1',
			'ash' => '#b2beb5', 'stone' => '#a8a29e', 'graphite' => '#3b3b3b', 'gunmetal' => '#2a3439',
			'navy' => '#1e2a52', 'blue' => '#2563eb', 'royal blue' => '#1d4ed8', 'royal' => '#1d4ed8', 'cobalt' => '#1e40af',
			'denim' => '#3b5b92', 'sky blue' => '#7dd3fc', 'sky' => '#7dd3fc', 'powder blue' => '#b0e0e6', 'baby blue' => '#bfdbfe',
			'steel blue' => '#4682b4', 'azure' => '#1d7fff', 'sapphire' => '#0f52ba',
			'teal' => '#0d9488', 'turquoise' => '#2bbbad', 'aqua' => '#22d3ee', 'aquamarine' => '#7fffd4', 'cyan' => '#06b6d4',
			'red' => '#dc2626', 'crimson' => '#dc143c', 'scarlet' => '#ff2400', 'cherry' => '#b91c2c', 'ruby' => '#9b111e',
			'maroon' => '#7f1d1d', 'burgundy' => '#6d213c', 'wine' => '#722f37', 'brick' => '#8b3a3a', 'rust' => '#b7410e', 'terracotta' => '#c66b3d',
			'pink' => '#ec4899', 'rose' => '#e11d48', 'blush' => '#f3c0c0', 'fuchsia' => '#d946ef', 'salmon' => '#fa8072',
			'coral' => '#ff7f50', 'peach' => '#ffcba4', 'magenta' => '#c026d3',
			'orange' => '#ea7317', 'tangerine' => '#f28500', 'amber' => '#f59e0b', 'apricot' => '#fbceb1', 'copper' => '#b87333', 'bronze' => '#cd7f32',
			'yellow' => '#f4c20d', 'gold' => '#d4af37', 'mustard' => '#d9a404', 'lemon' => '#f4e04d', 'canary' => '#f7e017',
			'green' => '#16a34a', 'forest green' => '#1f7a3d', 'forest' => '#1f7a3d', 'emerald' => '#047857', 'kelly green' => '#4cbb17',
			'lime' => '#84cc16', 'olive' => '#808000', 'sage' => '#9caf88', 'mint' => '#9be7c4', 'hunter green' => '#355e3b',
			'sea green' => '#2e8b57', 'moss' => '#8a9a5b', 'seafoam' => '#9fe2bf',
			'purple' => '#7c3aed', 'violet' => '#8b5cf6', 'lavender' => '#b794f4', 'lilac' => '#c8a2c8', 'indigo' => '#4f46e5',
			'plum' => '#8e4585', 'orchid' => '#da70d6', 'mauve' => '#b784a7', 'eggplant' => '#614051', 'grape' => '#6f2da8',
			'brown' => '#7c4a23', 'chocolate' => '#5b3a29', 'coffee' => '#6f4e37', 'mocha' => '#6f4e37', 'espresso' => '#3c2218',
			'tan' => '#d2b48c', 'beige' => '#e3d5b8', 'khaki' => '#c3b091', 'camel' => '#c19a6b', 'taupe' => '#b39a82',
			'sand' => '#c2b280', 'caramel' => '#af6e4d', 'walnut' => '#5c4033', 'chestnut' => '#954535', 'nude' => '#e3bc9a',
			// Apparel compound names, explicit so they beat the base-word fallback
			// (e.g. "Black Ash" must read as near-black, not the light "ash").
			'otter' => '#6b5a45', 'black ash' => '#26292e', 'oxford blue' => '#14213d',
			'sapphire blue' => '#0f52ba', 'turquoise blue' => '#1ec8be', 'bottle green' => '#06402b',
			'seal grey' => '#5c5b57', 'seal gray' => '#5c5b57', 'light grey' => '#d3d3d7', 'light gray' => '#d3d3d7',
			'heather grey' => '#b6b6bb', 'heather gray' => '#b6b6bb', 'solid grey' => '#8b8f94', 'solid gray' => '#8b8f94',
			'key lime' => '#bfef5a', 'sun orange' => '#ff7a1a', 'kelly green' => '#4cbb17',
		);
		$key = strtolower( trim( $name ) );
		if ( '' === $key ) {
			return '';
		}
		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}
		// Compound names: try each word (last first, so "Royal Blue" resolves to blue
		// when the exact phrase is absent, "Heather Grey" to grey, "Light Olive" to olive).
		$words = preg_split( '/[\s\-_\/]+/', $key );
		foreach ( array_reverse( (array) $words ) as $word ) {
			if ( '' !== $word && isset( $map[ $word ] ) ) {
				return $map[ $word ];
			}
		}
		return '';
	}
}

if ( ! function_exists( 'bundle_boss_swatch_or_guess' ) ) {
	/**
	 * The dot a choice shows: its own colour, else one guessed from its name,
	 * unless the shop cleared the choice's colour on purpose, when there is no
	 * dot and the caller says the name instead.
	 *
	 * @param string $swatch    The choice's own colour, '' for none.
	 * @param string $label     The choice's name, e.g. "Navy".
	 * @param bool   $no_swatch True when the shop cleared the colour.
	 * @return string A colour, or '' for no dot.
	 */
	function bundle_boss_swatch_or_guess( string $swatch, string $label, bool $no_swatch = false ): string {
		if ( '' !== $swatch ) {
			return $swatch;
		}
		return $no_swatch ? '' : bundle_boss_swatch_from_name( $label );
	}
}

/**
 * Whether an attribute is a colour, from any of its names: the attribute
 * (pa_colour, "Shirt Color"), the label the shopper reads, a heading. Only
 * a colour attribute has its dots guessed from the words of its values: a
 * live shop's Strain list painted Lemon Skunk yellow, Berry White white and
 * Pink Kushington pink, and left the other two strains as words.
 *
 * @param string ...$names The attribute's names, in any language.
 * @return bool
 */
function bundle_boss_is_colour_attribute( string ...$names ): bool {
	// Whole words, so "Decor" is no "cor" and "Scores" no "cores".
	static $words = array(
		'couleur', 'couleurs', 'farbe', 'farben', 'kleur', 'kleuren', 'färg', 'färger',
		'farve', 'farver', 'farge', 'farger', 'cor', 'cores', 'χρώμα', 'χρώματα',
		'kolor', 'kolory', 'barva', 'barvy', 'renk', 'цвет', 'цвета', 'colour', 'color',
	);
	foreach ( $names as $name ) {
		$name = (string) preg_replace( '/^pa_/', '', $name );
		$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
		// Colour, colours, color, colorway, colore, colori: the root, as the
		// grid's colour axis already reads it.
		if ( false !== strpos( $name, 'colour' ) || false !== strpos( $name, 'color' ) ) {
			return true;
		}
		foreach ( (array) preg_split( '/[^\p{L}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			if ( in_array( $word, $words, true ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * The dots one list of choices draws, decided for the list, not the choice.
 *
 * A choice's colour is the shop's own (term meta, a swatch plugin), else, on
 * a colour attribute only, one read from its name, unless the shop cleared
 * it. Nothing is guessed on any other attribute: Lemon, White and Orange are
 * flavours and strains as often as colours.
 *
 * A chip that draws a dot drops its name, so a chip list is all dots or all
 * words: when one choice has no colour, every choice says its name. A few
 * unnamed dots among words cannot be told apart (the live Strain list), and
 * the swatch plugins and Shopify never mix the two in one list either: one
 * type per attribute, a missing colour drawn as an empty swatch or the
 * product's photo, never a word. A tile list prints the names beside its
 * dots ($named), so there a choice with no colour just shows no dot.
 *
 * @param array<string,string> $labels    Choice => its name, every choice in the list.
 * @param array<string,string> $swatches  Choice => the shop's own colour (missing or '' for none).
 * @param bool                 $colour    Whether the attribute is a colour.
 * @param string[]             $no_swatch Choices whose colour the shop cleared.
 * @param bool                 $named     True where the list prints names beside its dots.
 * @return array<string,string> Choice => the colour its dot draws; a choice missing draws its name.
 */
function bundle_boss_list_swatches( array $labels, array $swatches, bool $colour, array $no_swatch = array(), bool $named = false ): array {
	$cleared = array_map( 'strval', $no_swatch );
	$dots    = array();
	foreach ( $labels as $choice => $label ) {
		$own = (string) ( $swatches[ $choice ] ?? '' );
		$dot = '' !== $own || ! $colour ? $own : bundle_boss_swatch_or_guess( '', (string) $label, in_array( (string) $choice, $cleared, true ) );
		if ( '' !== $dot ) {
			$dots[ $choice ] = $dot;
		} elseif ( ! $named ) {
			return array();
		}
	}
	return $dots;
}

/**
 * One grid axis with its dots decided (bundle_boss_list_swatches, as a tile
 * list, which prints its names): a value keeps or gains the colour its dot
 * draws, and a value with none is marked no_swatch, so no later seam guesses
 * one from its name. A chip list built from the axis decides its own.
 *
 * @param array $axis name, slug, label, maybe heading, and values (key => label, swatch, swatch2, no_swatch).
 * @return array The axis, its values resolved.
 */
function bundle_boss_axis_dots( array $axis ): array {
	$values = (array) ( $axis['values'] ?? array() );
	$labels = array();
	$own    = array();
	$clear  = array();
	foreach ( $values as $key => $value ) {
		$labels[ (string) $key ] = (string) ( $value['label'] ?? $key );
		$own[ (string) $key ]    = (string) ( $value['swatch'] ?? '' );
		if ( ! empty( $value['no_swatch'] ) ) {
			$clear[] = (string) $key;
		}
	}
	$colour = empty( $axis['declared'] ) && bundle_boss_is_colour_attribute( (string) ( $axis['name'] ?? '' ), (string) ( $axis['slug'] ?? '' ), (string) ( $axis['label'] ?? '' ), (string) ( $axis['heading'] ?? '' ) );
	$dots   = bundle_boss_list_swatches( $labels, $own, $colour, $clear, true );
	unset( $axis['declared'] );
	foreach ( $values as $key => $value ) {
		$dot = (string) ( $dots[ (string) $key ] ?? '' );
		$values[ $key ]['swatch'] = $dot;
		if ( '' === $dot ) {
			$values[ $key ]['swatch2']   = '';
			$values[ $key ]['no_swatch'] = true;
		}
	}
	$axis['values'] = $values;
	return $axis;
}

if ( ! function_exists( 'bundle_boss_swatch_css' ) ) {
	/**
	 * The CSS `background` value for an option's swatch. A single colour returns its
	 * hex; a two-tone option (swatch + swatch2, e.g. a "Navy/Red" jacket) returns a
	 * clean diagonal split of the two. Returns '' when the option has no swatch, so
	 * callers keep degrading to the option label. One helper so every render seam
	 * (product page, configurator, grid tile, admin preview) shows two-tone alike.
	 *
	 * @param array $opt A sanitised option row (swatch, swatch2).
	 * @return string A CSS background value, or '' when there is no colour.
	 */
	function bundle_boss_swatch_css( array $opt ): string {
		$c1 = (string) ( $opt['swatch'] ?? '' );
		$c2 = (string) ( $opt['swatch2'] ?? '' );
		if ( '' === $c1 ) {
			return '';
		}
		if ( '' !== $c2 ) {
			// A hairline white seam down the diagonal keeps the two halves crisp at any
			// size, even a 13px admin dot, and stops a white or light half blurring into
			// the border. The px seam holds a steady weight whatever the swatch size.
			return 'linear-gradient(135deg, ' . $c1 . ' 0 calc(50% - 0.6px), #fff calc(50% - 0.6px) calc(50% + 0.6px), ' . $c2 . ' calc(50% + 0.6px) 100%)';
		}
		return $c1;
	}
}
