jQuery( function ( $ ) {
    // WooCommerce core only toggles show_if_/hide_if_ for its own product
    // types, so the bundle type drives its own tab visibility here.
    function showBundleTabs() {
        $( '.show_if_bundle' ).show();
        $( '.hide_if_bundle' ).hide();

        // WC's manual stock-status radio is meaningless for a bundle — its
        // availability is derived from the items and the bundle stock cap and
        // written on save — so hide it; the Inventory tab keeps only the SKU,
        // GTIN and the bundle stock cap, all of which work.
        $( '.stock_status_field' ).hide();

        // The General tab is empty for a bundle (its price lives in Bundle
        // Pricing and its stock in Inventory), so it is hidden. If that left
        // the active tab hidden, open the first visible one + its panel.
        var $tabs   = $( '.product_data_tabs li' );
        var $active = $tabs.filter( '.active' );
        if ( ! $active.length || ! $active.is( ':visible' ) ) {
            var $first = $tabs.filter( ':visible' ).first();
            if ( $first.length ) {
                $tabs.removeClass( 'active' );
                $first.addClass( 'active' );
                $( '#woocommerce-product-data div.panel' ).hide();
                $( $first.find( 'a' ).attr( 'href' ) ).show();
            }
        }
    }

    // WC fires this when the product type dropdown changes.
    $( 'body' ).on( 'woocommerce-product-type-change', function ( e, val ) {
        if ( val === 'bundle' ) {
            showBundleTabs();
        } else {
            $( '.show_if_bundle' ).hide();
            // Undo the bundle-only hides if the type was switched away from bundle,
            // so the General tab and stock-status field return for the new type.
            $( '.general_tab, #general_product_data, .stock_status_field' ).show();
        }
    } );

    // Apply immediately on page load for an already-bundle product.
    if ( $( '#product-type' ).val() === 'bundle' ) {
        showBundleTabs();
    }
} );
