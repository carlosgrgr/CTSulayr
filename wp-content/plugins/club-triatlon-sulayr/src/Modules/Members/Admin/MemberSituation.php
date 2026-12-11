<?php
namespace ClubTriatlonSulayr\Modules\Members\Admin;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\ChangeComparison;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\MemberSummary;
use ClubTriatlonSulayr\Modules\Members\MemberTasks;
use ClubTriatlonSulayr\Modules\Members\Receipts\ReceiptRules;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;
use ClubTriatlonSulayr\Modules\Members\Receipts\WalletLedger;
use ClubTriatlonSulayr\Modules\Members\StatusPeriods;
use ClubTriatlonSulayr\Modules\Payments\CardPayments;
use ClubTriatlonSulayr\Modules\Payments\ChargeMethod;
use ClubTriatlonSulayr\Modules\Payments\PaymentCards;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Resumen de situación del socio en cuatro tarjetas (spec 23, H9): estado,
 * cuota, pagos y pendiente. Solo lee. Lo usan la ficha y la página de una
 * solicitud.
 */
class MemberSituation {

    /**
     * Tarjetas del socio.
     *
     * @param   int  $user_id Socio.
     * @param   bool $links   Enlaces a las secciones de la ficha (false si se pinta fuera de ella).
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function html( int $user_id, bool $links = true ): string {
        $today = current_time( 'Y-m-d' );
        $base = $links ? '' : MembersMenu::member_url( $user_id );
        $cards = [
            self::status_card( $user_id, $today ),
            self::fee_card( $user_id, $today ),
            self::payments_card( $user_id, $today ),
            self::pending_card( $user_id, $today ),
        ];

        $out = '<div class="sulayr-situation">';
        foreach ( $cards as $card ) {
            $out .= sprintf(
                '<section class="sulayr-situation-card"><h3>%1$s</h3>%2$s<p class="sulayr-situation-more"><a href="%3$s">%4$s</a></p></section>',
                esc_html( $card['title'] ),
                $card['body'],
                esc_url( $base . '#' . $card['anchor'] ),
                esc_html__( 'Ver detalle', SULAYR_TEXTDOMAIN )
            );
        }

        return $out . '</div>';
    }

    /**
     * Estado, desde cuándo y lo próximo.
     *
     * @return 	array{title: string, body: string, anchor: string}
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function status_card( int $user_id, string $today ): array {
        $status = (string) get_user_meta( $user_id, CustomFields::USER_PROFILE_ATHLETE_STATUS, true ) ?: CustomFields::STATUS_ACTIVE;
        $period = StatusPeriods::current( $user_id );
        $body = '<p>' . MembersMenu::status_badge( $status );
        if ( null !== $period && ! empty( $period->start_date ) ) {
            $body .= ' ' . esc_html( sprintf( __( 'desde el %s', SULAYR_TEXTDOMAIN ), MemberDates::show( (string) $period->start_date ) ) );
        }
        $body .= '</p>';

        $next = [];
        $scheduled = MemberChanges::scheduled_for_user( $user_id );
        if ( CustomFields::STATUS_FROZEN === $status && null !== $period && ! empty( $period->planned_end_date ) ) {
            $return = MemberDates::add_days( (string) $period->planned_end_date, 1 );
            // Como en el listado: si se da de baja antes o el mismo día, no vuelve.
            $leaves = array_filter( $scheduled, function ( $row ) use ( $return ) {
                return MemberChanges::TYPE_LEAVE === $row->type && (string) $row->effective_date <= $return;
            } );
            if ( empty( $leaves ) ) {
                $next[] = sprintf( __( 'Vuelve el %s', SULAYR_TEXTDOMAIN ), MemberDates::show( $return ) );
            }
        }
        foreach ( $scheduled as $row ) {
            $labels = [
                MemberChanges::TYPE_LEAVE => __( 'Baja programada el %s', SULAYR_TEXTDOMAIN ),
                MemberChanges::TYPE_FREEZE => __( 'Congelación programada el %s', SULAYR_TEXTDOMAIN ),
                MemberChanges::TYPE_SERVICES => __( 'Cambio de servicios el %s', SULAYR_TEXTDOMAIN ),
                MemberChanges::TYPE_MEMBER_TYPE => __( 'Cambio de tipo el %s', SULAYR_TEXTDOMAIN ),
            ];
            if ( isset( $labels[ $row->type ] ) ) {
                $next[] = sprintf( $labels[ $row->type ], MemberDates::show( (string) $row->effective_date ) );
            }
        }
        if ( ! empty( $next ) ) {
            $body .= '<p class="sulayr-situation-next">' . esc_html( implode( ' · ', array_unique( $next ) ) ) . '</p>';
        }

        return [ 'title' => __( 'Estado', SULAYR_TEXTDOMAIN ), 'body' => $body, 'anchor' => 'acciones' ];
    }

    /**
     * Tipo, servicios y total mensual de hoy; total previsto si hay un cambio programado.
     *
     * @return 	array{title: string, body: string, anchor: string}
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function fee_card( int $user_id, string $today ): array {
        $summary = MemberSummary::for_user( $user_id );
        $types = MemberSettings::member_types();
        $type = '' !== $summary['type'] ? $summary['type'] : 'general';
        $month = ChangeComparison::monthly( $user_id, ChangeComparison::items( $summary['items'] ), $type, substr( $today, 0, 7 ) );

        // Congelado o de baja: no hay recibo mientras dure (los servicios del congelado siguen abiertos para la vuelta).
        $status = (string) get_user_meta( $user_id, CustomFields::USER_PROFILE_ATHLETE_STATUS, true );
        $paying = false === in_array( $status, [ CustomFields::STATUS_FROZEN, CustomFields::STATUS_LEFT ], true );
        $body = sprintf( '<p class="sulayr-situation-figure">%s <span>%s</span></p>', esc_html( Receipts::money( $paying ? $month['total'] : 0.0 ) ), esc_html__( 'al mes', SULAYR_TEXTDOMAIN ) );
        $body .= '<p>' . esc_html( $types[ $summary['type'] ] ?? ( $summary['type'] ?: '—' ) ) . ( ! empty( $summary['services'] ) ? ' · ' . esc_html( implode( ', ', $summary['services'] ) ) : '' ) . '</p>';
        if ( CustomFields::STATUS_FROZEN === $status ) {
            $leaving = array_filter( MemberChanges::scheduled_for_user( $user_id ), function ( $row ) {
                return MemberChanges::TYPE_LEAVE === $row->type;
            } );
            $body .= '<p class="sulayr-situation-next">' . esc_html( empty( $leaving ) ? sprintf( __( 'Congelado: sin recibo. Al volver, %s al mes.', SULAYR_TEXTDOMAIN ), Receipts::money( $month['total'] ) ) : __( 'Congelado: sin recibo.', SULAYR_TEXTDOMAIN ) ) . '</p>';
        }

        foreach ( MemberChanges::scheduled_for_user( $user_id ) as $row ) {
            if ( in_array( $row->type, [ MemberChanges::TYPE_SERVICES, MemberChanges::TYPE_MEMBER_TYPE ], true ) ) {
                $date = (string) $row->effective_date;
                $projected = MemberSummary::projected( $user_id, $date );
                $next = ChangeComparison::monthly( $user_id, ChangeComparison::items( $projected['items'] ), '' !== $projected['type'] ? $projected['type'] : 'general', substr( $date, 0, 7 ) );
                $body .= '<p class="sulayr-situation-next">' . esc_html( sprintf( __( 'Desde el %1$s: %2$s', SULAYR_TEXTDOMAIN ), MemberDates::show( $date ), Receipts::money( $next['total'] ) ) ) . '</p>';
                break;
            }
        }

        return [ 'title' => __( 'Cuota', SULAYR_TEXTDOMAIN ), 'body' => $body, 'anchor' => 'acciones' ];
    }

    /**
     * Deuda, recibo del mes, medio de cobro, tarjeta y monedero.
     *
     * @return 	array{title: string, body: string, anchor: string}
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function payments_card( int $user_id, string $today ): array {
        $penalty_day = (int) MemberSettings::get( 'penalty_day' );
        $receipts = [];
        $open = 0;
        $current = null;
        foreach ( Receipts::for_user( $user_id ) as $receipt ) {
            $paid = Receipts::paid( (int) $receipt->id );
            $item = [ 'status' => (string) $receipt->status, 'period' => (string) $receipt->period, 'total' => (float) $receipt->total, 'paid' => $paid ];
            $receipts[] = $item;
            if ( ReceiptRules::outstanding( $item['status'], $item['total'], $paid ) > 0 ) {
                $open++;
            }
            if ( substr( $today, 0, 7 ) === (string) $receipt->period ) {
                $current = $receipt;
            }
        }
        $debt = ReceiptRules::debt( $receipts, $today, $penalty_day );

        if ( $debt['amount'] > 0 ) {
            $body = sprintf(
                '<p><span class="sulayr-flag sulayr-flag-%1$s">%2$s</span> %3$s</p>',
                $debt['unpaid'] ? 'danger' : 'warning',
                esc_html( sprintf( $debt['unpaid'] ? __( 'Impagado %s', SULAYR_TEXTDOMAIN ) : __( 'Pendiente %s', SULAYR_TEXTDOMAIN ), Receipts::money( $debt['amount'] ) ) ),
                esc_html( sprintf( _n( '%d recibo', '%d recibos', $open, SULAYR_TEXTDOMAIN ), $open ) )
            );
        } else {
            $body = '<p>' . esc_html__( 'No debe nada.', SULAYR_TEXTDOMAIN ) . '</p>';
        }

        $lines = [];
        $lines[] = null !== $current
            ? sprintf( __( 'Recibo de %1$s: %2$s', SULAYR_TEXTDOMAIN ), Receipts::month_label( (string) $current->period ), Receipts::status_label( Receipts::display_status( $current ) ) )
            : sprintf( __( 'Sin recibo de %s', SULAYR_TEXTDOMAIN ), Receipts::month_label( substr( $today, 0, 7 ) ) );
        $method = ChargeMethod::get( $user_id );
        $lines[] = sprintf( __( 'Cobro: %s', SULAYR_TEXTDOMAIN ), ChargeMethod::label( $method ) );
        $card = PaymentCards::active( $user_id );
        if ( null !== $card ) {
            $lines[] = sprintf( __( 'Tarjeta: %s', SULAYR_TEXTDOMAIN ), PaymentCards::describe( $card ) );
        }
        $lines[] = sprintf( __( 'Monedero: %s', SULAYR_TEXTDOMAIN ), Receipts::money( WalletLedger::balance( $user_id ) ) );
        $body .= '<p>' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</p>';

        // Aviso de tarjeta, como el del listado (G9).
        if ( CardPayments::is_enabled() && ChargeMethod::TPV === $method ) {
            $state = MemberListData::card_state( $card, $today );
            if ( null !== $state ) {
                $texts = [
                    'none' => __( 'Sin tarjeta', SULAYR_TEXTDOMAIN ),
                    'expired' => __( 'Tarjeta caducada', SULAYR_TEXTDOMAIN ),
                    'soon' => sprintf( __( 'Tarjeta caduca %s', SULAYR_TEXTDOMAIN ), $state['expiry'] ),
                ];
                $body .= '<p><span class="sulayr-flag sulayr-flag-' . ( 'soon' === $state['state'] ? 'warning' : 'danger' ) . '">' . esc_html( $texts[ $state['state'] ] ) . '</span></p>';
            }
        }

        return [ 'title' => __( 'Pagos', SULAYR_TEXTDOMAIN ), 'body' => $body, 'anchor' => 'recibos' ];
    }

    /**
     * Solicitud pendiente, pasos y correcciones.
     *
     * @return 	array{title: string, body: string, anchor: string}
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function pending_card( int $user_id, string $today ): array {
        $items = [];
        $pending = MemberChanges::pending_for_user( $user_id );
        if ( null !== $pending ) {
            $items[] = sprintf(
                '%1$s<br>%2$s <a class="button button-small button-primary sulayr-cta" href="%3$s">%4$s</a>',
                esc_html( sprintf( __( 'Solicitud: %s', SULAYR_TEXTDOMAIN ), MemberChanges::type_label( (string) $pending->type ) ) ),
                MembersMenu::deadline_html( (string) $pending->effective_date ),
                esc_url( RequestsPage::change_url( (int) $pending->id ) ),
                esc_html__( 'Revisar', SULAYR_TEXTDOMAIN )
            );
        }
        $tasks = count( array_filter( MemberTasks::for_user( $user_id ), function ( $task ) {
            return empty( $task->done_at );
        } ) );
        if ( $tasks > 0 ) {
            $items[] = esc_html( sprintf( _n( '%d paso sin hacer', '%d pasos sin hacer', $tasks, SULAYR_TEXTDOMAIN ), $tasks ) );
        }
        $corrections = Receipts::pending_corrections( $user_id );
        if ( ! empty( $corrections ) ) {
            $total = array_sum( array_map( function ( $line ) {
                return (float) $line->amount;
            }, $corrections ) );
            $items[] = esc_html( sprintf( __( 'Corrección para el próximo recibo: %s', SULAYR_TEXTDOMAIN ), Receipts::money( $total ) ) );
        }

        $body = empty( $items ) ? '<p>' . esc_html__( 'Nada pendiente.', SULAYR_TEXTDOMAIN ) . '</p>' : '<ul><li>' . implode( '</li><li>', $items ) . '</li></ul>';

        return [ 'title' => __( 'Pendiente', SULAYR_TEXTDOMAIN ), 'body' => $body, 'anchor' => $tasks > 0 && null === $pending ? 'pasos' : 'acciones' ];
    }
}
