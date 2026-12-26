"use client";

import Link from "next/link";
import { useSession } from "@/components/session";
import { DemoFlag, Empty, Icon, Load, Pill, useApi } from "@/components/ui";
import { compact, dateTime, initials } from "@/lib/format";
import { Delta, type Summary } from "@/components/metrics";

type Item = { id: string; title: string; brand_name: string; status: string; scheduled_at: string | null };

// POR-01 · Resumen del cliente (prototipo v16, #portal): resultados de sus marcas y próximas publicaciones.
export default function PortalResumen() {
  const { me } = useSession();
  const q = useApi<Summary>("/summary?days=30");
  const content = useApi<{ data: Item[] }>("/content");
  return (
    <Load q={q} empty={(d) => (d.brands.length === 0 ? <Empty title="Aún no tienes marcas asignadas" text="Tu agencia te dará acceso a tus marcas." /> : null)}>
      {(d) => (
        <>
          <div className="portal-hero">
            <span className="avatar" style={{ width: 48, height: 48 }} aria-hidden="true">{initials(d.brands[0]!.name)}</span>
            <div className="grow"><h1>Hola, {me.user.name.split(" ")[0]}</h1><p className="muted" style={{ margin: "2px 0 0" }}>Resultados de {d.brands.map((b) => b.name).join(", ")} en los últimos {d.days} días, preparados por {me.current!.name}.</p></div>
            <Link className="btn" href="/portal/reportes"><Icon name="file" />Ver reportes</Link>
          </div>
          {d.demo_data && <p className="notice warn"><DemoFlag /> Estas cifras vienen del conector de prueba; no son datos reales de las redes.</p>}
          <div className="kpis">
            <div className="kpi"><div className="k-label">Personas alcanzadas</div><div className="k-val">{compact(d.totals.reach)}</div><Delta v={d.totals.reach_change} /></div>
            <div className="kpi"><div className="k-label">Interacciones</div><div className="k-val">{compact(d.totals.interactions)}</div><Delta v={d.totals.interactions_change} /></div>
            <div className="kpi"><div className="k-label">Clics</div><div className="k-val">{compact(d.totals.clicks)}</div></div>
            <div className="kpi"><div className="k-label">Por aprobar</div><div className="k-val">{d.todo.pending_approval}</div><Link href="/portal/aprobar">Revisar pendientes</Link></div>
          </div>
          <section className="panel" style={{ marginTop: 16 }}>
            <div className="panel-h"><h2 className="grow">Próximas publicaciones</h2><Link className="btn small" href="/portal/aprobar">Revisar pendientes</Link></div>
            {(content.data?.data.length ?? 0) === 0 ? <p className="muted">Tu agencia aún no tiene publicaciones programadas para tus marcas.</p> : (
              <div className="table-wrap" tabIndex={0} role="region" aria-label="Próximas publicaciones"><table><thead><tr><th>Publicación</th><th>Marca</th><th>Fecha</th><th>Estado</th></tr></thead>
                <tbody>{content.data!.data.slice(0, 8).map((it) => <tr key={it.id}><td><b>{it.title}</b></td><td>{it.brand_name}</td><td className="num">{dateTime(it.scheduled_at)}</td><td><Pill status={it.status} /></td></tr>)}</tbody></table></div>
            )}
          </section>
        </>
      )}
    </Load>
  );
}
