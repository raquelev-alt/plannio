# Registro de cambios

## 0.1.0 · 15 dic 2026 · Base funcional

### Agregado
- Monorepositorio `api/` (Laravel 12) y `web/` (Next.js App Router + TypeScript).
- `database/schema_acceso.sql`: funciones de identidad, sesiones, eventos de seguridad y auditoría de la consola, con sus pruebas (`pruebas_acceso.sql`). El esquema del kit no se modificó.
- Acceso: ingreso, verificación en dos pasos, recuperación, registro de agencia, invitaciones, sesiones, elección de agencia (ACC-01 a ACC-06).
- Autorización por rol, permiso y marca; aislamiento por agencia con RLS (FUN-03, USR-04).
- Agencia: resumen, marcas, panel de marca, publicar, calendario, cola de reintentos, biblioteca, tareas, conexiones, accesos por vencer, usuarios, configuración, plan, perfil, glosario, análisis con IA.
- Portal del cliente con barra inferior en celular; aprobar y pedir cambios.
- Consola: agencias, planes, cupones, solicitudes, reclamaciones, equipo y roles, integraciones, sitio, páginas, políticas, agenda, CRM, métricas, auditoría.
- Sitio público según el prototipo v16: inicio, precios, compra en 3 pasos (pago DEMO), demostración con horarios reales, Libro de Reclamaciones, legales, cookies, boletín, chatbot, sitemap, robots, llms.txt y JSON-LD.
- Seeder idempotente de la agencia demo y 12 cuentas demo; comandos `plannio:demo-reset` y `plannio:demo-accounts`.
- Outbox del CRM con reintentos e id único.
- Pruebas: 117 Pest, 43 Playwright con axe-core, 3 juegos de pruebas SQL.
- Contenedores (Docker Compose, Nginx, Caddy), CI y documentación.

### Corregido en el código del kit
- `TokenVault`: los valores cifrados ahora se guardan bien en columnas `bytea`.
- `PublishVariantJob`: ya no falla al manejar excepciones sin `httpStatus`.
- `ConnectionController`: reescrito como API JSON (el original dependía de vistas que no venían).

### Sin ejecutar ni verificar
- Contenedores, CI, script de PowerShell e instalación de dependencias desde Packagist. Ver `docs/informe-de-avance.md`, sección 3.
