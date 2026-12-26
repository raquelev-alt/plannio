"use client";

import { PageHead } from "@/components/shell";
import { BlockedFlag, Load, Pill, useApi } from "@/components/ui";
import { date, num, soles } from "@/lib/format";

type Billing = {
  subscription: null | { plan_name: string; status: string; price_monthly: string; included_brands: number; extra_brands: number; max_users: number | null; period_end: string; trial_ends_at: string | null; ai_analyses_per_brand: number };
  usage: { brands: number; users: number; ai_analyses: number };
  plans: { code: string; name: string; price_monthly: string; included_brands: number; max_users: number | null }[];
  invoices: { id: string; doc_type: string; series: string; number: number; total: string; status: string; issued_at: string }[];
  payments: { note: string };
};

// FAC-01 · Plan actual y uso del mes. FAC-03..06 dependen de decisiones abiertas (pasarela y OSE/PSE).
export default function Facturacion() {
  const q = useApi<Billing>("/billing");
  return (
    <>
      <PageHead title="Plan y facturación" text="Tu plan, lo que llevas usado este mes y tus comprobantes." />
      <Load q={q}>
        {(d) => {
          const s = d.subscription;
          const limit = s ? s.included_brands + s.extra_brands : 0;
          return (
            <div className="grid cols-3">
              <section className="panel span-2 plan-now"><div className="panel-h"><h2 className="grow">{s ? `Plan ${s.plan_name}` : "Sin plan activo"}</h2>{s && <Pill status={s.status} />}</div>
                {s && <><p><b className="num" style={{ fontSize: 28 }}>{soles(s.price_monthly, 0)}</b> <span className="muted">al mes, sin IGV</span></p><p className="muted">{s.status === "trialing" ? `Periodo de prueba hasta el ${date(s.trial_ends_at)}` : `Periodo vigente hasta el ${date(s.period_end)}`}</p></>}
                <div className="kpis">
                  <div className="kpi"><div className="k-label">Marcas</div><div className="k-val">{d.usage.brands} <small className="muted">de {limit}</small></div></div>
                  <div className="kpi"><div className="k-label">Usuarios del equipo</div><div className="k-val">{d.usage.users} <small className="muted">de {s?.max_users ?? "∞"}</small></div></div>
                  <div className="kpi"><div className="k-label">Análisis con IA este mes</div><div className="k-val">{num(d.usage.ai_analyses)}</div></div>
                </div>
              </section>
              <section className="panel"><div className="panel-h"><h2 className="grow">Cambiar de plan</h2></div>
                <p className="notice warn"><BlockedFlag>Bloqueado</BlockedFlag><span>{d.payments.note}</span></p>
                <ul style={{ paddingLeft: 18 }}>{d.plans.map((p) => <li key={p.code}><b>{p.name}</b>: {soles(p.price_monthly, 0)} · {p.included_brands} marcas · {p.max_users ?? "ilimitados"} usuarios</li>)}</ul>
              </section>
              <section className="panel span-2"><div className="panel-h"><h2 className="grow">Comprobantes</h2></div>
                {d.invoices.length === 0 ? <p className="muted">Aún no hay comprobantes emitidos.</p> : <div className="table-wrap" tabIndex={0} role="region" aria-label="Comprobantes"><table><thead><tr><th>Comprobante</th><th>Fecha</th><th className="r">Total</th><th>Estado</th></tr></thead><tbody>{d.invoices.map((i) => <tr key={i.id}><td className="num">{i.series}-{String(i.number).padStart(6, "0")}</td><td className="num">{date(i.issued_at)}</td><td className="r num">{soles(i.total)}</td><td><Pill status={i.status} /></td></tr>)}</tbody></table></div>}
              </section>
            </div>
          );
        }}
      </Load>
    </>
  );
}
