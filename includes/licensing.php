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
    if ( !file_exists( BUNDLE_BOSS_PATH . 'freemius/start.php' ) ) {
        $bundle_boss_fs = null;
        return null;
    }
    require_once BUNDLE_BOSS_PATH . 'freemius/start.php';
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

/**
 * The public URL of the Pro page. Filterable so the destination can change
 * without touching the upgrade links in admin. Used only by the free build's
 * upgrade prompts (which render when the premium code is absent).
 */
function bundle_boss_pro_url() : string {
    return apply_filters( 'bundle_boss_pro_url', 'https://getbundleboss.com/pricing/' );
}

// -----------------------------------------------------------------
// Plan-aware helpers used by core
// -----------------------------------------------------------------
/**
 * The layout a bundle should actually render with. Core ships 'list' and
 * 'grid'; add-ons register further layouts (such as step-by-step) through
 * the bundle_boss_renderable_layouts filter. A stored layout the current
 * build cannot render falls back to 'list'; the stored value is untouched.
 */
function bundle_boss_effective_layout(  Bundle_Boss_Product_Bundle $bundle  ) : string {
    $layout = $bundle->get_bundle_layout();
    $renderable = (array) apply_filters( 'bundle_boss_renderable_layouts', array('list', 'grid') );
    return ( in_array( $layout, $renderable, true ) ? $layout : 'list' );
}
