# Decisiones abiertas (para GRUPO DE SOLUCIONES CREATIVAS)

Ninguna se tomó por cuenta propia. Para cada una: qué bloquea, alternativas y qué quedó preparado.

| N.° | Decisión | Qué bloquea | Alternativas a evaluar | Qué quedó preparado |
|---|---|---|---|---|
| DA-01 | Pasarela de pago recurrente | FAC-03, FAC-04, FAC-06, WEB-12, canje de cupones | Niubiz, Izipay, Culqi, Mercado Pago (verificar cobro recurrente en soles, comisiones y tokenización) | Compra en 3 pasos con pago simulado marcado DEMO; `PLANNIO_PAYMENTS_MODE=demo`. No se guarda ningún dato de tarjeta. |
| DA-02 | Proveedor OSE/PSE (SUNAT) | FAC-05 | Proveedor con API para boleta, factura y nota de crédito | Tabla `invoices` y listado de comprobantes (vacío). |
| DA-03 | Almacenamiento en la nube de producción | FUN-07 | Cualquier servicio compatible con S3 | Disco S3 por variables; MinIO en desarrollo y VPS. |
| DA-04 | Herramienta de captura de errores | FUN-09 | Sentry, Bugsnag, Flare u otra | Los errores no filtran SQL ni rutas al usuario. |
| DA-05 | Textos legales definitivos | WEB-13, CMS-08 | Revisión de un abogado (Ley 29733 y DS 016-2024-JUS) | Borradores del prototipo publicados como versión 0.1 **solo en la demo**, con aviso visible «Borrador». |
| DA-06 | Herramienta anti-robots de formularios | WEB-05, WEB-15 | hCaptcha, Turnstile, reCAPTCHA | Campo trampa y límite de envíos por IP. |
| DA-07 | Proveedor de SMS | MSG-04 | — | Interfaz prevista, sin implementar. |
| DA-08 | Número oficial de WhatsApp | WEB-06, MSG-03 | WhatsApp Business Cloud API (trámite TRA-WA) | El botón aparece solo con un número real cargado en la consola. |
| DA-09 | Política para robots de entrenamiento de IA | CMS-04, CMS-05 | Permitir o bloquear GPTBot, CCBot, Google-Extended, ClaudeBot | `PLANNIO_AI_TRAINING_BOTS=allow|deny` en la web. |
| DA-10 | Contrato con el CRM (campos y eventos) | CRM-01, CRM-02, PLA-05 | Definir con el equipo del CRM: ruta, autenticación, campos y respuesta | Outbox con id único, firma HMAC y reintentos. Eventos provisionales: `lead.creado`, `demo.agendada`, `demo.actualizada`, `demo.asistencia`. |
| DA-11 | Permisos adicionales de Meta y Google para la bandeja | INB-01..04 | Ampliar los trámites TRA-META y TRA-GOO | — |
| DA-12 | Límites y fuentes de competidores, hashtags y preguntas a la IA; plan de la API de X | CRE-01, CRE-02, CRE-05, CRE-07, EXT-01 | — | No se publican cifras en el sitio. |
| DA-13 | ¿El diseñador puede programar y publicar? | USR-04 | (a) Sí, como dice el esquema; (b) No: quitar `content.schedule` al rol `designer` | Hoy rige (a). Cambiarlo es una línea en `system_role_permissions`. |
| DA-14 | Proveedor de IA real y política de uso de datos | REP-03, INB-04, CRE-07 | Claude y/o ChatGPT; definir si los datos de las agencias pueden usarse para entrenar (lo recomendable es que no) | `FakeAiProvider`; la IA real no arranca sin configuración. |
| DA-15 | Textos comerciales que prometen funciones no disponibles | WEB-02, WEB-11 | Mantenerlos, matizarlos o retirarlos hasta tener la función | Ver sección 5 de `docs/auditoria-inicial.md`. |
| DA-16 | Buzón real de `revisor@plannio.pe` | TRA-BAS-05 | — | Usuario creado sin contraseña; se activa por restablecimiento desde ese buzón. |

# Decisiones técnicas tomadas (para ratificar)

| N.° | Decisión | Motivo |
|---|---|---|
| DT-01 | Las escrituras de identidad (contraseña, MFA, registro, invitaciones) pasan por funciones `SECURITY DEFINER` en `database/schema_acceso.sql`. | El kit da a `plannio_app` solo lectura sobre `users`; así la API nunca usa `plannio_platform` fuera de la consola y el sitio público. La base rechaza cualquier contraseña que no sea una huella bcrypt o Argon2. |
| DT-02 | Tablas nuevas de infraestructura: `sessions`, `password_reset_tokens`, `failed_jobs`, `security_events`, `platform_audit_events`. | No estaban en el esquema y las historias ACC-03, ACC-06 y PLA-01 las necesitan. No tocan ninguna tabla del kit. |
| DT-03 | Acceso a marcas: quien tiene `brands.manage` (dueño y administrador) ve todas; el resto, solo las de `brand_members`, con su nivel (`manage`, `publish`, `view`, `approve`). | Regla mínima coherente con el esquema; el backlog no la detalla. |
| DT-04 | La web sirve la API bajo su mismo origen (`/api`). | La cookie de sesión es de primera parte y no hay dominios en el código. |
| DT-05 | El CSS del prototipo v16 se usa tal cual (`web/app/prototipo.css`) y varias secciones de la portada se generaron automáticamente desde su HTML. | Es la única referencia visual: así el sitio es el del prototipo, no una reinterpretación. |
| DT-06 | Regla de lint `react-hooks/set-state-in-effect` desactivada. | Varias pantallas leen la URL o el almacenamiento local al montar, a propósito. |
| DT-07 | El chatbot no usa un modelo de lenguaje: busca en preguntas frecuentes y planes publicados. | Garantiza que no invente precios ni funciones mientras no haya proveedor de IA definido. |
| DT-08 | Las cuentas demo quedan exentas de la verificación en dos pasos obligatoria de la consola. | Permite evaluar los seis roles de plataforma; el personal real sí queda obligado (probado). |
