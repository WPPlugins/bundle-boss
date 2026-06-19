/**
 * Block-cart tier upsell: renders the progress-to-discount nudge into
 * the Cart block's ExperimentalOrderMeta slot, from the data the
 * Store API cart response carries under extensions['bundle-boss'].
 *
 * Deliberately build-free: plain createElement against the globals
 * WooCommerce registers (wp.element, wp.plugins, wc.blocksCheckout).
 */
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
