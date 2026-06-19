jQuery( function ( $ ) {
    // WC fires this when the product type dropdown changes.
    $( 'body' ).on( 'woocommerce-product-type-change', function ( e, val ) {
        if ( val === 'bundle' ) {
            $( '.show_if_bundle' ).show();
            $( '.hide_if_bundle' ).hide();
        } else {
            $( '.show_if_bundle' ).hide();
        }
    } );

    // Trigger on page load so the right tabs are visible immediately.
    var current = $( '#product-type' ).val();
    if ( current === 'bundle' ) {
        $( '.show_if_bundle' ).show();
        $( '.hide_if_bundle' ).hide();
        // WC hides the General tab for non-simple types — keep it visible for bundle.
        $( '.general_tab' ).show();
        $( '#general_product_data' ).show();
    }
} );
