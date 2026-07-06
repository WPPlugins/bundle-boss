<?php

/**
 * Licensing — the single source of truth for free vs Pro.
 *
 * Architecture
 * ────────────
 * Everything that gates on the plan asks ONE question:
 * bundle_boss_is_pro(). Nothing else in the codebase may decide plan
 * state. The answer resolves through an adapter so the licensing
 * backend can change without touching feature code:
 *
 *   feature code → bundle_boss_is_pro() → adapter → (Freemius | dev constant)
 *
 * Pro surface (decided 2026-06-12): the Builder arc — choice slots,
 * compatibility + quantity rules, share links, step-by-step layout,
 * Composite importer. Free = the complete fixed-bundle product
 * including export/import (data freedom stays free on principle).
 *
 * Freemius integration (the socket)
 * ─────────────────────────────────
 * When the Freemius account exists, integration is confined to
 * bundle_boss_fs() below:
 *   1. Drop the Freemius SDK into vendor/freemius/.
 *   2. Fill in fs_dynamic_init() with the product id + public key.
 *   3. bundle_boss_licensing_adapter() returns
 *      bundle_boss_fs()->can_use_premium_code__premium_only() — done.
 * The premium directory (includes/builder/) is marked for Freemius's
 * free-build stripping; this file ships in BOTH builds and must never
 * fatal when the builder directory is absent.
 */
defined( 'ABSPATH' ) || exit;
// -----------------------------------------------------------------
// Plan state
// -----------------------------------------------------------------
/**
 * Is this install running the Pro plan?
 *
 * Filterable so tests can simulate either plan and so site owners can
 * never be locked out of their own data by a licensing hiccup —
 * gating is always feature-level, never data-level.
 */
function bundle_boss_is_pro() : bool {
    return (bool) apply_filters( 'bundle_boss_is_pro', bundle_boss_licensing_adapter() );
}

/**
 * The licensing backend: Freemius. The BUNDLE_BOSS_PRO constant remains
 * as the dev/test override (the docker stack and the suites define it)
 * — it is never defined on customer installs.
 */
function bundle_boss_licensing_adapter() : bool {
    if ( defined( 'BUNDLE_BOSS_PRO' ) ) {
        return (bool) BUNDLE_BOSS_PRO;
    }
    $fs = bundle_boss_fs();
    return $fs && $fs->can_use_premium_code();
}

/**
 * Freemius SDK accessor.
 *
 * Null when the SDK directory is absent (CI checkouts, partial
 * installs) — every caller already handles that, and the dev constant
 * keeps local stacks fully functional without a connected license.
 *
 * @return Freemius|null
 */
function bundle_boss_fs() {
    global $bundle_boss_fs;
    if ( isset( $bundle_boss_fs ) ) {
        return $bundle_boss_fs;
    }
    if ( !file_exists( BUNDLE_BOSS_PATH . 'vendor/freemius/start.php' ) ) {
        $bundle_boss_fs = null;
        return null;
    }
    require_once BUNDLE_BOSS_PATH . 'vendor/freemius/start.php';
    $bundle_boss_fs = fs_dynamic_init( array(
        'id'               => '31967',
        'slug'             => 'bundle-boss',
        'premium_slug'     => 'bundle-boss-pro',
        'type'             => 'plugin',
        'public_key'       => 'pk_8c5feafe8a9adec2f0bc80b8b26e0',
        'is_premium'       => false,
        'premium_suffix'   => 'Pro',
        'has_addons'       => false,
        'has_paid_plans'   => true,
        'trial'            => array(
            'days'               => 14,
            'is_require_payment' => false,
        ),
        'menu'             => array(
            'slug'    => 'bundle-boss-tools',
            'support' => false,
            'contact' => false,
            'parent'  => array(
                'slug' => 'woocommerce',
            ),
        ),
        'is_live'          => true,
        'is_org_compliant' => true,
    ) );
    // Freemius owns the uninstall event; our cleanup runs through it.
    require_once BUNDLE_BOSS_PATH . 'includes/uninstall.php';
    $bundle_boss_fs->add_action( 'after_uninstall', 'bundle_boss_uninstall_cleanup' );
    do_action( 'bundle_boss_fs_loaded' );
    return $bundle_boss_fs;
}

/** True when the premium code is physically present (Pro build). */
function bundle_boss_premium_code_present() : bool {
    return file_exists( BUNDLE_BOSS_PATH . 'includes/builder/builder__premium_only.php' );
}

// -----------------------------------------------------------------
// Plan-aware helpers used by core
// -----------------------------------------------------------------
/**
 * Every layout the DATA MODEL accepts, whatever the build: the schema
 * whitelist. The product class and the importer both validate against this
 * ONE list, so a stored Pro layout survives a free build untouched (rendering
 * falls back separately, below, without rewriting the stored value).
 */
function bundle_boss_known_layouts() : array {
    return (array) apply_filters( 'bundle_boss_known_layouts', array(
        'list',
        'grid',
        'stepper',
        'configurator'
    ) );
}

/**
 * The layouts THIS build offers, as value => [ label, static_preview ]. The
 * single registration point: the editor's layout select, the bundle wizard and
 * the renderable set all derive from it, so a new layout registered here (one
 * filter, in the layout's own file) appears everywhere at once.
 *
 * static_preview: whether the layout renders truthfully as plain HTML + CSS
 * without its JavaScript. The wizard's static preview only offers layouts
 * that do — a layout that forgets the flag is simply not offered there, which
 * is the safe default, and everything else still works.
 */
function bundle_boss_layout_choices() : array {
    return (array) apply_filters( 'bundle_boss_layout_choices', array(
        'list' => array(
            'label'          => __( 'List', 'bundle-boss' ),
            'static_preview' => true,
        ),
        'grid' => array(
            'label'          => __( 'Grid', 'bundle-boss' ),
            'static_preview' => true,
        ),
    ) );
}

/**
 * The layout a bundle should actually render with. The renderable set derives
 * from the offered layouts (bundle_boss_layout_choices), still independently
 * filterable through bundle_boss_renderable_layouts. A stored layout the
 * current build cannot render falls back to 'list'; the stored value is
 * untouched, so it comes back when the license does.
 */
function bundle_boss_effective_layout(  Bundle_Boss_Product_Bundle $bundle  ) : string {
    $layout = $bundle->get_bundle_layout();
    $renderable = (array) apply_filters( 'bundle_boss_renderable_layouts', array_keys( bundle_boss_layout_choices() ) );
    return ( in_array( $layout, $renderable, true ) ? $layout : 'list' );
}
