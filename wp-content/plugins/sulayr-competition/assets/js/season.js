/* [sulayr_calendario_competiciones]: filter by category and detail in a dialog. All the data is already in the page. */
( function () {
    'use strict';

    const calendars = document.querySelectorAll( '.sulayr-season.is-year' );
    if ( 0 === calendars.length || 'function' !== typeof HTMLDialogElement ) {
        // Without them every competition shows its detail.
        return;
    }

    const dialog = document.createElement( 'dialog' );
    dialog.className = 'ss-dialog';
    dialog.setAttribute( 'aria-labelledby', 'ss-dialog-title' );
    dialog.innerHTML = '<div class="ss-dialog-box"><div class="ss-dialog-head"><h2 id="ss-dialog-title"></h2><button type="button">Cerrar</button></div><div class="ss-dialog-body"></div></div>';
    document.body.append( dialog );
    dialog.querySelector( 'button' ).addEventListener( 'click', () => dialog.close() );
    dialog.addEventListener( 'click', ( event ) => {
        // The box fills the dialog: only the backdrop is outside.
        if ( event.target === dialog ) {
            dialog.close();
        }
    } );

    const open = ( element ) => {
        dialog.querySelector( 'h2' ).textContent = element.querySelector( '.ss-name' ).textContent;
        dialog.style.cssText = element.style.cssText;
        dialog.classList.toggle( 'is-cancelled', element.classList.contains( 'is-cancelled' ) );
        dialog.querySelector( '.ss-dialog-body' ).replaceChildren( element.querySelector( '.ss-meta' ).cloneNode( true ), element.querySelector( '.ss-detail' ).cloneNode( true ) );
        dialog.showModal();
        dialog.scrollTop = 0;
    };

    calendars.forEach( ( calendar ) => {
        const items = Array.from( calendar.querySelectorAll( '.ss-item' ) ).map( ( element ) => ( {
            element,
            chip: calendar.querySelector( `.ss-chip[href="#${ element.id }"]` ),
            categories: element.dataset.categories.split( ' ' ),
        } ) );
        calendar.classList.add( 'has-dialog' );

        items.forEach( ( { element, chip } ) => {
            const name = element.querySelector( '.ss-name' );
            const button = document.createElement( 'button' );
            button.type = 'button';
            button.className = 'ss-name';
            button.setAttribute( 'aria-haspopup', 'dialog' );
            button.textContent = name.textContent;
            name.replaceWith( button );
            button.addEventListener( 'click', () => open( element ) );
            chip.setAttribute( 'aria-haspopup', 'dialog' );
            chip.addEventListener( 'click', ( event ) => {
                event.preventDefault();
                open( element );
            } );
        } );

        const filter = calendar.querySelector( '.ss-filter' );
        if ( ! filter ) {
            return;
        }
        const total = calendar.querySelector( '.ss-total' );
        const select = filter.querySelector( 'select' );
        select.addEventListener( 'change', () => {
            let shown = 0;
            items.forEach( ( { element, chip, categories } ) => {
                const visible = ! select.value || categories.includes( select.value );
                element.hidden = ! visible;
                chip.hidden = ! visible;
                shown += visible ? 1 : 0;
            } );
            total.textContent = 1 === shown ? total.dataset.one : total.dataset.many.replace( '%d', shown );
        } );
        filter.hidden = false;
    } );
}() );
