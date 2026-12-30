# Pruebas manuales — Calendario de competiciones

Criterios de aceptación de [SPEC-CALENDARIO-COMPETICIONES.md](../SPEC-CALENDARIO-COMPETICIONES.md), sección 15. Se marcan solo cuando se han hecho de verdad.

## Lo que ya está comprobado en local (12 de diciembre de 2026)

- **PHPUnit del plugin nuevo:** 38 pruebas (estados, CSV, comparación, avisos e iCal).
- **Con WordPress** (`tests/wp/`): fase 1, 95 comprobaciones; fase 2, 49; fase 3, 35; fase 4, 43; fase 5, 29.
- **Plugin del club, sin regresiones:** 132 pruebas PHPUnit y sus 6 scripts de WordPress, sin fallos.
- **Navegador:** Chromium sin interfaz, a 1280 y a 390 px, con usuarios de prueba y los emails interceptados. No se ha probado en un móvil real, ni en Safari ni en Firefox.

- **Con el calendario real (12 de diciembre de 2026):** importado en local el [calendario provisional 2027 de la FATRI](calendario-fatri-2027-provisional.csv) (PDF del 9 de diciembre de 2026): las 107 filas del calendario completo y, después, las 68 del archivo actual, sin menores: todas nuevas, 0 errores y, al repetir, todas «Sin cambios». Después, 55 comprobaciones en el navegador con deportistas ficticios y fechas simuladas: objetivos, avisos, resultados del ranking, cambio de fecha, cancelación, iCal y bloque público. Las capturas están en [presentacion-sulayr-competition.html](presentacion-sulayr-competition.html), el resumen no técnico para la junta. Los datos de ejemplo se borraron al terminar.

### Calendario de todos los deportistas y colores (27 de diciembre de 2026)

- **PHPUnit:** 43 pruebas. **Con WordPress:** fases 1 a 5 sin regresiones y `check-phase-6.php`, 41 comprobaciones (3 del orden por nombre). Plugin del club: 140 pruebas PHPUnit y `check-gestion-socios-fase3.php`, sin fallos.
- **Navegador:** Chromium sin interfaz, a 1440 y a 390 px, con usuarios de prueba: mes y lista del panel, categorías (cambiar color y orden), listado de competiciones, calendario del socio, orden de «Asignar deportistas» y enlace de la ficha del socio. El bloque público, solo con el script.
- **Cuatro colores más (28 de diciembre de 2026):** azul marino, turquesa, granate y lavanda (15 en total). PHPUnit y las fases 1 a 6 sin regresiones; en el navegador, una categoría guardada con un color nuevo. En staging y PROD desde ese día (copias `20261228-115727` y `20261228-115859`), con la paleta y los colores ya elegidos comprobados con WP-CLI.
- **Orden por nombre en todos los listados:** en staging y PROD desde el 27 de diciembre de 2026 (copias `20261227-201524` y `20261227-201640`), con el orden de cuatro listados comprobado en los dos servidores con WP-CLI. En local, además de lo anterior, `check-ranking.php` y los tres `check-gestion-socios*.php` del club, sin fallos.
- **Staging y PROD (calendario y colores):** desplegado el 27 de diciembre de 2026 (copias `20261227-195747` y `20261227-195951`). Comprobado en los dos servidores con WP-CLI, sin escribir datos: calendario en mes y lista, colores iniciales, orden por nombre y enlace de la ficha. Revisado y aceptado por el club en PROD el 28 de diciembre de 2026, igual que el orden por nombre.

### Calendario para el entrenador (30 de diciembre de 2026)

Criterios de la sección 19.5 de la spec, en local:

- **PHPUnit:** 50 pruebas. **Con WordPress:** fases 1 a 6 sin regresiones y `check-phase-7.php`, 53 comprobaciones.
- **Criterios 1 a 7, 9, 10 y 12:** con el script, que también abre la página por HTTP sin sesión. El 2, además, en el navegador.
- **Criterios 8 y 11:** en Chromium sin interfaz, a 1366 y a 360 px, con y sin JavaScript. También el detalle con el teclado y «Crear», «Copiar», «Regenerar» y «Desactivar» con un gestor deportivo.
- **Sin comprobar:** móvil real, Safari y Firefox.
- **Staging y PROD:** desplegado el 30 de diciembre de 2026 (copias `20261230-111805` y `20261230-111952`), tras probarlo el club en local. Con WP-CLI, sin escribir datos: regla de la dirección, 404 sin enlace y nadie sin el servicio de la sección; en staging, además, con un servicio elegido solo en memoria, 48 deportistas y nada de K62. Por HTTP en PROD, con LiteSpeed activo y una clave no válida: 404, las cabeceras de 19.2, sin caché y sin códigos de seguimiento. Después, con el servicio elegido y el enlace real: 200 en dos lecturas seguidas, ninguna servida desde la caché de LiteSpeed, con las mismas cabeceras. Aceptado por el club en PROD ese día.
- **Cuadrícula también en el móvil (K63, 30 de diciembre de 2026):** a 360 px, los 12 meses, uno por fila, sin salirse de la pantalla, y el detalle al pulsar un día; `check-phase-7.php` sin fallos. En staging y PROD desde ese día (`main` `9a5ecf399`, copias `20261230-114542` y `20261230-114642`), comprobado en PROD con el enlace real.
- **Previsualización al compartir (30 de diciembre de 2026):** `check-phase-7.php`, 56 comprobaciones. En staging y PROD desde ese día (`main` `b01383692`, copias `20261230-115214` y `20261230-115303`). En PROD, con el enlace real, las etiquetas y la imagen responden y no llevan la clave. Sin ver en WhatsApp.

### El CSV de la FATRI

- El PDF tiene 100 pruebas con fecha. El archivo lleva 61, en 68 filas: 7 ofrecen dos distancias y van en dos filas (K49).
- Por decisión del club, por ahora no están las 36 pruebas de menores ni las 3 jornadas JJDDMM de Sevilla.
- No está el XVIII Duatlón Cros Balneario de Marmolejo (Jaén): el PDF no le pone fecha.
- El PDF no trae cierres de inscripción ni enlaces. Sin el cierre no hay avisos: hay que completarlos.
- «Lugar» es la provincia. «Olímpica» es `estandar`; «Corta», «TRI77», «Multiprueba» y «-» van sin distancia.

«Script» quiere decir comprobado con los scripts de `tests/wp/`; «navegador», visto en las pantallas.

**Staging y PROD:** el club desplegó y comprobó los dos el 12 de diciembre de 2026 y dio todo por correcto, sin anotar el resultado criterio a criterio. Por eso las columnas dicen «Sin detalle». El criterio 10 sí está confirmado en PROD.

| Nº | Criterio (resumen) | Local | Staging | PROD |
|---|---|---|---|---|
| 1 | Importar 15 filas, repetir, cambiar una fecha, dudosas y celdas vacías | Script. En el navegador, la subida y la simulación | Sin detalle | Sin detalle |
| 2 | El socio activo añade, prioriza y quita; el de baja no ve la pestaña y conserva sus marcas | Script. En el navegador, la parte del socio activo | Sin detalle | Sin detalle |
| 3 | El club marca lo que el socio ya tenía y luego lo quita | Script. En el navegador, la asignación | Sin detalle | Sin detalle |
| 4 | «La hice» desde el día de la prueba; «Sin confirmar» al día siguiente; plazo hasta el 30 de enero | Script, con fechas simuladas. En el navegador, «La hice» y el globo | Sin detalle | Sin detalle |
| 5 | Resultado del ranking en el calendario, corrección al momento y un solo email | Script, guardando con el formulario del ranking y con un fallo provocado. En el navegador, el enlace, la posición, los puntos y un DNF | Sin detalle | Sin detalle |
| 6 | Quien no sale en los resultados conserva su estado | Script | Sin detalle | Sin detalle |
| 7 | Avisos 5 días antes y el día del cierre, sin repetir | Script, con la tarea ejecutada dos veces. En el navegador, «Ejecutar ahora» | Sin detalle | Sin detalle |
| 8 | Cancelar tacha, avisa y la saca del resumen y del bloque público; con marcas no se borra | Script | Sin detalle | Sin detalle |
| 9 | «Quién va» con todos los nombres y fotos, sin tipo, prioridad ni nota | Script y navegador | Sin detalle | Sin detalle |
| 10 | Suscripción iCal en Google Calendar, «Copiar enlace» y «Regenerar» | Script y navegador: copiar, regenerar, el enlace viejo da 404 y las cabeceras. | No se puede: staging tiene contraseña | Comprobado por el club (12 de diciembre de 2026) |
| 11 | El gestor deportivo solo ve Competiciones, sin «Importar resultados» | Script y navegador. WordPress enseña además «Escritorio» y «Perfil» a cualquiera que entra en wp-admin | Sin detalle | Sin detalle |
| 12 | Sin el plugin del club, solo un aviso | Navegador y HTTP: portada, Mi cuenta, wp-admin y la ruta iCal, sin errores | Sin detalle | No hacerlo en PROD |
| 13 | Aplazar a una fecha futura devuelve «Hecha» a «Pendiente» | Script | Sin detalle | Sin detalle |
| 14 | Dos pruebas con el mismo enlace y distinto nombre | Script | Sin detalle | Sin detalle |

## Comprobaciones manuales

Hacen falta un administrador, un gestor deportivo, un gestor de ranking y dos socios activos, uno con la sección de competición. En staging los emails no salen: mira el registro de cambios del socio, área «comunicaciones».

### Gestor deportivo

1. Administrador: **Usuarios** → ficha → **Roles adicionales del club** → **Gestor deportivo** → **Actualizar usuario**.
2. Con esa cuenta, **Mi cuenta → Gestión del club** lleva a **Competiciones**. No salen Socios, Ranking, «Importar resultados» ni Ajustes.
3. **Importar CSV**: descarga el CSV de ejemplo, súbelo, revisa la simulación (15 nuevas) y aplica. Súbelo otra vez: todo «Sin cambios». El CSV lleva pruebas inventadas: en PROD usa uno real.
4. Cambia una fecha en el CSV y súbelo: sale en «Cambiadas», con el antes y el después.
5. **Asignar deportistas**: marca a dos socios como Objetivo, prioridad A y con una nota. Cada uno recibe un email.
6. **Objetivos de temporada**: ordena por columnas, entra en un deportista, cambia una marca y quita otra. Recibe un solo email con todo.
7. Cancela una competición con marcas. Sale tachada, llega el email y no deja borrarla.
8. **Registro**: filtra por competición, socio y autor.

### Deportista (ordenador y móvil)

1. **Calendario**: añade dos competiciones, pon prioridad a una y quita la otra.
2. En una del club no puede cambiar el tipo, la prioridad ni la nota, ni quitarla.
3. Cambia entre **Lista** y **Mes**, y de temporada.
4. En una competición con cierre en los próximos 5 días sale la franja y el globo. Pulsa **Ya estoy inscrito**: desaparecen.
5. En una ya pasada, **La hice** la marca con ✓ y **No la hice**, con ✕.
6. **Quién va**: nombres y fotos, sin más datos.
7. Nada obliga a desplazar la pantalla en horizontal, salvo la cuadrícula si hiciera falta.

### Ranking

1. Gestor de ranking: en una competición pasada del calendario, **Importar resultados** abre la importación del ranking.
2. Al guardar la competición del ranking, abajo sale **Competición del calendario** con la propuesta. Compruébala y guarda en borrador: ningún email.
3. Publica: cada deportista que la tenía marcada y tiene resultado recibe **un** email.
4. Corrige un resultado y guarda: el calendario cambia y no llega otro email.

### iCal (solo en PROD)

1. **Calendario → En tu calendario del móvil → Copiar enlace**.
2. Google Calendar en el ordenador: **Otros calendarios → + → Desde URL**. También en un iPhone: **Ajustes → Calendario → Cuentas → Añadir cuenta → Otra → Calendario suscrito**.
3. Salen las competiciones, y el cierre de inscripción de las que no tienen «Ya estoy inscrito». Google puede tardar horas en refrescar.
4. **Regenerar**: el enlace viejo deja de funcionar.
5. Los enlaces de ayuda de Google Calendar, iPhone y Outlook abren la página correcta en otra pestaña. Esto se puede probar también en staging.

### Bloque público

1. En una página, `[sulayr_proximas_pruebas limite="5"]` y otro con `categoria="circuito-andaluz"`.
2. Sin iniciar sesión se ve «Van N del club» y ningún nombre. Si la página está en caché, los cambios tardan en verse.
