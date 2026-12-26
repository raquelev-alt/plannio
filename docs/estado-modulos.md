# Estado de los módulos · 26 dic 2026

Revisado en pantalla y contra `docs/matriz-trazabilidad.csv`. «Terminado» significa que hace lo que piden sus historias y tiene pruebas.
Todas las pantallas usan la misma dirección visual del calendario, sobre el prototipo v16. **La apariencia está pendiente de tu revisión**, salvo el calendario, que ya agradó.
Ninguna red social, pago ni IA es real todavía: usan conectores y datos de prueba marcados DEMO.

## Terminados en función

| Módulo | Qué queda |
|---|---|
| Calendario y editor de publicaciones (página completa, 4 pasos) | Canva, revisores externos y recordatorio automático siguen fuera. |
| Ingreso, verificación en dos pasos y recuperación | Un botón para pedir otro enlace cuando vence. |
| Cola de reintentos y accesos por vencer | Nada con el conector de prueba. |
| Usuarios y permisos | Roles propios de cada agencia. |
| Portal: aprobar y pedir cambios | Nada. |
| Notificaciones y búsqueda | Avisos por correo. |
| Página pública: portada con movimiento, precios, demostración, Libro de Reclamaciones, cookies | Videos, testimonios y textos legales definitivos de la empresa. |
| Consola: agencias, planes, cupones, solicitudes, reclamaciones, equipo, integraciones, auditoría | Ingresos y pagos vencidos, que dependen de la facturación. |

## Incompletos

| Módulo | Qué funciona | Qué falta |
|---|---|---|
| Dashboard (Resumen) | Pendientes del día, indicadores DEMO por periodo con comparación, próximas publicaciones y marcas | Filtro del calendario y sincronización real de métricas |
| Reportes | Reporte del periodo por marca o de todas, en la agencia y en el portal; imprimir o guardar en PDF desde el navegador | Reportes guardados, diseñador, programación y envío por correo |
| Bandeja | Lista con filtros, conversación, responder, asignar, cerrar y reabrir, con conversaciones DEMO | Recibir y enviar mensajes reales (permisos de Meta y Google) y sugerencias con IA |
| Campañas | Crear, editar, estado y avance | Resultados agrupados |
| Marcas | Tarjetas, crear, editar, archivar, clientes y panel por marca | Mapa de calor y filtro por red |
| Biblioteca | Subir arrastrando, buscar, filtrar, detalle, descargar, usar en una publicación y eliminar con «Deshacer» | Duración del video y Canva |
| Conexiones | Conectar, desconectar y avisos, con conector de prueba | Conexión real con cada red y la página que abre el cliente con su enlace |
| Configuración | Datos de la agencia, nombre y color con vista previa, avisos | Logo, dominio propio, aplicar el color en el portal y motor de alertas |
| Tareas | Tablero con arrastre, «Mis tareas», editar, asignar y eliminar | «Deshacer» al mover y avisos de vencimiento |
| Análisis con IA | Pantalla y límites, con textos DEMO | Modelo real y datos reales |
| Plan y facturación | Plan y consumo | Cobro real y comprobantes electrónicos |
| Bienvenida | Recorrido de 4 pasos | Hacer los pasos sin salir del recorrido |
| Compra y registro | 3 pasos con pago simulado | Pasarela de pago |
| Contenido del sitio en la consola | Franja, WhatsApp, preguntas y políticas con versiones | Editor visual de páginas, textos por sección, imágenes |

## Sin trabajar (solo hay una pantalla que lo avisa)

| Módulo | Motivo |
|---|---|
| SmartLinks | Pendiente de desarrollo. |
| Meta Ads y Google Ads | Requieren acceso aprobado de cada plataforma. |
| Competidores y Hashtags | La empresa debe definir fuentes de datos y límites por plan. |
| Consola: blog, SEO, chatbot, secuencias, plantillas, boletines y mensajería | Pendientes o a la espera de cuentas de la empresa. |
