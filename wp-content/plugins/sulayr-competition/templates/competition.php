<?php
/**
 * One competition: data, who goes and the mark of the athlete.
 *
 * @var \SulayrCompetition\Competition $competition Competition.
 * @var array|null                     $row         Row of CalendarData, if the athlete has it.
 * @var array                          $people      name, photo and initials of who goes.
 * @var bool                           $can_add     The athlete can add it.
 * @var bool                           $read_only   Past season.
 */

use SulayrCompetition\Front\CalendarAccount;
use SulayrCompetition\Front\Template;
use SulayrCompetition\Labels;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
$data = array_filter( [
    __( 'Fecha', 'sulayr-competition' ) => Labels::date( $competition->date ),
    __( 'Lugar', 'sulayr-competition' ) => $competition->location,
    __( 'Tipo', 'sulayr-competition' ) => Labels::type( $competition ),
    __( 'Categorías', 'sulayr-competition' ) => implode( ', ', $competition->categories ),
    __( 'Cierre de inscripción', 'sulayr-competition' ) => '' !== $competition->deadline ? Labels::date( $competition->deadline ) : '',
] );
?>
<p><a href="<?php echo esc_url( CalendarAccount::url( [ 'temporada' => $competition->season() ] ) ); ?>">← <?php esc_html_e( 'Volver a mi calendario', 'sulayr-competition' ); ?></a></p>
<h2 class="sulayr-cal-title"><?php echo esc_html( $competition->name ); ?></h2>
<?php if ( $competition->cancelled ) : ?>
    <p class="sulayr-cal-notice is-error"><?php esc_html_e( 'Esta competición está cancelada.', 'sulayr-competition' ); ?></p>
<?php endif; ?>

<dl class="sulayr-cal-data">
    <?php foreach ( $data as $label => $value ) : ?>
        <div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
    <?php endforeach; ?>
</dl>
<?php if ( '' !== $competition->url ) : ?>
    <p><a href="<?php echo esc_url( $competition->url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Web de la FATRI', 'sulayr-competition' ); ?></a></p>
<?php endif; ?>

<?php if ( null !== $row ) : ?>
    <h3><?php esc_html_e( 'En mi calendario', 'sulayr-competition' ); ?></h3>
    <?php echo Template::render( 'mark', [ 'row' => $row, 'going' => null, 'read_only' => $read_only ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template. ?>
<?php elseif ( $can_add ) : ?>
    <?php echo Template::render( 'add-form', [ 'competition' => $competition ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template. ?>
<?php endif; ?>

<h3 id="sulayr-cal-going"><?php echo esc_html( sprintf( __( 'Quién va (%d)', 'sulayr-competition' ), count( $people ) ) ); ?></h3>
<?php if ( empty( $people ) ) : ?>
    <p><?php esc_html_e( 'Todavía no la tiene nadie.', 'sulayr-competition' ); ?></p>
<?php else : ?>
    <ul class="sulayr-cal-people">
        <?php foreach ( $people as $person ) : ?>
            <li>
                <?php if ( '' !== $person['photo'] ) : ?>
                    <img src="<?php echo esc_url( $person['photo'] ); ?>" alt="" loading="lazy">
                <?php else : ?>
                    <span aria-hidden="true"><?php echo esc_html( $person['initials'] ); ?></span>
                <?php endif; ?>
                <?php echo esc_html( $person['name'] ); ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
