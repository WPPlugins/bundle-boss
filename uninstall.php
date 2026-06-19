<?php
/**
 * Uninstall handler for the WordPress.org build.
 *
 * The bundled build registers cleanup through the Freemius SDK's
 * after_uninstall event. The WordPress.org build ships without that SDK, so
 * cleanup runs through WordPress's own uninstall hook instead. This file is
 * copied to the package root as uninstall.php by dev/build-wporg-zip.sh; it
 * is not part of the bundled (Freemius) build.
 *
 * @package BundleBoss
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/uninstall.php';

if ( function_exists( 'bundle_boss_uninstall_cleanup' ) ) {
	bundle_boss_uninstall_cleanup();
}
