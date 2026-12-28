import type { Metadata } from "next";
import { SitePage } from "@/components/site/chrome";
import { ComplaintForm } from "@/components/site/complaint-form";
import { getSite } from "@/lib/site-server";

export const metadata: Metadata = { title: "Libro de Reclamaciones", alternates: { canonical: "/libro-de-reclamaciones" } };

// WEB-15 · Libro de Reclamaciones virtual (prototipo v16, #libro-reclamaciones).
export default async function Libro() {
  const site = await getSite();
  return (
    <SitePage site={site}>
      <div className="lr-wrap">
        <div className="lr-intro">
          <span className="lr-ic" aria-hidden="true"><svg className="ic" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V2H6.5A2.5 2.5 0 0 0 4 4.5zM4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5" /></svg></span>
          <div><h1>Libro de Reclamaciones</h1><p>Conforme a lo establecido en el Código de Protección y Defensa del Consumidor, contamos con un Libro de Reclamaciones a tu disposición. No necesitas una cuenta para usarlo.</p></div>
        </div>
        <ComplaintForm company={site?.company ? { name: site.company.legal_name, ruc: site.company.ruc, address: site.company.address } : null} />
      </div>
    </SitePage>
  );
}
