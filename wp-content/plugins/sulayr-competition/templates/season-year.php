<?php
/**
 * [sulayr_calendario_competiciones]: the 12 months of the season. Without JavaScript, every competition shows its detail.
 *
 * @var int                              $season       Year.
 * @var string                           $prefix       Prefix of the ids.
 * @var string                           $today        Y-m-d.
 * @var \SulayrCompetition\Competition[] $competitions Competitions.
 * @var array                            $months       title, weeks and items.
 * @var array<string, string>            $categories   Slug => name.
 * @var array                            $legend       Rows of CategoryStyles::legend().
 */

use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Front\Template;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$total = count( $competitions );
?>
<div class="sulayr-season is-year">
    <?php /* translators: %d: year. */ ?>
    <h2><?php echo esc_html( sprintf( __( 'Temporada %d', 'sulayr-competition' ), $season ) ); ?></h2>
    <?php if ( 0 === $total ) : ?>
        <?php /* translators: %d: year. */ ?>
        <p><?php echo esc_html( sprintf( __( 'Todavía no hay competiciones publicadas en %d.', 'sulayr-competition' ), $season ) ); ?></p>
</div>
        <?php return; ?>
    <?php endif; ?>

    <?php if ( count( $categories ) > 1 ) : ?>
        <div class="ss-filter" hidden>
            <label for="<?php echo esc_attr( $prefix ); ?>-categoria"><?php esc_html_e( 'Categoría', 'sulayr-competition' ); ?></label>
            <select id="<?php echo esc_attr( $prefix ); ?>-categoria" autocomplete="off">
                <option value=""><?php esc_html_e( 'Todas las categorías', 'sulayr-competition' ); ?></option>
                <?php foreach ( $categories as $slug => $name ) : ?>
                    <option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $name ); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <p class="ss-total" role="status" data-one="<?php esc_attr_e( '1 competición', 'sulayr-competition' ); ?>" data-many="<?php esc_attr_e( '%d competiciones', 'sulayr-competition' ); ?>"><?php
        /* translators: %d: number of competitions. */
        echo esc_html( sprintf( _n( '%d competición', '%d competiciones', $total, 'sulayr-competition' ), $total ) );
    ?></p>
    <?php echo Template::render( 'season-legend', [ 'legend' => $legend ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template. ?>

    <div class="ss-year">
        <?php foreach ( $months as $number => $month ) : ?>
            <section class="ss-month" aria-labelledby="<?php echo esc_attr( $prefix . '-mes-' . ( $number + 1 ) ); ?>">
                <h3 id="<?php echo esc_attr( $prefix . '-mes-' . ( $number + 1 ) ); ?>"><?php echo esc_html( $month['title'] ); ?></h3>
                <table>
                    <thead><tr>
                        <?php foreach ( [ 'L' => 'lunes', 'M' => 'martes', 'X' => 'miércoles', 'J' => 'jueves', 'V' => 'viernes', 'S' => 'sábado', 'D' => 'domingo' ] as $letter => $weekday ) : ?>
                            <th scope="col"><abbr title="<?php echo esc_attr( $weekday ); ?>"><?php echo esc_html( $letter ); ?></abbr></th>
                        <?php endforeach; ?>
                    </tr></thead>
                    <tbody>
                        <?php foreach ( $month['weeks'] as $week ) : ?>
                            <tr>
                                <?php foreach ( $week as $day ) : ?>
                                    <?php if ( null === $day ) : ?>
                                        <td class="is-out"></td>
                                        <?php continue; ?>
                                    <?php endif; ?>
                                    <td>
                                        <span class="ss-day"><?php echo (int) $day['number']; ?></span>
                                        <?php foreach ( $day['items'] as $competition ) : ?>
                                            <?php $label = implode( ', ', array_filter( [ $competition->name, implode( ' y ', $competition->categories ), $competition->cancelled ? __( 'Cancelada', 'sulayr-competition' ) : '' ] ) ); ?>
                                            <a class="ss-chip<?php echo $competition->cancelled ? ' is-cancelled' : ''; ?>" href="#<?php echo esc_attr( $prefix . '-' . $competition->id ); ?>" style="<?php echo esc_attr( CategoryStyles::css( $competition ) ); ?>" title="<?php echo esc_attr( $label ); ?>" aria-label="<?php echo esc_attr( $label ); ?>"></a>
                                        <?php endforeach; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php foreach ( $month['items'] as $competition ) : ?>
                    <?php echo Template::render( 'season-item', [ 'competition' => $competition, 'prefix' => $prefix, 'heading' => 'h4', 'today' => $today ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template. ?>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    </div>
</div>
