<?php
/**
 * Strip: entries about to close and competitions without confirmation (K36).
 *
 * @var array $alerts Rows of CalendarData: deadlines and unconfirmed.
 */

use SulayrCompetition\Clock;
use SulayrCompetition\Front\CalendarAccount;
use SulayrCompetition\Front\Template;
use SulayrCompetition\Labels;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<section class="sulayr-cal-alerts" aria-label="<?php esc_attr_e( 'Avisos', 'sulayr-competition' ); ?>">
    <?php foreach ( $alerts['deadlines'] as $row ) : ?>
        <div class="sulayr-cal-alert">
            <p>
                <?php
                $link = sprintf( '<a href="%s">%s</a>', esc_url( CalendarAccount::url( [ 'competicion' => $row['competition']->id ] ) ), esc_html( $row['competition']->name ) );
                echo wp_kses_post( Clock::today() === $row['competition']->deadline
                    /* translators: %s: competition. */
                    ? sprintf( __( 'Hoy cierra la inscripción de %s', 'sulayr-competition' ), $link )
                    /* translators: 1: competition, 2: date. */
                    : sprintf( __( 'Cierra la inscripción de %1$s el %2$s', 'sulayr-competition' ), $link, esc_html( Labels::long_date( $row['competition']->deadline ) ) ) );
                ?>
                <?php if ( '' !== $row['competition']->url ) : ?>
                    · <a href="<?php echo esc_url( $row['competition']->url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Web de la FATRI', 'sulayr-competition' ); ?></a>
                <?php endif; ?>
            </p>
            <?php echo Template::form( 'registered', [ 'mark_id' => (int) $row['mark']->id ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>
                <button type="submit" name="registered" value="1"><?php esc_html_e( 'Ya estoy inscrito', 'sulayr-competition' ); ?></button>
            </form>
        </div>
    <?php endforeach; ?>
    <?php foreach ( $alerts['unconfirmed'] as $row ) : ?>
        <div class="sulayr-cal-alert is-bad">
            <p>
                <?php
                /* translators: 1: competition, 2: date. */
                echo wp_kses_post( sprintf( __( '¿Hiciste %1$s, del %2$s?', 'sulayr-competition' ), sprintf( '<a href="%s">%s</a>', esc_url( CalendarAccount::url( [ 'competicion' => $row['competition']->id ] ) ), esc_html( $row['competition']->name ) ), esc_html( Labels::long_date( $row['competition']->date ) ) ) );
                ?>
            </p>
            <?php echo Template::form( 'outcome', [ 'mark_id' => (int) $row['mark']->id ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>
                <button type="submit" name="outcome" value="hecha"><?php esc_html_e( 'La hice', 'sulayr-competition' ); ?></button>
                <button type="submit" name="outcome" value="no_hecha" class="is-plain"><?php esc_html_e( 'No la hice', 'sulayr-competition' ); ?></button>
            </form>
        </div>
    <?php endforeach; ?>
</section>
