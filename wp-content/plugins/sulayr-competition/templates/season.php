<?php
/**
 * Calendar of the athlete in a season.
 *
 * @var int    $season    Season.
 * @var int[]  $seasons   Seasons of the picker.
 * @var string $view      lista, mes or '' (both; only the list on a phone).
 * @var bool   $read_only Past season.
 * @var array  $rows      Rows of CalendarData.
 * @var array  $going     Competition => number of athletes.
 * @var array  $month     Month grid.
 * @var string $summary   HTML of the season summary.
 * @var string $ics_url   iCal subscription of the athlete.
 * @var array  $alerts    Rows of the strip: deadlines and unconfirmed.
 * @var bool   $emails    The athlete wants the emails of the entry deadlines.
 */

use SulayrCompetition\Front\CalendarAccount;
use SulayrCompetition\Front\Template;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<nav class="sulayr-cal-seasons" aria-label="<?php esc_attr_e( 'Temporada', 'sulayr-competition' ); ?>">
    <?php foreach ( $seasons as $year ) : ?>
        <a href="<?php echo esc_url( CalendarAccount::url( [ 'temporada' => $year ] ) ); ?>"<?php echo $year === $season ? ' aria-current="page"' : ''; ?>><?php echo (int) $year; ?></a>
    <?php endforeach; ?>
</nav>

<?php echo $summary; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template. ?>

<?php if ( ! empty( $alerts['deadlines'] ) || ! empty( $alerts['unconfirmed'] ) ) : ?>
    <?php echo Template::render( 'alerts', [ 'alerts' => $alerts ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template. ?>
<?php endif; ?>

<div class="sulayr-cal-bar">
    <div class="sulayr-cal-tabs">
        <a href="<?php echo esc_url( CalendarAccount::url( [ 'temporada' => $season, 'vista' => 'lista' ] ) ); ?>"<?php echo 'lista' === $view ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Lista', 'sulayr-competition' ); ?></a>
        <a href="<?php echo esc_url( CalendarAccount::url( [ 'temporada' => $season, 'vista' => 'mes' ] ) ); ?>"<?php echo 'mes' === $view ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Mes', 'sulayr-competition' ); ?></a>
    </div>
    <?php if ( false === $read_only ) : ?>
        <a class="button" href="<?php echo esc_url( CalendarAccount::url( [ 'seccion' => 'anadir', 'temporada' => $season ] ) ); ?>"><?php esc_html_e( 'Añadir competiciones', 'sulayr-competition' ); ?></a>
    <?php endif; ?>
</div>

<?php if ( 'mes' !== $view ) : ?>
    <section class="sulayr-cal-list">
        <h2 class="sulayr-cal-title"><?php echo esc_html( sprintf( __( 'Mis competiciones %d', 'sulayr-competition' ), $season ) ); ?></h2>
        <?php if ( $read_only ) : ?>
            <p class="sulayr-cal-note"><?php esc_html_e( 'Temporada terminada: solo se puede consultar.', 'sulayr-competition' ); ?></p>
        <?php endif; ?>
        <?php if ( empty( $rows ) ) : ?>
            <p><?php esc_html_e( 'Todavía no tienes competiciones en esta temporada.', 'sulayr-competition' ); ?></p>
        <?php endif; ?>
        <?php
        foreach ( $rows as $row ) {
            echo Template::render( 'mark', [ 'row' => $row, 'going' => $going[ $row['competition']->id ] ?? 0, 'read_only' => $read_only ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template.
        }
        ?>
    </section>
<?php endif; ?>

<?php if ( 'lista' !== $view ) : ?>
    <section id="sulayr-cal-month" class="sulayr-cal-month<?php echo '' === $view ? ' is-secondary' : ''; ?>">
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
                                    <?php foreach ( $day['rows'] as $row ) : ?>
                                        <a class="sulayr-cal-chip is-<?php echo esc_attr( $row['tone'] ); ?>" href="<?php echo esc_url( CalendarAccount::url( [ 'competicion' => $row['competition']->id ] ) ); ?>" title="<?php echo esc_attr( $row['competition']->name . ' · ' . \SulayrCompetition\Labels::state( $row ) ); ?>">
                                            <?php if ( '' !== $row['mark']->priority ) : ?><b><?php echo esc_html( $row['mark']->priority ); ?></b><?php endif; ?>
                                            <span><?php echo esc_html( $row['competition']->name ); ?></span>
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
            <?php foreach ( $month['rows'] as $row ) : ?>
                <li class="is-<?php echo esc_attr( $row['tone'] ); ?>">
                    <a href="<?php echo esc_url( CalendarAccount::url( [ 'competicion' => $row['competition']->id ] ) ); ?>"><?php echo esc_html( \SulayrCompetition\Labels::long_date( $row['competition']->date ) . ' · ' . $row['competition']->name ); ?></a>
                    · <?php echo esc_html( \SulayrCompetition\Labels::state( $row ) ); ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<section class="sulayr-cal-options">
    <h2 class="sulayr-cal-title"><?php esc_html_e( 'Avisos por email', 'sulayr-competition' ); ?></h2>
    <?php echo Template::form( 'emails' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>
        <label><input type="checkbox" name="emails" value="1"<?php checked( $emails ); ?>> <?php esc_html_e( 'Recibir emails de cierre de inscripción', 'sulayr-competition' ); ?></label>
        <button type="submit" class="is-plain"><?php esc_html_e( 'Guardar', 'sulayr-competition' ); ?></button>
    </form>
</section>

<section class="sulayr-cal-options">
    <h2 class="sulayr-cal-title"><?php esc_html_e( 'En tu calendario del móvil', 'sulayr-competition' ); ?></h2>
    <p><?php esc_html_e( 'Suscríbete con este enlace desde Google Calendar, Apple Calendar u Outlook y verás ahí tus competiciones.', 'sulayr-competition' ); ?></p>
    <div class="sulayr-cal-ics">
        <input type="text" id="sulayr-cal-ics-url" readonly value="<?php echo esc_url( $ics_url ); ?>" aria-label="<?php esc_attr_e( 'Enlace de tu calendario', 'sulayr-competition' ); ?>">
        <button type="button" class="button" data-sulayr-cal-copy="sulayr-cal-ics-url" data-done="<?php esc_attr_e( 'Copiado', 'sulayr-competition' ); ?>" hidden><?php esc_html_e( 'Copiar enlace', 'sulayr-competition' ); ?></button>
        <?php echo Template::form( 'ics' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>
            <button type="submit" class="is-plain" data-sulayr-cal-confirm="<?php esc_attr_e( '¿Crear un enlace nuevo? El anterior dejará de funcionar.', 'sulayr-competition' ); ?>"><?php esc_html_e( 'Regenerar', 'sulayr-competition' ); ?></button>
        </form>
    </div>
    <p class="sulayr-cal-note"><?php esc_html_e( 'El enlace es privado: quien lo tenga puede ver tus competiciones. Si se lo has dado a alguien por error, pulsa «Regenerar».', 'sulayr-competition' ); ?></p>
    <p><?php esc_html_e( 'Copia el enlace y añádelo siguiendo la ayuda de tu calendario (se abre en otra pestaña):', 'sulayr-competition' ); ?></p>
    <ul>
        <?php foreach ( \SulayrCompetition\Labels::calendar_guides() as $guide ) : ?>
            <li><a href="<?php echo esc_url( $guide['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $guide['name'] ); ?></a>: <?php echo esc_html( $guide['hint'] ); ?></li>
        <?php endforeach; ?>
    </ul>
    <p class="sulayr-cal-note"><?php esc_html_e( 'Los cambios no salen al momento: cada calendario decide cuándo se actualiza y puede tardar un día.', 'sulayr-competition' ); ?></p>
</section>
