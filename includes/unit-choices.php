<?php
/**
 * The house contract for product choices, and BundleBoss's side of it.
 *
 * -----------------------------------------------------------------
 * THE CONTRACT
 * -----------------------------------------------------------------
 *
 * A bundle knows how to ask a shopper for colour and size on a component when
 * that component is a VARIABLE product, because WooCommerce variations are
 * already there. A SIMPLE product has nothing to ask about, so a simple
 * component was historically a bare quantity stepper.
 *
 * Giving a simple product choices is not a bundle's job. It is its own feature,
 * with its own library, its own admin screen and its own product page. So the
 * bundle does not implement it. It asks, and another plugin answers:
 *
 *   boss_product_choices        what can a shopper pick on this product
 *   boss_product_combinations   which combinations are valid, and priced how
 *   boss_product_selection      validate what was posted, and record it
 *
 * These names are deliberately house-level (boss_, not bundle_boss_) because
 * they are not BundleBoss's private business. Any plugin in the family can ask
 * these questions, and any plugin can answer them, without either one having to
 * know the other exists.
 *
 * THE CONTRACT IS THE NAMES. There is no shared library, no common tree and no
 * load order to coordinate. Filter names are strings, so two plugins can never
 * collide fatally over them, and each plugin keeps its own copy of the few
 * lines below under its own function prefix. That is the whole integration:
 * one plugin does apply_filters, another does add_filter, and neither can break
 * the other by shipping a release.
 *
 * With nothing hooked, all three return empty and a simple component behaves
 * exactly as it did before any of this existed. That is the free build, and it
 * is also BundleBoss installed on its own.
 *
 * -----------------------------------------------------------------
 * WHAT THIS FILE GUARANTEES
 * -----------------------------------------------------------------
 *
 * Two invariants are enforced HERE rather than trusted to whoever answers:
 *
 *   - A variable product never reaches an answering plugin. It has real
 *     variations, and letting a second source answer for it would mean two
 *     authorities on one component's price.
 *   - Everything an answer contains is normalised before the render, the cart
 *     or the price sees it, deltas included. The answer comes from another
 *     plugin on another release cycle; a mistake over there must not become a
 *     wrong price or broken markup over here.
 *
 * @package BundleBoss
 */

defined( 'ABSPATH' ) || exit;

/**
 * How many axes a bundle unit will ever offer.
 *
 * A unit row is one line in a chooser, and the quantity grid is a matrix with
 * one axis down and one across. Beyond two, the cartesian stops being something
 * a shopper can read and starts being something a browser struggles to render.
 * Anything further belongs on the product's own page, not inside a bundle unit.
 *
 * This is the ASKING plugin's cap, which is why it is applied here and not left
 * to the answer: the same product answering for its own page has no such limit.
 */
const BUNDLE_BOSS_UNIT_MAX_AXES = 2;

/**
 * The context handed to whoever answers.
 *
 * An answering plugin must not need to know what a bundle is, so the bundle
 * item's own shape stops here. Restrictions pass through opaquely: they are
 * keyed by the answering plugin's own group ids, which BundleBoss stores on the
 * bundle row but never interprets.
 *
 * A rule can say the shop answered the question itself ("Set by you"): one
 * answer, `fixed`. The flag is passed only when it is true, so a row saved
 * before shop-set answers existed hands over exactly the context it always did.
 *
 * @param array|null     $item    A bundle item row, or null outside a bundle.
 * @param WC_Product|int $product The component the context is for, when known:
 *                                the shop's word for one product (its own
 *                                answer, or "not offered on this product")
 *                                replaces the row's rule for that product only.
 * @return array{restrictions:array,max_axes:int,asked_by:string}
 */
function bundle_boss_unit_choice_context( $item = null, $product = null ): array {
	$rules = bundle_boss_unit_rules( $item, $product );
	// A question the bundle asks once for the whole order joins the rules
	// here (Pro): switched off for the items while the page asks it, and the
	// customer's answer, set, while the basket takes it. Nothing hooked, the
	// context is the one it always was.
	$asks_items = is_array( $item ) && null !== $product && has_filter( 'bundle_boss_unit_context_rules' );
	if ( $asks_items ) {
		$rules = (array) apply_filters( 'bundle_boss_unit_context_rules', $rules, $item, $product );
	}
	$context = array(
		'restrictions' => bundle_boss_unit_restrictions( $rules ),
		'max_axes'     => BUNDLE_BOSS_UNIT_MAX_AXES,
		// Named so an answer can behave differently inside a bundle than it does
		// on a product's own page, without having to guess from the context shape.
		'asked_by'     => 'bundle-boss/unit',
	);
	if ( $asks_items ) {
		// A unit row asks a question shown by the item's own pick under the
		// item itself (Pro), and posts its answer in the unit's row: the
		// answering plugin reads it there while the item's picks meet the
		// rule. Without the module nothing draws the question, so nothing is
		// asked for and a required one never blocks a sale unseen.
		$context['item_rules'] = true;
	}
	return bundle_boss_unit_context_lends( $context, $item, $product );
}

/**
 * The option sets a row lends one product: in a kit where two garments ask
 * the same print and a third asks nothing like it, the shop can have the third
 * asked the same print, in that kit alone. Each is named by its group id, with
 * whether it is required and the rule it shows by, as the products that carry
 * it ask it. Empty for a row that lends nothing.
 *
 * @param array|null     $item    A bundle row.
 * @param WC_Product|int $product The component.
 * @return array<string,array{required:bool,when:array}>
 */
function bundle_boss_unit_lent_sets( $item, $product ): array {
	$pid = $product instanceof WC_Product ? $product->get_id() : (int) $product;
	if ( ! is_array( $item ) || $pid < 1 ) {
		return array();
	}
	$out = array();
	foreach ( (array) ( $item['product_lend'][ $pid ] ?? array() ) as $gid => $how ) {
		$gid = sanitize_key( (string) $gid );
		if ( '' !== $gid ) {
			$out[ $gid ] = array(
				'required' => ! empty( $how['required'] ),
				'when'     => (array) ( $how['when'] ?? array() ),
			);
			if ( ! empty( $how['once'] ) ) {
				$out[ $gid ]['once'] = true; // charged once for the bundle, as the lender charges it.
			}
		}
	}
	return $out;
}

/**
 * A context with the sets this row lends the product added, for the answering
 * plugin to carry as if attached. A row that lends nothing hands over the
 * context exactly as before.
 *
 * @param array          $context The context so far.
 * @param array|null     $item    A bundle row.
 * @param WC_Product|int $product The component.
 */
function bundle_boss_unit_context_lends( array $context, $item, $product ): array {
	$lent = null !== $product ? bundle_boss_unit_lent_sets( $item, $product ) : array();
	if ( $lent ) {
		$context['also_sets'] = $lent;
	}
	return $context;
}

/**
 * Stored rules in the shape the context hands over: off, the answers left
 * on, and `fixed` only where the rule is an answer the shop set.
 *
 * @param array<string,array> $rules Group id => rule, as bundle_boss_unit_rules() returns them.
 * @return array<string,array{off:bool,options:string[],fixed?:bool}>
 */
function bundle_boss_unit_restrictions( array $rules ): array {
	$rx = array();
	foreach ( $rules as $gid => $rule ) {
		$rule                = (array) $rule;
		$rx[ (string) $gid ] = array(
			'off'     => ! empty( $rule['off'] ),
			'options' => array_values( array_filter( array_map( 'strval', (array) ( $rule['options'] ?? array() ) ) ) ),
		);
		if ( bundle_boss_unit_rule_is_fixed( $rule ) ) {
			$rx[ (string) $gid ]['fixed'] = true;
			if ( ! empty( $rule['asked'] ) ) {
				$rx[ (string) $gid ]['asked'] = true;
			}
			// The answers the customer added to the ones the shop included
			// ("Customer picks" beside "Included", BB #160): still the shop's
			// rule, so everything reads it as included, and these few are
			// told apart for the price and the basket. An answering plugin
			// that does not know the word passes it by.
			$picked = array_values( array_intersect( array_map( 'strval', (array) ( $rule['picked'] ?? array() ) ), $rx[ (string) $gid ]['options'] ) );
			if ( $picked ) {
				$rx[ (string) $gid ]['picked'] = $picked;
			}
		}
	}
	return $rx;
}

/**
 * What a shopper can pick on this component, per unit.
 *
 * @param WC_Product $product The component.
 * @param array      $context From bundle_boss_unit_choice_context().
 * @return array<string,array{label:string,required:bool,options:string[],labels:array<string,string>,swatches:array<string,string>,swatches2:array<string,string>,no_swatch?:string[]}>
 *         Keyed by axis. The axis key IS the form field name (it posts as
 *         attribute_<axis>), which is why it is slug-safe below. no_swatch,
 *         present only when there are any, lists the choices whose colour the
 *         shop cleared, which nothing may guess from the name.
 */
function bundle_boss_unit_choices( $product, array $context = array() ): array {
	if ( ! $product instanceof WC_Product || $product->is_type( 'variable' ) ) {
		return array();
	}
	$context = $context ? $context : bundle_boss_unit_choice_context();
	$axes    = apply_filters( 'boss_product_choices', array(), $product, $context );

	return bundle_boss_normalise_unit_axes( $axes, (int) ( $context['max_axes'] ?? BUNDLE_BOSS_UNIT_MAX_AXES ) );
}

/**
 * Everything this product COULD be asked, ignoring the bundle unit's cap.
 *
 * The storefront only ever offers two, but a merchant deciding which of them a
 * bundle offers has to see all of them, because switching one off changes which
 * two the answer picks.
 *
 * Remembered for the request, per product (and language), like the questions
 * built from it (bundle_boss_order_questions()): the context is always the
 * same, and a page asks once for every answer of a question it asks for the
 * whole bundle (bundle_boss_unit_answer_is_quiet()), while the answering
 * plugin builds its whole answer each time, every photo address included. A
 * bundle holding a product with 1,103 photo choices took 87 to 160 seconds to
 * draw, and failed at the 30-second limit.
 */
function bundle_boss_all_unit_choices( $product, bool $with_rules = false ): array {
	static $remembered = array();
	$key               = $product instanceof WC_Product && $product->get_id() ? $product->get_id() . '|' . (int) $with_rules . '|' . determine_locale() : '';
	if ( '' !== $key && isset( $remembered[ $key ] ) ) {
		return $remembered[ $key ];
	}
	$context = array( 'restrictions' => array(), 'max_axes' => 0, 'asked_by' => 'bundle-boss/admin' );
	if ( $with_rules ) {
		// The questions behind a rule too (shown when another question is
		// answered a certain way), each with its rule, for a screen that sets
		// them, and the questions a shopper ticks several answers to, each
		// marked so. An answering plugin that offers none hands over what it did.
		$context['with_rules'] = true;
		$context['with_multi'] = true;
	}
	$choices = bundle_boss_unit_choices( $product, $context );
	if ( '' !== $key ) {
		$remembered[ $key ] = $choices;
	}
	return $choices;
}

/**
 * The context for a BOX pool card, which is deliberately UNCAPPED.
 *
 * The two-axis cap exists for the unit rows and the quantity grid, where more
 * than two choices is a cartesian a shopper cannot read. A box card is neither:
 * it is one flat dropdown of complete combinations, and it has always offered
 * every choice the slot allows. Routing it through the capped context silently
 * dropped a third choice, and with it that choice's surcharge, which is an
 * undercharge relative to every release before the split.
 *
 * @param array|null     $item    The slot row, whose restrictions still apply.
 * @param WC_Product|int $product The pool product, when known.
 */
function bundle_boss_box_choice_context( $item = null, $product = null ): array {
	$ctx             = bundle_boss_unit_choice_context( $item, $product );
	$ctx['max_axes'] = 0;
	$ctx['asked_by'] = 'bundle-boss/box';
	// A box card is one flat pick of a complete combination: nothing under
	// it asks a question shown by the pick, so none is asked for.
	unset( $ctx['item_rules'] );
	return $ctx;
}

/** True when this component asks the shopper anything at all, per unit. */
function bundle_boss_has_unit_choices( $product, array $context = array() ): bool {
	return $product instanceof WC_Product
		&& ( $product->is_type( 'variable' ) || (bool) bundle_boss_unit_choices( $product, $context ) );
}

/**
 * The valid combinations, shaped like slugified get_available_variations().
 *
 * The render localizes these exactly as it localizes real variations, which is
 * the whole trick: an answered simple component reuses the chip, all-the-same,
 * card, table and grid front end untouched. So the keys are WooCommerce's:
 * variation_id, attributes, display_price, display_regular_price, image
 * (src/full_src), is_in_stock, is_purchasable, plus bb_delta for the
 * combination's surcharge in display basis.
 *
 * @return array<int,array>
 */
function bundle_boss_unit_combinations( $product, array $context = array() ): array {
	if ( ! $product instanceof WC_Product || $product->is_type( 'variable' ) ) {
		return array();
	}
	$context = $context ? $context : bundle_boss_unit_choice_context();
	$axes    = bundle_boss_unit_choices( $product, $context );
	if ( ! $axes ) {
		return array(); // nothing to combine, so nobody is asked.
	}
	$combos = apply_filters( 'boss_product_combinations', array(), $product, $context );

	return bundle_boss_normalise_unit_combinations( $combos, $axes );
}

/**
 * Validate one unit's posted picks and turn them into snapshots.
 *
 * A snapshot is what rides the cart and the order, and it is deliberately
 * self-contained: the cart line, the pick list and the price must all still
 * read correctly years later, after the answering plugin's library has been
 * edited or the answering plugin itself uninstalled.
 *
 *   array{ axis:string, group:string, key:string, label:string, delta:float, swatch:string }
 *
 * @param WC_Product $product The component.
 * @param array      $posted  One unit's posted row.
 * @param array      $context From bundle_boss_unit_choice_context().
 * @return array|WP_Error Snapshots (possibly empty), or a shopper-facing error.
 */
function bundle_boss_unit_selection( $product, array $posted, array $context = array() ) {
	if ( ! $product instanceof WC_Product || $product->is_type( 'variable' ) ) {
		return array();
	}
	$context = $context ? $context : bundle_boss_unit_choice_context();
	$result  = apply_filters( 'boss_product_selection', array(), $product, $posted, $context );

	if ( is_wp_error( $result ) ) {
		return $result; // the answer refused the sale, and owns the wording.
	}
	$axes = bundle_boss_unit_choices( $product, $context );
	if ( ! empty( $context['item_rules'] ) ) {
		// A unit row also carries the answers to the questions asked under the
		// item, shown by its own picks (Pro): every question the product can
		// put, with its rule, so the record the answering plugin hands back
		// for one is kept, not thrown out as an axis nobody asked.
		$axes += bundle_boss_unit_choices( $product, array( 'max_axes' => 0, 'with_rules' => true, 'with_multi' => true ) + $context );
	}
	$snaps = bundle_boss_normalise_unit_snapshots( $result, $axes );

	// Every unit carries the answers the shop set, whatever was posted: they
	// were never asked, so nothing posted can add, drop or change one. They
	// ride the record like colour and size, so the price, the basket, the order
	// and the pick list read them without knowing who chose.
	$fixed = bundle_boss_unit_fixed_answers( $product, $context );
	if ( ! $fixed ) {
		return $snaps;
	}
	// The answering plugin may price a set answer together with the unit's
	// picks (a colour the shop set, priced as a pair with the size chosen),
	// so its record of this unit carries the figure the page was drawn with.
	// That record wins over the answer's own charge, as long as it is the
	// same answer.
	$priced = array();
	foreach ( (array) $result as $snap ) {
		$snap = (array) $snap;
		$axis = sanitize_title( (string) ( $snap['axis'] ?? '' ) );
		if ( isset( $fixed[ $axis ] ) && (string) ( $snap['key'] ?? '' ) === $fixed[ $axis ]['key'] ) {
			$priced[ $axis ] = $snap;
		}
	}
	$used = array_flip( array_column( $snaps, 'axis' ) );
	foreach ( $fixed as $axis => $answer ) {
		if ( isset( $used[ $axis ] ) ) {
			continue;
		}
		$snap = array(
			'axis'   => $axis,
			'group'  => $answer['group'],
			'key'    => $answer['key'],
			'label'  => $answer['label'],
			'delta'  => isset( $priced[ $axis ] ) ? (float) ( $priced[ $axis ]['delta'] ?? 0 ) : $answer['delta'],
			'swatch' => bundle_boss_unit_clean_swatch( $priced[ $axis ]['swatch'] ?? ( $answer['swatch'] ?? '' ) ),
		);
		if ( $answer['once'] ) {
			// Charged once for the whole line (bundle_boss_line_once_charges),
			// never per unit: the unit carries the answer so the order names
			// it, and the charge rides beside it for the line to take once.
			$snap['delta'] = 0.0;
			$snap['once']  = $answer['delta'];
		}
		if ( ! empty( $answer['quiet'] ) ) {
			// The unit still carries it (the answering plugin's rules read
			// it), but the basket and the order leave it unsaid.
			$snap['quiet'] = true;
		}
		// Set by the shop, not given by the customer: a bundle that charges
		// the customer's answers on top keeps this one in its fixed price. An
		// answer to a question the bundle asks once for every item rides this
		// same path (asked), and it is the customer's.
		if ( empty( $context['restrictions'][ $answer['id'] ?? '' ]['asked'] ) ) {
			$snap['shop'] = 1;
		}
		if ( ! empty( $answer['picked'] ) ) {
			// The answers the customer added to the shop's (BB #160), and
			// what they add: a fixed price that includes the shop's answers
			// still charges these, and the basket tells them apart.
			$snap['picked']      = $answer['picked'];
			$snap['included']    = $answer['included'];
			$snap['extra_delta'] = $answer['extra_once'] ? 0.0 : (float) $answer['extra_delta'];
			if ( $answer['extra_once'] ) {
				$snap['extra_once'] = (float) $answer['extra_delta'];
			}
		}
		$snaps[] = $snap;
	}
	return $snaps;
}

// -----------------------------------------------------------------
// Answers the shop set ("Set by you").
// -----------------------------------------------------------------

/**
 * The rules a row applies to one product: the row's own, with the shop's word
 * for this product (stored under product_restrictions) in place of the row's
 * rule for the same group.
 *
 * @param array|null     $item    A bundle item row.
 * @param WC_Product|int $product The component, when known.
 * @return array<string,array> Group id => rule, as stored (question tag kept).
 */
function bundle_boss_unit_rules( $item, $product = null ): array {
	if ( ! is_array( $item ) ) {
		return array();
	}
	$rules = array();
	foreach ( (array) ( $item['option_restrictions'] ?? array() ) as $gid => $rule ) {
		$rules[ (string) $gid ] = (array) $rule;
	}
	$pid = $product instanceof WC_Product ? $product->get_id() : (int) $product;
	if ( $pid > 0 ) {
		foreach ( (array) ( $item['product_restrictions'][ $pid ] ?? array() ) as $gid => $rule ) {
			$rules[ (string) $gid ] = (array) $rule;
		}
	}
	return $rules;
}

/**
 * True when a row can carry an answer the shop set: every row that is one.
 * A Pick many row too: each pick there is asked its colour and size on its
 * card and the rest once for the order, like any item, so an answer the shop
 * sets rides every pick the same way. Its one-off is taken once a pick
 * carries it, and an optional row of extras keeps the From price alone.
 */
function bundle_boss_unit_row_takes_answers( $item ): bool {
	return is_array( $item );
}

/**
 * True when a row sets any answer for the shopper, for the row as a whole or
 * for one of its products. Cheap, and read before anything that would load
 * products, so a row without one costs nothing.
 */
function bundle_boss_unit_row_sets_answers( $item ): bool {
	if ( ! bundle_boss_unit_row_takes_answers( $item ) ) {
		return false;
	}
	foreach ( (array) ( $item['option_restrictions'] ?? array() ) as $rule ) {
		if ( bundle_boss_unit_rule_is_fixed( (array) $rule ) ) {
			return true;
		}
	}
	foreach ( (array) ( $item['product_restrictions'] ?? array() ) as $rules ) {
		foreach ( (array) $rules as $rule ) {
			if ( bundle_boss_unit_rule_is_fixed( (array) $rule ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * True when a stored rule is an answer the shop set: one answer or several,
 * and not switched off. Several is the shop's call even where a shopper
 * picks one on the product's own page (a kit with left and right breast
 * embroidery from one "Front" question).
 */
function bundle_boss_unit_rule_is_fixed( array $rule ): bool {
	return ! empty( $rule['fixed'] )
		&& empty( $rule['off'] )
		&& count( bundle_boss_fixed_rule_keys( $rule ) ) >= 1;
}

/**
 * The answers a fixed rule sets, in the shop's order, each once.
 *
 * @param array $rule A stored or posted rule.
 * @return string[]
 */
function bundle_boss_fixed_rule_keys( array $rule ): array {
	return array_values( array_unique( array_filter( array_map( 'strval', (array) ( $rule['options'] ?? array() ) ) ) ) );
}

/**
 * The one key the answering plugin describes a fixed rule's answers under:
 * the answer's own key, or every key joined with "+" in the shop's order.
 * Option keys are slugs, so "+" never appears inside one.
 *
 * @param array $rule A stored rule.
 */
function bundle_boss_fixed_rule_key( array $rule ): string {
	return implode( '+', bundle_boss_fixed_rule_keys( $rule ) );
}

/**
 * Whether the answering plugin takes several answers on one question. One
 * that does not would ask the shopper a question the shop meant to answer, so
 * the editor offers several only when this says yes.
 */
function bundle_boss_fixed_answers_can_be_several(): bool {
	return (bool) apply_filters( 'boss_fixed_answers_several', false );
}

/**
 * The question a stored rule answers, by name.
 *
 * A bundle asks "Print" once, and each product answers it from its own group,
 * so the rules written for one question carry its name. A rule without one
 * stands for its own group.
 */
function bundle_boss_unit_rule_question( array $rule, string $gid ): string {
	$q = sanitize_title( (string) ( $rule['q'] ?? '' ) );
	return '' !== $q ? $q : 'group-' . $gid;
}

/**
 * The answers the shop set that this product carries, keyed by axis.
 *
 * Each is checked against the rule the bundle stored: an answering plugin can
 * confirm the shop's answer and describe it, never substitute another. The
 * charge is the answering plugin's, like any answer's.
 *
 * With no answer set on the row, nothing is asked, so a row saved before this
 * existed never reaches the new filter at all.
 *
 * `once` marks an answer its plugin charges once per order (an artwork setup):
 * every unit carries it, and the charge is taken once for the line, never on
 * a unit.
 *
 * `parts` names each answer by itself, with its own picture, when the shop
 * set several on one question; `label` is all of them as one line.
 *
 * @param WC_Product $product The component.
 * @param array      $context From bundle_boss_unit_choice_context().
 * @return array<string,array{id:string,group:string,key:string,label:string,delta:float,display_delta:float,image:string,parts:array,swatch:string,once:bool}>
 */
function bundle_boss_unit_fixed_answers( $product, array $context = array() ): array {
	if ( ! $product instanceof WC_Product || $product->is_type( 'variable' ) ) {
		return array();
	}
	$set = array();
	foreach ( (array) ( $context['restrictions'] ?? array() ) as $gid => $rule ) {
		if ( ! empty( $rule['fixed'] ) && ! empty( $rule['options'] ) ) {
			$set[ (string) $gid ] = bundle_boss_fixed_rule_key( (array) $rule );
		}
	}
	if ( ! $set ) {
		return array();
	}
	$answers = apply_filters( 'boss_product_fixed_answers', array(), $product, $context );
	if ( ! is_array( $answers ) ) {
		return array();
	}
	$out = array();
	foreach ( $answers as $axis => $answer ) {
		$answer = (array) $answer;
		$axis   = sanitize_title( (string) $axis );
		$gid    = (string) ( $answer['id'] ?? '' );
		$key    = (string) ( $answer['key'] ?? '' );
		if ( '' === $axis || isset( $out[ $axis ] ) || ! isset( $set[ $gid ] ) || $set[ $gid ] !== $key ) {
			continue; // not the answer this row stored.
		}
		$out[ $axis ] = array(
			'id'            => $gid,
			'group'         => sanitize_text_field( (string) ( $answer['group'] ?? '' ) ),
			'key'           => $key,
			'label'         => sanitize_text_field( (string) ( $answer['label'] ?? '' ) ),
			'delta'         => (float) ( $answer['delta'] ?? 0 ),
			'display_delta' => (float) ( $answer['display_delta'] ?? ( $answer['delta'] ?? 0 ) ),
			'image'         => esc_url_raw( (string) ( $answer['image'] ?? '' ) ),
			'parts'         => bundle_boss_unit_clean_parts( $answer['parts'] ?? array() ),
			'notes'         => bundle_boss_unit_clean_notes( $answer['notes'] ?? array() ),
			'swatch'        => bundle_boss_unit_clean_swatch( $answer['swatch'] ?? '' ),
			'once'          => ! empty( $answer['once'] ),
		);
		// The "pick at least one" section the answered question sits in: an
		// answer the shop set meets that section's rule for every item.
		$section = bundle_boss_normalise_unit_section( $answer['section'] ?? null );
		if ( $section ) {
			$out[ $axis ]['section'] = $section;
		}
		// A switch, not a sale: see bundle_boss_unit_answer_is_quiet(). Only
		// an answer the shop set is one; an answer the customer gave is theirs.
		if ( empty( $context['restrictions'][ $gid ]['asked'] ) && bundle_boss_unit_answer_is_quiet( $product, $out[ $axis ] ) ) {
			$out[ $axis ]['quiet'] = true;
		}
	}
	return bundle_boss_unit_fixed_answers_picked( $out, $product, $context );
}

/**
 * The part of each set answer the customer added (BB #160), by name and by
 * price.
 *
 * The answering plugin describes one record per question, its answers named
 * together and charged together. Where the customer added some to the ones
 * the shop included, the plugin is asked once more with only those set,
 * exactly as an answer the shop set is asked, so the extras' share is its
 * own figure and never a guess: what the page quoted for them, what a fixed
 * price that includes options still charges, and what the basket says.
 *
 * @param array      $out     Axis => fixed answer, as bundle_boss_unit_fixed_answers() built it.
 * @param WC_Product $product The component.
 * @param array      $context The context those answers were asked with.
 */
function bundle_boss_unit_fixed_answers_picked( array $out, $product, array $context ): array {
	$picked = array();
	foreach ( $out as $axis => $answer ) {
		$rule = (array) ( $context['restrictions'][ $answer['id'] ] ?? array() );
		if ( ! empty( $rule['picked'] ) ) {
			$picked[ $answer['id'] ] = $axis;
		}
	}
	if ( ! $picked ) {
		return $out;
	}
	$only = $context;
	foreach ( $picked as $gid => $axis ) {
		$only['restrictions'][ $gid ] = array(
			'off'     => false,
			'options' => array_values( (array) $context['restrictions'][ $gid ]['picked'] ),
			'fixed'   => true,
		);
	}
	$extras = apply_filters( 'boss_product_fixed_answers', array(), $product, $only );
	foreach ( is_array( $extras ) ? $extras : array() as $answer ) {
		$answer = (array) $answer;
		$gid    = (string) ( $answer['id'] ?? '' );
		if ( ! isset( $picked[ $gid ] ) ) {
			continue;
		}
		$axis  = $picked[ $gid ];
		$parts = bundle_boss_unit_clean_parts( $answer['parts'] ?? array() );
		$out[ $axis ]['picked']      = $parts ? array_column( $parts, 'label' ) : array( sanitize_text_field( (string) ( $answer['label'] ?? '' ) ) );
		// And the shop's, named apart, so the basket can say which is which.
		$all                         = $out[ $axis ]['parts'] ? array_column( $out[ $axis ]['parts'], 'label' ) : array( $out[ $axis ]['label'] );
		$out[ $axis ]['included']    = array_values( array_diff( $all, $out[ $axis ]['picked'] ) );
		$out[ $axis ]['extra_delta'] = (float) ( $answer['delta'] ?? 0 );
		$out[ $axis ]['extra_once']  = ! empty( $answer['once'] );
	}
	return $out;
}

/**
 * True for an answer the shop set that costs nothing and exists to unlock
 * other questions: a gate such as "Add print or embroidery" that a print
 * position's rule reads.
 *
 * A shop includes such an answer so the positions behind it can be asked
 * for everyone. The customer never chose it and pays nothing for it, so the
 * page's Included list, the basket and the order do not print it: the
 * positions it unlocks print as they do, and that is what the printer reads.
 * A gate that costs money is still printed, because a charge with no name
 * against it is the one thing a receipt must never carry.
 *
 * @param WC_Product $product The component.
 * @param array      $answer  One fixed answer (bundle_boss_unit_fixed_answers()).
 */
function bundle_boss_unit_answer_is_quiet( $product, array $answer ): bool {
	if ( ! $product instanceof WC_Product || 0.0 !== round( (float) ( $answer['delta'] ?? 0 ), 6 ) ) {
		return false;
	}
	$gid = sanitize_key( (string) ( $answer['id'] ?? '' ) );
	if ( '' === $gid ) {
		return false;
	}
	// The questions behind a rule too: a rule's conditions name the question
	// they read by its group id, the same id the fixed answer carries.
	foreach ( bundle_boss_all_unit_choices( $product, true ) as $axis ) {
		foreach ( (array) ( $axis['when']['groups'] ?? array() ) as $group ) {
			foreach ( (array) $group as $cond ) {
				if ( sanitize_key( (string) ( $cond['set'] ?? '' ) ) === $gid ) {
					return true;
				}
			}
		}
	}
	return false;
}

/**
 * A question's section in the bundle's own words: one key the bundle groups
 * the section's questions under, across the products that share it. A named
 * section is keyed by its name, so two garments' "Print positions" are one
 * section in the whole-order block, as their questions are one question; a
 * nameless one is the product's own.
 *
 * @param array $section As bundle_boss_normalise_unit_section() returns it.
 * @param int   $product_id The product the question belongs to.
 * @return array{key:string,label:string,msg:string} Empty for no section.
 */
function bundle_boss_unit_section_of( array $section, int $product_id ): array {
	if ( '' === (string) ( $section['id'] ?? '' ) ) {
		return array();
	}
	$label = (string) ( $section['label'] ?? '' );
	$key   = '' !== $label ? sanitize_title( $label ) : '';
	return array(
		'key'   => '' !== $key ? $key : sanitize_key( 'p' . $product_id . '-' . $section['id'] ),
		'label' => $label,
		'msg'   => (string) ( $section['msg'] ?? '' ),
	);
}

/**
 * What the shop's answers add to one unit of this product in this row, in the
 * product's own price basis: the charge every unit carries whatever the
 * shopper picks. Zero for a row that sets none, without loading anything.
 *
 * A product with nothing left to ask is priced from its own record of a unit,
 * so an answer priced as a pair with another set answer counts its share. One
 * that still asks carries the charge inside every combination already; this
 * is then only the part that is the same for all of them, for the places
 * that show one figure for the product (the from-price, a chooser card).
 *
 * @param WC_Product $product The component.
 * @param array      $item    Its bundle row or slot.
 */
function bundle_boss_unit_fixed_charge( $product, $item ): float {
	if ( ! $product instanceof WC_Product || ! bundle_boss_unit_row_sets_answers( $item ) ) {
		return 0.0;
	}
	$ctx = bundle_boss_unit_choice_context( $item, $product );
	if ( ! bundle_boss_unit_choices( $product, $ctx ) ) {
		$snaps = bundle_boss_unit_selection( $product, array(), $ctx );
		return is_array( $snaps ) ? (float) array_sum( array_column( $snaps, 'delta' ) ) : 0.0;
	}
	$sum = 0.0;
	foreach ( bundle_boss_unit_fixed_answers( $product, $ctx ) as $answer ) {
		if ( ! $answer['once'] ) {
			$sum += $answer['delta']; // a one-off is the line's, never a unit's.
		}
	}
	return $sum;
}

/**
 * The one-off answers the shop set that this product carries in this row,
 * keyed by question: what the page and the from-price add once for the
 * bundle, never per unit. Empty for a row that sets nothing, without loading
 * anything.
 *
 * @param WC_Product $product The component.
 * @param array      $item    Its bundle row or slot.
 * @return array<string,array{label:string,amount:float,display:float}>
 */
function bundle_boss_unit_once_answers( $product, $item ): array {
	if ( ! $product instanceof WC_Product || ! bundle_boss_unit_row_sets_answers( $item ) ) {
		return array();
	}
	$out   = array();
	$rules = bundle_boss_unit_rules( $item, $product );
	foreach ( bundle_boss_unit_fixed_answers( $product, bundle_boss_unit_choice_context( $item, $product ) ) as $axis => $answer ) {
		if ( $answer['once'] && $answer['delta'] ) {
			$out[ bundle_boss_unit_answer_question( $answer, (string) $axis, $rules )['q'] ] = array(
				'label'   => $answer['label'],
				'amount'  => $answer['delta'],
				'display' => $answer['display_delta'],
			);
		}
	}
	return $out;
}

/**
 * A product's one-off answers in this row, as the page's data-bb-once
 * attribute, or '' for none. The running total takes each once for the
 * bundle, whichever items carry it, in the display basis a unit's share is
 * shown in (data-bb-delta), with the recap's words already translated.
 *
 * @param WC_Product $product The component.
 * @param array      $item    Its bundle row or slot.
 */
function bundle_boss_unit_once_attr( $product, $item ): string {
	$once = bundle_boss_unit_once_data( $product, $item );
	return $once ? ' data-bb-once="' . esc_attr( (string) wp_json_encode( $once ) ) . '"' : '';
}

/**
 * The data behind data-bb-once: one entry per one-off answer, with its
 * charge in the display basis and the recap's words. For a surface drawn by
 * script (a chooser's cards) to hang on an element of its own.
 *
 * @param WC_Product $product The component.
 * @param array      $item    Its bundle row or slot.
 * @return array<int,array{q:string,fee:float,label:string,note:string}>
 */
function bundle_boss_unit_once_data( $product, $item ): array {
	$once = array();
	foreach ( bundle_boss_unit_once_answers( $product, $item ) as $q => $answer ) {
		$base   = (float) $product->get_price();
		$once[] = array(
			'q'     => $q,
			// The stored charge converted before it joins the price as read,
			// as the basket charges it: an 8 euro setup read ₺8,00 for ₺473,92.
			'fee'   => bundle_boss_round_money( bundle_boss_price_to_display( $product, $base + bundle_boss_price_in_active_currency( $product, (float) $answer['amount'] ) ) - bundle_boss_price_to_display( $product, $base ) ),
			'label' => $answer['label'],
			'note'  => sprintf(
				/* translators: %s: an answer charged once for the whole bundle, e.g. Set up new artwork */
				__( '%s, once for the bundle', 'bundle-boss' ),
				$answer['label']
			),
		);
	}
	return $once;
}

/**
 * The question an answer belongs to in a bundle: its heading, the way the
 * bundle asks it. Two products answering "Artwork" from sets of their own
 * answer one question: one setup, not two, and one Included line.
 */
function bundle_boss_answer_question( string $group, string $axis ): string {
	$q = sanitize_title( $group );
	return '' !== $q ? $q : $axis;
}

/**
 * The question an answer the shop set stands for in this row, and the
 * heading it is said under. Usually its own. One of a product's own options
 * the shop set in place of the row's option ("Its own option": the T-shirt's
 * chest embroidery for the others' front print) stands for the row's option,
 * so the item says what it includes for that option rather than that it lacks it.
 *
 * @param array $answer A fixed answer (bundle_boss_unit_fixed_answers()).
 * @param string $axis  Its axis.
 * @param array $rules  The row's rules for the product (bundle_boss_unit_rules()).
 * @return array{q:string,group:string}
 */
function bundle_boss_unit_answer_question( array $answer, string $axis, array $rules ): array {
	$rule = (array) ( $rules[ (string) ( $answer['id'] ?? '' ) ] ?? array() );
	if ( ! empty( $rule['as'] ) && '' !== (string) ( $rule['q'] ?? '' ) ) {
		return array(
			'q'     => sanitize_title( (string) $rule['q'] ),
			'group' => '' !== (string) ( $rule['ash'] ?? '' ) ? (string) $rule['ash'] : (string) $answer['group'],
		);
	}
	return array(
		'q'     => bundle_boss_answer_question( (string) $answer['group'], $axis ),
		'group' => (string) $answer['group'],
	);
}

// -----------------------------------------------------------------
// What the shop set, said to the shopper: "Included on every item".
// -----------------------------------------------------------------

/**
 * What every unit of this product carries in this row, one entry per
 * question: the answer's words, its picture (when its set shows shoppers
 * pictures) and the question's heading. A one-off is not here: it is not on
 * the item, and is said once for the bundle.
 *
 * @param WC_Product $product The component.
 * @param array      $item    Its bundle row or slot.
 * @return array<string,array{label:string,image:string,parts:array,group:string}> Question => answer.
 */
function bundle_boss_unit_included( $product, $item ): array {
	if ( ! $product instanceof WC_Product || ! bundle_boss_unit_row_sets_answers( $item ) ) {
		return array();
	}
	$out   = array();
	$rules = bundle_boss_unit_rules( $item, $product );
	foreach ( bundle_boss_unit_fixed_answers( $product, bundle_boss_unit_choice_context( $item, $product ) ) as $axis => $answer ) {
		// A quiet gate (bundle_boss_unit_answer_is_quiet) is not an inclusion
		// a customer is told of: what it unlocks is listed, it is not.
		if ( ! $answer['once'] && '' !== $answer['label'] && empty( $answer['quiet'] ) ) {
			$asks = bundle_boss_unit_answer_question( $answer, (string) $axis, $rules );
			$q    = $asks['q'];
			if ( isset( $out[ $q ] ) ) {
				// Several of the product's own options standing for one of the
				// others' ("Its own options": a front and a back for one print)
				// are one line for that option, naming each of them.
				$first               = $out[ $q ]['parts'] ? $out[ $q ]['parts'] : bundle_boss_unit_answer_parts( $out[ $q ] );
				$out[ $q ]['label'] .= ', ' . $answer['label'];
				$out[ $q ]['parts']  = array_merge( $first, bundle_boss_unit_answer_parts( $answer ) );
				$out[ $q ]['notes'] += (array) ( $answer['notes'] ?? array() );
				$out[ $q ]['image']  = '' !== $out[ $q ]['image'] ? $out[ $q ]['image'] : $answer['image'];
				continue;
			}
			$out[ $q ] = array(
				'label' => $answer['label'],
				'image' => $answer['image'],
				'parts' => $answer['parts'],
				'notes' => (array) ( $answer['notes'] ?? array() ),
				'group' => $asks['group'],
				// A free answer (a gate such as "Add print or embroidery") is
				// said as included, but an item without it is short of nothing
				// a buyer needs told (see bundle_boss_row_included()).
				'free'  => 0.0 === round( (float) $answer['delta'], 6 ),
			);
		}
	}
	ksort( $out );
	return $out;
}

/**
 * Every question this product answers in this row, by name, whatever the
 * answer costs and whether it is charged on each item or once per order.
 * The complement of what an item lacks: a question here is one the item
 * carries, so "Not on this item" is never said of it.
 *
 * @param WC_Product $product The component.
 * @param array      $item    Its bundle row or slot.
 * @return array<string,true> Question => true.
 */
function bundle_boss_unit_answered_questions( $product, $item ): array {
	if ( ! $product instanceof WC_Product || ! bundle_boss_unit_row_sets_answers( $item ) ) {
		return array();
	}
	$out   = array();
	$rules = bundle_boss_unit_rules( $item, $product );
	foreach ( bundle_boss_unit_fixed_answers( $product, bundle_boss_unit_choice_context( $item, $product ) ) as $axis => $answer ) {
		$out[ bundle_boss_unit_answer_question( $answer, (string) $axis, $rules )['q'] ] = true;
	}
	return $out;
}

/**
 * The products a row can put in the basket: its one product, or the pool
 * on offer (a held product is not on offer, so it says nothing).
 *
 * @param array $item The bundle row.
 * @return int[]
 */
function bundle_boss_row_product_ids( array $item ): array {
	if ( function_exists( 'bundle_boss_item_is_choice' ) && bundle_boss_item_is_choice( $item ) ) {
		return function_exists( 'bundle_boss_get_choice_pool_for_sale' ) ? bundle_boss_get_choice_pool_for_sale( $item ) : array();
	}
	// The row's product as the language being browsed knows it, as the bundle
	// itself draws it (a choice pool is already mapped).
	$pid = bundle_boss_localize_product_id( (int) ( $item['product_id'] ?? 0 ) );
	return $pid > 0 ? array( $pid ) : array();
}

/**
 * What a row's products include: the same for all of them (said once, under
 * the row), or `shared` null when they differ (each item says its own). With
 * it, every priced question any of them answers, so an item without one can
 * say so; a free answer is not a thing an item is short of.
 *
 * @param array $item The bundle row.
 * @return array{shared:?array,groups:array<string,string>}
 */
function bundle_boss_row_included( array $item ): array {
	$shared = null;
	$sig    = null;
	$groups = array();
	$differ = false;
	foreach ( bundle_boss_row_product_ids( $item ) as $pid ) {
		$included = bundle_boss_unit_included( wc_get_product( $pid ), $item );
		foreach ( $included as $q => $answer ) {
			if ( empty( $answer['free'] ) ) {
				$groups[ $q ] = $answer['group'];
			}
		}
		$labels = wp_list_pluck( $included, 'label' );
		if ( null === $sig ) {
			$sig    = $labels;
			$shared = $included;
		} elseif ( $labels !== $sig ) {
			$differ = true;
		}
	}
	return array(
		'shared' => $differ ? null : (array) $shared,
		'groups' => $groups,
	);
}

/**
 * What a bundle's page says it includes, and where it says it.
 *
 * Once for the whole bundle when every row includes the same answers;
 * otherwise under each row whose products share theirs, and on each item of
 * a row whose products differ. A one-off is said once for the bundle, for
 * each row that certainly carries it (every product it can sell has it).
 * A row that sets nothing costs nothing here.
 *
 * @param array $items The rows on the page.
 * @return array{bundle:array,rows:array<int|string,array>,once:array<string,string>,once_fees:array<string,float>}
 */
function bundle_boss_bundle_included( array $items ): array {
	$rows  = array();
	$once  = array();
	$fees  = array();
	$first = null;
	$same  = count( $items ) > 1;
	foreach ( $items as $i => $item ) {
		if ( ! is_array( $item ) || ! bundle_boss_unit_row_sets_answers( $item ) ) {
			$same = false; // a row that sets nothing is not embroidered.
			continue;
		}
		$row        = bundle_boss_row_included( $item );
		$rows[ $i ] = $row;
		if ( ! $row['shared'] ) {
			$same = false;
		} elseif ( null === $first ) {
			$first = $row['shared'];
		} elseif ( wp_list_pluck( $row['shared'], 'label' ) !== wp_list_pluck( $first, 'label' ) ) {
			$same = false;
		}
		$certain = null;
		foreach ( bundle_boss_row_product_ids( $item ) as $pid ) {
			$product = wc_get_product( $pid );
			$has     = array_map( static fn( $o ) => $o['label'], bundle_boss_unit_once_answers( $product, $item ) );
			$certain = null === $certain ? $has : array_intersect_key( $certain, $has );
			// What each one-off adds, as shown: the larger stands, as the
			// basket takes it (bundle_boss_line_once_charges).
			foreach ( bundle_boss_unit_once_data( $product, $item ) as $one ) {
				$fees[ $one['q'] ] = max( $fees[ $one['q'] ] ?? 0.0, (float) $one['fee'] );
			}
		}
		$once += (array) $certain;
	}
	return array(
		'bundle'    => ( $same && $first ) ? $first : array(),
		'rows'      => $rows,
		'once'      => $once,
		// Question => its charge as shown, for every one-off said above.
		'once_fees' => array_intersect_key( $fees, $once ),
	);
}

/**
 * The one-off charges a basket line carries: one per question, however many
 * of its units carry the answer and however many rows ask it. Where two
 * products put different prices on the same question, the larger stands, so
 * the shop is never paid less than its own price for the one piece of work.
 *
 * Read from the units' own record, so a re-order and an edit charge exactly
 * what was bought.
 *
 * @param array $bundle_boss The line's bundle data.
 * @return array<string,array{label:string,amount:float}> Question => charge.
 */
function bundle_boss_line_once_charges( array $bundle_boss, ?bool $shop = null ): array {
	$out = array();
	foreach ( (array) ( $bundle_boss['selections'] ?? array() ) as $sel ) {
		foreach ( (array) ( is_array( $sel ) ? ( $sel['options'] ?? array() ) : array() ) as $snap ) {
			$amount = (float) ( is_array( $snap ) ? ( $snap['once'] ?? 0 ) : 0 );
			if ( ! $amount ) {
				continue;
			}
			// Only the shop's (true) or only the customer's (false), where asked.
			if ( null !== $shop && ! empty( $snap['shop'] ) !== $shop ) {
				continue;
			}
			$q = bundle_boss_answer_question( (string) ( $snap['group'] ?? '' ), (string) ( $snap['axis'] ?? '' ) );
			if ( ! isset( $out[ $q ] ) || $amount > $out[ $q ]['amount'] ) {
				$out[ $q ] = array(
					'label'  => (string) ( $snap['label'] ?? '' ),
					'amount' => $amount,
				);
			}
		}
	}
	return $out;
}

/**
 * Every answer a basket line takes once for the whole bundle, charged or
 * not, one per question with the question it answers: what the basket and
 * the order say once, on a line of their own, instead of on every item.
 * The units carry it so the record keeps it; it was never one item's.
 *
 * @param array $bundle_boss The line's bundle data.
 * @return array<string,array{heading:string,label:string,amount:float}> Question => answer.
 */
function bundle_boss_line_once_answers( array $bundle_boss ): array {
	$out = array();
	foreach ( (array) ( $bundle_boss['selections'] ?? array() ) as $sel ) {
		foreach ( (array) ( is_array( $sel ) ? ( $sel['options'] ?? array() ) : array() ) as $snap ) {
			if ( ! is_array( $snap ) || ! array_key_exists( 'once', $snap ) || '' === (string) ( $snap['label'] ?? '' ) ) {
				continue;
			}
			$amount = (float) $snap['once'];
			$q      = bundle_boss_answer_question( (string) ( $snap['group'] ?? '' ), (string) ( $snap['axis'] ?? '' ) );
			if ( ! isset( $out[ $q ] ) || $amount > $out[ $q ]['amount'] ) {
				$out[ $q ] = array(
					'heading' => (string) ( $snap['group'] ?? '' ),
					'label'   => (string) $snap['label'],
					'amount'  => $amount,
					'shop'    => ! empty( $snap['shop'] ),
				);
			}
		}
	}
	return $out;
}

/**
 * The questions a bundle asks of this selection's product in its slot,
 * axis => the words it is asked in. Their answers are listed under the item
 * with their questions, in the basket and the order, rather than run into
 * the item's colour and size. Empty for a bundle that asks none, and in the
 * free build.
 *
 * @param WC_Product|null $bundle  The bundle.
 * @param array           $sel     One of the line's selections.
 * @param WC_Product      $product The selection's product.
 * @return array<string,string>
 */
function bundle_boss_selection_question_axes( $bundle, array $sel, $product ): array {
	if ( ! function_exists( 'bundle_boss_order_questions' ) || ! $product instanceof WC_Product
		|| ! $bundle instanceof WC_Product || ! method_exists( $bundle, 'get_bundle_items' ) || ! isset( $sel['item_index'] ) ) {
		return array();
	}
	$items = (array) $bundle->get_bundle_items();
	$item  = $items[ (int) $sel['item_index'] ] ?? null;
	if ( ! is_array( $item ) ) {
		return array();
	}
	$out = array();
	foreach ( bundle_boss_order_questions( $product, $item ) as $question ) {
		$axis = sanitize_title( (string) ( $question['axis'] ?? '' ) );
		if ( '' !== $axis ) {
			$out[ $axis ] = (string) ( $question['heading'] ?? '' );
		}
	}
	return $out;
}

/**
 * True when this product cannot carry an answer the shop set for its row.
 *
 * A row that says "Left chest embroidery" on every item must never sell an
 * item without it. A product whose own question lacks that answer, hides it,
 * or has no such question at all is held: in a box or a pick-one slot it
 * leaves the offer, and a fixed item holds the whole bundle, until the shop
 * gives it an answer of its own or says the question is not offered on it.
 *
 * An answering plugin from before shop-set answers existed cannot confirm
 * one, and reads the rule's one answer as today's narrowing, so nothing is
 * held on its account.
 *
 * @param WC_Product $product The component.
 * @param array      $item    Its bundle row or slot.
 */
function bundle_boss_unit_held( $product, $item ): bool {
	if ( ! $product instanceof WC_Product || ! is_array( $item ) ) {
		return false;
	}
	$rules  = bundle_boss_unit_rules( $item, $product );
	$wanted = array();
	foreach ( $rules as $gid => $rule ) {
		if ( bundle_boss_unit_rule_is_fixed( $rule ) ) {
			$wanted[ bundle_boss_unit_rule_question( $rule, (string) $gid ) ] = true;
		}
	}
	// The shop's word for this product: a question it says is not offered on
	// it is not one this product has to carry.
	foreach ( (array) ( $item['product_restrictions'][ $product->get_id() ] ?? array() ) as $gid => $rule ) {
		if ( ! empty( $rule['off'] ) ) {
			unset( $wanted[ bundle_boss_unit_rule_question( (array) $rule, (string) $gid ) ] );
		}
	}
	if ( ! $wanted || ! has_filter( 'boss_product_fixed_answers' ) ) {
		return false;
	}
	foreach ( bundle_boss_unit_fixed_answers( $product, bundle_boss_unit_choice_context( $item, $product ) ) as $answer ) {
		unset( $wanted[ bundle_boss_unit_rule_question( (array) ( $rules[ $answer['id'] ] ?? array() ), $answer['id'] ) ] );
	}
	return (bool) $wanted;
}

// -----------------------------------------------------------------
// Normalisation. Every answer passes through here before any render,
// cart or price sees it.
// -----------------------------------------------------------------

/**
 * Shape and cap what was offered as axes.
 *
 * Axis keys become form field names, so they are slugified. Anything without
 * usable options is dropped rather than rendered as an empty control.
 */
function bundle_boss_normalise_unit_axes( $axes, int $max_axes ): array {
	if ( ! is_array( $axes ) ) {
		return array();
	}
	$out = array();
	foreach ( $axes as $key => $axis ) {
		// A cap below one means no cap. An admin screen asking what COULD be
		// offered is a legitimately uncapped question, even though a storefront
		// unit row is not.
		if ( $max_axes > 0 && count( $out ) >= $max_axes ) {
			break; // the cap belongs to the plugin asking, not the one answering.
		}
		$axis = (array) $axis;
		$key  = sanitize_title( (string) $key );
		if ( '' === $key || isset( $out[ $key ] ) ) {
			continue;
		}
		$options = array();
		foreach ( (array) ( $axis['options'] ?? array() ) as $opt ) {
			$opt = (string) $opt;
			if ( '' !== $opt && ! in_array( $opt, $options, true ) ) {
				$options[] = $opt;
			}
		}
		if ( ! $options ) {
			continue; // an axis with nothing to pick is not a choice.
		}
		$labels    = array();
		$swatches  = array();
		$swatches2 = array();
		$images    = array();
		foreach ( $options as $opt ) {
			$labels[ $opt ]    = sanitize_text_field( (string) ( $axis['labels'][ $opt ] ?? $opt ) );
			$swatches[ $opt ]  = bundle_boss_unit_clean_swatch( $axis['swatches'][ $opt ] ?? '' );
			$swatches2[ $opt ] = bundle_boss_unit_clean_swatch( $axis['swatches2'][ $opt ] ?? '' );
			$image             = esc_url_raw( (string) ( $axis['images'][ $opt ] ?? '' ) );
			if ( '' !== $image ) {
				$images[ $opt ] = $image;
			}
		}
		// The choices whose colour the shop cleared on purpose, so nothing here
		// guesses one from the name. Only this question's own choices, and
		// never one that carries a colour after all.
		$no_swatch = array();
		foreach ( (array) ( $axis['no_swatch'] ?? array() ) as $opt ) {
			$opt = (string) $opt;
			if ( in_array( $opt, $options, true ) && '' === $swatches[ $opt ] && ! in_array( $opt, $no_swatch, true ) ) {
				$no_swatch[] = $opt;
			}
		}
		// How the answering plugin draws this question on the product's own
		// page. An answer that says nothing draws as buttons, which is also
		// what an older answering plugin gets.
		$shape = (string) ( $axis['shape'] ?? '' );
		if ( ! in_array( $shape, array( 'square', 'circle', 'card' ), true ) ) {
			$shape = 'square';
		}
		$out[ $key ] = array(
			// The answering plugin's OWN id for this group of choices. Opaque
			// here, and never shown to anyone: its single job is to be the key a
			// merchant's per-bundle restrictions are stored under, so they survive
			// a rename and travel back out in the context unchanged. Falls back to
			// the field name when an answer does not offer one, which is enough to
			// round-trip as long as the answer is consistent with itself.
			'id'        => sanitize_key( (string) ( $axis['id'] ?? $key ) ),
			'label'     => sanitize_text_field( (string) ( $axis['label'] ?? '' ) ),
			// The words the shopper reads the question in, where the answering
			// plugin keeps them apart from the group's own name. A question the
			// bundle asks once for the whole order is put in these words.
			'heading'   => sanitize_text_field( (string) ( $axis['heading'] ?? ( $axis['label'] ?? '' ) ) ),
			'required'  => ! empty( $axis['required'] ),
			'options'   => $options,
			'labels'    => $labels,
			'swatches'  => $swatches,
			'swatches2' => $swatches2,
			'shape'     => $shape,
			'images'    => $images,
			// Charged once per order on the product's own page, so a bundle asks
			// it once for the whole order and charges it once.
			'once'      => ! empty( $axis['once'] ),
		);
		if ( $no_swatch ) {
			// Absent when none, so an answer that clears nothing reads as before.
			$out[ $key ]['no_swatch'] = $no_swatch;
		}
		// The note the shop wrote on each choice ("Our studio sets up your new
		// logo"), shown once the choice is picked, as on the product's own
		// page. Only this question's own choices; absent when none.
		$notes = array();
		foreach ( (array) ( $axis['notes'] ?? array() ) as $opt => $note ) {
			$note = trim( wp_kses_post( (string) $note ) );
			if ( in_array( (string) $opt, $options, true ) && '' !== $note ) {
				$notes[ (string) $opt ] = $note;
			}
		}
		if ( $notes ) {
			$out[ $key ]['notes'] = $notes;
		}
		if ( ! empty( $axis['multi'] ) ) {
			// The shopper ticks several answers on the product's own page.
			// Offered only to an asker that asked for such questions
			// (with_multi): never an axis, since a unit is one of each.
			$out[ $key ]['multi'] = true;
			// Which of those ticks can't go together, so the bundle holds the
			// same rule the product's own page does.
			$apart = bundle_boss_normalise_unit_apart( $axis['apart'] ?? null, $options );
			if ( $apart ) {
				$out[ $key ]['apart'] = $apart;
			}
		}
		// Shown only while another of the product's questions is answered the
		// way its rule says. Offered only to an asker that asked for such
		// questions (with_rules), and read into one shape here.
		$when = bundle_boss_normalise_unit_rule( $axis['when'] ?? null );
		if ( $when ) {
			$out[ $key ]['when'] = $when;
		}
		// The "pick at least one" section the question sits in on the product's
		// own page: its id, its name and the shop's sentence, so a bundle holds
		// the same rule across the questions it puts from that section.
		$section = bundle_boss_normalise_unit_section( $axis['section'] ?? null );
		if ( $section ) {
			$out[ $key ]['section'] = $section;
		}
	}
	return $out;
}

/**
 * A several-of question's "can't go together" rule as the answering plugin
 * hands it over, cleaned: groups of the question's own choices that take one
 * tick at most, choices that take no company, and the sentence a waiting
 * choice shows (one %s, the tick holding it).
 *
 * @param mixed    $apart   As handed over, any shape.
 * @param string[] $options The question's choices.
 * @return array{groups:array<int,array<int,string>>,alone:array<int,string>,say:string}|array Empty when nothing usable is left.
 */
function bundle_boss_normalise_unit_apart( $apart, array $options ): array {
	if ( ! is_array( $apart ) ) {
		return array();
	}
	$known  = array_flip( array_map( 'strval', $options ) );
	$clean  = static function ( $raw ) use ( $known ): array {
		$out = array();
		foreach ( (array) $raw as $key ) {
			$key = sanitize_text_field( (string) $key );
			if ( isset( $known[ $key ] ) ) {
				$out[] = $key;
			}
		}
		return array_values( array_unique( $out ) );
	};
	$groups = array();
	foreach ( (array) ( $apart['groups'] ?? array() ) as $group ) {
		$keys = $clean( $group );
		if ( count( $keys ) > 1 ) {
			$groups[] = $keys;
		}
	}
	$alone = $clean( $apart['alone'] ?? array() );
	if ( ! $groups && ! $alone ) {
		return array();
	}
	$say = sanitize_text_field( (string) ( $apart['say'] ?? '' ) );
	return array(
		'groups' => $groups,
		'alone'  => $alone,
		'say'    => 1 === substr_count( $say, '%s' ) ? $say : '',
	);
}

/**
 * A question's section as the answering plugin hands it over, cleaned: the
 * section's own id, its name, and the sentence the shopper reads when the
 * section's "pick at least one" rule is not met. Anything else is no section.
 *
 * @param mixed $section What the answering plugin offered.
 * @return array{id:string,label:string,msg:string} Empty for none.
 */
function bundle_boss_normalise_unit_section( $section ): array {
	if ( ! is_array( $section ) ) {
		return array();
	}
	$id = sanitize_key( (string) ( $section['id'] ?? '' ) );
	if ( '' === $id ) {
		return array();
	}
	return array(
		'id'    => $id,
		'label' => sanitize_text_field( (string) ( $section['label'] ?? '' ) ),
		'msg'   => sanitize_text_field( (string) ( $section['msg'] ?? '' ) ),
	);
}

/**
 * A question's reveal rule as the answering plugin hands it over, cleaned:
 * which way it acts (show, or hide), and groups of conditions, each naming
 * one of the product's groups of choices by its id, a test, and the answer
 * tested for. Conditions in a group must all hold; any group holding fires
 * the rule. Anything unreadable is dropped, and a rule left with no group is
 * no rule.
 *
 * @param mixed $when The rule as offered.
 * @return array{act:string,groups:array<int,array<int,array{set:string,op:string,value:string|string[]}>>}|array
 */
function bundle_boss_normalise_unit_rule( $when ): array {
	if ( ! is_array( $when ) ) {
		return array();
	}
	$groups = array();
	foreach ( (array) ( $when['groups'] ?? array() ) as $group ) {
		$conds = array();
		foreach ( (array) $group as $cond ) {
			if ( ! is_array( $cond ) ) {
				continue;
			}
			$set = sanitize_key( (string) ( $cond['set'] ?? '' ) );
			$op  = (string) ( $cond['op'] ?? 'is' );
			if ( '' === $set || ! in_array( $op, array( 'is', 'is_not', 'is_any', 'filled', 'empty' ), true ) ) {
				continue; // a trigger that is not a group of choices, or a test this plugin does not know.
			}
			$value = '';
			if ( 'is_any' === $op ) {
				$value = array();
				foreach ( (array) ( $cond['value'] ?? array() ) as $v ) {
					if ( is_scalar( $v ) && '' !== (string) $v && count( $value ) < 20 ) {
						$value[] = (string) $v;
					}
				}
				if ( ! $value ) {
					continue;
				}
			} elseif ( in_array( $op, array( 'is', 'is_not' ), true ) ) {
				$value = is_scalar( $cond['value'] ?? null ) ? (string) $cond['value'] : '';
			}
			$conds[] = array(
				'set'   => $set,
				'op'    => $op,
				'value' => $value,
			);
			if ( count( $conds ) >= 8 ) {
				break;
			}
		}
		if ( $conds ) {
			$groups[] = $conds;
		}
		if ( count( $groups ) >= 6 ) {
			break;
		}
	}
	if ( ! $groups ) {
		return array();
	}
	return array(
		'act'    => 'hide' === (string) ( $when['act'] ?? '' ) ? 'hide' : 'show',
		'groups' => $groups,
	);
}

/**
 * Shape the combinations, and drop any that do not match the offered axes.
 *
 * A combination naming an option the axes do not offer is how a restricted
 * option would sneak back into a bundle that switched it off, so the axes are
 * the authority and the combination list is checked against them.
 */
function bundle_boss_normalise_unit_combinations( $combos, array $axes ): array {
	if ( ! is_array( $combos ) || ! $axes ) {
		return array();
	}
	$out  = array();
	$seen = array();
	foreach ( $combos as $combo ) {
		$combo = (array) $combo;
		$attrs = (array) ( $combo['attributes'] ?? array() );
		$clean = array();
		foreach ( $axes as $axis_key => $axis ) {
			$field = 'attribute_' . $axis_key;
			$value = (string) ( $attrs[ $field ] ?? '' );
			if ( ! in_array( $value, $axis['options'], true ) ) {
				continue 2; // not an offered option, so the whole combination goes.
			}
			$clean[ $field ] = $value;
		}
		$fingerprint = implode( '|', $clean );
		if ( isset( $seen[ $fingerprint ] ) ) {
			continue;
		}
		$seen[ $fingerprint ] = true;

		$img = (array) ( $combo['image'] ?? array() );
		$src = esc_url_raw( (string) ( $img['src'] ?? '' ) );
		// What is left of this combination and the words its own page shows
		// for it, kept only where the answering plugin gave them, so a grid can
		// say and stop at the same thing. Nothing given, nothing added.
		$stock = array();
		if ( isset( $combo['bb_left'] ) && is_numeric( $combo['bb_left'] ) ) {
			$stock['bb_left'] = max( 0, (int) $combo['bb_left'] );
		}
		if ( isset( $combo['bb_left_note'] ) && is_string( $combo['bb_left_note'] ) && '' !== $combo['bb_left_note'] ) {
			$stock['bb_left_note'] = sanitize_text_field( $combo['bb_left_note'] );
		}
		$out[] = $stock + array(
			// Negative by convention for a combination that exists only for this
			// render. The render treats it as opaque; nothing ever loads it.
			'variation_id'          => (int) ( $combo['variation_id'] ?? 0 ),
			'attributes'            => $clean,
			'display_price'         => (float) ( $combo['display_price'] ?? 0 ),
			'display_regular_price' => (float) ( $combo['display_regular_price'] ?? ( $combo['display_price'] ?? 0 ) ),
			// This combination's surcharge in DISPLAY basis. A fixed-price bundle
			// set to charge options on top pulls it back out of the unit price and
			// bills it as a fee, so it has to survive normalisation.
			'bb_delta'              => (float) ( $combo['bb_delta'] ?? 0 ),
			'image'                 => array(
				'src'      => $src,
				'full_src' => esc_url_raw( (string) ( $img['full_src'] ?? $src ) ),
			),
			'is_in_stock'           => ! isset( $combo['is_in_stock'] ) || (bool) $combo['is_in_stock'],
			'is_purchasable'        => ! isset( $combo['is_purchasable'] ) || (bool) $combo['is_purchasable'],
		);
	}
	return $out;
}

/**
 * Shape the snapshots, and refuse any that do not match the offered axes.
 *
 * This is the money seam's guard. A snapshot's delta joins the unit price, so a
 * snapshot naming an option that was never offered would be a price the
 * merchant never set. Checking against the axes means neither a hand-built POST
 * nor a bug in the answering plugin can invent one.
 */
function bundle_boss_normalise_unit_snapshots( $snaps, array $axes ): array {
	if ( ! is_array( $snaps ) || ! $axes ) {
		return array();
	}
	$out  = array();
	$used = array();
	foreach ( $snaps as $snap ) {
		$snap = (array) $snap;
		$axis = sanitize_title( (string) ( $snap['axis'] ?? '' ) );
		$key  = (string) ( $snap['key'] ?? '' );
		if ( ! isset( $axes[ $axis ] ) || isset( $used[ $axis ] ) ) {
			continue; // unknown axis, or a second pick on one already answered.
		}
		// One option, or on a question the shopper ticks several of, every
		// tick joined with "+" as the answering plugin records them.
		$keys = ! empty( $axes[ $axis ]['multi'] ) ? array_filter( explode( '+', $key ), 'strlen' ) : array( $key );
		if ( ! $keys || array_diff( $keys, $axes[ $axis ]['options'] ) ) {
			continue; // an option this component does not offer here.
		}
		$used[ $axis ] = true;
		$out[]         = array(
			'axis'   => $axis,
			'group'  => sanitize_text_field( (string) ( $snap['group'] ?? $axes[ $axis ]['label'] ) ),
			'key'    => $key,
			'label'  => sanitize_text_field( (string) ( $snap['label'] ?? ( $axes[ $axis ]['labels'][ $key ] ?? '' ) ) ),
			'delta'  => (float) ( $snap['delta'] ?? 0 ),
			'swatch' => bundle_boss_unit_clean_swatch( $snap['swatch'] ?? ( $axes[ $axis ]['swatches'][ $key ] ?? '' ) ),
		);
	}
	return $out;
}

/**
 * Which axis a stored snapshot belongs to.
 *
 * Carts and orders written before the contract existed recorded the answering
 * plugin's own id under 'set' instead of an axis, because option sets were the
 * only possible answer at the time. An order is a permanent record and is never
 * rewritten, so it is read on its own terms here rather than migrated.
 *
 * This is the only place in BundleBoss that knows the old shape.
 */
function bundle_boss_unit_snapshot_axis( array $snap ): string {
	$axis = (string) ( $snap['axis'] ?? '' );
	if ( '' !== $axis ) {
		return sanitize_title( $axis );
	}
	$legacy = (string) ( $snap['set'] ?? '' );

	return '' === $legacy ? '' : sanitize_title( 'bbset-' . $legacy );
}

/**
 * An option record as the basket and the order say it. One with answers the
 * customer added to the shop's (BB #160) names the shop's as included, so a
 * receipt and a pick list tell what came in the price from what was added:
 * "Left Breast - Embroidery (included), Right Breast - Print". Any other
 * record says its label, as it always has.
 *
 * @param array $snap One option record.
 */
function bundle_boss_unit_snapshot_words( array $snap ): string {
	$label = (string) ( $snap['label'] ?? '' );
	$inc   = array_values( array_filter( array_map( 'strval', (array) ( $snap['included'] ?? array() ) ) ) );
	$added = array_values( array_filter( array_map( 'strval', (array) ( $snap['picked'] ?? array() ) ) ) );
	if ( ! $inc || ! $added ) {
		return $label;
	}
	/* translators: %s: the options a bundle includes in its price, e.g. "Left Breast - Embroidery" */
	$words = sprintf( __( '%s (included)', 'bundle-boss' ), implode( ', ', $inc ) );
	return $words . ', ' . implode( ', ', $added );
}

/** A swatch is a colour or nothing; anything else is dropped rather than printed. */
function bundle_boss_unit_clean_swatch( $value ): string {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	$hex = sanitize_hex_color( $value );
	return $hex ? $hex : '';
}

/**
 * Each answer of a several-answer question by itself: its words and its
 * picture. One answer, or none, is no list: the label already says it.
 *
 * @param mixed $parts What the answering plugin handed over.
 * @return array<int,array{label:string,image:string}>
 */
/**
 * An answer named part by part: the parts it already lists (several answers
 * on one question), or itself as the one part.
 *
 * @param array $answer A fixed answer, or an Included entry.
 * @return array<int,array{label:string,image:string}>
 */
function bundle_boss_unit_answer_parts( array $answer ): array {
	if ( ! empty( $answer['parts'] ) ) {
		return (array) $answer['parts'];
	}
	return array(
		array(
			'label' => (string) ( $answer['label'] ?? '' ),
			'image' => (string) ( $answer['image'] ?? '' ),
		),
	);
}

/**
 * The notes the answering plugin gave an answer the shop set, answer name =>
 * the shop's own words for it (BB #162). Shown under the Included line only,
 * never kept on the record: the order names the answer, not its description.
 *
 * @param mixed $notes Answer name => note HTML.
 * @return array<string,string>
 */
function bundle_boss_unit_clean_notes( $notes ): array {
	$out = array();
	foreach ( is_array( $notes ) ? $notes : array() as $label => $note ) {
		$label = sanitize_text_field( (string) $label );
		$note  = trim( wp_kses_post( (string) $note ) );
		if ( '' !== $label && '' !== $note ) {
			$out[ $label ] = $note;
		}
	}
	return $out;
}

function bundle_boss_unit_clean_parts( $parts ): array {
	$out = array();
	foreach ( is_array( $parts ) ? $parts : array() as $part ) {
		$label = sanitize_text_field( (string) ( ( (array) $part )['label'] ?? '' ) );
		if ( '' !== $label ) {
			$out[] = array(
				'label' => $label,
				'image' => esc_url_raw( (string) ( ( (array) $part )['image'] ?? '' ) ),
			);
		}
	}
	return count( $out ) > 1 ? $out : array();
}
