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

    function Upsells( props ) {
        var data = props.extensions && props.extensions[ 'bundle-boss' ];
        var upsells = ( data && data.upsells ) || [];
        if ( ! upsells.length ) {
            return null;
        }
        return el(
            'div',
            { className: 'bb-upsell-slot' },
            upsells.map( function ( u, i ) {
                return el( Callout, { upsell: u, key: i } );
            } )
        );
    }

    wp.plugins.registerPlugin( 'bundle-boss-tier-upsell', {
        render: function () {
            return el( OrderMeta, null, el( Upsells ) );
        },
        scope: 'woocommerce-checkout',
    } );
} )( window.wp, window.wc );
