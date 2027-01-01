# SPEC — Pago online: cuotas y tienda con TPV virtual

**Proyecto:** Club Triatlón Sulayr / plugin `club-triatlon-sulayr` (web del club, blog 1)
**Estado:** Definida el 17 de noviembre de 2026. Decisiones C1 a C30 cerradas con el club (sección 3). Parte B en desarrollo en la rama `pago-online-parte-b`: pasos B1 y B2 hechos y probados en local el 17 de noviembre de 2026, también a mano en el navegador; paso B3 (cobro con la tarjeta guardada) hecho el 23 de noviembre de 2026 y probado contra el entorno de pruebas de Redsys (sección 11). Parte C en desarrollo en la rama `pago-online-parte-c`, que sale de `pago-online-parte-b`: pasos C1 (cobro mensual) y C2 (pantallas) hechos y probados en local el 23 de noviembre de 2026 (sección 12). No está en `main` ni en PROD. El banco dio de alta el TPV virtual el 23 de noviembre de 2026, con el contrato ya firmado. Las credenciales de pruebas del club llegaron por email el 24 de noviembre de 2026 (comercio 186032504, terminal 001) y la prueba de punta a punta con ellas salió bien ese día, cobro MIT incluido (sección 11.2). El terminal sigue en el entorno de pruebas. Subido a staging el 25 de noviembre de 2026 con la guía [pago-online/despliegue-staging.md](pago-online/despliegue-staging.md). Allí fueron correctos el pago desde Mis recibos, el cobro con la tarjeta guardada y la venta denegada (sección 11.2). El cobro mensual, lanzado con `wp-cron.php`, también fue correcto. Pruebas en staging terminadas. El 1 de diciembre de 2026 el club respondió las preguntas al técnico (sección 10): la validación sin importe para guardar o cambiar la tarjeta (C11) se puede hacer. C11 implementado en la rama `pago-online-c11` (sale de `pago-online-parte-c`) y probado en local el 1 de diciembre de 2026 (sección 13). En la misma rama, ese día: parte A, la tienda con tarjeta, configurada y probada en local (sección 14), y L18 y L19 de [SPEC-PROTECCION-DE-DATOS.md](SPEC-PROTECCION-DE-DATOS.md). Subido a staging y probado allí con el TPV del club en el entorno de pruebas el 1 de diciembre de 2026, con [pago-online/despliegue-staging-2.md](pago-online/despliegue-staging-2.md): todo correcto (secciones 13.3 y 14.3). En la rama `staging` (merge `8f0fc5da3`). No está en `main` ni en PROD. El 1 de diciembre de 2026 la junta aprobó los textos legales (autorización y política v2) y el club pidió las credenciales reales; el despliegue en PROD sigue [pago-online/despliegue-prod.md](pago-online/despliegue-prod.md). **En PROD desde el 1 de diciembre de 2026** (`main`, `0e0245a87` y `a2adfb3bc`), con el TPV en el entorno real: la tienda cobra con tarjeta (compra aceptada y denegada probadas); el pago de cuotas está **en pausa** (`SULAYR_REDSYS_FEES_PAUSED`) porque el terminal real da `SIS0298` al guardar la tarjeta (sin «Tarjeta en Archivo»), pendiente de que lo active CBNK (sección 16). **El 9 de diciembre de 2026 CBNK activó el pago recurrente**, se quitó la pausa, la tarjeta guardada y el cobro MIT con dinero real fueron correctos y empezó el piloto (C25, sección 16.2). **Pago de recibos con el monedero desde Mis recibos** (sección 18): programado y probado el 1 de enero de 2027 en la rama `feature/wallet-receipt-payment`; pendiente de merge en `staging` y `main` y de desplegar, después del 11 de enero de 2027.
**Fecha:** 17 de noviembre de 2026 (borrador inicial del 28 de octubre de 2026)

El club cobrará con el TPV virtual de su banco (Redsys) dos cosas: las cuotas mensuales de los socios, con la tarjeta guardada y sin que el socio tenga que hacer nada cada mes, y los pedidos de la tienda. Esta spec se apoya en [SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md](SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md), que ya genera los recibos mensuales y lleva el control manual de pagos. Esta spec no cambia cómo se calcula un recibo: solo cómo se paga.

Amplía dos decisiones de la spec de altas: D41 (se añade el medio de pago «Tarjeta (TPV)») y D52 (los socios que pagan con tarjeta reciben emails de cobro, sección 3).

---

## 1. Situación actual

### 1.1. Cuotas

- Los recibos mensuales los genera la web el día 1 (Socios → Recibos, `sulayr_receipts`). En noviembre de 2026: 45 pendientes (1.776,50 €) y 1 «no aplica».
- (Situación al escribir la spec; el club ya no usa SportEasy, sección 16.3.) Los socios pagan por SportEasy, que solo se usa para cobrar. Un gestor apunta cada pago a mano en el recibo, con su medio: SportEasy, Bizum, efectivo, transferencia o monedero (`Receipts::add_payment`).
- Un recibo pendiente pasa a verse como «impagado» el día 20 (`limit_date`). Ese día el gestor puede aplicar la penalización de 2 € (D46).
- Stripe se eliminó el 11 de noviembre de 2026 (D57 de la spec de altas).

### 1.2. Tienda

- WooCommerce 11.2.2 con el catálogo de equipación en PROD (spec de la tienda online). Checkout clásico (shortcode), HPOS activo, compra como invitado permitida.
- Único medio de pago activo: transferencia bancaria (`bacs`). Los pedidos quedan «en espera» hasta que el club confirma el ingreso.
- La página «Política de devoluciones y reembolsos» está configurada en WooCommerce como página de términos y de devoluciones (comprobado el 17 de noviembre de 2026 con la copia de PROD en local).

### 1.3. TPV virtual

Respuesta del banco del 17 de noviembre de 2026:

- Permite pago por referencia con cobros iniciados por el comercio (**pagos MIT**). Hay que pedir que los activen. Sin coste adicional.
- 0,70 % por operación con tarjeta nacional, 2 % internacional, 5 € al mes de mantenimiento (no lo rebajan). Sin cuota de alta ni permanencia.
- Las devoluciones de cobros rechazados no tienen coste. Lo cobrado se abona en cuenta al día siguiente.
- Sin Bizum por ahora.
- La instalación la hace un técnico de Redsys, que contacta con la persona del club que se indique. Él da el entorno de pruebas, las credenciales y el manual.
- Un único terminal para cuotas y tienda.

Respuesta del banco del 23 de noviembre de 2026:

- El TPV virtual está dado de alta. Redsys mandará un email para empezar las pruebas.
- El módulo de Redsys para WooCommerce no gestiona pagos recurrentes: sirve para la tienda (C3). Las cuotas van con integración propia y tokenización MIT, como prevé esta spec.
- Documentación: [módulos de pago](https://pagosonline.redsys.es/desarrolladores-inicio/documentacion-tipos-de-integracion/modulos-pago/) y [tokenización MIT](https://pagosonline.redsys.es/desarrolladores-inicio/documentacion-funcionalidades-avanzadas/tokenizacion/tokenizacion-mit/). El módulo (Pasarela Unificada v2.1.5) está instalado en `wp-content/plugins/redsyspur/`; su manual y las condiciones de uso están en la web de Redsys y en los emails del banco (los PDF y el zip se quitaron del repositorio el 4 de diciembre de 2026). Dos de los PDF están protegidos y solo se abren con Microsoft Office.

---

## 2. Objetivos y alcance

### 2.1. Objetivos

- Cada socio guarda su tarjeta una vez. Cada mes la web cobra su recibo sola, después de que un gestor apruebe el cobro.
- Cada cobro queda apuntado en el recibo en cuanto el banco lo confirma, sin trabajo manual.
- Los fallos se reintentan y se avisan solos. El gestor solo atiende excepciones.
- Los pedidos de la tienda se pagan con tarjeta al momento.
- Dejar de cobrar cuotas por SportEasy.

### 2.2. Fuera de alcance

- Bizum (el banco no lo ofrece).
- Devoluciones desde la web (C24).
- Cobro con tarjeta en el formulario público de alta (C20).
- Contabilidad del club.
- El texto legal de autorización de cargos y de protección de datos lo aprueba el club ([PRIORIDADES.md](../PRIORIDADES.md), punto 5). Esta spec solo fija dónde aparece. Los borradores están en [SPEC-PROTECCION-DE-DATOS.md](SPEC-PROTECCION-DE-DATOS.md), sección 4, y son los textos por defecto de los ajustes.

### 2.3. Por qué TPV y no SEPA ni Stripe

Valoración de octubre de 2026, el mes con más deportistas: 47 deportistas y 1.626,58 € a cobrar.

| Opción | Coste anual aprox. | Automatización | Comentario |
|---|---|---|---|
| SportEasy (actual) | 182,49 € (3,96 €/deportista/año; 46 deportistas) | Solo cobros | La diferencia con el TPV es de unos 20 € al año |
| TPV virtual | 160–196,80 € | Casi total | 0,70 % tarjetas nacionales, 5 €/mes |
| Domiciliación SEPA (norma 19) | 181 € + 0,60 €/devolución | Parcial | Fichero manual cada mes, mandatos firmados, devoluciones días después |
| Stripe | Más del doble que el TPV | Total | 1,5 % + 0,25 € por cobro |

La diferencia de dinero es pequeña. El motivo para el TPV es el tiempo de gestión: tarjeta guardada una vez, cobro automático y pagos apuntados solos. A partir de unos 60 socios el TPV sale claramente más barato. El club asume la comisión: el socio paga el importe del recibo.

---

## 3. Decisiones del club

Cerradas con el club el 17 de noviembre de 2026. C2, C5, C9, C12, C13, C17, C22 y C28 a C30 salieron como propuestas y el club las confirmó el mismo día.

### Alcance

| # | Decisión |
|---|---|
| C1 | Una spec con dos ámbitos: tienda (parte A) y cuotas (partes B a D). Comparten terminal y credenciales. |
| C2 | Un único terminal Redsys para cuotas y tienda. Separarlos se valorará más adelante. |

### Tienda

| # | Decisión |
|---|---|
| C3 | La tienda cobra con el **módulo oficial de Redsys para WooCommerce** (gratuito), sin programar. Se activa en cuanto haya credenciales, sin esperar a las cuotas. |
| C4 | En la tienda solo se paga con tarjeta. La transferencia bancaria se desactiva. Los pedidos ya hechos por transferencia siguen como están. |
| C5 | Antes de activar el pago con tarjeta, debe haber una página de condiciones de venta y devoluciones configurada como página de términos de WooCommerce. Hecho: «Política de devoluciones y reembolsos». |

### Medio de cobro del socio

| # | Decisión |
|---|---|
| C6 | Guardar la tarjeta es obligatorio, con excepciones. Cada socio tiene un campo **«Medio de cobro»**: «Tarjeta (TPV)» u «Otro medio». Solo los de «Tarjeta (TPV)» entran en el cobro automático. |
| C7 | Los de «Otro medio» pagan como hoy (Bizum, efectivo, transferencia…, apuntado por un gestor) y no reciben emails de cobro (D52 sigue para ellos). También pueden pagar con tarjeta desde Mis recibos. |
| C8 | Un ajuste fija el medio de cobro de las altas nuevas. Durante el piloto es «Otro medio»; al arrancar con todos pasa a «Tarjeta (TPV)». |
| C9 | El cambio de medio de cobro lo hace un gestor desde la ficha del socio y queda en el registro de cambios (D58). |

### Tarjeta

| # | Decisión |
|---|---|
| C10 | La web nunca ve ni guarda datos de tarjeta. El socio los mete en la página de Redsys; la web guarda solo la referencia que devuelve Redsys, la tarjeta enmascarada y la caducidad. |
| C11 | El socio guarda la tarjeta de dos formas desde Mis recibos: pagando con tarjeta cualquier recibo pendiente, o con el botón «Guardar tarjeta» sin pagar nada (validación sin importe), si el técnico de Redsys confirma que se puede. |
| C12 | Al guardar la tarjeta, el socio marca una casilla obligatoria de autorización de cargos recurrentes. Se guarda como consentimiento con versión y fecha (tabla de consentimientos de la spec de altas). Si es menor, puede aceptarla el tutor (D6, D10). |
| C13 | Una tarjeta activa por socio. Guardar otra sustituye a la anterior. El socio puede quitar su tarjeta: si su medio de cobro es «Tarjeta (TPV)», se avisa al club. |
| C14 | Al hacerse efectiva la baja, se borra la referencia de la tarjeta. Si quedan recibos pendientes, se intentan cobrar antes. Recibos y transacciones se conservan con el plazo de antiguos socios (D36, 6 años). |

### Cobro mensual

| # | Decisión |
|---|---|
| C15 | Los recibos se siguen generando el día 1 (D39). El cobro con tarjeta es el **día 5**. Los dos días son configurables. |
| C16 | El cobro necesita aprobación: un gestor pulsa **«Aprobar cobro de <mes>»** después de revisar los recibos. Si se aprueba antes del día de cobro, se cobra ese día. Si se aprueba después, se cobra al momento. Si el día de cobro llega sin aprobar, no se cobra nada y se avisa al email del club. |
| C17 | Entran en el cobro los recibos del mes en estado pendiente o parcial, de socios con medio «Tarjeta (TPV)» y tarjeta activa. Se cobra lo pendiente (total menos pagos ya apuntados). No entran los recibos «no aplica», anulados ni pagados, ni los de meses anteriores. |
| C18 | El monedero no se descuenta solo. Lo usa el socio desde Mis recibos (sección 18) o lo apunta un gestor, como hasta ahora (D47). |
| C19 | Si falla un cobro: email al socio con enlace para pagar o cambiar la tarjeta y **2 reintentos**, a los 3 y a los 6 días. Tras el último fallo se avisa al club. La penalización del día 20 no cambia (D46). |

### Altas y pagos manuales

| # | Decisión |
|---|---|
| C20 | El socio nuevo paga su primer recibo (matrícula y parte proporcional) con tarjeta desde Mis recibos. El email de bienvenida lleva el enlace. Así guarda la tarjeta y desde el mes siguiente se le cobra solo. Si no paga, sigue el flujo normal de impagados. |
| C21 | Cualquier socio puede pagar con tarjeta cualquier recibo propio pendiente desde Mis recibos, tenga el medio de cobro que tenga. |
| C22 | Un gestor puede lanzar «Cobrar con la tarjeta guardada» en un recibo concreto (p. ej. uno generado después de aprobar el cobro del mes o tras un reingreso). |

### Avisos

| # | Decisión |
|---|---|
| C23 | Emails al socio con medio «Tarjeta (TPV)», con textos editables en Socios → Ajustes: aviso previo al aprobar el cobro (importe, desglose y día de cargo); cobro realizado (con enlace al recibo); cobro fallido (con enlace para pagar o cambiar la tarjeta); tarjeta a punto de caducar (30 días antes). Si es menor, también al tutor (D6). |

### Devoluciones

| # | Decisión |
|---|---|
| C24 | Las devoluciones se hacen en el portal de comercio de Redsys. En la web, el gestor borra el pago con motivo o lo pasa al monedero, con las herramientas que ya existen. |

### Arranque

| # | Decisión |
|---|---|
| C25 | Piloto real de un mes con un grupo de socios que **no** son de la junta. El gestor les pone el medio «Tarjeta (TPV)». El resto sigue con SportEasy. |
| C26 | Tras el piloto, todos los socios pasan a «Tarjeta (TPV)» a la vez, salvo las excepciones. Quien no tenga tarjeta guardada el día de cobro paga desde Mis recibos. Se deja de cobrar por SportEasy. |
| C27 | Sin fecha objetivo: el piloto empieza cuando todo esté probado en el entorno de pruebas de Redsys. |

### Permisos y seguridad

| # | Decisión |
|---|---|
| C28 | Aprobar el cobro, cobrar un recibo concreto y cambiar el medio de cobro requieren `sulayr_manage_members` (administrador y gestor de socios). El deportista solo ve y paga sus recibos y gestiona su tarjeta. |
| C29 | Las credenciales de Redsys (comercio, terminal, clave SHA-256, clave SHA-512 de la tienda y entorno de pruebas o real) van en `wp-config.php`, nunca en la base de datos ni en el repositorio. También las del módulo de la tienda: el plugin del club sustituye con un filtro los valores que el módulo guarda en sus ajustes por los de `wp-config.php`. Así una copia de la base de datos de PROD en local nunca lleva la clave real ni cobra de verdad. |
| C30 | Cada cobro y cada cambio de tarjeta queda en el registro de cambios del socio (D58). |

---

## 4. Modelo de datos

### 4.1. Ficha del socio

Meta de usuario `sulayr_charge_method`: `tpv` u `otro`. Si no existe, vale el ajuste de altas nuevas (C8). En la ficha de wp-admin aparece junto al estado del socio, con el estado de su tarjeta (enmascarada, caducidad, fecha de alta).

### 4.2. Tablas nuevas

Con el prefijo de blog 1 y en `MembersSchema` (sube la versión del esquema). Importes en euros con 2 decimales, como `sulayr_receipts`.

| Tabla | Contenido |
|---|---|
| `sulayr_payment_cards` | Tarjetas: usuario, referencia de Redsys (`Ds_Merchant_Identifier`), identificador de la operación inicial (`Ds_Merchant_Cof_Txnid`), tarjeta enmascarada, caducidad (AAMM), estado (`activa`, `sustituida`, `quitada`, `caducada`, `borrada`), creada, cerrada. Al borrarse (C14) se vacían la referencia y el identificador; la fila queda para el histórico. |
| `sulayr_tpv_transactions` | Cada operación enviada a Redsys: recibo (o 0 si es validación), usuario, `Ds_Order`, tipo (`registro`, `pago_manual`, `recurrente`, `reintento`, `validacion`), intento, importe, estado (`enviada`, `autorizada`, `denegada`, `error`), `Ds_Response`, código de autorización, respuesta sin datos sensibles (JSON), pago del recibo creado, creada, actualizada. `Ds_Order` único. |

### 4.3. Opciones

- `sulayr_tpv_charges`: por mes (`AAAA-MM`), quién aprobó, cuándo, día de cobro y resumen del lote (cobrados, fallidos, sin tarjeta).
- Ajustes nuevos en Socios → Ajustes: día de cobro (5), días de reintento (3 y 6), medio de cobro de altas nuevas, días de aviso de caducidad (30), textos de los emails de C23, texto y versión de la autorización de cargos recurrentes (C12).

### 4.4. Medio de pago

`Receipts::add_payment` gana el medio fijo `tpv` («Tarjeta (TPV)»), como `monedero`: no es editable en los ajustes y solo lo apunta la web cuando Redsys autoriza un cobro. El pago guarda el `Ds_Order` en la nota y el autor es el usuario del sistema (0) o el socio si pagó desde Mis recibos.

---

## 5. Integración con Redsys

Los nombres de parámetros son los de la documentación pública de Redsys. El pago por redirección guardando la tarjeta y el cobro MIT por REST se probaron en su entorno de pruebas el 23 de noviembre de 2026 (sección 11.3).

### 5.1. Pago con el socio delante (redirección)

Lo usan el pago desde Mis recibos (C20, C21) y la validación sin importe (C11).

1. La web crea la transacción y manda al socio a la página de Redsys con la firma HMAC SHA-256. Pide guardar la tarjeta con `DS_MERCHANT_IDENTIFIER=REQUIRED`, `DS_MERCHANT_COF_INI=S` y `DS_MERCHANT_COF_TYPE=R`. El socio se autentica con su banco (3D Secure).
2. Redsys avisa a la URL de notificación de la web (`DS_MERCHANT_MERCHANTURL`, por HTTPS) con el resultado, la referencia, el `Ds_Merchant_Cof_Txnid` y la caducidad.
3. La web verifica la firma. Si está autorizada (`Ds_Response` de 0000 a 0099): apunta el pago en el recibo con medio `tpv` y guarda la tarjeta (sustituye la anterior).
4. El socio vuelve a Mis recibos con un aviso de pago hecho o fallido. La página de vuelta **no** apunta nada: solo la notificación lo hace.

### 5.2. Cobro sin el socio (MIT)

Lo usan el cobro mensual, los reintentos y el cobro de un recibo concreto (C22).

1. Llamada a la API REST de Redsys con la referencia guardada, `DS_MERCHANT_DIRECTPAYMENT=true`, `DS_MERCHANT_EXCEP_SCA=MIT`, `DS_MERCHANT_COF_INI=N`, `DS_MERCHANT_COF_TYPE=R` y el `DS_MERCHANT_COF_TXNID` guardado.
2. La respuesta llega en la misma llamada. La web apunta el pago o el fallo.
3. Si no hay respuesta (tiempo agotado o error de red), la transacción queda `enviada` y no se reintenta sola hasta consultar su estado en Redsys. Nunca se lanza otro cobro sobre un recibo con una transacción `enviada`.

### 5.3. Detalles

- **`Ds_Order`:** 12 caracteres, los 4 primeros numéricos: `AAMM` + `Q` + id de la transacción con ceros a la izquierda (7 cifras). La letra evita choques con los pedidos de la tienda, que usan el mismo terminal (C2).
- **Importe:** en céntimos y moneda 978 (euro).
- **Firma:** HMAC SHA-256 con la clave del comercio, al enviar y al recibir.
- **Notificación:** endpoint REST propio (`/wp-json/sulayr/v1/redsys`). Idempotente: si la transacción ya está cerrada, responde y no hace nada.
- **Código:** un cliente de Redsys propio en el plugin (`src/Modules/Payments/`), compatible con PHP 7.4. La tienda no lo usa (C3).

---

## 6. Ciclo mensual

| Día | Qué pasa |
|---|---|
| 1 | Se generan los recibos (como hoy). |
| 1 a 4 | El gestor revisa: recibos desfasados, pagos con monedero, excepciones. Pulsa «Aprobar cobro». Cada socio con medio «Tarjeta (TPV)» recibe el aviso previo (C23). Desde la aprobación, el socio puede pagar todo o parte con su monedero (sección 18). |
| 5 | La tarea diaria cobra los recibos aprobados (C17). Email de cobro realizado o fallido. |
| 8 y 11 | Reintentos de los fallidos (C19). Tras el último, aviso al club. |
| 20 | Día límite: impagado y penalización, como hoy (D46). |

### 6.1. Pantalla «Aprobar cobro»

En Socios → Recibos, para el mes en curso:

- Resumen: número de recibos e importe que se cobrarán, socios con medio «Tarjeta (TPV)» sin tarjeta activa o con la tarjeta caducada, recibos desfasados (D40).
- Los recibos desfasados se avisan, pero no bloquean: el gestor decide si los regenera antes.
- Botón «Aprobar cobro de <mes>», con confirmación. Una vez aprobado se puede anular la aprobación mientras no haya empezado el cobro.

### 6.2. Tarea diaria

Se amplía la tarea diaria de la spec de altas (`MembersDailyTask`):

- Día de cobro con el mes aprobado: cobra los recibos. Uno por uno, con bloqueo para que dos ejecuciones no cobren a la vez y comprobando antes de cada cargo que el recibo sigue con importe pendiente.
- Días de reintento: reintenta los fallidos que sigan pendientes.
- Avisa de las tarjetas que caducan en 30 días (una vez por tarjeta) y marca como caducadas las vencidas.
- Borra las referencias de los socios cuya baja se hizo efectiva (C14).
- Día de cobro sin aprobar: avisa al club una vez.

WP-Cron depende de las visitas. En PROD se usa una tarea cron del servidor que llama a `wp-cron.php` de los dos sitios cada 5 minutos, con `DISABLE_WP_CRON` en `wp-config.php`.

---

## 7. Mi cuenta

En la pestaña «Mis recibos» (20.8 de la spec de altas):

- Botón «Pagar con tarjeta» en cada recibo pendiente o parcial (C21), salvo que tenga una transacción en curso.
- «Pagar con tu monedero» en los recibos que lo admitan, si el socio tiene saldo (sección 18).
- Bloque «Mi tarjeta»: tarjeta enmascarada y caducidad, «Cambiar tarjeta» (guardar otra, C11 y C13) y «Quitar tarjeta» (discreto, dentro del desplegable «Dejar de pagar con tarjeta»; sección 17). Si no tiene, «Guardar tarjeta», con la casilla de autorización (C12).
- Si el medio de cobro es «Tarjeta (TPV)», texto con el día de cobro del mes y aviso si no hay tarjeta activa.

La pestaña «Mis cuotas» muestra el medio de cobro.

---

## 8. Tienda

Parte A. Sin código propio.

1. Comprobar que la versión del módulo oficial de Redsys para WooCommerce funciona con la versión de PHP de PROD y con WooCommerce 11.
2. Instalar y configurar con las credenciales de pruebas. Probar pago autorizado, denegado y cancelado. Comprobar que el pedido pasa a «procesando» y que el CSV de Inverse y el nombre del tritraje no cambian.
3. Añadir el filtro de C29 para que el módulo lea las credenciales de `wp-config.php`. Los nombres de sus ajustes se ven al instalarlo.
4. Pasar a las credenciales reales, desactivar la transferencia (C4) y hacer una compra real pequeña.
5. Actualizar `club-triatlon-sulayr/MANUAL-TIENDA.md` y `docs/club/tienda-online/guia-tienda-sulayr.html`.

Si el módulo oficial no sirve en PROD, se valora una pasarela propia con el cliente de la sección 5 antes de seguir.

Pasos 1 a 3 hechos en local el 1 de diciembre de 2026 y el 2 probado en staging ese día (sección 14). Los pasos 4 y 5 van con el paso a producción.

---

## 9. Entrega por partes

| Parte | Contenido | Requisito |
|---|---|---|
| A | Tienda con tarjeta (sección 8). | Credenciales de pruebas. |
| B | Tablas, cliente Redsys, URL de notificación, pago y guardado de tarjeta desde Mis recibos, validación sin importe, medio de cobro en la ficha, consentimiento, emails de bienvenida con enlace (C20). | Credenciales de pruebas y pagos MIT activados. |
| C | Aprobar cobro, cobro mensual, reintentos, cobro de un recibo concreto, avisos, caducidad, baja (C14). | Parte B. |
| D | Piloto con socios que no son de la junta (C25), un mes; luego arranque con todos (C26) y retirada de SportEasy de los medios de pago. | Parte C en PROD con credenciales reales. Código en PROD el 1 de diciembre de 2026; bloqueada hasta que CBNK active «Tarjeta en Archivo» en el terminal real (sección 16). |

### 9.1. Criterios de aceptación

Parte A:

1. Un pedido pagado con tarjeta en pruebas queda «procesando» con el pago apuntado.
2. Un pago denegado o cancelado deja el pedido «pendiente de pago» y no reduce el stock más allá de lo que hace hoy WooCommerce.
3. En PROD, el checkout solo ofrece tarjeta y muestra la casilla de condiciones.

Parte B:

4. Un socio paga un recibo pendiente desde Mis recibos: el recibo queda pagado con medio «Tarjeta (TPV)» y su tarjeta aparece en «Mi tarjeta».
5. Una notificación repetida o con firma falsa no crea pagos.
6. Volver a la web sin que llegue la notificación no apunta el pago.
7. Guardar otra tarjeta sustituye a la anterior. Quitarla avisa al club si su medio es «Tarjeta (TPV)».
8. Sin la casilla de autorización no se puede guardar la tarjeta, y el consentimiento queda con versión y fecha.

Parte C:

9. Sin aprobación, el día de cobro no se cobra nada y el club recibe el aviso.
10. Con aprobación, se cobran solo los recibos de C17 y por lo pendiente. Un socio con medio «Otro medio» no recibe ningún cargo ni email.
11. Ejecutar la tarea dos veces el mismo día no cobra dos veces.
12. Un cobro denegado se reintenta los días 8 y 11; tras el último, el club recibe el aviso.
13. El socio recibe el aviso previo, el de cobro realizado o fallido y el de caducidad.
14. Al hacerse efectiva una baja, la referencia de la tarjeta queda vacía.

---

## 10. Preguntas abiertas

**Al técnico de Redsys**

- [x] Activar los pagos MIT (pago por referencia, COF) en el terminal. En el entorno de pruebas el terminal del club ya los acepta (24 de noviembre de 2026, sección 11.2). El banco confirmó que están activos también en real (club, 1 de diciembre de 2026); se comprueba en PROD con una tarjeta de la junta, devolviendo el cargo ([pago-online/despliegue-prod.md](pago-online/despliegue-prod.md)).
- [x] Credenciales del entorno de pruebas del club. Llegaron por email el 24 de noviembre de 2026: comercio 186032504, terminal 001. La clave de pruebas es la pública de Redsys; la real sale del portal al pasar a producción. Están en `wp-config.php` local (C29). Las URL y los parámetros de la API REST ya están confirmados con la documentación pública y el entorno de pruebas (sección 11.3).
- [x] ¿Permite una operación de validación sin importe para guardar o cambiar la tarjeta (C11)? Sí (confirmado por el club el 1 de diciembre de 2026).
- [x] ¿Hay comisión mínima o fija por operación además del 0,70 %? No. Solo los 5 € al mes de mantenimiento y el 0,70 % de cada operación (confirmado por el club el 1 de diciembre de 2026).
- [ ] ¿Cómo se consulta el estado de una operación sin respuesta (5.2, paso 3)? El módulo de Redsys usa una API de consultas aparte (`apis.redsys.es/.../operation/search`) con un `RedsysClientId` y un `RedsysClientSecret` propios, sin entorno de pruebas. Hay que pedirlos. **Aplazada** por el club el 1 de diciembre de 2026: de momento se queda el cierre a mano por un gestor tras mirar la operación en el portal de Redsys (sección 12.2).
- [x] ¿Hace falta `DS_MERCHANT_COF_INI=N` en los cobros MIT? No es obligatorio: la documentación no lo pide y el entorno de pruebas acepta el cobro con él y sin él (sección 11.2). La web lo sigue mandando (§5.2). Cerrada el 1 de diciembre de 2026.

**Al club**

- [x] Persona de contacto para el técnico de Redsys: Carlos García. Datos enviados al banco por email el 17 de noviembre de 2026.
- [x] Firma del contrato del TPV: hecha (confirmado por el club el 23 de noviembre de 2026).
- [x] Texto de la autorización de cargos recurrentes (C12): aprobado por la junta el 1 de diciembre de 2026 (texto completo de [SPEC-PROTECCION-DE-DATOS.md](SPEC-PROTECCION-DE-DATOS.md) §4.1 y casilla corta de la sección 15).
- [ ] Socios del piloto (C25): preseleccionados por el club (1 de diciembre de 2026). Se les pone el medio «Tarjeta (TPV)» después del despliegue en PROD.
- [ ] Credenciales reales del TPV: pedidas por el club el 1 de diciembre de 2026.
- [x] PROD usa PHP 8.5.13 desde el 12 de diciembre de 2026, igual que staging (antes, 8.2). El club comprobó PROD ese día. Tarea cron del servidor y `DISABLE_WP_CRON` configurados y funcionando en PROD (6.2), comprobado el 17 de noviembre de 2026.

**Respuestas del banco** (28 de octubre al 23 de noviembre de 2026)

- [x] Pago por referencia con cobros iniciados por el comercio: sí, pagos MIT, a pedir, sin coste adicional.
- [x] Cuota de alta: no. Permanencia: no.
- [x] Rebaja de los 5 €/mes: no.
- [x] Bizum: no lo tienen de momento.
- [x] Comisión mínima o fija por operación: no hay (1 de diciembre de 2026, ver arriba).
- [x] Entorno de pruebas y manual: los da el técnico de Redsys al activar el servicio.
- [x] TPV virtual dado de alta (23 de noviembre de 2026). El módulo de WooCommerce no hace pagos recurrentes; las cuotas, con integración propia por tokenización MIT (sección 1.3).
- Devoluciones de cobros rechazados sin coste. Abono en cuenta al día siguiente. Para contratar piden la URL del club (`https://clubtriatlonsulayr.com/`).

---

## 11. Parte B: implementación

Rama `pago-online-parte-b`, empezada el 17 de noviembre de 2026. Se avanza con lo que no necesita al banco mientras llegan el contrato y las credenciales de pruebas.

### 11.1. Paso B1: base sin conexión con Redsys

Hecho el 17 de noviembre de 2026 y probado en local (`72ab9dd6d`).

| Pieza | Código | Qué hace |
|---|---|---|
| Credenciales (C29) | `Payments\Redsys\RedsysConfig` | Lee `SULAYR_REDSYS_MERCHANT_CODE`, `SULAYR_REDSYS_TERMINAL`, `SULAYR_REDSYS_SECRET_KEY` y `SULAYR_REDSYS_ENVIRONMENT` de `wp-config.php`, y `SULAYR_REDSYS_SHOP_SECRET_KEY` (clave SHA-512, solo para la tienda, `shop_secret_key()`). `SULAYR_REDSYS_FEES_PAUSED` (true) pone en pausa el pago de cuotas sin tocar la tienda (`CardPayments::is_paused()`): se añadió en PROD el 1 de diciembre de 2026 porque el terminal real daba SIS0298 (sin «Tarjeta en Archivo»). Solo `live` exacto usa el entorno real; cualquier otro valor es pruebas. Una clave que no es base64 de 24 bytes cuenta como sin credenciales (`has_valid_key()`); antes daba un error fatal al recibir un aviso (staging, 25 de noviembre de 2026). URLs públicas de Redsys, a confirmar con el manual. |
| Firma (§5.3) | `Payments\Redsys\RedsysSignature` | HMAC SHA-256 con la clave derivada por 3DES del pedido. Comprueba firmas en base64 normal y «URL» con `hash_equals`. |
| Pedido e importes (§5.3) | `Payments\Redsys\RedsysOrder` | `Ds_Order` = `AAMM` + `Q` + id con 7 cifras; céntimos; `Ds_Response` de 0000 a 0099 = autorizada. |
| Tablas (§4.2) | `MembersSchema` versión 5 | `sulayr_payment_cards` y `sulayr_tpv_transactions`. `ds_order` admite NULL hasta que se conoce el id, con índice único. |
| Operaciones | `Payments\TpvTransactions` | Crea la operación «enviada» y le pone su `Ds_Order`. No crea otra sobre un recibo con una «enviada». `close()` solo cierra una «enviada» (notificación idempotente) y guarda la respuesta sin referencia, `Cof_Txnid`, firma ni número de tarjeta. |
| Tarjetas (C10, C13, C14) | `Payments\PaymentCards` | Una activa por socio; guardar otra la sustituye; quitar dispara `sulayr_payment_card_removed` (para avisar al club, C13); la baja vacía referencia e identificador de todas las filas. Enmascara siempre a `**** 1234`. Cada cambio va al registro con el área `tarjeta` (C30). |
| Medio de cobro (C6 a C9, §4.1) | `Payments\ChargeMethod`, `MemberFields` | Meta `sulayr_charge_method`. Vacío sigue el ajuste, así el cambio de C26 es solo cambiar el ajuste. En la ficha, con la tarjeta guardada debajo. El cambio queda en el registro. |
| Medio de pago (§4.4) | `Receipts::METHOD_TPV`, `Receipts::add_tpv_payment()` | «Tarjeta (TPV)» fijo. `add_payment()` lo rechaza: solo lo apunta el pago online, con el `Ds_Order` en la nota y autor 0 o el socio. |
| Autorización (C12) | `MemberConsents::RECURRING_CHARGES` | Tipo `cargos_recurrentes`, fuera del formulario de alta. Texto y versión en Socios → Ajustes → Consentimientos, con el borrador de SPEC-PROTECCION-DE-DATOS §4.1. |
| Ajustes (§4.3) | `MemberSettings`, pestaña «Pago con tarjeta» | Medio de cobro por defecto, día de cobro (5), reintentos (3 y 6), aviso de caducidad (30) y la información de protección de datos junto a la casilla. |

Pruebas: 12 tests PHPUnit nuevos (`tests/Unit/RedsysTest.php`, 97 en total en verde). La firma esperada se calculó aparte con la línea de comandos de openssl y la clave pública de pruebas de Redsys. 36 comprobaciones con WordPress en `tests/wp/check-pagos.php`, en verde. `check-ranking.php` sigue en verde.

### 11.2. Paso B2: pago desde Mis recibos

Hecho el 17 de noviembre de 2026 y probado en local con notificaciones simuladas, firmadas con la clave pública de pruebas de Redsys.

| Pieza | Código | Qué hace |
|---|---|---|
| Petición (§5.1, paso 1) | `Payments\Redsys\RedsysRequest` | Campos firmados del formulario de Redsys: importe en céntimos, `Ds_Order`, URLs de notificación y de vuelta, y `DS_MERCHANT_IDENTIFIER=REQUIRED`, `COF_INI=S`, `COF_TYPE=R` para guardar la tarjeta. |
| Notificación (§5.1, pasos 2 y 3) | `Payments\Redsys\RedsysNotification` | Solo acepta una notificación con versión `HMAC_SHA256_V1`, firma válida y el código de comercio propio. Decodifica los valores que Redsys manda codificados para URL. |
| Servicio | `Payments\CardPayments` | `start()`: recibo propio con pendiente, autorización obligatoria (C12, se guarda con versión y quién la da), operación «enviada» y campos para Redsys. `handle_notification()`: idempotente; cierra la operación antes de apuntar nada, así dos notificaciones a la vez no crean dos pagos. Ruta `POST /wp-json/sulayr/v1/redsys`, pública (la autentica la firma): 400 con firma no válida, 200 en lo demás. |
| Mi cuenta (§7) | `Payments\CardAccount`, ganchos `sulayr_receipts_account_top` y `sulayr_receipt_account_actions` en `ReceiptsAccount` | «Pagar X con tarjeta» en cada recibo pendiente o parcial, con la casilla de autorización, el selector «Lo autoriza» si hay tutor y la información de protección de datos. Página intermedia que envía el formulario al banco. Bloque «Mi tarjeta» con «Quitar tarjeta» (revoca la autorización y avisa al club si cobra con tarjeta, C13). Avisos al volver: la vuelta no apunta nada (criterio 6). |
| Mis cuotas | `FeesAccount` | Fila «Medio de cobro». |

Decisiones de implementación (no cambian la spec):

- **Sin credenciales no se ve nada de pago.** Con `SULAYR_REDSYS_*` vacías no salen los botones ni el bloque «Mi tarjeta», salvo que el socio ya tenga una tarjeta guardada.
- **Guardar o cambiar la tarjeta sin pagar (C11).** Hecho en la rama `pago-online-c11` el 1 de diciembre de 2026: botones «Guardar tarjeta» y «Cambiar tarjeta» en «Mi tarjeta» (sección 13). También se sigue guardando al pagar un recibo.
- **Pago abandonado.** Si el socio cierra la página del banco, Redsys no avisa y la operación se queda «enviada». Una operación de redirección deja de bloquear el recibo a los 30 minutos (`TpvTransactions::REDIRECT_TIMEOUT_MINUTES`). Si su notificación llega después, se procesa igual. Los cobros sin el socio (§5.2) bloquean siempre.
- **Cobro sin recibo pendiente.** Si un gestor apuntó el pago a mano mientras el socio pagaba, la operación queda autorizada pero sin pago en el recibo, y se avisa al club por email para que devuelva el cobro o lo pase al monedero (C24).
- **Importe distinto.** Si Redsys autoriza otro importe, no se apunta nada, la operación queda en «error» y se avisa al club.
- **Socio de baja.** Puede pagar sus recibos pendientes, pero no se pide la autorización ni se guarda su tarjeta (C14).

Pruebas: 8 tests PHPUnit nuevos (`tests/Unit/RedsysRedirectTest.php`, 105 en total en verde). `tests/wp/check-pagos.php` pasa de 36 a 73 comprobaciones, en verde y repetibles, sin dejar restos. Los emails se interceptan. Cubren los criterios 4, 5, 6 y 7 (la parte de quitar la tarjeta). La ruta REST responde 400 por HTTP en local con una firma falsa.

**Pruebas manuales en el navegador, hechas el 17 de noviembre de 2026 y correctas.** En local, con las credenciales públicas de pruebas de Redsys en `wp-config.php` (comercio genérico 999008881) y pagando en la página de pruebas de Redsys. Como Redsys no llega a un sitio local, sus avisos se simularon: se firmaron con la misma clave y se mandaron por HTTP a la ruta real.

1. Aspecto de Mis recibos (bloque «Mi tarjeta», casilla de autorización, información de protección de datos, botón de pago y avisos) en el móvil y en el escritorio.
2. Sin marcar la autorización no se puede pagar.
3. Cancelar en la página del banco: aviso de pago no completado y recibo pendiente.
4. Tarjeta denegada: aviso de pago no completado, recibo pendiente y la tarjeta guardada no cambia.
5. Quitar la tarjeta: aviso, registro en la ficha y email al club con medio «Tarjeta (TPV)» (C13).
6. Ficha en wp-admin: medio de cobro y tarjeta guardada. Con «Tarjeta (TPV)», Mis recibos muestra el día de cobro y Mis cuotas, el medio.
7. Socios → Ajustes: pestaña «Pago con tarjeta» y autorización de cargos. El día de cobro cambia el texto de la casilla.
8. Socios → Recibos: el pago sale como «Tarjeta (TPV)», ese medio no se ofrece en el pago manual, y borrar el pago con motivo devuelve el recibo a pendiente.
9. Socio con tutor: selector «Lo autoriza».

**Prueba de punta a punta, hecha el 23 de noviembre de 2026 y correcta.** El sitio local se expuso con un túnel temporal de Cloudflare (`cloudflared`, con la cabecera `Host` del sitio local) y la constante `SULAYR_REDSYS_NOTIFY_URL` de `wp-config.php` apuntando a él, sin tocar la base de datos. Un socio de prueba pagó un recibo de 1,23 € desde Mis recibos en el entorno de pruebas de Redsys, con el comercio genérico y la tarjeta de pruebas con 3DS. Redsys avisó él solo a `/wp-json/sulayr/v1/redsys` por el túnel: operación autorizada, recibo pagado con «Tarjeta (TPV)» y autor el socio, tarjeta guardada (referencia de 40 caracteres y `Cof_Txnid`) y autorización de cargos registrada. Después se paró el túnel, se quitó la constante y se borró el socio de prueba. Con las credenciales del club se repite igual.

**Prueba de punta a punta con el TPV del club, hecha el 24 de noviembre de 2026 y correcta.** Igual que la anterior, pero con el comercio 186032504 (terminal 001) en el entorno de pruebas y tres recibos de 1,23 € de un socio de prueba:

1. Pago desde Mis recibos con la tarjeta de pruebas y 3DS, marcando la autorización (`2611Q0000318`): autorizado. Redsys avisó él solo por el túnel: recibo pagado con «Tarjeta (TPV)» y autor el socio, tarjeta guardada (referencia de 40 caracteres, `Cof_Txnid` y caducidad) y autorización de cargos registrada.
2. Cobro MIT con la tarjeta guardada, `CardCharges::charge()` con la llamada real a la API REST (`2611Q0000319`): autorizado (0000). Recibo pagado con «Tarjeta (TPV)» y autor 0. **El terminal del club acepta los pagos MIT en pruebas.**
3. Venta denegada (`2611Q0000320`): en la autenticación 3DS se eligió fallar. Redsys la deniega con 184 y ofrece reintentar. Al cancelar ese reintento, la notificación final trae 9915 (cancelada por el usuario). La web deja la operación «denegada», el recibo pendiente y la tarjeta guardada sin cambios.

En Consultas > Operaciones del portal de pruebas salen las dos autorizadas, la denegada 184 y la cancelada. Con esto está hecho el paso 3 que pide el banco (una venta autorizada y una denegada). Después se paró el túnel, se quitó la constante y se borró el socio de prueba con sus recibos, operaciones, tarjeta y consentimientos.

**Pruebas en staging, 25 de noviembre de 2026, correctas.** Con el TPV del club en el entorno de pruebas, siguiendo [pago-online/despliegue-staging.md](pago-online/despliegue-staging.md). Redsys avisa a la web por la entrada `redsys-notify/`, que queda fuera de la contraseña de Hostinger. Antes, una clave mal copiada en `wp-config.php` daba un error fatal al recibir un aviso; corregido en `RedsysConfig::has_valid_key()`. Con un socio del piloto con medio «Tarjeta (TPV)» en su ficha y el ajuste por defecto en «Otro medio»:

1. Pago desde Mis recibos con 3DS y autorización: recibo pagado con «Tarjeta (TPV)» y tarjeta guardada.
2. Cobro con la tarjeta guardada desde el detalle del recibo: pagado, autor 0.
3. Venta denegada (falla la autenticación 3DS): recibo pendiente y tarjeta sin cambios.

4. Cobro mensual (sección 12): aprobado en Socios → Recibos y lanzado con `wp-cron.php`, igual que la tarea cron del servidor en PROD. Correcto.

Todas las operaciones aparecen en el portal de Redsys. El mismo día se cambió el texto de «Mi tarjeta» para cambiar de tarjeta: «paga tu próximo recibo» confundía a quien tiene medio «Tarjeta (TPV)», porque ese recibo se le cobra solo. El texto depende ahora de si hay un recibo pendiente que pagar y del medio de cobro (`CardAccount::change_card_text()`). También está subido a staging.

### 11.3. Paso B3: cobro con la tarjeta guardada

Hecho el 23 de noviembre de 2026 y probado en local y contra el entorno de pruebas de Redsys.

| Pieza | Código | Qué hace |
|---|---|---|
| Petición (§5.2, paso 1) | `Payments\Redsys\RedsysRequest::mit_body()` y `mit_params()` | JSON firmado para `trataPeticionREST` con la referencia, `DIRECTPAYMENT=true`, `EXCEP_SCA=MIT`, `COF_INI=N`, `COF_TYPE=R` y el `COF_TXNID` guardado (si lo hay). Sin URL de notificación: la respuesta llega en la misma llamada. |
| Respuesta (§5.2, paso 2) | `Payments\Redsys\RedsysRestResult` | Firmada: autorizada o denegada, verificada como una notificación y del mismo pedido. `{"errorCode": "SIS…"}`: rechazada, sin cargo. Lo demás (sin respuesta, HTTP distinto de 200, JSON roto, firma no válida, otro pedido o `SIS0051`, pedido repetido): desconocida. |
| Servicio | `Payments\CardCharges::charge( $receipt_id, $type, $attempt )` | Cobra lo pendiente de un recibo con la tarjeta activa (tipos `recurrente` y `reintento`). No cobra sin credenciales, sin tarjeta, con la tarjeta caducada, sin pendiente ni con una operación en curso. Un bloqueo de MySQL por recibo (`GET_LOCK`) evita que dos ejecuciones cobren a la vez. Envía con `wp_remote_post` (45 s). |
| Resultado | `CardPayments::apply()` | La lógica de la notificación, compartida: cierra la operación antes de apuntar nada, comprueba el importe y apunta el pago «Tarjeta (TPV)». En un cobro sin el socio el autor del pago es 0 (§4.4) y no se toca la tarjeta guardada. |
| Sin respuesta (§5.2, paso 3) | `TpvTransactions::note_unknown()` y `unresolved_charges()` | La operación sigue «enviada» con el motivo, bloquea el recibo y se avisa al club por email para revisarla en el portal de Redsys. |

Decisiones de implementación (no cambian la spec):

- **Error SIS = sin cargo.** Salvo `SIS0051` (pedido repetido), que puede venir de una primera petición que sí cobró: se trata como sin respuesta.
- **La API REST llama `Ds_CardNumber` a la tarjeta enmascarada** (la notificación, `Ds_Card_Number`). Se lee de las dos formas y ninguna se guarda en la respuesta de la operación.
- **Todavía no hay pantalla ni tarea que llame a `charge()`.** El cobro de un recibo concreto (C22), el cobro mensual y los reintentos son la parte C.

Pruebas:

- 9 tests PHPUnit nuevos (`tests/Unit/RedsysMitTest.php`, 114 en total en verde), uno con una respuesta real del entorno de pruebas de Redsys firmada por Redsys.
- `tests/wp/check-pagos.php` pasa de 73 a 96 comprobaciones, en verde y repetibles, con el envío HTTP simulado: autorizada, denegada y reintento, error SIS, importe distinto, sin respuesta, respuesta de otro pedido, `SIS0051`, bloqueo por otra ejecución y sin credenciales.
- **Entorno de pruebas de Redsys, 23 de noviembre de 2026**, con el comercio genérico 999008881:
  1. Pago por redirección con la tarjeta de pruebas y 3DS, pidiendo la referencia: autorizado. La vuelta a la web trae la referencia (40 caracteres), el `Cof_Txnid` y la caducidad, con firma `HMAC_SHA256_V1` válida.
  2. Cobro MIT por REST con esa referencia: autorizado (0000). También sin `COF_INI` y sin `COF_TXNID`.
  3. Con una referencia que no existe: `SIS0321`, rechazada sin cargo.
  4. De punta a punta en WordPress (`CardCharges::charge()` con `wp_remote_post` real): recibo pagado con «Tarjeta (TPV)», autor 0, y la respuesta guardada sin referencia ni tarjeta.
  5. Sin la autenticación 3DS no se puede guardar la tarjeta por REST: el emisor responde 0195.

### 11.4. Pendiente

- **Consulta de una operación sin respuesta.** Con la API de consultas de Redsys, que necesita credenciales propias (sección 10). Aplazada por el club el 1 de diciembre de 2026: un gestor la cierra a mano tras mirarla en el portal de Redsys (sección 12.2).
- ~~**C11.** «Guardar tarjeta» sin pagar~~: hecho en la sección 13.
- ~~Emails de C23~~ y ~~parte C~~: hechos en la sección 12.

---

## 12. Parte C: implementación

Rama `pago-online-parte-c`, creada el 23 de noviembre de 2026 desde `pago-online-parte-b`. No necesita nada del banco: se prueba con respuestas simuladas y con el entorno de pruebas de Redsys.

### 12.1. Paso C1: cobro mensual

Hecho el 23 de noviembre de 2026 y probado en local.

| Pieza | Código | Qué hace |
|---|---|---|
| Estado del mes (§4.3) | `Payments\MonthlyCharges`, opción `sulayr_tpv_charges` | Por `AAAA-MM`: quién aprobó y cuándo, día de cobro guardado al aprobar, avisos enviados, inicio y día del cobro, reintentos hechos y resumen de cada lote (cobrados, importe, fallidos, sin respuesta). |
| Aprobar (C16) | `MonthlyCharges::approve()` y `unapprove()` | Solo el mes en curso y con credenciales. Al aprobar se programa un evento único de WP-Cron (`sulayr_tpv_charge_now`): manda los avisos y, si ya pasó el día de cobro, cobra al momento. La aprobación se puede anular mientras no haya empezado el cobro. |
| Qué entra (C17) | `MonthlyCharges::eligible()` y `summary()` | Recibos del mes pendientes o parciales, de socios con medio «Tarjeta (TPV)», con tarjeta activa sin caducar y sin operación en curso. Se cobra lo pendiente. El resumen separa los que no tienen tarjeta, los desfasados y los que tienen un pago en curso. |
| Tarea (§6.2) | `MonthlyCharges::run()`, paso 7 de `MembersDailyTask` | Con un bloqueo de MySQL para el lote: (1) sin aprobar el día de cobro, aviso al club una vez; (2) aprobado, aviso previo a cada socio una vez; (3) el día de cobro o después, cobra cada recibo (`CardCharges`); (4) reintentos de los fallidos a los días configurados desde el cobro, uno por ejecución; tras el último, aviso al club con los que siguen sin cobrar; (5) bajas; (6) caducidad. Cada paso deja su marca en el estado: ejecutarla dos veces no cobra dos veces. |
| Reintentos (C19) | `MonthlyCharges::retryable()` | Recibos cuyo último cobro sin el socio fue denegado o rechazado (error SIS). Intentos 2 y 3, de tipo `reintento`. Los «sin respuesta» no se reintentan: bloquean el recibo. |
| Cobro de un recibo (C22) | `MonthlyCharges::charge_one()` | Cobra un recibo concreto y sigue la numeración de intentos. |
| Bajas (C14) | `MonthlyCharges::run()` | Socios de baja con referencia guardada: si cobran con tarjeta, se intenta cobrar lo pendiente de los meses con el cobro aprobado; después, `PaymentCards::erase_for_leave()`. |
| Caducidad (§6.2) | `PaymentCards::expire()`, `mark_expiry_notice()`; esquema 6 | Las vencidas pasan a «caducada» (queda en el registro). Las que caducan en los días del ajuste reciben un aviso, una vez por tarjeta (`expiry_notice_at`), solo si el socio cobra con tarjeta y no está de baja. |
| Emails (C23) | `Payments\ChargeNotices`, Socios → Ajustes → Emails | Aviso previo (importe, desglose de líneas y lo ya pagado, día de cargo), cobro realizado, cobro fallido (con la fecha del próximo intento o «no haremos más intentos») y tarjeta a punto de caducar. Al socio y al tutor si lo tiene. Textos editables con marcadores. Los avisos al club son fijos. |

Decisiones de implementación (no cambian la spec):

- **Fecha de los reintentos.** Se cuentan desde el día en que se cobró de verdad. Si se aprueba tarde, los reintentos de ese mes se mueven con el cobro. Cada mes es independiente: el siguiente se vuelve a cobrar el día del ajuste.
- **Email de cobro fallido en cada intento.** Dice cuándo será el siguiente o que no habrá más.
- **Aviso al club sin aprobar** solo si hay recibos que cobrar: durante el piloto, sin socios con tarjeta, no hay avisos vacíos.
- **Bajas (C14).** Solo se cobran los recibos de meses con el cobro aprobado, porque la aprobación es la revisión del gestor (C16).
- **Hoy.** `MonthlyCharges::today()` es la fecha del club; las comprobaciones la fijan con `use_today()`. `CardCharges` la usa para la caducidad.

### 12.2. Paso C2: pantallas

Hecho el 23 de noviembre de 2026 y probado en local.

| Pieza | Código | Qué hace |
|---|---|---|
| «Aprobar cobro» (§6.1) | `Payments\ChargesPanel`, gancho `sulayr_receipts_month_panel` en `ReceiptsPage` | En Socios → Recibos del mes en curso, con credenciales: cuántos recibos y qué importe se cobran y qué día, los desfasados, los socios con tarjeta como medio pero sin tarjeta válida, los que tienen un pago en curso y los cobros sin respuesta. Botón «Aprobar cobro de <mes>» con confirmación; aprobado, quién y cuándo, y «Anular la aprobación» mientras no haya empezado. Cobrado, tabla del cobro y de los reintentos. |
| Recibo (C22) | Gancho `sulayr_receipt_detail_payments` | Operaciones con tarjeta del recibo (fecha, pedido, tipo e intento, importe y resultado) y «Cobrar X con la tarjeta guardada» si hay tarjeta válida y nada en curso. |
| Tarea diaria | `MembersMenu` | «Ejecutar ahora» informa también de los cobros con tarjeta y los fallidos. |
| Cobro sin respuesta (§5.2, paso 3) | `CardCharges::resolve()`, en el detalle del recibo | Mientras no haya consulta automática, un gestor busca la operación en el portal de Redsys por el número de pedido y la cierra con lo que ve, con una nota obligatoria. «Cobrado»: la operación queda autorizada, se apunta el pago «Tarjeta (TPV)» con el gestor como autor y el socio recibe el email de cobro. «No cobrado»: la operación queda en «error», el recibo se desbloquea y entra en los reintentos. Solo para cobros sin el socio y una vez; quién la cerró y la nota quedan a la vista en las operaciones del recibo. |

Mis recibos ya tenía lo de la sección 7 desde el paso B2 (día de cobro y aviso sin tarjeta).

### 12.3. Pruebas

- `tests/wp/check-cobro-mensual.php`, nuevo: 38 comprobaciones, en verde y repetibles. Simula marzo de 2001 día a día con 8 socios de prueba y respuestas de Redsys firmadas: criterios 9 a 14, aprobación y anulación, avisos de caducidad, cobro de un recibo concreto y las pantallas.
- `check-pagos.php` pasa a 103 comprobaciones con el cierre a mano. `check-ranking.php` y los 114 tests PHPUnit siguen en verde.
- **Entorno de pruebas de Redsys, 23 de noviembre de 2026:** un socio de prueba con la tarjeta de pruebas guardada, aprobación y tarea del día de cobro: aviso previo, cobro autorizado (0000), recibo pagado y email de cobro realizado.

### 12.4. Pendiente

- **Consulta automática de un cobro sin respuesta** (sección 11.4). Aplazada el 1 de diciembre de 2026; se queda el cierre a mano de la sección 12.2.

Pantallas y emails revisados por el club en el navegador el 23 de noviembre de 2026.

---

## 13. C11: guardar o cambiar la tarjeta sin pagar

**Estado:** hecho en la rama `pago-online-c11` (sale de `pago-online-parte-c`) el 1 de diciembre de 2026, probado en local y en staging con el banco ese mismo día (13.3). En `staging`; no está en `main` ni en PROD.

El club confirmó el 1 de diciembre de 2026 que el terminal admite la validación sin importe. Es la misma operación de autorización por redirección (§5.1, `DS_MERCHANT_TRANSACTIONTYPE=0`) con `DS_MERCHANT_AMOUNT=0` y la petición de referencia (`IDENTIFIER=REQUIRED`, `COF_INI=S`, `COF_TYPE=R`). El entorno de pruebas de Redsys la acepta y enseña la pantalla de pago con 0,00 € (comprobado el 1 de diciembre de 2026 con el comercio del club; una petición mal formada da SIS0432).

### 13.1. Qué hay

| Qué | Dónde | Notas |
|---|---|---|
| Petición | `RedsysRequest::redirect_params()` | Admite importe 0 solo si se pide guardar la tarjeta. Negativo, o 0 sin guardarla, sigue dando error. |
| Servicio | `CardPayments::start_card_save()` | Operación `validacion` sin recibo e importe 0. Exige credenciales y la autorización de cargos (C12, se guarda con versión y quién la da). Un socio de baja no puede (C14). La notificación la procesa `apply()` como la de un pago: guarda la tarjeta (sustituye la anterior, C13) y no apunta ningún pago. Autorizada con un importe distinto de 0 → error y aviso al club, como en los pagos. |
| Mi cuenta → Mis recibos | `CardAccount::render_save_form()` | En «Mi tarjeta»: «Guardar tarjeta» si no tiene y «Cambiar tarjeta» si tiene, con la casilla de autorización, el selector del tutor y la información de protección de datos (compartidos con «Pagar con tarjeta» en `render_authorization()`). No sale sin credenciales ni a un socio de baja. Avisos al volver: «Tarjeta guardada: … No se ha cobrado nada», esperando al banco o no guardada. |
| Textos | `CardAccount`, `MemberSettings` | Los que decían «paga un recibo para guardar o cambiar la tarjeta» ahora remiten a los botones. Desaparece `change_card_text()` (sección 11.2). El texto por defecto del email «Tu tarjeta guardada caduca pronto» cambia, pero el guardado en Socios → Ajustes manda: hay que cambiarlo a mano al desplegar (13.3). |

### 13.2. Pruebas

- `tests/wp/check-pagos.php`: 121 comprobaciones (130 con las de L18 y L19 de la spec de protección de datos), en verde, con 18 nuevas de C11 (sin credenciales, sin autorización, de baja, parámetros con importe 0, notificación autorizada sin pago, repetida, denegada, cambio de tarjeta, importe distinto y los botones y avisos de Mis recibos). `check-cobro-mensual.php` y los 117 tests PHPUnit (3 nuevos), en verde.

### 13.3. Probado en staging (1 de diciembre de 2026)

Con el TPV del club en el entorno de pruebas, la tarjeta de pruebas `4548810000000003` y el 3DS simulado de Redsys, con un socio de prueba:

1. «Guardar tarjeta» sin tarjeta: Redsys enseña **0,00 €** y «Registrar Tarjeta» y autoriza (`2612Q0000011`, 344082). La notificación llega por `redsys-notify/` con importe 0 y trae referencia, `Cof_Txnid` y caducidad: tarjeta guardada, autorización de cargos registrada y ningún pago. Aviso «Tarjeta guardada: … No se ha cobrado nada».
2. Cobro con esa tarjeta: «Cobrar 42,00 € con la tarjeta guardada» en el recibo R-2026-0096 → pagado con «Tarjeta (TPV)» (`2612Q0000015`, MIT, 059335). Una tarjeta guardada sin pagar sirve para el cobro automático.
3. «Cambiar tarjeta»: otra validación de 0,00 € autorizada (`2612Q0000012`); la anterior pasa a `sustituida`.
4. Validación denegada en el 3DS: Redsys deniega (184) y ofrece reintentar; al pulsar «Cancelar», la web dice «No se ha guardado la tarjeta y no se ha cobrado nada» y la tarjeta anterior sigue.
5. L18: en `wp_sulayr_payment_cards`, la `sustituida` no tiene referencia ni `Cof_Txnid`; la `activa`, sí.
6. Todas las operaciones salen en el portal de Redsys. Ningún correo salió de staging (`[staging] Correo NO enviado`, también el de cobro realizado).

**Detalle encontrado: la tarjeta se ve sin sus últimos dígitos.** Redsys conoce la tarjeta enmascarada (el portal enseña `454881******0003`), pero su notificación no la trae, así que «Mi tarjeta» y el botón de cobro dicen «Tarjeta (cad. 12/49)» en lugar de «**** 0003 (cad. 12/49)». No afecta al cobro. Puede pasar también en los pagos de recibos (la sección 11.2 no lo anotó). Pendiente: ver en el portal de Redsys si se puede activar el envío de la tarjeta enmascarada en las notificaciones, o preguntarlo al banco.

### 13.4. Pendiente

1. Al desplegar en PROD: cambiar en Socios → Ajustes el texto del email «Tu tarjeta guardada caduca pronto» si está guardado («Guarda otra desde Mi cuenta → Mis recibos con el botón «Cambiar tarjeta». No se cobra nada.»). En staging, hecho el 1 de diciembre de 2026.
2. Los últimos dígitos de la tarjeta (13.3): el club lo deja para después del paso a producción (1 de diciembre de 2026).

---

## 14. Parte A: tienda con tarjeta

**Estado:** configurada y probada en local el 1 de diciembre de 2026, en la rama `pago-online-c11`, y en staging con el banco ese mismo día (14.3). En `staging`; no está en `main` ni en PROD.

### 14.1. Qué hay

| Qué | Dónde | Notas |
|---|---|---|
| Módulo | `wp-content/plugins/redsyspur/` | «Pasarela Unificada de Redsys para WooCommerce» 2.1.5, sin tocar. Ya estaba en el repositorio desde el paso B3. Funciona en local con WooCommerce 11.3 y PHP 8.4; PROD usa PHP 8.5.13 desde el 12 de diciembre de 2026 (antes, 8.2). Solo se activa la pasarela de redirección («Pagar con Tarjeta»); inSite y Bizum se quedan apagadas. |
| Credenciales (C29) | `Payments\ShopGatewayCredentials` | Sustituye al leerlos el comercio, el terminal, la clave y el entorno de los ajustes del módulo por las constantes `SULAYR_REDSYS_*`, también si el módulo aún no ha guardado ajustes. El módulo firma con `HMAC_SHA512_V2`: la clave es `SULAYR_REDSYS_SHOP_SECRET_KEY` (SHA-512 del portal), y sin ella la SHA-256 de las cuotas, que solo vale en pruebas (la clave genérica de Redsys es la misma para los dos algoritmos; en real son distintas, 1 de diciembre de 2026). Al guardar los ajustes, los vacía: la clave nunca llega a la base de datos. Sin constantes no toca nada. |
| Aviso en staging | `ShopGatewayCredentials::notify_url()`, `staging/redsys-notify/index.php` | Con `SULAYR_REDSYS_SHOP_NOTIFY_URL` (solo staging), el módulo pide a Redsys que avise a `redsys-notify/?tienda=1`, que pasa el aviso a `/?wc-api=WC_redsys` por fuera de la contraseña de Hostinger. Sin `?tienda`, la carpeta sigue pasando los avisos de cuotas a la ruta REST. |
| Ajustes del módulo | WooCommerce → Ajustes → Pagos → «Pagar con Tarjeta» | Activada, «Estado del pedido al verificarse el pago» = Procesando, nombre del comercio «Club Triatlón Sulayr». El resto, por defecto. Son datos de la base de datos: se repiten a mano en staging y en PROD. |

### 14.2. Comprobado en local (1 de diciembre de 2026)

- Con las credenciales de pruebas del club en `wp-config.php`, el formulario que genera el módulo para un pedido de 42,50 € lleva el comercio 186032504 y Redsys lo acepta y enseña su pantalla de pago con ese importe. Sus números de pedido empiezan por ceros (`00002872z640`) y no chocan con los de las cuotas (`AAMMQ…`, C2).
- Aviso autorizado simulado y firmado como lo firma Redsys: el pedido pasa a **Procesando** y pagado (criterio 1). El aviso repetido se rechaza («la orden ya está creada»).
- El mismo aviso entrando por una copia local de `redsys-notify/?tienda=1`: igual. Los avisos de cuotas por la carpeta siguen respondiendo como antes.
- Guardar los ajustes con un comercio y una clave escritos a mano: en la base de datos quedan vacíos.
- Los pedidos de prueba se borraron.

### 14.3. Probado en staging (1 de diciembre de 2026)

Configuración: Redirección activa (inSite, Bizum, transferencia, contra reembolso y cheque desactivados), estado «Procesando», nombre del comercio; el FUC y el entorno de pruebas salen de `wp-config.php`. Compras con la tarjeta de pruebas desde el socio de prueba:

1. **Pagado:** pedido 2901 (dos tritrajes con nombre, 211,00 €), Redsys autoriza (`00002901z897`, 344106), el aviso entra por `redsys-notify/?tienda=1` y el pedido queda **Procesando** y pagado con «Pagar con Tarjeta» y las notas «[REDSYS] Autorizada …» (criterio 1). El nombre a estampar sale en cada línea y en «Exportar equipación a CSV».
2. **Denegado en el 3DS:** pedido 2902 **Cancelado** («[REDSYS] Denegada 9915»), sin cobro; el cliente vuelve al carrito con la compra.
3. **Cancelado en la página del banco:** pedido 2903 también **Cancelado**: al pulsar «Cancelar», Redsys sí avisa a la web. Solo si el cliente cierra la página sin pulsar nada, Redsys no avisa y el pedido se queda «Pendiente de pago».
4. En la página de pago solo sale «Pagar con Tarjeta» (criterio 3, salvo la casilla de condiciones, que ya estaba).
5. Las operaciones salen en el portal de Redsys. El módulo deja en `debug.log` avisos propios (`Order properties should not be accessed directly` y `strlen(): Passing null` en `redsyspur/`); no afectan al cobro.

### 14.4. Diferencia con la spec

- **Pago denegado o cancelado (criterio 2).** El módulo oficial deja el pedido **Cancelado**, no «pendiente de pago», haga lo que haga su ajuste «Cancelar el pedido en caso de error» (ese ajuste solo cambia a qué página vuelve el cliente). No se cobra nada y el stock no baja, porque solo se descuenta al completar el pago. Para no tocar el módulo (C3, sin programar), se acepta así; el cliente vuelve a comprar con el carrito. **Confirmado por el club el 1 de diciembre de 2026.**

### 14.5. Pendiente

1. ~~Paso a producción (§8, pasos 4 y 5): credenciales reales, desactivar la transferencia (C4), una compra real pequeña~~ hecho el 1 de diciembre de 2026 (sección 16). Queda la guía para la junta `docs/club/tienda-online/guia-tienda-sulayr.html`. `MANUAL-TIENDA.md` ya tiene la sección «Pago con tarjeta».

---

## 15. Casilla de autorización más corta (1 de diciembre de 2026)

**Estado:** hecho y probado en local el 1 de diciembre de 2026 en la rama `pago-online-textos-tarjeta`, ya en `pago-online-c11` y subido a staging ese día (comprobado por el club en el navegador). Textos aprobados por la junta el 1 de diciembre de 2026. No está en `main` ni en PROD.

Pedido por el club: en «Mi tarjeta» y en «Pagar con tarjeta» la casilla de la autorización de cargos (C12) era un párrafo largo. Se valoró cambiarla por «He leído y acepto la política de privacidad», pero no se hizo: esa casilla es la autorización de los cargos recurrentes (lo que permite cobrar sin el socio delante y lo que se guarda como prueba), y la política de privacidad no se acepta, se informa (SPEC-PROTECCION-DE-DATOS, L14).

| Qué | Dónde | Notas |
|---|---|---|
| Casilla corta | `CardAccount::render_authorization()`, `CardPayments::authorization_short_text()` | «Autorizo al Club Triatlón Sulayr a guardar esta tarjeta y a cobrar en ella mis cuotas mensuales.», con «Ver condiciones» debajo (un desplegable `<details>`) que enseña el texto completo de siempre. Vale para «Guardar tarjeta», «Cambiar tarjeta» y «Pagar con tarjeta». |
| Ajustes | `MemberSettings` | Nuevo `consent_cargos_recurrentes_short` en Socios → Ajustes → Consentimientos. La versión por defecto de la autorización pasa a `2`. |
| «Quitar tarjeta» | `CardAccount`, `public/css/styles.css` | Pasa a botón secundario (borde, sin relleno), para que no destaque igual que «Cambiar tarjeta». Sustituido por la sección 17. |
| Protección de datos | `CardPayments::privacy_notice()` | Texto por defecto más corto con el marcador `{url_privacidad}`, que se cambia por el enlace a la página de privacidad de WordPress. |

Pruebas: `check-pagos.php` pasa a 133 comprobaciones (casilla corta con «Ver condiciones», enlace a la política sin el marcador y versión 2), en verde con `check-cobro-mensual.php` y los 117 tests PHPUnit.

**Al desplegar** (staging y PROD), los ajustes guardados mandan sobre los textos por defecto. En Socios → Ajustes:

1. Consentimientos → «Autorización de cargos recurrentes: versión»: poner **2**.
2. Pago con tarjeta → «Información de protección de datos…»: si tiene el texto largo, cambiarlo por el nuevo (SPEC-PROTECCION-DE-DATOS §4.2), con `{url_privacidad}` en el enlace.
3. El texto corto de la casilla, si se deja vacío, usa el de por defecto.

---

## 16. Despliegue en PROD (1 de diciembre de 2026)

**Estado:** código en PROD; tienda en marcha; pago de cuotas en pausa hasta que el banco active «Tarjeta en Archivo». Detalle paso a paso en [pago-online/despliegue-prod.md](pago-online/despliegue-prod.md) («Resultado en PROD»).

| Qué | Resultado |
|---|---|
| Credenciales reales | Comercio 186032504, terminal 001 (CLUB DEPORTIVO TRIATLON SULAYR), entorno `live`. El portal real da tres claves: SHA-256, SHA-512 y «API KEY (Librerías de integración)». La SHA-256 y la SHA-512 son distintas. |
| Clave de la tienda | El módulo oficial firma con `HMAC_SHA512_V2` y las cuotas con `HMAC_SHA256_V1`. Nueva constante `SULAYR_REDSYS_SHOP_SECRET_KEY` (`RedsysConfig::shop_secret_key()`, `ShopGatewayCredentials`); sin ella, la SHA-256, que en pruebas vale para los dos algoritmos. Commit `0e0245a87`. |
| Tienda (parte A) | Compra real aceptada y operación denegada (`1111111111111117`) correctas, con sus avisos. Transferencia desactivada (C4). |
| Avisos de Redsys | `curl` a `/wp-json/sulayr/v1/redsys` → `{"result":"firma_no_valida"} 400`: el cortafuegos de Hostinger no los bloquea. |
| Cuotas (partes B y C) | «Guardar tarjeta» → `SIS0298`: el terminal real no tiene «Tarjeta en Archivo» (en pruebas sí). Pedido a CBNK: Tarjeta en Archivo con COF recurrente (`IDENTIFIER=REQUIRED`, `COF_INI`, `COF_TYPE=R`), operaciones de 0,00 € y MIT por REST (`DIRECTPAYMENT=true`, `EXCEP_SCA=MIT`). |
| Pausa | `SULAYR_REDSYS_FEES_PAUSED` (true en `wp-config.php`): `CardPayments::is_enabled()` devuelve false aunque haya credenciales, así que no sale «Mi tarjeta» ni los botones, `start()`, `start_card_save()` y `CardCharges::charge()` devuelven `sulayr_tpv_disabled` y la tarea mensual no cobra. La tienda y la ruta de avisos siguen igual. Commit `a2adfb3bc`. |
| Protección de datos | Política v2 publicada y email enviado a los socios (L14, P3 hecha). |

### 16.1. Pendiente

1. ~~Que CBNK active «Tarjeta en Archivo», 0,00 € y MIT en el terminal real.~~ Hecho el 9 de diciembre de 2026.
2. ~~Quitar la pausa y hacer los puntos 8.1 y 8.2 de la guía.~~ Hecho el 9 de diciembre de 2026: tarjeta guardada con 0,00 € y cobro MIT real de un recibo, devuelto en el portal de Redsys.
3. Parte D: piloto (C25), en marcha (16.2).

### 16.2. Piloto (C25)

Empezado el 9 de diciembre de 2026. Los socios del piloto tienen medio «Tarjeta (TPV)» y se les pidió guardar la tarjeta antes del 11 de diciembre. El cobro de diciembre no se aprobó antes del día 5 (C16), así que no se cobró nada, y SportEasy tampoco les cobró diciembre. Se aprobará cuando hayan guardado la tarjeta: al ser después del día de cobro, se cobra al momento y una sola vez (`MonthlyCharges::run_month()`), así que a quien guarde la tarjeta más tarde se le cobra su recibo con C22 o paga desde Mis recibos. En enero, el flujo normal (C15 y C16). Si el piloto va bien, todos los socios pasan a «Tarjeta (TPV)» (C26), con email y aviso por WhatsApp, y se deja SportEasy.

### 16.3. Paso a todos los socios (C26)

Decidido el 9 de diciembre de 2026, tras el piloto, y adelantado a diciembre: SportEasy no cobró diciembre. El cobro automático de diciembre ya se había ejecutado con el piloto y solo se lanza una vez por mes, así que diciembre se cobra recibo a recibo (C22), sin aviso previo. Se descartó añadir un botón para volver a lanzar el cobro del mes. Ese día se cambió el medio por defecto a «Tarjeta (TPV)» (C8) y se avisó a todos por email y WhatsApp (`pago-online/EMAIL-SOCIOS-PAGO-TARJETA.html`, `pago-online/WHATSAPP-SOCIOS-PAGO-TARJETA.txt`). Pendiente: cobrar diciembre cuando hayan guardado la tarjeta y enero como primer mes completo. **Baja de SportEasy hecha** (confirmada por el club el 1 de enero de 2027). Ya no está en la política de privacidad v3, publicada el 30 de diciembre de 2026, ni en el RAT de esa fecha, pendiente de la firma de la junta. También se quitó de Socios → Ajustes en PROD (confirmado por el club el 1 de enero de 2027).

---

## 17. «Quitar tarjeta» discreto (11 de diciembre de 2026)

**Estado:** hecho y probado en local el 11 de diciembre de 2026 en la rama `card-remove-discreet`, mergeada ese día en `staging` y en `main`. Subida a staging y a PROD el 11 de diciembre de 2026 (con FileZilla, `src/Modules/Payments/CardAccount.php` y `public/css/styles.css` del plugin del club; sin migraciones ni ajustes) y comprobada por el club en los dos entornos.

Pedido por el club: que los socios no quiten la tarjeta con facilidad. No se quita la opción: el socio puede retirar cuando quiera la autorización de cargos futuros (PSD2, RDL 19/2018), Visa y Mastercard exigen una forma sencilla de cancelar los cargos recurrentes, por internet si se autorizaron por internet, la retirada del consentimiento tiene que ser tan fácil como darlo (RGPD, art. 7.3) y el texto de la autorización (versión 2) dice «con «Quitar tarjeta» en Mi cuenta → Mis recibos». Se descartó que solo se pudiera quitar por email al club: obligaba a cambiar la autorización (versión 3), el aviso de protección de datos y la política de privacidad.

| Qué | Dónde | Notas |
|---|---|---|
| Desplegable | `CardAccount::render_top()` | Al final de «Mi tarjeta», un `<details>` cerrado «Dejar de pagar con tarjeta», con letra pequeña. Dentro: «Si quitas tu tarjeta, dejaremos de cobrarte las cuotas automáticamente. Las cuotas se siguen debiendo: tendrás que pagar cada recibo con tarjeta desde aquí.» y el enlace «Quitar tarjeta» (mismo nombre que cita la autorización). |
| Confirmación | `CardAccount::render_top()` | «Tus cuotas se siguen debiendo y tendrás que pagarlas cada mes con tarjeta. ¿Quitar la tarjeta?» |
| Aviso al quitarla | `CardAccount::handle()` | «Has quitado tu tarjeta. Tus cuotas se siguen debiendo: págalas cada mes desde aquí o guarda otra tarjeta con «Guardar tarjeta».» |
| Estilo | `public/css/styles.css` | `.sulayr-card-remove`: el botón se ve como un enlace subrayado, sin borde ni relleno. |

Sin cambios en la autorización, en la política de privacidad ni en lo que pasa al quitarla (revocación en `cargos_recurrentes` y email al club, C13). Textos aprobados por el club el 11 de diciembre de 2026.

Pruebas: `check-pagos.php` pasa a 134 comprobaciones (una nueva: «Quitar tarjeta» dentro del desplegable cerrado y sin aspecto de botón), en verde.

---

## 18. Pagar recibos con el monedero desde Mis recibos (1 de enero de 2027)

**Estado:** Programado y probado el 1 de enero de 2027 en la rama `feature/wallet-receipt-payment`; pendiente de merge en `staging` y `main` y de desplegar. Se desplegará después del 11 de enero de 2027, cuando acaben los reintentos de enero, para no tocar los pagos durante el primer cobro mensual completo. Hasta entonces, el monedero lo apunta un gestor.

Pedido por el club: que el socio pague todo o parte de un recibo con su saldo, sin pedírselo a un gestor. Amplía D47 y C18.

### 18.1. Decisiones

| # | Decisión |
|---|---|
| W1 | El recibo del mes se puede pagar con el monedero desde que se aprueba el cobro hasta las 23:59 del día anterior al día de cobro. Sin aprobar, no. Si se anula la aprobación, se cierra y los pagos hechos se conservan. |
| W2 | El día de cobro se cierra hasta que termina el cobro. Después se abre otra vez si queda algo pendiente (cobro fallido o socio sin tarjeta). Si se aprueba en el día de cobro o más tarde, no hay plazo previo. |
| W3 | Los recibos de meses anteriores con algo pendiente se pueden pagar siempre. |
| W4 | Lo puede usar cualquier socio con saldo: activo, congelado o de baja, con tarjeta o con «Otro medio». Los de baja conservan el acceso a Mi cuenta (C-j de la spec de altas). |
| W5 | El socio elige el importe. Sale puesto el máximo (lo pendiente o su saldo, lo que sea menor) y debajo se ve cuánto quedará y si irá a la tarjeta. Antes de pagar hay una confirmación. |
| W6 | El socio no puede deshacerlo. Un gestor borra el pago con motivo y el importe vuelve al monedero, como hasta ahora. |
| W7 | El cobro del día 5 y los reintentos cargan solo lo que falte. Si el monedero lo cubre todo, no hay cargo. |
| W8 | El email del movimiento del monedero dice además si el recibo queda pagado o cuánto queda y, si toca, qué día se cargará en la tarjeta. Vale también para los pagos que apunta un gestor. El club no recibe email: lo ve en el recibo y en el registro. |
| W9 | El aviso previo del cobro (C23) gana el marcador `{aviso_monedero}`: saldo, último día y enlace a Mis recibos. Solo sale a quien tiene saldo y si aún hay plazo. |

### 18.2. Implementación

| Qué | Dónde | Notas |
|---|---|---|
| Reglas y pago | `Payments\WalletPayments` | `is_open()` (W1 a W3), `max_amount()`, `pay()`, `status_text()`, `notice_html()`. El pago se apunta con `Receipts::add_payment()` y el medio `monedero`, a nombre del socio y con la nota «Pagado por el socio desde Mis recibos». |
| Pantalla | `Payments\WalletAccount`, `public/js/scripts.js`, `public/css/styles.css` | Formulario dentro de cada recibo, antes de «Pagar con tarjeta» (ganchos `sulayr_receipt_account_actions` y `sulayr_receipts_account_top`). El script solo actualiza el texto y pide confirmación; el servidor lo comprueba todo otra vez. |
| Bloqueos | `TpvTransactions::lock_name()`, `Receipts::add_payment()` | El pago con monedero, el inicio del pago con tarjeta (`CardPayments::start()`) y el cobro con la tarjeta guardada usan el mismo bloqueo de MySQL por recibo. Los pagos con monedero, también los del gestor, llevan además uno por socio, para no gastar dos veces el mismo saldo. Con una operación de tarjeta en curso no se puede pagar (30 minutos como máximo si se abandonó la página del banco). |
| Formulario repetido | `WalletPayments::pay()` | El formulario envía lo pendiente que enseñaba. Si ya no coincide, no se paga nada y se pide revisarlo. |
| Emails | `Wallet\WalletNotices`, `ChargeNotices::notice()` | `{estado_recibo}` sale al final si el texto guardado no lo tiene. `{aviso_monedero}` no: hay que ponerlo en Socios → Ajustes → Emails. |

Sin cambios de esquema ni datos personales nuevos.

### 18.3. Pruebas

Hechas el 1 de enero de 2027 en un WordPress temporal de un solo sitio, con datos inventados y Redsys simulado: `tests/wp/check-wallet-payments.php` (37 comprobaciones), `check-pagos.php`, `check-cobro-mensual.php`, `check-gestion-socios-fase2.php`, `check-subsidies.php` y PHPUnit, en verde. Las 15 comprobaciones de `check-wallet-notices.php` pasan, pero su limpieza final necesita multisitio. En el navegador, a 1280 y 390 px: cambiar el importe, importes no válidos, cancelar, pagar una parte y pagar el resto del saldo.

Pendiente en staging: ver el formulario con los estilos reales de la web y hacer un pago.

### 18.4. Despliegue

1. Desplegar después del 11 de enero de 2027. No hay migraciones.
2. En Socios → Ajustes → Emails, en «Tarjeta: aviso previo del cargo», sustituir el párrafo escrito a mano sobre el monedero por `{aviso_monedero}`, solo en una línea. Hay que hacerlo antes de aprobar el cobro de febrero.
3. Opcional: en «Nuevo movimiento del monedero», poner `{estado_recibo}` donde se quiera; si no, sale al final.
