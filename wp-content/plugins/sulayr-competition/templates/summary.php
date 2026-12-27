<?php
/**
 * Season summary (K45).
 *
 * @var array      $totals  Totals of CalendarData: total, ok, bad and pending.
 * @var array      $club    The same, only the marks of the club.
 * @var array|null $ranking points, absolute, group, group_label and url, if the athlete is in the standings.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<dl class="sulayr-cal-summary">
    <div>
        <dt><?php esc_html_e( 'Competiciones', 'sulayr-competition' ); ?></dt>
        <dd>
            <b><?php echo (int) $totals['ok']; ?></b> <?php echo esc_html( _n( 'hecha', 'hechas', $totals['ok'], 'sulayr-competition' ) ); ?>
            <span><?php echo esc_html( sprintf( __( '%1$d sin hacer o confirmar · %2$d pendientes', 'sulayr-competition' ), $totals['bad'], $totals['pending'] ) ); ?></span>
        </dd>
    </div>
    <?php if ( $club['total'] > 0 ) : ?>
        <div>
            <dt><?php esc_html_e( 'Objetivos del club', 'sulayr-competition' ); ?></dt>
            <dd><b><?php echo esc_html( sprintf( __( '%1$d de %2$d', 'sulayr-competition' ), $club['ok'], $club['total'] ) ); ?></b> <?php esc_html_e( 'cumplidos', 'sulayr-competition' ); ?></dd>
        </div>
    <?php endif; ?>
    <?php if ( null !== $ranking ) : ?>
        <div>
            <dt><?php esc_html_e( 'Ranking', 'sulayr-competition' ); ?></dt>
            <dd>
                <b><?php echo esc_html( sprintf( '%d.º', $ranking['absolute'] ) ); ?></b> <?php echo esc_html( sprintf( __( '%s puntos', 'sulayr-competition' ), $ranking['points'] ) ); ?>
                <?php if ( $ranking['group'] > 0 ) : ?>
                    <span><?php echo esc_html( sprintf( __( '%1$d.º en %2$s', 'sulayr-competition' ), $ranking['group'], $ranking['group_label'] ) ); ?></span>
                <?php endif; ?>
                <a href="<?php echo esc_url( $ranking['url'] ); ?>"><?php esc_html_e( 'Ver mi ranking', 'sulayr-competition' ); ?></a>
            </dd>
        </div>
    <?php endif; ?>
</dl>
