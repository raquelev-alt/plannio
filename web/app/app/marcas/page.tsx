"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { BrandMark, SearchBox, Tabs } from "@/components/kit";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Confirm, Empty, Field, Icon, Load, Modal, Plat, useAction, useApi } from "@/components/ui";
import { ApiError, api } from "@/lib/api";

type Brand = { id: string; name: string; sector: string | null; color: string | null; status: string; timezone: string; lock_version: number; client_id: string | null; client_name: string | null; accounts: { platform: string; status: string }[]; pending_approval: number; scheduled: number };
type Client = { id: string; name: string; legal_name: string | null; tax_id: string | null; contact_name: string | null; contact_email: string | null; contact_phone: string | null; notes: string | null; brands: number };
const NOT_SOCIAL = ["meta_ads", "google_ads", "ga4", "search_console"];

// MAR-01 y MAR-02 · Marcas y clientes: crear, editar y archivar (con «Deshacer»).
export default function Marcas() {
  const { can } = useSession();
  const manage = can("brands.manage");
  const [tab, setTab] = useState<"active" | "archived" | "clients">("active");
  const q = useApi<{ data: Brand[] }>(tab === "clients" ? null : "/brands" + (tab === "archived" ? "?status=archived" : ""));
  const cl = useApi<{ data: Client[] }>(manage ? "/clients" : null);
  const { run, busy } = useAction();
  const [find, setFind] = useState("");
  const [edit, setEdit] = useState<Brand | "new" | null>(null);
  const [client, setClient] = useState<Client | "new" | null>(null);
  const [drop, setDrop] = useState<Client | null>(null);
  const restore = (b: Brand) => api(`/brands/${b.id}/restore`, { method: "POST" }).then(q.reload);
  const archive = (b: Brand) => run(() => api(`/brands/${b.id}/archive`, { method: "POST" }).then(q.reload), `«${b.name}» se archivó`, () => void restore(b));
  const has = (...v: (string | null)[]) => v.some((x) => x?.toLowerCase().includes(find.trim().toLowerCase()));

  return (
    <>
      <PageHead title="Marcas" text="Cada marca con sus redes, su contenido y sus resultados.">
        {manage && (tab === "clients" ? <button className="btn primary" onClick={() => setClient("new")}><Icon name="plus" />Nuevo cliente</button> : <button className="btn primary" onClick={() => setEdit("new")}><Icon name="plus" />Nueva marca</button>)}
      </PageHead>
      <div className="bar-top">{manage && <Tabs label="Vista" value={tab} onChange={(t) => { setTab(t); setFind(""); }} items={[["active", "Activas"], ["archived", "Archivadas"], ["clients", "Clientes", cl.data?.data.length]]} />}<SearchBox label={tab === "clients" ? "Buscar cliente" : "Buscar marca"} value={find} onChange={setFind} /></div>
      {tab === "clients" ? (
        <Load q={cl} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no hay clientes" text="Registra al cliente dueño de una o varias marcas para tener sus datos de contacto a mano." /> : null)}>
          {(d) => (
            <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Clientes">
              <table><thead><tr><th>Cliente</th><th>Contacto</th><th>RUC</th><th className="r">Marcas</th><th><span className="sr-only">Acciones</span></th></tr></thead>
                <tbody>{d.data.filter((c) => has(c.name, c.legal_name, c.contact_name)).map((c) => (
                  <tr key={c.id}><td><b>{c.name}</b>{c.legal_name && <><br /><small className="faint">{c.legal_name}</small></>}</td><td>{c.contact_name ?? "—"}{c.contact_email && <><br /><small className="faint">{c.contact_email}</small></>}</td><td className="num">{c.tax_id ?? "—"}</td><td className="r num">{c.brands}</td>
                    <td className="r"><button className="btn small" onClick={() => setClient(c)}>Editar<span className="sr-only"> {c.name}</span></button> <button className="btn small ghost" onClick={() => setDrop(c)}>Eliminar<span className="sr-only"> {c.name}</span></button></td></tr>
                ))}</tbody></table>
            </div></section>
          )}
        </Load>
      ) : (
        <Load q={q} empty={(d) => (d.data.length === 0 ? (tab === "archived" ? <Empty title="No hay marcas archivadas" text="Las marcas que archives conservan todo su contenido y se pueden recuperar desde aquí." /> : <Empty title="Aún no hay marcas" text={manage ? "Crea la primera marca de tu agencia." : "Todavía no te asignaron ninguna marca."} action={manage ? <button className="btn primary" onClick={() => setEdit("new")}>Crear una marca</button> : undefined} />) : null)}>
          {(d) => { const rows = d.data.filter((b) => has(b.name, b.sector, b.client_name)); return rows.length === 0 ? <Empty title={`Sin resultados para «${find}»`} text="Prueba con otro nombre, rubro o cliente." /> : (
            <div className="brand-grid">{rows.map((b) => {
              const due = b.accounts.filter((a) => a.status !== "connected").length;
              return (
                <article className="bcard" key={b.id}>
                  <header><BrandMark name={b.name} color={b.color} size={52} /><div className="grow"><h2>{tab === "active" ? <Link href={"/app/marcas/" + b.id}>{b.name}</Link> : b.name}</h2><small>{b.sector ?? b.client_name ?? "Sin rubro"}</small></div>{manage && tab === "active" && <button className="iconbtn" onClick={() => setEdit(b)} aria-label={"Editar " + b.name}><Icon name="edit" size={16} /></button>}</header>
                  <dl><div><dt>Programadas</dt><dd>{b.scheduled}</dd></div><div className={b.pending_approval ? "w" : ""}><dt>Por aprobar</dt><dd>{b.pending_approval}</dd></div><div className={due ? "w" : ""}><dt>Accesos</dt><dd>{b.accounts.length === 0 ? "Ninguno" : due ? `${due} por renovar` : "Al día"}</dd></div></dl>
                  <footer><span className="plat-row grow">{b.accounts.filter((a) => !NOT_SOCIAL.includes(a.platform)).map((a) => <Plat key={a.platform} code={a.platform} />)}</span>
                    {tab === "archived" ? <button className="btn small" disabled={busy} onClick={() => run(() => restore(b), `«${b.name}» volvió a estar activa`)}>Recuperar<span className="sr-only"> {b.name}</span></button> : manage && <button className="btn small ghost" onClick={() => archive(b)}>Archivar<span className="sr-only"> {b.name}</span></button>}</footer>
                </article>
              );
            })}</div>
          ); }}
        </Load>
      )}
      {edit && <BrandForm brand={edit === "new" ? null : edit} clients={cl.data?.data ?? []} onClose={() => setEdit(null)} onDone={() => { setEdit(null); q.reload(); cl.reload(); }} />}
      {client && <ClientForm client={client === "new" ? null : client} onClose={() => setClient(null)} onDone={() => { setClient(null); cl.reload(); }} />}
      {drop && <Confirm title={`Eliminar a ${drop.name}`} text={drop.brands > 0 ? "Este cliente tiene marcas. Asígnalas a otro cliente antes de eliminarlo." : "Se quitará de tu lista de clientes."} action="Sí, eliminar" danger busy={busy || drop.brands > 0} onClose={() => setDrop(null)} onConfirm={async () => { if (await run(() => api("/clients/" + drop.id, { method: "DELETE" }).then(cl.reload), `«${drop.name}» se eliminó`)) setDrop(null); }} />}
    </>
  );
}

function BrandForm({ brand, clients, onClose, onDone }: { brand: Brand | null; clients: Client[]; onClose: () => void; onDone: () => void }) {
  const { run, busy } = useAction();
  const [f, setF] = useState({ name: brand?.name ?? "", sector: brand?.sector ?? "", color: brand?.color ?? "#3B5BFD", client_id: brand?.client_id ?? "" });
  const [error, setError] = useState("");
  async function save(e: FormEvent) {
    e.preventDefault();
    setError("");
    const body = { name: f.name.trim(), sector: f.sector.trim() || null, color: f.color, client_id: f.client_id || null, ...(brand ? { lock_version: brand.lock_version, timezone: brand.timezone } : {}) };
    try { await api(brand ? "/brands/" + brand.id : "/brands", { method: brand ? "PUT" : "POST", body }); await run(async () => {}, brand ? "Marca guardada" : `«${body.name}» se creó`); onDone(); }
    catch (err) { setError(err instanceof ApiError ? (err.first("name") ?? err.message) : "Ocurrió un error."); }
  }
  return (
    <Modal title={brand ? "Editar marca" : "Nueva marca"} onClose={onClose}>
      <form onSubmit={save} noValidate>
        <div className="form-mark"><BrandMark name={f.name || "Marca"} color={f.color} size={56} /><div><b>{f.name || "Nombre de la marca"}</b><small>Así se verá en el calendario y en los reportes.</small></div></div>
        <Field label="Nombre de la marca" id="br-n" error={error}><input className="input" id="br-n" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} required /></Field>
        <Field label="Rubro (opcional)" id="br-s"><input className="input" id="br-s" value={f.sector} onChange={(e) => setF({ ...f, sector: e.target.value })} /></Field>
        <Field label="Cliente (opcional)" id="br-cl"><select className="select" id="br-cl" value={f.client_id} onChange={(e) => setF({ ...f, client_id: e.target.value })}><option value="">Sin cliente</option>{clients.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field>
        <Field label="Color" id="br-c"><input id="br-c" type="color" value={f.color} onChange={(e) => setF({ ...f, color: e.target.value })} /></Field>
        <div className="actions"><button className="btn" type="button" onClick={onClose}>Cancelar</button><button className="btn primary" type="submit" disabled={busy}>{brand ? "Guardar cambios" : "Crear marca"}</button></div>
      </form>
    </Modal>
  );
}

const FIELDS: [keyof Omit<Client, "id" | "brands">, string, string][] = [["name", "Nombre del cliente", "text"], ["legal_name", "Razón social (opcional)", "text"], ["tax_id", "RUC (opcional)", "text"], ["contact_name", "Persona de contacto (opcional)", "text"], ["contact_email", "Correo (opcional)", "email"], ["contact_phone", "Celular (opcional)", "tel"]];
function ClientForm({ client, onClose, onDone }: { client: Client | null; onClose: () => void; onDone: () => void }) {
  const [f, setF] = useState<Record<string, string>>(Object.fromEntries([...FIELDS.map((x) => x[0]), "notes" as const].map((k) => [k, client?.[k] ?? ""])));
  const [errors, setErrors] = useState<Record<string, string>>({});
  async function save(e: FormEvent) {
    e.preventDefault();
    try { await api(client ? "/clients/" + client.id : "/clients", { method: client ? "PUT" : "POST", body: Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v.trim() || null])) }); onDone(); }
    catch (err) { const a = err instanceof ApiError ? err : null, by = Object.fromEntries(FIELDS.map(([k]) => [k, a?.first(k) ?? ""])); setErrors(Object.values(by).some(Boolean) ? by : { name: a?.message ?? "Ocurrió un error." }); }
  }
  return (
    <Modal title={client ? "Editar cliente" : "Nuevo cliente"} onClose={onClose}>
      <form onSubmit={save} noValidate>
        <div className="form-2">{FIELDS.map(([k, label, type]) => <Field key={k} label={label} id={"cl-" + k} error={errors[k]}><input className="input" id={"cl-" + k} type={type} value={f[k]} onChange={(e) => setF({ ...f, [k]: e.target.value })} /></Field>)}</div>
        <Field label="Notas (opcional)" id="cl-notes"><textarea className="input" id="cl-notes" rows={3} value={f.notes} onChange={(e) => setF({ ...f, notes: e.target.value })} /></Field>
        <div className="actions"><button className="btn" type="button" onClick={onClose}>Cancelar</button><button className="btn primary" type="submit">{client ? "Guardar cambios" : "Crear cliente"}</button></div>
      </form>
    </Modal>
  );
}
