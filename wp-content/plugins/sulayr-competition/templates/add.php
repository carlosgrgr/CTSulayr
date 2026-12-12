<?php
/**
 * Competitions that the athlete can add.
 *
 * @var int           $season     Season.
 * @var int[]         $seasons    Seasons open to changes.
 * @var array         $filters    categoria, modalidad, distancia, mes and buscar.
 * @var array         $categories Slug => name.
 * @var array         $months     Number => name.
 * @var Competition[] $upcoming   From today.
 * @var Competition[] $past       Already held.
 * @var array         $mine       Competition id => true.
 * @var array         $going      Competition id => number of athletes.
 */

use SulayrCompetition\Front\CalendarAccount;
use SulayrCompetition\Front\Template;
use SulayrCompetition\Labels;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$render = function ( array $competitions ) use ( $mine, $going ) {
    foreach ( $competitions as $competition ) {
        echo Template::render( 'add-item', [ 'competition' => $competition, 'is_mine' => isset( $mine[ $competition->id ] ), 'going' => $going[ $competition->id ] ?? 0 ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template.
    }
};
$all = [ '' => __( 'Todas', 'sulayr-competition' ) ];
?>
<p><a href="<?php echo esc_url( CalendarAccount::url( [ 'temporada' => $season ] ) ); ?>">← <?php esc_html_e( 'Volver a mi calendario', 'sulayr-competition' ); ?></a></p>
<h2 class="sulayr-cal-title"><?php esc_html_e( 'Añadir competiciones', 'sulayr-competition' ); ?></h2>

<form method="get" action="<?php echo esc_url( CalendarAccount::url() ); ?>" class="sulayr-cal-filters">
    <input type="hidden" name="seccion" value="anadir">
    <label><span><?php esc_html_e( 'Temporada', 'sulayr-competition' ); ?></span><?php echo Template::select( 'temporada', array_combine( $seasons, $seasons ), (string) $season, __( 'Temporada', 'sulayr-competition' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
    <label><span><?php esc_html_e( 'Categoría', 'sulayr-competition' ); ?></span><?php echo Template::select( 'categoria', $all + $categories, $filters['categoria'], __( 'Categoría', 'sulayr-competition' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
    <label><span><?php esc_html_e( 'Modalidad', 'sulayr-competition' ); ?></span><?php echo Template::select( 'modalidad', $all + Labels::modalities(), $filters['modalidad'], __( 'Modalidad', 'sulayr-competition' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
    <label><span><?php esc_html_e( 'Distancia', 'sulayr-competition' ); ?></span><?php echo Template::select( 'distancia', $all + Labels::distances(), $filters['distancia'], __( 'Distancia', 'sulayr-competition' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
    <label><span><?php esc_html_e( 'Mes', 'sulayr-competition' ); ?></span><?php echo Template::select( 'mes', [ '' => __( 'Todos', 'sulayr-competition' ) ] + $months, $filters['mes'], __( 'Mes', 'sulayr-competition' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
    <label><span><?php esc_html_e( 'Buscar', 'sulayr-competition' ); ?></span><input type="text" name="buscar" value="<?php echo esc_attr( $filters['buscar'] ); ?>"></label>
    <button type="submit"><?php esc_html_e( 'Filtrar', 'sulayr-competition' ); ?></button>
</form>

<?php if ( empty( $upcoming ) ) : ?>
    <p><?php esc_html_e( 'No hay próximas competiciones con esos filtros.', 'sulayr-competition' ); ?></p>
<?php endif; ?>
<?php $render( $upcoming ); ?>

<?php if ( ! empty( $past ) ) : ?>
    <details class="sulayr-cal-past"<?php echo empty( $upcoming ) ? ' open' : ''; ?>>
        <summary><?php echo esc_html( sprintf( __( 'Ya celebradas (%d)', 'sulayr-competition' ), count( $past ) ) ); ?></summary>
        <?php $render( $past ); ?>
    </details>
<?php endif; ?>
