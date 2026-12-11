<?php
namespace ClubTriatlonSulayr\Modules\Members\Admin;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Join\JoinRequests;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MembersDailyTask;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\MemberRoles;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\MemberTasks;
use ClubTriatlonSulayr\Modules\Members\Receipts\Outstanding;
use ClubTriatlonSulayr\Modules\Payments\CardPayments;
use ClubTriatlonSulayr\Modules\Payments\ChargeMethod;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * «Inicio» de Socios (spec 24, I6): lo que hay que mirar hoy en una pantalla,
 * con cada contador enlazado a su sitio, y la tarea diaria con «Ejecutar ahora».
 *
 * Solo lee: los números salen de las mismas consultas que el listado y
 * «Pendiente de cobro», así que siempre cuadran con ellos.
 */
class HomePage {

    public const SLUG = 'sulayr-socios-inicio';

    /** Días para avisar de solicitudes que vencen pronto. */
    private const DUE_DAYS = 7;

    /**
     * URL de Inicio.
     *
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function url(): string {
        return add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) );
    }

    /**
     * Página.
     *
     * @param   string $run_action Acción de admin-post de «Ejecutar ahora».
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function render( string $run_action ): void {
        if ( false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', SULAYR_TEXTDOMAIN ) );
        }

        $today = current_time( 'Y-m-d' );
        $cards = self::cards( $today );

        echo '<div class="wrap sulayr-members sulayr-brand">';
        RequestsPage::print_notice();
        printf( '<p class="sulayr-eyebrow">%s</p><h1>%s</h1>', esc_html( (string) MemberSettings::get( 'club_name' ) ), esc_html__( 'Inicio', SULAYR_TEXTDOMAIN ) );
        echo '<div class="sulayr-home-grid">';
        foreach ( $cards as $card ) {
            printf(
                '<a class="sulayr-home-card%1$s" href="%2$s"><span class="sulayr-home-number">%3$s</span><span class="sulayr-home-label">%4$s</span>%5$s</a>',
                $card['alert'] ? ' is-alert' : '',
                esc_url( $card['url'] ),
                esc_html( $card['number'] ),
                esc_html( $card['label'] ),
                '' !== $card['extra'] ? '<span class="sulayr-home-extra">' . esc_html( $card['extra'] ) . '</span>' : ''
            );
        }
        echo '</div>';

        $last = get_option( MembersDailyTask::LAST_RUN_OPTION );
        printf(
            '<form method="post" action="%1$s" class="sulayr-daily"><p class="description">%2$s %3$s <input type="hidden" name="action" value="%4$s">%5$s<button type="submit" class="button button-small">%6$s</button></p></form>',
            esc_url( admin_url( 'admin-post.php' ) ),
            esc_html__( 'Tarea diaria (cambios, congelaciones, bajas y altas del día; retribución de la junta, recibos del mes y cobro con tarjeta):', SULAYR_TEXTDOMAIN ),
            esc_html( is_array( $last ) ? sprintf( __( 'última ejecución el %s.', SULAYR_TEXTDOMAIN ), date_i18n( 'd/m/Y H:i', strtotime( (string) $last['at'] ) ) ) : __( 'aún no se ha ejecutado.', SULAYR_TEXTDOMAIN ) ),
            esc_attr( $run_action ),
            wp_nonce_field( $run_action, '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML de WordPress.
            esc_html__( 'Ejecutar ahora', SULAYR_TEXTDOMAIN )
        );
        echo '</div>';
    }

    /**
     * Contadores de Inicio. Público para las pruebas.
     *
     * @param   string $today Hoy, Y-m-d.
     * @return 	array<string, array{number: string, label: string, extra: string, url: string, alert: bool}>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function cards( string $today ): array {
        $rows = MemberListData::rows( $today );
        $list = add_query_arg( 'page', MembersMenu::SLUG, admin_url( 'admin.php' ) );
        $card = function ( $number, string $label, string $url, bool $alert = false, string $extra = '' ): array {
            return [ 'number' => (string) $number, 'label' => $label, 'extra' => $extra, 'url' => $url, 'alert' => $alert ];
        };
        $cards = [];

        // Solicitudes: altas y cambios o bajas; las que vencen en 7 días.
        $due_limit = ( new \DateTimeImmutable( $today ) )->modify( '+' . self::DUE_DAYS . ' days' )->format( 'Y-m-d' );
        $due = 0;
        foreach ( $rows as $row ) {
            if ( null !== $row['pending'] && $row['pending']['deadline']['date'] <= $due_limit ) {
                $due++;
            }
        }
        $requests = JoinRequests::count_pending() + count( MemberChanges::pending() );
        $cards['requests'] = $card( $requests, __( 'Solicitudes por resolver', SULAYR_TEXTDOMAIN ), RequestsPage::url(), $due > 0, $due > 0 ? sprintf( _n( '%d vence en 7 días o menos', '%d vencen en 7 días o menos', $due, SULAYR_TEXTDOMAIN ), $due ) : '' );

        $tasks = count( MemberTasks::pending( '', '' ) );
        $cards['tasks'] = $card( $tasks, __( 'Pasos pendientes', SULAYR_TEXTDOMAIN ), add_query_arg( 'page', ListsPage::TASKS_SLUG, admin_url( 'admin.php' ) ) );

        // Dinero: impagados (pasado el día de recargo) y todo lo pendiente.
        $unpaid = 0;
        $unpaid_amount = 0.0;
        $pending_amount = 0.0;
        $failed = 0;
        foreach ( Outstanding::rows( $today ) as $row ) {
            $pending_amount += (float) $row['amount'];
            if ( $row['unpaid'] ) {
                $unpaid++;
                $unpaid_amount += (float) $row['amount'];
            }
            if ( null !== $row['failed'] ) {
                $failed++;
            }
        }
        $cards['unpaid'] = $card( $unpaid, __( 'Socios con impagados', SULAYR_TEXTDOMAIN ), ReceiptsPage::outstanding_url( [ 'impagados' => 1 ] ), $unpaid > 0, self::money( $unpaid_amount ) );
        $cards['outstanding'] = $card( self::money( $pending_amount ), __( 'Pendiente de cobro', SULAYR_TEXTDOMAIN ), ReceiptsPage::outstanding_url() );
        if ( CardPayments::is_enabled() ) {
            $cards['failed'] = $card( $failed, __( 'Cobros con tarjeta fallidos', SULAYR_TEXTDOMAIN ), ReceiptsPage::outstanding_url(), $failed > 0 );
        }

        // Lo que pasa el próximo día 1.
        $first = MemberDates::first_of_month_after( $today );
        $by_type = [ MemberChanges::TYPE_SERVICES => [], MemberChanges::TYPE_MEMBER_TYPE => [], MemberChanges::TYPE_LEAVE => [], MemberChanges::TYPE_FREEZE => [] ];
        foreach ( MemberChanges::scheduled_on( $first ) as $change ) {
            $by_type[ $change->type ][ (int) $change->user_id ] = true;
        }
        $changes = count( $by_type[ MemberChanges::TYPE_SERVICES ] + $by_type[ MemberChanges::TYPE_MEMBER_TYPE ] );
        $returns = count( array_filter( $rows, function ( $row ) use ( $first ) {
            return $row['returns'] === $first;
        } ) );
        $cards['next'] = $card(
            $changes + count( $by_type[ MemberChanges::TYPE_LEAVE ] ) + count( $by_type[ MemberChanges::TYPE_FREEZE ] ) + $returns,
            sprintf( __( 'Novedades el %s', SULAYR_TEXTDOMAIN ), MemberDates::show( $first ) ),
            add_query_arg( [ 'situacion' => [ 'cambio' ], 'estado' => [ 'todos' ] ], $list ),
            false,
            sprintf( __( '%1$d cambios · %2$d bajas · %3$d congelaciones · %4$d vueltas', SULAYR_TEXTDOMAIN ), $changes, count( $by_type[ MemberChanges::TYPE_LEAVE ] ), count( $by_type[ MemberChanges::TYPE_FREEZE ] ), $returns )
        );

        $future = count( array_filter( $rows, function ( $row ) {
            return CustomFields::STATUS_PENDING === $row['status'];
        } ) );
        $cards['future'] = $card( $future, __( 'Altas con fecha futura', SULAYR_TEXTDOMAIN ), add_query_arg( 'estado', [ CustomFields::STATUS_PENDING ], $list ) );

        if ( CardPayments::is_enabled() ) {
            $month = substr( $today, 0, 7 );
            $expiring = 0;
            foreach ( $rows as $row ) {
                if ( null !== $row['card'] && 'none' !== $row['card']['state'] && self::expiry_month( (string) $row['card']['expiry'] ) <= $month ) {
                    $expiring++;
                }
            }
            $cards['cards'] = $card( $expiring, __( 'Tarjetas caducadas o que caducan este mes', SULAYR_TEXTDOMAIN ), add_query_arg( 'cobro', ChargeMethod::TPV, $list ), $expiring > 0 );
        }

        return $cards;
    }

    /**
     * «MM/AA» de la tarjeta a «AAAA-MM».
     *
     * @param   string $shown Caducidad como se muestra.
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function expiry_month( string $shown ): string {
        return 1 === preg_match( '/^(\d{2})\/(\d{2})$/', $shown, $m ) ? '20' . $m[2] . '-' . $m[1] : '9999-12';
    }

    /**
     * Importe con dos decimales y euro.
     *
     * @param   float $amount Importe.
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function money( float $amount ): string {
        return number_format_i18n( $amount, 2 ) . ' €';
    }
}
