# Plannio · paquete para el equipo de desarrollo

Todo lo necesario para construir Plannio con Claude: prototipo, backlog para Jira, base de datos, código base y documentación. Versión del 01-11-2026 (incluye el diseñador de reportes, la administración de destinatarios, las funciones de Metricool que faltaban, el sitio de venta plannio.pe, la consola de la plataforma con roles, la agenda de demos, páginas administrables, SEO para IA, boletines, secuencias automáticas, proveedores de mensajería, sitio 100 % administrable, chatbot, ventana de salida, métricas del sitio y conexión con el CRM).

## Qué hay en cada carpeta

```
plannio/
├── LEEME.md                    este archivo
├── CLAUDE.md                   reglas del proyecto para Claude (va en la raíz del repositorio)
├── prototipo/
│   ├── plannio-prototipo-v16.html  prototipo navegable completo (ábrelo con doble clic en el navegador)
│   └── capturas/
│       ├── escritorio/         77 pantallas a 1440 px, numeradas por recorrido
│       └── celular/            resumen, portal del cliente, sitio de venta, chatbot y confirmación de demo a 390 px
├── backlog/
│   ├── desarrollo/
│   │   ├── jira_desarrollo.csv     29 épicas, 166 historias, 461 subtareas para importar en Jira
│   │   ├── backlog-desarrollo.md   cómo importar, cómo trabajar con Claude, orden y decisiones abiertas
│   │   └── generador/              script que genera el CSV (para editar historias y regenerarlo)
│   └── tramites/                   backlog de trámites: dominio plannio.pe, Meta, WhatsApp y SMS, Google, TikTok, LinkedIn, Canva y legal (9 épicas, 67 tareas)
├── database/
│   ├── schema.sql              esquema del núcleo (76 tablas, RLS por agencia)
│   ├── schema_ampliacion.sql   todo lo agregado después (84 tablas más; total 160)
│   ├── pruebas_ampliacion.sql  pruebas de la ampliación
│   ├── pruebas_aislamiento.sql pruebas del esquema
│   └── datos_prueba.sql        agencia demo con 5 marcas y 90 días de métricas
├── kit/                        código base Laravel: conectores, cola de reintentos, accesos, IA (39 pruebas)
└── docs/
    ├── resumen.md              decisiones del producto
    ├── kit-desarrollo.md       cómo levantar el kit y qué resuelve
    ├── modelo-de-datos.md      explicación del esquema
    └── estilos.md              colores, letras y medidas para llevar al código
```

## Por dónde empezar

1. **Ver el producto:** abre `prototipo/plannio-prototipo-v16.html`. Se abre en la página de venta (plannio.pe); con «Ingresar» entras a la aplicación y en el recuadro «Prototipo» eliges el rol (Agencia, Cliente u Operador). En la consola del operador, el selector «Prototipo: ver como» muestra cada rol de la plataforma.
2. **Importar el backlog:** sigue `backlog/desarrollo/backlog-desarrollo.md` para cargar `jira_desarrollo.csv` en Jira.
3. **Preparar el repositorio:** crea el monorepositorio (historia FUN-01), copia `kit/` dentro de `api/`, `database/` dentro de `api/database/`, `docs/` en la raíz y `CLAUDE.md` en la raíz.
4. **Comprobar la base:**
   ```bash
   createdb plannio
   psql -v ON_ERROR_STOP=1 -d plannio -f database/schema.sql
   psql -v ON_ERROR_STOP=1 -d plannio -f database/schema_ampliacion.sql
   psql -v ON_ERROR_STOP=1 -d plannio -f database/pruebas_aislamiento.sql   # «TODAS LAS PRUEBAS PASARON»
   psql -v ON_ERROR_STOP=1 -d plannio -f database/pruebas_ampliacion.sql    # «PRUEBAS DE LA AMPLIACIÓN PASARON»
   psql -v ON_ERROR_STOP=1 -d plannio -f database/datos_prueba.sql          # «DATOS DE PRUEBA CARGADOS»
   php kit/tests/run.php                                                    # «39 pruebas pasaron, 0 fallaron»
   ```
5. **Trabajar con Claude:** en cada historia de Jira copia el bloque «Instrucción para Claude» y pégalo en Claude. Claude propone un plan, escribe las pruebas y luego el código.

## Qué manda si algo no coincide

1. `database/schema.sql` y `database/schema_ampliacion.sql`
2. El prototipo v16
3. La historia de Jira
4. Los documentos de `docs/`

**La única referencia visual es el prototipo v16.** No hay archivos de diseño aparte (ni Figma ni Stitch): los estilos están resumidos en `docs/estilos.md`.

## Decisiones tomadas

- Infraestructura: primero un VPS y luego la nube; todo en contenedores y sin estado local.
- PDF de reportes: Gotenberg en el propio servidor.
- Correo: Elastic Email, una cuenta de la plataforma para todas las agencias.
- Sitio de venta tal como está en el prototipo v16; secuencias solo para el superadmin (correo, WhatsApp oficial, SMS de respaldo y aviso interno); agenda propia con Google Calendar y Meet opcional; correo de la plataforma con proveedor intercambiable (Elastic Email recomendado).
- El seguimiento de interesados lo hace el CRM de la empresa; Plannio captura, agenda demos y envía eventos.
- Dominio: plannio.pe (venta), app.plannio.pe (aplicación), <agencia>.plannio.pe (portal), blog.plannio.pe (WordPress aparte).

## Decisiones que aún no están tomadas

- Pasarela de pago y proveedor de facturación electrónica (SUNAT).
- Textos legales definitivos (los del prototipo son borradores para revisión de un abogado).
- Contrato de la API con el CRM (campos y eventos).
- Proveedor de SMS, número de WhatsApp de la plataforma y si se permiten los robots de IA de entrenamiento.
- Almacenamiento de archivos en la nube y herramienta de errores.
- Permisos adicionales de Meta y Google para la bandeja de mensajes, competidores y hashtags.
- Límites por plan de competidores, hashtags y preguntas a la IA, y plan de pago de la API de X.

No las decidan por su cuenta: consúltenlas con GRUPO DE SOLUCIONES CREATIVAS.
