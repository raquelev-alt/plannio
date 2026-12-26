"use client";

import { PageHead } from "@/components/shell";
import { Empty, Load, Pill, useApi } from "@/components/ui";
import { dateTime } from "@/lib/format";

type L = { id: string; code: string; kind: string; name: string | null; company: string | null; email: string; phone: string | null; brands_range: string | null; utm_source: string | null; crm_status: string; created_at: string };
const KIND: Record<string, string> = { demo: "Demostración", contact: "Contacto", chatbot: "Chatbot", exit_popup: "Ventana de salida" };

// PLA-05 · Solicitudes capturadas y el estado de su envío al CRM. Aquí no se hace seguimiento comercial.
export default function Solicitudes() {
  const q = useApi<{ data: L[]; note: string }>("/console/leads");
  return (
    <>
      <PageHead title="Solicitudes" text="Lo que capturó el sitio. El seguimiento comercial se hace en el CRM de la empresa." />
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no hay solicitudes" text="Aparecerán cuando alguien pida una demostración o escriba a ventas." /> : null)}>
        {(d) => (
          <section className="panel"><p className="fhint">{d.note}</p><div className="table-wrap" tabIndex={0} role="region" aria-label="Solicitudes">
            <table><thead><tr><th>Código</th><th>Tipo</th><th>Persona</th><th>Contacto</th><th>Marcas</th><th>Origen</th><th>Fecha</th><th>Envío al CRM</th></tr></thead>
              <tbody>{d.data.map((l) => <tr key={l.id}><td className="num">{l.code}</td><td>{KIND[l.kind] ?? l.kind}</td><td><b>{l.name ?? "—"}</b><br /><small className="faint">{l.company ?? ""}</small></td><td>{l.email}<br /><small className="faint">{l.phone ?? ""}</small></td><td className="num">{l.brands_range ?? "—"}</td><td>{l.utm_source ?? "directo"}</td><td className="num">{dateTime(l.created_at)}</td><td><Pill status={l.crm_status} label={{ pending: "En cola", sent: "Enviado", retrying: "Reintentando", failed: "Falló", disabled: "CRM apagado" }[l.crm_status]} /></td></tr>)}</tbody></table>
          </div></section>
        )}
      </Load>
    </>
  );
}
