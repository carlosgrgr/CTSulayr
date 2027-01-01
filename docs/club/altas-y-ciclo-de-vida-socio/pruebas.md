# Pruebas pendientes — partes B (altas), C (cambios, congelaciones y bajas) y D (recibos y listados)

Pruebas manuales de las partes B, C y D de [SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md](../SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md) (secciones 18, 19 y 20). Lo que se probó por HTTP el 11 de noviembre de 2026 está en 18.4, 19.4 y 20.5. Aquí queda lo que falta: el navegador (formulario, JavaScript, aspecto), los emails reales y PHP 7.4 en PROD.

Marca cada casilla al hacerla y apunta la fecha. Si algo falla, anótalo debajo de la prueba.

**Estado (12 de noviembre de 2026):** todas las pruebas de local y de PROD hechas ese día. Quedan solo las que dependen de una fecha, marcadas «pendiente» con su día.

## Antes de empezar

- **Los emails salen de verdad**, también en local (WP Mail SMTP). Usa siempre un email propio o uno `@example.com`.
- Estado de la base local (copia de PROD importada y preparada el 11 de noviembre de 2026):
  - Catálogo y Socios → Ajustes de PROD (IDs del catálogo 2828 cuota base, 2829 entrenamiento genérico, 2830 natación).
  - Cambiado solo en local: el email del club (`avisos-club-prueba@example.com`) y el del entrenador (`entrenador-prueba@example.com`), para que las pruebas no escriban al Gmail del club.
  - Ajustes nuevos de la parte B con textos «[PRUEBA]»: texto encima del formulario, mensaje tras enviar y límite de 3 por hora.
  - Página «Hazte socio» (`/hazte-socio/`, con `[sulayr_solicitud_alta]`). El consentimiento de privacidad es el texto de PROD, sin enlace; la política de privacidad de la web está en `/politica-de-privacidad/`.
- **La base tiene los emails reales de los socios.** Aprobar, rechazar o dar de baja a un socio real le enviaría el email. Prueba solo con cuentas y emails propios o `@example.com`.
- No hay usuarios de prueba. Crea los que necesites y bórralos al terminar.

## En local

### 1. Formulario público

En http://clubtriatlonsulayr.local.com/hazte-socio/, sin sesión, en ordenador y en móvil (o modo responsive).

- [x] En móvil los campos van en una columna y no hay scroll horizontal. (12/11/2026)
- [x] La cuota base está marcada y no se puede desmarcar. (12/11/2026)
- [x] Al marcar «Entrenamiento genérico» aparece el desplegable Sprint/Olímpico y es obligatorio. Al desmarcarlo, desaparece. (12/11/2026)
- [x] Con una fecha de nacimiento de menor (p. ej. 2012) aparece el bloque del tutor. Con un adulto, desaparece. (12/11/2026)
- [x] Los textos de los consentimientos son los de Socios → Ajustes (en PROD aún no llevan enlace a la política de privacidad). (12/11/2026)
- [x] Un DNI con letra mala muestra el error junto al campo y conserva lo escrito. (12/11/2026)
- [x] Al enviar uno válido aparece el mensaje «[PRUEBA] ¡Gracias!…». (12/11/2026)
- [x] Recargar la página tras enviar no crea una segunda solicitud. (12/11/2026)
- [x] Llega el aviso al club. Para verlo, pon temporalmente tu email en Socios → Ajustes → Datos del club → «Email del club para avisos». (12/11/2026)

### 2. Aprobar desde wp-admin

En Socios → Solicitudes, como administrador.

- [x] El menú muestra el globo con las pendientes. (12/11/2026)
- [x] La solicitud muestra los datos, las coincidencias (o «Ninguna cuenta…»), los consentimientos y la matrícula propuesta. (12/11/2026)
- [x] Cambia un dato, pulsa «Guardar cambios» y comprueba que se guarda. (12/11/2026)
- [x] Al aprobar, lleva a la ficha del socio con pasos, consentimientos y registro. (12/11/2026)
- [x] Llega un solo email de bienvenida, con buen aspecto, el enlace de WhatsApp y el texto de sus servicios. (12/11/2026)
- [x] El enlace «Crear mi contraseña» abre el formulario de nueva contraseña. Con ella se entra en Mi cuenta. (12/11/2026)
- [x] Si tiene natación, el enlace a reservas sale en su perfil y puede reservar. (12/11/2026)

### 3. Con un gestor de socios

- [x] Marca «Gestor de socios» a un deportista de prueba y entra con él: ve el menú Socios y puede aprobar. (12/11/2026)
- [x] Si el socio aprobado tiene natación, aparece en reservas sin que intervenga un administrador. (12/11/2026)

### 4. Otros casos en wp-admin

- [x] **Reingreso:** en Nueva alta, con el email de un socio de baja, propone «Vincular… reingreso», 10 € y conserva su número. (12/11/2026)
- [x] **Socio activo:** con el email de uno activo sale el aviso rojo y no aparece «Aprobar». (12/11/2026)
- [x] **Rechazar** con motivo: el solicitante recibe el email con ese motivo. (12/11/2026)
- [x] **Nueva alta → «Crear y aprobar»** con un email nuevo: aprueba en un paso. (12/11/2026)
- [ ] **Fecha de alta futura:** queda «Pendiente». Al día siguiente de la fecha, la ficha está «Activo». La activación con fecha simulada ya se probó el 11 de noviembre de 2026. (**pendiente: el día siguiente a la fecha de alta**)
- [x] **«Marcar hecho»** en un paso de la ficha guarda fecha y autor. (12/11/2026)
- [x] **Socios → Ajustes:** la pestaña «Formulario de alta» se ve y guarda. (12/11/2026)

### 5. Mi cuenta

Como el socio recién creado.

- [x] Perfil de deportista → Editar: DNI y fecha de nacimiento bloqueados; tarifa, natación y estado ya no salen; el teléfono se cambia y se guarda. En Información, «Servicios» lista los servicios actuales. (12/11/2026)
- [x] «Uso de mi imagen»: al marcar o desmarcar y guardar sale «Preferencia guardada» con la fecha. En la ficha de Socios aparece la fila nueva de consentimiento. (12/11/2026)
- [x] Guardar el perfil no cambia sus servicios en la ficha de Socios. (12/11/2026)

### 6. Parte C en local

Con un socio de prueba propio (créalo con «Nueva alta» y un email `@example.com`), no con socios reales: la base tiene sus emails.

- [x] **Mi cuenta → Mis cuotas** se ve bien en ordenador y en móvil: estado, tipo, servicios con precio y los dos formularios. (12/11/2026)
- [x] En «Cambiar mis servicios», al marcar Entrenamiento genérico sale la opción; los servicios incompatibles se bloquean. (12/11/2026)
- [x] Pide un cambio: sale «Tu solicitud pendiente» con la fecha calculada y «Cancelar solicitud». Cancélala y pide otra. (12/11/2026)
- [x] **Socios → Solicitudes** muestra la petición en «Cambios y bajas pedidos por socios»; el enlace lleva a la ficha. (12/11/2026)
- [x] En la ficha, «Cambios, congelación y baja»: apruébala desde un mes. Llega al socio el email «Resultado de solicitud» con buen aspecto. (12/11/2026)
- [x] Rechaza otra con motivo: llega el email con el motivo. (12/11/2026)
- [x] **Cambiar servicios o tipo** desde la ficha, «Desde el 1 de» un mes: sale en la tabla de programados. Pulsa «Anular». (12/11/2026)
- [x] **Al momento:** sin marcar la confirmación da error; marcándola y con motivo se aplica hoy. (12/11/2026)
- [x] **Congelar** con «Congelación inmediata»: queda programada para el 1 del mes siguiente y el socio sigue con reservas. «Adelantar o alargar la vuelta» cambia la fecha. (12/11/2026)
- [x] **Dar de baja** desde un mes: llega «Confirmación de baja». El socio sigue activo hasta ese día. (12/11/2026)
- [x] **Socios → «Ejecutar ahora»**: muestra el resumen; pulsado dos veces no aplica nada la segunda vez. (12/11/2026)
- [x] **Usuarios → editar** al socio: no salen tarifa, modalidad, natación, directiva ni estado; sale el recuadro «Socio: …» con el botón a la ficha. El listado de Usuarios muestra «Servicios», «Natación» y «Tipo de socio». (12/11/2026)
- [x] **Sulayr Info** (por tarifa, por estado y nadadores) muestra a los socios en su grupo. (12/11/2026)
- [x] **Sulayr Info → por tarifa → «Mes siguiente»** (spec 20.9): con un cambio de servicios, una congelación y una baja programados para el 1 del mes siguiente, el primero sale marcado «Cambio» en su grupo nuevo con «antes: …» y los otros dos en «Salen del listado». «Mes actual» sigue igual. (25/11/2026, en PROD)
- [x] Un socio de baja entra en Mi cuenta: no ve «Perfil de deportista» ni «Documentos»; sí «Mis cuotas», monedero y pedidos. (12/11/2026)

### 6 bis. Parte D en local

Con socios de prueba propios (`@example.com`). En Socios → Ajustes → Recibos pon un «Primer mes con recibos» para poder generar. Al generar un mes se crean recibos de todos los socios activos de la copia: no actives el aviso por email del recibo mensual con socios reales.

- [x] **Socios → Recibos**: generar el mes; la tabla y los totales se ven bien. Abrir un recibo: líneas, «Ver recibo (PDF)», línea manual, apuntar pago (Bizum y monedero) y borrar un pago con motivo. (12/11/2026)
- [x] **Ordenar los listados** (spec 20.10): en Socios y en Socios → Recibos, cada cabecera ordena al pulsarla y el segundo clic invierte el orden. «Estado» sigue el orden lógico (en recibos, «Impagado» primero). Al cambiar el filtro de estado o el mes se mantiene el orden. Las cabeceras se leen bien en el fondo oscuro.
- [x] El PDF se ve bien en el ordenador y en el móvil (logo, datos del club y del socio, líneas, total y estado). (12/11/2026)
- [x] **Exportar a Excel (CSV)** se abre en Excel con columnas separadas, tildes y euros con coma. (12/11/2026)
- [x] **Ficha del socio**: bloques «Recibos», «Subvenciones», «Retribución mensual de la junta» y «Welcome pack». Crear y terminar una subvención; el recibo del mes sale «desfasado» y se regenera. (12/11/2026)
- [x] **Mi cuenta → Mis cuotas** con el socio de prueba, en ordenador y móvil: «Tus recibos» se despliega, se ven líneas y pagos, y «Ver recibo» abre el PDF. Con la URL de un recibo de otro socio sale «No puedes ver este recibo». (12/11/2026)
- [x] **Tareas pendientes**: filtrar por paso y por alta/cambio/baja y «Marcar hecho». (12/11/2026)
- [x] **Entrenador**: «Copiar texto» copia al portapapeles y se pega bien en WhatsApp. «Enviar por email» (con tu email en Ajustes) llega con buen aspecto. (12/11/2026)
- [x] **Welcome pack**: registrar una entrega desde la ficha; el socio desaparece de «sin ninguna entrega». (12/11/2026)
- [x] **Identidad Sulayr** en Recibos, Tareas pendientes, Entrenador, Welcome pack y los bloques de la ficha: título en Archivo con la franja tricolor, tablas con cabecera Noche, cifras en mono, acción principal en Sol. Nada de texto claro sobre fondo claro. Ver también a 390 px de ancho. (12/11/2026)
- [x] **Mis cuotas → Tus recibos** con la marca: mes en Archivo, importes en mono, estado en menta (pagado), cielo (parcial) o sol (impagado). (12/11/2026)
- [x] **Identidad en las partes B y C**: Socios, la ficha (con «Cambios, congelación y baja» como tarjetas desplegables), Solicitudes, Nueva alta, el formulario `/hazte-socio/` (grupos, errores en Noche con filete Sol, «Enviar solicitud» en Sol) y Mis cuotas, en ordenador y a 390 px. (12/11/2026)
- [x] **Emails con la marca** (con tu email en una solicitud de prueba): bienvenida con el escudo visible sin «Mostrar imágenes», titular, botón «Crear mi contraseña» en Sol y firma con filete menta. Revisa también rechazo, resultado de solicitud y confirmación de baja. (12/11/2026)

## En PROD, tras subir con FileZilla

El proceso completo de B, C y D juntas está en [despliegue-prod.md](despliegue-prod.md). Estas casillas son las comprobaciones que hay que hacer después.

### 7. Puesta en marcha

- [x] wp-admin carga y salen Socios → Solicitudes y Nueva alta. Esto confirma que funciona con el PHP de PROD. (12/11/2026, PHP 8.2)
- [x] Socios → Ajustes con los textos reales: WhatsApp, email del club, consentimientos con su versión y emails. (12/11/2026)
- [x] Página con `[sulayr_solicitud_alta]` creada y enlazada. (12/11/2026)

### 8. Prueba completa con un email propio

- [x] Envía una solicitud: llega el aviso al Gmail del club. (12/11/2026)
- [x] Envía otra desde otra conexión (p. ej. el móvil con datos). En Socios → Solicitudes, las IP son distintas. (12/11/2026, revisado en el paso 7 del despliegue) Si son iguales, el límite de 3 por hora es común para todos: súbelo en Ajustes.
- [x] Aprueba y revisa la bienvenida en el correo, también en el móvil. (12/11/2026)
- [x] Después, da de baja al socio de prueba o rechaza la solicitud. (12/11/2026)

### 9. Parte C en PROD (spec 19.5)

- [x] Tras subir y borrar los archivos, «Mis cuotas» abre en Mi cuenta (si da 404, guardar Ajustes → Enlaces permanentes).
- [x] La ficha de Diego Lardón muestra la baja programada para el 1 de enero de 2027. (12/11/2026)
- [x] «Ejecutar ahora» en Socios no aplica nada inesperado. (12/11/2026)
- [ ] El 1 de enero de 2027, Diego Lardón está de baja. (**pendiente: 1 de enero de 2027**)

### 9 bis. Parte D en PROD (spec 20.6)

- [x] Tras subir, salen Socios → Recibos, Tareas pendientes, Entrenador y Welcome pack. Herramientas → Salud del sitio no avisa de que falten DOM, mbstring o GD. (12/11/2026)
- [x] Ajustes → Recibos revisados y retribución de la junta puesta en cada ficha. «Primer mes con recibos» decidido (ver Diego Lardón en 20.7). (12/11/2026)
- [x] Generar el primer mes y revisar varios recibos y su PDF, en especial uno de la junta y uno con natación de la junta. (12/11/2026)
- [ ] El día 1 siguiente, sin pulsar nada: los recibos del mes se generaron solos y la retribución de la junta está en el monedero una sola vez. (**pendiente: 1 de diciembre de 2026**)
- [ ] El día de penalización, «Aplicar penalización a impagados» solo añade la línea a los pendientes. (**pendiente: 20 de noviembre de 2026**)
- [x] Con tu email en «Emails del entrenador», «Enviar por email» del listado llega con la banda Noche, el escudo y la franja tricolor; revísalo en Gmail y en el móvil. Si activas un momento el aviso de recibo mensual con un socio de prueba, lo mismo con ese email. (12/11/2026)

### 9 ter. Pestaña «Mis recibos» (spec 20.8)

- [x] En local, en ordenador y móvil: «Mis recibos» sale detrás de «Mis cuotas», lista todos los recibos (también los de 0 €, «No aplica»), se despliegan y «Ver recibo» abre el PDF. «Mis cuotas» muestra el resumen y «Ver mis recibos». (12/11/2026)
- [x] En PROD, tras subir: lo mismo con un socio de prueba, y el texto del email del recibo mensual cambiado a «Mis recibos». (12/11/2026)

### 10. Al día siguiente

- [ ] Herramientas → Salud del sitio sin avisos de WP-Cron. (**pendiente: 13 de noviembre de 2026**)
- [ ] Si se aprobó un alta con fecha futura, ese día pasa a «Activo». (**pendiente: el día de la fecha de alta**)

### 11. Servicio de Competición (spec 21)

La lógica se comprobó en local con WP-CLI (spec 21.5) y a mano en el navegador el 2 de diciembre de 2026, con el usuario 4 como socio de prueba y los emails retenidos en MailHog. Los cambios «al momento» piden marcar «Confirmo que el recibo de este mes no está pagado» y escribir un motivo. Solo se comprobaron con WP-CLI: el error al aprobar una solicitud incompatible (los formularios no dejan provocarlo), que el alta y la baja del club no mandan los emails nuevos y que el aviso no sale si nadie tiene Competición.

En local, con Competición creada como en 21.2 y un socio de prueba con Entrenamientos:

- [x] El formulario público no muestra Competición aunque «Aparece en el formulario público» esté marcado. (S-a)
- [x] Un socio sin Competición no la ve en Mis cuotas. (S-a)
- [x] El gestor cambia Entrenamientos por Competición desde el 1 del mes siguiente: llega `service_assigned` (al socio, al tutor si es menor y al club) con servicio, precio y fecha. (S-e)
- [x] Ese mes, el recibo tiene Competición a mes completo y no Entrenamientos. (S-d)
- [x] Con Competición, Mis cuotas la muestra con su precio, marcada y bloqueada; Entrenamientos sale deshabilitado con «No se puede combinar con «Competición»». (S-b, S-c)
- [x] Una petición manipulada sin Competición la conserva; una con Competición de un socio que no la tiene se rechaza. (S-b)
- [x] Con una solicitud pendiente, el gestor no puede asignar ni quitar Competición. Aprobar una solicitud incompatible con los servicios vigentes da el error de incompatibilidad. (S-f)
- [x] Anular el cambio programado envía `service_change_cancelled`; quitar Competición envía `service_removed`. Un alta con Competición solo envía `welcome` y una baja del club solo `leave`. (S-e)
- [x] Socios → «Por servicio» lista a los de Competición del mes actual y del siguiente, copia el texto y exporta el CSV. (S-g)
- [x] Con «Fin de temporada» a 15 días o menos, sale el aviso en Socios; se descarta y no vuelve esa temporada; sin nadie con Competición no sale. (S-h)
- [x] Congelación inmediata: el recibo del mes conserva Competición y el mes siguiente no hay recibo. (S-i)
- [x] Ningún otro socio ve el precio de Competición (formulario público, Mis cuotas, perfil, emails del entrenador).

En PROD, después del despliegue:

- [x] Competición creada con el precio real y las casillas de 21.2; el primer deportista asignado recibe el email y su recibo sale bien.

### 12. Gestión de socios, fase 1 (spec 22)

Probado en local el 4 de diciembre de 2026 en la rama `gestion-socios-fase1`, con Chrome sin interfaz, el usuario 4 como socio y gestor y los emails retenidos en MailHog. La lógica (G-c, G-g a G-o) la cubre `tests/wp/check-gestion-socios.php`.

En local:

- [x] Escribir «garcía», «garc» o un DNI filtra al momento sin recargar, sin distinguir tildes ni mayúsculas, incluye socios de baja y muestra «Buscando en todos los estados». (G-a)
- [x] Servicio «Natación» con «Con impagado» deja 4 socios; los contadores de estado cambian; la URL guarda los filtros y al recargar sale igual; ordenar una columna los conserva. (G-b)
- [x] El contador «N socios de M» cambia al buscar y filtrar.
- [x] Avisos con datos reales: «Impagado» en rojo, «Pendiente» en ámbar, «Sin tarjeta» (usuario 4, medio «Tarjeta»), «Baja el 01/01/2027» (Diego Lardón, congelado hasta esa fecha: no sale «Vuelve el»). Solicitud pendiente vencida en rojo, comprobada con una solicitud de prueba. (G-d)
- [x] El listado hace 30 consultas con 82 socios, sin consultas por socio (`MemberListData` en 0,1 s; la página, 0,46 s). (G-e, local)
- [x] Desde el listado filtrado, la ficha muestra «1 / 82» y «Siguiente» lleva al socio siguiente; «Volver a socios» vuelve al mismo listado; entrando a la ficha sin pasar por el listado no salen. (G-f)
- [x] «Editar datos» con un teléfono incorrecto vuelve abierto, con el error y lo escrito; sin cambios dice «No has cambiado nada». (G-h)
- [x] El gestor cambia el email del usuario 4: WordPress avisa a la dirección antigua y reservas tiene el email nuevo. (G-i)
- [x] En Mi cuenta → Detalles de la cuenta, nombre y apellidos son de solo lectura con la nota; quitando el bloqueo a mano, el servidor no los cambia. (G-m)
- [x] Pedir un email nuevo en Detalles de la cuenta: sale solo el aviso del enlace y «Pendiente de confirmar · Cancelar»; llega el email de confirmación con el botón; el enlace abierto sin sesión cambia el email (cuenta, facturación y reservas) y avisa a la antigua; abierto otra vez da «no es válido o ha caducado»; «Cancelar» lo anula. (G-l)
- [x] El menú de Mi cuenta del usuario 4 tiene «Gestión del club», que lleva a Socios. (G24)
- [x] A 360 px de ancho, el listado, los filtros, la ficha, el formulario de datos y Solicitudes no se salen de la pantalla; las tablas se desplazan dentro de su caja. (G-p)

Desplegado en staging y PROD el 4 de diciembre de 2026. En PROD, después del despliegue:

- [x] El listado carga en menos de los 1,9 s medidos el 4 de diciembre de 2026: 1,8 s. (G-e) (04/12/2026)
- [x] Un cambio de email desde Mi cuenta con una dirección propia: llega el enlace, al abrirlo cambia en el club y en reservas, y la dirección antigua recibe el aviso. (04/12/2026)
- [x] Un gestor de tienda o de ranking que no gestiona socios ve «Gestión del club» y llega a su pantalla. (04/12/2026)

### 13. Gestión de socios, fase 2 (spec 23)

Probado en local el 11 de diciembre de 2026 en la rama `gestion-socios-fase2`, con Playwright y Chrome sin interfaz, el usuario 4 como socio y gestor (solicitudes desde Mi cuenta → Mis cuotas) y los emails en MailHog. En local se pegaron antes los textos nuevos de `request_club` y `change_result` (paso H18). La lógica (H-a a H-c, H-f a H-j) la cubre `tests/wp/check-gestion-socios-fase2.php`. Las solicitudes de prueba quedaron rechazadas o anuladas.

En local:

- [x] Ficha de un socio activo con deuda, uno congelado con vuelta, uno con baja programada y uno de baja: las cuatro tarjetas (Estado, Cuota, Pagos, Pendiente) tienen datos correctos y sus enlaces llevan a su sección. La rejilla muestra la edad («menor» si lo es) y el consentimiento de imagen. (H-d) Corregido en la prueba: un congelado con baja programada salía también con «Vuelve el», y la tarjeta Cuota de un congelado o de baja daba la cuota entera; ahora da 0,00 € y, si es congelado, «Congelado: sin recibo».
- [x] Socios → Solicitudes: las pestañas Todas, Altas, Cambios y Bajas y los estados filtran bien; las pendientes salen por fecha límite y cada una con su resumen («quita Natación · −25,00 €/mes»). (H-e)
- [x] La página de un cambio muestra la situación, la comparativa con «Si se aprueba» y «Si lo aplicas al momento», y la decisión. Aprobar y rechazar (eligiendo un motivo guardado) mandan el email al socio con sus servicios y cuota o con el motivo, y vuelven a la bandeja. Probado con un cambio (rechazado y aprobado) y una baja (rechazada y aprobada, con el email de confirmación de baja). (H-f) Corregido: la nota de la bonificación decía «Bonificación: −22,00 €» bajo un importe ya neto; ahora dice «Con 22,00 € de bonificación».
- [x] La ficha de un socio con solicitud pendiente solo tiene el aviso con «Revisar la solicitud». (H-f, H12)
- [x] El email al club de una solicitud lleva el resumen y el botón, que abre su página. (H-h)
- [x] El registro de la ficha muestra las filas «Email: …» con el asunto y los destinatarios. (H-i)
- [x] Socios → Recibos → Pendiente de cobro: los importes coinciden con la columna Avisos del listado; ordenar y «Solo impagados» funcionan; el CSV se abre en Excel con tildes y sale igual que la tabla. (H-j) En local: 44 socios y 1.948,50 €, sin diferencias con el listado; el CSV lleva BOM y el mismo filtro y orden; sin sesión no se descarga.
- [x] En la ficha, «Cambiar servicios o tipo de socio»: marcar o desmarcar servicios, cambiar la opción, el tipo o la fecha actualiza la vista previa sin recargar, con el mismo total que la comparativa al guardar. (H-k)
- [x] «Al momento» sale desactivado con un recibo del mes con pagos y se puede elegir sin pagos; no hay casilla de confirmación. (H-g)
- [x] A 360 px de ancho, la ficha con el resumen, la página de la solicitud y «Pendiente de cobro» no se salen de la pantalla. (H-l) Corregido: el bloque de la fecha (el `fieldset` no encogía), la fecha límite y el desplegable de motivos se salían.

Desplegado en staging y PROD el 11 de diciembre de 2026. En staging y PROD, después del despliegue:

- [x] Los textos nuevos de `request_club` y `change_result` están pegados en Socios → Ajustes → Emails (H18). (11/12/2026)
- [x] «Pendiente de cobro» carga y su total cuadra con el de los recibos pendientes. (11/12/2026)
- [x] Una solicitud real o de prueba se decide desde su página y el socio recibe el email. (11/12/2026)

### 14. Gestión de socios, fases 3 y 4 (spec 24)

Probado en local el 11 de diciembre de 2026 en la rama `gestion-socios-fase3-4`, con Playwright y Chrome sin interfaz, el usuario 4 como socio y gestor y los emails en MailHog. La lógica la cubre `tests/wp/check-gestion-socios-fase3.php`. La solicitud de prueba se anuló y los pasos que creó se borraron.

En local:

- [x] El menú tiene Inicio, Socios, Solicitudes, Recibos, Listados (con la insignia), Servicios, Monedero y Ajustes; el clic en «Socios» abre Inicio. Entrenador marca «Listados», Nueva alta marca «Socios», Añadir servicio marca «Servicios», y Añadir movimiento y Estado del monedero marcan «Monedero»; cada página con sus pestañas y su título. (I-d) Repetido el 11 de diciembre de 2026 tras separar Servicios y Monedero.
- [x] Inicio: los contadores coinciden con Solicitudes, Tareas pendientes y «Pendiente de cobro» (1.948,50 €); «Ejecutar ahora» está abajo y ya no en el listado. (I-e)
- [x] Ficha: índice y cinco secciones; «Nueva subvención», «Registrar entrega» y la retribución, plegados; historial con «Precio entonces», estados y tipo. (I-a, I-b)
- [x] Registro: 50 filas de 82, «Ver más» enseña el resto; filtrar por área «notas» y por autor «Sistema» funciona sin recargar. (I-c)
- [x] Nota: añadir destacada (sale arriba del resumen y como «Nota» en el listado) y borrar desde «Editar». (I-f)
- [x] Mis cuotas: «Ahora pagas 40,50 € al mes»; al cambiar la opción, «Con este cambio pagarás … desde el 01/01/2027». (I-g)
- [x] Listado: «Copiar emails» de lo filtrado (5), «Exportar CSV» con BOM, `;` y las 9 columnas, y «1 marcados» al marcar una fila; enlaces Recibos, Cambiar y Pasos por fila. (I-h)
- [x] «Crear reingreso» en la ficha de una socia de baja abre Nueva alta con sus datos. (I-i)
- [x] Tareas pendientes: marcar dos pasos y «Marcar como hechos». (I-j)
- [x] «Aprobar con cambios»: si es lo mismo que pidió, avisa; con otra opción y motivo, aprueba, la página muestra lo pedido, lo aprobado y el motivo, y el email dice «aprobada con cambios», lo aprobado y el motivo. (I-l)
- [x] A 360 px, Inicio, el listado, la ficha, Tareas pendientes, Entrenador, Servicios y Mis cuotas no se salen de la pantalla. (I-m) Corregido: el formulario de filtros de Tareas pendientes se salía.

Desplegado en staging y PROD el 11 de diciembre de 2026. En staging y PROD, después del despliegue:

- [x] La tabla de notas existe (Socios → Inicio carga; añadir y borrar una nota de prueba en una ficha). (11/12/2026)
- [x] El menú tiene 8 entradas e Inicio da números razonables. (11/12/2026)
- [x] «Exportar CSV» descarga y se abre en Excel con tildes. (11/12/2026)

### 15. Email de los movimientos del monedero (spec 9.4)

Probado en local el 28 de diciembre de 2026 en la rama `aviso-monedero-y-colores`. `tests/wp/check-wallet-notices.php`, 15 comprobaciones: ingreso y cargo, socio y tutor, texto y saldo, a mano y automático, y que no avisa al editar, borrar, restaurar ni con importe cero.

En local, en el navegador:

- [x] Un movimiento creado en Monedero → Añadir movimiento envía un email con el concepto, el importe, la fecha y el saldo.
- [x] Volver a guardarlo, o guardar uno anterior a este cambio, no envía nada.

Desplegado en staging y PROD el 28 de diciembre de 2026 (copias `20261228-115727` y `20261228-115859`):

- [x] Staging: un movimiento de prueba genera un solo email, con todos los marcadores rellenos (correo interceptado, datos borrados).
- [x] PROD: texto por defecto, enlace a Mi monedero y ganchos cargados, sin crear datos.
- [ ] PROD: el primer movimiento real llega por email al socio.

### 16. Grupo propio en «Sulayr Info» por tarifa (spec 21.6)

Comprobado en local el 30 de diciembre de 2026 en la rama `feature/public-comp-calendar` con `tests/wp/check-plan-groups.php`, 20 comprobaciones (S-j a S-m).

- [x] Local, en el navegador: el grupo «Competición» sale detrás de los de Entrenamientos, con cuántos son, en «Mes actual». (30/12/2026)

Desplegado en staging y PROD el 30 de diciembre de 2026 (copias `20261230-104914` y `20261230-105210`). Comprobado con WP-CLI, sin crear datos:

- [x] Staging: con dos deportistas en Competición dentro de una transacción deshecha, sale el grupo con 2 y el total no cambia (48).
- [x] PROD: en «Mes siguiente» (enero de 2027), Competición sale con 8, que antes estaban en «Básica», y el total sigue en 45. En «Mes actual» nadie lo tiene todavía y no sale el grupo.

### 17. Editar y eliminar subvenciones (spec 25)

Comprobado en local el 1 de enero de 2027 en la rama `feature/edit-subsidies` con `tests/wp/check-subsidies.php`, 16 comprobaciones. También correctas las de gestión de socios (fases 1 a 3), pagos y cobro mensual.

Desplegado en staging y PROD el 1 de enero de 2027 (copias `20270101-090656` y `20270101-090930`), sin cambios de esquema:

- [x] Staging: probado por el club. (01/01/2027)
- [x] PROD: archivos iguales a `main`, código nuevo cargado y páginas principales correctas, sin tocar ninguna subvención. (01/01/2027)
- [ ] PROD: la primera edición de una subvención real recalcula el recibo del mes.
