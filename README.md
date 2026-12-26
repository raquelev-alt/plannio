# Plannio

SaaS de GRUPO DE SOLUCIONES CREATIVAS (Perú) para que las agencias de marketing gestionen sus marcas y las de sus clientes: redes sociales, publicaciones, calendario, métricas, aprobaciones, portal del cliente, sitio comercial y consola de la plataforma.

> **Estado real:** esta entrega es una base funcional y probada, **no el producto completo**. De las 166 historias del backlog, 30 están probadas, 28 implementadas, 51 a medias, 28 bloqueadas por trámites o decisiones y 29 sin empezar. El detalle está en [`docs/matriz-trazabilidad.md`](docs/matriz-trazabilidad.md) y el informe en [`docs/informe-de-avance.md`](docs/informe-de-avance.md).

## Estructura

```
api/         Laravel 12 · API, colas, policies, seeders, pruebas Pest
web/         Next.js (App Router) + TypeScript · sitio público, aplicación, portal y consola · Playwright + axe-core
database/    Esquema del kit (160 tablas, sin cambios) + schema_acceso.sql (adición) + pruebas SQL + datos de prueba
docs/        Auditoría, matriz de trazabilidad, decisiones abiertas, manual de roles, informe, evidencias y capturas
backlog/     Backlog oficial (Jira) · no modificado        prototipo/  Prototipo v16 y capturas · no modificado
infra/       Nginx y Caddy para contenedores              scripts/    Preparación de la base y generador de la matriz
```

Fuentes de verdad, en orden: `database/schema.sql` + `schema_ampliacion.sql` → prototipo v16 → historia de Jira → `CLAUDE.md` y `docs/`.

## Requisitos

PHP 8.4 (extensiones `pdo_pgsql`, `sodium`, `intl`), Composer 2, PostgreSQL 17, Node.js 22. Redis 8, MinIO, Gotenberg y Mailpit solo con contenedores.

## Instalación local · Linux o macOS

```bash
# 1. Base de datos (como superusuario de PostgreSQL: PGUSER/PGPASSWORD, o «sudo -u postgres»)
bash scripts/db-setup.sh plannio --tests        # esquema + usuarios de conexión + pruebas SQL
bash scripts/db-setup.sh plannio_test           # base para las pruebas de la API

# 2. API
cd api
cp .env.example .env
composer install
php artisan key:generate
sed -i "s|^PLANNIO_TOKEN_KEY=.*|PLANNIO_TOKEN_KEY=$(php -r 'echo base64_encode(random_bytes(32));')|" .env
# edita .env → PLANNIO_DEMO_PASSWORD=<contraseña de demostración>
php artisan db:seed                              # agencia demo + 12 cuentas demo + ejemplos del calendario y la bandeja
php artisan serve --port=8000

# 3. Web (otra terminal)
cd web
cp .env.example .env.local
npm install
npm run dev                                      # http://localhost:3000
```

## Instalación local · Windows (PowerShell)

```powershell
# 1. Base de datos (psql en el PATH; $env:PGUSER y $env:PGPASSWORD de un superusuario)
.\scripts\db-setup.ps1 -Db plannio -Tests
.\scripts\db-setup.ps1 -Db plannio_test

# 2. API
cd api
Copy-Item .env.example .env
composer install
php artisan key:generate
php -r "echo base64_encode(random_bytes(32));"   # pega el resultado en PLANNIO_TOKEN_KEY del .env
# edita .env → PLANNIO_DEMO_PASSWORD=<contraseña de demostración>
php artisan db:seed
php artisan serve --port=8000

# 3. Web (otra ventana)
cd web
Copy-Item .env.example .env.local
npm install
npm run dev
```

`scripts/db-setup.ps1` no se pudo ejecutar donde se escribió; si falla, usa WSL o Git Bash con `scripts/db-setup.sh`.

## Con contenedores (VPS o staging)

```bash
cp .env.example .env            # completa claves, dominios y contraseñas
docker compose up -d --build
docker compose --profile setup run --rm db-setup
docker compose exec api php artisan db:seed      # solo en demo o staging, con PLANNIO_DEMO_ACCOUNTS_ENABLED=true
```

Los contenedores usan PHP 8.4, PostgreSQL 17 y Redis 8. **No se arrancaron ni probaron en esta entrega** (no había Docker): valídalos en el primer despliegue.

## Entrar

Abre `http://localhost:3000`: primero se ve el sitio público. «Ingresar» lleva al acceso. Las 12 cuentas demo y lo que puede hacer cada rol están en [`docs/manual-de-roles-y-cuentas-demo.md`](docs/manual-de-roles-y-cuentas-demo.md).

| Zona | Dirección | Quién |
|---|---|---|
| Sitio público | `/`, `/precios`, `/comprar`, `/libro-de-reclamaciones`, `/legal/*` | Cualquiera |
| Aplicación de la agencia | `/app/*` | Dueño, administrador, analista, diseñador |
| Portal del cliente | `/portal/*` | Cliente lector y cliente aprobador |
| Consola de la plataforma | `/consola/*` | Super, soporte, finanzas, comercial, técnico, auditor |

## Pruebas

```bash
cd api
composer lint        # Pint
composer stan        # PHPStan nivel 5 (Larastan)
composer test:kit    # 39 pruebas de la lógica del kit
composer test        # Pest contra PostgreSQL real (base plannio_test)

cd web
npm run lint && npm run typecheck && npm run build
# E2E: con la API (puerto 8000, datos demo) y la web (npm run start) levantadas
PLANNIO_DEMO_PASSWORD=<contraseña demo> npm run test:e2e
```

Para las pruebas E2E conviene `PLANNIO_LOGIN_MAX_ATTEMPTS=500` en `api/.env`: ingresan muchas veces con las mismas cuentas y el límite real es 5 intentos en 15 minutos.

Los resultados de la última corrida están en `docs/evidencias/`.

## Seguridad en dos líneas

- La API se conecta como `plannio_api` (hereda de `plannio_app`, sin `BYPASSRLS`) y fija `app.tenant_id` en cada petición y cada job; sin agencia, no responde. La consola y el sitio público usan `plannio_console` (hereda de `plannio_platform`).
- Tokens y secretos cifrados con `TokenVault` (`PLANNIO_TOKEN_KEY`); nunca salen en respuestas ni registros. Producción no arranca con conectores de prueba, IA de prueba ni cuentas demo.

## Modo de prueba (DEMO)

`PLANNIO_FORCE_FAKE_CONNECTORS=true` y `PLANNIO_AI_FAKE=true` hacen que redes e IA usen datos de prueba. La interfaz lo marca siempre con la etiqueta **DEMO** y una publicación simulada nunca se muestra como real. **Ninguna red está integrada con su API real todavía**: faltan credenciales corporativas y trámites aprobados (`docs/matriz-tramites.csv`).

## Configuración por entorno

| | Local | Staging de demostración | Producción |
|---|---|---|---|
| `APP_ENV` | `local` | `staging` | `production` |
| Conectores e IA de prueba | sí | sí | **no** (la API no arranca) |
| Cuentas demo | sí | sí, si se desea | **no** (la API no arranca) |
| Correo | registro o Mailpit | Mailpit o SMTP real | Elastic Email por SMTP (u otro proveedor) |
| Archivos | disco local o MinIO | MinIO | S3 compatible (por decidir) |
| Sesión | cookie `Secure` opcional | `Secure` | `Secure`, `SESSION_DOMAIN` del dominio |
| Dominios | `localhost` | los de staging | `plannio.pe`, `app.plannio.pe`, `*.plannio.pe` |

Todas las variables están comentadas en `.env.example`, `api/.env.example` y `web/.env.example`.
