# Auditoría y propuesta de mejoras de la gestión de socios

4 de diciembre de 2026 · Estado: propuesta revisada con las respuestas del club del 4 de diciembre de 2026 (sección G). La fase 1 está definida en la sección 22 de [SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md](SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md) y desplegada en PROD el 4 de diciembre de 2026. La fase 2 está definida en la sección 23 de esa spec (4 de diciembre de 2026), aprobada, implementada y desplegada en PROD el 11 de diciembre de 2026. Las fases 3 y 4 se hacen a la vez: definidas en la sección 24 de esa spec e implementadas y desplegada y probada en staging y PROD el 11 de diciembre de 2026. Las cuatro fases de la auditoría están hechas. No es una spec y no cambia requisitos ni decisiones aprobadas. Ninguna mejora se implementa hasta que tenga su propio documento.

Alcance: módulo de socios del plugin `club-triatlon-sulayr` (`src/Modules/Members/`) y lo que toca de pagos (`src/Modules/Payments/`) y del monedero. Se ha contrastado `docs/club/SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md` con el código y con las pantallas reales en local (copia de datos de PROD), con el usuario gestor. No se ha cambiado código, datos ni configuración.

---

## A. Resumen ejecutivo

El sistema es sólido por dentro y pobre por fuera. El modelo de datos está bien resuelto: historial por filas con fechas (servicios, estados, tipo de socio), cambios programados que no tocan el historial hasta su fecha, registro de cambios que solo inserta, recibos calculados desde el historial y detección de duplicados en toda la red. Todo eso hay que mantenerlo. Las mejoras propuestas son de **presentación y flujo**, no de modelo.

Los problemas principales son de uso diario:

1. **El listado de socios no sirve para encontrar ni para decidir.** No tiene búsqueda. Solo filtra por estado. No muestra nada de lo que el gestor necesita saber de un vistazo: deuda, solicitud pendiente, cambio programado o fecha de vuelta de una congelación.
2. **La ficha es una sola columna de 13 bloques sin resumen.** Para saber si un socio debe dinero, qué paga al mes o si tiene algo pendiente, hay que bajar por tablas de historial, formularios abiertos y registros. Los datos que más se consultan (cuota mensual, deuda, medio de cobro, tarjeta, saldo del monedero) no aparecen o están lejos.
3. **Las solicitudes de cambio se describen mal y se resuelven fuera de su bandeja.** La bandeja enseña «Servicios: Cuota base, Natación», que es la lista completa deseada, no qué cambia. Para resolver hay que ir a la ficha. No hay comparativa ni cuota nueva. Una solicitud que se resuelve tarde se retrasa un mes sin que nadie lo vea.
4. **El gestor no puede corregir datos personales.** La decisión D33 dice que nombre, apellidos, DNI y fecha de nacimiento «solo los cambia un gestor». Pero el gestor de socios no tiene `edit_users` y la ficha es de solo lectura, así que hoy solo puede hacerlo un administrador. Lo mismo pasa con el medio de cobro, la talla y los datos del tutor.
5. **«Moroso» no tiene pantalla.** D28 dice que se deriva de los recibos, pero solo existe la vista de recibos de un mes. No hay forma de ver quién debe y cuánto, sumando todos los meses.

Las mejoras con más valor y menos coste son: búsqueda y filtros en el listado, resumen de situación arriba de la ficha, comparativa antes/después en las solicitudes de cambio, edición de datos personales por el gestor y una vista de deuda pendiente. La búsqueda, los filtros y la edición de datos son la fase 1 de la sección F; el resto, la fase 2.

Dos matices sobre lo que pedías:

- **AJAX no hace falta para la búsqueda.** Hay 82 cuentas de deportista (55 activas). Filtrar en el navegador una tabla ya cargada es instantáneo, más simple y no abre endpoints nuevos. AJAX solo tendría sentido con miles de socios.
- **El volumen de solicitudes es bajo.** El club calcula una media de 2 o 3 solicitudes al mes (la copia local tiene 3 en total). Son unas 30 al año: automatizar la aprobación no compensa. Compensa que cada solicitud se entienda y se resuelva en una sola pantalla.

---

## B. Análisis del funcionamiento actual

### B.1 Mapa de pantallas (menú Socios, gestor de socios)

El submenú tiene 14 entradas, por este orden (`MembersMenu::order_submenu()`):

| Entrada | Clase | Qué hace |
|---|---|---|
| Socios | `Admin\MembersMenu::render_list()` / `render_member()` | Listado y ficha (`?socio=ID`) |
| Solicitudes | `Admin\RequestsPage` | Altas (con estados) y, solo con el filtro «Pendientes», cambios y bajas pedidos por socios |
| Nueva alta | `Admin\RequestsPage::render_new()` | Formulario de alta del gestor, con «Crear y aprobar» |
| Recibos | `Admin\ReceiptsPage` (+ `Payments\ChargesPanel` por hooks) | Recibos de un mes, detalle, pagos, generación, penalización, CSV, cobro con tarjeta |
| Tareas pendientes | `Admin\ListsPage::render_tasks()` | Pasos manuales sin hacer, con filtro por paso |
| Entrenador | `ListsPage::render_coach()` | Listado del entrenador (D54) |
| Por servicio | `ListsPage::render_by_service()` | Socios por servicio, texto y CSV (spec 21) |
| Welcome pack | `ListsPage::render_welcome()` | Socios activos sin pack (D55) |
| Servicios / Añadir servicio | CPT `sulayr_service` | Catálogo |
| Movimientos del monedero / Añadir movimiento / Estado del monedero | CPT `sulayr_wallet`, `Wallet\WalletBalancePage` | Monedero |
| Ajustes | `MemberSettings` (ACF options) | Tipos, matrícula, plazos, textos, emails, pasos |

Las entradas «Añadir servicio» y «Añadir movimiento» existen solo porque WordPress no deja abrir `post-new.php` de un CPT colgado de otra página si no es submenú (`register_add_new_links()`).

Todas las acciones van por `admin-post.php` con nonce y `current_user_can( sulayr_manage_members )`, redirigen y muestran el aviso con un transient (`RequestsPage::set_notice()`). El módulo de socios no tiene endpoints AJAX ni REST. La única ruta REST del plugin en este ámbito es la notificación de Redsys.

### B.2 Listado de socios

`MembersMenu::render_list()`:

- Carga **todos** los usuarios con rol `athlete` (`get_users( number => -1 )`), y por cada uno lee metas y lanza una consulta de servicios vigentes (`MemberServices::active_on()`).
- Columnas: Nº, Nombre, Email, Tipo, Estado, Servicios vigentes. Todas ordenables por URL (`SortableTable`), en PHP.
- Filtro único por estado (Activo, Congelado, Pendiente, Baja, Todos), con contadores. Por defecto, Activos.
- Sin búsqueda, sin filtro por servicio ni tipo, sin paginación (no la necesita hoy).
- La única acción es el enlace del nombre a la ficha.
- Arriba hay tres cosas mezcladas: el aviso de conservación de datos (D36), el formulario «Tarea diaria · Ejecutar ahora» y el aviso de solicitudes de alta pendientes (solo de alta, no de cambios).
- El estado se lee de la meta `sulayr_user_athlete_status`, no del historial. Es coherente porque `ReservationsAccess::apply()` la mantiene, pero son dos fuentes del mismo dato.

En local, el listado tarda 3,7 s y una página de perfil de WordPress, 2,3 s. En PROD, el listado tarda 1,9 s (medido por el club el 4 de diciembre de 2026). No es lento hoy, pero el coste crece con el número de socios y con cada columna nueva que haga una consulta por fila.

### B.3 Solicitudes

Hay dos tipos de solicitud con flujos distintos, guardadas en la misma tabla `sulayr_member_requests`:

**Altas** (`Join\JoinRequests`, `Join\JoinApproval`, `Admin\RequestsPage`): bien resueltas. Listado por estado con columna de coincidencias en la red. El detalle muestra las coincidencias, los datos editables, los consentimientos y la aprobación (cuenta nueva o vinculada, fecha, tipo, matrícula propuesta con motivo obligatorio si cambia), y el rechazo con motivo. Al aprobar se crean los pasos y se envía la bienvenida.

**Cambios y bajas pedidos por socios** (`Lifecycle\MemberChanges`, `Lifecycle\FeesAccount`, `Admin\MemberActions`):

- El socio, desde Mi cuenta → Mis cuotas, puede pedir solo dos cosas (`MemberChanges::request()`): cambiar servicios (`cambio`), si está activo, o la baja (`baja`), si está activo o congelado. No puede pedir una congelación ni un cambio de tipo. Solo puede tener una solicitud pendiente.
- El club recibe el email `request_club` («Revísala en wp-admin → Socios»), sin enlace.
- En Socios → Solicitudes, la tabla «Cambios y bajas pedidos por socios» sale **solo** cuando el filtro es «Pendientes», encima de las altas. Columnas: Pedido, Socio, Solicitud, Fecha calculada. Las resueltas no aparecen en ningún listado, solo en la ficha (registro de cambios).
- El texto de la solicitud es `MemberChanges::describe()`. Para un cambio de servicios es la **lista completa de servicios deseados** («Servicios: Cuota base, Entrenamiento genérico (Sprint)»), no la diferencia con lo actual. Para saber qué cambia hay que comparar a ojo con la ficha.
- Para resolverla hay que ir a la ficha (`#acciones`). Allí, `MemberActions::render()` muestra un aviso con la misma descripción, la fecha calculada, la elección de fecha («Desde el 1 de…» o «Al momento» con confirmación de recibo sin pagar y motivo), «Aprobar y avisar al socio» y el rechazo con motivo.
- Al aprobar (`MemberChanges::approve()` → `after_decision()`) se anota el registro, se crean los pasos `steps_change` o `steps_leave`, se envía `change_result` o `leave` y, si la fecha ya ha llegado, se aplica. El email de resultado solo dice «Tu solicitud de cambio ha sido aprobada. Se aplica desde el…», sin decir qué servicios quedan ni la cuota nueva.
- `MemberChanges::min_date_for()`: si la fecha guardada ya ha pasado, la fecha mínima pasa al día 1 del mes siguiente. Una solicitud pedida el 20 de noviembre para el 1 de diciembre y aprobada el 2 de diciembre se aplica el 1 de enero. La pantalla no avisa antes de que ocurra.

### B.4 Ficha del socio

`MembersMenu::render_member()`, en este orden y sin índice:

1. Cabecera: nº y nombre.
2. Datos (tabla de solo lectura): nº, tipo, estado, email, teléfono, DNI, sexo, nacimiento, alta, baja, talla, tutor y retribución de la junta.
3. «Editar usuario», solo si tiene `edit_user` (en la práctica, solo el administrador, o el gestor en su propia ficha).
4. Servicios: historial completo con «Precio hoy» en todas las filas, también en las cerradas.
5. Estados: historial completo.
6. Cambios, congelación y baja: solicitud pendiente, cambios programados con «Anular», y tres `<details>` (cambiar servicios o tipo, congelar, dar de baja).
7. Recibos: todos, con total, pendiente y estado; correcciones pendientes.
8. Subvenciones: lista y el formulario «Nueva subvención» siempre abierto, con una casilla por servicio.
9. Retribución mensual de la junta: formulario.
10. Pasos.
11. Welcome pack: entregas y formulario.
12. Consentimientos.
13. Registro de cambios: hasta 200 entradas en una tabla.

En una ficha real hay 6 formularios, 9 tablas y 64 campos. No aparecen en ningún sitio: el medio de cobro (`sulayr_charge_method`), si tiene tarjeta guardada y su caducidad, el saldo del monedero, la deuda total ni la cuota mensual que paga hoy.

### B.5 Cambios de servicios y cuotas

- El gestor programa cambios con el mismo componente de servicios que el formulario de alta (`JoinForm::render_services()`), que enseña el precio de cada servicio. No enseña el total actual ni el total nuevo.
- Un cambio de servicios y uno de tipo se guardan como dos filas programadas (`cambio` y `tipo`) con la misma fecha.
- La aplicación (`MemberChanges::apply()`, tarea diaria `sulayr_members_daily`) cierra y abre filas de historial, recalcula las metas de reservas, marca los recibos afectados como desfasados (D40) o regenera el del mes si el cambio es «al momento» (D27).
- Los servicios «Solo lo asigna un gestor» (spec 21) quedan fuera de lo que el socio puede pedir o quitar, y avisan por email.

### B.6 Otros ámbitos

- **Recibos.** Vista por mes, ordenable, con totales, generación, penalización, CSV y el panel de cobro con tarjeta. No hay vista entre meses ni por deudor.
- **Monedero.** CPT aparte, con su propia pantalla de saldos. La ficha no muestra el saldo.
- **Pasos.** Por socio y en «Tareas pendientes». Se marcan de uno en uno.
- **Comunicación.** Solo emails automáticos (`MemberMailer`, plantillas en Ajustes). No se registran en la ficha: no se puede saber qué emails ha recibido un socio. No hay envío a grupos ni forma de copiar los emails de un filtro (solo el listado del entrenador y «Por servicio» tienen copia).
- **Incidencias.** No existen como concepto. No hay notas internas en la ficha.
- **Roles.** `sulayr_member_manager` (`sulayr_manage_members`, `sulayr_view_member_log`) sin `edit_users`. Los permisos se comprueban por capacidad, como manda la convención.
- **Reingreso.** Una ficha de baja dice «crea una nueva alta (reingreso) en Socios → Nueva alta». El gestor tiene que volver a teclear los datos; el sistema ya sabe vincular la cuenta por email o DNI.

---

## C. Problemas y oportunidades detectadas

Se marca cada punto como **problema real** (impide o retrasa una tarea, o da información errónea) o **preferencia** (mejora la comodidad, no bloquea).

### C.1 Listado

| # | Hallazgo | Tipo |
|---|---|---|
| C1.1 | No hay búsqueda. Para encontrar a alguien hay que ordenar y leer, o usar Ctrl+F (que no busca por DNI ni teléfono, que no están en la tabla). | Problema real |
| C1.2 | Solo se filtra por estado. No se puede ver «quién tiene natación», «quién es junta» o «quién debe dinero» sin ir a otra pantalla («Por servicio» cubre solo el servicio). | Problema real |
| C1.3 | El estado es texto plano. No se distingue un congelado que vuelve el mes que viene, una baja programada ni un socio con solicitud pendiente. | Problema real |
| C1.4 | Una consulta de servicios por socio y lectura de metas por fila. Hoy aguanta, pero cada columna nueva (deuda, cambios) multiplica el coste si se hace igual. | Riesgo técnico |
| C1.5 | El botón «Ejecutar ahora» de la tarea diaria está en la cabecera del listado, que es la pantalla más visitada. Es una acción de mantenimiento. | Preferencia |
| C1.6 | El aviso de solicitudes pendientes solo cuenta altas. El globo del menú sí suma cambios y bajas. | Inconsistencia |

### C.2 Solicitudes

| # | Hallazgo | Tipo |
|---|---|---|
| C2.1 | La descripción de un cambio de servicios es la lista final, no la diferencia. El gestor tiene que comparar a mano con la ficha. | Problema real |
| C2.2 | No se ve la cuota actual ni la resultante. Sin ella, el gestor no puede explicar al socio cuánto pagará ni detectar un error. | Problema real |
| C2.3 | Para resolver hay que salir de la bandeja a la ficha y buscar el bloque `#acciones` en medio de la página. | Problema real |
| C2.4 | Las solicitudes de cambio y baja resueltas no se pueden consultar en la bandeja: solo las altas tienen filtros por estado. | Problema real |
| C2.5 | Si se resuelve después de la fecha calculada, el cambio se va un mes más tarde (`min_date_for()`) sin aviso previo. Al socio se le dijo otra fecha en Mis cuotas. | Problema real |
| C2.6 | El email al club no enlaza la solicitud. El de resultado al socio no dice qué servicios quedan ni la cuota nueva. | Problema real (menor) |
| C2.7 | No se ven las consecuencias de aprobar: pierde o gana reservas de natación, entra o sale del listado del entrenador, qué pasos se crearán, si el recibo del mes quedará desfasado. | Problema real |
| C2.8 | El socio no puede pedir una congelación. | No es un problema: decisión del club (sección G). La congelación es solo del gestor y el socio no debe verla como opción. |
| C2.9 | Solo se puede aprobar o rechazar entera. Si el gestor acepta una parte, tiene que rechazar y programar el cambio a mano. | Preferencia (volumen bajo) |

### C.3 Ficha

| # | Hallazgo | Tipo |
|---|---|---|
| C3.1 | No hay resumen. La situación (al día o con deuda, qué paga, qué tiene pendiente) obliga a recorrer 13 bloques. | Problema real |
| C3.2 | No aparecen el medio de cobro, la tarjeta y su caducidad, el saldo del monedero ni la deuda total. Con el pago online en marcha, son datos de consulta diaria. | Problema real |
| C3.3 | El gestor no puede editar datos personales, aunque D33 se lo encarga. Tampoco el email, el sexo, el medio de cobro, la talla ni el tutor. Hoy depende del administrador. | Problema real (contradice D33) |
| C3.8 | Los cambios de datos que el socio hace en Mi cuenta del club (email, teléfono, nombre) no llegan a la ficha local de reservas (`wp_2_sulayr_swim_swimmers`, que guarda su propia copia de email, teléfono y DNI). La sincronización de reservas (`ClubSync`, `profile_update`) solo corre para quien tiene `manage_options`, y ni Detalles de la cuenta ni Perfil de deportista llaman a `ReservationsSync`. Hoy no hay ninguna diferencia en la copia local, pero el fallo está latente. | Problema real (latente) |
| C3.9 | El cambio de email desde Mi cuenta del club (Detalles de la cuenta de WooCommerce, `WC_Form_Handler::save_account_details()`) es inmediato y sin confirmación. D33 dice «con verificación de WordPress». Reservas sí confirma el email nuevo con un enlace de un solo uso (`EmailChangeService`). En esa misma pantalla, el deportista puede cambiar su nombre y apellidos, que D33 reserva al gestor. (`UserService::update_user_profile()` no tiene llamadas.) | Problema real (contradice D33) |
| C3.4 | Formularios de uso raro (subvenciones, retribución de la junta, welcome pack) están siempre abiertos y ocupan más que los datos. | Preferencia con impacto real en el tiempo de lectura |
| C3.5 | «Precio hoy» en filas de historial cerradas confunde: parece lo que pagó, y no lo es. | Problema real (menor) |
| C3.6 | El registro de cambios muestra hasta 200 filas sin filtro por área. En la copia de PROD hay 426 entradas de datos, 180 de estado y 158 de recibos. | Preferencia |
| C3.7 | «Volver a socios» pierde el filtro y el orden del listado. No hay anterior/siguiente. | Preferencia |

### C.4 Otros

| # | Hallazgo | Tipo |
|---|---|---|
| C4.1 | No hay vista de deuda entre meses. Para saber quién debe hay que abrir cada mes de Recibos. | Problema real |
| C4.2 | 14 entradas de submenú; cuatro son listados parecidos y dos son atajos técnicos de «Añadir». | Preferencia con impacto en orientación |
| C4.3 | No queda constancia de los emails enviados a cada socio. | Problema real (soporte) |
| C4.4 | No hay notas internas por socio («llamó el 3/12, paga a final de mes»). Hoy se pierden o van a WhatsApp. | Problema real |
| C4.5 | El reingreso obliga a volver a teclear los datos de un antiguo socio. | Problema real (menor) |
| C4.6 | Helpers de formulario duplicados (`open_form()` y `button()` en `MemberActions`, `ReceiptsPage` y `ListsPage`) y estilos en línea en `MemberActions`. Cualquier rediseño debería unificarlos antes. | Técnico |

### C.5 Lo que funciona y conviene mantener

- Historial por filas, cambios programados y registro solo de inserción. Es la base de todo lo demás y permite calcular «antes» y «después» sin inventar nada.
- Las fechas efectivas el día 1 y el plazo de aviso: reglas simples que el socio entiende.
- El flujo de altas: coincidencias en toda la red, vincular o crear, matrícula propuesta con motivo y pasos automáticos.
- `MemberSummary::projected()`, que ya calcula la situación de un socio en una fecha futura. Sirve tal cual para la comparativa de C2.2.
- `ServiceCatalog::price_for()` y `ReceiptCalculator`: el precio y el recibo se calculan en un solo sitio.
- Las tablas ordenables (`SortableTable`) y la marca Sulayr en todas las pantallas.
- Los permisos por capacidad y los nonces en todas las acciones.

---

## D. Propuestas de mejora

Formato de cada propuesta: problema, propuesta, beneficio, complejidad, prioridad y dependencias.

### D.1 Listado de socios

#### L1 · Búsqueda instantánea

- **Problema:** C1.1.
- **Propuesta:** un campo «Buscar» encima de la tabla que filtra las filas ya cargadas mientras se escribe, sin recargar. Busca en nombre, apellidos, email, nº de socio, DNI y teléfono, sin distinguir tildes ni mayúsculas. DNI y teléfono van en un atributo `data-` de la fila, sin columna visible. El texto se guarda en la URL (`?q=`) para que «Volver» lo conserve (ver F6). Atajo de teclado `/` para enfocar el campo.
- **Por qué no AJAX:** con menos de 100 socios, el filtrado en el navegador es instantáneo y no necesita un endpoint ni permisos nuevos. Si algún día hay más de 1.000 socios, se cambia a paginación en servidor con la misma interfaz.
- **Beneficio:** encontrar a un socio pasa de leer una tabla a escribir tres letras.
- **Complejidad:** baja. **Prioridad:** alta.
- **Dependencias:** ninguna. El listado debe cargar «Todos» por defecto, u ofrecer «buscar en todos los estados», para no esconder a alguien de baja.

#### L2 · Filtros combinables

- **Problema:** C1.2.
- **Propuesta:** una barra de filtros que se combinan entre sí y con la búsqueda: estado (varios a la vez), tipo de socio, servicio (y opción), «con deuda», «con solicitud pendiente», «con cambio programado», «congelado que vuelve este mes» y medio de cobro (tarjeta u otro). Se filtra en el navegador, como L1, y los filtros van en la URL para compartir un enlace o volver. Los contadores de cada estado se recalculan con los filtros activos.
- **Beneficio:** sustituye consultas que hoy exigen varias pantallas («activos con natación que deben dinero»).
- **Complejidad:** media (el coste está en preparar los datos de L4, no en el filtro). **Prioridad:** alta.
- **Dependencias:** L4 para la deuda, los cambios y el medio de cobro. «Por servicio» (spec 21) puede seguir como está; este filtro no la sustituye, porque aquella tiene la copia en texto y los meses.

#### L3 · Columna de situación con distintivos

- **Problema:** C1.3.
- **Propuesta:** el estado pasa a ser un distintivo de color (los de recibos ya existen en `BrandStyles`) y se añade una columna «Avisos» con iconos y texto corto:
  - «Solicitud» (enlace a la solicitud, L-S2);
  - «Cambia el 1/1» o «Baja el 1/1» (cambio programado);
  - «Vuelve el 1/2» (congelado);
  - «Debe 47,00 €» (rojo si hay recibos impagados, ámbar si solo pendientes);
  - «Tarjeta caduca 01/27»;
  - «2 pasos».
  
  Se quita la columna Email, que pasa al título del nombre o a la búsqueda, para dejar sitio.
- **Beneficio:** el listado contesta «¿hay algo que hacer con este socio?» sin abrir la ficha.
- **Complejidad:** media. **Prioridad:** alta.
- **Dependencias:** L4.

#### L4 · Carga de datos en bloque

- **Problema:** C1.4.
- **Propuesta:** construir las filas con pocas consultas agregadas en lugar de una por socio: servicios vigentes de todos (una consulta a `sulayr_member_services`), cambios programados y solicitudes pendientes (una a `sulayr_member_requests`), deuda por socio (una suma a `sulayr_receipts` menos pagos), tarjetas activas (una a `sulayr_payment_cards`) y pasos pendientes (una a `sulayr_member_tasks`). Las metas ya vienen en caché con `get_users( fields => all_with_meta )`. Se puede encapsular en una clase de solo lectura (`MemberListData`) para que no se repita en otras pantallas.
- **Beneficio:** el listado no se vuelve lento al añadir columnas; base técnica de L2, L3 y O1.
- **Complejidad:** media. **Prioridad:** alta (va con L2 y L3).
- **Dependencias:** ninguna funcional. Hay que respetar que la deuda se calcula igual que `Receipts::outstanding()` y `display_status()`, sin duplicar la regla: lo ideal es extraer esa regla a un método que acepte datos ya cargados.

#### L5 · Acciones sobre la selección: copiar emails y exportar

- **Problema:** C4.3 (comunicación) y la petición de acciones rápidas.
- **Propuesta:** casillas por fila y, sobre la tabla, dos acciones para la selección (o para todo lo filtrado): «Copiar emails» (separados por comas, para pegar en CCO) y «Exportar CSV» (las columnas visibles más DNI y teléfono). Por fila, enlaces directos «Recibos», «Cambiar», «Pasos» que abren la ficha en esa sección.
- **Sobre las acciones rápidas sin entrar en la ficha:** se desaconsejan para cambios, congelaciones, bajas y pagos. Todas necesitan una fecha efectiva, una confirmación sobre el recibo del mes o un motivo, y conviene ver el contexto del socio antes. Hacerlas desde una fila llevaría a errores difíciles de deshacer (los recibos pagados no se cambian). Las acciones masivas que sí tienen sentido son las de solo lectura o salida: copiar, exportar.
- **Beneficio:** convocatorias y avisos a un grupo («todos los de natación») sin construir un sistema de correo.
- **Complejidad:** baja. **Prioridad:** media.
- **Dependencias:** L2. El CSV con datos personales debe exigir `sulayr_manage_members` y quedar fuera de caché, como el resto de exportaciones del módulo.

### D.2 Solicitudes

#### S1 · Bandeja única de solicitudes por tipo y estado

- **Problema:** C2.4 y C1.6.
- **Propuesta:** Socios → Solicitudes con pestañas por tipo (Todas · Altas · Cambios de servicios · Bajas) y filtro por estado (Pendientes · Aprobadas · Rechazadas · Canceladas o caducadas), sobre la misma tabla `sulayr_member_requests`. Columnas comunes: Tipo (distintivo), Socio o solicitante, Resumen (con la diferencia de S3), Recibida hace N días, Se aplica desde, «Decidir antes del…» (S4). Orden por defecto: la fecha límite más cercana primero. El aviso del listado de socios cuenta todas las pendientes, como el globo del menú.
- **Sobre la prioridad por tipo:** con 2 o 3 solicitudes al mes, una prioridad manual no aporta. La urgencia real es la fecha límite de S4, y se calcula sola.
- **Beneficio:** una sola bandeja, con histórico consultable.
- **Complejidad:** media. **Prioridad:** alta.
- **Dependencias:** S3 para el resumen. Las altas mantienen su detalle actual, que funciona bien.

#### S2 · Resolver un cambio o una baja desde su propia página

- **Problema:** C2.3.
- **Propuesta:** cada solicitud de cambio o baja tiene un detalle (`?page=sulayr-socios-solicitudes&cambio=ID`), como ya lo tienen las altas, con tres bloques:
  1. **Situación del socio:** el resumen de F1 (estado, tipo, cuota actual, deuda, recibo del mes y su estado, cambios ya programados, medio de cobro).
  2. **Qué pide:** la comparativa de S3, con sus consecuencias.
  3. **Decisión:** fecha efectiva (la calculada, o «al momento» si el recibo del mes no está pagado, que el sistema comprueba y muestra en lugar de pedir al gestor que lo confirme), botón «Aprobar y avisar» y rechazo con motivo. Hay plantillas de motivo editables en Ajustes para no escribir siempre lo mismo.
  
  La ficha sigue mostrando el aviso de solicitud pendiente, con un enlace a este detalle en lugar de un formulario propio, para que no haya dos sitios que aprueban.
- **Beneficio:** revisar, entender y resolver en una pantalla y un clic. Menos riesgo de aprobar sin mirar el recibo.
- **Complejidad:** media. **Prioridad:** alta.
- **Dependencias:** F1 (mismo componente de resumen), S3. Reutiliza `MemberChanges::approve()` y `reject()` sin cambios. La comprobación «recibo del mes sin pagar» ya existe (`check_unpaid()`): se trata de enseñarla antes, no de cambiar la regla D27.

#### S3 · Comparativa antes / después con la cuota

- **Problema:** C2.1, C2.2 y C2.7. Es el punto 2.4 de tu encargo.
- **Propuesta:** una tabla de dos columnas, «Ahora» y «Desde el 1/1/2027», con una fila por servicio del catálogo que el socio tenga o pida:

  | Servicio | Ahora | Desde el 1/1/2027 | |
  |---|---|---|---|
  | Cuota base | 22,00 € | 22,00 € | = |
  | Entrenamiento genérico | Sprint · 11,00 € | — | **Quita** |
  | Natación | — | 25,00 € | **Añade** |
  | **Total mensual** | **33,00 €** | **47,00 €** | **+14,00 €** |

  Los precios salen de `ServiceCatalog::price_for()` con el tipo de socio **de la fecha efectiva** y la fecha efectiva (no la de hoy), para que una subida de precio ya programada salga bien. Se muestran la bonificación de D48 y las subvenciones vigentes si las hay, con el mismo cálculo que el recibo. La columna «Después» sale de `MemberSummary::projected()`, que ya incluye los cambios programados anteriores.

  Debajo, las **consecuencias**, calculadas a partir del catálogo y no escritas a mano:
  - «Gana acceso a reservas de natación» o «Pierde acceso…» (`grants_swimming`);
  - «Entra en el listado del entrenador» o «Sale…» (`coach_list`);
  - «Se crearán estos pasos: …» (`steps_change` o `steps_leave`);
  - «Se enviará al socio el email: …»;
  - si es «al momento»: «El recibo de diciembre se regenerará: pasa de X € a Y €»; si no, «Los recibos ya generados desde esa fecha quedarán desfasados».
  
  Si se rechaza: «El socio sigue igual y recibe el email con el motivo».

  El mismo componente se usa en tres sitios: el detalle de la solicitud (S2), el formulario del gestor «Cambiar servicios o tipo» de la ficha (C1) y, en versión simple (solo totales), Mis cuotas del socio (C2).
- **Alternativas valoradas:** una sola línea de texto «Añade Natación, quita Entrenamiento (+14 €/mes)» es suficiente para la bandeja (S1) y los emails (S5), pero no para decidir. Dos tarjetas lado a lado se leen peor que la tabla cuando hay más de tres servicios.
- **Beneficio:** el gestor ve qué cambia, cuánto y qué arrastra, sin abrir nada más.
- **Complejidad:** media. **Prioridad:** alta.
- **Dependencias:** necesita un cálculo de «cuota mensual de una situación» que hoy no existe aislado. `ReceiptCalculator::lines()` trabaja por socio y mes desde el historial, no desde una situación hipotética. Hay que extraer la parte de precios a una función que reciba servicios, tipo y fecha, y que `ReceiptCalculator` la use, para no tener dos cálculos que puedan divergir. **Falta información:** si una subvención termina o empieza entre hoy y la fecha efectiva, ¿se muestra la del mes efectivo? Se propone que sí, y que se diga.

#### S4 · Fecha límite de decisión visible

- **Problema:** C2.5.
- **Propuesta:** cada solicitud pendiente muestra «Decidir antes del 30/11 para que se aplique el 1/12», calculado con la misma regla que `min_date_for()`. Tres días antes, pasa a ámbar en la bandeja y el listado. Cuando vence, se muestra en rojo: «Si la apruebas hoy, se aplicará el 1/1 (el socio pidió el 1/12)». En ese caso, el email de aprobación al socio dice la fecha nueva y por qué.
- **Beneficio:** evita retrasos de un mes involuntarios y explica al socio la fecha real.
- **Complejidad:** baja. **Prioridad:** alta.
- **Dependencias:** S1. No cambia la regla D25 ni D26.

#### S5 · Emails de solicitudes más útiles

- **Problema:** C2.6.
- **Propuesta:**
  - `request_club`: añadir el marcador `{enlace}` al detalle de la solicitud y `{resumen}` con la diferencia («Añade Natación, quita Entrenamiento · +14 €/mes»).
  - `change_result`: añadir `{servicios}` (la lista final) y `{cuota}` (la nueva cuota mensual), y en el rechazo `{motivo}` (ya existe).
  
  Los textos siguen editables en Ajustes; solo se añaden marcadores.
- **Beneficio:** el gestor llega a la solicitud con un clic. El socio sabe qué tendrá y cuánto pagará, sin escribir para preguntarlo.
- **Complejidad:** baja. **Prioridad:** media.
- **Dependencias:** S3 para el resumen y la cuota.

#### S6 · Congelación pedida por el socio · descartada

Descartada por el club el 4 de diciembre de 2026: la congelación la decide y la programa solo un gestor, y el socio no debe verla como opción. Se mantiene D31 tal cual. Consecuencia para el resto de propuestas: nada de lo que ve el socio (Mis cuotas, emails, C2) debe mencionar la congelación salvo cuando ya está congelado (fecha de vuelta), como hoy.

#### S7 · Aprobar con cambios

- **Problema:** C2.9.
- **Propuesta:** en el detalle de la solicitud, «Aprobar con cambios» abre la selección de servicios precargada con lo pedido. El gestor ajusta y aprueba; el email al socio dice qué se ha aprobado y por qué difiere. Se guarda lo pedido y lo aprobado.
- **Beneficio:** evita rechazar y rehacer a mano cuando solo una parte no encaja (por ejemplo, una incompatibilidad).
- **Complejidad:** media. **Prioridad:** baja.
- **Dependencias:** S2, S3. Requiere guardar en la solicitud los servicios aprobados aparte de los pedidos.

#### Sobre la aprobación automática

Se ha valorado aprobar solos los casos sin riesgo (por ejemplo, dejar un servicio no gestionado, sin deuda y dentro de plazo). **No se recomienda.** Con 2 o 3 solicitudes al mes, y con S2 dejando cada una en un clic, ahorraría unos minutos al mes. Además quitaría al gestor la ocasión de ver una deuda o una baja encubierta, y añadiría una regla más que mantener. Si el volumen crece, la base ya estaría hecha: S3 calcula todo lo que una regla automática necesitaría para decidir.

### D.3 Ficha del socio

#### F1 · Resumen de situación arriba de la ficha

- **Problema:** C3.1 y C3.2.
- **Propuesta:** debajo del nombre, una franja de tarjetas que se leen en cinco segundos:
  1. **Estado:** distintivo, desde cuándo y lo siguiente que va a pasar («Congelado · vuelve el 1/2/2027» o «Baja programada el 1/1/2027»).
  2. **Cuota:** tipo de socio, servicios vigentes y total mensual de hoy. Si hay un cambio programado: «Desde el 1/1: 47,00 €».
  3. **Pagos:** deuda total y nº de recibos pendientes o impagados (enlace a la sección), estado del recibo del mes, medio de cobro, tarjeta guardada (últimos 4 y caducidad, aviso si caduca en menos de 60 días) y saldo del monedero.
  4. **Pendiente de hacer:** solicitud pendiente (botón «Revisar», que lleva a S2), pasos sin hacer y correcciones pendientes del próximo recibo.
  5. **Datos clave:** nº de socio, email, teléfono, edad (y «menor» con el tutor) y consentimiento de imagen sí o no.
  
  Cada tarjeta enlaza a su sección.
- **Beneficio:** contesta «¿cómo está este socio?» sin bajar. Es la mejora que más tiempo ahorra en el día a día.
- **Complejidad:** media. **Prioridad:** alta.
- **Dependencias:** la deuda, igual que en L4; la tarjeta, de `Payments\PaymentCards`; el saldo, del monedero (`Wallet`). Todo de solo lectura.

#### F2 · Ficha por secciones

- **Problema:** C3.1 y C3.4.
- **Propuesta:** después del resumen, la ficha se divide en pestañas (o un índice fijo con anclas, más sencillo y que no esconde nada al imprimir):

  | Sección | Contenido |
  |---|---|
  | Datos | Datos personales y del tutor (editables, F3), consentimientos y notas internas (O4) |
  | Servicios y estado | Servicios vigentes con su precio; cambios programados; acciones «Cambiar servicios o tipo», «Congelar» y «Dar de baja»; historial de servicios, estados y tipo, plegado |
  | Recibos y pagos | Recibos, correcciones, medio de cobro y tarjeta, monedero (saldo y últimos movimientos), subvenciones y retribución de la junta |
  | Seguimiento | Pasos, welcome pack y solicitudes (altas y cambios) del socio con su estado |
  | Registro | Registro de cambios con filtro por área (F5) |

  Los formularios de uso raro («Nueva subvención», «Registrar entrega», retribución) pasan a botones que despliegan el formulario. La sección abierta va en la URL (`#recibos`) para volver a ella después de una acción, como ya se hace con las anclas.
- **Beneficio:** la ficha pasa de 13 bloques seguidos a 5 secciones con nombre, y separa lo que se consulta de lo que se edita.
- **Complejidad:** media. **Prioridad:** media (alta si se hace junto con F1).
- **Dependencias:** C4.6: unificar antes los helpers de formulario y los estilos en línea, o el rediseño triplicará el trabajo.

#### F3 · El gestor edita los datos personales

- **Problema:** C3.3. Contradicción entre D33 y la implementación.
- **Propuesta:** en la sección Datos de la ficha, un botón «Editar datos» abre un formulario con: nombre, apellidos, email, DNI/NIE (misma validación de letra que el alta), fecha de nacimiento, sexo, teléfono, talla, datos del tutor y medio de cobro. El guardado va por `admin-post.php` con su nonce y la capacidad `sulayr_manage_members`. Escribe metas, `first_name`/`last_name` y `user_email`, que `MemberLog` ya registra solo (escucha `update_user_meta` y `profile_update`), con una nota «Editado desde la ficha» mediante `MemberLog::with_note()`. Reservas se actualiza con la sincronización de F7 (ver dependencias).
- **Beneficio:** el gestor corrige un email, un DNI, el sexo mal puesto en el alta o un teléfono sin pedírselo al administrador. Cumple D33.
- **Complejidad:** media. **Prioridad:** alta.
- **Dependencias y riesgos:**
  - **Email (decidido: lo cambia el gestor).** Es el mismo usuario de red en las dos webs, así que el inicio de sesión cambia en ambas. Se propone el comportamiento nativo de WordPress cuando un administrador cambia el email de otro usuario: el cambio es inmediato y `wp_update_user()` envía el aviso «tu email ha cambiado» a la dirección **antigua** (`send_email_change_email`), que es la protección contra un cambio por error o malintencionado. La confirmación por enlace a la dirección nueva es el flujo de cuando el usuario cambia su propio email (lo que hace reservas, y lo que debería hacer Mi cuenta del club: F7). Antes de guardar se comprueba que el email no lo use otra cuenta de la red (`email_exists()`), con el mismo mensaje que el alta.
  - **Reservas (decidido: debe verse el cambio).** Reservas guarda su propia copia de email, teléfono, nombre y DNI en `wp_2_sulayr_swim_swimmers`. Su hook de sincronización solo corre para quien tiene `manage_options`, y el gestor no lo tiene. Por eso F3 debe llamar a `ReservationsSync::sync()` después de guardar, igual que ya hace `ReservationsAccess`. No hay que tocar el plugin de reservas.
  - **Sexo (decidido: editable también aquí).** Hoy lo edita el gestor de ranking en Ranking → Deportistas. Las dos pantallas escriben la misma meta (`sulayr_member_sex`) y el ranking se recalcula en `shutdown` sea cual sea el origen, así que no se pisan. Hay que comprobarlo en las pruebas.
  - **Nº de socio:** no editable aquí. Tiene reglas de unicidad (`MemberFields`) y no debería cambiar.
  - **Medio de cobro:** cambiarlo a «tarjeta» sin tarjeta guardada debe avisar. Afecta al cobro mensual (`ChargeMethod`, `MonthlyCharges`).

#### F7 · Mi cuenta del club: email con confirmación y datos que llegan a reservas

- **Problema:** C3.8 y C3.9.
- **Propuesta:**
  1. Cuando el socio cambia su email en Mi cuenta del club, no se cambia al momento: se envía un enlace de un solo uso a la dirección nueva y el email solo cambia al abrirlo (24 horas, como reservas). Mientras tanto, Mi cuenta muestra «Pendiente de confirmar: nuevo@…». Se puede usar el mecanismo nativo de WordPress para el propio perfil (meta `_new_email` con su hash) o el mismo patrón que `EmailChangeService` de reservas, sin llamar a ese plugin.
  2. Después de cualquier cambio de datos desde Mi cuenta (email confirmado, teléfono, nombre), se llama a `ReservationsSync::sync()`.
- **Beneficio:** cumple D33 («con verificación de WordPress»), evita que un error al teclear deje al socio sin poder entrar, y mantiene reservas al día.
- **Complejidad:** baja-media. **Prioridad:** alta (el punto 2 es un fallo latente; el 1 es la decisión D33 sin cumplir).
- **Dependencias:** F3 comparte la llamada a la sincronización. No cambia el plugin de reservas.

#### F4 · Historial de servicios legible

- **Problema:** C3.5.
- **Propuesta:** la sección Servicios muestra arriba solo los vigentes, con el precio actual. El historial completo va plegado debajo, sin la columna «Precio hoy» en las filas cerradas (o con «Precio entonces», que sale del catálogo con la fecha de inicio de la fila).
- **Beneficio:** no se confunde el precio de hoy con el que se pagó.
- **Complejidad:** baja. **Prioridad:** media.
- **Dependencias:** F2.

#### F5 · Registro de cambios filtrable

- **Problema:** C3.6.
- **Propuesta:** filtro por área (datos, servicios, estado, recibos, roles, consentimientos, tarjeta) y por autor (sistema o persona), plegado por defecto, con «Ver más» en lugar del corte silencioso en 200 filas.
- **Beneficio:** encontrar «quién cambió esto y cuándo» sin leer cientos de filas.
- **Complejidad:** baja. **Prioridad:** baja.
- **Dependencias:** ninguna. Solo para quien tiene `sulayr_view_member_log`, como ahora.

#### F6 · Navegación entre listado y ficha

- **Problema:** C3.7.
- **Propuesta:** «Volver a socios» conserva la búsqueda, los filtros y el orden (van en la URL desde L1 y L2). Botones «‹ Anterior» y «Siguiente ›» recorren los socios del filtro actual.
- **Beneficio:** repasar una lista («todos los congelados») sin volver al listado cada vez.
- **Complejidad:** baja. **Prioridad:** media.
- **Dependencias:** L1, L2.

### D.4 Cambios de servicios y cuotas (formulario del gestor)

#### C1 · Vista previa del cambio en el formulario del gestor

- **Problema:** el gestor programa un cambio sin ver el total resultante ni las consecuencias (B.5).
- **Propuesta:** en «Cambiar servicios o tipo de socio», al marcar servicios o cambiar el tipo o la fecha, se actualiza debajo la comparativa de S3 («Ahora / Después / Diferencia» y consecuencias). Los precios del catálogo para las fechas posibles se pasan a la página como datos JSON y se recalcula en el navegador, sin peticiones. El servidor vuelve a calcular al guardar, como hoy.
- **Beneficio:** el gestor ve el efecto antes de guardar, y los errores (quitar la cuota base, una incompatibilidad) se ven antes del aviso de error.
- **Complejidad:** media. **Prioridad:** media.
- **Dependencias:** S3. Es la única propuesta con cálculo de precios en el navegador. Para no duplicar reglas, el JS solo suma los importes que le da el servidor por servicio, tipo y mes; no reimplementa bonificaciones ni prorrateos (que no aplican, porque el cambio es siempre el día 1).

#### C2 · Total mensual en Mis cuotas antes de pedir el cambio

- **Problema:** el socio marca servicios y solo ve el precio de cada uno; no sabe cuánto pagará en total.
- **Propuesta:** debajo de la selección, «Ahora pagas 33,00 € al mes · Con este cambio pagarás 47,00 € desde el 1/1/2027», actualizado al marcar. Mismo cálculo que C1.
- **Beneficio:** menos solicitudes equivocadas y menos preguntas al club.
- **Complejidad:** baja (si C1 ya existe). **Prioridad:** media.
- **Dependencias:** C1. Los servicios «Solo lo asigna un gestor» que el socio tiene cuentan en el total, aunque no pueda tocarlos.

#### C3 · Agrupar cambio de servicios y de tipo

- **Problema:** un cambio de servicios y de tipo en la misma fecha se guarda como dos filas programadas. En la ficha salen como dos cambios y se anulan por separado.
- **Propuesta:** mostrarlos juntos en la tabla de programados («1/1/2027 · Tipo: Junta · Servicios: …») y anularlos juntos, sin cambiar cómo se guardan.
- **Beneficio:** lo que el gestor hizo en un formulario se ve como una sola cosa.
- **Complejidad:** baja. **Prioridad:** baja.
- **Dependencias:** ninguna.

### D.5 Otros ámbitos

#### O1 · Vista de deuda pendiente (morosidad)

- **Problema:** C4.1. D28 dice que «moroso» se deriva de los recibos, pero no hay pantalla.
- **Propuesta:** en Recibos, una pestaña «Pendiente de cobro»: una fila por socio con recibos sin pagar del todo de cualquier mes, con el nº de recibos, los meses, el importe pendiente total, si alguno está ya impagado (pasado el día límite), el medio de cobro, el estado de la tarjeta y el saldo del monedero (por si se puede saldar con él, D47). Ordenable, con total general, enlace a la ficha y CSV.
- **Beneficio:** una sola vista para hacer el seguimiento de cobros, que hoy exige abrir mes a mes.
- **Complejidad:** media. **Prioridad:** alta.
- **Dependencias:** L4 (misma consulta de deuda). Con el cobro con tarjeta activo, añadir los cobros fallidos del último cargo (`MonthlyCharges`).

#### O2 · Página de inicio «Pendiente hoy»

- **Problema:** lo que requiere atención está repartido entre el globo de Solicitudes, la insignia de Tareas pendientes, Recibos y los avisos de fin de temporada.
- **Propuesta:** una primera pantalla del menú Socios (o un bloque encima del listado) con contadores que enlazan a su sitio: solicitudes pendientes (y las que vencen pronto, S4), pasos sin hacer, recibos impagados y su importe, cobros con tarjeta fallidos, cambios, bajas y vueltas de congelación que se aplican el próximo día 1, altas con fecha futura, tarjetas que caducan este mes y el estado de la tarea diaria (última ejecución y su resultado, con «Ejecutar ahora»).
- **Beneficio:** el gestor abre la web y ve qué hay que hacer, sin recorrer menús. Saca «Ejecutar ahora» de la cabecera del listado (C1.5).
- **Complejidad:** media. **Prioridad:** media.
- **Dependencias:** L4, O1 y S4 aportan los datos. Mejor hacerla después de ellos.

#### O3 · Reordenar el submenú

- **Problema:** C4.2.
- **Propuesta:** pasar de 14 a 7 entradas: Inicio (O2) · Socios · Solicitudes · Recibos · Listados (pestañas: Tareas pendientes, Entrenador, Por servicio, Welcome pack) · Catálogo y monedero (pestañas o enlaces: Servicios, Movimientos, Estado del monedero) · Ajustes. «Nueva alta» pasa a botón en Socios y en Solicitudes (ya lo es en Solicitudes). Las entradas «Añadir servicio» y «Añadir movimiento» deben seguir registradas para que WordPress deje entrar en `post-new.php`, pero pueden ocultarse del menú con CSS, que es la práctica habitual.
- **Beneficio:** menos menú y entradas agrupadas por tarea.
- **Complejidad:** baja. **Prioridad:** media.
- **Dependencias:** cambia rutas del menú que citan los manuales y las guías: hay que actualizarlos (pasada de documentación de AGENTS.md).

#### O4 · Notas internas por socio

- **Problema:** C4.4.
- **Propuesta:** en la ficha, un bloque «Notas» donde cualquier gestor añade una nota con fecha y autor (solo inserción, como el registro). Opcionalmente se fija una nota destacada, que sale en el resumen (F1) y en el listado como aviso.
- **Por qué no un sistema de incidencias:** con un gestor o dos y menos de 100 socios, un flujo de tickets con estados sería más trabajo que el problema. Una nota fechada resuelve el 90 %.
- **Beneficio:** el contexto («paga a fin de mes, acordado con la junta») queda en la ficha y no en la memoria de alguien.
- **Complejidad:** baja. **Prioridad:** media.
- **Recomendación (pedida por el club el 4 de diciembre de 2026): hacerla, con estas reglas.**
  - **Tabla propia** (`sulayr_member_notes`: socio, texto, autor, fecha, destacada), no dentro del registro de cambios. El registro no se puede editar ni borrar (D58) y una nota sí debe poder corregirse.
  - **Editable y borrable por cualquier gestor.** Una nota con un dato erróneo sobre una persona se tiene que poder rectificar o suprimir (derechos de rectificación y supresión del RGPD). Cada alta, edición o borrado deja una línea en el registro de cambios (área «notas») **sin el texto**, solo «Nota añadida/editada/borrada por X». Así queda la traza sin copiar el dato.
  - **Solo hechos de gestión.** Un texto fijo bajo el campo: «Solo datos de gestión (pagos, acuerdos, avisos). No escribas datos de salud, opiniones ni datos de terceros». Los datos de salud son categoría especial y el club decidió no tratarlos (D8).
  - **Conservación:** la misma que la ficha. Se borran o se anonimizan con el resto de datos del antiguo socio cuando se aplique el botón de anonimizar de SPEC-PROTECCION-DE-DATOS.
  - **Visibilidad:** solo gestores de socios (`sulayr_manage_members`). Nunca en Mi cuenta. Si el socio pide acceso a sus datos (derecho de acceso), las notas entran en lo que se le entrega, así que se escriben pensando en que el socio puede leerlas.
- **Dependencias:** añadir el tratamiento al registro de actividades (borrador en Drive) en la sección de gestión de socios. No necesita texto nuevo en la política de privacidad si ya cubre «gestión administrativa de los socios»; hay que comprobarlo en la v2.

#### O5 · Emails enviados en la ficha

- **Problema:** C4.3.
- **Propuesta:** `MemberMailer::send()` anota en el registro de cambios (área nueva «comunicaciones») cada email enviado a un socio: plantilla, asunto, destinatarios y resultado de `wp_mail()`. Sin el cuerpo, para no duplicar datos. Se ve en el registro con su filtro (F5).
- **Beneficio:** contestar «¿le llegó el aviso de cargo?» sin mirar el servidor de correo. Con el cobro con tarjeta (avisos de cargo, cobro y fallo), esa pregunta será habitual.
- **Complejidad:** baja. **Prioridad:** media-alta.
- **Recomendación (pedida por el club el 4 de diciembre de 2026): hacerla, solo con metadatos.**
  - Se guarda: fecha, plantilla (`welcome`, `tpv_charged`…), asunto ya con los marcadores sustituidos, destinatarios (socio, tutor, club) y si `wp_mail()` lo aceptó. **No** se guarda el cuerpo: repetiría datos que ya están en recibos y cargos, y engordaría el registro.
  - Dentro del registro de cambios (área «comunicaciones»), no en una tabla aparte. Es un hecho que no se edita, como el resto del registro, y así se ve en la misma línea de tiempo que el cambio que lo provocó, con el filtro de F5.
  - «Aceptado» no significa «entregado»: WordPress no sabe si el correo llegó o cayó en spam. La pantalla lo dirá así («Enviado» y no «Recibido»).
  - Conservación: la del registro de cambios, que fija SPEC-PROTECCION-DE-DATOS.
- **Dependencias:** solo `MemberMailer::send()`; todos los emails a socios pasan por ahí. Los emails propios de WordPress (cambio de email, contraseña) no pasan, y no se registran.

#### O6 · Reingreso desde la ficha

- **Problema:** C4.5.
- **Propuesta:** en una ficha de baja, el botón «Crear reingreso» abre Nueva alta con los datos del socio ya rellenados. La aprobación sigue el flujo normal y detecta la cuenta (vincular, reingreso, recupera número).
- **Beneficio:** menos tecleo y menos errores al volver a escribir el DNI o el email.
- **Complejidad:** baja. **Prioridad:** baja.
- **Dependencias:** los consentimientos no se precargan: el socio tiene que darlos de nuevo (o el gestor registrar cómo los dio), como ahora.

#### O7 · Marcar varios pasos a la vez

- **Problema:** en Tareas pendientes, los pasos se marcan uno a uno (por ejemplo, «Alta en SportEasy» de cinco altas nuevas).
- **Propuesta:** casillas y «Marcar como hechos» en Tareas pendientes.
- **Beneficio:** pequeño, pero frecuente al principio de temporada.
- **Complejidad:** baja. **Prioridad:** baja.
- **Dependencias:** ninguna.

#### Roles y permisos

No se proponen roles nuevos. El modelo por capacidades es correcto. Lo que falla es que una capacidad que el gestor necesita, editar datos personales, no tiene pantalla (F3). Recomendaciones:

- F3 debe usar `sulayr_manage_members` y no dar `edit_users`. Dar `edit_users` en multisite abriría la edición de cualquier usuario de la red, incluidos los de reservas.
- Las exportaciones nuevas (L5, O1) deben comprobar la capacidad igual que las actuales y no guardar ficheros en disco.

### D.6 Base técnica previa (no visible para el gestor)

#### T1 · Unificar helpers y estilos del módulo

- **Problema:** C4.6.
- **Propuesta:** un único helper de formularios y botones de acción (nonce, `action`, campos ocultos, confirmación) y mover los estilos en línea de `MemberActions` a `BrandStyles`. Extraer el componente «resumen de socio» (F1) y el de «comparativa» (S3) como clases de presentación reutilizables.
- **Beneficio:** que F1, F2, S2, S3 y C1 se construyan una vez y se vean igual en todas partes.
- **Complejidad:** baja. **Prioridad:** alta como paso previo de la fase 2.
- **Dependencias:** ninguna funcional.

---

## E. Priorización

| ID | Mejora | Área | Prioridad | Complejidad | Beneficio esperado |
|---|---|---|---|---|---|
| L1 | Búsqueda instantánea | Listado | Alta | Baja | Encontrar a un socio en segundos, también por DNI o teléfono |
| L2 | Filtros combinables | Listado | Alta | Media | Consultas cruzadas (servicio, tipo, deuda, pendientes) en una pantalla |
| L3 | Columna de situación con distintivos | Listado | Alta | Media | Ver qué socios necesitan atención sin abrir la ficha |
| L4 | Carga de datos en bloque | Listado (técnica) | Alta | Media | Listado rápido con más columnas; base de L2, L3, O1 y O2 |
| L5 | Copiar emails y exportar la selección | Listado / comunicación | Media | Baja | Avisos a grupos y listados ad hoc sin otra herramienta |
| S1 | Bandeja única de solicitudes | Solicitudes | Alta | Media | Todo lo pendiente y lo resuelto en un sitio |
| S2 | Resolver la solicitud en su página | Solicitudes | Alta | Media | Revisar y decidir en una pantalla y un clic |
| S3 | Comparativa antes/después con cuota y consecuencias | Solicitudes / cuotas | Alta | Media | Saber qué cambia, cuánto cuesta y qué arrastra |
| S4 | Fecha límite de decisión | Solicitudes | Alta | Baja | Evitar retrasos de un mes involuntarios |
| S5 | Emails con enlace, resumen y cuota | Solicitudes / comunicación | Media | Baja | Menos clics para el gestor y menos dudas del socio |
| S6 | Congelación pedida por el socio | Solicitudes | Descartada | — | Decisión del club: solo la programa un gestor |
| S7 | Aprobar con cambios | Solicitudes | Baja | Media | Evitar rechazar y rehacer a mano |
| F1 | Resumen de situación en la ficha | Ficha | Alta | Media | Situación del socio en cinco segundos |
| F2 | Ficha por secciones | Ficha | Media | Media | Separar consulta y edición; menos scroll |
| F3 | Edición de datos personales por el gestor (email y sexo incluidos) | Ficha / permisos | Alta | Media | Cumplir D33 sin depender del administrador; reservas al día |
| F7 | Mi cuenta: email con confirmación y sincronización con reservas | Mi cuenta / reservas | Alta | Baja-media | Cumplir D33 y cerrar un fallo latente de sincronización |
| F4 | Historial de servicios legible | Ficha | Media | Baja | No confundir el precio de hoy con el pagado |
| F5 | Registro filtrable | Ficha | Baja | Baja | Encontrar un cambio concreto rápido |
| F6 | Volver y anterior/siguiente con filtros | Ficha / listado | Media | Baja | Repasar listas sin perder el contexto |
| C1 | Vista previa del cambio (gestor) | Cuotas | Media | Media | Ver el efecto antes de guardar |
| C2 | Total mensual en Mis cuotas | Cuotas (socio) | Media | Baja | Solicitudes más acertadas, menos preguntas |
| C3 | Agrupar cambio de servicios y de tipo | Cuotas | Baja | Baja | Un cambio se ve como una sola cosa |
| O1 | Vista de deuda pendiente | Pagos | Alta | Media | Seguimiento de cobros en una vista |
| O2 | Página «Pendiente hoy» | Navegación | Media | Media | Saber qué hacer al entrar |
| O3 | Reordenar el submenú | Navegación | Media | Baja | Menú de 14 a 7 entradas |
| O4 | Notas internas | Ficha / incidencias | Media | Baja | Contexto del socio guardado y fechado |
| O5 | Emails enviados en el registro | Comunicación | Media-alta | Baja | Saber qué se envió y cuándo (avisos de cobro con tarjeta) |
| O6 | Reingreso desde la ficha | Altas | Baja | Baja | Menos tecleo y errores en reingresos |
| O7 | Marcar varios pasos a la vez | Tareas | Baja | Baja | Menos clics al principio de temporada |
| T1 | Unificar helpers y componentes | Técnica | Alta (previa) | Baja | Rediseño coherente y más barato |

---

## F. Propuesta de evolución

Cada fase se puede desplegar sola, en este orden. Cada una debería tener su spec (o una sección nueva en `SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md`) y su fila en `docs/PRIORIDADES.md` antes de empezar.

**Criterio para todas las fases (decidido el 4 de diciembre de 2026):** se diseña para PC, pero todo tiene que funcionar en el móvil. En el móvil vale el scroll horizontal en tablas. Las tablas van dentro de un contenedor con desplazamiento horizontal (no rompen la página), las tarjetas del resumen (F1) y los filtros (L2) se apilan en una columna y los botones de acción no dependen de pasar el ratón por encima.

### Fase 1 · Encontrar, ver y corregir datos (sin cambios de reglas)

L4, L1, L2, L3, F6, F3, F7 y S4.

Resuelve los dos problemas que más tiempo cuestan (encontrar socios y saber su situación desde el listado) y la contradicción de D33, en los dos lados: el gestor edita los datos (F3) y el socio cambia su email con confirmación (F7). Las dos comparten la sincronización con reservas. Ninguna propuesta cambia reglas de negocio. S4 es pequeña y evita un error real.

Las decisiones que hacían falta (email y sexo editables por el gestor, y reservas al día) están tomadas: sección G.

### Fase 2 · Entender y decidir

T1, S3, F1, S1, S2, S5, O5, O1 y C1.

El componente de cálculo de cuota (S3) es el núcleo. O5 entra aquí porque es barata, toca `MemberMailer` igual que S5 y, cuando el cobro con tarjeta se reactive, contestará las preguntas sobre los avisos de cargo. Con él se construyen el resumen de la ficha, la bandeja y el detalle de solicitudes, los emails y la vista previa del gestor. O1 entra aquí porque comparte la consulta de deuda con F1 y L4 y porque, con el pago con tarjeta reactivado, el seguimiento de cobros será diario.

Riesgo principal: que el cálculo de la comparativa y el del recibo diverjan. Se mitiga extrayendo la parte de precios de `ReceiptCalculator` (ver S3) y probándola con PHPUnit, como el resto de cálculos puros del plugin.

### Fase 3 · Ordenar

F2, F4, F5, O3, O2, O4, C2 y L5. Definida junto con la fase 4 en la sección 24 de la spec (11 de diciembre de 2026).

Reorganiza la ficha y el menú una vez que existen sus piezas nuevas (resumen, comparativa, deuda), para no rehacer la estructura dos veces. Las notas (O4) entran con la sección Datos de F2. O2 va al final de la fase porque se alimenta de los datos de las anteriores. Hay que actualizar manuales y guías al cambiar menús y pantallas.

### Fase 4 · Según necesidad

O6, O7, C3 y S7. El club decidió hacerla con la fase 3 (spec 24, 11 de diciembre de 2026).

Mejoras pequeñas. Se recomienda decidirlas después de usar las fases 1 y 2 un par de meses.

---

## G. Decisiones del club (4 de diciembre de 2026)

| Tema | Decisión | Efecto en la propuesta |
|---|---|---|
| Email del socio | Lo puede cambiar un gestor, y también el propio socio. Sigue el flujo nativo de WordPress. Como es el mismo usuario de red, reservas tiene que reflejar el cambio. | F3 incluye el email: cambio inmediato y aviso nativo a la dirección antigua. Reservas se actualiza con `ReservationsSync::sync()`. Al revisarlo apareció F7: hoy el socio cambia su email en Mi cuenta del club sin confirmación y el cambio no llega a la copia local de reservas. |
| Sexo | Editable también por el gestor desde la ficha (puede haber errores en el alta). | Incluido en F3. |
| Volumen de solicitudes | Media de 2 o 3 al mes. | Sin aprobación automática. S2 y S3 siguen en prioridad alta; S7 sigue en baja. |
| Desde dónde se gestiona | Sobre todo desde PC, pero funcional en el móvil; vale el scroll horizontal en tablas. | Criterio común de la sección F. |
| Notas internas y registro de emails | El club pide una recomendación. | Recomendadas las dos, con las reglas de O4 (tabla propia, editable, traza sin texto, solo datos de gestión) y O5 (solo metadatos en el registro de cambios). O5 pasa a la fase 2 y O4 a la fase 3. |
| Congelación pedida por el socio | No. Solo la programa un gestor, y el socio no debe saber que existe como opción. | S6 descartada. Se mantiene D31. |
| Tiempo del listado en PROD | 1,9 s (1,8 s tras la fase 1, 4 de diciembre de 2026). | L4 se justifica por las columnas nuevas de L2 y L3, no por lentitud. Sigue en la fase 1 porque es su base. |

### Pendiente de comprobar al especificar

- **S3 (resuelto en la fase 2):** si una subvención empieza o termina entre hoy y la fecha efectiva, la comparativa usa la del mes efectivo y lo dice (spec 23, H6).
- **O4:** que la política de privacidad v2 y el registro de actividades cubren las notas internas (O4) dentro de la gestión de socios.
- **F7 (resuelto en la fase 1):** se eligió el enlace propio en Mi cuenta (spec 22, G18 a G20). Elegir entre el mecanismo nativo de WordPress para el propio perfil (`_new_email`) y un enlace propio como el de reservas. El nativo depende de pantallas de wp-admin a las que el socio no entra, así que probablemente haga falta el enlace propio en Mi cuenta.
