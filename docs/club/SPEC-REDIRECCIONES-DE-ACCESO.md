# SPEC — Redirecciones de acceso del socio

**Proyecto:** Club Triatlón Sulayr / plugin `club-triatlon-sulayr`
**Estado:** Definida el 17 de diciembre de 2026 (decisiones N1 a N6). Sin implementar.
**Origen:** hallazgos #3 y #6 de [auditoria-seo.md](auditoria-seo.md).

## 1. Problema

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
