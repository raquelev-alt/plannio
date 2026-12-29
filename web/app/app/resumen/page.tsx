"use client";

import Link from "next/link";
import { useState } from "react";
import { Trend, pair } from "@/components/charts";
import { BrandMark, Kpi, Panel, Period } from "@/components/kit";
import { NextPosts } from "@/components/next-posts";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { DemoFlag, Empty, Icon, Load, Plat, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";
import { compact } from "@/lib/format";
import { Delta, type Summary } from "@/components/metrics";

const METRICS = [["reach", "Alcance", "eye"], ["interactions", "Interacciones", "chat"], ["clicks", "Clics", "link"]] as const;
const ADS = ["meta_ads", "google_ads", "ga4", "search_console"];
const TONE: Record<string, string> = { positive: "#16A34A", critical: "#EF4444" };

// MET-02 · Resumen de la agencia: qué atender hoy, cómo va el periodo y qué sale después (prototipo v16, #resumen).
export default function Resumen() {
  const { me, can } = useSession();
  const [days, setDays] = useState(30);
  const [metric, setMetric] = useState<(typeof METRICS)[number][0]>("reach");
  const q = useApi<Summary>("/summary?days=" + days);
  const { run } = useAction();
  const hoy = new Intl.DateTimeFormat("es-PE", { weekday: "long", day: "numeric", month: "long", timeZone: "America/Lima" }).format(new Date());
  return (
    <>
      <PageHead title={`Hola, ${me.user.name.split(" ")[0]}`} text={`Hoy es ${hoy}. Esto es lo que necesita tu atención en ${me.current!.name}.`}>
        <Period value={days} onChange={setDays} />
      </PageHead>
      <Load q={q} empty={(d) => (d.brands.length === 0 ? <Empty title="Aún no tienes marcas" text="Crea tu primera marca para empezar a publicar y medir." action={can("brands.manage") ? <Link className="btn primary" href="/app/marcas">Crear una marca</Link> : undefined} /> : null)}>
        {(d) => {
          const todo = ([["pending_approval", "por aprobar del cliente", "check", "t-warn", "/app/calendario?vista=lista&estado=pending_approval"], ["failed", "publicaciones fallidas", "refresh", "t-bad", can("content.schedule") ? "/app/cola" : "/app/calendario?vista=lista"], ["expiring", "accesos por renovar", "shield", "t-warn", can("connections.request") ? "/app/accesos" : "/app/conexiones"], ["drafts", "borradores por terminar", "edit", "t-ink", "/app/calendario?vista=lista&estado=draft"]] as const).filter(([k]) => d.todo[k] !== null);
          const name = METRICS.find((m) => m[0] === metric)![1];
          return (
            <>
              {d.demo_data && <p className="notice" style={{ marginBottom: 20 }}><DemoFlag>Cuentas de ejemplo</DemoFlag><span>Estas cifras incluyen cuentas de ejemplo. Se reemplazan por datos reales al conectar las redes de cada marca.</span></p>}
              <nav className="todo" aria-label="Pendientes de hoy">{todo.map(([k, t, ic, tone, href]) => { const n = d.todo[k]!; return <Link key={k} href={href} className={tone + (n === 0 ? " zero" : "")}><span className="ti-ic"><Icon name={n === 0 ? "check" : ic} size={19} /></span><b>{n}</b><small>{t}</small><Icon name="right" size={16} /></Link>; })}</nav>
              <div className="kpis">{METRICS.map(([k, t, ic]) => <Kpi key={k} label={t} icon={ic} value={d.totals[k]} change={d.totals[k + "_change"] ?? null} days={d.days} spark={pair(d.series, k, d.days).map((p) => p.now)} pressed={metric === k} onPick={() => setMetric(k)} />)}</div>
              <div className="grid cols-3">
                <Panel span title={`${name} por día`}><Trend rows={d.series} code={metric} days={d.days} label={name} height={300} /></Panel>
                <Panel title="Próximas publicaciones" action={<Link href="/app/calendario">Ver calendario</Link>}><NextPosts href={(id) => "/app/calendario?abrir=" + id} limit={4} /></Panel>
              </div>
              <div className="grid cols-3">
                <Panel span title="Marcas" action={<Link href="/app/marcas">Ver todas</Link>}>
                  <div className="table-wrap" tabIndex={0} role="region" aria-label="Marcas">
                    <table>
                      <thead><tr><th>Marca</th><th>Redes</th><th className="r">Alcance</th><th className="r">Interacciones</th></tr></thead>
                      <tbody>{d.brands.map((b) => (
                        <tr key={b.id}>
                          <td><Link className="brand-cell" href={"/app/marcas/" + b.id}><BrandMark name={b.name} color={b.color} /><div><b>{b.name}</b><br /><small className="faint">{b.sector}</small></div></Link></td>
                          <td><span className="plat-row">{b.platforms.filter((p) => !ADS.includes(p)).map((p) => <Plat key={p} code={p} />)}</span></td>
                          <td className="r"><span className="num-d"><Delta v={b.metrics.reach_change} /><b className="num">{compact(b.metrics.reach)}</b></span></td>
                          <td className="r num">{compact(b.metrics.interactions)}</td>
                        </tr>
                      ))}</tbody>
                    </table>
                  </div>
                </Panel>
                <Panel title="Alertas">
                  {d.alerts.length === 0 ? <p className="muted">Sin alertas abiertas.</p> : d.alerts.map((a) => (
                    <div className="alert" key={a.id}><span className="bar" style={{ background: TONE[a.severity] ?? "#F59E0B" }} /><div><p><b>{a.brand_name}:</b> {a.title}</p>{a.detail && <small>{a.detail}</small>}{can("alerts.manage") && <button className="linkish" onClick={() => void run(() => api(`/alerts/${a.id}/dismiss`, { method: "PUT" }).then(q.reload), "Alerta cerrada")}>Cerrar<span className="sr-only"> la alerta {a.title}</span></button>}</div></div>
                  ))}
                </Panel>
              </div>
            </>
          );
        }}
      </Load>
    </>
  );
}
