<?php
/**
 * Our storefront replies stay readable JSON, whatever else the shop prints.
 *
 * A shopper's add to cart (and every other storefront call of ours) is a
 * request to admin-ajax.php or wc-ajax that answers with JSON. Anything
 * printed into that reply before the JSON (a PHP notice or warning from
 * another plugin on a host that shows errors, a plugin or theme that echoes
 * on init, a blank line after a closing PHP tag) makes the whole body
 * unreadable to the browser: the shopper was told the add failed although the
 * bundle was in the cart.
 *
 * So each of these endpoints answers from inside its own output buffer. It
 * opens as soon as BundleBoss loads on such a request (plugins that load after
 * ours, and everything hooked to init, print into it) and again when the
 * endpoint itself starts. When the reply goes out, whatever is not the JSON is
 * dropped, and the first 500 characters of it are written to WooCommerce >
 * Status > Logs (source bundle-boss; the same text at most once an hour), so
 * the shop can see which plugin printed it.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/**
 * The admin-ajax actions a shopper's browser calls (wp_ajax_ and
 * wp_ajax_nopriv_). Every one answers with wp_send_json, so any other output
 * in their replies is stray. Pro's names are listed here too: this file loads
 * before Pro's, and a name with no endpoint behind it changes nothing.
 *
 * @return string[]
 */
function bundle_boss_guarded_ajax_actions(): array {
	return array(
		'bundle_boss_add_to_cart',
		'bundle_boss_update_line',
		'bundle_boss_refresh_nonce',
		'bundle_boss_fbt_frame',
		'bundle_boss_offer_now',
		'bundle_boss_offer_total',
		'bundle_boss_get_choice_candidates',
		'bundle_boss_get_qty_caps',
		'bundle_boss_get_choice_product_ui',
		'bundle_boss_offer_gift_add',
		'bundle_boss_upload',
	);
}

/**
 * The wc-ajax endpoints of ours a shopper's browser calls.
 *
 * @return string[]
 */
function bundle_boss_guarded_wc_ajax_actions(): array {
	return array( 'bb_cart_row_add', 'bb_gift_lines' );
}

/**
 * The guard's state for this request: the buffer level it opened (0 = none
 * open), the endpoint it serves, and whether the stray text was logged.
 *
 * @return array{level:int,action:string,logged:bool}
 */
function &bundle_boss_ajax_guard_state(): array {
	static $state = array(
		'level'  => 0,
		'action' => '',
		'logged' => false,
	);
	return $state;
}

/**
 * Open the guard's buffer, once per request.
 *
 * @param string $action The endpoint being served.
 */
function bundle_boss_ajax_guard_start( string $action ): void {
	$state = &bundle_boss_ajax_guard_state();
	if ( $state['level'] > 0 && ob_get_level() >= $state['level'] ) {
		return;
	}
	ob_start();
	$state['level']  = ob_get_level();
	$state['action'] = $action;
	$state['logged'] = false;
}

/** Hooked at priority 0 on each guarded endpoint, before its handler runs. */
function bundle_boss_ajax_guard_from_hook(): void {
	bundle_boss_ajax_guard_start( (string) preg_replace( '/^(wp_ajax_nopriv_|wp_ajax_|wc_ajax_)/', '', (string) current_action() ) );
}

/**
 * The endpoint of ours this request is for, or '' for any other request.
 * Read only to decide whether to buffer; each handler checks its own nonce.
 */
function bundle_boss_ajax_guarded_request(): string {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	if ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ) {
		$action = sanitize_key( wp_unslash( $_REQUEST['action'] ) );
		if ( in_array( $action, bundle_boss_guarded_ajax_actions(), true ) ) {
			return $action;
		}
	}
	if ( isset( $_GET['wc-ajax'] ) && is_string( $_GET['wc-ajax'] ) ) {
		$action = sanitize_key( wp_unslash( $_GET['wc-ajax'] ) );
		if ( in_array( $action, bundle_boss_guarded_wc_ajax_actions(), true ) ) {
			return $action;
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return '';
}

/**
 * How each of our replies begins: wp_send_json_success/_error, and the
 * fragments WooCommerce answers with after bb_cart_row_add.
 *
 * @return string[]
 */
function bundle_boss_ajax_reply_heads(): array {
	return array( '{"success":', '{"fragments":' );
}

/**
 * Split a reply into the stray text before the JSON and the JSON itself.
 * The JSON is the body's end, and it starts where one of our replies starts:
 * the earliest such point from which the rest decodes as a whole. Only those
 * points are tried, so no amount of other text (a dump full of braces) can
 * hide it. Null when the body does not end in a reply of ours.
 *
 * @param string $out Everything printed into the reply.
 * @return array{0:string,1:string}|null
 */
function bundle_boss_ajax_reply_split( string $out ): ?array {
	$body = rtrim( $out );
	if ( '' === $body || '}' !== substr( $body, -1 ) ) {
		return null;
	}
	$starts = array();
	foreach ( bundle_boss_ajax_reply_heads() as $head ) {
		for ( $at = strpos( $body, $head ); false !== $at; $at = strpos( $body, $head, $at + 1 ) ) {
			$starts[] = $at;
		}
	}
	sort( $starts );
	foreach ( $starts as $at ) {
		json_decode( substr( $body, $at ) );
		if ( JSON_ERROR_NONE === json_last_error() ) {
			return array( substr( $out, 0, $at ), substr( $out, $at ) );
		}
	}
	return null;
}

/**
 * Write the stray text to the shop's log, once per request, and the same
 * text from the same endpoint at most once an hour: a plugin that prints on
 * every request would otherwise write a line for every shopper's click.
 *
 * @param string $action The endpoint being served.
 * @param string $stray  What was printed besides the reply.
 */
function bundle_boss_ajax_log_stray( string $action, string $stray ): void {
	$state = &bundle_boss_ajax_guard_state();
	if ( $state['logged'] || ! function_exists( 'wc_get_logger' ) ) {
		return;
	}
	$state['logged'] = true;

	$text = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $stray ) ) );
	if ( '' === $text ) {
		$text = trim( $stray );
	}
	$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 500 ) : substr( $text, 0, 500 );

	// The log (and the note that it was written) must not print into the
	// reply it is protecting.
	ob_start();
	try {
		$seen = 'bundle_boss_stray_' . md5( $action . '|' . substr( $stray, 0, 200 ) );
		if ( false === get_transient( $seen ) ) {
			set_transient( $seen, 1, HOUR_IN_SECONDS );
			wc_get_logger()->warning(
				sprintf(
					/* translators: 1: the BundleBoss request, e.g. bundle_boss_add_to_cart; 2: the first 500 characters of the text another plugin or the theme printed. */
					__( 'Another plugin or the theme printed text into the BundleBoss reply to %1$s. BundleBoss removed it, so the shopper\'s request still worked. The text began: %2$s', 'bundle-boss' ),
					$action,
					$text
				),
				array( 'source' => 'bundle-boss' )
			);
		}
	} catch ( \Throwable $e ) {
		unset( $e ); // A log that cannot be written never costs the shopper the reply.
	}
	ob_end_clean();
}

/**
 * At the reply: close the guard's buffer (and any opened inside it), drop
 * whatever is not the JSON, log it, and print the JSON alone. A reply with no
 * JSON in it (a refused nonce answers -1 through wp_die) keeps only what
 * wp_die prints next; one that ends like JSON of a shape we do not know goes
 * out whole.
 */
function bundle_boss_ajax_guard_settle(): void {
	$state          = &bundle_boss_ajax_guard_state();
	$level          = $state['level'];
	$state['level'] = 0;
	if ( $level < 1 || ob_get_level() < $level ) {
		return;
	}
	// A buffer another plugin opened inside ours is closed by flushing it into
	// ours, so its handler still runs: a plugin that rewrites the reply (http
	// to https links, a CDN's addresses) keeps its changes. One that cannot be
	// closed stays, and so does ours: the reply goes out as printed, whole,
	// and the page finds our JSON at its end.
	while ( ob_get_level() > $level ) {
		$open = ob_get_level();
		@ob_end_flush(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a buffer that cannot be closed raises a notice, which would print into the reply.
		if ( ob_get_level() === $open ) {
			return;
		}
	}
	$all   = (string) ob_get_clean();
	$reply = bundle_boss_ajax_reply_split( $all );
	$stray = null === $reply ? $all : $reply[0];
	$keep  = null !== $reply ? $reply[1] : '';
	if ( null === $reply && '}' === substr( rtrim( $all ), -1 ) ) {
		// A body that may be a reply of a shape we do not know: it goes out
		// as it was. Nothing of a reply is ever dropped.
		$stray = '';
		$keep  = $all;
	}
	if ( '' !== trim( $stray ) ) {
		bundle_boss_ajax_log_stray( $state['action'], $stray );
	}
	if ( '' === $keep ) {
		return;
	}
	// WooCommerce writes the cart's cookies once more as the request ends
	// (its hash cookie was first set mid-add, before the totals), but only
	// while no output has gone out. With no buffer of the host's own
	// (output_buffering off), the reply would leave now and the browser keep
	// a hash that is not its cart's. Held in a buffer, it leaves after them.
	if ( 0 === ob_get_level() ) {
		ob_start();
	}
	echo $keep; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the JSON wp_send_json encoded, unchanged.
}

/**
 * Every reply of an ajax request ends in wp_die(): wp_send_json calls it
 * after printing, a refused nonce calls it with -1, admin-ajax calls it last.
 * While the guard is open, its handler settles the buffer first and then hands
 * over to the handler it found.
 *
 * @param callable $handler The ajax die handler in place.
 * @return callable
 */
function bundle_boss_ajax_guard_die_handler( $handler ) {
	$state = &bundle_boss_ajax_guard_state();
	if ( $state['level'] < 1 ) {
		return $handler;
	}
	return static function ( $message = '', $title = '', $args = array() ) use ( $handler ) {
		bundle_boss_ajax_guard_settle();
		return call_user_func( $handler, $message, $title, $args );
	};
}

foreach ( bundle_boss_guarded_ajax_actions() as $bundle_boss_guarded ) {
	add_action( 'wp_ajax_' . $bundle_boss_guarded, 'bundle_boss_ajax_guard_from_hook', 0 );
	add_action( 'wp_ajax_nopriv_' . $bundle_boss_guarded, 'bundle_boss_ajax_guard_from_hook', 0 );
}
foreach ( bundle_boss_guarded_wc_ajax_actions() as $bundle_boss_guarded ) {
	add_action( 'wc_ajax_' . $bundle_boss_guarded, 'bundle_boss_ajax_guard_from_hook', 0 );
}
unset( $bundle_boss_guarded );
add_filter( 'wp_die_ajax_handler', 'bundle_boss_ajax_guard_die_handler', PHP_INT_MAX );

// As early as BundleBoss loads: plugins that load after ours print here too.
if ( '' !== bundle_boss_ajax_guarded_request() ) {
	bundle_boss_ajax_guard_start( bundle_boss_ajax_guarded_request() );
}
