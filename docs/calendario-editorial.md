# Calendario editorial

Historias PUB-01 a PUB-06, EQP-04, EQP-05 y parte de APR-03, MET-04 y CRE-06. La referencia es el prototipo v16
(`prototipo/plannio-prototipo-v16.html`, pantallas `#calendario` y `#publicar`).

## Qué hace cada parte

| Parte | Archivos | Resumen |
|---|---|---|
| Vistas mes, semana, día y lista | `web/app/app/calendario/page.tsx`, `web/components/calendar/views.tsx`, `card.tsx` | La vista, la fecha y los filtros viven en la dirección: se comparten y se recuperan al recargar. |
| Panel lateral | `web/components/content-detail.tsx` | Diseño, redes y horario, texto, resultados, aprobación, comentarios e historial. También lo usa el portal del cliente. |
| Editor y vista previa | `web/app/app/publicar/page.tsx`, `web/components/composer/*` | `/app/publicar` crea y `/app/publicar?editar=<id>` edita. Parámetros: `fecha`, `hora`, `marca`, `texto`, `fecha_comercial`. |
| Fechas comerciales y CSV | `web/components/calendar/dates-panel.tsx`, `csv-import.tsx` | Plantilla, revisión por fila, importación de las filas válidas y «Deshacer». |
| API | `ContentController`, `CalendarController`, `ContentCopier`, `CsvImport`, `Recurrence` | La API valida todos los permisos. La pantalla solo refleja lo que devuelve `can` en cada publicación. |

## Diseño visual

Los estilos están en `web/app/calendario.css` y parten de los colores, radios, estados y anatomía de tarjeta del prototipo v16. La empresa lo vio el 26 dic 2026 y le agradó; esa dirección visual se llevó al resto de la plataforma.

- **Tarjeta** (`PostCard`): `compact` en el mes, `cover` en la semana y `row` en el día y el celular. El orden siempre es hora, estado, título, marca y redes. El color de la tarjeta es el del estado. Sin diseño muestra el color y las iniciales de la marca.
- **Resumen por estado**: reemplaza a la leyenda. Cuenta las publicaciones del periodo con los demás filtros aplicados y filtra al tocarlo.
- **Celular (640 px o menos)**: mes en miniatura con la agenda del día elegido.
- **Diferencia con v16**: las horas y cifras del calendario usan Plus Jakarta Sans con números de ancho fijo en lugar de JetBrains Mono, porque a 13 px se leen mejor.

## Reglas

- **Actualización.** La pantalla se actualiza al terminar cada acción y, además, cada 30 segundos y al volver a la pestaña. No se recarga la página.
- **Reprogramar.** Mueve la primera red a la nueva hora y las demás conservan su diferencia. No se puede mover al pasado.
- **«+» en días pasados.** Abre el editor, avisa que ese día ya pasó y propone una fecha próxima.
- **Editar algo aprobado** anula la aprobación: el cliente aprueba exactamente lo que se publica.
- **Cancelar y eliminar** piden confirmación y «Deshacer» devuelve el estado anterior.
- **Copiar a otras marcas** usa solo las redes que la marca destino tiene conectadas. El consentimiento de TikTok no se copia.
- **Edición simultánea.** Si otra persona guardó antes, la API responde 409 y no se pisa su cambio (`lock_version`).
- **Avisos que no bloquean.** Instagram, TikTok y YouTube sin archivo se advierten en el editor; el borrador se puede guardar.
- **Repetición.** `GenerateRecurringContentJob` corre cada hora y crea la siguiente copia una semana antes.

## Permisos por rol de agencia

| Acción | Dueño y administrador | Diseñador | Analista | Cliente aprobador | Cliente lector |
|---|---|---|---|---|---|
| Ver | Sí | Marcas asignadas | Marcas asignadas | Su marca | Su marca |
| Crear, editar, duplicar, enviar a aprobación | Sí | Sí | Sí | No | No |
| Programar, reprogramar, cancelar, publicar ahora | Sí | Sí | Sí | No | No |
| Subir archivos | Sí | Sí | No (elige de la biblioteca) | No | No |
| Eliminar | Sí | No | No | No | No |
| Aprobar o pedir cambios | Sí | No | No | Sí | No |

## Logotipos de las redes

`web/components/net-logo.tsx` contiene los trazos de [Simple Icons](https://simpleicons.org) 11.15 (licencia CC0) sin modificar su forma.
Las marcas pertenecen a sus dueños y se usan solo para indicar en qué red se publica. Antes de salir a producción conviene que la empresa
revise las guías de marca de Meta, Google, TikTok y LinkedIn.

## Qué es DEMO y qué falta

- La publicación, los resultados, el mejor horario y la adaptación con IA usan datos o conectores de prueba, y la pantalla lo dice.
- `DemoCalendarSeeder` agrega once publicaciones, dos campañas y siete diseños de ejemplo. No modifica lo que ya existe.
- **Canva**: el botón se muestra deshabilitado hasta tener las credenciales de la empresa (MED-04).
- **Revisores externos** (EQP-03): sin implementar.
- **Recordatorio automático de 24 h** y aviso de aprobación vencida (APR-03): sin implementar; el recordatorio manual sí funciona.
- Los videos se sirven completos, sin descarga por partes: Safari puede no reproducirlos en la vista previa.
