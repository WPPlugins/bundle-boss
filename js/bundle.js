( function () {
    'use strict';

    // Boot now if the document is already parsed: on stores whose optimiser
    // defers scripts past DOMContentLoaded, a bare listener registered after
    // the event never fires and the initial state silently never paints
    // (found live on a shop whose box grid booted fully awake, steppers
    // enabled, before any size was chosen).
    function bundleBossReady( fn ) {
        if ( 'loading' !== document.readyState ) { fn(); }
        else { document.addEventListener( 'DOMContentLoaded', fn ); }
    }

    var cfg = window.bundleBoss || {};
    // Where our settings never reached this script (an optimisation plugin
    // delaying or moving them), the page still works with its fallback words,
    // and prices keep the shop's format from the form (js/money.js).
    if ( ! cfg.i18n ) { cfg.i18n = {}; }

    // Never show a broken image inside the configurator: a missing thumbnail
    // size (e.g. thumbnails not regenerated after images were added) falls back
    // to the full-size image, then hides — instead of a broken icon. Works for
    // server-rendered AND JS-swapped images. Image `error` events don't bubble,
    // so this listens in the capture phase.
    document.addEventListener( 'error', function ( e ) {
        var img = e.target;
        if ( ! ( img instanceof HTMLImageElement ) || img.dataset.bbFellBack ) { return; }
        if ( ! img.closest || ! img.closest( '.bundle-boss-form' ) ) { return; }
        img.dataset.bbFellBack = '1';
        var full = img.getAttribute( 'data-full' );
        if ( full && img.src !== full ) { img.src = full; return; }
        img.style.display = 'none';
        img.classList.add( 'bb-thumb-empty' );
    }, true );

    // ------------------------------------------------------------------
    // Price formatting
    // ------------------------------------------------------------------

    // The shop's money format: our settings when they arrived, else the
    // form's data-bb-money (js/money.js). Read each time, not once at load:
    // where the settings never arrive, this script can run before the form
    // exists.
    function moneyFormat() {
        return window.bundleBossMoney( window.bundleBoss );
    }

    // The store's price precision. Never "|| 2": ZERO is falsy in JS, so the
    // shorthand turns a legitimate 0-decimal store (yen, forint, króna) into
    // a 2-decimal one and prints ¥9,499.05 for ¥9,499. js/money.js keeps
    // the zero.
    function priceDecimals() {
        return moneyFormat().decimals;
    }

    // Round money to the store's precision, which is what the cart does before
    // it multiplies by the line quantity (see bundle_boss_set_cart_item_price:
    // round( ..., wc_get_price_decimals() ) then set_price()). The page has to
    // round identically or the two disagree — on a 0-decimal store a per-bundle
    // half-unit goes up here and down server-side, and the page quotes a total
    // the cart will not charge.
    //
    // Rounded as the server rounds it, which is not Math.round: a figure worked
    // out in floating point lands a hair either side of what it means (1.15 -
    // 0.115 is 1.0349999999999999, meant 1.035). The cart settles that hair at
    // 15 significant digits and takes the half away from zero, so it charges
    // 1.04; Math.round took the hair and quoted 1.03, a penny under the charge
    // on about one percentage-discounted total in ninety.
    // bundle_boss_round_money() on the server is the same rule.
    function roundMoney( amount, decimals ) {
        var d = ( undefined === decimals ) ? priceDecimals() : decimals;
        var v = parseFloat( amount ) || 0;
        if ( ! v || ! isFinite( v ) ) { return 0; }
        var f = Math.pow( 10, d );
        var r = Math.floor( parseFloat( ( Math.abs( v ) * f ).toPrecision( 15 ) ) + 0.5 ) / f;
        return v < 0 ? -r : r;
    }

    // What turns a figure the page shows into the price the shop entered, for
    // the bundle an element sits in: 1 where the two are the same basis.
    // data-entry-factor is printed only where they differ (prices entered with
    // VAT and shown without it, or the reverse).
    function bbEntryFactor( el ) {
        var form = el && el.closest ? el.closest( 'form' ) : null;
        return ( form && parseFloat( form.dataset.entryFactor ) ) || 1;
    }

    // A shown price put back on the price the shop entered. WooCommerce works
    // the VAT out to six decimal places, so £4.99 with VAT shows as £4.158333
    // without it, and three of them add up to a hair under the £12.475 the
    // basket shows for the three: the page said £12.47 where the basket said
    // £12.48. Every price the page adds up goes through here first, so a sum
    // it shows is the sum the basket shows. Nothing changes where the shop
    // shows prices as it entered them. A fee is a sum of a few such figures,
    // so it is put back to the nearest 1/100 of a penny; a price to 1/1000.
    function bbShown( el, shown, places ) {
        var k = bbEntryFactor( el );
        return 1 === k ? shown : roundMoney( shown * k, places || 5 ) / k;
    }

    // A percentage off, rounded where the cart rounds it: on the price as the
    // shop entered it, before that price is shown in the page's basis.
    // Rounding the shown figure instead quoted a penny off the basket on about
    // one discounted total in five, for a shop that shows prices in the other
    // basis, and the saving read a penny more than the basket's where the
    // discount landed on a half penny.
    //
    // Under a currency plugin that converts the line as it is read, the
    // basket rounds that price in the shop's money and the plugin converts
    // it once (js/money.js lineRate): taken off the converted items and
    // rounded in lira, a 13.33% bundle read ₺5.391,07 over a basket charging
    // ₺5.390,87. So it is put back in the shop's money, rounded there, and
    // converted at the line's rate.
    function bbAsCharged( form, shown ) {
        var k = bbEntryFactor( form );
        var m = moneyFormat();
        if ( m.lineRate ) {
            return roundMoney( roundMoney( shown * k / m.lineRate, m.lineDecimals ) * m.lineRate ) / k;
        }
        return roundMoney( shown * k ) / k;
    }

    // A price the page shows, as the basket converts it under a currency
    // plugin that converts the line as it is read: each item is shown
    // converted and rounded (¥4.325 for 24.50 euros), but the basket adds the
    // shop's prices and converts the sum once (105 euros, ¥18.536 where the
    // three shown read ¥18.535). Put back in the shop's money and converted
    // without rounding, so a sum of them rounds once, as the basket's does.
    // The figure as shown everywhere else.
    function bbAtLine( shown ) {
        var m = moneyFormat();
        if ( ! m.lineRate ) {
            return shown;
        }
        return roundMoney( shown / m.lineRate, m.lineDecimals ) * m.lineRate;
    }
    window.bundleBossAtLine = bbAtLine;

    function formatPrice( amount ) {
        // A BLANK thousands separator is a real store setting (1160, not
        // 1,160): js/money.js keeps it blank. Where no format reached the
        // page at all, the figure is written plain, never in pounds.
        var m         = moneyFormat();
        // The shopper's decimals, at the rate a print-only currency plugin
        // prints at (js/money.js); the figure as worked out everywhere else.
        var decimals  = m.shown;
        var decSep    = m.decimalSep;
        var thousSep  = m.thousandSep;
        var fmt       = m.format;
        var symbol    = m.symbol;

        // || 0 like roundMoney below: parseFloat( undefined ) is NaN and
        // NaN.toFixed() is the string "NaN", so a missing figure would print
        // "£NaN" at the shopper rather than nothing. Rounded first as the
        // server rounds (roundMoney): toFixed alone rounds the binary hair, so
        // 8.325 printed 8.32 where WooCommerce prints 8.33.
        var fixed    = roundMoney( ( parseFloat( amount ) || 0 ) * m.rate, decimals ).toFixed( decimals );
        var parts    = fixed.split( '.' );
        parts[0]     = parts[0].replace( /\B(?=(\d{3})+(?!\d))/g, thousSep );
        var priceStr = parts[0] + ( decimals ? decSep + parts[1] : '' );
        return fmt.replace( '%1$s', symbol ).replace( '%2$s', priceStr );
    }

    // ── VAT-toggle compatibility (Tax Switch for WooCommerce and its kind) ──
    // Such plugins render every server price in BOTH bases and switch with a
    // class, and they publish wtsCompatibilityObject (with the base tax rate)
    // precisely so plugins that paint prices after page load can join in.
    // Without this, every figure we write froze in one basis: the bundle
    // total stopped answering the toggle after the first repaint, and the
    // tray line prices only ever changed on an add or remove (David's
    // staging, 2026-07-19). setMoney is textContent-fast everywhere else.
    // That object only loads beside certain add-on plugins, so the server
    // also says whether the toggle runs here (cfg.wts), with its rate.
    function bbToggleActive() {
        return !! window.wtsCompatibilityObject || !! ( cfg.wts && cfg.wts.on );
    }

    function bbEscape( s ) {
        var d = document.createElement( 'i' );
        d.textContent = String( s );
        return d.innerHTML;
    }

    /** The price in the OTHER basis, from the toggle plugin's base rate. */
    function bbOtherBasis( amount ) {
        var rate = parseFloat( ( window.wtsCompatibilityObject || {} ).baseTaxRate );
        if ( isNaN( rate ) ) { rate = parseFloat( ( cfg.wts || {} ).rate ) || 0; }
        var f    = 1 + rate / 100;
        return ( cfg.taxBasis === 'incl' ) ? amount / f : amount * f;
    }

    /** Mirror whichever side the toggle currently shows, so a price painted
        after a switch appears in the basis the shopper chose. The toggle's
        own click handler adopts our nodes from then on (same classes). */
    function bbInclActive() {
        // The toggle's own memory first: it stores "switched away from the
        // shop's basis", and reading it has no race with the toggle's paint.
        var raw = null;
        try { raw = window.localStorage.getItem( 'wdevs_tax_switch_is_switched' ); } catch ( err ) { raw = null; }
        if ( null !== raw ) {
            return ( 'incl' === cfg.taxBasis ) !== ( 'true' === String( raw ).trim() );
        }
        var active = document.querySelector( '.wts-price-wrapper .wts-active' );
        if ( active ) { return active.classList.contains( 'wts-price-incl' ); }
        return 'incl' === cfg.taxBasis;
    }

    /** Dual-basis markup for one amount (only built while a toggle plugin is
        present). Mirror Tax Switch's own element exactly: the container, and
        every side carrying wts-active OR wts-inactive. The plugin hides the
        inactive side with `.wts-inactive{display:none!important}`, so a side
        with NEITHER class stays visible - which is why painting only wts-active
        flashed both bases until the toggle's next document pass adopted our
        nodes. With both classes a freshly painted price is right on the spot,
        and the toggle keeps managing it thereafter (same classes). */
    function moneyHTML( amount, format, other ) {
        var f      = format || formatPrice;
        var alt    = ( 'number' === typeof other && isFinite( other ) ) ? other : bbOtherBasis( amount );
        var incl   = ( cfg.taxBasis === 'incl' ) ? amount : alt;
        var excl   = ( cfg.taxBasis === 'incl' ) ? alt : amount;
        var inclOn = bbInclActive();
        return '<span class="wts-price-container"><span class="wts-price-wrapper">'
            + '<span class="wts-price-incl ' + ( inclOn ? 'wts-active' : 'wts-inactive' ) + '">' + bbEscape( f( incl ) ) + '</span>'
            + '<span class="wts-price-excl ' + ( inclOn ? 'wts-inactive' : 'wts-active' ) + '">' + bbEscape( f( excl ) ) + '</span>'
            + '</span></span>';
    }

    /**
     * Write money into an element. $template may carry ONE %s for the price
     * ("You save %s", "+%s"); everything around it is escaped text. $format,
     * when given, writes the amount in a figure's own short form (a badge's
     * "£40"); formatPrice otherwise. $other, when given, is the figure in the
     * toggle's other basis: a part that must add up with its neighbours (a
     * recap line's own price and answers) is worked out in that basis too,
     * where converting it alone could land a penny off their sum. With no
     * toggle plugin present this is exactly textContent = format( amount ).
     */
    function setMoney( el, amount, template, format, other ) {
        if ( ! el ) { return; }
        if ( ! bbToggleActive() ) {
            var text = ( format || formatPrice )( amount );
            el.textContent = template ? template.replace( '%s', text ) : text;
            return;
        }
        var html = moneyHTML( amount, format, other );
        el.innerHTML = template ? bbEscape( template ).replace( '%s', html ) : html;
    }
    /**
     * Frequently bought together inside the summary: its ticked extras ride
     * this form's own add, once, whatever How many? says, so the Total says
     * what that press charges. The box (js/fbt.js) writes their sum on
     * itself in the basis it shows them, and in the other VAT basis when it
     * knows each one's.
     */
    function bbFbtExtra( form ) {
        var box = form.querySelector( '[data-bb-fbt="bundle"]' );
        var pay = box ? parseFloat( box.getAttribute( 'data-bb-extra' ) ) : 0;
        var alt = box ? parseFloat( box.getAttribute( 'data-bb-extra-alt' ) ) : NaN;
        // Each at its own price, as the box strikes it beside the price
        // with the bundle: what they cost bought separately.
        var own    = box ? parseFloat( box.getAttribute( 'data-bb-extra-own' ) ) : 0;
        var ownAlt = box ? parseFloat( box.getAttribute( 'data-bb-extra-own-alt' ) ) : NaN;
        pay = pay > 0 && isFinite( pay ) ? pay : 0;
        own = own > pay && isFinite( own ) ? own : pay;
        return { pay: pay, alt: alt, own: own, ownAlt: own > pay ? ownAlt : alt };
    }

    /**
     * A figure of the bundle's own (its Total) with the ticked extras on top.
     */
    function bbMoneyWithExtras( form, el, amount, template ) {
        var fx = bbFbtExtra( form );
        if ( ! fx.pay ) { setMoney( el, amount, template ); return; }
        var other = bbToggleActive() && isFinite( fx.alt ) ? bbOtherBasis( amount ) + fx.alt : undefined;
        setMoney( el, amount + fx.pay, template, null, other );
    }

    /**
     * The tray's saving, its basis named: "Bought separately: £64.00" (the
     * bundle's items one by one, and the ticked extras each at its own price)
     * over the Total, and "You save £6.40 by buying together", that figure
     * less the Total, to the penny. Said in words, never struck: a struck
     * price reads as the product's own former price, and the bundle was never
     * sold at what its items cost (ASA, Origin Sleep 2026; Sky 2021).
     *
     * A bundle showing its items' regular prices (in India, the M.R.P.)
     * keeps its struck total of those prices, each struck on its own line
     * too, and a bare "You save": its saving counts the items' own sale
     * markdowns, which buying them separately gives as well (28 Oct 2026).
     *
     * @param {number} sep  The bundle's items bought separately (shown basis), extras on top included.
     * @param {number} save What the bundle saves against them.
     * @param {boolean} mrp Regular prices shown and counted in.
     * @param {number} pct  The rate to say beside the saving, when it is the whole story (0: none).
     */
    function bbSayTogether( form, origEl, savingsEl, sep, save, mrp, pct ) {
        var fx     = bbFbtExtra( form );
        var fxSave = Math.max( 0, roundMoney( fx.own - fx.pay ) );
        var all    = roundMoney( save + fxSave );
        // Nothing to pay, nothing said: the basket shows no saving on a line
        // that charges nothing (a free gift box on its own), so neither does
        // the page.
        if ( ! ( all > 0.005 ) || ! ( roundMoney( sep - save ) > 0.005 ) ) {
            if ( origEl )    { origEl.style.display    = 'none'; }
            if ( savingsEl ) { savingsEl.style.display = 'none'; }
            return;
        }
        var toggle = bbToggleActive();
        if ( origEl ) {
            // The other VAT basis: worked out from the figure itself unless
            // extras ride on it, whose own other basis the box knows.
            var sepOther = toggle && fx.own && isFinite( fx.ownAlt ) ? bbOtherBasis( sep ) + fx.ownAlt : undefined;
            origEl.classList.toggle( 'is-struck', !! mrp );
            setMoney( origEl, sep + fx.own, mrp ? null : ( cfg.i18n.boughtSep || 'Bought separately: %s' ), null, sepOther );
            origEl.style.display = 'inline';
        }
        if ( savingsEl ) {
            var label = mrp ? ( cfg.i18n.youSave || 'You save' ) + ' %s' : ( cfg.i18n.saveTogether || 'You save %s by buying together' );
            // The rate only when it is the whole saving: extras saved on
            // beside it make it a smaller share than the rate says.
            if ( pct > 0 && ! fxSave ) { label = label.replace( '%s', '%s (' + pct + '%)' ); }
            var saveOther = toggle && fxSave && isFinite( fx.ownAlt ) && isFinite( fx.alt )
                ? bbOtherBasis( save ) + fx.ownAlt - fx.alt : undefined;
            setMoney( savingsEl, all, label, null, saveOther );
            savingsEl.style.display = 'inline';
        }
    }

    /**
     * "Bought separately: £X · You save £Y by buying together" under a
     * fixed-price bundle's headline price, from the figures the total uses:
     * the bundle alone, as the price above it. Placed once, after the page's own
     * price (outside the form, not a related product's); a page without one
     * shows nothing extra. worth 0 hides it. Off unless the shop switched it
     * on in Bundle Promotions.
     */
    function bbWorthLine( form, worth, save ) {
        if ( '1' !== form.dataset.worthLine ) { return; }
        var el = form.bbWorthEl;
        if ( ! el ) {
            if ( ! worth ) { return; }
            var scope  = form.closest( '.product, .type-product, .wp-block-woocommerce-single-product' ) || document;
            var anchor = null;
            scope.querySelectorAll( '.summary .price, .wp-block-woocommerce-product-price, p.price' ).forEach( function ( p ) {
                if ( ! anchor && ! form.contains( p ) && ! p.closest( '.related, .upsells, .cross-sells, .bundle-boss-items' ) ) {
                    anchor = p;
                }
            } );
            if ( ! anchor ) { return; }
            el = document.createElement( 'p' );
            el.className = 'bb-worth-line';
            anchor.insertAdjacentElement( 'afterend', el );
            form.bbWorthEl = el;
        }
        if ( ! worth ) { el.hidden = true; return; }
        el.hidden = false;
        el.innerHTML = '<span class="bb-worth-was"></span> <span class="bb-worth-dot" aria-hidden="true">·</span> <span class="bb-worth-save"></span>';
        setMoney( el.querySelector( '.bb-worth-was' ), worth, cfg.i18n.boughtSep || 'Bought separately: %s' );
        setMoney( el.querySelector( '.bb-worth-save' ), save, cfg.i18n.saveTogether || 'You save %s by buying together' );
    }

    // A module that paints a figure of its own (Pro: what a slot's answer adds
    // across its items) writes it the way the total is written.
    window.bundleBossSetMoney = setMoney;
    // And rounds it the way the server does, for a module that formats its own.
    window.bundleBossRoundMoney = roundMoney;
    // And puts a price it adds up back on the price the shop entered (bbShown).
    window.bundleBossShown = bbShown;

    // A product's quantity price inside a bundle (Pro, asked of whoever answers
    // for the product's options). The server prints the breaks the row may
    // reach on the element holding the product's units (data-bb-breaks); each
    // says what one unit's own price comes down by there, in the basis prices
    // are entered in, and the share its answers' charges take. Nothing printed,
    // nothing changes.
    function bbBreaks( holder ) {
        if ( ! holder || ! holder.dataset || ! holder.dataset.bbBreaks ) { return null; }
        if ( holder.bbBreaksRaw !== holder.dataset.bbBreaks ) {
            holder.bbBreaksRaw = holder.dataset.bbBreaks;
            try { holder.bbBreaksList = JSON.parse( holder.dataset.bbBreaks ) || []; } catch ( e ) { holder.bbBreaksList = []; }
        }
        return holder.bbBreaksList.length ? holder.bbBreaksList : null;
    }

    /** The break a count of units lands in, or null below the first. */
    function bbBreakAt( holder, units ) {
        var list = bbBreaks( holder );
        var hit  = null;
        ( list || [] ).forEach( function ( b ) {
            if ( units >= b.lo && ( null === b.hi || undefined === b.hi || units <= b.hi ) ) { hit = b; }
        } );
        return hit;
    }

    /**
     * One unit's shown price at the break its row's count reaches: its own
     * price down by the break's saving, and its answers' charges (optShown,
     * taken together) down by the break's share, rounded once to the penny
     * in the entered basis, exactly as the basket does it
     * (bundle_boss_qty_price_cut). vid names the variation where each size
     * saves its own amount.
     */
    function bbBreakUnit( holder, units, unitShown, optShown, vid ) {
        var b = bbBreakAt( holder, units );
        if ( ! b ) { return unitShown; }
        var save = ( b.save && 'object' === typeof b.save ) ? ( parseFloat( b.save[ vid ] ) || 0 ) : ( parseFloat( b.save ) || 0 );
        var k    = bbEntryFactor( holder );
        var cut  = 0;
        // The charges back on the figures the shop entered, to the 1/100 of a
        // penny as bbShown puts a fee back: a 6.25 print shown without VAT is
        // 5.208333, which times 1.2 is a hair under 6.25, and the share then
        // rounded its half penny the other way from the basket (£412.40 quoted
        // for £412.50 charged).
        var opt  = roundMoney( ( parseFloat( optShown ) || 0 ) * k, 4 );
        var pct  = parseFloat( b.pct ) || 0;
        if ( opt > 0 && pct > 0 ) { cut = opt - roundMoney( opt * ( 1 - pct ) ); }
        return unitShown - ( save + cut ) / k;
    }
    /**
     * The share a break takes off one unit's answers at this count, for a
     * recap line to print each answer at what it costs there and not put the
     * share on the item's own price: { pct, k }, or null where none is taken.
     */
    function bbBreakShare( holder, units ) {
        var b   = bbBreakAt( holder, units );
        var pct = b ? ( parseFloat( b.pct ) || 0 ) : 0;
        return pct > 0 ? { pct: pct, k: bbEntryFactor( holder ) } : null;
    }
    window.bundleBossBreakAt    = bbBreakAt;
    window.bundleBossBreakUnit  = bbBreakUnit;
    window.bundleBossBreakShare = bbBreakShare;
    // And, when it injects price HTML the server rendered (a chooser page, a
    // configurator's cards, the chosen bar), points it at the basis the shopper
    // has switched to. The switch's own pass ran at load and never sees these.
    window.bundleBossRepointTax = function ( root ) {
        if ( bbToggleActive() ) { bbRepointTax( bbInclActive(), root || document ); }
    };

    /** Re-point every dual-basis price we painted to the chosen side without a
        recompute - both bases are already in the markup, we only move the
        active/inactive classes. Runs on the toggle's own documented event, so
        any node its scan reaches late (the sticky peek is appended to <body>)
        still answers the switch. Idempotent with the plugin's own pass: it sets
        exactly the classes the plugin would, from the event's own basis flag. */
    function bbRepointTax( incl, root ) {
        ( root || document ).querySelectorAll( '.wts-price-wrapper' ).forEach( function ( w ) {
            var i = w.querySelector( '.wts-price-incl' ),
                x = w.querySelector( '.wts-price-excl' );
            if ( i ) { i.classList.toggle( 'wts-active', incl ); i.classList.toggle( 'wts-inactive', ! incl ); }
            if ( x ) { x.classList.toggle( 'wts-active', ! incl ); x.classList.toggle( 'wts-inactive', incl ); }
        } );
    }
    document.addEventListener( 'wdevs-tax-switch-changed', function ( ev ) {
        var d = ( ev && ev.detail ) || {};
        // The plugin names it displayIncludingTax (its README); older docs said
        // displayIncludingVat. Honour either, and fall back to reading the DOM.
        var incl = typeof d.displayIncludingTax === 'boolean' ? d.displayIncludingTax
                 : typeof d.displayIncludingVat === 'boolean' ? d.displayIncludingVat
                 : bbInclActive();
        bbRepointTax( incl );
    } );

    // ------------------------------------------------------------------
    // Hide/show so no site CSS can repaint a hidden control. The [hidden]
    // attribute alone loses to any theme/custom rule that sets display with
    // more specificity — ".woocommerce button.button { display: inline-flex
    // !important }" is everywhere in the wild and painted the Add and
    // Build-new buttons together. An inline display:none !important is the
    // one author declaration no stylesheet can override, so pair them; the
    // attribute stays authoritative for anyone reading state.
    // ------------------------------------------------------------------

    function bbSetHidden( el, hide ) {
        if ( ! el ) { return; }
        el.hidden = !! hide;
        if ( hide ) {
            el.style.setProperty( 'display', 'none', 'important' );
        } else {
            el.style.removeProperty( 'display' );
        }
    }

    // ------------------------------------------------------------------
    // Find matching variation from the variations JSON array
    // ------------------------------------------------------------------

    function findVariation( variations, selected ) {
        return variations.find( function ( v ) {
            return Object.keys( v.attributes ).every( function ( key ) {
                var vVal = v.attributes[ key ];
                var sVal = selected[ key ] || '';
                return vVal === '' || vVal === sVal;
            } );
        } ) || null;
    }

    // ------------------------------------------------------------------
    // The photograph a unit's picks have settled on, or '' while they have
    // not. Picking Blue settles it before any size is chosen, because every
    // blue size shares one photo; picking only a size settles nothing,
    // because the sizes of different colours do not. So the photo follows
    // the pick that decides it and never guesses a colour nobody chose.
    // ------------------------------------------------------------------

    function bbUnitPhoto( variations, selected ) {
        var picked = Object.keys( selected ).some( function ( key ) { return !! selected[ key ]; } );
        if ( ! picked ) { return ''; }
        var src = '';
        for ( var i = 0; i < variations.length; i++ ) {
            var v    = variations[ i ];
            var fits = Object.keys( v.attributes ).every( function ( key ) {
                var vVal = v.attributes[ key ];
                var sVal = selected[ key ] || '';
                return sVal === '' || vVal === '' || vVal === sVal;
            } );
            if ( ! fits ) { continue; }
            // The uncropped photo, never thumb_src: WooCommerce crops that one
            // square, cutting tall garment photos (see bundle_boss_card_image_size).
            var own = v.image ? ( v.image.src || v.image.thumb_src || '' ) : '';
            if ( ! own || ( src && own !== src ) ) { return ''; }
            src = own;
        }
        return src;
    }

    // An item's own photo follows its picks: the first of its units whose
    // picks settle on a photograph shows it, and with none the item's own
    // picture comes back. The tray's thumbnail strip reads this image, so it
    // follows too. A choice step is left alone: its picture is the chooser's.
    function bbSyncItemPhoto( itemEl, container ) {
        if ( ! itemEl || itemEl.dataset.choice === '1' ) { return; }
        var img = itemEl.querySelector( '.bundle-item-image img' );
        if ( ! img ) { return; }
        var src = '';
        container.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
            if ( ! src && unit.style.display !== 'none' ) { src = unit.dataset.bbPhoto || ''; }
        } );
        if ( ! img.hasAttribute( 'data-bb-own-src' ) ) {
            if ( ! src ) { return; }
            img.setAttribute( 'data-bb-own-src', img.getAttribute( 'src' ) || '' );
            img.setAttribute( 'data-bb-own-srcset', img.getAttribute( 'srcset' ) || '' );
            img.setAttribute( 'data-bb-own-sizes', img.getAttribute( 'sizes' ) || '' );
        }
        if ( src ) {
            if ( img.getAttribute( 'src' ) === src ) { return; }
            img.setAttribute( 'src', src );
            img.removeAttribute( 'srcset' );
            img.removeAttribute( 'sizes' );
            return;
        }
        if ( img.getAttribute( 'src' ) === img.getAttribute( 'data-bb-own-src' ) ) { return; }
        img.setAttribute( 'src', img.getAttribute( 'data-bb-own-src' ) );
        if ( img.getAttribute( 'data-bb-own-srcset' ) ) { img.setAttribute( 'srcset', img.getAttribute( 'data-bb-own-srcset' ) ); }
        if ( img.getAttribute( 'data-bb-own-sizes' ) ) { img.setAttribute( 'sizes', img.getAttribute( 'data-bb-own-sizes' ) ); }
    }

    // ------------------------------------------------------------------
    // Update a single variable unit row.
    // Returns matched variation price (float) or null when incomplete.
    // ------------------------------------------------------------------

    // A bundle set to show it: an on-sale item's regular price, crossed out
    // before the price it is sold at (as on its own page).
    function bbShowWas( priceEl, was, now ) {
        var form = priceEl && priceEl.closest( 'form' );
        if ( ! form || '1' !== form.dataset.showRegular || ! ( was > now + 0.005 ) ) { return; }
        var i18n = cfg.i18n || {};
        // Read aloud as WooCommerce's own sale price reads: the figures are
        // hidden from a screen reader, which hears the two sentences instead.
        var now$ = document.createElement( 'span' );
        now$.setAttribute( 'aria-hidden', 'true' );
        while ( priceEl.firstChild ) { now$.appendChild( priceEl.firstChild ); }
        var del = document.createElement( 'del' );
        del.className = 'bb-was';
        del.setAttribute( 'aria-hidden', 'true' );
        setMoney( del, was );
        var srWas = document.createElement( 'span' );
        var srNow = document.createElement( 'span' );
        srWas.className = srNow.className = 'bb-sr-text';
        srWas.textContent = bbFmt( i18n.wasPrice || 'Original price was: %s.', [ formatPrice( was ) ] );
        srNow.textContent = bbFmt( i18n.nowPrice || 'Current price is: %s.', [ formatPrice( now ) ] );
        priceEl.appendChild( del );
        priceEl.appendChild( srWas );
        priceEl.appendChild( document.createTextNode( ' ' ) );
        priceEl.appendChild( now$ );
        priceEl.appendChild( srNow );
    }

    // A bundle set to show SKUs: a variable item of one unit shows its chosen
    // variation's under its name, and its product's own otherwise. Of two or
    // more units, each shows its own under its price, where its choice is.
    function bbUnitSku( unitEl, match ) {
        var item = unitEl.closest( '.bundle-item' );
        var skuEl = item && item.querySelector( '.bb-item-sku' );
        var val = skuEl && skuEl.querySelector( '.bb-sku-val' );
        if ( ! val ) { return; }
        var shown = Array.prototype.filter.call( item.querySelectorAll( '.bundle-item-unit' ), function ( u ) { return u.style.display !== 'none'; } ).length;
        var one   = 1 === shown;
        val.textContent = ( one && match && match.sku ) ? match.sku : ( skuEl.dataset.bbSku || '' );
        skuEl.title = val.textContent;
        skuEl.classList.toggle( 'is-empty', '' === val.textContent );
        var unitSku = unitEl.querySelector( '.bb-unit-sku' );
        var own     = ! one && match && match.sku ? String( match.sku ) : '';
        if ( ! own ) {
            if ( unitSku ) { unitSku.hidden = true; }
            return;
        }
        if ( ! unitSku ) {
            var priceEl = unitEl.querySelector( '.bundle-item-price' );
            if ( ! priceEl ) { return; }
            unitSku = document.createElement( 'div' );
            unitSku.className = 'bb-item-sku bb-unit-sku';
            unitSku.appendChild( document.createTextNode( ( skuEl.firstChild && skuEl.firstChild.nodeType === 3 ? skuEl.firstChild.nodeValue : 'SKU: ' ) ) );
            var uval = document.createElement( 'span' );
            uval.className = 'bb-sku-val';
            unitSku.appendChild( uval );
            priceEl.parentNode.appendChild( unitSku );
        }
        unitSku.querySelector( '.bb-sku-val' ).textContent = own;
        unitSku.title = own;
        unitSku.hidden = false;
    }

    function updateUnit( unitEl, variations ) {
        var selects  = unitEl.querySelectorAll( '.bundle-attr-select' );
        var selected = {};
        var complete = true;

        selects.forEach( function ( sel ) {
            var attr = sel.dataset.attribute;
            var val  = sel.value;
            if ( ! val ) { complete = false; }
            selected[ attr ] = val;
        } );

        var priceEl  = unitEl.querySelector( '.bundle-item-price' );
        var stockEl  = unitEl.querySelector( '.bundle-unit-stock' );
        var thumbEl  = unitEl.querySelector( '.bundle-unit-thumb img' );
        var hiddenId = unitEl.querySelector( '.bundle-variation-id' );

        // "This combination is currently unavailable" is a note on its own
        // line, not a price: written into the price spot it took the price's
        // bold, right-aligned type and, on a phone, a two-line block beside
        // the photo. Set again below only while the picks reach nothing.
        if ( priceEl ) { priceEl.classList.remove( 'bb-unit-price--na' ); }

        // The photograph these picks settle on, for the item's own photo and
        // its tray row. Known as soon as the colour is picked, size or not.
        unitEl.dataset.bbPhoto = bbUnitPhoto( variations, selected );

        function clearUnit() {
            unitEl.dataset.bbMark = '0';
            bbUnitSku( unitEl, null );
            priceEl.textContent = '';
            hiddenId.value      = '';
            if ( stockEl ) { stockEl.style.display = 'none'; }
            if ( thumbEl ) { thumbEl.style.display = 'none'; }
        }

        if ( ! complete ) {
            clearUnit();
            return null;
        }

        var match = findVariation( variations, selected );

        if ( ! match || ! match.is_in_stock ) {
            unitEl.dataset.bbMark = '0';
            bbUnitSku( unitEl, null );
            priceEl.textContent = cfg.i18n.unavailable || 'Unavailable';
            priceEl.classList.add( 'bb-unit-price--na' );
            hiddenId.value      = '';
            if ( stockEl ) { stockEl.style.display = 'none'; }
            if ( thumbEl ) { thumbEl.style.display = 'none'; }
            return null;
        }

        var price = parseFloat( match.display_price );
        // Slot options (Pro): a virtual combination carries its bump sum. In a
        // "charged on top" fixed bundle the bump is a surcharge, not part of
        // the unit price — an extras provider adds it to the total instead,
        // so it is taken OUT of the unit price here to avoid double counting.
        var bbDelta = parseFloat( match.bb_delta ) || 0;
        unitEl.dataset.bbDelta = bbDelta;
        if ( bbDelta ) {
            var bbForm = unitEl.closest( 'form' );
            if ( bbForm && bbForm.dataset.bbBumpMode === 'on_top' ) {
                price -= bbDelta;
            } else if ( bbForm && bbForm.dataset.bbBumpMode === 'picks' ) {
                // The customer's share rides on top; the shop's stays in.
                var bbUnits = unitEl.closest( '.bundle-item-units[data-bb-fixed]' );
                price -= Math.max( 0, bbDelta - ( bbUnits ? ( parseFloat( bbUnits.dataset.bbFixed ) || 0 ) : 0 ) );
            }
        }
        // Fixed-price bundles often carry £0 components (the pack price IS the
        // price) — a per-unit "£0.00" is noise there, so print nothing.
        var bbFixedForm = priceEl.closest( 'form' );
        var bbFixedZero = bbFixedForm && bbFixedForm.dataset.pricingMode === 'fixed' && ! ( price > 0 );
        if ( bbFixedZero ) { priceEl.textContent = ''; } else { setMoney( priceEl, price ); }
        var bbReg = parseFloat( match.display_regular_price ) || 0;
        // The unit's markdown (regular less sale), which a bundle that shows
        // regular prices adds back into its struck total and "You save" (N11).
        unitEl.dataset.bbMark = '0';
        if ( ! bbFixedZero && bbReg > parseFloat( match.display_price ) ) {
            bbShowWas( priceEl, price + ( bbReg - parseFloat( match.display_price ) ), price );
            unitEl.dataset.bbMark = String( bbReg - parseFloat( match.display_price ) );
        }
        bbUnitSku( unitEl, match );
        hiddenId.value      = match.variation_id;

        // Low-stock badge — show when qty is known and ≤ 5.
        if ( stockEl ) {
            var sQty = ( match.bundle_boss_stock_qty !== null && match.bundle_boss_stock_qty !== undefined )
                ? parseInt( match.bundle_boss_stock_qty, 10 ) : null;
            if ( sQty !== null && sQty > 0 && sQty <= 5 ) {
                stockEl.textContent = sQty === 1
                    ? ( cfg.i18n.stockOne || 'Only 1 left' )
                    : ( cfg.i18n.stockLow || 'Only {n} left' ).replace( '{n}', sQty );
                stockEl.style.display = '';
            } else {
                stockEl.style.display = 'none';
            }
        }

        // Swap thumbnail if variation has its own image.
        if ( thumbEl ) {
            var imgSrc = match.image && match.image.src ? match.image.src : '';
            if ( imgSrc ) {
                thumbEl.src           = imgSrc;
                thumbEl.alt           = match.image.alt || '';
                thumbEl.style.display = 'block';
            } else {
                thumbEl.style.display = 'none';
            }
        }

        return price;
    }

    // ------------------------------------------------------------------
    // Balanced option rows. When a row of options wraps, the wrap point
    // is whatever happens to fit, so five colours read as an awkward
    // 4 + 1. Rebalance: keep the row count the layout needs, then
    // spread the items evenly across those rows (3 + 2), and leave
    // anything that fits one row alone. Computed from live widths on
    // every resize — nothing is hard-coded per option count.
    // ------------------------------------------------------------------

    function bbBalanceRow( el ) {
        var avail = el.parentElement ? el.parentElement.clientWidth : 0;
        if ( avail <= 0 ) { return; }
        // Settled at this width already — stops the ResizeObserver feedback
        // loop our own restyle would otherwise cause.
        if ( el.dataset.bbBalancedAt === String( avail ) ) { return; }
        el.dataset.bbBalancedAt = String( avail );

        // A colour's open row sits among the tiles (the grid script moves
        // it there) and spans every column: it is not one of the items.
        var items = Array.prototype.filter.call( el.children, function ( c ) {
            return c.offsetWidth > 0 && ! c.classList.contains( 'bb-grid-panel' );
        } );

        var style = getComputedStyle( el );
        var gap   = parseFloat( style.columnGap ) || 0;

        if ( 'grid' === style.display ) {
            // auto-fill grid: read the natural column count at this width,
            // then re-declare the track list with the even split.
            el.style.gridTemplateColumns = '';
            if ( items.length < 3 ) { return; }
            var cols = ( getComputedStyle( el ).gridTemplateColumns || '' ).split( ' ' ).filter( Boolean ).length;
            if ( cols < 2 || items.length <= cols ) { return; }
            var rows = Math.ceil( items.length / cols );
            var even = Math.ceil( items.length / rows );
            if ( even < cols ) {
                el.style.gridTemplateColumns = 'repeat(' + even + ', minmax(0, 1fr))';
            }
            return;
        }

        // flex-wrap: find the narrowest width that keeps the same number of
        // rows — that is the most even fill for variable-width chips.
        el.style.maxWidth = '';
        if ( items.length < 3 ) { return; }
        var widths = items.map( function ( c ) { return c.getBoundingClientRect().width; } );
        var rowsAt = function ( w ) {
            var rows = 1, line = 0;
            for ( var i = 0; i < widths.length; i++ ) {
                var need = line > 0 ? gap + widths[ i ] : widths[ i ];
                if ( line > 0 && line + need > w + 0.5 ) { rows++; line = widths[ i ]; }
                else { line += need; }
            }
            return rows;
        };
        var full   = el.clientWidth || avail;
        var target = rowsAt( full );
        // One row, or one item a row already: nothing to spread, and a
        // narrower list would only pull long names away from the edge.
        if ( target <= 1 || target >= items.length ) { return; }
        var lo = Math.ceil( Math.max.apply( null, widths ) );
        var hi = Math.floor( full );
        while ( lo < hi ) {
            var mid = Math.floor( ( lo + hi ) / 2 );
            if ( rowsAt( mid ) <= target ) { hi = mid; } else { lo = mid + 1; }
        }
        el.style.maxWidth = ( hi + 1 ) + 'px';
    }

    var bbBalanceObserver = window.ResizeObserver
        ? new ResizeObserver( function ( entries ) {
            entries.forEach( function ( entry ) { bbBalanceRow( entry.target ); } );
        } )
        : null;

    function bbBalanceRows( root ) {
        ( root || document ).querySelectorAll( '.bb-chips, .bb-grid-tiles' ).forEach( function ( el ) {
            if ( bbBalanceObserver && ! el.dataset.bbBalanced ) {
                el.dataset.bbBalanced = '1';
                bbBalanceObserver.observe( el ); // fires once on observe: initial balance
            } else {
                delete el.dataset.bbBalancedAt;
                bbBalanceRow( el );
            }
        } );
    }

    // A row balanced before the theme's web font arrived was measured in the
    // wider fallback font: seven sizes needed two rows, the row was capped
    // narrow, and when the font landed and every chip shrank nothing re-ran,
    // because a capped row does not change size. The winter pair's sizes sat
    // as 4 + 3 in a 217px box until a colour pick re-balanced them onto one
    // line, so the page moved under the shopper (5 Nov). Balance again once
    // the fonts are in, and after any later font load.
    if ( document.fonts && document.fonts.ready ) {
        document.fonts.ready.then( function () { bbBalanceRows( document ); } );
        if ( document.fonts.addEventListener ) {
            document.fonts.addEventListener( 'loadingdone', function () { bbBalanceRows( document ); } );
        }
    }

    // ------------------------------------------------------------------
    // Show / hide variable unit rows based on a qty spinner value.
    // Clears hidden units so they don't contribute to totals.
    // ------------------------------------------------------------------

    function applyVariableQty( unitsContainer, newQty ) {
        unitsContainer.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
            var idx = parseInt( unit.dataset.unit, 10 );
            if ( idx < newQty ) {
                var wasHidden = unit.style.display === 'none';
                unit.style.display = '';
                if ( wasHidden ) { bbRestoreUnitDefaults( unit ); }
            } else {
                unit.style.display = 'none';
                var hiddenId = unit.querySelector( '.bundle-variation-id' );
                if ( hiddenId ) { hiddenId.value = ''; }
                unit.querySelectorAll( '.bundle-attr-select' ).forEach( function ( s ) { s.value = ''; } );
                unit.querySelectorAll( '.bb-chip.is-selected' ).forEach( function ( c ) {
                    c.classList.remove( 'is-selected' );
                    c.setAttribute( 'aria-pressed', 'false' );
                } );
                var priceEl = unit.querySelector( '.bundle-item-price' );
                if ( priceEl ) { priceEl.textContent = ''; }
                var stockEl = unit.querySelector( '.bundle-unit-stock' );
                if ( stockEl ) { stockEl.style.display = 'none'; }
            }
        } );
        bbSameAllShown( unitsContainer, newQty );
    }

    // "All the same" makes every unit match the first: with one unit there
    // is nothing to match, so the switch shows from the second unit on, and
    // so does "Item 1" (data-bb-one hides it). A switch left on stays on
    // underneath and applies again at two.
    function bbSameAllShown( unitsContainer, qty ) {
        unitsContainer.toggleAttribute( 'data-bb-one', qty < 2 );
        var itemEl = unitsContainer.closest( '.bundle-item' );
        var row    = itemEl ? itemEl.querySelector( '.bb-same-all-row' ) : null;
        if ( row ) { row.hidden = qty < 2; }
    }

    // A unit the quantity brings back starts on the options the page was drawn
    // with (the product's own default colour and size), never blank: the server
    // marks them selected on every unit, and hiding a unit cleared them.
    function bbRestoreUnitDefaults( unit ) {
        var changed = null;
        unit.querySelectorAll( '.bundle-attr-select' ).forEach( function ( s ) {
            if ( s.value !== '' ) { return; }
            var def = Array.from( s.options ).filter( function ( o ) { return o.defaultSelected && o.value !== ''; } )[ 0 ];
            if ( ! def ) { return; }
            s.value = def.value;
            var wrap = unit.querySelector( '.bb-chips[data-for-select="' + s.dataset.attribute + '"]' );
            if ( wrap ) {
                wrap.querySelectorAll( '.bb-chip' ).forEach( function ( c ) {
                    var on = c.dataset.value === def.value;
                    c.classList.toggle( 'is-selected', on );
                    c.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
                } );
            }
            changed = s;
        } );
        if ( changed ) { changed.dispatchEvent( new Event( 'change', { bubbles: true } ) ); }
    }

    // ------------------------------------------------------------------
    // "All the same" helpers
    // ------------------------------------------------------------------

    function syncUnitsFromFirst( unitsContainer ) {
        var units = Array.from( unitsContainer.querySelectorAll( '.bundle-item-unit' ) );
        var first = units[ 0 ];
        if ( ! first ) { return; }
        units.slice( 1 ).forEach( function ( unit ) { bbCopyUnit( first, unit ); } );
    }

    // One unit takes another's picks: its options, and the menu and tick-box
    // personalisation the copier seam carries.
    function bbCopyUnit( first, unit ) {
        first.querySelectorAll( '.bundle-attr-select' ).forEach( function ( src ) {
            var tgt = unit.querySelector( '.bundle-attr-select[data-attribute="' + src.dataset.attribute + '"]' );
            if ( tgt ) { tgt.value = src.value; }
        } );
        first.querySelectorAll( '.bb-chips' ).forEach( function ( srcWrap ) {
            var tgtWrap = unit.querySelector( '.bb-chips[data-for-select="' + srcWrap.dataset.forSelect + '"]' );
            if ( ! tgtWrap ) { return; }
            tgtWrap.querySelectorAll( '.bb-chip' ).forEach( function ( tgtChip ) {
                var srcChip = srcWrap.querySelector( '.bb-chip[data-value="' + tgtChip.dataset.value + '"]' );
                var on      = !! ( srcChip && srcChip.classList.contains( 'is-selected' ) );
                tgtChip.classList.toggle( 'is-selected', on );
                tgtChip.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
            } );
        } );
        // Menu and tick-box personalisation follows the first unit too
        // (the copier seam; unique fields like names stay untouched).
        ( window.bundleBossUnitCopiers || [] ).forEach( function ( copier ) {
            try { copier( first, unit ); } catch ( err ) {}
        } );
    }

    function applySameAll( unitsContainer, isOn ) {
        unitsContainer.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit, idx ) {
            if ( idx === 0 ) { return; }
            if ( isOn ) {
                if ( unit.style.display !== 'none' ) {
                    unit.classList.add( 'bb-unit-synced' );
                }
            } else {
                unit.classList.remove( 'bb-unit-synced' );
            }
        } );
        if ( isOn ) { syncUnitsFromFirst( unitsContainer ); }
    }

    // ------------------------------------------------------------------
    // Accordion helpers
    // ------------------------------------------------------------------

    function setHeaderExpanded( itemEl, expanded ) {
        var header = itemEl.querySelector( '.bb-card-header' );
        if ( header ) { header.setAttribute( 'aria-expanded', expanded ? 'true' : 'false' ); }
    }

    function collapseItem( itemEl ) {
        itemEl.classList.add( 'bundle-item--collapsed' );
        setHeaderExpanded( itemEl, false );
        updateCollapsedSummary( itemEl );
    }

    /**
     * Collapse with a stable visual anchor: when the user collapses from a
     * sticky header deep inside a tall card, compensate the scroll position
     * in the same frame so the header stays exactly where it was clicked —
     * no jump, no scroll animation.
     */
    function collapseItemAnchored( itemEl ) {
        var header     = itemEl.querySelector( '.bb-card-header' );
        var anchorTop  = header ? header.getBoundingClientRect().top : 0;
        var wasScrolled = itemEl.getBoundingClientRect().top < anchorTop - 1;

        collapseItem( itemEl );

        if ( wasScrolled && header ) {
            var delta = header.getBoundingClientRect().top - anchorTop;
            if ( delta ) { window.scrollBy( 0, delta ); }
        }
    }

    function expandItem( itemEl ) {
        // Independent toggle: opening one item no longer collapses the others,
        // so it matches the all-open initial render (no surprise jump to
        // one-at-a-time after the first click).
        itemEl.classList.remove( 'bundle-item--collapsed' );
        setHeaderExpanded( itemEl, true );
    }

    /** Selected option labels for one unit row, e.g. ['Black', 'M']. */
    function unitSelectionParts( unit ) {
        var parts = [];
        unit.querySelectorAll( '.bundle-attr-select' ).forEach( function ( sel ) {
            if ( ! sel.value ) { return; }
            var attrKey   = sel.dataset.attribute;
            var chipsWrap = unit.querySelector( '.bb-chips[data-for-select="' + attrKey + '"]' );
            if ( chipsWrap ) {
                var chip = chipsWrap.querySelector( '.bb-chip.is-selected' );
                // Swatch chips have no text content — use their data-label.
                if ( chip ) { parts.push( chip.dataset.label || chip.textContent.trim() ); }
            } else {
                var opt = sel.options[ sel.selectedIndex ];
                if ( opt && opt.value ) { parts.push( opt.text ); }
            }
        } );
        return parts;
    }

    /** The customer-facing name of an item: chosen product or fixed name. */
    function itemDisplayName( itemEl ) {
        if ( itemEl && itemEl.dataset.choice === '1' ) {
            var chosen = itemEl.querySelector( '.bb-chosen-name' );
            if ( chosen && chosen.textContent.trim() ) {
                return chosen.textContent.trim();
            }
        }
        var nameEl = itemEl ? itemEl.querySelector( '.bb-item-name' ) : null;
        return nameEl ? nameEl.textContent.trim() : '';
    }

    function updateCollapsedSummary( itemEl ) {
        var summaryEl = itemEl.querySelector( '.bb-card-summary' );
        if ( ! summaryEl ) { return; }

        // Group identical units: "XS / Yellow ×10" instead of repeating the
        // same configuration for every one of them.
        var order  = [];
        var counts = {};
        itemEl.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
            if ( unit.style.display === 'none' ) { return; }
            var cfg = unitSelectionParts( unit ).join( ' / ' );
            if ( ! cfg ) { return; }
            if ( ! Object.prototype.hasOwnProperty.call( counts, cfg ) ) {
                order.push( cfg );
                counts[ cfg ] = 0;
            }
            counts[ cfg ] += 1;
        } );
        var parts = order.map( function ( cfg ) {
            return counts[ cfg ] > 1 ? cfg + ' ×' + counts[ cfg ] : cfg;
        } );

        // Choice slots: lead the summary with the chosen product's name.
        if ( itemEl.dataset.choice === '1' ) {
            var chosenName = itemEl.querySelector( '.bb-chosen-name' );
            if ( chosenName && chosenName.textContent.trim() ) {
                parts.unshift( chosenName.textContent.trim() );
            }
        }

        summaryEl.textContent = parts.join( ' · ' );
    }

    // ------------------------------------------------------------------
    // Build recap — the priced line list inside the sticky summary.
    // Fed by the same walk recalcTotal already does, so every line shows
    // the price that actually enters the total (slot discounts included)
    // and the list grows with the build from first paint.
    // ------------------------------------------------------------------

    // Group identical recap lines (same item, options and personalisation) into
    // one "… ×N" with the summed price, mirroring the card summary and the way
    // the cart and order aggregate identical units.
    function groupRecapRows( rows ) {
        var out = [], seen = {};
        rows.forEach( function ( row ) {
            if ( row.isAddon ) { out.push( row ); return; }
            var key = ( row.name || '' ) + '\u0001' + ( row.label || '' ) + '\u0001' +
                ( row.addon && row.addon.note ? row.addon.note : '' ) + ( row._dropped ? '\u0001-' : '' ) + ( row._pending ? '\u0001?' : '' );
            if ( Object.prototype.hasOwnProperty.call( seen, key ) ) {
                var g = out[ seen[ key ] ];
                // One line made of two items cannot say which one its controls
                // would change, so it keeps none.
                if ( g._slot !== row._slot ) { g._edit = ''; }
                // Rows may arrive carrying their own quantity (grid cells, box
                // cards); merging sums real pieces, not line counts.
                g._count = ( g._count || 1 ) + ( row._count || 1 );
                g.price  = ( g.price || 0 ) + ( row.price || 0 );
                g._was   = g._was && row._was ? g._was + row._was : 0;
                if ( g.addon && row.addon ) {
                    var gl = ( g.addon.lines || [] ).map( function ( l, i ) {
                        var rl = ( row.addon.lines || [] )[ i ];
                        return { q: l.q, v: l.v, fee: ( l.fee || 0 ) + ( rl ? rl.fee || 0 : 0 ) };
                    } );
                    g.addon = { note: g.addon.note, fee: ( g.addon.fee || 0 ) + ( row.addon.fee || 0 ), lines: gl };
                }
            } else {
                seen[ key ] = out.length;
                out.push( Object.assign( {}, row ) );
            }
        } );
        return out;
    }

    // ------------------------------------------------------------------
    // Editing from the summary (#169). Each What's inside line of a one-line
    // item carries the item's own quantity and, for an optional item, a
    // remove. They drive the item's card controls (its quantity box and its
    // Include switch) and fire the same change, so the cards, the total and
    // this list all follow one path. A needed item gets no remove: it can
    // never leave the bundle, so a greyed button would only be a dead control
    // (WooCommerce's own Cart block shows "Remove item" on optional bundled
    // items only). The space stays, so the lines keep their columns.
    // ------------------------------------------------------------------
    function bbRecapItemEl( form, row ) {
        return 'number' === typeof row._slot ? form.querySelector( '.bundle-item[data-item-index="' + row._slot + '"]' ) : null;
    }

    function bbRecapButton( act, slot, text, label ) {
        var b = document.createElement( 'button' );
        b.type = 'button';
        b.className = 'bb-recap-btn bb-recap-' + act;
        b.dataset.bbAct  = act;
        b.dataset.bbSlot = String( slot );
        b.textContent = text;
        b.setAttribute( 'aria-label', label );
        return b;
    }

    function bbRecapControls( form, row ) {
        var itemEl = row._edit ? bbRecapItemEl( form, row ) : null;
        if ( ! itemEl ) { return null; }
        var name    = row.name || itemDisplayName( itemEl );
        var i18n    = cfg.i18n || {};
        var out     = { stepper: null, remove: null };
        var spinner = 'qty' === row._edit ? itemEl.querySelector( '.bundle-item-qty-spinner' ) : null;
        var qMin    = spinner ? parseInt( spinner.min, 10 ) || 1 : 0;
        var qMax    = spinner ? parseInt( spinner.max, 10 ) || 0 : 0;
        if ( spinner && ! ( qMax > 0 && qMax <= qMin ) ) {
            var q    = parseInt( spinner.value, 10 ) || qMin;
            var st   = document.createElement( 'span' );
            var less = bbRecapButton( 'less', row._slot, '−', bbFmt( i18n.recapLess || 'Reduce quantity of %s', [ name ] ) );
            var more = bbRecapButton( 'more', row._slot, '+', bbFmt( i18n.recapMore || 'Increase quantity of %s', [ name ] ) );
            var n    = document.createElement( 'output' );
            st.className = 'bb-stepper bb-recap-stepper';
            n.textContent = String( q );
            n.setAttribute( 'aria-label', bbFmt( i18n.recapQtyOf || '%s quantity', [ name ] ) );
            // At a limit a button says so but keeps its place in the tab order
            // (aria-disabled, not disabled): a disabled button drops the
            // keyboard, and the next Enter landed on the other button and
            // stepped the quantity back the other way.
            bbRecapLimit( less, q <= qMin );
            bbRecapLimit( more, qMax > 0 && q >= qMax );
            // From the box as it stands at the press, not as it stood when
            // the line was drawn: a number typed into the card a moment ago
            // is the one a press on the summary steps from.
            less.addEventListener( 'click', function () {
                if ( 'true' === less.getAttribute( 'aria-disabled' ) ) { return; }
                form._bbSaid = { act: 'qty', slot: row._slot, name: name };
                bbRecapSetQty( spinner, ( parseInt( spinner.value, 10 ) || qMin ) - 1 );
            } );
            more.addEventListener( 'click', function () {
                if ( 'true' === more.getAttribute( 'aria-disabled' ) ) { return; }
                form._bbSaid = { act: 'qty', slot: row._slot, name: name };
                bbRecapSetQty( spinner, ( parseInt( spinner.value, 10 ) || qMin ) + 1 );
            } );
            st.appendChild( less );
            st.appendChild( n );
            st.appendChild( more );
            out.stepper = st;
        }
        var toggle = '1' === itemEl.dataset.optional ? itemEl.querySelector( '.bundle-item-include-toggle' ) : null;
        if ( toggle ) {
            var x = bbRecapButton( 'remove', row._slot, '×', bbFmt( i18n.recapRemove || 'Remove %s', [ name ] ) );
            x.addEventListener( 'click', function () {
                form._bbSaid = { act: 'remove', slot: row._slot, name: name };
                bbRecapInclude( toggle, false );
            } );
            out.remove = x;
        } else {
            out.remove = document.createElement( 'span' );
            out.remove.className = 'bb-recap-btn-slot';
            out.remove.setAttribute( 'aria-hidden', 'true' );
        }
        return out.stepper || toggle ? out : null;
    }

    function bbRecapLimit( btn, atLimit ) {
        if ( atLimit ) { btn.setAttribute( 'aria-disabled', 'true' ); } else { btn.removeAttribute( 'aria-disabled' ); }
    }

    function bbRecapSetQty( spinner, q ) {
        var qMin = parseInt( spinner.min, 10 ) || 0;
        var qMax = parseInt( spinner.max, 10 ) || 0;
        q = Math.max( qMin, qMax > 0 ? Math.min( qMax, q ) : q );
        var itemEl = spinner.closest( '.bundle-item' );
        var units  = itemEl ? itemEl.querySelector( '.bundle-item-units' ) : null;
        var shown  = units ? Array.prototype.filter.call( units.querySelectorAll( '.bundle-item-unit' ), function ( u ) { return u.style.display !== 'none'; } ) : [];
        var form   = spinner.closest( 'form' );
        var list   = form ? form.querySelector( '.bb-recap-list' ) : null;
        // The list stands still until the press is whole: drawn in between,
        // with the new unit not yet chosen, the line lost its stepper and
        // the keyboard with it.
        var wasHeld = !! ( list && list._bbHeld );
        if ( list ) { list._bbHeld = true; }
        spinner.value = String( q );
        spinner.dispatchEvent( new Event( 'change', { bubbles: true } ) );
        // A variable item's line stands for units that are all one choice, so
        // a + there means one more of that choice: the unit it brings back
        // takes the first unit's picks rather than the product's defaults.
        if ( units && shown.length ) {
            var added = Array.prototype.filter.call( units.querySelectorAll( '.bundle-item-unit' ), function ( u ) {
                return u.style.display !== 'none' && shown.indexOf( u ) === -1;
            } );
            if ( added.length ) {
                added.forEach( function ( u ) { bbCopyUnit( shown[ 0 ], u ); } );
                updateItemDoneState( itemEl );
                recalcTotal( form );
            }
        }
        // A pointer's press is let go by its own release (bbRecapHold).
        if ( list && ! wasHeld ) {
            list._bbHeld = false;
            var pending = list._bbPending;
            list._bbPending = null;
            if ( pending ) { renderRecap( form, pending ); }
        }
    }

    function bbRecapInclude( toggle, on ) {
        toggle.checked = on;
        toggle.dispatchEvent( new Event( 'change', { bubbles: true } ) );
    }

    function bbRecapDropped( form, row ) {
        var li     = document.createElement( 'li' );
        var name   = document.createElement( 'span' );
        var itemEl = bbRecapItemEl( form, row );
        var toggle = itemEl ? itemEl.querySelector( '.bundle-item-include-toggle' ) : null;
        var i18n   = cfg.i18n || {};
        li.className = 'bb-recap-edit bb-recap-dropped';
        name.className = 'bb-recap-name';
        name.textContent = row.name;
        // Struck through for the eye; said in words for a screen reader.
        name.setAttribute( 'aria-hidden', 'true' );
        var said = document.createElement( 'span' );
        said.className = 'bb-sr-text';
        said.textContent = bbFmt( i18n.recapRemoved || 'Removed: %s', [ row.name ] );
        li.appendChild( name );
        li.appendChild( said );
        if ( toggle ) {
            var add = bbRecapButton( 'back', row._slot, i18n.recapAddBack || 'Add back', bbFmt( i18n.recapAddBackOf || 'Add back %s', [ row.name ] ) );
            add.addEventListener( 'click', function () {
                form._bbSaid = { act: 'back', slot: row._slot, name: row.name };
                bbRecapInclude( toggle, true );
            } );
            li.appendChild( add );
        }
        return li;
    }

    // An item still waiting for a choice (a door frame with no finish yet):
    // its name, and in the muted words the Add button uses, what it waits
    // for ("Choose your finish"). That takes the shopper to the choice: the
    // card opened and brought into view, and from the keyboard the choice
    // itself focused, as a press on Add that cannot add yet does.
    function bbRecapPending( form, row ) {
        var li     = document.createElement( 'li' );
        var name   = document.createElement( 'span' );
        var itemEl = bbRecapItemEl( form, row );
        li.className = 'bb-recap-pending';
        name.className = 'bb-recap-name';
        name.textContent = row._count > 1 ? row.name + ' ×' + row._count : row.name;
        li.appendChild( name );
        var gaps = itemEl ? bbItemGaps( itemEl ) : [];
        var owed = gaps.length || ! itemEl ? null : bbItemOwed( form, itemEl );
        var text = gaps.length ? bbChooseText( gaps[ 0 ].name ) : ( owed && owed.text ? owed.text.replace( /[.!]$/, '' ) : '' );
        if ( ! text ) { return li; }
        var go = bbRecapButton( 'choose', row._slot, text, '' );
        go.removeAttribute( 'aria-label' ); // its words are its name
        go.addEventListener( 'click', function () {
            var now = bbItemGaps( itemEl );
            var at  = now.length ? now[ 0 ].group : itemEl;
            bbRevealFor( form, at );
            bbScrollTo( at );
            if ( bbPressedByKey ) {
                var target = now.length && now[ 0 ].focus.getClientRects().length ? now[ 0 ].focus : bbFirstControl( at );
                if ( target ) { target.focus( { preventScroll: true } ); }
            }
        } );
        li.appendChild( go );
        return li;
    }

    // What a press on the summary did, said once to a screen reader: the
    // list is drawn afresh on every change, so a polite live region beside
    // it carries the news ("ND Glass Pivot quantity 3", "Removed: …").
    function bbRecapAnnounce( recap, form ) {
        var said = form._bbSaid;
        if ( ! said ) { return; }
        form._bbSaid = null;
        var i18n = cfg.i18n || {};
        var live = recap.querySelector( '.bb-recap-said' );
        if ( ! live ) {
            live = document.createElement( 'span' );
            live.className = 'bb-recap-said bb-sr-text';
            live.setAttribute( 'aria-live', 'polite' );
            recap.appendChild( live );
        }
        var text = '';
        if ( 'qty' === said.act ) {
            var spin = bbRecapItemEl( form, { _slot: said.slot } );
            spin = spin ? spin.querySelector( '.bundle-item-qty-spinner' ) : null;
            text = spin ? bbFmt( i18n.recapQtyOf || '%s quantity', [ said.name ] ) + ' ' + spin.value : '';
        } else if ( 'remove' === said.act ) {
            text = bbFmt( i18n.recapRemoved || 'Removed: %s', [ said.name ] );
        } else if ( 'back' === said.act ) {
            text = bbFmt( i18n.recapBack || 'Added back: %s', [ said.name ] );
        }
        // Emptied first, so the same words twice in a row are said twice.
        live.textContent = '';
        setTimeout( function () { live.textContent = text; }, 50 );
    }

    // A press on one of the summary's own controls holds the list still until
    // it ends. The press itself can redraw the list (it takes the focus from
    // a quantity just typed into a card, whose change redraws the summary),
    // and a control replaced between the press and the release never gets
    // the click: the first press after typing was lost.
    function bbRecapHold( list, form ) {
        if ( list._bbHoldWired ) { return; }
        list._bbHoldWired = true;
        var release = function () {
            if ( ! list._bbHeld ) { return; }
            list._bbHeld = false;
            var pending = list._bbPending;
            list._bbPending = null;
            if ( pending ) { renderRecap( form, pending ); }
        };
        list.addEventListener( 'pointerdown', function ( e ) {
            if ( e.target.closest && e.target.closest( '[data-bb-act]' ) ) { list._bbHeld = true; }
        } );
        // The click comes after the release; let it land first.
        list.addEventListener( 'click', function () { setTimeout( release, 0 ); }, true );
        // A press that slides off and lets go elsewhere brings no click.
        document.addEventListener( 'pointerup', function () { if ( list._bbHeld ) { setTimeout( release, 400 ); } } );
        document.addEventListener( 'pointercancel', function () { setTimeout( release, 0 ); } );
    }

    function renderRecap( form, rows ) {
        var recap = form.querySelector( '.bb-build-recap' );
        if ( ! recap ) { return; }

        var list = recap.querySelector( '.bb-recap-list' );
        bbRecapHold( list, form );
        if ( list._bbHeld ) {
            list._bbPending = rows;
            return;
        }
        // The list is drawn afresh on every change, so a press on one of its
        // own controls would lose the keyboard's place: remember it, give it back.
        var had = list.contains( document.activeElement ) ? document.activeElement : null;
        var keep = had && had.dataset.bbAct ? had.dataset.bbAct + '\u0001' + had.dataset.bbSlot : '';
        var scrolled = list.scrollTop;
        list.textContent = '';
        rows = groupRecapRows( rows );
        // Before anything is chosen the summary stays shut, as it always has;
        // once it shows, an item still waiting for a choice keeps its line.
        var chosenAny = rows.some( function ( row ) { return ! row.isAddon && ! row._dropped && ! row._pending; } );
        if ( ! chosenAny ) {
            rows = rows.filter( function ( row ) { return ! row._pending; } );
        }
        // The lines carry their own controls only where the bundle ticks it
        // (On the bundle page); every other bundle keeps the plain lines.
        var editable = '1' === form.dataset.summaryEdit;
        // An item drawn as several lines (a variable item in three sizes) has
        // no one line to carry its quantity, so only a one-line item is edited here.
        var linesOf = {};
        rows.forEach( function ( row ) {
            if ( ! row.isAddon && ! row._dropped && ! row._pending && 'number' === typeof row._slot ) { linesOf[ row._slot ] = ( linesOf[ row._slot ] || 0 ) + 1; }
        } );
        // A bundle that asks questions (Pro) lists each item with its photo,
        // its answers and what they add, the way the basket lists it. Every
        // other bundle keeps the one-line list.
        var rich = !! form.querySelector( '.bb-asks, .bb-row-asks' );
        recap.classList.toggle( 'bb-recap-rich', rich );
        var lineSlot; // the slot of the last item line, which the extras below it belong to
        rows.forEach( function ( row ) {
            // An optional item the shopper took out keeps its line, struck
            // through, with the way back on it, so nothing silently vanishes.
            if ( row._dropped ) {
                list.appendChild( bbRecapDropped( form, row ) );
                return;
            }
            // An item still waiting for a choice: its line says what it
            // waits for, and that takes the shopper to it.
            if ( row._pending ) {
                list.appendChild( bbRecapPending( form, row ) );
                lineSlot = row._slot;
                return;
            }
            // A bundle-level offer or fee (BOGO saving, gift wrap) rides the whole
            // bundle, not one line — render it as its own full-width row with its
            // amount, so it never reads as belonging to the item above it and the
            // struck-through subtotal is self-explaining.
            if ( row.bundleLevel && row.addon && row.addon.note ) {
                var oli    = document.createElement( 'li' );
                var oname  = document.createElement( 'span' );
                var oprice = document.createElement( 'span' );
                var ofee = row.addon.fee;
                oli.className    = 'bb-recap-offer-row' + ( ofee < 0 ? ' bb-recap-offer-saving' : '' );
                oname.className  = 'bb-recap-name';
                oprice.className = 'bb-recap-price';
                oname.textContent = row.addon.note;
                if ( ofee < 0 )      { setMoney( oprice, -ofee, '−%s' ); }
                else if ( ofee > 0 ) { setMoney( oprice, ofee, '+%s' ); }
                else                 { oprice.textContent = ''; }
                oli.appendChild( oname );
                oli.appendChild( oprice );
                list.appendChild( oli );
                return;
            }

            // An item's extras with no line of the item above them (a Pick
            // many slot's picks, personalisation on an item not chosen yet)
            // stand as the item's own line, named, so they never read as
            // belonging to the slot above.
            if ( row.isAddon && row.name && row.addon && row.addon.note && row._slot !== lineSlot ) {
                var ali    = document.createElement( 'li' );
                var aname  = document.createElement( 'span' );
                var aprice = document.createElement( 'span' );
                aname.className   = 'bb-recap-name';
                aprice.className  = 'bb-recap-price';
                aname.textContent = row.addon.lines && row.addon.lines.length ? row.name : row.name + ' · ' + row.addon.note;
                if ( row.addon.lines && row.addon.lines.length ) { aprice.textContent = ''; }
                else if ( row.addon.fee > 0 ) { setMoney( aprice, row.addon.fee, '+%s' ); } else { aprice.textContent = ''; }
                ali.appendChild( aname );
                ali.appendChild( aprice );
                list.appendChild( ali );
                bbAddonLines( list, row.addon, 'bb-recap-addon-row' );
                lineSlot = row._slot;
                return;
            }

            if ( ! row.isAddon && rich ) {
                list.appendChild( bbRecapItem( row ) );
                lineSlot = row._slot;
            } else if ( ! row.isAddon ) {
                var li    = document.createElement( 'li' );
                var name  = document.createElement( 'span' );
                var price = document.createElement( 'span' );
                name.className    = 'bb-recap-name';
                price.className   = 'bb-recap-price';
                var recapBase     = row.label ? row.name + ' · ' + row.label : row.name;
                var ctl           = editable && 1 === linesOf[ row._slot ] ? bbRecapControls( form, row ) : null;
                // With its own stepper the line shows the count there, not as "×N".
                name.textContent  = row._count > 1 && ! ( ctl && ctl.stepper ) ? recapBase + ' ×' + row._count : recapBase;
                // A box with hidden item prices keeps them out of the recap
                // too; the total row below still shows what is charged.
                if ( row.noPrice ) { price.textContent = ''; } else { setMoney( price, row.price ); }
                li.appendChild( name );
                li.className = 'bb-recap-line';
                if ( ctl ) {
                    li.className = 'bb-recap-line bb-recap-edit';
                    if ( ctl.stepper ) { li.appendChild( ctl.stepper ); }
                    li.appendChild( price );
                    li.appendChild( ctl.remove );
                } else {
                    li.appendChild( price );
                }
                list.appendChild( li );
                // The line's regular price crossed out before what it costs,
                // as its card shows it, where the bundle shows regular prices.
                if ( ! row.noPrice && row._was > row.price + 0.005 ) { bbShowWas( price, row._was, row.price ); }
                lineSlot = row._slot;
            }

            // Personalisation, attributed to the line it belongs to.
            if ( row.addon && row.addon.note && bbAddonLines( list, row.addon, 'bb-recap-addon-row' ) ) {
                // one line per answer, drawn above
            } else if ( row.addon && row.addon.note ) {
                var sub    = document.createElement( 'li' );
                var sname  = document.createElement( 'span' );
                var sprice = document.createElement( 'span' );
                sub.className    = 'bb-recap-addon-row';
                sname.className  = 'bb-recap-name';
                sprice.className = 'bb-recap-price';
                sname.textContent  = row.addon.note;
                if ( row.addon.fee > 0 ) { setMoney( sprice, row.addon.fee, '+%s' ); } else { sprice.textContent = ''; }
                sub.appendChild( sname );
                sub.appendChild( sprice );
                list.appendChild( sub );
            }
        } );

        // Once one line can be edited, every item line takes the same columns,
        // so the prices stay in one column down the list.
        list.classList.toggle( 'bb-recap-editing', !! list.querySelector( '.bb-recap-edit' ) );
        if ( list.querySelector( '.bb-recap-edit' ) ) {
            list.querySelectorAll( 'li.bb-recap-pending' ).forEach( function ( li ) { li.classList.add( 'bb-recap-edit' ); } );
            list.querySelectorAll( 'li.bb-recap-line:not(.bb-recap-edit)' ).forEach( function ( li ) {
                var slot = document.createElement( 'span' );
                slot.className = 'bb-recap-btn-slot';
                slot.setAttribute( 'aria-hidden', 'true' );
                li.classList.add( 'bb-recap-edit' );
                li.appendChild( slot );
            } );
        }

        list.scrollTop = scrolled;
        if ( keep ) {
            // A remove turns its line into Add back, and Add back into a remove:
            // the keyboard follows to the control that took its place.
            var swap = { remove: 'back', back: 'remove' };
            var find = function ( k ) {
                return Array.prototype.filter.call( list.querySelectorAll( '[data-bb-act]' ), function ( b ) {
                    return b.dataset.bbAct + '\u0001' + b.dataset.bbSlot === k;
                } )[ 0 ];
            };
            var parts = keep.split( '\u0001' );
            // A − or + at its limit keeps the keyboard (aria-disabled): the
            // next press does nothing rather than step the other way.
            var back = find( keep ) || ( swap[ parts[ 0 ] ] ? find( swap[ parts[ 0 ] ] + '\u0001' + parts[ 1 ] ) : null );
            if ( back ) { back.focus( { preventScroll: true } ); }
        }
        bbRecapAnnounce( recap, form );

        bbSetHidden( recap, ! rows.length );

        // Feed the tray's "In your box" head: total item count, and open the
        // readback by default for high-variety builds (many distinct lines, e.g.
        // a pick-and-mix) where the cards can't be eyeballed — but stay collapsed
        // for simple bundles where the cards already tell the story. Once the
        // shopper toggles it themselves, we stop auto-managing it.
        var itemCount = 0, groups = 0;
        rows.forEach( function ( row ) { if ( ! row.isAddon && ! row._dropped ) { itemCount += ( row._count || 1 ); groups++; } } );

        // Thumbnail strip: the first few picked products' photos (+N overflow),
        // so "In your box" reads at a glance without opening the list.
        var thumbsWrap = form.querySelector( '.bb-box-thumbs' );
        if ( thumbsWrap ) {
            thumbsWrap.textContent = '';
            var srcs = [];
            form.querySelectorAll( '.bundle-item:not(.bundle-item-excluded)' ).forEach( function ( itemEl ) {
                if ( srcs.length >= 5 ) { return; }
                // Real product photos only: skip the dashed empty tile and the
                // grey WooCommerce placeholder (a photo-less chosen product must
                // not put an "empty picture" in the strip).
                var img = itemEl.querySelector( '.bb-chosen-bar:not([hidden]) .bb-chosen-thumb, .bundle-item-image img:not(.bb-thumb-empty)' );
                var src = img && img.getAttribute( 'src' );
                if ( src && src.indexOf( 'woocommerce-placeholder' ) === -1 && srcs.indexOf( src ) === -1 ) { srcs.push( src ); }
            } );
            // Build-a-box picks live on pool cards, not .bundle-item wrappers,
            // so a box-only bundle fed the strip nothing. Cards with a
            // positive quantity contribute their photos the same way.
            form.querySelectorAll( '.bb-box-card' ).forEach( function ( cardEl ) {
                if ( srcs.length >= 5 ) { return; }
                var q = cardEl.querySelector( '.bb-box-qty' );
                if ( ! q || ! ( parseInt( q.value, 10 ) > 0 ) ) { return; }
                var img = cardEl.querySelector( 'img.bb-box-card-img' );
                var src = img && img.getAttribute( 'src' );
                if ( src && src.indexOf( 'woocommerce-placeholder' ) === -1 && srcs.indexOf( src ) === -1 ) { srcs.push( src ); }
            } );
            // The strip summarises VARIETY — a single thumbnail would just
            // repeat the image sitting beside it (e.g. a one-item personalised
            // bundle), so it only renders once there are two distinct photos.
            if ( srcs.length >= 2 ) {
                srcs.forEach( function ( src ) {
                    var im = document.createElement( 'img' );
                    im.src = src;
                    im.alt = '';
                    im.loading = 'lazy';
                    thumbsWrap.appendChild( im );
                } );
                if ( itemCount > srcs.length ) {
                    var more = document.createElement( 'span' );
                    more.className = 'bb-box-thumb-more';
                    more.textContent = '+' + ( itemCount - srcs.length );
                    thumbsWrap.appendChild( more );
                }
            }
        }

        var countEl = form.querySelector( '.bb-box-count' );
        if ( countEl ) {
            var ctpl = itemCount === 1 ? ( cfg.i18n.itemOne || '%s item' ) : ( cfg.i18n.itemMany || '%s items' );
            countEl.textContent = itemCount ? bbFmt( ctpl, [ itemCount ] ) : '';
        }
        if ( ! recap.dataset.userToggled ) {
            var want = groups > 3;
            if ( recap.open !== want ) { recap._prog = true; recap.open = want; recap._prog = false; }
        }
        bbFoldThumbs( form );
    }

    // While a recap that carries its own photos is open, the strip of photos
    // above it folds away: the same pictures twice would only crowd the tray.
    // Closed, the strip is the at-a-glance view again.
    function bbFoldThumbs( form ) {
        var recap = form.querySelector( '.bb-build-recap' );
        var strip = form.querySelector( '.bb-box-thumbs' );
        if ( ! recap || ! strip ) { return; }
        strip.classList.toggle( 'bb-box-thumbs--folded', recap.classList.contains( 'bb-recap-rich' ) && recap.open );
    }

    /**
     * What one item of a recap line costs on its own and what each answer adds
     * to it, in the shown basis and, under a VAT toggle, the other one. Every
     * figure is its own amount rounded on its own, and the parts are printed
     * only where they add up to what one item comes to, and that times the
     * count to the line, in either basis. The own price used to be what was
     * left of the rounded total, which printed it a penny off the item's own
     * card (£8.32 for a £9.99 shirt shown without VAT, whose card says £8.33).
     * Null when the line shows no parts: prices hidden, a slot discount inside
     * the price, no answer that changes it, or figures that will not add up
     * (the answers are then listed without figures rather than in sums a
     * penny out). The basket applies the same rule (bundle_boss_cart_asked_row).
     */
    function bbRecapParts( row, count ) {
        var answers = row.answers || [];
        if ( row.noPrice || ! answers.length ) { return null; }
        if ( 'number' === typeof row._factor && 1 !== row._factor ) { return null; }
        var priced = answers.some( function ( a ) { return 'number' === typeof a.fee && 0 !== roundMoney( a.fee ); } );
        if ( ! priced ) { return null; }
        var raw    = parseFloat( row.price ) || 0;
        var unit   = raw / count;
        var exact  = answers.map( function ( a ) { return 'number' === typeof a.fee ? a.fee : 0; } );
        // Under a quantity break that takes its share off the answers too, each
        // answer is printed at what it costs there, cut on its own to the penny
        // in the entered basis as the basket prints it; the item keeps the rest.
        var share  = row.share;
        if ( share && share.pct > 0 ) {
            exact = exact.map( function ( f ) { return f > 0 ? roundMoney( roundMoney( f * share.k, 4 ) * ( 1 - share.pct ) ) / share.k : f; } );
        }
        var parts  = bbRecapSplit( unit, exact, count, raw );
        if ( ! parts ) { return null; }
        if ( bbToggleActive() ) {
            var other = bbRecapSplit( bbOtherBasis( unit ), exact.map( function ( f ) { return bbOtherBasis( f ); } ), count, bbOtherBasis( raw ) );
            if ( ! other ) { return null; }
            parts.eachOther = other.each;
            parts.feesOther = other.fees;
            parts.ownOther  = other.own;
            parts.lineOther = other.line;
        }
        return parts;
    }

    /** bbRecapParts in one basis: the rounded figures, or null where they do not add up. */
    function bbRecapSplit( unit, exactFees, count, exactLine ) {
        var minor = function ( v ) { return Math.round( roundMoney( v ) * Math.pow( 10, priceDecimals() ) ); };
        var each  = roundMoney( unit );
        var fees  = exactFees.map( function ( f ) { return roundMoney( f ); } );
        var own   = roundMoney( unit - exactFees.reduce( function ( s, f ) { return s + f; }, 0 ) );
        var line  = roundMoney( exactLine );
        var parts = minor( own ) + fees.reduce( function ( s, f ) { return s + minor( f ); }, 0 );
        if ( own < 0 || parts !== minor( each ) || minor( each * count ) !== minor( line ) ) { return null; }
        return { line: line, each: each, own: own, fees: fees };
    }

    /**
     * One item's line in a bundle that asks questions: its photo, its name and
     * line price, its colour and size with what the item costs on its own, a
     * line for each answer with what it adds, and what one item comes to.
     */
    function bbRecapItem( row ) {
        var count = row._count > 1 ? row._count : 1;
        var parts = bbRecapParts( row, count );
        var li    = document.createElement( 'li' );
        li.className = 'bb-recap-item';

        var photo;
        if ( row.photo ) {
            photo         = document.createElement( 'img' );
            photo.src     = row.photo;
            photo.alt     = '';
            photo.loading = 'lazy';
        } else {
            photo = document.createElement( 'span' );
        }
        photo.className = 'bb-recap-photo';
        li.appendChild( photo );

        var body = document.createElement( 'div' );
        body.className = 'bb-recap-body';

        var head  = document.createElement( 'div' );
        var name  = document.createElement( 'span' );
        var price = document.createElement( 'span' );
        head.className    = 'bb-recap-head';
        name.className    = 'bb-recap-name';
        price.className   = 'bb-recap-price';
        name.textContent  = row.name || '';
        if ( count > 1 ) {
            var qty = document.createElement( 'span' );
            qty.className   = 'bb-recap-qty';
            qty.textContent = '×' + count;
            name.appendChild( document.createTextNode( ' ' ) );
            name.appendChild( qty );
        }
        if ( row.noPrice ) {
            price.textContent = '';
        } else if ( parts ) {
            setMoney( price, parts.line, null, null, parts.lineOther );
        } else {
            setMoney( price, row.price );
        }
        head.appendChild( name );
        head.appendChild( price );
        body.appendChild( head );

        if ( row.variant || parts ) {
            var variant = document.createElement( 'div' );
            variant.className   = 'bb-recap-variant';
            variant.textContent = row.variant || '';
            if ( parts ) {
                var own = document.createElement( 'span' );
                own.className = 'bb-recap-own';
                setMoney( own, parts.own, row.variant ? ' · %s' : '%s', null, parts.ownOther );
                variant.appendChild( own );
            }
            body.appendChild( variant );
        }

        ( row.answers || [] ).forEach( function ( a, i ) {
            var line = document.createElement( 'div' );
            line.className = 'bb-recap-answer';
            if ( a.q ) {
                var q = document.createElement( 'span' );
                q.className   = 'bb-recap-q';
                q.textContent = a.q + ':';
                line.appendChild( q );
                line.appendChild( document.createTextNode( ' ' ) );
            }
            line.appendChild( document.createTextNode( a.a ) );
            var fee = parts ? parts.fees[ i ] : 0;
            if ( fee ) {
                var f = document.createElement( 'span' );
                f.className = 'bb-recap-fee';
                setMoney( f, Math.abs( fee ), fee < 0 ? ' · −%s' : ' · +%s', null, parts.feesOther ? Math.abs( parts.feesOther[ i ] ) : undefined );
                line.appendChild( f );
            }
            body.appendChild( line );
        } );

        // What one item comes to, when the line holds more than one.
        if ( parts && count > 1 ) {
            var each = document.createElement( 'div' );
            each.className = 'bb-recap-each';
            setMoney( each, parts.each, cfg.i18n.eachPrice || '%s each', null, parts.eachOther );
            body.appendChild( each );
        }

        li.appendChild( body );
        return li;
    }

    // ------------------------------------------------------------------
    // Public build-changed event.
    //
    // 'bundle_boss:build_changed' fires on the form (bubbling) after every
    // recalculation, carrying the structured build state. Outcome widgets
    // — spec panels, weight totals, anything derived from the selection —
    // listen for it and render into the container printed by the
    // bundle_boss_after_summary PHP action. The detail shape is a public
    // contract; additions are fine, changes bump detail.version.
    // ------------------------------------------------------------------

    function collectBuildItems( form ) {
        var items = [];
        form.querySelectorAll( '.bundle-item' ).forEach( function ( itemEl ) {
            var entry = {
                index:     parseInt( itemEl.dataset.itemIndex, 10 ),
                included:  ! itemEl.classList.contains( 'bundle-item-excluded' ),
                choice:    itemEl.dataset.choice === '1',
                productId: null,
                qty:       0,
                units:     [],
            };

            if ( entry.choice ) {
                var chosen = itemEl.querySelector( '.bundle-choice-chosen-id' );
                entry.productId = chosen && chosen.value ? parseInt( chosen.value, 10 ) : null;
            } else {
                entry.productId = parseInt( itemEl.dataset.productId, 10 ) || null;
            }

            if ( ! entry.included ) {
                items.push( entry );
                return;
            }

            // A build-a-box slot: no single chosen product — the picks live in
            // the box's own quantity inputs. Count them here so outcome widgets
            // (the configurator's "N items in your build", spec panels) see the
            // fill instead of a permanent zero.
            var boxEl = itemEl.querySelector( '.bb-box' );
            if ( boxEl ) {
                entry.box = true;
                var picked = 0;
                // A box card is either a classic stepper (.bb-box-qty) or an Order
                // Builder matrix cell (.bb-grid-qty) — never both on one card — so
                // the union counts every pick with no double count. Without the
                // .bb-grid-qty half a matrix box read a permanent zero here (the
                // configurator outcome said "Start choosing" with a full box).
                boxEl.querySelectorAll( '.bb-box-qty, .bb-grid-qty' ).forEach( function ( q ) {
                    picked += parseInt( q.value, 10 ) || 0;
                } );
                entry.qty = picked;
                items.push( entry );
                return;
            }

            var unitsWrap = itemEl.querySelector( '.bundle-item-units' );
            if ( unitsWrap ) {
                unitsWrap.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
                    if ( unit.style.display === 'none' ) { return; }
                    var hiddenId   = unit.querySelector( '.bundle-variation-id' );
                    var attributes = {};
                    unit.querySelectorAll( '.bundle-attr-select' ).forEach( function ( s ) {
                        if ( s.value ) {
                            attributes[ s.dataset.attribute.replace( /^attribute_/, '' ) ] = s.value;
                        }
                    } );
                    entry.units.push( {
                        unit:        parseInt( unit.dataset.unit, 10 ),
                        variationId: hiddenId && hiddenId.value ? parseInt( hiddenId.value, 10 ) : null,
                        attributes:  attributes,
                    } );
                } );
                entry.qty = entry.units.length;
            } else {
                var simpleEl = itemEl.querySelector( '.bundle-simple-item' );
                if ( simpleEl ) {
                    var spinner = itemEl.querySelector( '.bundle-item-qty-spinner' );
                    entry.qty   = spinner
                        ? parseInt( spinner.value, 10 ) || 1
                        : parseInt( simpleEl.dataset.quantity, 10 ) || 1;
                }
            }

            items.push( entry );
        } );
        return items;
    }

    function emitBuildChanged( form, complete, total, subtotal ) {
        var detail = {
            version:     1,
            bundleId:    parseInt( form.dataset.productId, 10 ),
            complete:    complete,
            pricingMode: ( form.dataset.pricingMode === 'fixed' || form.dataset.pricingMode === 'amount' ) ? form.dataset.pricingMode : 'discount',
            discountPct: parseFloat( form.dataset.discount ) || 0,
            subtotal:    subtotal,
            total:       total,
            items:       collectBuildItems( form ),
        };
        // The last state stays on the form, so a widget that starts listening
        // after the first paint (the configurator's counter) starts from it.
        form.bbLastBuild = detail;
        form.dispatchEvent( new CustomEvent( 'bundle_boss:build_changed', { bubbles: true, detail: detail } ) );
    }

    // ------------------------------------------------------------------
    // Recalculate running total across the whole form.
    // Enables / disables the submit button.
    // ------------------------------------------------------------------

    // Per-element add-on extras (Builder personalisation): a fee + a short note
    // of what was entered, attributed to the unit/item it belongs to so the
    // recap explains the total. Empty by default, so a plain bundle is unaffected.
    function extrasFor( providers, el ) {
        var fee = 0, line = 0, notes = [], lines = [];
        ( providers || [] ).forEach( function ( fn ) {
            var r = fn( el );
            if ( r ) {
                var f = parseFloat( r.fee );
                if ( ! isNaN( f ) ) { fee += bbShown( el, f, 4 ); }
                // The part of fee taken once for the basket line, whatever
                // the bundle quantity (Pro: an artwork setup charged once).
                var lnf = parseFloat( r.line );
                if ( ! isNaN( lnf ) && lnf ) { line += bbShown( el, lnf, 4 ); }
                if ( r.note ) { notes.push( r.note ); }
                ( r.lines || [] ).forEach( function ( l ) {
                    var lf = parseFloat( l.fee );
                    lines.push( { q: l.q || '', v: l.v || '', fee: isNaN( lf ) ? 0 : bbShown( el, lf, 4 ) } );
                } );
            }
        } );
        return { fee: fee, line: line, note: notes.join( ' · ' ), lines: lines };
    }
    // The tray's lines for an item's extras: one per answer, named by its
    // question, with what each adds (his call, 19 Oct 2026). A provider that
    // gives no lines keeps its one note.
    function bbAddonLines( list, addon, rowClass ) {
        var ls = addon && addon.lines && addon.lines.length ? addon.lines : null;
        if ( ! ls ) { return false; }
        ls.forEach( function ( l ) {
            var li    = document.createElement( 'li' );
            var name  = document.createElement( 'span' );
            var price = document.createElement( 'span' );
            li.className    = rowClass;
            name.className  = 'bb-recap-name';
            price.className = 'bb-recap-price';
            name.textContent = l.q && l.v ? l.q + ': ' + l.v : ( l.q || l.v );
            if ( l.fee > 0 ) { setMoney( price, l.fee, '+%s' ); } else { price.textContent = ''; }
            li.appendChild( name );
            li.appendChild( price );
            list.appendChild( li );
        } );
        return true;
    }

    // What the answers the customer gives once for the whole order add to one
    // item of this element's product (Pro: the print, asked after the items).
    // Part of the item's price, so every discount treats it like the item.
    // Nothing hooked, nothing added.
    function bbAskDelta( el ) {
        return typeof window.bundleBossAskDelta === 'function' ? ( parseFloat( window.bundleBossAskDelta( el ) ) || 0 ) : 0;
    }

    // A recap line's words: the item's own choices, then the answers given
    // for it, as the basket lists them ("Black / M / Left chest print").
    // Nothing hooked, its own choices alone.
    function bbRecapLabel( parts, el ) {
        var words = typeof window.bundleBossAskWords === 'function' ? window.bundleBossAskWords( el ) : [];
        return parts.concat( words ).filter( Boolean ).join( ' / ' );
    }

    // The same answers, each with its question and what it adds to one item
    // (Pro): [ { q, a, fee } ]. Nothing hooked, none.
    function bbRecapAnswers( el ) {
        return typeof window.bundleBossAskParts === 'function' ? ( window.bundleBossAskParts( el ) || [] ) : [];
    }

    // The photo beside an item's recap line: the product chosen in the slot,
    // else the item's own. Never WooCommerce's grey placeholder.
    function bbItemPhoto( itemEl ) {
        var img = itemEl ? itemEl.querySelector( '.bb-chosen-bar:not([hidden]) .bb-chosen-thumb, .bundle-item-image img:not(.bb-thumb-empty)' ) : null;
        var src = img ? img.getAttribute( 'src' ) : '';
        return src && src.indexOf( 'woocommerce-placeholder' ) === -1 ? src : '';
    }
    window.bundleBossItemPhoto = bbItemPhoto;

    function bbSlotOf( itemEl ) {
        var n = itemEl ? parseInt( itemEl.dataset.itemIndex, 10 ) : NaN;
        return isNaN( n ) ? undefined : n;
    }

    // The recap reads in the page's order, slot by slot, as the basket does.
    // The walk visits one kind of item at a time (variable items, then simple
    // ones, then those a module prices), so a grid in the first slot would
    // otherwise follow a variable item in the second. The lines of one slot
    // keep their order, and a line for the whole bundle stays at the end.
    function bbRecapInPageOrder( rows ) {
        return rows.map( function ( row, i ) { return { row: row, i: i }; } ).sort( function ( a, b ) {
            var sa = 'number' === typeof a.row._slot ? a.row._slot : Infinity;
            var sb = 'number' === typeof b.row._slot ? b.row._slot : Infinity;
            if ( sa !== sb ) { return sa < sb ? -1 : 1; }
            return a.i - b.i;
        } ).map( function ( x ) { return x.row; } );
    }

    function recalcTotalBase( form ) {
        var total        = 0;
        var extra        = 0;
        var extraSavings = 0; // the saving portion of bundle extras (e.g. BOGO), shown as "you save"
        var extraInFrom  = 0; // bundle extras the From price already holds (see below)
        var extraWorth   = 0; // one-offs a fixed price includes: never charged, still worth their price
        var extraOnce    = 0; // the part of extra charged once for the basket line, whatever the quantity
        var picks       = 0; // items in the bundle priced as extras (Pick many), outside total
        var priced      = false; // a provider priced its item on purpose, even at 0.00 (a free box size)
        var pack        = 0;     // the part of total that is a box's pack price: the bundle's discount never reaches it
        var offerUnits  = [];    // every unit's price as it counts in total, for an offer (BOGO) to free at that price
        var packGain    = 0;     // what a box's items cost on their own above its pack price (in extraSavings too)
        var slotSave    = 0;     // what a slot's own % off takes off its items (in extraSavings too)
        // What the basket's single conversion adds to total under a plugin
        // that converts the line as it is read (bbAtLine); 0 everywhere else.
        // It moves what is paid, never the items' own prices "Bought
        // separately" adds up, which the basket shows as sold one by one.
        var lineGap     = 0;
        var allDone      = true;
        var discount     = parseFloat( form.dataset.discount ) || 0;
        var amount       = bbShown( form, parseFloat( form.dataset.discountAmount ) || 0 );
        var recapRows    = [];
        // A bundle set to show regular prices (in India, the M.R.P.) measures
        // its struck total and "You save" from them, as the basket does
        // (bundle_boss_selection_markdown): each fixed item's regular price
        // less its sale price, summed here and added back below (N11).
        var showMrp      = '1' === form.dataset.showRegular;
        var markdown     = 0;
        function itemMark( itemEl, mark ) {
            if ( ! showMrp || ! ( mark > 0 ) || ! itemEl || '1' === itemEl.dataset.choice ) { return 0; }
            markdown += mark;
            return mark;
        }

        // Per-item price multiplier — choice slots may carry a slot discount.
        function itemFactor( itemEl ) {
            if ( ! itemEl ) { return 1; }
            var pct = parseFloat( itemEl.dataset.choiceDiscount ) || 0;
            return pct > 0 ? 1 - pct / 100 : 1;
        }

        // Item-scope extras are collected from three different walks below, and
        // an item can be reachable from more than one of them, so remember which
        // items have already been asked. Without this an item counted twice pays
        // its extra twice, which is the opposite defect and just as wrong.
        var extrasSeen = [];
        function itemExtrasOnce( itemEl ) {
            if ( ! itemEl || extrasSeen.indexOf( itemEl ) !== -1 ) {
                return { fee: 0, note: '' };
            }
            extrasSeen.push( itemEl );
            return extrasFor( window.bundleBossItemExtras, itemEl );
        }

        // Pick-one choice slots: an included slot with no chosen product is
        // incomplete. Only applies when the slot HAS a chooser (a hidden
        // chosen-id): a build-a-box choice slot has no chosen-id and reports its
        // own completeness through an item provider, so it's skipped here.
        form.querySelectorAll( '.bundle-item[data-choice="1"]' ).forEach( function ( itemEl ) {
            if ( itemEl.classList.contains( 'bundle-item-excluded' ) ) { return; }
            var chosen = itemEl.querySelector( '.bundle-choice-chosen-id' );
            if ( chosen && ! chosen.value ) { allDone = false; }
        } );

        // Variable items.
        form.querySelectorAll( '.bundle-item-units' ).forEach( function ( container ) {
            // Skip if parent optional item is excluded.
            var itemEl = container.closest( '.bundle-item' );
            if ( itemEl && itemEl.classList.contains( 'bundle-item-excluded' ) ) { return; }

            var variations = JSON.parse( container.dataset.variations || '[]' );
            // The row's count for a quantity break: every unit showing, each
            // size counted, as the basket counts the row.
            var rowUnits = Array.prototype.filter.call( container.querySelectorAll( '.bundle-item-unit' ), function ( u ) {
                return u.style.display !== 'none';
            } ).length;
            // One choice, shown once (data-bb-one-choice): its price says how
            // many it is for, where a row per item used to say it by counting.
            if ( container.hasAttribute( 'data-bb-one-choice' ) ) {
                var bbOnePrice = container.querySelector( '.bundle-item-unit .bb-unit-price' );
                if ( bbOnePrice ) {
                    if ( rowUnits > 1 ) { bbOnePrice.setAttribute( 'data-bb-times', rowUnits + ' \u00d7 ' ); } else { bbOnePrice.removeAttribute( 'data-bb-times' ); }
                }
            }
            var unitRows = [];
            var waiting  = 0; // units still waiting for a choice
            container.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
                if ( unit.style.display === 'none' ) { return; } // hidden by qty spinner
                var price = updateUnit( unit, variations );
                if ( price === null ) {
                    allDone = false;
                    waiting++;
                } else {
                    var uOwn = price; // what the unit's own price line shows
                    var uAsk = bbAskDelta( unit );
                    price = bbShown( unit, price + uAsk );
                    if ( container.dataset.bbBreaks ) {
                        var uVid   = unit.querySelector( '.bundle-variation-id' );
                        var uBroke = bbBreakUnit( container, rowUnits, price, ( parseFloat( unit.dataset.bbDelta ) || 0 ) + uAsk, uVid ? uVid.value : '' );
                        // The unit's own price line says what the break made of it.
                        var uPriceEl = unit.querySelector( '.bundle-item-price' );
                        if ( uPriceEl && uBroke < price && uPriceEl.textContent ) {
                            setMoney( uPriceEl, uOwn - ( price - uBroke ) );
                        }
                        price = uBroke;
                    }
                    var linePrice = price * itemFactor( itemEl );
                    total += linePrice;
                    lineGap += ( bbAtLine( price ) - price ) * itemFactor( itemEl );
                    if ( ! itemEl.classList.contains( 'bb-item-price-hidden' ) ) { slotSave += price - linePrice; }
                    offerUnits.push( linePrice );
                    var ux = extrasFor( window.bundleBossUnitExtras, unit );
                    extra += ux.fee;
                    extraOnce += ux.line;
                    var uparts = unitSelectionParts( unit );
                    var uMark  = itemMark( itemEl, parseFloat( unit.dataset.bbMark ) || 0 );
                    var uRow   = {
                        name:    itemDisplayName( itemEl ),
                        label:   bbRecapLabel( uparts, unit ),
                        variant: uparts.filter( Boolean ).join( ' / ' ),
                        answers: bbRecapAnswers( unit ),
                        share:   container.dataset.bbBreaks ? bbBreakShare( container, rowUnits ) : null,
                        photo:   unit.dataset.bbPhoto || bbItemPhoto( itemEl ),
                        price:   linePrice,
                        _was:    uMark > 0 ? linePrice + uMark : 0, // the line's regular price, struck
                        addon:   ux,
                        _edit:   'item', // a remove, when optional; its sizes are counted on the card
                        _factor: itemFactor( itemEl ),
                        _slot:   bbSlotOf( itemEl ),
                    };
                    recapRows.push( uRow );
                    unitRows.push( uRow );
                }
            } );
            // Every unit chosen: the summary may step the item's quantity. Where
            // they are all the same choice they stand as one line, which takes
            // the stepper (renderRecap); a + there adds one more of that choice.
            if ( itemEl && unitRows.length === rowUnits && itemEl.querySelector( '.bundle-item-qty-spinner' ) ) {
                unitRows.forEach( function ( r ) { r._edit = 'qty'; } );
            }
            // Units still waiting for a choice keep their place in the
            // summary: named, with what they wait for, so the list never
            // holds fewer than the cards do (a door frame with no finish yet
            // was missing while the rest were listed).
            if ( itemEl && waiting ) {
                recapRows.push( { name: itemDisplayName( itemEl ), label: '', price: 0, _pending: true, _count: waiting, _slot: bbSlotOf( itemEl ) } );
            }

            bbSyncItemPhoto( itemEl, container );

            // Item-scope personalisation, right after this item's units.
            var vix = itemExtrasOnce( itemEl );
            if ( vix.fee || vix.note ) {
                extra += vix.fee;
                extraOnce += vix.line || 0;
                recapRows.push( { name: itemDisplayName( itemEl ), label: '', price: vix.fee, addon: vix, isAddon: true, _slot: bbSlotOf( itemEl ) } );
            }
        } );

        // Simple items.
        form.querySelectorAll( '.bundle-simple-item' ).forEach( function ( el ) {
            var itemEl = el.closest( '.bundle-item' );
            if ( itemEl && itemEl.classList.contains( 'bundle-item-excluded' ) ) { return; }

            var sAsk      = bbAskDelta( el );
            var unitPrice = bbShown( el, ( parseFloat( el.dataset.unitPrice ) || 0 ) + sAsk );
            var spinner   = el.parentElement.querySelector( '.bundle-item-qty-spinner' );
            var qty       = spinner ? parseInt( spinner.value, 10 ) : parseInt( el.dataset.quantity, 10 ) || 1;
            if ( el.dataset.bbBreaks ) {
                unitPrice = bbBreakUnit( el, qty, unitPrice, ( parseFloat( el.dataset.bbDelta ) || 0 ) + sAsk );
            }
            var linePrice = unitPrice * qty * itemFactor( itemEl );
            total        += linePrice;
            lineGap      += ( bbAtLine( unitPrice ) - unitPrice ) * qty * itemFactor( itemEl );
            if ( ! ( itemEl && itemEl.classList.contains( 'bb-item-price-hidden' ) ) ) { slotSave += unitPrice * qty - linePrice; }
            for ( var su = 0; su < qty; su++ ) { offerUnits.push( unitPrice * itemFactor( itemEl ) ); }
            var sRegular  = parseFloat( el.dataset.regularPrice ) || 0;
            var sMark     = sRegular > ( parseFloat( el.dataset.unitPrice ) || 0 )
                ? itemMark( itemEl, ( bbShown( el, sRegular + sAsk ) - bbShown( el, ( parseFloat( el.dataset.unitPrice ) || 0 ) + sAsk ) ) * qty )
                : 0;
            recapRows.push( {
                name:    itemDisplayName( itemEl ),
                _was:    sMark > 0 ? linePrice + sMark : 0, // the line's regular price, struck
                label:   bbRecapLabel( [], el ),
                answers: bbRecapAnswers( el ),
                share:   el.dataset.bbBreaks ? bbBreakShare( el, qty ) : null,
                photo:   bbItemPhoto( itemEl ),
                _count:  qty, // the recap prints ×N; the counter sums pieces
                _edit:   spinner ? 'qty' : 'item', // what the summary line may change (#169)
                price:   linePrice,
                _factor: itemFactor( itemEl ),
                _slot:   bbSlotOf( itemEl ),
            } );

            // Update displayed price for simple item.
            var priceEl = el.querySelector( '.bundle-item-price' );
            if ( priceEl && unitPrice > 0 ) {
                // Slim list prices a quantity range per piece, as a shop prices
                // anything sold by the piece; the total below adds them up.
                // Only there: "1 === sPer" alone was also true in List at a quantity of 1,
                // so List read "£8.00 each" at one and "£16.00" at two (found 5 Nov in a
                // pixel comparison against 6.8.5).
                var sEach = !! spinner && bbSaysWhatItWaitsFor( form );
                var sPer  = sEach ? 1 : qty;
                setMoney( priceEl, unitPrice * sPer, sEach ? ( cfg.i18n.eachPrice || '%s each' ) : null );
                var sReg = parseFloat( el.dataset.regularPrice ) || 0;
                if ( sReg > ( parseFloat( el.dataset.unitPrice ) || 0 ) ) {
                    bbShowWas( priceEl, bbShown( el, sReg + sAsk ) * sPer, unitPrice * sPer );
                }
            }

            // Item-scope personalisation, right after this item's line.
            var six = itemExtrasOnce( itemEl );
            if ( six.fee || six.note ) {
                extra += six.fee;
                extraOnce += six.line || 0;
                recapRows.push( { name: itemDisplayName( itemEl ), label: '', price: six.fee, addon: six, isAddon: true, _slot: bbSlotOf( itemEl ) } );
            }
        } );

        // Modules may own an item's pricing + completeness entirely (Builder:
        // the quantity grid renders neither per-unit blocks nor a simple line).
        // A provider returns { total, done, recap[] } for an item it handles.
        form.querySelectorAll( '.bundle-item' ).forEach( function ( providerItem ) {
            if ( providerItem.classList.contains( 'bundle-item-excluded' ) ) { return; }
            var providerOwned = false;
            var providerDone  = true;
            ( window.bundleBossItemProviders || [] ).forEach( function ( fn ) {
                var r = fn( providerItem );
                if ( ! r ) { return; }
                providerOwned = true;
                var pf = itemFactor( providerItem );
                // A pack price is charged as set (the basket adds it whole), so
                // a slot's % never reaches it: only the rest takes the factor.
                var rPack = r.pack || 0;
                total += ( ( r.total || 0 ) - rPack ) * pf + rPack;
                // A provider that knows its items as the basket converts them
                // (a box, the quantity grid) says so in exact.
                if ( 'number' === typeof r.exact ) { lineGap += ( r.exact - ( r.total || 0 ) ) * pf; }
                // An item whose prices the shop hides says nothing of them in
                // a saving either, as the basket does (bb_any_hidden).
                var rHid = providerItem.classList.contains( 'bb-item-price-hidden' );
                if ( ! rHid ) { slotSave += ( ( r.total || 0 ) - rPack ) * ( 1 - pf ); }
                if ( r.saving && ! ( r.packGain && rHid ) ) {
                    // A provider (the build-a-box quantity break) reports an
                    // already-discounted total plus its saving. Surface the saving
                    // in "you save" only — the total is already net, so a bundle
                    // discount compounds on it correctly, matching the cart.
                    // In full: the slot's own % off is counted on what is
                    // left after it (slotSave), so the two add up to the items
                    // at their own prices, the basket's "Bought separately".
                    extraSavings += r.saving;
                }
                if ( r.done === false ) { allDone = false; providerDone = false; }
                if ( r.picks ) { picks += r.picks; }
                if ( r.priced ) { priced = true; }
                if ( r.pack ) { pack += r.pack; }
                if ( r.packGain && ! rHid ) { packGain += r.packGain; }
                ( r.units || [] ).forEach( function ( u ) { offerUnits.push( u * pf ); } );
                if ( r.recap ) {
                    r.recap.forEach( function ( row ) {
                        row._slot = bbSlotOf( providerItem );
                        recapRows.push( row );
                    } );
                }
            } );

            // The card wears the verdict the gate has just used. These items
            // are finished by a count, and every press that changes the count
            // lands here and nowhere else, so this is where the card learns
            // of it. See bbOwnedVerdict() for what it used to say instead.
            if ( providerOwned ) {
                providerItem.classList.toggle( 'bundle-item--done', providerDone );
            }

            // A provider-owned item renders neither per-unit blocks nor a simple
            // line, so neither walk above reaches it and its item-scope extras
            // were silently dropped: the quantity grid's dearer choices sat in
            // the DOM and nothing ever asked for them, so the page quoted less
            // than the cart charged. Ask here too, once the provider has had it.
            if ( providerOwned ) {
                var pix = itemExtrasOnce( providerItem );
                if ( pix.fee || pix.note ) {
                    extra += pix.fee;
                    extraOnce += pix.line || 0;
                    recapRows.push( { name: itemDisplayName( providerItem ), label: '', price: pix.fee, addon: pix, isAddon: true, _slot: bbSlotOf( providerItem ) } );
                }
            }
        } );

        // Bundle-level extras (Builder: BOGO saving, gift wrap fee). One pass per
        // form, not per item — these ride the whole bundle, not a selection — so
        // they're added once, after the per-item walk, and sit outside the bundle
        // discount. A plain bundle has no provider, so extra stays 0; a negative
        // fee (BOGO) reduces the total.
        var onceBest  = {};
        var worthBest = {};
        // A slot's own % off is a saving the bundle gives, as the basket counts
        // it ("Bought separately" holds those items at their own prices).
        extraSavings += slotSave;
        form.bbOfferUnits = offerUnits; // read by an offer provider below (js/bogo)
        var offerRaw  = 0; // an offer's saving before the bundle % scaled it (BOGO), for a tier to rescale
        var offerFee  = 0; // the same offer's fee as added to extra
        ( window.bundleBossBundleExtras || [] ).forEach( function ( fn ) {
            var r = fn( form );
            if ( ! r ) { return; }
            var f = bbShown( form, parseFloat( r.fee ), 4 );
            // An amount off scales an offer's saving (BOGO) by what it leaves
            // of the bundle's own items, the basket's price / base
            // (bundle_boss_bogo_apply), never off a pack, floored at zero.
            if ( r.offerRaw && form.dataset.pricingMode === 'amount' ) {
                var oBase = total - pack;
                f = oBase > 0 ? -bbShown( form, parseFloat( r.offerRaw ) || 0, 4 ) * Math.max( 0, oBase - amount ) / oBase : 0;
            }
            if ( ! isNaN( f ) && f ) {
                extra += f;
                if ( f < 0 ) { extraSavings += -f; } // a negative extra (BOGO) is a saving
                if ( r.offerRaw ) {
                    offerRaw += bbShown( form, parseFloat( r.offerRaw ) || 0, 4 );
                    offerFee += f;
                }
                // A fee the bundle carries whatever is picked (an answer the
                // shop set, charged once) is already inside the From price.
                // It is not a pick: on its own it must never stand in for
                // the price of the bundle.
                if ( r.inFrom ) { extraInFrom += f; }
                // A fee the basket takes once for the line (Pro: whole-order
                // personalisation), however many bundles are on it.
                if ( r.line && f > 0 ) { extraOnce += f; }
            }
            if ( r.note ) {
                // bundleLevel: this offer/fee rides the whole bundle (BOGO saving,
                // gift wrap), not one line — the recap renders it full width.
                recapRows.push( { isAddon: true, bundleLevel: true, addon: { note: r.note, fee: f || 0 } } );
            }
            // A charge taken once for the bundle, per question (Pro: an artwork
            // setup), whichever provider finds it: r.once = { question: { fee,
            // note } }. The largest per question stands, as the basket takes
            // it, so a setup the customer chose for one item and the shop
            // included on another is one charge, not one from each provider.
            Object.keys( r.once || {} ).forEach( function ( q ) {
                var o = r.once[ q ];
                var v = o ? parseFloat( o.fee ) : NaN;
                if ( isNaN( v ) || v <= 0 ) { return; }
                v = bbShown( form, v, 4 );
                if ( ! onceBest[ q ] || v > onceBest[ q ].fee ) {
                    onceBest[ q ] = { fee: v, note: o.note || '', inFrom: !! r.inFrom };
                }
            } );
            // A one-off the fixed price includes (r.worth = { question: fee }):
            // not charged, but bought separately it would be, once. It joins
            // the "bought separately" figure only, the largest per question.
            Object.keys( r.worth || {} ).forEach( function ( q ) {
                var v = parseFloat( r.worth[ q ] );
                if ( isNaN( v ) || v <= 0 ) { return; }
                v = bbShown( form, v, 4 );
                if ( ! worthBest[ q ] || v > worthBest[ q ] ) { worthBest[ q ] = v; }
            } );
        } );
        Object.keys( worthBest ).forEach( function ( q ) { extraWorth += worthBest[ q ]; } );
        form.bbExtraWorth = extraWorth;
        Object.keys( onceBest ).forEach( function ( q ) {
            var o = onceBest[ q ];
            extra += o.fee;
            extraOnce += o.fee; // the basket spreads it across the line: once, whatever the quantity.
            if ( o.inFrom ) { extraInFrom += o.fee; }
            if ( o.note ) {
                recapRows.push( { isAddon: true, bundleLevel: true, addon: { note: o.note, fee: o.fee } } );
            }
        } );
        form.bbExtraOnce = extraOnce;

        // Modules that hold the bundle back until something outside the items
        // is settled (Pro: a question asked once for the whole order). Each
        // hears whether the items themselves are finished, and answers false
        // to keep Add off.
        ( window.bundleBossFormGates || [] ).forEach( function ( fn ) {
            if ( fn( form, allDone ) === false ) { allDone = false; }
        } );

        // Optional items the shopper took out on this visit keep a struck
        // line in the summary (#169), in their place in the page's order,
        // where the bundle lets the summary edit (its Add back is a control).
        if ( '1' === form.dataset.summaryEdit ) {
            form.querySelectorAll( '.bundle-item.bundle-item-excluded[data-bb-dropped="1"]' ).forEach( function ( itemEl ) {
                recapRows.push( { name: itemDisplayName( itemEl ), label: '', price: 0, _dropped: true, _slot: bbSlotOf( itemEl ) } );
            } );
        }

        renderRecap( form, bbRecapInPageOrder( recapRows ) );

        // Cross-unit stock conflict: same variation used in multiple units
        // but stock can't cover the demand.
        var stockConflict  = false;
        var variationUsage = {};
        // An item the bundle needs that is out of stock (its row says so) holds
        // the bundle back now, with the shop's own sentence, instead of letting
        // Add be pressed for the basket to refuse it.
        var bbSoldOut = '';
        form.querySelectorAll( '.bundle-items > .bundle-item.bundle-item-oos' ).forEach( function ( itemEl ) {
            if ( bbSoldOut || '1' === itemEl.dataset.optional ) { return; }
            bbSoldOut = itemDisplayName( itemEl ) || ' ';
            stockConflict = true;
        } );

        if ( allDone ) {
            form.querySelectorAll( '.bundle-item-units' ).forEach( function ( container ) {
                var itemEl = container.closest( '.bundle-item' );
                if ( itemEl && itemEl.classList.contains( 'bundle-item-excluded' ) ) { return; }

                var variations = JSON.parse( container.dataset.variations || '[]' );
                container.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
                    if ( unit.style.display === 'none' ) { return; }
                    var hiddenEl = unit.querySelector( '.bundle-variation-id' );
                    if ( ! hiddenEl || ! hiddenEl.value ) { return; }
                    var vid = String( hiddenEl.value );
                    if ( ! variationUsage[ vid ] ) {
                        var v = variations.find( function ( x ) {
                            return String( x.variation_id ) === vid;
                        } );
                        var rawQty = v && v.bundle_boss_stock_qty !== null && v.bundle_boss_stock_qty !== undefined
                            ? parseInt( v.bundle_boss_stock_qty, 10 ) : null;
                        variationUsage[ vid ] = { count: 0, stockQty: rawQty };
                    }
                    variationUsage[ vid ].count++;
                } );
            } );

            Object.keys( variationUsage ).forEach( function ( vid ) {
                var u = variationUsage[ vid ];
                if ( u.stockQty !== null && u.count > u.stockQty ) {
                    stockConflict = true;
                }
            } );
        }

        var totalEl     = form.querySelector( '.bundle-total-amount' );
        var submitBtn   = form.querySelector( '.bundle-add-to-cart' );
        var origEl      = form.querySelector( '.bundle-original-total' );
        var savingsEl   = form.querySelector( '.bundle-savings' );
        var stockNotice = form.querySelector( '.bundle-stock-notice' );

        if ( stockNotice ) {
            if ( stockConflict ) {
                stockNotice.textContent   = bbSoldOut && cfg.i18n.soldOutItem
                    ? cfg.i18n.soldOutItem.replace( '%s', bbSoldOut.trim() )
                    : ( cfg.i18n.stockConflict || 'Not enough stock for one or more of your selections.' );
                stockNotice.style.display = 'block';
            } else {
                stockNotice.style.display = 'none';
            }
        }

        // Nothing priced in the bundle keeps Add off, unless what it holds is
        // priced as extras: a bundle of nothing but Pick many picks has a
        // total of zero and is still a bundle the basket takes. So is a box
        // whose size the shop priced at 0.00: the basket charges nothing for
        // it, and a free box nobody can add is a dead end with no reason.
        if ( ! allDone || ( total <= 0 && ! picks && ! priced ) || stockConflict ) {
            // An unfinished build still shows where the price stands so
            // far — the disabled button is what says "not done yet". The
            // same maths as the complete case, so the figure doesn't jump
            // when the last pick lands.
            var running = total + lineGap;
            if ( form.dataset.pricingMode === 'fixed' ) {
                running = bbShown( form, parseFloat( form.dataset.fixedPrice ) || 0 );
            } else if ( form.dataset.pricingMode === 'amount' ) {
                running = Math.max( 0, bbAsCharged( form, total + lineGap - pack - amount ) ) + pack;
            } else if ( discount > 0 ) {
                running = bbAsCharged( form, ( total + lineGap - pack ) * ( 1 - discount / 100 ) ) + pack;
            }
            var runningTotal = ( running > 0 ? running : 0 ) + extra;
            // Nothing picked yet: £0.00 reads broken, the From price reads
            // like a shop. Falls back to the plain zero when no From exists.
            var bbFrom = parseFloat( form.dataset.fromPrice ) || 0;
            // Slim list and Photo row read an unfinished total as a starting
            // price, as the mockup does: "From" the larger of the cheapest
            // finished bundle and what is chosen so far. Both are floors, so
            // the figure is never more than the shopper will pay; a bare
            // "£8.10" over three items still to choose read as the price.
            // Not a fixed price: "From 59,00 €" on a box the shop sells at
            // exactly 59,00 € read as if it could cost more. A fixed price
            // reads as itself, as the List layout has always shown it.
            if ( bbSaysWhatItWaitsFor( form ) && 'fixed' !== form.dataset.pricingMode && ( bbFrom > 0 || runningTotal > 0 ) && ! stockConflict ) {
                bbMoneyWithExtras( form, totalEl, Math.max( bbFrom, runningTotal ), cfg.i18n.fromPrice || 'From %s' );
            } else if ( runningTotal - extraInFrom <= 0 && bbFrom > 0 ) {
                bbMoneyWithExtras( form, totalEl, bbFrom, cfg.i18n.fromPrice || 'From %s' );
            } else {
                bbMoneyWithExtras( form, totalEl, runningTotal );
            }
            // Waiting, not dead: a press says what is missing (bbSayWhy).
            form.bbWaitStock = stockConflict;
            form.bbWaitEmpty = allDone && ! stockConflict;
            bbSetWaiting( form, submitBtn, true );
            if ( origEl )    { origEl.style.display    = 'none'; }
            if ( savingsEl ) { savingsEl.style.display = 'none'; }
            bbWorthLine( form, 0, 0 );
            form.bbTotalRaw = total; form.bbPack = pack; form.bbOfferRaw = offerRaw; form.bbOfferFee = offerFee; form.bbExtra = extra; form.bbExtraSavings = extraSavings; form.bbPay = runningTotal; form.bbComplete = false; form.bbLineGap = lineGap;
            form.bbMarkdown = markdown;
            form.bbExtraInFrom = extraInFrom;
            emitBuildChanged( form, false, runningTotal, total );
            return;
        }

        // Fixed pricing: the bundle costs the configured price no matter
        // what was picked. Show savings vs. the sum of the chosen items.
        if ( form.dataset.pricingMode === 'fixed' ) {
            var fixedPrice = bbShown( form, parseFloat( form.dataset.fixedPrice ) || 0 );
            // What the same kit costs bought separately: the items, plus any
            // one-off the fixed price includes (an artwork setup), once.
            // With regular prices shown, at those prices (N11).
            // Every saving the items give (a box's break, its pack, a slot's
            // % off): no offer runs on a fixed price, so extraSavings holds
            // only those, and the items stand at their own prices, as in the
            // basket and the tier pass.
            var worth      = total + extraWorth + markdown + extraSavings;
            bbMoneyWithExtras( form, totalEl, fixedPrice + extra );
            bbSayTogether( form, origEl, savingsEl, worth + extra, Math.max( 0, worth - fixedPrice ), markdown > 0, 0 );
            // The same two figures under the headline price, where a shopper
            // reads a fixed price first: extras on top never hide the deal.
            // The bundle alone, as the price above it, and at the prices the
            // items sell at one by one (no regular-price markdowns).
            var sepNow = worth - markdown;
            bbWorthLine( form, sepNow > fixedPrice ? sepNow : 0, sepNow - fixedPrice );
            bbSetWaiting( form, submitBtn, false );
            form.bbTotalRaw = total; form.bbPack = pack; form.bbOfferRaw = offerRaw; form.bbOfferFee = offerFee; form.bbExtra = extra; form.bbExtraSavings = extraSavings; form.bbPay = fixedPrice + extra; form.bbComplete = true; form.bbLineGap = lineGap;
            form.bbMarkdown = markdown;
            emitBuildChanged( form, true, fixedPrice + extra, total );
            return;
        }

        // Savings can come from the bundle %-discount and/or a bundle extra that
        // is a saving (BOGO). Show "was X, save Y, pay Z" whenever either applies.
        // Never off a box's pack price: the basket adds that after the
        // discount (pack/percent-does-not-touch-it), so it is taken off the rest.
        // lineGap (0 but under a plugin converting the line as it is read)
        // moves what is paid to the basket's single conversion, and so the
        // saving with it; "Bought separately" stays the items as shown.
        var discBase       = total - pack;
        var discSavings    = form.dataset.pricingMode === 'amount'
            ? discBase - Math.max( 0, bbAsCharged( form, discBase + lineGap - amount ) ) // a fixed amount off, capped so the total never goes negative
            : ( discount > 0 ? discBase - bbAsCharged( form, ( discBase + lineGap ) * ( 1 - discount / 100 ) ) : -lineGap );
        var displayedTotal = total - discSavings + extra;
        // The items' own markdowns join the saving where the bundle shows
        // regular prices: the struck total is then the items at their
        // regular prices, the figure each card strikes (N11).
        var totalSavings   = discSavings + extraSavings + markdown;
        bbMoneyWithExtras( form, totalEl, displayedTotal );

        // Bought separately = the total before any saving, add-on fees in
        // (fees are not discounted, so they sit in both it and the Total).
        // The rate only when the saving is purely the bundle discount (a
        // BOGO saving is not a flat percentage of the total).
        bbSayTogether( form, origEl, savingsEl, displayedTotal + totalSavings, Math.max( 0, totalSavings ), markdown > 0,
            ( discount > 0 && extraSavings <= 0 && markdown <= 0 && pack <= 0 ) ? discount : 0 );

        bbSetWaiting( form, submitBtn, false );
        form.bbTotalRaw = total; form.bbPack = pack; form.bbOfferRaw = offerRaw; form.bbOfferFee = offerFee; form.bbExtra = extra; form.bbExtraSavings = extraSavings; form.bbPay = displayedTotal; form.bbComplete = true;
        form.bbMarkdown = markdown;
        form.bbLineGap  = lineGap;
        emitBuildChanged( form, true, displayedTotal, total );
    }

    // ── Buy-more-bundles quantity + tier (Phase 1) ──────────────────────
    // recalcTotalBase computes the per-bundle figure; this wrapper multiplies
    // by the chosen quantity and applies the multi-bundle tier (which REPLACES
    // the base discount at a reached tier — matching the cart's
    // get_effective_discount), then writes the line total, saving and the
    // "add N more for X% off" nudge. Runs only when the bundle has tiers.
    function bbTiers( form ) {
        try {
            var t = JSON.parse( form.dataset.tiers || '[]' );
            // A 0% rung is a minimum, not an offer: never nudge toward it.
            return Array.isArray( t ) ? t.filter( function ( x ) { return parseFloat( x.discount_pct ) > 0; } ) : [];
        }
        catch ( e ) { return []; }
    }
    function bbTierFor( tiers, qty ) {
        var pct = null, best = -1;
        tiers.forEach( function ( t ) {
            var m = parseInt( t.min_qty, 10 ), p = parseFloat( t.discount_pct );
            if ( qty >= m && m > best ) { best = m; pct = p; }
        } );
        return pct; // null when no tier reached
    }
    function bbNextTier( tiers, qty, currentPct ) {
        var next = null;
        tiers.forEach( function ( t ) {
            var m = parseInt( t.min_qty, 10 ), p = parseFloat( t.discount_pct );
            if ( m > qty && p > currentPct && ( ! next || m < next.min_qty ) ) { next = { min_qty: m, pct: p }; }
        } );
        return next;
    }
    // The shopper-facing noun ("box"/"boxes", "bundle"/"bundles"…), set on the
    // form by the template so the tray copy fits the shop.
    function bbNoun( form, plural ) {
        var one  = form.dataset.nounOne  || 'bundle';
        var many = form.dataset.nounMany || ( one + 's' );
        return plural ? many : one;
    }
    function bbCap( s ) { s = String( s || '' ); return s.charAt( 0 ).toUpperCase() + s.slice( 1 ); }
    function bbTrayState( form ) {
        var tray = form.querySelector( '.bb-order-tray' );
        return tray ? ( tray.dataset.state || 'building' ) : 'building';
    }

    // Drive the SINGLE tier bar (.bb-tray-tier) from the tier table + a count.
    // Both states call this — building with (cart so far + how-many), added with
    // the real cart count — so the bar and its line exist once and only re-render.
    function renderTierBar( form, count ) {
        var tier = form.querySelector( '.bb-tray-tier' );
        if ( ! tier ) { return; }
        var tiers = bbTiers( form );
        if ( ! tiers.length ) { bbSetHidden( tier, true ); return; }

        var fill = tier.querySelector( '.bb-tier-bar-fill' );
        var line = tier.querySelector( '.bb-tier-line' );
        var sub  = tier.querySelector( '.bb-tier-sub' );

        var curPct  = bbTierFor( tiers, count );
        var reached = curPct !== null && curPct > 0;
        var next    = bbNextTier( tiers, count, reached ? curPct : 0 );
        var need    = next ? Math.max( 0, next.min_qty - count ) : 0;
        var noun    = bbNoun( form, need !== 1 );

        if ( fill ) { fill.style.width = ( next ? Math.min( 100, Math.round( count / next.min_qty * 100 ) ) : 100 ) + '%'; }
        tier.classList.toggle( 'is-unlocked', reached );

        if ( line ) {
            if ( reached ) {
                line.textContent = bbFmt( cfg.i18n.tierUnlocked || '%s% off unlocked', [ bbPct( curPct ) ] );
            } else if ( next ) {
                line.textContent = bbFmt( cfg.i18n.tierToUnlock || 'Add %1$s more %2$s to unlock %3$s% off', [ need, noun, bbPct( next.pct ) ] );
            } else {
                line.textContent = '';
            }
        }
        if ( sub ) {
            if ( reached && next ) {
                sub.textContent = bbFmt( cfg.i18n.tierReach || 'Add %1$s more %2$s to reach %3$s% off', [ need, noun, bbPct( next.pct ) ] );
                bbSetHidden( sub, false );
            } else {
                bbSetHidden( sub, true );
            }
        }
        bbSetHidden( tier, false );
    }

    // Flip the tray between "building" and "added" by toggling which children
    // show. One tray, two states — the tier bar / total / CTA never duplicate.
    function setTrayState( form, state ) {
        var tray = form.querySelector( '.bb-order-tray' );
        if ( ! tray ) { return; }
        tray.dataset.state = state;
        var added  = ( state === 'added' );
        var toggle = function ( sel, show ) { bbSetHidden( tray.querySelector( sel ), ! show ); };
        // The free gift line belongs to the add that earned it: building
        // again (or Start another) takes it away with the tick line.
        if ( ! added ) { toggle( '.bb-tray-unlock', false ); }
        if ( bbReady( form ) ) {
            // Ready to add again: the page works like any product. The total,
            // How many? and the same live button never leave; after an add a
            // tick line, the count and the cart links join them, then "Start
            // another" on a bundle with choices. Nothing is listed here.
            toggle( '.bb-tray-confirm',   added );
            toggle( '.bb-tray-count',     added );
            toggle( '.bb-tray-links',     added );
            toggle( '.bb-start-another',  added );
            if ( added ) { toggle( '.bb-tray-cleared', false ); }
            return;
        }
        // NOTE: .bb-your-boxes is NOT toggled by state — the list owns its own
        // visibility (shown whenever this bundle has boxes in the basket), so
        // the running order stays in view while building a new box too.
        toggle( '.bb-tray-confirm',   added );
        toggle( '.bb-tray-basket',    added );
        toggle( '.bb-build-new',      added );
        toggle( '.bb-tray-links',     added );
        toggle( '.bb-tray-box',       ! added ); // "In your box" readback → building only
        toggle( '.bb-summary-totals', ! added );
        // A fixed bundle has nothing to build again, so its button and How
        // many? stay after an add: the only other way to buy one more was the
        // list's +.
        var fixed = form.dataset.configurable === '0';
        toggle( '.bb-bundle-qty',     ! added || fixed );
        bbSetHidden( form.querySelector( '.bundle-add-to-cart' ), added && ! fixed );
    }

    /** After adding to the cart = Ready to add again (Tools > Appearance). */
    function bbReady( form ) {
        return !! form && form.dataset.afterAdd === 'ready';
    }

    // ------------------------------------------------------------------
    // Start another (Ready to add again): clear the picks in place, with Undo
    // ------------------------------------------------------------------
    //
    // The picks are what the controls hold: every input, select and text box
    // of the build (the quantity grid and the box read theirs straight off
    // their inputs), the chips a shopper pressed, and How many?. A snapshot
    // of those is the build; putting one back sets each control that differs
    // and tells the page the way a shopper's change would (input, then
    // change), so every module redraws from the same values it always reads.
    // A build whose state lives elsewhere (a chosen slot's loaded options, a
    // file picked to upload, a step-by-step or configurator layout, a page
    // opened on a saved build) reloads the clean page instead, as Build a
    // new bundle always did.

    function bbSnapEls( form ) {
        return Array.prototype.slice.call(
            form.querySelectorAll( '.bundle-items input, .bundle-items select, .bundle-items textarea, .bb-bundle-qty .bb-qty-input' )
        ).filter( function ( el ) {
            return [ 'file', 'button', 'submit', 'reset', 'image' ].indexOf( el.type ) === -1;
        } );
    }

    function bbSnapBuild( form ) {
        var els = bbSnapEls( form );
        return {
            els:   els,
            vals:  els.map( function ( el ) {
                return ( 'checkbox' === el.type || 'radio' === el.type ) ? el.checked : el.value;
            } ),
            chips: Array.prototype.slice.call( form.querySelectorAll( '.bundle-items .bb-chip' ) ).map( function ( c ) {
                return { el: c, on: c.classList.contains( 'is-selected' ) };
            } ),
        };
    }

    /** Whether a build can be cleared and put back in place (see above). */
    function bbCanClearInPlace( form ) {
        if ( form.dataset.prefilled === '1' ) { return false; }
        // Stepper and Configurator hold state outside the inputs (the step, the rail),
        // so they start again by reloading. The value is 'stepper': 'stepbystep'
        // (its label) never matched, so a Stepper was cleared in place until 6.9.0.
        if ( [ 'stepper', 'configurator' ].indexOf( form.dataset.layout ) !== -1 ) { return false; }
        if ( form.querySelector( '.bundle-items .bb-chosen-config, .bundle-items .bb-chooser, .bundle-items input[type="file"]' ) ) { return false; }
        return !! form.bbPristine;
    }

    /** Put a snapshot back. False when the page has changed shape since it was taken. */
    function bbRestoreBuild( form, snap ) {
        var els = bbSnapEls( form );
        if ( ! snap || els.length !== snap.els.length || els.some( function ( el, i ) { return el !== snap.els[ i ]; } ) ) {
            return false;
        }
        var changed = [];
        form.bbRestoring = true;
        try {
            els.forEach( function ( el, i ) {
                var want = snap.vals[ i ];
                if ( 'checkbox' === el.type || 'radio' === el.type ) {
                    if ( el.checked !== want ) { el.checked = want; changed.push( el ); }
                } else if ( el.value !== want ) {
                    el.value = want;
                    changed.push( el );
                }
            } );
            changed.forEach( function ( el ) {
                if ( 'radio' === el.type && ! el.checked ) { return; } // its group's checked one speaks for it
                el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
                el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
            } );
            snap.chips.forEach( function ( c ) {
                if ( ! c.el.isConnected ) { return; }
                c.el.classList.toggle( 'is-selected', c.on );
                c.el.setAttribute( 'aria-pressed', c.on ? 'true' : 'false' );
            } );
            form.querySelectorAll( '.bundle-item' ).forEach( function ( itemEl ) { updateItemDoneState( itemEl ); } );
        } finally {
            form.bbRestoring = false;
        }
        recalcTotal( form );
        return true;
    }

    function bbStartAnother( form ) {
        var reload = function () {
            window.location.assign( form.dataset.permalink || window.location.pathname );
        };
        if ( ! bbCanClearInPlace( form ) ) { reload(); return; }
        var before = bbSnapBuild( form );
        if ( ! bbRestoreBuild( form, form.bbPristine ) ) { reload(); return; }
        form.bbUndo = before;
        // The next bundle starts as a fresh page does: not told off before
        // a press (bbMarkAsked()).
        form.bbAsked = false;
        setTrayState( form, 'building' );
        recalcTotal( form );
        var cleared = form.querySelector( '.bb-tray-cleared' );
        bbSetHidden( cleared, false );
        // The pressed link has gone: the keyboard lands on Undo.
        var undo = cleared && cleared.querySelector( '.bb-tray-undo' );
        if ( undo ) { undo.focus( { preventScroll: true } ); }
        bbScrollToBuildTop( form );
    }

    /**
     * The next bundle starts at the first step: the page goes back to the top
     * of the builder, smoothly unless the shopper asked for less motion.
     */
    function bbScrollToBuildTop( form ) {
        var top = form.querySelector( '.bundle-items' ) || form;
        var y   = top.getBoundingClientRect().top;
        if ( y >= 0 && y < window.innerHeight / 3 ) { return; } // already there
        var calm = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
        window.scrollTo( {
            top:      Math.max( 0, window.pageYOffset + y - 24 ),
            behavior: calm ? 'auto' : 'smooth',
        } );
    }

    /**
     * Ready to add again: after an add, what the shopper wrote for that one
     * bundle (gift wrap, a gift message, a typed name) is cleared, so the next
     * press never repeats a card message by accident. The picks and How many?
     * stay, as on any product. Selects, radios and uploads are left as they are.
     */
    function bbClearWritten( form ) {
        var els = Array.prototype.slice.call( form.querySelectorAll(
            '.bb-gift input, .bb-gift textarea, .bb-personalise input, .bb-personalise textarea'
        ) ).filter( function ( el ) {
            return [ 'text', 'textarea', 'email', 'tel', 'number', 'url', 'checkbox' ].indexOf( el.type ) !== -1;
        } );
        var changed = [];
        form.bbRestoring = true; // not a change of mind: the added state stays
        try {
            els.forEach( function ( el ) {
                if ( 'checkbox' === el.type ) {
                    if ( el.checked ) { el.checked = false; changed.push( el ); }
                } else if ( '' !== el.value ) {
                    el.value = '';
                    changed.push( el );
                }
            } );
            changed.forEach( function ( el ) {
                el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
                el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
            } );
        } finally {
            form.bbRestoring = false;
        }
        if ( changed.length ) { recalcTotal( form ); }
    }

    function bbUndoStart( form ) {
        var snap = form.bbUndo;
        form.bbUndo = null;
        bbSetHidden( form.querySelector( '.bb-tray-cleared' ), true );
        if ( snap ) { bbRestoreBuild( form, snap ); }
        var add = form.querySelector( '.bundle-add-to-cart' );
        if ( add ) { add.focus( { preventScroll: true } ); }
    }

    /** A translated line with %1$d / %d tokens, filled like the %s ones. */
    function bbFmtD( tpl, args ) {
        return bbFmt( String( tpl ).replace( /%(\d+\$)?d/g, '%$1s' ), args );
    }

    /**
     * Edit mode: the button names how many the update covers ("Update 2
     * boxes"), following How many?.
     */
    function bbEditLabel( form ) {
        if ( ! form.dataset.editKey ) { return; }
        var btn   = form.querySelector( '.bundle-add-to-cart' );
        var input = form.querySelector( '.bb-qty-input' );
        if ( ! btn || ! input ) { return; }
        var qty   = Math.max( 1, parseInt( input.value, 10 ) || 1 );
        var label = qty > 1
            ? bbFmtD( cfg.i18n.updateMany || 'Update %1$d %2$s', [ qty, bbNoun( form, true ) ] )
            : bbFmt( cfg.i18n.updateOne || 'Update %s', [ bbCap( bbNoun( form, false ) ) ] );
        btn.dataset.rest = label;
        if ( ! form.bbAdding ) { btn.textContent = label; }
    }

    function applyQtyTier( form ) {
        var wrap  = form.querySelector( '.bb-bundle-qty' );
        var tiers = bbTiers( form );
        if ( form.bbPay === undefined ) { return; }
        // Nothing picked yet: there is no total to restate, and writing
        // £0.00 here would stamp over the From-price placeholder. A fee the
        // From price already holds (an answer the shop set, charged once)
        // is not a pick either: on its own it would stamp "£8.00" over it.
        if ( ! ( form.bbPay > 0 ) ) { return; }
        if ( ! form.bbComplete && ! ( form.bbPay - ( form.bbExtraInFrom || 0 ) > 0 ) ) { return; }

        var input = wrap ? wrap.querySelector( '.bb-qty-input' ) : null;
        var qty   = Math.max( 1, parseInt( input && input.value, 10 ) || 1 );
        if ( input && String( qty ) !== input.value ) { input.value = qty; }

        var totalEl   = form.querySelector( '.bundle-total-amount' );
        var origEl    = form.querySelector( '.bundle-original-total' );
        var savingsEl = form.querySelector( '.bundle-savings' );

        var mode     = form.dataset.pricingMode;
        var fixed    = bbShown( form, parseFloat( form.dataset.fixedPrice ) || 0 );
        var raw      = form.bbTotalRaw || 0;   // selections sum (net of provider discounts, e.g. a box quantity break)
        var extra    = form.bbExtra || 0;      // bundle extras: add-on fees (+) and BOGO savings (−)
        var extraSav = form.bbExtraSavings || 0; // the saving already netted out of raw/extra (BOGO, box breaks)
        var perOne   = form.bbPay || 0;        // per-bundle "pay" at the base rate

        var tierPct = tiers.length ? bbTierFor( tiers, qty ) : null;
        var perBundle;
        if ( tierPct === null ) {
            perBundle = perOne;              // no tier reached: base per-bundle, unchanged
        } else if ( 'fixed' === mode ) {
            perBundle = bbAsCharged( form, fixed * ( 1 - tierPct / 100 ) ) + extra; // tier on top of the fixed price
        } else {
            var tPack = form.bbPack || 0; // a pack price: the tier never reaches it, as the base % never does
            // An offer's saving (BOGO) was scaled by the base %; the basket
            // scales it by the tier that replaces it (bundle_boss_bogo_apply
            // reads the tiered price), so it is rescaled here the same way.
            var tExtra = extra - ( form.bbOfferFee || 0 ) - ( form.bbOfferRaw || 0 ) * ( 1 - tierPct / 100 );
            perBundle = bbAsCharged( form, ( raw + ( form.bbLineGap || 0 ) - tPack ) * ( 1 - tierPct / 100 ) ) + tPack + tExtra;   // tier REPLACES the base % (default mode)
        }

        // perBundle is the price the cart sets on one bundle, already rounded
        // where the cart rounds it (bbAsCharged). The basket shows that price
        // times the quantity, rounded once: rounding each bundle first quoted
        // 3 x £8.33 = £24.99 for three bundles the basket shows as £24.98.
        // A fee the basket takes once for the line (an artwork setup) is
        // spread across its bundles there, so it lands once here too: two
        // bundles of 24 mugs pay for the artwork once (David, 22 Oct 2026).
        var once      = form.bbExtraOnce || 0;
        var lineTotal = roundMoney( ( perBundle - once ) * qty + once );
        // Full pre-saving line: raw/extra already carry provider and BOGO
        // savings netted in, so add them back — otherwise a pure-BOGO or
        // box-break saving computes to zero here and this pass hides the
        // was/you-save lines recalcTotalBase just revealed.
        // A one-off the fixed price includes counts once for the line, like
        // the basket takes it, whatever the quantity.
        var mark = form.bbMarkdown || 0; // the items' regular prices, where shown (N11)
        var was  = ( raw + extra - once + extraSav + mark ) * qty + once + ( form.bbExtraWorth || 0 );
        var save = was - lineTotal;

        // The ticked extras go in once with the add, so they join the line
        // total once, never per bundle (bbMoneyWithExtras).
        if ( totalEl ) {
            // Unfinished, Slim list and Photo row keep their "From" (see
            // recalcTotalBase): this pass would otherwise restate the part
            // price ("£40.05") over it.
            // A fixed price is not a starting price (recalcTotalBase).
            if ( ! form.bbComplete && bbSaysWhatItWaitsFor( form ) && 'fixed' !== form.dataset.pricingMode ) {
                var bbFromQ = ( parseFloat( form.dataset.fromPrice ) || 0 ) * qty;
                bbMoneyWithExtras( form, totalEl, Math.max( bbFromQ, lineTotal ), cfg.i18n.fromPrice || 'From %s' );
            } else {
                bbMoneyWithExtras( form, totalEl, lineTotal );
            }
        }
        // An unfinished build shows where its price stands, never a saving:
        // recalcTotalBase hides the struck price and "You save" until every
        // choice is made, and a tier must not paint them back. After Start
        // another it read "You save £0.90" over a kit with its T-shirt
        // cleared (walk 2, S7).
        if ( form.bbComplete ) {
            // The % is only the whole story when the saving is purely the
            // tier (same guard as recalcTotalBase's discount label).
            bbSayTogether( form, origEl, savingsEl, was, Math.max( 0, save ), mark > 0,
                ( tierPct !== null && extraSav <= 0 && mark <= 0 && ! ( form.bbPack > 0 ) ) ? tierPct : 0 );
        } else {
            if ( origEl )    { origEl.style.display    = 'none'; }
            if ( savingsEl ) { savingsEl.style.display = 'none'; }
        }

        // Building-state tier bar reflects what's ACTUALLY in the basket — the
        // box being configured is NOT counted until it's added, so the nudge
        // advances honestly on each add instead of reading the same before and
        // after. Hidden while the basket is empty (the pricing pills advertise
        // the offer); the added state owns the bar once we're there.
        if ( tiers.length && bbTrayState( form ) !== 'added' ) {
            var base   = form.bbCartCount || 0;
            var tierEl = form.querySelector( '.bb-tray-tier' );
            if ( base >= 1 ) {
                renderTierBar( form, base );
            } else if ( tierEl ) {
                bbSetHidden( tierEl, true );
            }
        }
    }

    // Fill the sticky peek bar from what the tray has already computed (DRY):
    // building → "N items · £total" + the tier line, CTA mirrors the Add button;
    // added → the basket line + tier, CTA = Checkout.
    function updatePeek( form ) {
        var peek = form.bbPeekEl;
        if ( ! peek ) { return; }
        var info = peek.querySelector( '.bb-peek-info' );
        var cta  = peek.querySelector( '.bb-peek-cta' );
        var pfill = peek.querySelector( '.bb-peek-tier > i' );

        var trayTier = form.querySelector( '.bb-tray-tier' );
        var trayFill = form.querySelector( '.bb-tier-bar-fill' );
        if ( pfill && trayFill ) { pfill.style.width = trayFill.style.width || '0%'; }
        peek.classList.toggle( 'is-unlocked', !! ( trayTier && trayTier.classList.contains( 'is-unlocked' ) ) );

        // Ready to add again: the bar mirrors the live Add button, added or not.
        var added   = bbTrayState( form ) === 'added' && ! bbReady( form );
        var tierEl  = form.querySelector( '.bb-tier-line' );
        var subText = ( trayTier && ! trayTier.hidden && tierEl ) ? tierEl.textContent : '';
        var mainText;

        if ( added ) {
            var basket = form.querySelector( '.bb-tray-basket' );
            mainText = basket ? basket.innerHTML : '';
            cta.textContent = cfg.i18n.checkout || 'Checkout';
            cta.disabled = false;
            cta.dataset.peekAction = 'checkout';
        } else {
            var countEl = form.querySelector( '.bb-box-count' );
            var totalEl = form.querySelector( '.bundle-total-amount' );
            var cnt = countEl ? countEl.textContent.trim() : '';
            // innerHTML, not textContent: keep the total's dual-basis markup (when
            // a VAT toggle is on) so the peek answers the switch instead of mashing
            // the two prices together. The count is plain text, so escape it.
            var tot = totalEl ? totalEl.innerHTML.trim() : '';
            // The total pays for How many? bundles: above one, the bar counts
            // the bundles in the shop's word, "2 bundles · £34.20" (one
            // bundle's items beside the total for two read "2 × 2 items").
            var many = form.querySelector( '.bb-bundle-qty .bb-qty-input' );
            var times = many ? Math.max( 1, parseInt( many.value, 10 ) || 1 ) : 1;
            if ( times > 1 ) {
                mainText = bbFmtD( bbEscape( cfg.i18n.peekMany || '%1$d %2$s · %3$s' ), [ times, bbEscape( bbNoun( form, true ) ), tot ] );
            } else {
                mainText = cnt ? ( bbEscape( cnt ) + ' · ' + tot ) : tot;
            }
            var addBtn = form.querySelector( '.bundle-add-to-cart' );
            cta.textContent = form.dataset.editKey
                ? ( cfg.i18n.peekUpdate || 'Update' )
                : ( cfg.i18n.peekAdd || 'Add' );
            cta.disabled = !! ( addBtn && addBtn.disabled );
            // The bar's button waits as Add waits, and a press says why.
            if ( bbSaysWhatItWaitsFor( form ) ) {
                if ( form.bbWaiting ) { cta.textContent = ( cfg.i18n && cfg.i18n.selectOptions ) || 'Select options'; }
            } else {
                cta.classList.toggle( 'bb-add-waiting', !! form.bbWaiting );
            }
            if ( form.bbWaiting ) { cta.setAttribute( 'aria-disabled', 'true' ); } else { cta.removeAttribute( 'aria-disabled' ); }
            cta.dataset.peekAction = 'add';
        }

        info.innerHTML = mainText;
        // The bar can be up with the build done and a required field still
        // empty (one photo for the whole set): it says so under the total,
        // the same list the line under Add gives, on the same terms: after a
        // press, since a fresh page is not told off before it starts. It
        // said it from the first paint while the line under Add waited.
        if ( ! added && form.bbAsked ) {
            var still = bbStillText( form );
            if ( still ) {
                var st = document.createElement( 'span' );
                st.className = 'bb-peek-sub bb-peek-still';
                st.textContent = still;
                info.appendChild( st );
            }
        }
        if ( subText ) {
            var s = document.createElement( 'span' );
            s.className = 'bb-peek-sub';
            s.textContent = subText;
            info.appendChild( s );
        }
    }

    // Show the peek bar only while the real tray is off-screen AND there's
    // something worth acting on (a complete build, or the added state).
    function updatePeekVisibility( form ) {
        var peek = form.bbPeekEl;
        if ( ! peek ) { return; }
        // The bar lives on <body>, apart from its form. When the form leaves
        // the page (a quick view closing), the tray's observer reports it off
        // screen, which used to SHOW the bar: fixed over the listing, tied to
        // a form that no longer exists, covering whatever sat under it. It
        // goes with its form instead.
        if ( ! document.documentElement.contains( form ) ) {
            if ( peek.parentNode ) { peek.parentNode.removeChild( peek ); }
            form.bbPeekEl = null;
            return;
        }
        var added = bbTrayState( form ) === 'added';
        var show  = !! form.bbPeekOff && ( form.bbComplete || added );
        if ( show ) { bbPeekLift( peek ); }
        peek.classList.toggle( 'is-shown', show );
        if ( show ) { updatePeek( form ); }
        bbPeekClearance( peek, show );
    }

    /**
     * While the bar is up, the page keeps its height clear at the bottom: a
     * choice scrolled into view (by the browser on focus, or by a script)
     * stops above the bar instead of under it, where a tap meant for a size
     * landed on the bar and jumped the page to the total (a phone, 5 Nov).
     * Measured, never a constant: the bar can sit on a theme's own footer.
     */
    function bbPeekClearance( peek, show ) {
        var root = document.documentElement;
        if ( ! show ) {
            if ( '1' === root.dataset.bbPeekPad ) { root.style.scrollPaddingBottom = ''; delete root.dataset.bbPeekPad; }
            delete root.dataset.bbPeekOn;
            return;
        }
        window.requestAnimationFrame( function () {
            // Its resting place, not where it is now: the bar slides up into
            // view, so mid-slide its top sat below the window and this read 0,
            // and nothing was cleared at all. Height plus its lift off the
            // bottom (bbPeekLift) does not change while it slides.
            var covered = Math.max( 0, Math.round( peek.offsetHeight + ( parseFloat( window.getComputedStyle( peek ).bottom ) || 0 ) ) );
            if ( covered > 0 && covered < window.innerHeight / 2 ) {
                root.style.scrollPaddingBottom = ( covered + 12 ) + 'px';
                root.dataset.bbPeekPad = '1';
                // A theme's floating back-to-top button rises above the bar
                // (bundle.css): Astra's sat right on the bar's Add button.
                root.style.setProperty( '--bb-peek-h', covered + 'px' );
                root.dataset.bbPeekOn = '1';
            }
        } );
    }

    /**
     * A theme's own bar fixed along the window's bottom (Storefront's phone
     * footer: account, search, cart) sits on a higher layer than the peek bar
     * and hid it completely on a phone (walk 2: "no sticky bar" on the edit
     * page). The peek bar rises to sit on top of such a bar instead.
     */
    function bbPeekLift( peek ) {
        if ( ! document.elementsFromPoint ) { return; }
        var h = window.innerHeight, lift = 0;
        document.elementsFromPoint( window.innerWidth / 2, h - 2 ).forEach( function ( n ) {
            if ( peek.contains( n ) || 'fixed' !== getComputedStyle( n ).position ) { return; }
            var r = n.getBoundingClientRect();
            // A bar, not a full-screen layer (an open menu or a dialog).
            if ( r.bottom >= h - 2 && r.height < h / 3 ) { lift = Math.max( lift, Math.round( h - r.top ) ); }
        } );
        peek.style.setProperty( '--bb-peek-lift', lift + 'px' );
    }

    /**
     * The price under the product's title follows the build. It said "From
     * £35.99" whatever was chosen while the total under the choices said
     * £44.99, so the page showed two prices for one set (a real gift shop,
     * 9 Nov 2026). Once every choice that prices the bundle is made it says
     * what this bundle costs, as WooCommerce's own variable product does once
     * a variation is chosen, and it goes back to "From" when a choice is
     * cleared. One bundle's price, not the total for How many?, and without
     * the ticked extras beside it: those are other products.
     *
     * Only a title that says "From": a fixed or plain price is already the
     * price, and a sale's struck pair stays as the shop set it. The price is
     * found by the bundle's id the server printed on it
     * (data-bb-price-for), in the bundle's own summary (the product the
     * form sits in, its .summary on a classic theme), outside this form and
     * outside any list of products: a related products row, or a products
     * widget in a header or a sidebar, can carry the same bundle, and one
     * above the summary used to be the price that followed the build.
     */
    function bbTitlePrice( form ) {
        // A currency plugin's page-cache refresh puts the price in again, in
        // the shopper's currency (includes/page-cache-prices.php): the one
        // found before is gone from the page, so it is found again.
        if ( form.bbTitleEl && ! form.bbTitleEl.isConnected ) { form.bbTitleEl = undefined; }
        if ( undefined === form.bbTitleEl ) {
            form.bbTitleEl = null;
            var id = String( form.dataset.productId || '' );
            if ( id ) {
                var product = form.closest( '.product' );
                var summary = product ? product.querySelector( '.summary, .entry-summary' ) : null;
                // A block theme draws no .summary: the product the form sits in,
                // or the page where it sits in none, lists excluded either way.
                var scope   = summary || product || document;
                Array.prototype.some.call( scope.querySelectorAll( '.bundle-boss-from-price[data-bb-price-for="' + id + '"]' ), function ( el ) {
                    if ( el.closest( 'form, ul.products, .products, .related, .upsells, .cross-sells, .wc-block-product-template, .wc-block-grid, .product_list_widget, .widget' ) ) { return false; }
                    form.bbTitleEl  = el;
                    form.bbTitleWas = el.innerHTML;
                    return true;
                } );
            }
        }
        var el = form.bbTitleEl;
        if ( ! el || ! el.isConnected ) { return; }
        if ( ! form.bbComplete || ! ( form.bbPay > 0 ) ) {
            if ( el.classList.contains( 'is-live' ) ) {
                el.innerHTML = form.bbTitleWas;
                el.classList.remove( 'is-live' );
            }
            return;
        }
        var sfx = null;
        var tmp = document.createElement( 'span' );
        tmp.innerHTML = form.bbTitleWas;
        sfx = tmp.querySelector( '.woocommerce-price-suffix' );
        var amount = document.createElement( 'span' );
        amount.className = 'bundle-boss-live-price';
        setMoney( amount, form.bbPay );
        var html = amount.outerHTML + ( sfx ? ' ' + sfx.outerHTML : '' );
        if ( el.innerHTML !== html ) { el.innerHTML = html; }
        el.classList.add( 'is-live' );
    }

    function recalcTotal( form ) {
        recalcTotalBase( form );
        applyQtyTier( form );
        updatePeekVisibility( form );
        bbWhyRefresh( form );
        bbFieldWhyRefresh( form );
        bbStillRefresh( form );
        bbTitlePrice( form );
        // Newly rendered option rows (initial load, AJAX-injected choosers)
        // pick up balanced wrapping here; resizes re-balance via the observer.
        bbBalanceRows( form );
    }

    // ------------------------------------------------------------------
    // AJAX submit — sends selections, shows inline notice on success
    // ------------------------------------------------------------------

    // Format helpers for the order panel. bbFmt fills %1$s / %s tokens by string
    // replace (not sprintf), so any literal percent signs in the template stay
    // put. bbPct tidies a percentage, dropping trailing zeros (10.0 → "10").
    function bbFmt( tpl, args ) {
        return String( tpl ).replace( /%(?:(\d+)\$)?s/g, function ( m, n ) {
            return args[ n ? n - 1 : 0 ];
        } );
    }
    function bbPct( v ) {
        return String( Math.round( ( parseFloat( v ) || 0 ) * 100 ) / 100 );
    }

    // Gather the current build into an add-to-cart payload. qtyOverride forces a
    // specific bundle quantity ("Same again" adds exactly one); otherwise the
    // buy-more stepper value (Phase 1) is used.
    function collectAddPayload( form, qtyOverride ) {
        // Money-safe pre-pass: for every item with "all the same" on, make the
        // hidden synced units match unit 0 exactly (variation AND
        // personalisation) right before reading the payload. This guarantees
        // what is charged equals what is shown, even if a just-typed name had
        // not yet propagated through an event.
        form.querySelectorAll( '.bundle-item' ).forEach( function ( bbSameItem ) {
            var bbSameChk   = bbSameItem.querySelector( '.bb-same-all-check' );
            var bbSameUnits = bbSameItem.querySelector( '.bundle-item-units' );
            if ( bbSameChk && bbSameChk.checked && bbSameUnits ) {
                syncUnitsFromFirst( bbSameUnits );
            }
        } );

        // Collect variable-item selections, skipping excluded optional items
        // and hidden (qty-spinner-controlled) units.
        var selections = {};
        form.querySelectorAll( '.bundle-item' ).forEach( function ( itemEl ) {
            var itemIdx    = itemEl.dataset.itemIndex;
            var toggle     = itemEl.querySelector( '.bundle-item-include-toggle' );
            var isExcluded = toggle && ! toggle.checked;

            if ( isExcluded ) {
                selections[ itemIdx ] = { included: '0' };
                return;
            }

            // Optional items must announce themselves even when they carry no
            // other inputs (fixed-qty simple items) — the server treats a
            // missing optional item as excluded.
            if ( toggle ) {
                selections[ itemIdx ] = { included: '1' };
            }

            // Choice slots submit the chosen product alongside unit data.
            if ( itemEl.dataset.choice === '1' ) {
                var chosenEl = itemEl.querySelector( '.bundle-choice-chosen-id' );
                if ( ! selections[ itemIdx ] ) { selections[ itemIdx ] = {}; }
                selections[ itemIdx ].chosen_product_id = chosenEl ? chosenEl.value : '';
            }

            var unitsContainer = itemEl.querySelector( '.bundle-item-units' );
            if ( unitsContainer ) {
                unitsContainer.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
                    if ( unit.style.display === 'none' ) { return; }
                    var unitIdx = unit.dataset.unit;
                    var variId  = unit.querySelector( '.bundle-variation-id' ).value;
                    var attrs   = {};
                    unit.querySelectorAll( '.bundle-attr-select' ).forEach( function ( s ) {
                        attrs[ s.dataset.attribute ] = s.value;
                    } );
                    if ( ! selections[ itemIdx ] ) { selections[ itemIdx ] = {}; }
                    selections[ itemIdx ][ unitIdx ] = Object.assign( { variation_id: variId }, attrs );
                    // Modules may attach per-unit data (Builder: personalisation).
                    ( window.bundleBossUnitCollectors || [] ).forEach( function ( fn ) {
                        var extra = fn( unit );
                        if ( extra ) { Object.assign( selections[ itemIdx ][ unitIdx ], extra ); }
                    } );
                } );
            }

            // Modules may attach item-level data (Builder: item-scope addons).
            ( window.bundleBossItemCollectors || [] ).forEach( function ( fn ) {
                var extra = fn( itemEl );
                if ( extra && Object.keys( extra ).length ) {
                    if ( ! selections[ itemIdx ] ) { selections[ itemIdx ] = {}; }
                    Object.assign( selections[ itemIdx ], extra );
                }
            } );
        } );

        var bbQtyInput = form.querySelector( '.bb-qty-input' );
        var qty = ( typeof qtyOverride === 'number' && qtyOverride > 0 )
            ? qtyOverride
            : ( bbQtyInput ? Math.max( 1, parseInt( bbQtyInput.value, 10 ) || 1 ) : 1 );

        var payload = new URLSearchParams();
        payload.append( 'action',    'bundle_boss_add_to_cart' );
        payload.append( 'nonce',     cfg.nonce );
        payload.append( 'bundle_id', form.dataset.productId );
        payload.append( 'edit_key',  form.dataset.editKey || '' );
        payload.append( 'bundle_quantity', qty );

        // Serialise the (possibly nested) selection tree. Recursing lets
        // modules attach deeper structures (e.g. per-unit addons) without the
        // core collector knowing their shape; output is identical to the old
        // two-level loop for plain bundles.
        function appendNested( prefix, val ) {
            if ( val !== null && typeof val === 'object' ) {
                Object.keys( val ).forEach( function ( k ) {
                    appendNested( prefix + '[' + k + ']', val[ k ] );
                } );
            } else {
                payload.append( prefix, val );
            }
        }
        Object.keys( selections ).forEach( function ( ii ) {
            appendNested( 'bundle_selections[' + ii + ']', selections[ ii ] );
        } );

        // Also submit simple-item chosen quantities (range spinners).
        form.querySelectorAll( '.bundle-item' ).forEach( function ( itemEl ) {
            var toggle = itemEl.querySelector( '.bundle-item-include-toggle' );
            if ( toggle && ! toggle.checked ) { return; }

            var simpleEl = itemEl.querySelector( '.bundle-simple-item' );
            if ( ! simpleEl ) { return; }

            var spinner = itemEl.querySelector( '.bundle-item-qty-spinner' );
            if ( spinner && ! spinner.name ) {
                // Spinner for variable item — not needed in payload.
                return;
            }
            if ( spinner && spinner.name ) {
                // Already included via input name attribute.
                payload.append( spinner.name, spinner.value );
            }
        } );

        // Module-added cart fields (Builder: gift options). Any input marked
        // data-bb-cart-field is posted by its name; unchecked boxes are skipped.
        form.querySelectorAll( '[data-bb-cart-field]' ).forEach( function ( el ) {
            if ( ! el.name || el.disabled ) { return; } // a disabled field is not posted, as a browser would not post it.
            if ( ( el.type === 'checkbox' || el.type === 'radio' ) && ! el.checked ) { return; }
            payload.append( el.name, el.value );
        } );

        return { payload: payload, qty: qty };
    }

    // What this form's add would send, URL-encoded: read by the window a bundle
    // bought together is chosen in (js/fbt-frame.js), which sends it with the
    // product's own add instead.
    window.bundleBossAddPayload = function ( form ) {
        return collectAddPayload( form ).payload.toString();
    };

    // Edit mode (and the no-panel fallback): the old one-line "added, view cart".
    function showSimpleNotice( form, data ) {
        var successNotice = form.querySelector( '.bundle-boss-success-notice' );
        if ( ! successNotice ) { return; }
        successNotice.innerHTML = ( cfg.i18n.addedToCart || 'Bundle added to cart.' )
            + ' <a href="' + data.cart_url + '">'
            + ( cfg.i18n.viewCart || 'View cart' ) + ' &rarr;</a>'
            // Pro: the free gift this add reached (escaped by the server).
            + ( typeof data.note === 'string' && data.note ? ' ' + data.note : '' );
        successNotice.style.display = 'block';
        successNotice.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
    }

    // Refresh the added-state tray from a fresh cart state: the basket line, the
    // single tier bar, the checkout link, and the editable "your boxes" list.
    // Shared by the initial add and by row edits (remove / quantity), so the
    // whole tray always reflects the cart.
    function applyTrayState( form, bundle ) {
        var tray = form.querySelector( '.bb-order-tray' );
        if ( ! tray ) { return; }
        bundle = bundle || {};
        var count = bundle.count || 0;
        form.bbCartCount = count;
        // The basket as the server just read it: newer than any state still
        // on its way from the page's own ask (bbTakeCartState).
        form.bbStateKnown = true;
        form.bbTraySeq = ( form.bbTraySeq || 0 ) + 1;

        if ( bbReady( form ) ) {
            // Count only, never money ("1 bundle in your cart"), worded by
            // the server so its plural follows the shop's language.
            var countEl = tray.querySelector( '.bb-tray-count' );
            if ( countEl && typeof bundle.countLine === 'string' ) { countEl.textContent = bundle.countLine; }
            renderTierBar( form, count );
            return;
        }

        var basket = tray.querySelector( '.bb-tray-basket' );
        if ( basket ) {
            // The price slot becomes setMoney's own placeholder, so the tray
            // head joins the VAT toggle like every other figure.
            setMoney( basket, bundle.subtotal,
                bbFmt( cfg.i18n.trayBasket || 'Cart · %1$s %2$s · %3$s', [ count, bbNoun( form, count !== 1 ), '%s' ] ) );
        }

        // The saving vs full component price — the building state's "You save"
        // restated for the basket, so the win stays visible after adding.
        var saving = tray.querySelector( '.bb-tray-saving' );
        if ( saving ) {
            var full = parseFloat( bundle.full ) || 0;
            var sub  = parseFloat( bundle.subtotal ) || 0;
            var save = full - sub;
            if ( save > 0.005 ) {
                // Its basis named, as the building state says it; a bare
                // figure where the items' own markdowns are counted in.
                var label = bundle.mark ? ( cfg.i18n.youSave || 'You save' ) + ' %s' : ( cfg.i18n.saveTogether || 'You save %s by buying together' );
                var curTier = bundle.tier && parseFloat( bundle.tier.current_pct );
                if ( curTier > 0 ) { label = label.replace( '%s', '%s (' + bbPct( curTier ) + '%)' ); }
                setMoney( saving, save, label );
                bbSetHidden( saving, false );
            } else {
                bbSetHidden( saving, true );
            }
        }

        renderTierBar( form, count );

        var co = tray.querySelector( '.bb-tray-checkout' );
        if ( co ) {
            setMoney( co, bundle.subtotal, cfg.i18n.trayCheckout || 'Checkout · %s' );
        }

        renderBoxes( form, bundle.lines || [] );
    }

    // Render the "your boxes" list: one row per cart line of this bundle, each
    // with an Edit link, a quantity stepper and a remove control.
    function renderBoxes( form, lines ) {
        form.bbTraySeq = ( form.bbTraySeq || 0 ) + 1;
        var wrap = form.querySelector( '.bb-your-boxes' );
        if ( ! wrap ) { return; }
        wrap.textContent = '';
        // The list owns its visibility: shown whenever this bundle has boxes in
        // the basket — in BOTH tray states and from first paint (page load, edit
        // mode, after "Build a new box") — so the running order is never hidden.
        bbSetHidden( wrap, ! lines.length );
        if ( ! lines.length ) { return; }

        var head = document.createElement( 'div' );
        head.className = 'bb-yb-head';
        head.textContent = bbFmt( cfg.i18n.yourBoxes || 'Your %s', [ bbNoun( form, true ) ] );
        wrap.appendChild( head );

        var itemLabel = function ( n ) { return bbFmt( ( n === 1 ? cfg.i18n.itemOne : cfg.i18n.itemMany ) || '%s items', [ n ] ); };

        lines.forEach( function ( line ) {
            var row = document.createElement( 'div' );
            // No image? Collapse the row to a single column and render no
            // thumbnail at all — never a blank grey placeholder box.
            row.className = 'bb-yb-row' + ( line.thumb ? '' : ' bb-yb-row-noimg' );
            row.dataset.key = line.key;

            if ( line.thumb ) {
                var thumb = document.createElement( 'span' );
                thumb.className = 'bb-yb-thumb';
                thumb.style.backgroundImage = 'url("' + line.thumb + '")';
                row.appendChild( thumb );
            }

            var main = document.createElement( 'div' );
            main.className = 'bb-yb-main';

            // A configurable bundle's rows differ by their contents, so the
            // contents are the title. A fixed bundle's boxes are identical —
            // the bundle's own name says it all (the cards above list contents).
            var configurable = form.dataset.configurable !== '0';
            var name = document.createElement( 'div' );
            name.className = 'bb-yb-name';
            name.textContent = configurable
                ? ( ( line.names && line.names.length ) ? line.names.join( ', ' ) : itemLabel( line.count || 0 ) )
                : ( form.dataset.bundleName || bbCap( bbNoun( form, false ) ) );
            main.appendChild( name );

            var meta = document.createElement( 'div' );
            meta.className = 'bb-yb-meta';
            meta.textContent = itemLabel( line.count || 0 );
            main.appendChild( meta );

            // What makes THIS box different from its neighbours: variation
            // values and typed personalisation ("250g · STEFANOS"). Blank
            // for boxes whose title already tells the whole story.
            if ( line.detail ) {
                var det = document.createElement( 'div' );
                det.className = 'bb-yb-detail';
                det.textContent = line.detail;
                main.appendChild( det );
            }

            var actions = document.createElement( 'div' );
            actions.className = 'bb-yb-actions';

            // The box currently open in the builder (edit mode) is marked, not
            // controllable from the list — the builder above IS its controls.
            var isEditing = !! ( line.key && form.dataset.editKey === line.key );
            if ( isEditing ) {
                row.classList.add( 'bb-yb-editing' );
                var badge = document.createElement( 'span' );
                badge.className = 'bb-yb-badge';
                badge.textContent = cfg.i18n.editing || 'Editing';
                actions.appendChild( badge );
            } else {
                // Edit only where there's something to edit (configurable builds).
                if ( configurable ) {
                    var edit = document.createElement( 'a' );
                    edit.className = 'bb-yb-edit';
                    edit.href = line.edit_url || '#';
                    edit.textContent = cfg.i18n.edit || 'Edit';
                    actions.appendChild( edit );
                }

                var step = document.createElement( 'span' );
                step.className = 'bb-yb-stepper';
                var dec = document.createElement( 'button' );
                dec.type = 'button'; dec.className = 'bb-yb-dec'; dec.textContent = '−';
                dec.setAttribute( 'aria-label', cfg.i18n.decrease || 'Decrease quantity' );
                if ( ( line.qty || 1 ) <= 1 ) { dec.disabled = true; }
                var q = document.createElement( 'span' );
                q.className = 'bb-yb-qty'; q.textContent = String( line.qty || 1 );
                var inc = document.createElement( 'button' );
                inc.type = 'button'; inc.className = 'bb-yb-inc'; inc.textContent = '+';
                inc.setAttribute( 'aria-label', cfg.i18n.increase || 'Increase quantity' );
                step.appendChild( dec ); step.appendChild( q ); step.appendChild( inc );
                actions.appendChild( step );

                var rm = document.createElement( 'button' );
                // Said in words, as a cart says it: the summary above edits
                // the items with its own − + and ×, and this row edits the
                // basket, so the two never look like one control twice.
                rm.type = 'button'; rm.className = 'bb-yb-remove'; rm.textContent = cfg.i18n.removeWord || 'Remove';
                rm.setAttribute( 'aria-label', bbFmt( cfg.i18n.removeBox || 'Remove %s', [ bbNoun( form, false ) ] ) );
                actions.appendChild( rm );
            }

            var price = document.createElement( 'span' );
            price.className = 'bb-yb-price';
            setMoney( price, line.price );
            actions.appendChild( price );

            main.appendChild( actions );
            row.appendChild( main );
            wrap.appendChild( row );
        } );
    }

    // Remove a box or change its quantity, then re-render the tray from the
    // fresh cart state the server returns. Removing the last box drops back to
    // the building state so the shopper can build again.
    //
    // The press shows at once and the server confirms behind it: a removed row
    // leaves, a stepped quantity reads its new number. A request to a slow
    // host can take seconds, and a dimmed row sitting there that long reads
    // as a press that did not take. A refusal or a failed request puts back
    // what was there.
    function bbLineShown( form, key, op, qty, row ) {
        if ( ! row ) { return function () {}; }
        var wrap = form.querySelector( '.bb-your-boxes' );
        var qEl  = row.querySelector( '.bb-yb-qty' );
        var was  = qEl ? qEl.textContent : '';
        if ( 'remove' === op ) {
            form.bbLeaving = form.bbLeaving || {};
            form.bbLeaving[ key ] = true;
            bbSetHidden( row, true );
            var emptied = false;
            if ( wrap && ! wrap.querySelector( '.bb-yb-row:not([hidden])' ) ) {
                bbSetHidden( wrap, true );
                // The last one out: the tray goes back to building with it.
                if ( 'added' === bbTrayState( form ) ) { emptied = true; setTrayState( form, 'building' ); }
            }
        } else if ( qEl ) {
            qEl.textContent = String( qty );
        }
        return function () {
            if ( form.bbLeaving ) { delete form.bbLeaving[ key ]; }
            if ( emptied ) { setTrayState( form, 'added' ); }
            if ( ! row.isConnected ) { return; }
            if ( 'remove' === op ) {
                bbSetHidden( row, false );
                if ( wrap ) { bbSetHidden( wrap, false ); }
            } else if ( qEl ) {
                qEl.textContent = was;
            }
        };
    }

    // A row whose removal is still on its way stays out of a list redrawn by
    // an earlier answer.
    function bbHideLeaving( form ) {
        var wrap = form.querySelector( '.bb-your-boxes' );
        if ( ! wrap || ! form.bbLeaving ) { return; }
        wrap.querySelectorAll( '.bb-yb-row' ).forEach( function ( r ) {
            if ( form.bbLeaving[ r.dataset.key ] ) { bbSetHidden( r, true ); }
        } );
        if ( ! wrap.querySelector( '.bb-yb-row:not([hidden])' ) ) { bbSetHidden( wrap, true ); }
    }

    // One change at a time: two requests in flight would each save the basket
    // as they found it, and the second could bring back what the first removed.
    function updateLine( form, key, op, qty, row ) {
        var undo = bbLineShown( form, key, op, qty, row );
        // A basket state asked for before this change is older than it (bbTakeCartState).
        form.bbTraySeq = ( form.bbTraySeq || 0 ) + 1;
        var run  = function () { return bbSendLine( form, key, op, qty, row, undo ); };
        form.bbLineQueue = ( form.bbLineQueue || Promise.resolve() ).then( run, run );
        return form.bbLineQueue;
    }

    function bbSendLine( form, key, op, qty, row, undo, nonceRetried ) {
        if ( row ) { row.classList.add( 'bb-yb-busy' ); }
        var noticesEl = form.querySelector( '.bundle-boss-notices' );
        if ( noticesEl ) { noticesEl.style.display = 'none'; noticesEl.textContent = ''; }
        var settled = false;
        var sent;

        // Sent at once with the freshest nonce we hold (the background
        // refresh has usually put it there already); a refusal heals below.
        return Promise.resolve().then( function () {
            sent = cfg.nonce;
            var payload = new URLSearchParams();
            payload.append( 'action',    'bundle_boss_update_line' );
            payload.append( 'nonce',     sent );
            payload.append( 'bundle_id', form.dataset.productId );
            payload.append( 'cart_key',  key );
            payload.append( 'op',        op );
            payload.append( 'qty',       qty );

            return fetch( cfg.ajaxUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: payload.toString(),
            } );
        } )
        .then( function ( r ) { return bbReadReply( r ); } )
        .then( function ( reply ) {
            var data = reply.data;
            if ( reply.parsed && bbNonceRejected( data ) && ! nonceRetried ) {
                settled = true; // the retry settles it
                return bbFreshNonce( sent ).then( function () {
                    return bbSendLine( form, key, op, qty, row, undo, true );
                } );
            }
            if ( ! bbReplyOurs( reply ) && ! ( reply.parsed && bbNonceRejected( data ) ) ) {
                // Not our answer: the row goes back, then the tray is
                // redrawn from the cart as it is, which says whether the
                // change went through after all.
                bbWarnReply( 'the cart update reply could not be read', reply );
                settled = true;
                undo();
                return bbLineUnclear( form, noticesEl, reply );
            }
            var bundle = ( data.data && data.data.bundle ) || null;
            if ( ! data.success ) {
                // Rejected (component stock): tell the shopper why and re-sync
                // the rows to the rolled-back state the server returned.
                if ( noticesEl && data.data && data.data.message ) {
                    noticesEl.textContent   = data.data.message;
                    noticesEl.style.display = 'block';
                }
                settled = true;
                undo();
                if ( bundle ) { applyTrayState( form, bundle ); bbHideLeaving( form ); }
                return;
            }
            settled = true;
            if ( form.bbLeaving ) { delete form.bbLeaving[ key ]; }
            bundle = bundle || {};
            // Always sync the tray (count, subtotal, tier, and clear/redraw the
            // box list — empty lines wipes the rows).
            applyTrayState( form, bundle );
            bbHideLeaving( form );
            if ( ! ( bundle.lines && bundle.lines.length ) ) {
                // Removed the last box — back to building so they can build again;
                // recalcTotal reprojects the building-state tier from count 0.
                setTrayState( form, 'building' );
                recalcTotal( form );
            }
            // A quantity change is not an add, so no added_to_cart here:
            // paint + store the returned fragments and tell listeners they
            // are fresh. No fragments in the response = the old separate
            // refresh request.
            if ( bbApplyFragments( data.data ) ) {
                jQuery( document.body ).trigger( 'wc_fragments_refreshed' );
            } else if ( window.jQuery ) {
                jQuery( document.body ).trigger( 'wc_fragment_refresh' );
            }
        } )
        .catch( function ( err ) {
            if ( settled ) {
                bbWarnReply( 'a step after the cart update failed', null, err );
                return;
            }
            bbWarnReply( 'the cart update did not reach the shop', null, err );
            settled = true;
            undo();
            return bbLineUnclear( form, noticesEl, null );
        } )
        .finally( function () {
            // No answer, or one that could not be read: nothing changed.
            if ( ! settled ) { undo(); }
            if ( row ) { row.classList.remove( 'bb-yb-busy' ); }
        } );
    }

    // After a successful add, morph the SAME tray to its "added" state — never a
    // second block, never a redirect (NNG/Baymard: confirm in place, keep the
    // shopper building). Confirmation, the editable "your boxes" list, the basket
    // restatement, the single tier bar, and the build-another action.
    function renderTrayAdded( form, data, opts, updated ) {
        var tray = form.querySelector( '.bb-order-tray' );
        if ( ! tray ) { showSimpleNotice( form, data ); return; }

        var ct  = tray.querySelector( '.bb-tray-confirm-text' );
        var tpl = updated
            ? ( cfg.i18n.trayUpdated || '%s updated in your cart' )
            : ( cfg.i18n.trayAdded || '%s added to your cart' );
        if ( ct ) { ct.textContent = bbFmt( tpl, [ bbCap( bbNoun( form, false ) ) ] ); }

        // Pro: the add that reaches a free gift says so once. A bundle page
        // adds without WooCommerce's added notice, so the clause that notice
        // carries on any other product goes under the tick line instead.
        // Escaped by the server; empty on every other add.
        var unlock = tray.querySelector( '.bb-tray-unlock' );
        if ( unlock ) {
            unlock.innerHTML = typeof data.note === 'string' ? data.note : '';
            bbSetHidden( unlock, '' === unlock.innerHTML );
        }

        // No state at all (an add the cart confirmed after its own answer
        // was lost, with no fresh state to hand): the tray keeps what it had.
        if ( null !== data.bundle ) {
            var bundleState = data.bundle || {};
            if ( typeof data.count_line === 'string' ) { bundleState.countLine = data.count_line; }
            applyTrayState( form, bundleState );
        } else {
            // A state the page asked for before the add is older than it: it is
            // dropped when it lands (bbTakeCartState), and the basket is asked
            // for again, so the list shows the box just added too.
            form.bbTraySeq = ( form.bbTraySeq || 0 ) + 1;
            if ( cfg.ajaxUrl ) { bbRefreshNonce( [ form ] ).catch( function () {} ); }
        }

        var wasBuilding = bbTrayState( form ) !== 'added';
        setTrayState( form, 'added' );
        if ( wasBuilding && ( ! opts || opts.scroll !== false ) ) {
            tray.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
        }

        // What was added now lives in the panel (with its own quantity
        // controls); the builder must not keep serving it back. Modules that
        // can reset to a clean slate in place do so here — silently, so the
        // confirmation state stays put until the shopper actually resumes.
        // Ready to add again keeps the picks, as any product does: the event
        // says so (detail.keep) and no module clears them.
        form.dispatchEvent( new CustomEvent( 'bundle_boss:added', { bubbles: true, detail: { keep: bbReady( form ) } } ) );
    }

    // ------------------------------------------------------------------
    // AJAX add — shared by the submit event and the panel's "Same again".
    // Renders the in-place order panel on success; never redirects to the
    // cart (NNG/Baymard: confirm in place, keep the shopper building).
    // ------------------------------------------------------------------

    // A page served from a cache older than the nonce lifetime carries a dead
    // nonce, and admin-ajax then answers with a bare -1 (or 0) instead of our
    // JSON — which parses fine and used to surface as "An error occurred."
    // Both storefront calls detect that shape, fetch a live nonce and retry
    // once; the shopper never sees the round trip.
    function bbNonceRejected( data ) {
        return data === -1 || data === 0 || data === '-1' || data === '0';
    }

    // A nonce to retry with after `refused` was refused: the background
    // refresh's, once it has answered with a different one (it started at
    // page load, so it is usually back already), else a newly minted one.
    function bbFreshNonce( refused ) {
        return bbPrefetchNonce().then( function () {
            if ( cfg.nonce && cfg.nonce !== refused ) { return; }
            return bbRefreshNonce();
        } );
    }

    // stateForms: bundle forms whose basket state rides on the same request
    // (bbAskCartState), so a page asks once for both.
    function bbRefreshNonce( stateForms ) {
        var body  = 'action=bundle_boss_refresh_nonce';
        var asked = [];
        ( stateForms || [] ).forEach( function ( f ) {
            asked.push( { form: f, seq: f.bbTraySeq || 0 } );
            body += '&bb_state%5B%5D=' + encodeURIComponent( f.dataset.productId || '' );
        } );
        // The money the page's forms were drawn in, where a currency plugin
        // runs: the answer brings them drawn in this visitor's, where it is
        // another (a page a cache kept for everyone; bbTakeMoneyForms).
        var moneyForms = bbMoneyForms();
        if ( moneyForms.length ) {
            body += '&bb_cur=' + encodeURIComponent( moneyForms[ 0 ].getAttribute( 'data-bb-cur' ) || '' );
            moneyForms.forEach( function ( f ) {
                body += '&bb_form%5B%5D=' + encodeURIComponent( f.dataset.productId || '' );
            } );
        }
        return fetch( cfg.ajaxUrl, {
            method:      'POST',
            credentials: 'same-origin',
            headers:     { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:        body,
        } )
        .then( function ( r ) { return bbReadReply( r ); } )
        .then( function ( reply ) {
            var res = reply.data;
            if ( res && res.success && res.data && res.data.nonce ) {
                cfg.nonce = res.data.nonce;
            }
            var states = ( res && res.success && res.data && res.data.states ) || null;
            asked.forEach( function ( a ) {
                bbTakeCartState( a.form, states ? ( states[ a.form.dataset.productId ] || null ) : undefined, a.seq );
            } );
            if ( res && res.success && res.data && res.data.forms && res.data.money ) {
                bbTakeMoneyForms( moneyForms, res.data );
            }
        }, function ( err ) {
            asked.forEach( function ( a ) { bbStateSettled( a.form ); } );
            throw err;
        } );
    }

    // ------------------------------------------------------------------
    // The visitor's own money on a page a cache kept (a currency plugin).
    //
    // Each form says the money it was drawn in (data-bb-cur,
    // includes/page-cache-prices.php). A page cache kept the first visitor's,
    // and every figure our script adds up came in it: the next visitor saw
    // the bundle's total and its saving in another visitor's currency. The
    // page's request for a live nonce says the page's money, and where this
    // visitor's is another, the answer brings each form drawn in theirs; it
    // takes the place of one the shopper has not started on yet.
    // ------------------------------------------------------------------

    // What the shopper has chosen in a form, to tell whether they have
    // started: the controls a shopper sets and the buttons they press (a chip
    // says so in aria-pressed), never the hidden fields our scripts fill.
    function bbFormNow( f ) {
        var out = [];
        f.querySelectorAll( 'input:not([type="hidden"]), select, textarea, [aria-pressed="true"]' ).forEach( function ( el ) {
            if ( el.matches( '[aria-pressed="true"]' ) ) { out.push( 'p:' + ( el.getAttribute( 'data-value' ) || el.textContent ) ); return; }
            if ( 'checkbox' === el.type || 'radio' === el.type ) { out.push( el.checked ? '1' : '0' ); return; }
            out.push( el.value );
        } );
        return out.join( '|' );
    }

    // The forms whose money has not been asked about: once each.
    function bbMoneyForms() {
        return Array.prototype.filter.call( document.querySelectorAll( '.bundle-boss-form[data-bb-cur]' ), function ( f ) {
            if ( f.bbMoneyAsked ) { return false; }
            f.bbMoneyAsked = true;
            f.bbMoneyAskedAs = bbFormNow( f );
            return true;
        } );
    }

    // A form the shopper has started on stays as it is: a press or a choice
    // (in the form or on its bar), an add on its way, the focus inside it, or
    // anything chosen since the ask went (a press an optimiser replayed as it
    // loaded our script is not a trusted event).
    function bbMoneyStarted( f ) {
        return !! ( f.bbStarted || f.bbAdding || f.contains( document.activeElement )
            || ( undefined !== f.bbMoneyAskedAs && f.bbMoneyAskedAs !== bbFormNow( f ) ) );
    }

    // Every form on the page in one money, or none moved: our settings
    // (window.bundleBoss) are the page's, so one form left in the other money
    // would be painted in the wrong one.
    function bbTakeMoneyForms( asked, data ) {
        var all  = Array.prototype.slice.call( document.querySelectorAll( '.bundle-boss-form[data-bb-cur]' ) );
        var move = all.filter( function ( f ) { return f.getAttribute( 'data-bb-cur' ) !== data.cur; } );
        var ok   = move.length && move.every( function ( f ) {
            return asked.indexOf( f ) !== -1 && data.forms[ f.dataset.productId ] && f.parentNode && ! bbMoneyStarted( f );
        } );
        if ( ! ok ) { return; }
        move.forEach( function ( f ) {
            var t = document.createElement( 'template' );
            t.innerHTML = data.forms[ f.dataset.productId ];
            var next = t.content.querySelector( '.bundle-boss-form' );
            if ( ! next ) { return; }
            next.bbMoneyAsked = true;
            // Its sticky bar lives on <body>: it goes with it.
            if ( f.bbPeekEl && f.bbPeekEl.parentNode ) { f.bbPeekEl.parentNode.removeChild( f.bbPeekEl ); }
            f.parentNode.replaceChild( next, f );
        } );
        bbAdoptMoney( data.money, data.cur );
        // Woken now, not on the observer's next frame: the format above is the one it paints in.
        bbScanForms();
    }

    // Every figure our script writes from now on follows the visitor's
    // money; Bought together's own settings too, where every box on the page
    // is in it (drawn again with a form, or by js/fbt.js).
    function bbAdoptMoney( fmt, key ) {
        if ( ! fmt || 'object' !== typeof fmt ) { return; }
        var copy = function ( s ) {
            if ( ! s || 'object' !== typeof s ) { return; }
            [ 'currencySymbol', 'decimals', 'decimalSep', 'thousandSep', 'priceFormat', 'rate', 'shownDecimals' ].forEach( function ( k ) {
                if ( undefined === fmt[ k ] ) { delete s[ k ]; } else { s[ k ] = fmt[ k ]; }
            } );
        };
        copy( window.bundleBoss );
        var behind = Array.prototype.some.call( document.querySelectorAll( '[data-bb-fbt]' ), function ( el ) {
            var at = el.closest( '[data-bb-cur]' );
            return ! at || at.getAttribute( 'data-bb-cur' ) !== key;
        } );
        if ( ! behind ) { copy( window.bundleBossFbt ); }
    }

    // A form the shopper has started on is never put back.
    bundleBossReady( function () {
        if ( ! document.querySelector( '.bundle-boss-form[data-bb-cur]' ) ) { return; }
        var started = function ( e ) {
            if ( false === e.isTrusted || ! e.target || ! e.target.closest ) { return; }
            if ( 'keydown' === e.type && ! e.target.closest( 'input, select, textarea, button, [role="button"], [tabindex]' ) ) { return; }
            var f = e.target.closest( '.bundle-boss-form[data-bb-cur]' );
            // The sticky bar is on <body>, but it is its form's.
            var bar = f ? null : e.target.closest( '.bb-tray-peek' );
            if ( bar && bar.bbForm && bar.bbForm.matches && bar.bbForm.matches( '[data-bb-cur]' ) ) { f = bar.bbForm; }
            if ( f ) { f.bbStarted = true; }
        };
        [ 'click', 'keydown', 'input', 'change' ].forEach( function ( t ) { document.addEventListener( t, started, true ); } );
    } );

    // A fixed bundle's Add, held unseen (never moved) while the page asks
    // whether that bundle is in the basket already, comes back here whatever
    // the answer: a state, none, or no answer at all.
    function bbStateSettled( form ) {
        if ( form.dataset.bbHeld ) { delete form.dataset.bbHeld; }
        if ( form.bbPeekEl && form.bbPeekEl.dataset.bbHeld ) { delete form.bbPeekEl.dataset.bbHeld; }
    }

    // ------------------------------------------------------------------
    // What the basket already holds of a bundle on this page.
    //
    // The page never carries it: printed into the HTML, a page cache kept one
    // shopper's basket with the page and showed every visitor their "Your
    // bundles" list. The page is the same for everyone, and asks once it has
    // loaded, only where there can be anything to show: WooCommerce's cookie
    // says the basket has something in it, or the page edits a basket line.
    // ------------------------------------------------------------------
    function bbWantsCartState( form ) {
        return !! form.dataset.editKey || /(?:^|;\s*)woocommerce_items_in_cart=/.test( document.cookie );
    }

    // state: this bundle's state (null: none of it in the basket), or
    // undefined when the ask failed, which leaves the count unknown. seq is
    // the tray's draw count when the ask went: an add or a line change
    // answered since then drew a newer basket, which the older one must not
    // replace.
    function bbTakeCartState( form, state, seq ) {
        bbStateSettled( form );
        if ( undefined === state ) { return; }
        if ( ( form.bbTraySeq || 0 ) !== seq ) { return; }
        form.bbStateKnown = true;
        if ( ! state || ! state.count ) { return; }
        form.bbCartCount = state.count || 0;
        if ( bbTrayState( form ) === 'added' ) {
            // Asked again after an add whose answer brought no state: the tray
            // takes it the way it takes an add's own.
            applyTrayState( form, state );
        } else if ( form.dataset.configurable === '0' && ! bbReady( form ) && ! form.bbAdding ) {
            // A fixed bundle already in the basket loads straight into the
            // order state: the row's quantity IS its control, so re-showing
            // the Add button would just flip-flop with the post-add view. (No
            // confirmation strip: nothing was just added.) Configurable
            // bundles stay building instead: a fresh builder for a different
            // box, the list alongside.
            applyTrayState( form, state );
            setTrayState( form, 'added' );
            bbSetHidden( form.querySelector( '.bb-tray-confirm' ), true );
        } else {
            renderBoxes( form, state.lines || [] );
        }
        // The building state's tier bar counts what the basket holds.
        recalcTotal( form );
    }

    // ------------------------------------------------------------------
    // Reading an answer that may not be ours.
    //
    // admin-ajax answers our calls with JSON, unless something got there
    // first: text another plugin printed (a PHP notice on a host that shows
    // errors), a security plugin's or firewall's 403 page, a host's 500 page.
    // r.json() threw on all of them and the shopper read "network error",
    // even when the bundle was in the cart. Read as text, the body says what
    // happened; our JSON found at the END of a body (text printed ahead of
    // it) is still our answer.
    // ------------------------------------------------------------------
    function bbReadReply( r ) {
        var reply = {
            status: r.status,
            type:   ( r.headers && r.headers.get( 'content-type' ) ) || '',
            text:   '',
            data:   undefined,
            parsed: false,
        };
        return r.text().then( function ( text ) {
            reply.text = text;
            try {
                reply.data   = JSON.parse( text );
                reply.parsed = true;
            } catch ( e ) {
                reply.parsed = bbFindReply( text, reply );
                if ( reply.parsed ) { bbWarnReply( 'text was printed before the reply', reply ); }
            }
            return reply;
        }, function () { return reply; } );
    }

    // Our answer at the end of a body with text ahead of it. Tried first
    // where one of our replies starts ({"success":, or WooCommerce's
    // {"fragments":), so no amount of other text (a dump full of braces)
    // can hide it; then at a few other braces. A bare -1 or 0 at the end
    // (a refused nonce behind text a plugin printed first) is read as that
    // number, so the retry with a fresh nonce still runs.
    function bbFindReply( text, reply ) {
        var tryAt = function ( at ) {
            try {
                reply.data = JSON.parse( text.slice( at ) );
                return true;
            } catch ( e ) {
                return false;
            }
        };
        var starts = [], at, i;
        [ '{"success":', '{"fragments":' ].forEach( function ( head ) {
            for ( at = text.indexOf( head ); at > -1; at = text.indexOf( head, at + 1 ) ) { starts.push( at ); }
        } );
        starts.sort( function ( a, b ) { return a - b; } );
        for ( i = 0; i < starts.length; i++ ) {
            if ( tryAt( starts[ i ] ) ) { return true; }
        }
        for ( at = text.indexOf( '{' ), i = 0; at > -1 && i < 200; at = text.indexOf( '{', at + 1 ), i++ ) {
            if ( tryAt( at ) ) { return true; }
        }
        var bare = String( text ).trim().match( /(^|\D)(-1|0)$/ );
        if ( bare ) {
            reply.data = parseInt( bare[ 2 ], 10 );
            return true;
        }
        return false;
    }

    // Our answer: the shape wp_send_json_success/_error gives.
    function bbReplyOurs( reply ) {
        return !! ( reply && reply.parsed && reply.data && 'object' === typeof reply.data
            && 'boolean' === typeof reply.data.success );
    }

    // What a merchant (or we) need to see the cause in the console: the
    // status, the type, and the start of the body.
    function bbWarnReply( what, reply, err ) {
        if ( ! window.console || ! window.console.warn ) { return; }
        // One line of text, so it can be copied into a support message.
        var parts = [ 'BundleBoss: ' + what ];
        if ( reply ) {
            parts.push( 'status ' + reply.status, reply.type || 'no content type', 'body: ' + String( reply.text ).slice( 0, 300 ) );
        }
        if ( err ) { parts.push( 'error: ' + String( err.message || err ) ); }
        window.console.warn( parts.join( ' | ' ) );
    }

    // One step after an add that landed. Whatever throws here (the tray, the
    // mini-cart, a theme's added_to_cart listener) is said in the console and
    // never turns the add into a failure: the bundle is in the cart.
    function bbStep( what, fn ) {
        try {
            return fn();
        } catch ( e ) {
            if ( window.console && window.console.warn ) {
                window.console.warn( 'BundleBoss: the bundle is in the cart, but ' + what + ' failed after the add.', e );
            }
        }
    }

    // The cart hash WooCommerce keeps in a cookie: '' for an empty cart.
    function bbCartHashNow() {
        var m = document.cookie.match( /(?:^|;\s*)woocommerce_cart_hash=([^;]*)/ );
        if ( ! m ) { return ''; }
        try { return decodeURIComponent( m[ 1 ] ); } catch ( e ) { return m[ 1 ]; }
    }

    // This bundle's lines in the cart as they are now (the line update's
    // re-sync arm: a key no cart holds changes nothing and answers with the
    // state), or null.
    function bbTrayNow( form, nonceRetried ) {
        var sent    = cfg.nonce;
        var payload = new URLSearchParams();
        payload.append( 'action',    'bundle_boss_update_line' );
        payload.append( 'nonce',     sent );
        payload.append( 'bundle_id', form.dataset.productId );
        payload.append( 'cart_key',  'bb-resync' );
        payload.append( 'op',        'set' );
        payload.append( 'qty',       '1' );
        return fetch( cfg.ajaxUrl, {
            method:      'POST',
            credentials: 'same-origin',
            headers:     { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:        payload.toString(),
        } )
        .then( function ( r ) { return bbReadReply( r ); } )
        .then( function ( reply ) {
            // A dead nonce (a page kept past its life): a live one, and once more.
            if ( reply.parsed && bbNonceRejected( reply.data ) && ! nonceRetried ) {
                return bbFreshNonce( sent ).then( function () { return bbTrayNow( form, true ); } );
            }
            return ( bbReplyOurs( reply ) && reply.data.success && reply.data.data && reply.data.data.bundle ) ? reply.data.data : null;
        } )
        .catch( function () { return null; } );
    }

    // A line update whose answer could not be read: the row is already back
    // as it was; redraw the tray from the cart, which shows the change if it
    // went through. Only when that cannot be read either is anything said.
    function bbLineUnclear( form, noticesEl, reply ) {
        var say = function ( msg ) {
            if ( ! noticesEl ) { return; }
            noticesEl.textContent   = msg;
            noticesEl.style.display = 'block';
        };
        if ( bbBlockedStatus( reply ) ) {
            say( cfg.i18n.blocked || 'The shop\'s security blocked this request. Please try again in a moment.' );
            return Promise.resolve();
        }
        return bbTrayNow( form ).then( function ( now ) {
            if ( ! now ) {
                say( reply
                    ? ( cfg.i18n.updateFailed || 'Could not update your cart.' )
                    : ( cfg.i18n.unreachable || 'We couldn\'t reach the shop. Check your connection and try again.' ) );
                return;
            }
            bbStep( 'the tray', function () {
                applyTrayState( form, now.bundle );
                bbHideLeaving( form );
                if ( ! ( now.bundle.lines && now.bundle.lines.length ) ) {
                    setTrayState( form, 'building' );
                    recalcTotal( form );
                }
            } );
            bbStep( 'the mini-cart', function () {
                if ( bbApplyFragments( now ) ) { jQuery( document.body ).trigger( 'wc_fragments_refreshed' ); }
            } );
        } );
    }

    // The retry above recovers from a dead cached nonce, but only after the
    // shopper has paid for the doomed request. So refresh once in the
    // background as soon as a bundle form exists on the page: one shared
    // request no matter how many forms, never blocking the shopper while
    // they configure. Nothing waits for it: a press while it is still on
    // its way sends the page's nonce at once (on a host whose every request
    // takes four seconds, waiting doubled the add), and only a refusal
    // waits for it, then retries with its nonce (bbFreshNonce). A failed
    // refresh resolves anyway and the retry mints its own.
    // stateForms ride on it (bbAskCartState); forms that arrive after it went
    // (a quick view) ask with a request of their own.
    var bbNoncePrefetched = null;
    function bbPrefetchNonce( stateForms ) {
        stateForms = stateForms || [];
        if ( ! bbNoncePrefetched ) {
            bbNoncePrefetched = ( cfg.ajaxUrl ? bbRefreshNonce( stateForms ) : Promise.resolve() )
                .catch( function () {} );
        } else if ( stateForms.length && cfg.ajaxUrl ) {
            bbRefreshNonce( stateForms ).catch( function () {} );
        }
        return bbNoncePrefetched;
    }

    // Paint the mini-cart from fragments the add/update response carried, and
    // persist them exactly where WooCommerce's cart-fragments script keeps its
    // own (its localized storage keys), so the next pageload paints this cart
    // state instead of a stale cached one. Returns false when the response has
    // no fragments — the caller then falls back to the separate
    // wc_fragment_refresh request.
    function bbApplyFragments( data ) {
        if ( ! data || ! data.fragments || ! window.jQuery ) { return false; }
        jQuery.each( data.fragments, function ( key, value ) {
            jQuery( key ).replaceWith( value );
        } );
        try {
            var p = window.wc_cart_fragments_params;
            if ( p && window.sessionStorage ) {
                if ( ! sessionStorage.getItem( p.cart_hash_key ) ) {
                    sessionStorage.setItem( 'wc_cart_created', ( new Date() ).getTime() );
                }
                sessionStorage.setItem( p.fragment_name, JSON.stringify( data.fragments ) );
                if ( data.cart_hash ) {
                    sessionStorage.setItem( p.cart_hash_key, data.cart_hash );
                    localStorage.setItem( p.cart_hash_key, data.cart_hash );
                }
            }
        } catch ( e ) { /* storage can be unavailable (private mode) — the paint above already happened */ }
        return true;
    }

    function submitAdd( form, opts ) {
        opts = opts || {};
        var noticesEl = form.querySelector( '.bundle-boss-notices' );
        var submitBtn = form.querySelector( '.bundle-add-to-cart' );
        var btn       = opts.button || submitBtn;
        var wasEdit   = !! form.dataset.editKey;

        // One add at a time: a second tap while the first is on its way adds
        // nothing (the button reads "Adding…" until the answer is back).
        if ( form.bbAdding && ! opts.nonceRetried ) { return Promise.resolve(); }
        // A required field left empty is said here, before anything posts,
        // whichever button was pressed (the main one or the bar's).
        if ( ! opts.nonceRetried && bbSayEmptyField( form ) ) {
            bbSoftenAdded( form );
            return Promise.resolve();
        }
        form.bbAdding = true;

        // Hide previous notices.
        noticesEl.style.display = 'none';
        noticesEl.textContent   = '';

        // Busy state on whichever button was pressed; its resting label is
        // remembered so it (and the "Add another" relabel) survive the request.
        if ( ! btn.dataset.rest ) { btn.dataset.rest = bbBtnWords( btn ); }
        btn.disabled    = true;
        btn.textContent = bbReady( form ) ? ( cfg.i18n.adding || 'Adding…' ) : btn.dataset.rest + '…';
        if ( bbReady( form ) ) { btn.setAttribute( 'aria-busy', 'true' ); }

        // Sent at once, carrying the freshest nonce we hold: the background
        // refresh's when it is back (the normal case), else the page's. A
        // refusal waits for the refresh and retries once (below).
        // What the cart held before the press: if the answer cannot be
        // read, this bundle's count afterwards is how we know the add landed.
        // Unknown (null) while the page's own ask for it is still on its way.
        var before = {
            count: form.bbStateKnown ? ( form.bbCartCount || 0 ) : null,
            qty:   1,
            hash:  bbCartHashNow(),
            edit:  wasEdit,
        };
        var replied = null;
        var sent;
        return Promise.resolve().then( function () {
            var built = collectAddPayload( form, opts.qty );
            before.qty = built.qty;
            sent       = built.payload.get( 'nonce' );

            return fetch( cfg.ajaxUrl, {
                method:      'POST',
                credentials: 'same-origin',
                headers:     { 'Content-Type': 'application/x-www-form-urlencoded' },
                body:        built.payload.toString(),
            } );
        } )
        .then( function ( r ) { return bbReadReply( r ); } )
        .then( function ( reply ) {
            replied      = reply;
            before.after = bbCartHashNow(); // as the add's own answer left it
            var data = reply.data;
            if ( reply.parsed && bbNonceRejected( data ) && ! opts.nonceRetried ) {
                opts.nonceRetried = true;
                return bbFreshNonce( sent ).then( function () {
                    return submitAdd( form, opts );
                } );
            }
            if ( ! bbReplyOurs( reply ) && ! ( reply.parsed && bbNonceRejected( data ) ) ) {
                return bbAddUnclear( form, opts, btn, wasEdit, reply, before, noticesEl );
            }
            if ( data.success ) {
                bbAddLanded( form, data.data || {}, opts, btn, wasEdit );
            } else {
                bbSoftenAdded( form );
                noticesEl.textContent   = ( data.data && data.data.message )
                    || cfg.i18n.addFailed || 'The bundle could not be added to the cart. Please try again.';
                noticesEl.style.display = 'block';
            }
            return data;
        } )
        .catch( function ( err ) {
            // No answer at all (offline, the connection dropped), or a
            // failure after one: the cart says whether the bundle went in.
            if ( undefined === before.after ) { before.after = bbCartHashNow(); }
            return bbAddUnclear( form, opts, btn, wasEdit, ( replied && ! replied.parsed ) ? replied : null, before, noticesEl, err );
        } )
        .finally( function () {
            // On its way to the cart: the button stays busy, so nothing adds
            // while the next page loads.
            if ( form.bbLeaving ) { return; }
            form.bbAdding   = false;
            btn.disabled    = false;
            btn.textContent = btn.dataset.rest;
            btn.removeAttribute( 'aria-busy' );
            recalcTotal( form );
        } );
    }

    // The add landed: show it. Each step stands alone, so one that throws
    // (the tray, the mini-cart, a theme's added_to_cart listener) is said in
    // the console and the rest still run; none of them turns the add into a
    // failure.
    function bbAddLanded( form, d, opts, btn, wasEdit ) {
        // Edit mode ends the moment the update lands: the builder
        // resets to a clean slate, so keeping the key would make the
        // next fresh build silently REPLACE the line just edited.
        // The panel's Edit link is the way back in.
        bbStep( 'leaving edit mode', function () {
            if ( ! form.dataset.editKey ) { return; }
            form.dataset.editKey = '';
            btn.dataset.rest = bbFmt(
                cfg.i18n.addToCart || 'Add %s to cart',
                [ bbCap( bbNoun( form, false ) ) ]
            );
            var editHead = form.querySelector( '.bb-tray-editing' );
            if ( editHead ) { editHead.parentNode.removeChild( editHead ); }
        } );
        // Ready to add again: an update replaced the cart line, so the
        // shopper goes back to the cart, where the line now reads as
        // changed. Staying here, a "did it save?" press added a copy.
        if ( wasEdit && bbReady( form ) && d.cart_url ) {
            form.bbLeaving = true;
            window.location.assign( d.cart_url );
            return;
        }
        // Add and edit share the SAME tray morph — one consistent
        // experience; only the confirmation wording differs. The buy-more
        // stepper resets so "Build a new box" starts from one. Ready to
        // add again keeps it, as any product's quantity box does.
        bbStep( 'the added state', function () { renderTrayAdded( form, d, opts, wasEdit ); } );
        bbStep( 'the quantity reset', function () {
            var qtyInput = form.querySelector( '.bb-qty-input' );
            if ( qtyInput && ! bbReady( form ) ) { qtyInput.value = 1; }
            if ( bbReady( form ) ) { bbClearWritten( form ); }
        } );
        // Mini-cart: paint the fragments the response carried and
        // announce the add the way WooCommerce core does, so themes
        // and plugins (drawers, counters, loyalty) hear the event
        // they already listen for. Only a response WITHOUT fragments
        // pays for the separate refresh request.
        var painted = bbStep( 'the mini-cart', function () { return bbApplyFragments( d ); } );
        bbStep( 'a listener to added_to_cart', function () {
            if ( painted ) {
                jQuery( document.body ).trigger( 'added_to_cart', [ d.fragments, d.cart_hash ] );
            } else if ( window.jQuery ) {
                jQuery( document.body ).trigger( 'wc_fragment_refresh' );
            }
        } );
    }

    // The shop's security turns these away before anything runs.
    function bbBlockedStatus( reply ) {
        return !! reply && ( 401 === reply.status || 403 === reply.status || 429 === reply.status );
    }

    // No answer, or a gateway's own (it stopped waiting, Cloudflare's
    // 520-524 too): the shop may still be adding while the page hears this.
    function bbMayStillRun( reply ) {
        var s = reply ? reply.status : 0;
        return ! s || 502 === s || 503 === s || 504 === s || ( s >= 520 && s <= 524 );
    }

    // Did the add land? { landed: true | false | null (cannot tell), tray }.
    // This bundle's count in the cart, read through our own endpoint, decides:
    // up by what was asked means it went in, unchanged means it did not.
    // Only when that cannot be read does WooCommerce's cart hash cookie
    // count, and only as written by the add's own answer: a cookie that
    // changed during the add. The cookie can lag behind the cart (it is
    // first set mid-add), so a hash that differs from the cart's now proves
    // nothing. An edit leaves the count as it was, so it never confirms.
    function bbAddCheck( form, before ) {
        return bbTrayNow( form ).then( function ( tray ) {
            if ( tray ) {
                var count = parseInt( tray.bundle.count, 10 ) || 0;
                var landed = null;
                if ( ! before.edit && null === before.count ) {
                    // The count before the press was never known: the cookie decides.
                    landed = bbHashSaysLanded( before );
                } else if ( ! before.edit ) {
                    if ( count >= before.count + before.qty ) { landed = true; } else if ( count === before.count ) { landed = false; }
                }
                return { landed: landed, tray: tray };
            }
            return { landed: bbHashSaysLanded( before ), tray: null };
        } );
    }

    // The add's own answer changed WooCommerce's cart hash cookie: it went in
    // (true), else it cannot be told (null).
    function bbHashSaysLanded( before ) {
        var after = before.after || '';
        return ( ! before.edit && '' !== before.hash && '' !== after && after !== before.hash ) ? true : null;
    }

    // The add may have gone in: never "it failed". The cart link lets the
    // shopper look before pressing again.
    function bbSayUnconfirmed( noticesEl ) {
        noticesEl.textContent = ( cfg.i18n.addUnconfirmed || 'We couldn\'t confirm the add. Check your cart before trying again.' ) + ' ';
        var url = cfg.cartUrl || ( window.wc_add_to_cart_params && window.wc_add_to_cart_params.cart_url ) || '';
        if ( url ) {
            var a = document.createElement( 'a' );
            a.className   = 'bb-notice-cart';
            a.href        = url;
            a.textContent = cfg.i18n.viewCart || 'View cart';
            noticesEl.appendChild( a );
        }
        noticesEl.style.display = 'block';
    }

    // The add's answer could not be read, or never came. A 401/403/429 is
    // the shop's security, which stops a request before anything is added.
    // Otherwise the cart decides (bbAddCheck): landed shows the added state;
    // a full answer and an unchanged count is a failure; an answer that may
    // have left the shop still adding is checked again a moment later, and
    // what cannot be confirmed is said as that, with the cart a click away.
    function bbAddUnclear( form, opts, btn, wasEdit, reply, before, noticesEl, err ) {
        bbWarnReply( reply ? 'the add-to-cart reply could not be read' : 'the add-to-cart request got no answer', reply, err );
        if ( bbBlockedStatus( reply ) ) {
            bbSoftenAdded( form );
            noticesEl.textContent   = cfg.i18n.blocked || 'The shop\'s security blocked this request. Please try again in a moment.';
            noticesEl.style.display = 'block';
            return Promise.resolve();
        }
        var wait  = bbMayStillRun( reply );
        var check = function () { return bbAddCheck( form, before ); };
        return check()
            .then( function ( got ) {
                if ( got.landed || ! wait ) { return got; }
                return new Promise( function ( later ) { setTimeout( later, 3000 ); } ).then( check );
            } )
            .then( function ( got ) {
                if ( got.landed ) {
                    var tray = got.tray || {};
                    bbAddLanded( form, {
                        cart_url:  cfg.cartUrl,
                        bundle:    got.tray ? tray.bundle : null,
                        fragments: tray.fragments,
                        cart_hash: tray.cart_hash,
                    }, opts, btn, wasEdit );
                    return;
                }
                bbSoftenAdded( form );
                if ( false === got.landed && ! wait ) {
                    noticesEl.textContent   = cfg.i18n.addStopped || 'Something on the shop stopped the bundle being added. Please try again, or contact the shop.';
                    noticesEl.style.display = 'block';
                    return;
                }
                bbSayUnconfirmed( noticesEl );
            } )
            .catch( function ( e ) {
                bbWarnReply( 'the cart could not be checked after the add', null, e );
                bbSoftenAdded( form );
                bbSayUnconfirmed( noticesEl );
            } );
    }

    /**
     * A press after an add that did not add this time: the tick line (and
     * the gift line it earned) belong to the add before, and beside a red
     * refusal they read as though this one went in too. They go; the count
     * and the cart links stay, still true. The next add that lands puts the
     * tick line back.
     */
    function bbSoftenAdded( form ) {
        var tray = form.querySelector( '.bb-order-tray' );
        if ( ! tray || 'added' !== tray.dataset.state ) { return; }
        bbSetHidden( tray.querySelector( '.bb-tray-confirm' ), true );
        bbSetHidden( tray.querySelector( '.bb-tray-unlock' ), true );
    }

    function handleSubmit( e ) {
        e.preventDefault();
        var form = e.currentTarget;
        // A waiting Add never posts: its press is answered by bbSayWhy, and a
        // submit that arrives another way (Enter in a text box) adds nothing.
        if ( form.bbWaiting ) { return; }
        if ( form.bbAdding ) { return; } // one add at a time: a second tap adds nothing
        if ( form.dataset.bbHeld ) { return; } // held while the page asks for the basket (Enter in How many?)
        submitAdd( form, { button: form.querySelector( '.bundle-add-to-cart' ) } );
    }

    // ------------------------------------------------------------------
    // A waiting Add says what is still to choose
    // ------------------------------------------------------------------
    //
    // Add to cart used to sit greyed out and do nothing when pressed, and
    // nothing on the page said why: a kit whose T-shirts still needed a colour
    // and size just refused. It now stays pressable while it waits, the way
    // WooCommerce's own variable product does. It looks exactly as it did and
    // reads as unavailable to a screen reader (aria-disabled). A press marks
    // every choice still to make where it sits, the way a shop marks a size
    // not picked: the choice's name turns red, "Choose your size" follows it and
    // a thin red ring hugs its options, while the card itself stays as it is.
    // The page goes to the first of them, opening the step or card that hides
    // it, clear of anything pinned to the top or bottom of the window, and the
    // focus lands on its first option. Each mark goes the moment its choice
    // is made. One live region says once per press how many are left and
    // where the first is. Anything else that holds Add (a box, a grid, a pick
    // one slot) says so in one red line in the same look; a question still
    // owed already says so itself, and a press goes to it. Nothing is added
    // until the build is complete, and the server's own refusal is unchanged.

    /** Add waits (a press says why) or is ready; never the dead disabled state. */
    function bbSetWaiting( form, btn, waiting ) {
        form.bbWaiting = !! waiting;
        if ( ! btn ) { return; }
        btn.disabled = false;
        if ( waiting ) { btn.setAttribute( 'aria-disabled', 'true' ); } else { btn.removeAttribute( 'aria-disabled' ); }
        if ( bbSaysWhatItWaitsFor( form ) ) {
            // Slim list and Photo row keep the button in its own colours and let
            // its words say it waits: "Select options" (WooCommerce's own), back
            // to its label the moment the build is complete. A grey button read
            // as broken in the shopper reviews (4 Nov 2026).
            // The label it had just before it waited comes back (Add, or Add another
            // after a first add), never a copy taken once at load.
            // Held back by stock, not by a choice: it says so, as WooCommerce's
            // own button does on a sold-out product, not "Select options".
            var bbAskWords = form.bbWaitStock
                ? ( ( cfg.i18n && cfg.i18n.outOfStock ) || 'Out of stock' )
                : ( ( cfg.i18n && cfg.i18n.selectOptions ) || 'Select options' );
            btn.classList.toggle( 'bb-add-soldout', !! waiting && !! form.bbWaitStock );
            if ( waiting && '1' !== btn.dataset.bbAsking ) {
                btn.dataset.bbReadyLabel = btn.innerHTML;
                btn.dataset.bbAsking     = '1';
                btn.innerHTML = bbEscape( bbAskWords );
            } else if ( waiting && btn.textContent !== bbAskWords ) {
                btn.innerHTML = bbEscape( bbAskWords );
            } else if ( ! waiting && '1' === btn.dataset.bbAsking ) {
                btn.innerHTML = btn.dataset.bbReadyLabel;
                delete btn.dataset.bbAsking;
            }
        } else {
            btn.classList.toggle( 'bb-add-waiting', !! waiting );
        }
    }

    /**
     * Slim list and Photo row, two touches that only read what the engine already
     * keeps up to date, so nothing else changes:
     *  - Add carries the total ("Add Bundle to cart · £21.33"), mirrored from
     *    .bundle-total-amount whenever it changes (a narrow column hides it in
     *    CSS, where the big total sits right above);
     *  - a choice's label shows what was picked ("Navy" for "Colour"), through
     *    a data attribute CSS draws, so .bb-attr-name keeps its own words for
     *    the "Choose your colour" messages that read it.
     */
    /** A button's own words, without the price Slim list shows beside them (that is redrawn from the total). */
    function bbBtnWords( btn ) {
        var c = btn.cloneNode( true );
        c.querySelectorAll( '.bb-btn-price' ).forEach( function ( s ) { s.parentNode.removeChild( s ); } );
        return c.textContent.trim();
    }

    /**
     * Where a button's words are: the element holding their last run of text.
     * A theme can wrap them in a span of its own (Qode's .qodef-m-text) and
     * lay the button out as a flex row; a price put beside that span, not in
     * it, became a box of its own, set apart from the words.
     */
    function bbWordsHost( btn ) {
        var host = btn;
        var walk = document.createTreeWalker( btn, NodeFilter.SHOW_TEXT );
        for ( var n = walk.nextNode(); n; n = walk.nextNode() ) {
            if ( /\S/.test( n.data ) && ! ( n.parentNode.closest && n.parentNode.closest( '.bb-btn-price' ) ) ) { host = n.parentNode; }
        }
        return host;
    }

    // A small "choose one" pool in the slim list at the default card size
    // sits on one row when every card fits there at 104px or more. Its grid
    // asks 150px a card, so four shades in a 460px column fell to two a row,
    // each card 225px with its photo filling it: four giant cards. Comfortable
    // and Large keep their own sizes, and a pool that does not fit on one row
    // keeps the stylesheet's grid, as do phones.
    function bbChooserOneRow( form ) {
        if ( ! form || 'compact' !== form.dataset.layout || form.dataset.bbOneRow ) { return; }
        form.dataset.bbOneRow = '1';
        var fit = function ( grid ) {
            if ( grid.closest( '.bb-cards-comfortable, .bb-cards-large, .bb-many' ) ) { return; }
            var cards = Array.prototype.filter.call( grid.children, function ( c ) {
                return c.classList.contains( 'bb-candidate' ) && ! c.hidden && 'none' !== window.getComputedStyle( c ).display;
            } );
            var n = cards.length;
            var gap = parseFloat( window.getComputedStyle( grid ).columnGap ) || 10;
            // Only a pool that would wrap is pulled onto one row, by narrowing
            // its cards: a pool that already fits keeps the grid's own card
            // size (two choices stretched across the row made 483px cards).
            var had = grid.style.gridTemplateColumns;
            grid.style.gridTemplateColumns = '';
            var cols = window.getComputedStyle( grid ).gridTemplateColumns.split( ' ' ).filter( Boolean ).length || 1;
            grid.style.gridTemplateColumns = had;
            var want = n > cols && ( grid.clientWidth - gap * ( n - 1 ) ) / n >= 104 ? 'repeat(' + n + ', minmax(0, 1fr))' : '';
            if ( grid.style.gridTemplateColumns !== want ) { grid.style.gridTemplateColumns = want; }
        };
        var watch = function ( grid ) {
            if ( grid.dataset.bbOneRowWatch ) { return; }
            grid.dataset.bbOneRowWatch = '1';
            fit( grid );
            if ( window.MutationObserver ) { new MutationObserver( function () { fit( grid ); } ).observe( grid, { childList: true } ); }
            if ( window.ResizeObserver ) { new ResizeObserver( function () { fit( grid ); } ).observe( grid ); }
        };
        form.querySelectorAll( '.bb-chooser-grid' ).forEach( watch );
        if ( window.MutationObserver ) {
            new MutationObserver( function ( list ) {
                for ( var i = 0; i < list.length; i++ ) {
                    for ( var j = 0; j < list[ i ].addedNodes.length; j++ ) {
                        var n = list[ i ].addedNodes[ j ];
                        if ( 1 !== n.nodeType ) { continue; }
                        if ( n.matches && n.matches( '.bb-chooser-grid' ) ) { watch( n ); }
                        else if ( n.querySelectorAll ) { n.querySelectorAll( '.bb-chooser-grid' ).forEach( watch ); }
                    }
                }
            } ).observe( form, { childList: true, subtree: true } );
        }
    }

    // An option that cannot reach anything in stock, given the other picks
    // (Red L sold out: with Red chosen, L; or a colour and size the shop never
    // made), is struck through before it is pressed, as the mockup's sold-out
    // size, not after as "This combination is currently unavailable". A screen
    // reader hears it; a press does nothing. Every layout: it began in the slim
    // list, and the list and grid let a shopper press their way into a
    // combination that does not exist.
    function bbPaintUnreachable( form ) {
        if ( ! form || form.dataset.bbUnreachable ) { return; }
        form.dataset.bbUnreachable = '1';
        var soldWord = ( cfg.i18n && cfg.i18n.outOfStock ) || 'Out of stock';
        var paintSoldOut = function () {
            form.querySelectorAll( '.bundle-item-units' ).forEach( function ( box ) {
                var vars;
                try { vars = JSON.parse( box.dataset.variations || '[]' ); } catch ( e ) { return; }
                if ( ! vars.length ) { return; }
                box.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
                    var cur = {};
                    unit.querySelectorAll( 'select.bundle-attr-select' ).forEach( function ( sel ) { cur[ sel.dataset.attribute ] = sel.value; } );
                    unit.querySelectorAll( '.bb-chips[data-for-select]' ).forEach( function ( chips ) {
                        var attr = chips.dataset.forSelect;
                        chips.querySelectorAll( '.bb-chip[data-value]' ).forEach( function ( chip ) {
                            var test = Object.assign( {}, cur ); test[ attr ] = chip.dataset.value;
                            var can = vars.some( function ( v ) {
                                if ( false === v.is_in_stock ) { return false; }
                                return Object.keys( v.attributes || {} ).every( function ( k ) {
                                    var want = test[ k ];
                                    return ! want || '' === v.attributes[ k ] || v.attributes[ k ] === want;
                                } );
                            } );
                            var out = ! can && ! chip.classList.contains( 'is-selected' );
                            if ( out === chip.classList.contains( 'is-unavailable' ) ) { return; }
                            chip.classList.toggle( 'is-unavailable', out );
                            var name = chip.dataset.label || chip.textContent.trim();
                            if ( out ) { chip.setAttribute( 'aria-disabled', 'true' ); chip.setAttribute( 'aria-label', name + ', ' + soldWord ); chip.title = soldWord; }
                            else { chip.removeAttribute( 'aria-disabled' ); chip.setAttribute( 'aria-label', name ); chip.removeAttribute( 'title' ); }
                        } );
                    } );
                } );
            } );
        };
        form.addEventListener( 'click', function ( e ) {
            var c = e.target.closest && e.target.closest( '.bb-chip.is-unavailable' );
            if ( c ) { e.preventDefault(); e.stopPropagation(); }
        }, true );
        form.addEventListener( 'change', function () { window.requestAnimationFrame( paintSoldOut ); } );
        paintSoldOut();
        if ( window.MutationObserver ) {
            new MutationObserver( function () { window.requestAnimationFrame( paintSoldOut ); } ).observe( form.querySelector( '.bundle-items' ) || form, { subtree: true, attributes: true, attributeFilter: [ 'aria-pressed' ] } );
        }
    }

    function bbSlimTouches( form ) {
        if ( ! bbSaysWhatItWaitsFor( form ) || ! window.MutationObserver ) { return; }
        var total = form.querySelector( '.bundle-total-amount' );
        var btn   = form.querySelector( '.bundle-add-to-cart' );
        if ( total && btn ) {
            var paintPrice = function () {
                if ( '1' === btn.dataset.bbAsking || form.bbAdding ) { return; } // "Adding…" stands alone
                var txt  = total.textContent.replace( /\s+/g, ' ' ).trim();
                var span = btn.querySelector( '.bb-btn-price' );
                if ( ! txt ) { if ( span ) { span.parentNode.removeChild( span ); } return; }
                if ( ! span ) { span = document.createElement( 'span' ); span.className = 'bb-btn-price'; bbWordsHost( btn ).appendChild( span ); }
                var lead = window.bundleBossPriceLead ? window.bundleBossPriceLead( span.parentNode ) : ' · ';
                if ( span.textContent !== lead + txt ) { span.textContent = lead + txt; }
                // On the words' line, or not at all (js/money.js).
                if ( window.bundleBossKeepOneLine ) {
                    window.bundleBossKeepOneLine( btn, function () { return btn.querySelectorAll( '.bb-btn-price' ); } );
                }
            };
            new MutationObserver( paintPrice ).observe( total, { childList: true, subtree: true, characterData: true } );
            new MutationObserver( paintPrice ).observe( btn, { childList: true } );
            paintPrice();
        }
        var paintPicked = function () {
            form.querySelectorAll( '.bb-attr-group' ).forEach( function ( g ) {
                var label = g.querySelector( ':scope > .bb-attr-name' );
                if ( ! label ) { return; }
                // A finished choice turns its label dark (the mockup's done state).
                // A colour is named there too ("Navy"), since a swatch shows no
                // words; a size button already says its own, and gets a tick.
                var chip = g.querySelector( '.bb-chip.is-selected' );
                var sel  = g.querySelector( 'select.bundle-attr-select' );
                label.classList.toggle( 'bb-done', !! chip || !! ( sel && sel.value ) );
                var pick = chip && chip.classList.contains( 'bb-chip--swatch' ) ? ( chip.dataset.label || chip.getAttribute( 'aria-label' ) || '' ) : '';
                if ( pick ) { label.dataset.bbChosen = pick; } else { delete label.dataset.bbChosen; }
            } );
        };
        new MutationObserver( paintPicked ).observe( form.querySelector( '.bundle-items' ) || form, { subtree: true, attributes: true, attributeFilter: [ 'class' ] } );
        // The theme's own button colour, for the switches and the chosen marks:
        // a theme paints its button, and nothing else on the page says which.
        // Read only while the button is at rest: disabled or busy, a theme greys it.
        var readBtn = function () {
            if ( ! btn || btn.disabled || 'true' === btn.getAttribute( 'aria-busy' ) || btn.classList.contains( 'bb-add-waiting' ) ) { return; }
            var bbBg = window.getComputedStyle( btn ).backgroundColor;
            if ( bbBg && 'rgba(0, 0, 0, 0)' !== bbBg && 'transparent' !== bbBg ) { form.style.setProperty( '--bb-slim-btn', bbBg ); }
        };
        readBtn();
        if ( btn ) { new MutationObserver( readBtn ).observe( btn, { attributes: true, attributeFilter: [ 'disabled', 'class', 'aria-busy' ] } ); }
        // A stepper's end that can go no further fades, as − at the minimum.
        var paintEnds = function () {
            form.querySelectorAll( '.bb-stepper, .bb-qty-stepper, .bb-box-stepper' ).forEach( function ( st ) {
                var inp = st.querySelector( 'input' );
                if ( ! inp ) { return; }
                var v = parseFloat( inp.value ) || 0, lo = parseFloat( inp.min ), hi = parseFloat( inp.max );
                // A box card's − ends at none of it (its + is the box's own business: it locks when the box is full).
                if ( st.classList.contains( 'bb-box-stepper' ) && isNaN( lo ) ) { lo = 0; }
                var minus = st.querySelector( '.bb-qty-minus, .bb-qty-dec, .bb-box-dec' ), plus = st.querySelector( '.bb-qty-plus, .bb-qty-inc' );
                if ( minus ) { minus.classList.toggle( 'is-end', ! isNaN( lo ) && v <= lo ); }
                if ( plus ) { plus.classList.toggle( 'is-end', ! isNaN( hi ) && hi > 0 && v >= hi ); }
            } );
        };
        form.addEventListener( 'input', paintEnds );
        form.addEventListener( 'change', paintEnds );
        form.addEventListener( 'click', function () { setTimeout( paintEnds, 0 ); } );
        paintEnds();
        // An optional item's tick box sits beside its price (bundle.css); the row's
        // name, photo, line and price tick it too, as a delivery app's extras do.
        // Its own controls (a stepper, a choice card, Change, a link) keep their clicks.
        form.addEventListener( 'click', function ( e ) {
            var t = e.target;
            var row = t.closest && t.closest( '.bundle-layout-compact > .bundle-item-optional' );
            if ( ! row || t.closest( 'input, button, a, label, select, textarea, .bb-qty-row, .bb-chooser-grid, .bb-attr-group, .bb-chooser-change' ) ) { return; }
            if ( ! t.closest( '.bb-item-name, .bundle-item-image, .bb-item-desc, .bb-simple-price, .bb-chosen-name, .bb-chosen-price, .bb-chosen-thumb' ) ) { return; }
            var box = row.querySelector( 'input.bundle-item-include-toggle' );
            if ( box && ! box.disabled ) { box.click(); }
        } );
        // A box with no sizes is one row like every other: its name, what to
        // choose under it ("Choose 2 to 12"), and the count where a price sits.
        // Its own heading said the same again on the next line ("Choose six
        // jars" / "Choose 6  0 / 6"); it stays for a screen reader, out of sight.
        // A box with sizes keeps its heading: it turns into the size picked.
        form.querySelectorAll( '.bundle-layout-compact > .bundle-item' ).forEach( function ( it ) {
            var bx = it.querySelector( '.bb-box' ), name = it.querySelector( '.bb-card-header .bb-item-name' );
            var instr = bx && bx.querySelector( '.bb-box-instruction' );
            if ( ! instr || ! name || '1' === bx.dataset.hasSizes || ! bx.querySelector( '.bb-box-meter' ) ) { return; }
            var say = document.createElement( 'div' );
            say.className = 'bb-item-meta bb-box-say';
            say.setAttribute( 'aria-hidden', 'true' );
            say.textContent = instr.textContent.trim();
            name.insertAdjacentElement( 'afterend', say );
            it.classList.add( 'bb-box-one-head' );
        } );
        // Options that would wrap past two lines beside their label (long
        // names: "Citrus Garden", "Golden Hour"…) take the full width under it
        // instead. Measured from the options' own widths, which stacking does
        // not change, so the choice cannot flip back and forth.
        var paintStack = function () {
            form.querySelectorAll( '.bundle-layout-compact .bb-attr-group' ).forEach( function ( g ) {
                var chips = g.querySelector( '.bb-chips' ), label = g.querySelector( ':scope > .bb-attr-name' );
                if ( ! chips || ! label ) { return; }
                var kids = chips.querySelectorAll( '.bb-chip' );
                if ( ! kids.length ) { return; }
                var gapPx = parseFloat( window.getComputedStyle( chips ).columnGap ) || 8, sum = 0, h = 0;
                kids.forEach( function ( c ) { var r = c.getBoundingClientRect(); sum += r.width + gapPx; h = Math.max( h, r.height ); } );
                var cs = window.getComputedStyle( g );
                var labelCol = g.classList.contains( 'bb-stack' ) ? parseFloat( cs.fontSize ) * 6.5 : label.getBoundingClientRect().width;
                var avail = g.getBoundingClientRect().width - labelCol - ( parseFloat( cs.columnGap ) || 10 );
                g.dataset.bbWide = avail > 0 && sum > avail * 2 ? '1' : '';
            } );
            // One item reads one way: if any of its groups needs the width, all stack.
            form.querySelectorAll( '.bundle-layout-compact > .bundle-item' ).forEach( function ( it ) {
                var gs = it.querySelectorAll( '.bb-attr-group' );
                var any = Array.prototype.some.call( gs, function ( g ) { return '1' === g.dataset.bbWide; } );
                gs.forEach( function ( g ) { g.classList.toggle( 'bb-stack', any ); } );
            } );
        };
        paintStack();
        if ( window.ResizeObserver ) { new ResizeObserver( function () { window.requestAnimationFrame( paintStack ); } ).observe( form ); }
        // A row's header is not a button here (no accordion): it leaves the
        // tab order and stops announcing itself as one.
        form.querySelectorAll( '.bundle-items > .bundle-item > .bb-card-header' ).forEach( function ( h ) {
            h.removeAttribute( 'role' ); h.removeAttribute( 'tabindex' ); h.removeAttribute( 'aria-expanded' ); h.removeAttribute( 'aria-controls' );
        } );
        // A quantity range says its limits beside the stepper they govern.
        form.querySelectorAll( '.bundle-layout-compact > .bundle-item' ).forEach( function ( it ) {
            var row = it.querySelector( '.bundle-simple-item' ) && it.querySelector( '.bb-qty-row' );
            var meta = it.querySelector( '.bb-item-meta' );
            if ( row && meta && ! row.querySelector( '.bb-qty-hint' ) && meta.textContent.trim() ) {
                meta.classList.add( 'bb-qty-hint' );
                row.appendChild( meta );
            }
        } );
        // Bundle tiers sit with the quantity they answer to, and the one that
        // applies is marked as How many? changes. A lone discount pill steps
        // aside in CSS: You save already says it in money.
        var tiers = form.querySelector( '.bb-tiers' );
        var qtyEl = form.querySelector( '.bb-bundle-qty' );
        if ( tiers && qtyEl && tiers.querySelectorAll( '.bb-tier-pill' ).length > 1 ) {
            qtyEl.parentNode.insertBefore( tiers, qtyEl );
            var qtyIn = qtyEl.querySelector( '.bb-qty-input' );
            var paintTier = function () {
                var q = Math.max( 1, parseInt( qtyIn && qtyIn.value, 10 ) || 1 ), on = null;
                tiers.querySelectorAll( '.bb-tier-pill' ).forEach( function ( p ) { if ( q >= ( parseInt( p.dataset.min, 10 ) || 1 ) ) { on = p; } } );
                tiers.querySelectorAll( '.bb-tier-pill' ).forEach( function ( p ) { p.classList.toggle( 'is-on', p === on ); } );
            };
            if ( qtyIn ) {
                qtyIn.addEventListener( 'input', paintTier );
                qtyIn.addEventListener( 'change', paintTier );
            }
            qtyEl.addEventListener( 'click', function () { setTimeout( paintTier, 0 ); } );
            paintTier();
        }
        form.addEventListener( 'change', paintPicked );
        paintPicked();
    }

    /** The two 6.9.0 layouts name what Add waits for instead of greying it. */
    function bbSaysWhatItWaitsFor( form ) {
        return !! form && ( 'compact' === form.dataset.layout || 'side' === form.dataset.layout );
    }

    /** A shop sentence from the localized set, its %s / %1$s filled. */
    function bbWhyText( key, fallback, args ) {
        return bbFmt( ( cfg.i18n && cfg.i18n[ key ] ) || fallback, args || [] );
    }

    /** What a choice is called on the page: its group's name, its column's, or its own key. */
    function bbAttrLabel( sel ) {
        var grp  = sel.closest( '.bb-attr-group' );
        var name = grp ? grp.querySelector( '.bb-attr-name' ) : null;
        if ( name && name.textContent.trim() ) { return name.textContent.trim(); }
        var cell = sel.closest( 'td[data-label]' );
        if ( cell && cell.dataset.label ) { return cell.dataset.label; }
        return String( sel.dataset.attribute || '' ).replace( /^attribute_(pa_)?/, '' );
    }

    /**
     * "Choose your colour": the choice's own name as a word in the sentence.
     * It goes lower case unless the language keeps nouns as written; a word
     * in capitals (UK, XL) keeps them. "your" needs no a/an guess.
     */
    function bbChooseText( name ) {
        name = String( name || '' ).trim();
        var keep = 'keep' === ( cfg.i18n && cfg.i18n.whyChooseCase );
        var word = keep ? name : name.split( /\s+/ ).map( function ( w ) {
            return /[A-Z][^a-z]*[A-Z]/.test( w ) && w === w.toUpperCase() ? w : w.toLowerCase();
        } ).join( ' ' );
        return bbWhyText( 'whyChooseYour', 'Choose your %s', [ word ] );
    }

    /**
     * Every choice still to make in one item, in page order: { group, unit,
     * sel, chips, name, focus }. A row hidden by its quantity, or kept in step
     * with the first by "all the same", is not a choice of its own.
     */
    function bbItemGaps( itemEl ) {
        var gaps = [];
        itemEl.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
            if ( unit.style.display === 'none' || unit.classList.contains( 'bb-unit-synced' ) ) { return; }
            unit.querySelectorAll( '.bundle-attr-select' ).forEach( function ( s ) {
                if ( s.value ) { return; }
                var chips = unit.querySelector( '.bb-chips[data-for-select="' + s.dataset.attribute + '"]' );
                gaps.push( {
                    group: s.closest( '.bb-attr-group, td.bb-cell-attr' ) || s.parentElement,
                    unit:  unit,
                    sel:   s,
                    chips: chips,
                    name:  bbAttrLabel( s ),
                    focus: ( chips && chips.querySelector( '.bb-chip:not([disabled])' ) ) || s,
                } );
            } );
        } );
        return gaps;
    }

    /**
     * What one item still owes: { at, text, focus } for its first gap, null
     * when it owes nothing. The rule is the gate's own: a module that counts
     * the item (a box, a quantity grid, a Pick many) answers through
     * bundleBossItemProviders and says where and how many through
     * bundleBossItemWhy; a pick-one slot owes a pick; a row owes each shown
     * item its choices and a combination that is sold.
     */
    function bbItemOwed( form, itemEl ) {
        if ( itemEl.classList.contains( 'bundle-item-excluded' ) ) { return null; }
        // A product no customer can buy (#201): its own line already says so.
        var bbNone = itemEl.querySelector( '.bb-item-none' );
        if ( bbNone ) { return { at: bbNone, text: '' }; }
        var noun  = bbNoun( form, false );
        var owned = bbOwnedVerdict( itemEl );
        if ( true === owned ) { return null; }
        if ( false === owned ) {
            var told = null;
            ( window.bundleBossItemWhy || [] ).some( function ( fn ) { told = fn( itemEl ); return !! told; } );
            told = told || {};
            var at = told.at || itemEl;
            if ( told.more > 0 ) { return { at: at, text: bbWhyText( 1 === told.more ? 'whyMoreOne' : 'whyMoreMany', '%s still to choose', [ told.more ] ) }; }
            if ( told.over > 0 ) { return { at: at, text: bbWhyText( 'whyOver', '%s too many', [ told.over ] ) }; }
            // text '' is a module saying the spot already says so itself.
            return { at: at, text: ( 'string' === typeof told.text ) ? told.text : bbWhyText( 'whyFinish', 'Finish this item to add your %s.', [ noun ] ) };
        }
        var chosen = itemEl.querySelector( '.bundle-choice-chosen-id' );
        if ( itemEl.dataset.choice === '1' && chosen && ! chosen.value ) {
            return { at: itemEl.querySelector( '.bb-chooser' ) || itemEl, text: bbWhyText( 'whyChoose', 'Choose one to add your %s.', [ noun ] ) };
        }
        // A choice still to make is marked on its own group (bbMarkGap).
        var gaps = bbItemGaps( itemEl );
        if ( gaps.length ) { return { at: gaps[ 0 ].group, gap: gaps[ 0 ], focus: gaps[ 0 ].focus, text: '' }; }
        // Every choice made, and no product sold in that combination: one
        // line under the row's own label ("Item 2"), or above a table.
        var gap = null;
        Array.prototype.some.call( itemEl.querySelectorAll( '.bundle-item-unit' ), function ( unit ) {
            if ( unit.style.display === 'none' || unit.classList.contains( 'bb-unit-synced' ) ) { return false; }
            var vid = unit.querySelector( '.bundle-variation-id' );
            if ( ! vid || vid.value ) { return false; }
            gap = { at: unit, focus: unit.querySelector( '.bb-chip:not([disabled]), .bundle-attr-select.bb-dropdown' ), text: cfg.i18n.unavailable || 'This combination is currently unavailable' };
            return true;
        } );
        return gap;
    }

    /** The first thing in page order that keeps Add waiting: { kind, item, at, text, focus }. */
    function bbFirstOwed( form ) {
        var found = null;
        Array.prototype.some.call( form.querySelectorAll( '.bundle-item' ), function ( itemEl ) {
            var o = bbItemOwed( form, itemEl );
            if ( o ) { o.kind = 'item'; o.item = itemEl; found = o; }
            return !! o;
        } );
        if ( found ) { return found; }
        // A question still owed (or a section of them) says so itself once the
        // items are done; the press goes to it.
        var ask = Array.prototype.filter.call( form.querySelectorAll( '.bb-ask.is-needed, .bb-ask-secband' ), function ( el ) {
            return ! el.hidden && ! el.parentElement.closest( '[hidden]' );
        } )[ 0 ];
        if ( ask ) { return { kind: 'ask', item: ask.closest( '.bundle-item' ), at: ask, text: '' }; }
        var stock = form.bbWaitStock ? form.querySelector( '.bundle-stock-notice' ) : null;
        if ( stock ) { return { kind: 'stock', item: null, at: stock, text: '' }; }
        // Nothing in it yet: an optional item left out, or a row of picks with none.
        var off = form.bbWaitEmpty ? ( form.querySelector( '.bundle-item.bundle-item-excluded' ) || form.querySelector( '.bundle-item' ) ) : null;
        if ( off ) {
            // A left-out item's body is dimmed: the line goes under its header,
            // beside the switch that puts it back in.
            var left = off.classList.contains( 'bundle-item-excluded' );
            return {
                kind:   'empty',
                item:   off,
                at:     left ? ( off.querySelector( '.bb-card-header' ) || off ) : ( off.querySelector( '.bb-chooser' ) || off ),
                before: left ? off.querySelector( '.bb-card-body' ) : null,
                focus:  left ? off.querySelector( '.bundle-item-include-toggle' ) : null,
                text:   bbWhyText( 'whyEmpty', 'Add at least one item to your %s.', [ bbNoun( form, false ) ] ),
            };
        }
        // Whatever else holds an item back, the item is named, never nothing.
        var open = form.querySelector( '.bundle-item:not(.bundle-item--done):not(.bundle-item-excluded)' );
        if ( open ) { return { kind: 'item', item: open, at: open, text: bbWhyText( 'whyFinish', 'Finish this item to add your %s.', [ bbNoun( form, false ) ] ) }; }
        return null;
    }

    // Each message has its own id, for the aria-describedby that ties it to
    // the options it is about.
    var bbWhySeq  = 0;
    var BB_WHY_ICON = '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false"><circle cx="8" cy="8" r="7" fill="none" stroke="currentColor" stroke-width="1.6"/><rect x="7.2" y="4" width="1.6" height="5.2" rx=".8" fill="currentColor"/><circle cx="8" cy="11.6" r="1" fill="currentColor"/></svg>';

    /** The red words with their icon first: a span in a choice's label line, or a line of its own. */
    function bbWhyMsg( tag, text ) {
        var msg = document.createElement( tag );
        msg.className = 'bb-invalid-msg';
        msg.id = 'bb-why-' + ( ++bbWhySeq );
        msg.innerHTML = BB_WHY_ICON;
        msg.appendChild( document.createTextNode( text ) );
        return msg;
    }

    /** Add or take one id in an element's aria-describedby, keeping any others. */
    function bbDescribedBy( el, id, on ) {
        var ids = ( el.getAttribute( 'aria-describedby' ) || '' ).split( /\s+/ ).filter( function ( t ) { return t && t !== id; } );
        if ( on ) { ids.push( id ); }
        if ( ids.length ) { el.setAttribute( 'aria-describedby', ids.join( ' ' ) ); } else { el.removeAttribute( 'aria-describedby' ); }
    }

    /** One choice still to make: its name red, "Choose your size" after it, a ring round its options. */
    function bbMarkGap( g ) {
        var msg   = bbWhyMsg( 'span', bbChooseText( g.name ) );
        var label = g.group.querySelector( ':scope > .bb-attr-name' );
        if ( label && 'none' !== getComputedStyle( label ).display ) {
            g.group.insertBefore( msg, label.nextSibling );
        } else {
            // A table cell: the column's heading names it; the words go under the dropdown.
            g.group.appendChild( msg );
        }
        g.group.classList.add( 'bb-invalid' );
        // The options answer for the choice: a row of chips is one named
        // group, and every chip in it carries the words.
        var ctl = g.chips || g.sel;
        if ( g.chips && ! g.chips.hasAttribute( 'role' ) ) {
            g.chips.setAttribute( 'role', 'group' );
            g.chips.setAttribute( 'aria-label', g.name );
            g.addedRole = true;
        }
        ctl.setAttribute( 'aria-invalid', 'true' );
        bbDescribedBy( ctl, msg.id, true );
        if ( g.chips ) { g.chips.querySelectorAll( '.bb-chip' ).forEach( function ( c ) { bbDescribedBy( c, msg.id, true ); } ); }
        g.msg = msg;
        g.ctl = ctl;
    }

    function bbUnmarkGap( g ) {
        if ( g.msg.parentNode ) { g.msg.parentNode.removeChild( g.msg ); }
        g.group.classList.remove( 'bb-invalid' );
        g.ctl.removeAttribute( 'aria-invalid' );
        bbDescribedBy( g.ctl, g.msg.id, false );
        if ( g.chips ) { g.chips.querySelectorAll( '.bb-chip' ).forEach( function ( c ) { bbDescribedBy( c, g.msg.id, false ); } ); }
        if ( g.addedRole ) { g.chips.removeAttribute( 'role' ); g.chips.removeAttribute( 'aria-label' ); }
    }

    /** An item with a mark in it carries bb-owed, which its step's pill reads. */
    function bbSyncOwed( form ) {
        form.querySelectorAll( '.bundle-item' ).forEach( function ( item ) {
            item.classList.toggle( 'bb-owed', item.classList.contains( 'bb-owed-at' ) || !! item.querySelector( '.bb-invalid, .bb-why, .bb-owed-at' ) );
        } );
    }

    function bbClearLine( form ) {
        form.querySelectorAll( '.bb-why' ).forEach( function ( n ) { n.parentNode.removeChild( n ); } );
        form.querySelectorAll( '.bb-owed-at' ).forEach( function ( n ) { n.classList.remove( 'bb-owed-at' ); } );
    }

    function bbClearWhy( form ) {
        if ( form.bbWhy ) { form.bbWhy.gaps.forEach( bbUnmarkGap ); }
        bbClearLine( form );
        form.querySelectorAll( '.bb-owed' ).forEach( function ( n ) { n.classList.remove( 'bb-owed' ); } );
        form.bbWhy = null;
        // Nothing left to say: a reader going back over the page meets no stale count.
        var live = form.querySelector( '.bb-why-live' );
        if ( live ) { live.textContent = ''; }
    }

    /** What holds Add that is not a choice of its own: one red line where it reads with what it is about. Returns the line. */
    function bbPaintLine( form, o ) {
        bbClearLine( form );
        o.at.classList.add( 'bb-owed-at' );
        if ( ! o.text ) { return null; }
        var note = bbWhyMsg( 'p', o.text );
        note.classList.add( 'bb-why' );
        if ( o.before ) {
            note.classList.add( 'bb-why-head' );
            o.before.parentNode.insertBefore( note, o.before );
        } else if ( 'TR' === o.at.tagName ) {
            // A table row cannot hold a sentence: it goes above the table.
            var wrap = o.at.closest( '.bb-units-table-wrap' ) || o.at.closest( 'table' );
            wrap.parentNode.insertBefore( note, wrap );
        } else if ( o.at.classList.contains( 'bundle-item-unit' ) ) {
            var label = o.at.querySelector( '.bb-unit-label' );
            o.at.insertBefore( note, label ? label.nextSibling : o.at.firstChild );
        } else if ( o.at === o.item ) {
            var body = o.item.querySelector( '.bb-controls' ) || o.item;
            body.insertBefore( note, body.firstChild );
        } else {
            // A chooser, a box or a grid lays out its own children: the line
            // sits just above it instead.
            o.at.parentNode.insertBefore( note, o.at );
        }
        return note;
    }

    /** A step, a folded card or a closed details hiding el is opened first. */
    function bbRevealFor( form, el ) {
        var item = el.closest( '.bundle-item' );
        if ( item && item.classList.contains( 'bundle-item--collapsed' ) ) { expandItem( item ); }
        ( window.bundleBossRevealers || [] ).forEach( function ( fn ) { fn( form, el ); } );
        for ( var d = el.parentElement; d && d !== form; d = d.parentElement ) {
            if ( 'DETAILS' === d.tagName && ! d.open ) { d.open = true; }
        }
    }

    /** The first control a shopper can use inside el. */
    function bbFirstControl( el ) {
        var all = el.querySelectorAll( 'button:not([disabled]), select:not([disabled]), input:not([type="hidden"]):not([disabled]), textarea:not([disabled])' );
        for ( var i = 0; i < all.length; i++ ) {
            if ( all[ i ].getClientRects().length ) { return all[ i ]; }
        }
        return null;
    }

    /** How much of the window's top and bottom is covered where el will sit: a pinned header, a card's own sticky header, a bottom bar. */
    function bbCovered( el ) {
        var h = window.innerHeight, top = 0, bottom = 0;
        var pos = function ( n ) { return getComputedStyle( n ).position; };
        // Bars fixed to the window's edges.
        if ( document.elementsFromPoint ) {
            [ 2, h - 2 ].forEach( function ( y ) {
                document.elementsFromPoint( window.innerWidth / 2, y ).forEach( function ( n ) {
                    if ( 'fixed' !== pos( n ) || n.contains( el ) ) { return; }
                    var r = n.getBoundingClientRect();
                    if ( y < h / 2 && r.top <= 2 ) { top = Math.max( top, r.bottom ); }
                    if ( y > h / 2 && r.bottom >= h - 2 ) { bottom = Math.max( bottom, h - r.top ); }
                } );
            } );
        }
        // Headers that stick on the way past, above el: its card's, a theme's.
        for ( var a = el.parentElement; a && a !== document.documentElement; a = a.parentElement ) {
            for ( var c = a.firstElementChild; c && ! c.contains( el ); c = c.nextElementSibling ) {
                if ( 'sticky' !== pos( c ) ) { continue; }
                var t = parseFloat( getComputedStyle( c ).top );
                if ( ! isNaN( t ) ) { top = Math.max( top, t + c.offsetHeight ); }
            }
        }
        return { top: Math.min( top, h / 2 ), bottom: Math.min( bottom, h / 3 ) };
    }

    /** The nearest box that scrolls on its own (a quick view), or null for the page. */
    function bbScrollBox( el ) {
        for ( var a = el.parentElement; a && a !== document.body && a !== document.documentElement; a = a.parentElement ) {
            var oy = getComputedStyle( a ).overflowY;
            if ( ( 'auto' === oy || 'scroll' === oy ) && a.scrollHeight > a.clientHeight + 1 ) { return a; }
        }
        return null;
    }

    /** Bring el into view, clear of whatever is pinned over the window's top and bottom. */
    function bbScrollTo( el ) {
        var calm = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
        var how  = calm ? 'auto' : 'smooth';
        if ( bbScrollBox( el ) ) { el.scrollIntoView( { block: 'center', behavior: how } ); return; }
        var c    = bbCovered( el );
        var r    = el.getBoundingClientRect();
        var room = window.innerHeight - c.top - c.bottom;
        var pad  = 16;
        // In the middle of the free band when it fits; when it does not, its
        // top just under the header, so its words are never off screen.
        var dy = ( r.height + 2 * pad <= room ) ? r.top - c.top - ( room - r.height ) / 2 : r.top - c.top - pad;
        window.scrollTo( { top: Math.max( 0, window.pageYOffset + dy ), behavior: how } );
    }

    /** What the live region says for one press: how many are left, and where the first one is. */
    function bbWhySays( form, o, count ) {
        var item = o.item || ( o.at.closest ? o.at.closest( '.bundle-item' ) : null );
        var nm   = item ? item.querySelector( '.bb-item-name' ) : null;
        var name = nm ? nm.textContent.replace( /\s+/g, ' ' ).trim() : '';
        var unit = o.gap ? o.gap.unit : o.at.closest( '.bundle-item-unit' );
        var row  = '';
        if ( unit && item ) {
            var rows = Array.prototype.filter.call( item.querySelectorAll( '.bundle-item-unit' ), function ( u ) {
                return 'none' !== u.style.display && ! u.classList.contains( 'bb-unit-synced' );
            } );
            if ( rows.length > 1 ) {
                var lab = unit.querySelector( '.bb-unit-label' );
                row = lab ? lab.textContent.trim() : String( cfg.i18n.whyItem || 'Item %d' ).replace( '%d', ( parseInt( unit.dataset.unit, 10 ) || 0 ) + 1 );
            }
        }
        var says = o.gap ? bbChooseText( o.gap.name ) : o.text;
        if ( ! says && 'ask' === o.kind ) {
            says = Array.prototype.map.call( o.at.querySelectorAll( '.bb-ask-h, .bb-ask-title, .bb-ask-need' ), function ( n ) {
                return n.textContent.replace( /\s+/g, ' ' ).trim();
            } ).filter( Boolean ).join( ': ' );
        }
        if ( ! says ) {
            says = 'stock' === o.kind
                ? o.at.textContent.replace( /\s+/g, ' ' ).trim()
                : bbWhyText( 'whyFinish', 'Finish this item to add your %s.', [ bbNoun( form, false ) ] );
        }
        var where = name && row ? bbWhyText( 'whyAtUnit', '%1$s, %2$s', [ name, row ] ) : ( name || row );
        var said  = where ? bbWhyText( 'whyAt', '%1$s: %2$s.', [ where, says.replace( /[.!]$/, '' ) ] ) : says;
        if ( o.gap && count ) {
            said = bbWhyText( 1 === count ? 'whyCountOne' : 'whyCountMany', '%s choices still needed.', [ count ] ) + ' ' + said;
        }
        return said;
    }

    /**
     * Every choice still to make, by name, in page order: "Size, frame,
     * photo". One list for everything that holds the add: a size or colour
     * not picked, a slot with nothing chosen, a box or grid not full (by its
     * item's name), a question owed, a required field left empty (a photo
     * field says "photo"). It used to name one thing at a time, so the line
     * a shopper read named the photo and not the size still unpicked above
     * it (a real gift shop, 9 Nov 2026). A name met twice (two T-shirts both
     * needing a size) is said once.
     */
    function bbStillNames( form ) {
        var found = [];
        var add = function ( node, name ) {
            name = String( name || '' ).replace( /\s+/g, ' ' ).trim();
            if ( node && name ) { found.push( { node: node, name: name } ); }
        };
        var itemName = function ( itemEl ) {
            var nm = itemEl.querySelector( '.bb-item-name' );
            return nm ? nm.textContent : '';
        };
        form.querySelectorAll( '.bundle-item' ).forEach( function ( itemEl ) {
            if ( itemEl.classList.contains( 'bundle-item-excluded' ) ) { return; }
            var owned = bbOwnedVerdict( itemEl );
            if ( true === owned ) { return; }
            if ( false === owned ) { add( itemEl, itemName( itemEl ) ); return; }
            var chosen = itemEl.querySelector( '.bundle-choice-chosen-id' );
            if ( itemEl.dataset.choice === '1' && chosen && ! chosen.value ) { add( itemEl, itemName( itemEl ) ); return; }
            bbItemGaps( itemEl ).forEach( function ( g ) { add( g.group, g.name ); } );
        } );
        form.querySelectorAll( '.bb-ask.is-needed' ).forEach( function ( ask ) {
            if ( ask.hidden || ask.parentElement.closest( '[hidden]' ) ) { return; }
            var h = ask.querySelector( '.bb-ask-h, .bb-ask-title' );
            add( ask, h ? h.textContent : '' );
        } );
        bbEmptyFields( form ).forEach( function ( f ) {
            add( f.field, '1' === f.el.dataset.bbPhoto
                ? ( ( cfg.i18n && cfg.i18n.stillPhoto ) || 'photo' )
                : bbFieldName( f.field ) );
        } );
        found.sort( function ( a, b ) {
            if ( a.node === b.node ) { return 0; }
            return ( a.node.compareDocumentPosition( b.node ) & 4 ) ? -1 : 1; // 4: b follows a
        } );
        var keep = 'keep' === ( cfg.i18n && cfg.i18n.whyChooseCase );
        var seen = {};
        var out  = [];
        found.forEach( function ( f ) {
            var word = keep ? f.name : f.name.split( /\s+/ ).map( function ( w ) {
                return /[A-Z][^a-z]*[A-Z]/.test( w ) && w === w.toUpperCase() ? w : w.toLowerCase();
            } ).join( ' ' );
            if ( seen[ word.toLowerCase() ] ) { return; }
            seen[ word.toLowerCase() ] = true;
            out.push( word );
        } );
        if ( out.length ) { out[ 0 ] = out[ 0 ].charAt( 0 ).toUpperCase() + out[ 0 ].slice( 1 ); }
        return out;
    }

    /**
     * "Still to choose: Size, frame, photo", or '' when nothing is left. The
     * names are joined a pair at a time in the shop's own words (stillJoin),
     * not with an English comma.
     */
    function bbStillText( form ) {
        var names = bbStillNames( form );
        if ( ! names.length ) { return ''; }
        var list = names.reduce( function ( so, next ) {
            return bbWhyText( 'stillJoin', '%1$s, %2$s', [ so, next ] );
        } );
        return bbWhyText( 'whyStill', 'Still to choose: %s', [ list ] );
    }

    /**
     * Add was pressed with something still to choose: from now on the line
     * under Add and the sticky bar name what is left. The bar is painted
     * again at once, since a press from the bar itself may scroll nothing.
     */
    function bbMarkAsked( form ) {
        form.bbAsked = true;
        if ( form.bbPeekEl ) { updatePeekVisibility( form ); }
    }

    /**
     * After a press, the line under Add (Slim list and Photo row) keeps
     * naming what is left as choices are made, and goes once nothing is.
     * Only after a press: a fresh page is not told off before it starts.
     */
    function bbStillRefresh( form ) {
        if ( ! form.bbAsked || ! bbSaysWhatItWaitsFor( form ) ) { return; }
        var live = form.querySelector( '.bb-why-live' );
        if ( ! live ) { return; }
        var text = bbStillText( form );
        if ( live.textContent !== text ) { live.textContent = text; }
    }

    /** Say it in the form's live region, once: emptied first, so the same words are said again on the next press. */
    function bbAnnounce( form, text ) {
        var live = form.querySelector( '.bb-why-live' );
        if ( ! live ) { return; }
        live.textContent = '';
        window.setTimeout( function () { live.textContent = text; }, 100 );
    }

    /**
     * A press of a waiting Add: mark every choice still to make where it
     * sits, go to the first thing that holds Add, put the focus on its first
     * option, so the next key or tap makes the choice, and say it once.
     */
    function bbSayWhy( form ) {
        var o = bbFirstOwed( form );
        if ( ! o ) { return; }
        bbClearWhy( form );
        var gaps = [];
        form.querySelectorAll( '.bundle-item' ).forEach( function ( itemEl ) {
            if ( itemEl.classList.contains( 'bundle-item-excluded' ) || null !== bbOwnedVerdict( itemEl ) ) { return; }
            gaps = gaps.concat( bbItemGaps( itemEl ) );
        } );
        gaps.forEach( bbMarkGap );
        // A required field still empty is marked on the same press (one
        // photo for the whole set): it used to wait for every size and
        // colour to be chosen, and only then say a photo was missing too.
        var fields = bbMarkEmptyFields( form );
        var line = o.gap ? null : o;
        var note = line ? bbPaintLine( form, line ) : null;
        form.bbWhy = { gaps: gaps, line: line };
        bbMarkAsked( form );
        bbSyncOwed( form );
        bbRevealFor( form, o.at );
        bbScrollTo( note || o.at );
        bbAnnounce( form, bbSaysWhatItWaitsFor( form )
            ? bbStillText( form )
            : bbWhySays( form, o, gaps.length + fields.length ) );
        // Focus moves only for a press from the keyboard. After a tap or a
        // click a focused swatch wears the browser's ring and reads as chosen
        // (Navy looked picked); the live region already tells a screen reader.
        if ( bbPressedByKey ) {
            var target = ( o.focus && o.focus.getClientRects().length ) ? o.focus : bbFirstControl( o.at );
            if ( target ) { target.focus( { preventScroll: true } ); }
        }
    }

    // A required box left empty (a name, a file, a tick) is said before
    // anything posts, the way a choice still to make is: each one is marked
    // where it sits, the page goes to the first, the focus lands in it so the
    // next key types there, and one line names it ("T172 DV T-shirt, Item 2:
    // Enter your name on this garment."). It used to post, and the server's
    // refusal sat under the button naming a field and no item. The server
    // still refuses whatever this cannot see.

    /** On the page: nothing up to the form hides it. A closed fold counts as shown; the press opens it. */
    function bbFieldShown( form, el ) {
        for ( var a = el; a && a !== form; a = a.parentElement ) {
            if ( a.hidden || ( 'DETAILS' !== a.tagName && 'none' === getComputedStyle( a ).display ) ) { return false; }
        }
        return true;
    }

    /** A required field's own words, without its Required pill or its count. */
    function bbFieldName( field ) {
        var lab = field.querySelector( '.bb-addon-label' );
        if ( ! lab && 'TD' === field.tagName && field.dataset.label ) { return field.dataset.label; }
        if ( ! lab ) { return ''; }
        var copy = lab.cloneNode( true );
        copy.querySelectorAll( '.bb-addon-req, .bb-addon-counter, .bb-invalid-msg' ).forEach( function ( n ) { n.parentNode.removeChild( n ); } );
        return copy.textContent.replace( /\s+/g, ' ' ).trim();
    }

    /** What to do in an empty required field: "Enter your name on this garment", "Add a file", "Tick this box". */
    function bbFieldText( f ) {
        if ( '1' === f.el.dataset.bbFile ) {
            // A photo field (Accepts: Photos only) says what it wants, the way
            // the shop would: "Add your photo to continue".
            return '1' === f.el.dataset.bbPhoto
                ? bbWhyText( 'whyAddPhoto', 'Add your photo to continue' )
                : bbWhyText( 'whyAddFile', 'Add a file' );
        }
        if ( 'checkbox' === f.el.type ) { return bbWhyText( 'whyTick', 'Tick this box' ); }
        var name = bbFieldName( f.field );
        if ( ! name ) { return bbWhyText( 'whyFillIn', 'Fill this in' ); }
        if ( 'SELECT' === f.el.tagName ) { return bbChooseText( name ); }
        var keep = 'keep' === ( cfg.i18n && cfg.i18n.whyChooseCase );
        var word = keep ? name : name.split( /\s+/ ).map( function ( w ) {
            return /[A-Z][^a-z]*[A-Z]/.test( w ) && w === w.toUpperCase() ? w : w.toLowerCase();
        } ).join( ' ' );
        return bbWhyText( 'whyEnterYour', 'Enter your %s', [ word ] );
    }

    /** Every required field still empty, in page order: { el, field, focus, item }. */
    function bbEmptyFields( form ) {
        var out = [];
        form.querySelectorAll( '[data-bb-required]' ).forEach( function ( el ) {
            if ( el.disabled || el.closest( '.bundle-item-excluded, .bb-unit-synced' ) ) { return; }
            var empty = 'checkbox' === el.type ? ! el.checked : '' === String( el.value || '' ).trim();
            if ( ! empty ) { return; }
            var field = el.closest( '.bb-addon-field' ) || el.closest( 'td' );
            if ( ! field || ! bbFieldShown( form, field ) ) { return; }
            var focus = field.querySelector( '.bb-addon-file-input, .bb-size-w' ) || el;
            out.push( { el: el, field: field, focus: focus, item: el.closest( '.bundle-item' ) } );
        } );
        return out;
    }

    function bbUnmarkField( f ) {
        if ( f.msg && f.msg.parentNode ) { f.msg.parentNode.removeChild( f.msg ); }
        f.field.classList.remove( 'bb-invalid' );
        f.focus.removeAttribute( 'aria-invalid' );
        if ( f.msg ) { bbDescribedBy( f.focus, f.msg.id, false ); }
    }

    function bbClearFieldWhy( form ) {
        ( form.bbFieldWhy || [] ).forEach( bbUnmarkField );
        form.bbFieldWhy = [];
    }

    /**
     * Before an add posts: true when a required field is still empty, after
     * marking each one, going to the first and saying it once.
     */
    function bbSayEmptyField( form ) {
        var all = bbMarkEmptyFields( form );
        if ( ! all.length ) { return false; }
        bbMarkAsked( form );
        var first = all[ 0 ];
        bbRevealFor( form, first.field );
        bbScrollTo( first.field );
        // Under Add, where Slim list and Photo row show it, the line names
        // what is left ("Still to choose: photo"): the field already says
        // "Add your photo to continue" beside itself, and said twice it read
        // as two problems (a real gift shop, 9 Nov 2026).
        bbAnnounce( form, bbSaysWhatItWaitsFor( form )
            ? bbStillText( form )
            : bbWhySays( form, { kind: 'field', item: first.item, at: first.field, text: first.text }, 0 ) );
        first.focus.focus( { preventScroll: true } );
        return true;
    }

    /** Mark every required field still empty where it sits; returns them, in page order. */
    function bbMarkEmptyFields( form ) {
        bbClearFieldWhy( form );
        var all = bbEmptyFields( form );
        if ( ! all.length ) { return all; }
        all.forEach( function ( f ) {
            f.text = bbFieldText( f );
            f.msg  = bbWhyMsg( 'span', f.text );
            f.msg.classList.add( 'bb-field-why' );
            var lab = f.field.querySelector( ':scope > .bb-addon-label, :scope > .bb-addon-check' );
            if ( lab ) { f.field.insertBefore( f.msg, lab.nextSibling ); } else { f.field.appendChild( f.msg ); }
            f.field.classList.add( 'bb-invalid' );
            f.focus.setAttribute( 'aria-invalid', 'true' );
            bbDescribedBy( f.focus, f.msg.id, true );
        } );
        form.bbFieldWhy = all;
        bbSyncOwed( form );
        return all;
    }

    /** A mark goes the moment its field is filled. */
    function bbFieldWhyRefresh( form ) {
        if ( ! form.bbFieldWhy || ! form.bbFieldWhy.length ) { return; }
        form.bbFieldWhy = form.bbFieldWhy.filter( function ( f ) {
            var empty = 'checkbox' === f.el.type ? ! f.el.checked : '' === String( f.el.value || '' ).trim();
            if ( empty && f.el.isConnected ) { return true; }
            bbUnmarkField( f );
            return false;
        } );
        bbSyncOwed( form );
    }
    var bbPressedByKey = false;
    document.addEventListener( 'keydown', function ( e ) { if ( 'Enter' === e.key || ' ' === e.key ) { bbPressedByKey = true; } }, true );
    document.addEventListener( 'pointerdown', function () { bbPressedByKey = false; }, true );

    /**
     * Keep the marks true as the shopper works, without moving the page: a
     * choice's mark goes the moment it is made, and a line goes once the box,
     * question or stock it was about is settled (an item's line follows its
     * next gap).
     */
    function bbWhyRefresh( form ) {
        var was = form.bbWhy;
        if ( ! was ) { return; }
        if ( ! form.bbWaiting ) { bbClearWhy( form ); return; }
        was.gaps = was.gaps.filter( function ( g ) {
            var gone = !! g.sel.value || ! g.unit.isConnected || 'none' === g.unit.style.display
                || g.unit.classList.contains( 'bb-unit-synced' ) || !! g.unit.closest( '.bundle-item-excluded' );
            if ( gone ) { bbUnmarkGap( g ); }
            return ! gone;
        } );
        var line = was.line;
        if ( line ) {
            var now = null;
            if ( 'item' === line.kind && line.item ) {
                now = bbItemOwed( form, line.item );
                // A choice of its own is marked where it sits, on the next press.
                if ( now && now.gap ) { now = null; }
                if ( now ) { now.kind = 'item'; now.item = line.item; }
            } else if ( 'ask' === line.kind ) {
                var still = line.at.classList.contains( 'bb-ask-secband' ) ? ! line.at.hidden : line.at.classList.contains( 'is-needed' );
                now = still ? line : null;
            } else if ( 'stock' === line.kind ) {
                now = form.bbWaitStock ? line : null;
            } else if ( 'empty' === line.kind ) {
                now = form.bbWaitEmpty ? line : null;
            }
            if ( ! now ) { bbClearLine( form ); }
            else if ( now !== line && ( now.at !== line.at || now.text !== line.text ) ) { bbPaintLine( form, now ); }
            was.line = now;
        }
        bbSyncOwed( form );
        if ( ! was.gaps.length && ! was.line ) { bbClearWhy( form ); }
    }

    // ------------------------------------------------------------------
    // Mark item card as complete once all its units are configured
    // ------------------------------------------------------------------

    /**
     * What the module that owns an item says about it: true or false when one
     * answers, null when none does.
     *
     * A box, a garment on the quantity grid and a pick many are each finished
     * by a COUNT, and each tells the Add to cart gate so through
     * bundleBossItemProviders. The card used to work it out for itself from
     * the markup, and the markup does not know a count. A quantity grid has a
     * chosen product and no unit rows, so its card read done with none of its
     * three garments typed, and went on reading done at four of three. A box
     * and a pick many have no chosen product at all, so theirs never read
     * done, full or not. The step pills mirror the card, so at the last step
     * a shopper met a ticked pill beside a dead button.
     *
     * One list: the rule here is the rule recalcTotal() applies to the same
     * answers, so the card, its pill and the button cannot disagree.
     */
    function bbOwnedVerdict( itemEl ) {
        if ( itemEl.classList.contains( 'bundle-item-excluded' ) ) { return null; }
        var verdict = null;
        ( window.bundleBossItemProviders || [] ).forEach( function ( fn ) {
            var r = fn( itemEl );
            if ( ! r ) { return; }
            if ( null === verdict ) { verdict = true; }
            if ( r.done === false ) { verdict = false; }
        } );
        return verdict;
    }

    function updateItemDoneState( itemEl ) {
        // A product no customer can buy (#201) is never done.
        if ( itemEl.querySelector( '.bb-item-none' ) ) {
            itemEl.classList.remove( 'bundle-item--done' );
            return;
        }
        var owned = bbOwnedVerdict( itemEl );
        if ( null !== owned ) {
            itemEl.classList.toggle( 'bundle-item--done', owned );
            return;
        }
        var units = itemEl.querySelectorAll( '.bundle-item-unit' );
        if ( ! units.length ) {
            // Choice slots without units are done only once a product is
            // chosen (a chosen simple product has no unit rows).
            if ( itemEl.dataset.choice === '1' ) {
                var chosen = itemEl.querySelector( '.bundle-choice-chosen-id' );
                itemEl.classList.toggle( 'bundle-item--done', !! ( chosen && chosen.value ) );
                return;
            }
            itemEl.classList.add( 'bundle-item--done' );
            return;
        }
        var allDone = true;
        units.forEach( function ( unit ) {
            if ( unit.style.display === 'none' ) { return; }
            var selects = unit.querySelectorAll( '.bundle-attr-select' );
            selects.forEach( function ( s ) {
                if ( ! s.value ) { allDone = false; }
            } );
        } );

        var wasDone = itemEl.classList.contains( 'bundle-item--done' );
        itemEl.classList.toggle( 'bundle-item--done', allDone );

        var form = itemEl.closest( '#bundle-boss-form' );
        if ( ! form || ! form.dataset.bbInited ) { return; }

        updateCollapsedSummary( itemEl );

        // No auto-collapse on completion: customers often want to review
        // their choices. The header click/Enter collapses on demand, and a
        // collapsed card that becomes incomplete reopens so the missing
        // input is never hidden.
        if ( ! allDone && wasDone && itemEl.classList.contains( 'bundle-item--collapsed' ) ) {
            expandItem( itemEl );
        }
    }

    // ------------------------------------------------------------------
    // Init
    // ------------------------------------------------------------------

    // Theme guard: some themes (Divi's Theme Builder is one) put a large margin
    // on the WooCommerce add-to-cart button through an ID-level !important rule a
    // stylesheet cannot outrank. Our tray CTA button is full width, so that
    // margin shoves it off the panel. Pin margin:0 INLINE — an inline !important
    // sits above every stylesheet in the cascade, so it wins whatever the theme
    // did, with no theme names or IDs hardcoded — scoped to our own tray buttons,
    // and re-applied if the CTA swaps its buttons (e.g. the added-state controls).
    function bbGuardTrayButtons( form ) {
        var cta = form.querySelector( '.bb-tray-cta' );
        if ( ! cta ) { return; }
        var pin = function () {
            cta.querySelectorAll( '.button' ).forEach( function ( b ) {
                b.style.setProperty( 'margin', '0', 'important' );
            } );
        };
        pin();
        // childList only, so re-pinning (which touches the style attribute) can
        // never feed back into the observer.
        new MutationObserver( pin ).observe( cta, { childList: true, subtree: true } );
    }

    // No builder is usable this narrow, and nothing lays one out this narrow on
    // purpose: under this, the form has been shrink-wrapped, not styled.
    var BB_COLLAPSED = 60;

    /**
     * Layout guard: give the builder back the width its host took away.
     *
     * The form is a size container (container-type: inline-size, css/bundle.css)
     * so the grid can answer to the column it is in rather than the viewport.
     * The cost is that the form contributes NO intrinsic width, so any wrapper
     * that sizes itself to its content — a page builder widget in a column set
     * to align items: start, a flex or grid cell that does not stretch —
     * shrink-wraps it to 0px and the whole builder collapses with it. Found on
     * a live shop (Elementor, container Align items: Start): form 0px, cards
     * 140px, nothing buyable. css/bundle.css stretches the Elementor widget by
     * name; this is the guard for every other host, and it measures instead of
     * naming anyone.
     *
     * Deliberately narrow in what it will touch: only a form the browser has
     * already laid out at an impossible width, only wrappers that are collapsed
     * themselves, only up to the first ancestor with real width to stretch into
     * — and every one of them is put back exactly as found if the form is no
     * wider afterwards. A page that is simply narrow is left alone.
     *
     * @return {boolean} Whether the form now has a workable width.
     */
    function bbStretchCollapsedWrappers( form ) {
        // No layout box at all: a form inside a closed tab, accordion or modal
        // is not collapsed, it is not shown yet. bbGuardFormWidth waits for it.
        if ( ! form.getClientRects().length ) { return false; }
        if ( form.getBoundingClientRect().width >= BB_COLLAPSED ) { return true; }

        var squeezed = [];
        var node     = form.parentElement;
        while ( node && node !== document.body
            && node.getBoundingClientRect().width < BB_COLLAPSED ) {
            squeezed.push( node );
            node = node.parentElement;
        }

        // Nothing above is wide enough to stretch into (a genuinely narrow page,
        // or a form in the document root): widening our wrappers would win
        // nothing and could only disturb the page.
        if ( ! squeezed.length || ! node
            || node.getBoundingClientRect().width < BB_COLLAPSED ) { return false; }

        squeezed.forEach( function ( el ) {
            el.bbWidthWas = el.style.width;
            el.bbAlignWas = el.style.alignSelf;
            // Inline !important, as the tray button guard does: the wrapper
            // belongs to a theme or builder whose own rules we cannot outrank
            // from a stylesheet, and no theme name is hardcoded here.
            el.style.setProperty( 'width', '100%', 'important' );
            el.style.setProperty( 'align-self', 'stretch', 'important' );
        } );

        if ( form.getBoundingClientRect().width >= BB_COLLAPSED ) { return true; }

        squeezed.forEach( function ( el ) {
            el.style.width     = el.bbWidthWas;
            el.style.alignSelf = el.bbAlignWas;
            delete el.bbWidthWas;
            delete el.bbAlignWas;
        } );
        return false;
    }

    // The same guard for a builder that arrives hidden — a quick view, a tab, a
    // theme popup — which has no width to judge until it is shown. Watch until
    // it has a layout box, judge once, then stop watching.
    function bbGuardFormWidth( form ) {
        if ( form.getClientRects().length ) { bbStretchCollapsedWrappers( form ); return; }
        if ( ! window.ResizeObserver ) { return; }
        var ro = new ResizeObserver( function () {
            if ( ! form.getClientRects().length ) { return; }
            ro.disconnect();
            bbStretchCollapsedWrappers( form );
        } );
        ro.observe( form );
    }

    // One form's worth of setup, written to be callable more than once because
    // a bundle form does not always arrive with the page: quick-view modals,
    // AJAX shop filters and theme popups all inject one long after
    // DOMContentLoaded. The template ships the Add button disabled for this
    // code to enable, so a form we never reach is a form whose button stays
    // dead forever, with no explanation to the customer.
    //
    // Idempotent by contract: a form already initialising or initialised is
    // left untouched, so no handler here can ever be bound twice.
    function bbInitForm( form ) {
        if ( ! form || form.dataset.bbIniting === '1' || form.dataset.bbInited === '1' ) { return; }
        // Drawn again for the shopper's currency (a cached page): its format first.
        if ( form.closest && form.closest( '.bundle-boss-cache-area.refreshed' ) ) { bbAdoptRedrawnMoney(); }

        // Claimed BEFORE any DOM work below. Our own writes re-enter the
        // observer that calls this function, and this flag is the thing that
        // stops that becoming a loop.
        form.dataset.bbIniting = '1';

        // Hold our tray CTA button against hostile theme margins before anything
        // else runs (see bbGuardTrayButtons), and the builder's own width
        // against a host that shrink-wrapped it to nothing (bbGuardFormWidth).
        bbGuardTrayButtons( form );
        bbGuardFormWidth( form );
        bbSlimTouches( form );
        bbPaintUnreachable( form );
        bbChooserOneRow( form );

        // How many of this bundle are already in the cart: seeds the building-
        // state tier projection, and (when there are some) the "Your boxes"
        // list or a fixed bundle's order state. The page carries none of it,
        // so a page cache never shows one shopper's basket to another: it is
        // asked for once the page has loaded (bbScanForms, bbTakeCartState).
        // Until it is known (bbStateKnown), an add cannot count on it.
        form.bbCartCount   = 0;
        form.bbStateWanted = bbWantsCartState( form );
        form.bbStateKnown  = ! form.bbStateWanted;
        // A fixed bundle already in the basket loads into its order state, Add
        // replaced by the list: until the answer says, its Add is held unseen
        // (a tap meanwhile added one more), for three seconds at most.
        if ( form.bbStateWanted && form.dataset.configurable === '0' && ! bbReady( form ) ) {
            form.dataset.bbHeld = '1';
            setTimeout( function () { bbStateSettled( form ); }, 3000 );
        }

        // Touching the builder after an add/update resumes building: the tray
        // returns to its building state (live total + the Add/Update button) so
        // the change is actionable, instead of a confirmation with no button.
        var bbResume = function ( e ) {
            if ( form.bbRestoring ) { return; } // our own Start another / Undo
            if ( ! e.target || ! e.target.closest ) { return; }
            // Ready to add again: How many? is part of what the next press
            // adds, so changing it clears "added" too.
            var inBuild = e.target.closest( '.bundle-items' ) || ( bbReady( form ) && e.target.closest( '.bb-bundle-qty' ) );
            if ( ! inBuild ) { return; }
            // A change of mind after Start another: Undo has had its moment.
            if ( bbReady( form ) ) { bbSetHidden( form.querySelector( '.bb-tray-cleared' ), true ); }
            if ( bbTrayState( form ) !== 'added' ) { return; }
            setTrayState( form, 'building' );
            recalcTotal( form );
        };
        form.addEventListener( 'change', bbResume );
        form.addEventListener( 'input',  bbResume );
        form.addEventListener( 'click', function ( e ) {
            if ( ! e.target || ! e.target.closest ) { return; }
            if ( e.target.closest( '.bb-candidate, .bb-chip, .bb-chooser-change, .bb-stepper button, .bb-toggle, .bb-bundle-qty .bb-qty-btn' ) ) {
                bbResume( e );
            }
        } );

        // Ready to add again: the page as it stood before the shopper first
        // touched it, every module booted. "Start another" puts it back.
        if ( bbReady( form ) ) {
            var bbTakePristine = function () {
                if ( ! form.bbPristine ) { form.bbPristine = bbSnapBuild( form ); }
            };
            [ 'pointerdown', 'keydown', 'focusin', 'change', 'input' ].forEach( function ( type ) {
                form.addEventListener( type, bbTakePristine, true );
            } );
        }

        // Module API (used by the Builder's chooser after injecting DOM).
        form.bundleBossRecalc   = function () { recalcTotal( form ); };
        form.bundleBossItemDone = updateItemDoneState;

        // Frequently bought together in the summary says when its ticked
        // extras change: the Total carries them (bbMoneyWithExtras).
        form.addEventListener( 'bb-fbt-extras', function () { recalcTotal( form ); } );

        // Once the shopper opens/closes the "what's inside" readback themselves,
        // stop auto-managing its open state (see renderRecap). Programmatic
        // changes set _prog so they don't count as a manual toggle.
        var bbRecap = form.querySelector( '.bb-build-recap' );
        if ( bbRecap ) {
            bbRecap.addEventListener( 'toggle', function () {
                if ( ! bbRecap._prog ) { bbRecap.dataset.userToggled = '1'; }
                bbFoldThumbs( form );
            } );
        }

        // Bundle-level quantity (buy-more-bundles tier): typed value.
        form.addEventListener( 'input', function ( e ) {
            if ( ! e.target.classList.contains( 'bb-qty-input' ) ) { return; }
            var q = Math.max( 1, Math.min( 999, parseInt( e.target.value, 10 ) || 1 ) );
            if ( e.target.value !== '' ) { e.target.value = q; }
            bbEditLabel( form );
            recalcTotal( form );
        } );

        // Bundle-level quantity: the − / + steppers.
        form.addEventListener( 'click', function ( e ) {
            var btn = e.target.closest ? e.target.closest( '.bb-qty-btn' ) : null;
            if ( ! btn ) { return; }
            var wrap  = btn.closest( '.bb-bundle-qty' );
            var input = wrap && wrap.querySelector( '.bb-qty-input' );
            if ( ! input ) { return; }
            var q = Math.max( 1, parseInt( input.value, 10 ) || 1 );
            q = btn.classList.contains( 'bb-qty-inc' ) ? Math.min( 999, q + 1 ) : Math.max( 1, q - 1 );
            input.value = q;
            bbEditLabel( form );
            recalcTotal( form );
        } );

        form.addEventListener( 'change', function ( e ) {
            // Slot-option pick (Pro): the module has already folded the delta
            // into the unit price on capture; here the totals just refresh.
            if ( e.target.classList.contains( 'bb-option-pick' ) ) {
                recalcTotal( form );
                return;
            }

            // Optional item toggle.
            if ( e.target.classList.contains( 'bundle-item-include-toggle' ) ) {
                var itemEl = e.target.closest( '.bundle-item' );
                if ( itemEl ) {
                    itemEl.classList.toggle( 'bundle-item-excluded', ! e.target.checked );
                    // Reflect the state in the label, so it never reads as
                    // colour-only ("Included" in green vs "Add" in grey).
                    var txt = itemEl.querySelector( '.bb-toggle-text' );
                    if ( txt && txt.dataset.on ) {
                        txt.textContent = e.target.checked ? txt.dataset.on : txt.dataset.off;
                    }
                    // Taken out after being in: the summary keeps its line, struck (#169).
                    if ( e.target.checked ) { delete itemEl.dataset.bbDropped; } else { itemEl.dataset.bbDropped = '1'; }
                }
                recalcTotal( form );
                return;
            }

            // Qty spinner (variable or simple). A typed number is kept between the
            // item's minimum and maximum (a shop selling hinges by the piece asked
            // to type 12, not press + eleven times); an empty box goes back to the minimum.
            if ( e.target.classList.contains( 'bundle-item-qty-spinner' ) ) {
                var itemEl      = e.target.closest( '.bundle-item' );
                var unitsWrap   = itemEl ? itemEl.querySelector( '.bundle-item-units' ) : null;
                var qMin        = parseInt( e.target.min, 10 ) || 1;
                var qMax        = parseInt( e.target.max, 10 ) || 0;
                var newQty      = parseInt( e.target.value, 10 );
                newQty          = isNaN( newQty ) ? qMin : Math.max( qMin, qMax > 0 ? Math.min( qMax, newQty ) : newQty );
                if ( String( newQty ) !== e.target.value ) { e.target.value = String( newQty ); }
                if ( unitsWrap ) {
                    applyVariableQty( unitsWrap, newQty );
                    var sameCheck = itemEl ? itemEl.querySelector( '.bb-same-all-check' ) : null;
                    if ( sameCheck && sameCheck.checked ) { applySameAll( unitsWrap, true ); }
                } else {
                    // Simple item — update data-quantity for recalcTotal.
                    var simpleEl = itemEl ? itemEl.querySelector( '.bundle-simple-item' ) : null;
                    if ( simpleEl ) {
                        simpleEl.dataset.quantity = String( newQty );
                    }
                }
                recalcTotal( form );
                return;
            }

            // "All the same" toggle.
            if ( e.target.classList.contains( 'bb-same-all-check' ) ) {
                var itemEl = e.target.closest( '.bundle-item' );
                var unitsContainer = itemEl ? itemEl.querySelector( '.bundle-item-units' ) : null;
                if ( unitsContainer ) {
                    applySameAll( unitsContainer, e.target.checked );
                    if ( itemEl ) { updateItemDoneState( itemEl ); }
                    recalcTotal( form );
                }
                return;
            }

            // Personalisation field (name, number, message) in the FIRST unit
            // while "all the same" is on: propagate it to the hidden synced
            // units so each one carries it and is charged for it. Without this,
            // "all the same" charged every unit's item price but only the first
            // unit's personalisation fee. The unit-0 guard stops the copier's
            // own re-dispatch (onto units 1..N) from looping.
            if ( e.target.closest && e.target.closest( '[data-bb-addon]' ) ) {
                var pUnit = e.target.closest( '.bundle-item-unit' );
                if ( pUnit && pUnit.dataset.unit === '0' ) {
                    var pItem  = e.target.closest( '.bundle-item' );
                    var pSame  = pItem ? pItem.querySelector( '.bb-same-all-check' ) : null;
                    var pUnits = pItem ? pItem.querySelector( '.bundle-item-units' ) : null;
                    if ( pSame && pSame.checked && pUnits ) {
                        syncUnitsFromFirst( pUnits );
                        recalcTotal( form );
                    }
                }
                return;
            }

            // Variation attribute select.
            if ( e.target.classList.contains( 'bundle-attr-select' ) ) {
                var itemEl      = e.target.closest( '.bundle-item' );
                var unitEl      = e.target.closest( '.bundle-item-unit' );
                // Sync other units when unit 0 changes and "same all" is on.
                if ( unitEl && unitEl.dataset.unit === '0' ) {
                    var unitsContainer = unitEl.closest( '.bundle-item-units' );
                    var sameCheck      = itemEl ? itemEl.querySelector( '.bb-same-all-check' ) : null;
                    if ( sameCheck && sameCheck.checked && unitsContainer ) {
                        syncUnitsFromFirst( unitsContainer );
                    }
                }
                if ( itemEl ) { updateItemDoneState( itemEl ); }
                recalcTotal( form );
            }
        } );

        // Chip attribute selection — updates the hidden select + fires change.
        form.addEventListener( 'click', function ( e ) {
            var chip = e.target.closest( '.bb-chip' );
            if ( ! chip ) { return; }

            var chipsWrap = chip.closest( '.bb-chips' );
            if ( ! chipsWrap ) { return; } // not an attribute chip (slot options reuse the look)
            var attrKey   = chipsWrap.dataset.forSelect;
            var unitEl    = chip.closest( '.bundle-item-unit' );
            var select    = unitEl
                ? unitEl.querySelector( '.bundle-attr-select[data-attribute="' + attrKey + '"]' )
                : null;

            if ( ! select ) { return; }

            // Toggle off if already selected, otherwise select.
            if ( chip.classList.contains( 'is-selected' ) ) {
                chip.classList.remove( 'is-selected' );
                chip.setAttribute( 'aria-pressed', 'false' );
                select.value = '';
            } else {
                chipsWrap.querySelectorAll( '.bb-chip' ).forEach( function ( c ) {
                    c.classList.remove( 'is-selected' );
                    c.setAttribute( 'aria-pressed', 'false' );
                } );
                chip.classList.add( 'is-selected' );
                chip.setAttribute( 'aria-pressed', 'true' );
                select.value = chip.dataset.value;
                // On a phone a long colour list can hide the next choice (Size);
                // bring it into view once a colour is picked.
                // Not in Slim list or Photo row: there the choices sit right under
                // each other, and a page that moves by itself read as being pushed.
                if ( window.matchMedia && window.matchMedia( '(max-width: 640px)' ).matches && ! bbSaysWhatItWaitsFor( chip.closest( 'form' ) ) ) {
                    var group = chipsWrap.closest( '.bb-attr-group' );
                    var next  = group && group.nextElementSibling;
                    while ( next && ! ( next.classList && next.classList.contains( 'bb-attr-group' ) ) ) { next = next.nextElementSibling; }
                    if ( next ) { try { next.scrollIntoView( { behavior: 'smooth', block: 'nearest' } ); } catch ( err ) {} }
                }
            }

            select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
        } );

        // Click a card header to expand/collapse it (each toggles independently).
        form.addEventListener( 'click', function ( e ) {
            var header = e.target.closest( '.bb-card-header' );
            if ( ! header ) { return; }
            // Slim list and Photo row are rows, not an accordion: nothing folds.
            if ( bbSaysWhatItWaitsFor( form ) ) { return; }
            if ( e.target.closest( '.bb-toggle' ) ) { return; }
            // A link in the header (the item's own page, opened in a new tab)
            // only opens its link: folding the card too left it shut when the
            // shopper came back from that tab.
            if ( e.target.closest( 'a[href]' ) ) { return; }
            var itemEl = header.closest( '.bundle-item' );
            if ( ! itemEl ) { return; }
            // Ready to add again: item cards always stay open.
            if ( bbReady( form ) ) { return; }
            if ( itemEl.classList.contains( 'bundle-item--collapsed' ) ) {
                expandItem( itemEl );
            } else {
                collapseItemAnchored( itemEl );
            }
        } );

        // Keyboard support: Enter/Space toggles a focused card header,
        // Escape inside a card collapses it and returns focus to the header.
        form.addEventListener( 'keydown', function ( e ) {
            if ( ( 'Enter' === e.key || ' ' === e.key ) && e.target.classList.contains( 'bb-card-header' ) ) {
                e.preventDefault();
                e.target.click();
                return;
            }
            if ( 'Escape' === e.key ) {
                if ( bbSaysWhatItWaitsFor( form ) ) { return; }
                // Something inside the card closed on this Escape already (a
                // colour's open row, a phone's window, an open garment).
                if ( e.defaultPrevented ) { return; }
                // An open photo peek owns Escape: closing the preview must
                // not also fold the section it was opened from. The peek is
                // premium markup; on free builds the selector simply never
                // matches.
                if ( document.querySelector( '.bb-box-peek:not([hidden])' ) ) { return; }
                var itemEl = e.target.closest( '.bundle-item' );
                if ( itemEl && ! bbReady( form ) && ! itemEl.classList.contains( 'bundle-item--collapsed' ) ) {
                    collapseItemAnchored( itemEl );
                    var header = itemEl.querySelector( '.bb-card-header' );
                    if ( header ) { header.focus(); }
                }
            }
        } );

        // Enter in an item's quantity box confirms the number; it never adds the
        // bundle to the cart from there.
        form.addEventListener( 'keydown', function ( e ) {
            if ( 'Enter' !== e.key || ! e.target.classList || ! e.target.classList.contains( 'bundle-item-qty-spinner' ) ) { return; }
            e.preventDefault();
            e.target.dispatchEvent( new Event( 'change', { bubbles: true } ) );
        } );

        // +/− qty buttons for range items.
        form.addEventListener( 'click', function ( e ) {
            var btn = e.target.closest( '.bb-qty-btn' );
            if ( ! btn ) { return; }
            var wrap    = btn.closest( '.bb-stepper' );
            var spinner = wrap && wrap.querySelector( '.bundle-item-qty-spinner' );
            if ( ! spinner ) { return; }
            var cur = parseInt( spinner.value, 10 ) || 1;
            var min = parseInt( spinner.min, 10 ) || 1;
            var max = parseInt( spinner.max, 10 ) || 99;
            var next = btn.classList.contains( 'bb-qty-minus' ) ? cur - 1 : cur + 1;
            next = Math.max( min, Math.min( max, next ) );
            if ( next === cur ) { return; }
            spinner.value = next;
            spinner.dispatchEvent( new Event( 'change', { bubbles: true } ) );
        } );

        form.addEventListener( 'submit', handleSubmit );

        // A press of a waiting Add says what is still to choose. Only a press
        // of the button itself: a mouse or a tap (detail 1 or more), or a key
        // on the focused button. Enter in a text box also clicks the form's
        // button (detail 0, the box keeps focus) and is quietly refused, as it
        // was while the button was disabled, so typing a name never jumps the
        // page.
        form.addEventListener( 'click', function ( e ) {
            var add = e.target.closest ? e.target.closest( '.bundle-add-to-cart' ) : null;
            if ( ! add || ! form.bbWaiting ) { return; }
            e.preventDefault();
            if ( e.detail > 0 || document.activeElement === add ) { bbSayWhy( form ); }
        } );
        // Where a press says it out loud: one region, there before anything
        // is said into it, so a screen reader hears the first press too.
        var bbLive = document.createElement( 'div' );
        bbLive.className = 'bb-why-live';
        bbLive.setAttribute( 'role', 'alert' );
        // Slim list and Photo row show it, right under Add where the press was.
        var bbLiveAt = bbSaysWhatItWaitsFor( form ) && form.querySelector( '.bb-tray-cta' );
        if ( bbLiveAt ) { bbLiveAt.insertAdjacentElement( 'afterend', bbLive ); } else { form.appendChild( bbLive ); }

        // Post-add "order so far" panel actions.
        form.addEventListener( 'click', function ( e ) {
            if ( ! e.target.closest ) { return; }
            // "Build a new box": reload the clean product page so the builder
            // (and its Pro modules) re-initialise to a guaranteed-fresh slate.
            // The cart keeps the added boxes, so the fresh page's tier bar picks
            // up from the right count (asked for as it loads, bbTakeCartState).
            var build = e.target.closest( '.bb-build-new' );
            if ( build ) {
                e.preventDefault();
                window.location.assign( form.dataset.permalink || window.location.pathname );
                return;
            }

            // Ready to add again: "Start another" clears the picks in place
            // and offers Undo; Undo puts them back.
            if ( e.target.closest( '.bb-start-another' ) ) {
                e.preventDefault();
                bbStartAnother( form );
                return;
            }
            if ( e.target.closest( '.bb-tray-undo' ) ) {
                e.preventDefault();
                bbUndoStart( form );
                return;
            }

            // "Your boxes" row controls: quantity − / + and remove. The Edit link
            // is a plain <a>, so it navigates on its own.
            var row = e.target.closest( '.bb-yb-row' );
            if ( ! row ) { return; }
            var dec = e.target.closest( '.bb-yb-dec' );
            var inc = e.target.closest( '.bb-yb-inc' );
            var rm  = e.target.closest( '.bb-yb-remove' );
            if ( ! dec && ! inc && ! rm ) { return; }
            e.preventDefault();
            if ( rm ) {
                updateLine( form, row.dataset.key, 'remove', 0, row );
                return;
            }
            var qEl  = row.querySelector( '.bb-yb-qty' );
            var cur  = Math.max( 1, parseInt( qEl && qEl.textContent, 10 ) || 1 );
            var next = inc ? Math.min( 999, cur + 1 ) : Math.max( 1, cur - 1 );
            if ( next !== cur ) { updateLine( form, row.dataset.key, 'qty', next, row ); }
        } );

        // Sticky peek bar. Move it to <body> so its position:fixed is relative to
        // the viewport — a transformed ancestor in the theme (very common on
        // product pages) would otherwise trap it inside the form. It reveals only
        // while the full tray is scrolled off, so a long build always has the
        // running total + next action to hand without covering the builder.
        var bbPeek = form.querySelector( '.bb-tray-peek' );
        var bbTray = form.querySelector( '.bb-order-tray' );
        if ( bbPeek && bbTray ) {
            form.bbPeekEl = bbPeek;
            bbPeek.bbForm = form;
            // A form drawn again in its place (a page a cache kept, in another
            // currency) leaves its old bar on <body>: it goes.
            document.querySelectorAll( 'body > .bb-tray-peek' ).forEach( function ( old ) {
                if ( old.bbForm && ! document.documentElement.contains( old.bbForm ) && old.parentNode ) { old.parentNode.removeChild( old ); }
            } );
            bbSetHidden( bbPeek, false ); // kept in DOM; CSS transform hides it off-screen
            // It leaves the form: the Add hold (bbStateSettled) goes with it.
            if ( form.dataset.bbHeld ) { bbPeek.dataset.bbHeld = '1'; }
            document.body.appendChild( bbPeek );
            bbPeek.addEventListener( 'click', function ( e ) {
                var peekCta = e.target.closest ? e.target.closest( '.bb-peek-cta' ) : null;
                if ( ! peekCta ) {
                    // Tapping the bar itself jumps to the full tray (the
                    // mobile "view your box" affordance).
                    bbTray.scrollIntoView( { behavior: 'smooth', block: 'center' } );
                    return;
                }
                e.preventDefault();
                if ( form.dataset.bbHeld && peekCta.dataset.peekAction !== 'checkout' ) { return; }
                if ( peekCta.dataset.peekAction === 'checkout' ) {
                    var co = form.querySelector( '.bb-tray-checkout' );
                    if ( co && co.href ) { window.location.assign( co.href ); }
                } else if ( form.bbWaiting ) {
                    bbSayWhy( form );
                } else if ( ! peekCta.disabled ) {
                    submitAdd( form, { button: peekCta } );
                }
            } );
            if ( 'IntersectionObserver' in window ) {
                new IntersectionObserver( function ( entries ) {
                    form.bbPeekOff = ! entries[ 0 ].isIntersecting;
                    updatePeekVisibility( form );
                }, { rootMargin: '0px 0px -40px 0px' } ).observe( bbTray );
            }
        }

        // Signal a successful init so init-guard.js knows the builder is live.
        // If this flag is absent, a script conflict stopped us initialising and
        // the guard reveals a message rather than leaving a dead Add-to-cart button.
        form.dataset.bbReady = '1';

        // Init qty spinners for range variable items.
        // A fresh page starts at the item's minimum. A cart line being edited, or
        // a shared build, starts at the units it holds: the page says how many
        // (data-prefill-qty). Counting units whose options are all set cannot
        // tell: every unit is drawn with the product's default colour and size,
        // and counting those started the quantity at the item's maximum.
        form.querySelectorAll( '.bundle-item-units' ).forEach( function ( container ) {
            var maxQty = parseInt( container.dataset.maxQty, 10 ) || 0;
            var minQty = parseInt( container.dataset.minQty, 10 ) || 1;
            if ( maxQty <= minQty ) { return; }

            var preFilled  = parseInt( container.dataset.prefillQty, 10 ) || 0;
            var initialQty = Math.max( minQty, Math.min( maxQty, preFilled || minQty ) );
            var detailsEl  = container.closest( '.bundle-item-details' );
            var spinner    = detailsEl ? detailsEl.querySelector( '.bundle-item-qty-spinner' ) : null;
            if ( spinner ) { spinner.value = initialQty; }

            applyVariableQty( container, initialQty );
        } );

        // Mark simple items done immediately; variable items after prefill init.
        form.querySelectorAll( '.bundle-item' ).forEach( function ( itemEl ) {
            updateItemDoneState( itemEl );
        } );

        // All cards start expanded — collapsing is always the customer's
        // call (same philosophy as removing auto-collapse on completion).
        form.dataset.bbInited = '1';
        delete form.dataset.bbIniting;

        recalcTotal( form );

        // Tell the modules this form is live. Each wakes the forms already on
        // the page by itself; this is how they hear of one that arrived later
        // (a quick view, an AJAX filter).
        form.dispatchEvent( new CustomEvent( 'bundle_boss:form_ready', { bubbles: true } ) );
    }

    // Initialise every form not already carrying the flag. Cheap to repeat:
    // forms that are done fall straight back out of bbInitForm.
    function bbScanForms() {
        var forms = document.querySelectorAll( '.bundle-boss-form' );
        var ask   = [];
        for ( var i = 0; i < forms.length; i++ ) {
            bbInitForm( forms[ i ] );
            if ( forms[ i ].bbStateWanted && ! forms[ i ].bbStateAsked ) {
                forms[ i ].bbStateAsked = true;
                ask.push( forms[ i ] );
            }
        }
        // A bundle is on the page: start the one shared background nonce
        // refresh now, while the shopper configures, so the first add never
        // opens with a nonce a page cache may have let expire. It also brings
        // what the basket already holds of these bundles.
        if ( forms.length ) { bbPrefetchNonce( ask ); }
    }

    // The ordinary path: whatever the server rendered into the page.
    bundleBossReady( bbScanForms );

    // A door anyone can knock on. WooCommerce core does the same thing with
    // $.fn.wc_variation_form, and that is precisely why variable products
    // survive a quick view when we did not: WPC Smart Quick View calls
    // wc_variation_form() by hand on the markup it injects. It would have
    // woken us the same way if we had given it anything to call.
    //
    // So publish one. A theme, a page builder or a quick-view plugin that
    // knows it has just put a bundle on the page can now say so.
    if ( window.bundleBoss ) {
        window.bundleBoss.initForms = bbScanForms;
        // A live add nonce after `refused` was turned away, for the modules
        // that post with it (a Pro upload): resolves once cfg.nonce is one.
        window.bundleBoss.freshNonce = bbFreshNonce;
    }

    // The events the ecosystem actually fires after injecting product markup.
    // Every plugin invents its own name — there is no standard — so this list
    // is a courtesy, never the mechanism: it fires immediately instead of
    // waiting a frame, and it is the hook their authors expect us to use. The
    // observer below is what makes us work with the ones nobody has told us
    // about, which is the majority.
    bundleBossReady( function () {
        var heard = [
            'woosq_loaded',              // WPC Smart Quick View
            'yith_quick_view_loaded',    // YITH Quick View
            'xt_wooqv-product-loaded',   // XT Quick View
            'wc_fragments_refreshed',    // WooCommerce core, after a cart fragment refresh
            'wc_fragments_loaded'        // WooCommerce core, on restore from session
        ];
        for ( var i = 0; i < heard.length; i++ ) {
            document.body.addEventListener( heard[ i ], bbScanForms );
        }
        // Those plugins fire through jQuery, whose events do not reach a
        // plain addEventListener. Bind again through jQuery when it is here.
        if ( window.jQuery ) {
            window.jQuery( document.body ).on( heard.join( ' ' ), bbScanForms );
        }
    } );

    // The injected path. A single observer on the document, coalescing a burst
    // of mutations into one scan on the next frame — opening a modal fires
    // hundreds. childList only: the attribute writes during init are ours, and
    // must never schedule more work.
    if ( 'MutationObserver' in window ) {
        var bbScanQueued = false;

        var bbQueueScan = function () {
            if ( bbScanQueued ) { return; }
            bbScanQueued = true;
            var run = function () { bbScanQueued = false; bbScanForms(); };
            if ( 'requestAnimationFrame' in window ) { window.requestAnimationFrame( run ); }
            else { window.setTimeout( run, 16 ); }
        };

        // Only a node that IS or CONTAINS a bundle form is worth a scan. A
        // storefront mutates constantly — carousels, sticky headers, live
        // search — and scanning the whole document on every one of those
        // frames would be a cost we add to pages that have no bundle on them.
        var bbCarriesForm = function ( node ) {
            if ( ! node || 1 !== node.nodeType ) { return false; }
            if ( node.classList && node.classList.contains( 'bundle-boss-form' ) ) { return true; }
            return !! ( node.querySelector && node.querySelector( '.bundle-boss-form' ) );
        };

        bundleBossReady( function () {
            if ( ! document.body ) { return; }
            new MutationObserver( function ( records ) {
                for ( var i = 0; i < records.length; i++ ) {
                    var added = records[ i ].addedNodes;
                    for ( var j = 0; j < added.length; j++ ) {
                        if ( bbCarriesForm( added[ j ] ) ) { bbQueueScan(); return; }
                    }
                }
            } ).observe( document.body, { childList: true, subtree: true } );
        } );
    }

    // ------------------------------------------------------------------
    // A cached page, under Price Based on Country's page-cache mode
    // ------------------------------------------------------------------

    // The form sits in one of the plugin's refresh areas
    // (includes/page-cache-prices.php): after a cached page loads, the plugin
    // asks the shop for the form drawn in the shopper's zone and puts it in
    // place of the cached one, and the observer above wakes it. Three things
    // are ours to do around that.
    function bbAdoptRedrawnMoney() {
        // Every figure our scripts write follows the format the redrawn form
        // carries (data-bb-money), not the one the cached page was given;
        // asked again whichever comes first, this script or the redraw.
        var form = document.querySelector( '.bundle-boss-cache-area.refreshed .bundle-boss-form[data-bb-money]' );
        var raw  = form ? form.getAttribute( 'data-bb-money' ) || '' : '';
        var fmt;
        try { fmt = raw ? JSON.parse( raw ) : null; } catch ( err ) { fmt = null; }
        if ( ! fmt || 'object' !== typeof fmt || raw === bbAdoptRedrawnMoney.done ) { return; }
        bbAdoptRedrawnMoney.done = raw;
        var copy = function ( s ) {
            if ( ! s || 'object' !== typeof s ) { return; }
            [ 'currencySymbol', 'decimals', 'decimalSep', 'thousandSep', 'priceFormat', 'rate', 'shownDecimals' ].forEach( function ( k ) {
                if ( undefined === fmt[ k ] ) { delete s[ k ]; } else { s[ k ] = fmt[ k ]; }
            } );
        };
        copy( window.bundleBoss );
        // Bought together's own settings follow only where every box on the
        // page was drawn again with the form: a box of another product's
        // still holds the cached figures.
        var outside = Array.prototype.some.call( document.querySelectorAll( '[data-bb-fbt]' ), function ( el ) {
            return ! el.closest( '.bundle-boss-cache-area.refreshed' );
        } );
        if ( ! outside ) { copy( window.bundleBossFbt ); }
        // A redrawn form this script woke before it heard of the redraw is
        // painted again in the new format.
        document.querySelectorAll( '.bundle-boss-cache-area.refreshed .bundle-boss-form' ).forEach( function ( f ) {
            if ( '1' === f.dataset.bbInited ) { recalcTotal( f ); }
        } );
    }

    bundleBossReady( function () {
        // A currency plugin's refresh puts the price under the title in again
        // (Price Based on Country, WOOCS/FOX): the build's own price goes back
        // in where the build is complete.
        var retitle = function () {
            document.querySelectorAll( '.bundle-boss-form' ).forEach( function ( f ) {
                if ( '1' === f.dataset.bbInited ) { bbTitlePrice( f ); }
            } );
        };
        document.addEventListener( 'after_woocs_get_products_price_html', retitle );
        if ( window.jQuery ) { window.jQuery( document.body ).on( 'wc_price_based_country_after_ajax_geolocation', retitle ); }

        if ( ! document.querySelector( '.bundle-boss-cache-area' ) ) { return; }
        // A form the shopper has started on is never put back: the plugin
        // redraws only an area that still carries its class, so the first
        // press or choice in any bundle form takes it off them all (one
        // currency for the page, never one form in each). A touch that only
        // scrolls the page is not a start: no click follows it.
        var started = function ( e ) {
            if ( false === e.isTrusted || ! e.target || ! e.target.closest || ! e.target.closest( '.bundle-boss-cache-area' ) ) { return; }
            if ( 'keydown' === e.type && ! e.target.closest( 'input, select, textarea, button, [role="button"], [tabindex]' ) ) { return; }
            document.querySelectorAll( '.bundle-boss-cache-area' ).forEach( function ( a ) { a.classList.remove( 'wc-price-based-country-refresh-area' ); } );
            [ 'click', 'keydown', 'input', 'change' ].forEach( function ( t ) { document.removeEventListener( t, started, true ); } );
        };
        [ 'click', 'keydown', 'input', 'change' ].forEach( function ( t ) { document.addEventListener( t, started, true ); } );
        bbAdoptRedrawnMoney();
        if ( window.jQuery ) { window.jQuery( document.body ).on( 'wc_price_based_country_refresh_areas', bbAdoptRedrawnMoney ); }
    } );

    // ------------------------------------------------------------------
    // Sale countdown timer
    // ------------------------------------------------------------------

    bundleBossReady( function () {
        var el = document.querySelector( '.bb-sale-ending' );
        if ( ! el ) { return; }

        var endTs   = parseInt( el.dataset.end,   10 ) * 1000;
        var startTs = parseInt( el.dataset.start, 10 ) * 1000;
        var total   = endTs - startTs;

        function pad( n ) { return String( n ).padStart( 2, '0' ); }

        function tick() {
            var remaining = endTs - Date.now();
            if ( remaining <= 0 ) {
                el.remove();
                return;
            }

            var days  = Math.floor( remaining / 86400000 );
            var hours = Math.floor( ( remaining % 86400000 ) / 3600000 );
            var mins  = Math.floor( ( remaining % 3600000 )  / 60000 );
            var secs  = Math.floor( ( remaining % 60000 )    / 1000 );

            el.querySelector( '.bb-cd-days'  ).textContent = pad( days );
            el.querySelector( '.bb-cd-hours' ).textContent = pad( hours );
            el.querySelector( '.bb-cd-mins'  ).textContent = pad( mins );
            el.querySelector( '.bb-cd-secs'  ).textContent = pad( secs );

            // Only meaningful with a real start/anchor (template hides the
            // bar otherwise, but stay safe against a zero data-start).
            if ( startTs > 0 && total > 0 ) {
                var elapsed = Date.now() - startTs;
                var pct     = Math.max( 0, Math.min( 100, elapsed / total * 100 ) );
                var fill    = el.querySelector( '.bb-sale-bar-fill' );
                if ( fill ) { fill.style.width = pct + '%'; }
            }
        }

        tick();
        setInterval( tick, 1000 );
    } );

    // ------------------------------------------------------------------
    // Related bundles carousel
    // ------------------------------------------------------------------

    bundleBossReady( function () {
        var viewport = document.querySelector( '.bb-related-viewport' );
        if ( ! viewport ) { return; }

        var track    = viewport.querySelector( '.bb-related-track' );
        var prevBtn  = document.querySelector( '.bb-related-prev' );
        var nextBtn  = document.querySelector( '.bb-related-next' );
        var cards    = track.querySelectorAll( '.bb-related-card' );
        if ( ! cards.length ) { return; }

        var cardEl    = cards[ 0 ];
        var cardW     = cardEl.offsetWidth + 14; // card width + gap
        var offset    = 0;

        function updateButtons() {
            var maxOffset = Math.max( 0, track.scrollWidth - viewport.offsetWidth );
            if ( prevBtn ) { prevBtn.disabled = offset <= 0; }
            if ( nextBtn ) { nextBtn.disabled = offset >= maxOffset - 1; }
        }

        if ( prevBtn ) {
            prevBtn.addEventListener( 'click', function () {
                offset = Math.max( 0, offset - cardW );
                track.style.transform = 'translateX(-' + offset + 'px)';
                updateButtons();
            } );
        }

        if ( nextBtn ) {
            nextBtn.addEventListener( 'click', function () {
                var maxOffset = Math.max( 0, track.scrollWidth - viewport.offsetWidth );
                offset = Math.min( maxOffset, offset + cardW );
                track.style.transform = 'translateX(-' + offset + 'px)';
                updateButtons();
            } );
        }

        updateButtons();
    } );

    // ------------------------------------------------------------------
    // A related card that adds in place: its strip becomes the added state.
    // WooCommerce answers an add by drawing a "View cart" link after the
    // button, which a theme (Storefront) paints as a full-width bar inside
    // our card. Here the strip itself turns into "✓ Added · View cart" and
    // goes to the cart, and WooCommerce's link is left out. Shop and
    // collection cards keep WooCommerce's own behaviour.
    // ------------------------------------------------------------------

    bundleBossReady( function () {
        var $ = window.jQuery;
        if ( ! $ || ! document.querySelector( '.bb-related-card--adds' ) ) { return; }

        function settle( btn ) {
            var card = btn && btn.closest ? btn.closest( '.bb-related-card--adds' ) : null;
            if ( ! card ) { return; }
            card.querySelectorAll( 'a.added_to_cart' ).forEach( function ( a ) {
                if ( a !== btn && a.parentNode ) { a.parentNode.removeChild( a ); }
            } );
            if ( btn.classList.contains( 'bb-related-cta--added' ) ) { return; }
            var state = document.createElement( 'span' );
            var go    = document.createElement( 'span' );
            state.className = 'bb-related-cta-state';
            go.className    = 'bb-related-cta-go';
            state.textContent = btn.getAttribute( 'data-bb-added' ) || '';
            go.textContent    = btn.getAttribute( 'data-bb-view' ) || '';
            btn.textContent = '';
            btn.appendChild( state );
            btn.appendChild( go );
            btn.classList.add( 'bb-related-cta--added' );
            // Now a link to the cart: WooCommerce's add no longer answers it.
            btn.classList.remove( 'ajax_add_to_cart', 'add_to_cart_button' );
            btn.removeAttribute( 'aria-label' );
            if ( btn.getAttribute( 'data-bb-cart' ) ) { btn.setAttribute( 'href', btn.getAttribute( 'data-bb-cart' ) ); }
        }

        $( document.body ).on( 'added_to_cart', function ( e, fragments, hash, $button ) {
            var btn = $button && $button[ 0 ];
            if ( ! btn ) { return; }
            settle( btn );
            // Again once WooCommerce's own handler has drawn its link.
            setTimeout( function () { settle( btn ); }, 0 );
        } );
    } );

} )();
