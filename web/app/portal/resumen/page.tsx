"use client";

import Link from "next/link";
import { useState } from "react";
import { Trend, pair } from "@/components/charts";
import { BrandMark, Kpi, Panel, Period } from "@/components/kit";
import type { Summary } from "@/components/metrics";
import { NextPosts } from "@/components/next-posts";
import { useSession } from "@/components/session";
import { DemoFlag, Empty, Icon, Load, useApi } from "@/components/ui";

const METRICS = [["reach", "Personas alcanzadas", "eye"], ["interactions", "Interacciones", "chat"], ["clicks", "Clics", "link"]] as const;

// POR-01 · Resumen del cliente (prototipo v16, #portal): qué espera su respuesta, cómo van sus redes y qué sale después.
export default function PortalResumen() {
  const { me, can } = useSession();
  const [days, setDays] = useState(30);
  const [metric, setMetric] = useState<(typeof METRICS)[number][0]>("reach");
  const q = useApi<Summary>("/summary?days=" + days);
  return (
    <Load q={q} empty={(d) => (d.brands.length === 0 ? <Empty title="Aún no tienes marcas asignadas" text="Tu agencia te dará acceso a tus marcas." /> : null)}>
      {(d) => {
        const name = METRICS.find((m) => m[0] === metric)![1], n = d.todo.pending_approval;
        return (
          <>
            <div className="page-head brand-head">
              <BrandMark name={d.brands[0]!.name} color={d.brands[0]!.color} size={60} />
              <div className="grow"><h1>Hola, {me.user.name.split(" ")[0]}</h1><p>Así van las redes de {d.brands.map((b) => b.name).join(", ")}, preparado por {me.current!.name}.</p></div>
              <div className="toggles"><Period value={days} onChange={setDays} /></div>
            </div>
            {can("content.approve") && (
              <Link className={"call" + (n ? "" : " ok")} href="/portal/aprobar"><span><Icon name={n ? "clock" : "check"} size={24} /></span><div><b>{n === 0 ? "No tienes nada pendiente" : n === 1 ? "1 publicación espera tu aprobación" : `${n} publicaciones esperan tu aprobación`}</b><small>{n ? "Revísalas para que salgan en su fecha." : "Te avisaremos cuando haya algo por revisar."}</small></div>{n > 0 && <em className="btn primary">Revisar ahora</em>}</Link>
            )}
            {d.demo_data && <p className="notice"><DemoFlag>Cuentas de ejemplo</DemoFlag><span>Estas cifras incluyen cuentas de ejemplo. Se reemplazan por datos reales al conectar las redes de la marca.</span></p>}
            <div className="kpis">{METRICS.map(([k, t, ic]) => <Kpi key={k} label={t} icon={ic} value={d.totals[k]} change={d.totals[k + "_change"] ?? null} days={d.days} spark={pair(d.series, k, d.days).map((p) => p.now)} pressed={metric === k} onPick={() => setMetric(k)} />)}</div>
            <div className="grid cols-3">
              <Panel span title={`${name} por día`} action={<Link href="/portal/reportes">Ver reporte completo</Link>}><Trend rows={d.series} code={metric} days={d.days} label={name} height={300} /></Panel>
              <Panel title="Próximas publicaciones"><NextPosts limit={4} href={(id) => "/portal/aprobar?abrir=" + id} /></Panel>
            </div>
          </>
        );
      }}
    </Load>
  );
}
