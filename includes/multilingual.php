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
 * Field-copying behaviour for translated bundles is declared in
 * wpml-config.xml (plugin root): settings copy, _bundle_items copies
 * once so translators can localize slot labels per language.
 */

defined( 'ABSPATH' ) || exit;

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
