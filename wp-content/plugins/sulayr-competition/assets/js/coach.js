/* Calendar of the coach: filters and detail in a dialog. All the data is already in the page. */
( function () {
    'use strict';

    const filters = document.getElementById( 'cc-filters' );
    if ( ! filters || 'function' !== typeof HTMLDialogElement ) {
        // Without them the page stays as the whole list.
        return;
    }
    document.documentElement.classList.add( 'has-js' );

    const athlete = document.getElementById( 'cc-athlete' );
    const category = document.getElementById( 'cc-category' );
    const total = document.getElementById( 'cc-total' );
    const initialTotal = total.textContent;
    const items = Array.from( document.querySelectorAll( '.cc-item' ) ).map( ( element ) => ( {
        element,
        chip: document.querySelector( `.cc-chip[href="#${ element.id }"]` ),
        count: element.querySelector( '.cc-count' ),
        people: element.querySelector( '.cc-count' ).textContent,
        number: element.querySelectorAll( '[data-athlete]' ).length,
        categories: element.dataset.categories.split( ' ' ),
    } ) );

    // --- Detail ---
    const dialog = document.createElement( 'dialog' );
    dialog.className = 'cc-dialog';
    dialog.setAttribute( 'aria-labelledby', 'cc-dialog-title' );
    dialog.innerHTML = '<div class="cc-dialog-box"><div class="cc-dialog-head"><h2 id="cc-dialog-title"></h2><button type="button">Cerrar</button></div><div class="cc-dialog-body"></div></div>';
    document.body.append( dialog );
    dialog.querySelector( 'button' ).addEventListener( 'click', () => dialog.close() );
    dialog.addEventListener( 'click', ( event ) => {
        // The box fills the dialog: only the backdrop is outside.
        if ( event.target === dialog ) {
            dialog.close();
        }
    } );

    const open = ( item ) => {
        const body = dialog.querySelector( '.cc-dialog-body' );
        dialog.querySelector( 'h2' ).textContent = item.element.querySelector( '.cc-name' ).textContent;
        dialog.style.cssText = item.element.style.cssText;
        dialog.classList.toggle( 'is-cancelled', item.element.classList.contains( 'is-cancelled' ) );
        const meta = item.element.querySelector( '.cc-meta' ).cloneNode( true );
        meta.querySelector( '.cc-count' ).textContent = item.people;
        body.replaceChildren( meta, item.element.querySelector( '.cc-detail' ).cloneNode( true ) );
        dialog.showModal();
        dialog.scrollTop = 0;
    };

    items.forEach( ( item ) => {
        const name = item.element.querySelector( '.cc-name' );
        const button = document.createElement( 'button' );
        button.type = 'button';
        button.className = 'cc-name';
        button.setAttribute( 'aria-haspopup', 'dialog' );
        button.textContent = name.textContent;
        name.replaceWith( button );
        button.addEventListener( 'click', () => open( item ) );
        item.chip.setAttribute( 'aria-haspopup', 'dialog' );
        item.chip.addEventListener( 'click', ( event ) => {
            event.preventDefault();
            open( item );
        } );
    } );

    // --- Filters ---
    const apply = () => {
        let shown = 0;
        items.forEach( ( item ) => {
            const mark = athlete.value ? item.element.querySelector( `[data-athlete="${ athlete.value }"]` ) : null;
            const visible = ( ! athlete.value || null !== mark ) && ( ! category.value || item.categories.includes( category.value ) );
            // With an athlete, their state instead of how many go.
            const text = mark ? mark.dataset.state : item.people;
            item.element.hidden = ! visible;
            item.chip.hidden = ! visible;
            item.count.textContent = mark ? `${ mark.dataset.icon } ${ text }` : text;
            item.chip.textContent = mark ? mark.dataset.icon : item.number;
            item.chip.title = `${ item.chip.dataset.label }, ${ text }`;
            item.chip.setAttribute( 'aria-label', item.chip.title );
            shown += visible ? 1 : 0;
        } );
        document.querySelectorAll( '.cc-month' ).forEach( ( month ) => {
            month.classList.toggle( 'is-empty', ! month.querySelector( '.cc-item:not( [hidden] )' ) );
        } );
        if ( ! athlete.value && ! category.value ) {
            total.textContent = initialTotal;
        } else if ( 0 === shown ) {
            total.textContent = total.dataset.none;
        } else {
            total.textContent = 1 === shown ? total.dataset.one : total.dataset.many.replace( '%d', shown );
        }
    };

    filters.addEventListener( 'change', apply );
    filters.addEventListener( 'submit', ( event ) => event.preventDefault() );
    // The fields are still full during the event.
    filters.addEventListener( 'reset', () => setTimeout( apply ) );
    filters.hidden = false;
    // The browser may restore the filters when it reloads.
    apply();
}() );
