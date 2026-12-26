"use client";

import { PageHead } from "@/components/shell";
import { Blocked } from "@/components/console-tables";
import { Load, useApi } from "@/components/ui";
import { num } from "@/lib/format";

const EV: Record<string, string> = { pricing_view: "Vieron precios", form_started: "Enviaron un formulario", demo_booked: "Agendaron demostración", purchase_started: "Iniciaron compra", purchase_paid: "Pagaron", subscribed: "Se suscribieron", chat_started: "Usaron el chat", exit_popup_converted: "Aceptaron la ventana de salida", client_won: "Cliente cerrado (CRM)" };

// CMS-10 · Métricas básicas del sitio con contador propio (sin cookies ni datos personales).
export default function Metricas() {
  const q = useApi<{ pageviews: { day: string; views: number; uniques: number }[]; top_pages: { path: string; views: number }[]; events: { kind: string; total: number }[]; ga4: { note: string } }>("/console/site-metrics");
  return (
    <>
      <PageHead title="Métricas del sitio" text="Visitas y acciones de los últimos 30 días, medidas con el contador propio de Plannio." />
      <Load q={q}>
        {(d) => (
          <div className="stack">
            <Blocked>{d.ga4.note}</Blocked>
            <div className="kpis">
              <div className="kpi"><div className="k-label">Visitas</div><div className="k-val">{num(d.pageviews.reduce((n, p) => n + p.views, 0))}</div></div>
              <div className="kpi"><div className="k-label">Visitas únicas</div><div className="k-val">{num(d.pageviews.reduce((n, p) => n + p.uniques, 0))}</div></div>
              <div className="kpi"><div className="k-label">Demostraciones agendadas</div><div className="k-val">{num(d.events.find((e) => e.kind === "demo_booked")?.total ?? 0)}</div></div>
            </div>
            <div className="grid cols-2">
              <section className="panel"><div className="panel-h"><h2 className="grow">Páginas más vistas</h2></div>{d.top_pages.length === 0 ? <p className="muted">Aún no hay visitas registradas.</p> : <table><thead><tr><th>Página</th><th className="r">Visitas</th></tr></thead><tbody>{d.top_pages.map((p) => <tr key={p.path}><td className="num">{p.path}</td><td className="r num">{num(p.views)}</td></tr>)}</tbody></table>}</section>
              <section className="panel"><div className="panel-h"><h2 className="grow">Acciones</h2></div>{d.events.length === 0 ? <p className="muted">Aún no hay acciones registradas.</p> : <table><thead><tr><th>Acción</th><th className="r">Total</th></tr></thead><tbody>{d.events.map((e) => <tr key={e.kind}><td>{EV[e.kind] ?? e.kind}</td><td className="r num">{num(e.total)}</td></tr>)}</tbody></table>}</section>
            </div>
          </div>
        )}
      </Load>
    </>
  );
}
