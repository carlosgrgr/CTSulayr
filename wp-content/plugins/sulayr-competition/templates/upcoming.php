<?php
/**
 * [sulayr_proximas_pruebas]: next competitions with members of the club, without names.
 *
 * @var \SulayrCompetition\Competition[] $competitions Competitions.
 * @var array                            $going        Competition id => number of members.
 */

use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Labels;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="sulayr-cal sulayr-cal-upcoming">
    <?php if ( empty( $competitions ) ) : ?>
        <p><?php esc_html_e( 'Ahora mismo no hay próximas pruebas con deportistas del club.', 'sulayr-competition' ); ?></p>
    <?php endif; ?>
    <?php foreach ( $competitions as $competition ) : ?>
        <article class="sulayr-cal-mark" style="<?php echo esc_attr( CategoryStyles::css( $competition ) ); ?>">
            <div class="sulayr-cal-date"><b><?php echo (int) substr( $competition->date, 8, 2 ); ?></b><span><?php echo esc_html( date_i18n( 'M', strtotime( $competition->date ) ) ); ?></span></div>
            <div class="sulayr-cal-body">
                <h3><?php echo esc_html( $competition->name ); ?></h3>
                <p class="sulayr-cal-note"><?php echo esc_html( implode( ' · ', array_filter( [ Labels::date( $competition->date ), $competition->location ] ) ) ); ?></p>
                <p class="sulayr-cal-tags">
                    <span class="sulayr-cal-tag is-club"><?php echo esc_html( sprintf( _n( 'Va %d del club', 'Van %d del club', $going[ $competition->id ], 'sulayr-competition' ), $going[ $competition->id ] ) ); ?></span>
                    <?php echo CategoryStyles::tags( $competition, 'sulayr-cal-tag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
                </p>
                <?php if ( '' !== $competition->url ) : ?>
                    <p class="sulayr-cal-links"><a href="<?php echo esc_url( $competition->url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Web de la FATRI', 'sulayr-competition' ); ?></a></p>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</div>
