"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useMemo, useRef, useState } from "react";
import { useSession } from "@/components/session";
import { Confirm, DemoFlag, ErrorState, Field, Icon, Modal, Pill, Plat, useApi, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { addDays, dayLabel, daysBetween, dow, today, toInstant, type CalendarDate } from "@/lib/calendar";
import { PLATFORM, num } from "@/lib/format";
import { MediaPanel } from "./media";
import { CTAS, PRIVACY, mediaWarnings, payload, problem, textFor, type Account, type Draft, type Format, type Mode, type TikTok } from "./model";
import { PreviewPanel } from "./preview";

type Brand = { id: string; name: string; color: string | null; timezone: string };
type Conn = { accounts: Account[]; formats: Format[]; groups: { demo: boolean }[] };
const DAYS = ["lunes", "martes", "miércoles", "jueves", "viernes", "sábado", "domingo"];
const NAMES = Object.fromEntries(Object.entries(PLATFORM).map(([k, v]) => [k, v[2]]));
/** El formato más común de cada red va por defecto; la lista de la API viene en orden alfabético. */
const firstFormat = (all: Format[], net: string) => { const own = all.filter((f) => f.platform_code === net); return (own.find((f) => ["feed", "li_post", "yt_video", "gbp_update"].includes(f.format)) ?? own[0]!).format; };
const FIRST_COMMENT = ["instagram", "facebook", "linkedin", "youtube"];

export function Editor({ start, brands, past }: { start: Draft; brands: Brand[]; past: boolean }) {
  const { can } = useSession();
  const router = useRouter();
  const toast = useToast();
  const [d, setD] = useState(start);
  const [tab, setTab] = useState("base");
  const [pv, setPv] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState<"" | "save" | "ai">("");
  const [ask, setAsk] = useState<null | "now" | "leave" | "campaign" | "tags">(null);
  const [dirty, setDirty] = useState(false);
  const area = useRef<HTMLTextAreaElement>(null);
  const up = (patch: Partial<Draft>) => { setD((s) => ({ ...s, ...patch })); setDirty(true); setError(""); };
  const brand = brands.find((b) => b.id === d.brand)!;
  const connPath = `/brands/${d.brand}/connections`, connQ = useApi<Conn>(connPath);
  // Al cambiar de marca, las cuentas de la anterior no se pueden usar ni un instante.
  const conn = connQ.from === connPath ? connQ : { ...connQ, data: undefined, loading: !connQ.error };
  const info = useApi<{ hashtag_sets: { id: string; name: string; tags: string[] }[] }>("/brands/" + d.brand);
  const camps = useApi<{ data: { id: string; name: string }[] }>("/campaigns?brand_id=" + d.brand);
  const best = useApi<{ data: { weekday: number; hour: number }[]; demo: boolean }>(`/brands/${d.brand}/best-times`);
  const near = useApi<{ data: CalendarDate[] }>(d.date ? `/calendar/dates?from=${d.date}&to=${addDays(d.date, 6)}&brand_id=${d.brand}` : null);

  const usable = useMemo(() => (conn.data?.accounts ?? []).filter((a) => a.status !== "revoked" && conn.data!.formats.some((f) => f.platform_code === a.platform_code && f.supports_publish)), [conn.data]);
  const formatsOf = (a: Account) => conn.data?.formats.filter((f) => f.platform_code === a.platform_code) ?? [];
  const chosen = usable.filter((a) => d.accounts.includes(a.id));
  const limits = Object.fromEntries((conn.data?.formats ?? []).map((f) => [f.platform_code, f.text_limit]));
  const label = (a: Account) => (usable.filter((x) => x.platform_code === a.platform_code).length > 1 ? `${NAMES[a.platform_code]} · ${a.display_name}` : NAMES[a.platform_code] ?? a.platform_code);
  const has = (p: string) => chosen.some((a) => a.platform_code === p);
  const demo = conn.data?.groups.some((g) => g.demo) ?? false;
  const canSchedule = can("content.schedule");

  // Una publicación nueva empieza con Instagram y Facebook, como en el prototipo.
  const ready = useRef<string | null>(start.id ? start.brand : null);
  useEffect(() => {
    if (!conn.data || conn.loading || ready.current === d.brand) return;
    ready.current = d.brand;
    const pick = usable.filter((a) => ["instagram", "facebook"].includes(a.platform_code)).filter((a, i, l) => l.findIndex((x) => x.platform_code === a.platform_code) === i);
    const accounts = pick.length > 0 ? pick : usable.filter((a) => a.platform_code !== "tiktok").slice(0, 1);
    setD((s) => ({ ...s, accounts: accounts.map((a) => a.id), formats: Object.fromEntries(accounts.map((a) => [a.id, firstFormat(conn.data!.formats, a.platform_code)])), texts: {} }));
    setPv(accounts[0]?.id ?? ""); setTab("base");
  }, [conn.data, conn.loading, d.brand, usable]);
  useEffect(() => {
    if (!dirty) return;
    const warn = (e: BeforeUnloadEvent) => e.preventDefault();
    window.addEventListener("beforeunload", warn);
    return () => window.removeEventListener("beforeunload", warn);
  }, [dirty]);

  function toggle(a: Account) {
    const on = d.accounts.includes(a.id);
    up({ accounts: on ? d.accounts.filter((x) => x !== a.id) : [...d.accounts, a.id], formats: { ...d.formats, [a.id]: d.formats[a.id] ?? firstFormat(conn.data!.formats, a.platform_code) } });
    if (on && tab === a.id) setTab("base");
    if (!on) setPv(a.id);
  }
  const own = tab !== "base" ? chosen.find((a) => a.id === tab) : undefined;
  const value = own ? textFor(d, own.id) : d.text;
  const write = (v: string) => (own ? up({ texts: { ...d.texts, [own.id]: v } }) : up({ text: v }));
  const count = [...value].length, limit = own ? limits[own.platform_code] : null;
  const addTag = (t: string) => { write(value + (value && !/\s$/.test(value) ? " " : "") + t); area.current?.focus(); };
  const tags = [...new Set((info.data?.hashtag_sets ?? []).flatMap((h) => h.tags))];
  const tt = (patch: Partial<TikTok>) => up({ tiktok: { ...d.tiktok, ...patch } });
  const top = best.data?.data[0];
  const close = near.data?.data.find((f) => daysBetween(d.date, f.date_on) >= 0 && daysBetween(d.date, f.date_on) <= 5);
  const warnings = mediaWarnings(d, chosen, NAMES);
  const main = d.mode === "now" ? "Publicar ahora" : d.mode === "draft" ? "Guardar borrador" : d.approval ? "Enviar a aprobación" : "Programar";

  function useBest() {
    if (!top) return;
    let day = addDays(today(brand.timezone), 1);
    while (dow(day) !== top.weekday - 1) day = addDays(day, 1);
    const hour = String(top.hour).padStart(2, "0") + ":00";
    up({ date: day, time: hour, same: true });
    toast(`Fecha puesta para el ${dayLabel(day)} a las ${hour}`);
  }
  async function adapt() {
    if (!d.text.trim()) { setTab("base"); return setError("Escribe primero el texto base para que la IA lo adapte."); }
    if (chosen.length === 0) return setError("Elige al menos una red.");
    setBusy("ai"); setError("");
    const before = { texts: d.texts, ai: d.ai };
    try {
      const r = await api<{ texts: Record<string, string>; demo: boolean }>("/content/adapt", { body: { brand_id: d.brand, text: d.text, platforms: [...new Set(chosen.map((a) => a.platform_code))] } });
      up({ texts: { ...d.texts, ...Object.fromEntries(chosen.filter((a) => r.texts[a.platform_code]).map((a) => [a.id, r.texts[a.platform_code]!])) }, ai: true });
      setTab(chosen[0]!.id); setPv(chosen[0]!.id);
      toast(`${r.demo ? "DEMO: textos de prueba" : "Textos adaptados"} para ${chosen.length} ${chosen.length === 1 ? "red" : "redes"}. Revísalos antes de publicar.`, { undo: () => up(before) });
    } catch (e) { setError(e instanceof ApiError ? e.message : "Ocurrió un error. Inténtalo de nuevo."); }
    finally { setBusy(""); }
  }
  async function save(as?: Mode) {
    const draft = as ? { ...d, mode: as } : d;
    const why = problem(draft, chosen, limits, NAMES, brand.timezone);
    if (why) return setError(why);
    if (draft.mode === "now" && ask !== "now") return setAsk("now");
    setAsk(null); setBusy("save"); setError("");
    try {
      const body = payload(draft, chosen, brand.timezone);
      const item = await api<{ id: string; status: string; lock_version: number }>(d.id ? "/content/" + d.id : "/content", { method: d.id ? "PUT" : "POST", body });
      // Desde aquí ya existe: si el paso siguiente falla, volver a intentar actualiza la misma publicación.
      setD((s) => ({ ...s, id: item.id, lock: item.lock_version, status: item.status }));
      let done = "Borrador guardado";
      if (draft.mode === "now") done = (await api<{ message: string }>(`/content/${item.id}/publish-now`, { method: "POST" })).message;
      else if (draft.mode === "schedule" && draft.approval) { await api(`/content/${item.id}/request-approval`, { method: "POST" }); done = "Enviada al cliente para aprobación"; }
      else if (draft.mode === "schedule") { await api(`/content/${item.id}/schedule`, { method: "POST" }); done = d.same ? `Programada para el ${dayLabel(d.date)} a las ${d.time}` : "Publicación programada"; }
      else if (item.status === "scheduled") done = "Cambios guardados. Sigue programada.";
      setDirty(false); toast(done); sessionStorage.setItem("pln_marca", d.brand);
      const day = draft.mode === "now" || !d.date ? today(brand.timezone) : d.same ? d.date : chosen.map((a) => d.per[a.id]?.date ?? d.date).sort()[0]!;
      router.push("/app/calendario?fecha=" + day);
    } catch (e) {
      if (e instanceof ApiError && d.id && e.status !== 409) void api<{ lock_version: number }>("/content/" + d.id).then((x) => setD((s) => ({ ...s, lock: x.lock_version }))).catch(() => {});
      setError(e instanceof ApiError ? e.message : "Ocurrió un error. Inténtalo de nuevo.");
    } finally { setBusy(""); }
  }

  return (
    <>
      <div className="page-head"><div className="grow"><Link href="/app/calendario" className="ed-back" onClick={(e) => { if (dirty) { e.preventDefault(); setAsk("leave"); } }}>‹ Calendario</Link><h1>{start.id ? "Editar publicación" : "Nueva publicación"}</h1><p>Arma la publicación una vez y ajústala para cada red.</p></div>{demo && <DemoFlag>DEMO · no publica en redes reales</DemoFlag>}{d.status && <Pill status={d.status} />}</div>
      {start.id && d.status !== "draft" && start.approval && <p className="notice warn" style={{ marginBottom: 16 }}>Al guardar cambios se anula la aprobación actual y habrá que volver a pedirla: el cliente aprueba exactamente lo que se publica.</p>}
      {past && <p className="notice" role="status" style={{ marginBottom: 16 }}>Ese día ya pasó, así que propusimos una fecha próxima. Puedes cambiarla más abajo.</p>}
      <form className="editor" onSubmit={(e) => { e.preventDefault(); void save(); }} noValidate>
        <div className="stack">
          <section className="panel"><div className="panel-h"><h2 className="grow">Marca y redes</h2></div>
            <Field label="Marca" id="ed-brand" hint={start.id ? "La marca no se cambia al editar. Usa «A otras marcas» para copiarla." : undefined}><select className="select" id="ed-brand" value={d.brand} disabled={!!start.id} onChange={(e) => up({ brand: e.target.value, accounts: [], media: [], campaign: "" })}>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Field>
            <div className="field"><span className="lbl" id="ed-nets">Publicar en</span>
              {conn.loading && !conn.data ? <div className="sk" style={{ height: 38 }} role="status" aria-label="Cargando cuentas" /> : conn.error ? <ErrorState message={conn.error.message} onRetry={connQ.reload} /> : usable.length === 0 ? <p className="notice">Esta marca no tiene cuentas donde publicar. <Link href="/app/conexiones">Conéctalas en Conexiones</Link>.</p>
                : <div className="toggles" role="group" aria-labelledby="ed-nets">{usable.map((a) => <button type="button" className="net-toggle" key={a.id} aria-pressed={d.accounts.includes(a.id)} onClick={() => toggle(a)} title={a.display_name}><Plat code={a.platform_code} small />{label(a)}</button>)}</div>}</div>
            <div className="row2">
              <Field label="Título interno (opcional)" id="ed-title" hint="Solo lo ve la agencia y el cliente. Si lo dejas vacío, se usa el inicio del texto."><input className="input" id="ed-title" maxLength={80} value={d.title} onChange={(e) => up({ title: e.target.value })} /></Field>
              <div className="field"><label htmlFor="ed-camp">Campaña</label><div className="ed-camp"><select className="select" id="ed-camp" value={d.campaign} onChange={(e) => up({ campaign: e.target.value })}><option value="">Sin campaña</option>{(camps.data?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select><button type="button" className="btn small" onClick={() => setAsk("campaign")}>Nueva</button></div></div>
            </div>
          </section>

          <MediaPanel key={d.brand} brand={d.brand} media={d.media} canUpload={can("media.import")} onChange={(media) => up({ media })} />

          <section className="panel"><div className="panel-h"><h2 className="grow">Texto</h2><button type="button" className="btn small" disabled={busy !== ""} onClick={adapt}><Icon name="spark" size={14} />{busy === "ai" ? "Adaptando…" : "Adaptar con IA a cada red"}</button></div>
            <div className="tabs" role="group" aria-label="Texto por red"><button type="button" aria-pressed={!own} onClick={() => setTab("base")}>Texto base</button>{chosen.map((a) => <button type="button" key={a.id} aria-pressed={tab === a.id} onClick={() => { setTab(a.id); setPv(a.id); }}>{label(a)}{d.texts[a.id] !== undefined && <span className="mark" title="Texto propio"><span className="sr-only"> (texto propio)</span></span>}</button>)}</div>
            <textarea className="input" ref={area} rows={6} aria-label={own ? `Texto para ${label(own)}` : "Texto de la publicación"} aria-describedby="ed-count" placeholder="Escribe aquí el mensaje principal…" value={value} onChange={(e) => write(e.target.value)} />
            <div className="ed-count"><span id="ed-count" className={"counter" + (limit != null && count > limit ? " over" : "")}>{limit != null ? `${num(count)} / ${num(limit)}${count > limit ? ` · supera el límite de ${NAMES[own!.platform_code]}` : ""}` : `${num(count)} caracteres · se usa en las redes sin texto propio`}</span>
              {own && d.texts[own.id] !== undefined && <button type="button" className="btn small" onClick={() => { const t = { ...d.texts }; delete t[own.id]; up({ texts: t }); }}>Usar texto base</button>}</div>
            {!own && chosen.filter((a) => limits[a.platform_code] != null && [...textFor(d, a.id)].length > limits[a.platform_code]!).map((a) => <p className="ferr" key={a.id}>El texto supera el límite de {label(a)} ({num(limits[a.platform_code])} caracteres).</p>)}
            <div className="field" style={{ marginTop: 12 }}><span className="lbl">Hashtags guardados de {brand.name}</span><div className="toggles">{tags.map((t) => <button type="button" className="tagchip" key={t} onClick={() => addTag(t)}>{t}</button>)}<button type="button" className="tagchip" onClick={() => setAsk("tags")}>+ Guardar grupo</button></div></div>
            {chosen.some((a) => FIRST_COMMENT.includes(a.platform_code)) && <Field label="Primer comentario (opcional)" id="ed-first"><input className="input" id="ed-first" maxLength={2200} value={d.first} onChange={(e) => up({ first: e.target.value })} placeholder="Por ejemplo, el enlace o más hashtags" /></Field>}
            <label className="check"><input type="checkbox" checked={d.ai} onChange={(e) => up({ ai: e.target.checked })} /> Contenido generado con IA (se etiqueta)</label>
          </section>

          <section className="panel"><div className="panel-h"><h2 className="grow">Formato por red</h2></div>
            <div className="stack" style={{ gap: 8 }}>
              {chosen.length === 0 && <p className="muted" style={{ margin: 0 }}>Elige al menos una red.</p>}
              {chosen.map((a) => <div className="fmt-row" key={a.id}><label htmlFor={"fmt-" + a.id}>{label(a)}</label><select className="select" id={"fmt-" + a.id} value={d.formats[a.id]} onChange={(e) => { up({ formats: { ...d.formats, [a.id]: e.target.value } }); setPv(a.id); }}>{formatsOf(a).map((f) => <option key={f.format} value={f.format}>{f.name}</option>)}</select></div>)}
              {has("google_business") && <div className="fmt-row"><label htmlFor="ed-cta">Botón en Google</label><select className="select" id="ed-cta" value={d.cta} onChange={(e) => up({ cta: e.target.value })}>{CTAS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></div>}
              {has("google_business") && d.cta && d.cta !== "call" && <div className="fmt-row"><label htmlFor="ed-ctau">Enlace del botón</label><input className="input" id="ed-ctau" type="url" placeholder="https://" value={d.ctaUrl} onChange={(e) => up({ ctaUrl: e.target.value })} /></div>}
              {warnings.map((w) => <p className="hint warn" key={w}><Icon name="alert" size={16} />{w}</p>)}
            </div>
          </section>

          {has("tiktok") && (
            <section className="panel tt-panel"><div className="panel-h"><h2 className="grow">Opciones de TikTok</h2><span className="pill neutral">Exigidas por TikTok</span></div>
              <div className="stack" style={{ gap: 10 }}>
                <div className="field"><span className="lbl">Se publicará en</span><b>{chosen.filter((a) => a.platform_code === "tiktok").map((a) => a.display_name).join(", ")}</b></div>
                <Field label="Quién puede verlo" id="tt-p"><select className="select" id="tt-p" value={d.tiktok.privacy_level} onChange={(e) => tt({ privacy_level: e.target.value })}><option value="" disabled>Elige una opción</option>{PRIVACY.map(([v, l]) => <option key={v} value={v} disabled={v === "SELF_ONLY" && d.tiktok.commercial_branded_content}>{l}</option>)}</select></Field>
                <div className="toggles">{([["allow_comment", "Permitir comentarios"], ["allow_duet", "Permitir dúos"], ["allow_stitch", "Permitir stitch"]] as const).map(([k, l]) => <label className="check" key={k}><input type="checkbox" checked={d.tiktok[k]} onChange={(e) => tt({ [k]: e.target.checked })} /> {l}</label>)}</div>
                <label className="check"><input type="checkbox" checked={d.tiktok.commercial} onChange={(e) => tt({ commercial: e.target.checked, commercial_your_brand: false, commercial_branded_content: false })} /> Este video promociona una marca, producto o servicio</label>
                {d.tiktok.commercial && <div className="toggles" style={{ paddingLeft: 22 }}><label className="check"><input type="checkbox" checked={d.tiktok.commercial_your_brand} onChange={(e) => tt({ commercial_your_brand: e.target.checked })} /> Tu marca</label><label className="check"><input type="checkbox" checked={d.tiktok.commercial_branded_content} onChange={(e) => tt({ commercial_branded_content: e.target.checked, ...(e.target.checked && d.tiktok.privacy_level === "SELF_ONLY" ? { privacy_level: "" } : {}) })} /> Contenido de marca (de un tercero)</label></div>}
                {d.tiktok.commercial_branded_content && <small className="fhint">El contenido de marca no puede publicarse como «Solo yo».</small>}
                <label className="check consent"><input type="checkbox" checked={d.tiktok.consent} onChange={(e) => tt({ consent: e.target.checked })} /> Al publicar, acepto la Política de Contenido de Marca y la Confirmación de Música de TikTok.</label>
              </div>
            </section>
          )}

          <section className="panel"><div className="panel-h"><h2 className="grow">Fecha y hora</h2><small>Hora de {brand.timezone.split("/").pop()!.replace(/_/g, " ")}</small></div>
            <div className="stack" style={{ gap: 12 }}>
              <div className="radios" role="radiogroup" aria-label="Cuándo publicar">{([["now", "Publicar ahora"], ["schedule", "Programar"], ["draft", "Guardar como borrador"]] as const).filter(([m]) => m !== "now" || canSchedule).map(([m, l]) => <label className="radio" key={m}><input type="radio" name="mode" checked={d.mode === m} onChange={() => up({ mode: m })} />{l}</label>)}</div>
              {d.mode === "now" && <p className="hint">Sale de inmediato y sin aprobación del cliente. Lo publicado no se puede deshacer desde Plannio.</p>}
              {d.mode !== "now" && (
                <>
                  {chosen.length > 1 && <label className="check"><input type="checkbox" checked={d.same} onChange={(e) => up({ same: e.target.checked, per: e.target.checked ? d.per : { ...Object.fromEntries(chosen.map((a) => [a.id, { date: d.date, time: d.time }])), ...(start.same ? {} : d.per) } })} /> Misma fecha y hora para todas las redes</label>}
                  {d.same || chosen.length < 2 ? (
                    <div className="row2"><Field label={d.mode === "draft" ? "Fecha prevista (opcional)" : "Fecha"} id="ed-date"><input className="input" type="date" id="ed-date" min={today(brand.timezone)} value={d.date} onChange={(e) => up({ date: e.target.value })} /></Field><Field label="Hora" id="ed-time"><input className="input" type="time" id="ed-time" value={d.time} onChange={(e) => up({ time: e.target.value })} /></Field></div>
                  ) : chosen.map((a) => { const w = d.per[a.id] ?? { date: d.date, time: d.time }; return (
                    <div className="fmt-row" key={a.id}><span className="lbl">{label(a)}</span><div className="row2"><input className="input" type="date" aria-label={`Fecha en ${label(a)}`} min={today(brand.timezone)} value={w.date} onChange={(e) => up({ per: { ...d.per, [a.id]: { ...w, date: e.target.value } } })} /><input className="input" type="time" aria-label={`Hora en ${label(a)}`} value={w.time} onChange={(e) => up({ per: { ...d.per, [a.id]: { ...w, time: e.target.value } } })} /></div></div>); })}
                  {top && <div className="hint ed-best"><Icon name="spark" size={16} /><span>La audiencia de {brand.name} interactúa más los <b>{DAYS[top.weekday - 1]}</b> a las <b>{String(top.hour).padStart(2, "0")}:00</b>. {best.data?.demo && <DemoFlag>DEMO</DemoFlag>}</span><button type="button" className="btn small" onClick={useBest}>Usar mejor horario</button></div>}
                  {close && <div className="hint acc"><span>Esta fecha está cerca de <b>{close.name}</b> ({dayLabel(close.date_on)}). {close.idea_hint}</span></div>}
                </>
              )}
              {d.mode === "schedule" && (
                <div className="row2">
                  <div><Field label="Repetir" id="ed-rep"><select className="select" id="ed-rep" value={d.repeat} onChange={(e) => up({ repeat: e.target.value as Draft["repeat"] })}><option value="">No se repite</option><option value="weekly">Cada semana</option><option value="monthly">Cada mes</option></select></Field>
                    {d.repeat && <Field label="Repetir hasta (opcional)" id="ed-until" hint={d.approval ? "Cada repetición se envía al cliente una semana antes." : "Cada repetición se programa una semana antes."}><input className="input" type="date" id="ed-until" min={d.date || undefined} value={d.until} onChange={(e) => up({ until: e.target.value })} /></Field>}</div>
                  <div className="field"><span className="lbl">Aprobación</span><label className="check"><input type="checkbox" checked={d.approval} disabled={!canSchedule} onChange={(e) => up({ approval: e.target.checked })} /> El cliente debe aprobar antes</label></div>
                </div>
              )}
            </div>
          </section>

          <p className="form-err" role="alert" hidden={!error}>{error}</p>
          <div className="actionbar"><button type="button" className="btn ed-cancel" onClick={() => (dirty ? setAsk("leave") : router.push("/app/calendario"))}>Cancelar</button>{d.mode !== "draft" && <button type="button" className="btn" disabled={busy !== ""} onClick={() => save("draft")}>{d.status === "scheduled" && !d.approval ? "Guardar cambios" : "Guardar borrador"}</button>}<button className="btn primary" disabled={busy !== "" || conn.loading}>{busy === "save" ? "Guardando…" : main}</button></div>
        </div>
        <aside className="pv-col"><PreviewPanel d={d} accounts={chosen} formats={formatsOf} brand={brand} current={pv} onCurrent={setPv} label={label} /></aside>
      </form>
      {ask === "now" && <Confirm title="¿Publicar ahora?" text={`Saldrá de inmediato en ${chosen.length === 1 ? "1 red" : chosen.length + " redes"}: ${chosen.map(label).join(", ")}. Lo publicado no se puede deshacer desde Plannio.`} action="Publicar ahora" onClose={() => setAsk(null)} onConfirm={() => save()} />}
      {ask === "leave" && <Confirm title="¿Salir sin guardar?" text="Perderás los cambios que hiciste en esta publicación." action="Salir sin guardar" danger onClose={() => setAsk(null)} onConfirm={() => { setDirty(false); router.push("/app/calendario"); }} />}
      {ask === "campaign" && <NewCampaign brand={d.brand} day={d.date || today()} onClose={() => setAsk(null)} onDone={(id) => { camps.reload(); up({ campaign: id }); setAsk(null); }} />}
      {ask === "tags" && <NewTags brand={d.brand} onClose={() => setAsk(null)} onDone={() => { info.reload(); setAsk(null); }} />}
    </>
  );
}

function NewCampaign({ brand, day, onClose, onDone }: { brand: string; day: string; onClose: () => void; onDone: (id: string) => void }) {
  const [f, setF] = useState({ name: "", starts_on: day, ends_on: addDays(day, 14) });
  const [error, setError] = useState("");
  async function send() { try { onDone((await api<{ id: string }>("/campaigns", { body: { ...f, brand_id: brand } })).id); } catch (e) { setError(e instanceof ApiError ? e.message : "Ocurrió un error."); } }
  return (
    <Modal title="Nueva campaña" onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); void send(); }}>
        <Field label="Nombre" id="nc-n"><input className="input" id="nc-n" value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} maxLength={120} required /></Field>
        <div className="row2"><Field label="Empieza" id="nc-s"><input className="input" id="nc-s" type="date" value={f.starts_on} onChange={(e) => setF({ ...f, starts_on: e.target.value })} required /></Field><Field label="Termina" id="nc-e"><input className="input" id="nc-e" type="date" min={f.starts_on} value={f.ends_on} onChange={(e) => setF({ ...f, ends_on: e.target.value })} required /></Field></div>
        <p className="form-err" role="alert" hidden={!error}>{error}</p>
        <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary">Crear campaña</button></div>
      </form>
    </Modal>
  );
}

function NewTags({ brand, onClose, onDone }: { brand: string; onClose: () => void; onDone: () => void }) {
  const [name, setName] = useState("");
  const [text, setText] = useState("");
  const [error, setError] = useState("");
  async function send() {
    const tags = [...new Set(text.split(/[\s,]+/).filter(Boolean).map((t) => (t.startsWith("#") ? t : "#" + t)))];
    if (tags.length === 0) return setError("Escribe al menos un hashtag.");
    if (tags.some((t) => !/^#[\p{L}\p{N}_]{1,80}$/u.test(t))) return setError("Usa solo letras, números y guion bajo.");
    try { await api(`/brands/${brand}/hashtag-sets`, { body: { name: name.trim(), tags } }); onDone(); } catch (e) { setError(e instanceof ApiError ? e.message : "Ocurrió un error."); }
  }
  return (
    <Modal title="Guardar grupo de hashtags" onClose={onClose}>
      <form onSubmit={(e) => { e.preventDefault(); void send(); }}>
        <Field label="Nombre del grupo" id="nt-n"><input className="input" id="nt-n" value={name} onChange={(e) => setName(e.target.value)} maxLength={60} required /></Field>
        <Field label="Hashtags" id="nt-t" hint="Separados por espacios o comas"><input className="input" id="nt-t" value={text} onChange={(e) => setText(e.target.value)} placeholder="#CaféDeEspecialidad #Miraflores" required /></Field>
        <p className="form-err" role="alert" hidden={!error}>{error}</p>
        <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary">Guardar</button></div>
      </form>
    </Modal>
  );
}
