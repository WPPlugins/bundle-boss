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
// -----------------------------------------------------------------

add_action( 'admin_init', 'bundle_boss_register_swatch_fields' );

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

// ── Add-term screen field ─────────────────────────────────────────

function bundle_boss_swatch_add_field() {
	?>
	<div class="form-field bb-swatch-field">
		<label for="bundle_boss_swatch_colour"><?php esc_html_e( 'Swatch colour', 'bundle-boss' ); ?></label>
		<input type="text" name="bundle_boss_swatch_colour" id="bundle_boss_swatch_colour" value=""
				class="bb-swatch-colour-input" data-default-color="">
		<p class="description"><?php esc_html_e( 'Optional. When set, BundleBoss shows a colour swatch instead of a text label for this option.', 'bundle-boss' ); ?></p>
	</div>
	<?php
}

// ── Edit-term screen field ────────────────────────────────────────

function bundle_boss_swatch_edit_field( $term, $taxonomy ) {
	$colour = get_term_meta( $term->term_id, 'bundle_boss_swatch_colour', true );
	?>
	<tr class="form-field bb-swatch-field">
		<th scope="row"><label for="bundle_boss_swatch_colour"><?php esc_html_e( 'Swatch colour', 'bundle-boss' ); ?></label></th>
		<td>
			<input type="text" name="bundle_boss_swatch_colour" id="bundle_boss_swatch_colour"
					value="<?php echo esc_attr( $colour ); ?>"
					class="bb-swatch-colour-input" data-default-color="">
			<p class="description"><?php esc_html_e( 'Optional. When set, BundleBoss shows a colour swatch instead of a text label for this option. Clear the field to go back to text.', 'bundle-boss' ); ?></p>
		</td>
	</tr>
	<?php
}

// ── Save ──────────────────────────────────────────────────────────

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

// -----------------------------------------------------------------
// One-time migration: the swatch colour term meta key gained the full
// plugin prefix ( bb_swatch_colour -> bundle_boss_swatch_colour ). Runs
// once per site across the attribute taxonomies that can carry swatches.
// -----------------------------------------------------------------

add_action( 'admin_init', 'bundle_boss_migrate_swatch_meta_key' );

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

// ── Terms list column ─────────────────────────────────────────────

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

function bundle_boss_swatch_column_content( $content, $column_name, $term_id ) {
	if ( 'bb_swatch' !== $column_name ) {
		return $content;
	}
	$colour = get_term_meta( $term_id, 'bundle_boss_swatch_colour', true );
	if ( ! $colour ) {
		return '<span style="color:#c3c4c7;">&mdash;</span>';
	}
	return '<span style="display:inline-block;width:22px;height:22px;border-radius:50%;'
		. 'background:' . esc_attr( $colour ) . ';'
		. 'box-shadow:inset 0 0 0 1px rgba(0,0,0,0.15);vertical-align:middle;"></span>';
}

// ── Colour picker assets on term screens ──────────────────────────

add_action( 'admin_enqueue_scripts', 'bundle_boss_swatch_admin_assets' );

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
