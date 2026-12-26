"use client";

import { useState, type FormEvent } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { ROLE_NAMES } from "@/components/shell";
import { Field, Load, Modal, Pill, useAction, useApi } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { date } from "@/lib/format";

type S = { user_id: string; name: string; email: string; role: string; status: string; mfa_enabled: boolean; last_login_at: string | null };

// PLA-01 · Equipo y roles de la plataforma. Siempre debe quedar al menos un Superadministrador activo.
export default function Equipo() {
  const { staffCan, me } = useSession();
  const q = useApi<{ data: S[]; matrix: Record<string, string[]> }>("/console/team");
  const { run } = useAction();
  const [open, setOpen] = useState(false);
  const [f, setF] = useState({ name: "", email: "", role: "soporte" });
  const [error, setError] = useState("");
  const edit = staffCan("staff.manage");
  async function invite(e: FormEvent) {
    e.preventDefault();
    setError("");
    try { await api("/console/team", { body: f }); setOpen(false); q.reload(); }
    catch (err) { setError(err instanceof ApiError ? (err.errors ? Object.values(err.errors)[0]![0]! : err.message) : "Ocurrió un error."); }
  }
  return (
    <>
      <PageHead title="Equipo y roles" text="Cada persona del equipo de Plannio con solo lo que necesita. La verificación en dos pasos es obligatoria.">{edit && <button className="btn primary" onClick={() => setOpen(true)}>Invitar persona</button>}</PageHead>
      <Load q={q}>
        {(d) => (
          <div className="stack">
            <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Equipo de la plataforma">
              <table><thead><tr><th>Persona</th><th>Rol</th><th>Estado</th><th>Dos pasos</th><th>Último ingreso</th></tr></thead>
                <tbody>{d.data.map((s) => (
                  <tr key={s.user_id}><td><b>{s.name}</b><br /><small className="faint">{s.email}</small></td>
                    <td>{edit && s.user_id !== me.user.id ? (
                      <select className="select" aria-label={`Rol de ${s.name}`} value={s.role} onChange={(e) => run(() => api("/console/team/" + s.user_id, { method: "PUT", body: { role: e.target.value, status: s.status } }).then(q.reload), `Rol de ${s.name} actualizado`).then(q.reload)}>{Object.entries(ROLE_NAMES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
                    ) : ROLE_NAMES[s.role]}</td>
                    <td><Pill status={s.status} label={s.status === "active" ? "Activo" : undefined} /></td><td>{s.mfa_enabled ? "Activa" : "Sin activar"}</td><td className="num">{date(s.last_login_at)}</td></tr>
                ))}</tbody></table>
            </div></section>
            <section className="panel"><div className="panel-h"><h2 className="grow">Permisos por rol</h2></div>
              <div className="table-wrap" tabIndex={0} role="region" aria-label="Permisos por rol"><table><thead><tr><th>Rol</th><th>Permisos</th></tr></thead>
                <tbody>{Object.entries(ROLE_NAMES).map(([k, v]) => <tr key={k}><td><b>{v}</b></td><td className="k-mono">{(d.matrix[k] ?? []).map((p) => (p === "*" ? "todo" : p === "*.view" ? "ver todo (sin cambios)" : p)).join(" · ")}</td></tr>)}</tbody></table></div>
            </section>
          </div>
        )}
      </Load>
      {open && (
        <Modal title="Invitar al equipo de la plataforma" onClose={() => setOpen(false)}>
          <form onSubmit={invite} noValidate>
            <Field label="Nombre y apellido" id="st-n"><input className="input" id="st-n" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} /></Field>
            <Field label="Correo" id="st-m" error={error}><input className="input" id="st-m" type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} /></Field>
            <Field label="Rol" id="st-r"><select className="select" id="st-r" value={f.role} onChange={(e) => setF({ ...f, role: e.target.value })}>{Object.entries(ROLE_NAMES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
            <p className="fhint">La persona recibe un enlace de un solo uso para definir su contraseña. Nadie le asigna una.</p>
            <div className="actions"><button className="btn" type="button" onClick={() => setOpen(false)}>Cancelar</button><button className="btn primary">Enviar invitación</button></div>
          </form>
        </Modal>
      )}
    </>
  );
}
