import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { SitePage } from "@/components/site/chrome";
import { DemoSection } from "@/components/site/demo-form";
import { getPublic, getSite } from "@/lib/site-server";

type Block = { block_type: string; data: Record<string, unknown> };
type Page = { slug: string; title: string; seo: { title?: string; description?: string; indexable?: boolean }; blocks: Block[] };
const s = (v: unknown) => (typeof v === "string" ? v : "");

export async function generateMetadata({ params }: { params: Promise<{ slug: string[] }> }): Promise<Metadata> {
  const { slug } = await params;
  const p = await getPublic<Page>("pages/" + slug.join("/"));
  return p ? { title: p.seo?.title || p.title, description: p.seo?.description, robots: p.seo?.indexable === false ? { index: false } : undefined, alternates: { canonical: "/p/" + p.slug } } : {};
}

// CMS-02 · Páginas con bloques administradas desde la consola. El contenido se muestra como texto (nunca como HTML).
export default async function BlocksPage({ params }: { params: Promise<{ slug: string[] }> }) {
  const { slug } = await params;
  const [site, page] = await Promise.all([getSite(), getPublic<Page>("pages/" + slug.join("/"))]);
  if (!page) notFound();
  return (
    <SitePage site={site}>
      {page.blocks.map((b, i) => {
        const d = b.data;
        const safeHref = /^(\/|https:\/\/)/.test(s(d.enlace)) ? s(d.enlace) : "/#pub-demo";
        switch (b.block_type) {
          case "hero": return <section className="cp-hero" key={i}><h1>{s(d.titulo) || page.title}</h1>{s(d.texto) && <p>{s(d.texto)}</p>}</section>;
          case "text": return <section className="pub-sec cp-text" key={i}>{s(d.titulo) && <h2>{s(d.titulo)}</h2>}<p>{s(d.texto)}</p></section>;
          case "imgtext": return <section className="pub-sec" key={i}><h2>{s(d.titulo)}</h2><p>{s(d.texto)}</p></section>;
          case "features": return <section className="pub-sec alt" key={i}>{s(d.titulo) && <div className="sec-h"><h2>{s(d.titulo)}</h2></div>}<div className="grid cols-3">{(Array.isArray(d.items) ? d.items : []).map((it, k) => <div className="panel" key={k}><b>{s((it as Record<string, unknown>).titulo)}</b><p className="muted">{s((it as Record<string, unknown>).texto)}</p></div>)}</div></section>;
          case "cta": return <section className="cta-band" key={i}><h2>{s(d.titulo) || s(d.texto)}</h2><Link className="btn white lg" href={safeHref}>{s(d.boton) || "Agendar demostración"}</Link></section>;
          case "faq": return <section className="pub-sec" key={i}><div className="faq">{(Array.isArray(d.items) ? d.items : []).map((it, k) => <details key={k}><summary>{s((it as Record<string, unknown>).pregunta)}</summary><p>{s((it as Record<string, unknown>).respuesta)}</p></details>)}</div></section>;
          case "demo": return <DemoSection key={i} />;
          default: return null;   // «blog» y «newsletter»: el boletín va en el pie; el blog depende de WordPress (CMS-07)
        }
      })}
    </SitePage>
  );
}
