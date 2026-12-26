"use client";

import { useEffect, useState } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Field, Load, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";
import { dateTime } from "@/lib/format";

type Content = { key: string; value: unknown; version: number; published_at: string };
type Company = { legal_name: string; ruc: string; trade_name: string; address: string | null; phone: string | null; email_sales: string; email_support: string; email_privacy: string };
type Faq = { pregunta: string; respuesta: string };

// PLA-04 y CMS-01 · Contenido administrable del sitio: se publica por versiones (cada publicación queda en el historial).
export default function Sitio() {
  const { staffCan } = useSession();
  const q = useApi<{ content: Content[]; company: Company | null }>("/console/site");
  const { run, busy } = useAction();
  const edit = staffCan("site.edit");
  const [promo, setPromo] = useState("");
  const [faq, setFaq] = useState<Faq[]>([]);
  const [wa, setWa] = useState({ numero: "", mensaje: "", activo: false });
  const [co, setCo] = useState<Company | null>(null);
  useEffect(() => {
    if (!q.data) return;
    const get = (k: string) => q.data!.content.find((c) => c.key === k)?.value;
    setPromo(typeof get("promo") === "string" ? (get("promo") as string) : "");
    setFaq(Array.isArray(get("faq")) ? (get("faq") as Faq[]) : []);
    const w = get("whatsapp") as typeof wa | undefined;
    if (w) setWa({ numero: w.numero ?? "", mensaje: w.mensaje ?? "", activo: !!w.activo });
    setCo(q.data.company);
  }, [q.data]);
  const publish = (key: string, value: unknown, ok: string) => run(() => api("/console/site/content/" + key, { method: "PUT", body: { value } }).then(q.reload), ok);
  const ver = (k: string) => { const c = q.data?.content.find((x) => x.key === k); return c ? `Versión ${c.version} · publicada el ${dateTime(c.published_at)}` : "Sin publicar"; };
  return (
    <>
      <PageHead title="Página de inicio" text="Textos y datos del sitio público. El diseño sigue el prototipo v16; aquí cambias el contenido." />
      <Load q={q}>
        {() => (
          <div className="grid cols-2">
            <section className="panel cfg-form"><div className="panel-h"><h2 className="grow">Franja de novedad</h2></div>
              <Field label="Texto de la franja superior" id="st-p" hint={ver("promo") + ". Déjalo vacío para ocultarla. No anuncies descuentos sin un cupón activo."}><input className="input" id="st-p" value={promo} onChange={(e) => setPromo(e.target.value)} disabled={!edit} maxLength={160} /></Field>
              {edit && <button className="btn primary" disabled={busy} onClick={() => publish("promo", promo.trim(), "Franja publicada")}>Publicar</button>}
            </section>
            <section className="panel cfg-form"><div className="panel-h"><h2 className="grow">WhatsApp</h2></div>
              <Field label="Número con código de país, solo dígitos" id="st-w" hint={ver("whatsapp") + ". El botón aparece solo con un número real y activo."}><input className="input" id="st-w" inputMode="numeric" value={wa.numero} onChange={(e) => setWa({ ...wa, numero: e.target.value.replace(/\D/g, "") })} disabled={!edit} /></Field>
              <Field label="Mensaje inicial" id="st-wm"><input className="input" id="st-wm" value={wa.mensaje} onChange={(e) => setWa({ ...wa, mensaje: e.target.value })} disabled={!edit} /></Field>
              <label className="check"><input type="checkbox" checked={wa.activo} onChange={(e) => setWa({ ...wa, activo: e.target.checked })} disabled={!edit} /> Mostrar el botón en el sitio</label>
              {edit && <button className="btn primary" disabled={busy} onClick={() => publish("whatsapp", wa, "WhatsApp publicado")}>Publicar</button>}
            </section>
            <section className="panel cfg-form span-2"><div className="panel-h"><h2 className="grow">Preguntas frecuentes</h2>{edit && <button className="btn small" onClick={() => setFaq([...faq, { pregunta: "", respuesta: "" }])}>Agregar</button>}</div>
              <p className="fhint">{ver("faq")}. El chatbot responde solo con estas preguntas y con los planes publicados.</p>
              {faq.map((x, i) => (
                <div className="grid cols-2" key={i} style={{ gap: 12, marginBottom: 8 }}>
                  <div className="field"><label htmlFor={"fq-" + i}>Pregunta {i + 1}</label><input className="input" id={"fq-" + i} value={x.pregunta} disabled={!edit} onChange={(e) => setFaq(faq.map((y, k) => (k === i ? { ...y, pregunta: e.target.value } : y)))} /></div>
                  <div className="field"><label htmlFor={"fa-" + i}>Respuesta {i + 1}</label><textarea className="input" id={"fa-" + i} rows={2} value={x.respuesta} disabled={!edit} onChange={(e) => setFaq(faq.map((y, k) => (k === i ? { ...y, respuesta: e.target.value } : y)))} />{edit && <button className="btn small ghost" onClick={() => setFaq(faq.filter((_, k) => k !== i))}>Quitar<span className="sr-only"> pregunta {i + 1}</span></button>}</div>
                </div>
              ))}
              {edit && <button className="btn primary" disabled={busy} onClick={() => publish("faq", faq.filter((x) => x.pregunta.trim() && x.respuesta.trim()), "Preguntas frecuentes publicadas")}>Publicar preguntas</button>}
            </section>
            {co && (
              <section className="panel cfg-form span-2"><div className="panel-h"><h2 className="grow">Datos de la empresa</h2></div>
                <div className="grid cols-2" style={{ gap: 12 }}>
                  {([["legal_name", "Razón social"], ["ruc", "RUC"], ["trade_name", "Nombre comercial"], ["address", "Domicilio fiscal"], ["phone", "Teléfono"], ["email_sales", "Correo de ventas"], ["email_support", "Correo de soporte"], ["email_privacy", "Correo de privacidad"]] as [keyof Company, string][]).map(([k, label]) => (
                    <div className="field" key={k}><label htmlFor={"co-" + k}>{label}</label><input className="input" id={"co-" + k} value={co[k] ?? ""} disabled={!edit} onChange={(e) => setCo({ ...co, [k]: e.target.value })} /></div>
                  ))}
                </div>
                {edit && <button className="btn primary" disabled={busy} onClick={() => run(() => api("/console/site/company", { method: "PUT", body: { ...co, address: co.address || null, phone: co.phone || null } }).then(q.reload), "Datos de la empresa guardados")}>Guardar</button>}
              </section>
            )}
          </div>
        )}
      </Load>
    </>
  );
}
