# Plannio · estilos

**La única referencia visual es el prototipo v16** (`prototipo/plannio-prototipo-v16.html`). Este documento solo resume los estilos que usa, para llevarlos al código (tokens de Tailwind o variables CSS). No hay que copiar ningún otro archivo de diseño.

## Colores

| Uso | Color |
|---|---|
| Acción (botones principales, enlaces, foco) | `#3B5BFD` |
| Acción al pasar el mouse / texto de acción sobre fondo claro | `#1D3FD8` |
| Texto principal | `#0F172A` (sitio público: `#0D1C2E`) |
| Texto secundario | `#475569` y `#64748B` |
| Lienzo de la aplicación | `#F8F9FA` (sitio público: `#F8F9FF`) |
| Superficies | `#FFFFFF` |
| Bordes | `#E2E8F0` |
| Fondo suave de acción (chips, filas activas) | `#EFF4FF` y `#E6EEFF` |
| Éxito | `#16A34A` (botones y textos verdes: `#0A7A3B`) |
| Alerta | `#F59E0B` (texto sobre amarillo: `#78350F`) |
| Error | `#EF4444` (texto: `#B91C1C`) |
| Pie y franjas oscuras del sitio público | `#0D1C2E`, texto `#D5E3FC` |

`#94A3B8` nunca se usa para texto (contraste insuficiente). Todo texto debe cumplir contraste AA.

## Tipografía

- **Plus Jakarta Sans** para todo el texto (400, 500, 600, 700).
- **JetBrains Mono** para cifras, códigos, fechas cortas y etiquetas pequeñas en mayúsculas.
- Excepción: en el calendario, su panel y el editor las horas y cifras usan Plus Jakarta Sans con números de ancho fijo (`web/app/calendario.css`).
- Títulos con letra un poco más junta (−0.02 em). Tamaños de referencia: título de página 30 px, título de sección 20 px, texto 14–16 px, etiquetas 11–12 px.

## Medidas

- Esquinas: 10 px en botones y campos; 12–16 px en tarjetas; 999 px en píldoras.
- Espaciado en múltiplos de 4 px.
- Sombras suaves (sin bordes duros) en tarjetas del sitio público; en la aplicación, borde `#E2E8F0` y sombra mínima.
- Menú lateral de 240 px. Contenido usable desde 390 px de ancho, sin desplazamiento horizontal.
- Áreas táctiles de al menos 36 px de alto.

## Íconos

Íconos de línea de 24 px de base, trazo 2, extremos redondeados (estilo Lucide). En botones de solo ícono, siempre `aria-label`.

## Componentes que se repiten

Botón (principal, normal, suave, fantasma, peligro), etiqueta de estado con punto, chip, campo con etiqueta y ayuda, interruptor, casilla, opción segmentada, pestañas, tarjeta de indicador, tabla, ventana (modal) con foco atrapado y cierre con Escape, aviso con «Deshacer», estados de carga (esqueleto), vacío (ilustración + acción) y error (mensaje + «Reintentar»).

Cómo se ve y se comporta cada uno: abrir el prototipo v16 en la pantalla correspondiente.

## Solo modo claro.
