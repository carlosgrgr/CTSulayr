<?php
namespace ClubTriatlonSulayr\Modules\Members;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Catalog\Service;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Services\HelperService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Socios de un servicio (spec 21, S13 y S14): el listado «Por servicio»,
 * su CSV y quién sigue en un servicio que solo asigna un gestor.
 */
class ServiceRoster {

    /** Días antes del fin de temporada desde los que sale el aviso (S14). */
    public const SEASON_NOTICE_DAYS = 15;

    /** Días después del fin de temporada hasta los que sigue el aviso. */
    public const SEASON_NOTICE_DAYS_AFTER = 30;

    /**
     * Socios activos o congelados con el servicio, hoy o el día 1 del mes
     * siguiente (con los cambios programados, como en 20.9).
     *
     * @param   Service $service Servicio.
     * @param   bool    $next    Mes siguiente.
     * @return 	array<int, array{number: string, name: string, email: string, phone: string, option: string, status: string}>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function members( Service $service, bool $next = false ): array {
        $date = $next ? MemberDates::first_of_month_after( current_time( 'Y-m-d' ) ) : current_time( 'Y-m-d' );

        $out = [];
        foreach ( get_users( [ 'role' => 'athlete', 'number' => -1 ] ) as $user ) {
            $summary = $next ? MemberSummary::projected( $user->ID, $date ) : MemberSummary::for_user( $user->ID, $date );
            if ( $next ) {
                $status = (string) $summary['status'];
            } else {
                $period = StatusPeriods::on( $user->ID, $date );
                $status = null !== $period ? (string) $period->status : '';
            }
            if ( false === in_array( $status, [ CustomFields::STATUS_ACTIVE, CustomFields::STATUS_FROZEN ], true ) ) {
                continue;
            }

            foreach ( (array) ( $summary['items'] ?? [] ) as $item ) {
                if ( (int) $item['service_id'] !== $service->id ) {
                    continue;
                }
                $option = (string) $item['option_key'];
                $out[ $user->ID ] = [
                    'number' => (string) get_user_meta( $user->ID, CustomFields::MEMBER_NUMBER, true ),
                    'name' => HelperService::get_user_full_name( $user->ID ) ?: $user->display_name,
                    'email' => $user->user_email,
                    'phone' => (string) get_user_meta( $user->ID, CustomFields::USER_PROFILE_PHONE, true ),
                    'option' => '' !== $option ? $service->option_label( $option ) : '',
                    'status' => StatusPeriods::label( $status ),
                ];
                break;
            }
        }

        uasort( $out, function ( $a, $b ) {
            return strcasecmp( remove_accents( $a['name'] ), remove_accents( $b['name'] ) );
        } );

        return $out;
    }

    /**
     * Texto para copiar: una línea por socio.
     *
     * @param   Service $service Servicio.
     * @param   array   $members Resultado de members().
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function text( Service $service, array $members ): string {
        $lines = [ sprintf( '%s (%d)', $service->title, count( $members ) ) ];
        $i = 0;
        foreach ( $members as $member ) {
            $i++;
            $lines[] = sprintf( '%d. %s%s', $i, $member['name'], '' !== $member['option'] ? ' (' . $member['option'] . ')' : '' );
        }

        return implode( "\n", $lines );
    }

    /**
     * Envía el CSV y termina.
     *
     * @param   Service $service Servicio.
     * @param   bool    $next    Mes siguiente.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function stream_csv( Service $service, bool $next ): void {
        $members = self::members( $service, $next );
        $month = $next ? substr( MemberDates::first_of_month_after( current_time( 'Y-m-d' ) ), 0, 7 ) : current_time( 'Y-m' );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $service->slug . '-' . $month ) . '.csv"' );

        $out = fopen( 'php://output', 'w' );
        fwrite( $out, "\xEF\xBB\xBF" );
        fputcsv( $out, [ __( 'Nº socio', SULAYR_TEXTDOMAIN ), __( 'Nombre', SULAYR_TEXTDOMAIN ), __( 'Email', SULAYR_TEXTDOMAIN ), __( 'Teléfono', SULAYR_TEXTDOMAIN ), __( 'Opción', SULAYR_TEXTDOMAIN ), __( 'Estado', SULAYR_TEXTDOMAIN ) ], ';', '"', '\\' );
        foreach ( $members as $member ) {
            fputcsv( $out, [ $member['number'], $member['name'], $member['email'], $member['phone'], $member['option'], $member['status'] ], ';', '"', '\\' );
        }
        fclose( $out );
        exit;
    }

    /**
     * Servicios del catálogo que solo asigna un gestor.
     *
     * @return 	Service[]
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function manager_only_services(): array {
        return array_values( array_filter( ServiceCatalog::all(), function ( Service $service ) {
            return $service->manager_only;
        } ) );
    }

    /**
     * Fin de temporada cuyo aviso toca hoy (Y-m-d): desde 15 días antes hasta
     * 30 días después. '' si no hay fecha configurada o no toca.
     *
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function season_end(): string {
        $setting = (string) MemberSettings::get( 'season_end' );
        if ( 1 !== preg_match( '/^\d{4}-(\d{2})-(\d{2})$/', $setting, $m ) ) {
            return '';
        }

        $today = current_time( 'Y-m-d' );
        $year = (int) substr( $today, 0, 4 );
        foreach ( [ $year - 1, $year, $year + 1 ] as $candidate ) {
            $end = self::date_in_year( $candidate, (int) $m[1], (int) $m[2] );
            if ( MemberDates::add_days( $end, -self::SEASON_NOTICE_DAYS ) <= $today && $today <= MemberDates::add_days( $end, self::SEASON_NOTICE_DAYS_AFTER ) ) {
                return $end;
            }
        }

        return '';
    }

    /**
     * Aviso de fin de temporada para un gestor: [ end, members ] o null si no
     * toca (sin fecha, descartado para esa temporada o sin nadie).
     *
     * @param   int $user_id Gestor.
     * @return 	array{end: string, members: array<string, string[]>}|null Servicio => nombres.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function season_notice( int $user_id ): ?array {
        $end = self::season_end();
        if ( '' === $end || (string) get_user_meta( $user_id, 'sulayr_season_notice_dismissed', true ) === $end ) {
            return null;
        }

        $members = [];
        foreach ( self::manager_only_services() as $service ) {
            $names = array_column( self::members( $service ), 'name' );
            if ( ! empty( $names ) ) {
                $members[ $service->title ] = $names;
            }
        }

        return empty( $members ) ? null : [ 'end' => $end, 'members' => $members ];
    }

    /**
     * Descarta el aviso de la temporada actual para un gestor.
     *
     * @param   int $user_id Gestor.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function dismiss_season_notice( int $user_id ): void {
        $end = self::season_end();
        if ( '' !== $end ) {
            update_user_meta( $user_id, 'sulayr_season_notice_dismissed', $end );
        }
    }

    /**
     * Fecha de un día y mes en un año (el 29 de febrero pasa al 28 si no es bisiesto).
     *
     * @param   int $year  Año.
     * @param   int $month Mes.
     * @param   int $day   Día.
     * @return 	string Y-m-d.
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function date_in_year( int $year, int $month, int $day ): string {
        $day = min( $day, (int) ( new \DateTimeImmutable( sprintf( '%04d-%02d-01', $year, $month ) ) )->format( 't' ) );

        return sprintf( '%04d-%02d-%02d', $year, $month, $day );
    }
}
