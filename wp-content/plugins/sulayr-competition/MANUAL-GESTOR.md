# Manual del gestor deportivo — Calendario de competiciones

Para quien carga las competiciones de la temporada y marca los objetivos de los deportistas. Los nombres en negrita son los textos de los menús y los botones. No incluye capturas.

## 1. Quién lo gestiona

Un administrador da el rol en **Usuarios** → ficha → **Roles adicionales del club** → **Gestor deportivo**. Desde **Mi cuenta → Gestión del club** se llega a **Competiciones**. Los administradores y el gestor de ranking también pueden usarlo. **Ajustes** solo lo ven los administradores.

## 2. Cargar las competiciones

- **De una en una:** **Añadir competición**. Solo son obligatorios el nombre y la fecha.
- **Desde un archivo:** **Importar CSV**. Descarga el ejemplo, rellénalo y súbelo. Antes de guardar ves una simulación: nuevas, cambiadas, dudosas, sin cambios y con errores. En cada dudosa elige **Es la misma** o **Es nueva**.

Puedes subir el mismo archivo varias veces. Una celda vacía no borra nada, y la importación nunca borra ni cancela competiciones.

Si un evento tiene varias pruebas, crea una por prueba, con un nombre que la distinga: «Triatlón de X (relevos)».

### Colores de las categorías

En **Categorías** eliges el **Color** y el **Orden** de cada una. Las competiciones se ven con ese color en todos los calendarios. Si una competición tiene varias categorías, se ve con el color de la que tenga el número de orden más bajo. Sin color, sale en gris.

## 3. Cambios y cancelaciones

- **Cambiar la fecha** avisa por email a quienes la tienen en su calendario. Si la fecha nueva es futura, los «La hice» y «No la hice» puestos a mano se borran.
- **Cancelada** la tacha y avisa. Una competición que alguien tiene marcada no se puede borrar: se cancela.

## 4. Marcar objetivos

- **Asignar deportistas**, desde una competición: marca a varios a la vez. Salen los de la sección de competición; con **Ver todos los socios**, el resto.
- **Calendario**: las competiciones de todos los deportistas, por **Mes** o en **Lista**, con filtros por deportista, categoría y estado. El número de cada competición es cuántos van; púlsala para ver quiénes. Es solo para consultar.
- **Objetivos de temporada**: una fila por deportista. Entra en uno para añadir, cambiar o quitar marcas y para poner si la hizo. También se llega desde la ficha del socio, con **Objetivos de temporada** en el menú de secciones.

**Objetivo** es una meta del club; **Pactada**, una competición con bonificación o prima. La nota la ven el deportista y los gestores. El deportista no puede quitar una marca del club y recibe un email con cada cambio de tipo o prioridad.

Si ya la tenía en su calendario, pasa a ser del club. Si luego quitas la marca, vuelve a ser suya, con la prioridad que tenía.

Los deportistas salen siempre ordenados por nombre, no por apellidos.

## 5. Estados

El estado se ve con un icono y su nombre. El color es el de la categoría.

| Estado | Qué quiere decir |
|---|---|
| ○ Pendiente | Aún no se ha celebrado |
| ✓ Hecha | Tiene resultado en el ranking o se marcó a mano |
| ? Sin confirmar | Ya pasó y nadie ha dicho si la hizo |
| ✕ No presentado | Se marcó «No la hice» |
| ✕ DNF, DSQ, DNS, NC | Vienen del ranking |
| – Cancelada | No cuenta en el resumen |

Las competiciones de un año se pueden confirmar hasta el 30 de enero del siguiente.

## 6. Avisos de inscripción

Si la competición tiene fecha de cierre, cada deportista que la tiene marcada recibe un email 5 días antes y otro el día del cierre, salvo que pulse **Ya estoy inscrito** o desactive esos emails.

## 7. Resultados

Los mete el gestor de ranking. Al guardar la competición del ranking, elige la del calendario en **Competición del calendario**. Al publicarla, los deportistas ven su posición y sus puntos en el calendario y reciben un email.

## 8. Calendario para el entrenador

El entrenador de la sección no tiene usuario: entra en una página de solo lectura con un enlace privado. En **Calendario**, abajo, está el bloque **Enlace para el entrenador**.

- **Crear enlace** lo crea. Hay uno para todo el club y hasta entonces no existe.
- **Copiar enlace** lo copia para que se lo mandes tú: la web no lo envía. Cualquiera que tenga el enlace ve la página.
- **Regenerar** crea otro y el anterior deja de funcionar. Úsalo si el enlace llega a quien no debe o si cambia el entrenador.
- **Desactivar** lo quita.

**Qué ve:** los 12 meses de la temporada, con las competiciones de la sección. Al pulsar una sale su detalle y quién va, con la prioridad, si es objetivo del club, si está inscrito, el estado y el puesto. Puede filtrar por deportista y por categoría y cambiar de temporada.

**Qué no ve:** que una competición es **Pactada** (sale como «Objetivo del club»), las notas, los puntos, el ranking ni los datos de contacto.

**Quién sale** depende de la temporada: en las pasadas, quienes estuvieron en la sección ese año, aunque ya no estén en el club; en la actual, los activos que están hoy; en la siguiente, los que estarán el 1 de enero, con los cambios ya programados. Los congelados no salen en la actual, ni en la siguiente si ese día siguen congelados.

Si en **Ajustes** no está elegido el servicio de la sección, la página no enseña a nadie y el bloque te avisa.

## 9. Bloques para la web

`[sulayr_proximas_pruebas limite="5" categoria="circuito-andaluz"]` muestra las próximas competiciones con alguien del club y cuántos van, sin nombres. Los dos atributos son opcionales.

`[sulayr_calendario_competiciones]` muestra los 12 meses de la temporada con **todas** las competiciones publicadas, con los colores de las categorías y un filtro. No dice quién va ni cuántos. La temporada cambia sola: es la de la próxima competición.

- `provincia="Granada"` deja solo las que tienen esa palabra en «Lugar».
- `vista="lista"` las enseña en una lista, sin cuadrícula.
- `temporada="2027"` fija el año.

Todo lo que publiques en Competiciones sale aquí: revisa el nombre, el lugar y la modalidad. Un borrador no sale. El año del título de la página se cambia a mano.
