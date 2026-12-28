"use client";

import { useState } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { Series } from "@/components/charts";
import { Panel } from "@/components/kit";
import { PageHead } from "@/components/shell";
import { Confirm, DemoFlag, Empty, Field, Icon, Load, Modal, Plat, useAction, useApi, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { today } from "@/lib/calendar";
import { PLATFORM, date, dateTime, num } from "@/lib/format";

type Row = { id: string; platform_code: string; platform_name: string; handle: string; display_name: string | null; profile_url: string; last_synced_at: string | null; last_error: string | null; measured_on: string | null; followers: number | null; posts: number | null; interactions: number | null; source: "api" | "manual" | null; growth: number | null; notes: number; api_available: boolean };
type Own = { id: string; platform_code: string; display_name: string; handle: string | null; followers: number | null; posts_30d: number | null; interactions_30d: number | null };
type Data = { data: Row[]; own: Own[]; days: number; api: { instagram: boolean; message: string | null }; demo_data: boolean; can_edit: boolean };
type Detail = { id: string; metrics: { day: string; followers: number | null; posts: number | null; interactions: number | null; source: string }[]; posts: { id: string; permalink: string | null; thumbnail_url: string | null; caption: string | null; posted_at: string | null; interactions: number | null }[]; notes: { id: string; body: string; created_at: string; author: string | null }[] };
const NETS = ["instagram", "facebook", "tiktok", "youtube", "linkedin"];
const LONG: [number, string][] = [[30, "30 días"], [90, "90 días"], [180, "6 meses"], [365, "1 año"]];
const nameOf = (r: Row) => r.display_name || "@" + r.handle.replace(/^@/, "");
const change = (v: number | null) => (v === null ? "Aún sin comparación" : v === 0 ? "Sin cambios" : `${v > 0 ? "+" : ""}${num(v, 1)}%`);

// CRE-01 y CRE-02 · Competidores: datos públicos de la API oficial de Instagram o registrados a mano. Sin extracción automática de páginas.
export default function Competidores() {
  const { brands, id: brand, choose, q: bq } = useBrand();
  const [days, setDays] = useState(90);
  const [add, setAdd] = useState(false);
  const [open, setOpen] = useState<Row | null>(null);
  const q = useApi<Data>(brand ? `/competitors?brand_id=${brand}&days=${days}` : null);
  const toast = useToast();
  return (
    <>
      <PageHead title="Competidores" text="Compara tus cuentas con perfiles públicos de tu rubro y guarda tus observaciones.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} />}
        <div className="seg" role="group" aria-label="Periodo">{LONG.map(([d, l]) => <button key={d} aria-pressed={days === d} onClick={() => setDays(d)}>{l}</button>)}</div>
        {q.data?.can_edit && <button className="btn primary" onClick={() => setAdd(true)}><Icon name="plus" size={16} />Agregar</button>}
      </PageHead>
      <Load q={bq} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no tienes marcas" text="Crea una marca para seguir a sus competidores." /> : null)}>{() => <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no sigues a ningún competidor" text="Agrega su perfil público para comparar seguidores, publicaciones e interacciones a lo largo del tiempo." action={d.can_edit ? <button className="btn primary" onClick={() => setAdd(true)}>Agregar competidor</button> : undefined} /> : null)}>
        {(d) => (
          <div className="stack">
            {d.api.message && <p className="notice"><Icon name="alert" size={20} /><span>{d.api.message}</span></p>}
            <Panel title="Comparación" action={d.demo_data && <DemoFlag>Tus cuentas son de ejemplo</DemoFlag>}>
              <div className="table-wrap" tabIndex={0} role="region" aria-label="Comparación con competidores"><table><thead><tr><th>Perfil</th><th className="r">Seguidores</th><th className="r">Seguidores en el periodo</th><th className="r">Publicaciones</th><th className="r">Interacciones</th><th>Origen</th><th><span className="sr-only">Acciones</span></th></tr></thead>
                <tbody>
                  {d.own.map((o) => <tr key={o.id} className="cp-own"><td><span className="cp-id"><Plat code={o.platform_code} /><span><b>{o.display_name}</b><small>Tu marca</small></span></span></td><td className="r num">{num(o.followers)}</td><td className="r faint">—</td><td className="r num">{num(o.posts_30d)}<br /><small className="faint">en 30 días</small></td><td className="r num">{num(o.interactions_30d)}<br /><small className="faint">en 30 días</small></td><td><small>Tus métricas</small></td><td /></tr>)}
                  {d.data.map((r) => <tr key={r.id}><td><span className="cp-id"><Plat code={r.platform_code} /><span><b>{nameOf(r)}</b><small>{r.platform_name}, {r.handle}</small></span></span></td><td className="r num">{num(r.followers)}</td><td className="r"><small>{change(r.growth)}</small></td><td className="r num">{num(r.posts)}<br /><small className="faint">{r.posts === null ? "" : "en total"}</small></td><td className="r num">{num(r.interactions)}</td>
                    <td><small>{r.source === null ? "Sin datos todavía" : `${r.source === "api" ? "API oficial" : "Registro manual"}, ${date(r.measured_on + "T12:00:00-05:00")}`}</small>{r.last_error && <><br /><small className="late">{r.last_error}</small></>}</td><td className="r"><button className="btn small" onClick={() => setOpen(r)}>Ver<span className="sr-only"> {nameOf(r)}</span></button></td></tr>)}
                </tbody></table></div>
              <p className="fhint" style={{ marginTop: 14 }}>Instagram entrega datos públicos por su API oficial cuando la marca tiene una cuenta de empresa conectada. En las demás redes se registran a mano desde el perfil público.</p>
            </Panel>
          </div>
        )}
      </Load>}</Load>
      {add && <Add brand={brand} onClose={() => setAdd(false)} onDone={(m) => { setAdd(false); q.reload(); toast(m ?? "Competidor agregado"); }} />}
      {open && <Card key={open.id} r={open} edit={q.data?.can_edit ?? false} onClose={() => setOpen(null)} onChange={q.reload} />}
    </>
  );
}

function Add({ brand, onClose, onDone }: { brand: string; onClose: () => void; onDone: (m: string | null) => void }) {
  const [f, setF] = useState({ platform_code: "instagram", handle: "", display_name: "" });
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  async function save() {
    setBusy(true); setError("");
    try { onDone((await api<{ message: string | null }>("/competitors", { body: { brand_id: brand, ...f, handle: f.handle.trim(), display_name: f.display_name.trim() || null } })).message); }
    catch (e) { setError(e instanceof ApiError ? (e.first("handle") ?? e.message) : "Ocurrió un error."); setBusy(false); }
  }
  return (
    <Modal title="Agregar competidor" onClose={onClose}><form onSubmit={(e) => { e.preventDefault(); void save(); }}>
      <Field label="Red" id="cp-p"><select className="select" id="cp-p" value={f.platform_code} onChange={(e) => setF({ ...f, platform_code: e.target.value })}>{NETS.map((n) => <option key={n} value={n}>{PLATFORM[n]![2]}</option>)}</select></Field>
      <Field label="Usuario o enlace del perfil" id="cp-h" error={error}><input className="input" id="cp-h" value={f.handle} onChange={(e) => setF({ ...f, handle: e.target.value })} placeholder="@cafeteria o https://…" /></Field>
      <Field label="Nombre para mostrar (opcional)" id="cp-n"><input className="input" id="cp-n" maxLength={120} value={f.display_name} onChange={(e) => setF({ ...f, display_name: e.target.value })} /></Field>
      <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>{busy ? "Agregando…" : "Agregar"}</button></div>
    </form></Modal>
  );
}

function Card({ r, edit, onClose, onChange }: { r: Row; edit: boolean; onClose: () => void; onChange: () => void }) {
  const q = useApi<Detail>(`/competitors/${r.id}`);
  const { run, busy } = useAction();
  const [m, setM] = useState({ day: today(), followers: "", posts: "", interactions: "" });
  const [note, setNote] = useState("");
  const [del, setDel] = useState(false);
  const done = () => { q.reload(); onChange(); };
  const n = (v: string) => (v.trim() === "" ? null : Number(v));
  return (
    <Modal title={nameOf(r)} onClose={onClose} wide>
      <div className="row-actions"><a className="btn small" href={r.profile_url} target="_blank" rel="noopener noreferrer"><Icon name="out" size={14} />Abrir perfil</a>{edit && r.api_available && <button className="btn small" disabled={busy} onClick={() => void run(() => api(`/competitors/${r.id}/sync`, { method: "POST" }).then(done), "Datos actualizados desde Instagram")}><Icon name="refresh" size={14} />Actualizar</button>}{edit && <button className="btn small ghost" onClick={() => setDel(true)}>Dejar de seguir</button>}{r.last_synced_at && <small className="faint">Actualizado {dateTime(r.last_synced_at)}</small>}</div>
      <Load q={q}>{(d) => (
        <div className="stack cp-card">
          <section><h3>Seguidores</h3>{d.metrics.filter((x) => x.followers !== null).length < 2 ? <p className="muted" style={{ margin: 0 }}>Hacen falta al menos dos mediciones para ver la evolución.</p> : <Series name="Seguidores" kind="line" rows={[...d.metrics].sort((a, b) => a.day.localeCompare(b.day)).map((x) => ({ day: x.day.slice(0, 10), value: x.followers }))} />}</section>
          {d.metrics.length > 0 && <div className="table-wrap" tabIndex={0} role="region" aria-label="Mediciones"><table><thead><tr><th>Fecha</th><th className="r">Seguidores</th><th className="r">Publicaciones</th><th className="r">Interacciones</th></tr></thead>
            <tbody>{[...d.metrics].sort((a, b) => b.day.localeCompare(a.day)).slice(0, 8).map((x) => <tr key={x.day}><td>{date(x.day.slice(0, 10) + "T12:00:00-05:00")}</td>{[x.followers, x.posts, x.interactions].map((v, i) => <td key={i} className="r num">{v === null ? "—" : num(v)}</td>)}</tr>)}</tbody></table></div>}
          {edit && <form className="cp-add" onSubmit={(e) => { e.preventDefault(); void run(() => api(`/competitors/${r.id}/metrics`, { body: { day: m.day, followers: n(m.followers), posts: n(m.posts), interactions: n(m.interactions) } }).then(done), "Medición guardada").then((ok) => ok && setM({ ...m, followers: "", posts: "", interactions: "" })); }}><h3>Registrar lo que muestra su perfil</h3><div>
            {([["day", "Fecha", "date"], ["followers", "Seguidores", "number"], ["posts", "Publicaciones", "number"], ["interactions", "Interacciones", "number"]] as const).map(([k, l, t]) => <Field key={k} label={l} id={"cm-" + k}><input className="input" id={"cm-" + k} type={t} min={t === "number" ? 0 : undefined} max={k === "day" ? today() : undefined} required={k === "day" || k === "followers"} value={m[k]} onChange={(e) => setM({ ...m, [k]: e.target.value })} /></Field>)}<button className="btn" disabled={busy}>Guardar</button></div></form>}
          {d.posts.length > 0 && <section><h3>Publicaciones con más interacciones</h3><ul className="plain">{d.posts.map((p) => <li key={p.id}><div>{p.permalink ? <a href={p.permalink} target="_blank" rel="noopener noreferrer">{p.caption?.slice(0, 110) || "Ver publicación"}</a> : p.caption?.slice(0, 110)}<br /><small className="faint">{date(p.posted_at)}</small></div><span className="num">{num(p.interactions)}<br /><small className="faint">interacciones</small></span></li>)}</ul></section>}
          <section><h3>Observaciones</h3>{d.notes.length === 0 && <p className="muted" style={{ margin: "0 0 10px" }}>Anota campañas, promociones o cambios de estilo que notes.</p>}<ul className="plain">{d.notes.map((x) => <li key={x.id}><div>{x.body}<br /><small className="faint">{x.author ? `${x.author}, ` : ""}{dateTime(x.created_at)}</small></div></li>)}</ul>
            {edit && <form className="cn-copy" style={{ marginTop: 12 }} onSubmit={(e) => { e.preventDefault(); void run(() => api(`/competitors/${r.id}/notes`, { body: { body: note.trim() } }).then(done), "Observación guardada").then((ok) => ok && setNote("")); }}><input className="input" aria-label="Nueva observación" placeholder="Escribe una observación" maxLength={2000} value={note} onChange={(e) => setNote(e.target.value)} /><button className="btn" disabled={busy || !note.trim()}>Guardar</button></form>}</section>
        </div>
      )}</Load>
      {del && <Confirm title={`Dejar de seguir a ${nameOf(r)}`} text="Se eliminarán sus mediciones y observaciones guardadas en esta marca." action="Sí, dejar de seguir" danger busy={busy} onClose={() => setDel(false)} onConfirm={async () => { if (await run(() => api(`/competitors/${r.id}`, { method: "DELETE" }), "Competidor eliminado")) { onChange(); onClose(); } }} />}
    </Modal>
  );
}
