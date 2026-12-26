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
            <p className="notice">{d.demo && <DemoFlag>DEMO · IA de prueba</DemoFlag>}<span>Usados este mes: <b className="num">{d.quota.used} de {d.quota.limit}</b>.{d.demo ? " Los textos son de ejemplo: no los generó un modelo real ni reflejan los datos de la marca." : ""}</span></p>
            {d.data.map((a) => (
              <section className="panel" key={a.id}>
                <div className="panel-h"><h2 className="grow">{date(a.period_start)} – {date(a.period_end)}</h2><span className="pill ink">IA</span></div>
                <p>{a.summary}</p>
                <div className="grid cols-2">
                  <div><b>Lo que funcionó</b><ul>{(a.worked ?? []).map((w, i) => <li key={i}>{w}</li>)}</ul></div>
                  <div><b>Lo que no funcionó</b><ul>{(a.not_worked ?? []).map((w, i) => <li key={i}>{w}</li>)}</ul></div>
                </div>
                {a.recommendations.length > 0 && <><b>Recomendaciones</b><ul>{a.recommendations.map((r) => <li key={r.id}><b>{r.title}.</b> {r.detail}{r.stage_required === 2 ? " (requiere la operación de anuncios, etapa 2)" : ""}</li>)}</ul></>}
              </section>
            ))}
          </div>
        )}
      </Load>
    </>
  );
}
