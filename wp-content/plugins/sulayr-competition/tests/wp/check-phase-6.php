<?php
/**
 * Calendar of every athlete in wp-admin and colours of the categories (K50 to K53). Local only.
 *
 *   wp eval-file wp-content/plugins/sulayr-competition/tests/wp/check-phase-6.php
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use SulayrCompetition\Admin\AssignPage;
use SulayrCompetition\Admin\CalendarPage;
use SulayrCompetition\Admin\CategoryFields;
use SulayrCompetition\Admin\CompetitionAdmin;
use SulayrCompetition\Admin\ObjectivesPage;
use SulayrCompetition\Assignments;
use SulayrCompetition\Calc\CategoryPalette;
use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Clock;
use SulayrCompetition\Competitions;
use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Front\CalendarView;
use SulayrCompetition\Marks;
use SulayrCompetition\Roles;

require __DIR__ . '/lib.php';

( new CalendarChecks() )->run( function ( CalendarChecks $t ) {
    $seeded = get_option( CategoryStyles::SEEDED_OPTION );
    $t->on_clean( function () use ( $seeded ) {
        false === $seeded ? delete_option( CategoryStyles::SEEDED_OPTION ) : update_option( CategoryStyles::SEEDED_OPTION, $seeded );
    } );

    Clock::use_today( '2042-05-10' );
    $admin = $t->admin();
    wp_set_current_user( $admin );
    $a = $t->athlete( 'a', 'Álvaro', 'Panel Uno' );
    $b = $t->athlete( 'b', 'Berta', 'Panel Dos', CustomFields::STATUS_FROZEN );
    $left = $t->athlete( 'left', 'Lucas', 'Panel Baja' );
    $sport = $t->athlete( 'sport', 'Silvia', 'Panel Gestora' );
    ( new WP_User( $sport ) )->add_role( Roles::ROLE );

    // --- Categories ---
    $ids = CompetitionPostType::create_categories( [ 'Panel azul', 'Panel verde', 'Panel sin color' ] );
    CategoryStyles::save( $ids[0], 'blue', 30 );
    CategoryStyles::save( $ids[1], 'green', 20 );
    $all = CategoryStyles::all();
    $t->check( 'Color y orden guardados', 'blue' === $all['panel-azul']['color'] && 30 === $all['panel-azul']['order'] && CategoryPalette::LAST === $all['panel-sin-color']['order'] );
    CategoryStyles::save( $ids[2], 'javascript:x', 5000 );
    $t->check( 'Un color inventado o un orden imposible no se guardan', '' === CategoryStyles::all()['panel-sin-color']['color'] && CategoryPalette::LAST === CategoryStyles::all()['panel-sin-color']['order'] );

    $both = $t->competition( 'Panel <b>doble</b>', '2042-05-17', [ 'categories' => [ 'Panel azul', 'Panel verde', 'Panel sin color' ] ] );
    $blue = $t->competition( 'Panel solo azul', '2042-05-03', [ 'categories' => [ 'Panel azul' ] ] );
    $grey = $t->competition( 'Panel gris', '2042-06-07', [ 'categories' => [ 'Panel sin color' ] ] );
    $empty = $t->competition( 'Panel sin nadie', '2042-05-24' );
    $only_left = $t->competition( 'Panel solo baja', '2042-05-25' );
    $off = $t->competition( 'Panel cancelada', '2042-05-31' );
    $t->check( 'Varias categorías: gana el número más bajo', 'panel-verde' === CategoryStyles::category_of( Competitions::get( $both ) ) );
    $t->check( 'Sin categoría con color: sin estilo', '' === CategoryStyles::css( Competitions::get( $grey ) ) && '' === CategoryStyles::css( Competitions::get( $empty ) ) );

    // --- Form of the categories ---
    $fields = new CategoryFields();
    $save = function ( array $input, bool $nonce = true ) use ( $fields, $ids ) {
        $_POST = [ CategoryFields::FIELD => $input, 'sulayr_category_nonce' => $nonce ? wp_create_nonce( 'sulayr_category_style' ) : 'x' ];
        $fields->save( $ids[0] );
        $_POST = [];
        return CategoryStyles::all()['panel-azul'];
    };
    $t->check( 'Formulario: sin nonce no cambia', 'blue' === $save( [ 'color' => 'red', 'order' => '1' ], false )['color'] );
    wp_set_current_user( $a );
    $t->check( 'Formulario: un deportista no lo cambia', 'blue' === $save( [ 'color' => 'red', 'order' => '1' ] )['color'] );
    wp_set_current_user( $sport );
    $saved = $save( [ 'color' => 'purple', 'order' => '7' ] );
    $t->check( 'Formulario: el gestor deportivo lo cambia', 'purple' === $saved['color'] && 7 === $saved['order'] );
    $saved = $save( [ 'color' => '', 'order' => '' ] );
    $t->check( 'Formulario: se puede quitar', '' === $saved['color'] && CategoryPalette::LAST === $saved['order'] );
    CategoryStyles::save( $ids[0], 'blue', 30 );
    $edit = $t->output( function () use ( $fields, $ids ) { $fields->render_edit( get_term( $ids[0] ) ); } );
    $t->check( 'Formulario: marca el color y el orden actuales', 1 === substr_count( $edit, "checked='checked'" ) && 1 === preg_match( '/value="blue"\s+checked/', $edit ) && false !== strpos( $edit, 'value="30"' ) );
    $t->check( 'Columnas de Categorías', false !== strpos( $fields->column( '', 'sulayr_color', $ids[0] ), 'Azul' ) && '30' === $fields->column( '', 'sulayr_order', $ids[0] ) && '—' === $fields->column( '', 'sulayr_color', $ids[2] ) );

    // --- Initial colours ---
    $seed = array_key_exists( 'circuito-andaluz', CategoryStyles::all() ) ? CategoryStyles::all()['circuito-andaluz'] : null;
    if ( null !== $seed ) {
        $t->on_clean( function () use ( $seed ) { CategoryStyles::save( $seed['id'], $seed['color'], $seed['order'] ); } );
        CategoryStyles::save( $seed['id'], 'pink', 3 );
        delete_option( CategoryStyles::SEEDED_OPTION );
        ( new CategoryStyles() )->maybe_seed();
        $t->check( 'Colores iniciales: no pisan uno elegido', 'pink' === CategoryStyles::all()['circuito-andaluz']['color'] );
        CategoryStyles::save( $seed['id'], '', 0 );
        ( new CategoryStyles() )->maybe_seed();
        $t->check( 'Colores iniciales: uno quitado no vuelve', '' === CategoryStyles::all()['circuito-andaluz']['color'] );
    }

    // --- Marks ---
    $assignments = new Assignments();
    $assignments->assign( $a, Competitions::get( $both ), Marks::TYPE_GOAL, 'A', '' );
    $assignments->finish();
    Marks::add_own( $b, $both, '' );
    Marks::add_own( $a, $blue, '' );
    Marks::add_own( $b, $grey, '' );
    Marks::add_own( $left, $only_left, '' );
    Marks::add_own( $a, $off, '' );
    Competitions::save( $off, [ 'cancelled' => true ] );
    $t->status( $left, CustomFields::STATUS_LEFT );

    // --- Calendar of wp-admin ---
    $page = function ( array $get = [] ) use ( $t ) {
        return $t->output( function () { ( new CalendarPage() )->render(); }, $get );
    };
    wp_set_current_user( $a );
    $t->check( 'Un deportista no entra', '' !== $t->died( function () use ( $page ) { $page(); } ) );
    wp_set_current_user( $sport );
    $chips = function ( string $html ) {
        return substr_count( $html, 'class="sulayr-cal-chip' );
    };
    $month = $page();
    $t->check( 'Mes: el actual, con cada competición una vez', false !== stripos( $month, 'mayo 2042' ) && 3 === $chips( $month ) );
    $t->check( 'Mes: cuántos van y quiénes, con marcas del club y propias', false !== strpos( $month, '<b>2</b>' ) && false !== strpos( $month, '2 deportistas: Álvaro Panel Uno, Berta Panel Dos' ) );
    $t->check( 'Mes: nombre escapado', false === strpos( $month, '<b>doble' ) );
    $t->check( 'Mes: color de la categoría que gana', false !== strpos( $month, '--cat:' . CategoryPalette::COLORS['green'] ) );
    $t->check( 'Mes: ni sin nadie ni solo con socios de baja', false === strpos( $month, 'Panel sin nadie' ) && false === strpos( $month, 'Panel solo baja' ) );
    $t->check( 'Mes: la cancelada sale tachada', 1 === substr_count( $month, 'sulayr-cal-chip is-cancelled' ) );
    $t->check( 'Mes: enlaza a la ficha', false !== strpos( $month, 'page=sulayr-calendar-marcas&#038;competicion=' . $both ) );
    $t->check( 'Mostrar también las que no tiene nadie', false !== strpos( $page( [ 'sin_nadie' => '1' ] ), 'Panel sin nadie' ) );
    $filtered = $page( [ 'mes' => '2042-06', 'categoria' => 'panel-sin-color', 'estado' => 'pending' ] );
    $t->check( 'Mes siguiente y anterior conservan los filtros', 2 <= substr_count( $filtered, 'categoria=panel-sin-color' ) && false !== strpos( $filtered, 'mes=2042-07' ) && false !== strpos( $filtered, 'mes=2042-05' ) );

    $list = $page( [ 'vista' => 'lista' ] );
    $rows = function ( string $html ) {
        return substr_count( $html, '<tr style=' );
    };
    $t->check( 'Lista: toda la temporada en orden', 4 === $rows( $list ) && strpos( $list, 'Panel solo azul' ) < strpos( $list, 'Panel gris' ) );
    $t->check( 'Lista: deportistas con su estado', false !== strpos( $list, 'Berta Panel Dos' ) && false !== strpos( $list, 'Sin confirmar' ) && false !== strpos( $list, 'Pendiente' ) );
    $t->check( 'Lista: filtro por deportista', 2 === $rows( $page( [ 'vista' => 'lista', 'deportista' => (string) $b ] ) ) );
    $t->check( 'Lista: filtro por categoría', 2 === $rows( $page( [ 'vista' => 'lista', 'categoria' => 'panel-azul' ] ) ) );
    $t->check( 'Lista: filtro por estado', 1 === $rows( $page( [ 'vista' => 'lista', 'estado' => 'unconfirmed' ] ) ) && 1 === $rows( $page( [ 'vista' => 'lista', 'estado' => 'cancelled' ] ) ) && 2 === $rows( $page( [ 'vista' => 'lista', 'estado' => 'pending' ] ) ) );
    Marks::set_own_outcome( $a, (int) Marks::find( $blue, $a )->id, 'no_hecha' );
    $t->check( 'Lista: «No presentado»', 1 === $rows( $page( [ 'vista' => 'lista', 'estado' => 'not_done' ] ) ) );
    $t->check( 'Parámetros inventados no rompen nada', 4 === $rows( $page( [ 'vista' => 'lista', 'deportista' => 'x', 'categoria' => '"><script>', 'estado' => [ 'x' ], 'temporada' => '-1' ] ) ) );
    $t->check( 'Un socio de baja no se puede elegir', 4 === $rows( $page( [ 'vista' => 'lista', 'deportista' => (string) $left ] ) ) );

    // --- Assign: by first name (K54) ---
    $z = $t->athlete( 'z', 'Zoe', 'Aaa Panel' );
    $_REQUEST['competicion'] = (string) $empty;
    $order = $t->output( function () { ( new AssignPage() )->render(); }, [ 'competicion' => (string) $empty, 'todos' => '1' ] );
    $_REQUEST = [];
    $t->check( 'Asignar: por nombre, sin contar los acentos', false !== strpos( $order, 'Zoe Aaa Panel' ) && strpos( $order, 'Álvaro Panel Uno' ) < strpos( $order, 'Berta Panel Dos' ) && strpos( $order, 'Berta Panel Dos' ) < strpos( $order, 'Zoe Aaa Panel' ) );

    $order = $t->output( function () { ( new ObjectivesPage() )->render(); }, [ 'todos' => '1', 'temporada' => '2042' ] );
    $t->check( 'Objetivos de temporada: por nombre', false !== strpos( $order, 'Zoe Aaa Panel' ) && strpos( $order, 'Álvaro Panel Uno' ) < strpos( $order, 'Berta Panel Dos' ) && strpos( $order, 'Berta Panel Dos' ) < strpos( $order, 'Zoe Aaa Panel' ) );
    $order = $t->output( function () { ( new ObjectivesPage() )->render(); }, [ 'todos' => '1', 'orden' => 'deportista', 'dir' => 'desc' ] );
    $t->check( 'Objetivos de temporada: la cabecera invierte el orden', strpos( $order, 'Zoe Aaa Panel' ) < strpos( $order, 'Berta Panel Dos' ) );
    $names = array_column( ( new ClubTriatlonSulayr\Services\UserService() )->get_athletes_by_status()['active'], 'name' );
    $sorted = $names;
    usort( $sorted, [ ClubTriatlonSulayr\Services\HelperService::class, 'compare_names' ] );
    $t->check( 'Club, por estado: por nombre, con las tildes en su sitio', $sorted === $names && array_search( 'Álvaro Panel Uno', $names, true ) < array_search( 'Zoe Aaa Panel', $names, true ) );

    // --- Link in the page of the member (K55) ---
    $links = function ( int $user_id ) {
        return apply_filters( 'sulayr_member_page_links', [], $user_id );
    };
    new ObjectivesPage();
    $t->check( 'Ficha del socio: enlace a sus objetivos de la temporada', false !== strpos( $links( $a )[0]['url'] ?? '', 'deportista=' . $a . '&temporada=2042' ) );
    Clock::use_today( '2041-12-27' );
    $t->check( 'Ficha del socio: a final de año, la temporada de la próxima competición', false !== strpos( $links( $a )[0]['url'] ?? '', 'temporada=2042' ) );
    Clock::use_today( '2042-05-10' );
    wp_set_current_user( $b );
    $t->check( 'Ficha del socio: sin permiso no hay enlace', [] === $links( $a ) );
    wp_set_current_user( $sport );

    // --- Other screens ---
    $mine = ( new CalendarView( $a, [] ) )->render();
    $t->check( 'Mi cuenta: color, leyenda e icono del estado', false !== strpos( $mine, '--cat:' . CategoryPalette::COLORS['green'] ) && false !== strpos( $mine, 'sulayr-cal-legend' ) && false !== strpos( $mine, '✕' ) );
    $add = ( new CalendarView( $a, [ 'seccion' => 'anadir' ] ) )->render();
    $t->check( 'Añadir competiciones: con color', false !== strpos( $add, '--cat:' . CategoryPalette::COLORS['blue'] ) );
    wp_set_current_user( 0 );
    $public = do_shortcode( '[sulayr_proximas_pruebas]' );
    $t->check( 'Próximas pruebas: con color y sin nombres', false !== strpos( $public, '--cat:' . CategoryPalette::COLORS['green'] ) && false === strpos( $public, 'Berta' ) );
    wp_set_current_user( $sport );
    $column = $t->output( function () use ( $both ) { ( new CompetitionAdmin() )->column( 'sulayr_categories', $both ); } );
    $t->check( 'Listado de competiciones: un punto por categoría', 3 === substr_count( $column, 'sulayr-cat-dot' ) );
} );
