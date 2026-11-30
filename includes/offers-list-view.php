<?php
/**
 * The Offers list's toolbar, rows and pages, drawn as one pane
 * (#bb-offers-pane) that the list's script swaps in place when a filter,
 * a page or an action changes it: the page never reloads or jumps.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/** The list's state from the address: s, ost, otype, opaged, per_page. */
function bundle_boss_offers_request(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only view of the list.
	return array(
		's'        => sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ),
		'status'   => sanitize_key( wp_unslash( $_GET['ost'] ?? 'all' ) ),
		'type'     => sanitize_key( wp_unslash( $_GET['otype'] ?? '' ) ),
		'paged'    => absint( $_GET['opaged'] ?? 1 ),
		'per_page' => bundle_boss_offers_per_page( isset( $_GET['per_page'] ) ? absint( $_GET['per_page'] ) : null ),
	);
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}

/** A link to the list with the current state, changed by $over. */
function bundle_boss_offers_url( array $v, array $over = array() ): string {
	$args = array( 'page' => 'bundle-boss', 'tab' => 'offers', 'per_page' => $v['per_page'] );
	if ( '' !== $v['s'] ) {
		$args['s'] = $v['s'];
	}
	if ( 'all' !== $v['status'] ) {
		$args['ost'] = $v['status'];
	}
	if ( '' !== $v['type'] ) {
		$args['otype'] = $v['type'];
	}
	return add_query_arg( array_filter( array_merge( $args, $over ), static function ( $x ) { return '' !== $x && null !== $x; } ), admin_url( 'admin.php' ) );
}

/** The toolbar: search, the type filter, the status chips, the bulk bar. */
function bundle_boss_offers_toolbar( array $v ): void {
	$words = (array) apply_filters( 'bundle_boss_offer_type_words', array( 'same' => __( 'Buy one, get one', 'bundle-boss' ) ) );
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bb-offers-toolbar" data-bb-offers-form>
		<input type="hidden" name="page" value="bundle-boss">
		<input type="hidden" name="tab" value="offers">
		<input type="hidden" name="per_page" value="<?php echo esc_attr( (string) $v['per_page'] ); ?>">
		<?php if ( 'all' !== $v['status'] ) : ?><input type="hidden" name="ost" value="<?php echo esc_attr( $v['status'] ); ?>"><?php endif; ?>
		<label class="bb-offers-search">
			<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M16 16l4.5 4.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
			<input type="search" name="s" value="<?php echo esc_attr( $v['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search offers by name, product, category, tag or brand', 'bundle-boss' ); ?>" aria-label="<?php esc_attr_e( 'Search offers', 'bundle-boss' ); ?>" data-bb-offers-search>
		</label>
		<button type="submit" class="screen-reader-text"><?php esc_html_e( 'Search', 'bundle-boss' ); ?></button>
		<?php if ( count( $v['types'] ) > 1 || '' !== $v['type'] ) : ?>
			<label class="bb-offers-typef"><span class="screen-reader-text"><?php esc_html_e( 'Type', 'bundle-boss' ); ?></span>
				<select name="otype" data-bb-offers-type>
					<option value=""><?php echo esc_html( sprintf( /* translators: %s: how many offers */ __( 'All types (%s)', 'bundle-boss' ), number_format_i18n( array_sum( $v['types'] ) ) ) ); ?></option>
					<?php foreach ( $v['types'] as $k => $n ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>"<?php selected( $v['type'], $k ); ?>><?php echo esc_html( ( $words[ $k ] ?? __( 'Offer', 'bundle-boss' ) ) . ' (' . number_format_i18n( $n ) . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		<?php endif; ?>
	</form>
	<nav class="bb-offers-chips" aria-label="<?php esc_attr_e( 'Offers by status', 'bundle-boss' ); ?>">
		<?php foreach ( bundle_boss_offer_buckets() as $k => $label ) : ?>
			<?php if ( 'all' !== $k && 0 === $v['counts'][ $k ] && $k !== $v['status'] ) { continue; } ?>
			<a href="<?php echo esc_url( bundle_boss_offers_url( $v, array( 'ost' => 'all' === $k ? null : $k, 'opaged' => null ) ) ); ?>" class="bb-offers-chip<?php echo $k === $v['status'] ? ' is-on' : ''; ?>"<?php echo $k === $v['status'] ? ' aria-current="page"' : ''; ?> data-bb-offers-nav><?php echo esc_html( $label ); ?> <span><?php echo esc_html( number_format_i18n( $v['counts'][ $k ] ) ); ?></span></a>
		<?php endforeach; ?>
	</nav>
	<p class="bb-offers-hint" data-bb-offers-hint hidden><?php echo esc_html( sprintf( /* translators: %s: how many offers the list holds */ __( 'Filtering this page. Press Enter to search all %s offers.', 'bundle-boss' ), number_format_i18n( $v['total'] ) ) ); ?></p>
	<?php
}

/** The bulk bar over the table: select all, then one action for every ticked row. */
function bundle_boss_offers_bulkbar( array $v ): void {
	$acts = 'archived' === $v['status']
		? array( 'restore' => __( 'Restore', 'bundle-boss' ), 'delete' => __( 'Delete for good', 'bundle-boss' ) )
		: array( 'pause' => __( 'Pause', 'bundle-boss' ), 'run' => __( 'Run', 'bundle-boss' ), 'archive' => __( 'Archive', 'bundle-boss' ) );
	?>
	<div class="bb-offers-bulk" data-bb-offers-bulk>
		<label class="bb-offers-all"><input type="checkbox" data-bb-offers-all aria-label="<?php esc_attr_e( 'Select every offer on this page', 'bundle-boss' ); ?>"><span data-bb-offers-picked><?php esc_html_e( 'Select', 'bundle-boss' ); ?></span></label>
		<span class="bb-offers-acts" data-bb-offers-acts hidden>
			<?php foreach ( $acts as $k => $label ) : ?>
				<button type="button" class="button<?php echo 'delete' === $k ? ' is-danger' : ''; ?>" data-bb-bulk="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></button>
			<?php endforeach; ?>
		</span>
		<span class="bb-offers-sure" data-bb-offers-sure hidden>
			<span data-bb-offers-sure-say></span>
			<button type="button" class="button is-danger" data-bb-sure="yes"><?php esc_html_e( 'Delete for good', 'bundle-boss' ); ?></button>
			<button type="button" class="button" data-bb-sure="no"><?php esc_html_e( 'Cancel', 'bundle-boss' ); ?></button>
		</span>
	</div>
	<?php
}

/** One row's menu: Archive, or Restore and Delete once archived. */
function bundle_boss_offers_rowmenu( array $r ): string {
	if ( empty( $r['id'] ) ) {
		return '';
	}
	$items = 'archived' === $r['bucket']
		? array( 'restore' => __( 'Restore', 'bundle-boss' ), 'delete' => __( 'Delete for good', 'bundle-boss' ) )
		: array( 'archive' => __( 'Archive', 'bundle-boss' ) );
	$h  = '<span class="bb-offers-menu"><button type="button" class="bb-offers-more" aria-haspopup="true" aria-expanded="false" aria-label="' . esc_attr( sprintf( /* translators: %s: the offer */ __( 'More for %s', 'bundle-boss' ), $r['what'] ) ) . '">';
	$h .= '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg></button><span class="bb-offers-pop" role="menu" hidden>';
	foreach ( $items as $k => $label ) {
		$h .= '<button type="button" role="menuitem" data-bb-do="' . esc_attr( $k ) . '"' . ( 'delete' === $k ? ' class="is-danger"' : '' ) . '>' . esc_html( $label ) . '</button>';
	}
	return $h . '</span></span>';
}

/** The table of offers on this page. */
function bundle_boss_offers_table( array $v ): void {
	?>
	<table class="bb-offers-table">
		<thead><tr>
			<th scope="col" class="bb-offers-cb"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'bundle-boss' ); ?></span></th>
			<th scope="col"><?php esc_html_e( 'Offer', 'bundle-boss' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Type', 'bundle-boss' ); ?></th>
			<th scope="col"><?php esc_html_e( 'On', 'bundle-boss' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Status', 'bundle-boss' ); ?></th>
			<th scope="col" class="bb-offers-swh"><?php esc_html_e( 'On/off', 'bundle-boss' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $v['rows'] as $r ) : ?>
			<tr data-offer-row="<?php echo esc_attr( (string) $r['id'] ); ?>" data-search="<?php echo esc_attr( $r['search'] ); ?>" data-bucket="<?php echo esc_attr( $r['bucket'] ); ?>">
				<td class="bb-offers-cb"><input type="checkbox" value="<?php echo esc_attr( (string) $r['id'] ); ?>" data-bb-offers-pick aria-label="<?php echo esc_attr( sprintf( /* translators: %s: the offer */ __( 'Select %s', 'bundle-boss' ), $r['what'] ) ); ?>"></td>
				<td class="bb-offers-what" data-label="<?php esc_attr_e( 'Offer', 'bundle-boss' ); ?>">
					<?php if ( ! empty( $r['edit'] ) ) : ?><a href="<?php echo esc_url( $r['edit'] ); ?>"><?php echo esc_html( $r['what'] ); ?></a><?php else : ?><?php echo esc_html( $r['what'] ); ?><?php endif; ?>
				</td>
				<td class="bb-offers-type" data-label="<?php esc_attr_e( 'Type', 'bundle-boss' ); ?>"><?php echo esc_html( $r['type'] ); ?></td>
				<td data-label="<?php esc_attr_e( 'On', 'bundle-boss' ); ?>"><?php echo esc_html( $r['on'] ); ?><small><?php echo esc_html( $r['note'] ); ?></small></td>
				<td data-label="<?php esc_attr_e( 'Status', 'bundle-boss' ); ?>"><span class="bb-offer-st is-<?php echo esc_attr( $r['st'] ); ?>"><?php echo esc_html( $r['status'] ); ?></span></td>
				<td class="bb-offers-sw">
					<?php if ( 'archived' !== $r['bucket'] && ! empty( $r['id'] ) ) : ?>
						<button type="button" class="bb-offer-switch" role="switch" aria-checked="<?php echo $r['switch'] ? 'true' : 'false'; ?>" data-offer="<?php echo esc_attr( (string) $r['id'] ); ?>" aria-label="<?php echo esc_attr( $r['what'] ); ?>"><span class="bb-offer-switch-track" aria-hidden="true"></span><span class="bb-offer-switch-lab" data-on="<?php esc_attr_e( 'On', 'bundle-boss' ); ?>" data-off="<?php esc_attr_e( 'Off', 'bundle-boss' ); ?>"><?php echo $r['switch'] ? esc_html__( 'On', 'bundle-boss' ) : esc_html__( 'Off', 'bundle-boss' ); ?></span></button>
					<?php endif; ?>
					<?php echo bundle_boss_offers_rowmenu( $r ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/** Under the table: how many, per page (remembered), and the pages. */
function bundle_boss_offers_pager( array $v ): void {
	echo '<div class="bb-offers-nav"><span class="bb-offers-count" aria-live="polite">' . esc_html( sprintf( /* translators: %s: how many offers */ _n( '%s offer', '%s offers', $v['total'], 'bundle-boss' ), number_format_i18n( $v['total'] ) ) ) . '</span>';
	echo '<span class="bb-offers-pp">' . esc_html__( 'Per page', 'bundle-boss' ) . '<span class="bb-offers-ppsegs">';
	foreach ( array( 10, 25, 50, 100 ) as $n ) {
		echo '<a href="' . esc_url( bundle_boss_offers_url( $v, array( 'per_page' => $n, 'opaged' => null ) ) ) . '" data-bb-offers-nav' . ( $n === $v['per_page'] ? ' class="is-on" aria-current="true"' : '' ) . '>' . (int) $n . '</a>';
	}
	echo '</span></span>';
	if ( $v['pages'] > 1 ) {
		$links = paginate_links(
			array(
				'base'      => str_replace( '999999999', '%#%', esc_url_raw( bundle_boss_offers_url( $v, array( 'opaged' => 999999999 ) ) ) ),
				'format'    => '',
				'current'   => (int) $v['paged'],
				'total'     => (int) $v['pages'],
				'mid_size'  => 2,
				'prev_text' => '&lsaquo;',
				'next_text' => '&rsaquo;',
			)
		);
		if ( $links ) {
			echo '<span class="bb-offers-pages" data-bb-offers-pages>' . wp_kses_post( $links ) . '</span>';
		}
	}
	echo '</div>';
}

/** The bundles' own Buy X, get Y, folded, and searched like the rest. */
function bundle_boss_offers_bundles( array $v ): void {
	if ( ! $v['bundles'] ) {
		return;
	}
	?>
	<details class="bb-offers-bundles"<?php echo '' !== $v['s'] ? ' open' : ''; ?>>
		<summary>
			<?php echo esc_html( sprintf( /* translators: %d: how many bundles run their own Buy X, get Y */ _n( 'Inside bundles · %d', 'Inside bundles · %d', count( $v['bundles'] ), 'bundle-boss' ), count( $v['bundles'] ) ) ); ?>
			<span><?php esc_html_e( 'A bundle\'s own Buy X, get Y is set in its Bundle Promotions tab.', 'bundle-boss' ); ?></span>
		</summary>
		<table class="bb-offers-table is-bundles">
			<tbody>
			<?php foreach ( $v['bundles'] as $r ) : ?>
				<tr data-search="<?php echo esc_attr( strtolower( $r['on'] . ' ' . $r['what'] ) ); ?>">
					<td class="bb-offers-what"><?php if ( ! empty( $r['edit'] ) ) : ?><a href="<?php echo esc_url( $r['edit'] ); ?>"><?php echo esc_html( $r['on'] ); ?></a><?php else : ?><?php echo esc_html( $r['on'] ); ?><?php endif; ?></td>
					<td><?php echo esc_html( $r['what'] ); ?></td>
					<td><span class="bb-offer-st is-<?php echo esc_attr( $r['st'] ); ?>"><?php echo esc_html( $r['status'] ); ?></span></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</details>
	<?php
}

/** The whole pane: toolbar, bulk bar, rows or the no-match line, pages, bundles. */
function bundle_boss_offers_pane( array $v ): void {
	echo '<div id="bb-offers-pane" data-url="' . esc_url( bundle_boss_offers_url( $v, array( 'opaged' => $v['paged'] > 1 ? $v['paged'] : null ) ) ) . '">';
	bundle_boss_offers_toolbar( $v );
	if ( $v['rows'] ) {
		bundle_boss_offers_bulkbar( $v );
		bundle_boss_offers_table( $v );
		echo '<p class="bb-offers-none" data-bb-offers-none hidden>' . esc_html__( 'No offers on this page match. Press Enter to search them all.', 'bundle-boss' ) . '</p>';
	} else {
		echo '<p class="bb-offers-none">' . esc_html__( 'No offers match.', 'bundle-boss' ) . ' <a href="' . esc_url( bundle_boss_offers_url( array_merge( $v, array( 's' => '', 'type' => '', 'status' => 'all' ) ) ) ) . '" data-bb-offers-nav>' . esc_html__( 'Clear the search to see them all.', 'bundle-boss' ) . '</a></p>';
	}
	bundle_boss_offers_pager( $v );
	echo '<p class="bb-offers-note">' . esc_html__( 'Offers for one product are set on that product, in its BundleBoss tab, and listed here too: pause any of them here.', 'bundle-boss' ) . '</p>';
	bundle_boss_offers_bundles( $v );
	echo '</div>';
}
