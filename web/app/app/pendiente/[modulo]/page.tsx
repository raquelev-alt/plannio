import { notFound } from "next/navigation";
import { PageHead } from "@/components/shell";
import { BlockedFlag, Icon } from "@/components/ui";

// Módulos del alcance que aún no están implementados. Se muestran con su estado real (no como si funcionaran).
const MODS: Record<string, { title: string; icon: string; stories: string; why: string; blocked?: string }> = {
  "meta-ads": { icon: "megaphone", title: "Meta Ads", stories: "ADS-01 a ADS-03", why: "Campañas en solo lectura (etapa 1) y operación de anuncios (etapa 2).", blocked: "Requiere la revisión de la aplicación en Meta y credenciales corporativas." },
  "google-ads": { icon: "target", title: "Google Ads", stories: "ADS-01 a ADS-03", why: "Campañas, palabras clave y negativas sugeridas.", blocked: "Requiere el token de desarrollador de Google Ads aprobado." },
  competidores: { icon: "trophy", title: "Competidores", stories: "CRE-01 y CRE-02", why: "Comparar cuentas de la competencia y ver sus mejores publicaciones.", blocked: "La empresa debe definir las fuentes de datos por red y los límites por plan." },
  hashtags: { icon: "hash", title: "Hashtags", stories: "CRE-05", why: "Seguimiento de hashtags por marca.", blocked: "La empresa debe definir los límites por plan y las fuentes de datos." },
  smartlinks: { icon: "link", title: "SmartLinks", stories: "CRE-03 y CRE-04", why: "Página de enlaces para la biografía de cada marca y sus estadísticas." },
};

export default async function Pendiente({ params }: { params: Promise<{ modulo: string }> }) {
  const { modulo } = await params;
  const m = MODS[modulo];
  if (!m) notFound();
  return (
    <>
      <PageHead title={m.title} text={m.why} />
      <section className="soon-box">
        <span className="soon-ic"><Icon name={m.icon} size={34} /></span>
        <h2>Este módulo todavía no está disponible</h2>
        <p>{m.blocked ?? "Forma parte del alcance de Plannio y aún no se ha desarrollado en esta versión."}</p>
        <BlockedFlag>{m.blocked ? "Espera un trámite o una decisión" : "Pendiente de desarrollo"}</BlockedFlag>
      </section>
    </>
  );
}
