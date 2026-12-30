<?php

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_style( 'parent-style', get_template_directory_uri() . '/style.css' );

		// Mi cuenta: solo donde el plugin del club carga sus estilos.
		if ( wp_style_is( 'club-triatlon-sulayr-front', 'enqueued' ) ) {
			$path = get_stylesheet_directory() . '/profile-bento.css';
			wp_enqueue_style(
				'ct-sulayr-profile-bento',
				get_stylesheet_directory_uri() . '/profile-bento.css',
				array( 'club-triatlon-sulayr-front' ),
				is_readable( $path ) ? (string) filemtime( $path ) : '1.0.0'
			);
		}

		$style = get_stylesheet_directory() . '/style.css';
		wp_enqueue_style(
			'ct-sulayr-style',
			get_stylesheet_uri(),
			array( 'astra-theme-css' ),
			is_readable( $style ) ? (string) filemtime( $style ) : '1.0.0'
		);
	},
	30
);

add_action(
	'login_enqueue_scripts',
	function () {
		$path = get_stylesheet_directory() . '/assets/img/CTSulayrlogo.png';
		if ( ! is_readable( $path ) ) {
			return;
		}

		$url = get_stylesheet_directory_uri() . '/assets/img/CTSulayrlogo.png';
		$css = '.login h1 a{background-image:url("' . esc_url( $url ) . '");background-position:center;background-repeat:no-repeat;background-size:contain;height:74px;width:80px;}';
		wp_add_inline_style( 'login', $css );
	}
);

add_filter(
	'login_headerurl',
	function () {
		return home_url( '/' );
	}
);

add_filter(
	'login_headertext',
	function () {
		return get_bloginfo( 'name' );
	}
);

// Brand fonts, self-hosted (front end and block editor).
add_action( 'enqueue_block_assets', function () {
	$fonts = get_stylesheet_directory() . '/assets/css/fonts.css';
	wp_enqueue_style(
		'sulayr-fonts',
		get_stylesheet_directory_uri() . '/assets/css/fonts.css',
		array(),
		is_readable( $fonts ) ? (string) filemtime( $fonts ) : '1.0.0'
	);
	// Que el editor muestre también los estilos del tema hijo
	if ( is_admin() ) {
		$style = get_stylesheet_directory() . '/style.css';
		wp_enqueue_style( 'sulayr-editor', get_stylesheet_uri(), array(), is_readable( $style ) ? (string) filemtime( $style ) : '1.0.0' );
	}
} );

// Preload the headings font. The URL must be the one fonts.css resolves to, without a version.
add_filter( 'wp_preload_resources', function ( $resources ) {
	$resources[] = array(
		'href'        => get_stylesheet_directory_uri() . '/assets/fonts/archivo-italic-latin.woff2',
		'as'          => 'font',
		'type'        => 'font/woff2',
		'crossorigin' => 'anonymous',
	);
	return $resources;
} );

// Footer widget titles are not content headings: print them as paragraphs.
add_filter( 'dynamic_sidebar_params', function ( $params ) {
	if ( ! is_admin() && str_starts_with( $params[0]['id'] ?? '', 'footer-widget-' ) ) {
		$params[0]['before_title'] = '<p class="widget-title">';
		$params[0]['after_title']  = '</p>';
	}
	return $params;
} );

// Estilos de bloque de la marca
add_action( 'init', function () {
	$estilos = array(
		'core/cover'     => array( 'sulayr-cumbres', 'Sulayr · cumbres' ),
		'core/heading'   => array( 'sulayr-display', 'Sulayr · titular' ),
		'core/paragraph' => array( 'sulayr-etiqueta', 'Sulayr · etiqueta' ),
		'core/button'    => array( 'sulayr-sol', 'Sulayr · acción' ),
		'core/table'     => array( 'sulayr-convocatoria', 'Sulayr · convocatoria' ),
		'core/quote'     => array( 'sulayr-cita', 'Sulayr · cita' ),
	);
	foreach ( $estilos as $bloque => $e ) {
		register_block_style( $bloque, array( 'name' => $e[0], 'label' => $e[1] ) );
	}
} );

// En el corte en el que Astra apila el sidebar, pliega las categorías.
add_action( 'wp_enqueue_scripts', function () {
	if ( ! function_exists( 'is_shop' ) ) {
		return;
	}
	if ( ! ( is_shop() || is_product_taxonomy() || is_product() ) ) {
		return;
	}

	$path = get_stylesheet_directory() . '/assets/js/shop-categories.js';
	wp_enqueue_script(
		'ct-sulayr-shop-categories',
		get_stylesheet_directory_uri() . '/assets/js/shop-categories.js',
		array(),
		is_readable( $path ) ? (string) filemtime( $path ) : '1.0.0',
		true
	);
}, 30 );

// Astra and WooCommerce set these body classes at the end of the page. Setting
// them before the first paint keeps the product list from moving (CLS).
add_action( 'wp_body_open', function () {
	if ( ! function_exists( 'is_shop' ) || ! ( is_shop() || is_product_taxonomy() ) ) {
		return;
	}

	$break_point = function_exists( 'astra_header_break_point' ) ? (int) astra_header_break_point() : 921;
	// Same query as updateHeaderBreakPoint() in Astra's frontend.js.
	$query = sprintf( '(max-width: %d.98px)', $break_point );
	wp_print_inline_script_tag(
		"(function(b){if(window.matchMedia('" . $query . "').matches){b.classList.add('ast-header-break-point');}"
		. "b.classList.replace('woocommerce-no-js','woocommerce-js');})(document.body);"
	);
}, 1 );

// Limitar menú sidebar a las páginas de productos (no carrito, checkout, cuenta)
add_filter( 'astra_page_layout', function ( $layout ) {
	if ( is_shop() || is_product_taxonomy() ) {
		return 'left-sidebar';
	}
	if ( is_cart() || is_checkout() || is_account_page() ) {
		return 'no-sidebar';
	}
	return $layout;
}, 20 );

// La imagen de la portada es el LCP: que el navegador la pida la primera.
// WordPress da esa prioridad al logo; en la portada se la quitamos.
add_filter( 'get_custom_logo_image_attributes', function ( $attr ) {
	if ( is_front_page() ) {
		$attr['fetchpriority'] = 'auto';
	}
	return $attr;
} );

add_filter( 'render_block_core/cover', function ( $html ) {
	static $done = false;
	if ( $done || ! is_front_page() || is_admin() ) {
		return $html;
	}

	$tags = new WP_HTML_Tag_Processor( $html );
	if ( $tags->next_tag( array( 'tag_name' => 'img', 'class_name' => 'wp-block-cover__image-background' ) ) ) {
		$done = true;
		$tags->set_attribute( 'fetchpriority', 'high' );
		$tags->remove_attribute( 'loading' );
		return $tags->get_updated_html();
	}

	return $html;
} );
