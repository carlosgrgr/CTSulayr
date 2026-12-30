# Auditoría SEO técnica — clubtriatlonsulayr.com

- **Fecha:** 17 de diciembre de 2026
- **Alcance:** blog 1 (club), con una revisión breve del blog 2 (`cnnazari.clubtriatlonsulayr.com`).
- **Modo:** solo lectura. PROD no se ha tocado.
- **Fuentes:**
  - `curl` contra PROD para cabeceras, redirecciones, `robots.txt`, sitemaps, HTML renderizado y JSON-LD.
  - Código local: tema hijo `ct-sulayr-theme`, plugins propios y `redsyspur`.
  - Consultas `SELECT` a la base de datos local.
  - Lectura del volcado `docs/db_prod/CTSulayr_prod_20261217.sql`, sin importarlo.
- **Pila:**
  - WordPress 7.2 multisite y Astra con el tema hijo.
  - Yoast SEO 29.0 y WooCommerce 11.3.2.
  - LiteSpeed en Hostinger, con PHP 8.5.13.

## Discrepancias entre local y PROD (no son errores)

| Ajuste | Local | PROD (volcado y `curl`) | Nota |
|---|---|---|---|
| `home` / `siteurl` | `http://clubtriatlonsulayr.local.com` | `https://clubtriatlonsulayr.com` | Propio del entorno. |
| Contenido | Copia anterior | Actual | Algunas entradas de PROD no existen en local (por ejemplo, `/blog/ruta-bici-conchar-danielitos/` da 404 en local). Para auditar el contenido, la referencia es PROD. |

## Reglas de reescritura (`wp rewrite list`)

- 238 reglas. Las entradas resuelven con `blog/([^/]+)(?:/([0-9]+))?/?$` → `index.php?name=…`.
- `use_verbose_page_rules` es `true` (la estructura lleva `%postname%`), así que la regla de páginas `(.?.+?)(?:/([0-9]+))?/?$` se comprueba antes que la de entradas. Es el comportamiento normal de WordPress y no causa conflictos mientras ninguna página se llame `blog`.
- Existen las reglas de autor (`blog/author/([^/]+)/?$`) y de fechas (`blog/([0-9]{4})/([0-9]{1,2})/?$`). Las de autor confirman el hallazgo #9; las de fechas tienen `noindex` en Yoast.
- No hay ninguna regla para `/blog/` como tal: confirma el 404 del hallazgo #7. Se resuelve asignando una página `blog` como página de entradas.

## 1. Resumen ejecutivo

1. **La indexación es correcta en lo esencial.**
   - `blog_public` es 1 y `robots.txt` no bloquea nada.
   - HTTPS y la versión sin `www` están bien unificadas.
   - Hay `canonical` en las páginas indexables, el sitemap de Yoast es el único activo (`wp-sitemap.xml` y `sitemap.xml` redirigen con 301) y los 404 devuelven 404.
2. **El sitemap y la indexación tienen ruido.** El sitemap incluye:
   - páginas `noindex`: `/mi-cuenta/` y `/carrito/`;
   - páginas que redirigen con 302: `/finalizar-compra/` y `/perfil-deportista/`;
   - el archivo de autor, el login y atributos de talla de WooCommerce.

   Para un sitio de unas 30 URLs útiles, eso es mucha señal débil.
3. **Faltan metadatos básicos y parte de Yoast está en inglés.**
   - 5 de 6 entradas y 10 de 11 páginas no tienen meta descripción.
   - Los títulos de los archivos salen en inglés («Competición Archives», «Author at», «You searched for», «Page not found»), igual que la miga «Home» del schema.
   - La entidad `Organization` no tiene `sameAs` (Instagram).
4. **El rendimiento es el punto más débil.**
   - El HTML no tiene caché de página: TTFB de 0,46 a 0,8 s y ninguna cabecera de caché.
   - Se cargan 13 hojas CSS y 22 scripts en todas las páginas, entre ellos jQuery UI de Redsys, Bootstrap completo y los scripts de WooCommerce.
   - Hay 178 KB de CSS en línea y el HTML de la portada pesa 338 KB.
   - La imagen LCP pesa 824 KB en JPEG de 2560 px, sin `fetchpriority` y sin WebP, aunque Imagify está configurado para WebP.
5. **La arquitectura del contenido es escasa.**
   - `/blog/` da 404: no hay índice del blog.
   - Los enlaces de la portada apuntan a anclas (`#unete`) y no a `/hazte-socio/` ni a `/tienda/`.
   - El autor aparece con el nombre de usuario de acceso, «clubtriatlonsulayr», en el schema, en `meta author` y en la URL del autor.

## 2. Tabla de hallazgos

| # | Prioridad | Área | Evidencia exacta | Impacto SEO | Solución propuesta |
|---|---|---|---|---|---|
| 1 | **Alta** | Rendimiento / CWV | `curl -sI https://clubtriatlonsulayr.com/`: sin `cache-control` ni `x-litespeed-cache`. TTFB de 0,46 a 0,81 s en 4 peticiones. `server: LiteSpeed`. | El TTFB alto penaliza el LCP en móvil y el presupuesto de rastreo. | Instalar y configurar **LiteSpeed Cache**, nativo en Hostinger. Excluir `/mi-cuenta/`, `/carrito/`, `/finalizar-compra/`, `/iniciar-sesion/`, la cookie de sesión de WooCommerce y los endpoints de Redsys. Probarlo primero en staging, porque afecta a pagos y sesiones. |
| 2 | **Alta** | Rendimiento / LCP | Portada: imagen de portada `img_9811-scaled.jpg`, 2560×1920, **824 KB**, `content-type: image/jpeg`. No lleva `fetchpriority` ni `preload`; el `fetchpriority="high"` lo recibe el logo. Tampoco hay `<picture>` ni `.webp` (`…-01.jpg.webp` da 404). En el volcado, `imagify_settings` no tiene `display_nextgen` y sí `lossless=1`. | LCP lento en móvil; es el principal riesgo de Core Web Vitals. | En Imagify: activar «Mostrar imágenes en formato nuevo» (`<picture>`), pasar a compresión inteligente o con pérdida y optimizar en bloque, generando los WebP. Volver a subir la portada a 1920 px como máximo. Añadir `fetchpriority="high"` a la imagen del Cover, con el filtro `wp_get_attachment_image_attributes` o `render_block_core/cover`, y quitárselo al logo. |
| 3 | **Alta** | Indexación / sitemap | `page-sitemap.xml` contiene `/mi-cuenta/` y `/carrito/` (`noindex, follow`), además de `/finalizar-compra/` (302 a `/carrito/`) y `/perfil-deportista/` (302 a `/iniciar-sesion` y luego 301 a `/iniciar-sesion/`). | Search Console marca errores del tipo «Enviada pero marcada como noindex» o «con redirección». El sitemap pierde fiabilidad. | En Yoast, poner **noindex** en `/finalizar-compra/`, `/perfil-deportista/` e `/iniciar-sesion/`, o excluirlas con el filtro `wpseo_exclude_from_sitemap_by_post_ids`. Yoast quita las páginas `noindex` del sitemap: comprobar después que `/mi-cuenta/` y `/carrito/` desaparecen y, si no, excluirlas por ID. |
| 4 | **Alta** | On-page | Sin `<meta name="description">` en `/iniciar-sesion/`, `/tienda/`, `/hazte-socio/`, las tres políticas y 5 de 6 entradas (`python3 chk.py …`). Solo tienen descripción la portada y `/blog/ruta-bici-conchar-danielitos/`. En el volcado, `wpseo_titles`: `metadesc-post`, `metadesc-page` y `metadesc-tax-*` vacíos. | Google genera el fragmento por su cuenta, con peor CTR en las búsquedas de marca y locales («club triatlón Granada»). | Escribir una meta descripción de 120 a 155 caracteres en `/hazte-socio/`, `/tienda/` y cada entrada. Como reserva, plantilla `%%excerpt%%` para entradas y `%%term_description%%` para categorías. |
| 5 | **Alta** | On-page / idioma | En el volcado, `wpseo_titles`: `title-tax-category` y `title-tax-post_tag` = «%%term_title%% Archives…», `title-author-wpseo` = «%%name%%, Author at…», `title-search-wpseo` = «You searched for…», `title-404-wpseo` = «Page not found…», `breadcrumbs-home` = «Home», `breadcrumbs-archiveprefix` = «Archives for», `rssafter` = «The post %%POSTLINK%% appeared first on…». Lo confirma PROD: `<title>Competición Archives - Club Triatlón Sulayr</title>` y la miga «Home» en el JSON-LD. | Títulos en inglés en un sitio `es_ES`. Las SERP de categoría y etiqueta quedan pobres y las migas salen mezcladas. | Yoast → Ajustes → Apariencia en el buscador: traducir las plantillas. Por ejemplo: «%%term_title%% %%page%% %%sep%% %%sitename%%», «Resultados para %%searchphrase%%», «Página no encontrada», migas «Inicio» y «Archivo de», y el texto de RSS en español. |
| 6 | **Media** | Rastreo / redirecciones | `http://www.clubtriatlonsulayr.com/` → 301 `https://www.…/` → 301 (`x-redirect-by: WordPress`) `https://clubtriatlonsulayr.com/`: **2 saltos**. `/perfil-deportista/` → 302 `/iniciar-sesion` → 301 `/iniciar-sesion/`. El origen es `wp-content/plugins/club-triatlon-sulayr/templates/page-user-profile.php:18`, con `site_url( CustomTemplates::TEMPLATE_LOGIN['url'] )`, y `src/Infrastructure/CustomTemplates.php:12` y `:17`, sin barra final. | Cadenas leves que restan un poco de autoridad y hacen perder rastreos. | Redirigir `www` directamente a `https://clubtriatlonsulayr.com` en el `.htaccess` de PROD o en hPanel. Añadir la barra final a las constantes de `CustomTemplates` o envolverlas con `trailingslashit()`, y usar `home_url()` en lugar de `site_url()`. La parte del plugin está en [SPEC-REDIRECCIONES-DE-ACCESO.md](SPEC-REDIRECCIONES-DE-ACCESO.md), en PROD desde el 29 de diciembre de 2026. |
| 7 | **Media** | Arquitectura | `https://clubtriatlonsulayr.com/blog` y `/blog/` dan **404**, porque `page_for_posts = 0`. Las entradas cuelgan de `/blog/…`, pero no hay índice. La paginación de categorías (`/blog/category/competicion/page/2/`) da 404, lo cual es correcto con 6 entradas. | Falta una página central que reparta autoridad hacia las noticias. Una URL que el usuario intuye da error. | Crear la página «Noticias» o «Blog» con el slug `blog`, asignarla como página de entradas (Ajustes → Lectura) y enlazarla desde el menú y desde «Lo último del club». |
| 8 | **Media** | Enlazado interno | Los enlaces de la portada a «Hazte socio» y «Contacto» son anclas `#unete`; no hay ningún enlace a `/hazte-socio/` ni a `/tienda/` desde la portada. El menú solo tiene anclas, Inicio, Mi cuenta y Perfil de deportista. | Las páginas de conversión (`/hazte-socio/`, `/tienda/`) quedan casi huérfanas y apenas reciben autoridad interna. | Enlazar `/hazte-socio/`, `/tienda/` y el índice del blog desde el menú principal y desde el CTA de la portada. Quitar «Perfil de deportista» del menú público: es privado y redirige. |
| 9 | **Media** | Indexación / thin content | En PROD se indexan, con `index, follow`: `/blog/author/clubtriatlonsulayr/` (un solo autor, H1 «Nombre del autor:clubtriatlonsulayr»), las etiquetas `/blog/tag/{danielitos,navidad,valle-de-lecrin}/` (1 entrada cada una), los atributos `/talla-wabiks/{s,m,l}…/`, las etiquetas de producto (`/product-tag/deporte/`…) e `/iniciar-sesion/`. | Páginas casi vacías o duplicadas de otras taxonomías, que diluyen la calidad del sitio. | En Yoast: desactivar los archivos de autor (sitio de un solo autor) y poner `noindex` a las etiquetas de entrada, las etiquetas de producto y el atributo `pa_talla-wabiks`. Mantener indexadas las categorías y `product_cat`. |
| 10 | **Media** | Schema / E-E-A-T | Article → `author.name = "clubtriatlonsulayr"`, `<meta name="author" content="clubtriatlonsulayr">` y la URL `/blog/author/clubtriatlonsulayr/`: el nombre visible es el **usuario de acceso**. | La autoría no aporta confianza. Además, publica el nombre de usuario para el login, lo que facilita ataques de fuerza bruta. | Cambiar el «Nombre público» del usuario a «Club Triatlón Sulayr» o a la persona que escribe, con un *nicename* distinto del login. Con los archivos de autor desactivados (#9), Yoast usa la organización. |
| 11 | **Media** | Schema | Portada: `Organization` con `name` y `logo`, pero **sin `sameAs`**. En el volcado, `wpseo_social.instagram_url` está vacío, aunque la web enlaza `https://www.instagram.com/clubtriatlonsulayr/`. Tampoco hay `description`, `email` ni dirección. | Peor consolidación de la entidad y del panel de conocimiento. | En Yoast → Ajustes → Representación del sitio: añadir Instagram (y otros perfiles) en «Otros perfiles», más la descripción y el email de la organización. Valorar `SportsClub` y `SportsOrganization` con `address` (Granada) mediante el filtro `wpseo_schema_organization`. |
| 12 | **Media** | Schema / WooCommerce | `/product/sudadera/` tiene **dos `BreadcrumbList`**: Yoast (`Home` > `Tienda` > producto) y WooCommerce (`Inicio` > `Equipación 2025-2026` > producto). El `Product` de WooCommerce no lleva `brand`, `hasMerchantReturnPolicy` ni `shippingDetails`. | Datos estructurados contradictorios, y avisos de «fichas de comerciante» en Search Console. | Quitar las migas JSON-LD de WooCommerce con `add_filter( 'woocommerce_structured_data_breadcrumblist', '__return_false' )`, o dejar las de Yoast con «Inicio» (#5). Añadir `brand` y la política de devoluciones con el filtro `woocommerce_structured_data_product`, enlazando `/politica-de-devoluciones/`. |
| 13 | **Media** | Rendimiento | `wp-content/plugins/redsyspur/class-wc-redsys.php:73` y `:104-118` (`redsys_enqueue_assets`): carga en **todas** las páginas jQuery UI core, mouse, resizable, draggable, controlgroup, checkboxradio, button y dialog, más `jquery-ui.min.css`. | 8 JS y 1 CSS de más en cada página. Peores INP y LCP. | Código de terceros: no editarlo. Desencolarlo desde el plugin del club o el tema hijo en `wp_enqueue_scripts` con prioridad 100 si no es `is_checkout()` ni `is_account_page()` (`wp_dequeue_script( 'jquery-ui-dialog' )` y `wp_dequeue_style( 'jquery-ui-css' )`). Probar el pago en staging. |
| 14 | **Media** | Rendimiento | `wp-content/plugins/club-triatlon-sulayr/src/App/App.php:228-232` (`load_public_assets`): Bootstrap 5 completo (CSS de 232 KB y JS de 80 KB) y `styles.css`, que depende de `woocommerce-general`, en todas las páginas públicas. A eso se suman los scripts de WooCommerce (`add-to-cart`, `woocommerce.min.js`, `sourcebuster`, `order-attribution`) en la portada y las entradas. | CSS que bloquea el renderizado y JS innecesario en las páginas de contenido. | Cargar Bootstrap y los estilos del club solo donde se usan: `is_account_page()`, plantillas de perfil y login, ranking. Desactivar la atribución de pedidos de WooCommerce si no se usa (WooCommerce → Ajustes → Avanzado → Funcionalidades). |
| 15 | **Media** | Rendimiento | 178 KB de `<style>` en línea en la portada: `astra-theme-css-inline-css` (92 KB), `wp-block-cover` (20 KB), `global-styles` (16 KB), `woocommerce-general-inline-css` (16 KB, en la portada) y `wp-custom-css` (7 KB). El HTML pesa 338 KB sin comprimir. | Más bytes antes del primer pintado y sin caché entre páginas. | Con caché de página (#1) se mitiga. En Astra, desactivar los módulos que no se usen y activar «Cargar CSS dinámico desde archivo» (Personalizar → Rendimiento). Pasar `wp-custom-css` al `style.css` del tema hijo. |
| 16 | **Media** | Rendimiento / fuentes | `wp-content/themes/ct-sulayr-theme/functions.php:61-72`: Google Fonts externo (Archivo con eje de anchura e itálica, Instrument Sans y **JetBrains Mono**) en el front, con `enqueue_block_assets`. No hay `preconnect`. | CSS de bloqueo desde un tercer dominio. Además, el uso de Google Fonts sin consentimiento es un riesgo RGPD conocido en la UE. | Alojar las fuentes en local (woff2 con subconjunto latino, `font-display: swap`) y precargar la de los titulares. Cargar JetBrains Mono solo donde haga falta. |
| 17 | **Media** | Imágenes / accesibilidad | Imágenes sin `alt` dentro de `<main>`: `/blog/caye-al-podio…/` 14 de 14, `/blog/ruta-bici-conchar-danielitos/` 2 de 2, y la imagen destacada de las tres entradas de octubre. La imagen de la portada tiene `alt=""`. | Se pierde tráfico de Google Imágenes y hay un problema de accesibilidad. | Rellenar el texto alternativo en la Biblioteca de medios: el de la imagen destacada se aplica en todas partes. Revisar las galerías de crónicas. |
| 18 | **Media** | Multisite | `https://cnnazari.clubtriatlonsulayr.com/robots.txt` dice `Sitemap: https://clubtriatlonsulayr.com/sitemap_index.xml`, el del dominio principal, aunque el subdominio tiene su propio `/sitemap_index.xml` (200). Además, la web de reservas es indexable (`index, follow`). | Señal de sitemap cruzada. Puede que no interese indexar una herramienta de reservas. | Decidir si el blog 2 debe indexarse. Si no, `blog_public = 0` en ese sitio. Si sí, que su `robots.txt` apunte a su propio sitemap. |
| 19 | **Baja** | On-page | El `<title>` de la portada es solo «Club Triatlón Sulayr» (`title-home-wpseo` = `%%sitename%% %%page%% %%sep%% %%sitedesc%%`, pero en la página 2539 se ha puesto un título propio). Algunas entradas pasan de 100 caracteres (`/blog/ubeda-se-tine-…`, 118). | Se desaprovecha la palabra clave local («club de triatlón en Granada») y Google corta los títulos largos. | Portada: «Club Triatlón Sulayr · Club de triatlón en Granada». Títulos SEO de las entradas por debajo de unos 60 caracteres, como ya se hizo en la de Cónchar. |
| 20 | **Baja** | Encabezados | Portada: H1, luego **H3** («Técnica y agua abierta», «Puertos de la sierra», «Series y tiradas largas») antes del primer H2. En el pie, H2 «Club» y «Socios» y H4 «Contacto». Archivo de autor con el H1 «Nombre del autor:clubtriatlonsulayr», sin espacio. | Menor. Hay salto de nivel, y el pie y los widgets llevan encabezados que no son contenido. | Pasar las tarjetas del hero a H2 o a párrafos destacados, y los títulos del pie a `<p>` con estilo. El H1 del autor desaparece con el #9. |
| 21 | **Baja** | Duplicados | `/product/sudadera/` («Sudadera con cremallera») y `/product/sudadera-2/` («Sudadera») son dos fichas casi iguales. | Canibalización menor. | Unificarlas en un producto variable o diferenciar el contenido. Si se elimina una, redirigirla con 301. |
| 22 | **Baja** | Higiene del `<head>` | En la portada: `meta generator` de WordPress 7.2 y WooCommerce 11.3.2, `xmlrpc.php?rsd`, `rel=shortlink`, feed de comentarios y emojis. En `wpseo`, todas las opciones `remove_*` del rastreo están a `false`. | Ruido de rastreo y exposición de versiones. | Yoast → Ajustes → Optimización del rastreo: quitar el *shortlink*, RSD/WLW, *generator*, los emojis, el feed de comentarios y los feeds de etiquetas y autores. |
| 23 | **Baja** | Paginación | `https://clubtriatlonsulayr.com/page/2/` da 200 con la portada repetida y `canonical` a `/`. | Bajo, porque el `canonical` lo resuelve. | Opcional: devolver 404 en `/page/N/` de una portada estática. |
| 24 | **Baja** | Verificación | En el volcado, `wpseo`: `googleverify` y `msverify` vacíos y `semrush_country_code = "us"`. | Solo afecta si Search Console no está verificado por DNS. | Confirmar la verificación de la propiedad de dominio en Search Console y Bing Webmaster Tools (importable desde GSC). Si se usa Semrush, poner el país `es`. |
| 25 | **Baja** | Rendimiento / CLS | `/tienda/` en móvil: CLS de 0,208 en PageSpeed (29 de diciembre de 2026). La portada y `/hazte-socio/` dan 0. | El contenido se mueve al cargar. Sin datos de usuarios reales, solo es una medida de laboratorio. | ✅ Resuelto en PROD el 30 de diciembre de 2026: 0,256 → 0,015 en laboratorio propio (sección 3, punto 12). |

**Correcto (sin acción):**
- `robots.txt` mínimo y con su sitemap.
- `wp-sitemap.xml` y `sitemap.xml` redirigen con 301 al índice de Yoast.
- Adjuntos redirigidos al archivo (`disable-attachment = true`, comprobado con `?attachment_id=2281` → 301).
- Fechas y búsqueda con `noindex, follow`.
- Feeds con `X-Robots-Tag: noindex, follow`.
- `canonical` propio en todas las páginas indexables.
- `lang="es"` y `og:locale es_ES`.
- Brotli activo.
- Estáticos con `cache-control: max-age=604800`, compatible con `App::asset_version()`.
- Las imágenes de portada y entradas tienen `width` y `height` y no ponen `lazy` a la primera imagen.
- Staging protegido (401).
- Un solo idioma, así que `hreflang` no aplica.
- Un único JSON-LD de Yoast por página, salvo en los productos (#12).

## 3. Plan de acción por fases

### Hoy (ajustes de Yoast e Imagify, sin código y reversibles) — hecha el 17 de diciembre de 2026, comprobada en PROD
1. ✅ Plantillas de Yoast en español, migas incluidas (#5).
2. ✅ `noindex` en `/carrito/`, `/mi-cuenta/`, `/finalizar-compra/`, `/perfil-deportista/` e `/iniciar-sesion/`. El sitemap de páginas queda con la portada, `/tienda/`, `/hazte-socio/` y las tres políticas (#3).
3. ✅ Archivos de autor desactivados (301 a la portada). `noindex` en las etiquetas de entrada y de producto y en `pa_talla-wabiks` (#9).
4. ✅ `Organization` con `alternateName` y `sameAs` (Facebook, Instagram, Strava y YouTube), y autor «Club Triatlón Sulayr» (#10, #11). La descripción de la organización es de Yoast Premium: queda para esta semana, por código.
5. ✅ Imagify: compresión inteligente y WebP servido con reglas de reescritura (no `<picture>`, para no descolocar el bloque Cover). Imagify solo generó una parte de los WebP antes de agotar su cuota. El resto los crea en el servidor el plugin propio `sulayr-webp` ([DEVELOPMENT.md](../../wp-content/plugins/sulayr-webp/DEVELOPMENT.md)), en PROD desde el 29 de diciembre de 2026: 878 WebP, de 122,4 a 36,9 MB. La imagen de la portada bajó de 824 a 543 KB, todavía en JPEG (#2).
6. ✅ Optimización del rastreo de Yoast: sin *generator*, *shortlink*, RSD, oEmbed, emojis ni `X-Powered-By`; feeds de comentarios, etiquetas y búsqueda redirigidos. El feed del blog y los de categoría siguen activos (#22).

### Esta semana (código propio y pruebas en staging)
1. ✅ LiteSpeed Cache 7.9.5 (#1), en el repositorio desde `4c0dba85f`. Activo en PROD desde el 22 de diciembre de 2026, solo en el sitio del club (en `cnnazari` sigue desactivado), con la configuración exportada de staging. Comprobado en staging y en PROD:
   - Ajustes conservadores: caché pública de 12 horas, sin caché para usuarios con sesión ni para la API REST, y sin modo invitado, minificado, combinación o aplazado de CSS y JS, carga diferida ni WebP de LiteSpeed (los WebP son de Imagify). La caché se vacía al actualizar plugins. Los ajustes que trae de serie el plugin en Hostinger son mucho más agresivos: si se reinstala, hay que volver a importar la configuración.
   - Exclusiones: `/mi-cuenta`, `/finalizar-compra`, `/carrito`, `/hazte-socio`, `/iniciar-sesion`, `/perfil-deportista` y `/redsys-notify`, y las URLs con `wc-api` o `add-to-cart`. Todas responden `no-cache`.
   - La portada, la tienda, las políticas y los productos se sirven desde la caché (`x-litespeed-cache: hit`). TTFB en PROD: de 0,4–0,6 s a 0,15–0,28 s.
   - Pruebas de navegador: el carrito de un visitante no se ve desde otro, con sesión iniciada no se sirve nada desde la caché y, al cerrarla, a los visitantes no les llega nada de ella. En staging, el pago llega a la pasarela de pruebas de Redsys.
   - Pago real en PROD hecho y correcto (22 de diciembre de 2026): la caché no interfiere con la compra ni con la pasarela de Redsys.
2. ✅ Desencolar los recursos de Redsys y Bootstrap fuera de las páginas donde hacen falta (#13, #14). En PROD desde el 17 de diciembre de 2026 (`6cd668a44`), comprobado:
   - Bootstrap completo, `styles.css` del plugin y `profile-bento.css` solo en Mi cuenta, en las plantillas del plugin y en las páginas con `[sulayr_solicitud_alta]` o `[sulayr_ranking]`.
   - En el resto se cargan solo `bootstrap-reboot.min.css` (10 KB) y `public/css/site-base.css`, con la regla global `nav { margin: 2rem 0 }` de `styles.css`, de la que depende la altura de la cabecera. Así el aspecto no cambia: las capturas de portada, tienda, carrito, categoría y entrada salen idénticas píxel a píxel en escritorio y móvil.
   - jQuery UI de Redsys desencolado fuera del pago y de Mi cuenta, desde el plugin del club.
   - Unos 390 KB menos de CSS y JS sin comprimir en cada página pública.
3. ✅ `fetchpriority="high"` en la imagen del Cover de la portada (filtro `render_block_core/cover` en el tema hijo), y el logo pasa a `auto` solo en la portada. En PROD desde el 17 de diciembre de 2026 (`6cd668a44`). La portada se sirve en WebP desde el 29 de diciembre de 2026 gracias a `sulayr-webp` (#2): de 531 a 292 KB en su tamaño mayor. La imagen mide ya 2048 px y no se vuelve a subir: bajar a 1920 px solo ahorraría unos 40 KB más.
4. ✅ Redirección directa de `www` (#6). Reglas de la sección 5 en el `.htaccess` de PROD desde el 22 de diciembre de 2026, al principio del archivo; copia previa en `public_html/.htaccess.bak-20261222`. Comprobado: `https://www.` va en un solo 301 a la misma ruta sin `www` (lo hace el `.htaccess`, ya no WordPress) y la web, `cnnazari` y Mi cuenta responden bien. `http://www.` sigue dando dos saltos porque el primero (a `https://www.`) lo hace el «Forzar HTTPS» de Hostinger antes de leer el `.htaccess`; se deja así, porque los dos son 301 y no afecta al SEO. Las redirecciones del plugin a `/iniciar-sesion` y `/perfil-deportista` (restablecer contraseña, wp-admin y cierre de sesión) van en [SPEC-REDIRECCIONES-DE-ACCESO.md](SPEC-REDIRECCIONES-DE-ACCESO.md), prioridad 12: implementada el 29 de diciembre de 2026; en `main` (`df3df9df2`), staging y PROD desde ese día. Las dos páginas están en borrador en PROD desde el 29 de diciembre de 2026: dan 404 y nada las enlaza.
5. ✅ Schema (#11 y #12), en `src/Modules/Seo/StructuredData.php` del plugin del club, con tests. En PROD desde el 17 de diciembre de 2026 (`ec991a239`), comprobado:
   - Fuera las migas JSON-LD de WooCommerce: queda solo el `BreadcrumbList` de Yoast.
   - `Product` con `brand` (el nombre del sitio) y `hasMerchantReturnPolicy` en cada oferta: sin devoluciones, porque todo se fabrica bajo pedido. Enlaza la página de WooCommerce → Ajustes → Avanzado → «Términos y condiciones», que hoy es `/politica-de-devoluciones/`. No se añade `shippingDetails`, porque la política no fija envíos.
   - `Organization` pasa a `Organization` + `SportsOrganization`, con descripción, correo y dirección. El correo y la dirección salen de los ajustes de WooCommerce («Dirección del remitente» en Correos electrónicos y «Dirección de la tienda» en Generales); si están vacíos, no se publican.
   - Desde el 30 de diciembre de 2026 (`1a7314756`, en PROD), la dirección lleva solo localidad, provincia y país. La calle y el código postal no se publican ahí porque es un domicilio particular; siguen, a propósito, en las políticas de privacidad y de devoluciones.
6. ✅ Meta descripciones (#4) y textos alternativos (#17), pegados en wp-admin el 22 de diciembre de 2026 y comprobados en PROD:
   - Las 11 meta descripciones de la sección 5 (también la de la ruta a Cónchar, publicada después de la auditoría), de 137 a 149 caracteres.
   - Textos alternativos de las 18 imágenes de la biblioteca y de las imágenes insertadas en las entradas. En la crónica de la Carrera Urbana se ajustaron siete textos al ver las fotos; la tabla de la sección 5 recoge los publicados en la entrada, y la biblioteca conserva la primera versión de esos siete.

### Más adelante
1. ✅ Página «Blog» en `/blog/` y enlaces del menú (#7, #8). Comprobado en PROD el 22 de diciembre de 2026:
   - `/blog/` (página 3011) es la página de entradas: indexable, con canonical propia, `CollectionPage` en el schema y en `post-sitemap.xml`. Meta descripción en la tabla de la sección 5.
   - «Noticias» apunta a `/blog/` en el menú principal (escritorio y móvil) y en el menú «Club» del pie, que incluye también «Tienda» → `/tienda/`. En el menú «Socios» del pie, «Hazte socio» apunta a `/hazte-socio/`.
   - Los botones de la portada «Quiero entrenar con vosotros» y «Únete al club» siguen yendo al ancla `#unete`, a propósito.
2. ✅ Fuentes alojadas en local (#16). En `main` (`2478fc9e6`), staging y PROD desde el 29 de diciembre de 2026, comprobado en las dos webs:
   - Los woff2 (latín y latín extendido) están en `assets/fonts/` del tema hijo y se declaran en `assets/css/fonts.css`, con `font-display: swap`. Son los mismos archivos, byte a byte, que servía Google Fonts, con los mismos ejes y pesos. El navegador solo descarga los que usa cada página.
   - Se precarga `archivo-italic-latin.woff2`, la de los titulares. La web y el editor de bloques ya no piden nada a Google Fonts.
   - Siguen cargando Google Fonts, y se dejan así porque no afectan al SEO (decidido el 29 de diciembre de 2026): las pantallas de Socios (`BrandStyles.php` del plugin del club), las del calendario en wp-admin (`Admin/Menu.php` de `sulayr-competition`) y la plantilla de los emails a socios (`MemberMailer.php`).
3. ✅ CSS en línea (#15): cerrado sin cambios el 29 de diciembre de 2026, porque no compensa.
   - Astra gratuito 4.14.5 no trae la opción «Cargar CSS dinámico desde archivo»: solo escribe el CSS en archivo si existe la clase `Astra_Cache`, que no está ni en el tema ni en los plugins. Habría que hacerlo con código propio y vaciar esos archivos en cada cambio del Personalizador.
   - Los 92 KB de Astra de la portada quedan en unos 11–16 KB con Brotli. Además, el CSS cambia según el tipo de página (portada, tienda, blog y producto tienen cada uno el suyo), así que la caché del navegador casi no se aprovecha entre páginas.
   - Medido en un laboratorio local con copias de las páginas de PROD (HTTP/2, Brotli, móvil simulado, 1,6 Mbps, 150 ms), CSS en línea frente a CSS de Astra en archivo y CSS adicional en el `style.css` del tema hijo. Mediana del primer pintado (FCP), con dos niveles de compresión: portada, de 1268 a 1264 ms y de 1968 a 1944 ms; primera ficha de producto, de 656 a 772 ms y de 612 a 624 ms (peor); segunda ficha, con el archivo ya en caché, de 648 a 604 ms y de 556 a 492 ms. El LCP de la portada no mejoró.
   - El aspecto no cambiaría: capturas idénticas de portada, tienda, blog y las dos sudaderas, en escritorio y móvil.
4. ✅ Encabezados de la portada y del pie (#20). En PROD desde el 29 de diciembre de 2026, comprobado: de H1 se pasa a H2, sin saltos, y el pie no tiene encabezados. El código convierte en `<p>` los títulos «Club» y «Socios» del pie y añade la clase `sulayr-card-title`, con la que las tarjetas son H2 sin cambiar de aspecto. El resto era contenido y se cambió en wp-admin (sección 5).
5. ✅ Títulos SEO de la portada y de cinco entradas (#19). Pegados en Yoast y comprobados en PROD el 29 de diciembre de 2026: son los de la sección 5, de 50 a 60 caracteres.
6. ✅ Web de reservas sin indexar (#18). En PROD desde el 29 de diciembre de 2026, comprobado ese día:
   - `cnnazari` tiene marcada «Disuadir a los motores de búsqueda» (Ajustes → Lectura) y responde `noindex, nofollow`. Su única página solo muestra a un visitante «Entra con tu cuenta para ver las reservas». El sitio del club sigue indexable.
   - El `robots.txt` físico de `public_html`, que compartían los dos sitios, se renombró a `robots.txt.bak`. Ahora WordPress genera el de cada sitio al vuelo, sin crear ningún archivo, y cada uno apunta a su propio sitemap. No hay que volver a crear el archivo físico ni bloquear `cnnazari` en `robots.txt`: Google no vería el `noindex`.
7. Sudaderas (#21): aparcado el 29 de diciembre de 2026. Cuando se retome, la decisión es diferenciarlas en wp-admin (pasos en la sección 5). Son dos prendas distintas, sin ningún pedido: `/product/sudadera/` (2700) con cremallera, a 53,50 €, y `/product/sudadera-2/` (2886) cerrada, a 46,50 €.
8. ✅ Contenido local. En PROD desde el 30 de diciembre de 2026, comprobado en escritorio y móvil (títulos y metas en la sección 5):
   - `/entrenamientos/` (página 3077): semana tipo, grupos, lugares y preguntas frecuentes.
   - `/hazte-socio/` (2835): texto nuevo alrededor del formulario de alta. Los precios solo están en el formulario, a propósito: ningún otro texto los lleva.
   - `/calendario-competiciones/` (3082): todas las competiciones de la temporada, sin decir quién va ni que el club vaya a estar en todas.
   - `/triatlones-granada/` (3083): las pruebas de la provincia, que salen solas del calendario, y consejos para elegir la primera.
   - Las dos últimas usan el shortcode `[sulayr_calendario_competiciones]` ([spec §20](SPEC-CALENDARIO-COMPETICIONES.md)). La temporada de la lista cambia sola, pero **el año de sus títulos, metas y H1 se cambia a mano cada temporada**.
   - Portada (2539): resumen de la semana, con botones a los entrenamientos y al calendario.
   - Enlaces: «Entrenamientos» y «Calendario» en el menú principal; los dos y «Triatlones en Granada» en el pie; y uno a `/triatlones-granada/` en la crónica del triatlón de Béznar. «Perfil de deportista» ya no está en el menú (#8).
   - Tema hijo: las tablas de hasta cuatro columnas caben en el móvil, las preguntas frecuentes tienen diseño propio y el menú de la cabecera no se parte en dos líneas (`cf2607f0f`).
9. Refrescar el contenido local desde `docs/db_prod/` si se quiere auditar el contenido en local.
10. ✅ Search Console y Bing (#24), revisados el 29 de diciembre de 2026. Resultados en la sección 4.
11. ✅ Redirección 301 de las entradas con fecha en la URL (`/blog/AAAA/MM/DD/entrada/` → `/blog/entrada/`), que daban 404. En el `.htaccess` de PROD desde el 29 de diciembre de 2026 (regla en la sección 5), comprobada con las seis entradas: un solo salto y 200.
12. ✅ CLS de la tienda en móvil (#25). En PROD desde el 30 de diciembre de 2026, en el tema hijo. El panel «Categorías» se pintaba desplegado y se plegaba después (0,209), y la rejilla cambiaba cuando WooCommerce pone `woocommerce-js` en el `<body>` (0,031). Ahora las dos clases del `<body>` se ponen antes del primer pintado (`wp_body_open`) y el panel se pliega por CSS. Medido con Playwright (412 px, 4G lenta, CPU ×4) en `/tienda/` y una categoría: de 0,256 a 0,015; el resto es el aviso de cookies. PageSpeed en móvil, el mismo día: CLS 0 (antes 0,208) y rendimiento 79 (antes 68); FCP 3,0 s, LCP 4,5 s y TBT 30 ms.

## 4. Search Console, Bing y comprobaciones pendientes

### Resultados del 29 de diciembre de 2026

**Propiedad.** La propiedad de dominio está verificada por DNS, con la cuenta del club y una segunda cuenta propietaria añadida ese día. Incluye `cnnazari` y `la-joya-escondida` (la web del triatlón de Béznar, otra instalación), así que los informes mezclan los tres sitios: para ver solo el club hay que filtrar por `https://clubtriatlonsulayr.com/`. No se debe borrar el TXT `google-site-verification`.

**Sitemaps.** `sitemap_index.xml` del club y de la web del triatlón estaban enviados, pero Google no los leía desde enero de 2026 y figuraban con 0 páginas. Reenviados los dos; falta comprobar la nueva lectura. El del club tiene 40 URLs distintas, todas con 200, canonical propia y sin `noindex`.

**Páginas** (informe del 25 de diciembre): 49 indexadas y 63 sin indexar.

| Motivo | Páginas | Conclusión |
|---|---|---|
| 404 | 17 | 4 entradas con fecha en la URL, ya con 301. 12 son patrones con `*` de las reglas de precarga de WordPress (`speculationrules`), no páginas. 1 es un enlace a `/blog/` en la portada de la web del triatlón. |
| Rastreada, sin indexar | 20 | Normal: feeds, scripts, `/wp-json/` y carpetas de plugins. Ningún producto ni entrada. |
| `noindex` | 16 | Normal: acceso, carrito, Mi cuenta, feeds. 4 son entradas de demostración de la web del triatlón, que ya dan 404. |
| Redirección, otro 4xx, 403 y `robots.txt` | 10 | Normal: `www`, `http`, `admin-ajax.php` y similares. |

- Indexadas 37 de las 40 URLs del sitemap. Pedida la indexación de las otras tres: las entradas de los hidratos y del entrenamiento polarizado, y `/product-category/ciclismo/`.
- `/blog/category/sin-categoria/` estaba vacía e indexada: `noindex` en Yoast desde ese día, comprobado.
- Saldrán solas del índice: `cnnazari` (rastreada el 2 de diciembre, antes del `noindex`), `/iniciar-sesion/` (404), el archivo de autor (301) y tres de `/talla-wabiks/` (`noindex`). `/iniciar-sesion/` y `/perfil-deportista/` no necesitan 301.

**Rendimiento** (solo hay datos del 25 de noviembre al 27 de diciembre de 2026):

| Sitio | Clics | Impresiones (suma por página) |
|---|---|---|
| Club | 69 | 520 |
| Web del triatlón | 7 | 119 |
| `cnnazari` | 0 | 22 |

- La portada tiene 62 de los 69 clics (226 impresiones, posición media 6,4). `/hazte-socio/`: 1 clic y 6 impresiones.
- Consultas del club con más interés (clics / impresiones / posición): «triatlon granada» 0 / 24 / 6,5; «club triatlon» 2 / 9 / 8,1; «sulayr granada» 1 / 6 / 12,5; «equipo triatlon» 0 / 3 / 18; «club de triatlon» 0 / 2 / 5,5; «danielitos» 0 / 2 / 11.
- La tienda sale en búsquedas genéricas («maillot largo ciclismo», «cortavientos correr») sin clics.
- Entradas, sumando la URL con fecha y la actual (clics / impresiones): Caye 1 / 23, polarizado 0 / 23, danielitos 0 / 21, Úbeda 0 / 17, triatlón de Béznar 0 / 9, hidratos 0 / 1.
- Google oculta las consultas poco frecuentes: las visibles solo explican 3 de los 69 clics.

**Datos estructurados.** Migas: 10 válidas y 0 no válidas. No hay informe de productos, aunque suman 32 impresiones como «Fragmentos de productos»; las 17 fichas tienen un solo `Product` y una sola miga. Merchant Center: no se usa.

**Core Web Vitals.** Sin datos de usuarios reales. PageSpeed en móvil:

| Página | Rendimiento | FCP | LCP | TBT | CLS |
|---|---|---|---|---|---|
| Portada | 83 | 3,2 s | 3,7 s | 20 ms | 0 |
| `/hazte-socio/` | 75 | 3,2 s | 5,2 s | 60 ms | 0 |
| `/tienda/` | 68 | 3,0 s | 4,6 s | 60 ms | 0,208 |

SEO y prácticas recomendadas: 100 en las tres. Accesibilidad: 97, 100 y 97.

**Bing Webmaster Tools.** Sitio dado de alta con la cuenta del club. La importación no trajo los sitemaps, así que `sitemap_index.xml` se envió a mano; quedó en «Processing».

### Novedades del 30 de diciembre de 2026

- **Search Console.** El índice de sitemaps del club se leyó el 29 de diciembre, correcto y con 41 URLs descubiertas. Era antes de publicar las páginas nuevas: `page-sitemap.xml` pasa de 6 a 9. Pedida la indexación de `/entrenamientos/`, `/hazte-socio/`, `/triatlones-granada/` y `/calendario-competiciones/`.
- **Ficha de Google.** No existía. Creada con la cuenta del club como empresa de servicios, categoría «Club deportivo», con zona de servicio en Granada y sin dirección visible, porque es un domicilio particular. Tiene logo, fotos y descripción, y espera la verificación de Google (hasta 5 días).
- **Federación Andaluza (FATRI).** Su directorio de clubes tenía otra dirección y otro teléfono. Pedida la corrección.

### Pendiente

| Comprobación | Herramienta | Por qué |
|---|---|---|
| Salida del índice de `cnnazari` y las demás, y entrada de las siete URLs pedidas (tres el 29 de diciembre y cuatro el 30); en Bing, lectura del sitemap | Search Console → Sitemaps y Páginas; Bing → Sitemaps | A finales de enero de 2027. Repetir entonces la exportación de Rendimiento para ver el efecto de los títulos nuevos (#19) y del contenido local. |
| Rastreo completo: huérfanas, enlaces rotos, profundidad, títulos y descripciones duplicados | Screaming Frog / Sitebulb | Aquí solo se analizaron las 58 URLs de los sitemaps y una muestra de rutas. |
| Verificación de la ficha de Google. Después: comprobar en incógnito que no sale la calle y añadir servicios (sin precios), redes, un segundo propietario y reseñas | Google Business Profile | Clave para las búsquedas locales en Granada. |
| Corrección de los datos del club en el directorio de la FATRI | Web de la FATRI | Que la dirección y el teléfono coincidan con los del club. |
| Reglas reales de `.htaccess` y servidor en PROD (redirección `www`) | SSH a Hostinger | El `.htaccess` del repositorio solo tiene el bloque de WordPress; la redirección de HTTP a HTTPS la hace el servidor o hPanel. |

## 5. Textos y reglas para pegar en PROD

### Meta descripciones (#4)

En cada página o entrada: Yoast → «Meta descripción». Todas tienen entre 120 y 155 caracteres.

| Página | Meta descripción |
|---|---|
| `/hazte-socio/` (cambiada el 30 de diciembre de 2026) | Únete al Club Triatlón Sulayr, en Granada. Qué incluye ser socio, qué complementos puedes añadir y cómo pedir el alta online. Prueba gratuita. |
| `/entrenamientos/` | Entrena triatlón en Granada en grupo: natación en Bola de Oro, series en pista, transiciones y salidas en bici. Horarios, niveles y prueba gratuita. |
| `/triatlones-granada/` (el año, a mano) | Triatlones, duatlones y acuatlones en la provincia de Granada en 2027: fechas, modalidades y distancias, con consejos para elegir tu primera prueba. |
| `/calendario-competiciones/` (el año, a mano) | Calendario de la temporada 2027: triatlones, duatlones y acuatlones mes a mes, con categoría, modalidad y distancia. Club Triatlón Sulayr, Granada. |
| `/blog/` | Noticias y artículos del Club Triatlón Sulayr: crónicas de carreras, salidas en grupo y consejos de entrenamiento y nutrición para triatletas en Granada. |
| `/tienda/` | Equipación oficial del Club Triatlón Sulayr: triatlón, ciclismo, running y casual con el diseño del club. Tienda para socios, prendas bajo pedido. |
| `/politica-de-privacidad/` | Cómo trata el Club Triatlón Sulayr tus datos personales: responsable, finalidades, plazos de conservación y cómo ejercer tus derechos según el RGPD. |
| `/politica-de-cookies/` | Qué cookies usa la web del Club Triatlón Sulayr, para qué sirve cada una y cómo aceptarlas, rechazarlas o cambiar tu elección en cualquier momento. |
| `/politica-de-devoluciones/` | Devoluciones de la equipación del Club Triatlón Sulayr: prendas fabricadas bajo pedido, garantía legal de 3 años y cómo comunicarnos un defecto. |
| II Triatlón Valle de Lecrín | II Triatlón Valle de Lecrín «La Joya Escondida»: 111 triatletas en el embalse de Béznar, en una prueba sprint organizada por el Club Triatlón Sulayr. |
| Hidratos, líquidos y cafeína | Cuántos hidratos tomar, cómo hidratarte y cuándo usar cafeína en competición, según el consenso del ACSM y la ISSN. Guía según lo que dure la prueba. |
| ¿Polarizado o piramidal? | Entrenamiento polarizado o piramidal: qué dicen los estudios sobre cómo repartir la intensidad en triatlón y deportes de resistencia, sin exagerar. |
| Úbeda se tiñe de Sulayr | Oro y plata para nuestras chicas en el I Duatlón por Relevos 3x Úbeda Nazarí: nueve equipos del Club Triatlón Sulayr en una prueba nueva. |
| Caye, al podio en la Carrera Urbana | Caye sube al podio en la Carrera Urbana Universidad – Ciudad de Granada: 10 km por el centro de la ciudad con 17 corredores del Club Triatlón Sulayr. |
| Ruta en bici a Cónchar | Ruta en bici del Club Triatlón Sulayr a Cónchar por Navidad: subida en grupo, danielitos en el bar del pueblo y kilómetros para despedir el año. |

### Títulos SEO (#19)

En cada página o entrada: Yoast → «Título SEO». Se borra lo que haya y se pega el texto completo.

| Página | Título SEO | Caracteres |
|---|---|---|
| Portada | Club Triatlón Sulayr · Club de triatlón en Granada | 50 |
| `/hazte-socio/` | Hazte socio del club de triatlón en Granada \| CT Sulayr | 55 |
| `/entrenamientos/` | Entrenamientos de triatlón en Granada \| CT Sulayr | 49 |
| `/triatlones-granada/` | Triatlones en Granada 2027: calendario \| CT Sulayr | 50 |
| `/calendario-competiciones/` | Calendario de la temporada 2027 \| Club Triatlón Sulayr | 54 |
| II Triatlón Valle de Lecrín | II Triatlón Valle de Lecrín «La Joya Escondida» \| CT Sulayr | 59 |
| Hidratos, líquidos y cafeína | Hidratos, líquidos y cafeína en competición \| CT Sulayr | 55 |
| ¿Polarizado o piramidal? | ¿Entrenamiento polarizado o piramidal? \| CT Sulayr | 50 |
| Úbeda se tiñe de Sulayr | Duatlón por Relevos 3x Úbeda Nazarí: oro y plata \| CT Sulayr | 60 |
| Caye, al podio en la Carrera Urbana | Caye, al podio en la Carrera Urbana de Granada \| CT Sulayr | 58 |

### Encabezados de la portada y del pie (#20)

Hecho en PROD el 29 de diciembre de 2026. Se conserva por si hay que rehacer la portada o el pie.

El tema con la clase `sulayr-card-title` ya está en PROD. Si se pasa un título a H2 sin ponerle la clase, la tarjeta cambia de aspecto.

1. Páginas → portada → Editar. En cada uno de los títulos «Técnica y agua abierta», «Puertos de la sierra» y «Series y tiradas largas»: cambiar el nivel de H3 a H2 y, en Avanzado → «Clase(s) CSS adicional(es)», escribir `sulayr-card-title`. Guardar.
2. Apariencia → Personalizar → Constructor del pie de página → HTML 2, pestaña de código: cambiar `<h4 class="sulayr-foot-h">Contacto</h4>` por `<p class="sulayr-foot-h">Contacto</p>`. Publicar.
3. Vaciar la caché de LiteSpeed.

### Sudaderas (#21)

En Productos → Editar → «Datos del producto»:

- **2700, «Sudadera con cremallera»** (hoy, producto simple): cambiar a «Producto variable»; en Atributos, quitar «Cremallera», dejar «Talla» con «Usado para variaciones» y guardar los atributos; en Variaciones, «Generar variaciones» y «Establecer precios normales» a 53,50 €. Slug `sudadera-con-cremallera`.
- **2886, «Sudadera»** (ya es variable): desactivar las cinco variaciones «Con cremallera», sin borrarlas, y elegir «Sin cremallera» como valor por defecto. Nombre «Sudadera sin cremallera» y slug `sudadera-sin-cremallera`.

En las dos, quitar «Con o sin cremallera» de la descripción corta y «Disponible con cremallera integral o sin cremallera» de la larga. Meta descripciones:

- 2700: Sudadera con cremallera y capucha del Club Triatlón Sulayr: interior perchado, bolsillos delanteros y diseño del club. Unisex, tallas XS a XL.
- 2886: Sudadera cerrada con capucha del Club Triatlón Sulayr: interior perchado, bolsillo delantero y diseño del club. Unisex, tallas XS a XL.

### Textos alternativos (#17)

En Medios → Biblioteca, buscando el archivo: el texto se aplica a todos los sitios donde se use la imagen. En las imágenes ya insertadas en una entrada (las de la crónica de la Carrera Urbana y la ruta a Cónchar), hay que rellenarlo también en el bloque de la entrada. La imagen de la portada es el fondo del bloque Cover y debe seguir con `alt=""`.

| Archivo (en `uploads/`) | Texto alternativo |
|---|---|
| `2025/08/alm04embdebeznar1-1.jpg` | Embalse de Béznar en el Valle de Lecrín, rodeado de montes verdes |
| `2026/10/55586631831_2c2df2269f_o-…jpg` | Grupo de ciclistas con maillot del club rodando por una carretera llana |
| `2026/10/55585599737_d379f49630_o-…jpg` | Equipo del club cruzando el arco del VIII Triatlón Contrarreloj por Equipos |
| `2026/11/WhatsApp-Image-2026-11-08-at-11.21.57-….jpeg` | Foto de grupo del club con camisetas salmón antes de la Carrera Urbana Universidad |
| `2026/11/WhatsApp-Image-2026-11-08-at-11.22.01-….jpeg` | Socios del club posando junto a la valla de la Universidad de Granada antes de la salida |
| `2026/11/55640804090_3e24f60014_o-….jpg` | Tres corredoras del club por una calle del centro de Granada |
| `2026/11/55640537923_36f89b8dcc_o-….jpg` | Corredores del club en una calle estrecha del centro durante la carrera |
| `2026/11/55640387781_5daa685e6e_o-….jpg` | Grupo de corredores del club en plena carrera por el casco urbano |
| `2026/11/55639035692_057f8c3fff_o-….jpg` | Dos corredores del club en el recorrido de 10 km |
| `2026/11/55640006586_b3a4162fd2_o-….jpg` | Socios del club corriendo con camiseta salmón en la Carrera Urbana Universidad |
| `2026/11/55640226079_56b1e39d21_o-….jpg` | Dos corredores del club llegando a la zona de meta |
| `2026/11/55639023947_1df4fb190d_o-….jpg` | Corredores del club en la recta de meta de los Paseos Universitarios |
| `2026/11/55640006671_c3565455a2_o-….jpg` | Corredor del club entrando en meta entre el público |
| `2026/11/55639024147_e8ee1ed5b3_o-….jpg` | Corredor del club en los últimos metros de la carrera |
| `2026/11/55639995111_9eb0fb8f80_o-….jpg` | Corredora del club en los últimos metros de la carrera |
| `2026/11/WhatsApp-Image-2026-11-09-at-12.46.39-1.jpeg` | Podio de la Carrera Urbana Universidad – Ciudad de Granada |
| `2026/12/WhatsApp-Image-2026-12-14-at-11.49.51.jpeg` | Ciclistas del club subiendo un puerto en la ruta a Cónchar |
| `2026/12/WhatsApp-Image-2026-12-14-at-11.42.37-1.jpeg` | Socios del club desayunando danielitos en un bar de Cónchar |

### Redirección de `www` (#6)

En el `.htaccess` de la raíz de PROD (`public_html`), al principio, antes de `# BEGIN WordPress`. Solo afecta a `www.clubtriatlonsulayr.com`, no a `cnnazari` ni a staging:

```apache
# www -> sin www, en un solo salto
RewriteEngine On
RewriteCond %{HTTP_HOST} ^www\.clubtriatlonsulayr\.com$ [NC]
RewriteRule ^ https://clubtriatlonsulayr.com%{REQUEST_URI} [R=301,L]
```

Si `http://www.` sigue dando dos saltos, la redirección a HTTPS la hace el servidor antes del `.htaccess` y no se puede evitar desde aquí.

### Redirección de las entradas con fecha

En el `.htaccess` de la raíz de PROD, justo después del bloque de `www`. Aplicada el 29 de diciembre de 2026; copia previa en `~/deploy-backups/htaccess-prod-20261229.bak`, en el servidor. No afecta a los archivos por fecha, a los feeds ni a los subdominios:

```apache
# Old dated post URLs -> current permalink
RewriteCond %{HTTP_HOST} ^clubtriatlonsulayr\.com$ [NC]
RewriteRule ^blog/[0-9]{4}/[0-9]{2}/[0-9]{2}/(?!feed/?$)([^/]+)/?$ https://clubtriatlonsulayr.com/blog/$1/ [R=301,L]
```
