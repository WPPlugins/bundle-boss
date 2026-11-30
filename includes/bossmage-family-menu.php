<?php
/**
 * The BossMage family menu.
 *
 * One top-level "BossMage" entry in wp-admin that every BossMage-family plugin
 * nests its screens under. DECENTRALISED: this plugin creates the parent if no
 * sibling has yet, or joins it if one already exists. Coordination is purely by
 * the well-known `bossmage` menu slug, and by each plugin recognising a sibling
 * from something that sibling owns outright. Same "the contract is the name"
 * idea as the boss_* product contract, so there is no shared library and no
 * load-order dependency. Install one family plugin or seven: each finds or
 * creates the same parent, with no duplicates.
 *
 * The parent's own page is a Home hub: the installed family plugins with quick
 * links, never a promo. In the free build it lists only what is installed.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/**
 * The BossMage family mark as a data-URI menu icon (cobalt tile, ember spark).
 * A placeholder until the brand SVG master lands; kept square so the sidebar
 * never distorts it.
 */
function bundle_boss_bossmage_icon(): string {
	// The BossMage brand mark, white for the dark admin sidebar. Source of truth:
	// bossmage-web/public/brand/icon-white.svg. Inlined as a data URI so it ships
	// in every build with no asset-path dependency.
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 500 700">'
		. '<g transform="translate(30 20) scale(0.9166666666666666)">'
		. '<path fill="#FFFFFF" fill-rule="evenodd" d="M 317 10 L 294 14 L 222 49 L 170 220 L 44 288 L 50 302 L 78 317 L 164 340 L 164 364 L 50 441 L 74 472 L 9 520 L 91 552 L 161 594 L 236 653 L 290 710 L 344 653 L 418 593 L 485 552 L 570 520 L 504 471 L 529 440 L 412 364 L 412 340 L 492 322 L 529 305 L 541 290 L 395 217 L 354 84 L 356 81 L 383 96 L 418 105 L 455 104 L 484 90 L 455 92 L 435 86 L 414 71 L 388 32 Z M 191 313 Z M 193 312 L 198 316 L 215 324 L 232 327 L 251 325 L 265 319 L 274 310 L 276 301 L 300 302 L 300 308 L 307 317 L 315 320 L 316 322 L 330 326 L 352 325 L 362 322 L 374 316 L 377 313 L 383 313 L 380 328 L 378 330 L 375 339 L 371 344 L 371 346 L 375 350 L 380 359 L 383 371 L 384 382 L 383 390 L 380 397 L 368 393 L 364 389 L 370 378 L 371 372 L 368 358 L 365 358 L 363 365 L 358 370 L 348 371 L 338 367 L 319 354 L 312 351 L 303 351 L 293 354 L 282 354 L 274 351 L 263 351 L 255 354 L 240 364 L 225 371 L 219 371 L 215 369 L 210 364 L 206 356 L 204 359 L 203 376 L 205 382 L 211 391 L 207 394 L 194 399 L 192 397 L 189 383 L 190 372 L 194 355 L 202 344 L 198 339 L 193 327 L 191 317 Z"/>'
		. '</g></svg>';
	return 'data:image/svg+xml;base64,' . base64_encode( $svg );
}

/**
 * Register the shared parent at priority 8, before any family plugin registers
 * its own submenus (BundleBoss's run at priority 9). Idempotent: only the first
 * family plugin to reach here creates the top-level; the rest see it and return.
 */
add_action( 'admin_menu', 'bundle_boss_register_bossmage_parent', 8 );

function bundle_boss_register_bossmage_parent(): void {
	global $admin_page_hooks;
	if ( isset( $admin_page_hooks['bossmage'] ) ) {
		return; // A sibling family plugin already created the parent.
	}
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	add_menu_page(
		__( 'BossMage', 'bundle-boss' ),
		__( 'BossMage', 'bundle-boss' ),
		'manage_woocommerce',
		'bossmage',
		'bundle_boss_render_bossmage_hub',
		bundle_boss_bossmage_icon(),
		// BELOW Settings (80) on purpose. A family hub earns a top-level item, but
		// not a prominent one: 55 sat immediately above WooCommerce and Appearance.
		// The wp.org review of AddOnBoss asked for a lower placement, and they are
		// right that the admin menu is a workspace rather than somewhere to compete
		// for attention.
		// NOTE: includes/bossmage-family-menu.php is a sibling in AddOnBoss under
		// its own prefix; that copy needs the same number so the two cannot drift.
		81
	);

	// WordPress auto-creates a first submenu that repeats the parent slug and
	// label ("BossMage"). Re-register it as "Home" so the hub reads as a home,
	// not a duplicate of the parent. Same slug = same page, just a better label.
	add_submenu_page(
		'bossmage',
		__( 'Home', 'bundle-boss' ),
		__( 'Home', 'bundle-boss' ),
		'manage_woocommerce',
		'bossmage',
		'bundle_boss_render_bossmage_hub'
	);
}

/**
 * Group the BossMage submenu by family plugin after every plugin has registered.
 * Runs late (priority 200); idempotent, so a sibling running the same sort is a
 * no-op. Order: Home, then each family member's screens together in registration
 * order, then anything unrecognised, then Freemius (Account / Pricing / Upgrade).
 */
add_action( 'admin_menu', 'bundle_boss_order_bossmage_menu', 200 );

function bundle_boss_order_bossmage_menu(): void {
	global $submenu;
	if ( empty( $submenu['bossmage'] ) || ! is_array( $submenu['bossmage'] ) ) {
		return;
	}
	$members = array_keys( bundle_boss_family_members() );

	$rank = static function ( $slug ) use ( $members ) {
		$slug = (string) $slug;
		if ( 'bossmage' === $slug ) {
			return 0; // Home first.
		}
		if ( false !== strpos( $slug, '-account' ) || false !== strpos( $slug, '-pricing' ) ) {
			return 9000; // Freemius pages last.
		}
		foreach ( $members as $i => $m ) {
			// The bundles product list carries no plugin slug, so match it to
			// BundleBoss by its query, alongside the prefix match for the rest.
			if ( false !== strpos( $slug, (string) $m ) || ( 'bundle-boss' === $m && false !== strpos( $slug, 'product_type=bundle' ) ) ) {
				return ( $i + 1 ) * 100;
			}
		}
		return 5000; // Unrecognised, before Freemius.
	};

	$decorated = array();
	foreach ( $submenu['bossmage'] as $idx => $row ) {
		$decorated[] = array( $rank( $row[2] ?? '' ), $idx, $row );
	}
	usort(
		$decorated,
		static function ( $a, $b ) {
			return ( $a[0] <=> $b[0] ) ?: ( $a[1] <=> $b[1] );
		}
	);

	// Tag each member group so the sidebar can show ownership: the first item of a
	// group (the plugin's landing) is the header, the rest are indented children.
	// Guarded against double-wrapping so a sibling running the same pass is a no-op.
	$sorted     = array();
	$prev_group = null;
	foreach ( $decorated as $d ) {
		$group = $d[0];
		$row   = $d[2];
		if ( $group >= 100 && $group < 9000 && false === strpos( (string) $row[0], 'bmg-' ) ) {
			$class  = ( $group !== $prev_group ) ? 'bmg-head' : 'bmg-sub';
			$row[0] = '<span class="' . $class . '">' . $row[0] . '</span>';
		}
		$prev_group = $group;
		$sorted[]   = $row;
	}
	$submenu['bossmage'] = array_values( $sorted ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- menu ordering only.
}

/**
 * Sidebar CSS for the grouped BossMage submenu: bold plugin headers, indented
 * children. Output once (guarded), inline, so it is present on every admin page
 * where the sidebar shows.
 */
add_action( 'admin_enqueue_scripts', 'bundle_boss_bossmage_menu_css' );

function bundle_boss_bossmage_menu_css(): void {
	// Two plugins draw the same sidebar, so only one may print the CSS. The old
	// guard was a shared BOSSMAGE_ constant, which is the prefix WordPress.org
	// objected to in AddOnBoss's review, and AddOnBoss has since moved to its
	// own. So: stand down if AddOnBoss has already printed it, otherwise print
	// and mark it with a name this plugin owns. Whichever runs first wins, and
	// neither has to know the other's version.
	if ( defined( 'ADDON_BOSS_MENU_CSS_DONE' ) || defined( 'BUNDLE_BOSS_MENU_CSS_DONE' ) ) {
		return;
	}
	define( 'BUNDLE_BOSS_MENU_CSS_DONE', true );
	// Handed to WordPress rather than echoed as a raw <style> tag. The tag was
	// this plugin printing markup that is WordPress's to build, and it is the
	// finding AddOnBoss was given in review, so it is the same fault sitting
	// here unreported. Ridden in on core's own admin-menu stylesheet, which is
	// on every admin screen, so two rules about the admin menu need no
	// stylesheet of their own.
	wp_add_inline_style(
		'admin-menu',
		'#adminmenu #toplevel_page_bossmage .wp-submenu .bmg-head{font-weight:600;}'
		. '#adminmenu #toplevel_page_bossmage .wp-submenu .bmg-sub{padding-left:14px;display:inline-block;opacity:.92;}'
	);
}

/**
 * Which BossMage plugins are running, worked out rather than announced.
 *
 * This used to be a filter, `bossmage_family_members`, that every family plugin
 * added itself to. Two things killed that. WordPress.org raised the `bossmage`
 * prefix in AddOnBoss's review, and a shared hook name in the public namespace
 * is exactly the shape they object to. And a filter only works while both sides
 * agree on it: AddOnBoss stopped registering when it dropped the prefix, so this
 * hub quietly went back to listing BundleBoss on its own, on the very page whose
 * job is to show the family.
 *
 * Detection has neither problem. Each plugin is recognised by something that is
 * unambiguously its own, no name has to be agreed between them, and the answer
 * is right whatever version of the sibling is installed, including versions that
 * predate this file.
 *
 * @param bool|null $addon_boss_here Override for tests. Null asks the real
 *                                   question. Passed rather than defined,
 *                                   because a test that define()s a constant
 *                                   changes it for every test after it, and
 *                                   PositionsAreAddOnBossTest asserts that
 *                                   constant is absent.
 * @return array<string,array> keyed by plugin slug, in reading order.
 */
function bundle_boss_family_members( ?bool $addon_boss_here = null ): array {
	$members = array();

	if ( null === $addon_boss_here ) {
		$addon_boss_here = defined( 'ADDON_BOSS_VERSION' );
	}

	$members['bundle-boss'] = array(
		'name'   => 'BundleBoss',
		'badge'  => 'BB',
		'icon'   => function_exists( 'bundle_boss_menu_icon' ) ? bundle_boss_menu_icon() : '',
		'accent' => 'linear-gradient(135deg,#ff735f,#c1227c)',
		'desc'   => __( 'Configurable product bundles, build-a-box, and quantity-break pricing.', 'bundle-boss' ),
		'links'  => array(
			__( 'Bundles', 'bundle-boss' )         => admin_url( 'edit.php?post_type=product&product_type=bundle' ),
			__( 'Create a bundle', 'bundle-boss' ) => admin_url( 'admin.php?page=bundle-boss-wizard' ),
			__( 'Tools', 'bundle-boss' )           => admin_url( 'admin.php?page=bundle-boss' ),
		),
	);

	// AddOnBoss, when it is running alongside. Its version constant is defined
	// by its main plugin file in both the free and the paid build, so this sees
	// every AddOnBoss there is, and it is a name AddOnBoss owns outright.
	if ( $addon_boss_here ) {
		$members['addon-boss'] = array(
			'name'   => 'AddOnBoss',
			'badge'  => 'AO',
			'accent' => 'linear-gradient(135deg,#2547b0,#ea5a2b)',
			'desc'   => __( 'Product options, custom fields, personalisation and add-ons on any product.', 'bundle-boss' ),
			'links'  => array(
				__( 'Option sets', 'bundle-boss' ) => admin_url( 'admin.php?page=addon-boss-option-sets' ),
				__( 'Positions', 'bundle-boss' )   => admin_url( 'admin.php?page=addon-boss-positions' ),
				__( 'AddOnBoss', 'bundle-boss' )   => admin_url( 'admin.php?page=addon-boss' ),
			),
		);
	}

	return $members;
}

/**
 * The Home hub: a card per installed family plugin with its quick links. Reads
 * only what plugins registered, so it is correct whether one or several are
 * active, and shows no promo (the free build never nudges).
 */
function bundle_boss_render_bossmage_hub(): void {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$members = bundle_boss_family_members();
	?>
	<div class="wrap bossmage-hub">
		<h1><?php esc_html_e( 'BossMage', 'bundle-boss' ); ?></h1>
		<p class="bossmage-hub__tag"><?php esc_html_e( 'Your commerce toolkit, in one place.', 'bundle-boss' ); ?></p>

		<div class="bossmage-hub__grid">
			<?php foreach ( $members as $member ) : ?>
				<div class="bossmage-hub__card">
					<div class="bossmage-hub__head">
						<?php if ( ! empty( $member['icon'] ) ) : ?>
							<span class="bossmage-hub__logo"><img src="<?php echo esc_attr( $member['icon'] ); ?>" alt="" width="30" height="30"></span>
						<?php else : ?>
							<span class="bossmage-hub__badge" style="background:<?php echo esc_attr( $member['accent'] ?? '#20408f' ); ?>"><?php echo esc_html( $member['badge'] ?? '' ); ?></span>
						<?php endif; ?>
						<h2><?php echo esc_html( $member['name'] ?? '' ); ?></h2>
						<span class="bossmage-hub__active"><?php echo esc_html( _x( 'Active', 'a plugin of the family is installed and switched on', 'bundle-boss' ) ); ?></span>
					</div>
					<?php if ( ! empty( $member['desc'] ) ) : ?>
						<p class="bossmage-hub__desc"><?php echo esc_html( $member['desc'] ); ?></p>
					<?php endif; ?>
					<?php if ( ! empty( $member['links'] ) && is_array( $member['links'] ) ) : ?>
						<?php
						// A member may describe its doors (link_descs, keyed by the
						// link's label) so two same-looking links stop reading
						// identical. Optional and additive: a member without them
						// keeps the plain chips. Mirrors the AddOnBoss sibling copy.
						$bmg_link_descs = ( ! empty( $member['link_descs'] ) && is_array( $member['link_descs'] ) ) ? $member['link_descs'] : array();
						?>
						<div class="bossmage-hub__links<?php echo $bmg_link_descs ? ' bossmage-hub__links--rows' : ''; ?>">
							<?php foreach ( $member['links'] as $label => $url ) : ?>
								<?php if ( isset( $bmg_link_descs[ $label ] ) ) : ?>
									<div class="bossmage-hub__link">
										<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
										<span class="bossmage-hub__linkdesc"><?php echo esc_html( $bmg_link_descs[ $label ] ); ?></span>
									</div>
								<?php else : ?>
									<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
								<?php endif; ?>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
	</div>

	<style>
		.bossmage-hub__tag { color:#646970; font-size:14px; margin:2px 0 20px; }
		.bossmage-hub__grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(300px,1fr)); gap:16px; max-width:920px; }
		.bossmage-hub__card { background:#fff; border:1px solid #dcdcde; border-radius:10px; padding:16px 18px; }
		.bossmage-hub__head { display:flex; align-items:center; gap:11px; margin-bottom:8px; }
		.bossmage-hub__badge { width:32px; height:32px; border-radius:8px; display:flex; align-items:center; justify-content:center; color:#fff; font-weight:800; font-size:13px; }
		.bossmage-hub__logo { width:34px; height:34px; border-radius:8px; background:#f6f7fb; border:1px solid #e3e5ea; display:flex; align-items:center; justify-content:center; flex:0 0 34px; }
		.bossmage-hub__logo img { width:26px; height:26px; display:block; }
		.bossmage-hub__head h2 { margin:0; font-size:16px; padding:0; }
		.bossmage-hub__active { margin-left:auto; font-size:11px; font-weight:600; color:#2f8a5b; }
		.bossmage-hub__desc { color:#50575e; font-size:13px; margin:0 0 12px; }
		.bossmage-hub__links { display:flex; flex-wrap:wrap; gap:8px; }
		.bossmage-hub__links a { font-size:12.5px; font-weight:600; text-decoration:none; color:#20408f; background:rgba(32,64,143,.08); border:1px solid rgba(32,64,143,.16); padding:5px 11px; border-radius:7px; }
		.bossmage-hub__links--rows { flex-direction:column; align-items:flex-start; gap:9px; }
		.bossmage-hub__link { display:flex; align-items:baseline; gap:9px; flex-wrap:wrap; }
		.bossmage-hub__linkdesc { font-size:12px; color:#646970; }
	</style>
	<?php
}
