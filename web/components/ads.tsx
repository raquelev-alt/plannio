"use client";

import Link from "next/link";
import { useState } from "react";
import { BrandSelect, useBrand } from "./brand-select";
import { Series } from "./charts";
import { Kpi, Panel, Period } from "./kit";
import { useSession } from "./session";
import { PageHead } from "./shell";
import { Confirm, DemoFlag, Empty, Field, Icon, Load, Modal, useAction, useApi, useToast } from "./ui";
import { ApiError, api } from "@/lib/api";
import { compact, date, dateTime, num } from "@/lib/format";

type Account = { id: string; brand_id: string; brand_name: string; name: string; currency: string; social_account_id: string; status: string; last_synced_at: string | null; last_error: string | null; is_sample: boolean; missing: { label: string }[]; can_operate: boolean };
type Campaign = { id: string; ad_account_id: string; brand_name: string; name: string; objective: string | null; status: string; daily_budget: number | null; lifetime_budget: number | null; currency: string; start_on: string | null; end_on: string | null; spend: number; impressions: number; clicks: number; conversions: number | null };
type Data = { accounts: Account[]; campaigns: Campaign[]; totals: { currency: string; spend: number; impressions: number; clicks: number; conversions: number | null }[]; series: { day: string; currency: string; spend: number; clicks: number }[]; objectives: Record<string, string>; plan_operates: boolean; configured: boolean; demo_data: boolean; actions: { id: string; action: string; outcome: string; error: string | null; campaign: string | null; acted_at: string; author: string | null }[] };
const NAME = { meta_ads: "Meta Ads", google_ads: "Google Ads" };
export const money = (v: number | null, cur: string) => (v === null ? "—" : new Intl.NumberFormat("es-PE", { style: "currency", currency: cur, currencyDisplay: "narrowSymbol" }).format(v));
const ON = ["ACTIVE", "ENABLED"];
const STATE: Record<string, [string, string]> = { ACTIVE: ["Activa", "good"], ENABLED: ["Activa", "good"], PAUSED: ["En pausa", "neutral"], ARCHIVED: ["Archivada", "neutral"], DELETED: ["Eliminada", "neutral"], REMOVED: ["Eliminada", "neutral"], IN_PROCESS: ["En proceso", "warn"], WITH_ISSUES: ["Con problemas", "bad"], CAMPAIGN_PAUSED: ["En pausa", "neutral"] };
const DID: Record<string, string> = { create_ad: "Creó la campaña", change_budget: "Cambió el presupuesto de", activate: "Activó", pause: "Pausó" };

/** ADS-01 a ADS-03 · Campañas de una plataforma: resultados diarios y operación cuando el permiso, el plan y el rol lo permiten. */
export function Ads({ platform }: { platform: "meta_ads" | "google_ads" }) {
  const { can } = useSession();
  const { brands, id: brand, choose, q: bq } = useBrand(true);
  const [days, setDays] = useState(30);
  const q = useApi<Data>(brand ? `/ads/${platform}?days=${days}${brand === "all" ? "" : `&brand_id=${brand}`}` : null);
  const { run, busy } = useAction();
  const toast = useToast();
  const [make, setMake] = useState(false);
  const [budget, setBudget] = useState<Campaign | null>(null);
  const [flip, setFlip] = useState<Campaign | null>(null);
  const [money$, setMoney] = useState("");
  const name = NAME[platform];
  // La plataforma responde con su propio mensaje (éxito o motivo exacto del rechazo).
  const act = (path: string, method: string, body?: unknown) => run(async () => { const r = await api<{ message?: string }>(path, { method, body }); q.reload(); if (r.message) toast(r.message); });
  const connect = "/app/conexiones" + (brand && brand !== "all" ? "?marca=" + brand : "");
  return (
    <>
      <PageHead title={name} text="Campañas, gasto y resultados de las cuentas publicitarias que autorizaste.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} all />}<Period value={days} onChange={setDays} />
        {q.data?.accounts.some((a) => a.can_operate) && <button className="btn primary" onClick={() => setMake(true)}><Icon name="plus" size={16} />Crear campaña</button>}
      </PageHead>
      <Load q={bq} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no tienes marcas" text="Crea una marca para conectar su cuenta publicitaria." /> : null)}>{() => <Load q={q} empty={(d) => (d.accounts.length === 0 ? <Empty title={`Conecta una cuenta de ${name}`} text={d.configured ? "Autoriza la cuenta publicitaria de la marca para ver sus campañas, su gasto y sus resultados." : `Falta activar la aplicación oficial de ${platform === "meta_ads" ? "Meta" : "Google"}. Quien administra Plannio debe cargar sus claves en la Consola, en Integraciones.`} action={can("connections.manage") && d.configured ? <Link className="btn primary" href={connect}>Ir a Conexiones</Link> : undefined} /> : null)}>
        {(d) => {
          const cur = d.totals.find((t) => t.currency === money$)?.currency ?? d.totals[0]?.currency, t = d.totals.find((x) => x.currency === cur), problems = d.accounts.filter((a) => a.last_error || a.missing.length > 0);
          return (
            <div className="stack">
              {d.demo_data && <p className="notice"><DemoFlag>Cuentas de ejemplo</DemoFlag><span>Hay cuentas publicitarias de ejemplo. No representan gasto real ni se pueden operar.</span></p>}
              {problems.map((a) => <p className="notice warn" key={a.id}><Icon name="alert" size={20} /><span><b>{a.name}.</b> {a.last_error ?? `Falta permiso para ${a.missing.map((m) => m.label.toLowerCase()).join(" y ")}.`} <Link href={"/app/conexiones?marca=" + a.brand_id}>Revisar conexión</Link></span></p>)}
              {d.totals.length > 1 && <div className="seg" role="group" aria-label="Moneda">{d.totals.map((x) => <button key={x.currency} aria-pressed={cur === x.currency} onClick={() => setMoney(x.currency)}>{x.currency}</button>)}</div>}
              {t && cur ? (
                <><div className="kpis"><Kpi label="Gasto" icon="card" value={money(t.spend, cur)} /><Kpi label="Impresiones" icon="eye" value={t.impressions} /><Kpi label="Clics" icon="target" value={t.clicks}><span className="faint">{t.impressions ? `Tasa de clics: ${num((t.clicks / t.impressions) * 100, 2)}%` : ""}</span></Kpi><Kpi label="Conversiones" icon="flag" value={t.conversions}><span className="faint">{t.conversions ? `${money(t.spend / t.conversions, cur)} por conversión` : "Sin conversiones medidas"}</span></Kpi></div>
                  <Panel title="Gasto por día"><Series name="Gasto" format={(v) => money(v, cur)} rows={d.series.filter((s) => s.currency === cur).map((s) => ({ day: s.day.slice(0, 10), value: s.spend }))} /></Panel></>
              ) : <p className="notice"><Icon name="clock" size={20} /><span>Aún no hay resultados en este periodo. Se actualizan solos cada cuatro horas.</span></p>}
              <Panel title={`${d.campaigns.length} ${d.campaigns.length === 1 ? "campaña" : "campañas"}`}>
                {d.campaigns.length === 0 ? <p className="muted no-data">Estas cuentas no tienen campañas todavía.</p> : (
                  <div className="table-wrap" tabIndex={0} role="region" aria-label="Campañas"><table><thead><tr><th>Campaña</th><th>Estado</th><th className="r">Presupuesto</th><th className="r">Gasto</th><th className="r">Impresiones</th><th className="r">Clics</th><th className="r">Conversiones</th><th><span className="sr-only">Acciones</span></th></tr></thead>
                    <tbody>{d.campaigns.map((c) => {
                      const acc = d.accounts.find((a) => a.id === c.ad_account_id), [label, tone] = STATE[c.status] ?? [c.status, "neutral"];
                      return <tr key={c.id}><td><b>{c.name}</b><br /><small className="faint">{[c.brand_name, d.objectives[c.objective ?? ""], c.end_on && `hasta el ${date(c.end_on + "T12:00:00-05:00")}`].filter(Boolean).join(", ")}</small></td><td><span className={"pill " + tone}><span className="dot" />{label}</span></td>
                        <td className="r num">{c.daily_budget !== null ? <>{money(c.daily_budget, c.currency)}<br /><small className="faint">por día</small></> : c.lifetime_budget !== null ? <>{money(c.lifetime_budget, c.currency)}<br /><small className="faint">en total</small></> : "—"}</td><td className="r num">{money(c.spend, c.currency)}</td><td className="r num">{compact(c.impressions)}</td><td className="r num">{compact(c.clicks)}</td><td className="r num">{num(c.conversions)}</td>
                        <td className="r">{acc?.can_operate && ["ACTIVE", "ENABLED", "PAUSED"].includes(c.status) && <div className="row-actions" style={{ justifyContent: "flex-end", flexWrap: "nowrap" }}><button className="btn small" disabled={busy} onClick={() => setFlip(c)}>{ON.includes(c.status) ? "Pausar" : "Activar"}<span className="sr-only"> {c.name}</span></button>{c.daily_budget !== null && <button className="btn small" onClick={() => setBudget(c)}>Presupuesto<span className="sr-only"> de {c.name}</span></button>}</div>}</td></tr>;
                    })}</tbody></table></div>)}
                {!d.plan_operates && <p className="fhint">Tu plan incluye ver resultados. Crear y editar campañas está disponible desde el plan Agencia.</p>}
              </Panel>
              <div className="grid cols-2">
                <Panel title="Cuentas publicitarias"><ul className="plain">{d.accounts.map((a) => <li key={a.id}><div><b>{a.name}</b><br /><small className="faint">{a.brand_name}, {a.currency}. {a.is_sample ? "Cuenta de ejemplo" : a.last_synced_at ? `Actualizada ${dateTime(a.last_synced_at)}` : "Aún sin sincronizar"}</small></div>{!a.is_sample && <button className="btn small" disabled={busy} onClick={() => void act(`/ads/accounts/${a.id}/sync`, "POST")}><Icon name="refresh" size={14} />Sincronizar<span className="sr-only"> {a.name}</span></button>}</li>)}</ul></Panel>
                {d.actions.length > 0 && <Panel title="Cambios hechos desde Plannio"><ul className="plain">{d.actions.map((x) => <li key={x.id}><div>{x.author ?? "Alguien del equipo"}: {(DID[x.action] ?? x.action).toLowerCase()} <b>{x.campaign}</b><br /><small className={x.error ? "late" : "faint"}>{x.error ?? dateTime(x.acted_at)}</small></div></li>)}</ul></Panel>}
              </div>
              {make && <Make d={d} onClose={() => setMake(false)} onDone={(m) => { setMake(false); q.reload(); toast(m); }} />}
              {budget && <Budget c={budget} busy={busy} onClose={() => setBudget(null)} onSave={async (v) => { if (await act(`/ads/campaigns/${budget.id}`, "PUT", { daily_budget: v })) setBudget(null); }} />}
              {flip && <Confirm title={ON.includes(flip.status) ? `Pausar «${flip.name}»` : `Activar «${flip.name}»`} text={ON.includes(flip.status) ? `Dejará de mostrarse y de gastar en ${name}. Puedes activarla de nuevo cuando quieras.` : `Empezará a mostrarse en ${name} y a gastar dinero real${flip.daily_budget !== null ? `, hasta ${money(flip.daily_budget, flip.currency)} por día` : ""}.`} action={ON.includes(flip.status) ? "Pausar" : "Activar y gastar"} busy={busy} onClose={() => setFlip(null)} onConfirm={async () => { if (await act(`/ads/campaigns/${flip.id}`, "PUT", { active: !ON.includes(flip.status) })) setFlip(null); }} />}
            </div>
          );
        }}
      </Load>}</Load>
    </>
  );
}

function Make({ d, onClose, onDone }: { d: Data; onClose: () => void; onDone: (m: string) => void }) {
  const own = d.accounts.filter((a) => a.can_operate), goals = Object.entries(d.objectives);
  const [f, setF] = useState({ account: own[0]!.id, name: "", objective: goals[0]?.[0] ?? "", budget: "" });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const acc = own.find((a) => a.id === f.account)!;
  async function save() {
    setBusy(true); setError("");
    try { onDone((await api<{ message: string }>(`/ads/accounts/${f.account}/campaigns`, { body: { name: f.name.trim(), objective: f.objective, daily_budget: Number(f.budget) } })).message); }
    catch (e) { setError(e instanceof ApiError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : "Ocurrió un error."); setBusy(false); }
  }
  return (
    <Modal title="Crear campaña" onClose={onClose}><form onSubmit={(e) => { e.preventDefault(); void save(); }}>
      <Field label="Cuenta publicitaria" id="ad-a"><select className="select" id="ad-a" value={f.account} onChange={(e) => setF({ ...f, account: e.target.value })}>{own.map((a) => <option key={a.id} value={a.id}>{a.name} ({a.brand_name})</option>)}</select></Field>
      <Field label="Nombre de la campaña" id="ad-n"><input className="input" id="ad-n" maxLength={200} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} required /></Field>
      <div className="row2"><Field label="Objetivo" id="ad-o"><select className="select" id="ad-o" value={f.objective} onChange={(e) => setF({ ...f, objective: e.target.value })}>{goals.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></Field><Field label={`Presupuesto por día (${acc.currency})`} id="ad-b"><input className="input" id="ad-b" type="number" min={1} step="0.01" value={f.budget} onChange={(e) => setF({ ...f, budget: e.target.value })} required /></Field></div>
      <p className="fhint">Se crea en pausa y no gasta nada hasta que la actives. Los públicos y los anuncios se completan en la plataforma.</p>
      {error && <p className="notice bad" role="alert">{error}</p>}
      <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>{busy ? "Creando…" : "Crear en pausa"}</button></div>
    </form></Modal>
  );
}

function Budget({ c, busy, onClose, onSave }: { c: Campaign; busy: boolean; onClose: () => void; onSave: (v: number) => void }) {
  const [v, setV] = useState(String(c.daily_budget ?? ""));
  return (
    <Modal title={`Presupuesto de «${c.name}»`} onClose={onClose}><form onSubmit={(e) => { e.preventDefault(); onSave(Number(v)); }}>
      <Field label={`Presupuesto por día (${c.currency})`} id="bd-v" hint={`Hoy es ${money(c.daily_budget, c.currency)}. El cambio se aplica de inmediato en la plataforma.`}><input className="input" id="bd-v" type="number" min={1} step="0.01" value={v} onChange={(e) => setV(e.target.value)} required /></Field>
      <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy || Number(v) < 1}>Cambiar presupuesto</button></div>
    </form></Modal>
  );
}
