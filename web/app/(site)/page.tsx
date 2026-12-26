import type { Metadata } from "next";
import { SitePage } from "@/components/site/chrome";
import { DemoSection } from "@/components/site/demo-form";
import { CtaBand, Features, Hero, How, Peru, PortalSpot, Trust } from "@/components/site/gen/inicio";
import { Modules } from "@/components/site/gen/modules";
import { Faq, Plans, Products, Testimonials, Videos } from "@/components/site/sections";
import { getSite } from "@/lib/site";

export async function generateMetadata(): Promise<Metadata> {
  const site = await getSite();
  return {
    title: { absolute: "Plannio · Gestor de redes sociales para agencias en Perú" },
    description: site?.seo?.default_description,
    alternates: { canonical: "/" },
    openGraph: { title: "Plannio", description: site?.seo?.default_description, type: "website", locale: "es_PE" },
  };
}

// WEB-02 · Página de inicio de venta (prototipo v16, pantalla #inicio). El sitio abre aquí, no en el login.
export default async function Home() {
  const site = await getSite();
  const c = site?.content ?? {};
  // CMS-06 · Datos estructurados: organización, producto con sus planes y preguntas frecuentes. Solo datos reales de la base.
  const ld: object[] = [];
  if (site?.company) ld.push({ "@context": "https://schema.org", "@type": "Organization", name: site.company.trade_name, legalName: site.company.legal_name, taxID: site.company.ruc, email: site.company.email_sales });
  if (site?.plans.length) ld.push({ "@context": "https://schema.org", "@type": "SoftwareApplication", name: "Plannio", applicationCategory: "BusinessApplication", operatingSystem: "Web", offers: site.plans.map((p) => ({ "@type": "Offer", name: p.name, price: Number(p.price_monthly), priceCurrency: "PEN" })) });
  if (c.faq?.length) ld.push({ "@context": "https://schema.org", "@type": "FAQPage", mainEntity: c.faq.map((q) => ({ "@type": "Question", name: q.pregunta, acceptedAnswer: { "@type": "Answer", text: q.respuesta } })) });
  return (
    <SitePage site={site}>
      {ld.length > 0 && <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(ld).replace(/</g, "\\u003c") }} />}
      <Hero />
      <Trust />
      <Videos items={c.videos ?? []} />
      <Features />
      <Modules />
      <How />
      <PortalSpot />
      <Plans plans={site?.plans ?? []} />
      <Peru />
      <Testimonials items={c.testimonials ?? []} />
      <DemoSection />
      <Products items={c.products ?? []} />
      <Faq faq={c.faq ?? []} />
      <CtaBand />
    </SitePage>
  );
}
