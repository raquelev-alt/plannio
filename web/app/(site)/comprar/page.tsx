import type { Metadata } from "next";
import { SitePage } from "@/components/site/chrome";
import { Signup } from "@/components/site/signup";
import { getSite } from "@/lib/site";

export const metadata: Metadata = { title: "Comprar", robots: { index: false }, alternates: { canonical: "/comprar" } };

export default async function Comprar() {
  const site = await getSite();
  return <SitePage site={site}>{site ? <Signup plans={site.plans} mode="buy" /> : <p className="notice bad" role="alert" style={{ margin: 32 }}>No pudimos cargar los planes. Vuelve a intentarlo en unos minutos.</p>}</SitePage>;
}
