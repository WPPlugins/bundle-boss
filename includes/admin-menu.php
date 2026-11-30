<?php
/**
 * The BundleBoss admin menu, the plugin's own front door.
 *
 * One top-level "BundleBoss" entry (the brand mark) housing everything
 * ours: Bundles (the products list pre-filtered to bundles), Create a
 * bundle (the wizard), Option sets (Pro registers it), and Tools. The
 * Freemius menu config anchors to this slug, so Account and Pricing hang
 * here too. Ships in both builds.
 */

defined( 'ABSPATH' ) || exit;

/**
 * The BundleBoss mark (the stacked crown-bundle, coral over plum) as a
 * data-URI menu icon. Source of truth: the brand SVG masters
 * (bundleboss-icon.svg), viewBox padded square so the sidebar never
 * distorts it; explicit fills, so WordPress renders it in colour.
 */
function bundle_boss_menu_icon(): string {
	return 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9Ii0yIC00IDI2MCAyNjAiIHJvbGU9ImltZyIgYXJpYS1sYWJlbGxlZGJ5PSJ0aXRsZSBkZXNjIj4KICA8dGl0bGUgaWQ9InRpdGxlIj5CdW5kbGVCb3NzIGljb248L3RpdGxlPgogIDxkZXNjIGlkPSJkZXNjIj5TdGFja2VkIGNyb3duLWJ1bmRsZSBpY29uLjwvZGVzYz4KCiAgPGRlZnM+CiAgICA8bGluZWFyR3JhZGllbnQgaWQ9ImJiLWNvcmFsIiB4MT0iNDgiIHkxPSI0MCIgeDI9IjIyMCIgeTI9IjE2NiIgZ3JhZGllbnRVbml0cz0idXNlclNwYWNlT25Vc2UiPgogICAgICA8c3RvcCBvZmZzZXQ9IjAiIHN0b3AtY29sb3I9IiNGRjczNUYiLz4KICAgICAgPHN0b3Agb2Zmc2V0PSIwLjU1IiBzdG9wLWNvbG9yPSIjRkY0QjQ4Ii8+CiAgICAgIDxzdG9wIG9mZnNldD0iMSIgc3RvcC1jb2xvcj0iI0YzM0UzNSIvPgogICAgPC9saW5lYXJHcmFkaWVudD4KICAgIDxsaW5lYXJHcmFkaWVudCBpZD0iYmItcGx1bSIgeDE9IjM1IiB5MT0iMTIxIiB4Mj0iMjIwIiB5Mj0iMjMwIiBncmFkaWVudFVuaXRzPSJ1c2VyU3BhY2VPblVzZSI+CiAgICAgIDxzdG9wIG9mZnNldD0iMCIgc3RvcC1jb2xvcj0iI0MxMjI3QyIvPgogICAgICA8c3RvcCBvZmZzZXQ9IjAuNTUiIHN0b3AtY29sb3I9IiM4QjE2NkYiLz4KICAgICAgPHN0b3Agb2Zmc2V0PSIxIiBzdG9wLWNvbG9yPSIjNEExMTY3Ii8+CiAgICA8L2xpbmVhckdyYWRpZW50PgogICAgPGxpbmVhckdyYWRpZW50IGlkPSJiYi1wbHVtLXNpZGUiIHgxPSIxMjMiIHkxPSIxNjUiIHgyPSIyMzYiIHkyPSIyMTciIGdyYWRpZW50VW5pdHM9InVzZXJTcGFjZU9uVXNlIj4KICAgICAgPHN0b3Agb2Zmc2V0PSIwIiBzdG9wLWNvbG9yPSIjNkYxNDZEIi8+CiAgICAgIDxzdG9wIG9mZnNldD0iMSIgc3RvcC1jb2xvcj0iIzNBMEE1QiIvPgogICAgPC9saW5lYXJHcmFkaWVudD4KICAgIDxsaW5lYXJHcmFkaWVudCBpZD0iYmItY29yYWwtc2lkZSIgeDE9IjEzOSIgeTE9Ijc4IiB4Mj0iMjM1IiB5Mj0iMTIyIiBncmFkaWVudFVuaXRzPSJ1c2VyU3BhY2VPblVzZSI+CiAgICAgIDxzdG9wIG9mZnNldD0iMCIgc3RvcC1jb2xvcj0iI0Y5NEQ0MyIvPgogICAgICA8c3RvcCBvZmZzZXQ9IjEiIHN0b3AtY29sb3I9IiNEOTM1MzEiLz4KICAgIDwvbGluZWFyR3JhZGllbnQ+CiAgPC9kZWZzPgoKICA8cGF0aCBjbGFzcz0iYmItaWNvbi1ib3R0b20iIGZpbGw9InVybCgjYmItcGx1bSkiIGZpbGwtcnVsZT0iZXZlbm9kZCIgZD0iTTM4IDEzMiBRNDggMTIyIDYyIDEyMiBMMTA0IDE0NiBMMTI4IDE2MCBMMTUyIDE0NiBMMTk0IDEyMiBRMjA4IDEyMiAyMTggMTMyIEwyMzcgMTUxIFEyNDggMTYxIDIzNyAxNzEgTDEzOSAyMjcgUTEyOCAyMzQgMTE3IDIyNyBMMTkgMTcxIFE4IDE2MSAxOSAxNTEgWiBNNjEgMTUxIEwxMjggMTkwIEwxOTUgMTUxIEwyMTIgMTYxIEwxMjggMjEwIEw0NCAxNjEgWiIvPgogIDxwYXRoIGNsYXNzPSJiYi1pY29uLWJvdHRvbS1zaGFkZSIgZmlsbD0idXJsKCNiYi1wbHVtLXNpZGUpIiBvcGFjaXR5PSIwLjU1IiBkPSJNMTI4IDE5MCBMMjEyIDE2MSBMMjM3IDE1MSBRMjQ4IDE2MSAyMzcgMTcxIEwxMzkgMjI3IFExMzMgMjMxIDEyOCAyMzIgWiIvPgogIDxwYXRoIGNsYXNzPSJiYi1pY29uLXRvcCIgZmlsbD0idXJsKCNiYi1jb3JhbCkiIGZpbGwtcnVsZT0iZXZlbm9kZCIgZD0iTTEyOCAxOCBMMTYwIDM2IEwxNjAgNjIgTDIwMiA2MiBRMjExIDYyIDIxOCA2OSBMMjQwIDkxIFEyNTAgMTAxIDI0MCAxMTEgTDEzOSAxNjkgUTEyOCAxNzUgMTE3IDE2OSBMMTYgMTExIFE2IDEwMSAxNiA5MSBMMzggNjkgUTQ1IDYyIDU0IDYyIEw5NiA2MiBMOTYgMzYgWiBNNjAgOTIgTDEyOCAxMzEgTDE5NiA5MiBMMjE0IDEwMiBMMTI4IDE1MSBMNDIgMTAyIFoiLz4KICA8cGF0aCBjbGFzcz0iYmItaWNvbi10b3Atc2hhZGUiIGZpbGw9InVybCgjYmItY29yYWwtc2lkZSkiIG9wYWNpdHk9IjAuNDUiIGQ9Ik0xMjggMTMxIEwxOTYgOTIgTDIxNCAxMDIgTDEzOSAxNjkgUTEzMiAxNzMgMTI4IDE3NCBaIi8+Cgo8L3N2Zz4=';
}

add_action( 'admin_menu', 'bundle_boss_register_admin_menu', 9 );

function bundle_boss_register_admin_menu(): void {
	// BundleBoss nests under the shared BossMage parent (bossmage-family-menu.php,
	// registered at priority 8). Its landing renders the Tools page and carries the
	// "BundleBoss" label; Bundles and the wizard sit alongside it under BossMage.
	add_submenu_page(
		'bossmage',
		__( 'BundleBoss', 'bundle-boss' ),
		__( 'BundleBoss', 'bundle-boss' ),
		'manage_woocommerce',
		'bundle-boss',
		'bundle_boss_render_tools_page'
	);

	// The products list, pre-filtered to bundles.
	add_submenu_page(
		'bossmage',
		__( 'Bundles', 'bundle-boss' ),
		__( 'Bundles', 'bundle-boss' ),
		'edit_products',
		'edit.php?post_type=product&product_type=bundle'
	);
}
