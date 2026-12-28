import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { SitePage } from "@/components/site/chrome";
import { date } from "@/lib/format";
import { LEGAL_DOCS } from "@/lib/site";
import { getPublic, getSite } from "@/lib/site-server";

type Doc = { doc_key: string; version: string; title: string; effective_from: string; sections: { titulo: string; texto: string }[]; versions: { version: string; effective_from: string }[] };

export async function generateMetadata({ params }: { params: Promise<{ doc: string }> }): Promise<Metadata> {
  const { doc } = await params;
  return { title: LEGAL_DOCS.find(([k]) => k === doc)?.[1] ?? "Legal", alternates: { canonical: "/legal/" + doc } };
}

// WEB-13 · Documentos legales con versiones (prototipo v16, #legal-*).
export default async function Legal({ params }: { params: Promise<{ doc: string }> }) {
  const { doc } = await params;
  if (!LEGAL_DOCS.some(([k]) => k === doc)) notFound();
  const [site, d] = await Promise.all([getSite(), getPublic<Doc>("legal/" + doc)]);
  return (
    <SitePage site={site}>
      <div className="legal">
        <aside className="lg-nav" aria-label="Documentos legales">{LEGAL_DOCS.map(([k, t]) => <Link key={k} href={"/legal/" + k} aria-current={k === doc ? "page" : undefined}>{t}</Link>)}</aside>
        <article className="lg-doc">
          {d ? (
            <>
              <h1>{d.title}</h1>
              <p className="lg-meta">Versión {d.version} · vigente desde el {date(d.effective_from)}</p>
              {Number(d.version) < 1 && <p className="notice warn" role="note"><b>Borrador.</b> Este texto es un borrador pendiente de revisión legal (Ley 29733 y su reglamento). No es la versión definitiva.</p>}
              {d.sections.map((s) => <section key={s.titulo}><h2>{s.titulo}</h2><p>{s.texto}</p></section>)}
              {d.versions.length > 1 && <p className="fhint">Versiones anteriores: {d.versions.slice(1).map((v) => `${v.version} (${date(v.effective_from)})`).join(", ")}</p>}
              {doc === "cookies" && <p><Link href="/?cookies=1#contenido">Cambiar mis preferencias de cookies</Link></p>}
            </>
          ) : (
            <><h1>{LEGAL_DOCS.find(([k]) => k === doc)![1]}</h1><p className="notice">Este documento aún no está publicado.</p></>
          )}
        </article>
      </div>
    </SitePage>
  );
}
