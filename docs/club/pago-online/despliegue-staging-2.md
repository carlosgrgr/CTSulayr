# Despliegue en staging (2): C11, tienda con tarjeta, conservación y privacidad

Segunda subida del pago online a staging, para probarlo todo junto con el TPV del club en el **entorno de pruebas de Redsys**. Sigue a [despliegue-staging.md](despliegue-staging.md) (partes B y C, ya en staging desde el 25 de noviembre de 2026), y lo que dejó montado se mantiene: la carpeta `redsys-notify/`, las constantes `SULAYR_REDSYS_*` del `wp-config.php` de staging y el socio de prueba, si no se borró.

Qué entra:

- **C11:** «Guardar tarjeta» y «Cambiar tarjeta» en Mis recibos, sin pagar nada (SPEC-COBROS §13).
- **Parte A:** la tienda cobra con tarjeta con el módulo oficial de Redsys (SPEC-COBROS §14).
- **L18 y L19** de [SPEC-PROTECCION-DE-DATOS.md](../SPEC-PROTECCION-DE-DATOS.md): las tarjetas que dejan de estar activas pierden la referencia, y la respuesta de Redsys se vacía a los 18 meses.
- **Política de privacidad v2 y email a los socios:** borradores para que la junta los revise en staging. No se publica nada en PROD ni se manda el email.

Escrito el 1 de diciembre de 2026. El código está en la rama `pago-online-c11`, que sale de `pago-online-parte-c` (la que ya está en staging).

**Estado:** subido a staging el 1 de diciembre de 2026 desde la rama `staging` (merge `8f0fc5da3`). Pasos 1 a 5 hechos y pruebas del paso 6 terminadas ese día, todas correctas (resultados en SPEC-COBROS §13.3 y §14.3). La prueba 9 no da «Pendiente de pago», sino **Cancelado** (ver el paso 6). Queda la revisión de la política por la junta (prueba 13).

**Incidencia del 1 de diciembre de 2026.** Esa mañana se subieron a staging los listados ordenables desde `main`, y `MembersMenu.php` y `ReceiptsPage.php` de `main` no llevan los enganches del pago online: en staging desaparecieron «Aprobar cobro», «Cobrar con la tarjeta guardada» y las operaciones con tarjeta. Se arregló volviendo a subir esos dos archivos desde la rama `staging`. **Mientras el pago online no esté en `main`, a staging se sube siempre desde la rama `staging`**, también lo que venga de `main`.

Todas las rutas de los pasos 1 y 2 son relativas a `public_html/staging/wp-content/plugins/club-triatlon-sulayr/` en el servidor, salvo que se diga otra cosa.

## Antes de empezar

1. **Cambios en la rama `staging`.** Haz commit de todo en `pago-online-c11`, mergéala en `staging` y sube los archivos desde `staging`. Comprueba que `git diff --stat origin/pago-online-parte-c pago-online-c11 -- wp-content/plugins/club-triatlon-sulayr` no lista más archivos que los de los pasos 1 y 2, más `tests/` y `MANUAL-TIENDA.md`, que no se suben.
2. **Copia de la base de datos de staging** desde phpMyAdmin.
3. En FileZilla, **Servidor → Forzar mostrar archivos ocultos** sigue activado.

## Paso 1. Subir lo nuevo

- `src/Modules/Payments/ShopGatewayCredentials.php`
- La carpeta entera **`wp-content/plugins/redsyspur/`** del repositorio a `public_html/staging/wp-content/plugins/redsyspur/`. Es el módulo oficial de Redsys, sin cambios. Mientras no se active (paso 5), no hace nada.

## Paso 2. Sustituir lo cambiado

En este orden:

1. `src/Modules/Payments/Redsys/RedsysRequest.php`
2. `src/Modules/Payments/PaymentCards.php`
3. `src/Modules/Payments/TpvTransactions.php`
4. `src/Modules/Payments/CardPayments.php`
5. `src/Modules/Payments/CardAccount.php`
6. `src/Modules/Payments/MonthlyCharges.php`
7. `src/Modules/Members/MemberSettings.php`
8. `public/css/styles.css`
9. `src/App/App.php`, el último: activa `ShopGatewayCredentials`.

No hay cambios de base de datos: el esquema sigue en la versión 6.

## Paso 3. Avisos de la tienda por fuera de la contraseña

1. Sustituye `public_html/staging/redsys-notify/index.php` por [`staging/redsys-notify/index.php`](staging/redsys-notify/index.php) de esta guía. El `.htaccess` no cambia. Con `?tienda=1` pasa el aviso al módulo de la tienda; sin él, a las cuotas, como hasta ahora.
2. En `public_html/staging/wp-config.php`, debajo de las constantes `SULAYR_REDSYS_*` que ya están:

   ```php
   /* Pago online, parte A: avisos de Redsys de la tienda (solo staging). */
   define( 'SULAYR_REDSYS_SHOP_NOTIFY_URL', 'https://staging.clubtriatlonsulayr.com/redsys-notify/?tienda=1' );
   ```

   En PROD no se define: allí Redsys avisa directamente a `/?wc-api=WC_redsys`.

## Paso 4. Primera carga

1. Entra en wp-admin de staging y revisa `wp-content/debug.log`: no debe haber errores nuevos del plugin del club. El módulo de Redsys deja sus propios avisos (`PHP Notice: … Order properties should not be accessed directly` y `PHP Deprecated: strlen(): Passing null …` en `redsyspur/`); salen también en local y no afectan al cobro.
2. Comprueba que los avisos siguen entrando sin la contraseña. Los dos deben responder sin pedir contraseña:

   ```bash
   # Cuotas: lo correcto es {"result":"firma_no_valida"} 400
   curl -s -w ' %{http_code}\n' -X POST -d 'Ds_SignatureVersion=HMAC_SHA256_V1&Ds_MerchantParameters=e30%3D&Ds_Signature=x' \
     https://staging.clubtriatlonsulayr.com/redsys-notify/
   # Tienda: lo correcto es un 500 con «Excepcion en la validacion» (firma falsa), nunca 401
   curl -s -w ' %{http_code}\n' -X POST -d 'Ds_SignatureVersion=HMAC_SHA256_V1&Ds_MerchantParameters=e30%3D&Ds_Signature=x' \
     'https://staging.clubtriatlonsulayr.com/redsys-notify/?tienda=1'
   ```

## Paso 5. Configurar

1. **Plugins → Activar** «Pasarela Unificada de Redsys para WooCommerce».
2. **WooCommerce → Ajustes → Pagos → Pagar con Tarjeta → Gestionar:**
   - Activar.
   - «Entorno», «Número FUC», «Terminal» y «Clave de encriptación»: no hace falta escribir nada. Salen de `wp-config.php` (C29); lo que se escriba ahí no se guarda.
   - «Estado del pedido al verificarse el pago para las autorizaciones»: **Procesando**.
   - «Nombre del Comercio»: Club Triatlón Sulayr.
   - Guardar.
3. En esa misma lista de pagos, **desactiva «Transferencia bancaria»** (C4), si está activa. «Pagar con Tarjeta (inSite)» y «Pagar con Bizum» se quedan apagadas.
4. **Socios → Ajustes → Emails → «Tarjeta: caduca pronto»:** si el texto guardado dice «Guarda otra pagando tu próximo recibo con tarjeta…», cámbialo por «Guarda otra desde Mi cuenta → Mis recibos con el botón «Cambiar tarjeta». No se cobra nada.».
5. **Socios → Ajustes → Conservación de datos:** debe aparecer «Vaciar la respuesta de Redsys de las operaciones con tarjeta a los (meses)», con 18.
6. **Política de privacidad v2 (borrador para la junta):** en **Páginas → Política de privacidad**, con el editor de código, sustituye el contenido por el de [politica-privacidad-v2.html](politica-privacidad-v2.html), sin el comentario del principio, y pon la fecha en «Última actualización». No subas todavía la versión en Socios → Ajustes. El texto del email está en [email-politica-privacidad-v2.md](email-politica-privacidad-v2.md): no se manda.

## Paso 6. Pruebas

Tarjeta de pruebas de Redsys: `4548810000000003`, caducidad `12/49`, CVV `123`. En la autenticación 3DS se puede elegir que salga bien o que falle. Usa el socio de prueba de la primera subida, o crea otro con un email de los que se conservan en staging.

**C11: guardar y cambiar la tarjeta sin pagar**

1. **Guardar tarjeta.** Con el socio sin tarjeta, entra en Mi cuenta → Mis recibos. En «Mi tarjeta», marca la autorización y pulsa «Guardar tarjeta». El banco debe enseñar **0,00 €**. Al volver: «Tarjeta guardada: **** 0003 … No se ha cobrado nada», y la tarjeta en «Mi tarjeta». En la ficha del socio, la autorización de cargos registrada y ningún pago nuevo.
2. **Cobro con esa tarjeta.** Ponle un recibo pendiente pequeño y, en su detalle, «Cobrar … con la tarjeta guardada». Debe salir pagado con «Tarjeta (TPV)». Esto confirma que una tarjeta guardada sin pagar sirve para el cobro automático.
3. **Cambiar tarjeta.** Pulsa «Cambiar tarjeta» y repite con la misma tarjeta de pruebas. Sale «Tarjeta guardada» y la fecha de «guardada el» cambia.
4. **Validación denegada.** «Cambiar tarjeta» y, en el 3DS, que falle. Al volver: «No se ha guardado la tarjeta y no se ha cobrado nada», y la tarjeta anterior sigue.

**L18: la tarjeta sustituida pierde la referencia**

5. En phpMyAdmin, tabla `wp_sulayr_payment_cards`, filas del socio de prueba: solo la `activa` tiene `identifier` y `cof_txnid`. Las `sustituida` los tienen vacíos, con la tarjeta enmascarada y la caducidad.
6. Socios → «Ejecutar ahora»: termina sin errores en `debug.log`. L19 no se puede ver con datos de staging (vacía operaciones de hace más de 18 meses).

**Tienda con tarjeta**

7. **Pedido pagado.** Compra un tritraje con nombre a estampar y paga con la tarjeta de pruebas. El pedido debe quedar **Procesando**, con las notas «[REDSYS] Autorizada …». El nombre del tritraje sale en el pedido y en **Exportar equipación a CSV**.
8. **Pago denegado.** Otro pedido, con fallo en el 3DS. El pedido queda **Cancelado** (el módulo lo hace así, SPEC-COBROS §14.4) y no se cobra.
9. **Pago cancelado.** Otro pedido y, en la página del banco, «Cancelar». El pedido queda **Cancelado**: al pulsar «Cancelar», Redsys avisa a la web igual que en un pago denegado. Solo si se cierra la página sin pulsar nada se queda «Pendiente de pago». (Corregido el 1 de diciembre de 2026, tras la prueba.)
10. En la página de pago de la tienda solo sale «Pagar con Tarjeta».

**Todo junto**

11. **Portal de Redsys,** Consultas → Operaciones: salen las validaciones de 0,00 €, el cobro del recibo y los pedidos de la tienda (números que empiezan por ceros).
12. **Correos:** ninguno sale de staging. Los avisos aparecen en `debug.log` como `[staging] Correo NO enviado`.
13. **Política de privacidad:** la junta revisa la página y el texto del email.

## Al terminar

- ~~Apunta la fecha y el resultado~~: hecho el 1 de diciembre de 2026 (SPEC-COBROS §13.3 y §14.3, esta guía y `docs/FASES.md`).
- Que el club confirme que un pago denegado o cancelado en la tienda deje el pedido Cancelado (SPEC-COBROS §14.4).
- Ver si Redsys puede mandar la tarjeta enmascarada en sus notificaciones (SPEC-COBROS §13.3).
- Limpiar staging si se quiere: pedidos 2901 a 2903, los recibos de diciembre de 2026 generados para la prueba, el socio de prueba (id 165) y el usuario de red `claudepruebas` (id 164, ya sin acceso al sitio).
- La versión 2 de la política se publica en PROD solo con la aprobación de la junta, y entonces se sube a 2 «Versión de la política de privacidad» y se manda el email (L14), antes de activar el cobro de cuotas con tarjeta en PROD.
