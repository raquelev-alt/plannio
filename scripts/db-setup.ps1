# Plannio · prepara la base en Windows (PowerShell). Equivalente a scripts/db-setup.sh.
#   .\scripts\db-setup.ps1 -Db plannio [-Fresh] [-DemoSql] [-Tests]
# Requiere psql en el PATH y un superusuario de PostgreSQL (variables PGUSER / PGPASSWORD / PGHOST).
# AVISO: este script no se pudo ejecutar en el entorno donde se escribió (Linux). Revísalo en la primera corrida.
param([string]$Db = "plannio", [switch]$Fresh, [switch]$DemoSql, [switch]$Tests)
$ErrorActionPreference = "Stop"
$dir = Join-Path (Split-Path $PSScriptRoot -Parent) "database"
$apiPass = if ($env:PLANNIO_DB_API_PASSWORD) { $env:PLANNIO_DB_API_PASSWORD } else { "plannio_api_local" }
$conPass = if ($env:PLANNIO_DB_CONSOLE_PASSWORD) { $env:PLANNIO_DB_CONSOLE_PASSWORD } else { "plannio_console_local" }
function Sql([string]$database, [string]$sql) { psql -q -v ON_ERROR_STOP=1 -d $database -c $sql; if ($LASTEXITCODE) { throw "psql falló" } }
function SqlFile([string]$file) { psql -q -v ON_ERROR_STOP=1 -d $Db -f (Join-Path $dir $file); if ($LASTEXITCODE) { throw "psql falló en $file" } }

if ($Fresh) { Sql "postgres" "DROP DATABASE IF EXISTS `"$Db`" WITH (FORCE)" }
$exists = psql -At -d postgres -c "SELECT 1 FROM pg_database WHERE datname='$Db'"
if (-not $exists) { Sql "postgres" "CREATE DATABASE `"$Db`""; SqlFile "schema.sql"; SqlFile "schema_ampliacion.sql" }
SqlFile "schema_acceso.sql"
SqlFile "schema_integraciones.sql"   # solo aditivo: actualiza también una base con datos
Sql $Db "DO `$`$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname='plannio_api') THEN CREATE ROLE plannio_api LOGIN NOBYPASSRLS IN ROLE plannio_app; END IF; IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname='plannio_console') THEN CREATE ROLE plannio_console LOGIN BYPASSRLS IN ROLE plannio_platform; END IF; END `$`$;"
Sql $Db "ALTER ROLE plannio_api PASSWORD '$apiPass'; ALTER ROLE plannio_console PASSWORD '$conPass'; GRANT CONNECT ON DATABASE `"$Db`" TO plannio_api, plannio_console; GRANT USAGE ON SCHEMA public TO plannio_app, plannio_platform;"
if ($Tests) { SqlFile "pruebas_aislamiento.sql"; SqlFile "pruebas_ampliacion.sql"; SqlFile "pruebas_acceso.sql" }
if ($DemoSql) { $has = psql -At -d $Db -c "SELECT 1 FROM tenants WHERE id='d0000000-0000-0000-0000-000000000001'"; if (-not $has) { SqlFile "datos_prueba.sql" } }
Write-Host "Base «$Db» lista."
