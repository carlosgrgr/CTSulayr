<?php
/**
 * Public season: [sulayr_calendario_competiciones] (K67 to K71). Local only.
 *
 *   wp eval-file wp-content/plugins/sulayr-competition/tests/wp/check-phase-8.php
 */

use SulayrCompetition\Calc\CategoryPalette;
use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Clock;
use SulayrCompetition\Competitions;
use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Front\SeasonShortcode;
use SulayrCompetition\Marks;

require __DIR__ . '/lib.php';

( new CalendarChecks() )->run( function ( CalendarChecks $t ) {
    Clock::use_today( '2042-05-10' );
    $athlete = $t->athlete( 'season', 'Zacarías', 'Temporada Uno' );
    $ids = CompetitionPostType::create_categories( [ 'Temporada azul', 'Temporada verde' ] );
    CategoryStyles::save( $ids[0], 'blue', 30 );
    CategoryStyles::save( $ids[1], 'green', 20 );

    $past = $t->competition( 'Prueba pasada', '2042-03-01', [ 'location' => 'Granada', 'categories' => [ 'Temporada azul' ] ] );
    $xss = $t->competition( 'Prueba <b>rara</b>', '2042-06-07', [ 'location' => 'Guadix (Granada)', 'categories' => [ 'Temporada azul', 'Temporada verde' ], 'modality' => 'triatlon', 'distance' => 'sprint', 'url' => 'https://example.invalid/prueba' ] );
    $far = $t->competition( 'Prueba lejana', '2042-07-05', [ 'location' => 'Málaga' ] );
    $off = $t->competition( 'Prueba anulada', '2042-08-02', [ 'location' => 'Granada', 'cancelled' => true ] );
    $draft = $t->competition( 'Prueba borrador', '2042-08-03', [ 'location' => 'Granada' ] );
    wp_update_post( [ 'ID' => $draft, 'post_status' => 'draft' ] );
    $next = $t->competition( 'Prueba del 43', '2043-02-01', [ 'location' => 'Granada' ] );
    Marks::add_own( $athlete, $xss, 'A' );

    wp_set_current_user( 0 );
    $year = do_shortcode( '[sulayr_calendario_competiciones]' );
    $t->check( 'Temporada de la próxima competición, con 12 meses', false !== strpos( $year, 'Temporada 2042' ) && 12 === substr_count( $year, '<section class="ss-month"' ) );
    $t->check( 'Salen todas las publicadas, tengan o no deportistas', 4 === substr_count( $year, '<article ' ) && 4 === substr_count( $year, 'class="ss-chip' ) && false !== strpos( $year, '4 competiciones' ) );
    $t->check( 'Ni borradores ni otras temporadas', false === strpos( $year, 'Prueba borrador' ) && false === strpos( $year, 'Prueba del 43' ) );
    $t->check( 'Color de la categoría que manda', 2 === preg_match_all( '/(?:ss-chip|data-categories)[^>]*--cat:' . CategoryPalette::COLORS['green'] . '/', $year ) );
    $t->check( 'Leyenda y filtro', false !== strpos( $year, 'ss-legend' ) && false !== strpos( $year, '<option value="temporada-verde">' ) );
    $t->check( 'Leyenda: sin «Sin color»', false !== strpos( $year, 'Otras categorías' ) && false === strpos( $year, 'Sin color' ) );
    $t->check( 'Nombre escapado', false === strpos( $year, '<b>rara' ) );
    $t->check( 'Cancelada marcada', false !== strpos( $year, 'ss-chip is-cancelled' ) && false !== strpos( $year, '<strong>Cancelada</strong>' ) );
    $t->check( 'Pasada marcada', 1 === substr_count( $year, 'Ya celebrada' ) );
    $t->check( 'Nada de deportistas', 0 === preg_match( '/Zacar|del club|deportista|user/i', $year ) );

    $list = do_shortcode( '[sulayr_calendario_competiciones provincia="granada" vista="lista"]' );
    $t->check( 'Provincia: solo las de Granada', 3 === substr_count( $list, '<article ' ) && false === strpos( $list, 'Prueba lejana' ) );
    $t->check( 'Lista: sin cuadrícula y con detalle', false === strpos( $list, '<table' ) && false !== strpos( $list, 'Guadix (Granada)' ) && false !== strpos( $list, 'https://example.invalid/prueba' ) );
    preg_match_all( '/ id="([^"]+)"/', $year . $list, $m );
    $t->check( 'Dos calendarios en una página no repiten ids', count( $m[1] ) === count( array_unique( $m[1] ) ) );
    $t->check( 'Temporada elegida', false !== strpos( do_shortcode( '[sulayr_calendario_competiciones temporada="2043"]' ), 'Prueba del 43' ) );
    $t->check( 'Temporada vacía: mensaje', false !== strpos( do_shortcode( '[sulayr_calendario_competiciones temporada="2050"]' ), 'Todavía no hay competiciones publicadas en 2050.' ) );
    $t->check( 'Temporada no válida: la de la próxima', false !== strpos( do_shortcode( '[sulayr_calendario_competiciones temporada="x"]' ), 'Temporada 2042' ) );

    // --- Cache ---
    $purged = 0;
    add_action( 'litespeed_purge', function ( $tag ) use ( &$purged ) {
        $purged += SeasonShortcode::CACHE_TAG === $tag ? 1 : 0;
    } );
    $purges = function ( callable $change ) use ( &$purged ): bool {
        $purged = 0;
        $change();
        return $purged > 0;
    };
    $t->check( 'Caché: se vacía al cambiar solo la fecha', $purges( function () use ( $far ) { Competitions::save( $far, [ 'date' => '2042-07-06' ] ); } ) );
    $t->check( 'Caché: se vacía al mandarla a la papelera', $purges( function () use ( $far ) { wp_trash_post( $far ); } ) );
    $t->check( 'Caché: se vacía al borrarla', $purges( function () use ( $far ) { wp_delete_post( $far, true ); } ) );
    $t->check( 'Caché: se vacía al editar una categoría', $purges( function () use ( $ids ) { wp_update_term( $ids[0], CompetitionPostType::TAXONOMY, [ 'name' => 'Temporada azul 2' ] ); } ) );
} );
