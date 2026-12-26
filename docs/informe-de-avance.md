# Informe de avance

## 0. Actualización del 26 dic 2026 · Calendario editorial

Se rediseñó el calendario según el prototipo v16 y se corrigieron los errores de publicación y aprobación que lo afectaban. El detalle está en `docs/calendario-editorial.md`, la lista de cambios en `CHANGELOG.md` y las capturas en `docs/capturas/calendario/`.

| Prueba | Resultado | Archivo |
|---|---|---|
| Pest sobre PostgreSQL 17 y PHP 8.4 | 167 pasan (1,302 comprobaciones) | `04-composer-test.txt` |
| Lógica del kit | 39 pasan | `05-pruebas-kit.txt` |
| Playwright con axe-core, 1440, 768 y 390 px | 79 pasan | `09-npm-test-e2e.txt` |
| Pint, PHPStan, ESLint, TypeScript y compilación | Sin errores | `02`, `03`, `06`, `07` y `08` |

El mismo día se hizo una segunda revisión, solo de diseño visual. Los resultados de la tabla son de la última corrida del día, con todos los cambios incluidos.

Las pruebas SQL (`01`) no se repitieron: el esquema no cambió. **Sigue en DEMO**: publicación, resultados, mejor horario e IA. **Queda fuera**: Canva (faltan credenciales), revisores externos y recordatorio automático de aprobación.

Las secciones 1 y 3 a 6 describen la entrega del 15 de diciembre. La tabla de la sección 2 está actualizada.

### Después: la misma dirección visual en toda la plataforma

El usuario vio el calendario, dijo que le agrada y pidió llevar ese diseño a toda la plataforma. Se rediseñaron la página pública, el editor de publicaciones y las pantallas de la agencia, el portal y la consola, y se construyeron la bandeja, los reportes en pantalla y las campañas. El estado por módulo está en `docs/estado-modulos.md` y las capturas en `docs/capturas/plataforma/`. **Esta apariencia está pendiente de su revisión.**

Sigue en DEMO: métricas, conversaciones, publicación, IA y pagos.

## 1. Resumen

Se construyó desde cero el monorepositorio (`api/` Laravel 12 y `web/` Next.js) sobre el kit recibido, que solo traía el esquema, el prototipo, el backlog y la lógica base. Funcionan y están probados los cortes que piden los criterios de evaluación: sitio público, acceso, doce roles, aislamiento entre agencias, marcas, publicaciones, aprobaciones, portal del cliente y consola.

**No es el producto completo.** Quedan sin hacer módulos enteros (diseñador y envío de reportes, anuncios, competidores, hashtags, SmartLinks, secuencias, boletines) y **ninguna red social está conectada con su API real**: todo lo que toca redes o IA corre con datos de prueba y se marca DEMO.

## 2. Avance medido

Sobre las 166 historias del backlog (`docs/matriz-trazabilidad.csv`):

| Estado | Historias | % |
|---|---:|---:|
| Probado (criterios cubiertos por pruebas automáticas) | 30 | 18.1 % |
| Implementado (funciona; algún criterio sin prueba o con una diferencia) | 28 | 16.9 % |
| En desarrollo (parcial) | 51 | 30.7 % |
| Bloqueado por empresa o proveedor | 28 | 16.9 % |
| Pendiente | 29 | 17.5 % |

Criterios de aceptación en historias «Probado»: **40 de 221 (18.1 %)**. Es el único porcentaje respaldado por evidencia. No se declara un porcentaje global de avance.

Por frente:

| Frente | Situación |
|---|---|
| Código | 128 rutas de API, 52 páginas web. ~5,300 líneas de PHP y ~4,000 de TypeScript propias, más el kit. |
| Pruebas | Todas en verde (sección 3). |
| Permisos externos | 0 de 5 plataformas con acceso aprobado. 66 de 67 trámites dependen de la empresa. |
| Despliegue | Contenedores escritos, **sin ejecutar**. Sin VPS, dominios ni certificados. |
| Legal | Textos en borrador (versión 0.1, marcados como tal). Falta la revisión de un abogado. |

## 3. Evidencia de pruebas (`docs/evidencias/`)

| Comando | Resultado | Archivo |
|---|---|---|
| Pruebas SQL: aislamiento, ampliación y acceso | Las tres pasan | `01-pruebas-sql.txt` |
| `composer lint` (Pint) | 61 archivos, sin observaciones | `02-composer-lint.txt` |
| `composer stan` (PHPStan nivel 5) | Sin errores | `03-composer-stan.txt` |
| `composer test` (Pest, PostgreSQL real) | 117 pruebas, 943 comprobaciones, todas pasan | `04-composer-test.txt` |
| `composer test:kit` | 39 pasan | `05-pruebas-kit.txt` |
| `npm run lint` (ESLint) | Sin errores | `06-npm-lint.txt` |
| `npm run typecheck` | Sin errores | `07-npm-typecheck.txt` |
| `npm run build` | Compila; 52 páginas | `08-npm-build.txt` |
| `npm run test:e2e` (Playwright + axe-core) | 43 pasan en 1440, 768 y 390 px | `09-npm-test-e2e.txt` |

Qué cubren: las tres pruebas SQL del esquema; matriz de permisos de los seis roles de agencia (18 acciones) y de los seis de plataforma (19 acciones), llamando a la API; aislamiento entre agencias con RLS; cuentas demo y huellas de contraseña; flujo de publicación, aprobación y reintentos; sitio público; accesibilidad y diseño adaptable.

### Límites de esta evidencia

- **Versiones.** Se ejecutó con PHP 8.3.6 y PostgreSQL 16, no con PHP 8.4 y PostgreSQL 17. Redis 8, Horizon, MinIO, Gotenberg y Mailpit no se ejecutaron: colas en modo síncrono, caché en memoria, archivos en disco local y correo simulado.
- **Contenedores.** `docker-compose.yml`, los `Dockerfile`, Nginx y Caddy no se arrancaron.
- **Dependencias de PHP.** Packagist estaba bloqueado. `composer.lock` se armó a partir del de un proyecto público con Laravel 12.36 y se añadieron a mano Sanctum 4.2, Horizon 5.40 y el adaptador S3. `composer validate` lo acepta, pero **no se ha instalado desde Packagist**: confírmalo con `composer install` en tu máquina.
- **PHPStan** excluye `app/Integrations/Platforms` (conectores del kit aún sin llamadas reales). **Pint** excluye el código del kit para no reformatearlo.
- **CI.** El flujo de GitHub Actions está escrito y sin ejecutar.
- **PowerShell.** `scripts/db-setup.ps1` no se probó.
- **axe-core** cubre las pantallas listadas en las pruebas, no todas.

## 4. Criterios globales de aceptación

| N.° | Criterio | Estado | Evidencia |
|---|---|---|---|
| 1 | El sitio público abre por defecto, con módulos, precios, demo, contacto, legales e ingreso | Cumple | E2E «WEB-02», capturas 01 a 08 |
| 2 | Seis perfiles de agencia y seis de plataforma con permisos distintos, probados desde la API | Cumple | `RolesAgenciaTest`, `ConsolaTest` |
| 3 | Cuentas demo entran y sus contraseñas están solo como huella | Cumple | `AccesoTest` (12 cuentas) |
| 4 | Una agencia no consulta datos de otra; pruebas RLS y de marca | Cumple | `AislamientoTest`, pruebas SQL |
| 5 | Marcas, usuarios, asignaciones, publicaciones, calendario, tareas, biblioteca y aprobaciones | Cumple en parte | **Reportes: solo en pantalla e impresión; falta el envío.** |
| 6 | El cliente solo ve sus marcas y aprueba solo si es aprobador | Cumple | `RolesAgenciaTest`, E2E del portal |
| 7 | La consola administra lo permitido sin datos privados de agencias | Cumple en parte | 14 pantallas hechas; 8 pendientes (blog, SEO, chatbot, ventana de salida, secuencias, plantillas, boletines, mensajería) |
| 8 | Modo de prueba señalado y aislado | Cumple | Etiqueta DEMO; producción no arranca con él |
| 9 | Diseño adaptable, accesibilidad y estados de carga, vacío y error | Cumple en las pantallas hechas | E2E en 390, 768 y 1440 px |
| 10 | Pruebas de backend, frontend, integración y build en verde | Cumple | Sección 3, con los límites indicados |
| 11 | Requisitos bloqueados listados | Cumple | `docs/decisiones-abiertas.md`, matrices |

## 5. Bloqueos externos

Cada uno con el trámite que lo destraba (`docs/matriz-tramites.csv`):

| Bloqueo | Afecta | Trámite o decisión |
|---|---|---|
| Sin credenciales ni revisión aprobada en Meta, Google, TikTok, LinkedIn y Canva | Conexiones reales, publicación real, métricas reales, anuncios, bandeja | TRA-META, TRA-GOO, TRA-TTK, TRA-LIN, TRA-CAN |
| Pasarela de pago y OSE/PSE sin definir | Cobro, comprobantes, cambio de plan, cancelación | DA-01, DA-02 |
| Dominio, DNS y certificados | Despliegue, portal por subdominio, dominio de envío | TRA-DOM |
| Contrato con el CRM | Envío real de eventos | DA-10 |
| Textos legales | Publicación definitiva | DA-05, TRA-LEG |
| Número de WhatsApp, SMS, dominio de correo | Mensajería | DA-07, DA-08, TRA-WA |
| WordPress del blog | Blog en el sitio | — |

## 6. Siguientes pasos sugeridos

1. Instalar en un equipo con Docker y Packagist, y repetir las pruebas con PHP 8.4 y PostgreSQL 17.
2. Resolver DA-13 (¿el diseñador publica?) y DA-15 (textos comerciales): son rápidas y cambian lo que ve un evaluador.
3. Reportes (REP-02 a REP-15: diseñador, programación y envío): es el mayor módulo pendiente sin bloqueo externo.
4. Sincronización de métricas (MET-01) y motor de alertas (MET-06), con el conector de prueba.
5. Pantallas pendientes de la consola y editor de páginas.
6. En paralelo, los trámites de acceso con cada plataforma: son el camino crítico para dejar el modo DEMO.
