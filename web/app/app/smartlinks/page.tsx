"use client";

import { useState } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { Bars, Series } from "@/components/charts";
import { BrandMark, Kpi, Period } from "@/components/kit";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Confirm, Empty, Field, Icon, Load, Modal, useAction, useApi, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { num } from "@/lib/format";

type Row = { id: string; brand_id: string; brand_name: string; brand_color: string | null; slug: string; title: string; description: string | null; mode: "page" | "redirect"; status: "draft" | "published"; campaign_name: string | null; buttons: number; first_url: string | null; views: number; clicks: number; visitors: number };
type Item = { id: string; label: string; url: string; archived: boolean; clicks: number };
type Detail = Omit<Row, "buttons" | "views" | "clicks"> & { campaign_id: string | null; theme: { utm?: boolean } | null; items: Item[]; series: { day: string; views: number; clicks: number }[]; referrers: { source: string; n: number }[]; totals: { views: number; clicks: number; visitors: number }; base_url: string; can_edit: boolean };
const host = (u: string) => u.replace(/^https?:\/\//, "").replace(/\/$/, "");

// CRE-03 y CRE-04 · Enlaces cortos y páginas de enlaces con clics medidos por Plannio.
export default function SmartLinks() {
  const { can } = useSession();
  const { brands, id: brand, choose, q: bq } = useBrand(true);
  const [days, setDays] = useState(30);
  const q = useApi<{ data: Row[]; base_url: string }>(brand ? `/smartlinks?days=${days}${brand === "all" ? "" : `&brand_id=${brand}`}` : null);
  const [edit, setEdit] = useState<"new" | Detail | null>(null);
  const [open, setOpen] = useState<string | null>(null);
  const { run, busy } = useAction();
  const toast = useToast();
  const may = can("content.create") && brands.length > 0;
  const copy = (url: string) => void navigator.clipboard.writeText(url).then(() => toast("Enlace copiado"), () => toast("El navegador no permitió copiar", { bad: true }));
  return (
    <>
      <PageHead title="SmartLinks" text="Enlaces cortos y páginas para tu biografía, con los clics reales de cada destino.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} all />}<Period value={days} onChange={setDays} />
        {may && <button className="btn primary" onClick={() => setEdit("new")}><Icon name="plus" size={16} />Crear enlace</button>}
      </PageHead>
      <Load q={bq} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no tienes marcas" text="Crea una marca para hacer su primer enlace." /> : null)}>{() => <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no hay enlaces" text="Crea uno para medir los clics de una campaña o reunir varios destinos en la biografía." action={may ? <button className="btn primary" onClick={() => setEdit("new")}>Crear el primero</button> : undefined} /> : null)}>
        {(d) => (
          <>
            <div className="kpis"><Kpi label="Clics" icon="target" value={d.data.reduce((n, r) => n + r.clicks, 0)} /><Kpi label="Visitas" icon="eye" value={d.data.reduce((n, r) => n + r.views, 0)} /><Kpi label="Enlaces activos" icon="link" value={d.data.filter((r) => r.status === "published").length} /></div>
            <ul className="slk">{d.data.map((r) => {
              const url = `${d.base_url}/${r.slug}`;
              return (
                <li key={r.id}><BrandMark name={r.brand_name} color={r.brand_color} size={44} />
                  <div className="sl-n"><button className="sl-t" onClick={() => setOpen(r.id)}>{r.title}</button><small>{[r.brand_name, r.campaign_name, r.mode === "page" ? `Página con ${r.buttons} ${r.buttons === 1 ? "botón" : "botones"}` : `Lleva a ${host(r.first_url ?? "")}`].filter(Boolean).join(", ")}</small></div>
                  <div className="sl-u">{r.status === "published" ? <a href={url} target="_blank" rel="noopener noreferrer">{host(url)}</a> : <span className="faint">{host(url)}</span>}<button className="iconbtn" aria-label={`Copiar enlace de ${r.title}`} onClick={() => copy(url)}><Icon name="copy" size={15} /></button></div>
                  <div className="sl-c"><b>{num(r.clicks)}</b><small>clics</small></div>
                  {may ? <label className="tgl sl-on"><input type="checkbox" checked={r.status === "published"} disabled={busy} aria-label={`${r.title} activo`} onChange={(e) => void run(() => api(`/smartlinks/${r.id}/status`, { body: { active: e.target.checked } }).then(q.reload), e.target.checked ? "Enlace activado" : "Enlace desactivado")} /><i aria-hidden="true" /><span>{r.status === "published" ? "Activo" : "Inactivo"}</span></label> : <span className="pill neutral">{r.status === "published" ? "Activo" : "Inactivo"}</span>}
                  <button className="btn small" onClick={() => setOpen(r.id)}>Ver resultados<span className="sr-only"> de {r.title}</span></button></li>
              );
            })}</ul>
          </>
        )}
      </Load>}</Load>
      {open && <Stats id={open} days={days} onClose={() => setOpen(null)} onEdit={(x) => { setOpen(null); setEdit(x); }} onGone={() => { setOpen(null); q.reload(); }} />}
      {edit && <Editor brands={brands} start={edit === "new" ? null : edit} brand={brand === "all" ? brands[0]!.id : brand} base={q.data?.base_url ?? ""} onClose={() => setEdit(null)} onDone={() => { setEdit(null); q.reload(); toast("Enlace guardado"); }} />}
    </>
  );
}

function Stats({ id, days, onClose, onEdit, onGone }: { id: string; days: number; onClose: () => void; onEdit: (d: Detail) => void; onGone: () => void }) {
  const q = useApi<Detail>(`/smartlinks/${id}?days=${days}`);
  const { run, busy } = useAction();
  const [del, setDel] = useState(false);
  return (
    <Modal title={q.data?.title ?? "Resultados"} onClose={onClose} wide>
      <Load q={q}>{(d) => (
        <div className="stack">
          <dl className="sl-tot">{([["Clics", d.totals.clicks], ["Visitas", d.totals.views], ["Visitantes por día", d.totals.visitors]] as const).map(([l, v]) => <div key={l}><dt>{l}</dt><dd>{num(v)}</dd></div>)}</dl>
          <section><h3>Clics por día</h3><Series name="Clics" rows={d.series.map((s) => ({ day: s.day.slice(0, 10), value: s.clicks }))} empty={`Nadie ha hecho clic en los últimos ${days} días.`} /></section>
          <div className="grid cols-2"><section><h3>Destinos</h3><Bars rows={d.items.map((i) => ({ key: i.id, name: i.label, value: i.clicks, note: i.archived ? "Retirado" : host(i.url) }))} /></section><section><h3>De dónde llegan</h3><Bars rows={d.referrers.map((r) => ({ key: r.source, name: r.source, value: r.n }))} empty="Aún no hay visitas." /></section></div>
          <p className="fhint">No se cuentan los robots ni las vistas previas de las redes. Un visitante se cuenta una vez por día, sin guardar su dirección IP.</p>
          {d.can_edit && <div className="actions"><button className="btn danger-ghost" onClick={() => setDel(true)}>Eliminar</button><button className="btn primary" onClick={() => onEdit(d)}><Icon name="edit" size={16} />Editar</button></div>}
          {del && <Confirm title={`Eliminar «${d.title}»`} text="La dirección dejará de funcionar para quien la tenga. No se podrá reutilizar." action="Sí, eliminar" danger busy={busy} onClose={() => setDel(false)} onConfirm={async () => { if (await run(() => api(`/smartlinks/${d.id}`, { method: "DELETE" }), "Enlace eliminado")) onGone(); }} />}
        </div>
      )}</Load>
    </Modal>
  );
}

function Editor({ brands, start, brand, base, onClose, onDone }: { brands: { id: string; name: string }[]; start: Detail | null; brand: string; base: string; onClose: () => void; onDone: () => void }) {
  const live = start?.items.filter((i) => !i.archived) ?? [];
  const [f, setF] = useState({ brand_id: start?.brand_id ?? brand, title: start?.title ?? "", description: start?.description ?? "", slug: start?.slug ?? "", mode: start?.mode ?? ("redirect" as Row["mode"]), campaign_id: start?.campaign_id ?? "", utm: start?.theme?.utm ?? true });
  const [rows, setRows] = useState<{ key: number; id?: string; label: string; url: string }[]>(live.length ? live.map((i, n) => ({ key: n, id: i.id, label: i.label, url: i.url })) : [{ key: 0, label: "", url: "" }]);
  const camps = useApi<{ data: { id: string; name: string }[] }>("/campaigns?brand_id=" + f.brand_id);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const set = (key: number, p: Partial<{ label: string; url: string }>) => setRows(rows.map((r) => (r.key === key ? { ...r, ...p } : r)));
  // «tienda.pe» es lo que la gente escribe; la API exige la dirección completa.
  const full = (u: string) => (/^(https:|mailto:|tel:)/i.test(u.trim()) ? u.trim() : /^http:/i.test(u.trim()) ? u.trim().replace(/^http:/i, "https:") : "https://" + u.trim());
  async function save() {
    const use = f.mode === "redirect" ? rows.slice(0, 1) : rows;
    if (use.some((r) => !r.url.trim())) return setError("Escribe a dónde lleva cada destino.");
    setBusy(true); setError("");
    try {
      await api(start ? `/smartlinks/${start.id}` : "/smartlinks", { method: start ? "PUT" : "POST", body: { ...f, title: f.title.trim(), description: f.description.trim() || null, slug: f.slug.trim() || null, campaign_id: f.campaign_id || null, status: start?.status ?? "published", buttons: use.map((r) => ({ ...(r.id ? { id: r.id } : {}), label: r.label.trim() || f.title.trim().slice(0, 80), url: full(r.url) })) } });
      onDone();
    } catch (e) { setError(e instanceof ApiError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : "Ocurrió un error."); setBusy(false); }
  }
  return (
    <Modal title={start ? "Editar enlace" : "Crear enlace"} onClose={onClose} wide><form className="sl-form" onSubmit={(e) => { e.preventDefault(); void save(); }}>
      <div className="ed-modes sl-modes" role="radiogroup" aria-label="Tipo de enlace">{([["redirect", "link", "Enlace corto", "Lleva directo a un destino."], ["page", "phone", "Página de enlaces", "Reúne varios botones para la biografía."]] as const).map(([m, i, l, t]) => <label key={m}><input type="radio" className="sr-only" name="sl-m" checked={f.mode === m} onChange={() => setF({ ...f, mode: m })} /><Icon name={i} size={20} /><b>{l}</b><small>{t}</small></label>)}</div>
      <div className="row2"><Field label="Nombre" id="sl-t"><input className="input" id="sl-t" maxLength={120} value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} placeholder="Carta de verano" /></Field>
        <Field label="Marca" id="sl-b"><select className="select" id="sl-b" value={f.brand_id} disabled={!!start} onChange={(e) => setF({ ...f, brand_id: e.target.value, campaign_id: "" })}>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Field></div>
      {f.mode === "page" && <Field label="Descripción (opcional)" id="sl-d"><input className="input" id="sl-d" maxLength={300} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} /></Field>}
      {f.mode === "redirect" ? <Field label="Destino" id="sl-u0"><input className="input" id="sl-u0" inputMode="url" value={rows[0]!.url} onChange={(e) => set(rows[0]!.key, { url: e.target.value })} placeholder="https://tu-tienda.pe/verano" /></Field> : (
        <fieldset className="sl-btns"><legend>Botones</legend>{rows.map((r, i) => <div key={r.key}><input className="input" aria-label={`Texto del botón ${i + 1}`} maxLength={80} placeholder="Reserva tu mesa" value={r.label} onChange={(e) => set(r.key, { label: e.target.value })} /><input className="input" aria-label={`Destino del botón ${i + 1}`} inputMode="url" placeholder="https://…" value={r.url} onChange={(e) => set(r.key, { url: e.target.value })} />
          <button type="button" className="iconbtn" aria-label={`Subir botón ${i + 1}`} disabled={i === 0} onClick={() => { const n = [...rows]; [n[i - 1], n[i]] = [n[i]!, n[i - 1]!]; setRows(n); }}><span className="up-ic"><Icon name="down" size={16} /></span></button><button type="button" className="iconbtn" aria-label={`Quitar botón ${i + 1}`} disabled={rows.length === 1} onClick={() => setRows(rows.filter((x) => x.key !== r.key))}><Icon name="x" size={16} /></button></div>)}
          {rows.length < 20 && <button type="button" className="btn small" onClick={() => setRows([...rows, { key: Math.max(...rows.map((r) => r.key)) + 1, label: "", url: "" }])}><Icon name="plus" size={14} />Agregar botón</button>}</fieldset>)}
      <div className="row2"><Field label="Dirección (opcional)" id="sl-s" hint={`${host(base)}/${f.slug || "se crea sola"}`}><input className="input" id="sl-s" maxLength={40} value={f.slug} onChange={(e) => setF({ ...f, slug: e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, "-") })} /></Field>
        <Field label="Campaña (opcional)" id="sl-c"><select className="select" id="sl-c" value={f.campaign_id} onChange={(e) => setF({ ...f, campaign_id: e.target.value })}><option value="">Sin campaña</option>{(camps.data?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field></div>
      <label className="check"><input type="checkbox" checked={f.utm} onChange={(e) => setF({ ...f, utm: e.target.checked })} /> Agregar etiquetas de campaña (UTM) para verlo en Google Analytics</label>
      {error && <p className="notice bad" role="alert">{error}</p>}
      <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>{busy ? "Guardando…" : start ? "Guardar cambios" : "Crear enlace"}</button></div>
    </form></Modal>
  );
}
