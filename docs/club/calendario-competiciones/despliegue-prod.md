# Despliegue en PROD — Calendario de competiciones

Proceso para subir con FileZilla el calendario de [SPEC-CALENDARIO-COMPETICIONES.md](../SPEC-CALENDARIO-COMPETICIONES.md). PROD no tiene SSH ni WP-CLI: todo se hace desde wp-admin.

Escrito el 12 de diciembre de 2026, antes de subirlo. **Estado: desplegado en staging y en PROD** el 12 de diciembre de 2026, desde `main` (`819ac6c38`), junto con el cambio del mínimo a PHP 8.5.

## Antes de empezar

0. **PHP 8.5.** En hPanel, la web tiene que usar PHP 8.5. Con una versión menor, los plugins propios avisan o no se activan.
1. **Código cerrado.** Mergea la rama en `staging`, prueba allí con [pruebas.md](pruebas.md) y después mergea en `main`. Despliega desde `main`.
2. **Comprueba que nada más cambia.** `git diff --stat <main anterior> main -- wp-content` tiene que dar solo los archivos de abajo.
3. **Copia de seguridad.** hPanel → Copias de seguridad (archivos y base de datos).
4. **No subas** `tests/`, `docs/` ni `wp-content/mu-plugins/`.

## Paso 1. Plugins que ya existen (primero)

Sobrescribe estos 10 archivos del plugin del club. Rutas relativas a `wp-content/plugins/club-triatlon-sulayr/`:

1. `src/Modules/Members/MemberRoles.php`
2. `src/Modules/Members/Join/MemberMailer.php`
3. `src/Modules/Members/Admin/ManagerAccess.php`
4. `src/Modules/Ranking/Admin/CompetitionEditPage.php`
5. `src/App/WpDependencies.php`
6. `src/Modules/Members/Admin/MembersMenu.php`
7. `src/Modules/Members/Receipts/Outstanding.php`
8. `src/Modules/Members/Receipts/ReceiptExport.php`
9. `src/Modules/Members/ServiceRoster.php`
10. `src/Services/CsvImporterService.php`

Y estos 2, en los que solo cambia el PHP mínimo de la cabecera. Rutas relativas a `wp-content/plugins/`:

1. `sulayr-reservas/sulayr-reservas.php`
2. `sulayr-scripts-manager/sulayr-scripts-manager.php`

`vendor/` no cambia.

Los 4 primeros del club añaden puntos de extensión y los otros 6 son del cambio a PHP 8.5: sin el plugin nuevo, la web se comporta igual. No hay archivos que borrar ni cambios de tablas.

Comprueba que **Socios** y **Ranking → Añadir competición** se abren, que **Socios → Exportar CSV** descarga el archivo y que la web de reservas carga.

## Paso 2. Subir el plugin nuevo

Sube la carpeta `wp-content/plugins/sulayr-competition/` **sin `tests/`**: `sulayr-competition.php`, `src/`, `templates/` y `assets/`. Espera a que termine la cola y mira que no haya «Transferencias fallidas». Hasta que se active, no hace nada.

## Paso 3. Activarlo solo en el blog 1

1. Entra en `https://clubtriatlonsulayr.com/wp-admin/plugins.php`, el escritorio **del club**.
2. **Sulayr Competition → Activar**.

**No uses** «Mis sitios → Administrador de la red → Plugins → Activar para la red», ni lo actives en el sitio de reservas.

Al activarlo:

- se crean las tablas `wp_sulayr_competition_marks` y `wp_sulayr_competition_log`;
- se crea el rol «Gestor deportivo», y reciben `sulayr_manage_calendar` ese rol, los administradores y el gestor de ranking;
- se crean las 5 categorías iniciales;
- se programa la tarea diaria de las 09:10;
- sale la pestaña **Calendario** en Mi cuenta de los socios activos y congelados.

Si sale el aviso de que necesita el plugin del club «activo y actualizado», falta algún archivo del paso 1.

La pestaña se ve desde ese momento, todavía sin competiciones. Haz el paso 4 seguido.

## Paso 4. Configurar

1. **Competiciones → Ajustes** (solo administradores): días de preaviso (5), servicio de la sección de competición y textos de los emails. El servicio tiene que ser «Competición»; si sale «Ninguno», elígelo.
2. **Usuarios** → ficha → **Roles adicionales del club** → **Gestor deportivo**.
3. **Competiciones → Importar CSV** con [calendario-fatri-2027-provisional.csv](calendario-fatri-2027-provisional.csv), el calendario de la FATRI sin las pruebas de menores: la simulación da 68 nuevas y 0 errores. El CSV de ejemplo tiene pruebas inventadas: no lo apliques en PROD.
4. Opcional: pon `[sulayr_proximas_pruebas]` en una página.

## Paso 5. Comprobar

Lo mínimo, con [pruebas.md](pruebas.md):

1. Como socio: **Mi cuenta → Calendario** se abre, deja añadir una competición y se ve bien en el móvil. Si da 404, entra en **Ajustes → Enlaces permanentes** y pulsa **Guardar cambios**.
2. Como gestor deportivo: ve Competiciones y no ve Socios, Ranking ni Ajustes.
3. **Ajustes → Ejecutar ahora** termina sin error. **Envía emails de verdad** a quien tenga una marca con el cierre cerca.
4. Suscribe un iCal en Google Calendar. Abre el enlace en una ventana privada antes y después de cambiar una marca: el cambio sale al momento. Si no, excluye `/wp-json/sulayr-competition/` de la caché del hosting.
5. Al día siguiente, **Ajustes → Tarea diaria** muestra una ejecución nueva.

## Si algo falla

**Plugins → Sulayr Competition → Desactivar**. Desaparecen la pestaña, el menú y la tarea. Las tablas, las competiciones y las marcas se quedan, y vuelven al activarlo. Si wp-admin no abre, renombra la carpeta del plugin con FileZilla. No hace falta deshacer el paso 1.

## Después

Actualiza ese mismo día el estado en `docs/FASES.md`, `docs/PRIORIDADES.md`, la spec, `AGENTS.md`, el `DEVELOPMENT.md` del plugin y este documento.

Añade «calendario de competiciones» al registro de actividades de tratamiento (spec de protección de datos, §8.1). Conviene tenerlo antes de abrirlo a los socios.

## Registro del despliegue

- **Staging, 12 de diciembre de 2026:** archivos subidos desde la rama `staging`, plugin activado y CSV sin menores importado. Ajustado y comprobado por el club ese día.
- **PROD, 12 de diciembre de 2026:** pasos 1 a 5 hechos y comprobados por el club, también el enlace iCal: el cambio sale al momento y no hace falta excluir nada de la caché.
- **Pendiente:** ver el 13 de diciembre, después de las 09:10, la primera ejecución de la tarea diaria (paso 5.5), y añadir el calendario al registro de actividades de tratamiento.
