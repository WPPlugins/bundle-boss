jQuery( function ( $ ) {
    'use strict';

    var $container = $( '#bundle-boss-items' );
    var rowIndex   = $container.find( '.bundle-boss-item-row' ).length;

    // ── Select2 product search ────────────────────────────────────────

    function initProductSearch( $select ) {
        if ( typeof $.fn.select2 === 'undefined' ) { return; }
        $select.select2( {
            ajax: {
                url:      bundleBossAdmin.ajaxUrl,
                dataType: 'json',
                delay:    250,
                data: function ( params ) {
                    return {
                        action: 'bundle_boss_search_products',
                        nonce:  bundleBossAdmin.nonce,
                        term:   String( params.term || '' ).trim(),
                        page:   params.page || 1,
                    };
                },
                processResults: function ( response ) {
                    var data = ( response.success && response.data ) || {};
                    return {
                        results:    data.results || [],
                        pagination: { more: !! data.more },
                    };
                },
                cache: true,
            },
            minimumInputLength: 2,
            placeholder:        bundleBossAdmin.i18n.searchProduct || 'Search for a product…',
            width:              '100%',
        } );

        // Backspace on a chip should just remove it. Stock Select2 also dumps
        // the chip's label into the search box and queries it ("No results
        // found"), so clear the field after the removal settles.
        $select.on( 'select2:unselect', function () {
            window.setTimeout( function () {
                $select.next( '.select2' ).find( '.select2-search__field' )
                    .val( '' ).trigger( 'input' );
                $select.select2( 'close' );
            }, 0 );
        } );
    }

    // Init Select2 on all existing rows on page load.
    $container.find( '.bundle-boss-product-search' ).each( function () {
        initProductSearch( $( this ) );
    } );

    // ── Variable-only controls ───────────────────────────────────────
    // "Multiple items" (and the colour-tile picker) only do anything for a
    // variable product bought in quantity. Keep them out of sight until the
    // bundle actually has one, so a simple bundle is never asked about them.
    function refreshVariableState() {
        var hasVar = $container.find( '.bundle-boss-allowed-variations-wrap' )
            .not( '.is-empty' ).length > 0;
        $( '#bundle_items_data' ).toggleClass( 'bb-has-variable', hasVar );
        refreshUnitsBlock();
    }

    // "Show repeated items as" sets the per-unit pickers of a product row and
    // of a Pick one slot, and what a Gallery, Accordion or Order pad box opens
    // each product to: the table for Table, the quantity grid for the rest.
    // Pick many adds simple products as they are, and a Simple-look box has no
    // rows to open, so neither reads it. When nothing reads it, show the choice
    // as idle. Every choice stays on offer whatever the bundle holds, and
    // nothing here changes what the shop chose.
    function refreshUnitsBlock() {
        var $rows    = $container.find( '.bundle-boss-item-row' );
        var $boxes   = $rows.filter( '.bb-mode-box' );
        var hasRows  = $boxes.filter( function () {
            var look = $( this ).find( '.bb-lookpick input:checked' ).val();
            return !! look && 'simple' !== look;
        } ).length > 0;
        var hasUnits = $rows.not( '.bb-mode-box, .bb-mode-many' ).find( '.bundle-boss-allowed-variations-wrap' )
            .not( '.is-empty' ).length > 0;
        $( '.bb-disp-units' ).toggleClass( 'is-idle', $boxes.length > 0 && ! hasRows && ! hasUnits );
    }
    $( document ).on( 'click', 'a[href="#bundle_display_data"]', refreshUnitsBlock );
    $( document ).on( 'change', '.bb-lookpick input', refreshUnitsBlock );
    refreshVariableState();

    // ── Sortable rows ────────────────────────────────────────────────

    if ( $container.length && typeof $.fn.sortable !== 'undefined' ) {
        $container.sortable( {
            handle:      '.bundle-boss-item-handle',
            items:       '.bundle-boss-item-row',
            axis:        'y',
            placeholder: 'bundle-boss-sort-placeholder',
            forcePlaceholderSize: true,
            tolerance:   'pointer',
            start: function ( e, ui ) {
                ui.placeholder.height( ui.item.outerHeight() );
            },
        } );
    }

    // ── Add row ──────────────────────────────────────────────────────

    $( '#bundle-boss-add-item' ).on( 'click', function () {
        var template = document.getElementById( 'bundle-boss-row-template' );
        var html     = template.innerHTML.replace( /__INDEX__/g, rowIndex );
        var $row     = $( html );
        $container.append( $row );
        initProductSearch( $row.find( '.bundle-boss-product-search' ) );
        $( document.body ).trigger( 'init_tooltips' ); // help tips in the new row
        rowIndex++;
    } );

    // ── Remove row ───────────────────────────────────────────────────

    $container.on( 'click', '.bundle-boss-remove-item', function () {
        var $row = $( this ).closest( '.bundle-boss-item-row' );
        // Confirm only when the row holds something worth losing (a chosen
        // product, or a choice slot with products picked), so adding and
        // clearing blank rows stays friction-free.
        var hasContent = !! $row.find( '.bundle-boss-product-select' ).val()
            || ( $row.find( '.bundle-boss-choice-products' ).val() || [] ).length > 0;
        if ( hasContent && ! window.confirm(
            ( bundleBossAdmin.i18n && bundleBossAdmin.i18n.confirmRemove ) ||
            'Remove this item from the bundle?'
        ) ) {
            return;
        }
        $row.remove();
        refreshVariableState();
    } );

    // ── Per-row "more options" fold ──────────────────────────────────
    // The row shows product + Qty; everything else (max, optional, hide
    // image, option style, restrict options, personalisation) lives behind
    // this toggle, so a plain row stays a plain row.
    $container.on( 'click', '.bb-row-more', function () {
        var $extra = $( this ).closest( '.bundle-boss-item-row' ).find( '.bb-row-extra' );
        var show   = $extra.prop( 'hidden' ); // hidden now → reveal it
        $extra.prop( 'hidden', ! show );
        $( this ).attr( 'aria-expanded', show ? 'true' : 'false' )
                 .toggleClass( 'is-open', show );
    } );

    // ── Per-row note for shoppers: count, preview and the row's Note chip ──
    $container.on( 'input', '.bundle-boss-item-note', function () {
        var $row  = $( this ).closest( '.bundle-boss-item-row' );
        var text  = String( this.value || '' ).trim();
        var max   = parseInt( this.getAttribute( 'maxlength' ), 10 ) || 250;
        $row.find( '.bb-note-count' ).text( this.value.length + ' / ' + max )
            .toggleClass( 'is-long', this.value.length > 120 );
        $row.find( '.bb-note-preview-text' ).text( text );
        $row.find( '.bb-note-preview' ).prop( 'hidden', '' === text );
        $row.find( '.bb-row-notechip' ).prop( 'hidden', '' === text );
    } );

    // ── Per-row option restrictions: dim a set's options when it's off ──
    $container.on( 'change', '.bb-optrx-on', function () {
        $( this ).closest( '.bb-optrx-set' ).toggleClass( 'is-off', ! this.checked );
    } );

    // ── Load allowed-options UI when product changes ─────────────────

    $container.on( 'change', '.bundle-boss-product-select', function () {
        var $row      = $( this ).closest( '.bundle-boss-item-row' );
        var index     = $row.data( 'index' );
        var productId = $( this ).val();
        var $wrap     = $row.find( '.bundle-boss-allowed-variations-wrap' );
        var $display  = $row.find( '.bundle-boss-display-label' );

        if ( ! productId ) {
            $wrap.html( '' ).addClass( 'is-empty' );
            $display.removeClass( 'is-hidden' );
            refreshVariableState();
            return;
        }

        $.post( bundleBossAdmin.ajaxUrl, {
            action:     'bundle_boss_get_variations_ui',
            nonce:      bundleBossAdmin.nonce,
            product_id: productId,
            index:      index,
        }, function ( response ) {
            if ( response.success ) {
                var html = response.data.html || '';
                // Simple products return no options UI — hide the empty box
                // and the (irrelevant) pills/dropdown display picker.
                $wrap.html( html ).toggleClass( 'is-empty', '' === html );
                $display.toggleClass( 'is-hidden', '' === html );
                refreshVariableState();
            }
        } );
    } );

    // ── Options offered: one quiet line per attribute, an inline
    //    checklist on demand (the approved mockup pattern) ─────────────

    function bbAttrRepaint( $wrap ) {
        var i18n  = ( window.bundleBossAdmin && bundleBossAdmin.i18n ) || {};
        var $sum  = $wrap.find( '.bb-attr-sum' ).first();
        var $all  = $wrap.find( '.bb-checkgrid input[type="checkbox"]' );
        var count = $all.filter( ':checked' ).length;
        var total = $all.length;

        // An option-set block can switch the whole set off for this bundle.
        var $setOn = $wrap.find( '.bb-optrx-on' );
        if ( $setOn.length && ! $setOn.is( ':checked' ) ) {
            $wrap.addClass( 'is-off' );
            $sum.text( i18n.offeredNone || 'Not offered in this bundle.' ).addClass( 'is-limited' );
            return;
        }
        $wrap.removeClass( 'is-off' );

        // None ticked = no restriction stored = everything offered, so both
        // ends of the scale read as "All N offered".
        if ( count > 0 && count < total ) {
            $sum.text( ( i18n.offeredOf || '%1$d of %2$d offered' )
                .replace( '%1$d', count ).replace( '%2$d', total ) )
                .addClass( 'is-limited' );
        } else {
            $sum.text( ( i18n.offeredAll || 'All %d offered' ).replace( '%d', total ) )
                .removeClass( 'is-limited' );
        }
    }

    $container.on( 'click', '.bb-attr-change', function () {
        var i18n   = ( window.bundleBossAdmin && bundleBossAdmin.i18n ) || {};
        var $wrap  = $( this ).closest( '.bb-attr-wrap' );
        var $panel = $wrap.find( '.bb-attr-panel' ).first();
        var open   = ! $panel.prop( 'hidden' );
        $panel.prop( 'hidden', open );
        $( this ).text( open ? ( i18n.change || 'Change' ) : ( i18n.done || 'Done' ) );
        if ( ! open ) {
            $panel.find( '.bb-attr-search' ).trigger( 'focus' );
        }
    } );

    $container.on( 'input', '.bb-attr-search', function () {
        var term = $( this ).val().toLowerCase().trim();
        $( this ).closest( '.bb-attr-panel' ).find( '.bb-checkgrid label' ).each( function () {
            $( this ).toggle( ! term || $( this ).text().toLowerCase().indexOf( term ) !== -1 );
        } );
    } );

    $container.on( 'change', '.bb-attr-wrap input[type="checkbox"]', function () {
        bbAttrRepaint( $( this ).closest( '.bb-attr-wrap' ) );
    } );

    $container.on( 'click', '.bb-picker-all, .bb-picker-none', function () {
        var on    = $( this ).hasClass( 'bb-picker-all' );
        var $wrap = $( this ).closest( '.bb-attr-wrap' );
        $wrap.find( '.bb-checkgrid input[type="checkbox"]' ).prop( 'checked', on );
        bbAttrRepaint( $wrap );
    } );

    // ── Validate: max qty must be >= min qty ─────────────────────────

    $container.on( 'change', '.bundle-boss-min-qty', function () {
        var $row    = $( this ).closest( '.bundle-boss-item-row' );
        var $maxQty = $row.find( '.bundle-boss-max-qty' );
        var minVal  = parseInt( $( this ).val(), 10 ) || 1;
        // Keep Maximum at or above the quantity; a blank Maximum means no limit.
        if ( '' !== String( $maxQty.val() || '' ).trim() && parseInt( $maxQty.val(), 10 ) < minVal ) {
            $maxQty.val( minVal );
        }
        $maxQty.attr( 'min', minVal );
    } );

    // ── The row's quantity chip mirrors the fold's inputs ────────────

    function bbPaintQtyChip( $row ) {
        var $chip = $row.find( '.bb-row-qtychip' ).first();
        if ( ! $chip.length ) { return; }
        var i18n   = ( window.bundleBossAdmin && bundleBossAdmin.i18n ) || {};
        var min    = parseInt( $row.find( '.bundle-boss-min-qty' ).first().val(), 10 ) || 1;
        var maxRaw = String( $row.find( '.bundle-boss-max-qty' ).first().val() || '' ).trim();
        var max    = parseInt( maxRaw, 10 ) || 0;
        var text;
        if ( max > 0 && max === min ) {
            text = ( i18n.chipQty || 'Qty %d' ).replace( '%d', min );
        } else if ( max > 0 ) {
            text = ( i18n.chipRange || '%1$d to %2$d' ).replace( '%1$d', min ).replace( '%2$d', max );
        } else {
            text = ( i18n.chipMin || '%d or more' ).replace( '%d', min );
        }
        $chip.text( text );
    }
    $container.on( 'change input', '.bundle-boss-min-qty, .bundle-boss-max-qty', function () {
        bbPaintQtyChip( $( this ).closest( '.bundle-boss-item-row' ) );
    } );

    // ── Bundle Pricing: pricing mode toggle ──────────────────────────

    function applyPricingMode() {
        var mode = $( '#_bundle_pricing_mode' ).val() || 'discount';
        $( '.bb-show-if-mode-discount' ).toggle( mode === 'discount' );
        $( '.bb-show-if-mode-amount' ).toggle( mode === 'amount' );
        $( '.bb-show-if-mode-fixed' ).toggle( mode === 'fixed' );
        $( '.bb-hide-if-mode-amount' ).toggle( mode !== 'amount' );
        // Hidden rows must not block the product form: a browser refuses to
        // submit with an invalid field it cannot show. Their limits step
        // aside with them and come back with them (the values still save).
        $( '.bb-hide-if-mode-amount input' ).each( function () {
            var $i = $( this );
            [ 'min', 'max' ].forEach( function ( k ) {
                if ( mode === 'amount' && $i.attr( k ) !== undefined ) { $i.attr( 'data-bb-' + k, $i.attr( k ) ).removeAttr( k ); }
                else if ( mode !== 'amount' && $i.attr( 'data-bb-' + k ) !== undefined ) { $i.attr( k, $i.attr( 'data-bb-' + k ) ).removeAttr( 'data-bb-' + k ); }
            } );
        } );
        $( '.bb-pm-hint [data-mode]' ).each( function () {
            $( this ).prop( 'hidden', $( this ).data( 'mode' ) !== mode );
        } );
        // A fixed-price bundle must carry a price or it would sell for nothing,
        // so require the field while it is the active (visible) mode.
        $( '#_bundle_fixed_price' ).prop( 'required', mode === 'fixed' );
    }

    if ( $( '#_bundle_pricing_mode' ).length ) {
        applyPricingMode();
        $( '#_bundle_pricing_mode' ).on( 'change', applyPricingMode );
    }

    // ── A fixed price over a count the shopper chooses ───────────────
    // includes/fixed-range.php draws the line; this keeps it true as the
    // rows and the price change. The ways out only fill in the form: nothing
    // changes until the shop saves.

    function bbRangeRows() {
        var rows = [];
        $( '#bundle-boss-items .bundle-boss-item-row' ).each( function () {
            var $r   = $( this );
            var mode = $r.find( '.bundle-boss-select-mode' ).val() || '';
            // Pick many is charged on top; a box sold by sizes counts by size.
            if ( 'many' === mode || ( 'box' === mode && String( $r.find( '[name$="[box_sizes]"]' ).val() || '' ).trim() ) ) { return; }
            rows.push( {
                $r: $r,
                min: Math.max( 0, parseInt( $r.find( '.bundle-boss-min-qty' ).val(), 10 ) || 0 ),
                max: Math.max( 0, parseInt( $r.find( '.bundle-boss-max-qty' ).val(), 10 ) || 0 ),
                skip: $r.find( '[name$="[optional]"]' ).is( ':checked' )
            } );
        } );
        return rows;
    }

    function bbRangeMoney( n, $w ) {
        var dp    = parseInt( $w.data( 'dp' ), 10 ) || 0;
        var parts = n.toFixed( dp ).split( '.' );
        parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, String( $w.data( 'thou' ) || '' ) );
        return String( $w.data( 'fmt' ) || '%s' ).replace( '%s', parts.join( String( $w.data( 'dec' ) || '.' ) ) );
    }

    function bbFixedRange() {
        var $w = $( '.bb-range-warn' );
        if ( ! $w.length ) { return; }
        var rows = bbRangeRows(), lo = 0, hi = 0, open = false;
        rows.forEach( function ( r ) {
            lo += r.skip ? 0 : r.min;
            if ( 0 === r.max ) { open = true; } else { hi += Math.max( r.min, r.max ); }
        } );
        var max   = open ? 0 : hi;
        var price = parseFloat( String( $( '#_bundle_fixed_price' ).val() || '' ).replace( ',', '.' ) ) || 0;
        var key   = price.toFixed( 2 ) + '|' + lo + '|' + max;
        var flag  = rows.length && ! ( max > 0 && max === lo );
        $w.data( 'key', key ).prop( 'hidden', ! flag || key === String( $( 'input[name="_bundle_fixed_range_ok"]' ).val() ) );
        if ( ! flag ) { return; }
        var money = bbRangeMoney( price, $w );
        $w.find( '.bb-range-say' ).text( open
            ? String( $w.data( 'say-open' ) ).replace( '%1$s', money ).replace( '%2$d', lo )
            : String( $w.data( 'say-range' ) ).replace( '%1$s', money ).replace( '%2$d', lo ).replace( '%3$d', max ) );
        $w.find( '.bb-range-require' ).prop( 'hidden', open ).text( String( $w.data( 'say-require' ) ).replace( '%d', max ) );
    }

    if ( $( '.bb-range-warn' ).length ) {
        bbFixedRange();
        $( document ).on( 'input change', '#bundle-boss-items .bundle-boss-min-qty, #bundle-boss-items .bundle-boss-max-qty, #bundle-boss-items [name$="[optional]"], #bundle-boss-items .bundle-boss-select-mode, #_bundle_fixed_price', bbFixedRange );
        if ( window.MutationObserver && document.getElementById( 'bundle-boss-items' ) ) {
            new MutationObserver( bbFixedRange ).observe( document.getElementById( 'bundle-boss-items' ), { childList: true } );
        }
        // Always the most: every row's Qty up to its Up to, none skipped.
        $( document ).on( 'click', '.bb-range-require', function () {
            bbRangeRows().forEach( function ( r ) {
                if ( r.max > 0 && r.min !== r.max ) { r.$r.find( '.bundle-boss-min-qty' ).val( r.max ).trigger( 'change' ); }
                if ( r.skip ) { r.$r.find( '[name$="[optional]"]' ).prop( 'checked', false ).trigger( 'change' ); }
            } );
            bbFixedRange();
        } );
        // Price each item: the chosen items added up, with the percentage off.
        $( document ).on( 'click', '.bb-range-each', function () {
            var $seg = $( '#_bundle_pricing_mode' ).prev( '.bb-seg' ).find( 'button[data-value="discount"]' );
            if ( $seg.length ) { $seg.trigger( 'click' ); } else { $( '#_bundle_pricing_mode' ).val( 'discount' ).trigger( 'change' ); }
            $( '#_bundle_discount' ).trigger( 'focus' );
        } );
        // Intended: kept for these numbers; a change of price or count asks again.
        $( document ).on( 'click', '.bb-range-ok', function () {
            $( 'input[name="_bundle_fixed_range_ok"]' ).val( String( $( '.bb-range-warn' ).data( 'key' ) || '' ) );
            bbFixedRange();
        } );
    }

    // "Prices on choices": the line under the buttons follows the one pressed.
    // Hidden reads differently on a fixed price that charges the customer's
    // picks on top: those keep their price.
    function applyChoicePricesHint() {
        var says = $( '#_bundle_choice_prices' ).val();
        if ( 'hide' === says && 'fixed' === $( '#_bundle_pricing_mode' ).val() && 'picks' === $( '#_bundle_option_bump_mode' ).val() ) {
            says = 'hide-picks';
        }
        $( '.bb-cp-hint [data-says]' ).each( function () {
            $( this ).prop( 'hidden', $( this ).data( 'says' ) !== says );
        } );
    }
    $( document ).on( 'change', '#_bundle_choice_prices, #_bundle_pricing_mode, #_bundle_option_bump_mode', applyChoicePricesHint );
    // "Every bundle costs more than its fixed price" speaks of Customer picks
    // on top on a fixed price: switched away from either, it goes at once
    // rather than waiting for Save, and comes back if switched back.
    $( document ).on( 'change', '#_bundle_pricing_mode, #_bundle_option_bump_mode', function () {
        var picks = 'fixed' === $( '#_bundle_pricing_mode' ).val() && 'picks' === $( '#_bundle_option_bump_mode' ).val();
        $( '.bb-picks-cost-notice' ).toggle( picks );
    } );
    // "Option extra charges": the same.
    $( document ).on( 'change', '#_bundle_option_bump_mode', function () {
        var says = $( this ).val();
        $( '.bb-ob-hint [data-says]' ).each( function () {
            $( this ).prop( 'hidden', $( this ).data( 'says' ) !== says );
        } );
    } );

    // ── Bundle Pricing: stock cap toggle ─────────────────────────────

    $( '#_bundle_manage_stock' ).on( 'change', function () {
        $( '#bundle-boss-stock-cap-wrap' ).toggle( $( this ).is( ':checked' ) );
    } );

    // ── Bundle Pricing: tier add / remove ────────────────────────────

    var tierIndex = $( '#bundle-boss-tiers .bundle-boss-tier-row' ).length;

    $( '#bundle-boss-add-tier' ).on( 'click', function () {
        var i18n = ( window.bundleBossAdmin && bundleBossAdmin.i18n ) || {};
        var $row = $( [
            '<div class="bundle-boss-tier-row">',
            '<span>' + ( i18n.tierFrom || 'From' ) + '</span>',
            '<input type="number" name="_bundle_price_tiers[' + tierIndex + '][min_qty]" value="2" min="2" step="1" class="bundle-boss-tier-qty">',
            '<span>' + ( i18n.tierItems || 'bundles,' ) + '</span>',
            '<input type="number" name="_bundle_price_tiers[' + tierIndex + '][discount_pct]" value="15" min="0" max="100" step="any" class="bundle-boss-tier-pct">',
            '<span>' + ( i18n.tierOff || '% off' ) + '</span>',
            '<button type="button" class="bb-row-trash bundle-boss-remove-tier" aria-label="Remove this bulk discount" title="Remove this bulk discount"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>',
            '</div>',
        ].join( '' ) );
        $( '#bundle-boss-tiers' ).append( $row );
        tierIndex++;
    } );

    $( '#bundle-boss-tiers' ).on( 'click', '.bundle-boss-remove-tier', function () {
        $( this ).closest( '.bundle-boss-tier-row' ).remove();
    } );

    // ── Sale Period datetime pickers (flatpickr) ─────────────────────

    if ( typeof flatpickr !== 'undefined' ) {
        $( '.bb-datetime-input' ).each( function () {
            flatpickr( this, {
                enableTime:      true,
                time_24hr:       true,
                dateFormat:      'Y-m-d\\TH:i', // matches the stored meta format
                altInput:        true,          // what the admin actually sees
                altFormat:       'j M Y, H:i',
                minuteIncrement: 5,
                allowInput:      true,
            } );
        } );
    }

    // ── Truncated-POST guard ─────────────────────────────────────────
    // Record how many item rows we submit, so the save can spot a POST that PHP
    // truncated under a low max_input_vars (a very large bundle silently drops
    // trailing fields). A mismatch warns the merchant instead of quietly
    // overwriting the bundle with a partial set.
    $( 'form#post' ).on( 'submit', function () {
        $( '#bundle_items_count' ).val( $container.find( '.bundle-boss-item-row' ).length );
    } );

    // ── One field for the whole bundle ───────────────────────────────
    // Every option of every question on every slot is its own field, so a big
    // bundle passes the server's max_input_vars and PHP silently drops what
    // comes last (the Other product options rules among it) while the rest
    // saves. Pack every bundle_items field into one JSON field instead; the
    // save unpacks it (bundle_boss_unpack_posted_items). Bound on the document
    // so it runs after every handler bound on the form itself, and only when
    // the submit is really going ahead. The field goes FIRST in the form, so
    // it is never the one a limit cuts off.
    $( document ).on( 'submit', 'form#post', function ( e ) {
        if ( e.isDefaultPrevented() || $( '#product-type' ).val() !== 'bundle' || ! window.FormData || ! window.JSON ) { return; }
        var form  = this;
        var pairs = [];
        new FormData( form ).forEach( function ( value, name ) {
            if ( name.indexOf( 'bundle_items[' ) === 0 && typeof value === 'string' ) { pairs.push( [ name, value ] ); }
        } );
        if ( ! pairs.length ) { return; }
        $( form ).find( '[name^="bundle_items["]' ).not( ':disabled' ).prop( 'disabled', true ).addClass( 'bb-packed-off' );
        $( form ).find( 'input[name="bundle_boss_items_packed"]' ).remove();
        $( '<input type="hidden" name="bundle_boss_items_packed">' ).val( JSON.stringify( pairs ) ).prependTo( form );
    } );
    // Back to this page from the browser's history: give the fields back.
    $( window ).on( 'pageshow', function () {
        $( 'form#post .bb-packed-off' ).prop( 'disabled', false ).removeClass( 'bb-packed-off' );
        $( 'form#post input[name="bundle_boss_items_packed"]' ).remove();
    } );

    // ── Nameless-publish guard ───────────────────────────────────────
    // Core refuses to save a post whose title, content and excerpt are ALL
    // empty, and the classic editor gives no feedback: the screen reloads and
    // everything configured in the panels is gone. A bundle's content IS its
    // items, so stop the submit up front and say what to do.
    $( 'form#post' ).on( 'submit', function ( e ) {
        if ( $( '#product-type' ).val() !== 'bundle' ) { return; }
        if ( String( $( '#title' ).val() || '' ).trim() ) { return; }
        var body = $( '#content' ).length ? ( window.tinyMCE && tinyMCE.get( 'content' ) && ! tinyMCE.get( 'content' ).isHidden()
            ? tinyMCE.get( 'content' ).getContent( { format: 'text' } )
            : $( '#content' ).val() ) : '';
        if ( String( body || '' ).trim() || String( $( '#excerpt' ).val() || '' ).trim() ) { return; } // core will accept it
        e.preventDefault();
        $( '#publish, #save-post' ).removeClass( 'disabled' ).prop( 'disabled', false );
        $( '#ajax-loading, .spinner' ).removeClass( 'is-active' );
        if ( ! $( '#bb-name-required' ).length ) {
            $( '<div id="bb-name-required" class="notice notice-error"><p></p></div>' )
                .find( 'p' ).text( ( bundleBossAdmin.i18n && bundleBossAdmin.i18n.nameFirst ) || 'Give the bundle a name before publishing.' ).end()
                .insertBefore( '#titlediv' );
        }
        $( 'html, body' ).animate( { scrollTop: 0 }, 150 );
        $( '#title' ).trigger( 'focus' );
    } );

} );

// ── Nav summaries: each bundle tab wears a live one-line state ──────────
// The left rail reads as a summary of the bundle: what is in it, how it is
// priced, what it offers on top. Painted from the panels' real fields and
// repainted on any change, so the lines count as you type. A tab with
// nothing to say shows no line at all.
jQuery( function ( $ ) {
    var $box = $( '#woocommerce-product-data' );
    if ( ! $box.length || ! $box.find( 'ul.wc-tabs li.bundle_items_options' ).length ) {
        return;
    }

    var i18n = ( window.bundleBossAdmin && bundleBossAdmin.i18n ) || {};
    function t( key, fallback ) { return i18n[ key ] || fallback; }
    // "5 products" in the language's own plural form: the server hands each
    // count's lines and which line 0-199 take (bundle_boss_count_forms); a
    // number from 200 up reads as 100 + its last two digits.
    function count( n, key, one, many ) {
        var c = i18n[ key ];
        if ( c && c.forms && c.idx ) {
            var line = c.forms[ +c.idx.charAt( n < 200 ? n : 100 + n % 100 ) ];
            if ( line ) { return line.replace( /%(?:1\$)?d/, n ); }
        }
        return n + ' ' + ( 1 === n ? one : many );
    }

    function sumEl( tabClass ) {
        var $a = $box.find( 'ul.wc-tabs li.' + tabClass + ' a' ).first();
        var $s = $a.find( '.bb-tab-sum' );
        if ( ! $s.length && $a.length ) {
            $s = $( '<span class="bb-tab-sum"></span>' ).appendTo( $a );
        }
        return $s;
    }

    function paintItems() {
        var rows    = $( '#bundle_items_data .bundle-boss-item-row' ).length;
        var choices = $( '#bundle_items_data .bundle-boss-choice-row' ).length;
        var fixed   = Math.max( 0, rows - choices );
        var parts   = [];
        if ( fixed )   { parts.push( count( fixed, 'sumProducts', 'product', 'products' ) ); }
        if ( choices ) { parts.push( count( choices, 'sumPicklists', 'pick list', 'pick lists' ) ); }
        sumEl( 'bundle_items_options' ).text( parts.join( ', ' ) );
    }

    function paintDisplay() {
        var parts  = [];
        var layout = String( $( '#_bundle_layout option:selected' ).text() || '' ).trim();
        if ( layout ) { parts.push( layout ); }
        var photo = $( '#_bundle_main_image_mode' ).val();
        if ( 'hide' === photo ) { parts.push( t( 'sumPhotoHidden', 'photo hidden' ) ); }
        sumEl( 'bundle_display_options' ).text( parts.join( ' · ' ) );
        // "New" beside the tab name while the two new layouts are new.
        var $tab = $box.find( 'ul.wc-tabs li.bundle_display_options a' ).first();
        if ( i18n.tabNew && $tab.length && ! $tab.find( '.bb-tab-new' ).length ) {
            $tab.find( '.bb-tab-sum' ).before( $( '<span class="bb-tab-new"></span>' ).text( i18n.tabNew ) );
        }
        // Photo row with things to choose shows as Slim list: say so under the cards.
        var $note = $( '#bundle_display_data .bb-layout-note[data-when="side"]' );
        $note.prop( 'hidden', ! ( 'side' === $( '#_bundle_layout' ).val() && '1' === String( $note.data( 'applies' ) ) ) );
    }

    function paintPricing() {
        var mode = $( '#_bundle_pricing_mode' ).val();
        var base = String( $( '#_bundle_pricing_mode option:selected' ).text() || '' ).trim();
        var v;
        if ( 'discount' === mode ) {
            v = parseFloat( $( '#_bundle_discount' ).val() );
            if ( v ) { base = v + '% ' + t( 'sumOff', 'off' ); }
        } else if ( 'fixed' === mode ) {
            v = parseFloat( $( '#_bundle_fixed_price' ).val() );
            if ( v ) { base = t( 'sumFixed', 'Fixed' ) + ' ' + v; }
        } else if ( 'amount' === mode ) {
            v = parseFloat( $( '#_bundle_discount_amount' ).val() );
            if ( v ) { base = v + ' ' + t( 'sumOff', 'off' ); }
        }
        var tiers = $( '#bundle-boss-tiers .bundle-boss-tier-row' ).length;
        var out   = base;
        // An amount off takes no bulk discount, so none is counted for it.
        if ( tiers && 'amount' !== mode ) { out += ' · ' + count( tiers, 'sumTiers', 'bulk discount', 'bulk discounts' ); }
        sumEl( 'bundle_pricing_options' ).text( out );
    }

    function paintPromotions() {
        // The quiet rows are the source of truth: names of the rows that are
        // on, then how many more exist. Falls back to nothing when the panel
        // has no rows (older layouts).
        var $rows = $( '#bundle_promotions_data .bb-qrow' ).not( '.is-pointer' );
        if ( ! $rows.length ) {
            sumEl( 'bundle_promotions_options' ).text( '' );
            return;
        }
        var names = [];
        $rows.filter( '.is-on' ).each( function () {
            names.push( $( this ).data( 'name' ) );
        } );
        var off = $rows.length - names.length;
        var out = '';
        if ( names.length ) {
            out = names.slice( 0, 2 ).join( ', ' ) + ( names.length > 2 ? ' +' + ( names.length - 2 ) : '' );
            if ( off ) { out += ' · ' + count( off, 'sumMore', 'more available', 'more available' ); }
        } else {
            out = t( 'sumNothingOn', 'Nothing on' ) + ' · ' + count( off, 'sumAvailable', 'available', 'available' );
        }
        sumEl( 'bundle_promotions_options' ).text( out );
    }

    var timer = null;
    function paintAll() {
        clearTimeout( timer );
        timer = setTimeout( function () {
            paintItems();
            paintDisplay();
            paintPricing();
            paintPromotions();
        }, 120 );
    }

    // Field edits, row add/remove clicks, select2 changes: one delegated net.
    $box.on( 'change input click', paintAll );
    paintAll();
} );

// ── Quiet feature rows (admin rethink) ──────────────────────────────────
// Edit unfolds the feature's real fields right under its row. The switch is
// either the feature's real enabled checkbox (dressed as the pill) or, for
// features whose on-ness is their data, a headless pill that disables the
// editor's fields so switching off genuinely saves as off — the values stay
// in the DOM, so switching back on restores them before saving.
jQuery( function ( $ ) {
    // Quiet rows live in Promotions, Pricing (Buy X, get Y) AND on the items
    // panel (compatibility rules), so the bindings cover the whole box.
    var $box = $( '#woocommerce-product-data' );
    if ( ! $box.length ) { return; }

    function swLabel( $row, on ) {
        var i18n = ( window.bundleBossAdmin && bundleBossAdmin.i18n ) || {};
        $row.find( '.bb-sw-lab' ).text( on ? ( i18n.swOn || 'On' ) : ( i18n.swOff || 'Off' ) );
    }

    $box.on( 'click', '.bb-qrow-edit', function () {
        var $btn  = $( this );
        var $edit = $btn.closest( '.bb-qrow' ).next( '.bb-qedit' );
        if ( ! $edit.length ) { return; }
        var open = ! $edit.prop( 'hidden' );
        // Promotions reads as one list, so it folds as one: opening a row's
        // editor closes the others (his call). Item-fold rows stay free.
        if ( ! open && $btn.closest( '#bundle_promotions_data' ).length ) {
            $( '#bundle_promotions_data .bb-qedit' ).not( $edit ).not( '[hidden]' ).each( function () {
                $( this ).prop( 'hidden', true );
                var $other = $( this ).prev( '.bb-qrow' ).find( '.bb-qrow-edit' );
                $other.text( $other.data( 'bb-orig' ) || $other.text() );
            } );
        }
        $edit.prop( 'hidden', open );
        $btn.data( 'bb-orig', $btn.data( 'bb-orig' ) || $btn.text() );
        $btn.text( open
            ? $btn.data( 'bb-orig' )
            : ( ( window.bundleBossAdmin && bundleBossAdmin.i18n.sumClose ) || 'Close' ) );
    } );

    // The whole row is the click target, not just the small Edit button.
    // Clicks that land on a control (the switch, the button, a link) keep
    // their own meaning; anywhere else on the row toggles the editor.
    $box.on( 'click', '.bb-qrow', function ( e ) {
        if ( $( e.target ).closest( 'button, a, input, select, label' ).length ) { return; }
        $( this ).find( '.bb-qrow-edit' ).first().trigger( 'click' );
    } );

    // The real-checkbox switch (gift, Buy X get Y): the checkbox posts as it
    // always has; the row look and the On/Off word follow it.
    $box.on( 'change', '.bb-qrow-toggle input[type="checkbox"], .bb-sw-shell input[type="checkbox"]', function () {
        var $row = $( this ).closest( '.bb-qrow' );
        $row.toggleClass( 'is-on', this.checked );
        swLabel( $row, this.checked );
    } );

    // The headless switch (countdown, related, rules, personalisation): off
    // disables the editor's posting fields (hidden markers stay, so saves
    // that need them still clear correctly); on re-enables them untouched.
    $box.on( 'click', 'button.bb-sw', function () {
        var $sw   = $( this );
        var $row  = $sw.closest( '.bb-qrow' );
        var $edit = $row.next( '.bb-qedit' );
        var on    = ! $sw.hasClass( 'is-on' );
        $sw.toggleClass( 'is-on', on ).attr( 'aria-pressed', on ? 'true' : 'false' );
        $row.toggleClass( 'is-on', on );
        swLabel( $row, on );
        if ( $edit.length ) {
            // Everything in the editor stops posting while off (flatpickr
            // turns its source input hidden, so hidden fields count too);
            // .bb-keep-posting marks the rare marker a save handler needs
            // to see to clear its feature (the rules "present" flag).
            $edit.toggleClass( 'is-off', ! on )
                .find( 'input, select, textarea' )
                .not( '.bb-keep-posting' )
                .prop( 'disabled', ! on );
            if ( on && $edit.prop( 'hidden' ) ) {
                // Switching a feature on invites setting it up.
                $row.find( '.bb-qrow-edit' ).trigger( 'click' );
            }
        }
    } );
} );

// ── Segmented controls that drive a hidden select ───────────────────────
// The select keeps its name and change events; the buttons set its value.
jQuery( function ( $ ) {
    $( document ).on( 'click', '.bb-seg button[data-value]', function () {
        var $b   = $( this );
        var $seg = $b.closest( '.bb-seg' );
        var $sel = $seg.siblings( 'select.bb-seg-carried' ).first();
        if ( ! $sel.length ) { $sel = $seg.parent().find( 'select.bb-seg-carried' ).first(); }
        $seg.find( 'button' ).removeClass( 'is-on' );
        $b.addClass( 'is-on' );
        if ( $sel.length ) { $sel.val( String( $b.data( 'value' ) ) ).trigger( 'change' ); }
    } );

    // A select marked bb-seg-auto grows a segment control from its own
    // options, so dynamic option lists (modules add choices) stay honest.
    // Exposed so repeaters (rules) can build segs for rows added later.
    function bbBuildSegs( ctx ) {
        $( ctx || document ).find( 'select.bb-seg-auto' ).not( '.bb-seg-carried' ).each( function () {
            var $sel = $( this );
            var $seg = $( '<span class="bb-seg"></span>' );
            $sel.find( 'option' ).each( function () {
                $( '<button type="button"></button>' )
                    .attr( 'data-value', this.value )
                    .text( $( this ).text() )
                    .toggleClass( 'is-on', this.selected )
                    .appendTo( $seg );
            } );
            $sel.addClass( 'bb-seg-carried' ).before( $seg );
        } );
    }
    bbBuildSegs( document );
    window.bundleBossBuildSegs = bbBuildSegs;

    // "Tiles show" only means anything while the Quantity grid is chosen.
    function applyTilesLine() {
        $( '.bb-tiles-line' ).toggle( 'grid' === $( '#_bundle_unit_layout' ).val() );
    }
    if ( $( '#_bundle_unit_layout' ).length && $( '.bb-tiles-line' ).length ) {
        applyTilesLine();
        $( document ).on( 'change', '#_bundle_unit_layout', applyTilesLine );
    }
} );

// ── The nav rail: group labels + native-tab summaries ───────────────────
// "Bundle" over our four tabs, "Product" over WooCommerce's own, and live
// one-liners under Inventory and Shipping, so the rail reads as a summary
// of the whole bundle. Bundles only; other product types keep a bare rail.
jQuery( function ( $ ) {
    var $tabs = $( '#woocommerce-product-data ul.wc-tabs' );
    if ( ! $tabs.length || ! $tabs.find( 'li.bundle_items_options' ).length ) { return; }
    var i18n = ( window.bundleBossAdmin && bundleBossAdmin.i18n ) || {};

    function paintGroups() {
        var isBundle = 'bundle' === $( 'select#product-type' ).val();
        $tabs.find( '.bb-tab-group' ).remove();
        if ( ! isBundle ) { return; }
        var $ours   = $tabs.find( 'li.bundle_items_options' ).first();
        var $native = $tabs.find( 'li' ).not( '.bb-tab-group' ).filter( function () {
            return $( this ).is( ':visible' ) && ! /bundle_(items|pricing|promotions|display|help)/.test( this.className );
        } ).first();
        if ( $ours.length ) {
            $( '<li class="bb-tab-group" aria-hidden="true">' + ( i18n.groupBundle || 'Bundle' ) + '</li>' ).insertBefore( $ours );
        }
        if ( $native.length ) {
            $( '<li class="bb-tab-group" aria-hidden="true">' + ( i18n.groupProduct || 'Product' ) + '</li>' ).insertBefore( $native );
        }
    }

    function nativeSum( li, text ) {
        var $a = $tabs.find( 'li.' + li + ' a' );
        if ( ! $a.length ) { return; }
        var $s = $a.find( '.bb-tab-sum' );
        if ( ! $s.length ) { $s = $( '<span class="bb-tab-sum"></span>' ).appendTo( $a ); }
        $s.text( text );
    }

    function paintNative() {
        if ( 'bundle' !== $( 'select#product-type' ).val() ) { return; }
        var stock = $( '#_stock_status' ).val();
        var inv   = 'outofstock' === stock ? ( i18n.sumOutOfStock || 'Out of stock' ) : ( i18n.sumInStock || 'In stock' );
        var cap   = String( $( '#_bundle_stock_cap' ).val() || '' ).trim();
        if ( cap ) { inv += ' · ' + ( i18n.sumCap || 'cap' ) + ' ' + cap; }
        nativeSum( 'inventory_options', inv );
        var w = String( $( '#_weight' ).val() || '' ).trim();
        nativeSum( 'shipping_options', w ? w + ' ' + ( ( window.bundleBossAdmin && bundleBossAdmin.weightUnit ) || '' ) : '' );
    }

    paintGroups();
    paintNative();
    $( 'select#product-type' ).on( 'change', function () {
        // WooCommerce re-shows tabs on type change; paint after it settles.
        setTimeout( function () { paintGroups(); paintNative(); }, 60 );
    } );
    $( '#woocommerce-product-data' ).on( 'change input', '#_stock_status, #_bundle_stock_cap, #_weight', paintNative );
} );

// ── Card-pickers that drive their select (admin rethink, slice 2) ───────
// The select keeps its name and its change events; the cards set its value
// and fire change, so saving, hydrating and every dependent toggle behave
// exactly as before. Without JavaScript the select simply stays visible.
jQuery( function ( $ ) {
    $( '.bb-selcards' ).each( function () {
        var $cards  = $( this );
        var $select = $( '#' + $cards.data( 'for' ) );
        if ( ! $select.length ) {
            $cards.remove();
            return;
        }
        $select.addClass( 'bb-select-carded' );
        function paint() {
            var v = $select.val();
            $cards.find( '.bb-selcard' ).each( function () {
                $( this ).toggleClass( 'is-on', String( $( this ).data( 'value' ) ) === String( v ) );
            } );
        }
        $cards.on( 'click', '.bb-selcard', function () {
            $select.val( $( this ).data( 'value' ) ).trigger( 'change' );
            paint();
        } );
        $select.on( 'change', paint );
        paint();
    } );
} );
