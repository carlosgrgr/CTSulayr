<?php
namespace ClubTriatlonSulayr\Modules\Members\Admin;

use ClubTriatlonSulayr\Modules\Members\Lifecycle\ChangeComparison;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * HTML de la comparativa «Ahora / Después» (spec 23, H4 a H7). Lo usan la
 * página de la solicitud y, como plantilla, la vista previa del gestor.
 */
class ChangeComparisonView {

    /**
     * Tabla, notas y consecuencias.
     *
     * @param   array $data              Resultado de ChangeComparison::build().
     * @param   bool  $with_consequences Con la lista de consecuencias.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function html( array $data, bool $with_consequences = true ): string {
        $types = MemberSettings::member_types();
        $money = function ( ?float $amount ): string {
            return null === $amount ? '—' : Receipts::money( $amount );
        };
        $marks = [
            ChangeComparison::MARK_ADD => [ 'info', __( 'Añade', SULAYR_TEXTDOMAIN ) ],
            ChangeComparison::MARK_REMOVE => [ 'danger', __( 'Quita', SULAYR_TEXTDOMAIN ) ],
            ChangeComparison::MARK_OPTION => [ 'warning', __( 'Cambia de opción', SULAYR_TEXTDOMAIN ) ],
            ChangeComparison::MARK_SAME => [ '', '=' ],
        ];

        $out = '<div class="sulayr-comparison"><div class="sulayr-table-scroll"><table class="widefat striped sulayr-t-comparison"><thead><tr>';
        $out .= '<th>' . esc_html__( 'Servicio', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Ahora', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html( $data['after_label'] ) . '</th><th></th></tr></thead><tbody>';

        if ( $data['now_type'] !== $data['after_type'] ) {
            $out .= sprintf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html__( 'Tipo de socio', SULAYR_TEXTDOMAIN ), esc_html( $types[ $data['now_type'] ] ?? $data['now_type'] ), esc_html( $types[ $data['after_type'] ] ?? $data['after_type'] ), '<span class="sulayr-flag sulayr-flag-warning">' . esc_html__( 'Cambia', SULAYR_TEXTDOMAIN ) . '</span>' );
        }

        foreach ( $data['rows'] as $row ) {
            $cell = function ( string $option, ?float $amount, float $bonus, bool $has ) use ( $money ): string {
                if ( false === $has ) {
                    return '—';
                }
                $text = ( '' !== $option ? esc_html( $option ) . ' · ' : '' ) . esc_html( $money( $amount ) );
                if ( $bonus < 0 ) {
                    $text .= '<br><span class="description">' . esc_html( sprintf( __( 'Con %s de bonificación', SULAYR_TEXTDOMAIN ), Receipts::money( abs( $bonus ) ) ) ) . '</span>';
                }
                return $text;
            };
            [ $color, $label ] = $marks[ $row['mark'] ];
            $out .= sprintf(
                '<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td></tr>',
                esc_html( $row['title'] ),
                $cell( $row['before_option'], $row['before'], (float) $row['before_bonus'], '' !== $row['before_label'] ),
                $cell( $row['after_option'], $row['after'], (float) $row['after_bonus'], '' !== $row['after_label'] ),
                '' !== $color ? '<span class="sulayr-flag sulayr-flag-' . esc_attr( $color ) . '">' . esc_html( $label ) . '</span>' : esc_html( $label )
            );
        }

        $subsidies = [];
        foreach ( [ 'now_subsidies' => 0, 'after_subsidies' => 1 ] as $key => $col ) {
            foreach ( $data[ $key ] as $subsidy ) {
                $subsidies[ $subsidy['reason'] ][ $col ] = (float) $subsidy['amount'];
            }
        }
        foreach ( $subsidies as $reason => $amounts ) {
            $out .= sprintf( '<tr><td>%s</td><td>%s</td><td>%s</td><td></td></tr>', esc_html( sprintf( __( 'Subvención: %s', SULAYR_TEXTDOMAIN ), $reason ) ), esc_html( $money( $amounts[0] ?? null ) ), esc_html( $money( $amounts[1] ?? null ) ) );
        }

        $out .= sprintf(
            '</tbody><tfoot><tr><th>%1$s</th><th>%2$s</th><th>%3$s</th><th>%4$s</th></tr></tfoot></table></div>',
            esc_html__( 'Total mensual', SULAYR_TEXTDOMAIN ),
            esc_html( Receipts::money( (float) $data['now_total'] ) ),
            esc_html( $data['leave'] ? __( 'Sin recibo', SULAYR_TEXTDOMAIN ) : Receipts::money( (float) $data['after_total'] ) ),
            esc_html( ChangeComparison::signed( (float) $data['diff'] ) )
        );

        foreach ( $data['notes'] as $note ) {
            $out .= '<p class="description">' . esc_html( $note ) . '</p>';
        }

        if ( $with_consequences && ! empty( $data['consequences'] ) ) {
            $out .= '<p><strong>' . esc_html__( 'Si se aprueba:', SULAYR_TEXTDOMAIN ) . '</strong></p><ul class="sulayr-consequences">';
            foreach ( $data['consequences'] as $item ) {
                $out .= '<li>' . esc_html( $item ) . '</li>';
            }
            $out .= '</ul>';
        }

        return $out . '</div>';
    }
}
