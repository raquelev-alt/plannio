"use client";

import { useState } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Empty, Field, Load, Modal, Pill, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";
import { date, initials } from "@/lib/format";

type Ag = { id: string; name: string; slug: string; status: string; created_at: string; plan_code: string | null; subscription_status: string | null; brands: number; users: number };

// OPE-01 y OPE-02 · Agencias con plan, uso y estado. La consola solo ve datos agregados, nunca publicaciones ni métricas.
export default function Agencias() {
  const { staffCan } = useSession();
  const q = useApi<{ data: Ag[] }>("/console/agencies");
  const { run, busy } = useAction();
  const [target, setTarget] = useState<Ag | null>(null);
  const [reason, setReason] = useState("");
  return (
    <>
      <PageHead title="Agencias" text="Todas las agencias que usan Plannio: plan, uso y estado. Esta consola usa el rol de base de datos de plataforma." />
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no hay agencias" text="Las agencias aparecerán aquí cuando se registren." /> : null)}>
        {(d) => (
          <>
            <div className="kpis">
              <div className="kpi"><div className="k-label">Agencias activas</div><div className="k-val">{d.data.filter((a) => a.status === "active").length}</div></div>
              <div className="kpi"><div className="k-label">En prueba</div><div className="k-val">{d.data.filter((a) => a.status === "trial").length}</div></div>
              <div className="kpi"><div className="k-label">Marcas gestionadas</div><div className="k-val">{d.data.reduce((n, a) => n + Number(a.brands), 0)}</div></div>
              <div className="kpi"><div className="k-label">Suspendidas</div><div className="k-val">{d.data.filter((a) => a.status === "suspended").length}</div></div>
            </div>
            <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Agencias">
              <table><thead><tr><th>Agencia</th><th>Plan</th><th className="r">Marcas</th><th className="r">Usuarios</th><th>Estado</th><th>Cliente desde</th><th /></tr></thead>
                <tbody>{d.data.map((a) => (
                  <tr key={a.id}><td><div className="brand-cell"><span className="u-av" aria-hidden="true">{initials(a.name)}</span><div><b>{a.name}</b><br /><small className="faint">{a.slug}</small></div></div></td><td style={{ textTransform: "capitalize" }}>{a.plan_code ?? "—"}</td><td className="r num">{a.brands}</td><td className="r num">{a.users}</td><td><Pill status={a.status} /></td><td className="num muted">{date(a.created_at)}</td>
                    <td className="r">{staffCan("agencies.suspend") && a.status !== "cancelled" && (a.status === "suspended"
                      ? <button className="btn small" disabled={busy} onClick={() => run(() => api(`/console/agencies/${a.id}/status`, { body: { action: "reactivate" } }).then(q.reload), "Agencia reactivada")}>Reactivar<span className="sr-only"> {a.name}</span></button>
                      : <button className="btn small ghost" onClick={() => { setTarget(a); setReason(""); }}>Suspender<span className="sr-only"> {a.name}</span></button>)}</td></tr>
                ))}</tbody></table>
            </div></section>
          </>
        )}
      </Load>
      {target && (
        <Modal title={`Suspender ${target.name}`} onClose={() => setTarget(null)}>
          <p className="notice warn">Sus usuarios no podrán ingresar hasta que la reactives. Queda registrado en la auditoría.</p>
          <Field label="Motivo" id="sp-r"><textarea className="input" id="sp-r" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} /></Field>
          <div className="actions"><button className="btn" onClick={() => setTarget(null)}>Cancelar</button><button className="btn danger" disabled={busy || reason.trim().length < 5} onClick={() => run(() => api(`/console/agencies/${target.id}/status`, { body: { action: "suspend", reason: reason.trim() } }).then(() => { setTarget(null); q.reload(); }), "Agencia suspendida")}>Suspender</button></div>
        </Modal>
      )}
    </>
  );
}
