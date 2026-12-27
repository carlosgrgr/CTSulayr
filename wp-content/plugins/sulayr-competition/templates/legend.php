<?php
/**
 * Colours of the categories on the screen.
 *
 * @var array $legend Rows of CategoryStyles::legend().
 */

use SulayrCompetition\CategoryStyles;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
if ( empty( $legend ) ) {
    return;
}
?>
<ul class="sulayr-cal-legend" aria-label="<?php esc_attr_e( 'Colores de las categorías', 'sulayr-competition' ); ?>">
    <?php foreach ( $legend as $category ) : ?>
        <li><?php echo CategoryStyles::dot( $category['color'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?><?php echo esc_html( $category['name'] ); ?></li>
    <?php endforeach; ?>
</ul>
