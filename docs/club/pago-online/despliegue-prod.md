# Despliegue en PROD: pago online (cuotas y tienda con tarjeta)

Cómo subir a PROD con FileZilla el pago online de [SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md](../SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md) y ponerlo en marcha con el TPV del club en el **entorno real** de Redsys:

- **Partes B y C:** pagar recibos desde Mis recibos, guardar la tarjeta, cobro mensual automático, reintentos y avisos (secciones 11 y 12).
- **C11:** «Guardar tarjeta» y «Cambiar tarjeta» sin pagar nada (sección 13), con la casilla corta (sección 15).
- **Parte A:** la tienda cobra con tarjeta con el módulo oficial de Redsys (sección 14).
- **L18 y L19** de [SPEC-PROTECCION-DE-DATOS.md](../SPEC-PROTECCION-DE-DATOS.md), y la **política de privacidad v2** con su email a los socios (L14).

Escrito el 1 de diciembre de 2026. Todo está probado en staging ([despliegue-staging.md](despliegue-staging.md) y [despliegue-staging-2.md](despliegue-staging-2.md)). El código está en la rama `pago-online-c11`.

**Estado:** desplegado en PROD el 1 de diciembre de 2026. Comercio **186032504**, terminal **001** (CLUB DEPORTIVO TRIATLON SULAYR), banco CBNK. La tienda cobra con tarjeta en real desde ese día. El pago de cuotas estuvo en pausa hasta el **9 de diciembre de 2026**, cuando CBNK activó el pago recurrente en el terminal real; ese día se quitó la pausa, se hicieron los pasos 8.1 y 8.2 y empezó el piloto (paso 9). Ver «Resultado en PROD» y «Piloto».

## Pausa del pago de cuotas

**Quitada el 9 de diciembre de 2026** (la línea está comentada en el `wp-config.php` de PROD). Se deja la constante por si hay que volver a parar el pago de cuotas.

Con `define( 'SULAYR_REDSYS_FEES_PAUSED', true );` en `wp-config.php`, los socios no ven «Mi tarjeta», «Guardar tarjeta» ni «Pagar con tarjeta», no se puede empezar ningún pago ni cobro de cuotas y la tarea mensual no cobra. La tienda y los avisos de Redsys siguen igual. Para activarlo cuando CBNK confirme: quitar la línea y repetir los puntos 1 y 2 del paso 8.

Los archivos de la pausa (`src/Modules/Payments/CardPayments.php` y `CardCharges.php`, commit `a2adfb3bc`) están subidos en PROD: la pausa se usó del 1 al 9 de diciembre de 2026 y funcionó (no salía «Guardar tarjeta»). Para volver a pausar basta con descomentar la línea en `wp-config.php`.

## Resultado en PROD (1 de diciembre de 2026)

| Paso | Resultado |
|---|---|
| Antes de empezar | Claves del portal real: SHA-256 (cuotas) y SHA-512 (tienda) son **distintas**; la «API KEY (Librerías de integración)» no se usa. Por eso se añadió `SULAYR_REDSYS_SHOP_SECRET_KEY` (`0e0245a87`). Merge de `pago-online-c11` en `main` (de `fd9efc0a7` a `0e0245a87`): el diff del plugin coincidía con los pasos 2 y 3. Copia de seguridad de PROD en hPanel. |
| 1 a 3 | Archivos subidos con FileZilla. |
| 4 y 5 | Primera carga y ajustes hechos. |
| 6 | Política de privacidad v2 publicada, versión 2 en Consentimientos y email enviado a los socios. Constantes en `wp-config.php` (comercio 186032504, terminal 001, las dos claves, `live`); «Mi tarjeta» salía en Mi cuenta. La prueba con `curl` dio `{"result":"firma_no_valida"} 400`: el cortafuegos deja pasar los avisos. |
| 7 | Módulo de Redsys activado y configurado; transferencia bancaria desactivada. |
| 8.1 y 8.2 | **Fallan:** «Guardar tarjeta» da `SIS0298` en la página del banco (CBNK): el terminal real no tiene «Tarjeta en Archivo». Las claves y la firma están bien (con firma mala sería `SIS0042`). Pedido al banco que active Tarjeta en Archivo con COF recurrente, operaciones de 0,00 € y MIT por REST (`DIRECTPAYMENT=true`, `EXCEP_SCA=MIT`). Pago de cuotas en pausa con `SULAYR_REDSYS_FEES_PAUSED` (`a2adfb3bc`). |
| 8.3 a 8.5 | **Correctos:** compra en la tienda con tarjeta real aceptada y operación denegada con `1111111111111117`, con sus avisos. |
| 8.1 y 8.2 (9 de diciembre) | **Correctos**, tras activar CBNK el pago recurrente en el terminal real: tarjeta guardada con 0,00 € y cobro con la tarjeta guardada (MIT) de un recibo desde Socios → Recibos. El cargo se devolvió en el portal de Redsys y se corrigió el recibo. Salen en Consultas → Operaciones y en Notificaciones. |
| 9 | Empezado el 9 de diciembre de 2026 (ver «Piloto»). |

## Piloto (desde el 9 de diciembre de 2026)

1. Ajustes generales sin cambios: «Medio de cobro de los socios sin medio propio» = **Otro medio** y día de cobro **5**.
2. Los socios del piloto tienen «Medio de cobro» = **Tarjeta (TPV)** en su ficha. Se les avisó el 9 de diciembre para que guarden la tarjeta antes del viernes 11 de diciembre (mensaje por WhatsApp o email).
3. **Diciembre:** el cobro no estaba aprobado. El día 5 pasó sin aprobar, así que no se cobró nada. SportEasy no les ha cobrado diciembre, así que no hay riesgo de doble cobro. Cuando hayan guardado la tarjeta: revisar sus recibos de diciembre (apuntar como pagado lo que se haya pagado por otro medio) y pulsar **«Aprobar cobro de diciembre»**. Como el día de cobro ya pasó, se cobra al momento, una sola vez, a quien tenga medio «Tarjeta (TPV)», tarjeta guardada y recibo pendiente o parcial.
4. Quien guarde la tarjeta **después** de aprobar no entra solo: o el gestor pulsa «Cobrar … con la tarjeta guardada» en su recibo, o el socio paga desde Mis recibos. Los reintentos son solo para los cobros fallidos.
5. **Primer cobro del piloto (9 de diciembre de 2026), recibo R-2026-0057, 47 €:** a las 12:34 el socio pulsó «Pagar con tarjeta» y canceló en el banco (`…0017`, código 9915: cancelado por el usuario). Hacia las 12:37 se aprobó el cobro de diciembre y a las 12:38 el gestor lo cobró a mano (`…0018`, autorizada). El socio solo recibió el email de «cobro realizado». Es lo esperado: los avisos los manda la tarea programada (cada 5 minutos) en la pasada siguiente a aprobar, y cuando llegó la pasada el recibo ya estaba pagado. **Después de aprobar, no hay que cobrar a mano a quien ya tiene la tarjeta guardada:** la tarea le manda el aviso y le cobra en la misma pasada. A mano (C22) solo a quien guarde la tarjeta después.
6. **Enero:** recibos el día 1, aprobar antes del día 5 y se cobra ese día.
7. Si el piloto va bien: todos los socios a «Tarjeta (TPV)» (C26), con email y aviso por WhatsApp, y fuera SportEasy.

## Paso a todos los socios (desde el 9 de diciembre de 2026)

El piloto fue bien y el club decidió pasar a todos a la tarjeta **ya en diciembre**: SportEasy no ha cobrado diciembre a nadie. Como el cobro automático de diciembre ya se ejecutó (al aprobarlo para el piloto) y la web lo lanza una vez por mes, **diciembre se cobra recibo a recibo** con «Cobrar … con la tarjeta guardada» (C22), sin aviso previo: el club lo aceptó (opción A; la B era un botón para volver a lanzar el cobro del mes, descartado).

1. Excepciones: «Otro medio» en la ficha de quien no paga con tarjeta.
2. Socios → Ajustes → Pago con tarjeta → «Medio de cobro de los socios sin medio propio» = **Tarjeta (TPV)**.
3. Aviso a todos el 9 de diciembre de 2026 por email (CCO) y WhatsApp: [EMAIL-SOCIOS-PAGO-TARJETA.html](EMAIL-SOCIOS-PAGO-TARJETA.html) y [WHATSAPP-SOCIOS-PAGO-TARJETA.txt](WHATSAPP-SOCIOS-PAGO-TARJETA.txt), con la fecha límite para guardar la tarjeta.
4. **Pendiente:** cuando hayan guardado la tarjeta, cobrar cada recibo de diciembre desde Socios → Recibos (apuntar antes como pagado lo que se haya pagado por otro medio). Un cobro fallido antes del 12 de diciembre se reintenta solo el 12 y el 15 (son los reintentos del cobro aprobado el 9); después, sin reintento automático. Quien no guarde la tarjeta paga desde Mis recibos.
5. **Enero:** primer mes con el flujo completo para todos (aprobar del 1 al 4, aviso y cargo el día 5).
6. ~~Dar de baja las cuotas en SportEasy y, después, quitarlo de la política de privacidad, del RAT y de la documentación.~~ Hecho: baja confirmada por el club el 1 de enero de 2027. La política v3 y el RAT del 30 de diciembre de 2026 ya no lo nombran (el RAT está pendiente de la firma de la junta). También se quitó de Socios → Ajustes en PROD (confirmado por el club el 1 de enero de 2027).

Durante el despliegue, la junta preparó también el borrador del registro de actividades de tratamiento (SPEC-PROTECCION-DE-DATOS §8.1), en Drive.

PROD está en Hostinger, sin SSH ni WP-CLI. Las rutas de los pasos 2 y 3 son relativas a `public_html/wp-content/plugins/club-triatlon-sulayr/` (sin `staging/`).

## Antes de empezar

1. **Claves reales de Redsys.** En el portal real (https://canales.redsys.es/portal, usuario `186032504-001`; la primera vez, «He olvidado mi contraseña»): Configuración de comercio → «Ver Clave de firma». Salen tres: **SHA-256** (cuotas), **SHA-512** (tienda) y «API KEY (Librerías de integración)», que no se usa. En el entorno real la SHA-256 y la SHA-512 son distintas: hacen falta las dos. No son las de pruebas.
2. **Merge en `main`.** PROD está como `main`, y se sube desde `main`:
   ```bash
   git switch main && git pull --ff-only
   git merge pago-online-c11
   git push
   ```
   Comprueba que `git diff --stat <main antes del merge> main -- wp-content/plugins` solo lista los archivos de los pasos 2 y 3, más `MANUAL-TIENDA.md` y `tests/`, que no se suben.
3. **Copia de seguridad de PROD** (base de datos y archivos) desde hPanel.
4. Hora tranquila: durante el paso 3 el área de socios puede dar error unos segundos.
5. En FileZilla, **Servidor → Forzar mostrar archivos ocultos**.

## Paso 1. Lo que NO se sube

- La carpeta `docs/club/pago-online/staging/redsys-notify/`: es solo para staging.
- `tests/`, `composer.json` y `MANUAL-TIENDA.md`. `vendor/` no cambia.
- En el `wp-config.php` de PROD **no** van `SULAYR_REDSYS_NOTIFY_URL` ni `SULAYR_REDSYS_SHOP_NOTIFY_URL`: en PROD Redsys avisa directamente a la web.

## Paso 2. Subir lo nuevo

Nada de esto se usa hasta el paso 3.

1. La carpeta entera `src/Modules/Payments/`, con su subcarpeta `Redsys/`.
2. La carpeta entera **`wp-content/plugins/redsyspur/`** a `public_html/wp-content/plugins/redsyspur/`. Es el módulo oficial de Redsys. No se activa hasta el paso 7.

## Paso 3. Sustituir lo cambiado

En este orden:

1. `src/Modules/Members/Database/MembersSchema.php`
2. `src/Modules/Members/MemberConsents.php`
3. `src/Modules/Members/MemberFields.php`
4. `src/Modules/Members/MemberLog.php`
5. `src/Modules/Members/MemberSettings.php`
6. `src/Modules/Members/Receipts/Receipts.php`
7. `src/Modules/Members/Receipts/ReceiptsAccount.php`
8. `src/Modules/Members/Lifecycle/FeesAccount.php`
9. `src/Modules/Members/Lifecycle/MembersDailyTask.php`
10. `src/Modules/Members/Admin/MembersMenu.php`
11. `src/Modules/Members/Admin/ReceiptsPage.php`
12. `public/css/styles.css`
13. `src/App/App.php`, **el último**: es el que activa todo lo demás.

Sin credenciales en `wp-config.php` no se ve nada de pago: ni botones en Mis recibos ni «Mi tarjeta» (SPEC-COBROS §11).

## Paso 4. Primera carga

1. Entra en wp-admin de PROD. El plugin crea las tablas `wp_sulayr_payment_cards` y `wp_sulayr_tpv_transactions` y sube `sulayr_members_db_version` a 6. Compruébalo en phpMyAdmin.
2. En Socios → Ajustes debe aparecer la pestaña «Pago con tarjeta».
3. Revisa `wp-content/debug.log`: no debe haber errores nuevos del plugin del club.
4. Entra en Mi cuenta con un socio y comprueba que Mis recibos se ve como siempre, sin nada de pago todavía.

## Paso 5. Ajustes, antes de las credenciales

En Socios → Ajustes:

1. **Pago con tarjeta:**
   - «Medio de cobro de los socios sin medio propio»: **Otro medio**. Durante el piloto solo cobran con tarjeta los socios a los que se les ponga a mano (C25).
   - «Día de cobro con tarjeta», reintentos y aviso de caducidad: revisarlos.
   - «Información de protección de datos…»: debe ser el texto corto con `{url_privacidad}` (SPEC-PROTECCION §4.2). Si está vacío, se usa ese por defecto.
2. **Consentimientos:**
   - «Autorización de cargos recurrentes: versión»: **2**. Vacío también vale 2.
   - La casilla corta y el texto completo: los aprobados por la junta (por defecto ya lo son).
3. **Emails → «Tarjeta: caduca pronto»:** debe decir «Guarda otra desde Mi cuenta → Mis recibos con el botón «Cambiar tarjeta». No se cobra nada.».
4. **Conservación de datos:** «Vaciar la respuesta de Redsys… a los (meses)» = 18.

## Paso 6. Política de privacidad v2 y credenciales

**Recordatorio: aquí se publica la política nueva y se manda el email a los socios** (L14). Tiene que estar antes de que nadie pueda guardar una tarjeta.

1. **Páginas → Política de privacidad**, con el editor de código: sustituye el contenido por el de [politica-privacidad-v2.html](politica-privacidad-v2.html), sin el comentario del principio, y pon la fecha de hoy en «Última actualización».
2. Socios → Ajustes → Consentimientos → «Política de privacidad (obligatoria): versión»: **2**. Las altas nuevas aceptan la v2; los socios actuales no tienen que volver a aceptar nada.
3. En `public_html/wp-config.php`, antes de `/* That's all, stop editing! */`:

   ```php
   /* Pago online (SPEC-COBROS C29). TPV del club en el entorno REAL de Redsys. */
   define( 'SULAYR_REDSYS_MERCHANT_CODE', '186032504' );
   define( 'SULAYR_REDSYS_TERMINAL', '001' );
   define( 'SULAYR_REDSYS_SECRET_KEY', '<clave SHA-256 real>' );
   define( 'SULAYR_REDSYS_SHOP_SECRET_KEY', '<clave SHA-512 real>' );
   define( 'SULAYR_REDSYS_ENVIRONMENT', 'live' );
   ```

   La SHA-256 es la de las cuotas; la SHA-512, la de la tienda (el módulo de Redsys firma con `HMAC_SHA512_V2`). Si se cambian entre sí, o falta la SHA-512, la tienda da error de firma (SIS0042) aunque las cuotas funcionen. Copia las claves exactas, sin espacios. Una clave mal copiada cuenta como «sin credenciales»: no salen los botones y los avisos de Redsys se rechazan. Desde este momento, todos los socios ven en Mis recibos «Mi tarjeta», «Guardar tarjeta» y «Pagar con tarjeta» (C21). Solo cobran solos los que tengan medio «Tarjeta (TPV)».
4. Comprueba que Redsys puede avisar a la web:

   ```bash
   curl -s -w ' %{http_code}\n' -X POST -d 'Ds_SignatureVersion=HMAC_SHA256_V1&Ds_MerchantParameters=e30%3D&Ds_Signature=x' \
     https://clubtriatlonsulayr.com/wp-json/sulayr/v1/redsys
   ```

   Lo correcto es `{"result":"firma_no_valida"} 400`. Si responde 403 o una página de «actividad inusual», el cortafuegos de Hostinger está bloqueando los avisos: hay que permitir esa ruta antes de seguir.
5. **Email a los socios:** el de [email-politica-privacidad-v2.md](email-politica-privacidad-v2.md), desde el correo del club, con todos los socios en **CCO**, y con el enlace a la política publicada.

## Paso 7. Tienda

1. **Plugins → Activar** «Pasarela Unificada de Redsys para WooCommerce».
2. **WooCommerce → Ajustes → Pagos → «Redirección · Pasarela Unificada de Redsys» → Gestionar:** activar, «Estado del pedido al verificarse el pago» = **Procesando**, «Nombre del Comercio» = Club Triatlón Sulayr, y guardar. El FUC, el terminal, la clave y el entorno salen de `wp-config.php`; lo que se escriba ahí no se guarda.
3. Desactiva **Transferencia bancaria** (C4). Los pedidos ya hechos por transferencia siguen como estaban. inSite y Bizum se quedan apagadas.

## Paso 8. Comprobaciones con dinero real

Con una tarjeta de alguien de la junta. Lo que se cobre se devuelve desde el portal de Redsys (o con «Reembolso» en el pedido de la tienda).

1. **Guardar tarjeta:** con ese socio, en Mis recibos → «Guardar tarjeta». El banco pide 0,00 € y la autenticación de la tarjeta. Al volver: «Tarjeta guardada… No se ha cobrado nada».
2. **Cobro con la tarjeta guardada (MIT):** en un recibo pendiente de ese socio, en Socios → Recibos → el recibo → «Cobrar … con la tarjeta guardada». Debe quedar pagado con «Tarjeta (TPV)». Esto confirma los pagos MIT en real. Después devuelve el cargo en el portal de Redsys y apunta la corrección en el recibo si hace falta.
3. **Tienda:** una compra pequeña pagada con tarjeta: el pedido queda «Procesando» con las notas «[REDSYS] Autorizada…». Reembólsala.
4. **Operación denegada** (la pide Redsys para terminar la puesta en marcha): una compra pequeña en la tienda pagada con la tarjeta `1111111111111117`. Redsys la deniega y el pedido no queda pagado.
5. En el portal de Redsys (real), Consultas → Operaciones: salen las cuatro. En **Notificaciones**: los avisos a la web son correctos.
6. `debug.log` sin errores nuevos del plugin del club. El módulo de Redsys deja avisos propios (`Order properties should not be accessed directly`, `strlen(): Passing null`); no afectan.

## Paso 9. Piloto (C25)

1. A cada socio del piloto, en su ficha → «Medio de cobro»: **Tarjeta (TPV)**.
2. Que guarden su tarjeta en Mis recibos.
3. Cuando estén los recibos del mes: Socios → Recibos → **«Aprobar cobro de <mes>»**. Reciben el aviso y el día de cobro se les carga solo (la tarea cron del servidor ya está configurada, SPEC-COBROS §6.2).

## Al terminar

- Apunta la fecha y el resultado en este documento, en SPEC-COBROS (estado y sección 9, parte D), en SPEC-PROTECCION-DE-DATOS (P3: política publicada y email enviado), en `docs/FASES.md` y en `AGENTS.md` («Club members module»).
- Pendiente para después: que Redsys mande la tarjeta enmascarada en sus avisos (SPEC-COBROS §13.3) y la consulta automática de una operación sin respuesta (§11.4, aplazada).
