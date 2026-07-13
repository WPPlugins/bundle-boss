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
    var keys = data.bundleKeys;

    function tagRows() {
        var rows = document.querySelectorAll( '.wc-block-cart-items__row[data-cart-item-key]' );
        for ( var i = 0; i < rows.length; i++ ) {
            if ( keys.indexOf( rows[ i ].getAttribute( 'data-cart-item-key' ) ) !== -1 ) {
                rows[ i ].classList.add( 'bundle-boss-cart-item' );
            }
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

    // The "Complete your order" FBT offers (Pro): a row of compact cards, each
    // a one-click "add and save" link to the same nonce'd server handler the
    // classic cart uses. Build-free, like the rest of this file.
    function FbtOffers( props ) {
        var labels = window.bundleBossBlockCart || {};
        return el(
            'div',
            { className: 'bb-cart-upsell' },
            el( 'h3', { className: 'bb-cart-upsell-title' }, labels.fbtTitle || 'Complete your order' ),
            el(
                'div',
                { className: 'bb-cart-upsell-row' },
                props.offers.map( function ( o, i ) {
                    return el(
                        'div',
                        { className: 'bb-cart-upsell-item', key: i },
                        el( 'img', { className: 'bb-cart-upsell-img', src: o.img, alt: '', loading: 'lazy' } ),
                        el( 'span', { className: 'bb-cart-upsell-name' }, o.name ),
                        el(
                            'span',
                            { className: 'bb-cart-upsell-price' },
                            o.was ? el( 'del', { key: 'was' }, o.was ) : null,
                            o.was ? ' ' : null,
                            o.price
                        ),
                        o.save ? el( 'span', { className: 'bb-cart-upsell-save', key: 'save' }, o.save ) : null,
                        el( 'a', { className: 'bb-cart-upsell-add', href: o.add_url }, labels.fbtAddLabel || 'Add' )
                    );
                } )
            )
        );
    }

    // One child component reads the Store API extension once and renders the
    // stock warnings, the tier-upsell nudges, and the FBT offers. Stock warnings
    // come first: a bundle the shopper can no longer buy in full matters more
    // than a nudge to add more. The warning text mirrors the classic cart's
    // notices, since both are built from bundle_boss_cart_component_shortages().
    function CartMeta( props ) {
        var data = ( props.extensions && props.extensions[ 'bundle-boss' ] ) || {};
        var warnings = data.stock_warnings || [];
        var upsells = data.upsells || [];
        var fbt = data.fbt_offers || [];
        if ( ! warnings.length && ! upsells.length && ! fbt.length ) {
            return null;
        }

        var children = [];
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
        if ( fbt.length ) {
            children.push( el( FbtOffers, { offers: fbt, key: 'fbt' } ) );
        }
        return el( wp.element.Fragment, null, children );
    }

    wp.plugins.registerPlugin( 'bundle-boss-tier-upsell', {
        render: function () {
            return el( OrderMeta, null, el( CartMeta ) );
        },
        scope: 'woocommerce-checkout',
    } );
} )( window.wp, window.wc );
