<?php
/**
 * Downloadable components.
 *
 * A bundle's components live as metadata on a single order line, so
 * WooCommerce's own download machinery — which only walks real line
 * items — never sees them. Without help, a bundle containing a
 * downloadable product (a licence key file, an ebook, software) would
 * charge for the file and never deliver it. This file makes digital
 * components first-class:
 *
 *  - Permissions: when core grants download permissions for an order
 *    (on paid statuses, honouring the grant-after-payment setting and
 *    the granted-once flag), the same grant runs for every
 *    downloadable component. Download limits and expiry come from
 *    each component product's own settings; limits multiply by the
 *    number of units in the order, exactly like core.
 *  - Visibility: core's emails, thank-you page and view-order screen
 *    list only line-item downloads, so component files are rendered
 *    there separately — the customer never has to guess that
 *    My Account → Downloads exists.
 *
 * Revocation needs no code of its own: WooCommerce checks the order
 * status whenever downloads are listed or fetched, so refunds and
 * cancellations cut access to component files exactly as they do for
 * plain products.
 */

defined( 'ABSPATH' ) || exit;

// -----------------------------------------------------------------
// Grant file permissions for downloadable components.
// Runs off core's own grant action, inheriting its timing (paid
// statuses), its settings (grant after payment) and its only-once
// guard — so there is nothing to double-handle here.
// -----------------------------------------------------------------

add_action( 'woocommerce_grant_product_download_permissions', 'bundle_boss_grant_component_downloads' );

function bundle_boss_grant_component_downloads( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return;
	}

	foreach ( $order->get_items() as $item ) {
		$selections = $item->get_meta( '_bundle_boss_selections' );
		if ( empty( $selections ) || ! is_array( $selections ) ) {
			continue;
		}
		$line_qty = max( 1, (int) $item->get_quantity() );

		// Aggregate: product/variation id => units bought.
		$units = array();
		foreach ( $selections as $sel ) {
			$pid = ! empty( $sel['variation_id'] ) ? (int) $sel['variation_id'] : (int) ( $sel['product_id'] ?? 0 );
			if ( $pid ) {
				$units[ $pid ] = ( $units[ $pid ] ?? 0 ) + $line_qty;
			}
		}

		foreach ( $units as $pid => $qty ) {
			$component = wc_get_product( $pid );
			if ( ! $component || ! $component->exists() || ! $component->is_downloadable() ) {
				continue;
			}
			foreach ( array_keys( $component->get_downloads() ) as $download_id ) {
				wc_downloadable_file_permission( $download_id, $component, $order, $qty, $item );
			}
		}
	}
}

// -----------------------------------------------------------------
// The customer-facing list of component downloads for an order.
// -----------------------------------------------------------------

/**
 * Download rows for an order's bundle components.
 *
 * Reads the order's stored download permissions and keeps only those
 * belonging to products that are NOT line items — line-item downloads
 * are already rendered by core, so this is exactly the set core
 * misses. Returns [ [ 'name' => ..., 'url' => ... ], ... ].
 */
function bundle_boss_order_component_downloads( WC_Order $order ): array {
	if ( ! $order->is_download_permitted() ) {
		return array();
	}

	// Products core already covers: every line item (and variation).
	$line_pids = array();
	foreach ( $order->get_items() as $item ) {
		$line_pids[] = (int) $item->get_product_id();
		$line_pids[] = (int) $item->get_variation_id();
	}

	$data_store  = WC_Data_Store::load( 'customer-download' );
	$permissions = $data_store->get_downloads(
		array(
			'order_id' => $order->get_id(),
			'orderby'  => 'permission_id',
		)
	);

	$rows = array();
	foreach ( $permissions as $permission ) {
		$pid = (int) $permission->get_product_id();
		if ( in_array( $pid, $line_pids, true ) ) {
			continue;
		}
		$product = wc_get_product( $pid );
		if ( ! $product ) {
			continue;
		}

		$files = $product->get_downloads();
		$file  = $files[ $permission->get_download_id() ] ?? null;
		$name  = $file && $file->get_name() ? $file->get_name() : $product->get_name();

		$rows[] = array(
			'name' => $name,
			'url'  => add_query_arg(
				array(
					'download_file' => $pid,
					'order'         => $order->get_order_key(),
					'email'         => rawurlencode( $order->get_billing_email() ),
					'key'           => $permission->get_download_id(),
				),
				trailingslashit( home_url() )
			),
		);
	}

	return $rows;
}

// -----------------------------------------------------------------
// Thank-you page + My Account → view order.
// -----------------------------------------------------------------

add_action( 'woocommerce_order_details_after_order_table', 'bundle_boss_render_component_downloads' );

function bundle_boss_render_component_downloads( $order ) {
	$rows = bundle_boss_order_component_downloads( $order );
	if ( ! $rows ) {
		return;
	}
	?>
	<section class="woocommerce-order-downloads bundle-boss-component-downloads">
		<h2 class="woocommerce-order-downloads__title"><?php esc_html_e( 'Downloads in your bundle', 'bundle-boss' ); ?></h2>
		<ul>
			<?php foreach ( $rows as $row ) : ?>
				<li><a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $row['name'] ); ?></a></li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php
}

// -----------------------------------------------------------------
// Customer emails (order confirmation etc.).
// -----------------------------------------------------------------

add_action( 'woocommerce_email_after_order_table', 'bundle_boss_email_component_downloads', 10, 3 );

function bundle_boss_email_component_downloads( $order, $sent_to_admin, $plain_text ) {
	if ( $sent_to_admin || ! $order instanceof WC_Order ) {
		return;
	}
	$rows = bundle_boss_order_component_downloads( $order );
	if ( ! $rows ) {
		return;
	}

	if ( $plain_text ) {
		echo "\n" . esc_html( wp_strip_all_tags( __( 'Downloads in your bundle', 'bundle-boss' ) ) ) . "\n\n";
		foreach ( $rows as $row ) {
			echo esc_html( $row['name'] ) . ': ' . esc_url( $row['url'] ) . "\n";
		}
		echo "\n";
		return;
	}
	?>
	<h2 style="margin: 24px 0 8px;"><?php esc_html_e( 'Downloads in your bundle', 'bundle-boss' ); ?></h2>
	<ul style="margin: 0 0 24px; padding-left: 18px;">
		<?php foreach ( $rows as $row ) : ?>
			<li style="margin: 0 0 6px;"><a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $row['name'] ); ?></a></li>
		<?php endforeach; ?>
	</ul>
	<?php
}
