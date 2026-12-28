import { getSite } from "@/lib/site-server";

// CMS-05 · llms.txt: resumen del sitio para asistentes de IA, generado solo con datos publicados (planes y preguntas frecuentes).
export async function GET() {
  const base = (process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000").replace(/\/$/, "");
  const site = await getSite();
  const lines = ["# Plannio", "", "> " + (site?.seo?.default_description ?? "Gestor de redes sociales para agencias en Perú."), "", "## Páginas", `- [Inicio](${base}/)`, `- [Precios](${base}/precios)`, `- [Libro de Reclamaciones](${base}/libro-de-reclamaciones)`, ""];
  if (site?.plans.length) {
    lines.push("## Planes (precios mensuales en soles, no incluyen IGV)");
    site.plans.forEach((p) => lines.push(`- ${p.name}: S/ ${Number(p.price_monthly)} · ${p.included_brands} marcas · ${p.max_users === null ? "usuarios ilimitados" : p.max_users + " usuarios"}`));
    lines.push("");
  }
  if (site?.content.faq?.length) {
    lines.push("## Preguntas frecuentes");
    site.content.faq.forEach((q) => lines.push(`- ${q.pregunta} ${q.respuesta}`));
  }
  return new Response(lines.join("\n") + "\n", { headers: { "Content-Type": "text/plain; charset=utf-8", "Cache-Control": "public, max-age=300" } });
}
