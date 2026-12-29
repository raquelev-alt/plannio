import type { Metadata, Viewport } from "next";
import "./globals.css";
import "./calendario.css";
import "./modulos.css";
import "./sitio.css";

const site = process.env.NEXT_PUBLIC_SITE_URL || "http://localhost:3000";

export const metadata: Metadata = {
  metadataBase: new URL(site),
  title: { default: "Plannio", template: "%s · Plannio" },
  description: "Gestor de redes sociales para agencias en Perú: publica, aprueba con tus clientes y entrega reportes con tu logo.",
  applicationName: "Plannio",
};

export const viewport: Viewport = { width: "device-width", initialScale: 1, themeColor: "#3B5BFD", colorScheme: "light" };

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="es-PE">
      <body>{children}</body>
    </html>
  );
}
