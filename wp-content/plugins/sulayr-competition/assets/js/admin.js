/* Hides the elements of a list that do not match the search, without case or accents. */
( function () {
    'use strict';

    const normalize = ( text ) => text.normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).toLowerCase();

    document.querySelectorAll( '[data-sulayr-calendar-search]' ).forEach( ( input ) => {
        const list = document.getElementById( input.dataset.sulayrCalendarSearch );
        if ( ! list ) {
            return;
        }
        input.addEventListener( 'input', () => {
            const words = normalize( input.value ).split( /\s+/ ).filter( Boolean );
            Array.from( list.children ).forEach( ( item ) => {
                const text = normalize( item.textContent );
                const checked = item.querySelector( 'input[type="checkbox"]:checked' );
                item.hidden = ! checked && ! words.every( ( word ) => text.includes( word ) );
            } );
        } );
        // Enter would send the form.
        input.addEventListener( 'keydown', ( event ) => {
            if ( 'Enter' === event.key ) {
                event.preventDefault();
            }
        } );
    } );
}() );
