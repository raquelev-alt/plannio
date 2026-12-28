"use client";

import { PageHead } from "@/components/shell";
import { useState } from "react";
import { Icon, Load, Modal, Pill, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";
import { date, num, soles } from "@/lib/format";

type Billing = {
  subscription: null | { plan_name: string; status: string; price_monthly: string; included_brands: number; extra_brands: number; max_users: number | null; period_end: string; trial_ends_at: string | null; ai_analyses_per_brand: number };
  usage: { brands: number; users: number; ai_analyses: number };
  plans: { code: string; name: string; price_monthly: string; included_brands: number; extra_brand_price: string; max_users: number | null }[];
  invoices: { id: string; doc_type: string; series: string; number: number; total: string; status: string; issued_at: string }[];
  payments: { note: string };
};

// FAC-01 · Plan actual y uso del mes. FAC-03..06 dependen de decisiones abiertas (pasarela y OSE/PSE).
export default function Facturacion() {
  const q = useApi<Billing>("/billing");
  const { run, busy } = useAction();
  const [ask, setAsk] = useState<Billing["plans"][number] | null>(null);
  const [extra, setExtra] = useState(0);
  return (
    <>
      <PageHead title="Plan y facturación" text="Tu plan, lo que llevas usado este mes y tus comprobantes." />
      <Load q={q}>
        {(d) => {
          const s = d.subscription;
          const limit = s ? s.included_brands + s.extra_brands : 0;
          return (
            <>
              <section className="plan-top">
                <div><span className="pt-n">{s ? `Plan ${s.plan_name}` : "Sin plan activo"}{s && <Pill status={s.status} />}</span>{s && <><p className="pt-p"><b>{soles(s.price_monthly, 0)}</b> al mes, sin IGV</p><small>{s.status === "trialing" ? `Periodo de prueba hasta el ${date(s.trial_ends_at)}` : `Periodo vigente hasta el ${date(s.period_end)}`}</small></>}</div>
                <dl>{([["Marcas", d.usage.brands, limit || null], ["Usuarios del equipo", d.usage.users, s?.max_users ?? null], ["Análisis con IA este mes", Number(d.usage.ai_analyses), s ? s.ai_analyses_per_brand * d.usage.brands : null]] as const).map(([t, v, m]) => <div key={t}><dt>{t}</dt><dd>{num(v)}{m ? <small> de {num(m)}</small> : <small> sin límite</small>}{m ? <span className="use"><i style={{ width: Math.min(100, (v / m) * 100) + "%" }} className={v >= m ? "full" : ""} /></span> : null}</dd></div>)}</dl>
              </section>
              <section className="pl-list"><h2>Planes disponibles</h2><p className="muted" style={{ marginBottom: 14 }}>{d.payments.note}</p>
                <div>{d.plans.map((p) => <article key={p.code} className={p.name === s?.plan_name ? "cur" : ""}><h3>{p.name}{p.name === s?.plan_name && <span className="pill ink">Tu plan</span>}</h3><p><b>{soles(p.price_monthly, 0)}</b> al mes</p><ul><li><Icon name="check" size={16} />{p.included_brands} {p.included_brands === 1 ? "marca" : "marcas"}</li><li><Icon name="check" size={16} />{p.max_users ? `${p.max_users} usuarios` : "Usuarios ilimitados"}</li><li><Icon name="plus" size={16} />Marca adicional: {soles(p.extra_brand_price, 0)}</li></ul><button className="btn small" type="button" onClick={() => { setExtra(0); setAsk(p); }}>{p.name === s?.plan_name ? "Pedir marcas adicionales" : `Solicitar ${p.name}`}</button></article>)}</div>
              </section>
              <section className="panel"><div className="panel-h"><h2 className="grow">Comprobantes</h2></div>
                {d.invoices.length === 0 ? <p className="muted">Aún no hay comprobantes emitidos.</p> : <div className="table-wrap" tabIndex={0} role="region" aria-label="Comprobantes"><table><thead><tr><th>Comprobante</th><th>Fecha</th><th className="r">Total</th><th>Estado</th></tr></thead><tbody>{d.invoices.map((i) => <tr key={i.id}><td className="num">{i.series}-{String(i.number).padStart(6, "0")}</td><td className="num">{date(i.issued_at)}</td><td className="r num">{soles(i.total)}</td><td><Pill status={i.status} /></td></tr>)}</tbody></table></div>}
              </section>
            </>
          );
        }}
      </Load>
      {ask && (
        <Modal title={`Solicitar plan ${ask.name}`} onClose={() => setAsk(null)}>
          <form onSubmit={async (e) => { e.preventDefault(); if (await run(() => api("/billing/plan-request", { body: { plan: ask.code, extra_brands: extra } }), "Solicitud enviada. El equipo comercial te contactará.")) setAsk(null); }}>
            <p>{soles(ask.price_monthly, 0)} al mes, sin IGV. Incluye {ask.included_brands} marcas.</p>
            <div className="field"><label htmlFor="pl-x">Marcas adicionales ({soles(ask.extra_brand_price, 0)} cada una al mes)</label><input className="input" id="pl-x" type="number" min={0} max={100} value={extra} onChange={(e) => setExtra(Math.max(0, Math.min(100, Number(e.target.value) || 0)))} /></div>
            <p className="fhint">Total estimado: {soles(Number(ask.price_monthly) + extra * Number(ask.extra_brand_price), 0)} al mes. Enviar la solicitud no genera ningún cobro ni cambia tu plan todavía.</p>
            <div className="actions"><button className="btn" type="button" onClick={() => setAsk(null)}>Cancelar</button><button className="btn primary" disabled={busy}>Enviar solicitud</button></div>
          </form>
        </Modal>
      )}
    </>
  );
}
