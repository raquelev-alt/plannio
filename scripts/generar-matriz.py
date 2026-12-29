#!/usr/bin/env python3
"""Genera docs/matriz-trazabilidad.csv y docs/matriz-trazabilidad.md a partir del backlog oficial (jira_desarrollo.csv y
jira_tramites.csv). El estado de cada historia se declara aquí, a mano y con criterio conservador:
  Probado      = los criterios de aceptación de la historia están cubiertos por pruebas automáticas que pasan.
  Implementado = funciona de punta a punta, pero algún criterio no tiene prueba automática o difiere en un detalle (ver nota).
  En desarrollo= hay una parte hecha; faltan criterios de la historia (ver nota).
  Bloqueado    = depende de un trámite, credencial o decisión de la empresa o de un proveedor.
  Pendiente    = sin implementar.
Uso: python3 scripts/generar-matriz.py
"""
import csv, re, collections, os
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
P, I, D, B, N = "Probado", "Implementado", "En desarrollo", "Bloqueado por empresa/API", "Pendiente"
AC, RO, AI, PU, CO, SI = "AccesoTest", "RolesAgenciaTest", "AislamientoTest", "PublicacionesTest", "ConsolaTest", "SitioPublicoTest"
E1, E2, E3, E4 = "e2e/sitio-publico", "e2e/aplicacion", "e2e/calendario", "e2e/modulos"
MO = "ModulosTest"
CX, GR, IA, ME, BA = "ConexionesTest", "CrecimientoTest", "IaTest", "MediosTest", "BandejaYAlertasTest"
E5 = "e2e/crecimiento"
CR, CA = "CalendarioReglasTest", "CalendarioApiTest"
# clave: (estado, API o servicio, pruebas, nota)
S = {
 "FUN-01": (I, "GET /api/health; scripts/db-setup.sh; DemoSeeder", f"{AC}; pruebas SQL", "Monorepositorio api/ + web/. Docker Compose probado con PostgreSQL, Redis, MinIO, colas y web. La imagen oficial de la API no se pudo construir en el entorno de desarrollo (red bloqueada): se probó con una equivalente."),
 "FUN-02": (D, ".github/workflows/ci.yml", "", "Flujo de CI escrito; no se ha ejecutado en GitHub."),
 "FUN-03": (I, "middleware «tenant» (SetTenant) + TenantContext", f"{AI}; pruebas_aislamiento.sql", "404 entre agencias y contexto obligatorio probados. La resolución por subdominio está implementada sin prueba automática."),
 "FUN-04": (I, "POST /api/auth/login (Sanctum SPA); throttle login", f"{AC}; {E2}", "5 intentos en 15 min probado. El regreso a la ruta pedida funciona pero no tiene prueba."),
 "FUN-05": (I, "web/app/prototipo.css + components/ui.tsx", f"{E2}; {E1} (axe)", "Tokens y componentes del prototipo v16. axe sin violaciones serias en las pantallas probadas."),
 "FUN-06": (I, "web/lib/format.ts", "", "Formatos es-PE y zona America/Lima. Sin pruebas unitarias propias."),
 "FUN-07": (D, "docker-compose.yml; infra/", "", "Contenedores probados en local. Despliegue en VPS con dominio y certificado sin ejecutar."),
 "FUN-08": (D, "App\\Messaging\\MailProvider", "", "Proveedor de correo abstraído. Falta Elastic Email real, id de mensaje por agencia, rebotes y bajas."),
 "FUN-09": (N, "", "", "Solo el registro por defecto de Laravel. La herramienta de errores es una decisión abierta."),
 "ACC-01": (P, "POST /api/auth/login; POST /api/auth/select-agency; GET /api/me", f"{AC}; {E2}", ""),
 "ACC-02": (P, "POST /api/auth/mfa; /api/mfa/setup|enable|disable", AC, ""),
 "ACC-03": (I, "POST /api/auth/forgot; POST /api/auth/reset", AC, "API probada. Las pantallas no tienen prueba E2E; falta el botón «pedir otro enlace» en el aviso de vencimiento."),
 "ACC-04": (D, "POST /api/auth/register (auth_register_agency)", AC, "Registro en 3 pasos funcionando. Faltan el RUC y la dirección (slug) elegidos por la persona, con sus mensajes."),
 "ACC-05": (P, "GET/POST /api/auth/invitations/{token}; POST /api/auth/verify-email", AC, ""),
 "ACC-06": (I, "POST /api/auth/logout; GET/DELETE /api/sessions", AC, "Falta la confirmación previa al cerrar sesión."),
 "ONB-01": (D, "PUT /api/settings/onboarding", "", "Recorrido de 4 pasos con progreso guardado; falta la tarjeta del resumen y el control de pasos omitidos."),
 "ONB-02": (D, "PUT /api/settings/branding", "", "Color y nombre con vista previa; falta subir el logo."),
 "ONB-03": (D, "POST /api/brands", "", "Enlaza a la pantalla de marcas."), "ONB-04": (D, "", "", "Enlaza a Conexiones."), "ONB-05": (D, "", "", "Enlaza a Usuarios."),
 "USR-01": (P, "GET /api/team", f"{RO}", ""),
 "USR-02": (P, "POST /api/team/invitations; PUT /api/team/{id}", f"{RO}; {AC}", "El límite del plan responde con mensaje (no con un modal propio)."),
 "USR-03": (D, "GET /api/team/roles", RO, "Matriz de roles y permisos visible. Faltan los roles propios."),
 "USR-04": (I, "Policies AgencyPolicy y ContentPolicy; App\\Support\\Access", f"{RO}; {AI}; {E2}", "CONFLICTO: la historia pide 403 al diseñador que publica, pero el esquema le da «content.schedule». Manda el esquema: recibe 403 solo en marcas no asignadas. Ver decisión DA-13."),
 "MAR-01": (D, "GET /api/brands", f"{RO}; {E2}", "Tarjetas con estado y conteos. Falta el estado «Atención» por alerta crítica y la tendencia."),
 "MAR-02": (D, "POST/PUT /api/brands; archive; restore", f"{RO}; {AI}", "Crear y archivar con «Deshacer». Editar desde la pantalla, con aviso si otra persona la cambió antes. Vista de archivadas."),
 "MAR-03": (D, "GET/POST/PUT/DELETE /api/clients", RO, "Pestaña «Clientes» en Marcas: crear, editar y eliminar."),
 "MAR-04": (D, "POST /api/brands/{id}/hashtag-sets", E3, "Se crean y se usan desde el editor. Falta editarlos y borrarlos en pantalla."),
 "CON-01": (I, "GET /api/brands/{id}/connections; start; POST /api/connections/complete|accounts", f"{CX}; {E5}", "OAuth oficial con state, PKCE donde aplica, elección de cuentas y tokens cifrados. Sin verificar contra las redes: faltan credenciales."),
 "CON-02": (I, "POST /api/brands/{id}/connection-requests; /conectar/{token}", f"{RO}; {CX}", "El cliente abre su enlace y conecta. Sin verificar contra las redes."),
 "CON-03": (I, "GET /api/connections/expiring; CheckTokenExpiryJob (kit)", RO, ""),
 "CON-04": (B, "App\\Integrations\\Platforms\\*", f"{CX}; {PU}", "Conectores reales escritos según la documentación oficial y probados con respuestas documentadas. La verificación real espera credenciales y trámites (TRA-META, TRA-GOO, TRA-TTK, TRA-LIN)."),
 "MET-01": (B, "SyncAllAccountsJob cada 4 horas", CX, "Implementado. Sin verificar contra las redes: faltan credenciales."),
 "MET-02": (D, "GET /api/summary", f"{RO}; {E2}", "Pendientes del día e indicadores. Periodo de 7, 14, 30 o 90 días con comparación. Falta el filtro del calendario."),
 "MET-03": (D, "GET /api/brands/{id}/metrics", RO, "Indicadores, serie diaria y desglose por red. Incluye las publicaciones con mejor resultado. Falta el filtro por red."),
 "MET-04": (D, "GET /api/brands/{id}/best-times", CA, "El editor propone el mejor horario con datos DEMO. Falta el mapa de calor en la pantalla de la marca."), "MET-05": (D, "GET /api/glossary", "", "Glosario completo. Falta el «?» en cada indicador."), "MET-06": (I, "EvaluateAlertsJob cada hora; PUT /api/alerts/{id}/dismiss", BA, "Alcance, costo por resultado, conexiones, publicación destacada y fechas comerciales. Faltan gasto en palabras clave y Search Console."),
 "PUB-01": (P, "POST/PUT /api/content", f"{PU}; {CR}; {CA}; {E3}", "Contador en rojo y bloqueo por red; envío a aprobación con aviso al cliente. Canva queda pendiente de credenciales (MED-04)."),
 "PUB-02": (P, "", E3, "Móvil y escritorio por red, con el corte «… más» de cada una y el botón de Google Business. Son representaciones de Plannio, no la vista oficial de cada red."),
 "PUB-03": (P, "POST /api/content (variants.*.tiktok)", PU, ""),
 "PUB-04": (P, "GET /api/content; POST /api/content/{id}/move; GET /api/calendar/dates", f"{PU}; {CR}; {CA}; {E3}", "Mes, semana, día y lista; filtros por marca, cliente, red, campaña y estado; se actualiza sola cada 30 segundos."),
 "PUB-05": (P, "GET /api/content/{id}; POST /api/content/{id}/remind", f"{PU}; {CA}; {E3}", "Historial, recordatorio y resultados. Las métricas son DEMO hasta conectar las redes (MET-01)."),
 "PUB-06": (P, "POST /api/content/{id}/cancel|restore|duplicate", f"{PU}; {CR}; {E2}; {E3}", "«Deshacer» devuelve el estado que tenía antes."),
 "PUB-07": (I, "GET /api/queue; POST /api/queue/{id}/retry; PublishVariantJob y RetryPolicy (kit)", f"{PU}; tests/kit", "Reintentos 1, 3, 9, 27 y 81 min, máximo 5."),
 "APR-01": (I, "POST /api/content/{id}/request-approval|approve; GET /api/approvals", f"{RO}; {PU}; {E2}", "El contador del menú se actualiza al recargar, no al instante."),
 "APR-02": (P, "POST /api/content/{id}/request-changes|comments", f"{PU}; {E2}", ""),
 "APR-03": (D, "POST /api/content/{id}/remind", CA, "Recordatorio manual hecho y probado. Faltan el recordatorio automático de 24 h y el aviso cuando llega la hora sin aprobación."),
 "MED-01": (I, "POST /api/media", f"{ME}; {E5}", "JPG, PNG, WEBP, MP4, MOV y WEBM con contenido verificado, miniatura y duración."),
 "MED-02": (D, "GET /api/media", "", "Filtro por marca y tipo, y búsqueda por nombre."),
 "MED-03": (D, "DELETE /api/media/{id}; restore; GET file", PU, "Detalle con sus usos, descarga, «Crear publicación» y eliminar con «Deshacer»; no se elimina si está en uso."),
 "MED-04": (B, "CanvaConnector (kit)", "", "Requiere la integración de Canva aprobada (TRA-CAN)."),
 "INB-01": (B, "SyncAllInboxesJob cada 15 min", BA, "Comentarios de Facebook, Instagram y YouTube y reseñas de Google Business. Sin verificar contra las redes. Mensajes directos sin implementar."),
 "INB-02": (I, "GET /api/inbox; GET /api/inbox/{id}", f"{MO}; {BA}; {E4}", ""),
 "INB-03": (I, "PUT /api/inbox/{id}; POST /api/inbox/{id}/reply", f"{MO}; {BA}; {E4}", "La respuesta se guarda solo cuando la red la confirma. Sin verificar contra las redes."),
 "INB-04": (B, "", "", "Requiere IA real (decisión abierta)."),
 "REP-03": (I, "POST/GET /api/brands/{id}/analyses; AnalysisService", f"{IA}; {E5}", "Claude u OpenAI por API, en cola, con uso y límites. Sin verificar con una clave real."),
 "ADS-01": (B, "GET /api/ads/{meta_ads|google_ads}", GR, "Implementado, con crear en pausa, activar, pausar y presupuesto. Sin verificar: faltan credenciales y permisos."), "ADS-02": (B, "", "", "Etapa 2."), "ADS-03": (B, "", "", "Etapa 2."),
 "POR-01": (D, "GET /api/summary; GET /api/content", f"{RO}; {E2}", "El cliente solo ve sus marcas (probado), con lo que espera su respuesta y sus próximas publicaciones. Falta el selector de marca."),
 "POR-02": (D, "GET /api/reports/overview", f"{MO}; {E4}", "Resultados del periodo en pantalla y para imprimir. Faltan los reportes enviados por la agencia (REP)."),
 "POR-03": (P, "", E2, "Barra inferior fija en 390 px, sin desplazamiento horizontal."),
 "CFG-01": (I, "GET/PUT /api/settings", RO, ""), "CFG-02": (D, "PUT /api/settings/branding", "", "Color y nombre con vista previa. Falta el logo y aplicar el color en el portal."),
 "CFG-03": (B, "", "", "Dominio propio y correo de la agencia: requiere DNS y dominio de envío (TRA-DOM)."),
 "CFG-04": (D, "PUT /api/settings/alert-rules/{id}", RO, "Se activan o apagan. No hay motor de alertas (MET-06)."),
 "FAC-01": (D, "GET /api/billing", f"{RO}; {AC}", "Plan y uso del mes. Falta el medidor en ámbar."),
 "FAC-02": (P, "App\\Support\\PlanLimits", RO, ""),
 "FAC-03": (B, "", "", "Pasarela de pago sin definir."), "FAC-04": (B, "", "", "Pasarela de pago sin definir."), "FAC-05": (B, "", "", "Proveedor OSE/PSE sin definir."), "FAC-06": (B, "", "", "Depende de FAC-04."),
 "NOT-01": (I, "GET /api/notifications; POST /api/notifications/read", PU, ""), "NOT-02": (N, "", "", ""),
 "NOT-03": (I, "GET /api/search", f"{RO}; {AI}", "Marcas y publicaciones. Las campañas dependen de CRE-06."),
 "NOT-04": (D, "PUT /api/profile; PUT /api/profile/password", "", "Datos, contraseña, dos pasos y sesiones. Falta el cambio de correo con confirmación."),
 "OPE-01": (I, "GET /api/console/agencies", f"{CO}; {E2}", "Sin ingreso mensual ni pagos vencidos: dependen de la facturación."),
 "OPE-02": (P, "POST /api/console/agencies/{id}/status", CO, ""), "OPE-03": (P, "GET/PUT /api/console/integrations", f"{CO}; {E2}", ""),
 "CRE-01": (I, "GET/POST /api/competitors", f"{GR}; {E5}", "Cifras propias registradas a mano o, en Instagram, por la API oficial (requiere credenciales). No se extraen datos por otros medios."), "CRE-02": (B, "", "", "Depende de CRE-01."), "CRE-03": (P, "GET/POST /api/smartlinks; /l/{slug}", f"{GR}; {E5}", ""), "CRE-04": (P, "GET /api/smartlinks/{id}", f"{GR}; {E5}", "Visitas, visitantes y clics por botón."),
 "CRE-05": (I, "GET /api/hashtags", GR, "Uso y resultados de los hashtags propios. Sin tendencias externas: ninguna API oficial contratada las entrega."), "CRE-06": (D, "GET/POST /api/campaigns", CA, "Las campañas se crean desde el editor y filtran el calendario. Pantalla con avance, edición y estado. Faltan sus resultados agrupados."), "CRE-07": (B, "", "", "Límites de preguntas a la IA sin definir; requiere IA real."),
 "EQP-01": (D, "GET/POST/PUT/DELETE /api/tasks", f"{PU}", "Tablero con arrastrar y «Mis tareas». Crear, editar, asignar y eliminar. Falta «Deshacer» al mover."),
 "EQP-02": (D, "GET /api/tasks (mine_open)", PU, "Contador de mis tareas. Falta el aviso diario de vencimiento."),
 "EQP-03": (N, "", "", ""), "EQP-04": (P, "POST /api/content/import/preview|import|import/undo", f"{CA}; {E3}", "CSV de hasta 200 filas. Un archivo .xlsx se guarda antes como CSV desde Excel."),
 "EQP-05": (P, "POST /api/content/{id}/duplicate", f"{PU}; {CA}; {E3}", "Copia solo las redes que la marca destino tiene conectadas."),
 "EQP-06": (B, "", "", "Requiere las integraciones de Google Drive y Adobe Express."), "EQP-07": (D, "content_items.ai_generated", "", "Etiqueta de IA guardada y visible. Faltan los hilos."),
 "EXT-01": (B, "", "", "Etapa 3. El plan de pago de la API de X es una decisión abierta."), "EXT-02": (N, "", "", "Etapa 3."), "EXT-03": (N, "", "", "Etapa 3."), "EXT-04": (N, "", "", "Etapa 3."),
 "WEB-01": (B, "infra/Caddyfile", "", "Dominios y certificados: trámite TRA-DOM."),
 "WEB-02": (I, "GET /api/public/site", f"{E1}", "Portada del prototipo v16. Sin desplazamiento en 390 px (probado). Los bloques sin contenido real no se muestran."),
 "WEB-03": (P, "", E1, ""), "WEB-04": (D, "site_content.videos", "", "La sección aparece cuando la empresa cargue direcciones reales de video. Falta el reproductor."),
 "WEB-05": (P, "POST /api/public/leads", f"{SI}; {E1}", ""), "WEB-06": (I, "site_content.whatsapp", "", "Solo aparece con un número real y activo. El número oficial es una decisión abierta."),
 "WEB-07": (P, "PUT /api/console/site/content/testimonials", f"{CO}; {SI}; {E1}", "Sin testimonios cargados: la sección no existe."),
 "WEB-08": (I, "site_content.products", "", "Oculto hasta que la empresa cargue productos reales."), "WEB-09": (B, "", "", "Requiere el WordPress de la empresa en su subdominio."), "WEB-10": (N, "", "", ""),
 "WEB-11": (P, "GET /api/public/site (plans)", f"{SI}; {CO}; {E1}", "S/ 99, S/ 299 y S/ 599; marca adicional S/ 20."),
 "WEB-12": (B, "POST /api/auth/register", E1, "Contratar crea la agencia en prueba y una solicitud para el equipo comercial, sin simular pagos. El cobro espera la pasarela."),
 "WEB-13": (D, "GET /api/public/legal/{doc}", f"{SI}; {E1}", "Documentos versionados y congelados al publicar. Falta exigir la nueva aceptación al ingresar. Textos: borradores."),
 "WEB-14": (I, "POST /api/public/cookies", f"{SI}; {E1}", "No se carga ningún script de medición de terceros."),
 "WEB-15": (P, "POST /api/public/complaints", f"{SI}; {E1}", ""),
 "PLA-01": (P, "middleware «staff:<permiso>»; /api/console/team", f"{CO}; {E2}", "Las cuentas demo quedan exentas de la verificación en dos pasos obligatoria."),
 "PLA-02": (I, "GET /api/console/plans; PUT /api/console/plans/{code}", CO, "El efecto en renovaciones depende de la facturación (bloqueada)."),
 "PLA-03": (I, "/api/console/coupons; POST /api/public/coupon", CO, "El canje real depende del pago."),
 "PLA-04": (D, "/api/console/site", f"{CO}", "Franja, WhatsApp, preguntas frecuentes y datos de la empresa, con versiones. Faltan textos de secciones, imágenes, logo y videos."),
 "PLA-05": (I, "GET /api/console/leads", f"{CO}; {SI}", "Sin estados comerciales: solo el estado del envío al CRM."),
 "PLA-06": (I, "/api/console/complaints", CO, "Plazo en rojo solo cuando ya venció (falta el aviso a 2 días)."),
 "CMS-01": (P, "", E1, ""), "CMS-02": (D, "/api/console/pages; GET /api/public/pages/{slug}", SI, "API y página pública (/p/<dirección>). Faltan el editor visual y las redirecciones 301."),
 "CMS-03": (N, "", "", ""), "CMS-04": (D, "web/app/sitemap.ts; robots.ts", E1, "Automáticos. Los robots de IA se controlan por variable de entorno, no desde la consola."),
 "CMS-05": (P, "web/app/llms.txt", E1, ""), "CMS-06": (P, "JSON-LD en la portada", E1, ""), "CMS-07": (B, "", "", "Requiere el WordPress de la empresa."),
 "CMS-08": (D, "/api/console/legal", f"{SI}", "Versiones con congelado. Falta el editor en pantalla y la nueva aceptación."),
 "CMS-09": (N, "success_cases", SI, "La API solo publica casos autorizados; falta la pantalla."),
 "CMS-10": (D, "POST /api/public/pageview; GET /api/console/site-metrics", "", "Contador propio. GA4 espera el identificador de la empresa."),
 "CMS-11": (D, "exit_popup_settings", "", "Componente listo, pero la oferta por defecto es una guía en PDF que no existe: no se muestra."),
 "CMS-12": (D, "POST /api/public/chat", f"{SI}; {E1}", "Responde solo con preguntas frecuentes y planes; si no sabe, deriva. Faltan WhatsApp, agendar desde el chat y los ajustes."),
 "MKT-01": (D, "GET /api/console/agenda; PUT bookings", "", "Asesores, citas y estados. Faltan los bloqueos en pantalla y las secuencias."),
 "MKT-02": (I, "GET /api/public/demo-slots; POST /api/public/demo-bookings", f"{SI}; {E1}", "Sin doble reserva (probado). Falta cancelar o reprogramar desde la confirmación."),
 "MKT-03": (B, "", "", "Requiere la verificación OAuth de Google."), "MKT-04": (N, "", "", ""), "MKT-05": (N, "", "", ""),
 "MKT-06": (I, "POST /api/public/subscribe|confirm|unsubscribe", SI, "Doble confirmación y prueba del consentimiento."), "MKT-07": (N, "", "", ""),
 "MSG-01": (D, "App\\Messaging\\MailProvider", "", "Interfaz y envío por el «mailer» configurado. Faltan los adaptadores propios y el panel."),
 "MSG-02": (B, "", "", "Dominio de envío sin configurar."), "MSG-03": (B, "", "", "Número oficial de WhatsApp sin definir."), "MSG-04": (B, "", "", "Proveedor de SMS sin definir."), "MSG-05": (N, "", "", ""),
 "CRM-01": (B, "App\\Support\\CrmOutbox; DispatchCrmOutboxJob; /api/console/crm", f"{SI}; {PU}", "Outbox, id único, firma HMAC y reintentos implementados. El envío real espera el contrato con el equipo del CRM."),
 "CRM-02": (B, "", "", "Depende del contrato con el CRM."),
 "CAL-01": (I, "components/ui.tsx (Load, Empty, ErrorState)", E2, "Carga, vacío y error con «Reintentar» en todas las pantallas hechas."),
 "CAL-02": (D, "web/app/not-found.tsx; NoPermission", f"{E1}; {E2}", "404 y sin permiso. Falta «Pedir acceso»."),
 "CAL-03": (P, "", f"{E1}; {E2}", "axe-core sin violaciones serias o críticas en las pantallas probadas."), "CAL-04": (P, "", f"{E1}; {E2}", "390, 768 y 1440 px."),
 "SEG-01": (I, "App\\Support\\Audit; GET /api/audit", AI, ""),
 "SEG-02": (D, "DELETE /api/connections/{id}", PU, "Al desconectar se borran las credenciales. Falta la respuesta a la solicitud de eliminación de Meta."),
 "SEG-03": (D, "throttle; SecurityHeaders; CORS", f"{SI}; {AC}", "Límites, cabeceras y CORS. Faltan las copias de seguridad y su prueba de restauración."),
}
S["REP-01"] = (D, "GET /api/reports/overview", f"{MO}; {E4}", "Reporte del periodo en pantalla y para imprimir o guardar en PDF desde el navegador. Faltan los reportes guardados, su programación y el envío.")
S["REP-14"] = (D, "GET /api/reports/overview", f"{MO}; {E4}", "El cliente ve sus resultados en pantalla. Faltan los reportes enviados por la agencia.")
for k in ["REP-02","REP-04","REP-05","REP-06","REP-07","REP-08","REP-09","REP-10","REP-11","REP-12","REP-13","REP-15"]:
    S[k] = (N, "", "", "Reportes sin implementar (el PDF necesita Gotenberg en contenedor).")

rows = list(csv.reader(open(f"{ROOT}/backlog/desarrollo/jira_desarrollo.csv", encoding="utf-8-sig")))[1:]
epics = {r[0]: r[3] for r in rows if r[2] == "Epic"}
subs = collections.Counter(r[1] for r in rows if r[2] == "Sub-task")
out = []
for r in rows:
    if r[2] != "Story": continue
    k, desc = r[0], r[5]
    scr = re.search(r"h3\. Pantalla de referencia\n(.*?)\n", desc)
    scr = re.sub(r"Prototipo Plannio v16 \(artifact «Plannio»\) → ", "", scr.group(1)).replace("*", "") if scr else ""
    data = re.search(r"h3\. Datos\n(.*?)\n\nh3\.", desc, re.S)
    data = " ".join(x.lstrip("* ").strip() for x in data.group(1).split("\n")) if data else ""
    crit = re.search(r"h3\. Criterios de aceptación\n(.*?)\n\nh3\.", desc, re.S)
    ncrit = len(crit.group(1).strip().split("\n")) if crit else 0
    assert k in S, k
    st, api, tests, note = S[k]
    out.append([k, epics[r[1]], re.sub(r"^\[[A-Z]+-\d+\] ", "", r[3]), r[6], scr, api, data, tests, ncrit, subs[k], st, note])
assert len(out) == 166 and len(S) == 166, (len(out), len(S))
with open(f"{ROOT}/docs/matriz-trazabilidad.csv", "w", newline="", encoding="utf-8-sig") as f:
    w = csv.writer(f); w.writerow(["Clave Jira", "Épica", "Requisito", "Prioridad", "Pantalla v16", "API / servicio", "Tablas y datos", "Pruebas", "Criterios", "Subtareas", "Estado", "Nota"]); w.writerows(out)

tr = list(csv.reader(open(f"{ROOT}/backlog/tramites/jira_tramites.csv", encoding="utf-8-sig")))
th = tr[0]; tt = [r for r in tr[1:] if r[th.index("Issue Type")] != "Epic"]
tep = {r[0]: r[th.index("Summary")] for r in tr[1:] if r[th.index("Issue Type")] == "Epic"}
# Trámites: son gestiones de la empresa ante terceros. El único con parte de desarrollo ya atendida es TRA-BAS-05.
tout = []
for r in tt:
    key = re.match(r"\[?(TRA-[A-Z]+-\d+)", r[th.index("Summary")]); key = key.group(1) if key else r[0]
    st, note = (B, "Gestión de la empresa ante la plataforma o el estudio legal. No depende del código.")
    if key == "TRA-BAS-05": st, note = (D, "Usuario revisor@plannio.pe creado sin contraseña en la agencia demo. Falta publicar la versión de prueba y que la empresa valide el buzón.")
    tout.append([key, tep.get(r[1], ""), re.sub(r"^\[[A-Z-]+\d+\] ", "", r[th.index("Summary")]), r[th.index("Priority")], st, note])
assert len(tout) == 67, len(tout)
with open(f"{ROOT}/docs/matriz-tramites.csv", "w", newline="", encoding="utf-8-sig") as f:
    w = csv.writer(f); w.writerow(["Clave Jira", "Épica", "Trámite", "Prioridad", "Estado", "Nota"]); w.writerows(tout)

c = collections.Counter(o[10] for o in out)
crit_total = sum(o[8] for o in out); crit_ok = sum(o[8] for o in out if o[10] == P)
by_epic = collections.OrderedDict()
for o in out: by_epic.setdefault(o[1], collections.Counter())[o[10]] += 1
order = [P, I, D, B, N]
md = ["# Matriz de trazabilidad · resumen", "",
 "Generada por `scripts/generar-matriz.py` desde el backlog oficial. El detalle por historia (pantalla v16, API, tablas, pruebas y nota) está en",
 "`docs/matriz-trazabilidad.csv` (166 historias) y `docs/matriz-tramites.csv` (67 trámites).", "",
 "## Cómo leer los estados", "",
 "| Estado | Significa |", "|---|---|",
 "| Probado | Los criterios de aceptación de la historia están cubiertos por pruebas automáticas que pasan. |",
 "| Implementado | Funciona de punta a punta, pero algún criterio no tiene prueba automática o difiere en un detalle (ver nota). |",
 "| En desarrollo | Hay una parte hecha; faltan criterios de la historia. |",
 "| Bloqueado por empresa/API | Depende de un trámite, una credencial o una decisión pendiente. |",
 "| Pendiente | Sin implementar. |", "",
 "## Historias de desarrollo (166)", "", "| Estado | Historias | % |", "|---|---:|---:|"]
for s in order: md.append(f"| {s} | {c[s]} | {c[s]*100/166:.1f} % |")
md += ["", f"Criterios de aceptación del backlog: **{crit_total}**. En historias con estado «Probado»: **{crit_ok}** ({crit_ok*100/crit_total:.1f} %).",
 "Este es el único porcentaje que se puede afirmar con evidencia; no equivale a un avance global del producto.", "",
 "## Por épica", "", "| Épica | " + " | ".join(order) + " | Total |", "|---|" + "---:|" * (len(order) + 1)]
for e, cc in by_epic.items(): md.append(f"| {e} | " + " | ".join(str(cc[s]) for s in order) + f" | {sum(cc.values())} |")
tc = collections.Counter(t[4] for t in tout)
md += ["", "## Trámites (67)", "", "| Estado | Tareas |", "|---|---:|"] + [f"| {s} | {n} |" for s, n in tc.items()]
md += ["", "## Historias por estado", ""]
for s in order:
    md += [f"### {s} ({c[s]})", ""] + [f"- **{o[0]}** {o[2]}" + (f" — {o[11]}" if o[11] else "") for o in out if o[10] == s] + [""]
open(f"{ROOT}/docs/matriz-trazabilidad.md", "w", encoding="utf-8").write("\n".join(md))
print(dict(c), "criterios", crit_ok, "/", crit_total, "trámites", dict(tc))
