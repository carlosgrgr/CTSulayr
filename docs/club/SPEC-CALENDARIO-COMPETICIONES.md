# SPEC — Calendario de competiciones y objetivos de temporada

**Proyecto:** Club Triatlón Sulayr / plugin nuevo `sulayr-competition`, que depende de `club-triatlon-sulayr` (web del club, blog 1)
**Estado:** Definida el 11 de diciembre de 2026. Decisiones K1 a K48 tomadas con el club ese día (sección 2). Revisada el 12 de diciembre de 2026 contra el código del plugin del club: se añade K49 y se corrigen el enlace iCal, el email de resultado, la reimportación del CSV, los cambios de fecha, el cierre de temporada, los permisos de «Importar resultados» y el reparto de las fases 1 y 2. No quedan preguntas abiertas. **Implementadas las fases 1 a 5** el 12 de diciembre de 2026 y probadas en local (sección 17). **En `main`, staging y PROD desde ese día.** Ampliada el 27 de diciembre de 2026 con el calendario de todos los deportistas y los colores de las categorías (K50 a K55, sección 18), hechos el 27 de diciembre de 2026 (rama `calendario-panel-y-colores`); en `main` (`93b116df8`), staging y PROD desde ese día. Orden por nombre en todos los listados (K54, ampliada): hecho el 27 de diciembre de 2026 (rama `orden-por-nombre`); en `main` (`6578e5258`), staging y PROD desde ese día. Calendario anual para el entrenador (K56 a K66, sección 19): hecho el 30 de diciembre de 2026 (rama `feature/public-comp-calendar`) y revisado por el club en local; en `main` (`d1354bb3a`), staging y PROD desde ese día. Aceptado por el club en PROD ese día, con el servicio de la sección elegido y el enlace creado. Prioridad 8 de [PRIORIDADES.md](../PRIORIDADES.md).
**Fecha:** 11 de diciembre de 2026

El club carga cada temporada las competiciones del calendario de la Federación Andaluza de Triatlón (FATRI). Cada deportista marca en su perfil las competiciones que quiere hacer, y el club le marca las que son objetivo o las que se han pactado con él (bonificaciones, primas). Todo aparece en la pestaña «Calendario» de Mi cuenta, en lista y en cuadrícula mensual. Cuando la competición pasa, se marca si se hizo (con su resultado del ranking interno, si lo hay), si no se confirmó o si no se terminó (con las siglas de la FATRI). Es la hoja de ruta del deportista, de la sección de competición o no.

Esta spec no modifica [SPEC-RESERVAS.md](../reservas/SPEC-RESERVAS.md) ni el plugin `sulayr-reservas`. Añade al plugin del club unos pocos puntos de extensión genéricos (sección 9.3), pero no cambia ninguna decisión de [SPEC-RANKING-INTERNO.md](SPEC-RANKING-INTERNO.md) ni de [SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md](SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md).

---

## 1. Lo que ya existe y cómo encaja

Comprobado el 11 de diciembre de 2026 sobre la rama `claude/happy-knuth-z8s0ss` (igual que `main` en el plugin del club).

- **Competiciones del ranking.** El ranking interno tiene su propia tabla, `sulayr_ranking_competitions` (nombre, `race_date`, `season` = año natural (R5), lugar, `modality`, `distance`, `format`, `status` `borrador`/`publicada`, bonificación por interés). Solo tiene las competiciones en las que han competido socios. Sus resultados (`sulayr_ranking_results`) guardan un `status` por socio: `finalizado`, `dnf`, `dsq`, `dns` o `nc` (`Ranking\Calc\Keys::STATUSES`). Las listas cerradas de modalidad y distancia están en `Keys::MODALITIES` y `Keys::DISTANCES`.
- **El ranking no lanza ganchos** al guardar competiciones ni resultados, y «Añadir/Editar competición» (`Ranking\Admin\CompetitionEditPage`) no tiene puntos de extensión. La importación de resultados (`Ranking\Admin\ImportPage`) abre ese mismo formulario ya rellenado.
- **Clasificación.** `RankingService::standings( $season )` es pública y devuelve la clasificación de la temporada (en caché).
- **Sección de competición.** Es el servicio Competición, que solo asigna un gestor de socios (spec de altas, sección 21). Los servicios vigentes de un socio salen de `MemberServices`. No se trata Competición como caso especial por su slug: el servicio de la sección se elige en los ajustes (K38).
- **Emails.** `Members\Join\MemberMailer::send()` lee asunto y cuerpo de `MemberSettings` por clave; `layout()`, `fill()` y `button()` son públicas. El registro del envío en `MemberLog` (área `comunicaciones`) es privado.
- **Acceso a wp-admin.** `MemberRoles::can_use_admin()` deja entrar en wp-admin, a pesar de WooCommerce, a quien tenga `manage_options` o una de tres capacidades fijas. No admite capacidades de otro plugin.
- **Anonimización.** La spec de protección de datos prevé el gancho `sulayr_member_anonymize` (`$user_id`), sin implementar todavía (P1).
- **Mi cuenta.** Las pestañas son endpoints de WooCommerce; las que ya existen usan URL en español (`mis-recibos`, `ranking-interno`).

---

## 2. Decisiones

### 2.1. Arquitectura y datos

| # | Decisión |
|---|---|
| K1 | Plugin aparte, `sulayr-competition` (namespace `SulayrCompetition\`, autoloader propio). Depende de `club-triatlon-sulayr`: si el club no está activo, muestra un aviso en wp-admin y no hace nada más. Se activa solo en el blog 1, como el club. |
| K2 | Mismas convenciones que el plugin del club: PHP 8.5 (cambiado con el club el 12 de diciembre de 2026, al pasar staging y PROD a esa versión; antes, 7.4), espacios, arrays cortos `[]`, condiciones Yoda, prefijo `SULAYR_COMPETITION_` en constantes. Textos de interfaz en español, código en inglés. Los assets y los handles usan el prefijo técnico `sulayr-calendar`. |
| K3 | Hay dos catálogos enlazados. Las **competiciones del calendario** (este plugin) son todas las pruebas de la FATRI de la temporada. Las **competiciones del ranking** (tabla del club) siguen como están. Una competición del ranking puede enlazarse con una del calendario (K28). |
| K4 | Las competiciones del calendario son el CPT `sulayr_competition`. Título = nombre. Campos: fecha, lugar, modalidad, distancia, fecha límite de inscripción, enlace FATRI, cancelada y competición del ranking enlazada (sección 3.1). |
| K5 | Las categorías (CTO Andalucía, Circuito andaluz, Circuito provincial…) son la taxonomía `sulayr_competition_category`, sin jerarquía y de selección múltiple. El gestor las edita. |
| K6 | La temporada no es una taxonomía: es el año natural de la fecha de la competición, igual que R5 del ranking. |
| K7 | Modalidad y distancia usan las listas cerradas del ranking (`Keys::MODALITIES`, `Keys::DISTANCES`) para que el enlace de K28 pueda proponer la competición por coincidencia. |
| K8 | Las marcas deportista ↔ competición van en una tabla propia (`sulayr_competition_marks`), no en metadatos. Una sola marca por deportista y competición (clave única). |
| K9 | Registro de cambios propio, que solo inserta (`sulayr_competition_log`), como `RankingLog`: quién pone o quita cada marca, cambios de tipo, prioridad, nota, inscripción y estado, cambios de fecha y cancelaciones. |

### 2.2. Quién y qué

| # | Decisión |
|---|---|
| K10 | Usan el calendario los socios con rol `athlete` y estado `active` o `congelado`. Los de baja no ven la pestaña; sus marcas se conservan y vuelven a aparecer si se reincorporan. |
| K11 | Capacidad nueva `sulayr_manage_calendar`, para los administradores, el gestor de ranking (`sulayr_ranking_manager`) y un rol nuevo, «Gestor deportivo» (`sulayr_sport_manager`, encima de `athlete`). Los permisos se comprueban con la capacidad, nunca con el rol. |
| K12 | Las marcas tienen dos orígenes: **del deportista** (la añade él) y **del club** (la pone un gestor). Las del club tienen un tipo cerrado, **Objetivo** o **Pactada** (bonificación o prima), y una nota opcional del gestor, que solo ven el deportista y los gestores. |
| K13 | Prioridad A/B/C opcional y sin valor por defecto. La pone el deportista en sus marcas y el gestor en las del club. Se muestra como insignia en la lista, la cuadrícula y el iCal. |
| K14 | Si un gestor marca una competición que el deportista ya tenía, la marca pasa a ser del club, y el deportista ya no puede quitarla. Si el gestor quita su marca y el deportista la tenía antes, vuelve a ser del deportista, con la prioridad que tenía antes; si no la tenía, la marca desaparece. |
| K15 | El deportista no puede quitar una marca del club ni cambiar su tipo, su prioridad o su nota. Sí puede marcar «Ya estoy inscrito» y «La hice» o «No la hice» en ellas. |
| K16 | Las primas solo se recogen con el tipo «Pactada» y la nota libre. El importe, la condición estructurada y su paso al monedero se dejan para más adelante (prioridad 9). |

### 2.3. Estados

| # | Decisión |
|---|---|
| K17 | Estados de una marca: **Pendiente** (neutro), **Hecha**, **Sin confirmar**, **No la hice** («No presentado»), **DNF / DSQ / DNS / NC** (con las siglas) y **Cancelada** (tachada). Desde K51 el estado se ve con un icono y su texto, sin color; donde esta spec dice «roja», son las no hechas o sin confirmar. Cómo se calcula: sección 4. |
| K18 | «La hice» y «No la hice» solo se pueden marcar desde el día de la competición. «Sin confirmar» empieza el día siguiente. Las de una temporada se pueden confirmar hasta el 30 de enero de la siguiente, para no perder las de final de diciembre. |
| K19 | Las siglas de la FATRI solo llegan desde los resultados del ranking. El resultado del ranking (de una competición del ranking enlazada y **publicada**) siempre manda sobre lo marcado a mano. |
| K20 | Si la competición del ranking enlazada está publicada pero el deportista no tiene resultado, su marca se queda como esté (a mano o «Sin confirmar»). No se deduce «No presentado» porque falte en el PDF. |
| K21 | Un gestor también puede marcar «Hecha» o «No la hice» por un deportista. |
| K22 | Una competición cancelada no se puede marcar como hecha, no se pone roja, no cuenta en el resumen y no sale en el shortcode público. |
| K23 | El deportista puede marcarse competiciones ya pasadas de la temporada actual para apuntar las que hizo. |
| K24 | Si a un socio se le acaba el servicio Competición a mitad de temporada, sus marcas del club se conservan. Un gestor las quita si hace falta. |

### 2.4. Pantallas

| # | Decisión |
|---|---|
| K25 | Pestaña de Mi cuenta «Calendario», endpoint `calendario`. Muestra un globo con un contador en el menú (avisos de inscripción abiertos + competiciones de la temporada actual sin confirmar). Arriba, el resumen de temporada; debajo, una franja con los avisos y sus acciones; luego la lista y la cuadrícula mensual, con selector de temporada (las pasadas en solo lectura, salvo la confirmación hasta el 30 de enero, K18). El contador incluye también las de la temporada anterior sin confirmar mientras dure ese plazo. |
| K26 | «Quién va»: en el listado y en la ficha de cada competición, los socios activos y congelados con sesión iniciada ven el nombre y la foto (`sulayr_user_photo`) de quienes la tienen marcada, igual que en el ranking (R16, R17). No se distingue el origen de la marca ni se enseña el tipo, la prioridad, la nota ni la inscripción. **Nadie puede ocultarse.** |
| K27 | wp-admin → menú «Competiciones»: Competiciones (con «Asignar deportistas» e «Importar resultados» en cada una), Importar CSV, Objetivos de temporada (lista y pantalla por deportista), Registro y Ajustes. Con la marca Sulayr (`.sulayr-brand`). |

### 2.5. Ranking

| # | Decisión |
|---|---|
| K28 | El enlace se elige en «Añadir/Editar competición» del ranking (también cuando llega rellenado desde la importación), con un desplegable «Competición del calendario» que pinta este plugin. El desplegable propone la del calendario con la misma fecha y el nombre más parecido. Se guarda en este plugin, como meta de la competición del calendario. Una competición del calendario se enlaza con una sola del ranking, y al revés (K49). |
| K29 | El plugin del club gana puntos de extensión genéricos, que no saben nada del calendario (sección 9.3). |
| K30 | El calendario **lee** los resultados del ranking al mostrarse; no los copia. Una corrección en el ranking se ve al momento. |
| K31 | Desde la ficha de una competición del calendario ya pasada, un botón «Importar resultados» abre la importación del ranking. Solo lo ve quien tiene `sulayr_manage_ranking`, que es lo que exige esa pantalla: el gestor deportivo no lo ve, salvo que también sea gestor de ranking. |
| K49 | Una entrada del calendario por **prueba**, no por evento. Si un evento tiene varias pruebas (sprint y estándar, o individual y relevos, que en el ranking son competiciones distintas), cada una es una competición del calendario con un nombre que la distingue, por ejemplo «Triatlón de X (relevos)». Pueden compartir fecha y enlace FATRI. |

### 2.6. Avisos y emails

| # | Decisión |
|---|---|
| K32 | Avisos de fin de inscripción para todas las marcas (del deportista y del club) de competiciones no canceladas con fecha límite: un email 5 días antes (configurable) y otro el día del cierre. Si la marca se crea cuando ya han pasado esos 5 días, solo llega el del día del cierre. |
| K33 | Un email por día y socio con todas las competiciones cuyo aviso toca, no uno por competición. |
| K34 | Casilla «Ya estoy inscrito» en cada marca: corta los avisos, se ve en el calendario del deportista y la ven los gestores. |
| K35 | El socio puede desactivar los emails de inscripción con una casilla en su calendario. La franja y el globo siguen saliendo. |
| K36 | La franja de Mi cuenta muestra «Cierra la inscripción de X el 12 de marzo» desde 5 días antes hasta el cierre, mientras no esté marcado «Ya estoy inscrito», y las competiciones pasadas sin confirmar de la temporada actual (y de la anterior hasta el 30 de enero, K18) con «La hice / No la hice». |
| K37 | Otros emails al deportista: (a) cuando un gestor le asigna o quita una competición o cambia su tipo o prioridad: un email por socio cada vez que se guarda (si en «Asignar deportistas» se marcan 10 socios, cada uno recibe un email); (b) cuando se cancela o cambia de fecha una competición que tiene marcada; (c) cuando se publican sus resultados en una competición del ranking enlazada que tenía marcada, con posición y puntos o sus siglas. El de resultado se envía **una sola vez** por deportista y competición; las correcciones posteriores no lo reenvían. Tampoco se envía a quien se apunta la competición cuando sus resultados ya están publicados. |
| K38 | Los textos de los emails, los días de preaviso, el servicio de la sección de competición y las categorías iniciales están en «Competiciones → Ajustes», con valores por defecto. Los emails usan la marca Sulayr de `MemberMailer` y quedan apuntados en `MemberLog` (área `comunicaciones`). |

### 2.7. Gestor deportivo

| # | Decisión |
|---|---|
| K39 | **Asignar deportistas** (por competición): lista filtrable de socios (por defecto, los que tienen vigente el servicio de la sección de competición, con una casilla «Ver todos los socios») donde se marcan varios a la vez con tipo, prioridad y nota. Por nombre (K54). |
| K40 | **Objetivos de temporada** (lista): una fila por socio (por defecto, la sección de competición) con sus marcas del club de la temporada: hechas, rojas, pendientes e inscritas. Por nombre (K54), ordenable por cada columna, con enlace a su pantalla. |
| K41 | **Objetivos de temporada** (por deportista): su temporada completa (marcas propias y del club), donde se añaden, cambian o quitan marcas del club y se marca «Hecha» o «No la hice». |
| K42 | **Ficha de la competición**: quién la tiene marcada, el origen, el tipo, la prioridad, si está inscrito, el resultado y el estado. |
| K43 | Una competición con marcas no se borra: se marca como «Cancelada». Las competiciones sin marcas se pueden borrar. Un cambio de fecha mantiene las marcas; si la nueva fecha es futura, se borra el «La hice» o «No la hice» puesto a mano y la marca vuelve a «Pendiente». |

### 2.8. Extras

| # | Decisión |
|---|---|
| K44 | Suscripción iCal privada por socio, con «Copiar enlace» y «Regenerar» (sección 11). |
| K45 | Resumen de temporada arriba del calendario (sección 6.2). «Objetivo cumplido» quiere decir «hecha», no un puesto concreto. |
| K46 | Shortcode público `[sulayr_proximas_pruebas]` con las próximas competiciones que tienen algún socio apuntado y «Van N del club», sin nombres (sección 12). |
| K47 | Importación de competiciones desde CSV, con simulación y actualización de las que ya existen. El CSV de demostración se descarga desde wp-admin (sección 8). |
| K48 | Para más adelante (en `PRIORIDADES.md`): primas con importe y paso al monedero (9), competiciones propias fuera del calendario de la FATRI que solo ven el deportista y los gestores (10), y la valoración del deportista tras la competición (11). |

---

## 3. Modelo de datos

### 3.1. CPT `sulayr_competition`

`public` = false, `show_ui` = true (bajo el menú «Competiciones»), `supports` = `title`, capacidades mapeadas a `sulayr_manage_calendar`. Metadatos (todas las fechas en `Y-m-d`, hora del club):

| Meta | Tipo | Notas |
|---|---|---|
| `sulayr_competition_date` | `Y-m-d` | Obligatoria. La temporada es su año. |
| `sulayr_competition_location` | texto | Lugar (localidad, provincia). |
| `sulayr_competition_modality` | clave | Una de `Keys::MODALITIES`, o vacía. |
| `sulayr_competition_distance` | clave | Una de `Keys::DISTANCES`, o vacía. |
| `sulayr_competition_entry_deadline` | `Y-m-d` | Opcional. Si está vacía no hay avisos. No puede ser posterior a la fecha. |
| `sulayr_competition_fatri_url` | URL | Opcional. Clave de la reimportación (sección 8). Puede repetirse entre pruebas del mismo evento (K49). |
| `sulayr_competition_cancelled` | `'1'` / vacío | K22, K43. |
| `sulayr_competition_ranking_id` | entero | Competición del ranking enlazada (K28). Única entre competiciones del calendario. |

Metadatos de cada categoría (`sulayr_competition_category`): `sulayr_category_color` (clave de la paleta, K51) y `sulayr_category_order` (1 a 998, K52). Vacíos si no tiene.

Los metadatos se guardan con meta boxes propias (sin ACF, para no depender de él) y se registran con `register_post_meta` para que las consultas por fecha usen `meta_key`/`meta_value`.

### 3.2. Tabla `sulayr_competition_marks`

| Columna | Tipo | Notas |
|---|---|---|
| `id` | bigint | |
| `competition_id` | bigint | ID del CPT. |
| `user_id` | bigint | |
| `origin` | varchar(10) | `athlete` / `club`. |
| `club_type` | varchar(10) | `objetivo` / `pactada`; vacío si es del deportista. |
| `priority` | char(1) | `A` / `B` / `C` / vacío. |
| `athlete_priority` | char(1) | Prioridad del deportista guardada al pasar a ser del club (K14). |
| `athlete_had_mark` | tinyint | 1 si el deportista la tenía antes de que la marcara el club (K14). |
| `note` | varchar(255) | Nota del gestor. |
| `registered` | tinyint | «Ya estoy inscrito». |
| `outcome` | varchar(10) | `hecha` / `no_hecha` / vacío (a mano). |
| `outcome_by`, `outcome_at` | bigint, datetime | Quién y cuándo marcó el resultado a mano. |
| `deadline_notice_early_at`, `deadline_notice_day_at` | datetime | Avisos enviados (idempotencia). |
| `result_notice_at` | datetime | Email de resultado enviado (K37 c). |
| `created_by`, `created_at`, `updated_by`, `updated_at` | | |

Claves: `UNIQUE competition_user (competition_id, user_id)`, `KEY user_id (user_id)`. Quitar una marca borra la fila (queda en el registro). Al cambiar la fecha límite se vacían `deadline_notice_*` de sus marcas para que los avisos se recalculen. Al cambiar la fecha de la competición a una futura se vacían `outcome`, `outcome_by` y `outcome_at` de sus marcas, y queda en el registro (K43). Al crear una marca de una competición cuyos resultados ya están publicados, `result_notice_at` se rellena en ese momento sin enviar nada (K37 c); así tampoco se repite el email al quitar la marca y volver a ponerla.

### 3.3. Tabla `sulayr_competition_log`

Como `sulayr_ranking_log`: `entity` (`competition`, `mark`), `entity_id`, `competition_id`, `user_id`, `field`, `old_value`, `new_value`, `note`, `author_id`, `created_at`. Solo inserta.

### 3.4. Otros datos

- Opción `sulayr_competition_db_version` (esquema con `dbDelta`, que conserva los datos al subir de versión).
- Metas de usuario: `sulayr_calendar_deadline_emails` (`'0'` = desactivados), `sulayr_calendar_ics_token` (el token, sin hash, para que «Copiar enlace» funcione siempre, K44).
- Ajustes: opción `sulayr_competition_settings` (sección 13).

---

## 4. Cálculo del estado de una marca

En este orden (la primera regla que se cumple manda):

1. La competición está **cancelada** → Cancelada.
2. Tiene una competición del ranking enlazada **publicada** y el deportista tiene resultado → `finalizado` = **Hecha** (verde, con posición en su sexo y en su grupo de edad, y los puntos); `dnf`/`dsq`/`dns`/`nc` = rojo con las siglas.
3. `outcome` = `hecha` → **Hecha** (verde, «Confirmada por el deportista» o «… por el club»).
4. `outcome` = `no_hecha` → **No la hice** (rojo, «No presentado»).
5. La fecha es hoy o futura → **Pendiente**.
6. Si no → **Sin confirmar** (rojo).

El cálculo es PHP puro (`SulayrCompetition\Calc\MarkState`) para poder probarlo con PHPUnit sin WordPress. Recibe la marca, la fecha, «cancelada», el estado de la competición del ranking, el resultado y el «hoy».

---

## 5. Permisos

| Acción | Quién |
|---|---|
| Ver la pestaña Calendario, «quién va», marcar y desmarcar las propias, prioridad de las propias, «Ya estoy inscrito», «La hice / No la hice», iCal | Socio `athlete` activo o congelado (K10). |
| «Importar resultados» (K31) | `sulayr_manage_ranking`. |
| Crear, editar, cancelar, borrar e importar competiciones desde CSV; asignar; Objetivos de temporada; registro; calendario de todos los deportistas; color y orden de las categorías; marcar el resultado por un deportista | `sulayr_manage_calendar`. |
| Ajustes del plugin, «Ejecutar ahora» (aclarado con el club el 12 de diciembre de 2026) y casilla del rol «Gestor deportivo» en la ficha de usuario | Administradores (`manage_options`). |

El rol y la capacidad se crean y se sincronizan cuando cambia una versión (como `MemberRoles`). Para que WooCommerce no eche de wp-admin al gestor deportivo, el club acepta capacidades extra (sección 9.3).

---

## 6. Calendario del deportista (Mi cuenta → Calendario)

### 6.1. Lista y cuadrícula

- **Selector de temporada** (por defecto la actual; también la siguiente y las pasadas que tengan marcas). Las temporadas pasadas se ven en solo lectura, salvo «La hice / No la hice» de la anterior hasta el 30 de enero (K18).
- **Mis competiciones**: lista ordenada por fecha con nombre, fecha, lugar, categorías, insignia de origen («Club · Objetivo», «Club · Pactada» o «Mía»), prioridad, «Inscrito», estado con su icono y resultado, y el borde del color de su categoría (K51), enlace FATRI y «Quién va (N)». Acciones según K15 y K18.
- **Cuadrícula mensual**: los mismos datos en un mes, con flechas para cambiar de mes. En el móvil se muestra la lista por defecto. Se pinta en el servidor, sin librerías de calendario en JS. Estilos con las variables `--sulayr-*` del tema.
- **Añadir competiciones**: listado de las competiciones del calendario de la temporada (no canceladas), con filtros por categoría, modalidad, distancia y mes, y un buscador. Botón «Añadir a mi calendario» con prioridad opcional. Las que ya tiene se marcan como añadidas.
- **Ficha de una competición** (dentro de la pestaña): datos, enlace FATRI, «Quién va» con nombres y fotos (K26) y su marca.
- Casilla «Recibir emails de cierre de inscripción» (K35) y bloque iCal (K44).

### 6.2. Resumen de temporada

Arriba de la pestaña, para la temporada elegida:

- Competiciones: hechas / rojas / pendientes (sin las canceladas).
- Objetivos del club: cumplidos x de y (marcas del club que están «Hecha»). Solo si tiene alguno.
- Ranking: puntos y posición absoluta y en su grupo de edad, leídos de `RankingService::standings( $season )`, con enlace a su ficha del ranking. Solo si sale en la clasificación.

### 6.3. Franja de avisos y globo

- Franja (K36), con las acciones «Ya estoy inscrito» y «La hice / No la hice».
- Globo en «Calendario» del menú de Mi cuenta: número de avisos de inscripción abiertos más competiciones sin confirmar de la temporada actual y, hasta el 30 de enero, de la anterior (K18). Si es 0, no sale.

Los formularios envían a la misma página con nonce y comprueban la capacidad o el dueño de la marca; no dependen de `admin-post.php`.

---

## 7. Gestor deportivo (wp-admin → Competiciones)

- **Competiciones**: listado del CPT con columnas fecha, categorías, modalidad, distancia, cierre de inscripción, número de marcas (del club / totales), enlazada con el ranking y cancelada. Filtro por temporada (por defecto la actual) y por categoría.
- **Calendario** (K50): las competiciones de todos los deportistas, por mes o en lista (sección 18).
- **Categorías**: con su color y su orden (K51, K52).
- **Editar competición**: campos de 3.1 y «Cancelar competición». Al guardar un cambio de fecha o una cancelación se envían los emails de K37 b a quienes la tienen marcada. Desde aquí se abren «Asignar deportistas» (K39), la ficha con las marcas (K42) e «Importar resultados» (K31, solo con `sulayr_manage_ranking`).
- **Asignar deportistas** (K39): al guardar, se aplica K14 a cada socio marcado y se envía K37 a.
- **Objetivos de temporada** (K40, K41): el nombre de la pantalla puede ajustarse en la implementación sin cambiar la decisión.
- **Registro** (K9): filtrable por competición, socio y autor.
- **Ajustes** (sección 13) y botón «Ejecutar ahora» de la tarea diaria (PROD no tiene WP-CLI).

---

## 8. Importación desde CSV

### 8.1. Formato

Separador `;`, UTF-8 (con o sin BOM), primera fila de cabeceras:

```
nombre;fecha;lugar;categorias;modalidad;distancia;fecha_limite_inscripcion;url_fatri
```

| Columna | Formato | Obligatoria |
|---|---|---|
| `nombre` | texto | Sí |
| `fecha` | `DD/MM/AAAA` | Sí |
| `lugar` | texto | No |
| `categorias` | nombres separados por `\|`; las que no existen se crean | No |
| `modalidad` | clave o nombre de `Keys::MODALITIES` (`triatlon`, `triatlon_cros`, `duatlon`, `duatlon_cros`, `acuatlon`, `acuabike`) | No |
| `distancia` | clave o nombre de `Keys::DISTANCES` (`supersprint`, `sprint`, `estandar`, `tri77`, `media`, `larga`) | No |
| `fecha_limite_inscripcion` | `DD/MM/AAAA`, no posterior a `fecha` | No |
| `url_fatri` | URL | No |

### 8.2. Reimportación

Cada fila se compara con las competiciones del calendario que ya existen, en este orden (el nombre, siempre sin mayúsculas ni acentos):

1. **Mismo `url_fatri`.** Si varias filas o varias competiciones comparten el enlace (K49), tiene que coincidir también el nombre.
2. **Mismo nombre y misma fecha**, si a la fila o a la competición le falta el enlace. Si la fila lo trae, se rellena en la competición.
3. **Dudosa**: no coincide por lo anterior, pero hay una competición de la misma temporada con el mismo nombre y otra fecha (a la fila o a la competición le falta el enlace), o con el mismo enlace compartido y otro nombre. El gestor elige «Es la misma» o «Es nueva».
4. Si no, es **nueva**.

Dos filas que coinciden con la misma competición son un error en las dos. Una celda vacía no borra el dato que ya hay: para vaciar un campo se edita la competición a mano.

La importación tiene dos pasos:

1. **Simulación**: tabla con «Nuevas», «Cambiadas» (con el antes y el después de cada campo), «Dudosas» y «Sin cambios», y los errores por fila (las filas con error no se importan).
2. **Aplicar**: crea y actualiza. No se puede aplicar con dudosas sin decidir. Un cambio de fecha en una competición con marcas envía K37 b. La importación nunca borra ni cancela competiciones.

El parser y la comparación son PHP puro (`Calc\CsvParser`, `Calc\CsvDiff`), probados con PHPUnit.

### 8.3. CSV de demostración

[calendario-competiciones/demo-competiciones-2027.csv](calendario-competiciones/demo-competiciones-2027.csv): 15 competiciones de 2027 inventadas (los nombres, las fechas y los enlaces no son reales). Se copia al plugin (`assets/demo/demo-competiciones-2027.csv`) y se descarga con el enlace «Descargar CSV de ejemplo» de «Importar CSV».

El calendario real está en [calendario-competiciones/calendario-fatri-2027-provisional.csv](calendario-competiciones/calendario-fatri-2027-provisional.csv), sacado del PDF provisional de la FATRI del 9 de diciembre de 2026, sin las pruebas de menores. Cómo se ha pasado a CSV: [pruebas.md](calendario-competiciones/pruebas.md#el-csv-de-la-fatri).

---

## 9. Enlace con el ranking

### 9.1. Cómo se enlaza

En «Añadir/Editar competición» del ranking, el plugin pinta el desplegable «Competición del calendario» (competiciones del calendario de la misma temporada no enlazadas con otra, más la actual). Si hay una con la misma fecha y nombre parecido, y la misma modalidad y distancia si las tiene, llega preseleccionada; si hay varias, ninguna. Al guardar, el plugin escribe `sulayr_competition_ranking_id` en la elegida y lo quita de la anterior. Si se borra la competición del ranking, el enlace se queda sin efecto (la competición del ranking no existe) y se limpia la próxima vez que se edite.

### 9.2. Resultados

El calendario lee, por cada marca de una competición enlazada, la competición del ranking (estado) y el resultado de ese socio. Lo hace en bloque para toda la lista, no con una consulta por marca. Con `sulayr_ranking_results_saved`, que se lanza con los datos ya confirmados en la base de datos (sección 9.3), la tarea de K37 c envía el email de resultado a quienes tienen la competición marcada, tienen resultado y no tienen `result_notice_at`, solo si la competición del ranking está publicada. Si se publica más tarde, el email sale al guardar la publicación.

### 9.3. Cambios en el plugin del club

Son genéricos y no nombran el calendario:

| Cambio | Dónde |
|---|---|
| `do_action( 'sulayr_ranking_competition_form', $competition )` dentro del formulario, antes del botón de guardar (`$competition` es la fila o los datos rellenados de la importación). | `Ranking\Admin\CompetitionEditPage` |
| `do_action( 'sulayr_ranking_competition_saved', $id, $data )` después del `COMMIT` y de `bump_cache()`, antes de redirigir. | `CompetitionEditPage::handle_save()` |
| `do_action( 'sulayr_ranking_results_saved', $competition_id )` justo después del anterior, para que el enlace ya esté guardado. No se lanza desde `RankingService::recalculate_competition()`: ahí la transacción sigue abierta, la competición aún no se ha publicado y un fallo posterior lo desharía todo. Los recálculos de temporada o de socio tampoco lo lanzan. | `CompetitionEditPage::handle_save()` |
| `MemberMailer::send_html( string $key, array $to, string $subject, string $body, int $user_id )`, pública, con la marca y el registro en `MemberLog`, para emails cuyo texto no está en `MemberSettings`. | `Members\Join\MemberMailer` |
| Filtro `sulayr_admin_access_caps` (lista de capacidades) en `MemberRoles::can_use_admin()`, para que el gestor deportivo entre en wp-admin. | `Members\MemberRoles` |
| Filtro `sulayr_manager_roles` (o equivalente) en `Admin\ManagerAccess` para que el plugin añada la casilla «Gestor deportivo» en la ficha de usuario. | `Members\Admin\ManagerAccess` |
| Filtro `sulayr_manager_admin_url` sobre la URL de «Gestión del club» en Mi cuenta cuando el usuario no gestiona socios, ranking ni tienda (hoy va al escritorio), para que el gestor deportivo llegue a Competiciones. | `ManagerAccess::admin_menu_item_url()` |
| Filtro `sulayr_member_page_links` (enlaces y `$user_id`) en el índice de la ficha del socio (K55, 27 de diciembre de 2026). | `Members\Admin\MembersMenu` |

El gancho `sulayr_member_anonymize` es de la spec de protección de datos (P1). Este plugin se engancha a él desde el principio (borra las marcas del socio y vacía su token iCal) y funcionará cuando P1 lo lance. El tratamiento «calendario de competiciones» se añade al registro de actividades (P4).

---

## 10. Tarea diaria y emails

WP-Cron `sulayr_competition_daily` a las 09:10 hora del club, con el botón «Ejecutar ahora». Es idempotente: cada envío queda marcado en la marca. El código sigue funcionando con `pre_wp_mail` cortocircuitado y con `DISABLE_WP_CRON` activo (staging).

1. **Avisos de inscripción** (K32, K33): para cada socio (activo o congelado, sin `sulayr_calendar_deadline_emails` = `'0'`), las marcas no inscritas de competiciones no canceladas cuya fecha límite cae dentro de los días de preaviso (sin aviso temprano enviado) o es hoy (sin aviso del día enviado). Si la marca se creó cuando faltaban menos días que el preaviso, no recibe el temprano. Un email por socio con todas; se marcan las columnas.
2. **Resultados pendientes** (K37 c): repaso de los que no salieron con el gancho (por ejemplo, porque el email falló), con las mismas condiciones de la sección 9.2.

| Clave | Cuándo | Variables |
|---|---|---|
| `calendar_assigned` | K37 a | `{nombre}`, `{cambios_html}` (lista: competición, fecha, tipo, prioridad, nota, «añadida/quitada/cambiada»), `{enlace_calendario}` |
| `calendar_deadline` | K32 | `{nombre}`, `{competiciones_html}` (nombre, fecha, cierre, enlace FATRI), `{enlace_calendario}` |
| `calendar_changed` | K37 b, cambio de fecha | `{nombre}`, `{competicion}`, `{fecha_antes}`, `{fecha_ahora}`, `{enlace_calendario}` |
| `calendar_cancelled` | K37 b, cancelación | `{nombre}`, `{competicion}`, `{fecha}` |
| `calendar_result` | K37 c | `{nombre}`, `{competicion}`, `{resultado}` (posición y puntos o siglas), `{enlace_ranking}` |

Los emails van al socio y a su tutor si lo tiene (como los demás emails del club).

---

## 11. Suscripción iCal

- Ruta REST pública `GET /wp-json/sulayr-competition/v1/ics/<token>`, autenticada por el token (32 caracteres aleatorios). Se guarda tal cual, no su hash: «Copiar enlace» tiene que poder enseñarlo en cualquier momento, y solo da acceso de lectura al calendario de ese socio. Solo lo ve el propio socio; nunca sale en el registro ni en wp-admin. «Regenerar» crea otro e invalida el anterior.
- Contenido: las marcas del socio de la temporada actual y de la siguiente, como eventos de día completo (`DTSTART;VALUE=DATE`), con UID estable (`competition-<id>-<user>@<dominio>`). El título lleva el estado: «🎯 [A] Triatlón de Motril», «✔ Triatlón de Motril · 12.º · 845 pts», «✖ … · DNF», «Cancelada · …». Un segundo evento el día del cierre de inscripción, «Cierra la inscripción: …», si no está inscrito.
- Sin datos de otros socios. Un socio de baja o anonimizado recibe un calendario vacío.
- Cabeceras `text/calendar; charset=utf-8` y sin caché.
- Debajo del enlace privado hay enlaces a la ayuda oficial de Google Calendar, iPhone y Outlook para suscribirse (`Labels::calendar_guides()`).

---

## 12. Shortcode `[sulayr_proximas_pruebas]`

- Atributos: `limite` (por defecto 5) y `categoria` (slug de `sulayr_competition_category`).
- Muestra las próximas competiciones (desde hoy, no canceladas) con al menos una marca de un socio activo o congelado: fecha, nombre, lugar, categorías, enlace FATRI y «Van N del club». Sin nombres.
- Es público y no necesita sesión. Se pinta en el servidor con los estilos `--sulayr-*`.

---

## 13. Ajustes (Competiciones → Ajustes)

| Ajuste | Por defecto |
|---|---|
| Días de preaviso de la inscripción | 5 |
| Servicio de la sección de competición (select de `sulayr_service`) | El servicio con slug `competicion`, si existe |
| Asunto y cuerpo de cada email de la sección 10 | Textos por defecto en español |
| Categorías iniciales (se crean al activar si no existen) | CTO de Andalucía, Circuito andaluz, Circuito provincial, Copa de España, Campeonato de España |

---

## 14. Fases

Cada fase se puede desplegar sola (FileZilla, sin WP-CLI en PROD). El esquema sube de versión cuando hace falta.

| Fase | Contenido |
|---|---|
| **1** | Plugin, dependencia del club, CPT, taxonomía, tablas, importación CSV con simulación y CSV de demostración, pestaña Calendario (lista, cuadrícula, añadir, ficha, quién va, «La hice / No la hice») y estados sin ranking. Capacidad y rol, con su casilla en la ficha de usuario. Cambio de fecha (a mano o desde el CSV) con el email `calendar_changed`. Cambios del club: `send_html`, `sulayr_admin_access_caps`, `sulayr_manager_roles` y `sulayr_manager_admin_url`. |
| **2** | Gestor deportivo: Asignar deportistas, Objetivos de temporada (lista y por deportista), ficha de marcas, registro y cancelación. Emails `calendar_assigned` y `calendar_cancelled`. |
| **3** | Avisos de inscripción: tarea diaria, email `calendar_deadline`, «Ya estoy inscrito», franja y globo, y casilla para desactivar los emails. |
| **4** | Enlace con el ranking: los tres ganchos del club, el desplegable, los resultados en el calendario (estado 2 de la sección 4), «Importar resultados» y el email `calendar_result`. |
| **5** | iCal, resumen de temporada y shortcode público. |

---

## 15. Criterios de aceptación

1. Un CSV con 15 filas crea 15 competiciones; repetirlo da «Sin cambios»; cambiar una fecha en el CSV da «Cambiada» y, al aplicarlo, avisa a quien la tiene marcada. En una fila sin enlace FATRI, el cambio de fecha sale como «Dudosa» y, al elegir «Es la misma», conserva las marcas. Una celda vacía no borra nada.
2. Un socio activo añade, prioriza y quita sus marcas; un socio de baja no ve la pestaña y conserva sus marcas.
3. Un gestor marca como Objetivo una competición que el socio ya tenía: pasa a ser del club, el socio no puede quitarla y recibe un email. Al quitarla el gestor, vuelve a ser del socio con su prioridad.
4. El día de la competición se puede marcar «La hice»; antes no. El día siguiente, sin marcar, sale en rojo «Sin confirmar» y cuenta en el globo. Una competición del 27 de diciembre se puede confirmar hasta el 30 de enero; el 31, ya no.
5. Con la competición del ranking enlazada y publicada, el resultado sale en verde con posición y puntos, o en rojo con DNF/DSQ/DNS/NC, aunque el socio la hubiera marcado a mano. Una corrección en el ranking se ve sin hacer nada en el calendario. El email de resultado sale una sola vez, y no sale si el guardado del ranking falla, si queda en borrador ni al apuntarse una competición con resultados ya publicados.
6. Un socio que no aparece en los resultados conserva su estado (K20).
7. Los avisos de inscripción llegan 5 días antes y el día del cierre, en un solo email por socio y día; no llegan si está inscrito o si los desactivó. «Ejecutar ahora» dos veces el mismo día no envía dos veces.
8. Cancelar una competición con marcas la tacha, avisa y la saca del resumen y del shortcode; no se puede borrar.
9. «Quién va» muestra los nombres y las fotos de todos los que la tienen marcada (también los del club), sin tipo, prioridad ni nota.
10. El iCal se suscribe en Google Calendar y muestra las marcas; «Copiar enlace» funciona también al volver otro día; tras «Regenerar», el enlace anterior devuelve un error.
11. El gestor deportivo entra en wp-admin y solo ve el menú Competiciones, sin «Importar resultados»; «Gestión del club» en Mi cuenta lo lleva ahí. Un gestor de socios sin la capacidad no lo ve.
12. Con el plugin del club desactivado, este plugin solo muestra un aviso y no da errores.
13. Al aplazar a una fecha futura una competición marcada como «Hecha» a mano, la marca vuelve a «Pendiente».
14. Dos pruebas del mismo evento, con el mismo enlace FATRI y distinto nombre, se importan como dos competiciones; repetir la importación da «Sin cambios».

Las pruebas de PHPUnit cubren `MarkState`, `CsvParser`, `CsvDiff` y el cálculo de los avisos. Las comprobaciones con WordPress van en `tests/wp/` del nuevo plugin (crean y borran sus datos e interceptan los emails), como en el club.

---

## 16. Preguntas abiertas

Ninguna (12 de diciembre de 2026).

---

## 17. Implementación (12 de diciembre de 2026)

Rama `calendario-competiciones`, un commit por fase. Referencia técnica: `wp-content/plugins/sulayr-competition/DEVELOPMENT.md`. Pruebas y estado de cada criterio: [calendario-competiciones/pruebas.md](calendario-competiciones/pruebas.md). Despliegue: [calendario-competiciones/despliegue-prod.md](calendario-competiciones/despliegue-prod.md). Presentación para la junta: [calendario-competiciones/presentacion-sulayr-competition.html](calendario-competiciones/presentacion-sulayr-competition.html).

Detalles que la spec no fijaba:

- **Plazo de confirmación.** El del 30 de enero (K18) vale también para los gestores.
- **Temporadas abiertas.** Solo se añaden o cambian marcas de la temporada actual y la siguiente.
- **Emails de asignación.** Cambiar solo la nota no envía email. Los emails solo salen a socios activos o congelados y a su tutor.
- **Cancelar.** Cambiar la fecha de una cancelada no avisa, y quitar la cancelación tampoco.
- **Competiciones con marcas.** No se pueden borrar ni devolver a borrador.
- **Propuesta del ranking (K28).** Misma fecha, nombre con un parecido del 70 % o más, y modalidad y distancia iguales si las tienen. Con dos candidatas no propone ninguna. El desplegable no incluye las canceladas.
- **Email de resultado.** No sale si la competición del calendario está cancelada, ni si la marca es posterior a la última publicación, aunque se enlace más tarde.
- **iCal.** El token se crea la primera vez que el socio abre su calendario. Un token desconocido da 404. Al anonimizar se borra y queda su SHA-256, para responder con un calendario vacío.
- **Shortcode.** Máximo 50 competiciones.

---

## 18. Calendario de todos los deportistas y colores (27 de diciembre de 2026)

Decidido con el club el 27 de diciembre de 2026.

| # | Decisión |
|---|---|
| K50 | **Competiciones → Calendario** (wp-admin, `sulayr_manage_calendar`, solo consulta): las competiciones de la temporada que tiene marcadas algún socio activo o congelado, sean del club o suyas. En **Mes**, cada competición sale una vez con cuántos van; al pulsarla se abre su ficha (K42). En **Lista**, la temporada entera con los nombres y el estado de cada uno. Filtros por temporada, deportista, categoría y estado, y casillas «Solo la sección de competición» y «Mostrar también las que no tiene nadie» (esta no se aplica si se filtra por deportista o estado). |
| K51 | Cada categoría puede tener un **color** de una paleta cerrada de 15 (11 al principio; azul marino, turquesa, granate y lavanda se añadieron el 28 de diciembre de 2026). El color de una competición es siempre el de su categoría; el **estado se ve con un icono** (✓ hecha, ○ pendiente, ? sin confirmar, ✕ no presentado, DNF, DSQ, DNS o NC, – cancelada) y su texto. Los colores salen en el calendario del panel, el del socio (con leyenda), «Añadir competiciones», el listado de Competiciones y el bloque público. |
| K52 | Cada categoría tiene un **orden**. Si una competición tiene varias, se ve con el color de la que tenga el número más bajo entre las que tienen color. Sin número, va la última. Sin ningún color, sale en gris. |
| K53 | **Colores iniciales**, una sola vez y sin pisar los elegidos: nacionales en rojo (Campeonato de España, Copa de España y Nacional, orden 10), CTO de Andalucía en verde (20), Circuito andaluz en azul (30) y Circuito provincial y Provincial en naranja (40). El resto se queda sin color hasta que un gestor lo elija. |
| K54 | **Todos los listados de deportistas van por nombre**, no por apellidos, sin contar las tildes: Asignar deportistas, Objetivos de temporada, Calendario, la ficha de la competición y «Quién va». Es la regla general del club (`AGENTS.md`, Convenciones). |
| K55 | El índice de la **ficha del socio** (wp-admin → Socios) lleva «Objetivos de temporada», con un icono de enlace externo, a la pantalla de K41 en otra pestaña. Solo lo ve quien tiene `sulayr_manage_calendar`. Abre la temporada de la próxima competición del calendario; si no queda ninguna, la actual. El club solo ofrece el filtro genérico `sulayr_member_page_links`. |

---

## 19. Calendario anual para el entrenador (30 de diciembre de 2026)

**Estado:** definido con el club el 30 de diciembre de 2026. Implementado ese día (rama `feature/public-comp-calendar`) y revisado por el club en local. En `main` (`d1354bb3a`), staging y PROD desde el 30 de diciembre de 2026. Aceptado por el club en PROD ese día, con el servicio «Competición» elegido en Ajustes y el enlace creado. Pruebas: [pruebas.md](calendario-competiciones/pruebas.md).

El entrenador de la sección de competición es de un servicio externo y no tiene usuario en la web. Necesita ver la temporada completa de sus deportistas para planificar. «Competiciones → Calendario» (K50) ya la enseña, pero pide entrar en wp-admin. Esta sección añade una página de solo lectura, fuera de wp-admin, a la que se entra con un enlace privado.

El grupo «Competición» en el listado por tarifa de «Sulayr Info», pedido a la vez, es del plugin del club: [SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md](SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md), sección 21.6.

### 19.1. Decisiones

| # | Decisión |
|---|---|
| K56 | **Acceso con un enlace privado**, sin usuario ni contraseña. Hay un solo enlace para todo el club. Quien lo tenga ve la página, también si se lo reenvían. |
| K57 | El enlace no existe hasta que un gestor lo crea. En Competiciones → Calendario, quien tenga `sulayr_manage_calendar` ve el bloque «Enlace para el entrenador», con «Crear enlace», «Copiar enlace», «Regenerar» y «Desactivar». Al regenerar o desactivar, el enlace anterior deja de funcionar al momento. La web no lo envía: lo manda el gestor. |
| K58 | **Quién sale depende de la temporada elegida**, no de quién está hoy en la sección (K38). **Pasadas:** quienes tuvieron el servicio de la sección algún día de ese año, aunque ya no lo tengan, estén congelados o se hayan dado de baja del club. **Actual:** los activos que lo tienen hoy. **Siguiente:** los que lo tendrán activo el 1 de enero, con los cambios ya programados. Los congelados no salen en la actual ni en la siguiente, como en el listado del entrenador (D54). Ejemplo: quien está en la sección en 2026 y no sigue en 2027 sale en 2026 y no en 2027. Corregido con el club el 30 de diciembre de 2026. |
| K59 | Si el servicio de la sección no está configurado o ya no existe, **no sale nadie** y la página lo dice. El resto de pantallas enseña en ese caso a todos los socios (`Roster::section()`); aquí no puede pasar. El bloque de K57 avisa al gestor. |
| K60 | **Qué competiciones salen:** todas las que tenga marcadas alguno de esos deportistas, las suyas y las del club. |
| K61 | **Qué se ve de cada deportista:** nombre, prioridad, «Objetivo del club» si la marca es del club, si está inscrito, el estado (K17) y, si lo hay, el puesto en su sexo o las siglas (DNF, DSQ, DNS, NC). |
| K62 | **Qué no se ve nunca**, ni en la página ni en su código fuente: que una marca es «Pactada» (sale como «Objetivo del club»), la nota del gestor, email, teléfono, foto, los puntos y la clasificación del ranking interno (R37 del ranking: no lo ve nadie de fuera, tampoco el entrenador). |
| K63 | **Vista anual:** los 12 meses de la temporada a la vez. Cada día con competición lleva el color de su categoría (K51) y cuántos deportistas van. Las canceladas salen tachadas. En el móvil, los mismos meses, uno por fila, con sus competiciones debajo. Cambiado con el club el 30 de diciembre de 2026: antes, solo una lista por meses. |
| K64 | **Interacción:** al pulsar una competición se abre su detalle (fecha, lugar, categorías, modalidad, distancia, cierre de inscripción, enlace FATRI y quién va, por nombre, K54). Filtros por deportista y por categoría; con un deportista elegido solo queda su temporada, con el estado en lugar del número. Selector de temporada, que se abre en la de la próxima competición, como K55. |
| K65 | **Solo lectura.** El entrenador no cambia nada. La página lee los datos al abrirse, sin copia guardada. |
| K66 | No hay suscripción iCal para el entrenador ni emails de cambios. |

### 19.2. Página

- **Dirección:** `/calendario-entrenador/<clave>/`, con una clave de 32 caracteres aleatorios. Una clave que no vale, o el enlace desactivado, da 404.
- **Sin el tema ni `wp_head()` / `wp_footer()`:** plantilla propia con la marca Sulayr. Así no se cargan Analytics ni otros códigos de seguimiento, que registrarían la clave porque va en la dirección.
- **Cabeceras:** sin caché (tampoco la de página de LiteSpeed), `X-Robots-Tag: noindex, nofollow` y `Referrer-Policy: no-referrer`, para que los enlaces a la FATRI no manden la clave. No se añade a `robots.txt` ni al sitemap.
- **Previsualización al compartir el enlace** (añadida el 30 de diciembre de 2026): etiquetas Open Graph con el título «Calendario Sulayr · Sección de competición», una descripción general y el logo del club (`assets/img/coach-share.png`). No llevan nombres ni la clave, y un enlace no válido no las tiene.
- **Sin JavaScript** se ve la temporada entera en lista, con quién va. El JavaScript añade el detalle y los filtros, sin más peticiones al servidor. Cambiar de temporada recarga la página (`?temporada=`).
- **Accesible con teclado**, y el estado y la categoría nunca se distinguen solo por el color.

### 19.3. Dónde tocar

Referencias del 30 de diciembre de 2026, en `wp-content/plugins/sulayr-competition/`.

| Qué | Dónde | Notas |
|---|---|---|
| Clave | Clase nueva `CoachLink` | Opción `sulayr_competition_coach_token`, sin autocarga y tal cual, para que «Copiar enlace» funcione siempre. Comparar con `hash_equals()`. El registro apunta quién la crea, regenera o desactiva, **nunca la clave**. |
| Página | Clase nueva `Front\CoachCalendar` y su plantilla | Regla de reescritura; al desplegarla hay que refrescar las reglas, como hace `CalendarAccount` con `sulayr_wc_flush_rewrite_rules`. |
| Deportistas | `Roster` | Método nuevo por temporada, con K58 y K59. No cambiar `section()`: la usan otras pantallas. Pasadas: filas de `MembersSchema::SERVICES` que se solapan con el año, sin mirar el estado; no partir de `Roster::members()`, que quita a los de baja. Siguiente: `MemberSummary::projected()` el 1 de enero. |
| Datos | `CalendarData::rows()`, `Marks::for_competitions()`, `Competitions::for_season()` | Lectura en bloque, sin consultas por deportista. Las filas traen la nota, el tipo y los puntos: pasar a la plantilla y al JavaScript solo los campos de K61. No usar `Labels::badge()`, `Labels::result()` ni `Labels::short_result()`, que enseñan el tipo o los puntos. |
| Cuadrícula | `Calc\MonthGrid` | Reutilizable para cada mes. |
| Bloque del gestor | `Admin\CalendarPage` | Formularios con nonce y capacidad. |
| Colores y leyenda | `CategoryStyles` | Sin cambios. |

El plugin del club no cambia.

### 19.4. Protección de datos

Decidido por el club el 30 de diciembre de 2026: la política de privacidad no se cambia por esta página. De cada deportista solo se enseñan el nombre, los apellidos y su participación en competiciones (K61 y K62). El enlace se puede crear en cuanto el código esté en PROD.

### 19.5. Criterios de aceptación

1. Sin enlace creado, cualquier dirección `/calendario-entrenador/…` da 404. Creado, se abre sin sesión en una ventana privada.
2. Tras «Regenerar», el enlace anterior da 404 y el nuevo funciona. Tras «Desactivar», ninguno funciona.
3. En la temporada actual salen los activos con el servicio de la sección, y no los congelados, los de baja ni los socios sin el servicio. Quien estuvo en la sección en 2026 y la dejó al acabar el año sale en 2026 y no en 2027, también si se ha dado de baja del club. Con la baja del servicio programada para el 1 de enero, ya no sale en la temporada siguiente.
4. Sin servicio de la sección configurado, la página no enseña a nadie.
5. Salen las marcas del deportista y las del club. Una «Pactada» se ve igual que un «Objetivo».
6. El código fuente de la página no contiene «Pactada», notas, emails, teléfonos, fotos ni puntos.
7. Una competición con resultado publicado enseña el puesto o las siglas.
8. Al elegir un deportista quedan solo sus competiciones; al quitar el filtro vuelven todas. El filtro de categoría se combina con él.
9. Una marca nueva se ve al recargar la página, también con la caché del servidor activa.
10. La página no carga Analytics ni GTM, y lleva las cabeceras de 19.2.
11. A 360 px no se sale de la pantalla. Sin JavaScript se ve la lista completa.
12. Un usuario sin `sulayr_manage_calendar` no ve el bloque del enlace ni puede cambiarlo. La clave no sale en el registro.

## 20. Calendario público de la temporada (30 de diciembre de 2026)

**Estado:** definido con el club el 30 de diciembre de 2026. Implementado ese día en la rama `feature/public-season-calendar` y probado por el club en local. En `main` (`638ef4ad5`), staging y PROD desde el 30 de diciembre de 2026, con las dos páginas publicadas.

Es el contenido de `/calendario-competiciones/` y de la lista de `/triatlones-granada/` (contenido local de la [auditoría SEO](auditoria-seo.md)).

| # | Decisión |
|---|---|
| K67 | Shortcode público `[sulayr_calendario_competiciones]` con **todas** las competiciones publicadas de la temporada, las haya marcado o no algún deportista. La página se titula «Calendario de la temporada» y no dice que el club vaya a estar en todas. |
| K68 | No sale nada de los deportistas: ni quién va ni cuántos. El código no lee las marcas. |
| K69 | Los mismos colores, leyenda y cuadrícula de 12 meses que el calendario del entrenador (K63), con filtro por categoría y el detalle al pulsar. En la leyenda pública, «Sin color» se llama «Otras categorías». |
| K70 | `provincia` filtra por palabras completas de «Lugar», sin distinguir mayúsculas ni tildes. `vista="lista"` enseña una lista con el detalle a la vista. `temporada` fija el año; sin él, es la de la próxima competición. |
| K71 | Las canceladas salen tachadas y las pasadas dicen «Ya celebrada». La página se guarda en la caché y se vacía al cambiar una competición o una categoría. |

**Aceptación:** sin sesión se ven todas las publicadas y ningún borrador; con `provincia="Granada"`, solo las de Granada; no hay nombres de deportistas en el código fuente; a 360 px no se sale de la pantalla; sin JavaScript se ve cada competición con su detalle. Pruebas: `check-phase-8.php`.
