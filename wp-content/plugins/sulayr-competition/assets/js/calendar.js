/* «Copiar enlace» and the confirmation of «Regenerar». Without JS the link can be selected by hand. */
( function () {
    'use strict';

    document.querySelectorAll( '[data-sulayr-cal-copy]' ).forEach( ( button ) => {
        const input = document.getElementById( button.dataset.sulayrCalCopy );
        const label = button.textContent;
        button.hidden = false;
        button.addEventListener( 'click', async () => {
            input.select();
            let copied = false;
            try {
                await navigator.clipboard.writeText( input.value );
                copied = true;
            } catch ( error ) {
                // Without HTTPS there is no clipboard API.
                copied = document.execCommand( 'copy' );
            }
            if ( copied ) {
                button.textContent = button.dataset.done;
                setTimeout( () => {
                    button.textContent = label;
                }, 2500 );
            }
        } );
    } );

    document.querySelectorAll( '[data-sulayr-cal-confirm]' ).forEach( ( button ) => {
        button.addEventListener( 'click', ( event ) => {
            if ( ! window.confirm( button.dataset.sulayrCalConfirm ) ) {
                event.preventDefault();
            }
        } );
    } );
}() );
