"use client";

import Link from "next/link";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { DemoFlag, Empty, Icon, Load, Plat, useApi } from "@/components/ui";
import { compact, initials } from "@/lib/format";
import { Delta, type Summary } from "@/components/metrics";

// MET-02 · Resumen de la agencia con los pendientes del día (prototipo v16, #resumen).
export default function Resumen() {
  const { me } = useSession();
  const q = useApi<Summary>("/summary?days=30");
  const hoy = new Intl.DateTimeFormat("es-PE", { weekday: "long", day: "numeric", month: "long", timeZone: "America/Lima" }).format(new Date());
  return (
    <>
      <PageHead eyebrow={`${hoy} · ${me.current!.name}`} title={`Hola, ${me.user.name.split(" ")[0]}`} text="Esto es lo que necesita tu atención hoy.">
        <Link className="btn" href="/app/marcas"><Icon name="store" />Ver marcas</Link>
      </PageHead>
      <Load q={q} empty={(d) => (d.brands.length === 0 ? <Empty title="Aún no tienes marcas" text="Crea tu primera marca para empezar a publicar y medir." action={<Link className="btn primary" href="/app/marcas">Crear una marca</Link>} /> : null)}>
        {(d) => (
          <>
            <div className="today">
              <Link className="today-i t-warn" href="/app/calendario"><span className="ti-ic"><Icon name="check" /></span><span><b className="num">{d.todo.pending_approval}</b><small>por aprobar del cliente</small></span></Link>
              {d.todo.failed !== null && <Link className="today-i t-bad" href="/app/cola"><span className="ti-ic"><Icon name="refresh" /></span><span><b className="num">{d.todo.failed}</b><small>publicaciones fallidas</small></span></Link>}
              {d.todo.expiring !== null && <Link className="today-i t-warn" href="/app/accesos"><span className="ti-ic"><Icon name="shield" /></span><span><b className="num">{d.todo.expiring}</b><small>accesos por atender</small></span></Link>}
              {d.todo.drafts !== null && <Link className="today-i t-ink" href="/app/calendario"><span className="ti-ic"><Icon name="edit" /></span><span><b className="num">{d.todo.drafts}</b><small>borradores por terminar</small></span></Link>}
            </div>
            <div className="kpis">
              <div className="kpi"><div className="k-label">Alcance (últimos {d.days} días)</div><div className="k-val">{compact(d.totals.reach)}</div><Delta v={d.totals.reach_change} /> <span className="faint">vs. periodo anterior</span></div>
              <div className="kpi"><div className="k-label">Interacciones</div><div className="k-val">{compact(d.totals.interactions)}</div><Delta v={d.totals.interactions_change} /></div>
              <div className="kpi"><div className="k-label">Clics</div><div className="k-val">{compact(d.totals.clicks)}</div><Delta v={d.totals.clicks_change} /></div>
              <div className="kpi"><div className="k-label">Alertas abiertas</div><div className="k-val">{d.alerts.length}</div>{d.demo_data && <DemoFlag>Datos de prueba</DemoFlag>}</div>
            </div>
            <div className="grid cols-3">
              <section className="panel span-2">
                <div className="panel-h"><h2 className="grow">Marcas</h2><span className="faint">Últimos {d.days} días</span></div>
                <div className="table-wrap" tabIndex={0} role="region" aria-label="Marcas">
                  <table>
                    <thead><tr><th>Marca</th><th>Redes</th><th className="r">Alcance</th><th className="r">Interacciones</th></tr></thead>
                    <tbody>
                      {d.brands.map((b) => (
                        <tr key={b.id}>
                          <td><Link className="brand-cell" href={"/app/marcas/" + b.id}><span className="avatar" aria-hidden="true">{initials(b.name)}</span><div><b>{b.name}</b><br /><small className="faint">{b.sector}</small></div></Link></td>
                          <td><span className="plat-row">{b.platforms.filter((p) => !["meta_ads", "google_ads", "ga4"].includes(p)).map((p) => <Plat key={p} code={p} />)}</span></td>
                          <td className="r num">{compact(b.metrics.reach)} <Delta v={b.metrics.reach_change} /></td>
                          <td className="r num">{compact(b.metrics.interactions)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </section>
              <section className="panel">
                <div className="panel-h"><h2 className="grow">Alertas</h2></div>
                {d.alerts.length === 0 ? <p className="muted">Sin alertas abiertas.</p> : d.alerts.map((a) => (
                  <div className="alert" key={a.id}><span className="bar" style={{ background: a.severity === "positive" ? "#16A34A" : a.severity === "critical" ? "#EF4444" : "#F59E0B" }} /><div><p><b>{a.brand_name}:</b> {a.title}</p>{a.detail && <small>{a.detail}</small>}</div></div>
                ))}
              </section>
            </div>
          </>
        )}
      </Load>
    </>
  );
}
