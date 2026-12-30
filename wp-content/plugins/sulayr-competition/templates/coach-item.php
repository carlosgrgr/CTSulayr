<?php
/**
 * One competition for the coach. coach.js hides the detail and opens it in a dialog.
 *
 * @var array $item CoachCalendar::item().
 */

use SulayrCompetition\Labels;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$count = count( $item['going'] );
$facts = array_filter( [
    __( 'Fecha', 'sulayr-competition' ) => date_i18n( 'l, j \d\e F \d\e Y', strtotime( $item['date'] ) ),
    __( 'Lugar', 'sulayr-competition' ) => $item['location'],
    __( 'Modalidad y distancia', 'sulayr-competition' ) => $item['type'],
    __( 'Cierre de inscripción', 'sulayr-competition' ) => '' !== $item['deadline'] ? Labels::date( $item['deadline'] ) : '',
] );
?>
<article class="cc-item<?php echo $item['cancelled'] ? ' is-cancelled' : ''; ?>" id="<?php echo esc_attr( $item['id'] ); ?>" data-categories="<?php echo esc_attr( implode( ' ', array_keys( $item['categories'] ) ) ); ?>" style="<?php echo esc_attr( $item['css'] ); ?>">
    <h3><span class="cc-date"><?php echo esc_html( date_i18n( 'D j', strtotime( $item['date'] ) ) ); ?></span> <span class="cc-name"><?php echo esc_html( $item['name'] ); ?></span></h3>
    <p class="cc-meta">
        <?php echo $item['tags']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CategoryStyles::tags() escapes. ?>
        <?php if ( $item['cancelled'] ) : ?><strong><?php esc_html_e( 'Cancelada', 'sulayr-competition' ); ?></strong><?php endif; ?>
        <span class="cc-count"><?php
            /* translators: %d: number of athletes. */
            echo esc_html( sprintf( _n( '%d deportista', '%d deportistas', $count, 'sulayr-competition' ), $count ) );
        ?></span>
    </p>
    <div class="cc-detail">
        <dl>
            <?php foreach ( $facts as $term => $value ) : ?>
                <div><dt><?php echo esc_html( $term ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
            <?php endforeach; ?>
        </dl>
        <?php if ( '' !== $item['url'] ) : ?>
            <p><a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Web de la FATRI', 'sulayr-competition' ); ?></a></p>
        <?php endif; ?>
        <h4><?php esc_html_e( 'Quién va', 'sulayr-competition' ); ?></h4>
        <ul>
            <?php foreach ( $item['going'] as $athlete ) : ?>
                <li data-athlete="<?php echo (int) $athlete['athlete']; ?>" data-icon="<?php echo esc_attr( $athlete['icon'] ); ?>" data-state="<?php echo esc_attr( $athlete['label'] ); ?>">
                    <strong><?php echo esc_html( $athlete['name'] ); ?></strong>
                    <span class="cc-tag is-state"><span aria-hidden="true"><?php echo esc_html( $athlete['icon'] ); ?></span> <?php echo esc_html( implode( ' · ', array_filter( [ $athlete['label'], $athlete['position'] ] ) ) ); ?></span>
                    <?php if ( '' !== $athlete['priority'] ) : ?>
                        <span class="cc-tag"><?php
                            /* translators: %s: A, B or C. */
                            echo esc_html( sprintf( __( 'Prioridad %s', 'sulayr-competition' ), $athlete['priority'] ) );
                        ?></span>
                    <?php endif; ?>
                    <?php if ( $athlete['club'] ) : ?><span class="cc-tag is-club"><?php esc_html_e( 'Objetivo del club', 'sulayr-competition' ); ?></span><?php endif; ?>
                    <?php if ( $athlete['registered'] ) : ?><span class="cc-tag"><?php esc_html_e( 'Inscrito', 'sulayr-competition' ); ?></span><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</article>
