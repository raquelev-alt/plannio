#!/usr/bin/env bash
# Crea (o recrea) una base de Plannio con el esquema completo y los dos usuarios de conexión.
#   scripts/db-setup.sh [base] [--fresh] [--demo-sql] [--tests]
# Requiere un superusuario de PostgreSQL en PG* (por defecto el usuario del sistema «postgres»).
# plannio_api hereda de plannio_app (respeta RLS); plannio_console hereda de plannio_platform (consola).
set -euo pipefail
DB="${1:-plannio}"; shift || true
FRESH=0; DEMO=0; TESTS=0
for a in "$@"; do case "$a" in --fresh) FRESH=1;; --demo-sql) DEMO=1;; --tests) TESTS=1;; esac; done
DIR="${PLANNIO_SQL_DIR:-$(cd "$(dirname "$0")/../database" && pwd)}"
PSQL=(psql -q -v ON_ERROR_STOP=1)
API_PASS="${PLANNIO_DB_API_PASSWORD:-plannio_api_local}"
CONSOLE_PASS="${PLANNIO_DB_CONSOLE_PASSWORD:-plannio_console_local}"

if [ "$FRESH" = 1 ]; then "${PSQL[@]}" -d postgres -c "DROP DATABASE IF EXISTS \"$DB\" WITH (FORCE)"; fi
if ! "${PSQL[@]}" -d postgres -Atc "SELECT 1 FROM pg_database WHERE datname='$DB'" | grep -q 1; then
  "${PSQL[@]}" -d postgres -c "CREATE DATABASE \"$DB\""
  "${PSQL[@]}" -d "$DB" -f "$DIR/schema.sql"
  "${PSQL[@]}" -d "$DB" -f "$DIR/schema_ampliacion.sql"
fi
"${PSQL[@]}" -d "$DB" -f "$DIR/schema_acceso.sql"
# Solo aditivo e idempotente: actualiza también una base que ya tiene datos.
"${PSQL[@]}" -d "$DB" -f "$DIR/schema_integraciones.sql"
"${PSQL[@]}" -d "$DB" <<SQL
DO \$\$ BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'plannio_api') THEN
    CREATE ROLE plannio_api LOGIN NOBYPASSRLS IN ROLE plannio_app;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'plannio_console') THEN
    CREATE ROLE plannio_console LOGIN BYPASSRLS IN ROLE plannio_platform;
  END IF;
END \$\$;
ALTER ROLE plannio_api PASSWORD '$API_PASS';
ALTER ROLE plannio_console PASSWORD '$CONSOLE_PASS';
GRANT CONNECT ON DATABASE "$DB" TO plannio_api, plannio_console;
GRANT USAGE ON SCHEMA public TO plannio_app, plannio_platform;
SQL
if [ "$TESTS" = 1 ]; then
  "${PSQL[@]}" -d "$DB" -f "$DIR/pruebas_aislamiento.sql" | tail -1
  "${PSQL[@]}" -d "$DB" -f "$DIR/pruebas_ampliacion.sql" | tail -1
  "${PSQL[@]}" -d "$DB" -f "$DIR/pruebas_acceso.sql" | tail -1
fi
if [ "$DEMO" = 1 ]; then
  if ! "${PSQL[@]}" -d "$DB" -Atc "SELECT 1 FROM tenants WHERE id='d0000000-0000-0000-0000-000000000001'" | grep -q 1; then
    "${PSQL[@]}" -d "$DB" -f "$DIR/datos_prueba.sql" | tail -1
  fi
fi
echo "Base «$DB» lista."
