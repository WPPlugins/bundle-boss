jQuery( function ( $ ) {
    'use strict';

    if ( typeof bundleBossTour === 'undefined' || typeof $.fn.pointer === 'undefined' ) {
        return;
    }

    var steps     = bundleBossTour.steps || [];
    var dismissed = false;
    var advancing = false;
    var repositionTimer;

    // One pointer ID covers the whole tour: closing, skipping or finishing
    // at any step retires it for this user via core's dismissal endpoint.
    function dismissTour() {
        if ( dismissed ) { return; }
        dismissed = true;
        $.post( window.ajaxurl, {
            action:  'dismiss-wp-pointer',
            pointer: bundleBossTour.pointerId,
        } );
    }

    // Closing must also cancel the pending re-anchor: wp-pointer's
    // reposition() calls .show(), so a timer that outlives its step
    // would resurrect a closed pointer.
    function hideWidget( $target ) {
        clearTimeout( repositionTimer );
        var widget = $target.pointer( 'widget' );
        if ( widget && widget.length ) {
            widget.stop( true, true ).hide();
        }
    }

    // Closing to move between steps must not count as "leave me alone".
    function closeQuietly( $target ) {
        advancing = true;
        $target.pointer( 'close' );
        advancing = false;
        hideWidget( $target );
    }

    function buttonsFor( index, $target ) {
        return function () {
            var isLast = index === steps.length - 1;
            var label  = steps[ index ].navigate ? bundleBossTour.i18n.start
                : ( isLast ? bundleBossTour.i18n.finish : bundleBossTour.i18n.next );
            var $next  = $( '<button type="button" class="button button-primary"></button>' ).text( label );
            var $skip  = $( '<button type="button" class="button"></button>' ).text( bundleBossTour.i18n.skip );
            var $wrap  = $( '<span class="bb-tour-buttons"></span>' )
                .css( { display: 'flex', gap: '8px' } )
                .append( $skip );

            $next.on( 'click.bbTour', function ( e ) {
                e.preventDefault();
                if ( steps[ index ].navigate ) {
                    // The list-screen invitation: head to the editor, where
                    // the tour resumes (still undismissed).
                    closeQuietly( $target );
                    window.location.href = bundleBossTour.addNewUrl;
                } else if ( isLast ) {
                    $target.pointer( 'close' ); // close callback dismisses
                    hideWidget( $target );
                } else {
                    closeQuietly( $target );
                    showStep( index + 1 );
                }
            } );
            $skip.on( 'click.bbTour', function ( e ) {
                e.preventDefault();
                $target.pointer( 'close' ); // close callback dismisses
                hideWidget( $target );
            } );

            // Selection-driven steps advance when the merchant acts on the
            // instruction; a Next button there would close onto nothing.
            if ( ! steps[ index ].waitFor ) {
                $wrap.append( $next );
            }
            return $wrap;
        };
    }

    function showStep( index ) {
        var step = steps[ index ];
        if ( ! step ) { return; }

        var $target = $( step.target ).filter( ':visible' ).first();

        // Anchors inside the bundle tabs only exist once the type is
        // bundle; wait for the selector to flip rather than pointing
        // at a hidden element.
        if ( ! $target.length ) {
            $( '#product-type' ).one( 'change.bbTour', function () {
                setTimeout( function () { showStep( index ); }, 200 );
            } );
            return;
        }

        $target.pointer( {
            content: '<h3>' + step.title + '</h3><p>' + step.content + '</p>',
            position: step.position,
            pointerClass: 'wp-pointer bb-tour-pointer',
            buttons: buttonsFor( index, $target ),
            // Any close that isn't a step advance counts as "leave me alone".
            close: function () {
                if ( ! advancing ) {
                    dismissTour();
                }
            },
        } ).pointer( 'open' );

        // wp-pointer positions correctly but never scrolls; on a fresh
        // editor the product data box starts below the fold.
        var widget = $target.pointer( 'widget' );
        if ( widget && widget.length && widget[0].scrollIntoView ) {
            widget[0].scrollIntoView( { block: 'center', behavior: 'smooth' } );
        }

        // The editor keeps reflowing after load (metaboxes, editor init);
        // re-anchor once things settle so the arrow lands on the target.
        clearTimeout( repositionTimer );
        repositionTimer = setTimeout( function () {
            $target.pointer( 'reposition' );
        }, 600 );

        // Step 1 asks the merchant to actually pick Bundle: advance on the
        // real selection instead of making them click Next as well.
        if ( step.waitFor === 'bundle-type' ) {
            $( '#product-type' ).one( 'change.bbTourAdvance', function () {
                if ( $( this ).val() === 'bundle' ) {
                    closeQuietly( $target );
                    setTimeout( function () { showStep( index + 1 ); }, 200 );
                }
            } );
        }
    }

    if ( bundleBossTour.screen === 'editor' ) {
        // On a product that's already a bundle, skip straight to the
        // items step; on a fresh product start from the type selector. An
        // existing product of another type was opened to edit it: no bubble
        // over its panels until the merchant makes it a Bundle, then the
        // items step.
        if ( $( '#product-type' ).val() === 'bundle' ) {
            showStep( 1 );
        } else if ( bundleBossTour.fresh === '1' ) {
            showStep( 0 );
        } else {
            $( '#product-type' ).on( 'change.bbTourWait', function () {
                if ( $( this ).val() === 'bundle' ) {
                    $( '#product-type' ).off( 'change.bbTourWait' );
                    setTimeout( function () { showStep( 1 ); }, 200 );
                }
            } );
        }
    } else {
        showStep( 0 );
    }
} );
