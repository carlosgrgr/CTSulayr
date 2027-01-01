/**
 * Vista previa del cambio en la ficha del socio (SPEC-ALTAS §23, H23).
 *
 * El servidor pasa en data-preview los importes de cada servicio por tipo de
 * socio y mes (ya con el precio del tipo, como el recibo), las subvenciones de
 * cada mes, los precios combinados (spec 26) y las marcas del catálogo. Aquí solo se suman: no hay reglas de
 * precios. Al guardar, el servidor valida y calcula como siempre.
 *
 * Con data-mode="member" (Mis cuotas, §24 I8) el tipo no cambia, el mes es
 * data-month y solo se pinta «Ahora pagas X. Con este cambio pagarás Y…».
 */
( function () {
	'use strict';

	var money = function ( n ) {
		return n.toLocaleString( 'es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 } ) + ' €';
	};
	var signed = function ( n ) {
		if ( Math.abs( n ) < 0.005 ) {
			return money( 0 );
		}
		return ( n > 0 ? '+' : '−' ) + money( Math.abs( n ) );
	};
	var esc = function ( s ) {
		var d = document.createElement( 'div' );
		d.textContent = String( s );
		return d.innerHTML;
	};
	var fmt = function ( s, v ) {
		return s.replace( '%s', v );
	};
	var round = function ( n ) {
		return Math.round( n * 100 ) / 100;
	};

	// Subvenciones como FeeCalculator: porcentaje o importe fijo sobre los servicios a los que se aplican.
	var subsidies = function ( list, net ) {
		var out = [];
		( list || [] ).forEach( function ( s ) {
			var ids = ( s.service_ids || [] ).map( Number );
			var base = 0;
			Object.keys( net ).forEach( function ( id ) {
				if ( ! ids.length || ids.indexOf( Number( id ) ) !== -1 ) {
					base += net[ id ];
				}
			} );
			if ( base <= 0 ) {
				return;
			}
			var discount = 'porcentaje' === s.mode ? round( base * Number( s.value ) / 100 ) : Math.min( Number( s.value ), round( base ) );
			if ( discount > 0 ) {
				out.push( { reason: s.reason, amount: -discount } );
			}
		} );
		return out;
	};

	var init = function ( box ) {
		var data;
		try {
			data = JSON.parse( box.getAttribute( 'data-preview' ) );
		} catch ( e ) {
			return;
		}
		var form = box.closest( 'form' );
		if ( ! form ) {
			return;
		}
		var t = data.text;
		var member = 'member' === box.dataset.mode;

		var selection = function () {
			var items = {};
			form.querySelectorAll( 'input[name="sulayr_join[services][]"]' ).forEach( function ( input ) {
				if ( 'hidden' === input.type || ( input.checked && ! input.disabled ) ) {
					items[ input.value ] = '';
				}
			} );
			Object.keys( items ).forEach( function ( id ) {
				var opt = form.querySelector( '[name="sulayr_join[options][' + id + ']"]:not([disabled])' );
				// Servicio bloqueado (solo gestor): sigue con su opción de ahora.
				items[ id ] = opt ? opt.value : ( Object.prototype.hasOwnProperty.call( data.now.items, id ) ? data.now.items[ id ] : '' );
			} );
			var type = form.querySelector( 'select[name="member_type"]' );
			var mode = form.querySelector( 'input[name="eff[mode]"]:checked' );
			var month = form.querySelector( 'input[name="eff[month]"]' );
			var immediate = mode && 'ahora' === mode.value;
			return {
				items: items,
				type: type ? type.value : data.now.type,
				immediate: immediate,
				month: member ? box.dataset.month : ( immediate ? data.today : ( month ? month.value : '' ) )
			};
		};

		var label = function ( id, option ) {
			var s = data.services[ id ];
			if ( ! s ) {
				return '#' + id;
			}
			return option && s.options[ option ] ? s.options[ option ] : '';
		};

		var flag = function ( items, key ) {
			return Object.keys( items ).some( function ( id ) {
				return data.services[ id ] && data.services[ id ][ key ];
			} );
		};

		var render = function () {
			var sel = selection();
			var month = data.months[ sel.month ];
			if ( ! month ) {
				box.innerHTML = '<p class="description">' + esc( t.none ) + '</p>';
				return;
			}
			var amounts = month.amounts[ sel.type ] || {};
			var net = {};
			Object.keys( sel.items ).forEach( function ( id ) {
				if ( undefined !== amounts[ id ] ) {
					net[ id ] = amounts[ id ];
				}
			} );
			// Combined prices, as FeeCalculator::combined_price().
			Object.keys( net ).forEach( function ( id ) {
				var combos = ( month.combos || {} )[ id ] || {};
				var matches = Object.keys( combos ).filter( function ( other ) {
					return undefined !== net[ other ];
				} ).map( function ( other ) {
					return Number( combos[ other ] );
				} );
				if ( matches.length ) {
					net[ id ] = Math.min.apply( null, matches );
				}
			} );
			var subs = subsidies( month.subsidies, net );
			var total = 0;
			Object.keys( net ).forEach( function ( id ) {
				total += net[ id ];
			} );
			subs.forEach( function ( s ) {
				total += s.amount;
			} );
			total = round( total );

			var now = data.now;
			if ( member ) {
				var same = Object.keys( data.services ).every( function ( id ) {
					var a = Object.prototype.hasOwnProperty.call( now.items, id );
					var b = Object.prototype.hasOwnProperty.call( sel.items, id );
					return a === b && ( ! a || now.items[ id ] === sel.items[ id ] );
				} );
				var text = '<p><strong>' + esc( fmt( t.member_now, money( now.total ) ) ) + '</strong></p>';
				text += same
					? '<p class="sulayr-fees-note">' + esc( t.member_same ) + '</p>'
					: '<p><strong>' + esc( fmt( fmt( fmt( t.member_after, money( total ) ), month.label ), signed( round( total - now.total ) ) ) ) + '</strong><br><span class="sulayr-fees-note">' + esc( t.member_note ) + '</span></p>';
				box.innerHTML = text;
				return;
			}
			var changed = sel.type !== now.type;
			var rows = '';
			if ( sel.type !== now.type ) {
				rows += '<tr><td>' + esc( t.type ) + '</td><td>' + esc( data.types[ now.type ] || now.type ) + '</td><td>' + esc( data.types[ sel.type ] || sel.type ) + '</td><td><span class="sulayr-flag sulayr-flag-warning">' + esc( t.changes ) + '</span></td></tr>';
			}
			Object.keys( data.services ).forEach( function ( id ) {
				var before = Object.prototype.hasOwnProperty.call( now.items, id );
				var after = Object.prototype.hasOwnProperty.call( sel.items, id );
				if ( ! before && ! after ) {
					return;
				}
				var mark = '=';
				if ( ! before ) {
					mark = '<span class="sulayr-flag sulayr-flag-info">' + esc( t.add ) + '</span>';
				} else if ( ! after ) {
					mark = '<span class="sulayr-flag sulayr-flag-danger">' + esc( t.remove ) + '</span>';
				} else if ( now.items[ id ] !== sel.items[ id ] ) {
					mark = '<span class="sulayr-flag sulayr-flag-warning">' + esc( t.option ) + '</span>';
				}
				if ( '=' !== mark ) {
					changed = true;
				}
				var cell = function ( has, option, amount ) {
					if ( ! has ) {
						return '—';
					}
					var o = label( id, option );
					return ( o ? esc( o ) + ' · ' : '' ) + esc( undefined === amount ? '—' : money( amount ) );
				};
				rows += '<tr><td>' + esc( data.services[ id ].title ) + '</td><td>' + cell( before, now.items[ id ], now.amounts[ id ] ) + '</td><td>' + cell( after, sel.items[ id ], net[ id ] ) + '</td><td>' + mark + '</td></tr>';
			} );
			var reasons = {};
			( now.subsidies || [] ).forEach( function ( s ) {
				reasons[ s.reason ] = [ s.amount, undefined ];
			} );
			subs.forEach( function ( s ) {
				reasons[ s.reason ] = [ reasons[ s.reason ] ? reasons[ s.reason ][ 0 ] : undefined, s.amount ];
			} );
			Object.keys( reasons ).forEach( function ( r ) {
				var a = reasons[ r ];
				rows += '<tr><td>' + esc( fmt( t.subsidy, r ) ) + '</td><td>' + esc( undefined === a[ 0 ] ? '—' : money( a[ 0 ] ) ) + '</td><td>' + esc( undefined === a[ 1 ] ? '—' : money( a[ 1 ] ) ) + '</td><td></td></tr>';
			} );

			var head = sel.immediate ? t.today : fmt( t.from, month.label );
			var html = '<p><strong>' + esc( t.title ) + '</strong></p>';
			if ( ! changed ) {
				box.innerHTML = html + '<p class="description">' + esc( t.nothing ) + '</p>';
				return;
			}
			html += '<div class="sulayr-table-scroll"><table class="widefat striped sulayr-t-comparison"><thead><tr><th>' + esc( t.service ) + '</th><th>' + esc( t.now ) + '</th><th>' + esc( head ) + '</th><th></th></tr></thead><tbody>' + rows + '</tbody>';
			html += '<tfoot><tr><th>' + esc( t.total ) + '</th><th>' + esc( money( now.total ) ) + '</th><th>' + esc( money( total ) ) + '</th><th>' + esc( signed( round( total - now.total ) ) ) + '</th></tr></tfoot></table></div>';

			var list = [];
			var swim = [ flag( now.items, 'swim' ), flag( sel.items, 'swim' ) ];
			if ( swim[ 0 ] !== swim[ 1 ] ) {
				list.push( swim[ 1 ] ? t.swim_on : t.swim_off );
			}
			var coach = [ flag( now.items, 'coach' ), flag( sel.items, 'coach' ) ];
			if ( coach[ 0 ] !== coach[ 1 ] ) {
				list.push( coach[ 1 ] ? t.coach_on : t.coach_off );
			}
			if ( data.steps.length ) {
				list.push( fmt( t.steps, data.steps.join( ', ' ) ) );
			}
			if ( sel.immediate ) {
				list.push( t.immediate );
			}
			if ( list.length ) {
				html += '<p><strong>' + esc( t.if ) + '</strong></p><ul class="sulayr-consequences"><li>' + list.map( esc ).join( '</li><li>' ) + '</li></ul>';
			}
			box.innerHTML = html;
		};

		form.addEventListener( 'change', render );
		form.addEventListener( 'input', render );
		render();
	};

	var start = function () {
		document.querySelectorAll( '.sulayr-change-preview[data-preview]' ).forEach( init );
	};
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
