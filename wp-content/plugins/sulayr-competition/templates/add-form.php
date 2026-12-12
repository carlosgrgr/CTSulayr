<?php
/**
 * «Añadir a mi calendario», with an optional priority.
 *
 * @var \SulayrCompetition\Competition $competition Competition.
 */

use SulayrCompetition\Front\Template;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Template.
echo Template::form( 'add', [ 'competition_id' => $competition->id ] );
echo Template::select( 'priority', Template::priorities(), '', __( 'Prioridad', 'sulayr-competition' ) );
// phpcs:enable
?>
    <button type="submit"><?php esc_html_e( 'Añadir a mi calendario', 'sulayr-competition' ); ?></button>
</form>
