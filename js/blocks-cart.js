/**
 * Block-cart tier upsell: renders the progress-to-discount nudge into
 * the Cart block's ExperimentalOrderMeta slot, from the data the
 * Store API cart response carries under extensions['bundle-boss'].
 *
 * Deliberately build-free: plain createElement against the globals
 * WooCommerce registers (wp.element, wp.plugins, wc.blocksCheckout).
 */
// Tag bundle rows in the block cart so the scoped CSS can stack their
// component list (the block markup carries no class of its own). The keys are
// stable for the page; the cart re-renders rows on quantity change, so re-tag
// on DOM mutations. Pure DOM — independent of the wp/wc upsell slot below.
( function () {
    'use strict';

    var data = window.bundleBossBlockCart;
    if ( ! data || ! data.bundleKeys || ! data.bundleKeys.length ) {
        return;
    }
    // A blocks runtime with checkout filters tags each row from its own
    // Store API line (cartItemClass, below), redrawn with the row: this
    // tagger is only the fallback for one without them.
    if ( window.wc && window.wc.blocksCheckout && window.wc.blocksCheckout.registerCheckoutFilters ) {
        return;
    }
    var keys = data.bundleKeys;
    var editKeys = data.editKeys || [];

    function tagRows() {
        var rows = document.querySelectorAll( '.wc-block-cart-items__row[data-cart-item-key]' );
        for ( var i = 0; i < rows.length; i++ ) {
            var key = rows[ i ].getAttribute( 'data-cart-item-key' );
            rows[ i ].classList.toggle( 'bundle-boss-cart-item', keys.indexOf( key ) !== -1 );
            rows[ i ].classList.toggle( 'bundle-boss-cart-edit', editKeys.indexOf( key ) !== -1 );
        }
    }
    // NOTE: the visible "(Edit)" beside the name is pure CSS (::after on the
    // tagged row's name link, from blocks.php). Injecting a chip element into
    // the React-rendered anchor worked on one blocks runtime and broke on a
    // newer one - React's re-render reconciliation stripped the whole anchor.
    // Never mutate inside the block cart's React tree; classes on row roots
    // (above) are the proven safe extent, re-applied by the observer.

    function watch() {
        tagRows();
        var container = document.querySelector( '.wc-block-cart, .wp-block-woocommerce-cart' ) || document.body;
        var pending = false;
        var observer = new MutationObserver( function () {
            if ( pending ) {
                return;
            }
            pending = true;
            window.requestAnimationFrame( function () {
                pending = false;
                tagRows();
            } );
        } );
        observer.observe( container, { childList: true, subtree: true } );
    }

    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', watch );
    } else {
        watch();
    }
} )();

( function ( wp, wc ) {
    'use strict';

    if ( ! wp || ! wp.plugins || ! wc || ! wc.blocksCheckout || ! wc.blocksCheckout.ExperimentalOrderMeta ) {
        return;
    }

    var el = wp.element.createElement;
    var OrderMeta = wc.blocksCheckout.ExperimentalOrderMeta;

    function Callout( props ) {
        var u = props.upsell;
        return el(
            'div',
            { className: 'bb-upsell-callout' },
            el( 'span', null, u.message ),
            el(
                'span',
                { className: 'bb-upsell-bar' },
                el( 'span', { className: 'bb-upsell-bar-fill', style: { width: u.percent + '%' } } )
            ),
            el(
                'span',
                { className: 'bb-upsell-actions' },
                el( 'a', { className: 'bb-upsell-add', href: u.add_url }, u.add_label ),
                el( 'a', { className: 'bb-upsell-configure', href: u.url }, u.configure_label )
            )
        );
    }

    // The cart row "Add to your order" (Pro): compact rows in the block's
    // summary. A tap adds through the Store API's own update call, so the
    // block redraws with the new totals; a row with sizes asks for one first;
    // a row that needs choices links to its page. Build-free, like the rest
    // of this file.
    function OfferItem( props ) {
        var o = props.offer;
        var labels = window.bundleBossBlockCart || {};
        var useState = wp.element.useState;
        var pickState = useState( {} );
        var busyState = useState( false );
        var errState = useState( '' );
        var picked = pickState[ 0 ];
        var busy = busyState[ 0 ];
        var price = o.price;
        // One select per choice (Colour, Size); the variation is the one every choice matches.
        var axes = o.axes || [];
        var hit = null;
        if ( 'pick' === o.kind && axes.length && axes.every( function ( a ) { return !! picked[ a.key ]; } ) ) {
            ( o.choices || [] ).forEach( function ( c ) {
                if ( ! hit && axes.every( function ( a ) { return String( ( c.a || {} )[ a.key ] ) === String( picked[ a.key ] ); } ) ) {
                    hit = c;
                }
            } );
        }
        var pick = hit ? String( hit.id ) : '';
        if ( hit ) {
            price = hit.price;
        }
        function add( chosen ) {
            if ( busy || ! wc.blocksCheckout.extensionCartUpdate ) {
                return;
            }
            busyState[ 1 ]( true );
            errState[ 1 ]( '' );
            var data = { id: o.id, variation: pick ? parseInt( pick, 10 ) : 0 };
            if ( chosen ) {
                data = o.win && o.win.frame ? { id: o.id, variation: 0, answers: String( chosen ) } : { id: o.id, variation: parseInt( chosen, 10 ) || 0 };
            }
            wc.blocksCheckout.extensionCartUpdate( {
                namespace: 'bundle-boss-cart-row',
                data: data
            } ).catch( function ( e ) {
                errState[ 1 ]( ( e && e.message ) || '' );
                busyState[ 1 ]( false );
            } );
        }
        // Added with the options given in the window (Add options).
        function addAnswers( answers ) {
            if ( busy || ! wc.blocksCheckout.extensionCartUpdate ) {
                return;
            }
            busyState[ 1 ]( true );
            errState[ 1 ]( '' );
            wc.blocksCheckout.extensionCartUpdate( {
                namespace: 'bundle-boss-cart-row',
                data: { id: o.id, variation: 0, answers: String( answers ) }
            } ).catch( function ( e ) {
                errState[ 1 ]( ( e && e.message ) || '' );
                busyState[ 1 ]( false );
            } );
        }
        // Chosen in the window the product page's box uses (js/fbt.js); the
        // choice is added as it closes. Without the window, its own page.
        function openWin( e ) {
            var api = window.bundleBossFbtWindow;
            if ( ! api ) {
                return;
            }
            e.preventDefault();
            var priceEl = e.currentTarget.parentNode.querySelector( '.bb-cartrow-price' );
            var spec = Object.assign( {}, o.win, { fromHTML: priceEl ? priceEl.innerHTML : '', addLabel: labels.addLabel || labels.title } );
            api.open( spec, o.win.with || '', function ( hit ) { add( hit.id ); } );
        }
        var control;
        if ( o.win ) {
            control = el(
                'a',
                {
                    className: 'wc-block-components-button wp-element-button outlined bb-cartrow-btn bb-cartrow-open',
                    href: o.url,
                    role: 'button',
                    'aria-haspopup': 'dialog',
                    onClick: openWin,
                    onPointerEnter: function () { if ( window.bundleBossFbtWindow ) { window.bundleBossFbtWindow.warm( o.win ); } }
                },
                busy ? ( labels.adding || '…' ) : ( labels.open || 'Choose options' )
            );
        } else if ( 'link' === o.kind ) {
            control = el( 'a', { className: 'wc-block-components-button wp-element-button outlined bb-cartrow-btn bb-cartrow-choose', href: o.url }, labels.choose || 'Choose' );
        } else {
            var pickLabel = o.choose || ( labels.pick || 'Choose %s' ).replace( '%s', o.axis );
            control = el(
                'button',
                {
                    type: 'button',
                    className: 'wc-block-components-button wp-element-button outlined bb-cartrow-btn bb-cartrow-add',
                    disabled: busy || ( 'pick' === o.kind && ! pick ),
                    onClick: function () { add(); }
                },
                busy ? ( labels.adding || '…' ) : ( 'pick' === o.kind && ! pick ? pickLabel : '+ ' + ( labels.add || 'Add' ) )
            );
        }
        return el(
            'li',
            { className: 'bb-cartrow-item is-' + o.kind + ( axes.length > 1 ? ' is-multi' : '' ) },
            el( 'img', { className: 'bb-cartrow-img', src: o.img, alt: '', loading: 'lazy' } ),
            el( 'span', { className: 'bb-cartrow-name' }, o.name ),
            el(
                'span',
                { className: 'bb-cartrow-price' },
                // "From" before the struck price and the price, as the classic row says it.
                o.from ? ( labels.from || 'From %s' ).split( '%s' )[ 0 ] : null,
                o.was ? el( 'del', null, o.was ) : null,
                o.was ? ' ' : null,
                price,
                o.from ? ( ( labels.from || 'From %s' ).split( '%s' )[ 1 ] || null ) : null
            ),
            // Options it can go without: Add options opens its own page in the
            // window, and it goes in with what was added there.
            o.more ? el(
                'button',
                {
                    type: 'button',
                    className: 'bb-cartrow-more',
                    'aria-haspopup': 'dialog',
                    'aria-label': o.more.label,
                    disabled: busy,
                    onClick: function ( e ) {
                        var api = window.bundleBossFbtWindow;
                        if ( ! api ) {
                            return;
                        }
                        e.preventDefault();
                        var priceEl = e.currentTarget.parentNode.querySelector( '.bb-cartrow-price' );
                        var spec = Object.assign( {}, o.more, { fromHTML: priceEl ? priceEl.innerHTML : '', addLabel: labels.addLabel || labels.title } );
                        api.open( spec, o.more.with || '', function ( got ) { addAnswers( got.id ); } );
                    },
                    onPointerEnter: function () { if ( window.bundleBossFbtWindow ) { window.bundleBossFbtWindow.warm( o.more ); } }
                },
                labels.more || 'Add options'
            ) : null,
            'pick' === o.kind ? el(
                'span',
                { className: 'bb-cartrow-axes' },
                axes.map( function ( a ) {
                    return el(
                        'select',
                        {
                            key: a.key,
                            className: 'bb-cartrow-axis',
                            value: picked[ a.key ] || '',
                            'aria-label': o.name + ': ' + a.label,
                            onChange: function ( e ) {
                                var next = Object.assign( {}, picked );
                                next[ a.key ] = e.target.value;
                                pickState[ 1 ]( next );
                            }
                        },
                        el( 'option', { value: '' }, a.label ),
                        ( a.values || [] ).map( function ( v ) {
                            return el( 'option', { key: v.v, value: v.v }, v.n );
                        } )
                    );
                } )
            ) : null,
            control,
            errState[ 0 ] ? el( 'span', { className: 'bb-cartrow-said', role: 'alert' }, errState[ 0 ] ) : null
        );
    }

    function FbtOffers( props ) {
        var labels = window.bundleBossBlockCart || {};
        return el(
            'section',
            { className: 'bb-cartrow bb-cartrow--block', 'data-phone': String( labels.phone || 2 ), 'aria-label': labels.title || 'You may also like' },
            el( 'h3', { className: 'bb-cartrow-h' }, labels.title || 'You may also like' ),
            el(
                'ul',
                { className: 'bb-cartrow-list' },
                props.offers.map( function ( o ) {
                    return el( OfferItem, { offer: o, key: o.id } );
                } )
            )
        );
    }

    // One child component reads the Store API extension once and renders the
    // stock warnings, the tier-upsell nudges, and the FBT offers. Stock warnings
    // come first: a bundle the shopper can no longer buy in full matters more
    // than a nudge to add more. The warning text mirrors the classic cart's
    // notices, since both are built from bundle_boss_cart_component_shortages().
    // A gift still to be chosen, at the Checkout block: in the summary, and as
    // a notice at the top of the form, where the shopper looks before paying
    // (the summary line alone sat small at its foot, far from Place order).
    function CheckoutWaiting( props ) {
        var wait = props.wait || {};
        var say = wait.say || '';
        // An offer this email has used up (Pro): said once the email is known, before Place order.
        var usedList = wait.used || [];
        var used = JSON.stringify( usedList );
        wp.element.useEffect( function () {
            var notices = wp.data && wp.data.dispatch( 'core/notices' );
            if ( ! notices ) {
                return undefined;
            }
            // The Checkout block draws no notice actions: the link goes in the text,
            // which it renders as HTML (a banner with no way to the cart left the shopper stuck).
            var esc = function ( t ) {
                return String( t ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /"/g, '&quot;' );
            };
            var link = wait.url && wait.btn ? ' <a href="' + esc( wait.url ) + '">' + esc( wait.btn ) + '</a>' : '';
            if ( say ) {
                notices.createInfoNotice( esc( say ) + link, { id: 'bb-offer-waiting', context: 'wc/checkout', isDismissible: false } );
            }
            if ( usedList.length ) {
                notices.createErrorNotice( usedList.map( esc ).join( '<br>' ) + link, { id: 'bb-offer-used', context: 'wc/checkout', isDismissible: false } );
            }
            return function () {
                notices.removeNotice( 'bb-offer-waiting', 'wc/checkout' );
                notices.removeNotice( 'bb-offer-used', 'wc/checkout' );
            };
        }, [ say, used ] );
        // Said once: the notice at the top carries it (it was said twice, there and here).
        if ( ! say || ( wp.data && wp.data.dispatch( 'core/notices' ) ) ) {
            return null;
        }
        return el( 'p', { className: 'bb-offer-waiting' }, say, ' ', el( 'a', { href: wait.url }, wait.btn ) );
    }

    // A gift's button pressed in a block: said once to a screen reader (the
    // page's one polite region, js/offer-gift), and at checkout, where the card
    // goes once added, the focus kept on the picker or the order beside it.
    function tierSaid( kind, name ) {
        var t = window.bundleBossOfferGift || {};
        if ( window.bundleBossGiftSay && t[ kind ] && name ) {
            window.bundleBossGiftSay( t[ kind ].replace( '%s', name ) );
        }
        if ( window.bundleBossGiftLand ) {
            window.bundleBossGiftLand();
        }
    }

    // One tier of a spend offer, as the classic cart draws it
    // (offers-tiers__premium_only.php bundle_boss_tier_picks_html()): still to
    // choose, its gifts; chosen (option E), its ✓ lines where it was, and
    // Change opens its gifts in that same place, Done closes them.
    // o: { cart (the Cart block, else the checkout), open (Change opened it),
    // busy, take( e, c, t ), toggle( t, on ) }.
    function tierPick( m, t, o ) {
        var chosen = ! t.ready && ! t.stop && t.done && t.done.length;
        var open = !! t.stop || ( chosen && o.open );
        var key = m.id + '-' + t.t;
        var done = chosen ? el(
            'div',
            { className: 'bb-gt-done' },
            t.done.map( function ( d, i ) {
                var a = t.win
                    ? { className: 'bb-gt-btn bb-offer-gift-open', href: t.win.url, role: 'button', 'aria-haspopup': 'dialog', 'aria-label': d.label, 'data-bb-gift-win': JSON.stringify( t.win.win ) }
                    : { className: 'bb-gt-btn bb-gt-redo', href: t.redo, role: 'button', 'aria-expanded': open ? 'true' : 'false', 'aria-label': d.label, onClick: function ( e ) { e.preventDefault(); o.toggle( t.t, true ); } };
                return el(
                    'div',
                    { className: 'bb-gt-row', key: i },
                    el( 'img', { src: d.img, alt: '', loading: 'lazy' } ),
                    el( 'span', { className: 'bb-gt-txt' }, el( 'b', null, el( 'span', { className: 'bb-gt-tick', 'aria-hidden': 'true' }, '✓' ), d.name ), el( 'span', { className: 'bb-gt-cap' }, d.cap ) ),
                    el( 'a', a, t.chg )
                );
            } )
        ) : null;
        return el(
            'div',
            { className: 'bb-gt-pick' + ( o.cart && t.ready ? ' is-ready' : '' ) + ( chosen ? ' is-chosen' : '' ) + ( open ? ' is-open' : '' ), key: 't' + t.t, id: ( o.cart ? 'bb-gt-' : 'bb-gt-co-' ) + key, 'data-bb-gt-tier': key, tabIndex: -1 },
            done,
            el(
                'h3',
                { className: 'bb-gt-h' },
                'simple' !== m.look && t.mark ? el( 'span', { className: 'bb-gt-hmk' }, el( 'img', { src: t.mark, alt: '' } ) ) : el( 'span', { className: 'bb-gt-hmk is-dot' } ),
                el( 'span', null, o.cart && t.ready ? t.lead : t.head ),
                el( 'span', { className: 'bb-gt-tags' }, el( 'span', { className: 'bb-gt-tag' }, t.tag ), t.count ? el( 'span', { className: 'bb-gt-count' }, t.count ) : null ),
                chosen ? el( 'a', { className: 'bb-gt-fold', role: 'button', href: String( t.redo ).replace( /[?&]bb_gt_open=[^&#]*/, '' ), onClick: function ( e ) { e.preventDefault(); o.toggle( t.t, false ); } }, t.fold ) : null
            ),
            el(
                'ul',
                // Rows on a desktop; a phone swipes a tier of several (css/offers.css).
                { className: 'bb-gt-cards is-rows' + ( o.cart && t.cards.length > 1 && 'simple' !== m.look ? ' is-many' : '' ), 'aria-label': t.head + ', ' + t.tag },
                t.cards.map( function ( c, i ) {
                    var a = c.win
                        ? { className: 'bb-gt-btn bb-offer-gift-open', href: c.url, role: 'button', 'aria-haspopup': 'dialog', 'aria-label': c.label, 'data-bb-gift-win': JSON.stringify( c.win ) }
                        : { className: 'bb-gt-btn', href: c.url, 'aria-label': c.label, 'aria-disabled': c.dim ? 'true' : undefined, 'aria-busy': o.busy === c.url ? 'true' : undefined, onClick: function ( e ) { o.take( e, c, t ); } };
                    return el(
                        'li',
                        { className: 'bb-gt-card' + ( c.on ? ' is-on' : '' ) + ( c.dim ? ' is-full' : '' ), key: i },
                        el( 'img', { src: c.img, alt: '', loading: 'lazy' } ),
                        el( 'span', { className: 'bb-gt-txt' }, el( 'b', null, c.name ), c.cap ? el( 'span', { className: 'bb-gt-cap' }, c.cap ) : null, el( 'span', { className: 'bb-gt-price' }, c.was ? el( 'del', null, c.was ) : null, c.was ? ' ' : null, c.now ),
                            // An added gift with options: Change, its colour and size in its window.
                            c.chg ? el( 'a', { className: 'bb-gt-chg bb-offer-gift-open', href: c.chg.url, role: 'button', 'aria-haspopup': 'dialog', 'aria-label': c.chg.label, 'data-bb-gift-win': JSON.stringify( c.chg.win ) }, c.chg.btn ) : null ),
                        el( 'a', a, c.btn )
                    );
                } )
            ),
            t.stop ? el( 'p', { className: 'bb-gt-stop', role: 'status' }, t.stop ) : null
        );
    }

    // Which chosen tiers Change opened, and the focus after Change or Done:
    // the tier itself once open, its Change once closed again.
    function useTierOpen( id ) {
        var openState = wp.element.useState( {} );
        var opened = openState[ 0 ], setOpened = openState[ 1 ];
        var focusRef = wp.element.useRef( null );
        wp.element.useEffect( function () {
            var f = focusRef.current;
            focusRef.current = null;
            var p = f ? document.querySelector( f.sel + ' [data-bb-gt-tier="' + id + '-' + f.t + '"]' ) : null;
            var to = p ? ( f.on ? p : p.querySelector( '.bb-gt-redo' ) ) : null;
            if ( to ) {
                to.focus( { preventScroll: true } );
            }
        }, [ opened ] );
        return {
            opened: opened,
            set: function ( t, on, sel ) {
                focusRef.current = sel ? { t: t, on: on, sel: sel } : null;
                setOpened( function ( was ) {
                    var next = Object.assign( {}, was );
                    if ( on ) {
                        next[ t ] = true;
                    } else {
                        delete next[ t ];
                    }
                    return next;
                } );
            }
        };
    }

    // The press answered through the Store API, the shopper's view held where
    // the tier pressed is (js/tiers-mini-cart): the gift's line goes in above.
    function tierStore( e, data, name, kind, then ) {
        var store = wc.blocksCheckout && wc.blocksCheckout.extensionCartUpdate;
        var api = window.bundleBossTier;
        var pressed = api ? api.pressedKey( e.currentTarget ) : '';
        if ( api ) {
            api.hold( e.currentTarget );
        }
        return store( { namespace: 'bundle-boss-tier', data: data } )
            .then( function () {
                // The focus once the block has drawn the press (its ✓ line), before the fallback in tierSaid.
                if ( api ) {
                    setTimeout( function () { api.land( pressed, name ); }, 40 );
                }
                tierSaid( kind, name );
            } )
            .catch( function () {} )
            .then( function () {
                if ( api ) {
                    api.letGo();
                }
                if ( then ) {
                    then();
                }
            } );
    }

    // The Checkout block: the gift cards for an offer chosen at checkout
    // (#170), while a gift waits. No bar and no locked tiers: only a gift
    // already earned. Add takes it through the Store API, so the order redraws
    // without leaving. Once drawn on this checkout the cards stay, a tier
    // chosen as its ✓ lines, the last one too (they went as the last gift
    // went in, and read as the gifts gone).
    function CheckoutTiers( props ) {
        var m = props.m;
        var busyState = wp.element.useState( '' );
        var busy = busyState[ 0 ], setBusy = busyState[ 1 ];
        var seenState = wp.element.useState( false );
        var seen = seenState[ 0 ], setSeen = seenState[ 1 ];
        var open = useTierOpen( m ? m.id : 0 );
        var due = !! ( m && m.due );
        wp.element.useEffect( function () {
            if ( due && ! seen ) {
                setSeen( true );
            }
        }, [ due ] );
        if ( ! m ) {
            return null;
        }
        // A gift that left the order (a coupon took it under its tier) is said
        // here too, where the shopper is looking, with the way to have it back
        // in the cart bar's words (no bar is drawn at checkout).
        var notice = m.notice ? el( 'p', { className: 'bb-gt-notice', role: 'status' }, m.way ? m.notice + ' ' + m.way : m.notice ) : null;
        var tiers = due || seen ? ( m.tiers || [] ).filter( function ( t ) {
            return t.cards.length || ( t.done && t.done.length );
        } ) : [];
        if ( ! tiers.length ) {
            return notice ? el( 'div', { className: 'bb-gt is-compact is-checkout' + ( 'simple' === m.look ? ' is-simple' : '' ), 'data-bb-gt': m.id }, notice ) : null;
        }
        function take( e, c, t ) {
            var u = c.url ? new URL( c.url, window.location.href ) : null;
            var data = ! u ? null : ( u.searchParams.get( 'remove_item' ) ? { remove: u.searchParams.get( 'remove_item' ) } : ( u.searchParams.get( 'bb_tier_add' ) ? { offer: u.searchParams.get( 'bb_tier_add' ), tier: u.searchParams.get( 'bb_tier' ), gift: u.searchParams.get( 'bb_gift' ) } : null ) );
            if ( c.win || ! data || c.dim || ! ( wc.blocksCheckout && wc.blocksCheckout.extensionCartUpdate ) ) {
                return; // a gift with options opens its window (js/offer-gift); no Store API: the link itself
            }
            e.preventDefault();
            if ( busy ) {
                return;
            }
            setBusy( c.url );
            tierStore( e, data, c.name, data.remove ? 'removed' : 'added', function () { setBusy( '' ); open.set( t.t, false ); } );
        }
        return el(
            'div',
            { className: 'bb-gt is-compact is-checkout' + ( 'simple' === m.look ? ' is-simple' : '' ), 'data-bb-gt': m.id },
            notice,
            tiers.map( function ( t ) {
                return tierPick( m, t, { cart: false, open: !! open.opened[ t.t ], busy: busy, take: take, toggle: function ( tt, on ) { open.set( tt, on, '.wp-block-woocommerce-checkout' ); } } );
            } )
        );
    }

    function CartMeta( props ) {
        var data = ( props.extensions && props.extensions[ 'bundle-boss' ] ) || {};
        // What the offers save, as the classic cart's "You save" row (the
        // blocks showed each line's saving and never the total).
        var saving = data.offer_saving ? el(
            'div',
            { className: 'wc-block-components-totals-item bb-offer-saving', key: 'saving' },
            el( 'span', { className: 'wc-block-components-totals-item__label' }, ( window.bundleBossBlockCart || {} ).youSave || 'Total savings' ),
            el( 'span', { className: 'wc-block-components-totals-item__value' }, data.offer_saving )
        ) : null;
        // On the Checkout block: the returns rule, the saving, and a gift still to be chosen.
        if ( 'checkout' === ( ( window.bundleBossBlockCart || {} ).where ) ) {
            var picks = ( data.offer_choices || [] ).filter( function ( c ) { return c && c.tier && c.tier.checkout; } ).map( function ( c ) {
                return el( CheckoutTiers, { m: c.tier, key: c.key } );
            } );
            // A gift's returns rule, said before payment in the classic
            // checkout's order: Total, Total savings, then the rule. On a
            // phone the summary sits just above Place order, so the rule does too.
            var said = ( Array.isArray( data.offer_returns ) ? data.offer_returns : [] ).filter( function ( s ) { return s; } );
            var lines = [];
            said.join( '\n' ).split( '\n' ).forEach( function ( s, i ) {
                if ( i ) {
                    lines.push( el( 'br', { key: 'b' + i } ) );
                }
                lines.push( s ); // a line each, as the classic row's breaks
            } );
            var returns = said.length ? el.apply( null, [ 'p', { className: 'bb-offer-returns', key: 'returns' } ].concat( lines ) ) : null;
            return el( wp.element.Fragment, null, picks, saving, returns, el( CheckoutWaiting, { wait: data.offer_waiting, key: 'wait' } ) );
        }
        var warnings = data.stock_warnings || [];
        var upsells = data.upsells || [];
        var fbt = data.fbt_offers || [];
        var nudges = data.offer_nudges || [];
        var choices = data.offer_choices || [];
        if ( ! warnings.length && ! upsells.length && ! fbt.length && ! nudges.length && ! choices.length ) {
            return saving;
        }

        var children = saving ? [ saving ] : [];
        if ( warnings.length ) {
            children.push(
                el(
                    'div',
                    { className: 'bb-stock-warning', role: 'alert', key: 'warn' },
                    warnings.map( function ( msg, i ) {
                        return el( 'p', { className: 'bb-stock-warning-line', key: i }, msg );
                    } )
                )
            );
        }
        if ( upsells.length ) {
            children.push(
                el(
                    'div',
                    { className: 'bb-upsell-slot', key: 'upsell' },
                    upsells.map( function ( u, i ) {
                        return el( Callout, { upsell: u, key: i } );
                    } )
                )
            );
        }
        if ( nudges.length ) {
            // Buy one, get one: what each line can add, free or at the deal price.
            children.push(
                el(
                    'div',
                    { className: 'bb-offer-nudges', key: 'nudges' },
                    nudges.map( function ( n ) {
                        return el(
                            'div',
                            { className: 'bb-offer-nudge' + ( n.more ? ' bb-offer-more' : '' ), key: n.key },
                            el( 'span', null, el( 'b', null, n.name ), ' ', n.say ),
                            // A gift that asks its options opens in the window over the cart (Pro: js/offer-gift).
                            // Add options on a gift that went in by itself, too (bb-offer-more).
                            n.btn ? el( 'a', n.win ? { className: 'bb-offer-take bb-offer-gift-open', href: n.url, role: 'button', 'aria-haspopup': 'dialog', 'data-bb-gift-win': JSON.stringify( n.win ) } : { className: 'bb-offer-take', href: n.url }, n.btn ) : null
                        );
                    } )
                )
            );
        }
        if ( choices.length ) {
            // Choose a gift: the same cards as the classic cart.
            var firstTier = 0; // the first spend offer's panel is #bb-gifts
            choices.forEach( function ( c ) {
                if ( c.tier ) {
                    children.push( el( TierPicker, { m: c.tier, key: c.key, first: ! firstTier++ } ) );
                    return;
                }
                children.push(
                    el(
                        'div',
                        { className: 'bb-offer-choose', role: 'group', 'aria-label': c.label, key: c.key },
                        el( 'p', { className: 'bb-offer-choose-h' }, c.heading ),
                        el(
                            'div',
                            { className: 'bb-offer-choose-row' },
                            c.gifts.map( function ( g, i ) {
                                return el(
                                    'a',
                                    { className: 'bb-offer-gift', href: g.url, key: i },
                                    el( 'img', { src: g.img, alt: '', loading: 'lazy' } ),
                                    el( 'span', { className: 'bb-offer-gift-name' }, g.name ),
                                    el( 'span', { className: 'bb-offer-gift-price' }, el( 'del', null, g.was ), ' ', g.now ),
                                    el( 'span', { className: 'bb-offer-gift-btn' }, g.btn || c.choose )
                                );
                            } )
                        )
                    )
                );
            } );
        }
        if ( fbt.length ) {
            children.push( el( FbtOffers, { offers: fbt, key: 'fbt' } ) );
        }
        return el( wp.element.Fragment, null, children );
    }

    // Free gifts by spend (Pro, #170, #173): the same band and panel as the
    // classic cart (offers-tiers__premium_only.php draws those). The band (the
    // one line and the bar) opens the cart above its items: drawn into a host
    // just before the Cart block, outside the block's own tree. The panel by
    // the totals holds only the tiers still to choose; a chosen gift is its
    // cart line, whose Change opens its tier here. Each card's button is a
    // link, as the gift cards above are; a gift with a colour and size opens
    // its window (js/offer-gift), which adds it through the Store API.
    function bandHost() {
        var host = document.querySelector( '.bb-gt-top-host' );
        var cart = document.querySelector( '.wp-block-woocommerce-cart' );
        if ( host || ! cart || ! cart.parentNode ) {
            return host;
        }
        host = document.createElement( 'div' );
        // As wide as the cart under it (a theme draws the Cart block wide).
        host.className = [ 'bb-gt-top', 'bb-gt-top-host' ].concat( cart.className.match( /\balign(?:wide|full)\b/g ) || [] ).join( ' ' );
        cart.parentNode.insertBefore( host, cart );
        return host;
    }

    function TierPicker( props ) {
        var m = props.m;
        var n = m.markers.length;
        var busyState = wp.element.useState( '' );
        var busy = busyState[ 0 ], setBusy = busyState[ 1 ];
        var open = useTierOpen( m.id );
        var jumpState = wp.element.useState( -1 );
        var jump = jumpState[ 0 ], setJump = jumpState[ 1 ];
        var hostState = wp.element.useState( bandHost );
        var host = hostState[ 0 ];
        var panelRef = wp.element.useRef( null );
        // Change on a gift's cart line: its tier opens here, with the gift chosen and the others to swap it for.
        wp.element.useEffect( function () {
            function onOpen( e ) {
                var hit = String( ( e.detail && e.detail.tier ) || '' ).split( '-' );
                if ( String( m.id ) !== hit[ 0 ] ) {
                    return;
                }
                e.detail.done = true;
                open.set( parseInt( hit[ 1 ], 10 ), true );
                setJump( parseInt( hit[ 1 ], 10 ) );
            }
            window.addEventListener( 'bb-gt-open', onOpen );
            return function () { window.removeEventListener( 'bb-gt-open', onOpen ); };
        }, [ m.id ] );
        // From a cart line, far from the panel: the tier is brought into view.
        wp.element.useEffect( function () {
            if ( jump < 0 ) {
                return;
            }
            setJump( -1 );
            var t = document.getElementById( 'bb-gt-' + m.id + '-' + jump );
            if ( t ) {
                t.scrollIntoView( { block: 'start', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
                t.focus( { preventScroll: true } );
            }
        }, [ jump ] );
        // "Choose your gift" from a product page (cart/#bb-gifts): the panel is drawn after the page
        // has loaded, so the browser found nothing to land on; once, it lands here.
        wp.element.useEffect( function () {
            if ( props.first && '#bb-gifts' === window.location.hash && ! window.bundleBossGiftsLanded && panelRef.current ) {
                window.bundleBossGiftsLanded = true;
                panelRef.current.scrollIntoView( { block: 'start' } );
            }
        } );
        // Add, and "✓ Added" (which takes the gift out), through the Store API:
        // the block redraws in place, where the shopper is (a link reloaded the
        // page and left a phone at its top, the change off screen).
        function take( e, c, t ) {
            var store = wc.blocksCheckout && wc.blocksCheckout.extensionCartUpdate;
            var u = c.url ? new URL( c.url, window.location.href ) : null;
            var data = ! u ? null : ( u.searchParams.get( 'remove_item' ) ? { remove: u.searchParams.get( 'remove_item' ) } : ( u.searchParams.get( 'bb_tier_add' ) ? { offer: u.searchParams.get( 'bb_tier_add' ), tier: u.searchParams.get( 'bb_tier' ), gift: u.searchParams.get( 'bb_gift' ) } : null ) );
            if ( c.win || ! store || ! data ) {
                return; // a gift with options opens its window (js/offer-gift); no Store API: the link itself
            }
            e.preventDefault();
            if ( busy ) {
                return;
            }
            setBusy( c.url );
            // Only the tier pressed changes: once answered it shows what the press did (its ✓ line).
            tierStore( e, data, c.name, data.remove ? 'removed' : 'added', function () { setBusy( '' ); open.set( t.t, false ); } );
        }
        var to = props.first ? '#bb-gifts' : '#bb-gt-' + m.id;
        var say = m.due ? el( 'b', null, m.say ) : m.say;
        var band = el(
            'div',
            { className: 'bb-gt bb-gt-band' + ( 'simple' === m.look ? ' is-simple' : '' ), 'data-bb-gt': m.id },
            m.notice ? el( 'p', { className: 'bb-gt-notice', role: 'status' }, m.notice ) : null,
            el(
                'div',
                { className: 'bb-gt-bar' },
                el(
                    'p',
                    { className: 'bb-gt-say' },
                    'say' === m.link ? el( 'a', { className: 'bb-gt-jump', href: to }, say ) : say,
                    'go' === m.link && m.go ? el( 'a', { className: 'bb-gt-go', href: to }, m.go ) : null,
                    m.then ? el( 'span', { className: 'bb-gt-then' }, m.then ) : null
                ),
                el(
                    'div',
                    { className: 'bb-gt-track', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': Math.round( m.fill ), 'aria-valuetext': m.text },
                    el( 'span', { className: 'bb-gt-rail', 'aria-hidden': 'true' }, el( 'i', { style: { width: m.fill + '%' } } ) ),
                    m.markers.map( function ( mk, i ) {
                        var at = ( ( i + 1 ) / n * 100 ) + '%';
                        return [
                            el( 'span', { className: 'bb-gt-mk' + ( mk.on ? ' is-on' : '' ), style: { '--bb-at': at }, 'aria-hidden': 'true', key: 'mk' + i }, 'simple' !== m.look && mk.img ? el( 'img', { src: mk.img, alt: '' } ) : null ),
                            el( 'span', { className: 'bb-gt-at', style: { '--bb-at': at }, 'aria-hidden': 'true', key: 'at' + i }, mk.at )
                        ];
                    } )
                ),
                el( 'p', { className: 'bb-gt-basis' }, m.basis )
            )
        );
        // Every tier where it is: still to choose, open; chosen, its ✓ lines (open once its Change is pressed);
        // a refused Add, open, saying why inside.
        var tiers = m.tiers.map( function ( t ) {
            return tierPick( m, t, { cart: true, open: !! open.opened[ t.t ], busy: busy, take: take, toggle: function ( tt, on ) { open.set( tt, on, '.wp-block-woocommerce-cart' ); } } );
        } );
        var panel = tiers.length ? el(
            'div',
            { className: 'bb-gt bb-gt-panel' + ( 'simple' === m.look ? ' is-simple' : '' ), 'data-bb-gt': m.id, id: props.first ? 'bb-gifts' : undefined, ref: panelRef },
            tiers
        ) : null;
        return el(
            wp.element.Fragment,
            null,
            host && wp.element.createPortal ? wp.element.createPortal( band, host ) : band,
            panel
        );
    }

    // A line an offer made free says Free, as the classic cart does, never
    // "£0.00": the row gets a class (blocks.php draws the word with CSS, as a
    // row's contents are never touched).
    // A bundle row in the Cart block, from its own line: bundle-boss-cart-item
    // (its details stacked) and, on a bundle the shopper can change,
    // bundle-boss-cart-edit (the "(Edit)" beside its name). React draws the
    // class with the row, so a reorder, a remove or an add never leaves it on
    // another line (walk 3: "(Edit)" on a fixed set).
    if ( wc.blocksCheckout.registerCheckoutFilters ) {
        wc.blocksCheckout.registerCheckoutFilters( 'bundle-boss-offers', {
            cartItemClass: function ( value, extensions, args ) {
                var e = extensions && extensions[ 'bundle-boss' ];
                var add = [];
                if ( e && e.offer_free ) {
                    add.push( 'bb-offer-free' );
                }
                if ( e && e.offer_nowas ) {
                    add.push( 'bb-offer-nowas' ); // its offer shows no prices: Free alone
                }
                if ( e && e.bundle_line && ( ! args || ! args.context || 'cart' === args.context ) ) {
                    add.push( 'bundle-boss-cart-item' );
                    if ( 'edit' === e.bundle_line ) {
                        add.push( 'bundle-boss-cart-edit' );
                    }
                }
                return add.length ? ( value ? value + ' ' : '' ) + add.join( ' ' ) : value;
            },
            // A bundle hidden from the catalogue: WooCommerce prints its name
            // as plain text, not a link, so the "(Edit)" drawn beside the
            // name link never showed (walk 4, a hidden kit). Such a row gets
            // the classic cart's own "(Edit)" link after its name, to the
            // line's edit page (its permalink carries bb_edit_key). A name
            // that is a link keeps the drawn word: a link inside a link
            // would be split apart by the browser.
            itemName: function ( value, extensions, args ) {
                var e = extensions && extensions[ 'bundle-boss' ];
                var item = args && args.cartItem;
                if ( ! e || 'edit' !== e.bundle_line || ! item || ! args.context || 'cart' !== args.context ) {
                    return value;
                }
                var vis = item.catalog_visibility;
                var url = String( item.permalink || '' );
                if ( ( 'hidden' !== vis && 'search' !== vis ) || url.indexOf( 'bb_edit_key=' ) === -1 ) {
                    return value;
                }
                var word = ( window.bundleBossBlockCart || {} ).edit || 'Edit';
                var attr = function ( s ) {
                    return String( s ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
                };
                return value + ' <small class="bb-cart-edit" style="white-space:nowrap">(<a href="' + attr( url ) + '" class="bundle-boss-edit-bundle">' + attr( word ) + '</a>)</small>';
            }
        } );
    }

    wp.plugins.registerPlugin( 'bundle-boss-tier-upsell', {
        render: function () {
            return el( OrderMeta, null, el( CartMeta ) );
        },
        scope: 'woocommerce-checkout',
    } );
} )( window.wp, window.wc );
