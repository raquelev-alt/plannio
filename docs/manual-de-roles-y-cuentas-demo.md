# Manual de roles y cuentas de demostración

## 1. Cuentas demo

Todas pertenecen a la **Agencia Demo** (5 marcas, 90 días de métricas de prueba) o al equipo de la plataforma.
Contraseña: la que se defina en `PLANNIO_DEMO_PASSWORD` (para esta evaluación, la indicada por la empresa en el encargo).

| Correo | Rol | Entra a | Qué puede hacer |
|---|---|---|---|
| admin@demo.plannio.test | Dueño de agencia (`owner`) | /app | Todo, incluida configuración, plan y facturación. |
| administrador@demo.plannio.test | Administrador (`admin`) | /app | Marcas, usuarios, conexiones, contenido y auditoría. No ve plan ni configuración. |
| analista@demo.plannio.test | Analista / trafficker (`analyst`) | /app | Métricas, IA, reportes, accesos por vencer, contenido. No gestiona usuarios ni conecta redes. |
| disenador@demo.plannio.test | Diseñador / community manager (`designer`) | /app | Crea y programa contenido y sube archivos en sus marcas. No elimina publicaciones ni usa el análisis con IA. |
| cliente.lector@demo.plannio.test | Cliente de solo lectura (`client_viewer`) | /portal | Ve Café Tunki: resumen y publicaciones. No aprueba. |
| cliente.aprobador@demo.plannio.test | Cliente aprobador (`client_approver`) | /portal | Ve Café Tunki; aprueba o pide cambios. |
| superadmin@demo.plannio.test | Superadministrador (`super`) | /consola | Toda la consola. |
| soporte@demo.plannio.test | Soporte (`soporte`) | /consola | Agencias, reclamaciones (responde), solicitudes y agenda (ve). |
| finanzas@demo.plannio.test | Finanzas (`finanzas`) | /consola | Agencias (suspende y reactiva), planes (ve), cupones, métricas. |
| comercial@demo.plannio.test | Comercial (`comercial`) | /consola | Planes (edita), cupones, sitio, páginas, solicitudes, agenda. |
| tecnico@demo.plannio.test | Integraciones técnicas (`tecnico`) | /consola | Integraciones y conexión con el CRM. |
| auditor@demo.plannio.test | Auditor (`auditor`) | /consola | Ve todo; no puede cambiar nada. |

Se conservan sin cambios las cuentas originales de `datos_prueba.sql` (`trafficker@demo.plannio.test`, `cliente@cafetunki.test`), que no tienen contraseña.

`revisor@plannio.pe` (TRA-BAS-05) existe como administrador de la Agencia Demo **sin contraseña**. Se activa desde «¿La olvidaste?» cuando la empresa tenga ese buzón real; nunca recibe la contraseña compartida (hay una prueba que lo verifica).

## 2. Crear y restablecer las cuentas

```bash
# api/.env
PLANNIO_DEMO_ACCOUNTS_ENABLED=true
PLANNIO_DEMO_PASSWORD=<la contraseña de demostración>

php artisan db:seed                 # crea la agencia demo y las 12 cuentas (se puede repetir)
php artisan plannio:demo-reset      # restablece solo las contraseñas y cierra sus sesiones
php artisan plannio:demo-accounts   # lista correos y roles (nunca la contraseña)
```

## 3. Protecciones

- La contraseña se guarda **solo como huella** (`Hash::make`, bcrypt). No está en el SQL, ni en la web, ni en ninguna respuesta de la API. La propia base rechaza guardar algo que no sea una huella.
- El seeder y el comando se **bloquean** si `APP_ENV=production` o si `PLANNIO_DEMO_ACCOUNTS_ENABLED` no es `true`. Además, la API se niega a arrancar en producción con esa bandera, con conectores de prueba o con IA de prueba.
- Con la bandera apagada, nadie puede ingresar con una cuenta `@demo.plannio.test`, aunque exista.
- Ingreso: 5 intentos fallidos en 15 minutos por correo e IP; mensaje genérico; sesiones por cookie `HttpOnly`; verificación en dos pasos disponible; sesiones revocables; eventos de seguridad registrados sin correos ni contraseñas.
- **Antes de producción:** no cargar las cuentas demo; crear al primer superadministrador real por invitación y exigirle la verificación en dos pasos.

Nota: la contraseña de demostración aparece en `api/phpunit.xml` y en las pruebas Pest, porque las pruebas verifican justamente que las cuentas entran con ella y que solo se guarda su huella. No aparece en el código de la aplicación.

## 4. Matriz de permisos de agencia (catálogo del esquema)

| Permiso | Dueño | Admin. | Analista | Diseñador | Cliente lector | Cliente aprobador |
|---|:-:|:-:|:-:|:-:|:-:|:-:|
| Configurar agencia, marca blanca y facturación | ✔ | | | | | |
| Usuarios y roles · auditoría | ✔ | ✔ | | | | |
| Crear, editar y archivar marcas | ✔ | ✔ | | | | |
| Ver marcas asignadas · ver métricas · ver reportes | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| Conectar y desconectar cuentas | ✔ | ✔ | | | | |
| Enviar enlace de conexión al cliente | ✔ | ✔ | ✔ | | | |
| Crear contenido · programar y publicar | ✔ | ✔ | ✔ | ✔ | | |
| Eliminar publicaciones | ✔ | ✔ | | | | |
| Aprobar o pedir cambios | ✔ | ✔ | | | | ✔ |
| Subir archivos a la biblioteca | ✔ | ✔ | | ✔ | | |
| Análisis con IA | ✔ | ✔ | ✔ | | | |
| Ver y operar anuncios · alertas · programar reportes | ✔ | ✔ | ✔ | | | |

Además del permiso del rol, cada acción sobre una marca exige **acceso a esa marca** (`brand_members`). La matriz se prueba en `api/tests/Feature/RolesAgenciaTest.php`; la de la consola, en `ConsolaTest.php`.
