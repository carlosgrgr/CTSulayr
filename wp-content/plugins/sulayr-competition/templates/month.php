<?php
/**
 * Month grid. Shared by the calendar of the athlete and the one of wp-admin.
 *
 * @var array $month title, previous and next (URLs or ''), today, weeks of Calc\MonthGrid and items of the month.
 *                   Item: competition, url, lead (short text before the name) and state (text, or '').
 */

use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Labels;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="sulayr-cal-month-head">
    <?php if ( '' !== $month['previous'] ) : ?>
        <a href="<?php echo esc_url( $month['previous'] ); ?>" aria-label="<?php esc_attr_e( 'Mes anterior', 'sulayr-competition' ); ?>">←</a>
    <?php endif; ?>
    <h2 class="sulayr-cal-title"><?php echo esc_html( ucfirst( $month['title'] ) ); ?></h2>
    <?php if ( '' !== $month['next'] ) : ?>
        <a href="<?php echo esc_url( $month['next'] ); ?>" aria-label="<?php esc_attr_e( 'Mes siguiente', 'sulayr-competition' ); ?>">→</a>
    <?php endif; ?>
</div>
<table class="sulayr-cal-grid">
    <thead><tr>
        <?php foreach ( [ 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo' ] as $weekday ) : ?>
            <th scope="col"><abbr title="<?php echo esc_attr( $weekday ); ?>"><?php echo esc_html( 'miércoles' === $weekday ? 'X' : strtoupper( $weekday[0] ) ); ?></abbr></th>
        <?php endforeach; ?>
    </tr></thead>
    <tbody>
        <?php foreach ( $month['weeks'] as $week ) : ?>
            <tr>
                <?php foreach ( $week as $day ) : ?>
                    <?php if ( null === $day ) : ?>
                        <td class="is-out"></td>
                    <?php else : ?>
                        <td class="<?php echo $day['date'] === $month['today'] ? 'is-today' : ''; ?>">
                            <span class="sulayr-cal-day"><?php echo (int) $day['number']; ?></span>
                            <?php foreach ( $day['items'] as $item ) : ?>
                                <a class="sulayr-cal-chip<?php echo $item['competition']->cancelled ? ' is-cancelled' : ''; ?>" style="<?php echo esc_attr( CategoryStyles::css( $item['competition'] ) ); ?>" href="<?php echo esc_url( $item['url'] ); ?>" title="<?php echo esc_attr( implode( ' · ', array_filter( [ $item['competition']->name, $item['state'] ] ) ) ); ?>">
                                    <?php if ( '' !== $item['lead'] ) : ?><b><?php echo esc_html( $item['lead'] ); ?></b><?php endif; ?>
                                    <span><?php echo esc_html( $item['competition']->name ); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </td>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<ul class="sulayr-cal-month-list">
    <?php foreach ( $month['items'] as $item ) : ?>
        <li style="<?php echo esc_attr( CategoryStyles::css( $item['competition'] ) ); ?>">
            <a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( Labels::long_date( $item['competition']->date ) . ' · ' . $item['competition']->name ); ?></a><?php echo '' !== $item['state'] ? esc_html( ' · ' . $item['state'] ) : ''; ?>
        </li>
    <?php endforeach; ?>
</ul>
