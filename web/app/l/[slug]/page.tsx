import type { Metadata } from "next";
import { connection } from "next/server";
import { notFound, redirect } from "next/navigation";
import { cache, type CSSProperties } from "react";
import { BrandMark } from "@/components/kit";
import { Icon } from "@/components/ui";
import { Beacon } from "./beacon";

type Link = { title: string; description: string | null; mode: "page" | "redirect"; brand: string; color: string | null; buttons: { id: string; label: string; kind: string }[] };
const API = process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8000";

const load = cache(async (slug: string): Promise<Link | null> => {
  await connection();
  if (!/^[a-z0-9-]{3,40}$/.test(slug)) return null;
  const r = await fetch(`${API}/api/public/l/${slug}`, { headers: { Accept: "application/json" }, cache: "no-store", signal: AbortSignal.timeout(8000) });
  if (r.status === 404) return null;
  if (!r.ok) throw new Error(`La API respondió ${r.status}`);
  return (await r.json()) as Link;
});

type Props = { params: Promise<{ slug: string }> };
export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const l = await load((await params).slug);
  return l ? { title: { absolute: `${l.title} | ${l.brand}` }, description: l.description ?? `Enlaces de ${l.brand}`, robots: { index: false } } : { title: "Enlace no disponible" };
}

// CRE-03 · Página pública de enlaces de una marca. Un enlace corto lleva directo a su destino y el clic lo cuenta la API.
export default async function SmartLink({ params }: Props) {
  const { slug } = await params, l = await load(slug);
  if (!l) notFound();
  if (l.mode === "redirect") redirect(`/api/public/l/${slug}/go`);
  return (
    <main className="bio" style={{ "--b": l.color ?? "#3B5BFD" } as CSSProperties}>
      <Beacon slug={slug} />
      <div className="bio-box"><BrandMark name={l.brand} color={l.color} size={84} /><h1>{l.title}</h1><p className="bio-by">{l.brand}</p>{l.description && <p>{l.description}</p>}
        <ul>{l.buttons.map((b) => (
          <li key={b.id}><a href={`/api/public/l/${slug}/go/${b.id}`} rel="nofollow">{b.kind === "tel" ? <Icon name="phone" size={18} /> : b.kind === "mailto" ? <Icon name="send" size={18} /> : null}{b.label}</a></li>))}</ul></div>
      <p className="bio-foot">Creado con Plannio</p>
    </main>
  );
}
