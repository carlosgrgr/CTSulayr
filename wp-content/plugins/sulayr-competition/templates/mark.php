<?php
/**
 * A competition of the athlete, with its state and actions.
 *
 * @var array    $row       Row of CalendarData.
 * @var int|null $going     Athletes that have it, or null to leave the link out.
 * @var bool     $read_only Past season.
 */

use SulayrCompetition\Calc\MarkState;
use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Clock;
use SulayrCompetition\Front\CalendarAccount;
use SulayrCompetition\Front\Template;
use SulayrCompetition\Labels;
use SulayrCompetition\Marks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
$competition = $row['competition'];
$mark = $row['mark'];
$mark_id = (int) $mark->id;
$is_club = Marks::ORIGIN_CLUB === $mark->origin;
$confirmed_by = Labels::confirmed_by( $row );
?>
<article class="sulayr-cal-mark is-<?php echo esc_attr( $row['tone'] ); ?>" style="<?php echo esc_attr( CategoryStyles::css( $competition ) ); ?>">
    <div class="sulayr-cal-date"><b><?php echo (int) substr( $competition->date, 8, 2 ); ?></b><span><?php echo esc_html( date_i18n( 'M', strtotime( $competition->date ) ) ); ?></span></div>
    <div class="sulayr-cal-body">
        <h3><a href="<?php echo esc_url( CalendarAccount::url( [ 'competicion' => $competition->id ] ) ); ?>"><?php echo esc_html( $competition->name ); ?></a></h3>
        <p class="sulayr-cal-note"><?php echo esc_html( implode( ' · ', array_filter( [ $competition->location, Labels::type( $competition ) ] ) ) ); ?></p>
        <p class="sulayr-cal-tags">
            <?php echo Labels::state_badge( $row, 'sulayr-cal-state' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
            <span class="sulayr-cal-tag<?php echo $is_club ? ' is-club' : ''; ?>"><?php echo esc_html( Labels::badge( $mark ) ); ?></span>
            <?php if ( '' !== $mark->priority ) : ?>
                <span class="sulayr-cal-tag is-priority"><?php echo esc_html( sprintf( __( 'Prioridad %s', 'sulayr-competition' ), $mark->priority ) ); ?></span>
            <?php endif; ?>
            <?php if ( 1 === (int) $mark->registered ) : ?>
                <span class="sulayr-cal-tag is-priority"><?php esc_html_e( 'Inscrito', 'sulayr-competition' ); ?></span>
            <?php endif; ?>
            <?php echo CategoryStyles::tags( $competition, 'sulayr-cal-tag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
        </p>
        <?php if ( $row['has_result'] && MarkState::DONE === $row['state'] ) : ?>
            <p class="sulayr-cal-result"><?php echo esc_html( Labels::result( $row ) ); ?></p>
        <?php endif; ?>
        <?php if ( '' !== $confirmed_by ) : ?>
            <p class="sulayr-cal-note"><?php echo esc_html( $confirmed_by ); ?></p>
        <?php endif; ?>
        <?php if ( '' !== $mark->note ) : ?>
            <p class="sulayr-cal-club-note"><strong><?php esc_html_e( 'Nota del club:', 'sulayr-competition' ); ?></strong> <?php echo esc_html( $mark->note ); ?></p>
        <?php endif; ?>
        <?php if ( '' !== $competition->deadline && false === $competition->cancelled && $competition->deadline >= Clock::today() ) : ?>
            <p class="sulayr-cal-note"><?php echo esc_html( sprintf( __( 'La inscripción cierra el %s.', 'sulayr-competition' ), Labels::long_date( $competition->deadline ) ) ); ?></p>
        <?php endif; ?>
        <p class="sulayr-cal-links">
            <?php if ( '' !== $competition->url ) : ?>
                <a href="<?php echo esc_url( $competition->url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Web de la FATRI', 'sulayr-competition' ); ?></a>
            <?php endif; ?>
            <?php if ( null !== $going ) : ?>
                <a href="<?php echo esc_url( CalendarAccount::url( [ 'competicion' => $competition->id ] ) ); ?>#sulayr-cal-going"><?php echo esc_html( sprintf( __( 'Quién va (%d)', 'sulayr-competition' ), $going ) ); ?></a>
            <?php endif; ?>
        </p>

        <div class="sulayr-cal-actions">
            <?php if ( $row['can_confirm'] && false === $row['has_result'] ) : ?>
                <?php echo Template::form( 'outcome', [ 'mark_id' => $mark_id ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>
                    <button type="submit" name="outcome" value="hecha"<?php echo 'hecha' === $mark->outcome ? ' disabled' : ''; ?>><?php esc_html_e( 'La hice', 'sulayr-competition' ); ?></button>
                    <button type="submit" name="outcome" value="no_hecha" class="is-plain"<?php echo 'no_hecha' === $mark->outcome ? ' disabled' : ''; ?>><?php esc_html_e( 'No la hice', 'sulayr-competition' ); ?></button>
                </form>
            <?php endif; ?>
            <?php if ( false === $competition->cancelled && $competition->date >= Clock::today() ) : ?>
                <?php echo Template::form( 'registered', [ 'mark_id' => $mark_id ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>
                    <?php if ( 1 === (int) $mark->registered ) : ?>
                        <button type="submit" name="registered" value="0" class="is-plain"><?php esc_html_e( 'No estoy inscrito', 'sulayr-competition' ); ?></button>
                    <?php else : ?>
                        <button type="submit" name="registered" value="1" class="is-plain"><?php esc_html_e( 'Ya estoy inscrito', 'sulayr-competition' ); ?></button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
            <?php if ( false === $read_only && false === $is_club ) : ?>
                <details>
                    <summary><?php esc_html_e( 'Prioridad o quitar', 'sulayr-competition' ); ?></summary>
                    <?php echo Template::form( 'priority', [ 'mark_id' => $mark_id ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>
                        <?php echo Template::select( 'priority', Template::priorities(), (string) $mark->priority, __( 'Prioridad', 'sulayr-competition' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>
                        <button type="submit" class="is-plain"><?php esc_html_e( 'Guardar', 'sulayr-competition' ); ?></button>
                    </form>
                    <?php echo Template::form( 'remove', [ 'mark_id' => $mark_id ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped. ?>
                        <button type="submit" class="is-plain"><?php esc_html_e( 'Quitar de mi calendario', 'sulayr-competition' ); ?></button>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    </div>
</article>
