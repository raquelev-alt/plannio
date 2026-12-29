"use client";

import { useState } from "react";
import { Bars, Trend, pair, type SeriesRow } from "./charts";
import { BrandSelect, useBrand } from "./brand-select";
import { BrandMark, Kpi, Panel, Period } from "./kit";
import { Delta } from "./metrics";
import { useSession } from "./session";
import { PageHead } from "./shell";
import { DemoFlag, Empty, Icon, Load, NoPermission, Plat, useApi } from "./ui";
import { PLATFORM, compact, date, num } from "@/lib/format";

type Totals = Record<string, number | null>;
type Report = {
  days: number; from: string; to: string; totals: Totals; series: SeriesRow[]; published: number; demo_data: boolean; brands: { id: string; name: string; color: string | null; metrics: Totals }[]; platforms: { platform_code: string; common_code: string; value: number }[];
  top_posts: { id: string; platform_code: string; brand_name: string; permalink: string | null; published_at: string; title: string; thumb_id: string | null; reach: number | null; interactions: number | null; views: number | null }[];
};
const METRICS = [["reach", "Alcance", "eye"], ["interactions", "Interacciones", "chat"], ["clicks", "Clics", "link"]] as const;
const day = (v: string) => date(v.slice(0, 10) + "T12:00:00-05:00");

/** REP-01 y POR-02 · Resultados del periodo, para la agencia y para el cliente. Se imprime o se guarda en PDF desde el navegador. */
export function ReportView({ portal }: { portal?: boolean }) {
  const { me, can } = useSession();
  const { brands, id: brand, choose, q: bq } = useBrand(true);
  const [days, setDays] = useState(30);
  const [metric, setMetric] = useState<(typeof METRICS)[number][0]>("reach");
  const q = useApi<Report>(brand && can("reports.view") ? "/reports/overview?" + new URLSearchParams({ days: String(days), ...(brand !== "all" ? { brand_id: brand } : {}) }) : null);
  if (!can("reports.view")) return <NoPermission />;
  const who = brand === "all" ? (brands.length === 1 ? brands[0]!.name : "todas las marcas") : brands.find((b) => b.id === brand)?.name ?? "";
  return (
    <div className="report">
      <PageHead title="Reportes" text={portal ? `Cómo van tus redes, preparado por ${me.current!.name}.` : "Resultados del periodo, listos para revisar con tu cliente."}>
        <Period value={days} onChange={setDays} />
        {brands.length > 1 && <BrandSelect brands={brands} value={brand} onChange={choose} all />}
        <button className="btn primary" onClick={() => window.print()} disabled={!q.data}><Icon name="print" size={17} />Imprimir o guardar PDF</button>
      </PageHead>
      <Load q={bq} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no hay marcas" text={portal ? "Tu agencia te dará acceso a tus marcas." : "Los reportes se arman con los datos de tus marcas."} /> : null)}>{() => <Load q={q}>
        {(d) => {
          const name = METRICS.find((m) => m[0] === metric)![1];
          return (
            <>
              <div className="rp-cover"><h2>Resultados de {who}</h2><p>Del {day(d.from)} al {day(d.to)}. Preparado por {me.current!.name}.</p></div>
              {d.demo_data && <p className="notice"><DemoFlag>Cuentas de ejemplo</DemoFlag><span>Estas cifras incluyen cuentas de ejemplo. Se reemplazan por datos reales al conectar las redes de la marca.</span></p>}
              <div className="kpis">{METRICS.map(([k, t, ic]) => <Kpi key={k} label={t} icon={ic} value={d.totals[k]} change={d.totals[k + "_change"] ?? null} days={d.days} spark={pair(d.series, k, d.days).map((p) => p.now)} pressed={metric === k} onPick={() => setMetric(k)} />)}<Kpi label="Publicaciones" icon="send" value={d.published}><span className="faint">salieron en estos {d.days} días</span></Kpi></div>
              <div className="grid cols-3">
                <Panel span title={`${name} por día`}><Trend rows={d.series} code={metric} days={d.days} label={name} height={300} /></Panel>
                <Panel title={`${name} por red`}><Bars rows={d.platforms.filter((p) => p.common_code === metric).map((p) => ({ key: p.platform_code, name: <><Plat code={p.platform_code} />{PLATFORM[p.platform_code]?.[2] ?? p.platform_code}</>, value: p.value }))} /><p className="fhint">Cada red cuenta el alcance a su manera: compara la evolución, no una red contra otra.</p></Panel>
              </div>
              <section className="rp-top"><h2>Publicaciones con mejor resultado</h2>
                {d.top_posts.length === 0 ? <div className="panel"><p className="muted no-data">Aún no hay publicaciones con métricas en este periodo.</p></div> : (
                  <ol>{d.top_posts.map((p) => (
                    <li key={p.id}><span className="rp-art">{p.thumb_id
                      // eslint-disable-next-line @next/next/no-img-element -- archivo privado servido por la API con la sesión
                      ? <img src={`/api/media/${p.thumb_id}/file`} alt="" loading="lazy" /> : <span className="rp-blank"><Plat code={p.platform_code} /></span>}</span>
                      <div><small><Plat code={p.platform_code} small />{p.brand_name}, {date(p.published_at).replace(/ \d{4}$/, "")}</small><b>{p.title}</b>
                        <dl>{([["Alcance", p.reach], ["Interacciones", p.interactions], ["Vistas", p.views]] as const).filter((x) => x[1] !== null).slice(0, 2).map(([k, v]) => <div key={k}><dt>{k}</dt><dd>{compact(v)}</dd></div>)}</dl>
                        {p.permalink && !d.demo_data && <a href={p.permalink} target="_blank" rel="noreferrer">Ver en la red</a>}</div></li>
                  ))}</ol>
                )}
              </section>
              {d.brands.length > 1 && (
                <Panel title="Por marca"><div className="table-wrap" tabIndex={0} role="region" aria-label="Resultados por marca"><table><thead><tr><th>Marca</th>{METRICS.map((m) => <th className="r" key={m[0]}>{m[1]}</th>)}</tr></thead>
                  <tbody>{d.brands.map((b) => <tr key={b.id}><td><span className="brand-cell"><BrandMark name={b.name} color={b.color} size={36} /><b>{b.name}</b></span></td>{METRICS.map(([k]) => <td className="r" key={k}><span className="num-d"><Delta v={b.metrics[k + "_change"]} /><b className="num" title={num(b.metrics[k])}>{compact(b.metrics[k])}</b></span></td>)}</tr>)}</tbody></table></div></Panel>
              )}
            </>
          );
        }}
      </Load>}</Load>
    </div>
  );
}
