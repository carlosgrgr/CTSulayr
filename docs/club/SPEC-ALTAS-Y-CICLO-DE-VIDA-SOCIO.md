# SPEC — Alta y ciclo de vida del socio

**Proyecto:** Club Triatlón Sulayr / plugin `club-triatlon-sulayr`
**Estado:** Definida el 11 de noviembre de 2026. Decisiones D1 a D58 cerradas con el club (sección 3). Parte A en `main` (`fab85c343` y `892d6fcff`) y desplegada en PROD el 11 de noviembre de 2026 con FileZilla. Stripe limpiado y migración terminada en PROD ese día (sección 16.5). Partes B, C y D (secciones 18, 19 y 20, con la identidad Sulayr) implementadas y probadas en local el 11 y 12 de noviembre de 2026, en `main` (merge `21914c88d`) y su código subido a PROD el 12 de noviembre de 2026 con FileZilla (pasos 1 a 4 de [despliegue-prod.md](altas-y-ciclo-de-vida-socio/despliegue-prod.md): esquema en la versión 4 y menú Socios completo). Pasos 5 a 7 hechos ese día (archivos retirados borrados, Socios → Ajustes configurado con los datos reales y comprobaciones con un alta de prueba). Recibos en marcha desde noviembre de 2026 (paso 8). Pruebas manuales de local y PROD hechas el 12 de noviembre de 2026; quedan las que dependen de una fecha (penalización del día 20, generación automática del 1 de diciembre, baja de Diego Lardón el 1 de enero de 2027), en [pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md). Pestaña «Mis recibos» (20.8) hecha, probada y subida a PROD el 12 de noviembre de 2026. Listados de socios y recibos ordenables (20.10) en `staging` y `main` (`5cb917667`), desplegados en staging y PROD el 1 de diciembre de 2026. Servicios que solo asigna un gestor (Competición, sección 21) definidos e implementados el 2 de diciembre de 2026, en `main` y desplegados en staging y PROD ese día. Gestión de socios, fase 1 (sección 22: búsqueda y filtros en el listado, edición de datos por el gestor, email con confirmación en Mi cuenta, sincronización con reservas y fecha límite de las solicitudes) definida el 4 de diciembre de 2026, implementada y probada en local ese día en la rama `gestion-socios-fase1` (sección 22.6), en `main` (`9044fc1b3` y `c56c477e0`) y desplegada en staging y PROD el 4 de diciembre de 2026, con las comprobaciones de PROD hechas ([pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md), sección 12). Gestión de socios, fase 2 (sección 23: comparativa antes y después, resumen de la ficha, bandeja de solicitudes, registro de emails, «Pendiente de cobro» y vista previa del cambio) aprobada, implementada y probada en local el 11 de diciembre de 2026 en la rama `gestion-socios-fase2` (23.6), en `main` (`b68c2e4a8`) y desplegada y probada en staging y PROD ese día, con los textos nuevos de los emails pegados ([pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md), sección 13). Grupo propio de Competición en «Sulayr Info» por tarifa (21.6): definido e implementado el 30 de diciembre de 2026; en `main` (`391bed699`), staging y PROD desde ese día. Editar y eliminar subvenciones (sección 25): implementado y probado el 1 de enero de 2027 en la rama `feature/edit-subsidies`; en `main` (`285ab66a4`), staging y PROD desde ese día. Natación con Competición (sección 26): en `main` (`62f82d0e6`), staging y PROD desde el 1 de enero de 2027; puesta en marcha (26.3) hecha y comprobada ese día.
**Fecha:** 11 de noviembre de 2026

Esta spec sustituye el alta manual de socios (WhatsApp + Excel + alta a mano en la web) por un proceso en la web del club (blog 1): solicitud, aprobación, cambios, congelaciones, bajas, recibos mensuales y listados. Conserva el histórico de altas, bajas y cambios de servicios, y deja los Excel de Drive solo para ingresos y gastos del club.

Es la base sobre la que se apoyará más adelante [SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md](SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md) (cobro online con TPV): los recibos de esta spec son los que esa spec cobrará. Esta spec no cobra dinero.

---

## 1. Situación actual

### 1.1. Proceso manual

1. Un interesado contacta con el club. Se le envía un PDF con condiciones, tarifas y horarios. A veces prueba un entrenamiento.
2. Si se apunta, se le piden por WhatsApp: nombre y apellidos, teléfono, email, DNI, fecha de nacimiento, tarifa (básica / entrenamientos), modalidad si es entrenamientos (sprint / olímpico) y suplemento de natación (sí / no).
3. El gestor:
   - crea el usuario en la web con rol `athlete` y sus datos;
   - lo añade a la hoja «Datos de socios» de Drive;
   - añade una fila en «Pagos de cuotas 2026» en el mes y con el importe que toca;
   - añade una fila en la hoja «Welcome pack»;
   - lo da de alta en SportEasy (cobro de mensualidades).
4. Se le explica que recibirá emails de la web y de SportEasy para crear contraseñas. Si tiene entrenamientos, se le pasan los enlaces de alta en TrainingPeaks y de vinculación con el entrenador.
5. Se le añade a la comunidad de WhatsApp y se le da la bienvenida.

### 1.2. Lo que ya hay en el plugin

Datos del entorno local del 11 de noviembre de 2026; no comprobados contra PROD.

- **Rol `athlete`** (`src/Modules/Roles/AthleteRole.php`), solo en blog 1. `UserService::assign_athlete_role` lo asigna en `user_register` si el usuario no tiene rol o es `subscriber`. Mi cuenta comprueba `in_array( 'athlete', roles )`.
- **Campos ACF del deportista** (`src/Modules/Fields/UserFields/UserFields.php`): `sulayr_user_photo`, `sulayr_user_phone`, `sulayr_user_birth_date`, `sulayr_user_join_date`, `sulayr_user_dni`, `sulayr_user_membership_plan` (`basic` / `premium`), `sulayr_user_training_type` (`sprint` / `olimpic`), `sulayr_user_swimming` (`'1'` / `'0'`), `sulayr_user_is_directive`, `sulayr_user_athlete_status` (`active` / `standby` / `baja` / `moroso`). No hay número de socio, fecha de baja ni tallas.
- **Tarifas escritas en código** (`src/Modules/Subscriptions/SubscriptionProducts.php`) como productos WooCommerce ocultos: Básica 22 €, Entrenamientos 33 €, Natación 25 €, Natación directiva 29,50 €. En local hay 10 productos duplicados; en PROD, 4.
- **Stripe** (`StripeService`, `SubscriptionService`, `StripeWebhookHandler`, endpoint `mis-pagos`): suscripción mensual de un único precio. Ya no se usa (D57).
- **Histórico.** Solo `sulayr_user_join_date` y el estado actual. El CPT `sulayr_subscription_changes` no se registra (nombre de 27 caracteres, límite 20), así que no hay cambios guardados.
- **Correos.** Al crear un usuario el plugin no envía nada. Existen avisos de cambio de tarifa y de paso a baja (`AthleteUpdate.php`).
- **Monedero** (CPT `sulayr_wallet`). Usa `capability_type = post`: editores y autores pueden crear movimientos.
- **Reservas.** `sulayr-reservas` (`Sync/SyncService.php`) da de alta como `nadador` en blog 2 a quien sea `athlete` + `sulayr_user_swimming = '1'` + estado `active`. Hoy los 29 nadadores son también deportistas del club.

### 1.3. Hojas de Drive que se sustituyen

| Hoja | Qué guarda | Qué la sustituye |
|---|---|---|
| Datos de socios → «Datos de los socios» | Nº socio, nombre, contacto, DNI, nacimiento, alta, baja, IBAN, comentarios | Ficha del socio (sección 4) |
| Datos de socios → «Antiguos deportistas» | Socios de baja, con «1970» como fecha de baja desconocida | Socios en estado `baja` (sección 11) |
| Datos de socios → «Posibles deportistas» | Interesados | Nada. Queda fuera del sistema (D2) |
| Pagos de cuotas 2026 → bloque de cada mes | Cuota, piscina, € a favor, total, pagado, comentarios | Recibos mensuales (sección 8) |
| Pagos de cuotas 2026 → ingresos, gastos, visión anual | Contabilidad del club | Nada. Siguen en el Excel |
| Welcome pack | Entregas por artículo, marcadas con colores | Entregas de welcome pack (sección 9.3) |

---

## 2. Objetivos y alcance

### 2.1. Objetivos

- Que el deportista rellene sus datos en un formulario y el gestor solo apruebe.
- Guardar el histórico de altas, bajas, congelaciones y cambios de servicios, con fechas.
- Calcular solo lo que paga cada socio cada mes, y llevar el control de lo pagado.
- Poder cambiar tarifas, servicios, textos y pasos **sin tocar código**.
- Distinguir siempre a los socios del club de los usuarios de otras webs del multisite.

### 2.2. Incluido

- Catálogo configurable de servicios y tipos de socio.
- Formulario público de solicitud y formulario de alta para gestores.
- Aprobación, detección de duplicados y reingresos.
- Cambios, bajas y congelaciones, pedidos por el deportista o hechos por el gestor.
- Recibos mensuales con PDF, pagos y monedero.
- Listados: recibos del mes, entrenador, welcome pack, tareas pendientes.
- Roles «Gestor de socios» y «Gestor de tienda».
- Registro de cambios.
- Migración desde la web y las hojas de Drive.
- Eliminación de la integración con Stripe.

### 2.3. Fuera de alcance

- Interesados y entrenamientos de prueba (D2).
- Licencia federativa (D4).
- Cobro online. Lo cubrirá la spec de cobros.
- Descuentos automáticos por tipo (promoción amigo, bonos de incentivo). Hoy van como línea manual (D45).
- Tarifas de menores. El modelo las admite como tipo de socio cuando se decidan (D19).
- Borrado automático de antiguos socios (D36).
- Integración con SportEasy, TrainingPeaks o WhatsApp. Se quedan como pasos manuales (D9).
- Cambios en `sulayr-reservas` (D38).
- Facturas legales e IVA (D49).

---

## 3. Decisiones del club

Cerradas con el club el 11 de noviembre de 2026.

### Alcance y alta

| # | Decisión |
|---|---|
| D1 | El sistema cubre desde la solicitud de alta hasta la baja y el reingreso. |
| D2 | Interesados y pruebas siguen fuera del sistema, con contacto humano. No se importa «Posibles deportistas». |
| D3 | Dos formas de alta: formulario público (principal) y formulario de gestor. La cuenta se crea **al aprobar**, no al enviar. |
| D4 | La licencia federativa no entra. No existe cuota anual. |
| D5 | Matrícula con el primer recibo: 20 € normal, 10 € si es un reingreso (regla fija). Hay periodos de promoción con matrícula gratis. Todo configurable. Al aprobar, el sistema propone el importe y el gestor puede cambiarlo con motivo. |
| D6 | Se admiten menores. Tienen email propio (si no, el tutor le crea uno). Su ficha guarda los datos del tutor y los avisos van también al tutor. |
| D7 | El formulario pide la fecha de inicio deseada. El gestor la confirma o la cambia al aprobar. |
| D8 | Formulario: nombre, apellidos, email, teléfono, DNI/NIE con validación de letra, fecha de nacimiento, servicios y opciones, fecha de inicio, talla de camiseta (opcional), observaciones, datos del tutor si es menor, consentimientos y antispam. Sin contacto de emergencia ni datos médicos. La foto la sube el socio después desde Mi cuenta. |
| D9 | Email de bienvenida automático y lista de pasos manuales por socio. Textos y pasos editables desde el panel. |
| D10 | Consentimientos separados y sin marcar: política de privacidad (obligatoria), normas y condiciones del club (obligatoria), uso de imagen (opcional, revocable desde Mi cuenta). Se guarda versión del texto, fecha y quién aceptó (socio o tutor). |
| D11 | Al enviar una solicitud, aviso en pantalla y email solo al club. Al deportista no se le envía email de «solicitud recibida». |
| D12 | Pasos iniciales de alta: dar de alta en SportEasy, añadir a la comunidad de WhatsApp, comprobar TrainingPeaks vinculado (solo con entrenamiento), bienvenida dada. |
| D13 | Antes de aprobar se busca el email y el DNI en toda la red. Antiguo socio: se recupera su cuenta y su número (reingreso). Usuario de otra web: se le añade el rol `athlete` en blog 1 sin crear otra cuenta. El gestor elige «vincular» o «es otra persona». |
| D14 | Número de socio propio. Los actuales conservan el del Excel, que es su ID de usuario de WordPress. En la migración, quien no tenga número recibe su ID de usuario si está libre (decidido el 11 de noviembre de 2026). Las altas nuevas reciben el siguiente al mayor. En un reingreso se recupera. |
| D15 | El email de bienvenida incluye el enlace para crear contraseña y sustituye al email estándar de WordPress. Incluye el enlace a la comunidad de WhatsApp y el bloque de texto de cada servicio que tenga. |
| D16 | Las solicitudes rechazadas se borran a los 30 días y las pendientes sin tocar a los 60 (configurable). Queda un registro sin datos personales. |

### Catálogo y precios

| # | Decisión |
|---|---|
| D17 | Modelo general: cuota base + servicios contratables, cada uno con precio por fecha de vigencia y opciones. Debe servir para el modelo 2025/26 y para el borrador de servicios 2027 sin tocar código. |
| D18 | Catálogo como tipo de contenido «Servicio», con una pantalla de edición por servicio. Tipos de socio y artículos del welcome pack en una página de ajustes. |
| D19 | Tipos de socio configurables: normal, junta y, en el futuro, menor. |
| D20 | Cada servicio indica si aparece en el formulario público y con qué servicios es incompatible. Hoy solo hay una incompatibilidad: entrenamiento genérico ↔ entrenamiento individualizado. |
| D21 | Cada servicio indica si se prorratea. La natación nunca se prorratea. |
| D22 | Cada servicio puede tener un precio distinto por tipo de socio. La junta nunca paga la cuota base. El resto de servicios son opcionales para la junta, con su precio (natación junta: 29,50 €). |
| D23 | Cada servicio indica si se anula al congelar en el mes en curso. Solo la cuota base. |

### Ciclo de vida

| # | Decisión |
|---|---|
| D24 | Primer mes: los servicios prorrateables se cobran por días restantes (incluido el día de alta), con 2 decimales. Los no prorrateables, el mes completo. |
| D25 | Cambios, congelaciones y bajas se aplican el día 1 del mes siguiente. Nunca a mitad de mes. |
| D26 | Plazo de aviso para cambios y bajas: 5 días antes de fin de mes, configurable. Si se avisa más tarde, se aplica el día 1 del mes siguiente al siguiente. |
| D27 | Un gestor puede aplicar un cambio al momento si el recibo del mes en curso no está pagado. El gestor confirma que no está pagado. Se guarda quién y por qué. El importe nuevo del mes se calcula con D24. *Modificada el 11 de diciembre de 2026 por H13 (sección 23): lo comprueba el sistema y el gestor ya no lo confirma.* |
| D28 | Estados: `pendiente`, `activo`, `congelado`, `baja`. `standby` pasa a `congelado`. «Moroso» no es estado: se deriva de los recibos. |
| D29 | Congelado: con motivo, fecha de inicio y fecha de fin prevista. No hay recibos mientras dura. Pierde el acceso a reservas. Al terminar vuelve con los mismos servicios. |
| D30 | Congelación al momento (D27): solo se anula la cuota base del recibo del mes en curso. Natación y entrenamientos se cobran igual y se conservan hasta fin de mes. |
| D31 | El deportista pide cambios y bajas desde Mi cuenta. El gestor aprueba o rechaza. El deportista recibe email con el resultado. |
| D32 | Baja: la cuenta se conserva, sin acceso a Mi cuenta del deportista ni a reservas. Puede seguir comprando en la tienda. |
| D33 | Desde Mi cuenta, el deportista cambia teléfono, foto, email (con verificación de WordPress) y consentimiento de imagen. Nombre, apellidos, DNI y fecha de nacimiento solo los cambia un gestor. Servicios y baja, por solicitud. |
| D34 | Retribución de la junta: cantidad mensual fija por miembro, apuntada sola en su monedero el día 1. |
| D35 | Subvenciones por socio, decididas por la junta caso a caso: porcentaje o importe, servicios afectados, fechas y motivo. |
| D36 | Plazo de conservación de datos de antiguos socios configurable (6 años por defecto). Solo avisa; no borra. |
| D37 | El plazo es el mismo para cambios y bajas (D26). «Condiciones temporada» y «Bienvenida Sulayr» se corrigen fuera del código para decir lo mismo. |
| D38 | Reservas no se toca. El sistema sigue escribiendo `sulayr_user_swimming` y `sulayr_user_athlete_status` a partir de los servicios y el estado. Una tarea nocturna aplica los cambios que empiezan ese día. Un cambio inmediato se aplica al momento. |

### Recibos

| # | Decisión |
|---|---|
| D39 | Recibos mensuales guardados, uno por socio y mes, con líneas por concepto. Se generan con un botón o solos el día configurado (día 1 por defecto) si nadie lo ha pulsado. |
| D40 | Si cambia algo que afecta a un recibo ya generado, el sistema avisa. No lo cambia solo. |
| D41 | Pagos por recibo: uno o varios, con fecha, medio (SportEasy, Bizum, efectivo, monedero) y quién lo marcó. |
| D42 | Estados del recibo: pendiente, pagado parcialmente, pagado, no aplica, anulado. Pendiente pasado el día límite se muestra como impagado. |
| D43 | Recibo editable mientras no esté pagado. Pagado, queda bloqueado; las correcciones van como línea en el recibo siguiente. |
| D44 | Numeración `R-AAAA-NNNN`, correlativa por año, asignada al generar, nunca reutilizada. |
| D45 | Líneas manuales con concepto e importe positivo o negativo. |
| D46 | Penalización por retraso con un botón «Aplicar penalización a impagados» desde el día configurado (20 por defecto, 2 € por defecto). |
| D47 | Pago con el saldo del monedero, total o parcial, marcado por un gestor. Genera un cargo en el monedero. Ampliada el 1 de enero de 2027: también lo puede hacer el socio desde Mis recibos ([SPEC-COBROS](SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md), sección 18). |
| D48 | Cuando el precio del tipo de socio es más bajo que el general, el recibo muestra el precio general y una línea «Bonificación <tipo>» con la diferencia. Si es igual o más alto, muestra el precio del tipo. |
| D49 | Es un recibo, no una factura. Sin IVA. Datos del club configurables (nombre, CIF, dirección, logo). |
| D50 | La junta siempre tiene recibo, aunque salga a 0 €. Congelados y bajas, no. Un recibo de total 0 queda en «no aplica». |
| D51 | El PDF se genera al pulsar «Ver recibo», a partir de los datos guardados. No se guarda en disco. |
| D52 | Sin emails de recibos. Ajuste «Avisar por email del recibo mensual» desactivado por defecto. |
| D53 | Pestaña «Mis cuotas» en Mi cuenta: servicios actuales, cambios pendientes y un resumen de los recibos. Los recibos, con todas sus líneas y estado (también «No aplica» y «Anulado») y el PDF, van en su propia pestaña «Mis recibos» (20.8). Sustituye a «Mis pagos». |

### Listados, roles y registro

| # | Decisión |
|---|---|
| D54 | Listado del entrenador: socios con entrenamiento activo, nombre completo, email y modalidad. Botón para copiar el texto para WhatsApp, novedades desde el último envío marcadas, «Marcar como enviado» y botón para enviarlo por email a las direcciones configuradas (entrenador y club). Nunca se envía solo. |
| D55 | Welcome pack: artículos configurables, entregas por socio (artículos, fecha, quién), varias a la vez como un solo pack, lista de socios activos sin pack. Sin control de stock. No depende de la tarifa. |
| D56 | Roles adicionales que se suman a `athlete`: «Gestor de socios» (solo menú Socios en wp-admin) y «Gestor de tienda» (pedidos, productos, cupones, informes, CSV de Inverse; sin usuarios ni ajustes ni pagos). Solo un administrador los asigna. Avisos a gestores solo al email del club. |
| D57 | Se elimina por completo Stripe: código, webhook, botón de suscripción, «Mis pagos», claves, metas de usuario y productos de tarifas. No se exporta nada. |
| D58 | Registro de cambios de cada socio (datos, servicios, estado, roles, recibos, consentimientos): fecha, autor, valor anterior y nuevo. No se puede editar ni borrar. Solo visible en wp-admin. |

---

## 4. Modelo de datos

Todo vive en blog 1. Las tablas propias usan el prefijo de blog 1 tras `switch_to_blog` si se accede desde otra web, y el prefijo `sulayr_` en tablas, opciones y capacidades. Esquema con `dbDelta` y versión en la opción `sulayr_members_db_version`.

### 4.1. Ficha del socio

Se mantiene el usuario de WordPress y los metas ACF actuales. Se añaden:

| Meta | Contenido |
|---|---|
| `sulayr_member_number` | Número de socio (entero, único) |
| `sulayr_member_type` | Clave del tipo de socio (D19) |
| `sulayr_user_athlete_status` | Se mantiene, con valores `pendiente` / `active` / `congelado` / `baja` |
| `sulayr_member_leave_date` | Fecha de baja, o `desconocida` |
| `sulayr_member_tshirt_size` | Talla de camiseta |
| `sulayr_member_guardian` | Datos del tutor: nombre, DNI, teléfono, email |
| `sulayr_member_board_payment` | Retribución mensual de la junta (D34) |
| `sulayr_member_sex` | Sexo (`m` / `f`). Lo añade [SPEC-RANKING-INTERNO.md](SPEC-RANKING-INTERNO.md) (paso R0, 16 de noviembre de 2026): obligatorio en el formulario de alta y en «Nueva alta», visible en la ficha y registrado en el historial. El socio no lo cambia desde Mi cuenta; el gestor de ranking lo rellena en Ranking → Deportistas. No cambia ninguna decisión de esta spec. |

`sulayr_user_membership_plan`, `sulayr_user_training_type`, `sulayr_user_is_directive` dejan de ser la fuente de verdad tras la migración. `sulayr_user_swimming` se sigue escribiendo para reservas (D38).

### 4.2. Tablas nuevas

| Tabla | Contenido |
|---|---|
| `sulayr_member_services` | Servicios de cada socio: usuario, servicio, opción, fecha de inicio, fecha de fin (nula = vigente), origen (alta, solicitud, gestor, migración). **El histórico sale de aquí.** |
| `sulayr_member_status_periods` | Periodos de estado: usuario, estado, inicio, fin, motivo. Altas, congelaciones, bajas y reingresos. |
| `sulayr_member_requests` | Solicitudes de alta, cambio y baja: tipo, datos, estado (pendiente / aprobada / rechazada), fecha efectiva calculada, quién resolvió, motivo. |
| `sulayr_member_subsidies` | Subvenciones (D35). |
| `sulayr_member_consents` | Consentimientos (D10): usuario o solicitud, tipo, versión del texto, aceptado/revocado, fecha, quién (socio o tutor). |
| `sulayr_member_tasks` | Pasos pendientes por socio (D9, D12) con su estado, fecha y quién lo marcó. |
| `sulayr_member_welcome_deliveries` | Entregas del welcome pack (D55). |
| `sulayr_receipts` | Recibos (D39 a D44): número, usuario, mes, total, estado, fecha de generación, marca de desfase. |
| `sulayr_receipt_lines` | Líneas: recibo, tipo (cuota, servicio, prorrateo, matrícula, bonificación, subvención, penalización, manual, corrección), concepto, importe, servicio de origen. |
| `sulayr_receipt_payments` | Pagos: recibo, importe, fecha, medio, movimiento de monedero si lo hay, quién. |
| `sulayr_member_log` | Registro de cambios (D58). |

### 4.3. Catálogo

CPT `sulayr_service` (nombre de menos de 20 caracteres). Campos ACF:

- Es cuota base (sí / no). Solo puede haber una activa.
- Precios: repetidor con tipo de socio (o general), importe y fecha de inicio de vigencia.
- Se prorratea (sí / no).
- Se anula al congelar en el mes en curso (sí / no).
- Visible en el formulario público (sí / no).
- Opciones (lista de claves y nombres; p. ej. `sprint` / `olimpico`).
- Incompatible con (otros servicios).
- Da acceso a reservas de natación (sí / no). Es lo que escribe `sulayr_user_swimming` (D38).
- Aparece en el listado del entrenador (sí / no).
- Texto para el email de bienvenida.
- Pasos de alta que añade (opcional), además de los generales.

El precio aplicable a un mes es el de la entrada de vigencia más reciente con fecha de inicio ≤ día 1 de ese mes, para el tipo de socio si existe, si no la general.

### 4.4. Ajustes

Página «Socios → Ajustes»:

- Tipos de socio (clave, nombre).
- Matrícula: importe normal, importe de reingreso, periodos de promoción (inicio, fin, importe).
- Plazo de aviso para cambios y bajas (días).
- Penalización: importe y día del mes.
- Día de generación automática de recibos.
- Emails del entrenador.
- Email del club para avisos.
- Datos del club para recibos: nombre, CIF, dirección, logo.
- Enlace a la comunidad de WhatsApp.
- Plazos de conservación: rechazadas, pendientes sin tocar, antiguos socios.
- Artículos del welcome pack.
- Pasos generales de alta, cambio y baja.
- Textos de emails (con marcadores como `{nombre}`, `{bloques_servicios}`, `{enlace_contrasena}`).
- Textos de consentimientos, con versión.
- Avisar por email del recibo mensual (no por defecto).

---

## 5. Alta

### 5.1. Formulario público

Shortcode en una página del club. Campos según D8. Comprobaciones:

- DNI o NIE con letra de control correcta.
- Email con formato válido.
- Si la fecha de nacimiento da menos de 18 años en la fecha de inicio, se piden los datos del tutor y los consentimientos los marca el tutor.
- Servicios: la cuota base va siempre incluida. No se pueden elegir servicios incompatibles (D20). Si un servicio tiene opciones, hay que elegir una.
- Antispam: campo trampa y límite de envíos por IP.

Al enviar: se guarda la solicitud y los consentimientos, se muestra un aviso en pantalla y se envía un email al club (D11). No se crea usuario.

### 5.2. Formulario de gestor

En wp-admin, con los mismos campos. Crea la solicitud y permite aprobarla en el mismo paso.

### 5.3. Aprobación

1. El gestor abre la solicitud. El sistema muestra coincidencias de email y DNI en toda la red (D13).
2. El gestor elige vincular o crear, confirma fecha de alta, servicios y matrícula propuesta (D5).
3. Al aprobar:
   - Se crea o vincula el usuario y se le pone el rol `athlete` en blog 1. Para usuarios nuevos se evita el email estándar de WordPress (D15).
   - Se asigna el número de socio (D14).
   - Se crea el periodo `activo` y los servicios con fecha de inicio = fecha de alta.
   - Se crean los pasos de alta: los generales más los de cada servicio.
   - Si el recibo del mes de alta ya está generado, se genera el recibo del nuevo socio para ese mes. Si no, se incluirá cuando se genere.
   - Se envía el email de bienvenida al socio (y al tutor si es menor).
   - Si algún servicio da acceso a reservas y la fecha de alta es hoy o antes, se escribe `sulayr_user_swimming` y se dispara la sincronización. Si es futura, lo hace la tarea nocturna.
4. Al rechazar: se pide motivo, se envía email al solicitante y la solicitud queda para su borrado (D16).

### 5.4. Primer recibo

Ver 8.2. Ejemplo: alta el 20 de noviembre con entrenamiento genérico y natación, socio normal, sin promoción.

| Línea | Importe |
|---|---|
| Cuota base 22 € × 11/30 | 8,07 € |
| Entrenamiento genérico 11 € × 11/30 | 4,03 € |
| Natación (mes completo) | 25,00 € |
| Matrícula | 20,00 € |
| **Total** | **57,10 €** |

---

## 6. Cambios, congelaciones y bajas

### 6.1. Fecha efectiva

Para una solicitud hecha el día *d* del mes *M*:

- Si faltan al menos *plazo* días para el fin de *M*: día 1 de *M+1*.
- Si no: día 1 de *M+2*.

El gestor puede elegir otra fecha posterior, o aplicar al momento según D27.

### 6.2. Solicitudes desde Mi cuenta

Desde «Mi cuenta → Mis cuotas», el deportista puede pedir:

- Añadir o quitar servicios, o cambiar su opción.
- Baja.

El formulario muestra la fecha efectiva calculada. La solicitud llega al club por email y aparece en «Solicitudes pendientes». El gestor aprueba o rechaza; el deportista recibe email con el resultado. Al aprobar se cierran y abren los servicios o el periodo de estado con esa fecha y se crean los pasos de cambio o baja (p. ej. «Actualizar importe en SportEasy»).

### 6.3. Cambio inmediato (D27)

Solo un gestor, solo si el recibo del mes en curso no está pagado y con confirmación explícita. El servicio empieza hoy. El recibo del mes se recalcula con las reglas del primer mes: los servicios añadidos prorrateables por días restantes, los no prorrateables completos. Queda en el registro con autor y motivo.

### 6.4. Congelación

- La crea un gestor con motivo, fecha de inicio y fecha de fin prevista.
- Empieza el día 1 del mes siguiente, salvo congelación inmediata (D30): en ese caso se anulan solo las líneas de servicios marcados «se anula al congelar» del recibo en curso; el resto sigue y se conserva el acceso a reservas hasta fin de mes.
- Mientras dura, no se generan recibos y `sulayr_user_athlete_status = congelado`, de modo que reservas lo retira.
- Al llegar la fecha de fin, la tarea nocturna lo devuelve a `activo` el día 1 con los servicios que tenía. El gestor puede adelantar o alargar la fecha.

### 6.5. Baja

- Se cierran todos los servicios y el periodo activo en la fecha efectiva, y se abre el periodo `baja`. Se guarda `sulayr_member_leave_date`.
- El usuario conserva el rol `athlete` (para el histórico y Mis cuotas), pero Mi cuenta solo le muestra Mis cuotas y la tienda. Reservas lo retira por el estado.
- Se crean los pasos de baja (p. ej. «Dar de baja en SportEasy», «Quitar de la comunidad de WhatsApp»).
- Se envía email de confirmación.

### 6.6. Reingreso

Una solicitud de alta cuyo email o DNI coincide con un socio de baja se marca como reingreso: se recupera usuario y número, se abre un nuevo periodo activo y se propone la matrícula de reingreso.

---

## 7. Tareas programadas

Una tarea diaria (WP-Cron) en blog 1:

- Aplica los cambios de servicio y de estado cuya fecha efectiva es hoy y actualiza `sulayr_user_swimming` y `sulayr_user_athlete_status` (D38), lanzando la sincronización de reservas.
- El día 1: apunta la retribución de la junta en el monedero (D34).
- El día configurado: genera los recibos del mes si no se han generado (D39).
- Borra las solicitudes caducadas (D16).
- Marca los antiguos socios que superan el plazo de conservación (D36).

Cada acción es idempotente: ejecutarla dos veces no duplica apuntes ni recibos.

---

## 8. Recibos

### 8.1. Generación

«Socios → Recibos → Generar recibos de <mes>». Crea un recibo por cada socio con estado `activo` en el mes (incluidos los de la junta, D50). No crea recibo a congelados ni bajas. Un socio que ya tiene recibo de ese mes no recibe otro.

### 8.2. Cálculo de líneas

Para cada servicio vigente en el mes:

1. Precio = precio vigente para el tipo de socio, o el general (4.3).
2. Si el servicio empezó después del día 1 y se prorratea: importe × días restantes / días del mes, a 2 decimales. Si no se prorratea: importe completo.
3. Si el precio del tipo es más bajo que el general: línea con el precio general y línea «Bonificación <tipo>» con la diferencia (D48).

Después:

- Matrícula, si es el primer recibo tras un alta o reingreso, con el importe aprobado.
- Subvenciones vigentes (D35), como líneas negativas.
- Correcciones pendientes de recibos anteriores (D43).

Si el total es 0, el recibo queda en «no aplica».

### 8.3. Desfase

Si después de generar un recibo cambia algo que afecta al mes (servicios, fechas, subvenciones), el recibo se marca como desfasado y se muestra un aviso con la diferencia. Mientras no esté pagado, el gestor puede regenerarlo. Si está pagado, puede crear una línea de corrección en el recibo siguiente.

### 8.4. Pagos

Desde el recibo, el gestor añade pagos (D41). Con medio «monedero» se crea un cargo en el monedero del socio por ese importe, siempre que haya saldo. El estado se actualiza solo según la suma de pagos.

### 8.5. Penalización

Botón «Aplicar penalización a impagados» desde el día configurado. Añade una línea de penalización a cada recibo pendiente del mes que no la tenga.

### 8.6. PDF

Botón «Ver recibo» en wp-admin y en Mis cuotas. Se genera en el momento (D51) con una librería de PDF compatible con PHP 7.4, instalada con Composer en el plugin. Contiene: «Recibo», número, datos del club, datos del socio (y del tutor si es menor), mes, líneas, total, estado y pagos. Usa la identidad visual Sulayr.

Un deportista solo puede ver sus propios recibos.

### 8.7. Exportación

«Exportar a Excel» del mes: nº socio, nombre, tipo, una columna por línea de concepto, total, pagado, pendiente, estado, medio de pago y comentarios generados (alta, cambios, congelación, baja).

---

## 9. Listados y seguimiento

### 9.1. Tareas pendientes

Vista con todos los pasos pendientes de todos los socios, filtrable por tipo de paso. Cada paso se marca como hecho con fecha y autor.

### 9.2. Listado del entrenador

Ver D54. Incluye a los socios con algún servicio marcado «aparece en el listado del entrenador» vigente hoy. Las novedades se calculan contra la última vez que se marcó como enviado. El texto copiado agrupa por modalidad.

### 9.3. Welcome pack

Ver D55. Desde la ficha del socio: «Registrar entrega» con casillas de artículos y fecha. Vista general con los socios activos sin ninguna entrega.

### 9.4. Monedero

Se mantiene el CPT `sulayr_wallet`. Sus capacidades pasan a ser propias y solo las tienen el administrador y el gestor de socios. Nuevos conceptos automáticos: retribución de la junta y pago de recibo.

**Aviso por email (28 de diciembre de 2026).** Cada movimiento nuevo, a mano o automático, envía un email al socio (y a su tutor, si tiene) con el tipo (ingreso o cargo), el concepto, el importe con su signo, la fecha y el saldo. Sale una sola vez, al publicar el movimiento: no al editarlo, borrarlo ni restaurarlo. El texto está en Socios → Ajustes → Emails y el envío queda en el registro del socio. Código: `Wallet\WalletNotices`, en `main` (`2d872ce32`), staging y PROD desde el 28 de diciembre de 2026. Si el cargo paga un recibo, el email dice además si queda pagado o cuánto falta ([SPEC-COBROS](SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md), sección 18; pendiente de desplegar).

---

## 10. Roles y permisos

| Capacidad | Administrador | Gestor de socios | Gestor de tienda | Deportista |
|---|---|---|---|---|
| `sulayr_manage_members` (menú Socios: solicitudes, fichas, catálogo, ajustes, recibos, listados, monedero, tareas) | ✓ | ✓ | | |
| `sulayr_view_member_log` | ✓ | ✓ | | |
| Pedidos, productos, cupones, informes y CSV de Inverse de WooCommerce | ✓ | | ✓ | |
| Asignar roles | ✓ | | | |
| Mi cuenta del deportista | si es `athlete` | si es `athlete` | si es `athlete` | ✓ |

- Los roles `sulayr_member_manager` y `sulayr_shop_manager` se crean solo en blog 1 y se **suman** al rol del usuario.
- En la ficha de usuario, un administrador ve las casillas «Gestor de socios» y «Gestor de tienda».
- Los gestores tienen acceso a wp-admin (WooCommerce no los redirige) y solo ven sus menús.
- El gestor de tienda no recibe `edit_users` ni `manage_woocommerce` completo.
- Las comprobaciones usan capacidades, no nombres de rol.

---

## 11. Migración

Un comando WP-CLI con modo ensayo (por defecto) y modo real.

1. **Desde la web**, para cada `athlete`:
   - `basic` → cuota base. `premium` → cuota base + entrenamiento genérico con su modalidad. `sulayr_user_swimming = 1` → natación. `sulayr_user_is_directive` → tipo «junta».
   - Fecha de inicio de los servicios = `sulayr_user_join_date`. No se reconstruye historial anterior.
   - `standby` → `congelado`. `baja` → `baja`.
2. **Desde el Excel de socios** (exportado a CSV), cruce por email o DNI normalizados (sin espacios ni caracteres invisibles, en mayúsculas):
   - Trae el número de socio y la fecha de baja. «1970» → `desconocida`.
   - Los antiguos deportistas que no están en la web se crean como usuarios sin acceso, con rol `athlete` y estado `baja`.
3. **Informe de discrepancias**: socios sin cruce, datos distintos entre web y Excel, emails mal formados, fechas imposibles (p. ej. 1905), números de socio repetidos.
4. El club revisa el informe, corrige y lanza el modo real.

No se importan «Posibles deportistas» ni las pestañas mensuales de pagos.

---

## 12. Eliminación de Stripe

- Borrar `StripeService`, `SubscriptionService`, `StripeWebhookHandler`, el endpoint REST `sulayr/v1/stripe-webhook`, el botón «Activar suscripción», el endpoint `mis-pagos`, la sección de Stripe de los ajustes y `SubscriptionChangeValidator`.
- Borrar las opciones con las claves de Stripe y los metas `sulayr_stripe_*` y `sulayr_subscription_*` de los usuarios.
- Borrar los productos de tarifas (`_sulayr_membership_type`) y `SubscriptionProducts`. Antes, comprobar que ningún pedido de la tienda los usa; si alguno los usa, pasarlos a borrador en lugar de borrarlos.
- Sustituir los avisos de `AthleteUpdate` (cambio de tarifa, paso a baja) por los de esta spec.
- Quitar el CPT `sulayr_subscription_changes`, que nunca se registró.

---

## 13. Entrega por partes

| Parte | Contenido | Estado |
|---|---|---|
| A | Catálogo y tipos de socio (4.3, 4.4), tablas (4.2), registro de cambios (D58), migración (11), eliminación de Stripe (12), roles (10) y capacidades del monedero (9.4) | En `main` (`fab85c343` y `892d6fcff`) y desplegada en PROD el 11 de noviembre de 2026. Ver sección 16. |
| B | Formulario público y de gestor, aprobación, detección de duplicados y reingresos, consentimientos, email de bienvenida, pasos de alta (5) | En `main` y desplegada en PROD el 12 de noviembre de 2026, configurada y comprobada. Pruebas manuales en [pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md). Ver sección 18. |
| C | Cambios, bajas, congelaciones, solicitudes desde Mi cuenta, tarea nocturna, sincronización con reservas (6, 7) | En `main` y desplegada en PROD el 12 de noviembre de 2026, configurada y comprobada. Ver sección 19. |
| D | Recibos, PDF, Mis cuotas, monedero de la junta, exportación, listado del entrenador, welcome pack, tareas pendientes (8, 9) | En `main` y desplegada en PROD el 12 de noviembre de 2026, configurada y comprobada. Recibos desde noviembre de 2026. Ver sección 20. |

Cada parte se puede usar en cuanto está terminada. Hasta la parte D, el control de cuotas sigue en el Excel.

---

## 14. Criterios de aceptación

### Parte A

- A1. Crear un servicio nuevo con precio por tipo de socio no requiere tocar código.
- A2. Un cambio de precio con fecha de vigencia futura no altera meses anteriores.
- A3. El ensayo de migración no escribe nada en la base de datos y genera el informe.
- A4. Tras la migración, cada socio activo tiene los servicios equivalentes a su tarifa anterior y reservas mantiene los mismos nadadores.
- A5. No queda código, opción ni meta de Stripe; la tienda sigue funcionando.
- A6. Un gestor de socios que es también deportista entra en wp-admin, ve solo el menú Socios y sigue usando Mi cuenta.
- A7. Un gestor de tienda no puede editar usuarios.
- A8. Un editor no puede crear movimientos del monedero.

### Parte B

- B1. Enviar el formulario no crea usuario y envía un único email, al club.
- B2. Un DNI con letra incorrecta se rechaza.
- B3. Un menor no puede enviar el formulario sin datos del tutor.
- B4. No se pueden elegir dos servicios incompatibles.
- B5. Aprobar una solicitud con email de un socio de baja recupera su cuenta y su número y propone la matrícula de reingreso.
- B6. Aprobar una solicitud con email de un usuario de otra web le añade `athlete` en blog 1 sin crear otra cuenta.
- B7. El socio nuevo recibe un solo email (bienvenida), con el enlace de contraseña y solo los bloques de sus servicios.
- B8. Cada consentimiento queda guardado con su versión y fecha.

### Parte C

- C1. Una solicitud a falta de 4 días de fin de mes calcula la fecha efectiva del mes siguiente al siguiente.
- C2. Una baja aprobada retira al socio de reservas el día efectivo, no antes.
- C3. Una congelación inmediata anula solo la cuota base del recibo en curso y el socio conserva reservas hasta fin de mes.
- C4. Al acabar una congelación, el socio vuelve con los mismos servicios.
- C5. Un cambio inmediato solo es posible si el recibo del mes no está pagado.
- C6. Ejecutar la tarea nocturna dos veces el mismo día no duplica nada.

### Parte D

- D1. El recibo del ejemplo de 5.4 da 57,10 €.
- D2. Un miembro de la junta sin servicios tiene un recibo de 0 € en «no aplica» con la línea de bonificación.
- D3. Un pago parcial con monedero deja el recibo en «pagado parcialmente» y crea el cargo en el monedero.
- D4. Un recibo pagado no se puede editar; la corrección aparece en el recibo siguiente.
- D5. Cambiar un servicio de un mes ya generado marca el recibo como desfasado.
- D6. Un deportista no puede abrir el PDF de otro.
- D7. La retribución de la junta se apunta una sola vez al mes.
- D8. El listado del entrenador marca las altas y bajas desde el último envío.

---

## 15. Tareas del club fuera del código

- Unificar el plazo de 5 días en «Condiciones temporada» y «Bienvenida Sulayr».
- Quitar WodBuster de la Bienvenida: la natación se reserva en CN Nazarí.
- Revisar y cerrar la cuenta de Stripe.
- Redactar la política de privacidad y los textos de consentimiento.
- Exportar a CSV la hoja «Datos de socios» para la migración.

---

## 16. Parte A: implementación

Implementada el 11 de noviembre de 2026 en la rama `altas-socio-parte-a`. Código en `wp-content/plugins/club-triatlon-sulayr/src/Modules/Members/`.

### 16.1. Qué hay

| Pieza | Clase | Notas |
|---|---|---|
| Tablas de §4.2 | `Database\MembersSchema` | Las 11 tablas, con `dbDelta` en `init`. Versión en `sulayr_members_db_version`. Al instalarse marca `sulayr_wc_flush_rewrite_rules` para que desaparezca `/mi-cuenta/mis-pagos/`. |
| Registro de cambios (D58) | `MemberLog` | Solo inserta. Registra metas de la ficha, email, roles y los cambios de servicios y estados. Autor 0 = sistema (WP-CLI). No escribe en un blog sin las tablas (p. ej. reservas tras `switch_to_blog`). |
| Servicios y estados con fechas | `MemberServices`, `StatusPeriods` | Fechas incluidas; fin nulo = vigente. Las filas no se borran. |
| Catálogo (§4.3) | `Catalog\ServicePostType`, `ServiceFields`, `ServiceCatalog` | CPT `sulayr_service` bajo Socios. Su slug es la clave estable. El precio «general» usa la clave `general` (no puede ser un tipo de socio). Validaciones: una sola cuota base publicada y al menos un precio general. |
| Ajustes (§4.4) | `MemberSettings` | Página de opciones ACF «Socios → Ajustes», opciones `sulayr_members_*`. Todo tiene valor por defecto si se deja vacío. |
| Ficha en wp-admin | `MemberFields`, `Admin\MembersMenu` | Grupo ACF «Ficha del socio» solo en `user-edit` (no sale en Mi cuenta). Menú Socios con listado y ficha de solo lectura (servicios, estados y registro), porque el gestor no tiene `edit_users` en multisite. |
| Roles (§10) | `MemberRoles`, `Admin\ManagerAccess` | Roles `sulayr_member_manager` y `sulayr_shop_manager`, sincronizados con versión en `sulayr_member_roles_version`. Casillas en la ficha de usuario solo para administradores; se guardan en `profile_update`, después del desplegable de rol de WordPress, que borraría los roles añadidos. `UserService` ya no saca de wp-admin al deportista que es gestor. |
| Monedero (§9.4) | `WalletPostType`, `WalletBalancePage`, `WalletNotices` | `capability_type` `sulayr_wallet`: solo administrador y gestor de socios. Ahora cuelga de Socios. |
| Migración (§11) | `Migration\LegacyMigrator`, `SheetCsvReader`, `CatalogSeeder`, `MembersCommand`, `Admin\MigrationPage` | `wp sulayr socios migrar` o **Socios → Migración**. Eliminadas tras la migración en PROD (16.6); están en el commit `fab85c343`. |
| Puente transitorio | `Migration\LegacyFieldsSync`, `LegacyMapping` | Hasta la parte C: si un administrador cambia tarifa, modalidad, natación, directiva o estado en la ficha de usuario, se aplica al histórico con fecha de hoy. Solo actúa tras la migración. Desde la parte B solo toca lo que cambió en ese guardado (18.3). |
| Limpieza de Stripe (§12) | `Migration\StripeCleanup` | `wp sulayr socios limpiar-stripe`. Eliminada tras usarla en PROD (16.6). |

Eliminado: `Modules/Subscriptions/*`, el CPT y los campos de `sulayr_subscription_changes`, la sección Stripe y «Gestión de suscripciones» de Sulayr Info, «Mis pagos» y el botón de suscripción de Mi cuenta, el bloqueo de 5 días de `AthleteUpdate` y la librería `stripe/stripe-php` de Composer.

Sin cambiar todavía: los avisos por email de `AthleteUpdate` al cambiar tarifa o pasar a baja. Se sustituyen en la parte C.

### 16.2. Decisiones de implementación

- **Catálogo inicial.** La migración crea `cuota-base` (22 €, junta 0 €), `entrenamiento-generico` (11 €, opciones `sprint` / `olimpico`, listado del entrenador, paso «Comprobar que TrainingPeaks está vinculado») y `natacion` (25 €, junta 29,50 €, no se prorratea, da acceso a reservas), con precios desde el 1 de enero de 2000, y los tipos «normal» y «junta». Los textos de bienvenida son un borrador para editar.
- **Equivalencias.** `basic` → cuota base; `premium` → cuota base + entrenamiento con su modalidad (`olimpic` → `olimpico`); natación `1` → natación; directiva → tipo «junta». Sin tarifa → solo cuota base (aviso). `moroso` → activo (aviso). Estado vacío → `active`.
- **Fechas de ACF.** ACF guarda las fechas como `Ymd`. La migración las convierte a `Y-m-d` para comparar y escribe `Ymd` en las metas de ACF.
- **Bajas.** Con fecha conocida: periodo activo hasta esa fecha, baja desde el día siguiente y servicios cerrados en esa fecha. Con fecha desconocida («1970» o sin dato): solo un periodo de baja sin fecha y sin servicios.
- **Congelados** (antes `standby`): periodo activo hasta ayer y congelado desde el día de la migración, con el motivo «Migrado desde Stand By» para revisarlo.
- **Números de socio.** Los del Excel, que son el ID de usuario. Si faltan, el ID de usuario; si está ocupado, el siguiente al mayor (D14). Un número repetido de la misma persona en las dos pestañas no es error.
- **Personas en las dos pestañas.** Se cruzan todas sus filas por DNI o email. Manda la de «Antiguos» si en la web está de baja; si no, la de «Socios». Lo que falte se completa con la otra fila.
- **Solo en «Antiguos deportistas»** y activo en la web: se migra como baja (decidido el 11 de noviembre de 2026: Bettina Hosso y Ramón López Martín ya no son socios).
- **Fecha de baja del Excel.** La fecha de baja es el último día del mes en que el socio deja el club (31/08/2023). Las fechas en día 1 que aparecen desde 2024 (1/07/2026) eran un error de anotación: se guardan como el día anterior, el último día del mes previo. Confirmado por el club el 11 de noviembre de 2026.
- **Filas con columnas corridas** (la fecha de alta es la edad): la fecha de baja de esa fila se guarda como desconocida.
- **Fechas con año de dos cifras** (`09/09/25`, como exporta ahora la hoja): se leen con el siglo actual y, si así quedarían en el futuro, con el anterior (`02/06/65` → 1965).
- **Varias filas de la misma persona en «Antiguos»** (p. ej. dos etapas en el club): una fecha de baja real gana a «desconocida». Solo se guarda la última etapa.
- **Bajas avisadas** (fecha de baja futura y socio no de baja): sigue en su estado y se guarda una solicitud de baja aprobada con su fecha efectiva; si está congelado, la congelación lleva esa fecha como fin previsto. La aplica la parte C. Caso real: Diego Lardón, baja el 1 de enero de 2027.
- **Fecha de alta distinta entre web y Excel.** Manda la web, salvo los usuarios que se pasen en `--alta-excel` (decidido: #17, #40 y #63).
- **Reservas.** La migración no cambia `sulayr_user_swimming` ni pone `active` donde reservas ya lo tenía; avisa si un socio con natación y estado vacío pasa a `active`.

### 16.3. Comprobado en local (11 de noviembre de 2026)

Con una copia de la base de datos, CSV de prueba con el formato de la hoja real y restauración al terminar:

- A1: servicio y precios por tipo creados desde el catálogo; precio de la junta correcto.
- A2: un precio nuevo con fecha 1 de enero de 2027 no cambia noviembre ni diciembre de 2026.
- A3: el ensayo no escribe nada; el informe detecta números repetidos, emails «.con», fechas imposibles (1905), DNI raros, fechas «1970», socios del Excel que no están en la web y diferencias de datos.
- A4: 58 deportistas migrados; solo cambian de estado `standby` → `congelado` y un vacío → `active` sin natación. La tabla de nadadores sigue con los mismos 29.
- Repetir la migración no crea, numera ni duplica nada.
- A5: sin opciones, metas ni productos de Stripe tras la limpieza; portada, tienda, carrito y Mi cuenta responden 200; `/mi-cuenta/mis-pagos/` da 404.
- A6: un deportista con «Gestor de socios» entra en wp-admin y ve Escritorio, Socios y Perfil; abre listado, ficha con registro, servicios, ajustes, monedero, «Añadir movimiento» y «Añadir servicio»; no abre Usuarios ni Pedidos; sigue usando Mi cuenta.
- A7: el gestor de tienda abre Pedidos y Productos, no abre Ajustes de WooCommerce, Usuarios ni Socios, y no puede editar a otro usuario.
- A8: el rol editor no tiene ninguna capacidad del monedero.
- Casillas de roles: el administrador añade y quita; el desplegable de rol no las borra; un gestor no puede asignarlas; todo queda en el registro.
- Puente transitorio: cambiar la tarifa en la ficha cierra natación ayer y abre entrenamiento hoy; quitar «directiva» cambia el tipo a normal; pasar a baja cierra servicios y guarda la fecha de baja.

Migración real en local con la hoja de Drive (11 de noviembre de 2026, `--alta-excel=17,40,63`): 58 deportistas migrados y 20 antiguos socios creados. Estados: 43 activos, 1 congelado y 34 de baja (78 socios; 17 bajas con fecha y 17 con fecha desconocida). Repetida tras corregir el Excel: Bettina Hosso y Ramón López Martín, de baja desde el 1 de noviembre de 2026; Antonio Valero, del 12 de mayo al 30 de junio de 2026. Servicios vigentes: 44 cuotas base, 11 entrenamientos sprint y 27 de natación. Ningún número repetido ni socio sin número. La baja avisada de Diego Lardón está guardada. La tabla de nadadores no cambia hasta sincronizar. Quedan 6 errores esperados en local: socios del Excel que solo existen en PROD.

No comprobado: el paso a borrador de un producto de tarifa que aparezca en pedidos (en local no hay ninguno).

### 16.4. Despliegue y puesta en marcha

Así se hizo el 11 de noviembre de 2026. La pantalla Socios → Migración y los comandos ya no existen (16.6); para otra importación habría que recuperarlos del commit `fab85c343`.

PROD está en Hostinger, sin SSH ni WP-CLI. El código se sube con FileZilla y la migración se hace desde **Socios → Migración** (`Admin\MigrationPage`, solo administradores), que hace lo mismo que `wp sulayr socios migrar` y `wp sulayr socios limpiar-stripe`. Los comandos de WP-CLI siguen sirviendo en local.

**Antes**

1. Copia de seguridad: en hPanel, Copias de seguridad (archivos y base de datos), o descargar con FileZilla la carpeta `wp-content/plugins/club-triatlon-sulayr/` y exportar la base de datos desde phpMyAdmin.
2. Elegir una hora con poco uso: durante la subida, la web puede dar error unos segundos si un archivo llega antes que otro del que depende.

**Subir el código (FileZilla)**

3. Subir la carpeta nueva `wp-content/plugins/club-triatlon-sulayr/src/Modules/Members/` completa. Sola no cambia nada: nadie la usa todavía.
4. Subir el resto de la carpeta del plugin sobrescribiendo: `club-triatlon-sulayr.php`, `composer.json`, `composer.lock`, `src/`, `templates/`, `vendor/`, `MANUAL-DOCUMENTOS.md`.
5. Borrar en el servidor lo que ya no existe (FileZilla no lo borra al subir):
   - `src/Modules/Subscriptions/` (carpeta entera)
   - `src/Modules/PostTypes/SubscriptionChangesPostType.php`
   - `src/Modules/Fields/SubscriptionChangesFields/` (carpeta entera)
   - `templates/admin/stripe-settings.php`
   - `templates/admin/subscriptions-management.php`
   - `templates/parts/content-payment-history.php`
   - `templates/parts/content-subscription-activation.php`
   - `vendor/stripe/` (carpeta entera)

   Borrarlos después del paso 4, no antes: el código antiguo los usa.
6. Entrar en wp-admin del club. La primera carga crea las tablas, los roles y regenera los enlaces (desaparece `/mi-cuenta/mis-pagos/`). Comprobar que aparece el menú **Socios** y que la portada, la tienda y Mi cuenta cargan.

**Limpiar Stripe (Socios → Migración)**

7. «1. Limpiar Stripe» sin marcar la casilla: revisar la lista. Repetir marcando «Borrar de verdad».

**Migrar socios (Socios → Migración)**

8. En la hoja «Datos de socios» de Drive: Archivo → Descargar → Valores separados por comas (.csv), primero con la pestaña «Datos de los socios» activa y después con «Antiguos deportistas».
9. «2. Migrar socios»: subir los dos CSV, escribir `17,40,63` en «Usar la fecha de alta del Excel en» y enviar **sin** marcar la casilla (ensayo). Revisar el informe: arriba salen los errores, luego los avisos. En PROD no deben salir los 6 socios «sin cuenta en la web» del ensayo local. Si hay algo que corregir, corregirlo en la web o en la hoja, descargar de nuevo y repetir el ensayo.
10. Con el informe limpio, repetir marcando «Migrar de verdad».
11. Comprobar en **Socios** varios socios: número, tipo, estado, servicios y estados. Diego Lardón: congelado, con fin previsto el 31 de diciembre de 2026.

**Después**

12. Solo si el informe dice que alguien pasa a baja o que un socio con natación pasa a activo: en el wp-admin del club, Usuarios → editar a ese deportista → «Sincronizar ahora en reservas» (o guardar su ficha, que también sincroniza). No hay botón general. En el despliegue del 11 de noviembre de 2026 no hizo falta.
13. Revisar en Socios el motivo y la fecha prevista de los congelados, los socios sin tarifa, los textos de bienvenida de cada servicio y **Socios → Ajustes** (enlace de WhatsApp, emails del entrenador, datos del club).
14. Marcar «Gestor de socios» o «Gestor de tienda» a quien corresponda, en la ficha de cada usuario.
15. Borrar los CSV descargados y los de `docs/club/altas-y-ciclo-de-vida-socio/`: tienen datos personales y no deben llegar a un commit.
16. Actualizar el estado de esta spec y de `docs/FASES.md` con la fecha del despliegue.

### 16.5. Despliegue en PROD (11 de noviembre de 2026)

- Código subido con FileZilla. Después quedó en `main`: `fab85c343` (lo desplegado) y `892d6fcff` (retirada de la migración, 16.6).
- Limpieza de Stripe desde Socios → Migración: 3 opciones, 7 metas de usuario y los 4 productos de tarifa (#2425 a #2428) borrados. Ningún producto estaba en pedidos.
- Migración con `17,40,63`: 61 deportistas migrados, 21 antiguos socios creados, 25 números nuevos (su ID de usuario), 29 avisos y 2 errores.
- David Sánchez Cabrerizo y Lorena Montellano Peláez (los 2 errores) son deportistas externos: no se migran y se quedan solo en el Excel, que deja de mantenerse (decidido el 11 de noviembre de 2026). La migración está terminada.
- 14 antiguos socios no se crearon por no tener email ni DNI en el Excel.
- Reservas no cambió: ningún socio cambió de condición para reservar.

### 16.6. Retirada del código de migración

Con la migración terminada en PROD, se quitan la pantalla **Socios → Migración**, los comandos `wp sulayr socios` y las clases `LegacyMigrator`, `SheetCsvReader`, `CatalogSeeder`, `MembersCommand` y `StripeCleanup`. Quedan en el commit `fab85c343`. Se mantienen `LegacyFieldsSync` y `LegacyMapping` hasta la parte C; la opción `sulayr_members_migrated_at` sigue activando el puente.

Para llevarlo a PROD con FileZilla, en `wp-content/plugins/club-triatlon-sulayr/`:

1. Subir, sobrescribiendo: `src/App/App.php`, `src/Modules/Members/Admin/MembersMenu.php`, `src/Modules/Members/Migration/LegacyFieldsSync.php` y `src/Modules/PostTypes/WalletPostType.php`.
2. Después, borrar del servidor: `src/Modules/Members/Admin/MigrationPage.php` y, en `src/Modules/Members/Migration/`, `LegacyMigrator.php`, `SheetCsvReader.php`, `CatalogSeeder.php`, `MembersCommand.php` y `StripeCleanup.php`.
3. Comprobar que el menú Socios ya no tiene «Migración» y que el monedero sale agrupado.

---

## 17. Traspaso para las partes B a D

Estado al 11 de noviembre de 2026: parte A en `main` y en PROD, migración terminada. Lo que sigue es lo que había que saber antes de empezar la parte B. La parte B ya está hecha (sección 18): el riesgo del puente de 17.2 está resuelto y la validación del DNI está en `Join\Identity`. Lo que queda para las partes C y D está en 18.7.

### 17.1. Lo que ya existe y la parte B debe usar

- **Tablas** (`Database\MembersSchema`): `sulayr_member_requests` (tipo, usuario, estado, `data` en JSON, fecha efectiva, quién resolvió, motivo, IP), `sulayr_member_consents` y `sulayr_member_tasks` ya están creadas y vacías, salvo una solicitud de baja aprobada de Diego Lardón (efecto 1 de enero de 2027, origen `migracion`). Si la parte B necesita columnas nuevas, subir `MembersSchema::VERSION`.
- **Ajustes** (`MemberSettings::get()`): tipos de socio, matrícula normal y de reingreso, promociones, email del club, enlace de WhatsApp, pasos de alta, textos y asuntos de los emails de bienvenida, rechazo y aviso al club (con marcadores `{nombre}`, `{numero_socio}`, `{fecha_alta}`, `{enlace_contrasena}`, `{enlace_whatsapp}`, `{bloques_servicios}`, `{motivo}`, `{tipo}`, `{nombre_completo}`), textos y versiones de los tres consentimientos, y plazos de conservación. Todo tiene valor por defecto.
- **Catálogo** (`ServiceCatalog`): cada servicio dice si sale en el formulario público, sus opciones, con qué es incompatible, su texto de bienvenida y sus pasos de alta. `ServiceCatalog::base()` da la cuota base.
- **Ficha** (`MemberFields`): número (`MemberFields::next_number()` da el siguiente al mayor, D14), tipo, fecha de baja, talla (XS a XXL), retribución de la junta y tutor (grupo ACF `sulayr_member_guardian`: `_name`, `_dni`, `_phone`, `_email`).
- **Historial** (`MemberServices::open()`, `StatusPeriods::open()`) y **registro** (`MemberLog`).
- **Validación de DNI/NIE**: la función de letra de control estaba en `SheetCsvReader::is_valid_dni()`, que se retiró con la migración (commit `fab85c343`). Recuperarla en una clase propia. Hecho en la parte B: `Join\Identity`.

### 17.2. Cuidado en la parte B

- **Puente transitorio** (resuelto en la parte B, ver 18.3). `LegacyFieldsSync` se dispara en `acf/save_post` de cualquier deportista y cierra todo servicio vigente que no se deduzca de los campos antiguos. Con el formulario nuevo eso rompería altas (p. ej. un servicio que no sea cuota base, entrenamiento genérico o natación). Primera tarea de la parte B: que el puente solo toque las filas de esos tres servicios, o que la aprobación escriba también los campos antiguos de forma coherente (tarifa, modalidad, natación, directiva). En cualquier caso, la aprobación debe escribir `sulayr_user_swimming` y `sulayr_user_athlete_status` (D38).
- **Usuarios en multisite.** El email es único en toda la red. `UserService::assign_athlete_role` pone `athlete` en `user_register` si el usuario no tiene rol o es `subscriber`. Reservas crea usuarios en el blog 2 con rol `nadador`. Para «vincular» a un usuario de otra web usar `add_user_to_blog()` o `add_role()`, sin crear otra cuenta (D13).
- **Email de bienvenida (D15).** `wp_insert_user()` no envía aviso; el enlace de contraseña se genera con `get_password_reset_key()`. No usar `wp_new_user_notification()` ni `user-new.php`, que en multisite pide confirmación. Remitente: `Modules\Emails\EmailConfig`.
- **Avisos antiguos.** `AthleteUpdate` sigue enviando emails al cambiar tarifa o pasar a baja desde la ficha de usuario; se sustituyen en la parte C. Escribir metas con `update_user_meta()` no los dispara.
- **Front.** Un deportista con sesión iniciada es redirigido fuera de `wp-admin` (`UserService::redirect_athlete_to_profile`), así que los formularios del front no deben enviar a `admin-post.php`. El formulario público es para visitantes sin sesión. Identidad visual: `docs/club/identidad-sulayr.html`.
- **Pantallas de gestión** bajo el menú Socios (`Admin\MembersMenu`), con la capacidad `sulayr_manage_members`. El gestor no tiene `edit_users`.
- **PROD sin WP-CLI.** Cualquier tarea puntual en PROD tiene que poder hacerse desde wp-admin (ver «Production» en `AGENTS.md`).

### 17.3. Pruebas en local

No hay PHPUnit. Lo que funcionó en la parte A:

- Copia de la base con `wp db export` antes de probar y `wp db import` al terminar.
- Usuarios temporales (administrador, gestor) y peticiones con `curl` iniciando sesión en `wp-login.php`; borrarlos al terminar.
- `add_filter( 'pre_wp_mail', ... )` en `wp eval` para no enviar emails reales. Los avisos de WP-CLI con PHP 8.5 son ruido.
- Desde WP-CLI, `is_admin()` es falso y `UserService` bloquea los campos de tarifa: para simular cambios del gestor, escribir las metas con `update_user_meta()`.

### 17.4. Abierto

- **Deportistas externos.** David Sánchez Cabrerizo y Lorena Montellano Peláez no están en la web y se quedan solo en el Excel. Si se quisiera distinguir «externo» como tipo de socio, sería una decisión nueva.

---

## 18. Parte B: implementación

Implementada el 11 de noviembre de 2026 en la rama `altas-socio-parte-b`, creada desde `main`. Probada en local por HTTP. En `main` desde el 12 de noviembre de 2026 (merge `21914c88d`, junto con C y D) y subida a PROD ese día. Las pruebas manuales que faltan (navegador, emails reales, PROD) están en [pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md).

### 18.1. Decisiones cerradas con el club (11 de noviembre de 2026)

La spec no fijaba estos puntos. Se decidieron con el club antes de implementar:

| # | Decisión |
|---|---|
| B-a | La aprobación lanza la sincronización con reservas sea quien sea quien apruebe (también un gestor de socios sin `manage_options`). El plugin del club llama directamente a la sincronización de `sulayr-reservas`, sin cambiar reservas. |
| B-b | Alta con fecha posterior a hoy: el socio queda en `pendiente`, sin natación, hasta esa fecha. Una tarea diaria mínima lo activa ese día (estado, natación y sincronización) y caduca las solicitudes (D16). La parte C la amplía. |
| B-c | Si el email o el DNI son de un socio en vigor (activo, congelado o pendiente), no se puede aprobar: solo rechazar. |
| B-d | El email es único en la red. «Es otra persona» con el mismo email no se puede aprobar: el gestor corrige los datos de la solicitud (incluido el email) antes de aprobar. Si solo coincide el DNI, «otra persona» crea una cuenta nueva. |
| B-e | Reingreso durante una promoción de matrícula: se propone el importe más bajo de los dos. |
| B-f | El socio da o revoca el consentimiento de imagen desde Mi cuenta → Perfil de deportista (parte B). |
| B-g | En el formulario del gestor hay las mismas casillas de consentimiento, con las obligatorias obligatorias. El gestor confirma que el socio o el tutor ha aceptado. Se guarda «socio» o «tutor» y el gestor como autor. |
| B-h | En la parte B los pasos se ven y se marcan en la ficha del socio. La vista general «Tareas pendientes» (9.1) es de la parte D. |
| B-i | Vinculados y reingresos reciben el mismo email de bienvenida: el enlace sirve para crear o cambiar la contraseña. |
| B-j | Las solicitudes creadas por un gestor no avisan al club (D11 es para el formulario público). |
| B-k | Límite de 3 solicitudes por hora desde una misma IP, configurable en Socios → Ajustes. |
| B-l | Un socio en vigor con sesión iniciada ve «Ya eres socio» en el formulario. Cualquier otro usuario (cliente de la tienda, nadador, antiguo socio) puede enviarlo, y al aprobar se vincula su cuenta. |
| B-m | El enlace de contraseña de la bienvenida caduca a las 24 horas, como todos los de WordPress (`password_reset_expiration`). Pasado ese tiempo, el socio usa «¿Has olvidado tu contraseña?». No se alarga porque afectaría a todos los enlaces de la web. |

### 18.2. Qué hay

Código en `wp-content/plugins/club-triatlon-sulayr/src/Modules/Members/`, conectado en `App::load_members()`.

| Pieza | Clase | Notas |
|---|---|---|
| Formulario público (5.1) | `Join\PublicJoinForm` | Shortcode `[sulayr_solicitud_alta]`. Envía a la propia página (no a `admin-post.php`) y no usa nonce, para que una página en caché no lo rompa. El envío se reconoce por un campo oculto, así que funciona aunque el shortcode esté en una plantilla de Templatera. Antispam: campo trampa y límite por IP. Pide a los plugins de caché que no guarden la página (`DONOTCACHEPAGE`). |
| Campos y validación (D8, 5.1) | `Join\JoinForm`, `Join\Identity`, `public/js/join-form.js` | Los comparten los dos formularios. DNI/NIE con letra de control, email, teléfono (9 cifras), fechas, menor de 18 en la fecha de inicio → datos del tutor, cuota base siempre incluida, incompatibles en los dos sentidos, opción obligatoria si el servicio tiene opciones. El JavaScript solo ayuda (tutor, incompatibles, opciones): el servidor vuelve a comprobarlo todo. Talla de camiseta de `MemberFields::TSHIRT_SIZES`. |
| Solicitudes | `Join\JoinRequests` | Tabla `sulayr_member_requests`, tipo `alta`. Estados `pendiente`, `aprobada`, `rechazada` y `caducada`. Datos del formulario en `data` (JSON). Al aprobar se añade `approval`: modo, usuario, reingreso, tipo, número, matrícula propuesta y aprobada y su motivo. La parte D leerá de ahí la matrícula del primer recibo. |
| Duplicados (D13, 6.6) | `Join\DuplicateFinder` | Email y DNI en toda la red: usuarios y metas de red, y el DNI de la ficha local de reservas (solo lectura). Clasifica cada cuenta como socio en vigor, antiguo socio (reingreso) u otro usuario de la red. Avisa también de otras solicitudes pendientes con el mismo email o DNI. |
| Aprobación y rechazo (5.3) | `Join\JoinApproval` | Ver 18.3. |
| Pantallas de gestión | `Admin\RequestsPage` | **Socios → Solicitudes** (con globo de pendientes, que también sale en el menú padre **Socios**): listado por estado y detalle con coincidencias, datos editables, aprobación y rechazo. **Socios → Nueva alta** (5.2): mismos campos. «Crear solicitud» o «Crear y aprobar»: si nadie de la red tiene ese email ni ese DNI, aprueba en el mismo paso; si hay coincidencias, lleva a la solicitud para decidir. Envían a `admin-post.php` con nonce y `sulayr_manage_members`. |
| Consentimientos (D10, B8) | `MemberConsents` | Cada aceptación o revocación es una fila nueva con tipo, versión del texto, aceptado, quién (socio o tutor), autor y fecha. Al aprobar se pasan de la solicitud al socio y se anotan en el registro. Textos y versiones de Socios → Ajustes. |
| Consentimiento de imagen en Mi cuenta | `Join\ImageConsentAccount` | Casilla bajo el formulario de Perfil de deportista (gancho nuevo `sulayr_athlete_profile_edit_after` en `templates/parts/content-athlete-profile.php`). Con nonce. |
| Pasos (D9, D12) | `MemberTasks` | Al aprobar: los pasos de alta de Socios → Ajustes más los de cada servicio, sin repetir. En la ficha del socio, botón «Marcar hecho» (fecha y autor). |
| Emails (D11, D15) | `Join\MemberMailer` | Asunto y texto de Socios → Ajustes con sus marcadores. HTML. Bienvenida, rechazo y aviso al club. |
| Metas de reservas (D38) | `ReservationsAccess`, `Join\ReservationsSync` | Escribe `sulayr_user_athlete_status` (periodo que cubre hoy, o `pendiente` si solo hay uno futuro) y `sulayr_user_swimming` (`1` si está activo y tiene vigente un servicio que da acceso a reservas). Si cambia algo, lanza la sincronización de reservas llamando a `SulayrReservas\Sync\SyncService::sync()`, si el plugin está activo. |
| Tarea diaria (B-b) | `Join\JoinDailyTask` | WP-Cron `sulayr_members_daily`, a las 00:15 hora del club. Aplica `ReservationsAccess` a los socios `pendiente` y caduca solicitudes (D16). Repetirla el mismo día no cambia nada. |
| Ficha del socio | `Admin\MembersMenu` | Añade talla, tutor, pasos, consentimientos y enlaces a las solicitudes. El listado avisa de las solicitudes pendientes. |
| Ajustes | `MemberSettings` | Pestaña nueva «Formulario de alta»: texto encima del formulario, mensaje tras enviar y límite por IP. |
| Esquema | `Database\MembersSchema` | Versión 2: `updated_at` en solicitudes (para caducar las pendientes sin tocar) y `created_by` en consentimientos. Se aplica sola en la primera carga. |

### 18.3. Decisiones de implementación

- **Puente transitorio (17.2).** `LegacyFieldsSync` guarda los campos antiguos antes de que ACF guarde (prioridad 1 de `acf/save_post`) y solo actúa sobre lo que cambió: tarifa o modalidad → solo el entrenamiento genérico; natación → solo la natación; directiva → tipo de socio, y solo si el tipo es «normal» o «junta»; estado → periodo de estado. Una baja sigue cerrando todos los servicios. La vuelta desde una baja reabre los tres servicios antiguos. Guardar Mi cuenta no cambia nada del historial. Además, la aprobación escribe la tarifa, la modalidad y la directiva antiguas de forma coherente (`LegacyMapping::write_plan_fields()`), para que la ficha de usuario y Mi cuenta muestren lo mismo que el historial.
- **D33 en Mi cuenta.** El deportista podía cambiarse el estado desde Mi cuenta: el desplegable no estaba bloqueado y el servidor lo aceptaba. Con el puente, ponerse «baja» le cerraba los servicios y reservas le quitaba el acceso. Venía de antes de la parte B. Ahora el estado, el DNI y la fecha de nacimiento quedan bloqueados en Mi cuenta, con el mismo mecanismo que la tarifa (`UserService`).
- **Aprobación.** Comprueba la decisión antes de tocar nada (socio en vigor, email libre al crear, cuenta elegida entre las coincidencias, fecha, tipo, servicios y motivo si la matrícula no es la propuesta). Después marca la solicitud como «aprobando» con una actualización condicionada, para que dos clics no la aprueben dos veces. Todo se anota en el registro con la nota «Alta, solicitud #N».
- **Cuenta nueva.** `wp_insert_user()` con rol `athlete`, sin email de WordPress. El usuario sale del email y solo lleva minúsculas y números (regla de multisite), con un número detrás si ya existe.
- **Vincular.** Si la cuenta no es de la web del club, `add_user_to_blog()` con `athlete`; si lo es, `add_role( 'athlete' )`. Si el email de la cuenta es otro, el gestor puede marcar «Cambiar el email de esa cuenta». En ese caso no se envía el aviso de cambio de email de WordPress, para que el socio reciba un solo email. Nombre y apellidos se toman de la solicitud.
- **Reingreso.** Conserva el número y cierra el periodo de baja el día antes del alta. Borra la fecha de baja de la ficha: queda en los periodos. Abre un periodo activo y los servicios nuevos.
- **Ficha.** Teléfono, DNI, nacimiento, fecha de alta (= fecha de alta aprobada), talla, tipo y, si es menor, tutor. Número de socio: el que tenga, o el siguiente al mayor (D14).
- **Matrícula propuesta.** Normal o de reingreso. Si hay una promoción vigente el día de la aprobación, su importe; en un reingreso, el más bajo de los dos. Si el gestor deja la matrícula vacía, se usa la propuesta. Se guarda en la solicitud y en el registro. El cobro llega con los recibos (parte D).
- **Bienvenida.** Un solo envío al socio y, si es menor, también al tutor. El enlace de contraseña lleva a Mi cuenta → contraseña perdida de WooCommerce (`key`, `id` y `login`), que abre el formulario de nueva contraseña. `{bloques_servicios}` junta el texto de bienvenida de los servicios contratados.
- **Rechazo.** Motivo obligatorio, que se envía al solicitante (y al tutor).
- **Caducidad (D16).** Las rechazadas tras su plazo y las pendientes sin tocar tras el suyo pierden los datos personales, la IP y el motivo. Queda la fila con tipo, estado, fechas, origen, menor sí o no y servicios elegidos. Las pendientes pasan a «caducada». Los consentimientos de la solicitud (tipo, versión, sí o no, fecha) se conservan. La baja migrada de Diego Lardón (tipo `baja`) no se toca.
- **5.3, recibo del mes de alta.** No se hace en la parte B: los recibos llegan en la parte D.

### 18.4. Comprobado en local (11 de noviembre de 2026)

Con una copia de la base de datos (`wp db export`), un mu-plugin temporal que no enviaba emails y los guardaba en una opción, usuarios temporales (administrador y deportista con «Gestor de socios», sin `manage_options`) y peticiones HTTP con `curl` iniciando sesión. En local no existían los servicios del catálogo (IDs 2655 a 2657); para probar se recrearon en la copia, con un servicio «Entrenamiento individualizado» incompatible con el genérico. Al terminar se restauró la base, se borró el mu-plugin y los usuarios y la página de prueba desaparecieron con la restauración.

- B1: el formulario público guarda la solicitud y sus consentimientos, no crea usuario y envía un único email, al club.
- B2: un DNI con letra incorrecta se rechaza.
- B3: un menor sin datos del tutor no se puede enviar. Con tutor, los consentimientos quedan como «tutor».
- B4: dos servicios incompatibles se rechazan, y también un servicio con opciones sin opción elegida.
- B5: una solicitud con el email de un antiguo socio (de baja) propone vincular su cuenta como reingreso. Al aprobar recupera la cuenta y el número, propone 10 € de matrícula, cierra la baja el día anterior y vuelve a reservas.
- B6: una solicitud con el email de un usuario que solo existía en la web de reservas le añade `athlete` en el club, sin otra cuenta (el número de usuarios no cambia).
- B7: el socio nuevo recibe un solo email, de bienvenida, con el enlace de contraseña (abre el formulario de nueva contraseña de Mi cuenta) y solo los textos de sus servicios.
- B8: cada consentimiento queda con su versión, fecha, socio o tutor y autor (0 en el formulario público, el gestor en el suyo).
- Aprobación por un gestor de socios sin `manage_options`: el socio con natación queda en reservas como nadador activo.
- Fecha de alta futura: queda `pendiente` sin natación. Simulando que llega el día, la tarea diaria lo activa y lo sincroniza. La segunda ejecución no hace nada.
- Email de un socio activo: no se puede aprobar, ni siquiera forzando la petición. Rechazar envía el motivo al solicitante.
- «Crear y aprobar» sin coincidencias aprueba en un paso. Una matrícula distinta de la propuesta sin motivo se rechaza antes de crear la solicitud.
- Caducidad: rechazada de 31 días y pendiente de 61 quedan sin datos; la solicitud reciente y la baja migrada no cambian.
- Campo trampa: responde como si fuera bien y no guarda nada. La cuarta solicitud en una hora desde la misma IP se rechaza.
- Mi cuenta: dar y revocar el consentimiento de imagen crea filas nuevas; un nonce falso da 403. Un socio dado de alta con «Entrenamiento individualizado» guarda su perfil y no se le cierra nada. Un envío manipulado con estado «baja» ya no cambia el estado.
- Puente: con un socio migrado, guardar sin cambios no toca nada; quitar la natación cierra solo la natación; marcar directiva no cambia un tipo «menor».
- Pantallas de Socios (listado, ficha, solicitudes, detalle, nueva alta, ajustes) responden 200 sin avisos de PHP, como gestor y como administrador. «Marcar hecho» guarda fecha y autor. Un deportista sin rol de gestor no puede aprobar.

No comprobado:

- El formulario en un navegador (aspecto en móvil y el JavaScript): las pruebas fueron por HTTP. No hay Node en local para revisar el JavaScript.
- PHP 7.4: no está instalado en local. Se revisó a mano que no hay sintaxis de PHP 8.
- El envío real de emails en PROD (WP Mail SMTP) y cómo se ven en un cliente de correo.

### 18.5. Despliegue en PROD

**Desplegado el 12 de noviembre de 2026** junto con B, C y D, siguiendo [despliegue-prod.md](altas-y-ciclo-de-vida-socio/despliegue-prod.md) (pasos 1 a 8 hechos; primer mes con recibos: noviembre de 2026). Lo que sigue queda como referencia.

Para subir B, C y D juntas, que es lo previsto, sigue [despliegue-prod.md](altas-y-ciclo-de-vida-socio/despliegue-prod.md), que tiene el cambio neto de archivos. Lo que sigue es para subir solo la parte B.

Con FileZilla, en `wp-content/plugins/club-triatlon-sulayr/`:

1. Copia de seguridad (hPanel o FileZilla + phpMyAdmin), como en 16.4.
2. Subir primero los archivos nuevos:
   - `src/Modules/Members/Join/` (carpeta entera: `DuplicateFinder.php`, `Identity.php`, `ImageConsentAccount.php`, `JoinApproval.php`, `JoinDailyTask.php`, `JoinForm.php`, `JoinRequests.php`, `MemberMailer.php`, `PublicJoinForm.php`, `ReservationsSync.php`)
   - `src/Modules/Members/Admin/RequestsPage.php`
   - `src/Modules/Members/MemberConsents.php`, `MemberTasks.php`, `ReservationsAccess.php`
   - `public/js/join-form.js`
3. Después, sobrescribir:
   - `src/App/App.php`
   - `src/Services/UserService.php`
   - `src/Modules/Members/Admin/MembersMenu.php`
   - `src/Modules/Members/Database/MembersSchema.php`
   - `src/Modules/Members/MemberFields.php`, `MemberSettings.php`, `StatusPeriods.php`
   - `src/Modules/Members/Migration/LegacyFieldsSync.php`, `LegacyMapping.php`
   - `templates/parts/content-athlete-profile.php`
   - `public/css/styles.css`
4. No hay nada que borrar.
5. Entrar en wp-admin del club. La primera carga sube el esquema a la versión 2 y programa la tarea diaria. Comprobar que salen **Socios → Solicitudes** y **Socios → Nueva alta**.
6. En **Socios → Ajustes**: enlace de WhatsApp (si está vacío, la bienvenida deja la línea sin enlace), email del club, textos y versiones de los consentimientos (los redacta el club, sección 15), pestaña «Formulario de alta» y textos de los emails. Revisar el texto de bienvenida y los pasos de cada servicio en el catálogo.
7. Crear una página del club con el shortcode `[sulayr_solicitud_alta]` y enlazarla donde corresponda.
8. Prueba en PROD con un email propio: enviar una solicitud, comprobar el aviso al club, rechazarla o aprobarla y revisar la bienvenida. En **Socios → Solicitudes**, abrir la solicitud y comprobar que la IP no es la misma en todas (ver 18.6).
9. Actualizar el estado de esta spec y de `docs/FASES.md` con la fecha.

### 18.6. Abierto

- **IP detrás de un proxy.** El límite usa la IP que ve el servidor (`REMOTE_ADDR`), sin fiarse de cabeceras. Si Hostinger pone un proxy o una CDN delante, todas las solicitudes llevarían la misma IP y el límite sería para todos a la vez. Comprobarlo en el paso 8 de 18.5.
- **WP-Cron.** La tarea diaria corre con las visitas a la web. Un día sin visitas se ejecuta con la primera visita del día siguiente.

### 18.7. Para las partes C y D

La parte C ya está hecha (sección 19); lo que sigue para la D está en 19.7.


- `ReservationsAccess::apply()` es el punto único para escribir las metas de reservas a partir del historial. La tarea nocturna de la parte C puede llamarlo para cada socio con un cambio que empiece ese día.
- `Join\JoinDailyTask` es la tarea diaria: la parte C le añade cambios, congelaciones, bajas y la retribución de la junta (7).
- `LegacyFieldsSync`, `LegacyMapping` (incluido `write_plan_fields()`) y los avisos de `AthleteUpdate` se retiran en la parte C, que sustituye la edición de la ficha de usuario.
- `MemberTasks::create()` ya admite los contextos `cambio` y `baja`; los pasos de cambio y de baja están en Socios → Ajustes.
- La matrícula aprobada está en `data.approval.fee` de la solicitud aprobada (`user_id`). La parte D la añade al primer recibo; si el recibo del mes de alta ya existe, lo genera al aprobar (5.3).
- La vista general de pasos pendientes (9.1) es de la parte D.

---

## 19. Parte C: implementación

Implementada el 11 de noviembre de 2026 en la rama `altas-socio-parte-c`, creada desde el commit de la parte B (`f5450b29a`). Probada en local con una copia de la base de PROD. Commit `beeacf224`. En `main` desde el 12 de noviembre de 2026 (merge `21914c88d`) y subida a PROD ese día.

### 19.1. Decisiones cerradas con el club (11 de noviembre de 2026)

| # | Decisión |
|---|---|
| C-a | La pestaña «Mis cuotas» de Mi cuenta se crea en la parte C: servicios actuales, cambios programados y formulario de solicitud. La parte D le añade los recibos. |
| C-b | Una sola solicitud pendiente por socio. El socio la puede cancelar mientras nadie la haya resuelto. |
| C-c | Plazo de aviso (6.1): días que faltan = último día del mes − día de la solicitud. Con 5 días, en noviembre el 25 entra para el 1 de diciembre y el 26 para el 1 de enero. El plazo solo se aplica a cambios y bajas (D26), no a congelaciones. |
| C-d | Congelación: el gestor elige el mes de vuelta; la congelación acaba el último día del mes anterior y la vuelta es el día 1. Durante la congelación los servicios siguen abiertos (no hay recibos por el estado) y al volver los recupera tal cual. |
| C-e | Congelación inmediata (D30): el estado `congelado` empieza el día 1 del mes siguiente, para que conserve reservas hasta fin de mes. Se guarda la marca «anular los servicios que se anulan al congelar en el recibo de este mes», que usará la parte D. |
| C-f | Cambio de tipo de socio (normal ↔ junta): como los servicios, el día 1 del mes siguiente por defecto o al momento con D27. |
| C-g | Cambio inmediato (D27): casilla «Confirmo que el recibo de este mes no está pagado» y motivo. El recálculo del recibo lo hará la parte D. |
| C-h | El gestor puede anular un cambio programado que aún no se ha aplicado; queda en el registro. |
| C-i | Emails cuando el gestor cambia algo por su cuenta: solo la confirmación de baja (6.5). Las solicitudes del socio avisan al club al llegar y el socio recibe el resultado (D31). |
| C-j | Un socio de baja ve en Mi cuenta pedidos, tienda, «Mis cuotas» y «Mi monedero»; no ve «Perfil de deportista» ni «Documentos». |
| C-k | Sistema antiguo: se quitan `LegacyFieldsSync`, `LegacyMapping` y los avisos de `AthleteUpdate`. Mi cuenta, la página «Sulayr Info» y el listado de usuarios leen los servicios del historial. Las metas antiguas se quedan en la base sin usarse. |

### 19.2. Qué hay

| Pieza | Clase | Notas |
|---|---|---|
| Cambios programados | `Lifecycle\MemberChanges` | Cada cambio de servicios, de tipo, baja o congelación es una fila de `sulayr_member_requests` (tipos `cambio`, `tipo`, `baja`, `congelacion`) con su fecha efectiva. Estados: `pendiente` (lo pidió el socio), `aprobada` (decidido; programado mientras `applied_at` sea nulo), `rechazada`, `cancelada` (por el socio) y `anulada` (por el gestor, o porque al llegar el día ya no se podía aplicar, con el motivo). El historial solo se escribe al aplicar, con las fechas efectivas: anular no toca el historial. |
| Fechas | `MemberDates` | Fecha efectiva (6.1), día 1 del mes siguiente y conversión de fechas de ACF (antes en `LegacyMapping`). |
| Mi cuenta → Mis cuotas | `Lifecycle\FeesAccount` | Endpoint `mis-cuotas`. Estado, tipo, vuelta prevista o último día, servicios con el precio del mes, cambios programados y solicitud pendiente con «Cancelar solicitud». Activo: pedir cambio de servicios (los públicos y los que ya tiene) y la baja. Congelado: solo la baja. Muestra la fecha efectiva calculada. |
| Acciones del gestor | `Admin\MemberActions` | En la ficha del socio (Socios → socio → «Cambios, congelación y baja»): aprobar (desde un mes o al momento) o rechazar la solicitud del socio, anular programados, cambiar servicios y tipo, congelar (con «congelación inmediata»), adelantar o alargar la vuelta y dar de baja. `admin-post.php`, nonce por socio y `sulayr_manage_members`. |
| Solicitudes | `Admin\RequestsPage` | Socios → Solicitudes muestra también los cambios y bajas pedidos por socios (se resuelven en la ficha). El globo del menú los cuenta. |
| Tarea diaria (§7) | `Lifecycle\MembersDailyTask` | Sustituye a `Join\JoinDailyTask` (mismo evento `sulayr_members_daily`, 00:15). Aplica los cambios del día, devuelve a los congelados cuyo fin previsto pasó, activa las altas pendientes y caduca solicitudes. Botón «Ejecutar ahora» en Socios con la fecha de la última ejecución. |
| Reservas (D38) | `ReservationsAccess` | Cada cambio aplicado y cada vuelta de congelación escriben estado y natación y sincronizan con reservas. |
| Conservación (D36) | `Admin\MembersMenu` | El listado de Socios avisa de los antiguos socios con más años de baja que el plazo y deja verlos (`&conservacion=1`). No borra nada. |
| Campos antiguos | `Lifecycle\LegacyFieldsHidden`, `MemberSummary` | Tarifa, modalidad, natación, directiva y estado ya no salen en la ficha de usuario ni en Mi cuenta. En la ficha de usuario hay un recuadro con estado, tipo y servicios y el botón a la ficha de socio. `MemberSummary` da servicios, entrenamiento y natación a `UserService::get_athlete_formatted_data()` (Mi cuenta y «Sulayr Info») y al listado de usuarios (columnas «Servicios», «Natación» y «Tipo de socio»). |
| Mi cuenta de un socio de baja | `WooCommerceIntegration` | Sin «Perfil de deportista» (y «Documentos» ya era solo para activos). |
| Esquema | `Database\MembersSchema` | Versión 3: `applied_at` en solicitudes. |

Eliminado: `Migration\LegacyFieldsSync`, `Migration\LegacyMapping`, `Users\AthleteUpdate` y `templates/email/` (avisos antiguos de cambio de tarifa y de baja), y `Join\JoinDailyTask` (renombrada).

### 19.3. Decisiones de implementación

- **Fecha elegida por el gestor.** Un cambio que decide el gestor puede empezar cualquier día 1 desde el mes siguiente; la pantalla propone la fecha con el plazo de aviso. Al aprobar una solicitud del socio, la fecha mínima es la calculada al pedirla (o el mes siguiente si esa ya pasó).
- **Al aplicar** (día efectivo `E`): servicios que sobran se cierran en `E − 1` y los nuevos empiezan en `E` (origen «solicitud» si lo pidió el socio, «gestor» si no); baja: servicios y periodo cerrados en `E − 1`, periodo `baja` desde `E` y fecha de baja `E − 1`; congelación: periodo activo cerrado en `E − 1` y `congelado` desde `E` con fin previsto el día antes de la vuelta; tipo: se cambia la meta. Si al llegar el día el socio ya está de baja (o no está activo para congelar), el cambio queda «anulado» con el motivo.
- **Orden de la tarea diaria:** primero los cambios del día, después las vueltas de congelación. Así la baja avisada de Diego Lardón (1 de enero de 2027, congelado hasta el 31 de diciembre) pasa a baja y no vuelve a activo.
- **Reservas en la tarea diaria.** Solo se recalculan los socios que cambian y los `pendiente`, no todos: así no cambia el acceso de nadie cuyas metas no salgan del historial (datos migrados).
- **Pasos.** Al aprobar o programar un cambio o un cambio de tipo, los «Pasos de cambio» de Ajustes; en una baja, los «Pasos de baja». La congelación no crea pasos.
- **Emails.** Solicitud del socio → «Aviso al club». Aprobada → «Resultado de solicitud» (o «Confirmación de baja» si es una baja). Rechazada → «Resultado de solicitud» con el motivo. Baja decidida por el gestor → «Confirmación de baja». Van al socio y, si tiene tutor, también al tutor.
- **Ficha de usuario.** Los campos antiguos no se pintan, y ACF no guarda un campo que no pinta: nadie puede cambiarlos desde ahí.

### 19.4. Comprobado en local (11 de noviembre de 2026)

Con la base de PROD importada en local, copia antes de probar, el mu-plugin que no envía emails, dos socios de prueba con historial propio, un gestor de socios (sin `manage_options`) y un administrador, y peticiones HTTP. Al terminar se restauró la base y se borraron el mu-plugin y los archivos temporales.

- C1: 25 de noviembre → 1 de diciembre; 26 y 30 de noviembre → 1 de enero; 27 de diciembre → 1 de febrero; 23 de febrero de 2027 → 1 de marzo y 24 → 1 de abril.
- C2: una baja aprobada queda programada; el socio sigue activo y en reservas. Al llegar el día (simulado), la tarea la aplica y reservas lo retira.
- C3: la congelación inmediata guarda la marca del recibo del mes y el socio sigue activo y en reservas hasta el día 1. Una inmediata que no empiece el mes siguiente se rechaza.
- C4: al llegar la vuelta (simulada), vuelve a activo con los mismos servicios. Cambiar la vuelta actualiza el fin previsto.
- C5: «al momento» sin confirmar se rechaza; confirmado, se aplica hoy, con el motivo en el registro, y el socio entra en reservas.
- C6: la tarea diaria dos veces seguidas: la segunda no aplica nada.
- Mis cuotas: el socio pide un cambio y la baja; una segunda petición se rechaza; puede cancelar la suya. Cada petición avisa al club.
- Gestor: aprueba y rechaza (motivo obligatorio, email al socio), programa un cambio de tipo y lo anula. Los pasos de cambio y de baja se crean.
- Socio de baja en Mi cuenta: sin perfil de deportista ni documentos; Mis cuotas muestra el último día y no deja pedir nada.
- Baja avisada migrada de Diego Lardón (simulada): pasa de congelado a baja.
- Ficha de usuario sin los cinco campos antiguos y con el recuadro del socio. Listado de usuarios, «Sulayr Info» (por tarifa, por estado y nadadores), Mi cuenta y las pantallas de Socios responden 200 sin avisos de PHP. «Sulayr Info» agrupa por el entrenamiento del historial.
- Aviso de conservación con un antiguo socio con baja de 2018 (simulada).
- Regresión de la parte B: «Crear y aprobar» sigue dando de alta y sincronizando con reservas.

No comprobado: el aspecto en el navegador (Mis cuotas y los formularios de la ficha), los emails reales y PHP 7.4. Las pruebas manuales que faltan están en [pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md).

### 19.5. Despliegue en PROD

**Desplegado el 12 de noviembre de 2026** junto con B, C y D, siguiendo [despliegue-prod.md](altas-y-ciclo-de-vida-socio/despliegue-prod.md) (pasos 1 a 8 hechos; primer mes con recibos: noviembre de 2026). Lo que sigue queda como referencia.

Para subir B, C y D juntas, que es lo previsto, sigue [despliegue-prod.md](altas-y-ciclo-de-vida-socio/despliegue-prod.md), que tiene el cambio neto de archivos. Lo que sigue es para subir solo la parte C.

Si la parte B aún no está en PROD, desplegar primero la B (18.5) y después esto. Con FileZilla, en `wp-content/plugins/club-triatlon-sulayr/`:

1. Copia de seguridad, como en 16.4.
2. Subir los archivos nuevos:
   - `src/Modules/Members/Lifecycle/` (carpeta entera: `FeesAccount.php`, `LegacyFieldsHidden.php`, `MemberChanges.php`, `MembersDailyTask.php`)
   - `src/Modules/Members/Admin/MemberActions.php`
   - `src/Modules/Members/MemberDates.php`, `MemberSummary.php`
3. Sobrescribir:
   - `src/App/App.php`
   - `src/Services/UserService.php`
   - `src/Modules/Members/Admin/MembersMenu.php`, `Admin/RequestsPage.php`
   - `src/Modules/Members/Database/MembersSchema.php`
   - `src/Modules/Members/Join/JoinApproval.php`, `Join/JoinForm.php`
   - `src/Modules/Members/StatusPeriods.php`
   - `src/Modules/Users/UserAdminList.php`
   - `src/Modules/WooCommerce/WooCommerceIntegration.php`
   - `templates/parts/content-athlete-profile.php`
   - `public/css/styles.css`
4. Después, borrar del servidor:
   - `src/Modules/Members/Migration/` (carpeta entera: `LegacyFieldsSync.php`, `LegacyMapping.php`)
   - `src/Modules/Users/AthleteUpdate.php`
   - `templates/email/` (carpeta entera)
   - `src/Modules/Members/Join/JoinDailyTask.php` (solo existe si se subió la parte B)
5. Entrar en wp-admin del club: la primera carga sube el esquema a la versión 3 y regenera los enlaces de Mi cuenta (aparece «Mis cuotas»). Si «Mis cuotas» diera 404, guardar Ajustes → Enlaces permanentes.
6. Revisar en Socios → Ajustes los «Pasos de cambio», «Pasos de baja» y los textos de «Resultado de solicitud» y «Confirmación de baja».
7. En Socios, pulsar «Ejecutar ahora» una vez y comprobar el resumen. La baja avisada de Diego Lardón sale como programada para el 1 de enero de 2027 en su ficha.
8. Actualizar el estado de esta spec y de `docs/FASES.md`.

### 19.6. Abierto

- ~~El cambio de tipo de socio se guarda como meta (sin historial por fechas). Si la parte D regenera recibos de meses anteriores a un cambio de tipo, usaría el tipo nuevo.~~ Resuelto en la parte D con un historial de tipos (20.2).
- El cambio de la meta de natación que hace `ReservationsAccess` queda en el registro sin la nota del cambio que lo causó (la entrada del cambio está justo antes).

### 19.7. Para la parte D

Hecho en la parte D (sección 20).

- Matrícula del primer recibo: `data.approval.fee` de la solicitud de alta aprobada (18.7).
- Congelación inmediata: `data.cancel_month` (`AAAA-MM`) de la fila `congelacion` aplicada; ese mes se anulan los servicios con «se anula al congelar».
- Cambio inmediato (D27): filas `cambio`/`tipo`/`baja` con `data.immediate = true`; el recibo del mes en curso se recalcula con las reglas del primer mes y C5 debe comprobar que no está pagado.
- La tarea diaria (`MembersDailyTask::run()`) es donde van la generación automática de recibos y la retribución de la junta, después de aplicar los cambios del día.
- «Mis cuotas» (`FeesAccount::render()`) es donde van los recibos y el PDF. (Desde el 12 de noviembre de 2026 van en «Mis recibos», 20.8.)

---

## 20. Parte D: implementación

Implementada el 11 de noviembre de 2026 en la rama `altas-socio-parte-d`, creada desde la de la parte C (`beeacf224`), y completada el 12 de noviembre de 2026 con la identidad Sulayr en las partes B, C y D. Probada en local con la copia de la base de PROD. En `main` desde el 12 de noviembre de 2026 (merge `21914c88d`) y subida a PROD ese día.

### 20.1. Decisiones cerradas con el club (11 de noviembre de 2026)

La spec no fijaba estos puntos. Se decidieron antes de implementar:

| # | Decisión |
|---|---|
| D-a | El tipo de socio del día 1 vale para todo el mes. Un cambio de tipo al momento no cambia el recibo del mes en curso. |
| D-b | Un servicio vigente el día 1 se cobra el mes completo aunque se quite a mitad de mes (también en un cambio al momento). Solo se prorratea el que empieza después del día 1 (D24). |
| D-c | Subvenciones (D35) desde la ficha del socio. Porcentaje: sobre lo que se cobra de esos servicios, ya descontada la bonificación. Importe: entero cada mes, sin pasar de lo que se cobra de esos servicios. Sin servicios marcados: todos. |
| D-d | La matrícula va solo en el recibo del mes de la fecha de alta. Las altas cuyo mes queda antes del primer mes con recibos no la llevan (se cobró con el Excel). |
| D-e | Ajuste «Primer mes con recibos». A mano se genera el mes en curso o uno anterior no generado, desde ese mes; nunca un mes futuro. La generación automática solo hace el mes en curso. Vacío: no se generan recibos ni se apunta la retribución de la junta. |
| D-f | Tras un cambio al momento (D27) o una congelación inmediata (D30), el recibo del mes en curso se regenera solo. Cualquier otro cambio solo lo marca como desfasado (D40). El «al momento» y la congelación inmediata se bloquean si el recibo del mes ya tiene algún pago; la casilla de confirmación se mantiene. |
| D-g | Congelación inmediata con el recibo del mes pagado: bloqueada (el mes siguiente no hay recibo donde corregir). Las líneas anuladas se ven tachadas y no suman. |
| D-h | Corrección de un recibo pagado sin recibo siguiente (baja o congelado): queda pendiente en la ficha. Si es a favor del socio, un botón la pasa a su monedero; si no, se puede descartar con motivo. |
| D-i | La penalización se aplica a los recibos pendientes y a los pagados en parte. El «día límite» de impagado es el día de penalización. |
| D-j | Un pago apuntado por error se puede borrar con motivo (queda en el registro). Si era con monedero, se apunta la devolución; el cargo no se borra. |
| D-k | Medios de pago editables en Socios → Ajustes (SportEasy, Bizum y Efectivo por defecto). «Monedero» va siempre. |
| D-l | Retribución de la junta: a todo socio con importe mayor que 0 que esté activo el día 1 (congelados y bajas no). El gestor la cambia en la ficha de Socios. |
| D-m | Listado del entrenador: los congelados no salen aunque conserven el servicio; un cambio de modalidad es novedad; enviarlo por email lo marca también como enviado. |
| D-n | El email del recibo mensual (D52) se implementa desactivado, con asunto y texto en Ajustes. |
| D-o | Exportación en CSV (punto y coma, coma decimal, UTF-8 con BOM), que Excel en español abre directamente. |
| D-p | El año de `R-AAAA-NNNN` es el del mes del recibo. |
| D-q | PDF con dompdf (Composer, fijado a PHP 7.4). Los conceptos de las líneas y de los movimientos automáticos del monedero son textos de Socios → Ajustes → Recibos. |
| D-r | Identidad Sulayr (manual de marca del club) en todo lo de las partes B, C y D: PDF del recibo, todos los emails de socios, las pantallas del menú Socios (listado, ficha, Solicitudes, Nueva alta, Recibos, Tareas pendientes, Entrenador, Welcome pack), el formulario público de alta, el consentimiento de imagen y Mis cuotas. Pedido el 12 de noviembre de 2026. Quedan fuera las pantallas de WordPress y ACF (Ajustes, catálogo, monedero) y el recuadro «Socio» de la ficha de usuario. |

### 20.2. Puntos abiertos de 18.6 y 19.6

- **Tipo de socio sin fechas (19.6).** Resuelto. Hay una tabla de periodos de tipo (`MemberTypes`); al subir el esquema a la versión 4 cada socio recibe un periodo «desde siempre» con su tipo actual. Los cambios de tipo programados cierran un periodo y abren otro con la fecha efectiva, y la meta sigue siendo el tipo actual para el resto de pantallas. Si alguien cambia la meta por otro camino (la ficha de usuario), entra en el historial con fecha de hoy.
- **WP-Cron sin visitas (18.6).** La retribución de la junta y la generación automática son «una vez por mes, a partir de su día». Si un día no hay visitas, se hacen al siguiente; el apunte de la junta lleva igualmente fecha del día 1.
- **IP detrás de un proxy (18.6)** y **nota del registro de reservas (19.6)**: no afectan a los recibos; siguen abiertos.

### 20.3. Qué hay

| Pieza | Clase | Notas |
|---|---|---|
| Historial de tipos | `MemberTypes` | Tabla `sulayr_member_type_periods`. `for_month()` da el tipo del día 1 (o el primero del mes si el socio entra más tarde). `MemberChanges` y `JoinApproval` escriben ahí con la fecha efectiva o de alta. |
| Cálculo (8.2) | `Receipts\ReceiptCalculator` | Líneas automáticas de un socio y mes: servicios (prorrateo D24, D-b), bonificación (D48), anulación por congelación inmediata (`data.cancel_month`), matrícula (`data.approval.fee` del alta del mes) y subvenciones. Recibo si el socio está activo algún día del mes; junta siempre (D50). |
| Recibos (8.1, 8.3 a 8.5) | `Receipts\Receipts` | Generación del mes o de un socio, numeración, regeneración (conserva líneas manuales, penalizaciones y correcciones), desfase, correcciones, líneas manuales, anulación, penalización y pagos. Estados: pendiente, parcial, pagado, no aplica, anulado; «impagado» se calcula al mostrar. Meses generados en la opción `sulayr_receipts_months`. |
| Desfase (D40) | `Receipts\Receipts` | `MemberLog::record()` lanza `sulayr_member_history_changed` en los cambios de servicios y de estado (también `MemberTypes` y `Subsidies`). Al final de la petición se vuelven a calcular los recibos de esos socios y se marcan los que no coinciden. Guardar un servicio del catálogo comprueba los de todos. |
| PDF (8.6) | `Receipts\ReceiptPdf` | dompdf 3.1.6 en `vendor/`. Se genera al pulsar, con los datos guardados. Diseño de documento Sulayr: escudo de Ajustes y número en mono, filete Noche, «Recibo» en Archivo Black Italic, tabla con cabecera Noche y filas alternas Nieve, cifras en JetBrains Mono, estado con el color de la paleta y pie con la franja tricolor. Fuentes TTF estáticas con sus métricas en `assets/pdf-fonts/` (licencia OFL); si faltan, DejaVu Sans. Sin GD no se pinta el logo PNG. |
| Diseño de los emails | `Join\MemberMailer::layout()`, `button()` | Todos los emails de socios (bienvenida, rechazo, aviso al club, resultado de solicitud, confirmación de baja, recibo mensual y listado del entrenador): banda Noche con el escudo y el nombre del club en mono Cielo, franja tricolor, el asunto como titular en Archivo Black Italic, texto Noche sobre blanco, enlaces en `#0A7C8A`, la acción principal como botón Sol de Alba con texto Noche («Crear mi contraseña», «Ver mis cuotas») y firma con filete Menta (nombre en Archivo Bold Italic, ciudad, email del club y web en mono). Estilos en línea y tablas; donde no cargan las fuentes de marca, Arial Black, Arial y Consolas. El escudo va incrustado (`cid:sulayr-escudo`, `phpmailer_init` solo durante el envío) para que se vea sin descargar imágenes; sin archivo de logo, se enlaza por URL. `send( …, false )` manda HTML simple. |
| Diseño de wp-admin | `Admin\BrandStyles` | Clase `.sulayr-brand` en todas las pantallas del menú Socios: etiqueta mono sobre el título, título en Archivo con franja tricolor, tablas con cabecera Noche y filas alternas Nieve, cifras y fechas en mono, etiquetas de la ficha en mono, desplegables de «Cambios, congelación y baja» como tarjetas, botones Noche, «Rechazar» subrayado en Sol y la acción principal en Sol («Aprobar y enviar la bienvenida», «Crear y aprobar», «Aprobar y avisar al socio», «Generar recibos», «Apuntar», «Regenerar», «Enviar por email»). Fuentes de Google Fonts (como el tema del club) solo en el menú Socios. |
| Diseño del front (B y C) | `public/css/styles.css` | Formulario `[sulayr_solicitud_alta]`, consentimiento de imagen y Mis cuotas con las variables del tema (`--sulayr-*`): grupos con filete Noche y leyenda en Archivo, campos con foco en `#0A7C8A`, errores en Noche con filete Sol, avisos con filete menta o sol, «Enviar solicitud» en Sol con texto Noche, tarjetas de Mis cuotas con etiquetas en mono. |
| Exportación (8.7) | `Receipts\ReceiptExport` | Una columna por servicio y por tipo de línea, y comentarios del mes sacados del historial. |
| Monedero (D34, D47, 9.4) | `Receipts\WalletLedger`, `Receipts\BoardPayments` | Movimientos automáticos como los manuales (metas de ACF con su referencia). Pago de recibo, devolución, corrección a favor y retribución de la junta (meta `sulayr_wallet_board_period` para no repetirla). |
| Subvenciones (D35) | `Subsidies` | Tabla ya existente. Se crean y terminan en la ficha; desde la sección 25, también se editan y eliminan. |
| Pantalla Recibos | `Admin\ReceiptsPage` | **Socios → Recibos**: mes, generar (o generar los que faltan), penalizar desde el día límite, exportar, totales. Detalle: líneas, línea manual, volver a calcular o regenerar, corrección, pagos (añadir y borrar), anular y PDF. En la ficha del socio: sus recibos, correcciones pendientes, subvenciones y retribución de la junta. |
| Listados (9.1 a 9.3) | `CoachList`, `WelcomePack`, `Admin\ListsPage` | **Tareas pendientes** (filtro por paso y por alta/cambio/baja, con globo), **Entrenador** (agrupado por modalidad, novedades, texto para WhatsApp con «Copiar», «Marcar como enviado», «Enviar por email») y **Welcome pack** (activos sin entrega y últimas entregas). En la ficha, «Registrar entrega» y borrar una entrega. |
| Mis cuotas (D53) | `Lifecycle\FeesAccount` | Ahora en «Mis recibos» (20.8). Bloque «Tus recibos»: cada mes con líneas, pagos, pendiente y «Ver recibo». El PDF se abre con `?recibo=ID` en la pestaña y solo si el recibo es del socio (D6). Estilos en `public/css/styles.css` con las variables de marca del tema (`--sulayr-*`): mes en Archivo, importes en mono, estado con el color de la paleta. |
| Tarea diaria (§7) | `Lifecycle\MembersDailyTask` | Añade la retribución de la junta y la generación automática después de los cambios del día. El resumen de «Ejecutar ahora» las cuenta. |
| Ajustes | `MemberSettings` | En «Recibos»: primer mes con recibos, medios de pago, pie del recibo, textos de las líneas y de los movimientos del monedero. En «Emails»: recibo mensual. |
| Esquema | `Database\MembersSchema` | Versión 4: tabla de tipos; `user_id` y `source_receipt_id` en líneas; `note` en recibos y pagos; medio de pago de 60 caracteres. |

### 20.4. Decisiones de implementación

- **Mismo servicio con otra opción en el mes** (p. ej. sprint → olímpico al momento): el servicio ya está cobrado entero por la fila del día 1; la fila nueva no se cobra otra vez.
- **Precio** del día 1 del mes para el tipo del mes (4.3). Con bonificación, cada línea se prorratea por separado y la bonificación es la diferencia de las dos ya redondeadas.
- **Editable** quiere decir no pagado del todo ni anulado: un recibo pagado en parte admite líneas y regenerarse, siempre que el total no quede por debajo de lo pagado.
- **Correcciones** (D43): la diferencia entre lo calculado hoy y las líneas automáticas del recibo pagado, menos las correcciones ya creadas desde él. Va al siguiente recibo editable del socio o queda pendiente (`receipt_id = 0`) y entra en el próximo que se genere. Anular un recibo devuelve sus correcciones a pendientes.
- **Total ≤ 0** sin pagos: «no aplica» (D50).
- **Anular** solo un recibo sin pagos, con motivo. Ese socio no vuelve a tener recibo de ese mes (número no reutilizado, D44).
- **Alta en un mes ya generado** (5.3): `JoinApproval` genera su recibo después de enviar la bienvenida.
- **Emails** con HTML en los marcadores `{listado}` y `{enlace_mis_cuotas}`.
- **Retribución de la junta:** solo desde el primer mes con recibos, para no duplicar meses pagados con el Excel.

### 20.5. Comprobado en local (11 de noviembre de 2026)

Con copia de la base (`wp db export`), un mu-plugin temporal que guardaba los emails en una opción en vez de enviarlos, socios de prueba `@example.com` dados de alta por `JoinApproval`, un administrador temporal y un socio de prueba con «Gestor de socios» (sin `manage_options`), y peticiones HTTP iniciando sesión. «Primer mes con recibos» en octubre de 2026. Al terminar se restauró la base y se borraron el mu-plugin, los usuarios y los archivos temporales.

- D1: alta el 20 de noviembre con entrenamiento sprint y natación: 8,07 + 4,03 + 25,00 + 20,00 = 57,10 €.
- D2: junta solo con cuota base: 22,00 − 22,00 = 0 €, «no aplica». Junta con natación: 29,50 € sin bonificación.
- D3: 10 € con monedero de un recibo de 47 €: «pagado parcialmente», cargo de −10 € y saldo 0. Más de lo que hay en el monedero se rechaza. Borrar ese pago devuelve el saldo con un movimiento nuevo.
- D4: un recibo pagado no admite líneas ni regenerarse. Una subvención del 50 % de natación en octubre lo marca desfasado (−12,50 €); la corrección aparece en noviembre (34,50 €) y octubre deja de estar desfasado.
- D5: un servicio añadido con fecha pasada marca octubre y noviembre como desfasados sin cambiar su total; regenerar noviembre da 58 €.
- D6: por HTTP, el PDF propio en Mis cuotas da 200 (`application/pdf`); el de otro socio, 403; sin sesión, al login. Un deportista sin rol de gestor no abre Socios → Recibos (403).
- D7: la retribución de la junta se apunta una vez; la segunda ejecución no crea nada.
- D8: tras «Marcar como enviado», un alta nueva sale como «nuevo», una baja al momento en «Ya no están» y un cambio de sprint a olímpico como «antes Sprint».
- La tarea diaria genera el mes en curso (55 recibos) y la segunda ejecución no genera nada. Septiembre (antes del primer mes) y diciembre (futuro) no se pueden generar.
- C5 con recibos: un cambio al momento con el recibo pagado en parte se rechaza.
- Congelación inmediata: la cuota base del mes queda anulada (tachada) y la natación se cobra (25 €).
- Cambio de tipo programado a junta para diciembre: noviembre sigue normal (47 €) y no se marca desfasado; regenerarlo da lo mismo. Un cambio de tipo al momento no cambia el mes.
- Alta aprobada con el mes ya generado: se crea su recibo (42,00 €, con matrícula).
- Penalización: antes del día 20 se rechaza; en octubre se aplicó a 50 recibos y la segunda vez a ninguno. Pendientes de octubre se muestran como «impagado».
- Línea manual, anulación, subvención por importe y retribución desde la ficha (con coma decimal), y regenerar, todo por HTTP como gestor.
- Welcome pack: registrar con dos artículos, sin artículos (error) y borrar. Tareas pendientes: «Marcar hecho» vuelve a la lista. Entrenador: «Enviar por email» llega al entrenador y al club con el listado en HTML y lo marca como enviado.
- Con el aviso de recibo activado, el socio recibe la bienvenida y el email del recibo con el enlace a Mis cuotas.
- PDF revisado: banda con logo, datos del club y del socio, líneas, total, estado y pie.
- Identidad Sulayr (12 de noviembre de 2026, con copia de la base, restaurada después): el PDF lleva incrustadas Archivo Black Italic, Archivo Bold, Instrument Sans y JetBrains Mono y se revisó; los emails del recibo y del entrenador se revisaron pasándolos a PDF; las pantallas Recibos (listado y detalle), Tareas pendientes, Entrenador, Welcome pack, la ficha y Mis cuotas responden 200 sin avisos de PHP y cargan los estilos y las fuentes de marca.
- CSV: abre con columnas por servicio, bonificación, matrícula, corrección y manual, y los comentarios del mes.
- Todas las pantallas nuevas y la ficha responden 200 sin avisos de PHP, como administrador y como gestor. Ningún error del plugin en `debug.log`.

- Identidad en B y C (12 de noviembre de 2026, con copia de la base, restaurada después): la bienvenida se construyó en PHPMailer sin enviarse (SMTP apuntado a un puerto cerrado) y lleva el escudo incrustado con `Content-ID: <sulayr-escudo>`; bienvenida, rechazo, aviso al club, resultado de solicitud y confirmación de baja revisados pasándolos a PDF. Socios, la ficha, Solicitudes (listado y detalle), Nueva alta, el formulario público y Mis cuotas responden 200 sin avisos de PHP con la marca cargada.

No comprobado: el aspecto en el navegador (Mis cuotas en el móvil, las pantallas de wp-admin y el formulario público con la marca), los emails en un cliente de correo real (Gmail, móvil), el botón «Copiar texto» (usa el portapapeles del navegador), el CSV abierto en Excel, los emails reales y PHP 7.4. Pendiente en [pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md).

### 20.6. Despliegue en PROD

**Desplegado el 12 de noviembre de 2026** junto con B, C y D, siguiendo [despliegue-prod.md](altas-y-ciclo-de-vida-socio/despliegue-prod.md) (pasos 1 a 8 hechos; primer mes con recibos: noviembre de 2026). Lo que sigue queda como referencia.

Para subir B, C y D juntas, que es lo previsto, sigue [despliegue-prod.md](altas-y-ciclo-de-vida-socio/despliegue-prod.md), que tiene el cambio neto de archivos. Lo que sigue es para subir solo la parte D, con B y C ya en PROD (18.5 y 19.5). Con FileZilla, en `wp-content/plugins/club-triatlon-sulayr/`:

1. Copia de seguridad, como en 16.4.
2. Subir las librerías nuevas: `vendor/dompdf/`, `vendor/masterminds/` y `vendor/sabberworm/` (carpetas enteras), y las fuentes del PDF: `assets/pdf-fonts/` (carpeta entera).
3. Subir la carpeta `vendor/composer/` entera (sobrescribe los archivos de carga y añade `autoload_files.php`, que necesita las librerías del paso 2). Después, `composer.json` y `composer.lock`.
4. Subir los archivos nuevos:
   - `src/Modules/Members/Receipts/` (carpeta entera: `BoardPayments.php`, `ReceiptCalculator.php`, `ReceiptExport.php`, `ReceiptPdf.php`, `Receipts.php`, `WalletLedger.php`)
   - `src/Modules/Members/Admin/BrandStyles.php`, `Admin/ReceiptsPage.php`, `Admin/ListsPage.php`
   - `src/Modules/Members/CoachList.php`, `MemberTypes.php`, `Subsidies.php`, `WelcomePack.php`
5. Sobrescribir:
   - `src/App/App.php`
   - `src/Modules/Members/Admin/MembersMenu.php`, `Admin/RequestsPage.php`, `Admin/MemberActions.php`
   - `src/Modules/Members/Database/MembersSchema.php`
   - `src/Modules/Members/Join/JoinApproval.php`, `Join/MemberMailer.php`
   - `src/Modules/Members/Lifecycle/FeesAccount.php`, `Lifecycle/MemberChanges.php`, `Lifecycle/MembersDailyTask.php`
   - `src/Modules/Members/MemberLog.php`, `MemberSettings.php`, `MemberTasks.php`
   - `public/css/styles.css`
6. No hay nada que borrar.
7. Entrar en wp-admin del club: la primera carga sube el esquema a la versión 4 y crea el periodo de tipo de cada socio. Comprobar que salen **Socios → Recibos**, **Tareas pendientes**, **Entrenador** y **Welcome pack**.
8. En **Socios → Ajustes → Recibos**: medios de pago, pie del recibo y textos de las líneas. Revisar CIF, dirección y logo en «Datos del club», y los emails del entrenador. **Dejar «Primer mes con recibos» vacío** hasta decidir desde qué mes se deja el Excel: mientras esté vacío no se genera nada ni se apunta la retribución de la junta.
9. En la ficha de cada miembro de la junta, poner su retribución mensual.
10. Elegir el primer mes con recibos. Diego Lardón figura activo del 1 al 10 de noviembre de 2026 por la migración (20.7): si se empieza en noviembre, anular su recibo con motivo. Si se empieza en diciembre, no hace falta.
11. Generar el mes desde **Socios → Recibos** (o esperar al día configurado), revisar varios recibos y su PDF, y exportar el CSV.
12. Actualizar el estado de esta spec y de `docs/FASES.md`.

Si PROD no tuviera la extensión GD de PHP, el PDF sale sin logo; si faltaran DOM o mbstring, dompdf no funciona (Herramientas → Salud del sitio las lista).

### 20.7. Abierto

- **Diego Lardón en noviembre de 2026.** La migración dejó su periodo activo hasta el 10 de noviembre y congelado desde el 11 (16.2), así que el sistema le genera recibo de noviembre. Ver el paso 10 de 20.6.
- **Recibo de un socio que deja de corresponder** (p. ej. un alta anulada con fecha pasada): queda desfasado; se regenera sin líneas automáticas o se anula a mano.
- **Total negativo** (correcciones a favor mayores que el mes): el recibo queda «no aplica» con total negativo; el gestor lo compensa a mano (p. ej. en el monedero).
- **Marca pendiente**: las pantallas de WordPress y ACF del menú Socios (Ajustes, catálogo de servicios, monedero) y el recuadro «Socio» de Usuarios → editar siguen con el aspecto de WordPress.
- **Fuentes en los emails**: Gmail y Outlook no cargan Archivo, Instrument Sans ni JetBrains Mono; ahí salen Arial Black, Arial y Consolas (el respaldo del manual).
- **Precios cambiados en el catálogo**: comprueban todos los recibos guardados; con muchos años de recibos podría tardar al guardar un servicio.

### 20.8. Pestaña «Mis recibos» (12 de noviembre de 2026)

**Estado:** en `main` y subida a PROD el 12 de noviembre de 2026, con el texto del email del recibo mensual cambiado en Socios → Ajustes. Comprobada en local y en PROD, en ordenador y móvil.

Pedido por el club: los recibos estaban dentro de «Mis cuotas», mezclados con la situación, los servicios y los formularios, y no se encontraban. Ahora tienen pestaña propia.

| Qué | Dónde | Notas |
|---|---|---|
| Mi cuenta → Mis recibos | `Receipts\ReceiptsAccount` | Endpoint `mis-recibos`, en el menú justo detrás de «Mis cuotas», solo para deportistas. Todos los recibos del socio, del más reciente al más antiguo y en cualquier estado (también «No aplica» a 0 € y «Anulado»): líneas, pagos, pendiente y «Ver recibo». El PDF se abre con `?recibo=ID` en esta pestaña y solo si el recibo es del socio (D6). Pide regenerar los enlaces la primera vez (`sulayr_receipts_endpoint_version`). |
| Mis cuotas | `Lifecycle\FeesAccount` | El bloque «Tus recibos» pasa a ser un resumen: «Tienes X € pendientes de pago» o «Estás al día con tus recibos», con el botón «Ver mis recibos». Los enlaces antiguos `mis-cuotas/?recibo=ID` redirigen a `mis-recibos/?recibo=ID`. `FeesAccount::is_athlete()` pasa a ser pública. |
| Email del recibo mensual | `Receipts::maybe_email()`, `MemberSettings` | Marcador nuevo `{enlace_mis_recibos}` (botón «Ver mis recibos»). `{enlace_mis_cuotas}` sigue funcionando. El texto por defecto ya usa el nuevo, pero el texto guardado en Socios → Ajustes manda: hay que cambiarlo a mano (ver despliegue). |

Comprobado en local con el socio 6 (junta, recibo R-2026-0005 de noviembre a 0 €, «No aplica»): sale en «Mis recibos» con sus líneas; «Mis cuotas» dice «Estás al día» con el enlace. Por HTTP: la pestaña da 200; el PDF propio, 200 (`application/pdf`); el de otro socio, 403; sin sesión, al login; `mis-cuotas/?recibo=5` redirige a `mis-recibos/?recibo=5`.

Comprobado después por el club (12 de noviembre de 2026): el aspecto en ordenador y móvil, en local y en PROD.

### 20.9. «Sulayr Info» por tarifa: mes siguiente (25 de noviembre de 2026)

**Estado:** en `staging` y `main` (`b4002b3a2`), desplegada en staging y PROD el 25 de noviembre de 2026. Comprobada en local y probada en PROD por el club ese mismo día.

Pedido por el club: el listado por tarifa solo mostraba los servicios de hoy, y los cambios aprobados para el mes que viene no salen en el historial hasta que la tarea diaria los aplica el día 1. No había forma de ver de una vez cómo queda el mes siguiente.

| Qué | Dónde | Notas |
|---|---|---|
| Selector «Mes actual / Mes siguiente» | `SulayrSettingsPage::render_athletes_by_plan()`, `templates/admin/athletes-by-plan-tabs.php` | `?action=by_plan&mes=siguiente`. Solo lectura: no aplica nada. |
| Previsión | `MemberSummary::projected()` | Historial el día 1 del mes siguiente más los cambios aprobados sin aplicar con fecha efectiva hasta ese día, en orden: servicios, tipo, baja y congelación (si vuelve después de ese día). Una congelación cuyo fin previsto ya pasó cuenta como activo, como hará la tarea diaria. La natación sale de los servicios (`grants_swimming`). |
| Marca de cambios | `templates/admin/athletes-group.php`, `admin/css/styles.css` | Deportista con algún cambio: fondo, etiqueta «Cambio», la descripción (`MemberChanges::describe()`) y «antes: …» si cambian los servicios. Arriba, cuántos tienen cambios. |
| Salen del listado | `UserService::get_athletes_leaving()` | Activos hoy que el mes siguiente están de baja o congelados por un cambio programado, con el motivo. |

Comprobado en local con tres cambios programados para el 1 de diciembre de 2026 dentro de una transacción deshecha al final (servicios, congelación y baja): el listado pasa de 47 a 45, el cambio de servicios sale marcado en su grupo nuevo con «antes: …» y los otros dos en «Salen del listado». El mes actual no cambia.


### 20.10. Listados de socios y recibos ordenables (1 de diciembre de 2026)

**Estado:** en `staging` y `main` (`5cb917667`), desplegada en staging y PROD el 1 de diciembre de 2026. Comprobada en local con WP-CLI ese día; falta la prueba manual en el navegador ([pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md)).

Pedido por el club: ordenar por cualquier columna, en los dos sentidos, el listado de socios (Socios) y el de recibos del mes (Socios → Recibos). No cambia requisitos: solo cómo se ven los listados.

| Qué | Dónde | Notas |
|---|---|---|
| Cabeceras ordenables | `Admin\SortableTable` | El clic en la cabecera ordena la columna en sentido ascendente; otro clic invierte el orden. El orden va en la URL (`orden`, `dir`) y se aplica en PHP, porque los listados no tienen paginación. Valores no válidos: orden por defecto. Con valores iguales: nombre y después nº. |
| Listado de socios | `Admin\MembersMenu::render_list()` | Nº, nombre, email, tipo, estado y servicios vigentes. Por defecto, nº ascendente, como antes. El filtro de estado conserva el orden. |
| Recibos del mes | `Admin\ReceiptsPage::render_month()` | Recibo, nº, socio, total, pagado, pendiente y estado. «Ver recibo» no se ordena. Por defecto, número de recibo ascendente, como antes. El selector de mes conserva el orden. |
| Estilos | `Admin\BrandStyles` | Enlaces de la cabecera en Nieve, columna activa y flecha en Cielo. |

- **Estado, en orden lógico y no alfabético.** Socios: activo, congelado, pendiente, baja (el orden del filtro). Recibos: impagado, pendiente, pagado parcialmente, pagado, no aplica, anulado. Se ordena por el estado que se ve (`Receipts::display_status()`), así que «Impagado» depende de la fecha límite.
- **Vacíos al final** en los dos sentidos: socios sin nº y socios sin servicios vigentes.
- **Textos sin tildes ni mayúsculas** y en orden natural: «Álvaro» va con la A y R-2026-0002 va antes que R-2026-0010. También corrige el desempate por nombre del orden por defecto, que antes ponía las tildes al final.
- **No cambian:** la exportación a CSV (8.7) sigue por número de recibo, y «← Volver a socios» y «← Recibos de …» vuelven al orden por defecto.

Comprobado en local con WP-CLI, como administrador: 82 socios (todos los estados) y 48 recibos de noviembre de 2026 ordenados por cada columna en los dos sentidos, nombres con tilde en su sitio, «Impagado» primero y parámetros no válidos con el orden por defecto, sin avisos de PHP.


## 21. Servicios que solo asigna un gestor: Competición (2 de diciembre de 2026)

**Estado:** cerrada. Definida el 2 de diciembre de 2026 e implementada ese día (21.5). Comprobada en local con WP-CLI y en el navegador ([pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md), sección 11). En `main` y `staging` (`1690ae576`) y desplegada en staging y PROD el 2 de diciembre de 2026, donde también se probó. Prioridad 5 de [PRIORIDADES.md](../PRIORIDADES.md).

Cada temporada, la junta y el comité deportivo eligen a los deportistas de la sección de competición. La elección se hace fuera de la web. Hoy no hay forma de reflejarla en la web ni de cobrarla en los recibos.

Competición será un servicio más del catálogo (4.3), creado desde wp-admin como los demás. Tiene dos diferencias: solo lo asigna un gestor de socios, y su precio solo lo ven el deportista que lo tiene y los gestores. El código nuevo es genérico, una casilla del servicio y no un caso especial de Competición, para poder usarlo con otros servicios por invitación.

### 21.1. Decisiones cerradas con el club (2 de diciembre de 2026)

**Configuración del servicio (sin código)**

| # | Decisión |
|---|---|
| S1 | Precio mensual único para todos los tipos de socio: una sola fila `general` en los precios. La junta paga el precio general, como los demás. Las subidas se hacen con una fila nueva con su fecha «desde» (D13); los meses anteriores no cambian. |
| S2 | Se cobra el mes completo, sin prorrateo: casilla «Se prorratea» desmarcada. Como los cambios del gestor empiezan el día 1 (D25), solo importa en un alta «al momento». |
| S3 | Exige la cuota base. Ya es obligatoria para todos: el servicio «Es la cuota base» no se puede desmarcar. |
| S4 | Incompatible con Entrenamientos («Incompatible con»). El bloqueo actual basta: el gestor desmarca Entrenamientos y marca Competición en el mismo cambio (y al revés al quitarlo, si el deportista vuelve a Entrenamientos). Entrenamientos se cierra el día anterior y Competición empieza ese día (6.1). |
| S5 | No da acceso a reservas de natación ni sale en el listado del entrenador (D54). Los deportistas de competición tienen su propio listado (S13), aparte de los de Entrenamientos. |
| S6 | No se marca «Se anula al congelar en el mes en curso». Si un gestor congela al deportista, el mes en curso se cobra entero y desde el mes siguiente no hay recibo (D29, D30). D23 no cambia. |
| S7 | No caduca al acabar la temporada. Lo quita un gestor a mano (con el recordatorio de S14). |
| S8 | Se puede asignar a cualquier tipo de socio. Hoy los tipos son Normal y Junta directiva, y todos son deportistas. Si algún día hay un tipo que no compite, se restringe entonces. |

**Código nuevo**

| # | Decisión |
|---|---|
| S9 | Casilla nueva del servicio: «Solo lo asigna un gestor». Con ella marcada: (1) no sale en el formulario público, aunque «Aparece en el formulario público» esté marcado; (2) en Mis cuotas, quien no lo tiene no lo ve; (3) quien lo tiene lo ve marcado y bloqueado, sin poder quitarlo; (4) el servidor lo vuelve a añadir si la solicitud llega sin él y la rechaza si llega con él sin tenerlo. El gestor lo ve y lo asigna como cualquier otro servicio. |
| S10 | Nota de incompatibilidad genérica: un servicio deshabilitado por incompatible muestra «No se puede combinar con «X»», con los nombres sacados de «Incompatible con». Vale para cualquier pareja, en Mis cuotas y en los formularios de alta. |
| S11 | Tres emails nuevos, editables en Socios → Ajustes → Emails: `service_assigned`, `service_removed` y `service_change_cancelled`. Se envían cuando un gestor programa (o anula) un cambio que añade o quita un servicio «solo gestor», al programarlo y no al aplicarlo. Llevan el nombre del servicio, el precio mensual en la fecha de inicio y la fecha. Van al socio y a su tutor si es menor (`MemberChanges::recipients()`), con copia al email del club. Nunca se envían en un alta (ya va `welcome`, con el texto de bienvenida del servicio) ni en una baja del club (ya va `leave`). |
| S12 | Bloqueos: no se puede asignar ni quitar un servicio «solo gestor» mientras el socio tenga una solicitud pendiente; primero se resuelve la solicitud. Además, al aprobar cualquier solicitud se vuelven a comprobar las incompatibilidades con los servicios que tenga el socio en la fecha efectiva (hoy solo se comprueban al pedirla). |
| S13 | Pantalla nueva «Por servicio» en el menú Socios (junto a «Entrenador»), para el gestor de socios (`sulayr_manage_members`): selector de servicio, mes actual o mes siguiente (con la previsión de `MemberSummary::projected()`, como en 20.9), nombre, nº y email, botón para copiar y exportación a CSV. El gestor se la pasa al comité deportivo; no hay rol de comité. |
| S14 | Recordatorio de fin de temporada: ajuste «Fin de temporada» (día y mes, se repite cada año) en Socios → Ajustes. Desde 15 días antes y hasta 30 días después, las pantallas de Socios muestran a los gestores un aviso con quién sigue teniendo un servicio «solo gestor» y un enlace a «Por servicio». Se puede descartar para esa temporada y desaparece solo cuando ya no queda nadie. No manda email ni quita nada. |
| S15 | El gestor también puede asignar un servicio «solo gestor» en el alta o el reingreso (formulario del gestor y aprobación de solicitudes), con las mismas reglas. |

**Ya funciona sin cambios:** precios con fecha «desde», cálculo del recibo, cambio de servicios por el gestor (día 1 de un mes futuro o «al momento» con el recibo sin pagar, 6.1 y 6.3; sin fechas pasadas), cobro del mes completo, congelación solo por el gestor (Mis cuotas solo deja pedir cambios de servicios y la baja), y el precio privado. El precio no llega a otros socios: no hay endpoints REST ni tablas de precios públicas; Mis cuotas, Mis recibos, el PDF y el perfil solo los ve el propio socio; los emails de cobro van al socio y a su tutor; el email del entrenador solo lista servicios con «listado del entrenador».

### 21.2. Funcionamiento

1. **Precio.** Un gestor crea Competición en Socios → Servicios con su precio general y las casillas de S1 a S6 y S9.
2. **Selección.** La junta y el comité deportivo eligen a los deportistas fuera de la web.
3. **Alta.** En la ficha de cada elegido, «Cambiar servicios o tipo de socio»: desmarca Entrenamientos si lo tiene, marca Competición y elige «Desde el 1 de <mes>» (o «al momento»). Al guardar, el deportista recibe `service_assigned`.
4. **Cobro.** Desde ese mes, el recibo incluye la línea de Competición.
5. **Baja.** Un gestor la desmarca en un cambio (y marca Entrenamientos si vuelve a ellos). El deportista recibe `service_removed`. El último mes cobrado es el anterior a la fecha del cambio. Si es el deportista quien quiere salir, se lo pide al gestor fuera de la web.
6. **Fin de temporada.** El aviso de S14 recuerda a los gestores quién sigue en la sección.

| Quién | Ve el servicio | Ve el precio | Puede asignarlo o quitarlo |
|---|---|---|---|
| Deportista sin Competición | No | No | No |
| Deportista con Competición | Sí, en Mis cuotas y Mis recibos, marcado y bloqueado al pedir un cambio | Sí, solo el suyo | No |
| Formulario público de alta | No | No | — |
| Gestor de socios | Sí | Sí | Sí |

### 21.3. Dónde tocar

Referencias del 2 de diciembre de 2026; rutas bajo `src/Modules/Members/`.

| Qué | Dónde | Notas |
|---|---|---|
| Casilla «Solo lo asigna un gestor» | `Catalog/ServiceFields.php` (junto a `public`, 164-170), `Catalog/ServiceCatalog.php`, `Catalog/Service.php`, columna de `Catalog/ServicePostType.php` | Campo ACF booleano; `Service` expone la propiedad. |
| Formulario público | `Join/JoinForm.php:42-46` | Filtrar también los «solo gestor». |
| Mis cuotas | `Lifecycle/FeesAccount.php` (`selectable_services` 356-363, petición 172-180, `render_services`) | Ocultar si no lo tiene; marcado y bloqueado si lo tiene; regla 4 de S9 en el servidor. |
| Nota de incompatibilidad | `Join/JoinForm.php` (`render_services` 371-410), `public/js/join-form.js:44-60` | Texto desde `data-incompatible`. |
| Emails | `Join/MemberMailer.php`, `MemberSettings.php` (plantillas por defecto 86-120 y pantalla de Emails), `Lifecycle/MemberChanges.php` (`schedule()` 144-163, anular 275-285) | Detectar si el cambio añade o quita un servicio «solo gestor». |
| Bloqueos de S12 | `Admin/MemberActions.php:217-262`, `Lifecycle/MemberChanges.php` (`approve()` 175-204) | Revalidar con `JoinForm::parse_services()`. |
| Pestaña «Por servicio» | `Admin/ListsPage.php`, `MemberSummary::projected()`, `Receipts/ReceiptExport.php` como modelo del CSV | Agrupa por servicio, no por los grupos fijos de «Sulayr Info → por tarifa». |
| Recordatorio | `MemberSettings.php` (ajuste), `Admin/MembersMenu.php` (aviso) | Descarte por temporada guardado por usuario o en una opción. |

### 21.4. Criterios de aceptación

- S-a. Con la casilla marcada, el servicio no sale en el formulario público ni en Mis cuotas de quien no lo tiene, aunque «Aparece en el formulario público» esté marcado.
- S-b. Quien lo tiene lo ve con su precio en Mis cuotas, marcado y bloqueado en el formulario de cambio; una petición manipulada sin él lo conserva y una con él sin tenerlo se rechaza.
- S-c. Entrenamientos sale deshabilitado con «No se puede combinar con «Competición»» para quien tiene Competición.
- S-d. El gestor intercambia Entrenamientos y Competición en un cambio; el recibo del mes efectivo tiene Competición a mes completo y no Entrenamientos.
- S-e. Asignar, quitar y anular el cambio programado envía `service_assigned`, `service_removed` y `service_change_cancelled` con servicio, precio y fecha, al socio, al tutor si es menor y al club. Un alta con Competición solo envía `welcome`; una baja del club solo `leave`.
- S-f. Con una solicitud pendiente no se puede asignar ni quitar Competición; al aprobar una solicitud incompatible con los servicios vigentes, se rechaza la aprobación con el error de incompatibilidad.
- S-g. Socios → «Por servicio» lista a los deportistas de Competición del mes actual y del siguiente, copia el texto y exporta el CSV.
- S-h. 15 días antes del fin de temporada sale el aviso con quién tiene Competición; se descarta para la temporada y desaparece si nadie lo tiene.
- S-i. Una congelación inmediata deja Competición cobrada en el mes en curso y sin recibo desde el mes siguiente.

### 21.5. Implementación (2 de diciembre de 2026)

**Estado:** en `main` y `staging` (`1690ae576`). Comprobada en local con WP-CLI ese día y a mano en el navegador ([pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md), sección 11). Desplegada y probada en staging y PROD el 2 de diciembre de 2026.

| Qué | Dónde | Notas |
|---|---|---|
| Casilla «Solo lo asigna un gestor» | `Catalog\ServiceFields`, `Catalog\Service::$manager_only`, `Catalog\ServiceCatalog::get()`, columna «Solo gestor» en `Catalog\ServicePostType` | Meta `sulayr_service_manager_only` (`CustomFields::SERVICE_MANAGER_ONLY`). Con ella, `Service::$public` es siempre falso: no hace falta tocar el formulario público ni el filtro de Mis cuotas. |
| Servicio marcado y bloqueado | `Join\JoinForm::render_services()` (parámetro `$locked`) | Como la cuota base: casilla desactivada con un campo oculto, nota «(lo asigna el club)» y su opción fija. |
| Nota de incompatibilidad | `JoinForm::render_services()`, `public/js/join-form.js` | Un `div.sulayr-join-blocked-note` por servicio con incompatibles, oculto; el JavaScript lo muestra cuando el servicio está bloqueado. Sale también en el alta y en la ficha del gestor. |
| Reglas de Mis cuotas (S9.4) | `Lifecycle\FeesAccount::keep_manager_only()` | Antes de `parse_services()`: rechaza «Ese servicio solo lo asigna el club.» si pide uno que no tiene y añade los que tiene, con su opción. |
| Solicitud del socio al aplicarse | `Lifecycle\MemberChanges::apply_services()` | Con origen «solicitud» no abre ni cierra servicios «solo gestor»: se quedan como estén ese día. Así una solicitud nunca deshace lo que decidió el gestor. |
| Emails (S11) | `MemberChanges::schedule()`, `annul()`, `notify_manager_only()`; plantillas en `MemberSettings` | Al programar un cambio de servicios, compara con los servicios que tendrá el socio justo antes de la fecha (el último cambio programado hasta ese día o los abiertos) y guarda en el cambio `manager_only` = altas y bajas «solo gestor». Un email por servicio al socio y su tutor y otro igual al email del club. Marcadores: `{nombre}`, `{nombre_completo}`, `{servicio}`, `{precio}` (del tipo de socio de ese mes), `{fecha_efectiva}` y `{cambio}`. |
| Bloqueos (S12) | `MemberChanges::schedule()`, `approve()`, `check_services()` | Error `sulayr_change_pending` si el cambio toca un servicio «solo gestor» con una solicitud pendiente. Al aprobar un cambio de servicios se vuelve a pasar `JoinForm::parse_services()` con el catálogo de hoy. |
| «Por servicio» (S13) | `Admin\ListsPage::render_by_service()`, `handle_csv()`; `ServiceRoster::members()`, `text()`, `stream_csv()` | Socios activos y congelados del servicio, hoy o el día 1 del mes siguiente con `MemberSummary::projected()` (que ahora también devuelve `items`, los servicios con su opción). Columnas: nº, nombre, email, teléfono, opción y estado. CSV con `;` y BOM, como el de recibos. Por defecto sale el primer servicio «solo gestor». |
| Recordatorio (S14) | `MemberSettings` (ajuste `season_end`, en «Socios y plazos»), `ServiceRoster::season_end()`, `season_notice()`, `MembersMenu::render_season_notice()`, `handle_season_dismiss()` | `admin_notices` en las páginas `sulayr-socios*`. El descarte se guarda por gestor en la meta `sulayr_season_notice_dismissed` con la fecha de fin de esa temporada. |

Comprobado en local con WP-CLI el 2 de diciembre de 2026, con un servicio Competición creado dentro de una transacción deshecha al final y un socio activo con Entrenamientos: no sale en el formulario público aunque «Aparece en el formulario público» esté marcado; quien no lo tiene no lo ve ni puede pedirlo; el cambio del gestor de Entrenamientos a Competición manda los dos emails (socio y club) con el precio y anularlo manda el de anulación; con Competición sale marcada, bloqueada y con precio, y Entrenamientos con «No se puede combinar con «Competición»»; una petición sin ella la conserva y una con Entrenamientos da el error de incompatibilidad; con una solicitud pendiente el gestor no puede quitarla; una solicitud aplicada no toca Competición; aprobar una solicitud incompatible se rechaza; «Por servicio» lo lista en el mes actual y el siguiente; el aviso sale a 10 días del fin de temporada, se descarta y no sale a 40 días. Las pruebas unitarias del plugin pasan (118). Sin restos en la base de datos.

### 21.6. Grupo propio en «Sulayr Info» por tarifa (30 de diciembre de 2026)

**Estado:** definido con el club el 30 de diciembre de 2026. Implementado ese día en la rama `feature/public-comp-calendar`. En `main` (`391bed699`), staging y PROD desde ese día, comprobado en los dos.

En «Listar deportistas por tarifa», los deportistas de Competición salían dentro de «Básica»: el listado solo separaba a quien tiene un servicio del listado del entrenador, y Competición no lo es (S5).

| # | Decisión |
|---|---|
| S16 | Cada servicio «Solo lo asigna un gestor» tiene su propio grupo en el listado por tarifa, con el nombre del servicio y cuántos son. Va después de los grupos de Entrenamientos y antes de «Otros». Sin deportistas, no sale. No se trata Competición como caso especial. |
| S17 | Cada deportista sale una sola vez. Si tiene un servicio de estos, va a ese grupo y no a «Básica» ni a Entrenamientos. Si tiene varios, al primero en el orden del catálogo. El total no cambia. |
| S18 | Vale para «Mes actual» y «Mes siguiente» (20.9), con las mismas marcas de cambio. Como hasta ahora, solo salen los activos: los congelados no. |
| S19 | Dentro de cada grupo, por nombre y sin contar las tildes (convención de `AGENTS.md`). Hasta este cambio, `group_athletes_by_plan()` reordenaba con `strcmp()` y mandaba «Álvaro» al final. |

**Dónde tocar** (plugin del club): `UserService::get_athlete_formatted_data()`, para saber los servicios del resumen (`MemberSummary`, clave `items`); `SulayrSettingsPage::group_athletes_by_plan()`, con `HelperService::compare_names()`; y `templates/admin/athletes-by-plan.php`. No cambian «Listar nadadores», «Por estado», «Por servicio» (S13) ni el listado del entrenador (D54).

**Criterios de aceptación**

- S-j. Un deportista activo con Competición sale en el grupo «Competición», y no en «Básica». El total es el mismo que antes.
- S-k. Con un cambio programado de Entrenamientos a Competición para el día 1, «Mes actual» lo enseña en Entrenamientos y «Mes siguiente» en Competición, marcado como cambio.
- S-l. Un congelado con Competición no sale. Sin nadie en Competición, no sale el grupo.
- S-m. «Álvaro» va con la A en todos los grupos.

**Implementación**

- `UserService::get_athlete_formatted_data()` devuelve también `service_ids`, los servicios del resumen (hoy o la previsión).
- `SulayrSettingsPage::group_athletes_by_plan()` crea un grupo por cada servicio de `ServiceRoster::manager_only_services()`, en el orden del catálogo, y los devuelve en la clave `manager_only`. Ordena todos los grupos con `HelperService::compare_names()`.
- Como en «Por servicio», solo cuentan los servicios publicados: si se retira uno del catálogo, quien lo tenga vuelve a su grupo de antes.
- Comprobado con `tests/wp/check-plan-groups.php` (S-j a S-m, 20 comprobaciones), que pinta la página real de wp-admin con sus propios servicios y socios y lo borra todo.

El calendario del entrenador, pedido a la vez, está en [SPEC-CALENDARIO-COMPETICIONES.md](SPEC-CALENDARIO-COMPETICIONES.md), sección 19.

---

## 22. Gestión de socios, fase 1: encontrar, ver y corregir datos (4 de diciembre de 2026)

**Estado:** cerrada. Definida el 4 de diciembre de 2026, implementada y probada en local ese día en la rama `gestion-socios-fase1` (22.6), en `main` y desplegada en staging y PROD el 4 de diciembre de 2026 (solo archivos del plugin, sin cambios de esquema, ajustes ni `vendor/`). Comprobada en PROD ese día: el listado carga en 1,8 s. Prioridad 7 de [PRIORIDADES.md](../PRIORIDADES.md). Es la fase 1 de [AUDITORIA-MEJORAS-GESTION-SOCIOS.md](AUDITORIA-MEJORAS-GESTION-SOCIOS.md) (propuestas L1 a L4, F3, F6, F7 y S4). Las fases 2 a 4 de la auditoría no están definidas.

Hoy el listado de socios no tiene búsqueda, solo filtra por estado y no dice qué socios necesitan atención. El gestor de socios no puede corregir datos personales aunque D33 se lo encarga, porque no tiene `edit_users` y la ficha es de solo lectura. En Mi cuenta, el socio cambia su email sin confirmación y su nombre aunque D33 no lo deja, y esos cambios no llegan a la ficha local de reservas. Una solicitud del socio que se resuelve después de su fecha se retrasa un mes sin aviso.

Esta sección no cambia reglas de negocio (fechas, recibos, estados). Cambia pantallas y cumple D33.

### 22.1. Decisiones cerradas con el club (4 de diciembre de 2026)

**Criterio general**

| # | Decisión |
|---|---|
| G1 | Se diseña para PC y tiene que funcionar en el móvil. En el móvil vale el scroll horizontal en tablas: cada tabla va dentro de un contenedor con desplazamiento horizontal, sin romper el ancho de la página. Filtros y formularios se apilan en una columna. Nada depende de pasar el ratón por encima. |
| G2 | Búsqueda y filtros en el navegador, sobre la tabla ya cargada. Sin AJAX ni endpoints nuevos: con unos 90 socios es instantáneo. |

**Listado de socios**

| # | Decisión |
|---|---|
| G3 | Campo «Buscar» que filtra mientras se escribe por nombre, apellidos, email, nº de socio, DNI y teléfono, sin distinguir mayúsculas ni tildes. DNI y teléfono no se ven en la tabla; solo se buscan. |
| G4 | La búsqueda mira en **todos los estados**, aunque el filtro de estado esté en «Activos». Mientras haya texto, el filtro de estado no se aplica y se avisa: «Buscando en todos los estados». Cada fila muestra su estado. Los demás filtros sí se aplican. |
| G5 | Filtros combinables: estado (varios a la vez, por defecto Activos), tipo de socio, servicio (con su opción, por ejemplo «Entrenamiento genérico · Sprint»), situación (con deuda, con impagado, con solicitud pendiente, con cambio programado) y medio de cobro (Tarjeta, Otro). Los contadores de cada estado se recalculan con los demás filtros y la búsqueda. |
| G6 | Búsqueda, filtros y orden van en la URL, para volver al mismo listado y compartir el enlace. |
| G7 | La columna Estado es un distintivo de color. Columna nueva «Avisos» con, por este orden: solicitud pendiente (con el color de G15), cambio programado más próximo («Cambia el 1/1», «Baja el 1/1», «Congela el 1/2»), «Vuelve el 1/3» si está congelado, deuda, tarjeta (G9) y pasos sin hacer («2 pasos»). El email pasa debajo del nombre, en pequeño. |
| G8 | Deuda: suma de lo que falta por pagar de los recibos no anulados, con la misma regla que `Receipts::outstanding()`. Se distinguen dos casos con el estado que ya muestra Recibos (`Receipts::display_status()`): «Impagado 47,00 €» (rojo) si algún recibo ha pasado el día límite, y «Pendiente 22,00 €» (ámbar) si todos están en plazo. Si hay de los dos tipos, se muestra el total como impagado. |
| G9 | Aviso de tarjeta, solo si el socio paga con tarjeta (`ChargeMethod::is_tpv()`): «Sin tarjeta» si no tiene una activa, «Tarjeta caducada» o «Tarjeta caduca 03/27» si caduca en los próximos 60 días. Con el cobro con tarjeta en pausa (`CardPayments::is_paused()`) o sin credenciales, no se muestra. |
| G10 | Los datos del listado se cargan con pocas consultas en bloque (servicios vigentes, solicitudes y cambios, recibos con lo pagado, tarjetas y pasos), no una o varias consultas por socio. Las reglas de deuda y caducidad no se copian: se extraen de `Receipts` y `PaymentCards` a métodos que acepten los datos ya cargados, y las pantallas actuales usan esos mismos métodos. |
| G11 | Se mantienen el orden por columnas de 20.10 (enlaces que recargan, ahora con los filtros y la búsqueda), el aviso de conservación de datos (D36, ahora un filtro más) y el botón «Ejecutar ahora» de la tarea diaria. El aviso de solicitudes pendientes de encima de la tabla cuenta también los cambios y bajas, como el globo del menú. |

**Ficha del socio**

| # | Decisión |
|---|---|
| G12 | «Volver a socios» vuelve al listado con la misma búsqueda, filtros y orden. «‹ Anterior» y «Siguiente ›» recorren los socios del listado del que se viene, en su orden. Si se abre la ficha desde otro sitio (Solicitudes, Recibos, un enlace), esos botones no salen. |
| G13 | Un gestor de socios (`sulayr_manage_members`) edita desde la ficha, con el botón «Editar datos»: nombre, apellidos, email, DNI/NIE, fecha de nacimiento, sexo, teléfono, talla de camiseta, datos del tutor y medio de cobro. También en socios de baja. No se editan aquí: nº de socio, tipo, estado, fechas de alta y baja, servicios, consentimientos ni retribución de la junta (cada uno tiene ya su sitio y sus reglas). |
| G14 | Reglas al guardar: las mismas que el formulario de alta (`JoinForm::parse()` e `Identity`). Nombre, apellidos, email y sexo, obligatorios. El DNI puede quedar vacío solo si ya lo estaba; si se escribe, tiene que ser válido. El tutor es obligatorio si el socio es menor hoy. **El email y el DNI no se guardan si ya los usa otra cuenta de la red** (`email_exists()` y `DuplicateFinder::find()`, la misma búsqueda que el alta); el error dice qué cuenta es. Si hay un error, no se guarda nada y el formulario vuelve con lo escrito. |
| G15 | Cambio de email por el gestor: inmediato, con el aviso nativo de WordPress («tu email ha cambiado») a la dirección **antigua**. Si el email de facturación de WooCommerce era el antiguo, pasa al nuevo, como hace WooCommerce. |
| G16 | Medio de cobro: «Según el ajuste del club» (vacío), «Tarjeta» u «Otro». Si se elige «Tarjeta» y el socio no tiene tarjeta guardada, se guarda y se avisa: «Este socio no tiene tarjeta guardada: no se le podrá cobrar con tarjeta hasta que la guarde desde Mis recibos». |
| G17 | Todo cambio queda en el registro de cambios con la nota «Editado desde la ficha». Los campos que no se han tocado no se reescriben. |

**Mi cuenta del socio (D33)**

| # | Decisión |
|---|---|
| G18 | El socio cambia su email en Mi cuenta → Detalles de la cuenta, pero no cambia al momento: se envía un enlace de un solo uso a la dirección nueva, válido 24 horas, como en reservas. El email solo cambia al abrir el enlace, y entonces WordPress avisa a la dirección antigua. Mientras tanto, Detalles de la cuenta muestra «Pendiente de confirmar: nuevo@… · Cancelar». Una petición nueva sustituye a la anterior. Al confirmar se vuelve a comprobar que nadie de la red use ya ese email. El enlace funciona sin haber iniciado sesión. |
| G19 | En Detalles de la cuenta, el deportista ve su nombre y apellidos pero no puede cambiarlos (D33): campos de solo lectura con la nota «Para cambiar tu nombre, escribe al club», y el servidor ignora un cambio que llegue igualmente. El «nombre visible» sigue editable. Los usuarios que no son deportistas (clientes de la tienda) siguen con el comportamiento normal de WooCommerce. |
| G20 | Texto del email de confirmación editable en Socios → Ajustes → Emails, plantilla nueva `email_confirm`, con los marcadores `{nombre}`, `{email_nuevo}`, `{enlace}` (con `MemberMailer::button()`) y `{caduca}`. |

**Reservas**

| # | Decisión |
|---|---|
| G21 | Reservas tiene que reflejar cualquier cambio de nombre, apellidos, email, teléfono o DNI de un deportista, lo haga quien lo haga (gestor, socio, administrador) y desde donde lo haga (ficha, Mi cuenta, Perfil de deportista, `user-edit.php`). El plugin del club detecta esos cambios y llama una vez por socio, al final de la petición, a `Join\ReservationsSync::sync()`. No se toca el plugin de reservas. |

**Solicitudes**

| # | Decisión |
|---|---|
| G22 | Cada solicitud de cambio o baja pendiente muestra su fecha límite: «Decidir hasta el 30/11 para que se aplique el 1/12», que es el día anterior a su fecha calculada. En la bandeja (Solicitudes → Pendientes, columna nueva), en el aviso de la ficha y en el listado (G7). Desde 3 días antes de la fecha límite, en ámbar. Vencida, en rojo: «Vencida: si la apruebas hoy, se aplicará el 1/1 (el socio pidió el 1/12)». |
| G23 | Si se aprueba una solicitud vencida, el email de resultado al socio añade: «Se aplica desde el 1/1 en lugar del 1/12, porque la solicitud se ha resuelto después de esa fecha». Las reglas D25 y D26 y la fecha mínima de `MemberChanges::min_date_for()` no cambian. |
| G24 | Los gestores de socios, tienda o ranking (y los administradores) ven «Gestión del club» en el menú de Mi cuenta, antes de «Salir». Lleva a wp-admin: a Socios si gestiona socios; si no, a Ranking; si no, a Productos. El resto de usuarios no lo ve. Añadido el 4/12/2026 a petición del club. |

**Fuera de esta fase:** página de detalle de las solicitudes de cambio y comparativa de cuotas (fase 2), resumen de situación en la ficha (fase 2), ficha por secciones (fase 3), copiar emails y exportar el listado (fase 3), notas internas y registro de emails (fases 3 y 2). Nada de esto se adelanta aquí.

### 22.2. Funcionamiento

**Encontrar a un socio.** El gestor abre Socios. Escribe «garc» en Buscar y ve al momento a todos los socios con «garc» en el nombre, el email o el DNI, de cualquier estado. Pulsa uno, mira la ficha, pulsa «Siguiente ›» para el siguiente de la lista y, al final, «Volver a socios» le devuelve a la misma búsqueda.

**Repasar un grupo.** Marca «Natación» en Servicio y «Con impagado» en Situación: ve solo a los nadadores con recibos impagados, con el importe en Avisos. La URL guarda los filtros.

**Corregir un dato.** En la ficha, «Editar datos» abre el formulario con los datos actuales. El gestor cambia el sexo, que estaba mal desde el alta, y guarda. La ficha vuelve con «Datos guardados», el registro de cambios tiene la línea y el ranking del socio se recalcula. Si cambia el email, el socio recibe en la dirección antigua el aviso de WordPress y su ficha de reservas tiene ya el email nuevo.

**El socio cambia su email.** En Mi cuenta → Detalles de la cuenta escribe el nuevo y guarda. Ve «Te hemos enviado un enlace a nuevo@…; tu email no cambia hasta que lo abras (24 horas)». Abre el enlace desde el correo nuevo: el email cambia en la web del club y en reservas, y a la dirección antigua le llega el aviso de WordPress.

**Una solicitud que se queda sin mirar.** Un socio pide un cambio el 20 de noviembre. En la bandeja sale «Decidir hasta el 30/11». El 27 pasa a ámbar, en la bandeja y en su fila del listado. Si el gestor la aprueba el 2 de diciembre, la ve en rojo antes de aprobar, el cambio se programa para el 1 de enero y el socio lo sabe por el email.

### 22.3. Dónde tocar

Referencias del 4 de diciembre de 2026; rutas bajo `src/Modules/Members/` salvo que se diga otra cosa.

| Qué | Dónde | Notas |
|---|---|---|
| Datos del listado en bloque (G8 a G10) | Clase nueva de solo lectura (por ejemplo `Admin\MemberListData`) usada por `Admin\MembersMenu::render_list()` (347-516) | Consultas agrupadas a `sulayr_member_services`, `sulayr_member_requests`, `sulayr_receipts` con `SUM` de `sulayr_receipt_payments`, `sulayr_payment_cards` y `sulayr_member_tasks`. Metas con `get_users( [ 'fields' => 'all_with_meta' ] )`. |
| Reglas de deuda y caducidad reutilizables | `Receipts\Receipts::outstanding()` (239) y `display_status()` (283); `Payments\PaymentCards::is_expired()` (210) y `last_valid_day()` (192) | Extraer el cálculo a métodos que reciban total, pagado, estado y periodo (y la caducidad), sin consultas. Los métodos actuales pasan a usarlos. |
| Búsqueda, filtros y URL (G3 a G6, G11) | `MembersMenu::render_list()`; JavaScript nuevo en `admin/js/` encolado con `App::asset_version()`; `Admin\SortableTable` | Cada fila lleva sus datos en atributos `data-` (texto de búsqueda normalizado, estado, tipo, servicios, situación, medio de cobro). El servidor aplica los filtros de la URL al pintar (atributo `hidden`), para que no haya parpadeo y funcione sin JavaScript; el JavaScript los aplica al interactuar y actualiza la URL con `history.replaceState()` y los enlaces de orden. |
| Distintivos y avisos (G7) | `Admin\BrandStyles` | Reutilizar los colores de estado de recibos (`.sulayr-receipt-*`, 130). Contenedor con scroll horizontal para las tablas de Socios (G1). |
| Volver y anterior/siguiente (G12) | `MembersMenu::render_member()` (enlace «Volver», 548) | El listado guarda en `sessionStorage` la URL y los ID visibles en orden; la ficha lee eso para pintar los botones. Lectura y escritura dentro de `try/catch`: sin almacenamiento, no salen. |
| Editar datos (G13 a G17) | `MembersMenu::render_member()` (tabla de datos, 552-587); manejador nuevo por `admin-post.php` (como `Admin\MemberActions`) | Reutilizar la validación de `Join\JoinForm::parse()` (DNI 113, tutor 148-160, talla 133) e `Join\Identity`. Duplicados con `email_exists()` y `Join\DuplicateFinder::find()` excluyendo al propio socio. Errores con el patrón de estado guardado de `RequestsPage::save_state()`. Envolver en `MemberLog::with_note()`; `MemberLog` ya registra metas y email (`TRACKED_META`, `on_profile_update()` 280). Fechas con `MemberDates::iso_to_acf()`. Tutor en las metas `CustomFields::MEMBER_GUARDIAN . '_name'`, `_dni`, `_phone` y `_email`. Medio de cobro con `Payments\ChargeMethod::META`. |
| Email en Mi cuenta (G18, G20) | Clase nueva en `Lifecycle/` o `Join/`; hook `woocommerce_save_account_details_errors` (WooCommerce `WC_Form_Handler::save_account_details()`); plantilla en `MemberSettings` (86-130) y `Join\MemberMailer` | Al guardar, si un deportista cambia el email, se deja el antiguo en el objeto de usuario y se guarda la petición en metas (email nuevo, hash del token y caducidad). Confirmación en `init` del blog 1 con un parámetro propio, como `Swimmers\EmailChangeService` de reservas (modelo, no dependencia). |
| Nombre bloqueado en Mi cuenta (G19) | Mismo hook; plantilla de WooCommerce `myaccount/form-edit-account.php` mediante filtro o JavaScript de solo lectura | El servidor repone `first_name` y `last_name` del usuario antes de guardar. |
| Sincronización con reservas (G21) | Clase nueva (por ejemplo `ReservationsProfileSync`) junto a `ReservationsAccess`; `Join\ReservationsSync::sync()` | Escucha `profile_update` y `added_user_meta`/`updated_user_meta` de `first_name`, `last_name`, `sulayr_user_phone` y `sulayr_user_dni`; acumula ID de deportistas y sincroniza una vez por socio en `shutdown`. Es idempotente: reservas no escribe si la fila ya coincide. `UserService::update_user_profile()` no tiene llamadas y no hace falta tocarlo. |
| Fecha límite (G22, G23) | `Lifecycle\MemberChanges` (`min_date_for()` 574, `approve()` 190, `after_decision()` 590); `Admin\RequestsPage::render_pending_changes()` (151-172); `Admin\MemberActions::render()` (aviso de la solicitud pendiente) | Método nuevo con la fecha límite y su estado (en plazo, próxima, vencida) para usarlo en la bandeja, la ficha y el listado. En `after_decision()`, añadir la frase de G23 a `{detalle}` cuando la fecha aprobada sea posterior a la que se calculó al pedirla. |

### 22.4. Criterios de aceptación

- G-a. Escribir parte del nombre, apellidos, email, nº, DNI o teléfono filtra el listado al momento, sin recargar, sin distinguir mayúsculas ni tildes, e incluye a socios de baja aunque el filtro esté en Activos (con el aviso «Buscando en todos los estados»).
- G-b. Los filtros se combinan entre sí y con la búsqueda; los contadores cambian; la URL los guarda y al recargar la página sale igual. Ordenar una columna conserva filtros y búsqueda.
- G-c. Un socio con un recibo pasado el día límite sale con «Impagado <importe>» en rojo; uno con recibos en plazo, «Pendiente <importe>» en ámbar; el importe coincide con la suma de «Pendiente» de su bloque de recibos.
- G-d. Avisos de solicitud pendiente, cambio programado, vuelta de congelación, tarjeta (solo con cobro con tarjeta activo y medio «Tarjeta») y pasos sin hacer, con fechas correctas.
- G-e. El número de consultas del listado no crece con el número de socios (comprobado con `SAVEQUERIES` en local) y el tiempo en PROD no empeora respecto a los 1,9 s medidos el 4 de diciembre de 2026.
- G-f. «Volver a socios» devuelve al mismo listado; «Anterior» y «Siguiente» recorren el listado filtrado; desde Recibos no salen.
- G-g. El gestor cambia nombre, apellidos, DNI, nacimiento, sexo, teléfono, talla, tutor y medio de cobro; cada cambio sale en el registro con «Editado desde la ficha», y los campos sin tocar no.
- G-h. Un DNI con letra incorrecta, un DNI o un email que ya usa otra cuenta de la red, o un menor sin tutor, no guardan nada y muestran el error con lo escrito.
- G-i. El gestor cambia el email: entra con el nuevo, la dirección antigua recibe el aviso de WordPress y la ficha de reservas tiene el email nuevo.
- G-j. Cambiar el sexo desde la ficha recalcula el ranking del socio, igual que desde Ranking → Deportistas.
- G-k. «Tarjeta» sin tarjeta guardada se guarda con el aviso de G16.
- G-l. El socio pide un email nuevo en Detalles de la cuenta: el email no cambia; llega el enlace a la nueva dirección; al abrirlo cambia en el club y en reservas y la antigua recibe el aviso. Un enlace caducado, ya usado o de una petición sustituida no cambia nada. Si otra cuenta ha cogido ese email entretanto, no cambia y lo dice.
- G-m. El socio no puede cambiar su nombre ni apellidos en Detalles de la cuenta, ni con una petición manipulada. Un cliente de la tienda que no es deportista sí puede, como hasta ahora.
- G-n. Cambiar el teléfono en Perfil de deportista, o cualquier dato de G21 en `user-edit.php`, llega a la ficha local de reservas en la misma petición.
- G-o. Una solicitud pendiente muestra su fecha límite; a 3 días sale en ámbar y vencida en rojo, en la bandeja, la ficha y el listado. Aprobada vencida, se programa para el mes siguiente y el email al socio lo explica.
- G-p. En un móvil (360 px de ancho), el listado, los filtros y el formulario de datos se usan sin que la página se salga de la pantalla; las tablas se desplazan en horizontal dentro de su caja.

### 22.5. Pruebas

- Script con WordPress `tests/wp/check-gestion-socios.php`, como los existentes: crea y borra sus datos, intercepta los emails y llama a reservas solo si está activo. Cubre G-c, G-g a G-o.
- PHPUnit para las reglas extraídas de deuda y caducidad (G10), sin WordPress.
- Pruebas a mano en el navegador, en una sección nueva de [pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md): G-a, G-b, G-d, G-e, G-f, G-p.

### 22.6. Notas de implementación (4 de diciembre de 2026)

Rama `gestion-socios-fase1` (`9044fc1b3` y `c56c477e0`), en `main`. Sin cambios de esquema: no hay que tocar la versión de `MembersSchema`.

- **Reglas compartidas.** `Receipts\ReceiptRules` (deuda, día límite, estado mostrado) y `Payments\CardRules` (caducidad de la tarjeta) no usan WordPress; `Receipts` y `PaymentCards` les delegan, y el listado las usa con los datos ya cargados. PHPUnit en `tests/Unit/MemberListRulesTest.php`.
- **Listado (G3 a G11).** `Admin\MemberListData::rows()` carga todo en siete consultas, sin una por socio (30 consultas y 0,1 s en local con 82 socios). `MembersMenu::render_list()` pinta todas las filas y oculta con `hidden` las que no cumplen los filtros de la URL; `admin/js/members.js` filtra al escribir con la misma lógica que `MembersMenu::row_matches()`. Encima de la tabla, un contador «N socios de M». Parámetros: `q`, `estado` (lista separada por comas; `ninguno` = ninguno marcado), `tipo`, `servicio` (`ID` o `ID:opción`), `situacion`, `cobro`, `orden`, `dir`. Siguen valiendo `estado=todos` y `conservacion=1`. Atajo: «/» lleva a la búsqueda.
- **Ficha (G12).** Los datos van en una rejilla compacta con el estado y el tipo como etiquetas bajo el nombre; se añade el medio de cobro. «Anterior», «Siguiente» y «Volver» al mismo listado los pone `members.js` con `sessionStorage`, solo si se llega desde el listado (`nav=1`).
- **Editar datos (G13 a G17).** `Admin\MemberDataForm`: validación con las reglas del alta (`JoinForm::is_date()` y `is_valid_phone()` pasan a públicas), DNI y email únicos en la red, tutor obligatorio si es menor hoy. Si hay errores, vuelve a la ficha con lo escrito (transitorio de 5 minutos). El aviso «sin tarjeta» sale solo al cambiar a «Tarjeta». Con el email cambia también el de facturación de WooCommerce si era el mismo.
- **Reservas (G21).** `ReservationsProfileSync` junta los cambios de la petición y llama a `Join\ReservationsSync::sync()` una vez por deportista en `shutdown`. Reservas solo tiene ficha de los socios con natación.
- **Mi cuenta (G18 a G20).** `Lifecycle\AccountDetails` (solo en el front). Petición en la meta `sulayr_email_change` (email, HMAC del token y caducidad); el enlace lleva `sulayr_email_confirmar` y `u`, y vuelve a Detalles de la cuenta con `sulayr_email=ok|caducado|en_uso|cancelado`. Si el envío falla, no queda petición. Cuando solo se pide el cambio de email se quita el aviso «La información de cuenta se ha cambiado correctamente» de WooCommerce. Nombre y apellidos: solo lectura con JavaScript y repuestos en el servidor. Plantilla `email_confirm` en Socios → Ajustes → Emails.
- **Fecha límite (G22, G23).** `MemberChanges::deadline()` y `deadline_text()`; `MembersMenu::deadline_html()` la pinta en Solicitudes (columna «Decidir hasta»), en la ficha y en el listado. Al aprobar una vencida se guarda `requested_date` en los datos de la solicitud y el email de resultado lo explica.
- **Gestión del club (G24).** `Admin\ManagerAccess` añade el elemento `sulayr-gestion` al menú de Mi cuenta.
- **Móvil.** En pantallas de 782 px o menos, las tablas de las pantallas de Socios se desplazan en horizontal dentro de su caja.
- **Pruebas.** `tests/wp/check-gestion-socios.php`: todo correcto el 4 de diciembre de 2026; `check-pagos`, `check-cobro-mensual` y `check-ranking` siguen correctos. PHPUnit: 122 pruebas. Pruebas a mano en la sección 12 de [pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md), con los emails en MailHog.

---

## 23. Gestión de socios, fase 2: entender y decidir (4 de diciembre de 2026)

**Estado:** cerrada. Aprobada el 11 de diciembre de 2026, implementada y comprobada en local ese día en la rama `gestion-socios-fase2` (23.6), con WP-CLI, PHPUnit y en el navegador ([pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md), sección 13). En `main` (`b68c2e4a8`) y `staging` (`df466eba0`), y desplegada y probada en staging y PROD el 11 de diciembre de 2026 (solo archivos del plugin, sin cambios de esquema ni `vendor/`), con los textos nuevos de los emails pegados en Socios → Ajustes ([despliegue-prod.md](altas-y-ciclo-de-vida-socio/despliegue-prod.md)). Definida el 4 de diciembre de 2026 con las decisiones H1 a H24; el club respondió ese día a las que estaban abiertas (H6, H12, H13, H15 y H18). Rama `gestion-socios-fase2`, que sale de `main`. Prioridad 7 de [PRIORIDADES.md](../PRIORIDADES.md). Es la fase 2 de [AUDITORIA-MEJORAS-GESTION-SOCIOS.md](AUDITORIA-MEJORAS-GESTION-SOCIOS.md) (propuestas T1, S3, F1, S1, S2, S5, O5, O1 y C1).

Tras la fase 1, el gestor encuentra a los socios y ve en el listado quién necesita atención. Pero sigue sin poder contestar rápido tres preguntas:

- **¿Cómo está este socio?** La ficha no tiene resumen. Cuota mensual, deuda, tarjeta y saldo del monedero no salen o están lejos.
- **¿Qué pide esta solicitud y qué supone?** La bandeja enseña «Servicios: Cuota base, Natación», que es la lista completa deseada y no lo que cambia. No hay cuota nueva ni consecuencias. Para resolver hay que ir a la ficha.
- **¿Quién nos debe dinero?** Solo existe la vista de recibos de un mes. «Moroso» (D28) no tiene pantalla.

Tampoco se sabe qué emails se han enviado a un socio. Con el cobro con tarjeta reactivado, «¿le llegó el aviso de cargo?» será una pregunta habitual.

Esta sección no cambia reglas de negocio: fechas, precios, recibos y estados se calculan igual. Añade pantallas y un cálculo de cuota que comparte código con el recibo. La excepción es H13, que modifica D27: el sistema comprueba el recibo del mes en lugar de pedir al gestor que confirme que no está pagado.

### 23.1. Decisiones (4 de diciembre de 2026)

**Criterio general**

| # | Decisión |
|---|---|
| H1 | Mismo criterio que G1: se diseña para PC y funciona en el móvil, con las tablas dentro de una caja con scroll horizontal. Las tarjetas del resumen (H9) se apilan en una columna. |
| H2 | **Un solo cálculo de cuota.** La parte de `ReceiptCalculator::lines()` que no consulta la base de datos (precio por tipo y fecha, bonificación D48, prorrateo, servicios anulados al congelar, subvenciones) pasa a una clase pura, sin WordPress (`Receipts\FeeCalculator`). Recibe las filas de servicio (servicio, opción, inicio, fin), el tipo de socio, el mes, los datos del catálogo y las subvenciones, y devuelve las líneas. `ReceiptCalculator` carga los datos y la llama. La comparativa (H4), el resumen (H9) y la vista previa (H23) usan la misma clase. Se prueba con PHPUnit. Los recibos no cambian: regenerar en local los recibos ya generados da la misma firma (`ReceiptCalculator::signature()`). |
| H3 | **Base técnica (T1).** Un helper único para los formularios y botones de acción de Socios (nonce, `action`, campos ocultos, confirmación) y los estilos en línea de `MemberActions` y `RequestsPage` a `BrandStyles`. El resumen (H9) y la comparativa (H4) son clases de presentación reutilizables. El gestor no ve ningún cambio por esto. |

**Comparativa de un cambio (S3)**

| # | Decisión |
|---|---|
| H4 | Tabla «Ahora» / «Desde el 1/1/2027» / diferencia, con una fila por servicio que el socio tenga o pida (con su opción) y la marca «Añade», «Quita», «Cambia de opción» o «=». Debajo, las subvenciones como filas en negativo y el **total mensual** de las dos columnas, con la diferencia («+14,00 €»). El precio de cada fila es lo que paga por ese servicio: si hay bonificación del tipo de socio (D48), sale el precio con la bonificación ya restada y la nota «Bonificación Junta: −11,00 €». |
| H5 | «Ahora» es el mes en curso: servicios vigentes hoy, tipo de hoy y precios de este mes. «Después» es el mes de la fecha efectiva: la situación prevista ese día (`MemberSummary::projected()`, con los cambios ya programados antes) más el cambio, con el tipo de socio y los precios de ese mes. Así una subida de precio ya programada sale bien. Los dos totales son de mes completo, sin matrícula, penalizaciones ni correcciones. |
| H6 | **Subvenciones (decidido por el club).** En «Después» se aplican las subvenciones vigentes en el mes efectivo, no las de hoy. Si una subvención empieza o termina entre hoy y la fecha efectiva, debajo se dice: «La subvención «<motivo>» termina el 31/12/2026». |
| H7 | **Consecuencias**, calculadas desde el catálogo y los ajustes, nunca escritas a mano: «Gana acceso a reservas de natación» o «Pierde…» (`grants_swimming`); «Entra en el listado del entrenador» o «Sale…» (`coach_list`); «Se crearán estos pasos: …» (`steps_change` o `steps_leave`); «Se enviará al socio el email «<asunto>»». Sobre el recibo: si es al momento, «El recibo de diciembre se regenerará: pasa de 33,00 € a 40,50 €» (calculado con H2 sobre las filas que quedarían); si es programado y ya hay recibos generados desde esa fecha, «Los recibos ya generados desde enero quedarán desfasados». En una baja: «Ahora 33,00 € · Desde el 1/1: sin recibo», «Pierde el acceso a reservas» si lo tiene y «Se borrará la tarjeta guardada» si tiene una. Si se rechaza: «El socio sigue igual y recibe el email con el motivo». |
| H8 | **Resumen en una línea**, para la bandeja (H10) y los emails (H17): «Añade Natación · quita Entrenamiento genérico (Sprint) · +14,00 €/mes». Un cambio de opción: «Entrenamiento genérico: Sprint → Olímpico». Un cambio de tipo: «Tipo: Normal → Junta directiva». |

**Resumen de situación en la ficha (F1)**

| # | Decisión |
|---|---|
| H9 | Debajo del nombre, una franja de cuatro tarjetas, de solo lectura, cada una con enlace a su sección: **Estado** (distintivo, desde cuándo y lo próximo: «Congelado · vuelve el 1/2/2027», «Baja programada el 1/1/2027»); **Cuota** (tipo, servicios vigentes y total mensual de hoy con H2; si hay un cambio programado, «Desde el 1/1: 47,00 €»); **Pagos** (deuda total con la regla y los colores de G8 y nº de recibos pendientes, estado del recibo del mes, medio de cobro, tarjeta guardada con los últimos 4 dígitos y la caducidad y el aviso de G9, y saldo del monedero); **Pendiente** (solicitud pendiente con su fecha límite y el botón «Revisar», pasos sin hacer y correcciones pendientes para el próximo recibo). La quinta tarjeta de la auditoría («Datos clave») no se hace: la rejilla de datos de la fase 1 ya está debajo. Se le añaden la edad («menor» si lo es) y el consentimiento de imagen. |

**Bandeja de solicitudes (S1) y detalle (S2)**

| # | Decisión |
|---|---|
| H10 | Socios → Solicitudes es una sola bandeja con pestañas por tipo (Todas · Altas · Cambios · Bajas) y filtro por estado (Pendientes · Aprobadas · Rechazadas · Canceladas, anuladas o caducadas). Columnas: tipo (distintivo), socio o solicitante, resumen (H8; en las altas, los servicios pedidos), recibida hace N días, se aplica desde y «Decidir hasta» (G22). Pendientes: primero la fecha límite más cercana (en las altas, el día anterior a su fecha de inicio). Resueltas: la más reciente primero. Solo salen las solicitudes de los socios y las altas. Los cambios que programa un gestor no son solicitudes y siguen en la ficha. |
| H11 | Cada solicitud de cambio o baja tiene su página (`?page=sulayr-socios-solicitudes&cambio=ID`), como las altas, con tres bloques: **Situación del socio** (las tarjetas de H9), **Qué pide** (comparativa de H4 a H7) y **Decisión**. Una solicitud ya resuelta muestra lo que pidió, quién la resolvió, cuándo, la fecha aplicada y el motivo, sin comparativa (calculada hoy, engañaría). |
| H12 | **Un solo sitio para decidir (decidido por el club).** La ficha deja de tener el formulario de aprobar y rechazar. El aviso de solicitud pendiente de la ficha sigue (con la fecha límite) y lleva un botón «Revisar la solicitud» a su página. |
| H13 | **Al momento sin casilla de confirmación (decidido por el club; modifica D27).** En la decisión, la fecha propuesta es la de `min_date_for()`. La opción «Al momento» solo se puede elegir si el recibo del mes en curso no tiene pagos, y el sistema lo comprueba y lo dice («El recibo de diciembre no tiene pagos: se puede aplicar hoy»); si tiene pagos, sale desactivada con el motivo. Desaparece la casilla «Confirmo que el recibo de este mes no está pagado», aquí y en el formulario del gestor de la ficha. El motivo del cambio al momento sigue siendo obligatorio y se guarda quién lo hizo (D27). La regla de `check_unpaid()` no cambia. |
| H14 | Botones «Aprobar y avisar al socio» y «Rechazar y avisar», el rechazo con motivo obligatorio, que se envía al socio. Se reutilizan `MemberChanges::approve()` y `reject()`. Al volver, la bandeja muestra «Solicitud aprobada» o «rechazada». |
| H15 | **Motivos de rechazo frecuentes (decidido por el club).** Lista editable en Socios → Ajustes («Motivos de rechazo»). En el detalle, un desplegable rellena el campo del motivo, que se puede seguir editando. Empieza vacía. |
| H16 | El aviso del listado y el globo del menú siguen contando altas, cambios y bajas pendientes (G11). |

**Emails (S5)**

| # | Decisión |
|---|---|
| H17 | Marcadores nuevos. `request_club`: `{enlace}` (botón a la página de la solicitud, con `MemberMailer::button()`) y `{resumen}` (H8; en las altas, los servicios pedidos). `change_result`: `{servicios}` (la lista final de servicios) y `{cuota}` (el total mensual desde la fecha efectiva, H5). `{motivo}` ya existe. Los textos siguen editables en Ajustes → Emails, y la ayuda de cada plantilla lista sus marcadores. |
| H18 | **Textos ya guardados en PROD (decidido por el club).** Los textos por defecto incluyen los marcadores nuevos, pero los emails que el club ya ha guardado en Ajustes no cambian solos. El despliegue incluye un paso para que el gestor pegue los textos nuevos de `request_club` y `change_result` en Ajustes → Emails (están en el documento de despliegue). |

**Registro de emails enviados (O5)**

| # | Decisión |
|---|---|
| H19 | Cada email que se envía a un socio, o al club sobre un socio, deja una línea en su registro de cambios, en un área nueva «Comunicaciones»: fecha, plantilla (con su nombre legible, «Bienvenida», «Cobro con tarjeta»…), asunto ya con los marcadores sustituidos, direcciones de destino y resultado: «Enviado» si `wp_mail()` lo aceptó, «No enviado» en rojo si no. Nunca el cuerpo. La pantalla dice «Enviado» y no «Recibido»: WordPress no sabe si llegó. |
| H20 | Entran todos los emails de `MemberMailer::send()` con un socio: bienvenida, resultado de solicitudes, baja, servicios «solo gestor», recibo, avisos del cobro con tarjeta (aviso de cargo, cobrado, fallido, tarjeta que caduca), confirmación de email y el aviso al club de una solicitud del socio. No entran los que no tienen socio (rechazo de un alta sin cuenta, listado del entrenador) ni los emails propios de WordPress (contraseña, aviso de cambio de email). |

**Pendiente de cobro (O1)**

| # | Decisión |
|---|---|
| H21 | Socios → Recibos tiene dos pestañas: «Por mes» (la pantalla actual) y «Pendiente de cobro». Esta tiene una fila por socio con algo pendiente en cualquier recibo no anulado, sea cual sea su estado (también bajas y congelados): socio (enlace a sus recibos en la ficha), estado, nº de recibos, meses, importe pendiente con el color de G8, medio de cobro, tarjeta y saldo del monedero (por si se puede saldar con él, D47). Con el cobro con tarjeta activo (no en pausa), una columna más con el último cobro con tarjeta fallido (fecha y respuesta del banco). Fila de total. Ordenable y con el filtro «Solo impagados». |
| H22 | Exportación a CSV de esa vista (`;` y BOM, como la de recibos), con `sulayr_manage_members`, sin guardar ficheros en disco. La deuda sale de las mismas reglas que el listado (`ReceiptRules`) y con consultas en bloque, como `MemberListData`. |

**Vista previa en el formulario del gestor (C1)**

| # | Decisión |
|---|---|
| H23 | En la ficha, «Cambiar servicios o tipo de socio» muestra debajo la comparativa de H4 y H7, que se actualiza al marcar servicios o cambiar el tipo o la fecha, sin recargar. El servidor pasa a la página, como datos JSON, el importe de cada servicio y opción por tipo de socio para los próximos 12 meses, las subvenciones de esos meses y las marcas del catálogo. El JavaScript solo suma lo que recibe, sin reglas de precios. Fuera de esos 12 meses dice «Sin vista previa para esa fecha». En un cambio al momento, enseña el total mensual y avisa de que el recibo del mes se regenerará al guardar (el importe exacto lo da la página de la solicitud o el recibo). Al guardar, el servidor valida y calcula como hoy. |
| H24 | La vista previa no se añade al alta del gestor (Socios → Nueva alta y aprobar un alta): el alta ya enseña el precio de cada servicio y no hay «Ahora» con el que comparar. |

**Fuera de esta fase:** ficha por secciones (F2), historial de servicios legible (F4), registro de cambios filtrable (F5), página «Pendiente hoy» (O2), menú reordenado (O3), notas internas (O4), total mensual en Mis cuotas (C2) y copiar emails y exportar el listado (L5) son la fase 3. Reingreso desde la ficha (O6), marcar varios pasos (O7), agrupar cambios de servicios y tipo (C3) y aprobar con cambios (S7) son la fase 4.

### 23.2. Funcionamiento

**Una solicitud de cambio.** Un socio pide en Mis cuotas quitar Entrenamiento y añadir Natación. Al club le llega «Nueva solicitud: cambio de servicios de Ana López» con «Añade Natación · quita Entrenamiento genérico (Sprint) · +14,00 €/mes» y el botón «Revisar la solicitud». La bandeja la muestra con el mismo resumen y «Decidir hasta el 30/12». En su página, el gestor ve arriba que Ana está activa, paga 33,00 € y no debe nada; en medio, la tabla Ahora 33,00 € / Desde el 1/1/2027 47,00 € y que gana el acceso a reservas, sale del listado del entrenador y se crearán los pasos de cambio. Pulsa «Aprobar y avisar al socio». Ana recibe el email con sus servicios desde el 1 de enero y su cuota nueva, y en su registro de cambios queda «Comunicaciones · Resultado de la solicitud · Enviado».

**Mirar a un socio.** El gestor abre la ficha de un socio desde el listado. Sin bajar, ve que está congelado y vuelve el 1/2, que paga 22,00 € y que debe 47,00 € de octubre (en rojo, impagado), con tarjeta caducada.

**Cobros pendientes.** En Recibos → Pendiente de cobro ve a los 6 socios que deben algo, con el total. Marca «Solo impagados», ordena por importe y exporta el CSV para la junta.

**Programar un cambio.** En la ficha, el gestor marca Competición y desmarca Entrenamientos. Debajo ve al momento «Ahora 33,00 € · Desde el 1/1/2027 52,00 € · +19,00 €» y «Sale del listado del entrenador». Guarda como hoy.

### 23.3. Dónde tocar

Referencias del 4 de diciembre de 2026; rutas bajo `src/Modules/Members/` salvo que se diga otra cosa.

| Qué | Dónde | Notas |
|---|---|---|
| Cálculo de cuota (H2) | `Receipts/ReceiptCalculator.php` (`lines()` 62-160); clase nueva `Receipts/FeeCalculator.php` | `Catalog\Service` ya es una clase sin WordPress: `FeeCalculator` recibe objetos `Service`, filas como arrays y las subvenciones como arrays. Los textos de los conceptos (`MemberSettings::fill()`) se pasan como callback o se ponen fuera, para que la clase no llame a WordPress. PHPUnit en `tests/Unit/`. |
| Comparativa (H4 a H8) | Clase nueva (por ejemplo `Admin\ChangeComparison`) con un método de datos y otro de HTML; `MemberSummary::projected()`; `Subsidies::in_range()`; `ServiceCatalog::price_for()`; `MemberSettings::labels()` para los pasos | El resumen en una línea (H8) también lo usa `MemberMailer` (H17). |
| Resumen de la ficha (H9) | Clase nueva (por ejemplo `Admin\MemberSituation`); `Admin\MembersMenu::render_member()` (823-950) | Deuda con `ReceiptRules`; tarjeta con `Payments\PaymentCards::active()` y `CardRules`; saldo con `Receipts\WalletLedger::balance()`; correcciones con `Receipts::pending_corrections()`; pasos con `MemberTasks`. |
| Bandeja y detalle (H10 a H16) | `Admin\RequestsPage` (`render_list()` 150, `render_pending_changes()` 215, `render_detail()` 247, `url()` 107); `Admin\MemberActions::render()` (46-75: aviso y formularios de aprobar y rechazar; `effective_fields()` 333) | Manejadores nuevos de aprobar y rechazar en `RequestsPage` por `admin-post.php`, que llaman a `MemberChanges::approve()` y `reject()`. `MemberChanges::for_user()` / consulta nueva para listar cambios y bajas por estado (solo `origin` = socio). |
| Motivos de rechazo (H15) | `MemberSettings` (lista como `steps_change`, con `label_list()`) | |
| Emails (H17, H18) | `Lifecycle\MemberChanges::request()` (114), `after_decision()` (658), `reject()` (238); `Join\PublicJoinForm` (113); textos por defecto en `MemberSettings` (91-94) | |
| Registro de emails (H19, H20) | `Join\MemberMailer::send()` (36): parámetro opcional con el socio; `MemberLog` (área `AREA_MAIL` = `comunicaciones`, etiqueta en la tabla del registro); llamadas de `MemberChanges`, `JoinApproval` (389), `Receipts` (1188), `Payments\ChargeNotices` (135), `Lifecycle\AccountDetails` (156) | `MemberLog::record()` solo dispara `sulayr_member_history_changed` para servicios y estado: la nueva área no regenera recibos. |
| Pendiente de cobro (H21, H22) | `Admin\ReceiptsPage::render()` (228) y pestaña nueva; consultas como `Admin\MemberListData::receipts()` (237) y `cards()`; `Payments\TpvTransactions::latest_charge()` (210); `Receipts\ReceiptExport` como modelo del CSV; `Admin\SortableTable` | |
| Vista previa (H23) | `MemberActions::render()` (formulario «Cambiar servicios o tipo», 87-101); JavaScript nuevo en `admin/js/` encolado con `App::asset_version()` | El JSON lo prepara la misma clase de la comparativa. |

### 23.4. Criterios de aceptación

- H-a. Regenerar en local todos los recibos ya generados con `FeeCalculator` da la misma firma que antes. PHPUnit cubre precio por tipo y fecha, bonificación, prorrateo, anulación por congelación y subvenciones en porcentaje y fijas.
- H-b. La comparativa de una solicitud de cambio da el mismo total «Después» que el recibo que se genera ese mes tras aplicarla (sin matrícula ni penalizaciones), también con una subida de precio programada, un cambio de tipo y una subvención.
- H-c. Las consecuencias salen bien para natación, listado del entrenador, pasos, email, recibo regenerado (al momento), recibos desfasados (programado) y baja con tarjeta.
- H-d. La ficha muestra las cuatro tarjetas con datos correctos para un socio activo con deuda, uno congelado con vuelta, uno con baja programada y uno de baja.
- H-e. La bandeja filtra por tipo y estado, ordena las pendientes por fecha límite y muestra el resumen de cada una.
- H-f. Una solicitud de cambio y una de baja se aprueban y se rechazan desde su página; el socio recibe el email con `{servicios}` y `{cuota}`, o con el motivo. La ficha ya no tiene formulario para aprobar (H12).
- H-g. «Al momento» sale desactivado si el recibo del mes tiene pagos y se puede elegir si no, sin casilla de confirmación (H13).
- H-h. El email al club de una solicitud lleva el resumen y el botón a su página.
- H-i. Cada email de H20 deja su línea en el registro del socio con plantilla, asunto, destinatarios y «Enviado»; un fallo de `wp_mail()` deja «No enviado».
- H-j. «Pendiente de cobro» lista a todos los socios con deuda, con el mismo importe que la columna Avisos del listado y la suma de sus recibos; el total cuadra; el CSV sale igual que la tabla.
- H-k. En la ficha, marcar o desmarcar servicios, o cambiar el tipo o la fecha, actualiza la vista previa sin recargar, con el mismo total que la comparativa del servidor.
- H-l. En un móvil (360 px de ancho), la ficha con el resumen, la página de la solicitud y «Pendiente de cobro» se usan sin que la página se salga de la pantalla.

### 23.5. Pruebas

- PHPUnit para `FeeCalculator` (H2), sin WordPress.
- Script con WordPress `tests/wp/check-gestion-socios-fase2.php`, como el de la fase 1: crea y borra sus datos e intercepta los emails. Cubre H-a (firma de todos los recibos ya generados), H-b, H-c, H-f a H-j.
- Pruebas a mano en el navegador, en una sección nueva de [pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md): H-d, H-e, H-k, H-l.
- Siguen pasando `check-gestion-socios.php`, `check-pagos.php`, `check-cobro-mensual.php` y `check-ranking.php`.

### 23.6. Notas de implementación (11 de diciembre de 2026)

Rama `gestion-socios-fase2`, que sale de `main`; en `main` (`b68c2e4a8`) y desplegada en staging y PROD el 11 de diciembre de 2026. Sin cambios de esquema: no hay que tocar la versión de `MembersSchema`. Sí hay ajustes nuevos: «Motivos de rechazo frecuentes» (Socios → Ajustes → Pasos) y los textos nuevos de `request_club` y `change_result` (H18, paso de despliegue).

- **Cálculo de la cuota (H2).** `Receipts\FeeCalculator` no usa WordPress: recibe filas, catálogo (`is_base`, `prorated`, precio del tipo), anulados por congelación, matrículas y subvenciones, y devuelve las líneas. `ReceiptCalculator::lines()` le delega con `lines_for()`; `catalog_for()`, `subsidies_in()` y `type_for_month()` preparan los datos. `FeeCalculator::monthly()` da la cuota de un mes completo (total, neto por servicio, bonificaciones y subvenciones). H-a: el volcado de `ReceiptCalculator::lines()` de los 236 recibos y meses de local, antes y después del cambio, sale idéntico (conceptos incluidos). PHPUnit en `tests/Unit/FeeCalculatorTest.php`.
- **Comparativa (H3 a H8).** `Lifecycle\ChangeComparison::for_change()` y `build()` devuelven filas, subvenciones, totales, diferencia, notas y consecuencias; `summary()` da la línea de la bandeja y del email al club. «Ahora» es la cuota del mes en curso con `MemberSummary::for_user()`; «Después», `MemberSummary::projected()` en la fecha efectiva con el cambio aplicado (en las del socio se conservan los servicios que solo asigna un gestor). Al momento, `immediate_receipt` simula el cierre de ayer y la apertura de hoy y dice cómo queda el recibo del mes. `Admin\ChangeComparisonView` la pinta.
- **Resumen de la ficha (H9, H10).** `Admin\MemberSituation::html()`: cuatro tarjetas (Estado, Cuota, Pagos, Pendiente) con enlaces a `#acciones`, `#recibos` y `#pasos`. La rejilla de datos añade la edad («menor») y el consentimiento de imagen.
- **Formularios (T1, H13).** `Admin\AdminForms`: apertura de formulario, botón y bloque de fecha efectiva. «Al momento» sale desactivado si `Receipts::has_payments()` del mes en curso; ya no hay casilla de confirmación, solo el motivo (D27 modificada).
- **Solicitudes (H11 a H16).** `Admin\RequestsPage` es la bandeja: pestañas Todas, Altas, Cambios y Bajas y estados Pendientes, Aprobadas, Rechazadas y «Canceladas, anuladas o caducadas» (`?estado=caducada` sigue valiendo). Pendientes por fecha límite; resueltas por fecha de resolución. Cada cambio o baja del socio tiene su página (`?cambio=ID`, `RequestsPage::change_url()`) con la situación, la comparativa y la decisión; se aprueba o rechaza solo ahí (`admin_post_sulayr_change_decide`). La ficha muestra un aviso con «Revisar la solicitud». El motivo del rechazo se puede elegir de la lista de ajustes y editar.
- **Emails (H17 a H20).** `MemberMailer::send()` recibe el socio y anota cada envío en `MemberLog` (área `comunicaciones`, campo `email:<plantilla>`, asunto, «Enviado» o «No enviado», destinatarios), sin el cuerpo. `request_club` lleva `{resumen}` y `{enlace}`; `change_result`, `{servicios}` y `{cuota}`. El registro de la ficha muestra estas filas como «Email: …».
- **Pendiente de cobro (H21, H22).** `Receipts\Outstanding`: cinco consultas en bloque (recibos con lo pagado, tarjetas, monedero, último cobro con tarjeta), deuda con `ReceiptRules::debt()`. Pestaña en Socios → Recibos (`?vista=pendiente`), ordenable, con «Solo impagados», total y CSV con `;` y BOM generado al vuelo. La columna del último cobro fallido sale solo con el pago con tarjeta activo.
- **Vista previa (H23).** `ChangeComparison::preview_data()` pasa en `data-preview` los importes por servicio, tipo y mes (12 meses), las subvenciones de cada mes y las marcas de natación y entrenador; `admin/js/change-preview.js` solo suma. Fuera de esos meses dice «Sin vista previa para esa fecha». Comprobada con Chrome sin interfaz sobre el formulario real: quitar Natación da 58,00 € → 33,00 €; pasar a Junta, 11,00 €, como la comparativa del servidor.
- **Estilos.** Los estilos que estaban sueltos en `MemberActions` y `RequestsPage` pasan a `Admin\BrandStyles`; en móvil las tarjetas y el formulario de servicios van en una columna.
- **Pruebas.** `tests/wp/check-gestion-socios-fase2.php` (H-a parcial, H-b con subvención y cambio de tipo, H-c, H-f a H-j, con los textos nuevos de los emails aunque los guardados sean los antiguos): todo correcto el 11 de diciembre de 2026. Siguen correctos `check-gestion-socios`, `check-pagos`, `check-cobro-mensual` y `check-ranking`. PHPUnit: 132 pruebas. Pruebas en el navegador el 11 de diciembre de 2026, con Playwright, en la sección 13 de [pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md); corrigieron la nota de la bonificación, la tarjeta Cuota de congelados y bajas, «Vuelve el» con baja programada y tres desbordes en móvil.

---

## 24. Gestión de socios, fases 3 y 4: ordenar y mejoras pequeñas (11 de diciembre de 2026)

**Estado:** cerrada. Implementada y comprobada en local el 11 de diciembre de 2026 en la rama `gestion-socios-fase3-4` (24.4), con WP-CLI, PHPUnit y en el navegador ([pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md), sección 14). En `main` (`31975e1f4`) y `staging`, y desplegada y probada en staging y PROD el 11 de diciembre de 2026 ([despliegue-prod.md](altas-y-ciclo-de-vida-socio/despliegue-prod.md)); cambia el esquema (versión 7, tabla de notas), que se creó solo al cargar la web. Queda una tarea del club: añadir las notas internas al registro de actividades de tratamiento (Drive). Definida el 11 de diciembre de 2026. El club pidió hacer las fases 3 y 4 de [AUDITORIA-MEJORAS-GESTION-SOCIOS.md](AUDITORIA-MEJORAS-GESTION-SOCIOS.md) a la vez y sin esperar aprobación, preguntando solo si hay dudas; las decisiones de abajo son las propuestas de la auditoría con lo mínimo concretado. Rama `gestion-socios-fase3-4`, que sale de `main`. Prioridad 7 de [PRIORIDADES.md](../PRIORIDADES.md). Propuestas F2, F4, F5, O3, O2, O4, C2 y L5 (fase 3) y O6, O7, C3 y S7 (fase 4).

### 24.1. Decisiones (11 de diciembre de 2026)

| # | Decisión |
|---|---|
| I1 | Mismo criterio que G1 y H1: se diseña para PC y funciona en el móvil (360 px). |
| I2 | **Ficha por secciones (F2).** Después del resumen (H9), un índice fijo con anclas, no pestañas: no esconde nada y se imprime entero. Cinco secciones: **Datos** (rejilla, editar datos, consentimientos y notas), **Servicios y estado** (vigentes, cambios programados, acciones e historial), **Recibos y pagos** (recibos, subvenciones y retribución de la junta), **Seguimiento** (pasos, welcome pack y solicitudes) y **Registro**. Las anclas de antes (`#acciones`, `#recibos`, `#pasos`, `#datos`) siguen valiendo. «Nueva subvención», «Registrar entrega» y la retribución de la junta pasan a formularios plegados. |
| I3 | **Historial legible (F4).** Arriba, solo los servicios vigentes con el precio de hoy. Debajo, plegado, «Historial»: servicios cerrados con «Precio entonces» (el del catálogo el día que empezó la fila), estados y tipo de socio con sus fechas. |
| I4 | **Registro filtrable (F5).** Filtros por área y por autor (sistema o personas), sin recargar. Muestra 50 filas y «Ver más» enseña 50 más; se cargan hasta 1.000 y, si hay más, «Ver todo el registro» las carga todas. Solo con `sulayr_view_member_log`, como ahora. |
| I5 | **Menú de 8 entradas (O3):** Inicio · Socios · Solicitudes · Recibos · Listados · Servicios · Monedero · Ajustes. La auditoría proponía juntar Servicios y Monedero en «Catálogo y monedero»; el club decidió separarlos el 11 de diciembre de 2026, al revisarlo. Las páginas conservan su dirección (los enlaces guardados siguen valiendo); las que salen del menú marcan su entrada al abrirlas. «Listados» lleva pestañas (Tareas pendientes, Entrenador, Por servicio, Welcome pack) y la insignia de pasos pendientes. «Monedero» lleva pestañas (Movimientos, Estado del monedero). «Nueva alta» pasa a botón en Socios y en Solicitudes. «Añadir servicio» y «Añadir movimiento» siguen registradas, fuera del menú. |
| I6 | **Inicio (O2).** Es la primera entrada, y el clic en «Socios» del menú lleva a ella. Contadores con enlace: solicitudes pendientes (y las que vencen en 7 días), pasos sin hacer, recibos impagados y su importe, pendiente de cobro, cobros con tarjeta fallidos (si el pago con tarjeta está activo), cambios, bajas, congelaciones y vueltas del próximo día 1, altas con fecha futura y tarjetas que caducan este mes. Abajo, la tarea diaria con su última ejecución y «Ejecutar ahora», que sale del listado. |
| I7 | **Notas internas (O4)**, con las reglas que recomendó la auditoría (sección G): tabla propia `sulayr_member_notes` (socio, texto, destacada, autor, fecha y última edición); cualquier gestor las añade, edita y borra; cada alta, edición o borrado deja una línea en el registro (área `notas`) sin el texto; texto fijo «Solo datos de gestión (pagos, acuerdos, avisos). No escribas datos de salud, opiniones ni datos de terceros»; solo las ven los gestores (`sulayr_manage_members`), nunca en Mi cuenta. Una sola nota destacada por socio: sale arriba del resumen de la ficha y como aviso «Nota» en el listado. La política de privacidad v2 ya cubre la finalidad («gestionar el alta, la condición de socio…»); falta añadir las notas al registro de actividades de Drive (tarea del club). Se anonimizan con el socio cuando exista el botón de SPEC-PROTECCION-DE-DATOS. |
| I8 | **Total en Mis cuotas (C2).** Debajo de los servicios: «Ahora pagas X al mes. Con este cambio pagarás Y desde el D», al marcar, sin recargar. Mismo cálculo y datos que la vista previa del gestor (H23), con el tipo de socio y las subvenciones del mes efectivo. Los servicios que solo asigna un gestor cuentan aunque el socio no los pueda tocar. |
| I9 | **Selección en el listado (L5).** Una casilla por fila y otra para todas las visibles. Encima de la tabla: «Copiar emails» (separados por comas, para CCO) y «Exportar CSV» (nº, nombre, email, teléfono, DNI, tipo, estado, servicios y avisos) de lo marcado o, si no hay nada marcado, de todo lo que se ve con los filtros. CSV con `;` y BOM, generado al vuelo, con `sulayr_manage_members`. Por fila, enlaces «Recibos», «Cambiar» y «Pasos» a esa sección de la ficha. No hay acciones masivas que cambien datos. |
| I10 | **Reingreso desde la ficha (O6).** En la ficha de un socio de baja, «Crear reingreso» abre Nueva alta con nombre, apellidos, email, teléfono, DNI, fecha de nacimiento, sexo, talla y tutor rellenados. Los servicios y los consentimientos no se rellenan: se eligen y se dan de nuevo. La aprobación sigue el flujo normal (detecta la cuenta y el reingreso). |
| I11 | **Varios pasos a la vez (O7).** En Tareas pendientes, casillas, «Marcar todas» y «Marcar como hechos». |
| I12 | **Cambio de servicios y de tipo agrupados (C3).** Si el gestor cambia servicios y tipo en el mismo formulario, las dos filas llevan la misma clave de grupo. En la tabla de programados salen juntas («Tipo: Junta · Servicios: …») y «Anular» anula las dos. Las filas de antes se agrupan si tienen la misma fecha, el mismo origen y se crearon en el mismo segundo. |
| I13 | **Aprobar con cambios (S7).** Solo en solicitudes de cambio de servicios. En la página de la solicitud, «Aprobar con cambios» abre los servicios con lo pedido marcado; el gestor ajusta, escribe por qué y aprueba. Se guardan lo pedido (`requested_services`) y lo aprobado (`services`). El email al socio dice «aprobada con cambios», lo aprobado y el motivo. La comparativa de la página usa lo aprobado al recargar. |

### 24.2. Criterios de aceptación

- I-a. La ficha tiene el índice y las cinco secciones; los enlaces del resumen y los de antes llevan a su sitio.
- I-b. Los servicios cerrados muestran el precio de cuando empezaron, no el de hoy.
- I-c. El registro filtra por área y autor sin recargar y no corta en silencio a las 200 filas.
- I-d. El menú tiene 8 entradas; las páginas que salen del menú se abren con su dirección de antes y marcan su entrada.
- I-e. Inicio da los mismos números que las pantallas a las que enlaza.
- I-f. Una nota se añade, edita, destaca y borra; el registro tiene la línea sin el texto; el socio no la ve en Mi cuenta.
- I-g. En Mis cuotas, el total cambia al marcar y coincide con la comparativa que verá el gestor.
- I-h. «Copiar emails» y «Exportar CSV» usan lo marcado o lo filtrado; el CSV no se descarga sin permiso.
- I-i. «Crear reingreso» rellena Nueva alta y la aprobación lo trata como reingreso.
- I-j. Se marcan varios pasos a la vez.
- I-k. Un cambio de servicios y tipo del mismo formulario sale y se anula como uno.
- I-l. «Aprobar con cambios» aplica lo aprobado, guarda lo pedido y el email lo explica.
- I-m. A 360 px, la ficha, Inicio, el listado con la selección y Mis cuotas no se salen de la pantalla.

### 24.3. Pruebas

- Script con WordPress `tests/wp/check-gestion-socios-fase3.php`: notas (I-f), agrupación (I-k), aprobar con cambios (I-l), CSV de la selección (I-h), Inicio (I-e), varios pasos (I-j) y reingreso (I-i).
- Navegador con Playwright y MailHog, como la fase 2: I-a a I-d, I-g, I-h, I-m. Sección 14 de [pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md).
- Siguen pasando PHPUnit y los scripts de las fases 1 y 2, `check-pagos`, `check-cobro-mensual` y `check-ranking`.

### 24.4. Notas de implementación (11 de diciembre de 2026)

- **Ficha (I2 a I4).** `MembersMenu::render_member()` pinta la nota destacada, el resumen, el índice (`.sulayr-member-index`, fijo arriba en PC; desde el 27 de diciembre de 2026 admite enlaces de otros plugins con el filtro `sulayr_member_page_links`) y cinco `<section>` (`#s-datos`, `#s-servicios`, `#s-recibos`, `#s-seguimiento`, `#s-registro`), con `MembersMenu::member_sections()`. Los bloques de dentro pasan a `h3` y conservan sus anclas (`#datos`, `#notas`, `#acciones`, `#historial`, `#recibos`, `#subvenciones`, `#retribucion`, `#pasos`, `#welcome-pack`, `#solicitudes`, `#registro`). La retribución de la junta sale abierta si tiene importe. «Solicitudes» de la ficha junta altas y cambios o bajas con su estado. El historial usa `ServiceCatalog::price_for()` con el tipo del mes en que empezó la fila (`ReceiptCalculator::type_for_month()`), como el recibo.
- **Registro (I4).** El servidor pinta hasta 1.000 filas (`?registro=todo` las pinta todas) con `data-area` y `data-author`; `admin/js/members.js` filtra y pagina de 50 en 50.
- **Notas (I7).** `MemberNotes` (datos y registro, área `notas`, sin el texto) y `Admin\MemberNotesBlock` (formularios, acción `sulayr_member_note`). Destacar una nota quita la marca a las demás del socio. «Borrar nota» está dentro de «Editar». Máximo 2.000 caracteres. Esquema 7 (`MembersSchema::NOTES`).
- **Menú (I5).** «Inicio» (`HomePage::SLUG`) se registra como primera entrada, así que el menú padre lleva a ella. Las entradas que salen del menú siguen registradas con la clase `sulayr-menu-hidden` (así WordPress conserva el título de la página) y el filtro `submenu_file` marca su entrada visible (`MembersMenu::HIDDEN_PARENTS`). «Tareas pendientes» se rotula «Listados» con su insignia, y los movimientos del monedero, «Monedero». Pestañas: `ListsPage::tabs()` y `MembersMenu::print_wallet_tabs()` (en `all_admin_notices`, porque Movimientos es una pantalla de entradas). Solicitudes ya tenía el botón «Nueva alta».
- **Inicio (I6).** `Admin\HomePage::cards()` reutiliza `MemberListData::rows()` y `Outstanding::rows()`, así que los números cuadran con el listado y «Pendiente de cobro». La tarjeta de impagados cuenta socios con impagado (con su importe), como el filtro «Con impagado». «Novedades el día 1» usa `MemberChanges::scheduled_on()` y las vueltas de congelación del listado; enlaza al listado con «Con cambio programado». «Ejecutar ahora» vuelve a Inicio.
- **Listado (I9).** Casillas y barra `#sulayr-member-selection`; «Copiar emails» copia al portapapeles (o con `execCommand` en http). «Exportar CSV» manda los ids marcados o visibles a `admin-post.php?action=sulayr_members_export` (nonce y `sulayr_manage_members`), que recalcula las filas en el servidor. `MemberListData` añade `note`, `phone` y `dni`.
- **Reingreso (I10).** `RequestsPage::new_url( $user_id )` y `RequestsPage::rejoin_data()`; Nueva alta avisa de que es un reingreso y de que al aprobar hay que elegir «Vincular con la cuenta».
- **Pasos (I11).** Formulario `#sulayr-tasks-bulk` con casillas `form=` en cada fila (acción `sulayr_member_tasks_done`).
- **Agrupar (I12).** `MemberActions::schedule_change()` guarda `group` (UUID) en las dos filas; `MemberChanges::group_scheduled()` agrupa también las antiguas; «Anular» manda los ids separados por comas.
- **Aprobar con cambios (I13).** `MemberChanges::approve( $id, $date, $reason, $services, $why )` exige motivo, algo distinto de lo pedido y una solicitud de servicios; guarda `requested_services`, `services` y `changed_reason`, y el email lo explica en `{detalle}`. La página cerrada muestra lo pedido, lo aprobado y el motivo. El formulario solo ofrece servicios que no son de solo gestor.
- **Mis cuotas (I8).** `admin/js/change-preview.js` con `data-mode="member"` y `data-month` (mes de `MemberChanges::proposed_date()`); `ChangeComparison::preview_data()` añade la marca `manager` y los textos del socio. Los servicios bloqueados conservan su opción.
- **Correcciones de la prueba.** El formulario de filtros de Tareas pendientes se salía a 360 px; las notas duplicaban los saltos de línea.

---

## 25. Editar y eliminar subvenciones (1 de enero de 2027)

**Estado:** Implementado y probado el 1 de enero de 2027 en la rama `feature/edit-subsidies`; en `main` (`285ab66a4`), staging y PROD desde ese día.

Hasta ahora una subvención (D35) solo se podía terminar, y como pronto en su primer mes. No había forma de corregir el motivo, que sale en el recibo, ni de quitarla del mes en curso. Pedido por el club antes de aprobar el cobro con tarjeta de enero de 2027.

- **Editar.** En la ficha, «Editar «motivo»» despliega el mismo formulario de «Nueva subvención» con sus datos: tipo y valor, servicios, meses y motivo. El cambio vale desde el primer mes de la subvención.
- **Eliminar.** Borra la subvención entera, con confirmación. En el registro del socio queda lo que había.
- **Recibo del mes.** Al editar o eliminar se vuelve a calcular solo el recibo del mes en curso, si la subvención se aplica (o se aplicaba) ese mes, también cuando solo cambia el motivo. El aviso de la pantalla dice el recibo y su total nuevo. Conserva las líneas manuales, penalizaciones, correcciones y pagos parciales.
- **Cuándo no se toca.** Un recibo pagado (se corrige como en D43) o con un cobro con tarjeta en curso. La pantalla dice por qué.
- **Meses anteriores.** No se recalculan. Si cambia su importe, salen como desfasados (D40). Para no tocarlos hay que terminar la subvención y crear otra.
- **Sin cambios.** «Nueva subvención» y «Terminar» siguen dejando el recibo desfasado para que el gestor lo regenere.

**Código.** `Subsidies::update()`, `delete()` y `covers_month()`; `Receipts::refresh_after_subsidy()`; `Admin\ReceiptsPage` (acciones `subvencion_editar` y `subvencion_borrar`, `render_subsidy_form()`). Sin cambios de esquema. Un servicio que ya no está en el catálogo sigue marcado al editar, para que la subvención no pase a aplicarse a todos.

**Pruebas.** `tests/wp/check-subsidies.php` (16 comprobaciones), las pruebas de PHPUnit y las de gestión de socios (fases 2 y 3), pagos y cobro mensual, correctas el 1 de enero de 2027 en un WordPress temporal de un solo sitio con PHP 8.5. En el navegador (Playwright), editar el motivo, editar todo y eliminar. Despliegue y pruebas en staging y PROD: [pruebas.md](altas-y-ciclo-de-vida-socio/pruebas.md), sección 17.

## 26. Natación con Competición: precio, límite y pago a CN Nazarí (1 de enero de 2027)

**Estado:** Implementado y probado en local el 1 de enero de 2027 en la rama `feature/competition-swimming-rate`; en `main` (`62f82d0e6`), staging y PROD desde el 1 de enero de 2027 (copias `20270101-102500` en staging y `20270101-102623` en PROD). Puesta en marcha (26.3 de SPEC-ALTAS) hecha por el club en PROD ese día y comprobada con WP-CLI, solo lectura.

| | Solo Natación | Natación y Competición |
|---|---|---|
| El socio paga al club | 25 € (junta, 29,50 €) | 15 €, también la junta |
| Sesiones a la semana en reservas | 2 | 1 |
| El club paga a CN Nazarí | 29,50 € | 15 € |

### 26.1. Decisiones cerradas con el club

| # | Decisión |
|---|---|
| X1 | El precio se configura en el servicio Natación, en «Precio si también tiene otro servicio»: servicio, importe y fecha «desde». No hay ningún caso especial de Competición en el código. |
| X2 | Ese precio sustituye al del tipo de socio, también al de la junta. Sale en una sola línea del recibo, sin bonificación. |
| X3 | Vale en todo mes en que al socio se le cobre también el otro servicio, aunque lo tenga solo parte del mes. Manda el precio vigente el día 1. |
| X4 | La tarifa reducida da 1 sesión a la semana. El límite solo cambia cuando el socio entra en la tarifa reducida o sale de ella (vuelve a 2); el que ponga a mano el gestor de CN Nazarí se respeta mientras tanto. |
| X5 | Las reservas ya hechas no se borran al bajar el límite. |
| X6 | El pago a CN Nazarí separa los dos grupos (SPEC-FACTURACION-RESERVAS, sección 13). Usa la situación del día en que se genera el resumen. |
| X7 | Los emails al asignar o quitar Competición dicen el nuevo precio de Natación y el límite, si el socio la tiene. |
| X8 | Las subvenciones que hacían este descuento las quita el club al desplegar. |

### 26.2. Código

- `Catalog\ServiceFields` (campo `sulayr_service_combo_prices`), `ServiceCatalog::combo_amounts()` y `price_with()`, `Receipts\FeeCalculator::combined_price()`. La vista previa (`change-preview.js`) recibe los precios combinados de cada mes.
- `ReservationsAccess::apply()` escribe la meta `sulayr_user_swimming_reduced`. `refresh_reduced()` la revisa al guardar un servicio y en la tarea diaria, solo en los socios a los que puede afectar.
- `MemberChanges::combo_notice()` y el marcador `{otros_servicios}`. Si el texto guardado en Ajustes no lo lleva, el aviso sale al final del email.
- Reservas: columna `reduced_rate` de la ficha y esquema 4.

### 26.3. Puesta en marcha

Desplegar no cambia ningún precio ni límite: todo empieza al guardar el precio en Natación.

1. Desplegar los dos plugins. El esquema de reservas sube solo a la versión 4.
2. En la web de reservas → Facturación, poner 15 € en «Importe por deportista con tarifa reducida».
3. En Socios → Servicios → Natación, añadir el precio con Competición: 15 € y su fecha «desde». Al guardar, los socios afectados pasan a 1 sesión.
4. Quitar las subvenciones. **Terminar**, no eliminar, las que ya se aplicaron en meses anteriores a la fecha «desde»: al eliminarlas, esos recibos saldrían desfasados.
5. Volver a calcular los recibos del mes que salgan desfasados y sin pagar.
6. Generar el resumen del mes en curso en Facturación. Los meses terminados no se pueden regenerar.

### 26.4. Pruebas

`tests/Unit/FeeCalculatorTest.php` (4 pruebas nuevas) y `tests/wp/check-combined-price.php`, correctas en local el 1 de enero de 2027. En PROD, ese día: los 6 socios con los dos servicios tienen Natación a 15 € en el recibo de enero, 1 sesión y tarifa reducida, sin recibos desfasados. Pendiente: generar el resumen de enero de 2027 de CN Nazarí (se genera solo el día 20).
