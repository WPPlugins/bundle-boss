<?php
/**
 * Multilingual support (WPML / Polylang).
 *
 * Bundle configuration stores product and term IDs in the bundle's
 * original language. On a multilingual site the storefront should show
 * (and the cart should receive) the translations for the language being
 * browsed — these helpers map IDs through the `wpml_object_id` filter,
 * which WPML provides natively and Polylang through its compatibility
 * layer. Without a multilingual plugin the filter is unhooked and every
 * call is a transparent no-op.
 *
 * Anything that MATCHES by id (an offer's product against a basket line, a
 * bought-together rule's category against a product's) compares both sides
 * in the shop's own language, so the French product meets the offer set on
 * the English one.
 *
 * The shop's own words inside a bundle (slot names, item notes, box sizes,
 * personalisation questions, pack labels) are listed for translation as
 * strings in the group "BundleBoss" (WPML String Translation; Polylang
 * Languages, Translations) and read back in the language being browsed. The
 * settings themselves copy to every translation and stay in step with the
 * original (wpml-config.xml in the plugin root).
 */

defined( 'ABSPATH' ) || exit;

/** The group the shop's words are listed under in String Translation. */
if ( ! defined( 'BUNDLE_BOSS_ML_DOMAIN' ) ) {
	define( 'BUNDLE_BOSS_ML_DOMAIN', 'BundleBoss' );
}

/** Current-language product ID for a stored one (no-op without WPML/Polylang). */
function bundle_boss_localize_product_id( int $product_id ): int {
	if ( ! $product_id ) {
		return 0;
	}
	$translated = apply_filters( 'wpml_object_id', $product_id, 'product', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop filter.
	return $translated ? (int) $translated : $product_id;
}

/** Current-language term ID for a stored one (no-op without WPML/Polylang). */
function bundle_boss_localize_term_id( int $term_id, string $taxonomy ): int {
	if ( ! $term_id ) {
		return 0;
	}
	$translated = apply_filters( 'wpml_object_id', $term_id, $taxonomy, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop filter.
	return $translated ? (int) $translated : $term_id;
}

/**
 * The shop's own-language id of whatever a translation is, or the id itself.
 * The id to MATCH with: an offer set on the English coffee covers the French
 * coffee in a French basket, because both read as the English one here.
 *
 * @param int    $id   Any language's id.
 * @param string $type 'product', 'product_variation', or a taxonomy.
 */
function bundle_boss_original_id( int $id, string $type = 'product' ): int {
	if ( $id <= 0 || ! has_filter( 'wpml_object_id' ) ) {
		return $id;
	}
	$default = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop filter, also answered by Polylang.
	if ( ! is_string( $default ) || '' === $default ) {
		return $id;
	}
	$out = apply_filters( 'wpml_object_id', $id, $type, true, $default ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop filter, also answered by Polylang.
	return $out ? (int) $out : $id;
}

/**
 * Whether two product ids are the same goods, in whichever languages.
 *
 * @param int $a One id.
 * @param int $b The other.
 */
function bundle_boss_same_product( int $a, int $b ): bool {
	if ( $a === $b ) {
		return true;
	}
	if ( $a <= 0 || $b <= 0 ) {
		return false;
	}
	return bundle_boss_original_id( $a ) === bundle_boss_original_id( $b );
}

/**
 * A product's term ids (with their ancestors), read as the shop's own
 * language knows them, for matching against a stored category, tag or brand.
 *
 * @param int    $product_id The product.
 * @param string $taxonomy   product_cat, product_tag, product_brand...
 * @return int[]
 */
function bundle_boss_product_term_ids_original( int $product_id, string $taxonomy ): array {
	$out = array();
	foreach ( wc_get_product_term_ids( $product_id, $taxonomy ) as $tid ) {
		$tid   = (int) $tid;
		$out[] = $tid;
		$out[] = bundle_boss_original_id( $tid, $taxonomy );
		foreach ( get_ancestors( $tid, $taxonomy, 'taxonomy' ) as $anc ) {
			$out[] = (int) $anc;
			$out[] = bundle_boss_original_id( (int) $anc, $taxonomy );
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * A variation attribute's value as the shop's own language spells it, for
 * matching against a slot's allowed list (stored from the original product).
 * A taxonomy attribute's French term ("bleu") reads as its English term's
 * slug ("blue"); anything else is returned as given.
 *
 * @param string $attribute The attribute, with or without "attribute_".
 * @param string $value     The value as the browsed product carries it.
 */
function bundle_boss_attribute_value_original( string $attribute, string $value ): string {
	$taxonomy = str_replace( 'attribute_', '', $attribute );
	if ( '' === $value || ! has_filter( 'wpml_object_id' ) || ! taxonomy_exists( $taxonomy ) ) {
		return $value;
	}
	$term = get_term_by( 'slug', $value, $taxonomy );
	if ( ! $term instanceof WP_Term ) {
		return $value;
	}
	$orig = bundle_boss_original_id( (int) $term->term_id, $taxonomy );
	if ( $orig === (int) $term->term_id ) {
		return $value;
	}
	$orig_term = get_term( $orig, $taxonomy );
	return $orig_term instanceof WP_Term ? (string) $orig_term->slug : $value;
}

/**
 * Whether a variation's value is in a stored allowed list, in any language.
 *
 * @param string   $attribute The attribute, with or without "attribute_".
 * @param string   $value     The browsed variation's value.
 * @param string[] $allowed   The stored list (original-language slugs).
 */
function bundle_boss_attribute_value_allowed( string $attribute, string $value, array $allowed ): bool {
	if ( in_array( $value, $allowed, true ) ) {
		return true;
	}
	$orig = bundle_boss_attribute_value_original( $attribute, $value );
	return $orig !== $value && in_array( $orig, $allowed, true );
}

/**
 * A row's allowed colours and sizes, widened to the language being browsed.
 *
 * The list holds the original product's value slugs ("blue"); a French
 * variation says "bleu", so the French page offered nothing and the add was
 * refused. Each taxonomy value gains its translations' slugs, and a fixed
 * row's own custom attribute gains the translated value at the same place in
 * the translated product's list. The original slugs stay, so nothing that
 * matched before stops matching.
 *
 * @param array $allowed attribute => [ value slugs ].
 * @param int   $product_id The row's own product (0 for a choice or box row).
 * @return array
 */
function bundle_boss_allowed_in_language( array $allowed, int $product_id = 0 ): array {
	global $wpdb;
	static $memo = array();
	$out = $allowed;
	foreach ( $allowed as $attr => $values ) {
		if ( ! is_array( $values ) || ! $values ) {
			continue;
		}
		$tax  = str_replace( 'attribute_', '', (string) $attr );
		$more = array();
		if ( taxonomy_exists( $tax ) ) {
			foreach ( $values as $slug ) {
				$key = $tax . '|' . $slug;
				if ( ! isset( $memo[ $key ] ) ) {
					$memo[ $key ] = array();
					// Straight to the term tables: WPML narrows term queries to the
					// language being browsed, which is the one the slug is not in.
					$ids = $wpdb->get_col( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.slug = %s AND tt.taxonomy = %s", (string) $slug, $tax ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- remembered for the request; WPML's own term queries are language-narrowed.
					foreach ( (array) $ids as $tid ) {
						$here = bundle_boss_localize_term_id( (int) $tid, $tax );
						if ( $here !== (int) $tid ) {
							$term = get_term( $here, $tax );
							if ( $term instanceof WP_Term ) {
								$memo[ $key ][] = (string) $term->slug;
							}
						}
					}
				}
				$more = array_merge( $more, $memo[ $key ] );
			}
		} elseif ( $product_id > 0 ) {
			$here = bundle_boss_localize_product_id( $product_id );
			if ( $here !== $product_id ) {
				$orig_p = wc_get_product( $product_id );
				$here_p = wc_get_product( $here );
				$oa     = $orig_p ? $orig_p->get_attribute( $tax ) : '';
				$ha     = $here_p ? $here_p->get_attribute( $tax ) : '';
				$ov     = array_map( 'sanitize_title', array_map( 'trim', explode( '|', str_replace( ',', '|', (string) $oa ) ) ) );
				$hv     = array_map( 'sanitize_title', array_map( 'trim', explode( '|', str_replace( ',', '|', (string) $ha ) ) ) );
				if ( count( $ov ) === count( $hv ) ) {
					foreach ( $values as $slug ) {
						$at = array_search( sanitize_title( (string) $slug ), $ov, true );
						if ( false !== $at ) {
							$more[] = $hv[ $at ];
						}
					}
				}
			}
		}
		if ( $more ) {
			$out[ $attr ] = array_values( array_unique( array_merge( $values, $more ) ) );
		}
	}
	return $out;
}

/**
 * A bundle's items as the storefront reads them on a multilingual shop: each
 * row's allowed colours and sizes widened to the language being browsed.
 *
 * @param array $items Stored items.
 * @return array
 */
function bundle_boss_items_ids_in_language( array $items ): array {
	foreach ( $items as $i => $item ) {
		if ( is_array( $item ) && ! empty( $item['allowed_attributes'] ) && is_array( $item['allowed_attributes'] ) ) {
			$items[ $i ]['allowed_attributes'] = bundle_boss_allowed_in_language( $item['allowed_attributes'], (int) ( $item['product_id'] ?? 0 ) );
		}
	}
	return $items;
}

/**
 * A component's name in the language being browsed, for what a line SAYS.
 * The cart line keeps the product it was added with (its price and stock
 * stay that product's); only the words follow a shopper who switches
 * language after adding. The product itself when it has no translation.
 */
function bundle_boss_name_in_browsed_language( WC_Product $product ): string {
	$here = bundle_boss_localize_product_id( (int) $product->get_id() );
	$shown = $here !== (int) $product->get_id() ? wc_get_product( $here ) : null;
	return $shown ? $shown->get_name() : $product->get_name();
}

// -----------------------------------------------------------------
// The shop's words
// -----------------------------------------------------------------

/**
 * Which multilingual plugin is translating the shop's words: 'polylang',
 * 'wpml', or '' for none. Polylang is asked first because it also answers
 * WPML's filter names through its compatibility layer.
 */
function bundle_boss_ml_engine(): string {
	if ( function_exists( 'pll__' ) && function_exists( 'pll_register_string' ) ) {
		$engine = 'polylang';
	} elseif ( has_filter( 'wpml_translate_single_string' ) ) {
		$engine = 'wpml';
	} else {
		$engine = '';
	}
	/**
	 * Which multilingual plugin BundleBoss hands the shop's words to.
	 *
	 * @param string $engine 'polylang', 'wpml' or ''.
	 */
	return (string) apply_filters( 'bundle_boss_ml_engine', $engine );
}

/**
 * The name a string is listed under: the words themselves, or for a long
 * block a shortened, unique form.
 *
 * @param string $text The words.
 */
function bundle_boss_ml_string_name( string $text ): string {
	if ( strlen( $text ) <= 120 ) {
		return $text;
	}
	return rtrim( mb_strcut( $text, 0, 100, 'UTF-8' ) ) . ' #' . substr( md5( $text ), 0, 10 );
}

/**
 * The shop's words in the language being browsed, or as given.
 *
 * @param string $text The words as the merchant typed them.
 */
function bundle_boss_ml_translate( string $text ): string {
	if ( '' === trim( $text ) ) {
		return $text;
	}
	switch ( bundle_boss_ml_engine() ) {
		case 'polylang':
			$out = function_exists( 'pll__' ) ? pll__( $text ) : $text;
			break;
		case 'wpml':
			$out = apply_filters( 'wpml_translate_single_string', $text, BUNDLE_BOSS_ML_DOMAIN, bundle_boss_ml_string_name( $text ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop filter.
			break;
		default:
			return $text;
	}
	return is_string( $out ) && '' !== $out ? $out : $text;
}

/**
 * Whether this request is a shopper's: a storefront page, or one of the
 * requests a storefront page makes. Admin screens, saves and exports read
 * the words exactly as stored, so nothing translated is ever saved back.
 */
function bundle_boss_ml_shopper_request(): bool {
	return '' !== bundle_boss_ml_engine() && bundle_boss_storefront_request();
}

/**
 * Whether this request is a storefront page or one a storefront page makes,
 * whatever translates the words. Ids are mapped to the browsed language only
 * here, so an editing screen always lists what is stored.
 */
function bundle_boss_storefront_request(): bool {
	if ( ! is_admin() ) {
		return true;
	}
	if ( ! wp_doing_ajax() ) {
		return false;
	}
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which request this is, read only to decide whose words to show.
	return in_array( $action, bundle_boss_storefront_ajax_actions(), true );
}

/** The requests a shopper's page makes to admin-ajax.php. */
function bundle_boss_storefront_ajax_actions(): array {
	return array(
		'bundle_boss_add_to_cart',
		'bundle_boss_fbt_frame',
		'bundle_boss_get_choice_candidates',
		'bundle_boss_get_choice_product_ui',
		'bundle_boss_get_qty_caps',
		'bundle_boss_offer_cards',
		'bundle_boss_offer_gift_add',
		'bundle_boss_offer_now',
		'bundle_boss_offer_total',
		'bundle_boss_refresh_nonce',
		'bundle_boss_update_line',
		'bundle_boss_upload',
	);
}

/**
 * The address a shopper's page sends its requests to, carrying the language
 * being browsed. admin-ajax.php has no language of its own: without this a
 * request falls back to a cookie, and a choice slot on a French page could
 * be filled from the English pool (WPML, Polylang).
 *
 * @param string $scheme admin_url()'s scheme ('relative' for the storefront).
 */
function bundle_boss_storefront_ajax_url( string $scheme = 'relative' ): string {
	$url = admin_url( 'admin-ajax.php', $scheme );
	if ( '' === bundle_boss_ml_engine() && ! has_filter( 'wpml_current_language' ) ) {
		return $url;
	}
	$lang = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop filter, also answered by Polylang.
	return is_string( $lang ) && '' !== $lang && 'all' !== $lang ? add_query_arg( 'lang', rawurlencode( $lang ), $url ) : $url;
}

/**
 * A shopper's request is answered in the language its page was in.
 */
function bundle_boss_ml_ajax_language(): void {
	if ( ! wp_doing_ajax() || ! has_action( 'wpml_switch_language' ) ) {
		return;
	}
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which request this is, read only to choose its language.
	$lang   = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the page's language, read only to answer in it.
	if ( '' !== $lang && in_array( $action, bundle_boss_storefront_ajax_actions(), true ) ) {
		do_action( 'wpml_switch_language', $lang ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop action.
	}
}
add_action( 'admin_init', 'bundle_boss_ml_ajax_language', 1 );

/**
 * A personalisation question list (an item's or the order's) in the
 * language being browsed: each question's label, an info block's text and
 * each dropdown answer's label. Keys, values and fees never change, so
 * what is charged and what the basket matches on never depend on language.
 *
 * @param array $defs Stored field definitions.
 * @return array
 */
function bundle_boss_ml_fields_in_language( array $defs ): array {
	foreach ( $defs as $i => $def ) {
		if ( ! is_array( $def ) ) {
			continue;
		}
		if ( isset( $def['label'] ) ) {
			$defs[ $i ]['label'] = bundle_boss_ml_translate( (string) $def['label'] );
		}
		if ( isset( $def['content'] ) && '' !== (string) $def['content'] ) {
			$defs[ $i ]['content'] = wp_kses_post( bundle_boss_ml_translate( (string) $def['content'] ) );
		}
		if ( isset( $def['options'] ) && is_array( $def['options'] ) ) {
			foreach ( $def['options'] as $j => $opt ) {
				if ( is_array( $opt ) && isset( $opt['label'] ) ) {
					$defs[ $i ]['options'][ $j ]['label'] = bundle_boss_ml_translate( (string) $opt['label'] );
				}
			}
		}
	}
	return $defs;
}

/**
 * A bundle's items in the language being browsed: a slot's name, an item's
 * note, a box size's name and the item's questions. Everything else (the
 * products, quantities, prices, rules) is exactly as stored.
 *
 * @param array $items Stored items.
 * @return array
 */
function bundle_boss_ml_items_in_language( array $items ): array {
	foreach ( $items as $i => $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		foreach ( array( 'slot_label', 'note' ) as $key ) {
			if ( isset( $item[ $key ] ) && '' !== (string) $item[ $key ] ) {
				$items[ $i ][ $key ] = bundle_boss_ml_translate( (string) $item[ $key ] );
			}
		}
		if ( isset( $item['box_sizes'] ) && is_array( $item['box_sizes'] ) ) {
			foreach ( $item['box_sizes'] as $j => $size ) {
				if ( is_array( $size ) && isset( $size['label'] ) && '' !== (string) $size['label'] ) {
					$items[ $i ]['box_sizes'][ $j ]['label'] = bundle_boss_ml_translate( (string) $size['label'] );
				}
			}
		}
		if ( isset( $item['addons'] ) && is_array( $item['addons'] ) ) {
			$items[ $i ]['addons'] = bundle_boss_ml_fields_in_language( $item['addons'] );
		}
	}
	return $items;
}

/**
 * A product's packs settings in the language being browsed: the words for
 * one and several, the heading, the badge and each pack's own label.
 *
 * @param array $s Cleaned packs settings.
 * @return array
 */
function bundle_boss_ml_packs_in_language( array $s ): array {
	foreach ( array( 'unit', 'units', 'badge_text', 'heading' ) as $key ) {
		if ( isset( $s[ $key ] ) && is_string( $s[ $key ] ) && '' !== $s[ $key ] ) {
			$s[ $key ] = bundle_boss_ml_translate( $s[ $key ] );
		}
	}
	foreach ( (array) ( $s['rows'] ?? array() ) as $j => $row ) {
		if ( is_array( $row ) && '' !== (string) ( $row['label'] ?? '' ) ) {
			$s['rows'][ $j ]['label'] = bundle_boss_ml_translate( (string) $row['label'] );
		}
	}
	return $s;
}

/**
 * The words one stored setting carries, for String Translation.
 *
 * @param string $meta_key Which setting.
 * @param mixed  $value    Its stored value.
 * @return array<string,bool> Words => whether they span lines.
 */
function bundle_boss_ml_meta_words( string $meta_key, $value ): array {
	$out = array();
	$add = static function ( $text, bool $multi = false ) use ( &$out ): void {
		$text = is_string( $text ) ? trim( $text ) : '';
		if ( '' !== $text && ! isset( $out[ $text ] ) ) {
			$out[ $text ] = $multi;
		}
	};
	$fields = static function ( $defs ) use ( $add ): void {
		foreach ( (array) $defs as $def ) {
			if ( ! is_array( $def ) ) {
				continue;
			}
			$add( $def['label'] ?? '' );
			$add( $def['content'] ?? '', true );
			foreach ( (array) ( $def['options'] ?? array() ) as $opt ) {
				$add( is_array( $opt ) ? ( $opt['label'] ?? '' ) : '' );
			}
		}
	};
	if ( ! is_array( $value ) ) {
		return $out;
	}
	if ( '_bundle_items' === $meta_key ) {
		foreach ( $value as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$add( $item['slot_label'] ?? '' );
			$add( $item['note'] ?? '' );
			foreach ( (array) ( $item['box_sizes'] ?? array() ) as $size ) {
				$add( is_array( $size ) ? ( $size['label'] ?? '' ) : '' );
			}
			$fields( $item['addons'] ?? array() );
		}
	} elseif ( '_bundle_order_addons' === $meta_key ) {
		$fields( $value );
	} elseif ( '_bb_packs' === $meta_key ) {
		foreach ( array( 'unit', 'units', 'badge_text', 'heading' ) as $key ) {
			$add( $value[ $key ] ?? '' );
		}
		foreach ( (array) ( $value['rows'] ?? array() ) as $row ) {
			$add( is_array( $row ) ? ( $row['label'] ?? '' ) : '' );
		}
	}
	return $out;
}

/** The settings whose words are listed. */
function bundle_boss_ml_word_keys(): array {
	return array( '_bundle_items', '_bundle_order_addons', '_bb_packs' );
}

/**
 * Hand words to WPML String Translation. Nothing happens without WPML.
 *
 * @param array<string,bool> $words Words => whether they span lines.
 */
function bundle_boss_ml_wpml_register( array $words ): void {
	if ( 'wpml' !== bundle_boss_ml_engine() ) {
		return;
	}
	foreach ( array_keys( $words ) as $text ) {
		do_action( 'wpml_register_single_string', BUNDLE_BOSS_ML_DOMAIN, bundle_boss_ml_string_name( (string) $text ), (string) $text ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop action.
	}
}

/**
 * Every word the shop shows shoppers through BundleBoss, read from every
 * stored setting at once.
 *
 * @return array<string,bool>
 */
function bundle_boss_ml_all_words(): array {
	global $wpdb;
	$out = array();
	foreach ( bundle_boss_ml_word_keys() as $key ) {
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of every stored setting, only when a translation screen opens.
		foreach ( (array) $rows as $raw ) {
			$out += bundle_boss_ml_meta_words( $key, maybe_unserialize( $raw ) );
		}
	}
	return $out;
}

/**
 * A saved setting lists its words (WPML).
 *
 * @param int    $meta_id   Unused.
 * @param int    $object_id Unused.
 * @param string $meta_key  The key written.
 * @param mixed  $value     The value written.
 */
function bundle_boss_ml_meta_saved( $meta_id, $object_id, $meta_key, $value ): void {
	if ( in_array( (string) $meta_key, bundle_boss_ml_word_keys(), true ) ) {
		bundle_boss_ml_wpml_register( bundle_boss_ml_meta_words( (string) $meta_key, $value ) );
	}
}
add_action( 'added_post_meta', 'bundle_boss_ml_meta_saved', 10, 4 );
add_action( 'updated_post_meta', 'bundle_boss_ml_meta_saved', 10, 4 );

/**
 * Opening WPML's String Translation lists every word already built, so a
 * shop that added WPML after its bundles finds them all waiting there.
 */
function bundle_boss_ml_wpml_screen(): void {
	if ( 'wpml' !== bundle_boss_ml_engine() ) {
		return;
	}
	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen is open, read only to decide whether to list strings.
	if ( false !== strpos( $page, 'string-translation' ) ) {
		bundle_boss_ml_wpml_register( bundle_boss_ml_all_words() );
	}
}
add_action( 'admin_init', 'bundle_boss_ml_wpml_screen' );

/**
 * Polylang builds its list of strings when its Translations screen opens or
 * saves; the shop's words join it there, under their own group.
 *
 * @param mixed $strings Polylang's list, keyed by the md5 of each string.
 * @return mixed
 */
function bundle_boss_ml_polylang_strings( $strings ) {
	if ( ! is_array( $strings ) || 'polylang' !== bundle_boss_ml_engine() ) {
		return $strings;
	}
	foreach ( bundle_boss_ml_all_words() as $text => $multi ) {
		$text = (string) $text;
		if ( ! isset( $strings[ md5( $text ) ] ) ) {
			$strings[ md5( $text ) ] = array(
				'name'      => bundle_boss_ml_string_name( $text ),
				'string'    => $text,
				'context'   => BUNDLE_BOSS_ML_DOMAIN,
				'multiline' => (bool) $multi,
			);
		}
	}
	return $strings;
}
add_filter( 'pll_get_strings', 'bundle_boss_ml_polylang_strings' );

// -----------------------------------------------------------------
// A translation's price
// -----------------------------------------------------------------

/**
 * Work out a bundle's stored "From" price, and the price WooCommerce lists
 * it at, on the bundle and on every translation of it.
 *
 * A translation made in WPML's Translation Editor is written outside the
 * product editor, so nothing worked its price out: the Spanish bundle read
 * "Configura para ver el precio" under its title (WPML sandbox, 24 Nov
 * 2026). A translation is the same bundle, so it carries the same price.
 *
 * @param int $product_id Any language's bundle.
 */
function bundle_boss_ml_sync_bundle_price( int $product_id, bool $skip_self = false ): void {
	static $busy = false;
	if ( $busy || $product_id <= 0 || ! has_filter( 'wpml_element_trid' ) ) {
		return;
	}
	$ids = array( $product_id );
	$type = apply_filters( 'wpml_element_type', 'product' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop filter.
	$trid = apply_filters( 'wpml_element_trid', null, $product_id, $type ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop filter.
	if ( $trid ) {
		$all = apply_filters( 'wpml_get_element_translations', null, $trid, $type ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own interop filter.
		foreach ( (array) $all as $tr ) {
			if ( is_object( $tr ) && ! empty( $tr->element_id ) ) {
				$ids[] = (int) $tr->element_id;
			}
		}
	}
	if ( $skip_self ) {
		$ids = array_diff( $ids, array( $product_id ) );
	}
	$busy = true;
	foreach ( array_unique( $ids ) as $id ) {
		$bundle = wc_get_product( $id );
		if ( $bundle instanceof WC_Product && $bundle->is_type( 'bundle' ) && method_exists( $bundle, 'recalculate_from_price' ) ) {
			$bundle->recalculate_from_price();
			$bundle->save();
		}
	}
	$busy = false;
}

/**
 * WPML finished writing a translation (Translation Editor, Classic or
 * Advanced): a translated bundle gets its price worked out.
 *
 * @param int $new_post_id The translation.
 */
function bundle_boss_ml_translation_completed( $new_post_id ): void {
	$product = wc_get_product( (int) $new_post_id );
	if ( $product instanceof WC_Product && $product->is_type( 'bundle' ) ) {
		bundle_boss_ml_sync_bundle_price( (int) $new_post_id );
	}
}
add_action( 'wpml_pro_translation_completed', 'bundle_boss_ml_translation_completed', 20 );

/**
 * A bundle saved anywhere (its editor, the wizard, an import, a component's
 * price moving it) brings its translations' prices with it.
 *
 * @param WC_Product $product The product just saved.
 */
function bundle_boss_ml_bundle_saved( $product ): void {
	if ( $product instanceof WC_Product && $product->is_type( 'bundle' ) ) {
		bundle_boss_ml_sync_bundle_price( (int) $product->get_id(), true );
	}
}
add_action( 'woocommerce_after_product_object_save', 'bundle_boss_ml_bundle_saved', 20 );
