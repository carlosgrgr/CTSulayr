<?php
/**
 * Comprobación de la gestión de socios, fases 3 y 4 (SPEC-ALTAS §24.3). Solo en local.
 *
 *   wp eval-file wp-content/plugins/club-triatlon-sulayr/tests/wp/check-gestion-socios-fase3.php
 *
 * Crea socios de prueba y comprueba lo que no depende del navegador: notas
 * internas (I7), ficha por secciones con historial y registro paginado
 * (I2 a I4), Inicio (I6), datos del listado y del CSV (I9), reingreso (I10),
 * pasos marcados en bloque (I11), cambios agrupados (I12), «Aprobar con
 * cambios» (I13) y datos de la vista previa de Mis cuotas (I8).
 * Lo borra todo al terminar.
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Admin\HomePage;
use ClubTriatlonSulayr\Modules\Members\Admin\MemberListData;
use ClubTriatlonSulayr\Modules\Members\Admin\MembersMenu;
use ClubTriatlonSulayr\Modules\Members\Admin\RequestsPage;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\ChangeComparison;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\MemberLog;
use ClubTriatlonSulayr\Modules\Members\MemberNotes;
use ClubTriatlonSulayr\Modules\Members\MemberServices;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\MemberTasks;
use ClubTriatlonSulayr\Modules\Members\MemberTypes;
use ClubTriatlonSulayr\Modules\Members\StatusPeriods;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$fails = 0;
$check = function ( string $label, bool $ok ) use ( &$fails ) {
    echo ( $ok ? 'OK    ' : 'FALLO ' ) . $label . "\n";
    if ( ! $ok ) {
        $fails++;
    }
};

$mails = [];
$catch_mail = function ( $return, $atts ) use ( &$mails ) {
    $mails[] = $atts;
    return true;
};
add_filter( 'pre_wp_mail', $catch_mail, 10, 2 );
// Texto de serie del email de resultado, con {detalle}, aunque el guardado sea otro.
$default_text = function () {
    return null;
};
add_filter( 'acf/load_value/name=email_change_result_body', $default_text, 99 );

global $wpdb;
$users = [];
$today = current_time( 'Y-m-d' );
$admin = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
wp_set_current_user( (int) ( $admin[0] ?? 1 ) );

$base = ServiceCatalog::base();
$coach = ServiceCatalog::get_by_slug( 'entrenamiento-generico' );
$swim = ServiceCatalog::get_by_slug( 'natacion' );
if ( null === $base || null === $coach || null === $swim ) {
    echo "Faltan los servicios cuota-base, entrenamiento-generico o natacion en el catálogo.\n";
    return;
}
$coach_option = (string) array_keys( $coach->options )[0];
$types = array_keys( MemberSettings::member_types() );

try {
    $since = ( new DateTimeImmutable( $today ) )->modify( 'first day of -3 months' )->format( 'Y-m-d' );
    $member = function ( string $login, string $first, array $services ) use ( &$users, $since, $types ) {
        $id = wp_insert_user( [ 'user_login' => $login, 'user_email' => $login . '@example.invalid', 'user_pass' => 'Prueba-' . $login, 'first_name' => $first, 'last_name' => 'Prueba Fase Tres', 'role' => 'athlete' ] );
        if ( is_wp_error( $id ) ) {
            throw new RuntimeException( $id->get_error_message() );
        }
        $users[] = (int) $id;
        update_user_meta( $id, CustomFields::USER_PROFILE_ATHLETE_STATUS, CustomFields::STATUS_ACTIVE );
        StatusPeriods::open( $id, CustomFields::STATUS_ACTIVE, $since );
        MemberTypes::set( $id, (string) $types[0], $since );
        foreach ( $services as $service_id => $option ) {
            MemberServices::open( $id, (int) $service_id, (string) $option, $since, MemberServices::ORIGIN_MANAGER );
        }
        return (int) $id;
    };
    $a = $member( 'gs3_test_a', 'Ana', [ $base->id => '', $swim->id => '' ] );
    $b = $member( 'gs3_test_b', 'Bruno', [ $base->id => '', $coach->id => $coach_option ] );

    // I7. Notas internas.
    $n1 = MemberNotes::add( $a, "Prefiere WhatsApp.\nNo llamar por la mañana.", true );
    $n2 = MemberNotes::add( $a, 'Segunda nota', true );
    $check( 'I-f. Se añaden notas', is_int( $n1 ) && is_int( $n2 ) );
    $pinned = MemberNotes::pinned( $a );
    $check( 'I-f. Solo una nota destacada: la última', null !== $pinned && (int) $pinned->id === $n2 && 0 === (int) MemberNotes::get( $n1 )->pinned );
    $check( 'I-f. La destacada sale en el listado', 'Segunda nota' === ( MemberNotes::pinned_all()[ $a ] ?? '' ) );
    $long = MemberNotes::add( $a, str_repeat( 'x', MemberNotes::MAX_LENGTH + 50 ) );
    $check( 'I-f. Se recorta al máximo', is_int( $long ) && MemberNotes::MAX_LENGTH === mb_strlen( (string) MemberNotes::get( $long )->body ) );
    MemberNotes::update( $n1, 'Editada', false );
    MemberNotes::delete( (int) $long );
    $check( 'I-f. Editar y borrar', 'Editada' === (string) MemberNotes::get( $n1 )->body && null === MemberNotes::get( (int) $long ) );
    $logged = array_filter( MemberLog::get_for_user( $a, 50 ), function ( $e ) {
        return MemberLog::AREA_NOTES === (string) $e->area;
    } );
    $text_in_log = array_filter( $logged, function ( $e ) {
        return false !== strpos( (string) $e->old_value . $e->new_value . $e->note, 'WhatsApp' ) || false !== strpos( (string) $e->old_value . $e->new_value . $e->note, 'Segunda' );
    } );
    $check( 'I-f. El registro apunta las notas sin su texto', count( $logged ) >= 5 && empty( $text_in_log ) );

    // I2 a I4. Ficha por secciones, historial y registro paginado.
    foreach ( MemberServices::for_user( $a ) as $service_row ) {
        if ( (int) $service_row->service_id === $swim->id ) {
            MemberServices::close( (int) $service_row->id, ( new DateTimeImmutable( $today ) )->modify( 'last day of -1 month' )->format( 'Y-m-d' ) );
        }
    }
    for ( $i = 0; $i < 60; $i++ ) {
        MemberLog::record( $a, MemberLog::AREA_DATA, 'Prueba', (string) $i, (string) ( $i + 1 ) );
    }
    $_GET = [ 'page' => MembersMenu::SLUG, 'socio' => $a ];
    ob_start();
    ( new MembersMenu() )->render();
    $html = (string) ob_get_clean();
    $anchors = true;
    foreach ( array_keys( MembersMenu::member_sections() ) as $anchor ) {
        $anchors = $anchors && false !== strpos( $html, 'id="' . $anchor . '"' ) && false !== strpos( $html, 'href="#' . $anchor . '"' );
    }
    $check( 'I-a. Cinco secciones con su índice', $anchors );
    $old = true;
    foreach ( [ 'acciones', 'recibos', 'pasos', 'datos', 'notas', 'registro' ] as $anchor ) {
        $old = $old && false !== strpos( $html, 'id="' . $anchor . '"' );
    }
    $check( 'I-a. Las anclas de siempre siguen', $old );
    $check( 'I-a. Nueva subvención y Registrar entrega plegados', 1 === preg_match( '/<details[^>]*><summary>Nueva subvención/', $html ) && 1 === preg_match( '/<details[^>]*><summary>Registrar entrega/', $html ) );
    $check( 'I-b. Historial con «Precio entonces», estados y tipo', false !== strpos( $html, 'Precio entonces' ) && false !== strpos( $html, '<h4>Estados</h4>' ) && false !== strpos( $html, '<h4>Tipo de socio</h4>' ) );
    $check( 'I-b. Natación cerrada fuera de vigentes', 1 === preg_match( '/Servicios vigentes.*?<\/table>/s', $html, $m ) && false === strpos( $m[0], 'Natación' ) );
    $check( 'I-c. Registro con filtros y 50 filas visibles', false !== strpos( $html, 'data-log-filter="area"' ) && 50 === preg_match_all( '/<tr data-area="[^"]*" data-author="[^"]*"><td>/', $html ) );
    $check( 'I-f. Nota destacada arriba del resumen', false !== strpos( $html, 'sulayr-pinned-note' ) && strpos( $html, 'sulayr-pinned-note' ) < strpos( $html, 'sulayr-situation' ) );

    // I9. Datos del listado y del CSV.
    $rows = MemberListData::rows( $today );
    $check( 'I-h. El listado lleva nota, teléfono y DNI', isset( $rows[ $a ] ) && 'Segunda nota' === $rows[ $a ]['note'] && array_key_exists( 'phone', $rows[ $a ] ) && array_key_exists( 'dni', $rows[ $a ] ) );
    $_GET = [ 'page' => MembersMenu::SLUG, 'estado' => [ 'todos' ] ];
    ob_start();
    ( new MembersMenu() )->render();
    $list = (string) ob_get_clean();
    $check( 'I-h. Casillas, Copiar emails, Exportar CSV y enlaces por fila', false !== strpos( $list, 'sulayr-select-row' ) && false !== strpos( $list, 'Copiar emails' ) && false !== strpos( $list, 'Exportar CSV' ) && false !== strpos( $list, 'sulayr-row-links' ) );
    $check( 'I-d. «Nueva alta» es un botón del listado y la tarea diaria ya no está', false !== strpos( $list, 'page-title-action' ) && false === strpos( $list, 'Ejecutar ahora' ) );

    // I6. Inicio.
    $cards = HomePage::cards( $today );
    $check( 'I-e. Inicio con sus contadores', isset( $cards['requests'], $cards['tasks'], $cards['unpaid'], $cards['outstanding'], $cards['next'], $cards['future'] ) );
    $check( 'I-e. Solicitudes como el globo del menú', (int) $cards['requests']['number'] === RequestsPage::pending_count() );
    ob_start();
    HomePage::render( 'x' );
    $check( 'I-e. «Ejecutar ahora» está en Inicio', false !== strpos( (string) ob_get_clean(), 'Ejecutar ahora' ) );

    // I10. Reingreso.
    update_user_meta( $b, CustomFields::USER_PROFILE_PHONE, '600111222' );
    $data = RequestsPage::rejoin_data( $b );
    $check( 'I-i. Reingreso con los datos de la ficha y sin servicios', 'Bruno' === $data['first_name'] && 'gs3_test_b@example.invalid' === $data['email'] && '600111222' === $data['phone'] && ! isset( $data['services'] ) );

    // I11. Pasos en bloque.
    $t1 = MemberTasks::create( $a, 'Paso de prueba 1', MemberTasks::CONTEXT_JOIN );
    $t2 = MemberTasks::create( $b, 'Paso de prueba 2', MemberTasks::CONTEXT_JOIN );
    foreach ( [ $t1, $t2 ] as $task ) {
        MemberTasks::mark_done( $task );
    }
    $left = array_filter( MemberTasks::pending(), function ( $t ) use ( $t1, $t2 ) {
        return in_array( (int) $t->id, [ $t1, $t2 ], true );
    } );
    $check( 'I-j. Pasos marcados como hechos', empty( $left ) );

    // I12. Servicios y tipo del mismo formulario, juntos.
    $next = MemberChanges::proposed_date();
    $group = [ 'group' => wp_generate_uuid4() ];
    $s1 = MemberChanges::schedule( $b, MemberChanges::TYPE_SERVICES, [ 'services' => [ [ 'service_id' => $base->id, 'option_key' => '' ] ] ] + $group, $next );
    $s2 = MemberChanges::schedule( $b, MemberChanges::TYPE_MEMBER_TYPE, [ 'member_type' => (string) ( $types[1] ?? $types[0] ) ] + $group, $next );
    $groups = MemberChanges::group_scheduled( MemberChanges::scheduled_for_user( $b ) );
    $check( 'I-k. Servicios y tipo se ven como un cambio', is_int( $s1 ) && is_int( $s2 ) && 1 === count( $groups ) && 2 === count( $groups[0] ) );
    // Los de antes: misma fecha, mismo origen y mismo segundo.
    $legacy = [
        (object) [ 'id' => 1, 'type' => MemberChanges::TYPE_SERVICES, 'effective_date' => $next, 'created_at' => '2026-11-01 10:00:00', 'fields' => [ 'origin' => 'gestor' ] ],
        (object) [ 'id' => 2, 'type' => MemberChanges::TYPE_MEMBER_TYPE, 'effective_date' => $next, 'created_at' => '2026-11-01 10:00:00', 'fields' => [ 'origin' => 'gestor' ] ],
        (object) [ 'id' => 3, 'type' => MemberChanges::TYPE_MEMBER_TYPE, 'effective_date' => $next, 'created_at' => '2026-11-01 10:00:05', 'fields' => [ 'origin' => 'gestor' ] ],
        (object) [ 'id' => 4, 'type' => MemberChanges::TYPE_LEAVE, 'effective_date' => $next, 'created_at' => '2026-11-01 10:00:00', 'fields' => [ 'origin' => 'gestor' ] ],
    ];
    $check( 'I-k. Los de antes se agrupan por fecha, origen y segundo', 3 === count( MemberChanges::group_scheduled( $legacy ) ) );
    foreach ( [ $s1, $s2 ] as $id ) {
        MemberChanges::annul( (int) $id );
    }
    $check( 'I-k. Anular el grupo anula las dos partes', empty( MemberChanges::scheduled_for_user( $b ) ) );

    // I13. Aprobar con cambios.
    $request = MemberChanges::request( $a, MemberChanges::TYPE_SERVICES, [ 'services' => [ [ 'service_id' => $base->id, 'option_key' => '' ], [ 'service_id' => $swim->id, 'option_key' => '' ] ] ] );
    $asked = [ [ 'service_id' => $base->id, 'option_key' => '' ], [ 'service_id' => $swim->id, 'option_key' => '' ] ];
    $other = [ [ 'service_id' => $base->id, 'option_key' => '' ], [ 'service_id' => $coach->id, 'option_key' => $coach_option ] ];
    $check( 'I-l. Sin motivo no se aprueba con cambios', is_wp_error( MemberChanges::approve( (int) $request, $next, '', $other, '' ) ) );
    $check( 'I-l. Si es lo mismo que pidió, se avisa', is_wp_error( MemberChanges::approve( (int) $request, $next, '', $asked, 'Motivo' ) ) );
    $leave = MemberChanges::request( $b, MemberChanges::TYPE_LEAVE, [ 'reason' => 'Prueba' ] );
    $check( 'I-l. Una baja no se aprueba con cambios', is_wp_error( MemberChanges::approve( (int) $leave, $next, '', $other, 'Motivo' ) ) );
    $mails = [];
    $result = MemberChanges::approve( (int) $request, $next, '', $other, 'No hay plazas de natación' );
    $row = MemberChanges::get( (int) $request );
    $check( 'I-l. Aprobada con cambios: guarda lo pedido, lo aprobado y el motivo', true === $result && 2 === count( (array) $row->fields['requested_services'] ) && (int) $row->fields['services'][1]['service_id'] === $coach->id && 'No hay plazas de natación' === $row->fields['changed_reason'] );
    $sent = array_values( array_filter( $mails, function ( $m ) {
        return in_array( 'gs3_test_a@example.invalid', (array) $m['to'], true );
    } ) );
    $body = isset( $sent[0] ) ? wp_strip_all_tags( (string) $sent[0]['message'] ) : '';
    $check( 'I-l. El email dice «aprobada con cambios», lo aprobado y el motivo', false !== strpos( $body, 'aprobada con cambios' ) && false !== strpos( $body, 'No hay plazas de natación' ) && false !== strpos( $body, $coach->title ) );

    // I8. Datos de la vista previa de Mis cuotas.
    $preview = ChangeComparison::preview_data( $a );
    $check( 'I-g. Vista previa con marca de solo gestor y textos de Mis cuotas', isset( $preview['services']->{$base->id}['manager'], $preview['text']['member_now'], $preview['text']['member_after'] ) && isset( $preview['months'][ substr( MemberChanges::proposed_date(), 0, 7 ) ] ) );
} catch ( Throwable $e ) {
    $check( 'Excepción: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine(), false );
} finally {
    $_GET = [];
    remove_filter( 'pre_wp_mail', $catch_mail, 10 );
    remove_filter( 'acf/load_value/name=email_change_result_body', $default_text, 99 );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    foreach ( $users as $id ) {
        foreach ( [ MembersSchema::REQUESTS, MembersSchema::TASKS, MembersSchema::LOG, MembersSchema::MEMBER_TYPES, MembersSchema::SERVICES, MembersSchema::STATUS_PERIODS, MembersSchema::NOTES ] as $table ) {
            $wpdb->delete( MembersSchema::table( $table ), [ 'user_id' => $id ], [ '%d' ] );
        }
        is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id );
    }
}

echo "\n" . ( 0 === $fails ? 'Todo correcto.' : "{$fails} comprobaciones fallidas." ) . "\n";
