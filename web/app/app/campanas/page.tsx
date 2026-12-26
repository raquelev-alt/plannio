"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { Tabs } from "@/components/kit";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Empty, Field, Icon, Load, Modal, useAction, useApi } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { addDays, dayLabel, daysBetween, today } from "@/lib/calendar";

type Status = "planned" | "active" | "finished";
type Campaign = { id: string; brand_id: string; brand_name: string; name: string; objective: string | null; starts_on: string; ends_on: string; color: string | null; status: Status; items: number; published: number; scheduled: number; waiting: number };
const LABEL: Record<Status, [string, string]> = { planned: ["Por empezar", "neutral"], active: ["En curso", "good"], finished: ["Terminada", "ink"] };
const time = (c: Campaign) => {
  const now = today(), left = daysBetween(now, c.ends_on);
  if (c.status === "finished") return "Terminada";
  if (now < c.starts_on) return `Empieza en ${daysBetween(now, c.starts_on)} días`;
  return left < 0 ? "Pasó su fecha de cierre" : left === 0 ? "Termina hoy" : `Quedan ${left} días`;
};

// CRE-06 · Campañas: agrupan publicaciones de una marca bajo un objetivo y un periodo.
export default function Campanas() {
  const { can } = useSession();
  const { brands, id: brand, choose, q: bq } = useBrand(true);
  const q = useApi<{ data: Campaign[] }>(brand ? "/campaigns" + (brand !== "all" ? "?brand_id=" + brand : "") : null);
  const [tab, setTab] = useState<Status | "all">("all");
  const [edit, setEdit] = useState<Campaign | "new" | null>(null);
  const make = can("content.create") && brands.length > 0;
  return (
    <>
      <PageHead title="Campañas" text="Agrupa las publicaciones de un mismo objetivo y sigue su avance.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} all />}
        {make && <button className="btn primary" onClick={() => setEdit("new")}><Icon name="plus" />Nueva campaña</button>}
      </PageHead>
      <Load q={bq} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no tienes marcas" text="Una campaña pertenece a una marca. Crea la primera para empezar." /> : null)}>{() => <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no hay campañas" text="Crea una para reunir las publicaciones de un lanzamiento, una promoción o una fecha especial." action={make ? <button className="btn primary" onClick={() => setEdit("new")}>Crear una campaña</button> : undefined} /> : null)}>
        {(d) => {
          const n = (s: Status) => d.data.filter((c) => c.status === s).length, rows = d.data.filter((c) => tab === "all" || c.status === tab);
          return (
            <>
              <div className="bar-top"><Tabs label="Estado" value={tab} onChange={setTab} items={[["all", "Todas", d.data.length], ["active", "En curso", n("active")], ["planned", "Por empezar", n("planned")], ["finished", "Terminadas", n("finished")]]} /></div>
              {rows.length === 0 ? <Empty title="No hay campañas en este estado" text="Elige otro estado o crea una nueva." /> : (
                <div className="cp-grid">{rows.map((c) => {
                  const other = c.items - c.published - c.scheduled - c.waiting, parts: [number, string, string][] = [[c.published, c.published === 1 ? "publicada" : "publicadas", "pub"], [c.scheduled, c.scheduled === 1 ? "programada" : "programadas", "ok"], [c.waiting, "en aprobación", "wait"], [other, "en otro estado", "draft"]];
                  return (
                    <article className="cp" key={c.id} style={{ borderTopColor: c.color ?? "#3B5BFD" }}>
                      <header><div className="grow"><h2>{c.name}</h2><small>{c.brand_name}</small></div><span className={"pill " + LABEL[c.status][1]}><span className="dot" />{LABEL[c.status][0]}</span></header>
                      {c.objective && <p>{c.objective}</p>}
                      <div className="cp-when"><Icon name="cal" size={17} /><span>{dayLabel(c.starts_on)} al {dayLabel(c.ends_on)}</span><b>{time(c)}</b></div>
                      <div className="cp-prog"><b>{c.items === 0 ? "Sin publicaciones todavía" : `${c.published} de ${c.items} ${c.items === 1 ? "publicada" : "publicadas"}`}</b>
                        <div className="cp-bar" aria-hidden="true">{parts.filter((p) => p[0] > 0).map(([v, , t]) => <i key={t} className={"st-" + t} style={{ flexGrow: v }} />)}</div>
                        {c.items > 0 && <ul>{parts.filter((p) => p[0] > 0).map(([v, l, t]) => <li key={t} className={"st-" + t}><i />{v} {l}</li>)}</ul>}</div>
                      <footer><Link className="btn small" href={"/app/calendario?vista=lista&campana=" + c.id + "&fecha=" + (c.starts_on > today() ? c.starts_on : today())}>Ver publicaciones<span className="sr-only"> de {c.name}</span></Link>{can("content.create") && <button className="btn small ghost" onClick={() => setEdit(c)}>Editar<span className="sr-only"> {c.name}</span></button>}</footer>
                    </article>
                  );
                })}</div>
              )}
            </>
          );
        }}
      </Load>}</Load>
      {edit && <Form campaign={edit === "new" ? null : edit} brands={brands} brand={brand === "all" ? "" : brand} onClose={() => setEdit(null)} onDone={() => { setEdit(null); q.reload(); }} />}
    </>
  );
}

function Form({ campaign, brands, brand, onClose, onDone }: { campaign: Campaign | null; brands: { id: string; name: string }[]; brand: string; onClose: () => void; onDone: () => void }) {
  const { run, busy } = useAction();
  const [f, setF] = useState({ brand_id: campaign?.brand_id ?? brand, name: campaign?.name ?? "", objective: campaign?.objective ?? "", starts_on: campaign?.starts_on ?? today(), ends_on: campaign?.ends_on ?? addDays(today(), 14), color: campaign?.color ?? "#3B5BFD", status: campaign?.status ?? ("planned" as Status) });
  const [e1, setErr] = useState<Record<string, string>>({});
  async function save(e: FormEvent) {
    e.preventDefault();
    if (!f.brand_id) { setErr({ brand_id: "Elige la marca de la campaña." }); return; }
    const base = { name: f.name.trim(), starts_on: f.starts_on, ends_on: f.ends_on, color: f.color }, more = { ...base, objective: f.objective.trim() || null };
    try {
      if (campaign) await api("/campaigns/" + campaign.id, { method: "PUT", body: { ...more, status: f.status } });
      else { const c = await api<Campaign>("/campaigns", { body: { ...base, brand_id: f.brand_id } }); if (more.objective) await api("/campaigns/" + c.id, { method: "PUT", body: { ...more, status: c.status } }); }
      await run(async () => {}, campaign ? "Campaña guardada" : `«${base.name}» se creó`);
      onDone();
    } catch (err) { const a = err instanceof ApiError ? err : null, by = Object.fromEntries(["name", "starts_on", "ends_on"].map((k) => [k, a?.first(k) ?? ""])); setErr(Object.values(by).some(Boolean) ? by : { name: a?.message ?? "Ocurrió un error." }); }
  }
  return (
    <Modal title={campaign ? "Editar campaña" : "Nueva campaña"} onClose={onClose}>
      <form onSubmit={save} noValidate>
        {!campaign && <Field label="Marca" id="cp-b" error={e1.brand_id}><select className="select" id="cp-b" value={f.brand_id} onChange={(e) => setF({ ...f, brand_id: e.target.value })}><option value="">Elige una marca</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Field>}
        <Field label="Nombre" id="cp-n" error={e1.name}><input className="input" id="cp-n" value={f.name} maxLength={120} onChange={(e) => setF({ ...f, name: e.target.value })} /></Field>
        <Field label="Objetivo (opcional)" id="cp-o" hint="Qué quieres lograr, en una frase."><textarea className="input" id="cp-o" rows={2} maxLength={300} value={f.objective} onChange={(e) => setF({ ...f, objective: e.target.value })} /></Field>
        <div className="form-2"><Field label="Empieza" id="cp-s" error={e1.starts_on}><input className="input" id="cp-s" type="date" value={f.starts_on} onChange={(e) => setF({ ...f, starts_on: e.target.value })} /></Field><Field label="Termina" id="cp-e" error={e1.ends_on}><input className="input" id="cp-e" type="date" value={f.ends_on} onChange={(e) => setF({ ...f, ends_on: e.target.value })} /></Field></div>
        <div className="form-2">{campaign && <Field label="Estado" id="cp-st"><select className="select" id="cp-st" value={f.status} onChange={(e) => setF({ ...f, status: e.target.value as Status })}>{(Object.keys(LABEL) as Status[]).map((s) => <option key={s} value={s}>{LABEL[s][0]}</option>)}</select></Field>}<Field label="Color" id="cp-c"><input id="cp-c" type="color" value={f.color} onChange={(e) => setF({ ...f, color: e.target.value })} /></Field></div>
        <div className="actions"><button className="btn" type="button" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>{campaign ? "Guardar cambios" : "Crear campaña"}</button></div>
      </form>
    </Modal>
  );
}
