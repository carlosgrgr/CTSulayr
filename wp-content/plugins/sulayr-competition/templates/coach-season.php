<?php
/**
 * Season of the coach: filters, legend and the 12 months. Without JavaScript, every competition shows its detail.
 *
 * @var array $data CoachCalendar::data().
 */

use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Front\Template;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<nav class="cc-seasons" aria-label="<?php esc_attr_e( 'Temporada', 'sulayr-competition' ); ?>">
    <?php foreach ( $data['seasons'] as $season ) : ?>
        <a href="?temporada=<?php echo (int) $season; ?>"<?php echo $season === $data['season'] ? ' aria-current="page"' : ''; ?>><?php echo (int) $season; ?></a>
    <?php endforeach; ?>
</nav>

<?php if ( false === $data['configured'] ) : ?>
    <p class="cc-message"><?php esc_html_e( 'El servicio de la sección de competición no está configurado, así que no se puede enseñar a ningún deportista. Avisa al club.', 'sulayr-competition' ); ?></p>
    <?php return; ?>
<?php endif; ?>
<?php if ( empty( $data['athletes'] ) ) : ?>
    <p class="cc-message"><?php esc_html_e( 'No hay deportistas en la sección de competición en esta temporada.', 'sulayr-competition' ); ?></p>
    <?php return; ?>
<?php endif; ?>

<form class="cc-filters" id="cc-filters" hidden>
    <label><span><?php esc_html_e( 'Deportista', 'sulayr-competition' ); ?></span>
        <select id="cc-athlete">
            <option value=""><?php esc_html_e( 'Todos los deportistas', 'sulayr-competition' ); ?></option>
            <?php foreach ( $data['athletes'] as $key => $name ) : ?>
                <option value="<?php echo (int) $key; ?>"><?php echo esc_html( $name ); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label><span><?php esc_html_e( 'Categoría', 'sulayr-competition' ); ?></span>
        <select id="cc-category">
            <option value=""><?php esc_html_e( 'Todas las categorías', 'sulayr-competition' ); ?></option>
            <?php foreach ( $data['categories'] as $slug => $name ) : ?>
                <option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $name ); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button type="reset"><?php esc_html_e( 'Quitar filtros', 'sulayr-competition' ); ?></button>
</form>

<p class="cc-total" id="cc-total" role="status" data-one="<?php esc_attr_e( '1 competición', 'sulayr-competition' ); ?>" data-many="<?php esc_attr_e( '%d competiciones', 'sulayr-competition' ); ?>" data-none="<?php esc_attr_e( 'No hay competiciones con esos filtros.', 'sulayr-competition' ); ?>">
    <?php
    /* translators: %d: number of competitions. */
    echo esc_html( 0 === $data['total'] ? __( 'Todavía no hay competiciones marcadas en esta temporada.', 'sulayr-competition' ) : sprintf( _n( '%d competición', '%d competiciones', $data['total'], 'sulayr-competition' ), $data['total'] ) );
    ?>
</p>

<?php if ( ! empty( $data['legend'] ) ) : ?>
    <ul class="cc-legend" aria-label="<?php esc_attr_e( 'Colores de las categorías', 'sulayr-competition' ); ?>">
        <?php foreach ( $data['legend'] as $category ) : ?>
            <li><?php echo CategoryStyles::dot( $category['color'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?><?php echo esc_html( $category['name'] ); ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<div class="cc-year">
    <?php foreach ( $data['months'] as $month ) : ?>
        <section class="cc-month<?php echo empty( $month['items'] ) ? ' is-empty' : ''; ?>" aria-labelledby="cc-<?php echo esc_attr( $month['id'] ); ?>">
            <h2 id="cc-<?php echo esc_attr( $month['id'] ); ?>"><?php echo esc_html( $month['title'] ); ?></h2>
            <table>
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
                                    <?php continue; ?>
                                <?php endif; ?>
                                <td<?php echo $day['date'] === $data['today'] ? ' class="is-today"' : ''; ?>>
                                    <span class="cc-day"><?php echo (int) $day['number']; ?></span>
                                    <?php foreach ( $day['items'] as $item ) : ?>
                                        <?php
                                        $count = count( $item['going'] );
                                        $label = implode( ', ', array_filter( [ $item['name'], implode( ' y ', $item['categories'] ), $item['cancelled'] ? __( 'Cancelada', 'sulayr-competition' ) : '' ] ) );
                                        /* translators: %d: number of athletes. */
                                        $people = sprintf( _n( '%d deportista', '%d deportistas', $count, 'sulayr-competition' ), $count );
                                        ?>
                                        <a class="cc-chip<?php echo $item['cancelled'] ? ' is-cancelled' : ''; ?>" href="#<?php echo esc_attr( $item['id'] ); ?>" style="<?php echo esc_attr( $item['css'] ); ?>" title="<?php echo esc_attr( $label . ', ' . $people ); ?>" aria-label="<?php echo esc_attr( $label . ', ' . $people ); ?>" data-label="<?php echo esc_attr( $label ); ?>"><?php echo (int) $count; ?></a>
                                    <?php endforeach; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php foreach ( $month['items'] as $item ) : ?>
                <?php echo Template::render( 'coach-item', [ 'item' => $item ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template. ?>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
</div>
