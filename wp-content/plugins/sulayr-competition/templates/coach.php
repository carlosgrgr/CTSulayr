<?php
/**
 * Page of the coach: a whole document, without the theme (spec 19.2).
 *
 * @var array      $assets css, js, logo and share (URLs).
 * @var array|null $data   CoachCalendar::data(), or null if the link is not valid.
 */

use SulayrCompetition\Front\Template;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$title = null === $data
    ? __( 'Enlace no válido', 'sulayr-competition' )
    /* translators: %d: season. */
    : sprintf( __( 'Temporada %d', 'sulayr-competition' ), $data['season'] );
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title><?php echo esc_html( $title . ' · Club Triatlón Sulayr' ); ?></title>
    <?php if ( null !== $data ) : ?>
        <?php // Preview in messaging apps and social networks. Nothing about the athletes, and no og:url: it would carry the key. ?>
        <meta property="og:type" content="website">
        <meta property="og:locale" content="es_ES">
        <meta property="og:site_name" content="Club Triatlón Sulayr">
        <meta property="og:title" content="<?php esc_attr_e( 'Calendario Sulayr · Sección de competición', 'sulayr-competition' ); ?>">
        <meta property="og:description" content="<?php esc_attr_e( 'La temporada completa de la sección, mes a mes.', 'sulayr-competition' ); ?>">
        <meta property="og:image" content="<?php echo esc_url( $assets['share'] ); ?>">
        <meta property="og:image:type" content="image/png">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="<?php esc_attr_e( 'Logo del Club Triatlón Sulayr', 'sulayr-competition' ); ?>">
        <meta name="twitter:card" content="summary_large_image">
    <?php endif; ?>
    <?php foreach ( $assets['css'] as $url ) : ?>
        <link rel="stylesheet" href="<?php echo esc_url( $url ); ?>">
    <?php endforeach; ?>
</head>
<body>
<header class="cc-header">
    <div class="cc-wrap">
        <?php if ( '' !== $assets['logo'] ) : ?>
            <img src="<?php echo esc_url( $assets['logo'] ); ?>" alt="Club Triatlón Sulayr" height="64">
        <?php endif; ?>
        <div>
            <p class="cc-eyebrow"><?php esc_html_e( 'Sección de competición', 'sulayr-competition' ); ?></p>
            <h1><?php echo esc_html( $title ); ?></h1>
        </div>
    </div>
</header>
<main class="cc-wrap">
    <?php if ( null === $data ) : ?>
        <p class="cc-message"><?php esc_html_e( 'Este enlace no existe o ha dejado de funcionar. Pide el actual al club.', 'sulayr-competition' ); ?></p>
    <?php else : ?>
        <?php echo Template::render( 'coach-season', [ 'data' => $data ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template. ?>
    <?php endif; ?>
</main>
<?php if ( null !== $data ) : ?>
    <script src="<?php echo esc_url( $assets['js'] ); ?>"></script><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Without wp_footer(). ?>
<?php endif; ?>
</body>
</html>
