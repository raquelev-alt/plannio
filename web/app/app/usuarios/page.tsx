"use client";

import { useState, type FormEvent } from "react";
import { PageHead } from "@/components/shell";
import { Field, Icon, Load, Modal, Pill, useAction, useApi } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { date, initials } from "@/lib/format";

type Person = { membership_id: string; name: string; email: string; role_code: string; role_name: string; audience: string; status: string; last_login_at: string | null; brands: { brand_id: string; access: string }[] };
type Team = { people: Person[]; invitations: { id: string; email: string; role_name: string; expires_at: string }[] };
type Roles = { roles: { id: string; code: string; name: string; audience: string; permissions: string[] }[]; permissions: { code: string; module: string; description: string }[] };

// USR-01..03 · Equipo, usuarios de clientes, invitaciones y matriz de roles y permisos.
export default function Usuarios() {
  const q = useApi<Team>("/team");
  const roles = useApi<Roles>("/team/roles");
  const brands = useApi<{ data: { id: string; name: string }[] }>("/brands");
  const { run, busy } = useAction();
  const [tab, setTab] = useState<"people" | "matrix">("people");
  const [open, setOpen] = useState(false);
  const [f, setF] = useState({ email: "", role_id: "", brand_ids: [] as string[] });
  const [error, setError] = useState("");
  const [link, setLink] = useState("");
  const role = roles.data?.roles.find((r) => r.id === f.role_id);

  async function invite(e: FormEvent) {
    e.preventDefault();
    setError("");
    try { const r = await api<{ accept_url?: string }>("/team/invitations", { body: f }); setLink(r.accept_url ?? "enviada"); q.reload(); }
    catch (err) { setError(err instanceof ApiError ? (err.first("email") ?? err.message) : "Ocurrió un error."); }
  }

  return (
    <>
      <PageHead title="Usuarios y permisos" text="Tu equipo y los usuarios de tus clientes. Cada persona ve solo las marcas que le asignes.">
        <div className="seg" role="group" aria-label="Vista"><button aria-pressed={tab === "people"} onClick={() => setTab("people")}>Personas</button><button aria-pressed={tab === "matrix"} onClick={() => setTab("matrix")}>Roles y permisos</button></div>
        <button className="btn primary" onClick={() => { setLink(""); setError(""); setF({ email: "", role_id: "", brand_ids: [] }); setOpen(true); }}><Icon name="plus" />Invitar</button>
      </PageHead>
      {tab === "people" ? (
        <Load q={q}>
          {(d) => (
            <div className="stack">
              {(["agency", "client"] as const).map((aud) => (
                <section className="panel" key={aud}><div className="panel-h"><h2 className="grow">{aud === "agency" ? "Equipo de la agencia" : "Usuarios de clientes"}</h2></div>
                  <div className="table-wrap" tabIndex={0} role="region" aria-label={aud === "agency" ? "Equipo de la agencia" : "Usuarios de clientes"}>
                    <table><thead><tr><th>Persona</th><th>Rol</th><th>Marcas</th><th>Estado</th><th>Último ingreso</th><th /></tr></thead>
                      <tbody>{d.people.filter((p) => p.audience === aud).map((p) => (
                        <tr key={p.membership_id}><td><div className="brand-cell"><span className="u-av" aria-hidden="true">{initials(p.name)}</span><div><b>{p.name}</b><br /><small className="faint">{p.email}</small></div></div></td><td>{p.role_name}</td>
                          <td>{["owner", "admin"].includes(p.role_code) ? "Todas" : p.brands.length === 0 ? "Ninguna" : p.brands.map((b) => brands.data?.data.find((x) => x.id === b.brand_id)?.name ?? "—").join(", ")}</td>
                          <td><Pill status={p.status} label={p.status === "active" ? "Activo" : undefined} /></td><td className="num">{date(p.last_login_at)}</td>
                          <td className="r">{p.role_code !== "owner" && <button className="btn small ghost" disabled={busy} onClick={() => run(() => api("/team/" + p.membership_id, { method: "PUT", body: { status: p.status === "disabled" ? "active" : "disabled" } }).then(q.reload), p.status === "disabled" ? `${p.name} volvió a estar activo` : `${p.name} ya no puede ingresar`)}>{p.status === "disabled" ? "Reactivar" : "Desactivar"}<span className="sr-only"> a {p.name}</span></button>}</td></tr>
                      ))}</tbody></table>
                  </div>
                </section>
              ))}
              {d.invitations.length > 0 && (
                <section className="panel"><div className="panel-h"><h2 className="grow">Invitaciones pendientes</h2></div>
                  <div className="table-wrap" tabIndex={0} role="region" aria-label="Invitaciones pendientes"><table><thead><tr><th>Correo</th><th>Rol</th><th>Vence</th><th /></tr></thead>
                    <tbody>{d.invitations.map((i) => <tr key={i.id}><td>{i.email}</td><td>{i.role_name}</td><td className="num">{date(i.expires_at)}</td><td className="r"><button className="btn small ghost" onClick={() => run(() => api("/team/invitations/" + i.id, { method: "DELETE" }).then(q.reload), "Invitación anulada")}>Anular<span className="sr-only"> invitación de {i.email}</span></button></td></tr>)}</tbody></table></div>
                </section>
              )}
            </div>
          )}
        </Load>
      ) : (
        <Load q={roles}>
          {(d) => (
            <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Matriz de roles y permisos">
              <table><thead><tr><th>Permiso</th>{d.roles.map((r) => <th className="c" key={r.id}>{r.name}</th>)}</tr></thead>
                <tbody>{d.permissions.map((p) => <tr key={p.code}><td>{p.description}<br /><small className="faint">{p.module}</small></td>{d.roles.map((r) => <td className="c" key={r.id}>{r.permissions.includes(p.code) ? <span className="yes" role="img" aria-label="Sí"><Icon name="check" size={16} /></span> : <span className="no" role="img" aria-label="No">—</span>}</td>)}</tr>)}</tbody></table>
            </div></section>
          )}
        </Load>
      )}
      {open && (
        <Modal title="Invitar a una persona" onClose={() => setOpen(false)}>
          {link ? <><p className="notice" role="status">Invitación enviada. Vence en 7 días.</p>{link !== "enviada" && <p className="fhint">Solo en entornos de prueba: enlace para aceptar <span className="k-mono" style={{ overflowWrap: "anywhere" }}>{link}</span></p>}</> : (
            <form onSubmit={invite} noValidate>
              <Field label="Correo" id="iv-m" error={error}><input className="input" id="iv-m" type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} /></Field>
              <Field label="Rol" id="iv-r"><select className="select" id="iv-r" value={f.role_id} onChange={(e) => setF({ ...f, role_id: e.target.value })}><option value="">Elige un rol</option>{roles.data?.roles.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select></Field>
              {role && !["owner", "admin"].includes(role.code) && (
                <fieldset style={{ border: 0, padding: 0, margin: "0 0 14px" }}><legend className="lbl">Marcas a las que tendrá acceso</legend>
                  {brands.data?.data.map((b) => <label className="check" key={b.id}><input type="checkbox" checked={f.brand_ids.includes(b.id)} onChange={(e) => setF({ ...f, brand_ids: e.target.checked ? [...f.brand_ids, b.id] : f.brand_ids.filter((x) => x !== b.id) })} /> {b.name}</label>)}
                </fieldset>
              )}
              <div className="actions"><button className="btn" type="button" onClick={() => setOpen(false)}>Cancelar</button><button className="btn primary" type="submit" disabled={!f.role_id}>Enviar invitación</button></div>
            </form>
          )}
        </Modal>
      )}
    </>
  );
}
