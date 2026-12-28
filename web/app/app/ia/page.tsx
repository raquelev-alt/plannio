"use client";

import Link from "next/link";
import { useState } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { Bars, Series } from "@/components/charts";
import { Panel } from "@/components/kit";
import { Delta } from "@/components/metrics";
import { PageHead } from "@/components/shell";
import { DemoFlag, Empty, Field, Icon, Load, Modal, useAction } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { date, dateTime, num } from "@/lib/format";
import { useLive } from "@/lib/use-live";

type Point = { title: string; detail: string };
type Metric = { clave: string; nombre: string; valor: number; anterior: number | null; variacion_pct: number | null; lectura: string };
type Post = { red: string; formato: string; texto: string; publicada: string; alcance: number | null; visualizaciones: number | null; interacciones: number | null };
type Snap = {
  periodo: { desde: string; hasta: string; dias: number }; origen: string; redes: string[]; publicaciones_medidas: number; evolucion_semanal: { semana: string; alcance: number | null; interacciones: number | null; visualizaciones: number | null }[];
  formatos: Record<string, { publicaciones: number; alcance_promedio: number | null; interacciones_promedio: number | null }>; mejores_horarios: { dia: string; franja: string; publicaciones: number; interacciones_promedio: number }[];
  mejores_publicaciones: Post[]; publicaciones_mas_bajas: Post[]; no_disponible: string[];
};
type A = {
  id: string; period_start: string; period_end: string; status: "queued" | "running" | "succeeded" | "failed"; summary: string | null; worked: Point[] | null; not_worked: Point[] | null; actions: (Point & { kind: string; priority: string })[] | null;
  relevant_metrics: Metric[] | null; metrics: Snap | null; data_origin: string | null; error?: string | null; model_name: string; input_tokens?: number | null; output_tokens?: number | null; cost_usd?: number | null; duration_ms: number | null; created_at: string; requested_by?: string | null;
};
type Data = { data: A[]; quota: { used: number; limit: number; source: string; renews_on: string }; ai: null | { ready: boolean; provider: string | null; model: string | null; verified_at: string | null; verified_ok: boolean | null }; data_origin: string | null; can: { analyze: boolean; set_limit: boolean }; demo: boolean };
const PROVIDER: Record<string, string> = { anthropic: "Claude", openai: "OpenAI" };
const PRIORITY: Record<string, [string, string]> = { alta: ["Prioridad alta", "bad"], media: ["Prioridad media", "warn"], baja: ["Prioridad baja", "neutral"] };
const range = (a: { period_start: string; period_end: string }) => `${date(a.period_start + "T12:00:00-05:00")} al ${date(a.period_end + "T12:00:00-05:00")}`;
const busyOf = (a?: A) => a?.status === "queued" || a?.status === "running";

// REP-03 · Análisis con IA de los resultados reales de una marca. El modelo solo recibe las métricas guardadas; las cifras se muestran desde la base, no desde su respuesta.
export default function Ia() {
  const { brands, id: brand, choose, q: bq } = useBrand();
  const path = brand ? `/brands/${brand}/analyses` : null;
  const [fast, setFast] = useState(false);
  const live = useLive<Data>(path, fast ? 3000 : 30_000), q = live.from === path ? live : { ...live, data: undefined, loading: !live.error };
  const waiting = q.data?.data.some(busyOf) ?? false;
  if (waiting !== fast) setFast(waiting);
  const [ask, setAsk] = useState(false);
  const [limit, setLimit] = useState(false);
  const [open, setOpen] = useState("");
  const name = brands.find((b) => b.id === brand)?.name ?? "";
  return (
    <>
      <PageHead title="Análisis con IA" text="Qué funcionó, qué no y qué conviene hacer, a partir de las métricas de cada marca.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={(v) => { choose(v); setOpen(""); }} />}
        {q.data?.can.analyze && <button className="btn primary" disabled={waiting || q.data.quota.used >= q.data.quota.limit || q.data.ai?.ready === false} onClick={() => setAsk(true)}><Icon name="spark" size={17} />Nuevo análisis</button>}
      </PageHead>
      <Load q={{ ...bq, data: bq.data }} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no tienes marcas" text="Crea una marca y conecta sus redes para analizar sus resultados." /> : null)}>{() => <Load q={{ ...q, reload: () => void q.reload() }}>
        {(d) => {
          const cur = d.data.find((a) => a.id === open) ?? d.data[0];
          return (
            <div className="stack">
              <div className="quota ia-q">
                <div className="grow"><b>{d.quota.used} de {d.quota.limit} análisis usados este mes</b><div className="meter" role="img" aria-label={`${d.quota.used} de ${d.quota.limit}`}>{Array.from({ length: Math.min(d.quota.limit, 30) }, (_, i) => <i key={i} className={i < d.quota.used ? "on" : ""} />)}</div><small>Se renuevan el {date(d.quota.renews_on + "T12:00:00-05:00")}</small></div>
                {d.ai && <p><Icon name={d.ai.ready ? "check" : "alert"} size={18} /><span>{d.ai.ready ? <>Conectada con <b>{PROVIDER[d.ai.provider ?? ""] ?? d.ai.provider}</b>, modelo {d.ai.model}.{d.ai.verified_ok ? ` Verificada el ${date(d.ai.verified_at)}.` : " La clave aún no se ha verificado."}</> : <>La IA no está conectada. Falta la clave de Claude o de OpenAI, que se carga en la Consola, en Integraciones.</>}</span></p>}
                {d.can.set_limit && <button className="btn small" onClick={() => setLimit(true)}>Cambiar límite</button>}
              </div>
              {d.data_origin === "demo" && <p className="notice warn"><Icon name="alert" size={20} /><span>{name} solo tiene cuentas de ejemplo. Conecta sus redes reales en <Link href={"/app/conexiones?marca=" + brand}>Conexiones</Link> para analizar resultados propios.</span></p>}
              {!cur ? <Empty title="Aún no hay análisis" text={d.can.analyze ? "Cuando generes el primero, verás aquí el resumen, los indicadores y las recomendaciones." : "Cuando la agencia genere uno, aparecerá aquí."} /> : (
                <div className="ia">
                  <nav className="ia-hist" aria-label="Historial de análisis"><h2>Historial</h2><ul>{d.data.map((a) => <li key={a.id}><button aria-current={a.id === cur.id ? "true" : undefined} onClick={() => setOpen(a.id)}><b>{range(a)}</b><small>{busyOf(a) ? "En proceso" : a.status === "failed" ? "No se completó" : `Generado el ${date(a.created_at)}`}</small></button></li>)}</ul></nav>
                  <Report key={cur.id} a={cur} brand={name} />
                </div>
              )}
              {ask && <Ask brand={brand} name={name} data={d} onClose={() => setAsk(false)} onDone={(id) => { setAsk(false); setOpen(id); void q.reload(); }} />}
              {limit && <Limit brand={brand} name={name} quota={d.quota} onClose={() => setLimit(false)} onDone={() => { setLimit(false); void q.reload(); }} />}
            </div>
          );
        }}
      </Load>}</Load>
    </>
  );
}

function Report({ a, brand }: { a: A; brand: string }) {
  const [what, setWhat] = useState<"interacciones" | "alcance" | "visualizaciones">("interacciones");
  if (busyOf(a)) return <section className="panel ia-wait" role="status"><Icon name="spark" size={30} /><h2>Analizando {range(a)}</h2><p>La IA está leyendo las métricas de {brand}. Suele tardar menos de dos minutos. Puedes seguir trabajando: el resultado queda guardado aquí.</p></section>;
  if (a.status === "failed") return <section className="panel ia-wait bad" role="alert"><Icon name="alert" size={30} /><h2>El análisis no se completó</h2><p>{a.error ?? "Ocurrió un problema con el proveedor de IA."} No se descontó de tu límite mensual.</p></section>;
  const m = a.metrics, weekly = m?.evolucion_semanal ?? [], f = m?.formatos ?? {}, has = (k: typeof what) => weekly.some((w) => w[k] !== null);
  const shown = has(what) ? what : (["interacciones", "alcance", "visualizaciones"] as const).find(has);
  return (
    <article className="ia-main">
      <section className="panel ai">
        <div className="panel-h"><h2 className="grow">{range(a)}</h2>{a.data_origin && a.data_origin !== "real" && <DemoFlag>{a.data_origin === "mixto" ? "Incluye cuentas de ejemplo" : "Cuentas de ejemplo"}</DemoFlag>}</div>
        <p className="ai-sum">{a.summary}</p>
        {a.relevant_metrics && a.relevant_metrics.length > 0 && <ul className="ia-kpis">{a.relevant_metrics.map((x) => <li key={x.clave}><span>{x.nombre}</span><b>{num(x.valor)}</b>{x.variacion_pct !== null && <Delta v={x.variacion_pct} />}<p>{x.lectura}</p></li>)}</ul>}
        <div className="grid cols-2">
          <div className="ai-box good"><h3><Icon name="check" size={17} />Lo que funcionó</h3><Points rows={a.worked} /></div>
          <div className="ai-box bad"><h3><Icon name="alert" size={17} />Lo que no funcionó</h3><Points rows={a.not_worked} /></div>
        </div>
      </section>
      {a.actions && a.actions.length > 0 && <Panel title="Qué conviene hacer"><ol className="ia-do">{a.actions.map((x, i) => <li key={i}><div><b>{x.title}</b>{PRIORITY[x.priority] && <span className={"pill " + PRIORITY[x.priority]![1]}>{PRIORITY[x.priority]![0]}</span>}<p>{x.detail}</p></div></li>)}</ol></Panel>}
      {m && (
        <>
          <div className="grid cols-2">
            {shown && <Panel title="Evolución por semana" action={<div className="seg" role="group" aria-label="Indicador">{(["interacciones", "alcance", "visualizaciones"] as const).filter(has).map((k) => <button key={k} aria-pressed={shown === k} onClick={() => setWhat(k)}>{k[0]!.toUpperCase() + k.slice(1)}</button>)}</div>}><Series name={`${shown} por semana`} rows={weekly.map((w) => ({ day: w.semana, value: w[shown] }))} /></Panel>}
            {Object.keys(f).length > 0 && <Panel title="Fotos y videos"><Bars rows={Object.entries(f).map(([k, v]) => ({ key: k, name: k === "videos" ? "Videos" : "Fotos y carruseles", value: v.interacciones_promedio, note: `Interacciones promedio en ${v.publicaciones} publicaciones${v.alcance_promedio === null ? "" : `. Alcance promedio: ${num(v.alcance_promedio)}`}` }))} /></Panel>}
            {m.mejores_horarios.length > 0 && <Panel title="Mejores horarios"><ul className="plain">{m.mejores_horarios.map((h) => <li key={h.dia + h.franja}><div><b className="cap">{h.dia}</b>, {h.franja}<br /><small className="faint">{h.publicaciones} publicaciones medidas</small></div><b className="num">{num(h.interacciones_promedio)}</b></li>)}</ul><p className="fhint">Interacciones promedio por publicación en los últimos 90 días.</p></Panel>}
            {m.no_disponible.length > 0 && <Panel title="Datos que no están disponibles"><ul className="ia-miss">{m.no_disponible.map((x) => <li key={x}>{x}</li>)}</ul><p className="fhint">La IA recibe esta lista para no sacar conclusiones sobre datos que faltan.</p></Panel>}
          </div>
          {m.mejores_publicaciones.length > 0 && <Panel title="Publicaciones con más interacciones"><Posts rows={m.mejores_publicaciones} /></Panel>}
          {m.publicaciones_mas_bajas.length > 0 && <Panel title="Publicaciones con menos interacciones"><Posts rows={m.publicaciones_mas_bajas} /></Panel>}
        </>
      )}
      <p className="ia-foot">Escrito por {a.model_name}{a.requested_by && ` a pedido de ${a.requested_by}`}, {dateTime(a.created_at)}.{a.input_tokens != null && ` Consumo: ${num(a.input_tokens)} tokens de entrada y ${num(a.output_tokens)} de salida${a.cost_usd != null ? `, US$ ${num(a.cost_usd, 4)}` : ""}.`} La IA puede equivocarse: revisa sus recomendaciones antes de aplicarlas.</p>
    </article>
  );
}

const Points = ({ rows }: { rows: Point[] | null }) => (!rows || rows.length === 0 ? <p className="muted">No hay datos suficientes para afirmarlo.</p> : <ul>{rows.map((p, i) => <li key={i}><b>{p.title}</b>{p.detail && <span>{p.detail}</span>}</li>)}</ul>);
const Posts = ({ rows }: { rows: Post[] }) => (
  <div className="table-wrap" tabIndex={0} role="region" aria-label="Publicaciones"><table><thead><tr><th>Publicación</th><th>Red</th><th className="r">Alcance</th><th className="r">Interacciones</th></tr></thead>
    <tbody>{rows.map((p, i) => <tr key={i}><td className="ia-post"><b>{p.texto || "Sin texto"}</b><br /><small className="faint">{dateTime(p.publicada.replace(" ", "T") + ":00-05:00")}</small></td><td>{p.red}</td><td className="r num">{num(p.alcance)}</td><td className="r num">{num(p.interacciones)}</td></tr>)}</tbody></table></div>
);

function Ask({ brand, name, data, onClose, onDone }: { brand: string; name: string; data: Data; onClose: () => void; onDone: (id: string) => void }) {
  const [days, setDays] = useState<number | "own">(30);
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [sample, setSample] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const left = data.quota.limit - data.quota.used;
  async function send() {
    if (days === "own" && (!from || !to)) return setError("Elige la fecha inicial y la final.");
    setBusy(true); setError("");
    try { onDone((await api<{ id: string }>(`/brands/${brand}/analyses`, { body: { ...(days === "own" ? { from, to } : { days }), include_samples: sample } })).id); }
    catch (e) { setError(e instanceof ApiError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : "Ocurrió un error."); setBusy(false); }
  }
  return (
    <Modal title={`Analizar ${name}`} onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); void send(); }}>
        <fieldset className="ia-days"><legend>Periodo</legend>{([[7, "7 días"], [14, "14 días"], [30, "30 días"], [90, "90 días"], ["own", "Otras fechas"]] as const).map(([v, l]) => <label key={v}><input type="radio" className="sr-only" name="ia-d" checked={days === v} onChange={() => setDays(v)} />{l}</label>)}</fieldset>
        {days === "own" && <div className="row2"><Field label="Desde" id="ia-f"><input className="input" type="date" id="ia-f" value={from} onChange={(e) => setFrom(e.target.value)} /></Field><Field label="Hasta" id="ia-t"><input className="input" type="date" id="ia-t" min={from} value={to} onChange={(e) => setTo(e.target.value)} /></Field></div>}
        {data.data_origin !== "real" && data.data_origin !== null && !data.demo && <label className="check"><input type="checkbox" checked={sample} onChange={(e) => setSample(e.target.checked)} /> Incluir las cuentas de ejemplo, para ver cómo funciona. El resultado quedará rotulado.</label>}
        <p className="fhint">Usa 1 de los {left} {left === 1 ? "análisis que queda" : "análisis que quedan"} este mes. Solo se envían métricas y textos de publicaciones de esta marca a {PROVIDER[data.ai?.provider ?? ""] ?? "la IA"}.</p>
        {error && <p className="notice bad" role="alert">{error}</p>}
        <div className="actions"><button className="btn" type="button" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>{busy ? "Enviando…" : "Analizar"}</button></div>
      </form>
    </Modal>
  );
}

function Limit({ brand, name, quota, onClose, onDone }: { brand: string; name: string; quota: Data["quota"]; onClose: () => void; onDone: () => void }) {
  const [v, setV] = useState(quota.source === "marca" ? String(quota.limit) : "");
  const { run, busy } = useAction();
  return (
    <Modal title={`Límite mensual de ${name}`} onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); void run(() => api(`/brands/${brand}/ai-limit`, { method: "PUT", body: { monthly_limit: v.trim() === "" ? null : Number(v) } }), "Límite guardado").then((ok) => ok && onDone()); }}>
        <Field label="Análisis por mes" id="ia-l" hint="Déjalo vacío para usar el límite de tu plan. No puede superar lo que incluye el plan."><input className="input" id="ia-l" type="number" min={0} max={200} value={v} onChange={(e) => setV(e.target.value)} /></Field>
        <div className="actions"><button className="btn" type="button" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>Guardar</button></div>
      </form>
    </Modal>
  );
}
