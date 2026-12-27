<?php
/**
 * A competition of the club calendar, to add it.
 *
 * @var \SulayrCompetition\Competition $competition Competition.
 * @var bool                           $is_mine     The athlete already has it.
 * @var int                            $going       Athletes that have it.
 */

use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Front\CalendarAccount;
use SulayrCompetition\Front\Template;
use SulayrCompetition\Labels;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<article class="sulayr-cal-mark" style="<?php echo esc_attr( CategoryStyles::css( $competition ) ); ?>">
    <div class="sulayr-cal-date"><b><?php echo (int) substr( $competition->date, 8, 2 ); ?></b><span><?php echo esc_html( date_i18n( 'M', strtotime( $competition->date ) ) ); ?></span></div>
    <div class="sulayr-cal-body">
        <h3><a href="<?php echo esc_url( CalendarAccount::url( [ 'competicion' => $competition->id ] ) ); ?>"><?php echo esc_html( $competition->name ); ?></a></h3>
        <p class="sulayr-cal-note"><?php echo esc_html( implode( ' · ', array_filter( [ $competition->location, Labels::type( $competition ) ] ) ) ); ?></p>
        <?php if ( ! empty( $competition->categories ) ) : ?>
            <p class="sulayr-cal-tags">
                <?php echo CategoryStyles::tags( $competition, 'sulayr-cal-tag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
            </p>
        <?php endif; ?>
        <p class="sulayr-cal-links"><a href="<?php echo esc_url( CalendarAccount::url( [ 'competicion' => $competition->id ] ) ); ?>#sulayr-cal-going"><?php echo esc_html( sprintf( __( 'Quién va (%d)', 'sulayr-competition' ), $going ) ); ?></a></p>
        <div class="sulayr-cal-actions">
            <?php if ( $is_mine ) : ?>
                <span class="sulayr-cal-state"><?php esc_html_e( '✔ En tu calendario', 'sulayr-competition' ); ?></span>
            <?php else : ?>
                <?php echo Template::render( 'add-form', [ 'competition' => $competition ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template. ?>
            <?php endif; ?>
        </div>
    </div>
</article>
