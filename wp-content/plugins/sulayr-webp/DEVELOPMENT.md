# Sulayr WebP — referencia técnica

**Estado:** hecho y probado en local el 29 de diciembre de 2026, en la rama `sulayr-webp`. En staging (`310b6da10`), en `main` y en PROD (`9dd0d3338`) desde ese día.

Crea en el servidor, con GD, la versión WebP de las imágenes de la biblioteca de medios. Sustituye la conversión de Imagify, limitada por su cuota (hallazgo #2 de [auditoria-seo.md](../../../docs/club/auditoria-seo.md)). No depende del plugin del club, no tiene pantalla de ajustes ni tablas y se activa solo en el blog 1.

## Cómo funciona

- El WebP de `foto.jpg` es `foto.jpg.webp`, en la misma carpeta. Es el nombre que buscan las reglas de Imagify del `.htaccess`, que son las que lo sirven: **Imagify tiene que seguir activo**, o hay que poner esas reglas por separado.
- Las imágenes nuevas se convierten al subirlas (`wp_generate_attachment_metadata`). Un fallo nunca interrumpe la subida.
- Se convierten el archivo principal y sus tamaños. No el original intacto de las fotos grandes (`original_image`), que no se muestra.
- JPEG: WebP con pérdida, calidad 75. PNG: calidad 90, para cuidar textos y bordes, o sin pérdida si así pesa menos (gráficos planos). La transparencia se conserva.
- Si el WebP no pesa menos que el original, se descarta.
- El perfil de color de los JPEG se conserva (muchas fotos de iPhone son Display P3) y la orientación EXIF se aplica a los píxeles. El WebP no lleva los demás datos EXIF, tampoco la ubicación.
- No se convierten: CMYK, perfiles que no son RGB, PNG animados o con perfil de color, ni `sulayr-documentos/`.
- El metadato `_sulayr_webp` de cada imagen guarda lo que ha creado este plugin (fecha del original y MD5 del WebP). Por eso no toca los WebP de Imagify, rehace los suyos si cambia el original y puede deshacer su trabajo.
- Al borrar una imagen se borran sus WebP. Desactivar el plugin no borra nada.

Limitación: recortar o girar una imagen desde «Editar imagen» de la biblioteca crea archivos nuevos que no se convierten hasta ejecutar `generate`. Mientras tanto se ven en su formato original.

## Comandos

```bash
wp sulayr-webp generate --dry-run   # cuenta lo que falta, sin escribir
wp sulayr-webp generate             # crea lo que falta; se puede repetir
wp sulayr-webp delete               # borra solo los WebP de este plugin
```

Los dos admiten `--id=<adjunto>` y `--dry-run`.

## Despliegue

La primera vez, `scripts/deploy.sh <destino> --apply --add plugins/sulayr-webp`. Después, en el servidor: `wp plugin activate sulayr-webp` y los comandos de arriba. Los navegadores guardan las imágenes 7 días, así que quien ya las tenga tarda en ver las nuevas.

## Pruebas

- `cd wp-content/plugins/sulayr-webp/tests && composer install && vendor/bin/phpunit` (sin WordPress).
- `wp eval-file wp-content/plugins/sulayr-webp/tests/wp/check-webp.php` (solo en local; crea y borra sus imágenes y no llama a Imagify).

El 29 de diciembre de 2026, en la biblioteca local: 359 WebP creados y 2 descartados, de 24,2 a 11,8 MB en 22 segundos.

Ese día, en staging: 860 WebP creados en un minuto, de 105,3 a 53,5 MB; 2 descartados, 3 PNG no compatibles (llevan perfil de color o animación) y los 104 archivos con WebP de Imagify, intactos. Los PNG se rehicieron después con calidad 90: sus 194 WebP pasaron de 26,1 a 4,4 MB (originales, 46,3 MB). Una imagen subida por el usuario se convirtió sola, y el servidor de origen entrega el WebP o el original según el navegador.

**Cómo comprobar lo que se sirve:** staging pasa por la CDN de Hostinger (`server: hcdn`), que convierte y recomprime las imágenes por su cuenta, también las que no tienen WebP. Una prueba normal en staging no dice nada del plugin: hay que pedir la imagen al servidor de origen (`curl --resolve`, respuesta con `server: LiteSpeed`). PROD no pasa por la CDN (29 de diciembre de 2026).

En PROD, el 29 de diciembre de 2026: 878 WebP creados en un minuto, de 122,4 a 36,9 MB; 2 descartados, 3 PNG no compatibles y los 146 archivos con WebP de Imagify, intactos. Las 163 imágenes de la portada, el blog, la tienda, «Hazte socio», un producto y una crónica se sirven en WebP. Si se regeneran miniaturas con otro nombre, hay que vaciar la caché de LiteSpeed de las páginas que las usan: la portada en caché seguía apuntando a las antiguas, sin WebP.
