<?php
namespace ClubTriatlonSulayr\Modules\Members;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Join\ReservationsSync;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Escribe, a partir del historial, las dos metas que lee reservas (D38):
 * sulayr_user_athlete_status y sulayr_user_swimming.
 *
 * - Estado: el del periodo que cubre hoy. Si no hay ninguno pero sí uno
 *   futuro (alta con fecha posterior), «pendiente».
 * - Natación: «1» solo si está activo hoy y tiene vigente algún servicio
 *   que da acceso a reservas.
 * - Reduced rate (spec 26): «1» if that service has a combined price in force
 *   with another service the member has today (swimming with Competición).
 *
 * Si cambia algo, lanza la sincronización de reservas.
 */
class ReservationsAccess {

    /**
     * Aplica el historial de hoy a las metas.
     *
     * @param   int  $user_id Socio.
     * @param   bool $sync    Lanzar la sincronización si cambia algo.
     * @return 	bool True si cambió alguna meta.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function apply( int $user_id, bool $sync = true ): bool {
        $today = current_time( 'Y-m-d' );

        $period = StatusPeriods::on( $user_id, $today );
        if ( null !== $period ) {
            $status = (string) $period->status;
        } elseif ( StatusPeriods::has_future( $user_id, $today ) ) {
            $status = CustomFields::STATUS_PENDING;
        } else {
            return false;
        }

        $swimming = '0';
        $reduced = '0';
        if ( CustomFields::STATUS_ACTIVE === $status ) {
            $active = MemberServices::active_on( $user_id, $today );
            $ids = array_flip( array_map( 'intval', array_column( $active, 'service_id' ) ) );
            foreach ( $active as $row ) {
                $service = ServiceCatalog::get( (int) $row->service_id );
                if ( null !== $service && $service->grants_swimming ) {
                    $swimming = '1';
                    if ( ! empty( array_intersect_key( ServiceCatalog::combo_amounts( $service, $today ), $ids ) ) ) {
                        $reduced = '1';
                    }
                }
            }
        }

        $changed = false;
        foreach ( [ CustomFields::USER_PROFILE_ATHLETE_STATUS => $status, CustomFields::USER_PROFILE_SWIMMING => $swimming, CustomFields::USER_SWIMMING_REDUCED => $reduced ] as $key => $value ) {
            $stored = (string) get_user_meta( $user_id, $key, true );
            // Members from before the reduced rate have no meta: that means «0».
            if ( CustomFields::USER_SWIMMING_REDUCED === $key && '' === $stored ) {
                $stored = '0';
            }
            if ( $stored !== $value ) {
                update_user_meta( $user_id, $key, $value );
                $changed = true;
            }
        }

        if ( $changed && $sync ) {
            ReservationsSync::sync( $user_id );
        }

        return $changed;
    }

    /**
     * Applies the reduced rate to the members it can affect: those who have a
     * service named in a combined swimming price and those already on it. Runs
     * when a service is saved and daily, for prices that start on a later date.
     *
     * @return 	int Members changed.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function refresh_reduced(): int {
        global $wpdb;

        $today = current_time( 'Y-m-d' );
        $with = [];
        foreach ( ServiceCatalog::all() as $service ) {
            if ( $service->grants_swimming ) {
                $with += ServiceCatalog::combo_amounts( $service, $today );
            }
        }

        $users = get_users( [ 'meta_key' => CustomFields::USER_SWIMMING_REDUCED, 'meta_value' => '1', 'fields' => 'ID', 'number' => -1 ] );
        if ( ! empty( $with ) ) {
            $table = MembersSchema::table( MembersSchema::SERVICES );
            $ids = implode( ',', array_map( 'intval', array_keys( $with ) ) );
            $users = array_merge( $users, $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$table} WHERE service_id IN ({$ids}) AND start_date <= %s AND ( end_date IS NULL OR end_date >= %s )", $today, $today ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integers and a fixed table name.
        }

        $changed = 0;
        foreach ( array_unique( array_map( 'intval', $users ) ) as $user_id ) {
            if ( self::apply( $user_id ) ) {
                $changed++;
            }
        }

        return $changed;
    }
}
