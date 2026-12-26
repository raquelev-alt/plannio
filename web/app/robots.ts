import type { MetadataRoute } from "next";

// CMS-04/05 · robots.txt: se indexa el sitio público; la aplicación, el portal y la consola quedan fuera.
// La política para robots de entrenamiento de IA es una decisión abierta de la empresa: se aplica con PLANNIO_AI_TRAINING_BOTS=allow|deny.
export default function robots(): MetadataRoute.Robots {
  const base = (process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000").replace(/\/$/, "");
  const priv = ["/app/", "/portal/", "/consola/", "/api/", "/ingresar", "/registro", "/recuperar", "/restablecer", "/invitacion/", "/conectar/"];
  const rules: MetadataRoute.Robots["rules"] = [{ userAgent: "*", allow: "/", disallow: priv }];
  if (process.env.PLANNIO_AI_TRAINING_BOTS === "deny") rules.push({ userAgent: ["GPTBot", "CCBot", "Google-Extended", "ClaudeBot", "anthropic-ai"], disallow: "/" });
  return { rules, sitemap: base + "/sitemap.xml" };
}
