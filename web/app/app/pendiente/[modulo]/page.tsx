import { notFound } from "next/navigation";
import { PageHead } from "@/components/shell";
import { BlockedFlag } from "@/components/ui";

// Módulos del alcance que aún no están implementados. Se muestran con su estado real (no como si funcionaran).
const MODS: Record<string, { title: string; stories: string; why: string; blocked?: string }> = {
  bandeja: { title: "Bandeja de mensajes", stories: "INB-01 a INB-04", why: "Comentarios, mensajes y reseñas de todas las marcas en una sola bandeja.", blocked: "Requiere permisos adicionales de Meta y Google que la empresa aún debe tramitar." },
  reportes: { title: "Reportes", stories: "REP-01, REP-02 y REP-04 a REP-15", why: "Programación y envío de reportes, diseñador con 13 bloques, destinatarios, vista previa y PDF con Gotenberg." },
  "meta-ads": { title: "Meta Ads", stories: "ADS-01 a ADS-03", why: "Campañas en solo lectura (etapa 1) y operación de anuncios (etapa 2).", blocked: "Requiere la revisión de la aplicación en Meta y credenciales corporativas." },
  "google-ads": { title: "Google Ads", stories: "ADS-01 a ADS-03", why: "Campañas, palabras clave y negativas sugeridas.", blocked: "Requiere el token de desarrollador de Google Ads aprobado." },
  campanas: { title: "Campañas", stories: "CRE-06", why: "Resultados agrupados de varias redes por campaña." },
  competidores: { title: "Competidores", stories: "CRE-01 y CRE-02", why: "Comparar cuentas de la competencia y ver sus mejores publicaciones.", blocked: "La empresa debe definir las fuentes de datos por red y los límites por plan." },
  hashtags: { title: "Hashtags", stories: "CRE-05", why: "Seguimiento de hashtags por marca.", blocked: "La empresa debe definir los límites por plan y las fuentes de datos." },
  smartlinks: { title: "SmartLinks", stories: "CRE-03 y CRE-04", why: "Página de enlaces para la biografía de cada marca y sus estadísticas." },
};

export default async function Pendiente({ params }: { params: Promise<{ modulo: string }> }) {
  const { modulo } = await params;
  const m = MODS[modulo];
  if (!m) notFound();
  return (
    <>
      <PageHead title={m.title} text={m.why} />
      <section className="panel">
        <p><BlockedFlag>{m.blocked ? "Bloqueado por trámite o decisión" : "Pendiente de desarrollo"}</BlockedFlag></p>
        <p>Este módulo forma parte del alcance de Plannio (historias {m.stories}) y todavía no está implementado en esta versión. Su estado se sigue en <span className="k-mono">docs/matriz-trazabilidad.csv</span>.</p>
        {m.blocked && <p className="muted">{m.blocked}</p>}
      </section>
    </>
  );
}
