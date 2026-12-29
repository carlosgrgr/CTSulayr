# SPEC — Redirecciones de acceso del socio

**Proyecto:** Club Triatlón Sulayr / plugin `club-triatlon-sulayr`
**Estado:** Definida el 17 de diciembre de 2026 (decisiones N1 a N6). Implementada el 29 de diciembre de 2026; en `main` (`df3df9df2`), staging y PROD desde ese día. Cerrada: probada en PROD por el usuario, con los pasos de la sección 6 hechos. Las dos páginas están en borrador en PROD desde el 29 de diciembre de 2026: dan 404 y nada las enlaza. Las plantillas antiguas (N6) se quitaron del plugin el 29 de diciembre de 2026, en `main`; sin desplegar todavía en staging ni en PROD.
**Origen:** hallazgos #3 y #6 de [auditoria-seo.md](auditoria-seo.md).

## 1. Problema

Esta sección describe el código anterior al 29 de diciembre de 2026.

El plugin del club conserva dos páginas antiguas de antes de que el área del socio pasara a Mi cuenta de WooCommerce (`/mi-cuenta/`):

- «Iniciar sesión» (`/iniciar-sesion/`, plantilla `templates/page-user-login.php`).
- «Perfil de deportista» (`/perfil-deportista/`, plantilla `templates/page-user-profile.php`).

Ya no se enlazan desde la web y tienen `noindex` desde el 17 de diciembre de 2026, pero tres flujos siguen llevando a ellas:

| Flujo | Código | Destino actual |
|---|---|---|
| Restablecer contraseña: enlace «Acceder» al terminar en `wp-login.php?action=resetpass` | `src/Services/UserService.php:878-893` (`reset_page_login_link`, en `login_footer`) | `/iniciar-sesion` |
| Un deportista sin permisos de gestor entra en `/wp-admin/` | `src/Services/UserService.php:901-927` (`redirect_athlete_to_profile`, en `admin_init`) | `/perfil-deportista` |
| Cerrar sesión desde el menú de la plantilla antigua del perfil | `templates/parts/content-user-menu.php:62` | `/iniciar-sesion` |

Además:

- **Cierre de sesión desde Mi cuenta:** WooCommerce lleva por defecto a `/mi-cuenta/` (`woocommerce_logout_default_redirect_url`), es decir, al formulario de acceso.
- **Redirecciones restantes a las páginas antiguas:** `templates/page-user-login.php:16,41`, `templates/page-user-profile.php:18` y `UserService::redirect_after_login()` (línea 95, solo si no hay WooCommerce) siguen enviando a ellas.
- **Rutas sin barra final:** `src/Infrastructure/CustomTemplates.php:12,17` guarda las rutas sin barra final, lo que añade un 301 a cada redirección.

Mientras eso no cambie, las dos páginas no se pueden pasar a borrador: el 17 de diciembre de 2026 se probó y el restablecimiento de contraseña acababa en un 404.

## 2. Decisiones

| # | Decisión |
|---|---|
| N1 | Tras restablecer la contraseña, el enlace «Acceder» lleva a `/mi-cuenta/` (`wc_get_page_permalink( 'myaccount' )`), que muestra el formulario de acceso de WooCommerce. |
| N2 | Un deportista sin permisos de gestor que entra en `/wp-admin/` va a `/mi-cuenta/`. Se mantienen las excepciones actuales: gestores (`MemberRoles::can_use_admin()`) y `admin-ajax.php`. |
| N3 | Al cerrar sesión desde la web del club, el socio va a la portada (`home_url( '/' )`). Afecta al «Cerrar sesión» de Mi cuenta (filtro `woocommerce_logout_default_redirect_url`) y al de la plantilla antigua. No cambia el cierre de sesión de la web de reservas (`sulayr-reservas`, `CrossSite::logoutUrl()`), que ya tiene su propio destino. |
| N4 | Ningún código del plugin vuelve a enviar a `/iniciar-sesion/` ni a `/perfil-deportista/`. Las redirecciones de `page-user-login.php`, `page-user-profile.php` y `redirect_after_login()` pasan a `/mi-cuenta/`. |
| N5 | Las URLs se construyen con `home_url()` o `wc_get_page_permalink()`, nunca con `site_url()`, y siempre con barra final. |
| N6 | Tras el despliegue en PROD, las páginas «Iniciar sesión» y «Perfil de deportista» se pueden pasar a borrador. Con eso, las plantillas `page-user-login.php` y `page-user-profile.php`, `templates/parts/content-user-menu.php` y `CustomTemplates` quedan sin uso: se valorará quitarlos en una limpieza aparte, sin hacerlo en esta spec. |

## 3. Criterios de aceptación

1. Un socio pide restablecer la contraseña, la cambia y pulsa «Acceder»: llega a `/mi-cuenta/` y puede iniciar sesión.
2. Un deportista sin rol de gestor escribe `/wp-admin/`: llega a `/mi-cuenta/`. Un gestor sigue entrando en wp-admin.
3. «Cerrar sesión» en Mi cuenta lleva a la portada, con la sesión cerrada.
4. El cierre de sesión desde la web de reservas sigue igual.
5. `grep -rn "TEMPLATE_LOGIN\|TEMPLATE_MY_PROFILE" src templates` no devuelve ninguna redirección activa a esas páginas.
6. Con las dos páginas en borrador (en local), los criterios 1 a 3 se cumplen igual y ninguno acaba en 404.

## 4. Fuera de alcance

- Borrar las plantillas y las páginas antiguas (N6).
- El inicio de sesión normal: ya lleva a `/mi-cuenta/` (`redirect_after_login()` y `WooCommerceIntegration::redirect_athlete_to_my_account()`).
- La web de reservas.

## 5. Notas de implementación (29 de diciembre de 2026)

- **Destino único.** `UserService::account_url()` devuelve la URL de Mi cuenta (`wc_get_page_permalink( 'myaccount' )` o, sin WooCommerce, `home_url( '/mi-cuenta/' )`). La usan el enlace «Acceder» (N1), la entrada en wp-admin (N2), `redirect_after_login()` y las dos plantillas antiguas (N4).
- **Cierre de sesión (N3).** `UserService::logout_redirect_url()`, en el filtro `woocommerce_logout_default_redirect_url`. El plugin del club solo está activo en el blog 1, así que no afecta a la web de reservas.
- **Rutas antiguas.** `CustomTemplates` ya no guarda URLs, solo el archivo y el nombre de cada plantilla. En `content-user-menu.php`, el enlace al perfil también lleva a Mi cuenta.
- **Pruebas.** `tests/wp/check-access-redirects.php` (N1 a N4). En el navegador, los seis criterios con un socio y con un gestor, con las dos páginas publicadas y en borrador. El cierre de sesión de reservas se comparó con el código anterior: mismo destino, tanto si se entra directamente como desde el club.
- **Aspecto del acceso (pedido el 29 de diciembre de 2026, aparte de N1 a N6).** Sin sesión, Mi cuenta muestra el acceso y las pantallas de contraseña perdida en una tarjeta centrada de 400 px, parecida a la de la página antigua y con la marca Sulayr. Solo CSS, al final de `profile-bento.css` del tema hijo `ct-sulayr-theme`; con la sesión iniciada no cambia nada.
- **Comprobado en staging y PROD el 29 de diciembre de 2026.** Los destinos de N1 a N3 en los dos servidores, sin escribir datos: los 80 deportistas sin rol de gestor van a Mi cuenta y los 3 gestores entran en wp-admin. En staging, además, acceso, wp-admin y cierre de sesión con una cuenta de gestor, también desde reservas.
- **Limpieza de N6 (29 de diciembre de 2026, pedida por el usuario).** Se borraron `page-user-login.php`, `page-user-profile.php`, `parts/content-user-menu.php`, `CustomTemplates` y `TemplatesManager`, los estilos `.user-login-page` y la redirección `redirect_old_athlete_pages_to_wc()`, que solo servía a esas páginas. Las notas anteriores sobre esos archivos describen el código de antes de la limpieza. Las dos páginas siguen en borrador; si se volvieran a publicar, saldrían vacías, sin formulario. Probado en local: PHPUnit, las pruebas con WordPress del plugin y, en el navegador, el acceso y todas las secciones de Mi cuenta.

## 6. Pasos tras el despliegue en PROD

1. En el wp-admin del club, LiteSpeed Cache → Caja de herramientas → Purgar → «Purgar todo».
2. Comprobar los criterios 1 a 3 en PROD con las dos páginas todavía publicadas.
3. Páginas → Todas las páginas: en «Iniciar sesión» y en «Perfil de deportista», Edición rápida → Estado: Borrador → Actualizar. No borrarlas (N6).
4. Purgar todo otra vez y comprobar que `/iniciar-sesion/` y `/perfil-deportista/` dan 404 y que `/mi-cuenta/` y `/mi-cuenta/perfil-deportista/` siguen funcionando.

Pasos hechos el 29 de diciembre de 2026. Con la limpieza de N6 desplegada, volver a publicar las dos páginas ya no sirve de marcha atrás: hay que restaurar también el código con `scripts/deploy.sh prod --rollback ID`.
