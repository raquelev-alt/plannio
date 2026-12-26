"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Empty, Field, Icon, Load, Modal, Pill, Plat, useAction, useApi } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { initials } from "@/lib/format";

type Brand = { id: string; name: string; sector: string | null; color: string | null; status: string; client_name: string | null; accounts: { platform: string; status: string }[]; pending_approval: number; scheduled: number };

// MAR-01 y MAR-02 · Marcas en tarjetas; crear y archivar (con «Deshacer»).
export default function Marcas() {
  const { can } = useSession();
  const q = useApi<{ data: Brand[] }>("/brands");
  const { run } = useAction();
  const [open, setOpen] = useState(false);
  const [f, setF] = useState({ name: "", sector: "", color: "#3B5BFD" });
  const [error, setError] = useState("");

  async function create(e: FormEvent) {
    e.preventDefault();
    setError("");
    try { await api("/brands", { body: { name: f.name.trim(), sector: f.sector.trim() || null, color: f.color } }); setOpen(false); setF({ name: "", sector: "", color: "#3B5BFD" }); q.reload(); }
    catch (err) { setError(err instanceof ApiError ? (err.first("name") ?? err.message) : "Ocurrió un error."); }
  }
  const archive = (b: Brand) => run(() => api(`/brands/${b.id}/archive`, { method: "POST" }).then(q.reload), `«${b.name}» se archivó`, () => { void api(`/brands/${b.id}/restore`, { method: "POST" }).then(q.reload); });

  return (
    <>
      <PageHead title="Marcas" text="Abre una marca para ver su panel, publicar o revisar sus conexiones.">
        {can("brands.manage") && <button className="btn primary" onClick={() => setOpen(true)}><Icon name="plus" />Nueva marca</button>}
      </PageHead>
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no hay marcas" text={can("brands.manage") ? "Crea la primera marca de tu agencia." : "Todavía no te asignaron ninguna marca."} action={can("brands.manage") ? <button className="btn primary" onClick={() => setOpen(true)}>Crear una marca</button> : undefined} /> : null)}>
        {(d) => (
          <div className="brand-grid">
            {d.data.map((b) => (
              <article className="bcard" key={b.id}>
                <div className="bcard-cover" style={b.color ? { background: b.color } : undefined} />
                <div className="bcard-body">
                  <div className="bcard-head"><span className="avatar" style={{ width: 44, height: 44 }} aria-hidden="true">{initials(b.name)}</span><div style={{ minWidth: 0 }} className="grow"><b>{b.name}</b><small>{b.sector ?? b.client_name ?? ""}</small></div>{b.accounts.some((a) => a.status !== "connected") ? <Pill status="expiring" label="Revisar" /> : <Pill status="active" label="Al día" />}</div>
                  <div className="bcard-stats"><div><small>Por aprobar</small><b className="num">{b.pending_approval}</b></div><div><small>Programadas</small><b className="num">{b.scheduled}</b></div><div><small>Cuentas</small><b className="num">{b.accounts.length}</b></div></div>
                  <div className="bcard-foot"><span className="plat-row">{b.accounts.filter((a) => !["meta_ads", "google_ads", "ga4"].includes(a.platform)).map((a) => <Plat key={a.platform} code={a.platform} />)}</span><span className="grow" />
                    <Link className="btn small" href={"/app/marcas/" + b.id}>Abrir<span className="sr-only"> {b.name}</span></Link>
                    {can("brands.manage") && <button className="btn small ghost" onClick={() => archive(b)}>Archivar<span className="sr-only"> {b.name}</span></button>}
                  </div>
                </div>
              </article>
            ))}
          </div>
        )}
      </Load>
      {open && (
        <Modal title="Nueva marca" onClose={() => setOpen(false)}>
          <form onSubmit={create} noValidate>
            <Field label="Nombre de la marca" id="br-n" error={error}><input className="input" id="br-n" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} required /></Field>
            <Field label="Rubro (opcional)" id="br-s"><input className="input" id="br-s" value={f.sector} onChange={(e) => setF({ ...f, sector: e.target.value })} /></Field>
            <Field label="Color" id="br-c"><input id="br-c" type="color" value={f.color} onChange={(e) => setF({ ...f, color: e.target.value })} style={{ width: 64, height: 40 }} /></Field>
            <div className="actions"><button className="btn" type="button" onClick={() => setOpen(false)}>Cancelar</button><button className="btn primary" type="submit">Crear marca</button></div>
          </form>
        </Modal>
      )}
    </>
  );
}
