( function () {
    'use strict';

    var cfg = window.bundleBoss || {};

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

    // The store's price precision. Written out rather than "|| 2" because ZERO
    // is falsy in JS, so the shorthand turns a legitimate 0-decimal store (yen,
    // forint, króna) into a 2-decimal one and prints ¥9,499.05 for ¥9,499. The
    // configurator and FBT scripts already do it this way; this file was the
    // odd one out.
    function priceDecimals() {
        var d = parseInt( cfg.decimals, 10 );
        return ( isNaN( d ) || d < 0 ) ? 2 : d;
    }

    // Round money to the store's precision, which is what the cart does before
    // it multiplies by the line quantity (see bundle_boss_set_cart_item_price:
    // round( ..., wc_get_price_decimals() ) then set_price()). The page has to
    // round identically or the two disagree — on a 0-decimal store a per-bundle
    // half-unit goes up here and down server-side, and the page quotes a total
    // the cart will not charge.
    function roundMoney( amount ) {
        var factor = Math.pow( 10, priceDecimals() );
        return Math.round( ( parseFloat( amount ) || 0 ) * factor ) / factor;
    }

    function formatPrice( amount ) {
        var decimals  = priceDecimals();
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
        // Fixed-price bundles often carry £0 components (the pack price IS the
        // price) — a per-unit "£0.00" is noise there, so print nothing.
        var bbFixedForm = priceEl.closest( 'form' );
        var bbFixedZero = bbFixedForm && bbFixedForm.dataset.pricingMode === 'fixed' && ! ( price > 0 );
        priceEl.textContent = bbFixedZero ? '' : formatPrice( price );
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

        var items = Array.prototype.filter.call( el.children, function ( c ) {
            return c.offsetWidth > 0;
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
        if ( target <= 1 ) { return; }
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
            // Menu and tick-box personalisation follows the first unit too
            // (the copier seam; unique fields like names stay untouched).
            ( window.bundleBossUnitCopiers || [] ).forEach( function ( copier ) {
                try { copier( first, unit ); } catch ( err ) {}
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
                // Rows may arrive carrying their own quantity (grid cells, box
                // cards); merging sums real pieces, not line counts.
                g._count = ( g._count || 1 ) + ( row._count || 1 );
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
                // A box with hidden item prices keeps them out of the recap
                // too; the total row below still shows what is charged.
                price.textContent = row.noPrice ? '' : formatPrice( row.price );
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

        bbSetHidden( recap, ! rows.length );

        // Feed the tray's "In your box" head: total item count, and open the
        // readback by default for high-variety builds (many distinct lines, e.g.
        // a pick-and-mix) where the cards can't be eyeballed — but stay collapsed
        // for simple bundles where the cards already tell the story. Once the
        // shopper toggles it themselves, we stop auto-managing it.
        var itemCount = 0, groups = 0;
        rows.forEach( function ( row ) { if ( ! row.isAddon ) { itemCount += ( row._count || 1 ); groups++; } } );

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
                boxEl.querySelectorAll( '.bb-box-qty' ).forEach( function ( q ) {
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

    function recalcTotalBase( form ) {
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
                name:   itemDisplayName( itemEl ),
                label:  '',
                _count: qty, // the recap prints ×N; the counter sums pieces
                price:  linePrice,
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
            // Nothing picked yet: £0.00 reads broken, the From price reads
            // like a shop. Falls back to the plain zero when no From exists.
            var bbFrom = parseFloat( form.dataset.fromPrice ) || 0;
            if ( runningTotal <= 0 && bbFrom > 0 ) {
                totalEl.textContent = bbFmt( cfg.i18n.fromPrice || 'From %s', [ formatPrice( bbFrom ) ] );
            } else {
                totalEl.textContent = formatPrice( runningTotal );
            }
            submitBtn.disabled  = true;
            if ( origEl )    { origEl.style.display    = 'none'; }
            if ( savingsEl ) { savingsEl.style.display = 'none'; }
            form.bbTotalRaw = total; form.bbExtra = extra; form.bbExtraSavings = extraSavings; form.bbPay = runningTotal; form.bbComplete = false;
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
            form.bbTotalRaw = total; form.bbExtra = extra; form.bbExtraSavings = extraSavings; form.bbPay = fixedPrice + extra; form.bbComplete = true;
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
        form.bbTotalRaw = total; form.bbExtra = extra; form.bbExtraSavings = extraSavings; form.bbPay = displayedTotal; form.bbComplete = true;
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
        // NOTE: .bb-your-boxes is NOT toggled by state — the list owns its own
        // visibility (shown whenever this bundle has boxes in the basket), so
        // the running order stays in view while building a new box too.
        toggle( '.bb-tray-confirm',   added );
        toggle( '.bb-tray-basket',    added );
        toggle( '.bb-build-new',      added );
        toggle( '.bb-tray-links',     added );
        toggle( '.bb-tray-box',       ! added ); // "In your box" readback → building only
        toggle( '.bb-summary-totals', ! added );
        toggle( '.bb-bundle-qty',     ! added );
        bbSetHidden( form.querySelector( '.bundle-add-to-cart' ), added );
    }

    function applyQtyTier( form ) {
        var wrap  = form.querySelector( '.bb-bundle-qty' );
        var tiers = bbTiers( form );
        if ( form.bbPay === undefined ) { return; }
        // Nothing picked yet: there is no total to restate, and writing
        // £0.00 here would stamp over the From-price placeholder.
        if ( ! ( form.bbPay > 0 ) ) { return; }

        var input = wrap ? wrap.querySelector( '.bb-qty-input' ) : null;
        var qty   = Math.max( 1, parseInt( input && input.value, 10 ) || 1 );
        if ( input && String( qty ) !== input.value ) { input.value = qty; }

        var totalEl   = form.querySelector( '.bundle-total-amount' );
        var origEl    = form.querySelector( '.bundle-original-total' );
        var savingsEl = form.querySelector( '.bundle-savings' );

        var mode     = form.dataset.pricingMode;
        var fixed    = parseFloat( form.dataset.fixedPrice ) || 0;
        var raw      = form.bbTotalRaw || 0;   // selections sum (net of provider discounts, e.g. a box quantity break)
        var extra    = form.bbExtra || 0;      // bundle extras: add-on fees (+) and BOGO savings (−)
        var extraSav = form.bbExtraSavings || 0; // the saving already netted out of raw/extra (BOGO, box breaks)
        var perOne   = form.bbPay || 0;        // per-bundle "pay" at the base rate

        var tierPct = tiers.length ? bbTierFor( tiers, qty ) : null;
        var perBundle;
        if ( tierPct === null ) {
            perBundle = perOne;              // no tier reached: base per-bundle, unchanged
        } else if ( 'fixed' === mode ) {
            perBundle = fixed * ( 1 - tierPct / 100 ) + extra; // tier on top of the fixed price
        } else {
            perBundle = raw * ( 1 - tierPct / 100 ) + extra;   // tier REPLACES the base % (default mode)
        }

        perBundle = roundMoney( perBundle ); // round per bundle first, like the cart, so the page total matches the charge
        var lineTotal = perBundle * qty;
        // Full pre-saving line: raw/extra already carry provider and BOGO
        // savings netted in, so add them back — otherwise a pure-BOGO or
        // box-break saving computes to zero here and this pass hides the
        // was/you-save lines recalcTotalBase just revealed.
        var was  = ( raw + extra + extraSav ) * qty;
        var save = was - lineTotal;

        if ( totalEl ) { totalEl.textContent = formatPrice( lineTotal ); }
        if ( save > 0.005 ) {
            if ( origEl )    { origEl.textContent = formatPrice( was ); origEl.style.display = 'inline'; }
            if ( savingsEl ) {
                var label = ( cfg.i18n.youSave || 'You save' ) + ' ' + formatPrice( save );
                // The % is only the whole story when the saving is purely the
                // tier (same guard as recalcTotalBase's discount label).
                if ( tierPct !== null && extraSav <= 0 ) { label += ' (' + tierPct + '%)'; }
                savingsEl.textContent = label; savingsEl.style.display = 'inline';
            }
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

        var added   = bbTrayState( form ) === 'added';
        var tierEl  = form.querySelector( '.bb-tier-line' );
        var subText = ( trayTier && ! trayTier.hidden && tierEl ) ? tierEl.textContent : '';
        var mainText;

        if ( added ) {
            var basket = form.querySelector( '.bb-tray-basket' );
            mainText = basket ? basket.textContent : '';
            cta.textContent = cfg.i18n.checkout || 'Checkout';
            cta.disabled = false;
            cta.dataset.peekAction = 'checkout';
        } else {
            var countEl = form.querySelector( '.bb-box-count' );
            var totalEl = form.querySelector( '.bundle-total-amount' );
            var cnt = countEl ? countEl.textContent.trim() : '';
            var tot = totalEl ? totalEl.textContent.trim() : '';
            mainText = cnt ? ( cnt + ' · ' + tot ) : tot;
            var addBtn = form.querySelector( '.bundle-add-to-cart' );
            cta.textContent = form.dataset.editKey
                ? ( cfg.i18n.peekUpdate || 'Update' )
                : ( cfg.i18n.peekAdd || 'Add' );
            cta.disabled = !! ( addBtn && addBtn.disabled );
            cta.dataset.peekAction = 'add';
        }

        info.textContent = mainText;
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
        var added = bbTrayState( form ) === 'added';
        var show  = !! form.bbPeekOff && ( form.bbComplete || added );
        peek.classList.toggle( 'is-shown', show );
        if ( show ) { updatePeek( form ); }
    }

    function recalcTotal( form ) {
        recalcTotalBase( form );
        applyQtyTier( form );
        updatePeekVisibility( form );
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
            if ( ! el.name ) { return; }
            if ( ( el.type === 'checkbox' || el.type === 'radio' ) && ! el.checked ) { return; }
            payload.append( el.name, el.value );
        } );

        return { payload: payload, qty: qty };
    }

    // Edit mode (and the no-panel fallback): the old one-line "added, view cart".
    function showSimpleNotice( form, data ) {
        var successNotice = form.querySelector( '.bundle-boss-success-notice' );
        if ( ! successNotice ) { return; }
        successNotice.innerHTML = ( cfg.i18n.addedToCart || 'Bundle added to cart.' )
            + ' <a href="' + data.cart_url + '">'
            + ( cfg.i18n.viewCart || 'View cart' ) + ' &rarr;</a>';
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

        var basket = tray.querySelector( '.bb-tray-basket' );
        if ( basket ) {
            basket.textContent = bbFmt( cfg.i18n.trayBasket || 'Basket · %1$s %2$s · %3$s',
                [ count, bbNoun( form, count !== 1 ), bundle.subtotal_html || '' ] );
        }

        // The saving vs full component price — the building state's "You save"
        // restated for the basket, so the win stays visible after adding.
        var saving = tray.querySelector( '.bb-tray-saving' );
        if ( saving ) {
            var full = parseFloat( bundle.full ) || 0;
            var sub  = parseFloat( bundle.subtotal ) || 0;
            var save = full - sub;
            if ( save > 0.005 ) {
                var label = ( cfg.i18n.youSave || 'You save' ) + ' ' + formatPrice( save );
                var curTier = bundle.tier && parseFloat( bundle.tier.current_pct );
                if ( curTier > 0 ) { label += ' (' + bbPct( curTier ) + '%)'; }
                saving.textContent = label;
                bbSetHidden( saving, false );
            } else {
                bbSetHidden( saving, true );
            }
        }

        renderTierBar( form, count );

        var co = tray.querySelector( '.bb-tray-checkout' );
        if ( co && bundle.subtotal_html ) {
            co.textContent = bbFmt( cfg.i18n.trayCheckout || 'Checkout · %s', [ bundle.subtotal_html ] );
        }

        renderBoxes( form, bundle.lines || [] );
    }

    // Render the "your boxes" list: one row per cart line of this bundle, each
    // with an Edit link, a quantity stepper and a remove control.
    function renderBoxes( form, lines ) {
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
                rm.type = 'button'; rm.className = 'bb-yb-remove'; rm.textContent = '×';
                rm.setAttribute( 'aria-label', bbFmt( cfg.i18n.removeBox || 'Remove %s', [ bbNoun( form, false ) ] ) );
                actions.appendChild( rm );
            }

            var price = document.createElement( 'span' );
            price.className = 'bb-yb-price';
            price.textContent = line.price_html || '';
            actions.appendChild( price );

            main.appendChild( actions );
            row.appendChild( main );
            wrap.appendChild( row );
        } );
    }

    // Remove a box or change its quantity, then re-render the tray from the
    // fresh cart state the server returns. Removing the last box drops back to
    // the building state so the shopper can build again.
    function updateLine( form, key, op, qty, row ) {
        if ( row ) { row.classList.add( 'bb-yb-busy' ); }
        var noticesEl = form.querySelector( '.bundle-boss-notices' );
        if ( noticesEl ) { noticesEl.style.display = 'none'; noticesEl.textContent = ''; }

        var payload = new URLSearchParams();
        payload.append( 'action',    'bundle_boss_update_line' );
        payload.append( 'nonce',     cfg.nonce );
        payload.append( 'bundle_id', form.dataset.productId );
        payload.append( 'cart_key',  key );
        payload.append( 'op',        op );
        payload.append( 'qty',       qty );

        return fetch( cfg.ajaxUrl, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: payload.toString(),
        } )
        .then( function ( r ) { return r.json(); } )
        .then( function ( data ) {
            var bundle = ( data.data && data.data.bundle ) || null;
            if ( ! data.success ) {
                // Rejected (component stock): tell the shopper why and re-sync
                // the rows to the rolled-back state the server returned.
                if ( noticesEl && data.data && data.data.message ) {
                    noticesEl.textContent   = data.data.message;
                    noticesEl.style.display = 'block';
                }
                if ( bundle ) { applyTrayState( form, bundle ); }
                return;
            }
            bundle = bundle || {};
            // Always sync the tray (count, subtotal, tier, and clear/redraw the
            // box list — empty lines wipes the rows).
            applyTrayState( form, bundle );
            if ( ! ( bundle.lines && bundle.lines.length ) ) {
                // Removed the last box — back to building so they can build again;
                // recalcTotal reprojects the building-state tier from count 0.
                setTrayState( form, 'building' );
                recalcTotal( form );
            }
            if ( window.jQuery ) { jQuery( document.body ).trigger( 'wc_fragment_refresh' ); }
        } )
        .catch( function () {} )
        .finally( function () { if ( row ) { row.classList.remove( 'bb-yb-busy' ); } } );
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
            ? ( cfg.i18n.trayUpdated || '%s updated in your basket' )
            : ( cfg.i18n.trayAdded || '%s added to your basket' );
        if ( ct ) { ct.textContent = bbFmt( tpl, [ bbCap( bbNoun( form, false ) ) ] ); }

        applyTrayState( form, data.bundle || {} );

        var wasBuilding = bbTrayState( form ) !== 'added';
        setTrayState( form, 'added' );
        if ( wasBuilding && ( ! opts || opts.scroll !== false ) ) {
            tray.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
        }

        // What was added now lives in the panel (with its own quantity
        // controls); the builder must not keep serving it back. Modules that
        // can reset to a clean slate in place do so here — silently, so the
        // confirmation state stays put until the shopper actually resumes.
        form.dispatchEvent( new CustomEvent( 'bundle_boss:added', { bubbles: true } ) );
    }

    // ------------------------------------------------------------------
    // AJAX add — shared by the submit event and the panel's "Same again".
    // Renders the in-place order panel on success; never redirects to the
    // cart (NNG/Baymard: confirm in place, keep the shopper building).
    // ------------------------------------------------------------------

    function submitAdd( form, opts ) {
        opts = opts || {};
        var noticesEl = form.querySelector( '.bundle-boss-notices' );
        var submitBtn = form.querySelector( '.bundle-add-to-cart' );
        var btn       = opts.button || submitBtn;
        var wasEdit   = !! form.dataset.editKey;

        // Hide previous notices.
        noticesEl.style.display = 'none';
        noticesEl.textContent   = '';

        // Busy state on whichever button was pressed; its resting label is
        // remembered so it (and the "Add another" relabel) survive the request.
        if ( ! btn.dataset.rest ) { btn.dataset.rest = btn.textContent.trim(); }
        btn.disabled    = true;
        btn.textContent = btn.dataset.rest + '…';

        var built = collectAddPayload( form, opts.qty );

        return fetch( cfg.ajaxUrl, {
            method:      'POST',
            credentials: 'same-origin',
            headers:     { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:        built.payload.toString(),
        } )
        .then( function ( r ) { return r.json(); } )
        .then( function ( data ) {
            if ( data.success ) {
                // Edit mode ends the moment the update lands: the builder
                // resets to a clean slate, so keeping the key would make the
                // next fresh build silently REPLACE the line just edited.
                // The panel's Edit link is the way back in.
                if ( form.dataset.editKey ) {
                    form.dataset.editKey = '';
                    btn.dataset.rest = bbFmt(
                        cfg.i18n.addToCart || 'Add %s to Cart',
                        [ bbCap( bbNoun( form, false ) ) ]
                    );
                }
                // Add and edit share the SAME tray morph — one consistent
                // experience; only the confirmation wording differs. The buy-more
                // stepper resets so "Build a new box" starts from one.
                renderTrayAdded( form, data.data, opts, wasEdit );
                var qtyInput = form.querySelector( '.bb-qty-input' );
                if ( qtyInput ) { qtyInput.value = 1; }
                // Refresh WC mini-cart fragments.
                if ( window.jQuery ) {
                    jQuery( document.body ).trigger( 'wc_fragment_refresh' );
                }
            } else {
                noticesEl.textContent   = ( data.data && data.data.message ) || 'An error occurred.';
                noticesEl.style.display = 'block';
            }
            return data;
        } )
        .catch( function () {
            noticesEl.textContent   = 'A network error occurred. Please try again.';
            noticesEl.style.display = 'block';
        } )
        .finally( function () {
            btn.disabled    = false;
            btn.textContent = btn.dataset.rest;
            recalcTotal( form );
        } );
    }

    function handleSubmit( e ) {
        e.preventDefault();
        var form = e.currentTarget;
        submitAdd( form, { button: form.querySelector( '.bundle-add-to-cart' ) } );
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

    document.addEventListener( 'DOMContentLoaded', function () {
        var form = document.getElementById( 'bundle-boss-form' );
        if ( ! form ) { return; }

        // Hold our tray CTA button against hostile theme margins before anything
        // else runs (see bbGuardTrayButtons).
        bbGuardTrayButtons( form );

        // How many of this bundle are already in the cart — seeds the building-
        // state tier projection so the bar reads correctly after a page reload
        // (e.g. after "Build a new box"). Refreshed from the server on each add.
        form.bbCartCount = parseInt( form.dataset.cartCount, 10 ) || 0;

        // Boxes already in the basket (fresh load, edit mode, "Build a new box"):
        // render the "Your boxes" list from the server state so the tray matches
        // the basket from first paint — the same view as after an add.
        var bbStateEl = form.querySelector( '.bb-cart-state' );
        if ( bbStateEl ) {
            try {
                var bbInitState = JSON.parse( bbStateEl.textContent );
                form.bbCartCount = bbInitState.count || 0;
                if ( form.dataset.configurable === '0' && form.bbCartCount > 0 ) {
                    // A fixed bundle already in the basket loads straight into
                    // the order state: the row's quantity IS its control, so
                    // re-showing the Add button would just flip-flop with the
                    // post-add view. (No confirmation strip — nothing was just
                    // added.) Configurable bundles load building instead: a
                    // fresh builder for a different box, list alongside.
                    applyTrayState( form, bbInitState );
                    setTrayState( form, 'added' );
                    bbSetHidden( form.querySelector( '.bb-tray-confirm' ), true );
                } else {
                    renderBoxes( form, bbInitState.lines || [] );
                }
            } catch ( bbErr ) { /* malformed state: the list just starts empty */ }
        }

        // Touching the builder after an add/update resumes building: the tray
        // returns to its building state (live total + the Add/Update button) so
        // the change is actionable, instead of a confirmation with no button.
        var bbResume = function ( e ) {
            if ( bbTrayState( form ) !== 'added' ) { return; }
            if ( ! e.target || ! e.target.closest || ! e.target.closest( '.bundle-items' ) ) { return; }
            setTrayState( form, 'building' );
            recalcTotal( form );
        };
        form.addEventListener( 'change', bbResume );
        form.addEventListener( 'input',  bbResume );
        form.addEventListener( 'click', function ( e ) {
            if ( ! e.target || ! e.target.closest ) { return; }
            if ( e.target.closest( '.bb-candidate, .bb-chip, .bb-chooser-change, .bb-stepper button, .bb-toggle' ) ) {
                bbResume( e );
            }
        } );

        // Module API (used by the Builder's chooser after injecting DOM).
        form.bundleBossRecalc   = function () { recalcTotal( form ); };
        form.bundleBossItemDone = updateItemDoneState;

        // Once the shopper opens/closes the "what's inside" readback themselves,
        // stop auto-managing its open state (see renderRecap). Programmatic
        // changes set _prog so they don't count as a manual toggle.
        var bbRecap = form.querySelector( '.bb-build-recap' );
        if ( bbRecap ) {
            bbRecap.addEventListener( 'toggle', function () {
                if ( ! bbRecap._prog ) { bbRecap.dataset.userToggled = '1'; }
            } );
        }

        // Bundle-level quantity (buy-more-bundles tier): typed value.
        form.addEventListener( 'input', function ( e ) {
            if ( ! e.target.classList.contains( 'bb-qty-input' ) ) { return; }
            var q = Math.max( 1, Math.min( 999, parseInt( e.target.value, 10 ) || 1 ) );
            if ( e.target.value !== '' ) { e.target.value = q; }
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
            recalcTotal( form );
        } );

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

        // Post-add "order so far" panel actions.
        form.addEventListener( 'click', function ( e ) {
            if ( ! e.target.closest ) { return; }
            // "Build a new box": reload the clean product page so the builder
            // (and its Pro modules) re-initialise to a guaranteed-fresh slate.
            // The cart keeps the added boxes, so the fresh page's tier bar picks
            // up from the right count (data-cart-count).
            var build = e.target.closest( '.bb-build-new' );
            if ( build ) {
                e.preventDefault();
                window.location.assign( form.dataset.permalink || window.location.pathname );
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
            bbSetHidden( bbPeek, false ); // kept in DOM; CSS transform hides it off-screen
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
                if ( peekCta.dataset.peekAction === 'checkout' ) {
                    var co = form.querySelector( '.bb-tray-checkout' );
                    if ( co && co.href ) { window.location.assign( co.href ); }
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
