<?php
/**
 * One competition of the public season. season.js hides the detail of the year view and opens it in a dialog.
 *
 * @var \SulayrCompetition\Competition $competition Competition.
 * @var string                         $prefix      Prefix of the ids.
 * @var string                         $heading     h4 in the year view, with a short date; h3 in the list.
 * @var string                         $today       Y-m-d.
 */

use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Labels;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$heading = 'h4' === $heading ? 'h4' : 'h3';
$time = strtotime( $competition->date );
$facts = array_filter( [
    __( 'Fecha', 'sulayr-competition' ) => ucfirst( date_i18n( 'l, j \d\e F \d\e Y', $time ) ),
    __( 'Lugar', 'sulayr-competition' ) => $competition->location,
    __( 'Modalidad y distancia', 'sulayr-competition' ) => Labels::type( $competition ),
    __( 'Cierre de inscripción', 'sulayr-competition' ) => '' !== $competition->deadline ? Labels::date( $competition->deadline ) : '',
] );
?>
<article class="ss-item<?php echo $competition->cancelled ? ' is-cancelled' : ''; ?>" id="<?php echo esc_attr( $prefix . '-' . $competition->id ); ?>" data-categories="<?php echo esc_attr( implode( ' ', array_keys( $competition->categories ) ) ); ?>" style="<?php echo esc_attr( CategoryStyles::css( $competition ) ); ?>">
    <<?php echo $heading; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- h3 or h4. ?> class="ss-title"><?php if ( 'h4' === $heading ) : ?><span class="ss-date"><?php echo esc_html( date_i18n( 'D j', $time ) ); ?></span> <?php endif; ?><span class="ss-name"><?php echo esc_html( $competition->name ); ?></span></<?php echo $heading; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- h3 or h4. ?>>
    <p class="ss-meta">
        <?php echo CategoryStyles::tags( $competition, 'ss-cat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
        <?php if ( $competition->cancelled ) : ?>
            <strong><?php esc_html_e( 'Cancelada', 'sulayr-competition' ); ?></strong>
        <?php elseif ( $competition->date < $today ) : ?>
            <span><?php esc_html_e( 'Ya celebrada', 'sulayr-competition' ); ?></span>
        <?php endif; ?>
    </p>
    <div class="ss-detail">
        <dl>
            <?php foreach ( $facts as $term => $value ) : ?>
                <div><dt><?php echo esc_html( $term ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
            <?php endforeach; ?>
        </dl>
        <?php if ( '' !== $competition->url ) : ?>
            <p><a href="<?php echo esc_url( $competition->url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Web de la FATRI', 'sulayr-competition' ); ?></a></p>
        <?php endif; ?>
    </div>
</article>
