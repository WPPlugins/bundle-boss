<?php
/**
 * The offer in the product page's running total.
 *
 * AddOnBoss draws a running total under a product's options and under its
 * quantity grid, and asks other plugins (window.addonBossTotalAdjust) whether
 * anything changes it. An offer does: buy 2, get 1 half price takes £15 off
 * three hoodies at the till, and the page used to say £102 where the basket
 * charged £87.
 *
 * The figure is never worked out on the page. The basket works it out: the
 * shopper's basket is copied into a scratch cart, the page's choices are added
 * to it through the same path the Add button takes, the offers run as they do
 * on every basket change, and the saving is read off what changed. The real
 * basket, its session copy and its notices are not touched.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/** The most hoodies one look-ahead adds, and the most it tries for a nudge. */
const BUNDLE_BOSS_OFFER_TOTAL_MAX_QTY   = 999;
const BUNDLE_BOSS_OFFER_TOTAL_MAX_TRIES = 5;

/**
 * Take every hook an object registered off: one object, or every object of a
 * class (a cart's session is not reachable from the cart, so its hooks are
 * found by what they are).
 *
 * @param object|string $obj The object, or a class name.
 * @return array The hooks taken off, for bundle_boss_offer_rehook().
 */
function bundle_boss_offer_unhook( $obj ): array {
	global $wp_filter;
	$gone = array();
	foreach ( (array) $wp_filter as $tag => $hook ) {
		if ( ! $hook instanceof WP_Hook ) {
			continue;
		}
		foreach ( $hook->callbacks as $prio => $cbs ) {
			foreach ( $cbs as $cb ) {
				$on = is_array( $cb['function'] ) ? $cb['function'][0] : null;
				if ( is_object( $on ) && ( is_string( $obj ) ? $on instanceof $obj : $on === $obj ) ) {
					remove_action( $tag, $cb['function'], $prio );
					$gone[] = array( $tag, $cb['function'], $prio, (int) $cb['accepted_args'] );
				}
			}
		}
	}
	return $gone;
}

function bundle_boss_offer_rehook( array $gone ): void {
	foreach ( $gone as $h ) {
		add_action( $h[0], $h[1], $h[2], $h[3] );
	}
}

/**
 * One offer's units in the cart: free (or discounted) ones, and every unit by
 * the group the offer counts it in.
 *
 * @return array{free:int,groups:array<string,int>,freeg:array<string,int>,lines:array<string,array>}
 */
function bundle_boss_offer_units( array $o ): array {
	$out = array(
		'free'   => 0,
		'groups' => array(),
		'freeg'  => array(),
		'lines'  => array(),
	);
	foreach ( WC()->cart->get_cart() as $line ) {
		$m = bundle_boss_offer_gift_meta( $line );
		if ( $m ) {
			if ( (int) $m['id'] !== (int) $o['id'] ) {
				continue;
			}
			$out['free']       += (int) $line['quantity'];
			$g                  = bundle_boss_offer_group( $o, $line );
			$out['freeg'][ $g ] = ( $out['freeg'][ $g ] ?? 0 ) + (int) $line['quantity'];
		} elseif ( bundle_boss_offer_owner( $line ) !== (int) $o['id'] ) {
			continue;
		}
		$g                   = bundle_boss_offer_group( $o, $line );
		$out['groups'][ $g ] = ( $out['groups'][ $g ] ?? 0 ) + (int) $line['quantity'];
		$out['lines'][ $g ]  = $out['lines'][ $g ] ?? $line;
	}
	return $out;
}

/**
 * What a "same colour only" offer pairs a unit by, as the shopper reads it:
 * its colour on a grid ("Navy"), or its variation ("Navy, M"). Empty for an
 * offer that pairs anything with anything.
 */
function bundle_boss_offer_pair_name( array $o, array $line ): string {
	if ( 'same' !== ( $o['pairs'] ?? 'any' ) ) {
		return '';
	}
	if ( ! empty( $line['variation_id'] ) ) {
		$v = wc_get_product( (int) $line['variation_id'] );
		return $v instanceof WC_Product_Variation ? bundle_boss_offer_plain( wc_get_formatted_variation( $v, true, false, false ) ) : '';
	}
	$colour = bundle_boss_offer_grid_sets( (int) $line['product_id'] )['colour'];
	foreach ( (array) ( $line[ bundle_boss_offer_aob_keys()['opts'] ] ?? array() ) as $a ) {
		if ( is_array( $a ) && '' !== $colour && $colour === (string) ( $a['set'] ?? '' ) ) {
			return bundle_boss_offer_plain( (string) ( $a['label'] ?? '' ) );
		}
	}
	return '';
}

/**
 * Add the page's choices to a scratch copy of the basket (or to an empty one)
 * and see what the offer does.
 *
 * The add-to-cart action is silent meanwhile: nothing that listens for a real
 * add (a tracking pixel, bought together's extras, AddOnBoss replacing a line
 * being edited) hears a look-ahead. The offers run by hand instead.
 *
 * @param array    $o      The offer.
 * @param callable $add    Adds the page's choices to WC()->cart; true when they went in.
 * @param bool     $basket Start from the shopper's basket (true) or an empty one.
 * @return array{added:bool,save:float,free:int,basket:int} The saving is as the product pages show prices.
 */
function bundle_boss_offer_dry_run( array $o, callable $add, bool $basket = true ): array {
	$out = array(
		'added'      => false,
		'save'       => 0.0,
		'save_other' => 0.0, // the same saving on the other side of a VAT switch
		'free'       => 0,
		'basket'     => 0,
		'name'       => '',
	);
	// The other side of the shop's own basis, measured the basket's way: a
	// switch showing VAT on a shop that shows prices without it cannot get
	// there by adding a fifth to the saving (£5.83 is not £6.99 with VAT).
	$other = 'incl' === get_option( 'woocommerce_tax_display_shop' ) ? 'excl' : 'incl';
	$run   = static function ( WC_Cart $scratch ) use ( $o, $add, $other, $out ): array {
		$scratch->calculate_totals();
		$was = bundle_boss_offer_units( $o );
		$s0  = bundle_boss_offer_cart_saving( true );
		$s0o = bundle_boss_offer_cart_saving( true, $other );
		if ( ! $add() ) {
			return $out;
		}
		bundle_boss_offer_owner_reset();
		bundle_boss_offer_reconcile();
		$scratch->calculate_totals();
		$now               = bundle_boss_offer_units( $o );
		$out['added']      = true;
		$out['save']       = max( 0.0, bundle_boss_round_money( bundle_boss_offer_cart_saving( true ) - $s0 ) );
		$out['save_other'] = max( 0.0, bundle_boss_round_money( bundle_boss_offer_cart_saving( true, $other ) - $s0o ) );
		$out['free']       = max( 0, $now['free'] - $was['free'] );
		foreach ( $now['groups'] as $g => $q ) {
			if ( $q > ( $was['groups'][ $g ] ?? 0 ) ) {
				$out['basket'] += $was['groups'][ $g ] ?? 0;
			}
		}
		foreach ( $now['freeg'] as $g => $q ) {
			if ( '' === $out['name'] && $q > ( $was['freeg'][ $g ] ?? 0 ) && isset( $now['lines'][ $g ] ) ) {
				$out['name'] = bundle_boss_offer_pair_name( $o, $now['lines'][ $g ] );
			}
		}
		return $out;
	};
	$got = bundle_boss_scratch_cart( $run, $basket );
	return is_array( $got ) ? $got : $out;
}

/**
 * Run something against a scratch copy of the basket (or an empty one) and
 * hand back what it returns. The real basket, its session copy and its
 * notices are not touched, and the add-to-cart action is silent meanwhile.
 *
 * @param callable $run    Given the scratch cart, which is WC()->cart meanwhile.
 * @param bool     $basket Start from the shopper's basket (true) or an empty one.
 * @return mixed What $run returned, or null when there is no basket to copy.
 */
function bundle_boss_scratch_cart( callable $run, bool $basket = true ) {
	global $wp_filter;
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return null;
	}
	$real = WC()->cart;
	// Whether the session had anything to save before this ran, and all it
	// held: a look-ahead that changed nothing must leave nothing to save.
	$dirty  = bundle_boss_offer_session_dirty();
	$before = WC()->session && method_exists( WC()->session, 'get_session_data' ) ? WC()->session->get_session_data() : null;
	// What the visitor's session holds of the basket, put back as it was
	// whatever writes to it meanwhile (an empty cart saves itself directly).
	$kept = array();
	foreach ( array( 'cart', 'cart_totals', 'applied_coupons', 'coupon_discount_totals', 'coupon_discount_tax_totals', 'removed_cart_contents', 'wc_notices', 'chosen_shipping_methods', 'shipping_for_package_0' ) as $k ) {
		$kept[ $k ] = WC()->session ? WC()->session->get( $k, null ) : null;
	}
	// The real basket's session hooks off while the scratch one runs (put
	// back after), and the scratch one's off for good.
	$quiet = bundle_boss_offer_unhook( 'WC_Cart_Session' );
	$atc   = $wp_filter['woocommerce_add_to_cart'] ?? null;
	unset( $wp_filter['woocommerce_add_to_cart'] );
	$scratch = new WC_Cart();
	bundle_boss_offer_unhook( 'WC_Cart_Session' );
	bundle_boss_offer_unhook( $scratch );
	try {
		$lines = array();
		if ( $basket ) {
			// A line being edited is replaced by the add, so it is not there to count.
			$editing = isset( $_REQUEST['bb_edit_line'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['bb_edit_line'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only names a line to leave out of a look-ahead.
			foreach ( $real->get_cart() as $k => $l ) {
				if ( $k === $editing ) {
					continue;
				}
				if ( isset( $l['data'] ) && is_object( $l['data'] ) ) {
					$l['data'] = clone $l['data'];
				}
				$lines[ $k ] = $l;
			}
		}
		$scratch->set_cart_contents( $lines );
		if ( $basket ) {
			$scratch->set_applied_coupons( $real->get_applied_coupons() );
		}
		WC()->cart = $scratch;
		bundle_boss_offer_owner_reset();
		return $run( $scratch );
	} finally {
		WC()->cart = $real;
		if ( null !== $atc ) {
			$wp_filter['woocommerce_add_to_cart'] = $atc; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back exactly as it was.
		}
		bundle_boss_offer_rehook( $quiet );
		bundle_boss_offer_unhook( $scratch );
		bundle_boss_offer_owner_reset();
		if ( WC()->session ) {
			foreach ( $kept as $k => $v ) {
				WC()->session->set( $k, $v );
			}
			// Putting the values back marks the session changed, and WooCommerce
			// then saves this request's copy of it at the end: a copy read when
			// the request began. The page total runs while the shopper changes
			// the cart elsewhere, so that copy overwrote a code applied
			// meanwhile, and it vanished without a word. Nothing changed here,
			// so the session goes back to having nothing to save.
			if ( null !== $dirty && null !== $before && WC()->session->get_session_data() == $before ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- arrays of the same values, compared by value.
				bundle_boss_offer_session_dirty( $dirty );
			}
		}
	}
}

/**
 * Whether the visitor's session has changes to save, or null when it cannot be
 * told; with a value, sets it. WooCommerce keeps this flag to itself, and the
 * look-ahead above must be able to leave it exactly as it found it.
 */
function bundle_boss_offer_session_dirty( ?bool $set = null ): ?bool {
	$s = function_exists( 'WC' ) ? WC()->session : null;
	if ( ! is_object( $s ) || ! property_exists( $s, '_dirty' ) ) {
		return null;
	}
	try {
		$p = new ReflectionProperty( $s, '_dirty' );
		// PHP 8.0 needs this to read a protected property; from 8.1 it does
		// nothing, and 8.5 reports it as deprecated.
		if ( PHP_VERSION_ID < 80100 ) {
			$p->setAccessible( true );
		}
		if ( null !== $set ) {
			$p->setValue( $s, $set );
		}
		return (bool) $p->getValue( $s );
	} catch ( ReflectionException $e ) {
		return null;
	}
}

/**
 * The product's offer, when what it rewards is on the product's own page: a
 * reward that is another product is not, and its badge says it instead.
 *
 * Or the offer this page was opened from the basket for, to choose the
 * options of a gift the basket owes (Pro): that page says "it goes in free",
 * and its total said the full price of what the basket then charged nothing
 * for (the window stickers on a live shop's A-frame offer, £10.00 against
 * £0.00).
 */
function bundle_boss_offer_for_page_total( int $pid ): ?array {
	if ( function_exists( 'bundle_boss_offer_pro_gift_request' ) ) {
		$gift = bundle_boss_offer_pro_gift_request( wc_get_product( $pid ) ?: null );
		if ( $gift ) {
			return $gift;
		}
	}
	$o    = bundle_boss_offer_for_page( $pid );
	$gift = $o ? bundle_boss_offer_gift_id( $o ) : 0;
	if ( ! $o || ( $gift && $gift !== $pid ) || ( ! empty( $o['gift'] ) && (int) $o['gift'] !== $pid ) ) {
		return null;
	}
	return $o;
}

/**
 * What the page's choices save under the product's offer, for the page's
 * running total: the saving with the offer's name, or, when they save
 * nothing yet, how many more would and what that would save.
 *
 * A grid has several places the next units could go, and on a "same colour
 * only" offer only some of them earn it: each is tried, the fewest wins, and
 * the nudge names the colour ("Add 1 more Navy, get one free").
 *
 * @param int      $pid   The product on the page.
 * @param callable $adder fn( int $more, int $at ): bool, adds the page's choices plus $more units at place $at.
 * @param int      $spots How many places there are ($at runs from 0): a grid's chosen cells, else one.
 * @return array{save:float,saveOther?:float,label?:string,note?:string,saveLbl?:string,nudge?:array} saveOther: the same saving on the other side of a VAT switch.
 */
function bundle_boss_offer_total_for( int $pid, callable $adder, int $spots = 1 ): array {
	$none = array( 'save' => 0 );
	$o    = bundle_boss_offer_for_page_total( $pid );
	if ( ! $o ) {
		return $none;
	}
	$keep = array( $_POST, $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- copied to put back after each look-ahead.
	$run  = static function ( int $more, bool $basket = true, int $at = 0 ) use ( $o, $adder, $keep ) {
		try {
			return bundle_boss_offer_dry_run(
				$o,
				static function () use ( $adder, $more, $at ) {
					return (bool) $adder( $more, $at );
				},
				$basket
			);
		} finally {
			list( $_POST, $_REQUEST ) = $keep;
		}
	};
	$r    = $run( 0 );
	if ( ! $r['added'] ) {
		return $none;
	}
	if ( $r['save'] > 0.004 ) {
		$note = '';
		if ( $r['basket'] > 0 && $r['save'] > $run( 0, false )['save'] + 0.004 ) {
			/* translators: %d: how many of the offer's items are already in the basket */
			$note = sprintf( _n( 'Includes the %d in your cart', 'Includes the %d in your cart', $r['basket'], 'bundle-boss' ), $r['basket'] );
		}
		return array(
			'save'      => $r['save'],
			'saveOther' => $r['save_other'],
			'label'     => bundle_boss_offer_plain( bundle_boss_offer_label( $o ) ),
			'note'      => $note,
			'saveLbl'   => __( 'You save', 'bundle-boss' ),
		);
	}
	$tries = min( BUNDLE_BOSS_OFFER_TOTAL_MAX_TRIES, max( 1, (int) $o['buy'] ) );
	$spots = max( 1, min( 8, $spots ) );
	for ( $n = 1; $n <= $tries; $n++ ) {
		$m = null;
		for ( $at = 0; $at < $spots; $at++ ) {
			$try = $run( $n, true, $at );
			if ( $try['added'] && $try['save'] > 0.004 ) {
				$m = $try;
				break;
			}
		}
		if ( $m ) {
			$free  = max( 1, (int) $m['free'] );
			$words = bundle_boss_offer_reward_words( $o );
			// One place for the next ones (a product page) needs no name.
			$name = $spots > 1 ? (string) $m['name'] : '';
			// The deal's ones are among those added, never on top: "Add 1 more,
			// get it half price", "Add 3 more, one of them free" ("get one free"
			// read as an extra one, 23 Oct).
			if ( '' !== $name ) {
				if ( $free >= $n ) {
					/* translators: 1: how many more to add, 2: which ones, like "Navy", 3: the reward, like "free" or "half price" */
					$lead = sprintf( _n( 'Add %1$d more %2$s, get it %3$s', 'Add %1$d more %2$s, get them %3$s', $n, 'bundle-boss' ), $n, $name, $words );
				} elseif ( $free > 1 ) {
					/* translators: 1: how many more to add, 2: which ones, like "Navy", 3: how many of those come with the deal, 4: the reward, like "free" */
					$lead = sprintf( __( 'Add %1$d more %2$s, %3$d of them %4$s', 'bundle-boss' ), $n, $name, $free, $words );
				} else {
					/* translators: 1: how many more to add (always more than one), 2: which ones, like "Navy", 3: the reward, like "free" or "half price" */
					$lead = sprintf( __( 'Add %1$d more %2$s, one of them %3$s', 'bundle-boss' ), $n, $name, $words );
				}
			} elseif ( $free >= $n ) {
				/* translators: 1: how many more to add, 2: the reward, like "free" or "half price" */
				$lead = sprintf( _n( 'Add %1$d more, get it %2$s', 'Add %1$d more, get them %2$s', $n, 'bundle-boss' ), $n, $words );
			} elseif ( $free > 1 ) {
				/* translators: 1: how many more to add, 2: how many of those come with the deal, 3: the reward, like "free" */
				$lead = sprintf( __( 'Add %1$d more, %2$d of them %3$s', 'bundle-boss' ), $n, $free, $words );
			} else {
				/* translators: 1: how many more to add (always more than one), 2: the reward, like "free" or "half price" */
				$lead = sprintf( __( 'Add %1$d more, one of them %2$s', 'bundle-boss' ), $n, $words );
			}
			return array(
				'save'  => 0,
				'nudge' => array(
					'lead'      => $lead,
					'save'      => $m['save'],
					'saveOther' => $m['save_other'],
					/* translators: %s: the amount one more would save, like £15.00. It follows a colon, so it starts in lower case in English. */
					'tpl'       => __( 'save %s', 'bundle-boss' ),
				),
			);
		}
	}
	return $none;
}

/** The product page's add, read from its form as posted: a simple product, or a variation. */
function bundle_boss_offer_page_adder( WC_Product $p ): callable {
	return static function ( int $more ) use ( $p ): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- a look-ahead; the form is read as the Add button would send it.
		$qty   = min( BUNDLE_BOSS_OFFER_TOTAL_MAX_QTY, max( 1, (int) wc_stock_amount( isset( $_POST['quantity'] ) ? wp_unslash( $_POST['quantity'] ) : 1 ) ) ) + $more; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to a whole number.
		$vid   = 0;
		$attrs = array();
		if ( $p->is_type( 'variable' ) ) {
			$vid = absint( $_POST['variation_id'] ?? 0 );
			$v   = $vid ? wc_get_product( $vid ) : null;
			if ( ! $v || $v->get_parent_id() !== $p->get_id() ) {
				return false;
			}
			foreach ( $v->get_variation_attributes() as $name => $val ) {
				$posted         = isset( $_POST[ $name ] ) ? wc_clean( wp_unslash( $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wc_clean.
				$attrs[ $name ] = '' === $val ? (string) $posted : $val;
			}
		} elseif ( ! $p->is_type( 'simple' ) ) {
			return false;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$_POST['quantity']    = $qty;
		$_REQUEST['quantity'] = $qty;
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own check, run as its form handler runs it.
		if ( ! apply_filters( 'woocommerce_add_to_cart_validation', true, $p->get_id(), $qty, $vid, $attrs ) ) {
			return false;
		}
		return false !== WC()->cart->add_to_cart( $p->get_id(), $qty, $vid, $attrs );
	};
}

/**
 * The quantity grid's add, through AddOnBoss's own handler: the same request
 * its Add button sends, so every line, option and one-off charge goes in as it
 * would. A nudge's extra units go on the cell it is trying ($at).
 */
function bundle_boss_offer_grid_adder(): callable {
	return static function ( int $more, int $at = 0 ): bool {
		if ( ! function_exists( 'addon_boss_ajax_grid_add' ) || ! isset( $_POST['grid'] ) || ! is_array( $_POST['grid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- AddOnBoss's handler checks its own nonce.
			return false;
		}
		$grid = array();
		$left = BUNDLE_BOSS_OFFER_TOTAL_MAX_QTY;
		foreach ( wp_unslash( $_POST['grid'] ) as $vid => $q ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ids and quantities are cast to whole numbers.
			$q = min( $left, max( 0, (int) $q ) );
			if ( $q > 0 ) {
				$grid[ (string) (int) $vid ] = $q + ( count( $grid ) === $at ? $more : 0 );
				$left                       -= $q;
			}
		}
		if ( ! $grid ) {
			return false;
		}
		$_POST['grid'] = $grid;
		return bundle_boss_offer_through( 'addon_boss_ajax_grid_add' );
	};
}

/**
 * Run a handler that answers in JSON and stops, and carry on after it: its
 * stop is turned into an exception and its answer is read for success.
 */
function bundle_boss_offer_through( callable $handler ): bool {
	$json = bundle_boss_json_through( $handler );
	return is_array( $json ) && ! empty( $json['success'] );
}

/**
 * Run a handler that answers in JSON and stops, and carry on after it,
 * with its answer as it sent it (null when it sent none).
 */
function bundle_boss_json_through( callable $handler ): ?array {
	$stop = static function () {
		return static function () {
			throw new RuntimeException( 'bundle_boss_offer_stop' );
		};
	};
	$dies = array( 'wp_die_ajax_handler', 'wp_die_json_handler', 'wp_die_handler' );
	add_filter( 'wp_doing_ajax', '__return_true', PHP_INT_MAX );
	foreach ( $dies as $f ) {
		add_filter( $f, $stop, PHP_INT_MAX );
	}
	ob_start();
	try {
		$handler();
	} catch ( RuntimeException $e ) {
		if ( 'bundle_boss_offer_stop' !== $e->getMessage() ) {
			throw $e;
		}
	} finally {
		$said = (string) ob_get_clean();
		remove_filter( 'wp_doing_ajax', '__return_true', PHP_INT_MAX );
		foreach ( $dies as $f ) {
			remove_filter( $f, $stop, PHP_INT_MAX );
		}
	}
	$json = json_decode( $said, true );
	return is_array( $json ) ? $json : null;
}

/**
 * The look-ahead, asked by the page as the shopper chooses. It changes
 * nothing for anyone, so it carries no nonce of its own (a guest's nonce is
 * the same for every guest, and a cached page's goes stale); the grid's add
 * checks AddOnBoss's. Its work is bounded: quantities are capped and a nudge
 * tries a handful of extra units at most.
 */
/**
 * A look-ahead is never an add. A variable product's form carries a hidden
 * add-to-cart field, and WooCommerce adds the product to the visitor's real
 * basket wherever that field arrives (on wp_loaded, admin-ajax included),
 * before this handler runs. The page never sends it; this takes it off a
 * look-ahead that does, before WooCommerce looks.
 */
add_action( 'wp_loaded', 'bundle_boss_offer_total_never_adds', 1 );

function bundle_boss_offer_total_never_adds() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only compared, to recognise the look-ahead.
	if ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && 'bundle_boss_offer_total' === $_REQUEST['action'] ) {
		unset( $_REQUEST['add-to-cart'], $_POST['add-to-cart'], $_GET['add-to-cart'] );
	}
}

/**
 * A look-ahead writes nothing: not the session, not the shopper's saved cart.
 *
 * Its own start writes both before any look-ahead runs. A signed-in shopper
 * whose cart was emptied has no cart in the session, and WooCommerce fills
 * it, as any request starts, from the saved (persistent) cart, writes that
 * back and marks the session changed. The page asks about its total while an
 * add is still putting lines in (a quantity grid's Add, a bundle with its
 * extras), and an add rewrites the saved cart after each line: the question
 * read the first lines, then, ending after the add, saved them over the add's
 * whole answer. The Black / L hoodie went from the Cart block (spec 40, now
 * and then); with an add slowed between its lines, the third line of a bundle
 * and its two extras went every time. The page's question is read-only, so
 * the request is too: WooCommerce's write of the saved cart is held, and the
 * session is left with nothing to save, ahead of its save at shutdown (20).
 */
add_action( 'setup_theme', 'bundle_boss_offer_total_writes_nothing', 0 );

function bundle_boss_offer_total_writes_nothing(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only compared, to recognise the look-ahead.
	if ( ! wp_doing_ajax() || ! isset( $_REQUEST['action'] ) || 'bundle_boss_offer_total' !== $_REQUEST['action'] ) {
		return;
	}
	add_filter( 'update_user_metadata', 'bundle_boss_offer_total_keep_saved_cart', 10, 3 );
	add_filter( 'add_user_metadata', 'bundle_boss_offer_total_keep_saved_cart', 10, 3 );
	add_action( 'shutdown', 'bundle_boss_offer_total_save_nothing', 19 );
}

/**
 * Holds a write of the saved cart (a short-circuit: the write is reported done).
 *
 * @param null|bool $check    Null to let the write run.
 * @param int       $user_id  The user.
 * @param string    $meta_key The meta key.
 * @return null|bool
 */
function bundle_boss_offer_total_keep_saved_cart( $check, $user_id, $meta_key ) {
	unset( $user_id );
	return ( is_string( $meta_key ) && 0 === strpos( $meta_key, '_woocommerce_persistent_cart_' ) ) ? true : $check;
}

/** The look-ahead's session has nothing to save. */
function bundle_boss_offer_total_save_nothing(): void {
	bundle_boss_offer_session_dirty( false );
}

add_action( 'wp_ajax_bundle_boss_offer_total', 'bundle_boss_offer_total_ajax' );
add_action( 'wp_ajax_nopriv_bundle_boss_offer_total', 'bundle_boss_offer_total_ajax' );

function bundle_boss_offer_total_ajax() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- read-only look-ahead, see above.
	$pid  = absint( $_POST['bb_offer_pid'] ?? 0 );
	$grid = 'grid' === sanitize_key( wp_unslash( $_POST['bb_offer_kind'] ?? '' ) );
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	$p = $pid ? wc_get_product( $pid ) : null;
	if ( ! $p || ! function_exists( 'WC' ) || ! WC()->cart ) {
		wp_send_json_success( array( 'save' => 0 ) );
	}
	$_POST['product_id'] = $pid;
	$spots               = 1;
	if ( $grid && isset( $_POST['grid'] ) && is_array( $_POST['grid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- counted only.
		$spots = count( array_filter( array_map( 'intval', wp_unslash( $_POST['grid'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to whole numbers.
	}
	wp_send_json_success( bundle_boss_offer_total_for( $pid, $grid ? bundle_boss_offer_grid_adder() : bundle_boss_offer_page_adder( $p ), $spots ) );
}

add_action( 'wp_enqueue_scripts', 'bundle_boss_offer_total_enqueue', 25 );

/**
 * Only on a product page whose offer can show in its total, and never in the
 * window an extra bought together is answered in: there the total is the set
 * price's (includes/fbt-frame.php).
 */
function bundle_boss_offer_total_enqueue() {
	if ( ! function_exists( 'is_product' ) || ! is_product() || ! bundle_boss_offers_on() || bundle_boss_fbt_framed() ) {
		return;
	}
	$pid = (int) get_queried_object_id();
	// The page names the offer an empty basket is given; where a basket can
	// name another (bundle_boss_offer_contested()), the script loads anyway,
	// and its answers, the visitor's own, say whether there is a saving.
	if ( ! bundle_boss_offer_for_page_total( $pid ) && ! bundle_boss_offer_contested( $pid, null ) ) {
		return;
	}
	wp_enqueue_script( 'bundle-boss-offer-total', BUNDLE_BOSS_URL . 'js/offers-total.js', array(), bundle_boss_asset_version( 'js/offers-total.js' ), true );
	wp_localize_script(
		'bundle-boss-offer-total',
		'bundleBossOfferTotal',
		array(
			'ajax' => bundle_boss_storefront_ajax_url(),
			'pid'  => $pid,
		)
	);
}
