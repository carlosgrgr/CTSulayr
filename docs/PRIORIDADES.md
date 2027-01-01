# Prioridades

4 de diciembre de 2026 · Estado: orden cerrado. Los puntos 1 a 3 están definidos, el punto 4 está valorado, el punto 5 está cerrado y desplegado en PROD, el punto 6 está en definición y el punto 7 (mejoras de la gestión de socios) está auditado y su fase 1 cerrada y desplegada en PROD el 4 de diciembre de 2026; la fase 2, cerrada y desplegada en PROD el 11 de diciembre de 2026; las fases 3 y 4 (spec 24), cerradas y desplegadas en PROD el 11 de diciembre de 2026. El 11 de diciembre de 2026 se añadieron los puntos 8 a 11: el punto 8 (calendario de competiciones) está implementado y desplegado en PROD el 12 de diciembre de 2026, y los puntos 9 a 11 salen de él y están sin definir. El 17 de diciembre de 2026 se añadió el punto 12 (redirecciones de acceso del socio), definido ese día a partir de la auditoría SEO e implementado y desplegado en PROD el 29 de diciembre de 2026.

Este documento fija el orden de lo que falta por definir. No es una spec y no cambia requisitos ya escritos. Una fila de aquí no se implementa hasta que tenga su propio documento.

El orden es el de la lista. Definir una tarea no adelanta las siguientes.


| Orden | Tarea                              | Estado                      | Documento cercano                                                                   |
| ----- | ---------------------------------- | --------------------------- | ----------------------------------------------------------------------------------- |
| 1     | Facturación Reservas               | Cerrada, desplegada en PROD | [SPEC-FACTURACION-RESERVAS.md](reservas/SPEC-FACTURACION-RESERVAS.md)               |
| 2     | Tienda online                      | Cerrada, desplegada en PROD | [SPEC-TIENDA-ONLINE.md](club/SPEC-TIENDA-ONLINE.md)                                 |
| 3     | Pago online                        | En PROD; todos con tarjeta  | [SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md](club/SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md) |
| 4     | Rentabilidad frente a SportEasy    | Cerrada: SportEasy de baja  | [SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md](club/SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md) |
| 5     | Servicio de Competición            | Cerrada, desplegada en PROD | [SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md](club/SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md)     |
| 6     | Consentimiento legal (RGPD y LOPD) | En definición               | [SPEC-PROTECCION-DE-DATOS.md](club/SPEC-PROTECCION-DE-DATOS.md)                     |
| 7     | Mejoras de la gestión de socios    | Auditada; fase 1 en PROD (spec 22); fase 2 en PROD (spec 23); fases 3 y 4 en PROD (spec 24) | [AUDITORIA-MEJORAS-GESTION-SOCIOS.md](club/AUDITORIA-MEJORAS-GESTION-SOCIOS.md) |
| 8     | Calendario de competiciones        | En PROD desde el 12 de diciembre de 2026; calendario del entrenador (§19) definido, sin implementar | [SPEC-CALENDARIO-COMPETICIONES.md](club/SPEC-CALENDARIO-COMPETICIONES.md)           |
| 9     | Primas con importe y monedero      | Sin definir                 | [SPEC-CALENDARIO-COMPETICIONES.md](club/SPEC-CALENDARIO-COMPETICIONES.md)           |
| 10    | Competiciones propias fuera de la FATRI | Sin definir            | [SPEC-CALENDARIO-COMPETICIONES.md](club/SPEC-CALENDARIO-COMPETICIONES.md)           |
| 11    | Valoración tras la competición     | Sin definir                 | [SPEC-CALENDARIO-COMPETICIONES.md](club/SPEC-CALENDARIO-COMPETICIONES.md)           |
| 12    | Redirecciones de acceso del socio  | Hecha, en PROD              | [SPEC-REDIRECCIONES-DE-ACCESO.md](club/SPEC-REDIRECCIONES-DE-ACCESO.md)             |
| 13    | Documentos que sube el socio      | Cerrada, en PROD y aceptada el 30 de diciembre de 2026 | [SPEC-DOCUMENTOS.md](club/SPEC-DOCUMENTOS.md) §14 |


El documento cercano no es la definición de la tarea. Hay que confirmar si vale o si la tarea es otra cosa.

## 1. Facturación Reservas

[SPEC-FACTURACION-RESERVAS.md](reservas/SPEC-FACTURACION-RESERVAS.md) describe el coste mensual del sistema de reservas y la liquidación con CN Nazarí. Sus decisiones (P1 a P4 y D5 a D16) están cerradas en su sección 12. El plugin es `sulayr-reservas`.

Esta prioridad es esa spec. Está cerrada, en `main` y desplegada en PROD el 28 de octubre de 2026. El enlace «Facturación» del menú del panel está visible para quien tenga `sulayr_view_billing`.

## 2. Tienda online

WooCommerce ya está en el sitio del club, con el catálogo de equipación 2025-2026 en PROD. El área del deportista es Mi cuenta.

[SPEC-TIENDA-ONLINE.md](club/SPEC-TIENDA-ONLINE.md) define lo que falta: nombre a estampar en los tritrajes y exportación a CSV de los pedidos seleccionados. Cerrada el 9 de noviembre de 2026: en `main` (`2f9e0503f` y `79ce29b9b`) y desplegada en PROD ese mismo día. Manual en `club-triatlon-sulayr/MANUAL-TIENDA.md` y guía para la junta en `docs/club/tienda-online/guia-tienda-sulayr.html`. El plugin es `club-triatlon-sulayr`.

## 3. Pago online

[SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md](club/SPEC-COBROS_DE_CUOTAS_DESDE_LA_WEB.md) define el pago online con el TPV virtual (Redsys) en `club-triatlon-sulayr`. Definida el 17 de noviembre de 2026 (decisiones C1 a C30). Cubre las dos cosas: la tienda con tarjeta (parte A, módulo oficial de Redsys) y el cobro automático de las cuotas con la tarjeta guardada (partes B a D). La parte B está en desarrollo en la rama `pago-online-parte-b`: los pasos B1 (base sin conexión con Redsys) y B2 (pago desde Mis recibos) están hechos y probados en local el 17 de noviembre de 2026, también a mano en el navegador, y el paso B3 (cobro con la tarjeta guardada) el 23 de noviembre de 2026, probado contra el entorno de pruebas de Redsys (spec §11). No está en `main` ni en PROD. La parte C (cobro mensual) está en desarrollo en la rama `pago-online-parte-c`, que sale de `pago-online-parte-b`: pasos C1 y C2 hechos y probados en local el 23 de noviembre de 2026 (spec §12). El banco dio de alta el TPV virtual el 23 de noviembre de 2026. Las credenciales de pruebas del club llegaron el 24 de noviembre de 2026 y la prueba de punta a punta con ellas salió bien ese día, cobro MIT incluido (spec §11.2). El terminal sigue en el entorno de pruebas. Subido a staging el 25 de noviembre de 2026 (`docs/club/pago-online/despliegue-staging.md`): pago, cobro con la tarjeta guardada, venta denegada y cobro mensual correctos. Pruebas en staging terminadas. En PROD desde el 1 de diciembre de 2026: la tienda cobra con tarjeta en real; el pago de cuotas está en pausa hasta que el banco active «Tarjeta en Archivo» en el terminal real (spec §16). El banco lo activó el 9 de diciembre de 2026: se quitó la pausa y empezó el piloto con un grupo de socios (spec §16.2). El piloto fue bien y ese día se pasó a todos los socios a la tarjeta (C26, spec §16.3). Pago de recibos con el monedero desde Mis recibos (spec §18): programado y probado el 1 de enero de 2027 en la rama `feature/wallet-receipt-payment`; pendiente de merge en `staging` y `main` y de desplegar, después del 11 de enero de 2027.

Desde el 11 de noviembre de 2026, [SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md](club/SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md) define los recibos mensuales y el control manual de pagos sobre los que se apoyará el cobro online, y elimina la integración con Stripe. No define el cobro online.

## 4. Rentabilidad frente a SportEasy

Valorada el 28 de octubre de 2026 y cerrada: el club cobra con el TPV y SportEasy está dado de baja (confirmado el 1 de enero de 2027). Lo que sigue es la valoración de entonces. SportEasy se usa solo para cobrar. La diferencia de dinero con el TPV virtual es pequeña, unos 20 € al año arriba o abajo. El motivo para el TPV es el tiempo de gestión: la tarjeta se guarda una vez, el cobro mensual es automático y los pagos quedan en la web, sin Excel.

Las cifras y la cuenta están en la spec de pago online. El banco respondió el 17 de noviembre de 2026: permite el cobro automático (pagos MIT, sin coste adicional) y no rebaja los 5 € al mes. La diferencia de dinero con SportEasy se queda en unos 20 € al año arriba o abajo.

## 5. Servicio de Competición

Añadido el 2 de diciembre de 2026, delante del consentimiento legal. Cada temporada, la junta y el comité deportivo eligen a los deportistas de la sección de competición. Competición es un servicio más de `club-triatlon-sulayr`, que solo asigna un gestor de socios y que se cobra en los recibos mensuales. Su precio solo lo ven el deportista que lo tiene y los gestores.

Definido el 2 de diciembre de 2026 en la sección 21 de [SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md](club/SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md) (decisiones S1 a S15), con sus pruebas y los pasos de despliegue en PROD. Implementado el 2 de diciembre de 2026, comprobado en local con WP-CLI y en el navegador, y ese mismo día en `main` y desplegado y probado en staging y PROD. El código nuevo es genérico:

- la casilla «Solo lo asigna un gestor» en el servicio;
- emails al asignar, al quitar y al anular un cambio programado;
- la pantalla Socios → «Por servicio», con copia en texto y CSV;
- un recordatorio de fin de temporada para los gestores.

## 6. Consentimiento legal (RGPD y LOPD)

[SPEC-PROTECCION-DE-DATOS.md](club/SPEC-PROTECCION-DE-DATOS.md), en definición desde el 17 de noviembre de 2026. Alcance decidido con el club ese día (L1 a L9): lo que el pago online exige (autorización de cargos recurrentes, información y cambios en la política de privacidad) y la conservación real (anonimizar a los antiguos socios con un botón del gestor, y plazos de la tienda, el TPV, el registro de cambios y las cuentas sin socio). Los textos legales los redacta Claude como borradores y los aprueba la junta. Los documentos internos (registro de actividades, encargados, brechas, derechos y confidencialidad) se preparan como borradores en Drive. Quedan fuera el sitio de reservas y las herramientas de exportar y borrar de WordPress. Las propuestas L10 a L27 están pendientes de confirmar, salvo L18 y L19, confirmadas e implementadas el 1 de diciembre de 2026 (rama `pago-online-c11`). Ese día se prepararon la política de privacidad v2 y el email a los socios (`docs/club/pago-online/`), y la junta los aprobó junto con el texto de la autorización de cargos; se publicaron, y se mandó el email, en el despliegue a PROD del 1 de diciembre de 2026. Ese día se preparó el borrador del registro de actividades de tratamiento (en Drive).

La política de privacidad, la de cookies y los consentimientos del formulario de alta ya existen. Están en PROD desde el 11 y el 12 de noviembre de 2026 (parte B de [SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md](club/SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md)).

## 7. Mejoras de la gestión de socios

Añadido el 4 de diciembre de 2026. [AUDITORIA-MEJORAS-GESTION-SOCIOS.md](club/AUDITORIA-MEJORAS-GESTION-SOCIOS.md) analiza el listado, las solicitudes, la ficha, los cambios de servicios y cuotas y el resto de la gestión de socios de `club-triatlon-sulayr`. Propone 29 mejoras en cuatro fases (sección F) y descarta una. El club respondió a las dudas ese mismo día (sección G): el gestor edita email y sexo, reservas tiene que reflejar el cambio de email, el socio no puede pedir congelaciones, hay 2 o 3 solicitudes al mes y la gestión se hace sobre todo desde PC, funcional en el móvil.

La auditoría no es una spec. Cada fase necesita su propio documento antes de implementarse. Se empieza por la fase 1 (búsqueda, filtros y situación en el listado; edición de datos por el gestor; email con confirmación y sincronización con reservas desde Mi cuenta; fecha límite de decisión de las solicitudes), definida el 4 de diciembre de 2026 en la sección 22 de [SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md](club/SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md) (decisiones G1 a G24). Implementada y probada en local el 4 de diciembre de 2026 en la rama `gestion-socios-fase1`, en `main` (`9044fc1b3` y `c56c477e0`) y desplegada en staging y PROD ese mismo día, con las comprobaciones de PROD hechas. Además de lo previsto en la auditoría, bloquea el cambio de nombre del deportista en Detalles de la cuenta, como manda D33, y añade «Gestión del club» al menú de Mi cuenta de los gestores (G24). La fase 2 (comparativa de cuota, resumen de la ficha, bandeja y página de las solicitudes, emails con resumen, registro de emails enviados, vista de cobros pendientes y vista previa del cambio) está definida desde el 4 de diciembre de 2026 en la sección 23 de la misma spec (decisiones H1 a H24), aprobada, implementada y desplegada en staging y PROD el 11 de diciembre de 2026. Las fases 3 y 4 (ficha por secciones, historial y registro filtrable, menú de 8 entradas con Inicio, notas internas, total en Mis cuotas, selección y CSV en el listado, reingreso, pasos en bloque, cambios agrupados y «Aprobar con cambios») se hicieron a la vez: definidas en la sección 24 de la spec (decisiones I1 a I13) e implementadas y comprobadas en local el 11 de diciembre de 2026 en la rama `gestion-socios-fase3-4`, y desplegada y probada en staging y PROD el 11 de diciembre de 2026.

## 8. Calendario de competiciones

Añadido el 11 de diciembre de 2026. [SPEC-CALENDARIO-COMPETICIONES.md](club/SPEC-CALENDARIO-COMPETICIONES.md) (decisiones K1 a K55), definida con el club ese día y ampliada el 27 de diciembre. El club carga el calendario de la FATRI (también desde CSV), el deportista marca las competiciones que quiere hacer y el club le marca las de objetivo o las pactadas, con prioridad A/B/C. Todo sale en Mi cuenta → Calendario, con el color de su categoría y un icono que dice si la hizo (con su resultado del ranking interno), no la confirmó o no terminó. Incluye avisos de cierre de inscripción, «Objetivos de temporada» para el gestor deportivo, suscripción iCal, resumen de temporada y un bloque público de próximas competiciones. Es un plugin aparte, `sulayr-competition`, que depende de `club-triatlon-sulayr`. Fases 1 a 5 implementadas y probadas en local el 12 de diciembre de 2026 y desplegadas en PROD ese mismo día. K50 a K55 (calendario de todos los deportistas y colores): hechos el 27 de diciembre de 2026 (rama `calendario-panel-y-colores`); en `main` (`93b116df8`), staging y PROD desde ese día.

Ampliado el 30 de diciembre de 2026 (rama `feature/public-comp-calendar`): el calendario anual para el entrenador externo, con enlace privado (K56 a K66, sección 19 de esa spec), hecho ese día; en `main` (`d1354bb3a`), staging y PROD, aceptado por el club y con el enlace creado; y el grupo de Competición en el listado por tarifa de «Sulayr Info» (sección 21.6 de [SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md](club/SPEC-ALTAS-Y-CICLO-DE-VIDA-SOCIO.md)), implementado ese día; en `main` (`391bed699`), staging y PROD.

## 9. Primas con importe y monedero

Añadido el 11 de diciembre de 2026, al definir el punto 8 (K16, K48). Hoy una prima solo se recoge como marca «Pactada» con una nota libre. Falta definir el importe y la condición (qué cuenta como cumplido y quién lo aprueba), un resumen de lo que se debe a cada deportista y su paso al monedero. El documento cercano no es su definición.

## 10. Competiciones propias fuera de la FATRI

Añadido el 11 de diciembre de 2026, al definir el punto 8 (K48). El deportista añade a su calendario una competición que no está en el calendario de la FATRI (una popular o una en el extranjero), que solo ven él y los gestores. Sin definir.

## 11. Valoración tras la competición

Añadido el 11 de diciembre de 2026, al definir el punto 8 (K48). El deportista deja una nota o sus sensaciones sobre una competición hecha, que ven él y los gestores. Sin definir.

## 12. Redirecciones de acceso del socio

Añadido el 17 de diciembre de 2026, a partir de la auditoría SEO ([auditoria-seo.md](club/auditoria-seo.md), hallazgos #3 y #6). [SPEC-REDIRECCIONES-DE-ACCESO.md](club/SPEC-REDIRECCIONES-DE-ACCESO.md) (decisiones N1 a N6), definida ese día. Tres flujos del plugin del club llevaban a las páginas antiguas «Iniciar sesión» y «Perfil de deportista»: el enlace tras restablecer la contraseña, la entrada de un deportista en wp-admin y el cierre de sesión. Ahora llevan a `/mi-cuenta/` (los dos primeros) y a la portada (el cierre de sesión, también el de Mi cuenta). Implementada el 29 de diciembre de 2026; en `main` (`df3df9df2`), staging y PROD desde ese día. Cerrada. Las dos páginas están en borrador en PROD desde el 29 de diciembre de 2026: dan 404 y nada las enlaza. Las plantillas antiguas (N6) se quitaron del plugin el 29 de diciembre de 2026; en `main` (`4e28d7e2d`), staging y PROD desde ese día.
