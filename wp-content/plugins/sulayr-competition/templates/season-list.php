<?php
/**
 * [sulayr_calendario_competiciones vista="lista"]: competitions of the season, by date and with their detail.
 *
 * @var int                              $season       Year.
 * @var string                           $prefix       Prefix of the ids.
 * @var string                           $today        Y-m-d.
 * @var \SulayrCompetition\Competition[] $competitions Competitions.
 * @var array                            $legend       Rows of CategoryStyles::legend().
 */

use SulayrCompetition\Front\Template;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="sulayr-season is-list">
    <?php if ( empty( $competitions ) ) : ?>
        <?php /* translators: %d: year. */ ?>
        <p><?php echo esc_html( sprintf( __( 'Todavía no hay competiciones publicadas en %d.', 'sulayr-competition' ), $season ) ); ?></p>
    <?php endif; ?>
    <?php echo Template::render( 'season-legend', [ 'legend' => $legend ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template. ?>
    <?php foreach ( $competitions as $competition ) : ?>
        <?php echo Template::render( 'season-item', [ 'competition' => $competition, 'prefix' => $prefix, 'heading' => 'h3', 'today' => $today ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template. ?>
    <?php endforeach; ?>
</div>
