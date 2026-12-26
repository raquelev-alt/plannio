# Auditoría inicial del kit (Plannio.zip)

Fecha: 15 dic 2026. Se revisó `Plannio.zip` completo, incluido el ZIP interno `plannio-entrega (1).zip`, y los dos Word adjuntos.

## 1. Qué traía el kit

| Pieza | Estado al recibirla |
|---|---|
| `CLAUDE.md`, `docs/`, `backlog/` | Completos. Los 9 archivos sueltos de `Plannio.zip` son idénticos byte a byte a los del ZIP interno. |
| `database/schema.sql` + `schema_ampliacion.sql` | Cargan sin errores: 160 tablas, 89 con RLS activado y forzado. |
| `pruebas_aislamiento.sql`, `pruebas_ampliacion.sql`, `datos_prueba.sql` | Pasan tal como vienen. |
| `kit/` (Laravel) | Solo lógica base: conectores, reintentos, vencimiento de accesos e IA. `php tests/run.php` → 39 pruebas pasan. |
| `prototipo/plannio-prototipo-v16.html` | Navegable; 77 capturas de escritorio y 6 de celular. |
| Aplicación (API, pantallas, web) | **No existía.** Ningún proyecto Laravel ni Next.js, ninguna ruta de API, ninguna pantalla. |

Backlog confirmado: 29 épicas, 166 historias y 461 subtareas de desarrollo; 9 épicas y 67 tareas de trámites.

## 2. Funciones faltantes

Todo el producto salvo la lógica del kit: acceso, roles, pantallas, API, sitio público, portal y consola. El detalle de lo construido y lo que falta, historia por historia, está en `docs/matriz-trazabilidad.csv`.

## 3. Código roto o incompleto en el kit

| Archivo | Problema | Qué se hizo |
|---|---|---|
| `app/Http/Controllers/ConnectionController.php` | Devuelve vistas Blade que no vienen en el kit y usa `app('tenant')->id` y `$request->user()->membership_id`, que no existen. | Se reescribió como API JSON en `App\Http\Controllers\Agency\ConnectionController` conservando el flujo (state de un solo uso, 15 min, tokens cifrados). |
| `app/Support/TokenVault.php` | Enviaba el texto cifrado binario como parámetro de texto a columnas `bytea`: PostgreSQL lo rechaza por bytes no válidos. | Se envía en base64 y se decodifica en la consulta (`decode(?, 'base64')`). Probado en `PublicacionesTest`. |
| `app/Publishing/Jobs/PublishVariantJob.php` | Leía `$e->httpStatus` en cualquier excepción; con una que no la tiene, el propio manejo del error fallaba. | Se comprueba con `property_exists`. |
| `PublishVariantJob` (limitación) | Si el error dentro del intento es de base de datos, la transacción queda abortada y el registro del intento también falla. | No se cambió. Queda anotado como deuda. |
| `routes/plannio.php`, `routes/console-schedule.php` | Rutas web con vistas inexistentes; el programador era un fragmento para copiar. | Sustituidos por `routes/api.php` y `routes/console.php`. |
| `docs/kit-desarrollo.md` | Menciona el dominio provisional `gestiones.intelectalab.com` y «prototipo versión 4». | No se modificó el documento del kit; el código no usa ningún dominio fijo. |

## 4. Divergencias entre fuentes (manda el esquema)

| Tema | Fuente A | Fuente B | Resolución |
|---|---|---|---|
| Diseñador y publicar | USR-04: «un diseñador que publica por la API recibe 403». | `system_role_permissions`: el diseñador tiene `content.schedule` («Programar y publicar»). | Manda el esquema. El diseñador publica en sus marcas y recibe 403 en las demás. **Requiere decisión (DA-13).** |
| Auditoría de la consola | PLA-01: «audit_events registra cada cambio». | `audit_events.tenant_id` es obligatorio. | Tabla nueva `platform_audit_events` (adición, solo inserción). |
| Escrituras de identidad | ACC-01..06 exigen cambiar contraseña, MFA, último ingreso y registrar agencias sin usar `plannio_platform`. | El esquema da a `plannio_app` solo `SELECT` sobre `users`, y nada sobre `tenants` ni `subscriptions`. | Funciones `SECURITY DEFINER` acotadas en `database/schema_acceso.sql` (DT-01). |
| Sesiones, restablecimiento, eventos de seguridad | ACC-03 y ACC-06 los requieren. | El esquema no trae esas tablas. | Tablas de infraestructura en `schema_acceso.sql` (DT-02). |
| RLS «en toda tabla con tenant_id» | Requisito general. | `subscriptions` tiene `tenant_id` y el kit la deja como tabla de plataforma, sin RLS ni permisos para `plannio_app`. | Se respeta el kit. La agencia lee su plan con `current_subscription()`. |
| Ubicación del SQL | `CLAUDE.md`: `api/database/schema.sql`. | Prompt y LEEME: `database/schema.sql`. | Se dejó en `database/` (raíz). La API lo ubica con `PLANNIO_SQL_PATH`. |
| Analista demo | `datos_prueba.sql`: `trafficker@demo.plannio.test`. | Lista de cuentas pedida: `analista@demo.plannio.test`. | Se conserva el original y se agrega el nuevo. |
| Límites por plan | Prototipo (#precios): competidores, hashtags, preguntas a la IA y almacenamiento con cifras. | `CLAUDE.md`: son decisiones abiertas. | No se publican en el sitio hasta que la empresa los defina. |
| Word «referencia.docx» | Capturas de otros productos (OnlySocial, SocialEcho, AgencyAnalytics, etc.). | Regla: la única referencia visual es el prototipo v16. | No se usó como diseño. |

## 5. Contenido del prototipo que no se publica tal cual

El prototipo trae datos de relleno que el propio `CLAUDE.md` prohíbe publicar como reales:

- Testimonios «[Aquí va el testimonio real…]», productos «[Producto 1]», redes sociales «[usuario]», dirección «[Dirección fiscal según Ficha RUC]».
- WhatsApp `51900000000`, videos sin dirección, franja «LANZAMIENTO20» sin cupón creado.

En el sitio construido esas secciones **no aparecen** hasta que la empresa cargue el dato real desde la consola.

Textos comerciales del prototipo que hoy prometen algo aún no disponible y que la empresa debe confirmar o cambiar: «Factura electrónica con RUC» (portada), «¿Emiten factura electrónica? Sí» (preguntas frecuentes), y las ventajas «Bandeja de mensajes», «Reportes mensuales en PDF» y «Correo de reportes con tu dominio» en las tarjetas de planes.

## 6. Dependencias externas

Credenciales y trámites de Meta, Google, TikTok, LinkedIn y Canva; pasarela de pago; OSE/PSE; dominio y certificados; Elastic Email; número de WhatsApp; proveedor de SMS; contrato con el CRM; WordPress del blog; revisión legal. Ver `docs/decisiones-abiertas.md` y `docs/matriz-tramites.csv`.
