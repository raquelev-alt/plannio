import type { MetadataRoute } from "next";
import { LEGAL_DOCS } from "@/lib/site";
import { getPublic } from "@/lib/site-server";

// CMS-04 · Mapa del sitio automático: páginas fijas + páginas con bloques publicadas e indexables.
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const base = (process.env.NEXT_PUBLIC_SITE_URL || "http://localhost:3000").replace(/\/$/, "");
  const data = await getPublic<{ pages: { slug: string; updated_at: string; seo: string }[] }>("sitemap");
  const pages = (data?.pages ?? []).filter((p) => { try { return JSON.parse(p.seo ?? "{}").indexable !== false; } catch { return true; } });
  return [
    { url: base + "/", changeFrequency: "weekly", priority: 1 },
    { url: base + "/precios", changeFrequency: "weekly", priority: 0.9 },
    { url: base + "/libro-de-reclamaciones", changeFrequency: "yearly", priority: 0.2 },
    ...LEGAL_DOCS.map(([k]) => ({ url: `${base}/legal/${k}`, changeFrequency: "yearly" as const, priority: 0.2 })),
    ...pages.map((p) => ({ url: `${base}/p/${p.slug}`, lastModified: p.updated_at, priority: 0.6 })),
  ];
}
