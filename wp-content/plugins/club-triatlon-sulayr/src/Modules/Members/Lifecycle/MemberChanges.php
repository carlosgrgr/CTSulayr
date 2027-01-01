<?php
namespace ClubTriatlonSulayr\Modules\Members\Lifecycle;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Catalog\Service;
use ClubTriatlonSulayr\Modules\Members\Join\ReservationsSync;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Modules\Members\Admin\RequestsPage;
use ClubTriatlonSulayr\Modules\Members\Join\JoinForm;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Join\MemberMailer;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\MemberLog;
use ClubTriatlonSulayr\Modules\Members\MemberServices;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\MemberTasks;
use ClubTriatlonSulayr\Modules\Members\MemberTypes;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;
use ClubTriatlonSulayr\Modules\Members\ReservationsAccess;
use ClubTriatlonSulayr\Modules\Members\StatusPeriods;
use ClubTriatlonSulayr\Services\HelperService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Cambios de servicios, de tipo de socio, bajas y congelaciones (spec §6).
 *
 * Cada cambio es una fila de sulayr_member_requests con su fecha efectiva:
 * - pendiente: la pidió el socio y espera al gestor;
 * - aprobada: decidida (por el gestor o al aprobar una petición). Mientras
 *   applied_at sea nulo está programada; la aplica la tarea diaria el día
 *   efectivo, o al momento si es inmediata (D27).
 * - rechazada, cancelada (por el socio) o anulada (por el gestor antes de
 *   aplicarse).
 *
 * El historial (servicios y periodos) solo se escribe al aplicar, con las
 * fechas efectivas. Así, anular un cambio programado no toca el historial.
 */
class MemberChanges {

    public const TYPE_SERVICES = 'cambio';
    public const TYPE_MEMBER_TYPE = 'tipo';
    public const TYPE_LEAVE = 'baja';
    public const TYPE_FREEZE = 'congelacion';

    public const STATUS_PENDING = 'pendiente';
    public const STATUS_APPROVED = 'aprobada';
    public const STATUS_REJECTED = 'rechazada';
    public const STATUS_CANCELLED = 'cancelada';
    public const STATUS_ANNULLED = 'anulada';

    public const BY_MEMBER = 'socio';
    public const BY_MANAGER = 'gestor';

    /**
     * Nombre de un tipo.
     *
     * @param   string $type Tipo.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function type_label( string $type ): string {
        $labels = [
            self::TYPE_SERVICES => __( 'cambio de servicios', SULAYR_TEXTDOMAIN ),
            self::TYPE_MEMBER_TYPE => __( 'cambio de tipo de socio', SULAYR_TEXTDOMAIN ),
            self::TYPE_LEAVE => __( 'baja', SULAYR_TEXTDOMAIN ),
            self::TYPE_FREEZE => __( 'congelación', SULAYR_TEXTDOMAIN ),
        ];

        return $labels[ $type ] ?? $type;
    }

    /**
     * Nombre de un estado.
     *
     * @param   string $status Estado.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function status_label( string $status ): string {
        $labels = [
            self::STATUS_PENDING => __( 'Pendiente', SULAYR_TEXTDOMAIN ),
            self::STATUS_APPROVED => __( 'Aprobada', SULAYR_TEXTDOMAIN ),
            self::STATUS_REJECTED => __( 'Rechazada', SULAYR_TEXTDOMAIN ),
            self::STATUS_CANCELLED => __( 'Cancelada por el socio', SULAYR_TEXTDOMAIN ),
            self::STATUS_ANNULLED => __( 'Anulada', SULAYR_TEXTDOMAIN ),
        ];

        return $labels[ $status ] ?? $status;
    }

    /**
     * Fecha efectiva propuesta para algo pedido hoy (6.1).
     *
     * @return 	string Y-m-d.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function proposed_date(): string {
        return MemberDates::effective_for( current_time( 'Y-m-d' ), (int) MemberSettings::get( 'notice_days' ) );
    }

    /**
     * Petición del socio desde Mi cuenta (6.2): queda pendiente y avisa al club.
     *
     * @param   int    $user_id Socio.
     * @param   string $type    TYPE_SERVICES o TYPE_LEAVE.
     * @param   array  $data    Datos (servicios deseados, motivo).
     * @return 	int|\WP_Error
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function request( int $user_id, string $type, array $data ) {
        if ( false === in_array( $type, [ self::TYPE_SERVICES, self::TYPE_LEAVE ], true ) ) {
            return new \WP_Error( 'sulayr_change_type', __( 'Tipo de solicitud no válido.', SULAYR_TEXTDOMAIN ) );
        }
        if ( null !== self::pending_for_user( $user_id ) ) {
            return new \WP_Error( 'sulayr_change_pending', __( 'Ya tienes una solicitud pendiente. Cancélala si quieres pedir otra cosa.', SULAYR_TEXTDOMAIN ) );
        }

        $data['origin'] = self::BY_MEMBER;
        $id = self::insert( $user_id, $type, self::STATUS_PENDING, $data, self::proposed_date() );

        // Resumen y enlace a su página (spec 23, H17).
        MemberMailer::send( 'request_club', [ (string) MemberSettings::get( 'club_email' ) ], [
            'tipo' => self::type_label( $type ),
            'nombre' => (string) get_user_meta( $user_id, 'first_name', true ),
            'nombre_completo' => self::name( $user_id ),
            'resumen' => ChangeComparison::summary( ChangeComparison::for_change( self::get( $id ) ) ),
            'enlace_html' => MemberMailer::button( RequestsPage::change_url( $id ), __( 'Revisar la solicitud', SULAYR_TEXTDOMAIN ) ),
        ], true, $user_id );

        return $id;
    }

    /**
     * Cambio decidido por el gestor directamente (sin petición del socio).
     *
     * @param   int    $user_id   Socio.
     * @param   string $type      TYPE_*.
     * @param   array  $data      Datos.
     * @param   string $effective Fecha efectiva Y-m-d (día 1), o '' si es inmediato.
     * @param   string $immediate_reason Motivo del cambio inmediato ('' si no lo es).
     * @return 	int|\WP_Error
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function schedule( int $user_id, string $type, array $data, string $effective, string $immediate_reason = '' ) {
        $immediate = '' === $effective;
        $error = self::check_date( $effective, $immediate, $immediate_reason, MemberDates::first_of_month_after( current_time( 'Y-m-d' ) ) );
        if ( null === $error && ( $immediate || ! empty( $data['cancel_month'] ) ) ) {
            $error = self::check_unpaid( $user_id );
        }
        if ( null !== $error ) {
            return $error;
        }

        $date = $immediate ? current_time( 'Y-m-d' ) : $effective;
        if ( self::TYPE_SERVICES === $type ) {
            $diff = self::manager_only_diff( self::services_before( $user_id, $date ), (array) ( $data['services'] ?? [] ) );
            if ( ! empty( $diff['added'] ) || ! empty( $diff['removed'] ) ) {
                // S12: primero se resuelve la solicitud del socio.
                if ( null !== self::pending_for_user( $user_id ) ) {
                    return new \WP_Error( 'sulayr_change_pending', __( 'El socio tiene una solicitud pendiente: apruébala o recházala antes de asignar o quitar un servicio que solo asigna un gestor.', SULAYR_TEXTDOMAIN ) );
                }
                $data['manager_only'] = $diff;
            }
        }

        $data['origin'] = self::BY_MANAGER;
        $data['immediate'] = $immediate;
        $data['immediate_reason'] = $immediate_reason;

        $id = self::insert( $user_id, $type, self::STATUS_APPROVED, $data, $date, true );
        $row = self::get( $id );
        self::notify_manager_only( $row, 'assigned' );
        self::after_decision( $row, true );

        return $id;
    }

    /**
     * Aprueba la petición de un socio.
     *
     * @param   int    $id        Petición.
     * @param   string $effective Fecha efectiva (día 1), o '' si es inmediata.
     * @param   string $immediate_reason Motivo del cambio inmediato.
     * @param   array|null $services Servicios aprobados si difieren de lo pedido (spec 24, I13).
     * @param   string     $why      Por qué se aprueba con cambios (va en el email).
     * @return 	true|\WP_Error
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function approve( int $id, string $effective, string $immediate_reason = '', ?array $services = null, string $why = '' ) {
        $row = self::get( $id );
        if ( null === $row || self::STATUS_PENDING !== $row->status ) {
            return new \WP_Error( 'sulayr_change_state', __( 'La solicitud ya no está pendiente.', SULAYR_TEXTDOMAIN ) );
        }

        $immediate = '' === $effective;
        $error = self::check_date( $effective, $immediate, $immediate_reason, self::min_date_for( $row ) );
        if ( null === $error && $immediate ) {
            $error = self::check_unpaid( (int) $row->user_id );
        }
        // Aprobar con cambios (I13): solo en cambios de servicios, con motivo y algo distinto de lo pedido.
        if ( null === $error && null !== $services ) {
            $why = trim( $why );
            if ( self::TYPE_SERVICES !== $row->type ) {
                $error = new \WP_Error( 'sulayr_change_type', __( 'Solo se puede aprobar con cambios una solicitud de cambio de servicios.', SULAYR_TEXTDOMAIN ) );
            } elseif ( '' === $why ) {
                $error = new \WP_Error( 'sulayr_change_why', __( 'Escribe por qué cambias lo que pidió el socio.', SULAYR_TEXTDOMAIN ) );
            } elseif ( self::service_keys( $services ) === self::service_keys( (array) ( $row->fields['services'] ?? [] ) ) ) {
                $error = new \WP_Error( 'sulayr_change_same', __( 'Es lo mismo que pidió el socio: usa «Aprobar».', SULAYR_TEXTDOMAIN ) );
            }
        }
        if ( null === $error && self::TYPE_SERVICES === $row->type ) {
            $error = self::check_services( null !== $services ? $services : (array) ( $row->fields['services'] ?? [] ) );
        }
        if ( null !== $error ) {
            return $error;
        }

        $data = $row->fields;
        if ( null !== $services ) {
            $data['requested_services'] = $data['services'] ?? [];
            $data['services'] = array_values( $services );
            $data['changed_reason'] = substr( $why, 0, 255 );
        }
        $data['immediate'] = $immediate;
        $data['immediate_reason'] = $immediate_reason;
        // Aprobada vencida: el email explica la fecha nueva (G23).
        $requested = (string) $row->effective_date;
        if ( false === $immediate && $effective !== $requested && self::DEADLINE_LATE === self::deadline( $requested, current_time( 'Y-m-d' ) )['state'] ) {
            $data['requested_date'] = $requested;
        }
        self::update( $id, [
            'status' => self::STATUS_APPROVED,
            'effective_date' => $immediate ? current_time( 'Y-m-d' ) : $effective,
            'data' => (string) wp_json_encode( $data ),
            'resolved_by' => get_current_user_id(),
            'resolved_at' => current_time( 'mysql' ),
        ] );

        self::after_decision( self::get( $id ), false );

        return true;
    }

    /**
     * Rechaza la petición de un socio y le avisa (D31).
     *
     * @param   int    $id     Petición.
     * @param   string $reason Motivo.
     * @return 	true|\WP_Error
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function reject( int $id, string $reason ) {
        $reason = trim( $reason );
        $row = self::get( $id );
        if ( null === $row || self::STATUS_PENDING !== $row->status ) {
            return new \WP_Error( 'sulayr_change_state', __( 'La solicitud ya no está pendiente.', SULAYR_TEXTDOMAIN ) );
        }
        if ( '' === $reason ) {
            return new \WP_Error( 'sulayr_change_reason', __( 'Escribe el motivo del rechazo.', SULAYR_TEXTDOMAIN ) );
        }

        self::update( $id, [
            'status' => self::STATUS_REJECTED,
            'reason' => substr( $reason, 0, 255 ),
            'resolved_by' => get_current_user_id(),
            'resolved_at' => current_time( 'mysql' ),
        ] );
        MemberLog::record( (int) $row->user_id, MemberLog::AREA_STATUS, __( 'Solicitud', SULAYR_TEXTDOMAIN ), self::describe( $row ), __( 'Rechazada', SULAYR_TEXTDOMAIN ), $reason );

        MemberMailer::send( 'change_result', self::recipients( (int) $row->user_id ), [
            'nombre' => (string) get_user_meta( (int) $row->user_id, 'first_name', true ),
            'nombre_completo' => self::name( (int) $row->user_id ),
            'tipo' => self::type_label( (string) $row->type ),
            'resultado' => __( 'rechazada', SULAYR_TEXTDOMAIN ),
            'detalle' => sprintf( __( 'Motivo: %s', SULAYR_TEXTDOMAIN ), $reason ),
            'motivo' => $reason,
        ] + ChangeComparison::current_placeholders( (int) $row->user_id ), true, (int) $row->user_id );

        return true;
    }

    /**
     * El socio cancela su petición pendiente.
     *
     * @param   int $id      Petición.
     * @param   int $user_id Socio que cancela (debe ser el suyo).
     * @return 	bool
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function cancel( int $id, int $user_id ): bool {
        $row = self::get( $id );
        if ( null === $row || (int) $row->user_id !== $user_id || self::STATUS_PENDING !== $row->status ) {
            return false;
        }

        self::update( $id, [ 'status' => self::STATUS_CANCELLED, 'resolved_by' => $user_id, 'resolved_at' => current_time( 'mysql' ) ] );
        MemberLog::record( $user_id, MemberLog::AREA_STATUS, __( 'Solicitud', SULAYR_TEXTDOMAIN ), self::describe( $row ), __( 'Cancelada por el socio', SULAYR_TEXTDOMAIN ) );

        return true;
    }

    /**
     * El gestor anula un cambio programado que aún no se ha aplicado.
     *
     * @param   int    $id     Cambio.
     * @param   string $reason Motivo.
     * @return 	true|\WP_Error
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function annul( int $id, string $reason = '' ) {
        $row = self::get( $id );
        if ( null === $row || self::STATUS_APPROVED !== $row->status || null !== $row->applied_at ) {
            return new \WP_Error( 'sulayr_change_state', __( 'Ese cambio ya se aplicó o no está programado.', SULAYR_TEXTDOMAIN ) );
        }

        self::update( $id, [ 'status' => self::STATUS_ANNULLED, 'reason' => substr( trim( $reason ), 0, 255 ) ] );
        MemberLog::record( (int) $row->user_id, MemberLog::AREA_STATUS, __( 'Cambio programado', SULAYR_TEXTDOMAIN ), self::describe( $row ), __( 'Anulado', SULAYR_TEXTDOMAIN ), $reason );
        self::notify_manager_only( $row, 'cancelled' );

        return true;
    }

    /**
     * Cambia la vuelta de una congelación (en curso o programada).
     *
     * @param   int    $user_id Socio.
     * @param   string $return  Día de vuelta Y-m-d (día 1).
     * @return 	true|\WP_Error
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function set_freeze_return( int $user_id, string $return ) {
        if ( false === MemberDates::is_first_of_month( $return ) || $return <= current_time( 'Y-m-d' ) ) {
            return new \WP_Error( 'sulayr_freeze_return', __( 'La vuelta tiene que ser el día 1 de un mes próximo.', SULAYR_TEXTDOMAIN ) );
        }

        $current = StatusPeriods::current( $user_id );
        if ( null !== $current && CustomFields::STATUS_FROZEN === $current->status ) {
            if ( $return <= (string) $current->start_date ) {
                return new \WP_Error( 'sulayr_freeze_return', __( 'La vuelta tiene que ser posterior al inicio de la congelación.', SULAYR_TEXTDOMAIN ) );
            }
            StatusPeriods::set_planned_end( (int) $current->id, MemberDates::add_days( $return, -1 ) );
            return true;
        }

        foreach ( self::scheduled_for_user( $user_id ) as $row ) {
            if ( self::TYPE_FREEZE === $row->type ) {
                if ( $return <= (string) $row->effective_date ) {
                    return new \WP_Error( 'sulayr_freeze_return', __( 'La vuelta tiene que ser posterior al inicio de la congelación.', SULAYR_TEXTDOMAIN ) );
                }
                $data = $row->fields;
                $old = (string) ( $data['return'] ?? '' );
                $data['return'] = $return;
                self::update( (int) $row->id, [ 'data' => (string) wp_json_encode( $data ) ] );
                MemberLog::record( $user_id, MemberLog::AREA_STATUS, __( 'Vuelta de la congelación programada', SULAYR_TEXTDOMAIN ), $old, $return );
                return true;
            }
        }

        return new \WP_Error( 'sulayr_freeze_none', __( 'El socio no está congelado ni tiene una congelación programada.', SULAYR_TEXTDOMAIN ) );
    }

    /**
     * Aplica los cambios aprobados cuya fecha ha llegado. Idempotente.
     *
     * @return 	int Cambios aplicados.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function apply_due(): int {
        global $wpdb;

        $table = self::table();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE type IN (%s, %s, %s, %s) AND status = %s AND applied_at IS NULL AND effective_date <= %s ORDER BY effective_date ASC, id ASC",
            self::TYPE_SERVICES,
            self::TYPE_MEMBER_TYPE,
            self::TYPE_LEAVE,
            self::TYPE_FREEZE,
            self::STATUS_APPROVED,
            current_time( 'Y-m-d' )
        ) );

        $applied = 0;
        foreach ( $rows as $row ) {
            if ( self::apply( self::decode( $row ) ) ) {
                $applied++;
            }
        }

        return $applied;
    }

    /**
     * Devuelve a activo a los congelados cuyo fin previsto ya pasó (6.4, C4):
     * vuelven el día siguiente al fin previsto con los mismos servicios, que
     * siguieron abiertos durante la congelación.
     *
     * @return 	int Socios que vuelven.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function return_from_freezes(): int {
        $count = 0;
        foreach ( StatusPeriods::overdue( CustomFields::STATUS_FROZEN, current_time( 'Y-m-d' ) ) as $period ) {
            $user_id = (int) $period->user_id;
            // Un fin previsto anterior al inicio no debería existir; si existe, acaba el día que empezó.
            $end = null !== $period->start_date && (string) $period->planned_end_date < (string) $period->start_date ? (string) $period->start_date : (string) $period->planned_end_date;
            MemberLog::with_note( __( 'Fin de congelación', SULAYR_TEXTDOMAIN ), function () use ( $period, $user_id, $end ) {
                StatusPeriods::close( (int) $period->id, $end );
                StatusPeriods::open( $user_id, CustomFields::STATUS_ACTIVE, MemberDates::add_days( $end, 1 ), __( 'Fin de congelación', SULAYR_TEXTDOMAIN ) );
            } );
            ReservationsAccess::apply( $user_id );
            $count++;
        }

        return $count;
    }

    /**
     * Aplica un cambio al historial con su fecha efectiva.
     *
     * @param   object $row Cambio decodificado.
     * @return 	bool True si se aplicó.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function apply( object $row ): bool {
        if ( self::STATUS_APPROVED !== $row->status || null !== $row->applied_at ) {
            return false;
        }

        $user_id = (int) $row->user_id;
        $date = (string) $row->effective_date;
        $note = sprintf( '%s #%d', ucfirst( self::type_label( (string) $row->type ) ), (int) $row->id );
        if ( ! empty( $row->fields['immediate'] ) ) {
            $note .= ' · ' . sprintf( __( 'inmediato: %s', SULAYR_TEXTDOMAIN ), (string) ( $row->fields['immediate_reason'] ?? '' ) );
        }

        $result = MemberLog::with_note( $note, function () use ( $row, $user_id, $date ) {
            $period = StatusPeriods::current( $user_id );
            if ( null !== $period && CustomFields::STATUS_LEFT === $period->status && self::TYPE_LEAVE !== $row->type ) {
                return __( 'El socio está de baja.', SULAYR_TEXTDOMAIN );
            }

            switch ( $row->type ) {
                case self::TYPE_SERVICES:
                    self::apply_services( $user_id, (array) ( $row->fields['services'] ?? [] ), $date, self::BY_MEMBER === ( $row->fields['origin'] ?? '' ) ? MemberServices::ORIGIN_REQUEST : MemberServices::ORIGIN_MANAGER );
                    return '';
                case self::TYPE_MEMBER_TYPE:
                    // Historial por fechas: los recibos usan el tipo del día 1 de cada mes (parte D).
                    MemberTypes::set( $user_id, (string) ( $row->fields['member_type'] ?? '' ), $date );
                    return '';
                case self::TYPE_LEAVE:
                    self::apply_leave( $user_id, $date );
                    return '';
                case self::TYPE_FREEZE:
                    if ( null === $period || CustomFields::STATUS_ACTIVE !== $period->status ) {
                        return __( 'El socio no estaba activo.', SULAYR_TEXTDOMAIN );
                    }
                    StatusPeriods::close( (int) $period->id, self::end_before( (string) $period->start_date, $date ) );
                    StatusPeriods::open( $user_id, CustomFields::STATUS_FROZEN, $date, (string) ( $row->fields['reason'] ?? '' ), '', MemberDates::add_days( (string) $row->fields['return'], -1 ) );
                    return '';
            }

            return __( 'Tipo desconocido.', SULAYR_TEXTDOMAIN );
        } );

        if ( '' !== $result ) {
            // No se puede aplicar: queda anulado con el motivo, sin tocar el historial.
            self::update( (int) $row->id, [ 'status' => self::STATUS_ANNULLED, 'reason' => substr( $result, 0, 255 ) ] );
            MemberLog::record( $user_id, MemberLog::AREA_STATUS, __( 'Cambio programado', SULAYR_TEXTDOMAIN ), self::describe( $row ), __( 'No aplicado', SULAYR_TEXTDOMAIN ), $result );
            return false;
        }

        self::update( (int) $row->id, [ 'applied_at' => current_time( 'mysql' ) ] );
        ReservationsAccess::apply( $user_id );

        return true;
    }

    /**
     * Cambio por ID, con ->fields, o null.
     *
     * @param   int $id Cambio.
     * @return 	object|null
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function get( int $id ): ?object {
        global $wpdb;

        $table = self::table();
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND type IN (%s, %s, %s, %s)", $id, self::TYPE_SERVICES, self::TYPE_MEMBER_TYPE, self::TYPE_LEAVE, self::TYPE_FREEZE ) );

        return null !== $row ? self::decode( $row ) : null;
    }

    /**
     * Petición pendiente del socio, o null.
     *
     * @param   int $user_id Socio.
     * @return 	object|null
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function pending_for_user( int $user_id ): ?object {
        $rows = self::query( 'user_id = %d AND status = %s', [ $user_id, self::STATUS_PENDING ] );

        return $rows[0] ?? null;
    }

    /**
     * Cambios programados de todos los socios para un día (Inicio, spec 24, I6).
     *
     * @param   string $date Día, Y-m-d.
     * @return 	object[]
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function scheduled_on( string $date ): array {
        return self::query( 'effective_date = %s AND status = %s AND applied_at IS NULL', [ $date, self::STATUS_APPROVED ], 'id ASC' );
    }

    /**
     * Cambios aprobados que aún no se han aplicado, por fecha.
     *
     * @param   int $user_id Socio.
     * @return 	object[]
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function scheduled_for_user( int $user_id ): array {
        return self::query( 'user_id = %d AND status = %s AND applied_at IS NULL', [ $user_id, self::STATUS_APPROVED ], 'effective_date ASC, id ASC' );
    }

    /**
     * Todos los cambios de un socio, del más reciente al más antiguo.
     *
     * @param   int $user_id Socio.
     * @return 	object[]
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function for_user( int $user_id ): array {
        return self::query( 'user_id = %d', [ $user_id ] );
    }

    /**
     * Servicios como «Cuota base, Natación».
     *
     * @param   array $services Lista de service_id y option_key.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function services_text( array $services ): string {
        return implode( ', ', array_map( function ( $item ) {
            return MemberServices::label( (int) ( $item['service_id'] ?? 0 ), (string) ( $item['option_key'] ?? '' ) );
        }, $services ) );
    }

    /**
     * Claves ordenadas «id|opción» para comparar dos listas de servicios.
     *
     * @param   array $services Lista de service_id y option_key.
     * @return 	string[]
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function service_keys( array $services ): array {
        $keys = array_map( function ( $item ) {
            return (int) ( $item['service_id'] ?? 0 ) . '|' . (string) ( $item['option_key'] ?? '' );
        }, $services );
        sort( $keys );

        return $keys;
    }

    /**
     * Agrupa los cambios programados de servicios y de tipo hechos juntos
     * (spec 24, I12): misma clave de grupo o, en los de antes, misma fecha,
     * mismo origen y creados en el mismo segundo. El resto va solo.
     *
     * @param   object[] $rows Cambios programados, en orden.
     * @return 	array<int, object[]>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function group_scheduled( array $rows ): array {
        $groups = [];
        foreach ( $rows as $row ) {
            $key = 'id' . (int) $row->id;
            if ( in_array( $row->type, [ self::TYPE_SERVICES, self::TYPE_MEMBER_TYPE ], true ) ) {
                $key = ! empty( $row->fields['group'] )
                    ? 'g' . (string) $row->fields['group']
                    : 't' . (string) $row->effective_date . '|' . (string) ( $row->fields['origin'] ?? '' ) . '|' . (string) $row->created_at;
            }
            $groups[ $key ][] = $row;
        }

        return array_values( $groups );
    }

    /**
     * Peticiones pendientes de todos los socios.
     *
     * @return 	object[]
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function pending(): array {
        return self::query( 'status = %s', [ self::STATUS_PENDING ], 'id ASC' );
    }

    /**
     * Solicitudes de los socios (cambios y bajas pedidos desde Mi cuenta) en
     * unos estados, para la bandeja (spec 23, H10). Los cambios que programa
     * un gestor no son solicitudes y no salen.
     *
     * @param   string[] $statuses STATUS_*.
     * @param   int      $limit    Máximo.
     * @return 	object[]
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function member_requests( array $statuses, int $limit = 200 ): array {
        global $wpdb;

        if ( empty( $statuses ) ) {
            return [];
        }
        $table = self::table();
        $in = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE type IN (%s, %s) AND status IN ({$in}) ORDER BY id DESC LIMIT %d", array_merge( [ self::TYPE_SERVICES, self::TYPE_LEAVE ], $statuses, [ $limit * 3 ] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Marcadores generados aquí.

        $out = [];
        foreach ( array_map( [ self::class, 'decode' ], $rows ) as $row ) {
            if ( self::BY_MEMBER === ( $row->fields['origin'] ?? '' ) ) {
                $out[] = $row;
            }
        }

        return array_slice( $out, 0, $limit );
    }

    /**
     * Texto corto de un cambio para pantallas y registro.
     *
     * @param   object $row Cambio decodificado.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function describe( object $row ): string {
        $f = $row->fields;
        switch ( $row->type ) {
            case self::TYPE_SERVICES:
                $labels = array_map( function ( $item ) {
                    return MemberServices::label( (int) $item['service_id'], (string) $item['option_key'] );
                }, (array) ( $f['services'] ?? [] ) );
                return sprintf( __( 'Servicios: %s', SULAYR_TEXTDOMAIN ), implode( ', ', $labels ) );
            case self::TYPE_MEMBER_TYPE:
                $types = MemberSettings::member_types();
                $type = (string) ( $f['member_type'] ?? '' );
                return sprintf( __( 'Tipo de socio: %s', SULAYR_TEXTDOMAIN ), $types[ $type ] ?? $type );
            case self::TYPE_LEAVE:
                return __( 'Baja', SULAYR_TEXTDOMAIN ) . ( '' !== (string) ( $f['reason'] ?? '' ) ? ' (' . $f['reason'] . ')' : '' );
            case self::TYPE_FREEZE:
                return sprintf(
                    __( 'Congelación desde el %1$s, vuelta el %2$s%3$s', SULAYR_TEXTDOMAIN ),
                    MemberDates::show( (string) $row->effective_date ),
                    MemberDates::show( (string) ( $f['return'] ?? '' ) ),
                    '' !== (string) ( $f['reason'] ?? '' ) ? ' (' . $f['reason'] . ')' : ''
                ) . ( ! empty( $f['cancel_month'] ) ? ' · ' . sprintf( __( 'anula los servicios «se anula al congelar» del recibo de %s', SULAYR_TEXTDOMAIN ), (string) $f['cancel_month'] ) : '' );
        }

        return (string) $row->type;
    }

    /** Días antes de la fecha límite en que una solicitud se marca como próxima (G22). */
    public const DEADLINE_WARNING_DAYS = 3;

    public const DEADLINE_OK = 'ok';
    public const DEADLINE_SOON = 'proxima';
    public const DEADLINE_LATE = 'vencida';

    /**
     * Fecha límite para decidir una solicitud pendiente (spec 22, G22).
     *
     * Es el día anterior a su fecha calculada: hasta ese día, aprobarla
     * mantiene la fecha; después, `min_date_for()` la pasa al mes siguiente.
     *
     * @param   string $effective Fecha calculada de la solicitud, Y-m-d.
     * @param   string $today     Hoy, Y-m-d.
     * @return 	array{date: string, state: string, next: string} Fecha límite, estado y fecha que tendría si se aprueba hoy.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function deadline( string $effective, string $today ): array {
        $limit = MemberDates::add_days( $effective, -1 );
        if ( $today > $limit ) {
            $state = self::DEADLINE_LATE;
        } elseif ( $today >= MemberDates::add_days( $limit, -self::DEADLINE_WARNING_DAYS ) ) {
            $state = self::DEADLINE_SOON;
        } else {
            $state = self::DEADLINE_OK;
        }

        return [
            'date' => $limit,
            'state' => $state,
            'next' => self::DEADLINE_LATE === $state ? MemberDates::first_of_month_after( $today ) : $effective,
        ];
    }

    /**
     * Texto de la fecha límite (G22).
     *
     * @param   array $deadline Resultado de deadline().
     * @param   string $effective Fecha calculada, Y-m-d.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function deadline_text( array $deadline, string $effective ): string {
        if ( self::DEADLINE_LATE === $deadline['state'] ) {
            return sprintf(
                /* translators: 1: fecha si se aprueba hoy, 2: fecha pedida. */
                __( 'Vencida: si la apruebas hoy, se aplicará el %1$s (el socio pidió el %2$s).', SULAYR_TEXTDOMAIN ),
                MemberDates::show( $deadline['next'] ),
                MemberDates::show( $effective )
            );
        }

        return sprintf(
            /* translators: 1: fecha límite, 2: fecha calculada. */
            __( 'Decidir hasta el %1$s para que se aplique el %2$s.', SULAYR_TEXTDOMAIN ),
            MemberDates::show( $deadline['date'] ),
            MemberDates::show( $effective )
        );
    }

    /**
     * Fecha mínima para aprobar una petición: la calculada al pedirla, o el
     * día 1 del mes siguiente si esa ya pasó.
     *
     * @param   object $row Petición.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function min_date_for( object $row ): string {
        $stored = (string) $row->effective_date;
        $today = current_time( 'Y-m-d' );

        return $stored > $today ? $stored : MemberDates::first_of_month_after( $today );
    }

    /**
     * Pasos, emails y aplicación tras decidir un cambio.
     *
     * @param   object $row     Cambio aprobado.
     * @param   bool   $direct  Decidido por el gestor sin petición del socio.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function after_decision( object $row, bool $direct ): void {
        $user_id = (int) $row->user_id;

        MemberLog::record( $user_id, MemberLog::AREA_STATUS, $direct ? __( 'Cambio programado', SULAYR_TEXTDOMAIN ) : __( 'Solicitud aprobada', SULAYR_TEXTDOMAIN ), '', self::describe( $row ) . ' · ' . sprintf( __( 'desde %s', SULAYR_TEXTDOMAIN ), (string) $row->effective_date ), (string) ( $row->fields['immediate_reason'] ?? '' ) );

        $steps = [
            self::TYPE_SERVICES => [ 'steps_change', MemberTasks::CONTEXT_CHANGE ],
            self::TYPE_MEMBER_TYPE => [ 'steps_change', MemberTasks::CONTEXT_CHANGE ],
            self::TYPE_LEAVE => [ 'steps_leave', MemberTasks::CONTEXT_LEAVE ],
        ];
        if ( isset( $steps[ $row->type ] ) ) {
            foreach ( MemberSettings::labels( $steps[ $row->type ][0] ) as $label ) {
                MemberTasks::create( $user_id, $label, $steps[ $row->type ][1] );
            }
        }

        $placeholders = [
            'nombre' => (string) get_user_meta( $user_id, 'first_name', true ),
            'nombre_completo' => self::name( $user_id ),
            'tipo' => self::type_label( (string) $row->type ),
            'fecha_efectiva' => MemberDates::show( (string) $row->effective_date ),
        ];
        if ( self::TYPE_LEAVE === $row->type ) {
            MemberMailer::send( 'leave', self::recipients( $user_id ), $placeholders, true, $user_id );
        } elseif ( false === $direct ) {
            $changed = isset( $row->fields['requested_services'] );
            MemberMailer::send( 'change_result', self::recipients( $user_id ), $placeholders + [
                'resultado' => $changed ? __( 'aprobada con cambios', SULAYR_TEXTDOMAIN ) : __( 'aprobada', SULAYR_TEXTDOMAIN ),
                'detalle' => ( $changed ? sprintf( __( 'Se aprueba: %1$s. Motivo del cambio: %2$s.', SULAYR_TEXTDOMAIN ), self::services_text( (array) $row->fields['services'] ), (string) ( $row->fields['changed_reason'] ?? '' ) ) . ' ' : '' ) . ( empty( $row->fields['requested_date'] )
                    ? sprintf( __( 'Se aplica desde el %s.', SULAYR_TEXTDOMAIN ), MemberDates::show( (string) $row->effective_date ) )
                    : sprintf(
                        /* translators: 1: fecha aplicada, 2: fecha pedida. */
                        __( 'Se aplica desde el %1$s en lugar del %2$s, porque la solicitud se ha resuelto después de esa fecha.', SULAYR_TEXTDOMAIN ),
                        MemberDates::show( (string) $row->effective_date ),
                        MemberDates::show( (string) $row->fields['requested_date'] )
                    ) ),
            ] + ChangeComparison::result_placeholders( $row ), true, $user_id );
        }

        if ( (string) $row->effective_date <= current_time( 'Y-m-d' ) ) {
            self::apply( $row );
        }

        // Cambio al momento (D27) o congelación inmediata (D30): el recibo del mes se recalcula.
        if ( ! empty( $row->fields['immediate'] ) || ! empty( $row->fields['cancel_month'] ) ) {
            Receipts::refresh_current( $user_id );
        }
    }

    /**
     * C5 con recibos: un cambio al momento o una congelación inmediata no se
     * puede hacer si el recibo del mes en curso ya tiene algún pago.
     *
     * @param   int $user_id Socio.
     * @return 	\WP_Error|null
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function check_unpaid( int $user_id ): ?\WP_Error {
        if ( Receipts::has_payments( $user_id, current_time( 'Y-m' ) ) ) {
            return new \WP_Error( 'sulayr_change_paid', __( 'El recibo de este mes ya tiene pagos: no se puede aplicar al momento. Prográmalo para el mes siguiente.', SULAYR_TEXTDOMAIN ) );
        }

        return null;
    }

    /**
     * Servicios: cierra los que ya no están el día anterior y abre los nuevos.
     *
     * @param   int    $user_id  Socio.
     * @param   array  $services Servicios deseados [ service_id, option_key ].
     * @param   string $date     Fecha efectiva.
     * @param   string $origin   MemberServices::ORIGIN_* de las filas nuevas.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function apply_services( int $user_id, array $services, string $date, string $origin ): void {
        // Lo que pide el socio no toca los servicios «solo gestor» (S9): se quedan como estén al aplicarlo.
        $member = MemberServices::ORIGIN_REQUEST === $origin;
        $desired = [];
        foreach ( $services as $item ) {
            if ( $member && self::is_manager_only( (int) $item['service_id'] ) ) {
                continue;
            }
            $desired[ (int) $item['service_id'] . '|' . (string) $item['option_key'] ] = $item;
        }

        foreach ( MemberServices::open_rows( $user_id ) as $row ) {
            if ( $member && self::is_manager_only( (int) $row->service_id ) ) {
                continue;
            }
            $key = (int) $row->service_id . '|' . (string) $row->option_key;
            if ( isset( $desired[ $key ] ) ) {
                unset( $desired[ $key ] );
                continue;
            }
            MemberServices::close( (int) $row->id, self::end_before( (string) $row->start_date, $date ) );
        }

        foreach ( $desired as $item ) {
            MemberServices::open( $user_id, (int) $item['service_id'], (string) $item['option_key'], $date, $origin );
        }
    }

    /**
     * Baja (6.5): cierra servicios y periodo el día anterior y abre la baja.
     *
     * @param   int    $user_id Socio.
     * @param   string $date    Primer día de baja.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function apply_leave( int $user_id, string $date ): void {
        foreach ( MemberServices::open_rows( $user_id ) as $row ) {
            MemberServices::close( (int) $row->id, self::end_before( (string) $row->start_date, $date ) );
        }

        $period = StatusPeriods::current( $user_id );
        if ( null !== $period && CustomFields::STATUS_LEFT === $period->status ) {
            return;
        }
        if ( null !== $period ) {
            StatusPeriods::close( (int) $period->id, self::end_before( (string) $period->start_date, $date ) );
        }
        StatusPeriods::open( $user_id, CustomFields::STATUS_LEFT, $date, __( 'Baja', SULAYR_TEXTDOMAIN ) );
        update_user_meta( $user_id, CustomFields::MEMBER_LEAVE_DATE, MemberDates::add_days( $date, -1 ) );
    }

    /**
     * Último día de una fila que acaba antes de $date, sin quedar antes de su inicio.
     *
     * @param   string $start Inicio de la fila ('' si se desconoce).
     * @param   string $date  Primer día del cambio.
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function end_before( string $start, string $date ): string {
        $end = MemberDates::add_days( $date, -1 );

        return '' !== $start && $start > $end ? $start : $end;
    }

    /**
     * Comprueba la fecha elegida.
     *
     * @param   string $effective        Fecha (día 1) o '' si es inmediato.
     * @param   bool   $immediate        Inmediato.
     * @param   string $immediate_reason Motivo del inmediato.
     * @param   string $min              Primera fecha permitida.
     * @return 	\WP_Error|null
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function check_date( string $effective, bool $immediate, string $immediate_reason, string $min ): ?\WP_Error {
        if ( $immediate ) {
            return '' === trim( $immediate_reason ) ? new \WP_Error( 'sulayr_change_immediate', __( 'Un cambio al momento necesita el motivo.', SULAYR_TEXTDOMAIN ) ) : null;
        }

        if ( false === MemberDates::is_first_of_month( $effective ) ) {
            return new \WP_Error( 'sulayr_change_date', __( 'Los cambios se aplican el día 1 de un mes.', SULAYR_TEXTDOMAIN ) );
        }
        if ( $effective < $min ) {
            return new \WP_Error( 'sulayr_change_date', sprintf( __( 'La fecha no puede ser anterior al %s.', SULAYR_TEXTDOMAIN ), MemberDates::show( $min ) ) );
        }

        return null;
    }

    /**
     * True si el servicio solo lo asigna un gestor (S9).
     *
     * @param   int $service_id Servicio.
     * @return 	bool
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function is_manager_only( int $service_id ): bool {
        $service = ServiceCatalog::get( $service_id );

        return null !== $service && $service->manager_only;
    }

    /**
     * Servicios que tendrá el socio justo antes de $date: los del último cambio
     * de servicios programado hasta ese día o, si no hay, los abiertos.
     *
     * @param   int    $user_id Socio.
     * @param   string $date    Fecha efectiva Y-m-d.
     * @return 	array<int, array{service_id: int, option_key: string}>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function services_before( int $user_id, string $date ): array {
        $services = array_map( function ( $row ) {
            return [ 'service_id' => (int) $row->service_id, 'option_key' => (string) $row->option_key ];
        }, MemberServices::open_rows( $user_id ) );

        foreach ( self::scheduled_for_user( $user_id ) as $row ) {
            if ( self::TYPE_SERVICES === $row->type && (string) $row->effective_date <= $date ) {
                $services = (array) ( $row->fields['services'] ?? [] );
            }
        }

        return $services;
    }

    /**
     * Servicios «solo gestor» que se añaden y que se quitan entre dos listas.
     *
     * @param   array $before Servicios de antes.
     * @param   array $after  Servicios de después.
     * @return 	array{added: int[], removed: int[]}
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function manager_only_diff( array $before, array $after ): array {
        $ids = function ( array $list ): array {
            return array_values( array_unique( array_filter( array_map( function ( $item ) {
                return (int) $item['service_id'];
            }, $list ), function ( int $id ): bool {
                return self::is_manager_only( $id );
            } ) ) );
        };
        $old = $ids( $before );
        $new = $ids( $after );

        return [
            'added' => array_values( array_diff( $new, $old ) ),
            'removed' => array_values( array_diff( $old, $new ) ),
        ];
    }

    /**
     * Emails de S11 para un cambio del gestor que añade o quita servicios
     * «solo gestor»: al socio (y su tutor) y una copia al club.
     *
     * @param   object $row  Cambio con ->fields['manager_only'].
     * @param   string $when «assigned» al programarlo o «cancelled» al anularlo.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function notify_manager_only( object $row, string $when ): void {
        $diff = (array) ( $row->fields['manager_only'] ?? [] );
        if ( empty( $diff['added'] ) && empty( $diff['removed'] ) ) {
            return;
        }

        $user_id = (int) $row->user_id;
        $date = (string) $row->effective_date;
        $type = MemberTypes::for_month( $user_id, substr( $date, 0, 7 ) );
        $to = self::recipients( $user_id );
        $club = [ (string) MemberSettings::get( 'club_email' ) ];

        foreach ( [ 'added' => 'service_assigned', 'removed' => 'service_removed' ] as $kind => $key ) {
            foreach ( (array) ( $diff[ $kind ] ?? [] ) as $service_id ) {
                $service = ServiceCatalog::get( (int) $service_id );
                if ( null === $service ) {
                    continue;
                }
                $price = ServiceCatalog::price_for( $service, '' !== $type ? $type : ServiceCatalog::GENERAL, $date );
                $placeholders = [
                    'nombre' => (string) get_user_meta( $user_id, 'first_name', true ),
                    'nombre_completo' => self::name( $user_id ),
                    'servicio' => $service->title,
                    'precio' => null !== $price ? number_format_i18n( $price['amount'], 2 ) . ' €' : '—',
                    'fecha_efectiva' => MemberDates::show( $date ),
                    'cambio' => 'added' === $kind ? __( 'el alta', SULAYR_TEXTDOMAIN ) : __( 'la baja', SULAYR_TEXTDOMAIN ),
                ];
                $placeholders['otros_servicios_html'] = 'cancelled' === $when ? '' : self::combo_notice( $service, (array) ( $row->fields['services'] ?? [] ), $type, $date, 'added' === $kind );
                $mail = 'cancelled' === $when ? 'service_change_cancelled' : $key;
                MemberMailer::send( $mail, $to, $placeholders, true, $user_id );
                MemberMailer::send( $mail, $club, $placeholders, true, $user_id );
            }
        }
    }

    /**
     * Paragraphs about the services whose price changes because a service is
     * added or removed (spec 26), or ''.
     *
     * @param   Service $service  Service added or removed.
     * @param   array   $services Services the member will have.
     * @param   string  $type     Member type that month.
     * @param   string  $date     Effective date Y-m-d.
     * @param   bool    $added    Added or removed.
     * @return 	string HTML.
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function combo_notice( Service $service, array $services, string $type, string $date, bool $added ): string {
        $ids = array_map( 'intval', array_column( $services, 'service_id' ) );
        $html = '';
        foreach ( $ids as $id ) {
            $other = ServiceCatalog::get( $id );
            if ( null === $other || ! isset( ServiceCatalog::combo_amounts( $other, $date )[ $service->id ] ) ) {
                continue;
            }
            $price = ServiceCatalog::price_with( $other, '' !== $type ? $type : ServiceCatalog::GENERAL, $date, $ids );
            if ( null === $price ) {
                continue;
            }
            $text = sprintf( __( 'Además, tu servicio de %1$s pasa a costar %2$s € al mes.', SULAYR_TEXTDOMAIN ), $other->title, number_format_i18n( $price['amount'], 2 ) );
            $limit = $other->grants_swimming ? ReservationsSync::weekly_limit( $added ) : null;
            if ( null !== $limit ) {
                $text .= ' ' . sprintf( _n( 'Tu límite en la web de reservas será de %d sesión a la semana.', 'Tu límite en la web de reservas será de %d sesiones a la semana.', $limit, SULAYR_TEXTDOMAIN ), $limit );
            }
            $html .= '<p>' . esc_html( $text ) . '</p>';
        }

        return $html;
    }

    /**
     * Vuelve a comprobar una lista de servicios con el catálogo de hoy
     * (incompatibles, opciones) antes de aprobarla (S12).
     *
     * @param   array $services Servicios [ service_id, option_key ].
     * @return 	\WP_Error|null
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function check_services( array $services ): ?\WP_Error {
        $input = [ 'services' => [], 'options' => [] ];
        foreach ( $services as $item ) {
            $input['services'][] = (int) $item['service_id'];
            $input['options'][ (int) $item['service_id'] ] = (string) $item['option_key'];
        }
        $parsed = JoinForm::parse_services( $input, JoinForm::CONTEXT_ADMIN, ServiceCatalog::all() );

        return '' !== $parsed['error'] ? new \WP_Error( 'sulayr_change_services', $parsed['error'] ) : null;
    }

    /**
     * Destinatarios: el socio y, si tiene tutor, también el tutor (D6).
     *
     * @param   int $user_id Socio.
     * @return 	string[]
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function recipients( int $user_id ): array {
        $user = get_userdata( $user_id );

        return array_filter( [
            false !== $user ? $user->user_email : '',
            (string) get_user_meta( $user_id, CustomFields::MEMBER_GUARDIAN . '_email', true ),
        ] );
    }

    /**
     * Nombre completo.
     *
     * @param   int $user_id Socio.
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function name( int $user_id ): string {
        $user = get_userdata( $user_id );

        return HelperService::get_user_full_name( $user_id ) ?: ( false !== $user ? $user->display_name : '' );
    }

    /**
     * Inserta un cambio.
     *
     * @param   int    $user_id   Socio.
     * @param   string $type      Tipo.
     * @param   string $status    Estado.
     * @param   array  $data      Datos.
     * @param   string $effective Fecha efectiva.
     * @param   bool   $resolved  Decidido ya por quien lo crea.
     * @return 	int
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function insert( int $user_id, string $type, string $status, array $data, string $effective, bool $resolved = false ): int {
        global $wpdb;

        $now = current_time( 'mysql' );
        $wpdb->insert(
            self::table(),
            [
                'type' => $type,
                'user_id' => $user_id,
                'status' => $status,
                'data' => (string) wp_json_encode( $data ),
                'effective_date' => $effective,
                'resolved_by' => $resolved ? get_current_user_id() : 0,
                'resolved_at' => $resolved ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [ '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' ]
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * Actualiza columnas de un cambio.
     *
     * @param   int   $id     Cambio.
     * @param   array $values Columnas.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function update( int $id, array $values ): void {
        global $wpdb;

        $values['updated_at'] = current_time( 'mysql' );
        $wpdb->update( self::table(), $values, [ 'id' => $id ] );
    }

    /**
     * Consulta de cambios (sin altas).
     *
     * @param   string $where  Condición con marcadores.
     * @param   array  $args   Valores.
     * @param   string $order  Orden.
     * @return 	object[]
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function query( string $where, array $args, string $order = 'id DESC' ): array {
        global $wpdb;

        $table = self::table();
        $sql = "SELECT * FROM {$table} WHERE type IN (%s, %s, %s, %s) AND {$where} ORDER BY {$order}";
        $rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( [ self::TYPE_SERVICES, self::TYPE_MEMBER_TYPE, self::TYPE_LEAVE, self::TYPE_FREEZE ], $args ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $where y $order son literales de esta clase.

        return array_map( [ self::class, 'decode' ], $rows );
    }

    /**
     * Fila con ->fields.
     *
     * @param   object $row Fila.
     * @return 	object
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function decode( object $row ): object {
        $fields = json_decode( (string) $row->data, true );
        $row->fields = is_array( $fields ) ? $fields : [];

        return $row;
    }

    /**
     * Tabla.
     *
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function table(): string {
        return MembersSchema::table( MembersSchema::REQUESTS );
    }
}
