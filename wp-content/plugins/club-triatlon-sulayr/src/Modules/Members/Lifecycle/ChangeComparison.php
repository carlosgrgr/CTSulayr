<?php
namespace ClubTriatlonSulayr\Modules\Members\Lifecycle;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Modules\Members\Join\MemberMailer;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\MemberServices;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\MemberSummary;
use ClubTriatlonSulayr\Modules\Members\Receipts\FeeCalculator;
use ClubTriatlonSulayr\Modules\Members\Receipts\ReceiptCalculator;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;
use ClubTriatlonSulayr\Modules\Payments\PaymentCards;
use ClubTriatlonSulayr\Modules\Members\Subsidies;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Comparativa «Ahora / Después» de un cambio de servicios, de tipo o de una
 * baja, con la cuota mensual y sus consecuencias (spec 23, H4 a H8).
 *
 * Solo lee. Los importes salen de FeeCalculator, como los recibos (H2).
 */
class ChangeComparison {

    public const MARK_ADD = 'add';
    public const MARK_REMOVE = 'remove';
    public const MARK_OPTION = 'option';
    public const MARK_SAME = 'same';

    /**
     * Comparativa de una solicitud o cambio guardado.
     *
     * @param   object $row       Fila de MemberChanges (decodificada).
     * @param   string $effective Fecha efectiva ('' = la que se aplicaría hoy).
     * @param   bool   $immediate Al momento.
     * @return 	array
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function for_change( object $row, string $effective = '', bool $immediate = false ): array {
        if ( '' === $effective ) {
            $effective = MemberChanges::STATUS_PENDING === $row->status ? MemberChanges::min_date_for( $row ) : (string) $row->effective_date;
        }
        $origin = MemberChanges::BY_MEMBER === ( $row->fields['origin'] ?? '' ) ? MemberChanges::BY_MEMBER : MemberChanges::BY_MANAGER;

        return self::build( (int) $row->user_id, (string) $row->type, (array) $row->fields, $effective, $immediate, $origin );
    }

    /**
     * Comparativa de un cambio.
     *
     * @param   int    $user_id   Socio.
     * @param   string $kind      MemberChanges::TYPE_SERVICES, TYPE_MEMBER_TYPE o TYPE_LEAVE.
     * @param   array  $fields    services (lista de service_id y option_key) o member_type.
     * @param   string $effective Fecha efectiva Y-m-d (día 1).
     * @param   bool   $immediate Al momento (hoy).
     * @param   string $origin    MemberChanges::BY_MEMBER o BY_MANAGER.
     * @return 	array
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function build( int $user_id, string $kind, array $fields, string $effective, bool $immediate = false, string $origin = MemberChanges::BY_MANAGER ): array {
        $today = current_time( 'Y-m-d' );
        $now_period = substr( $today, 0, 7 );
        $date = $immediate ? $today : $effective;
        $after_period = $immediate ? MemberDates::first_of_month_after( $today ) : $effective;
        $after_period = substr( $after_period, 0, 7 );

        // Ahora: hoy.
        $now = MemberSummary::for_user( $user_id );
        $now_type = '' !== $now['type'] ? $now['type'] : ServiceCatalog::GENERAL;
        $now_items = self::items( $now['items'] );

        // Después: lo previsto ese día más el cambio.
        $projected = MemberSummary::projected( $user_id, $date );
        $after_type = '' !== $projected['type'] ? $projected['type'] : ServiceCatalog::GENERAL;
        $after_items = self::items( $projected['items'] );
        $leave = MemberChanges::TYPE_LEAVE === $kind;
        if ( MemberChanges::TYPE_SERVICES === $kind ) {
            $after_items = self::apply_services( $after_items, self::items( (array) ( $fields['services'] ?? [] ) ), MemberChanges::BY_MEMBER === $origin );
        } elseif ( MemberChanges::TYPE_MEMBER_TYPE === $kind ) {
            $after_type = (string) ( $fields['member_type'] ?? $after_type );
        } elseif ( $leave ) {
            $after_items = [];
        }

        $now_month = self::monthly( $user_id, $now_items, $now_type, $now_period );
        $after_month = $leave ? [ 'total' => 0.0, 'services' => [], 'bonus' => [], 'subsidies' => [] ] : self::monthly( $user_id, $after_items, $after_type, $after_period );

        // Filas: servicios que tiene o tendrá, en el orden del catálogo.
        $rows = [];
        foreach ( ServiceCatalog::all() as $service ) {
            $id = $service->id;
            $before = $now_items[ $id ] ?? null;
            $after = $after_items[ $id ] ?? null;
            if ( null === $before && null === $after ) {
                continue;
            }
            if ( null === $before ) {
                $mark = self::MARK_ADD;
            } elseif ( null === $after ) {
                $mark = self::MARK_REMOVE;
            } elseif ( $before !== $after ) {
                $mark = self::MARK_OPTION;
            } else {
                $mark = self::MARK_SAME;
            }
            $rows[] = [
                'service_id' => $id,
                'title' => $service->title,
                'before_label' => null !== $before ? MemberServices::label( $id, $before ) : '',
                'after_label' => null !== $after ? MemberServices::label( $id, $after ) : '',
                'before_option' => null !== $before && '' !== $before ? $service->option_label( $before ) : '',
                'after_option' => null !== $after && '' !== $after ? $service->option_label( $after ) : '',
                'before' => null !== $before ? ( $now_month['services'][ $id ] ?? null ) : null,
                'after' => null !== $after ? ( $after_month['services'][ $id ] ?? null ) : null,
                'before_bonus' => $now_month['bonus'][ $id ] ?? 0.0,
                'after_bonus' => $after_month['bonus'][ $id ] ?? 0.0,
                'mark' => $mark,
            ];
        }

        $data = [
            'user_id' => $user_id,
            'kind' => $kind,
            'effective' => $date,
            'immediate' => $immediate,
            'after_label' => $immediate ? __( 'Desde hoy', SULAYR_TEXTDOMAIN ) : sprintf( __( 'Desde el %s', SULAYR_TEXTDOMAIN ), MemberDates::show( $effective ) ),
            'now_type' => $now_type,
            'after_type' => $after_type,
            'rows' => $rows,
            'now_subsidies' => $now_month['subsidies'],
            'after_subsidies' => $after_month['subsidies'],
            'now_total' => $now_month['total'],
            'after_total' => $after_month['total'],
            'diff' => round( $after_month['total'] - $now_month['total'], 2 ),
            'leave' => $leave,
            'notes' => [],
            'consequences' => [],
        ];

        // Cambios ya programados que entran antes (H5) y estado previsto.
        if ( ! empty( $projected['changes'] ) ) {
            $data['notes'][] = sprintf( __( 'Incluye cambios ya programados: %s.', SULAYR_TEXTDOMAIN ), implode( '; ', $projected['changes'] ) );
        }
        if ( ! $leave && CustomFields::STATUS_FROZEN === $projected['status'] ) {
            $data['notes'][] = sprintf( __( 'En esa fecha estará congelado: no tendrá recibo hasta que vuelva.', SULAYR_TEXTDOMAIN ) );
        }
        $data['notes'] = array_merge( $data['notes'], self::subsidy_notes( $user_id, $today, $after_period ) );
        $data['consequences'] = self::consequences( $user_id, $kind, $fields, $now_items, $after_items, $date, $immediate, $origin );
        $data['immediate_receipt'] = $immediate ? self::immediate_receipt( $user_id, $kind, $fields, $origin ) : '';
        if ( '' !== $data['immediate_receipt'] ) {
            $data['consequences'][] = $data['immediate_receipt'];
        }

        return $data;
    }

    /**
     * Resumen en una línea (H8): «Añade Natación · quita Entrenamiento (Sprint) · +14,00 €/mes».
     *
     * @param   array $data Resultado de build().
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function summary( array $data ): string {
        if ( $data['leave'] ) {
            return sprintf( __( 'Baja desde el %s', SULAYR_TEXTDOMAIN ), MemberDates::show( (string) $data['effective'] ) );
        }

        $parts = [];
        $types = MemberSettings::member_types();
        if ( $data['now_type'] !== $data['after_type'] ) {
            $parts[] = sprintf( __( 'Tipo: %1$s → %2$s', SULAYR_TEXTDOMAIN ), $types[ $data['now_type'] ] ?? $data['now_type'], $types[ $data['after_type'] ] ?? $data['after_type'] );
        }
        $add = [];
        $remove = [];
        foreach ( $data['rows'] as $row ) {
            if ( self::MARK_ADD === $row['mark'] ) {
                $add[] = $row['after_label'];
            } elseif ( self::MARK_REMOVE === $row['mark'] ) {
                $remove[] = $row['before_label'];
            } elseif ( self::MARK_OPTION === $row['mark'] ) {
                $parts[] = sprintf( '%1$s: %2$s → %3$s', $row['title'], $row['before_option'] ?: '—', $row['after_option'] ?: '—' );
            }
        }
        if ( ! empty( $add ) ) {
            array_unshift( $parts, sprintf( __( 'Añade %s', SULAYR_TEXTDOMAIN ), implode( ', ', $add ) ) );
        }
        if ( ! empty( $remove ) ) {
            $parts[] = sprintf( __( 'quita %s', SULAYR_TEXTDOMAIN ), implode( ', ', $remove ) );
        }
        if ( empty( $parts ) ) {
            $parts[] = __( 'Sin cambios en los servicios', SULAYR_TEXTDOMAIN );
        }
        $parts[] = self::signed( (float) $data['diff'] ) . __( '/mes', SULAYR_TEXTDOMAIN );

        return implode( ' · ', $parts );
    }

    /**
     * {servicios} y {cuota} del email de resultado de una solicitud aprobada
     * (H17): los servicios con los que queda y su cuota desde la fecha efectiva.
     *
     * @param   object $row Solicitud aprobada.
     * @return 	array{servicios: string, cuota: string}
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function result_placeholders( object $row ): array {
        $data = self::for_change( $row, (string) $row->effective_date, ! empty( $row->fields['immediate'] ) );
        $labels = [];
        foreach ( $data['rows'] as $item ) {
            if ( '' !== $item['after_label'] ) {
                $labels[] = $item['after_label'];
            }
        }

        return [
            'servicios' => ! empty( $labels ) ? implode( ', ', $labels ) : '—',
            'cuota' => $data['leave'] ? '—' : Receipts::money( (float) $data['after_total'] ),
        ];
    }

    /**
     * {servicios} y {cuota} de hoy, para el email de una solicitud rechazada:
     * el socio sigue igual (H17).
     *
     * @param   int $user_id Socio.
     * @return 	array{servicios: string, cuota: string}
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function current_placeholders( int $user_id ): array {
        $summary = MemberSummary::for_user( $user_id );
        $month = self::monthly( $user_id, self::items( $summary['items'] ), '' !== $summary['type'] ? $summary['type'] : ServiceCatalog::GENERAL, current_time( 'Y-m' ) );

        return [
            'servicios' => ! empty( $summary['services'] ) ? implode( ', ', $summary['services'] ) : '—',
            'cuota' => Receipts::money( $month['total'] ),
        ];
    }

    /** Meses por delante con vista previa en el formulario del gestor (H23). */
    public const PREVIEW_MONTHS = 12;

    /**
     * Datos de la vista previa del formulario «Cambiar servicios o tipo»
     * (H23): importes por servicio, tipo y mes ya calculados aquí, para que
     * el JavaScript solo sume. Incluye las subvenciones de cada mes y las
     * marcas del catálogo para las consecuencias.
     *
     * @param   int $user_id Socio.
     * @return 	array
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function preview_data( int $user_id ): array {
        $today = current_time( 'Y-m-d' );
        $period = substr( $today, 0, 7 );
        $summary = MemberSummary::for_user( $user_id );
        $now_type = '' !== $summary['type'] ? $summary['type'] : ServiceCatalog::GENERAL;
        $now_items = self::items( $summary['items'] );
        $now = self::monthly( $user_id, $now_items, $now_type, $period );

        $services = [];
        foreach ( ServiceCatalog::all() as $service ) {
            $services[ $service->id ] = [
                'title' => $service->title,
                'options' => (object) $service->options,
                'swim' => $service->grants_swimming,
                'coach' => $service->coach_list,
                'manager' => $service->manager_only,
            ];
        }
        $types = array_keys( MemberSettings::member_types() );

        $months = [];
        for ( $i = 0; $i <= self::PREVIEW_MONTHS; $i++ ) {
            $first = 0 === $i ? $period . '-01' : MemberDates::first_of_month_after( $today, $i );
            $month = substr( $first, 0, 7 );
            $amounts = [];
            $combos = [];
            foreach ( array_keys( $services ) as $id ) {
                $combo = ServiceCatalog::combo_amounts( ServiceCatalog::get( $id ), $first );
                if ( ! empty( $combo ) ) {
                    $combos[ $id ] = $combo;
                }
            }
            foreach ( $types as $type ) {
                foreach ( ReceiptCalculator::catalog_for( array_keys( $services ), $type, $first ) as $id => $entry ) {
                    if ( null !== $entry['price'] ) {
                        $amounts[ $type ][ $id ] = (float) $entry['price']['amount'];
                    }
                }
            }
            $months[ $month ] = [
                'amounts' => $amounts,
                'combos' => (object) array_map( function ( array $combo ) {
                    return (object) $combo;
                }, $combos ),
                'subsidies' => ReceiptCalculator::subsidies_in( $user_id, $first, ( new \DateTimeImmutable( $first ) )->format( 'Y-m-t' ) ),
                'label' => MemberDates::show( $first ),
            ];
        }

        return [
            'now' => [
                'items' => (object) $now_items,
                'type' => $now_type,
                'total' => $now['total'],
                'amounts' => (object) $now['services'],
                'subsidies' => $now['subsidies'],
            ],
            'today' => $period,
            'months' => $months,
            'services' => (object) $services,
            'types' => (object) MemberSettings::member_types(),
            'steps' => MemberSettings::labels( 'steps_change' ),
            'text' => [
                'service' => __( 'Servicio', SULAYR_TEXTDOMAIN ),
                // Mis cuotas (spec 24, I8).
                'member_now' => __( 'Ahora pagas %s al mes.', SULAYR_TEXTDOMAIN ),
                'member_after' => __( 'Con este cambio pagarás %s al mes desde el %s (%s).', SULAYR_TEXTDOMAIN ),
                'member_same' => __( 'Marca o desmarca servicios para ver lo que pagarías.', SULAYR_TEXTDOMAIN ),
                'member_note' => __( 'Es una estimación con los precios de ese mes; el recibo puede cambiar si el club aprueba otra cosa.', SULAYR_TEXTDOMAIN ),
                'now' => __( 'Ahora', SULAYR_TEXTDOMAIN ),
                'from' => __( 'Desde el %s', SULAYR_TEXTDOMAIN ),
                'today' => __( 'Desde hoy', SULAYR_TEXTDOMAIN ),
                'type' => __( 'Tipo de socio', SULAYR_TEXTDOMAIN ),
                'total' => __( 'Total mensual', SULAYR_TEXTDOMAIN ),
                'subsidy' => __( 'Subvención: %s', SULAYR_TEXTDOMAIN ),
                'add' => __( 'Añade', SULAYR_TEXTDOMAIN ),
                'remove' => __( 'Quita', SULAYR_TEXTDOMAIN ),
                'option' => __( 'Cambia de opción', SULAYR_TEXTDOMAIN ),
                'changes' => __( 'Cambia', SULAYR_TEXTDOMAIN ),
                'swim_on' => __( 'Gana acceso a las reservas de natación.', SULAYR_TEXTDOMAIN ),
                'swim_off' => __( 'Pierde el acceso a las reservas de natación.', SULAYR_TEXTDOMAIN ),
                'coach_on' => __( 'Entra en el listado del entrenador.', SULAYR_TEXTDOMAIN ),
                'coach_off' => __( 'Sale del listado del entrenador.', SULAYR_TEXTDOMAIN ),
                'steps' => __( 'Se crearán estos pasos: %s.', SULAYR_TEXTDOMAIN ),
                'immediate' => __( 'El recibo de este mes se regenerará al guardar.', SULAYR_TEXTDOMAIN ),
                'none' => __( 'Sin vista previa para esa fecha.', SULAYR_TEXTDOMAIN ),
                'nothing' => __( 'Sin cambios.', SULAYR_TEXTDOMAIN ),
                'title' => __( 'Vista previa', SULAYR_TEXTDOMAIN ),
                'if' => __( 'Si se guarda:', SULAYR_TEXTDOMAIN ),
            ],
        ];
    }

    /**
     * Importe con signo: «+14,00 €», «−3,00 €», «0,00 €».
     *
     * @param   float $amount Importe.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function signed( float $amount ): string {
        if ( abs( $amount ) < 0.005 ) {
            return Receipts::money( 0.0 );
        }

        return ( $amount > 0 ? '+' : '−' ) . Receipts::money( abs( $amount ) );
    }

    /**
     * Total mensual de una situación (H5), para el resumen de la ficha.
     *
     * @param   int    $user_id Socio.
     * @param   array  $items   service_id => option_key.
     * @param   string $type    Tipo de socio.
     * @param   string $period  AAAA-MM.
     * @return 	array Como FeeCalculator::monthly().
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function monthly( int $user_id, array $items, string $type, string $period ): array {
        $list = [];
        foreach ( $items as $id => $option ) {
            $list[] = [ 'service_id' => (int) $id, 'option_key' => (string) $option ];
        }
        $first = $period . '-01';
        $last = ( new \DateTimeImmutable( $first ) )->format( 'Y-m-t' );

        return FeeCalculator::monthly( $period, $list, ReceiptCalculator::catalog_for( array_keys( $items ), $type, $first ), ReceiptCalculator::subsidies_in( $user_id, $first, $last ) );
    }

    /**
     * service_id => option_key.
     *
     * @param   array $list Lista de service_id y option_key.
     * @return 	array<int, string>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function items( array $list ): array {
        $out = [];
        foreach ( $list as $item ) {
            $item = (array) $item;
            $out[ (int) $item['service_id'] ] = (string) ( $item['option_key'] ?? '' );
        }

        return $out;
    }

    /**
     * Servicios tras aplicar el cambio, como MemberChanges::apply_services():
     * lo que pide un socio no toca los servicios «solo gestor» (S9).
     *
     * @param   array $current Servicios previstos (service_id => option_key).
     * @param   array $desired Servicios del cambio.
     * @param   bool  $member  Lo pide el socio.
     * @return 	array<int, string>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function apply_services( array $current, array $desired, bool $member ): array {
        if ( false === $member ) {
            return $desired;
        }

        $out = [];
        foreach ( $current as $id => $option ) {
            if ( self::manager_only( $id ) ) {
                $out[ $id ] = $option;
            }
        }
        foreach ( $desired as $id => $option ) {
            if ( false === self::manager_only( $id ) ) {
                $out[ $id ] = $option;
            }
        }

        return $out;
    }

    /**
     * True si el servicio solo lo asigna un gestor.
     *
     * @param   int $id Servicio.
     * @return 	bool
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function manager_only( int $id ): bool {
        $service = ServiceCatalog::get( $id );

        return null !== $service && $service->manager_only;
    }

    /**
     * Subvenciones que empiezan o terminan entre hoy y el mes efectivo (H6).
     *
     * @param   int    $user_id Socio.
     * @param   string $today   Y-m-d.
     * @param   string $period  Mes efectivo AAAA-MM.
     * @return 	string[]
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function subsidy_notes( int $user_id, string $today, string $period ): array {
        $first = $period . '-01';
        $notes = [];
        foreach ( Subsidies::for_user( $user_id ) as $row ) {
            $start = (string) $row->start_date;
            $end = (string) ( $row->end_date ?? '' );
            if ( $start > $today && $start <= ( new \DateTimeImmutable( $first ) )->format( 'Y-m-t' ) ) {
                $notes[] = sprintf( __( 'La subvención «%1$s» empieza el %2$s.', SULAYR_TEXTDOMAIN ), (string) $row->reason, MemberDates::show( $start ) );
            } elseif ( '' !== $end && $end >= $today && $end < $first ) {
                $notes[] = sprintf( __( 'La subvención «%1$s» termina el %2$s.', SULAYR_TEXTDOMAIN ), (string) $row->reason, MemberDates::show( $end ) );
            }
        }

        return $notes;
    }

    /**
     * Consecuencias del cambio, sacadas del catálogo y los ajustes (H7).
     *
     * @return 	string[]
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function consequences( int $user_id, string $kind, array $fields, array $before, array $after, string $date, bool $immediate, string $origin ): array {
        $out = [];
        $flag = function ( array $items, string $property ): bool {
            foreach ( array_keys( $items ) as $id ) {
                $service = ServiceCatalog::get( (int) $id );
                if ( null !== $service && $service->{$property} ) {
                    return true;
                }
            }
            return false;
        };

        $swim_before = $flag( $before, 'grants_swimming' );
        $swim_after = $flag( $after, 'grants_swimming' );
        if ( $swim_before !== $swim_after ) {
            $out[] = $swim_after ? __( 'Gana acceso a las reservas de natación.', SULAYR_TEXTDOMAIN ) : __( 'Pierde el acceso a las reservas de natación.', SULAYR_TEXTDOMAIN );
        }
        $coach_before = $flag( $before, 'coach_list' );
        $coach_after = $flag( $after, 'coach_list' );
        if ( $coach_before !== $coach_after ) {
            $out[] = $coach_after ? __( 'Entra en el listado del entrenador.', SULAYR_TEXTDOMAIN ) : __( 'Sale del listado del entrenador.', SULAYR_TEXTDOMAIN );
        }

        $steps = MemberSettings::labels( MemberChanges::TYPE_LEAVE === $kind ? 'steps_leave' : 'steps_change' );
        if ( ! empty( $steps ) ) {
            $out[] = sprintf( __( 'Se crearán estos pasos: %s.', SULAYR_TEXTDOMAIN ), implode( ', ', $steps ) );
        }

        $mail = MemberChanges::TYPE_LEAVE === $kind ? 'leave' : ( MemberChanges::BY_MEMBER === $origin ? 'change_result' : '' );
        if ( '' !== $mail ) {
            $subject = MemberMailer::fill( (string) MemberSettings::get( "email_{$mail}_subject" ), [
                'nombre' => (string) get_user_meta( $user_id, 'first_name', true ),
                'tipo' => MemberChanges::type_label( $kind ),
                'fecha_efectiva' => MemberDates::show( $date ),
            ], false );
            $out[] = sprintf( __( 'Se enviará al socio el email «%s».', SULAYR_TEXTDOMAIN ), wp_strip_all_tags( $subject ) );
        }

        if ( false === $immediate ) {
            $later = array_filter( Receipts::for_user( $user_id ), function ( $receipt ) use ( $date ) {
                return (string) $receipt->period >= substr( $date, 0, 7 ) && Receipts::STATUS_ANNULLED !== (string) $receipt->status;
            } );
            if ( ! empty( $later ) ) {
                $out[] = sprintf( __( 'Los recibos ya generados desde %s quedarán desfasados.', SULAYR_TEXTDOMAIN ), Receipts::month_label( substr( $date, 0, 7 ) ) );
            }
        }

        if ( MemberChanges::TYPE_LEAVE === $kind && null !== PaymentCards::active( $user_id ) ) {
            $out[] = __( 'Se borrará la tarjeta guardada.', SULAYR_TEXTDOMAIN );
        }

        return array_values( array_filter( $out ) );
    }

    /**
     * «El recibo de diciembre se regenerará: pasa de X a Y» (H7), simulando
     * las filas de servicio como quedarían al aplicarlo hoy.
     *
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function immediate_receipt( int $user_id, string $kind, array $fields, string $origin ): string {
        $today = current_time( 'Y-m-d' );
        $period = substr( $today, 0, 7 );
        $first = $period . '-01';
        $last = ( new \DateTimeImmutable( $first ) )->format( 'Y-m-t' );

        $current = ReceiptCalculator::lines( $user_id, $period );
        if ( null === $current ) {
            return '';
        }

        $rows = array_map( function ( $row ) {
            return (array) $row;
        }, ReceiptCalculator::services_in( $user_id, $first, $last ) );
        $type = ReceiptCalculator::type_for_month( $user_id, $period );

        if ( MemberChanges::TYPE_SERVICES === $kind ) {
            $member = MemberChanges::BY_MEMBER === $origin;
            $desired = [];
            foreach ( self::items( (array) ( $fields['services'] ?? [] ) ) as $id => $option ) {
                if ( ! ( $member && self::manager_only( $id ) ) ) {
                    $desired[ $id . '|' . $option ] = [ $id, $option ];
                }
            }
            $yesterday = MemberDates::add_days( $today, -1 );
            foreach ( $rows as $i => $row ) {
                if ( null !== $row['end_date'] && (string) $row['end_date'] < $today ) {
                    continue;
                }
                if ( $member && self::manager_only( (int) $row['service_id'] ) ) {
                    continue;
                }
                $key = (int) $row['service_id'] . '|' . (string) $row['option_key'];
                if ( isset( $desired[ $key ] ) ) {
                    unset( $desired[ $key ] );
                    continue;
                }
                $rows[ $i ]['end_date'] = (string) $row['start_date'] > $yesterday ? (string) $row['start_date'] : $yesterday;
            }
            foreach ( $desired as $item ) {
                $rows[] = [ 'service_id' => $item[0], 'option_key' => $item[1], 'start_date' => $today, 'end_date' => null ];
            }
        } elseif ( MemberChanges::TYPE_MEMBER_TYPE === $kind && $today === $first ) {
            $type = (string) ( $fields['member_type'] ?? $type );
        }

        $new = ReceiptCalculator::lines_for( $period, $rows, $type, array_keys( ReceiptCalculator::cancelled_on_freeze( $user_id, $period ) ), ReceiptCalculator::enrollment_fees( $user_id, $first, $last ), ReceiptCalculator::subsidies_in( $user_id, $first, $last ) );
        $before = ReceiptCalculator::sum( $current );
        $after = ReceiptCalculator::sum( $new );

        if ( abs( $after - $before ) < 0.005 ) {
            return sprintf( __( 'El recibo de %s no cambia.', SULAYR_TEXTDOMAIN ), Receipts::month_label( $period ) );
        }

        return sprintf( __( 'El recibo de %1$s se regenerará: pasa de %2$s a %3$s.', SULAYR_TEXTDOMAIN ), Receipts::month_label( $period ), Receipts::money( $before ), Receipts::money( $after ) );
    }
}
