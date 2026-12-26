# Plannio · kit de desarrollo

Base para que el equipo de desarrollo avance **todo el sistema** desde hoy, sin esperar a que se aprueben los trámites con Meta, Google, TikTok, LinkedIn y Canva. Mientras tanto, cada integración funciona en **modo prueba** con datos de ejemplo; al aprobarse un trámite, el operador carga las credenciales en el panel «Integraciones» y esa red pasa a datos reales sin cambiar código.

Dominio provisional: `https://gestiones.intelectalab.com`.

## 1. Qué recibe el equipo

| Pieza | Dónde | Para qué |
|---|---|---|
| Alcance del MVP | Documento «Alcance del MVP — Plannio» | Qué hace el sistema, etapas, roles |
| Prototipo navegable | Artifact «Plannio» (versión 4) | Cómo se ve y se comporta cada pantalla |
| Modelo de datos | `database/schema.sql` + `plannio/modelo-de-datos.md` | Base para las migraciones de Laravel |
| Pruebas de la base | `database/pruebas_aislamiento.sql` | Aislamiento entre agencias y reglas del modelo |
| Datos de prueba | `database/datos_prueba.sql` + `PlannioDemoSeeder` | Una agencia demo con 5 marcas y 90 días de métricas |
| Código base | `app/`, `config/`, `routes/` | Conectores, cola de reintentos, vencimientos, IA |
| Pruebas del código | `tests/run.php` | 39 pruebas de la lógica clave |
| Guía de trámites | Documento «Guía de trámites de acceso — Plannio» | Para el área que gestiona los accesos |

## 2. Cómo levantarlo

```bash
# 1. Proyecto Laravel 12 nuevo (PHP 8.4, PostgreSQL 17, Redis 8) y copiar las carpetas del kit encima.
# 2. Base de datos
createdb plannio
psql -v ON_ERROR_STOP=1 -d plannio -f database/schema.sql
psql -v ON_ERROR_STOP=1 -d plannio -f database/pruebas_aislamiento.sql   # «TODAS LAS PRUEBAS PASARON»
psql -v ON_ERROR_STOP=1 -d plannio -f database/datos_prueba.sql          # «DATOS DE PRUEBA CARGADOS»
# 3. Variables
cp .env.example .env   # PLANNIO_FORCE_FAKE_CONNECTORS=true y PLANNIO_AI_FAKE=true mientras no haya credenciales
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"   # → PLANNIO_TOKEN_KEY
# 4. Pruebas de la lógica (no necesitan Laravel)
php tests/run.php      # «39 pruebas pasaron, 0 fallaron»
```

Conexiones de base de datos en `config/database.php`: `pgsql` con un usuario que hereda de `plannio_app` (respeta RLS) y `platform` con uno que hereda de `plannio_platform` (para el despachador de publicaciones, la revisión de tokens y el seeder).

## 3. Estructura del código

```
app/
  Integrations/
    Contracts/PlatformConnector.php   contrato único para todas las redes
    Data/                             OAuthTokens, ExternalAccount, MetricPoint, PublishRequest, PublishResult
    Exceptions/                       Retryable, RateLimited, TokenExpired, FatalPublish, NotConfigured
    Fake/FakeConnector.php            datos de prueba estables + simulación de errores
    Platforms/                        Meta, Google, TikTok, LinkedIn, Canva (URL de autorización lista; resto por implementar)
    ConnectorRegistry.php             devuelve el conector falso o el real según el panel
  Publishing/
    RetryPolicy.php                   cola de reintentos: cuándo y cuánto esperar
    PlatformRateLimiter.php           topes diarios por red (YouTube 100/día, TikTok ~15/cuenta)
    Jobs/PublishVariantJob.php        publica una variante, registra el intento, decide reintento
    Jobs/DispatchDuePublicationsJob   cada minuto: encola programadas y reintentos vencidos
  Connections/
    TokenExpiryEvaluator.php          la «condicional» de accesos por vencer
    Jobs/CheckTokenExpiryJob.php      cada 6 h: renueva sola o enciende la acción administrativa
  Ai/
    AiCostCalculator.php, AiQuota.php costo por tokens y límite de 4 análisis por marca y mes
    FakeAiProvider.php                IA de prueba (sin gasto)
    AnalysisService.php               corre el análisis, guarda tokens, costo y recomendaciones
  Http/Controllers/ConnectionController.php   flujo de conexión (agencia y enlace del cliente)
  Support/                            TenantContext (RLS), TokenVault (cifrado), FileUrls
config/plannio.php · routes/plannio.php · routes/console-schedule.php · .env.example
database/seeders/PlannioDemoSeeder.php
```

## 4. Decisiones que el código ya resuelve

### 4.1 Conexión directa desde el inicio (sin API unificada)

- Todas las redes se conectan directo con su API oficial. `connection_providers` solo tiene `direct`.
- El resto del sistema habla con `PlatformConnector`, nunca con una red concreta. Implementar la red real es llenar los métodos de su clase en `Platforms/`; pantallas, jobs y reportes no cambian.
- Meta (Facebook, Instagram, Meta Ads) y Google (GA4, YouTube, Business, Ads) se autorizan **en una sola ventana** cada uno (`ConnectionController::GROUPS`).

### 4.2 Pantallas de conexión

- Personal de la agencia: «Conexiones» por marca → elegir qué conectar → ventana de la red → elegir cuentas.
- Cliente: recibe un enlace `https://gestiones.intelectalab.com/conectar/{token}` (vence en 7 días, se guarda solo su huella) y conecta sin tener usuario en Plannio.
- El `state` de OAuth es de un solo uso y vence en 15 minutos. Los tokens se guardan cifrados (`TokenVault`, libsodium) con una llave propia.

### 4.3 Campos listos para las API

- Tabla `platform_integrations` y panel «Integraciones» (rol Operador del prototipo): client ID, secreto cifrado, versión de API y fecha para revisarla, dirección de retorno, permisos, topes, estado del trámite y modo.
- La aplicación lee la configuración por la vista `integration_settings` y los secretos solo por la función `integration_secrets()`.
- **No se puede pasar a producción** sin trámite aprobado y credenciales completas (restricción en la base y validación en el panel). Cuando una API cambia de versión, se actualiza el campo, no el código.

### 4.4 Cola de reintentos

- La cola vive en la base (`content_variants.status = 'retrying'`, `next_retry_at`, `attempts`), no solo en Redis: un reinicio no pierde publicaciones y el calendario muestra el estado real.
- Esperas: 1, 3, 9, 27 y 81 minutos (±20 %), tope de 2 horas, máximo 5 intentos. Si la red responde «esperar» (429), se respeta su tiempo.
- No se reintenta: acceso vencido (enciende la acción administrativa), error de formato o permiso, integración sin configurar.
- Cada intento queda en `publish_attempts` con una clave de idempotencia (`variante:intento`) para no publicar dos veces.
- Topes diarios propios antes de llamar a la red (`PlatformRateLimiter`): YouTube 100 subidas por día en todo Plannio; TikTok unas 15 por cuenta y día.

### 4.5 Accesos que vencen: la condicional

- `social_accounts.admin_action_required` + `admin_action_reason` (`token_expiring`, `token_expired`, `permission_revoked`, `platform_restriction`, `sync_failing`).
- Cada 6 horas: si faltan menos de 7 días, intenta renovar sola. Solo si no puede (o falla) enciende la condicional y registra `admin_notified`.
- El área administrativa ve la bandeja «Accesos por vencer» y envía el enlace de reconexión al cliente. Avisos y seguimiento son tarea administrativa, no del código.

### 4.6 Opciones de TikTok

- Tabla `content_variant_tiktok_options` y sección «Opciones de TikTok» en el editor: cuenta visible antes de publicar, privacidad sin valor por defecto, comentarios/dúos/stitch apagados, contenido comercial (tu marca o de terceros) y declaración de consentimiento.
- La base impide contenido de marca en privado; el job no publica en TikTok sin esas opciones.
- Mientras TikTok no apruebe la auditoría, el editor avisa que lo publicado quedará privado.

### 4.7 Métricas que no son iguales entre redes

- `metric_definitions` guarda para cada métrica: qué mide (`description`), por qué no se compara tal cual (`comparability_note`) y su retraso típico (`data_delay_hours`).
- El prototipo muestra un «?» en cada indicador y un «Glosario de métricas» para la agencia y para el cliente. La sincronización vuelve a pedir los últimos 3 días por esos retrasos.

### 4.8 Costo de la IA

- `ai_model_prices` (precios por millón de tokens, con **datos de prueba** marcados `is_test_data`), `ai_analyses` con tokens y costo, `ai_text_generations` para las adaptaciones de texto.
- `AiQuota`: 4 análisis manuales por marca y mes; los automáticos del reporte no cuentan. Pantalla «Consumo de IA» con datos de prueba.
- Con `PLANNIO_AI_FAKE=true` no se gasta dinero: `FakeAiProvider` responde con tokens realistas.

## 5. Qué queda pendiente (y no frena al equipo)

| Pendiente | Quién | Mientras tanto |
|---|---|---|
| Implementar las llamadas reales de cada red (`exchangeCode`, `listAccounts`, `fetchAccountMetrics`, `publish`) | Desarrollo, cuando cada trámite avance | Todo funciona con `FakeConnector` |
| Credenciales y versiones de API | Área administrativa (panel «Integraciones») | Modo prueba |
| Precios reales de los modelos de IA | Administración | Precios de prueba |
| Web pública, políticas y términos en gestiones.intelectalab.com | Por asignar | Requisito para enviar las revisiones |
| Vistas Blade/Next.js de las pantallas | Desarrollo, siguiendo el prototipo | — |
| Backlog con criterios de aceptación | Siguiente entrega | Usar el alcance y el prototipo |

Al pasar al dominio propio de Plannio hay que actualizar las direcciones de retorno en cada red y en el panel, y repetir la verificación de marca de Google.

## 6. Glosario de métricas (para explicar a clientes)

| Métrica | Qué mide | Por qué no se compara tal cual entre redes | El dato llega |
|---|---|---|---|
| Seguidores | Personas que siguen la cuenta al cierre del día | En YouTube son suscriptores; una persona puede seguir la marca en varias redes | 24–48 h |
| Alcance | Personas distintas que vieron el contenido | Cada red cuenta personas únicas por separado: sumar redes cuenta dos veces a la misma persona. LinkedIn no informa alcance de cuenta | 24–48 h |
| Impresiones | Veces que se mostró el contenido | Siempre es igual o mayor que el alcance; Meta viene cambiándolas por «visualizaciones» | 24–48 h |
| Interacciones | Reacciones, comentarios, compartidos y guardados | Cada red incluye acciones distintas; comparar la tendencia de cada red | 24–48 h |
| Clics | Clics hacia la web u otros enlaces | En Instagram los enlaces del texto no son clicables | 24–48 h |
| Reproducciones | Veces que se vieron los videos | Cada red exige un tiempo mínimo distinto para contar una vista | 48 h |
| Llamadas, rutas, vistas de ficha | Acciones en la ficha de Google | Solo existen en Google Business | Hasta 72 h |
| Inversión y costo por resultado | Gasto en anuncios y costo de cada resultado | Cada campaña define su resultado según su objetivo | Horas; se ajusta hasta 3 días |
| Visitas y conversiones web (GA4) | Sesiones y acciones valiosas en la web, por origen | Quien vio un anuncio y entró después por Google cuenta como búsqueda orgánica | 24–48 h |

Los retrasos son estimaciones iniciales para configurar la sincronización; se ajustan con lo que se observe al conectar datos reales.
