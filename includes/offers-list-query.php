<?php
/**
 * The Offers list's search, filters, archive and pages.
 *
 * Archived is a post status (bb_archived), not a flag: every query that asks
 * for published offers (the engine's index above all) leaves archived ones
 * out by itself, so nothing archived can run by a check someone forgot.
 * Archiving switches an offer off; restoring brings it back paused.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'bundle_boss_offer_register_archived', 11 );

function bundle_boss_offer_register_archived() {
	register_post_status(
		'bb_archived',
		array(
			'label'                     => _x( 'Archived', 'offer status', 'bundle-boss' ),
			'public'                    => false,
			'internal'                  => true,
			'exclude_from_search'       => true,
			'show_in_admin_all_list'    => false,
			'show_in_admin_status_list' => false,
		)
	);
}

/** The status buckets, in the order the chips show them. */
function bundle_boss_offer_buckets(): array {
	return array(
		'all'       => __( 'All', 'bundle-boss' ),
		'running'   => __( 'Running', 'bundle-boss' ),
		'scheduled' => __( 'Scheduled', 'bundle-boss' ),
		'paused'    => __( 'Paused', 'bundle-boss' ),
		'ended'     => __( 'Ended', 'bundle-boss' ),
		'archived'  => __( 'Archived', 'bundle-boss' ),
	);
}

/** Which bucket an offer sits in. */
function bundle_boss_offer_bucket( array $o, string $post_status ): string {
	if ( 'bb_archived' === $post_status ) {
		return 'archived';
	}
	$st = bundle_boss_offer_status( $o )[0];
	return array( 'active' => 'running', 'starts' => 'scheduled', 'ended' => 'ended' )[ $st ] ?? 'paused';
}

/** Every word a search can find an offer by: its name, kind, products and what it covers. */
function bundle_boss_offer_search_text( array $o, array $row ): string {
	$words = array( $row['what'], $row['type'], $row['on'], bundle_boss_offer_label( $o ) );
	foreach ( array_merge( array( (int) $o['product'], (int) $o['gift'] ), array_map( 'intval', (array) $o['gifts'] ) ) as $pid ) {
		$words[] = bundle_boss_offer_name_once( 'product', $pid );
	}
	foreach ( (array) $o['buys'] as $b ) {
		$words[] = bundle_boss_offer_name_once( (string) ( $b[0] ?? '' ), (int) ( $b[1] ?? 0 ) );
	}
	foreach ( (array) ( $o['tiers'] ?? array() ) as $tier ) {
		foreach ( (array) ( $tier['gifts'] ?? array() ) as $g ) {
			$words[] = bundle_boss_offer_name_once( 'product', (int) ( $g['id'] ?? 0 ) );
		}
	}
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( bundle_boss_offer_plain( implode( ' ', array_filter( $words ) ) ) ) : strtolower( bundle_boss_offer_plain( implode( ' ', array_filter( $words ) ) ) );
}

/**
 * A product's, category's, tag's or brand's name, looked up once per request:
 * many offers name the same products, and the list reads every offer.
 */
function bundle_boss_offer_name_once( string $kind, int $id ): string {
	static $names = array();
	if ( $id <= 0 ) {
		return '';
	}
	$k = $kind . ':' . $id;
	if ( ! isset( $names[ $k ] ) ) {
		$name = '';
		if ( 'product' === $kind ) {
			$p    = wc_get_product( $id );
			$name = $p ? (string) $p->get_name() : '';
		} elseif ( function_exists( 'bundle_boss_offer_shop_tax' ) ) {
			$tax  = bundle_boss_offer_shop_tax( $kind );
			$t    = '' !== $tax ? get_term( $id, $tax ) : null;
			$name = ( $t && ! is_wp_error( $t ) ) ? (string) $t->name : '';
		}
		$names[ $k ] = $name;
	}
	return $names[ $k ];
}

/** True when every word of the search is somewhere in the text. */
function bundle_boss_offer_search_hit( string $text, string $q ): bool {
	$q = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $q ) ) : strtolower( trim( $q ) );
	foreach ( preg_split( '/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY ) as $w ) {
		if ( false === strpos( $text, $w ) ) {
			return false;
		}
	}
	return true;
}

/** Offers per page for this person: 10, 25, 50 or 100, remembered. */
function bundle_boss_offers_per_page( $asked = null ): int {
	$uid = get_current_user_id();
	if ( null !== $asked && in_array( (int) $asked, array( 10, 25, 50, 100 ), true ) ) {
		if ( $uid ) {
			update_user_meta( $uid, 'bundle_boss_offers_per_page', (int) $asked );
		}
		return (int) $asked;
	}
	$pp = $uid ? (int) get_user_meta( $uid, 'bundle_boss_offers_per_page', true ) : 0;
	return in_array( $pp, array( 10, 25, 50, 100 ), true ) ? $pp : 25;
}

/** Every offer this build lists, archived ones too, newest first: [ offer, post status ]. */
function bundle_boss_offers_listed(): array {
	$out   = array();
	$posts = get_posts(
		array(
			'post_type'     => 'bb_offer',
			'post_status'   => array( 'publish', 'bb_archived' ),
			'numberposts'   => -1,
			'orderby'       => 'ID',
			'order'         => 'DESC',
			'no_found_rows' => true,
		)
	);
	foreach ( $posts as $post ) {
		$o = bundle_boss_offer_get( (int) $post->ID );
		if ( ! $o ) {
			continue;
		}
		if ( bundle_boss_offer_listable( $o ) ) {
			$out[] = array( $o, $post->post_status );
		}
	}
	return $out;
}

/**
 * The list as asked for: searched, then counted by status and by type, then
 * narrowed by status and type, then cut into a page.
 *
 * @param array $args s, status, type, paged, per_page.
 */
function bundle_boss_offers_view( array $args ): array {
	$args    = array_merge( array( 's' => '', 'status' => 'all', 'type' => '', 'paged' => 1, 'per_page' => 25 ), $args );
	$buckets = bundle_boss_offer_buckets();
	$status  = isset( $buckets[ $args['status'] ] ) ? $args['status'] : 'all';
	$q       = trim( (string) $args['s'] );
	$found   = array();
	$all     = bundle_boss_offers_listed();
	foreach ( $all as list( $o, $ps ) ) {
		$row           = bundle_boss_offer_row( $o );
		$row['bucket'] = bundle_boss_offer_bucket( $o, $ps );
		$row['kind']   = bundle_boss_offer_kind( $o );
		$row['search'] = bundle_boss_offer_search_text( $o, $row );
		if ( 'archived' === $row['bucket'] ) {
			$row['st']     = 'archived';
			$row['status'] = __( 'Archived', 'bundle-boss' );
		}
		if ( '' === $q || bundle_boss_offer_search_hit( $row['search'], $q ) ) {
			$found[] = $row;
		}
	}
	$counts = array_fill_keys( array_keys( $buckets ), 0 );
	$types  = array();
	foreach ( $found as $r ) {
		$in_type = '' === $args['type'] || $r['kind'] === $args['type'];
		if ( $in_type ) {
			$counts[ $r['bucket'] ]++;
			if ( 'archived' !== $r['bucket'] ) {
				$counts['all']++;
			}
		}
		$in_status = 'all' === $status ? 'archived' !== $r['bucket'] : $r['bucket'] === $status;
		if ( $in_status ) {
			$types[ $r['kind'] ] = ( $types[ $r['kind'] ] ?? 0 ) + 1;
		}
	}
	$rows = array_values(
		array_filter(
			$found,
			static function ( $r ) use ( $status, $args ) {
				$in_status = 'all' === $status ? 'archived' !== $r['bucket'] : $r['bucket'] === $status;
				return $in_status && ( '' === $args['type'] || $r['kind'] === $args['type'] );
			}
		)
	);
	$pp    = in_array( (int) $args['per_page'], array( 10, 25, 50, 100 ), true ) ? (int) $args['per_page'] : 25;
	$pages = max( 1, (int) ceil( count( $rows ) / $pp ) );
	$paged = min( $pages, max( 1, (int) $args['paged'] ) );
	$extra = array();
	foreach ( (array) apply_filters( 'bundle_boss_offers_list_extra', array() ) as $r ) {
		if ( '' === $q || bundle_boss_offer_search_hit( function_exists( 'mb_strtolower' ) ? mb_strtolower( $r['on'] . ' ' . $r['what'] ) : strtolower( $r['on'] . ' ' . $r['what'] ), $q ) ) {
			$extra[] = $r;
		}
	}
	return array(
		's'        => $q,
		'status'   => $status,
		'type'     => (string) $args['type'],
		'counts'   => $counts,
		'types'    => $types,
		'total'    => count( $rows ),
		'any'      => (bool) $all,
		'rows'     => array_slice( $rows, ( $paged - 1 ) * $pp, $pp ),
		'paged'    => $paged,
		'pages'    => $pages,
		'per_page' => $pp,
		'bundles'  => $extra,
	);
}

/** Archive, restore, pause, run or delete one offer. Delete only from Archived. Returns true when done. */
function bundle_boss_offer_apply( int $id, string $do ): bool {
	$o = bundle_boss_offer_get( $id );
	if ( ! $o ) {
		return false;
	}
	$archived = 'bb_archived' === get_post_status( $id );
	switch ( $do ) {
		case 'archive':
			$o['on'] = false;
			bundle_boss_offer_save( $o, $id );
			wp_update_post( array( 'ID' => $id, 'post_status' => 'bb_archived' ) );
			break;
		case 'restore':
			$o['on'] = false; // back, paused: the shop decides when it runs again
			wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
			bundle_boss_offer_save( $o, $id );
			break;
		case 'pause':
		case 'run':
			if ( $archived ) {
				return false;
			}
			$o['on'] = 'run' === $do;
			bundle_boss_offer_save( $o, $id );
			break;
		case 'delete':
			if ( ! $archived ) {
				return false;
			}
			if ( 'product' === $o['scope'] && (int) get_post_meta( (int) $o['product'], '_bb_offer_id', true ) === $id ) {
				delete_post_meta( (int) $o['product'], '_bb_offer_id' );
			}
			wp_delete_post( $id, true );
			break;
		default:
			return false;
	}
	bundle_boss_offer_reindex();
	return true;
}

add_action( 'wp_ajax_bundle_boss_offers_do', 'bundle_boss_offers_ajax_do' );

/** One offer or many (bulk): archive, restore, pause, run, delete. */
function bundle_boss_offers_ajax_do() {
	check_ajax_referer( 'bundle_boss_offer_toggle', 'nonce' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'bundle-boss' ) ), 403 );
	}
	$do  = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	$ids = array_slice( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['offers'] ?? array() ) ) ), 0, 500 );
	$n   = 0;
	foreach ( $ids as $id ) {
		$n += bundle_boss_offer_apply( (int) $id, $do ) ? 1 : 0;
	}
	$say = array(
		/* translators: %d: how many offers */
		'archive' => _n( '%d offer archived.', '%d offers archived.', $n, 'bundle-boss' ),
		/* translators: %d: how many offers */
		'restore' => _n( '%d offer restored, paused.', '%d offers restored, paused.', $n, 'bundle-boss' ),
		/* translators: %d: how many offers */
		'pause'   => _n( '%d offer paused.', '%d offers paused.', $n, 'bundle-boss' ),
		/* translators: %d: how many offers */
		'run'     => _n( '%d offer running.', '%d offers running.', $n, 'bundle-boss' ),
		/* translators: %d: how many offers */
		'delete'  => _n( '%d offer deleted.', '%d offers deleted.', $n, 'bundle-boss' ),
	);
	wp_send_json_success( array( 'done' => $n, 'say' => sprintf( $say[ $do ] ?? '%d', $n ) ) );
}
