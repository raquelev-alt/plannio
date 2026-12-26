import type { Metadata } from "next";
import { SitePage } from "@/components/site/chrome";
import { Compare, Faq, Plans } from "@/components/site/sections";
import { getSite } from "@/lib/site";

export const metadata: Metadata = { title: "Precios", description: "Planes de Plannio para agencias: Inicial, Agencia y Pro. Precios en soles.", alternates: { canonical: "/precios" } };

// WEB-11 · Página de precios y comparación de planes (prototipo v16, #precios).
export default async function Precios() {
  const site = await getSite();
  return (
    <SitePage site={site}>
      <section className="pub-sec" style={{ paddingTop: 56 }}>
        <div className="sec-h"><span className="hero-k">Precios</span><h1 className="pub-h1">Elige el plan de tu agencia</h1><p>Todos los planes incluyen portal del cliente, aprobaciones y soporte en español.</p></div>
        {site ? <><Plans plans={site.plans} heading={false} /><Compare plans={site.plans} /></> : <p className="notice bad" role="alert">No pudimos cargar los planes. Vuelve a intentarlo en unos minutos.</p>}
      </section>
      <Faq faq={site?.content.faq ?? []} />
    </SitePage>
  );
}
