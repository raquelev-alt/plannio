import type { NextConfig } from "next";

// La web habla con la API por el mismo origen (/api → API_INTERNAL_URL): así la cookie de sesión es de primera parte
// y no hay dominios escritos en el código. Todo sale de variables de entorno.
const api = process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8000";

const config: NextConfig = {
  reactStrictMode: true,
  poweredByHeader: false,
  output: "standalone",
  // Los videos (hasta PLANNIO_MEDIA_MAX_MB) también pasan por aquí cuando no hay un proxy delante, como en desarrollo.
  experimental: { proxyTimeout: 300_000, proxyClientMaxBodySize: "215mb" },
  async rewrites() {
    return [
      { source: "/api/:path*", destination: `${api}/api/:path*` },
      { source: "/sanctum/:path*", destination: `${api}/sanctum/:path*` },
    ];
  },
  async headers() {
    return [
      {
        source: "/:path*",
        headers: [
          { key: "X-Content-Type-Options", value: "nosniff" },
          { key: "X-Frame-Options", value: "DENY" },
          { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
          { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=()" },
        ],
      },
    ];
  },
};

export default config;
