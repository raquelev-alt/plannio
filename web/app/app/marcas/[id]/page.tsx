"use client";

import Link from "next/link";
import { use } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { DemoFlag, Icon, Load, Plat, useApi } from "@/components/ui";
import { compact, date, num } from "@/lib/format";
import { Delta } from "@/components/metrics";

type Panel = {
  days: number; demo_data: boolean; brand: { id: string; name: string; sector: string | null };
  totals: Record<string, number | null>; series: { common_code: string; metric_on: string; value: number }[];
  by_platform: { platform_code: string; common_code: string; value: number }[];
};

function Spark({ points }: { points: number[] }) {
  if (points.length < 2) return null;
  const max = Math.max(...points), min = Math.min(...points);
  const d = points.map((v, i) => `${i === 0 ? "M" : "L"}${((i / (points.length - 1)) * 600).toFixed(1)} ${(110 - ((v - min) / (max - min || 1)) * 100).toFixed(1)}`).join("");
  return <svg viewBox="0 0 600 120" preserveAspectRatio="none" style={{ width: "100%", height: 160 }} role="img" aria-label="Evolución diaria del alcance"><path d={d + "L600 120L0 120Z"} fill="rgba(59,91,253,.10)" /><path d={d} fill="none" stroke="#3B5BFD" strokeWidth="2" vectorEffect="non-scaling-stroke" /></svg>;
}

// MET-03 · Panel de la marca (prototipo v16, #marca).
export default function Marca({ params }: { params: Promise<{ id: string }> }) {
  const { id } = use(params);
  const { can } = useSession();
  const q = useApi<Panel>(`/brands/${id}/metrics?days=30`);
  return (
    <Load q={q}>
      {(d) => {
        const reach = d.series.filter((s) => s.common_code === "reach");
        const platforms = Array.from(new Set(d.by_platform.map((p) => p.platform_code)));
        const val = (p: string, c: string) => d.by_platform.find((x) => x.platform_code === p && x.common_code === c)?.value ?? null;
        return (
          <>
            <PageHead eyebrow={d.brand.sector ?? "Marca"} title={d.brand.name} text={`Resultados de los últimos ${d.days} días.`}>
              <Link className="btn" href={"/app/conexiones?marca=" + id}><Icon name="plug" />Conexiones</Link>
              {can("content.create") && <Link className="btn primary" href={"/app/publicar?marca=" + id}><Icon name="plus" />Publicar</Link>}
            </PageHead>
            {d.demo_data && <p className="notice warn"><DemoFlag /> Estas métricas vienen del conector de prueba; no son datos reales de las redes.</p>}
            <div className="kpis">
              <div className="kpi"><div className="k-label">Alcance</div><div className="k-val">{compact(d.totals.reach)}</div><Delta v={d.totals.reach_change} /></div>
              <div className="kpi"><div className="k-label">Interacciones</div><div className="k-val">{compact(d.totals.interactions)}</div><Delta v={d.totals.interactions_change} /></div>
              <div className="kpi"><div className="k-label">Clics</div><div className="k-val">{compact(d.totals.clicks)}</div><Delta v={d.totals.clicks_change} /></div>
            </div>
            <div className="grid cols-3">
              <section className="panel span-2"><div className="panel-h"><h2 className="grow">Alcance diario</h2><span className="faint">{reach.length ? `${date(reach[0]!.metric_on)} – ${date(reach[reach.length - 1]!.metric_on)}` : ""}</span></div>{reach.length ? <Spark points={reach.map((r) => r.value)} /> : <p className="muted">Aún no hay datos para este periodo.</p>}</section>
              <section className="panel">
                <div className="panel-h"><h2 className="grow">Por red</h2></div>
                <div className="table-wrap" tabIndex={0} role="region" aria-label="Indicadores por red">
                  <table><thead><tr><th>Red</th><th className="r">Seguidores</th><th className="r">Alcance</th></tr></thead>
                    <tbody>{platforms.map((p) => <tr key={p}><td><Plat code={p} /></td><td className="r num">{num(val(p, "followers"))}</td><td className="r num">{compact(val(p, "reach"))}</td></tr>)}</tbody></table>
                </div>
                <p className="fhint">El alcance de cada red no se suma como personas únicas. <Link href="/app/glosario">Ver glosario</Link></p>
              </section>
            </div>
          </>
        );
      }}
    </Load>
  );
}
