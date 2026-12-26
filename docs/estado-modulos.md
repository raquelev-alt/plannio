# Estado de los módulos · 26 dic 2026

Revisado en pantalla y contra `docs/matriz-trazabilidad.csv`. «Terminado» significa que hace lo que piden sus historias y tiene pruebas; no significa que su diseño esté aprobado.
Ninguna red social, pago ni IA es real todavía: usan conectores y datos de prueba marcados DEMO.

## Terminados en función

| Módulo | Qué queda |
|---|---|
| Calendario y editor | Aprobación visual. Canva, revisores externos y recordatorio automático siguen fuera. |
| Ingreso, verificación en dos pasos y recuperación | Un botón para pedir otro enlace cuando vence. |
| Cola de reintentos y accesos por vencer | Nada con el conector de prueba. |
| Usuarios y permisos | Roles propios de cada agencia. |
| Portal: aprobar y pedir cambios | **Diseño por corregir**: en computadora las tarjetas ocupan una columna angosta y dejan el resto vacío. |
| Notificaciones y búsqueda | Avisos por correo. |
| Página pública: portada, precios, demostración, Libro de Reclamaciones, cookies | Videos, testimonios y textos legales definitivos de la empresa. |
| Consola: agencias, planes, cupones, solicitudes, reclamaciones, equipo, integraciones, auditoría | Ingresos y pagos vencidos, que dependen de la facturación. |

## Incompletos

| Módulo | Qué funciona | Qué falta |
|---|---|---|
| Dashboard (Resumen) | Pendientes del día, indicadores DEMO, marcas y alertas | Selector de periodo, filtro del calendario, sincronización de métricas y rediseño visual |
| Marcas | Tarjetas, crear, archivar y panel por marca | Editar desde la pantalla, empresas cliente, mapa de calor, mejores publicaciones |
| Biblioteca | Subir, filtrar por marca, eliminar con «Deshacer» | Buscar, filtrar por tipo, ver detalle, descargar, arrastrar archivos |
| Conexiones | Conectar, desconectar y avisos, con conector de prueba | Conexión real con cada red y la página que abre el cliente con su enlace |
| Configuración | Datos de la agencia, nombre y color | Logo, dominio propio, aplicar el color en el portal y motor de alertas |
| Tareas | Tablero con arrastre y «Mis tareas» | Editar la tarjeta, «Deshacer» y avisos de vencimiento |
| Análisis con IA | Pantalla y límites, con textos DEMO | Modelo real y datos reales |
| Plan y facturación | Plan y consumo | Cobro real y comprobantes electrónicos |
| Bienvenida | Recorrido de 4 pasos | Hacer los pasos sin salir del recorrido |
| Compra y registro | 3 pasos con pago simulado | Pasarela de pago |
| Contenido del sitio en la consola | Franja, WhatsApp, preguntas y políticas con versiones | Editor visual de páginas, textos por sección, imágenes |

## Sin trabajar (solo hay una pantalla que lo avisa)

| Módulo | Motivo |
|---|---|
| Reportes, en la agencia y en el portal | Pendiente de desarrollo. No depende de terceros para empezar. |
| Campañas (resultados) y SmartLinks | Pendientes de desarrollo. |
| Bandeja | Se puede construir la pantalla; los mensajes reales requieren permisos de Meta y Google. |
| Meta Ads y Google Ads | Requieren acceso aprobado de cada plataforma. |
| Competidores y Hashtags | La empresa debe definir fuentes de datos y límites por plan. |
| Consola: blog, SEO, chatbot, secuencias, plantillas, boletines y mensajería | Pendientes o a la espera de cuentas de la empresa. |
