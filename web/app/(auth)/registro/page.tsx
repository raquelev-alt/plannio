import type { Metadata } from "next";
import { SitePage } from "@/components/site/chrome";
import { Signup } from "@/components/site/signup";
import { getSite } from "@/lib/site";

export const metadata: Metadata = { title: "Crea tu cuenta", robots: { index: false } };

// ACC-04 · Registro de una agencia nueva en 3 pasos.
export default async function Registro() {
  const site = await getSite();
  return <SitePage site={site}>{site ? <Signup plans={site.plans} mode="register" /> : <p className="notice bad" role="alert" style={{ margin: 32 }}>No pudimos cargar los planes. Vuelve a intentarlo en unos minutos.</p>}</SitePage>;
}
