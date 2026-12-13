<?php
/**
 * Page shown while WordPress is in maintenance mode.
 *
 * WordPress loads it very early and sends the 503 status itself: there is no
 * database, theme, plugins or translations here. The web server still serves
 * static files, so the fonts come from the sulayr-reservas plugin; if they are
 * missing, the fallback fonts are used.
 *
 * Both sites of the network share this file. Only the club site carries the
 * club brand: the bookings site (cnnazari.*, cnnazari-staging.*) belongs to
 * CN Nazarí and gets a neutral version.
 */

defined( 'ABSPATH' ) || exit;

$is_club = 0 !== strpos( strtolower( $_SERVER['HTTP_HOST'] ?? '' ), 'cnnazari' );

header( 'Content-Type: text/html; charset=utf-8' );
?>
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>Web en mantenimiento<?php echo $is_club ? ' · Club Triatlón Sulayr' : ''; ?></title>
<?php if ( $is_club ) : ?>
	<style>
		@font-face { font-family: Archivo; src: url(/wp-content/plugins/sulayr-reservas/assets/fonts/archivo-normal-latin.woff2) format("woff2"); font-weight: 400 900; font-stretch: 62% 125%; font-style: normal; font-display: swap; }
		@font-face { font-family: Archivo; src: url(/wp-content/plugins/sulayr-reservas/assets/fonts/archivo-italic-latin.woff2) format("woff2"); font-weight: 400 900; font-stretch: 62% 125%; font-style: italic; font-display: swap; }
		@font-face { font-family: "Instrument Sans"; src: url(/wp-content/plugins/sulayr-reservas/assets/fonts/instrument-sans-normal-latin.woff2) format("woff2"); font-weight: 400 700; font-display: swap; }
		@font-face { font-family: "JetBrains Mono"; src: url(/wp-content/plugins/sulayr-reservas/assets/fonts/jetbrains-mono-normal-latin.woff2) format("woff2"); font-weight: 400 600; font-display: swap; }

		* { box-sizing: border-box; }
		body { margin: 0; min-height: 100vh; min-height: 100svh; display: flex; flex-direction: column; background: #0b1638; color: #f3f7fa; font: 1.125rem/1.6 "Instrument Sans", system-ui, "Segoe UI", Arial, sans-serif; }
		header, main { width: 100%; max-width: 68rem; margin: 0 auto; padding: 0 1.5rem; }
		header { display: flex; align-items: center; gap: .875rem; padding-top: 2rem; }
		header svg { width: 3.5rem; height: 3.5rem; flex: none; }
		.name { font-family: Archivo, "Arial Narrow", Arial, sans-serif; line-height: 1; }
		.name small { display: block; margin-bottom: .25rem; font-size: .75rem; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; }
		.name strong { font-size: 1.75rem; font-weight: 900; font-stretch: 118%; font-style: italic; }
		main { flex: 1; display: flex; flex-direction: column; justify-content: center; padding-top: 3rem; padding-bottom: 3rem; }
		.label { margin: 0 0 1rem; color: #4fe6f2; font: 400 .8125rem/1.4 "JetBrains Mono", Consolas, monospace; letter-spacing: .14em; text-transform: uppercase; }
		h1 { margin: 0 0 1.5rem; font-family: Archivo, "Arial Narrow", Arial, sans-serif; font-size: clamp(2.25rem, 7.5vw, 4.5rem); font-weight: 900; font-stretch: 118%; font-style: italic; line-height: 1.05; text-wrap: balance; }
		h1 em { color: #1ee8a3; }
		main p:last-child { margin: 0; max-width: 36rem; }
		.peaks { display: block; width: 100%; height: clamp(7rem, 24vh, 15rem); }
	</style>
</head>
<body>
	<header>
		<svg viewBox="0 0 100 100" aria-hidden="true"><circle cx="50" cy="50" r="48" fill="#0B1638"/><circle cx="40" cy="30" r="9" fill="#F46F5C"/><path d="M8 66 L28 44 L36 50 L50 26 L58 36 L66 30 L92 66 Z" fill="#4FE6F2"/><path d="M28 44 L33 48 M50 26 L46 36 M66 30 L62 38" stroke="#F3F7FA" stroke-width="2.5" stroke-linecap="round"/><rect x="8" y="66" width="84" height="3" fill="#1EE8A3"/><g fill="#F46F5C"><circle cx="38" cy="80" r="3.2"/><circle cx="50" cy="83" r="3.2"/><circle cx="62" cy="80" r="3.2"/></g></svg>
		<div class="name"><small>Club Triatlón</small><strong>SULAYR</strong></div>
	</header>
	<main>
		<p class="label">Web en mantenimiento</p>
		<h1>Volvemos en unos <em>minutos</em></h1>
		<p>Estamos actualizando la web del club. Vuelve a cargar la página dentro de un rato.</p>
	</main>
	<svg class="peaks" viewBox="0 0 1200 240" preserveAspectRatio="none" aria-hidden="true"><path d="M0 240 V190 L120 150 L210 168 L360 62 L450 118 L520 96 L660 22 L750 104 L810 84 L900 66 L1010 142 L1090 128 L1200 182 V240 Z" fill="#4FE6F2"/><path d="M0 190 L120 150 L210 168 L360 62 L450 118 L520 96 L660 22 L750 104 L810 84 L900 66 L1010 142 L1090 128 L1200 182" fill="none" stroke="#F3F7FA" stroke-width="4" stroke-linejoin="round" vector-effect="non-scaling-stroke"/></svg>
</body>
</html>
<?php else : ?>
	<style>
		body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f3f4f6; color: #1f2937; font: 1.125rem/1.6 system-ui, sans-serif; }
		main { max-width: 32rem; margin: 1rem; padding: 2rem; background: #fff; border-radius: .5rem; text-align: center; }
		h1 { margin: 0 0 1rem; font-size: 1.5rem; line-height: 1.3; }
		p { margin: 0; }
	</style>
</head>
<body>
	<main>
		<h1>Estamos actualizando la web</h1>
		<p>Volverá a estar disponible en unos minutos. Gracias por tu paciencia.</p>
	</main>
</body>
</html>
<?php endif; ?>
