/**
 * Socios: búsqueda y filtros del listado sin recargar, y «Volver», «Anterior»
 * y «Siguiente» en la ficha (SPEC-ALTAS §22, G3 a G6 y G12).
 *
 * La lógica de los filtros es la de MembersMenu::row_matches(): el servidor
 * pinta el listado ya filtrado y este script lo vuelve a filtrar al escribir.
 *
 * Fases 3 y 4 (SPEC-ALTAS §24): selección del listado con «Copiar emails» y
 * «Exportar CSV» (I9) y registro de la ficha filtrable con «Ver más» (I4).
 */
( function () {
	'use strict';

	var NAV_KEY = 'sulayrMembersNav';
	var DEFAULT_STATUS = [ 'active' ];

	function normalize( text ) {
		return String( text || '' )
			.normalize( 'NFD' )
			.replace( /[̀-ͯ]/g, '' )
			.toLowerCase()
			.replace( /\s+/g, ' ' )
			.trim();
	}

	function storageGet() {
		try {
			return JSON.parse( window.sessionStorage.getItem( NAV_KEY ) || 'null' );
		} catch ( e ) {
			return null;
		}
	}

	function storageSet( value ) {
		try {
			window.sessionStorage.setItem( NAV_KEY, JSON.stringify( value ) );
		} catch ( e ) {
			// Sin almacenamiento no hay «Anterior» ni «Siguiente».
		}
	}

	function initList( form, table ) {
		var rows = Array.prototype.slice.call( table.querySelectorAll( 'tbody tr' ) );
		var search = form.querySelector( '#sulayr-member-search' );
		var searchAll = form.querySelector( '.sulayr-search-all' );
		var empty = document.querySelector( '.sulayr-members-empty' );
		var counter = document.querySelector( '.sulayr-members-count' );
		var submit = form.querySelector( '.sulayr-filter-submit' );
		var timer = null;

		if ( submit ) {
			submit.hidden = true;
		}

		function checked( name ) {
			return Array.prototype.slice.call( form.querySelectorAll( 'input[name="' + name + '[]"]:checked' ) ).map( function ( input ) {
				return input.value;
			} );
		}

		function state() {
			return {
				q: search.value,
				words: normalize( search.value ).split( ' ' ).filter( Boolean ),
				estado: checked( 'estado' ),
				tipo: form.elements.tipo.value,
				servicio: form.elements.servicio.value,
				cobro: form.elements.cobro.value,
				situacion: checked( 'situacion' )
			};
		}

		function matches( row, s, ignoreStatus ) {
			var d = row.dataset;
			if ( s.words.length ) {
				for ( var i = 0; i < s.words.length; i++ ) {
					if ( -1 === d.search.indexOf( s.words[ i ] ) ) {
						return false;
					}
				}
			} else if ( ! ignoreStatus && -1 === s.estado.indexOf( d.status ) ) {
				return false;
			}
			if ( s.tipo && d.type !== s.tipo ) {
				return false;
			}
			if ( s.servicio && -1 === ( ' ' + d.services + ' ' ).indexOf( ' ' + s.servicio + ' ' ) ) {
				return false;
			}
			if ( s.cobro && d.method !== s.cobro ) {
				return false;
			}
			var flags = ' ' + d.flags + ' ';
			for ( var j = 0; j < s.situacion.length; j++ ) {
				if ( -1 === flags.indexOf( ' ' + s.situacion[ j ] + ' ' ) ) {
					return false;
				}
			}
			return true;
		}

		function filterParams( s ) {
			var params = {
				q: s.q.trim(),
				estado: s.estado.join( ',' ) === DEFAULT_STATUS.join( ',' ) ? '' : ( s.estado.join( ',' ) || 'ninguno' ),
				tipo: s.tipo,
				servicio: s.servicio,
				situacion: s.situacion.join( ',' ),
				cobro: s.cobro
			};
			return params;
		}

		function withParams( href, params ) {
			var url = new URL( href, window.location.href );
			url.searchParams.delete( 'conservacion' );
			Object.keys( params ).forEach( function ( key ) {
				if ( params[ key ] ) {
					url.searchParams.set( key, params[ key ] );
				} else {
					url.searchParams.delete( key );
				}
			} );
			return url.toString();
		}

		function apply() {
			var s = state();
			var counts = {};
			var ids = [];

			rows.forEach( function ( row ) {
				var show = matches( row, s, false );
				row.hidden = ! show;
				if ( show ) {
					ids.push( row.dataset.id );
				}
				if ( matches( row, s, true ) ) {
					counts[ row.dataset.status ] = ( counts[ row.dataset.status ] || 0 ) + 1;
				}
			} );

			Array.prototype.forEach.call( form.querySelectorAll( '[data-count-status]' ), function ( el ) {
				el.textContent = '(' + ( counts[ el.dataset.countStatus ] || 0 ) + ')';
			} );
			if ( searchAll ) {
				searchAll.hidden = 0 === s.words.length;
			}
			if ( empty ) {
				empty.hidden = ids.length > 0;
			}
			if ( counter ) {
				counter.textContent = ( 1 === ids.length ? counter.dataset.one : counter.dataset.many.replace( '%d', ids.length ) ) + ( ids.length < rows.length ? ' ' + counter.dataset.of.replace( '%d', rows.length ) : '' );
			}

			var params = filterParams( s );
			var current = withParams( window.location.href, params );
			window.history.replaceState( null, '', current );
			Array.prototype.forEach.call( table.querySelectorAll( 'thead th a' ), function ( link ) {
				link.href = withParams( link.href, params );
			} );
			storageSet( { list: current, ids: ids } );
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			apply();
		} );
		form.addEventListener( 'change', apply );
		search.addEventListener( 'input', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( apply, 80 );
		} );
		document.addEventListener( 'keydown', function ( event ) {
			var tag = ( event.target.tagName || '' ).toLowerCase();
			if ( '/' === event.key && 'input' !== tag && 'textarea' !== tag && 'select' !== tag ) {
				event.preventDefault();
				search.focus();
			}
		} );

		apply();
	}

	function initMember( nav ) {
		var params = new URLSearchParams( window.location.search );
		var saved = storageGet();
		if ( '1' !== params.get( 'nav' ) || ! saved || ! saved.ids ) {
			return;
		}

		var back = document.querySelector( '.sulayr-back-link' );
		if ( back && saved.list ) {
			back.href = saved.list;
		}

		var index = saved.ids.indexOf( String( params.get( 'socio' ) ) );
		if ( -1 === index ) {
			return;
		}

		function link( id, text, rel ) {
			var url = new URL( window.location.href );
			url.searchParams.set( 'socio', id );
			url.searchParams.set( 'nav', '1' );
			url.hash = '';
			var a = document.createElement( 'a' );
			a.className = 'button';
			a.href = url.toString();
			a.rel = rel;
			a.textContent = text;
			return a;
		}

		if ( index > 0 ) {
			nav.appendChild( link( saved.ids[ index - 1 ], '‹ ' + nav.dataset.prev, 'prev' ) );
		}
		var position = document.createElement( 'span' );
		position.className = 'sulayr-member-nav-pos';
		position.textContent = ( index + 1 ) + ' / ' + saved.ids.length;
		nav.appendChild( position );
		if ( index < saved.ids.length - 1 ) {
			nav.appendChild( link( saved.ids[ index + 1 ], nav.dataset.next + ' ›', 'next' ) );
		}
		nav.hidden = false;
	}

	// I9: lo marcado o, si no hay nada marcado, todo lo que se ve con los filtros.
	function initSelection( table, bar ) {
		var all = table.querySelector( '.sulayr-select-all' );
		var boxes = function () {
			return Array.prototype.slice.call( table.querySelectorAll( 'tbody .sulayr-select-row' ) );
		};
		var picked = function () {
			var visible = boxes().filter( function ( box ) {
				return ! box.closest( 'tr' ).hidden;
			} );
			var checked = visible.filter( function ( box ) {
				return box.checked;
			} );
			return checked.length ? checked : visible;
		};
		var status = bar.querySelector( '.sulayr-selection-status' );
		var refresh = function () {
			var checked = boxes().filter( function ( box ) {
				return box.checked && ! box.closest( 'tr' ).hidden;
			} ).length;
			status.textContent = checked ? bar.dataset.checked.replace( '%d', checked ) : bar.dataset.visible;
		};
		if ( all ) {
			all.addEventListener( 'change', function () {
				boxes().forEach( function ( box ) {
					if ( ! box.closest( 'tr' ).hidden ) {
						box.checked = all.checked;
					}
				} );
				refresh();
			} );
		}
		table.addEventListener( 'change', function ( event ) {
			if ( event.target.classList.contains( 'sulayr-select-row' ) ) {
				refresh();
			}
		} );
		bar.querySelector( '.sulayr-copy-emails' ).addEventListener( 'click', function () {
			var emails = picked().map( function ( box ) {
				return box.dataset.email;
			} ).filter( Boolean );
			var text = emails.join( ', ' );
			var done = function () {
				status.textContent = bar.dataset.copied.replace( '%d', emails.length );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( text ).then( done );
			} else {
				var area = document.createElement( 'textarea' );
				area.value = text;
				document.body.appendChild( area );
				area.select();
				document.execCommand( 'copy' );
				area.remove();
				done();
			}
		} );
		bar.querySelector( 'form' ).addEventListener( 'submit', function () {
			this.querySelector( 'input[name="ids"]' ).value = picked().map( function ( box ) {
				return box.value;
			} ).join( ',' );
		} );
		refresh();
		// Al filtrar cambian las filas visibles.
		var observer = new MutationObserver( refresh );
		observer.observe( table.querySelector( 'tbody' ), { attributes: true, subtree: true, attributeFilter: [ 'hidden' ] } );
	}

	// I4: filtros por área y autor y «Ver más» en el registro de la ficha.
	function initLog( box ) {
		var rows = Array.prototype.slice.call( box.querySelectorAll( 'tbody tr' ) );
		var filters = box.querySelector( '.sulayr-log-filters' );
		var more = box.querySelector( '.sulayr-log-more' );
		var step = parseInt( filters.dataset.page, 10 ) || 50;
		var limit = step;
		var apply = function () {
			var area = filters.querySelector( '[data-log-filter="area"]' ).value;
			var author = filters.querySelector( '[data-log-filter="author"]' ).value;
			var shown = 0;
			var matching = 0;
			rows.forEach( function ( row ) {
				var ok = ( ! area || row.dataset.area === area ) && ( ! author || row.dataset.author === author );
				if ( ok ) {
					matching++;
				}
				row.hidden = ! ok || shown >= limit;
				if ( ok && shown < limit ) {
					shown++;
				}
			} );
			more.hidden = matching <= limit;
		};
		filters.addEventListener( 'change', function () {
			limit = step;
			apply();
		} );
		more.addEventListener( 'click', function () {
			limit += step;
			apply();
		} );
		apply();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var selection = document.getElementById( 'sulayr-member-selection' );
		var membersTable = document.getElementById( 'sulayr-members-table' );
		if ( selection && membersTable ) {
			initSelection( membersTable, selection );
		}

		var log = document.getElementById( 'registro' );
		if ( log && log.querySelector( '.sulayr-log-filters' ) ) {
			initLog( log );
		}

		var form = document.getElementById( 'sulayr-member-filters' );
		var table = document.getElementById( 'sulayr-members-table' );
		if ( form && table ) {
			initList( form, table );
		}

		var nav = document.getElementById( 'sulayr-member-nav' );
		if ( nav ) {
			initMember( nav );
		}
	} );
}() );
