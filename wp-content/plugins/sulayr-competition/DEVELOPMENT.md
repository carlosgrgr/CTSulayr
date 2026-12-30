# Sulayr Competition — referencia técnica

Plugin del calendario de competiciones y los objetivos de temporada. Implementa `docs/club/SPEC-CALENDARIO-COMPETICIONES.md`, que manda sobre este documento.

**Estado (12 de diciembre de 2026):** fases 1 a 5 hechas y probadas en local. En `main`, staging y PROD desde ese día. Calendario de todos los deportistas y colores de las categorías (K50 a K55): hechos el 27 de diciembre de 2026 (rama `calendario-panel-y-colores`); en `main` (`93b116df8`), staging y PROD desde ese día. Calendario del entrenador (K56 a K66): en `main` (`d1354bb3a`), staging y PROD desde el 30 de diciembre de 2026, aceptado por el club; la cuadrícula en el móvil, en `main` (`9a5ecf399`) desde ese mismo día, igual que las etiquetas Open Graph (`b01383692`).

## Dependencia del club

- Arranca en `plugins_loaded` con prioridad 20, después de `club-triatlon-sulayr`. `Plugin::club_is_ready()` comprueba las clases del club y `MemberMailer::send_html()`. Si falta algo, solo pinta un aviso en wp-admin.
- No lleva la cabecera `Requires Plugins`: WordPress impediría desactivar el club, y el criterio 12 pide un aviso.
- Se activa solo en el blog 1. No llama a `switch_to_blog()`.
- Usa estos puntos de extensión del club, que son genéricos (spec §9.3):

| Gancho | Para qué |
|---|---|
| `sulayr_admin_access_caps` (filtro) | Que el gestor deportivo entre en wp-admin |
| `sulayr_manager_roles` (filtro) | Su casilla en la ficha de usuario |
| `sulayr_manager_admin_url` (filtro) | A dónde lleva «Gestión del club» |
| `sulayr_member_page_links` (filtro) | «Objetivos de temporada» en la ficha del socio |
| `MemberMailer::send_html()` | Emails con la marca y registro en `MemberLog` |
| `sulayr_ranking_competition_form` (acción) | Pintar el desplegable del calendario |
| `sulayr_ranking_competition_saved` (acción) | Guardar el enlace |
| `sulayr_ranking_results_saved` (acción) | Enviar los emails de resultado |
| `sulayr_member_anonymize` (acción) | Borrar las marcas y el token. El club aún no lo lanza |

## Clases

| Clase | Responsabilidad |
|---|---|
| `Calc\*` | PHP puro, sin WordPress: `MarkState` (estado), `CsvParser`, `CsvDiff`, `DeadlineNotices`, `IcsCalendar`, `MonthGrid` (cuadrícula del mes), `CategoryPalette` (paleta y qué categoría gana), `Dates`, `Text` |
| `Competitions`, `Competition`, `CompetitionPostType` | CPT `sulayr_competition`, metas y lectura |
| `CategoryStyles` | Color y orden de las categorías (metas de término), colores iniciales, leyenda y puntos |
| `CompetitionChanges` | Qué pasa con las marcas al cambiar la fecha, el cierre o la cancelación |
| `Marks` | Única puerta a la tabla de marcas. Las acciones `*_own` son del deportista y comprueban el dueño y los plazos |
| `Assignments` | Marcas del club (K14). Junta los cambios y `finish()` envía un email por socio |
| `CalendarData` | Filas listas para pintar: marca, competición, resultado y estado, leídos en bloque |
| `Ranking`, `RankingLink`, `ResultNotices` | Lectura del ranking, desplegable y email de resultado |
| `DailyTask` | Avisos de inscripción y resultados pendientes, a las 09:10 |
| `CoachLink`, `Front\CoachCalendar`, `Calc\CoachView` | Calendario del entrenador (spec §19): clave del enlace, página y reglas puras (temporadas y campos que se pueden ver). Plantillas `coach*.php`, `coach.css` y `coach.js` |
| `IcsFeed`, `Front\UpcomingShortcode` | iCal y `[sulayr_proximas_pruebas]` |
| `Front\SeasonShortcode` | Calendario público `[sulayr_calendario_competiciones]` (spec §20). Plantillas `season*.php`, `season.css` y `season.js` |
| `Roles`, `Roster` | Capacidad y rol; quién sale en el calendario |
| `Settings`, `Mailer`, `Log`, `Privacy`, `Schema`, `Labels`, `Clock` | Ajustes, envío, registro, anonimización, tablas, textos y fecha |
| `Front\*` y `templates/` | Pestaña de Mi cuenta |
| `Admin\*` | Pantallas de Competiciones. `CalendarPage` es el calendario de todos los deportistas y comparte `templates/month.php` y `calendar.css` con Mi cuenta; `CategoryFields`, el color y el orden en Categorías |

## Reglas que no hay que romper

- **Permisos con la capacidad**, nunca con el rol: `sulayr_manage_calendar`. «Ajustes» y «Ejecutar ahora» piden `manage_options`; «Importar resultados», `sulayr_manage_ranking`.
- **La fecha sale de `Clock`.** `Clock::use_today()` la simula en las pruebas.
- **El estado no se guarda.** Lo calcula `MarkState` cada vez, y el resultado del ranking se lee, no se copia.
- **El color es de la categoría, nunca del estado** (K51). Llega al CSS en el atributo `style`, como `--cat` y `--cat-tint` (`CategoryStyles::css()`). El estado se pinta con `Labels::state_badge()`: icono y texto. Guarda el color con `CategoryStyles::save()`, que vacía la caché de la petición. Un color nuevo se añade en `CategoryPalette::COLORS` y en `CategoryStyles::color_names()`; no quites ni renombres una clave, porque está guardada en las categorías.
- **Los deportistas van por nombre** (K54). `Roster::members()` y `section()` ya vienen ordenados; para otra lista, `Roster::by_name()`.
- **Los emails salen una vez.** Cada aviso marca su columna solo si `wp_mail()` devuelve `true`; si falla, lo repite la tarea diaria. La tarea corre con `GET_LOCK`.
- **El email de resultado** no sale si la marca se creó después de la última publicación, aunque se enlace más tarde. El registro (`result_email`) evita repetirlo al quitar y volver a poner la marca.
- **El token iCal** se guarda tal cual (`sulayr_calendar_ics_token`) y solo lo ve su dueño. No lo pongas en el registro ni en wp-admin. Se compara con `hash_equals()`, porque MySQL no distingue mayúsculas. Al anonimizar se borra y queda su SHA-256, para que el calendario salga vacío y no con error.
- **Calendario del entrenador (K56 a K66).** La página es pública para quien tenga el enlace, y nada de K62 puede llegar a ella:
  - Las plantillas `coach*.php` solo reciben `CoachCalendar::data()`. Un campo nuevo de la marca pasa por `CoachView::mark()`; nunca les pases marcas, resultados ni usuarios. No uses ahí `Labels::badge()`, `result()` ni `short_result()`.
  - Quién sale lo decide `Roster::for_season()`, que sin el servicio de la sección no devuelve a nadie. `section()` devuelve a todos: no la uses ahí.
  - No llames a `wp_head()`, `wp_footer()` ni al tema: los códigos de seguimiento registrarían la clave, que va en la dirección.
  - La clave (`sulayr_competition_coach_token`) no va nunca al registro. `serve()` responde en `parse_request`, también el 404, antes del tema y de las redirecciones de WordPress a direcciones parecidas.
  - Las etiquetas Open Graph no llevan `og:url`, porque tendría la clave, ni datos de deportistas. La imagen es `assets/img/coach-share.png`.
  - La regla de reescritura se refresca sola al subir `CoachCalendar::RULES_VERSION`.
- **Calendario público (K67 a K71).** `SeasonShortcode` no lee marcas, resultados ni usuarios, y así debe seguir. Su CSS va siempre bajo `.sulayr-season` o `.ss-dialog`, porque convive con el tema; `coach.css` no se puede cargar ahí. La página queda en la caché de LiteSpeed con la etiqueta `SeasonShortcode::CACHE_TAG`, que se vacía al cambiar una competición o una categoría. Quien escriba competiciones debe acabar en `CompetitionChanges::process()`, que lanza `sulayr_competition_changed`.
- **Formularios del deportista:** a la misma página, con nonce. No usan `admin-post.php`, porque los deportistas no entran en wp-admin.
- **Esquema:** `Schema`, con `dbDelta` y la opción `sulayr_competition_db_version`.
- **CSS y JS** con `Plugin::asset_version()`: PROD los guarda en caché siete días.

## Pruebas

```bash
cd wp-content/plugins/sulayr-competition/tests && composer install && vendor/bin/phpunit
cd /var/www/html/CTSulayr
for n in 1 2 3 4 5 6 7 8; do wp eval-file wp-content/plugins/sulayr-competition/tests/wp/check-phase-$n.php; done
```

Los scripts de WordPress son solo para local. Crean y borran sus datos e interceptan los emails. `tests/` no se sube a PROD.

Las fases van una detrás de otra: usan los mismos usuarios de prueba. La 7 también abre la página del entrenador por HTTP en la web local.

El 30 de diciembre de 2026, con el calendario público: 51 pruebas PHPUnit y 368 comprobaciones con WordPress (95, 49, 35, 43, 29, 41, 56 y 20), en verde.

El 30 de diciembre de 2026, con el calendario del entrenador: 50 pruebas PHPUnit y 345 comprobaciones con WordPress (95, 49, 35, 43, 29, 41 y 53), en verde. Ese día, con las etiquetas Open Graph, la fase 7 pasa a 56.

El 28 de diciembre de 2026, con la paleta de 15 colores: las mismas pruebas, en verde.

El 27 de diciembre de 2026: 43 pruebas PHPUnit y 292 comprobaciones con WordPress (95, 49, 35, 43, 29 y 41), en verde.

El 12 de diciembre de 2026: 38 pruebas PHPUnit y 251 comprobaciones con WordPress (95, 49, 35, 43 y 29), en verde. Se ejecutaron con PHP 8.5, el mínimo del plugin y la versión de local, staging y PROD desde ese día. El código de las fases 1 a 5 se escribió para PHP 7.4 y no hace falta reescribirlo.

## Pendiente

- `MemberLog` enseña la clave del email (`calendar_assigned`…) y no un nombre en español: la lista de nombres del club no admite añadidos.
- El gancho `sulayr_member_anonymize` no se lanza hasta P1 de la spec de protección de datos.
- El manual del gestor no tiene capturas.
