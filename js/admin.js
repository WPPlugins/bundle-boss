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
                        term:   $.trim( params.term || '' ),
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
    }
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

    // ── Attribute picker: open / close dropdown ───────────────────────

    function positionDropdown( $trigger, $dropdown ) {
        var rect      = $trigger[0].getBoundingClientRect();
        var dropH     = 280; // conservative max-height estimate
        var spaceBelow = window.innerHeight - rect.bottom;
        var openUp    = spaceBelow < dropH && rect.top > dropH;

        $dropdown.css( {
            position : 'fixed',
            left     : rect.left,
            width    : Math.max( rect.width, 200 ),
            top      : openUp ? 'auto'                       : rect.bottom + 4,
            bottom   : openUp ? window.innerHeight - rect.top + 4 : 'auto',
        } );
    }

    $container.on( 'click', '.bundle-boss-picker-trigger', function ( e ) {
        e.stopPropagation();
        var $trigger  = $( this );
        var $wrap     = $trigger.closest( '.bundle-boss-attr-picker-wrap' );
        var $dropdown = $wrap.find( '.bundle-boss-picker-dropdown' );
        var isOpen    = ! $dropdown.prop( 'hidden' );

        // Close all other open pickers first.
        $( '.bundle-boss-picker-dropdown' ).prop( 'hidden', true );
        $( '.bundle-boss-picker-trigger' ).removeClass( 'is-open' ).attr( 'aria-expanded', 'false' );

        if ( ! isOpen ) {
            positionDropdown( $trigger, $dropdown );
            $dropdown.prop( 'hidden', false );
            $trigger.addClass( 'is-open' ).attr( 'aria-expanded', 'true' );
            $dropdown.find( '.bundle-boss-picker-search' ).trigger( 'focus' );
        }
    } );

    // Reposition on scroll/resize so fixed dropdown tracks the trigger.
    $( window ).on( 'scroll resize', function () {
        $( '.bundle-boss-picker-trigger.is-open' ).each( function () {
            var $trigger  = $( this );
            var $wrap     = $trigger.closest( '.bundle-boss-attr-picker-wrap' );
            var $dropdown = $wrap.find( '.bundle-boss-picker-dropdown' );
            if ( ! $dropdown.prop( 'hidden' ) ) {
                positionDropdown( $trigger, $dropdown );
            }
        } );
    } );

    // Close all pickers when clicking outside.
    $( document ).on( 'click', function ( e ) {
        if ( ! $( e.target ).closest( '.bundle-boss-attr-picker-wrap' ).length ) {
            $( '.bundle-boss-picker-dropdown' ).prop( 'hidden', true );
            $( '.bundle-boss-picker-trigger' ).removeClass( 'is-open' ).attr( 'aria-expanded', 'false' );
        }
    } );

    // ── Attribute picker: search / filter options ────────────────────

    $container.on( 'input', '.bundle-boss-picker-search', function () {
        var term     = $( this ).val().toLowerCase().trim();
        var $options = $( this ).closest( '.bundle-boss-picker-dropdown' ).find( '.bundle-boss-option' );
        $options.each( function () {
            var label = $( this ).find( '.bundle-boss-option-label' ).text().toLowerCase();
            $( this ).toggle( ! term || label.indexOf( term ) !== -1 );
        } );
    } );

    // ── Attribute picker: toggle option + update trigger status ──────

    $container.on( 'change', '.bundle-boss-option input[type="checkbox"]', function () {
        var $option  = $( this ).closest( '.bundle-boss-option' );
        var $wrap    = $option.closest( '.bundle-boss-attr-picker-wrap' );
        var $status  = $wrap.find( '.bundle-boss-picker-status' );
        var $checked = $wrap.find( '.bundle-boss-picker-dropdown input[type="checkbox"]:checked' );

        $option.toggleClass( 'is-checked', $( this ).is( ':checked' ) );

        var count = $checked.length;
        if ( count > 0 ) {
            $status.text( count + ' selected' ).addClass( 'has-selection' );
        } else {
            $status.text( bundleBossAdmin.i18n.all || 'all' ).removeClass( 'has-selection' );
        }
    } );

    // ── Validate: max qty must be >= min qty ─────────────────────────

    $container.on( 'change', '.bundle-boss-min-qty', function () {
        var $row    = $( this ).closest( '.bundle-boss-item-row' );
        var $maxQty = $row.find( '.bundle-boss-max-qty' );
        var minVal  = parseInt( $( this ).val(), 10 ) || 1;
        // Keep Maximum at or above the quantity; a blank Maximum means no limit.
        if ( '' !== $.trim( $maxQty.val() ) && parseInt( $maxQty.val(), 10 ) < minVal ) {
            $maxQty.val( minVal );
        }
        $maxQty.attr( 'min', minVal );
    } );

    // ── Bundle Pricing: pricing mode toggle ──────────────────────────

    function applyPricingMode() {
        var mode = $( '#_bundle_pricing_mode' ).val() || 'discount';
        $( '.bb-show-if-mode-discount' ).toggle( mode === 'discount' );
        $( '.bb-show-if-mode-amount' ).toggle( mode === 'amount' );
        $( '.bb-show-if-mode-fixed' ).toggle( mode === 'fixed' );
        // A fixed-price bundle must carry a price or it would sell for nothing,
        // so require the field while it is the active (visible) mode.
        $( '#_bundle_fixed_price' ).prop( 'required', mode === 'fixed' );
    }

    if ( $( '#_bundle_pricing_mode' ).length ) {
        applyPricingMode();
        $( '#_bundle_pricing_mode' ).on( 'change', applyPricingMode );
    }

    // ── Bundle Pricing: stock cap toggle ─────────────────────────────

    $( '#_bundle_manage_stock' ).on( 'change', function () {
        $( '#bundle-boss-stock-cap-wrap' ).toggle( $( this ).is( ':checked' ) );
    } );

    // ── Bundle Pricing: tier add / remove ────────────────────────────

    var tierIndex = $( '#bundle-boss-tiers .bundle-boss-tier-row' ).length;

    $( '#bundle-boss-add-tier' ).on( 'click', function () {
        var $row = $( [
            '<div class="bundle-boss-tier-row">',
            '<span>' + ( window.bundleBossAdmin_i18n_buy || 'Buy' ) + '</span>',
            '<input type="number" name="_bundle_price_tiers[' + tierIndex + '][min_qty]" value="2" min="2" step="1" class="bundle-boss-tier-qty">',
            '<span>' + ( window.bundleBossAdmin_i18n_orMore || 'or more:' ) + '</span>',
            '<input type="number" name="_bundle_price_tiers[' + tierIndex + '][discount_pct]" value="15" min="0" max="100" step="0.01" class="bundle-boss-tier-pct">',
            '<span>%</span>',
            '<button type="button" class="bb-row-trash bundle-boss-remove-tier" aria-label="Remove tier" title="Remove tier"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>',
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

    // ── Nameless-publish guard ───────────────────────────────────────
    // Core refuses to save a post whose title, content and excerpt are ALL
    // empty, and the classic editor gives no feedback: the screen reloads and
    // everything configured in the panels is gone. A bundle's content IS its
    // items, so stop the submit up front and say what to do.
    $( 'form#post' ).on( 'submit', function ( e ) {
        if ( $( '#product-type' ).val() !== 'bundle' ) { return; }
        if ( $.trim( $( '#title' ).val() || '' ) ) { return; }
        var body = $( '#content' ).length ? ( window.tinyMCE && tinyMCE.get( 'content' ) && ! tinyMCE.get( 'content' ).isHidden()
            ? tinyMCE.get( 'content' ).getContent( { format: 'text' } )
            : $( '#content' ).val() ) : '';
        if ( $.trim( body || '' ) || $.trim( $( '#excerpt' ).val() || '' ) ) { return; } // core will accept it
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
