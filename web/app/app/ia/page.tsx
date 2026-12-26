"use client";

import { BrandSelect, useBrand } from "@/components/brand-select";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { DemoFlag, Empty, Icon, Load, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";
import { date } from "@/lib/format";

type A = { id: string; period_start: string; period_end: string; status: string; summary: string | null; worked: string[] | null; not_worked: string[] | null; created_at: string; recommendations: { id: string; title: string; detail: string; stage_required: number }[] };

// REP-03 · Análisis con IA de los resultados de una marca (cuota de 4 por marca y mes).
export default function Ia() {
  const { can } = useSession();
  const { brands, id: brand, choose } = useBrand();
  const q = useApi<{ data: A[]; quota: { used: number; limit: number }; demo: boolean }>(brand ? `/brands/${brand}/analyses` : null);
  const { run, busy } = useAction();
  return (
    <>
      <PageHead title="Análisis con IA" text="Qué funcionó, qué no y qué conviene hacer en cada marca.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} />}
        {can("ai.analyze") && q.data && <button className="btn primary" disabled={busy || q.data.quota.used >= q.data.quota.limit} onClick={() => run(() => api(`/brands/${brand}/analyses`, { body: { days: 30 } }).then(q.reload), "Análisis generado")}><Icon name="spark" />Generar análisis</button>}
      </PageHead>
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no hay análisis" text={`Esta marca tiene ${d.quota.limit - d.quota.used} de ${d.quota.limit} análisis disponibles este mes.`} /> : null)}>
        {(d) => (
          <div className="stack">
            <div className="quota"><div className="grow"><b>{d.quota.used} de {d.quota.limit} análisis usados este mes</b><div className="meter" role="img" aria-label={`${d.quota.used} de ${d.quota.limit}`}>{Array.from({ length: d.quota.limit }, (_, i) => <i key={i} className={i < d.quota.used ? "on" : ""} />)}</div></div>{d.demo && <p><DemoFlag>DEMO</DemoFlag><span>Los textos son de ejemplo: no los generó un modelo real ni reflejan los datos de la marca.</span></p>}</div>
            {d.data.map((a) => (
              <section className="panel ai" key={a.id}>
                <div className="panel-h"><h2 className="grow">{date(a.period_start)} al {date(a.period_end)}</h2><span className="pill ink"><Icon name="spark" size={13} />{d.demo ? "IA de prueba" : "Generado con IA"}</span></div>
                <p className="ai-sum">{a.summary}</p>
                <div className="grid cols-2">
                  <div className="ai-box good"><h3><Icon name="check" size={17} />Lo que funcionó</h3><ul>{(a.worked ?? []).map((w, i) => <li key={i}>{w}</li>)}</ul></div>
                  <div className="ai-box bad"><h3><Icon name="alert" size={17} />Lo que no funcionó</h3><ul>{(a.not_worked ?? []).map((w, i) => <li key={i}>{w}</li>)}</ul></div>
                </div>
                {a.recommendations.length > 0 && <div className="ai-rec"><h3>Qué conviene hacer</h3><ol>{a.recommendations.map((r) => <li key={r.id}><div><b>{r.title}</b><p>{r.detail}{r.stage_required === 2 ? " Requiere la operación de anuncios (etapa 2)." : ""}</p></div></li>)}</ol></div>}
              </section>
            ))}
          </div>
        )}
      </Load>
    </>
  );
}
