"use client";

import Link from "next/link";
import { use, useState } from "react";
import { Bars, Trend, pair, type SeriesRow } from "@/components/charts";
import { BrandMark, Kpi, Panel, Period } from "@/components/kit";
import { NextPosts } from "@/components/next-posts";
import { useSession } from "@/components/session";
import { DemoFlag, Icon, Load, Plat, useApi } from "@/components/ui";
import { PLATFORM, num } from "@/lib/format";

type Panels = { days: number; demo_data: boolean; brand: { id: string; name: string; sector: string | null; color: string | null }; totals: Record<string, number | null>; series: SeriesRow[]; by_platform: { platform_code: string; common_code: string; value: number }[] };
const METRICS = [["reach", "Alcance", "eye"], ["interactions", "Interacciones", "chat"], ["clicks", "Clics", "link"]] as const;

// MET-03 · Panel de la marca (prototipo v16, #marca).
export default function Marca({ params }: { params: Promise<{ id: string }> }) {
  const { id } = use(params);
  const { can } = useSession();
  const [days, setDays] = useState(30);
  const [metric, setMetric] = useState<(typeof METRICS)[number][0]>("reach");
  const q = useApi<Panels>(`/brands/${id}/metrics?days=${days}`);
  return (
    <Load q={q}>
      {(d) => {
        const name = METRICS.find((m) => m[0] === metric)![1];
        const own = (code: string) => d.by_platform.filter((p) => p.common_code === code).map((p) => ({ key: p.platform_code, name: <><Plat code={p.platform_code} />{PLATFORM[p.platform_code]?.[2] ?? p.platform_code}</>, value: p.value }));
        return (
          <>
            <Link className="back" href="/app/marcas"><Icon name="left" size={16} />Marcas</Link>
            <div className="page-head brand-head">
              <BrandMark name={d.brand.name} color={d.brand.color} size={60} />
              <div className="grow"><h1>{d.brand.name}</h1><p>{d.brand.sector ?? "Marca"}</p></div>
              <div className="toggles"><Period value={days} onChange={setDays} /><Link className="btn" href={"/app/conexiones?marca=" + id}><Icon name="plug" size={16} />Conexiones</Link>{can("content.create") && <Link className="btn" href={"/app/publicar?marca=" + id}><Icon name="edit" size={16} />Publicar</Link>}</div>
            </div>
            {d.demo_data && <p className="notice"><DemoFlag>Cuentas de ejemplo</DemoFlag><span>Estas métricas incluyen cuentas de ejemplo. Se reemplazan por datos reales al conectar las redes de la marca.</span></p>}
            <div className="kpis">{METRICS.map(([k, t, ic]) => <Kpi key={k} label={t} icon={ic} value={d.totals[k]} change={d.totals[k + "_change"] ?? null} days={d.days} spark={pair(d.series, k, d.days).map((p) => p.now)} pressed={metric === k} onPick={() => setMetric(k)} />)}</div>
            <div className="grid cols-3">
              <Panel span title={`${name} por día`}><Trend rows={d.series} code={metric} days={d.days} label={name} height={300} /></Panel>
              <Panel title="Próximas publicaciones" action={<Link href={"/app/calendario?marca=" + id}>Ver calendario</Link>}><NextPosts brand={id} limit={4} href={(x) => "/app/calendario?abrir=" + x} /></Panel>
            </div>
            <div className="grid cols-2">
              <Panel title={`${name} por red`}><Bars rows={own(metric)} /><p className="fhint">El alcance de cada red no se suma como personas únicas. <Link href="/app/glosario">Ver glosario</Link></p></Panel>
              <Panel title="Seguidores por red">{own("followers").length === 0 ? <p className="muted no-data">Aún no hay datos para este periodo.</p> : <ul className="plain">{own("followers").map((r) => <li key={r.key}><span className="ba-n">{r.name}</span><b className="num">{num(r.value)}</b></li>)}</ul>}</Panel>
            </div>
          </>
        );
      }}
    </Load>
  );
}
