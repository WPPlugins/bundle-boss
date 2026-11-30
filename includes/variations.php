<?php
/**
 * Variation helpers shared by the bundle configurator and the bundle quantity
 * grid. Pure attribute maths, no bundle assumptions.
 *
 * BundleBoss's own copy, lifted from the retired shared options engine
 * (shared/options-engine/variations.php). The function_exists guards are a
 * coexistence courtesy for a dev machine that still loads an old
 * engine-shipping AddOnBoss (whose engine copy declares these same names
 * unguarded at plugins_loaded priority 5, before this file loads at priority
 * 20) - they are not an invitation to load this file twice.
 *
 * A free module: loaded unconditionally, available to free builds.
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'bundle_boss_filter_variations' ) ) {
	/**
	 * Filter variation data to only include variations whose attributes
	 * are within the admin-set allowed set.
	 */
	function bundle_boss_filter_variations( array $variations, array $allowed ): array {
		if ( empty( $allowed ) ) {
			return $variations;
		}
		return array_values(
			array_filter(
				$variations,
				function ( $v ) use ( $allowed ) {
					foreach ( $v['attributes'] as $key => $value ) {
						$attr = str_replace( 'attribute_', '', $key );
						if ( isset( $allowed[ $attr ] ) && ! empty( $allowed[ $attr ] ) ) {
							if ( ! in_array( $value, $allowed[ $attr ], true ) ) {
								return false;
							}
						}
					}
					return true;
				}
			)
		);
	}
}

if ( ! function_exists( 'bundle_boss_slugify_variation_attributes' ) ) {
	/**
	 * Normalise variation attribute values to slugs.
	 *
	 * get_available_variations() returns term slugs for global (taxonomy)
	 * attributes but raw, case-preserved text for custom (product-level)
	 * attributes (e.g. "White"). The configurator picker emits sanitize_title()
	 * slugs and matches them by strict equality, both client-side (findVariation
	 * in bundle.js) and in the allowlist filter above, so custom-attribute
	 * variations never matched and showed "this combination is unavailable".
	 * Slugging every value here fixes both paths and is a no-op for global
	 * attributes, whose values are already slugs. Empty ("any") values stay the
	 * wildcard the matcher expects.
	 *
	 * @param array $variations get_available_variations() output.
	 * @return array
	 */
	function bundle_boss_slugify_variation_attributes( array $variations ): array {
		foreach ( $variations as &$variation ) {
			if ( empty( $variation['attributes'] ) || ! is_array( $variation['attributes'] ) ) {
				continue;
			}
			foreach ( $variation['attributes'] as $key => $value ) {
				$variation['attributes'][ $key ] = ( '' === $value || null === $value )
					? ''
					: sanitize_title( (string) $value );
			}
		}
		unset( $variation );
		return $variations;
	}
}
