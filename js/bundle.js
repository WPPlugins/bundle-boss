( function () {
    'use strict';

    var cfg = window.bundleBoss || {};

    // ------------------------------------------------------------------
    // Price formatting
    // ------------------------------------------------------------------

    function formatPrice( amount ) {
        var decimals  = parseInt( cfg.decimals, 10 ) || 2;
        var decSep    = cfg.decimalSep   || '.';
        var thousSep  = cfg.thousandSep  || ',';
        var fmt       = cfg.priceFormat  || '%1$s%2$s';
        var symbol    = cfg.currencySymbol || '£';

        var fixed    = parseFloat( amount ).toFixed( decimals );
        var parts    = fixed.split( '.' );
        parts[0]     = parts[0].replace( /\B(?=(\d{3})+(?!\d))/g, thousSep );
        var priceStr = parts[0] + ( decimals ? decSep + parts[1] : '' );
        return fmt.replace( '%1$s', symbol ).replace( '%2$s', priceStr );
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
    // Update a single variable unit row.
    // Returns matched variation price (float) or null when incomplete.
    // ------------------------------------------------------------------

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

        function clearUnit() {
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
            priceEl.textContent = cfg.i18n.unavailable || 'Unavailable';
            hiddenId.value      = '';
            if ( stockEl ) { stockEl.style.display = 'none'; }
            if ( thumbEl ) { thumbEl.style.display = 'none'; }
            return null;
        }

        var price = parseFloat( match.display_price );
        priceEl.textContent = formatPrice( price );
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
    // Show / hide variable unit rows based on a qty spinner value.
    // Clears hidden units so they don't contribute to totals.
    // ------------------------------------------------------------------

    function applyVariableQty( unitsContainer, newQty ) {
        unitsContainer.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
            var idx = parseInt( unit.dataset.unit, 10 );
            if ( idx < newQty ) {
                unit.style.display = '';
            } else {
                unit.style.display = 'none';
                var hiddenId = unit.querySelector( '.bundle-variation-id' );
                if ( hiddenId ) { hiddenId.value = ''; }
                unit.querySelectorAll( '.bundle-attr-select' ).forEach( function ( s ) { s.value = ''; } );
                var priceEl = unit.querySelector( '.bundle-item-price' );
                if ( priceEl ) { priceEl.textContent = ''; }
                var stockEl = unit.querySelector( '.bundle-unit-stock' );
                if ( stockEl ) { stockEl.style.display = 'none'; }
            }
        } );
    }

    // ------------------------------------------------------------------
    // "All the same" helpers
    // ------------------------------------------------------------------

    function syncUnitsFromFirst( unitsContainer ) {
        var units = Array.from( unitsContainer.querySelectorAll( '.bundle-item-unit' ) );
        var first = units[ 0 ];
        if ( ! first ) { return; }

        var firstSelects = first.querySelectorAll( '.bundle-attr-select' );

        units.slice( 1 ).forEach( function ( unit ) {
            firstSelects.forEach( function ( src ) {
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

    // "Apply to the rest": copy a unit's attribute picks (and, via the Builder's
    // copier seam, its menu/tick-box personalisation) onto the other visible
    // units. Unique fields (names, messages, uploads) are left untouched. Unlike
    // "All the same" this is a one-time copy; the other units stay editable.
    function applyUnitToRest( sourceUnit ) {
        var container = sourceUnit.closest( '.bundle-item-units' );
        if ( ! container ) { return; }
        var srcSelects = sourceUnit.querySelectorAll( '.bundle-attr-select' );
        container.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
            if ( unit === sourceUnit || unit.style.display === 'none' || unit.classList.contains( 'bb-unit-synced' ) ) {
                return;
            }
            srcSelects.forEach( function ( src ) {
                var tgt = unit.querySelector( '.bundle-attr-select[data-attribute="' + src.dataset.attribute + '"]' );
                if ( ! tgt ) { return; }
                tgt.value = src.value;
                var wrap = unit.querySelector( '.bb-chips[data-for-select="' + src.dataset.attribute + '"]' );
                if ( wrap ) {
                    wrap.querySelectorAll( '.bb-chip' ).forEach( function ( chip ) {
                        var on = src.value !== '' && chip.dataset.value === src.value;
                        chip.classList.toggle( 'is-selected', on );
                        chip.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
                    } );
                }
                tgt.dispatchEvent( new Event( 'change', { bubbles: true } ) );
            } );
            ( window.bundleBossUnitCopiers || [] ).forEach( function ( copier ) {
                try { copier( sourceUnit, unit ); } catch ( err ) {}
            } );
        } );
        var form = sourceUnit.closest( '#bundle-boss-form' );
        if ( form ) { recalcTotal( form ); }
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
            var key = ( row.name || '' ) + '' + ( row.label || '' ) + '' +
                ( row.addon && row.addon.note ? row.addon.note : '' );
            if ( Object.prototype.hasOwnProperty.call( seen, key ) ) {
                var g = out[ seen[ key ] ];
                g._count = ( g._count || 1 ) + 1;
                g.price  = ( g.price || 0 ) + ( row.price || 0 );
                if ( g.addon && row.addon ) {
                    g.addon = { note: g.addon.note, fee: ( g.addon.fee || 0 ) + ( row.addon.fee || 0 ) };
                }
            } else {
                seen[ key ] = out.length;
                out.push( Object.assign( {}, row ) );
            }
        } );
        return out;
    }

    function renderRecap( form, rows ) {
        var recap = form.querySelector( '.bb-build-recap' );
        if ( ! recap ) { return; }

        var list = recap.querySelector( '.bb-recap-list' );
        list.textContent = '';
        rows = groupRecapRows( rows );
        rows.forEach( function ( row ) {
            if ( ! row.isAddon ) {
                var li    = document.createElement( 'li' );
                var name  = document.createElement( 'span' );
                var price = document.createElement( 'span' );
                name.className    = 'bb-recap-name';
                price.className   = 'bb-recap-price';
                var recapBase     = row.label ? row.name + ' · ' + row.label : row.name;
                name.textContent  = row._count > 1 ? recapBase + ' ×' + row._count : recapBase;
                price.textContent = formatPrice( row.price );
                li.appendChild( name );
                li.appendChild( price );
                list.appendChild( li );
            }

            // Personalisation, attributed to the line it belongs to.
            if ( row.addon && row.addon.note ) {
                var sub    = document.createElement( 'li' );
                var sname  = document.createElement( 'span' );
                var sprice = document.createElement( 'span' );
                sub.className    = 'bb-recap-addon-row';
                sname.className  = 'bb-recap-name';
                sprice.className = 'bb-recap-price';
                sname.textContent  = row.addon.note;
                sprice.textContent = row.addon.fee > 0 ? '+' + formatPrice( row.addon.fee ) : '';
                sub.appendChild( sname );
                sub.appendChild( sprice );
                list.appendChild( sub );
            }
        } );

        recap.hidden = ! rows.length;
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
        form.dispatchEvent( new CustomEvent( 'bundle_boss:build_changed', {
            bubbles: true,
            detail:  {
                version:     1,
                bundleId:    parseInt( form.dataset.productId, 10 ),
                complete:    complete,
                pricingMode: ( form.dataset.pricingMode === 'fixed' || form.dataset.pricingMode === 'amount' ) ? form.dataset.pricingMode : 'discount',
                discountPct: parseFloat( form.dataset.discount ) || 0,
                subtotal:    subtotal,
                total:       total,
                items:       collectBuildItems( form ),
            },
        } ) );
    }

    // ------------------------------------------------------------------
    // Recalculate running total across the whole form.
    // Enables / disables the submit button.
    // ------------------------------------------------------------------

    // Per-element add-on extras (Builder personalisation): a fee + a short note
    // of what was entered, attributed to the unit/item it belongs to so the
    // recap explains the total. Empty by default, so a plain bundle is unaffected.
    function extrasFor( providers, el ) {
        var fee = 0, notes = [];
        ( providers || [] ).forEach( function ( fn ) {
            var r = fn( el );
            if ( r ) {
                var f = parseFloat( r.fee );
                if ( ! isNaN( f ) ) { fee += f; }
                if ( r.note ) { notes.push( r.note ); }
            }
        } );
        return { fee: fee, note: notes.join( ' · ' ) };
    }

    function recalcTotal( form ) {
        var total        = 0;
        var extra        = 0;
        var extraSavings = 0; // the saving portion of bundle extras (e.g. BOGO), shown as "you save"
        var allDone      = true;
        var discount     = parseFloat( form.dataset.discount ) || 0;
        var amount       = parseFloat( form.dataset.discountAmount ) || 0;
        var recapRows    = [];

        // Per-item price multiplier — choice slots may carry a slot discount.
        function itemFactor( itemEl ) {
            if ( ! itemEl ) { return 1; }
            var pct = parseFloat( itemEl.dataset.choiceDiscount ) || 0;
            return pct > 0 ? 1 - pct / 100 : 1;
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
            container.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
                if ( unit.style.display === 'none' ) { return; } // hidden by qty spinner
                var price = updateUnit( unit, variations );
                if ( price === null ) {
                    allDone = false;
                } else {
                    var linePrice = price * itemFactor( itemEl );
                    total += linePrice;
                    var ux = extrasFor( window.bundleBossUnitExtras, unit );
                    extra += ux.fee;
                    recapRows.push( {
                        name:  itemDisplayName( itemEl ),
                        label: unitSelectionParts( unit ).join( ' / ' ),
                        price: linePrice,
                        addon: ux,
                    } );
                }
            } );

            // Item-scope personalisation, right after this item's units.
            var vix = extrasFor( window.bundleBossItemExtras, itemEl );
            if ( vix.fee || vix.note ) {
                extra += vix.fee;
                recapRows.push( { name: itemDisplayName( itemEl ), label: '', price: vix.fee, addon: vix, isAddon: true } );
            }
        } );

        // Simple items.
        form.querySelectorAll( '.bundle-simple-item' ).forEach( function ( el ) {
            var itemEl = el.closest( '.bundle-item' );
            if ( itemEl && itemEl.classList.contains( 'bundle-item-excluded' ) ) { return; }

            var unitPrice = parseFloat( el.dataset.unitPrice ) || 0;
            var spinner   = el.parentElement.querySelector( '.bundle-item-qty-spinner' );
            var qty       = spinner ? parseInt( spinner.value, 10 ) : parseInt( el.dataset.quantity, 10 ) || 1;
            var linePrice = unitPrice * qty * itemFactor( itemEl );
            total        += linePrice;
            recapRows.push( {
                name:  itemDisplayName( itemEl ) + ( qty > 1 ? ' × ' + qty : '' ),
                label: '',
                price: linePrice,
            } );

            // Update displayed price for simple item.
            var priceEl = el.querySelector( '.bundle-item-price' );
            if ( priceEl && unitPrice > 0 ) {
                priceEl.textContent = formatPrice( unitPrice * qty );
            }

            // Item-scope personalisation, right after this item's line.
            var six = extrasFor( window.bundleBossItemExtras, itemEl );
            if ( six.fee || six.note ) {
                extra += six.fee;
                recapRows.push( { name: itemDisplayName( itemEl ), label: '', price: six.fee, addon: six, isAddon: true } );
            }
        } );

        // Modules may own an item's pricing + completeness entirely (Builder:
        // the quantity grid renders neither per-unit blocks nor a simple line).
        // A provider returns { total, done, recap[] } for an item it handles.
        form.querySelectorAll( '.bundle-item' ).forEach( function ( providerItem ) {
            if ( providerItem.classList.contains( 'bundle-item-excluded' ) ) { return; }
            ( window.bundleBossItemProviders || [] ).forEach( function ( fn ) {
                var r = fn( providerItem );
                if ( ! r ) { return; }
                var pf = itemFactor( providerItem );
                total += ( r.total || 0 ) * pf;
                if ( r.saving ) {
                    // A provider (the build-a-box quantity break) reports an
                    // already-discounted total plus its saving. Surface the saving
                    // in "you save" only — the total is already net, so a bundle
                    // discount compounds on it correctly, matching the cart.
                    extraSavings += r.saving * pf;
                }
                if ( r.done === false ) { allDone = false; }
                if ( r.recap ) { r.recap.forEach( function ( row ) { recapRows.push( row ); } ); }
            } );
        } );

        // Bundle-level extras (Builder: BOGO saving, gift wrap fee). One pass per
        // form, not per item — these ride the whole bundle, not a selection — so
        // they're added once, after the per-item walk, and sit outside the bundle
        // discount. A plain bundle has no provider, so extra stays 0; a negative
        // fee (BOGO) reduces the total.
        ( window.bundleBossBundleExtras || [] ).forEach( function ( fn ) {
            var r = fn( form );
            if ( ! r ) { return; }
            var f = parseFloat( r.fee );
            if ( ! isNaN( f ) && f ) {
                extra += f;
                if ( f < 0 ) { extraSavings += -f; } // a negative extra (BOGO) is a saving
            }
            if ( r.note ) {
                recapRows.push( { isAddon: true, addon: { note: r.note, fee: f || 0 } } );
            }
        } );

        renderRecap( form, recapRows );

        // Cross-unit stock conflict: same variation used in multiple units
        // but stock can't cover the demand.
        var stockConflict  = false;
        var variationUsage = {};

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
                stockNotice.textContent   = cfg.i18n.stockConflict || 'Not enough stock for one or more of your selections.';
                stockNotice.style.display = 'block';
            } else {
                stockNotice.style.display = 'none';
            }
        }

        if ( ! allDone || total <= 0 || stockConflict ) {
            // An unfinished build still shows where the price stands so
            // far — the disabled button is what says "not done yet". The
            // same maths as the complete case, so the figure doesn't jump
            // when the last pick lands.
            var running = total;
            if ( form.dataset.pricingMode === 'fixed' ) {
                running = parseFloat( form.dataset.fixedPrice ) || 0;
            } else if ( form.dataset.pricingMode === 'amount' ) {
                running = Math.max( 0, total - amount );
            } else if ( discount > 0 ) {
                running = total - total * ( discount / 100 );
            }
            var runningTotal = ( running > 0 ? running : 0 ) + extra;
            totalEl.textContent = formatPrice( runningTotal );
            submitBtn.disabled  = true;
            if ( origEl )    { origEl.style.display    = 'none'; }
            if ( savingsEl ) { savingsEl.style.display = 'none'; }
            emitBuildChanged( form, false, runningTotal, total );
            return;
        }

        // Fixed pricing: the bundle costs the configured price no matter
        // what was picked. Show savings vs. the sum of the chosen items.
        if ( form.dataset.pricingMode === 'fixed' ) {
            var fixedPrice = parseFloat( form.dataset.fixedPrice ) || 0;
            totalEl.textContent = formatPrice( fixedPrice + extra );
            if ( total > fixedPrice ) {
                if ( origEl ) {
                    origEl.textContent   = formatPrice( total + extra );
                    origEl.style.display = 'inline';
                }
                if ( savingsEl ) {
                    savingsEl.textContent   = cfg.i18n.youSave + ' ' + formatPrice( total - fixedPrice );
                    savingsEl.style.display = 'inline';
                }
            } else {
                if ( origEl )    { origEl.style.display    = 'none'; }
                if ( savingsEl ) { savingsEl.style.display = 'none'; }
            }
            submitBtn.disabled = false;
            emitBuildChanged( form, true, fixedPrice + extra, total );
            return;
        }

        // Savings can come from the bundle %-discount and/or a bundle extra that
        // is a saving (BOGO). Show "was X, save Y, pay Z" whenever either applies.
        var discSavings    = form.dataset.pricingMode === 'amount'
            ? Math.min( amount, total )                       // a fixed amount off, capped so the total never goes negative
            : ( discount > 0 ? total * ( discount / 100 ) : 0 );
        var displayedTotal = total - discSavings + extra;
        var totalSavings   = discSavings + extraSavings;
        totalEl.textContent = formatPrice( displayedTotal );

        if ( totalSavings > 0 ) {
            if ( origEl ) {
                // Was-price = the total before any saving, but including add-on
                // fees (fees are not discounted, so they sit in both was and pay).
                origEl.textContent   = formatPrice( displayedTotal + totalSavings );
                origEl.style.display = 'inline';
            }
            if ( savingsEl ) {
                // Show the percentage only when the saving is purely the bundle
                // discount (a BOGO saving is not a flat percentage of the total).
                var saveLabel = cfg.i18n.youSave + ' ' + formatPrice( totalSavings );
                if ( discount > 0 && extraSavings <= 0 ) { saveLabel += ' (' + discount + '%)'; }
                savingsEl.textContent   = saveLabel;
                savingsEl.style.display = 'inline';
            }
        } else {
            if ( origEl )    { origEl.style.display    = 'none'; }
            if ( savingsEl ) { savingsEl.style.display = 'none'; }
        }

        submitBtn.disabled = false;
        emitBuildChanged( form, true, displayedTotal, total );
    }

    // ------------------------------------------------------------------
    // AJAX submit — sends selections, shows inline notice on success
    // ------------------------------------------------------------------

    function handleSubmit( e ) {
        e.preventDefault();

        var form          = e.currentTarget;
        var noticesEl     = form.querySelector( '.bundle-boss-notices' );
        var successNotice = form.querySelector( '.bundle-boss-success-notice' );
        var submitBtn     = form.querySelector( '.bundle-add-to-cart' );

        // Hide previous notices.
        noticesEl.style.display     = 'none';
        noticesEl.textContent       = '';
        if ( successNotice ) {
            successNotice.style.display = 'none';
            successNotice.innerHTML     = '';
        }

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

        if ( ! submitBtn.dataset.label ) {
            submitBtn.dataset.label = submitBtn.textContent.trim();
        }
        submitBtn.disabled    = true;
        submitBtn.textContent = submitBtn.dataset.label + '…';

        var payload = new URLSearchParams();
        payload.append( 'action',    'bundle_boss_add_to_cart' );
        payload.append( 'nonce',     cfg.nonce );
        payload.append( 'bundle_id', form.dataset.productId );
        payload.append( 'edit_key',  form.dataset.editKey || '' );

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
            var toggle     = itemEl.querySelector( '.bundle-item-include-toggle' );
            if ( toggle && ! toggle.checked ) { return; }

            var itemIdx  = itemEl.dataset.itemIndex;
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
            if ( ! el.name ) { return; }
            if ( ( el.type === 'checkbox' || el.type === 'radio' ) && ! el.checked ) { return; }
            payload.append( el.name, el.value );
        } );

        fetch( cfg.ajaxUrl, {
            method:      'POST',
            credentials: 'same-origin',
            headers:     { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:        payload.toString(),
        } )
        .then( function ( r ) { return r.json(); } )
        .then( function ( data ) {
            if ( data.success ) {
                // Edit mode: the server replaced the old line with a new one —
                // adopt its key so a repeated Update replaces again.
                if ( form.dataset.editKey ) {
                    form.dataset.editKey = data.data.cart_item_key || '';
                }
                // Inline success notice.
                if ( successNotice ) {
                    successNotice.innerHTML = ( cfg.i18n.addedToCart || 'Bundle added to cart.' )
                        + ' <a href="' + data.data.cart_url + '">'
                        + ( cfg.i18n.viewCart || 'View cart' ) + ' &rarr;</a>';
                    successNotice.style.display = 'block';
                    successNotice.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
                }
                // Refresh WC mini-cart fragments.
                if ( window.jQuery ) {
                    jQuery( document.body ).trigger( 'wc_fragment_refresh' );
                }
            } else {
                noticesEl.textContent   = data.data.message || 'An error occurred.';
                noticesEl.style.display = 'block';
            }
        } )
        .catch( function () {
            noticesEl.textContent   = 'A network error occurred. Please try again.';
            noticesEl.style.display = 'block';
        } )
        .finally( function () {
            submitBtn.textContent = submitBtn.dataset.label;
            recalcTotal( form );
        } );
    }

    // ------------------------------------------------------------------
    // Mark item card as complete once all its units are configured
    // ------------------------------------------------------------------

    function updateItemDoneState( itemEl ) {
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

    document.addEventListener( 'DOMContentLoaded', function () {
        var form = document.getElementById( 'bundle-boss-form' );
        if ( ! form ) { return; }

        // Module API (used by the Builder's chooser after injecting DOM).
        form.bundleBossRecalc   = function () { recalcTotal( form ); };
        form.bundleBossItemDone = updateItemDoneState;

        form.addEventListener( 'change', function ( e ) {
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
                }
                recalcTotal( form );
                return;
            }

            // Qty spinner (variable or simple).
            if ( e.target.classList.contains( 'bundle-item-qty-spinner' ) ) {
                var itemEl      = e.target.closest( '.bundle-item' );
                var unitsWrap   = itemEl ? itemEl.querySelector( '.bundle-item-units' ) : null;
                var newQty      = parseInt( e.target.value, 10 ) || 1;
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
            }

            select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
        } );

        // "Apply to the rest" button: copy this unit onto the other units.
        form.addEventListener( 'click', function ( e ) {
            var applyBtn = e.target.closest( '.bb-apply-rest' );
            if ( ! applyBtn ) { return; }
            var sourceUnit = applyBtn.closest( '.bundle-item-unit' );
            if ( sourceUnit ) { applyUnitToRest( sourceUnit ); }
        } );

        // Click a card header to expand/collapse it (each toggles independently).
        form.addEventListener( 'click', function ( e ) {
            var header = e.target.closest( '.bb-card-header' );
            if ( ! header ) { return; }
            if ( e.target.closest( '.bb-toggle' ) ) { return; }
            var itemEl = header.closest( '.bundle-item' );
            if ( ! itemEl ) { return; }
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
                var itemEl = e.target.closest( '.bundle-item' );
                if ( itemEl && ! itemEl.classList.contains( 'bundle-item--collapsed' ) ) {
                    collapseItemAnchored( itemEl );
                    var header = itemEl.querySelector( '.bb-card-header' );
                    if ( header ) { header.focus(); }
                }
            }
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

        // Signal a successful init so init-guard.js knows the builder is live.
        // If this flag is absent, a script conflict stopped us initialising and
        // the guard reveals a message rather than leaving a dead Add-to-cart button.
        form.dataset.bbReady = '1';

        // Init qty spinners for range variable items.
        // In edit mode, count how many units are fully pre-selected and keep them visible.
        form.querySelectorAll( '.bundle-item-units' ).forEach( function ( container ) {
            var maxQty = parseInt( container.dataset.maxQty, 10 ) || 0;
            var minQty = parseInt( container.dataset.minQty, 10 ) || 1;
            if ( maxQty <= minQty ) { return; }

            // Count units with all attribute selects already set (edit-mode prefill).
            var preFilled = 0;
            container.querySelectorAll( '.bundle-item-unit' ).forEach( function ( unit ) {
                var selects = unit.querySelectorAll( '.bundle-attr-select' );
                if ( selects.length > 0 && Array.from( selects ).every( function ( s ) { return s.value !== ''; } ) ) {
                    preFilled++;
                }
            } );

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

        recalcTotal( form );
    } );

    // ------------------------------------------------------------------
    // Sale countdown timer
    // ------------------------------------------------------------------

    document.addEventListener( 'DOMContentLoaded', function () {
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

    document.addEventListener( 'DOMContentLoaded', function () {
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

} )();
