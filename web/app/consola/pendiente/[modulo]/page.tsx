import { notFound } from "next/navigation";
import { PageHead } from "@/components/shell";
import { BlockedFlag } from "@/components/ui";

const MODS: Record<string, { title: string; stories: string; why: string; blocked?: string }> = {
  blog: { title: "Blog", stories: "WEB-09 y CMS-07", why: "Entradas del WordPress de la empresa con filtro de contenido.", blocked: "Requiere que la empresa publique el WordPress en su subdominio." },
  seo: { title: "SEO e IA", stories: "CMS-03 a CMS-06", why: "Título y descripción por página, redirecciones y verificación de buscadores. El sitio ya genera sitemap.xml, robots.txt, llms.txt y datos estructurados.", blocked: "La política para robots de entrenamiento de IA es una decisión abierta de la empresa." },
  chatbot: { title: "Chatbot", stories: "CMS-12", why: "Ajustes del asistente del sitio. El asistente ya responde solo con las preguntas frecuentes y los planes publicados; falta esta pantalla de ajustes y el registro de conversaciones." },
  salida: { title: "Ventana de salida", stories: "CMS-11", why: "Oferta que se muestra al salir del sitio y sus resultados.", blocked: "La oferta por defecto es una guía en PDF que la empresa aún no ha cargado." },
  secuencias: { title: "Secuencias", stories: "MKT-04", why: "Editor visual de secuencias automáticas de correo, WhatsApp y SMS." },
  plantillas: { title: "Plantillas", stories: "MKT-05", why: "Plantillas de correo, WhatsApp y SMS.", blocked: "Las plantillas de WhatsApp requieren la aprobación de Meta." },
  boletines: { title: "Suscriptores y boletines", stories: "MKT-06 y MKT-07", why: "Listas, suscriptores y envío de boletines. El alta con doble confirmación desde el sitio ya funciona; falta esta pantalla y el envío." },
  mensajeria: { title: "Correo y mensajería", stories: "MSG-01 a MSG-05", why: "Proveedor de correo, WhatsApp Business y SMS de respaldo.", blocked: "Faltan el dominio de envío, el número oficial de WhatsApp y el proveedor de SMS (decisiones abiertas)." },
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
        <p>Esta pantalla forma parte del alcance (historias {m.stories}) y todavía no está implementada en esta versión. Su estado se sigue en <span className="k-mono">docs/matriz-trazabilidad.csv</span>.</p>
        {m.blocked && <p className="muted">{m.blocked}</p>}
      </section>
    </>
  );
}
