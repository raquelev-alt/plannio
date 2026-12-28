"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useId, useMemo, useRef, useState } from "react";
import { useSession } from "@/components/session";
import { Confirm, DemoFlag, ErrorState, Field, Icon, Modal, Pill, Plat, useApi, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { addDays, dayLabel, daysBetween, dow, today, toInstant, type CalendarDate } from "@/lib/calendar";
import { PLATFORM, num } from "@/lib/format";
import { MediaPanel } from "./media";
import { CTAS, NOT_YET, PRIVACY, STEPS, mediaWarnings, payload, problem, stepOf, textFor, whenFor, type Account, type Draft, type Format, type Mode, type Step, type TikTok } from "./model";
import { PreviewPanel } from "./preview";

type Brand = { id: string; name: string; color: string | null; timezone: string };
type Conn = { accounts: Account[]; formats: Format[]; demo: boolean };
type Creator = { data: null | { nickname: string; privacy: string[]; comment_disabled: boolean; duet_disabled: boolean; stitch_disabled: boolean; max_seconds: number }; message?: string };
const DAYS = ["lunes", "martes", "miércoles", "jueves", "viernes", "sábado", "domingo"];
const NAMES = Object.fromEntries(Object.entries(PLATFORM).map(([k, v]) => [k, v[2]]));
/** El formato más común de cada red va por defecto; la lista de la API viene en orden alfabético. */
const firstFormat = (all: Format[], net: string) => { const own = all.filter((f) => f.platform_code === net); return (own.find((f) => ["feed", "li_post", "yt_video", "gbp_update"].includes(f.format)) ?? own[0]!).format; };
const EMOJI = [..."😀😍🥳😎🤩🙌👏👍💪🙏❤️💙✨🔥🎉🎁☕🍽️🥑🛍️📍📅⏰📞📸🎬🎓🏠🦷🔧🌿🇵🇪".matchAll(/\p{RI}\p{RI}|\p{Emoji}\uFE0F?/gu)].map((m) => m[0]);
const FIRST_COMMENT = ["instagram", "facebook", "linkedin", "youtube"];

export function Editor({ start, brands, past }: { start: Draft; brands: Brand[]; past: boolean }) {
  const { can } = useSession();
  const router = useRouter();
  const toast = useToast();
  const [d, setD] = useState(start);
  const [step, setStep] = useState<Step>(1);
  const [tab, setTab] = useState("");
  const [pick, setPick] = useState<"" | "emoji" | "tags">("");
  const [pv, setPv] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState<"" | "save" | "ai">("");
  const [ask, setAsk] = useState<null | "now" | "leave" | "campaign" | "tags">(null);
  const [dirty, setDirty] = useState(false);
  const area = useRef<HTMLTextAreaElement>(null), top$ = useRef<HTMLDivElement>(null);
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
  const formatsOf = (a: Account) => conn.data?.formats.filter((f) => f.platform_code === a.platform_code && (!NOT_YET.includes(f.format) || d.formats[a.id] === f.format)) ?? [];
  const chosen = usable.filter((a) => d.accounts.includes(a.id));
  const limits = Object.fromEntries((conn.data?.formats ?? []).map((f) => [f.platform_code, f.text_limit]));
  const label = (a: Account) => (usable.filter((x) => x.platform_code === a.platform_code).length > 1 ? `${NAMES[a.platform_code]} · ${a.display_name}` : NAMES[a.platform_code] ?? a.platform_code);
  const has = (p: string) => chosen.some((a) => a.platform_code === p);
  const demo = conn.data?.demo ?? false;
  // TikTok obliga a mostrar las opciones que hoy permite cada cuenta.
  const ttAcc = chosen.find((a) => a.platform_code === "tiktok" && !a.is_sample), creator = useApi<Creator>(ttAcc ? `/connections/${ttAcc.id}/creator-info` : null), who = creator.data?.data ?? null;
  const blocks = [...new Map(chosen.filter((a) => a.publish_blocker).map((a) => [a.publish_blocker!.message, a.publish_blocker!])).values()];
  const canSchedule = can("content.schedule");

  // Una publicación nueva empieza con Instagram y Facebook, como en el prototipo.
  const ready = useRef<string | null>(start.id ? start.brand : null);
  useEffect(() => {
    if (!conn.data || conn.loading || ready.current === d.brand) return;
    ready.current = d.brand;
    const pick = usable.filter((a) => ["instagram", "facebook"].includes(a.platform_code)).filter((a, i, l) => l.findIndex((x) => x.platform_code === a.platform_code) === i);
    const accounts = pick.length > 0 ? pick : usable.filter((a) => a.platform_code !== "tiktok").slice(0, 1);
    setD((s) => ({ ...s, accounts: accounts.map((a) => a.id), formats: Object.fromEntries(accounts.map((a) => [a.id, firstFormat(conn.data!.formats, a.platform_code)])), texts: {} }));
    setPv(""); setTab("");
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
    if (on && tab === a.id) setTab("");
    if (on && pv === a.id) setPv("");
  }
  // Paso 2: siempre hay una red elegida; por defecto, la primera.
  const own = chosen.find((a) => a.id === tab) ?? chosen[0];
  const write = (v: string) => own && up({ texts: { ...d.texts, [own.id]: v } });
  const limit = own ? limits[own.platform_code] ?? null : null, count = own ? [...textFor(d, own.id)].length : 0;
  /** Inserta en el lugar del cursor y lo deja justo después. */
  function insert(piece: string, spaced = false) {
    const el = area.current, at = el?.selectionStart ?? d.text.length, end = el?.selectionEnd ?? at;
    const add = (spaced && at > 0 && !/\s$/.test(d.text.slice(0, at)) ? " " : "") + piece;
    up({ text: d.text.slice(0, at) + add + d.text.slice(end) });
    requestAnimationFrame(() => { el?.focus(); el?.setSelectionRange(at + add.length, at + add.length); });
  }
  function go(n: Step) { setStep(n); setPick(""); setPv(n === 2 && own ? own.id : ""); requestAnimationFrame(() => { top$.current?.scrollIntoView({ block: "start" }); document.getElementById("ed-step")?.focus({ preventScroll: true }); }); }
  function fail(why: string) { setError(why); const n = stepOf(why); if (n === 2) { const bad = chosen.find((a) => why.includes(NAMES[a.platform_code] ?? "-") || (why.startsWith("Google") && a.platform_code === "google_business")); if (bad) { setTab(bad.id); setPv(bad.id); } } setStep(n); requestAnimationFrame(() => top$.current?.scrollIntoView({ block: "start" })); }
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
    if (!d.text.trim()) { setStep(1); return setError("Escribe primero el texto principal para que la IA lo adapte."); }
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
    if (why) return fail(why);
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

  const over = chosen.filter((a) => limits[a.platform_code] != null && [...textFor(d, a.id)].length > limits[a.platform_code]!);
  const blocked = problem(d, chosen, limits, NAMES, brand.timezone);
  // Lo que impide enviar va primero; después, lo que la red rechazaría aunque Plannio lo acepte.
  const issue = blocked ?? (d.mode === "draft" ? null : warnings[0] ?? (chosen.length > 0 && chosen.every((a) => a.publish_blocker) ? blocks[0]!.message : null));
  const whenText = (a: Account) => { const w = whenFor(d, a.id); return d.mode === "now" ? "Ahora mismo" : w.date ? `${dayLabel(w.date)}, ${w.time}` : "Sin fecha todavía"; };
  const next = d.mode === "draft" ? "Se guarda como borrador y puedes seguir editándola cuando quieras." : d.mode === "now" ? "Sale de inmediato en las redes elegidas, sin aprobación del cliente." : d.approval ? `Tu cliente recibe un aviso para aprobarla. Cuando la apruebe, saldrá sola en la fecha elegida.` : "Queda programada y sale sola en la fecha elegida.";
  const saveDraft = d.mode !== "draft" && <button type="button" className="btn" disabled={busy !== ""} onClick={() => save("draft")}>{d.status === "scheduled" && !d.approval ? "Guardar cambios" : "Guardar borrador"}</button>;
  // La clave evita que el clic en «Continuar» termine enviando el formulario cuando el botón cambia de lugar.
  const primary = <button key="send" className="btn primary" disabled={busy !== "" || conn.loading}>{busy === "save" ? "Guardando…" : main}</button>;
  return (
    <>
      <form className="ed editor" onSubmit={(e) => { e.preventDefault(); void save(); }} noValidate>
        <header className="ed-top">
          <h1>{start.id ? "Editar publicación" : "Nueva publicación"}</h1>
          <label className="ed-brand"><span className="bdot" style={{ background: brand.color ?? "#3B5BFD" }} /><select id="ed-brand" aria-label="Marca" value={d.brand} disabled={!!start.id} title={start.id ? "La marca no se cambia al editar. Usa «A otras marcas» en el calendario para copiarla." : undefined} onChange={(e) => up({ brand: e.target.value, accounts: [], media: [], campaign: "" })}>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
          {d.status && <Pill status={d.status} />}{demo && <DemoFlag>PRUEBAS: no publica en redes reales</DemoFlag>}
          <span className="grow" />
          <div className="ed-do">{saveDraft}{step < 4 && primary}</div>
          <button type="button" className="iconbtn ed-x" aria-label="Cerrar y volver al calendario" onClick={() => (dirty ? setAsk("leave") : router.push("/app/calendario"))}><Icon name="x" size={20} /></button>
        </header>
        <div className="ed-main">
          <div className="ed-flow" ref={top$}>
            <ol className="ed-steps" aria-label="Pasos">{STEPS.map(([n, l]) => <li key={n} className={n === step ? "cur" : n < step ? "done" : ""}><button type="button" aria-current={n === step ? "step" : undefined} onClick={() => go(n)}><span>{n < step ? <Icon name="check" size={15} /> : n}</span>{l}</button></li>)}</ol>
            <p className="form-err ed-err" role="alert" hidden={!error}><Icon name="alert" size={18} />{error}</p>
            {start.id && d.status !== "draft" && start.approval && <p className="notice warn">Al guardar cambios se anula la aprobación actual y habrá que volver a pedirla: el cliente aprueba exactamente lo que se publica.</p>}
            {past && <p className="notice" role="status">Ese día ya pasó, así que propusimos una fecha próxima. Puedes cambiarla en el paso 3.</p>}
            <h2 id="ed-step" tabIndex={-1} className="sr-only">Paso {step} de 4: {STEPS[step - 1]![1]}</h2>

            <div className="ed-step" hidden={step !== 1}>
              <div className="ed-two">
                <section className="ed-card ed-text">
                  <header><h3><label htmlFor="ed-text">Texto de la publicación</label></h3></header>
                  <textarea id="ed-text" ref={area} placeholder="¿Qué quieres contar?" value={d.text} onChange={(e) => up({ text: e.target.value })} />
                  <footer>
                    <button type="button" aria-label="Insertar emoji" aria-expanded={pick === "emoji"} onClick={() => setPick(pick === "emoji" ? "" : "emoji")}><Icon name="smile" size={20} /></button>
                    <button type="button" aria-label="Insertar hashtags guardados" aria-expanded={pick === "tags"} onClick={() => setPick(pick === "tags" ? "" : "tags")}><Icon name="hash" size={20} /></button>
                    <button type="button" className="ed-ai" disabled={busy !== ""} onClick={adapt}><Icon name="spark" size={18} /><span>{busy === "ai" ? "Adaptando…" : "Adaptar con IA"}<span className="sr-only"> a cada red</span></span></button>
                    <span className={"counter" + (over.length > 0 ? " over" : "")}>{num([...d.text].length)} {[...d.text].length === 1 ? "carácter" : "caracteres"}</span>
                  </footer>
                  {pick === "emoji" && <div className="ed-pop emo" role="group" aria-label="Emojis">{EMOJI.map((e) => <button type="button" key={e} onClick={() => insert(e)}>{e}</button>)}</div>}
                  {pick === "tags" && <div className="ed-pop" role="group" aria-label="Hashtags guardados"><div className="toggles">{tags.length === 0 && <span className="muted">{brand.name} aún no tiene hashtags guardados.</span>}{tags.map((t) => <button type="button" className="tagchip" key={t} onClick={() => insert(t, true)}>{t}</button>)}</div><button type="button" className="btn small" onClick={() => setAsk("tags")}><Icon name="plus" size={14} />Guardar grupo</button></div>}
                  {over.map((a) => <p className="ferr" key={a.id}>El texto supera el límite de {label(a)} ({num(limits[a.platform_code])} caracteres).</p>)}
                </section>
                <MediaPanel key={d.brand} brand={d.brand} media={d.media} canUpload={can("media.import")} onChange={(media) => up({ media })} />
              </div>

              <section><h3 id="ed-nets">¿Dónde se publica?</h3>
                {conn.loading && !conn.data ? <div className="sk" style={{ height: 68 }} role="status" aria-label="Cargando cuentas" /> : conn.error ? <ErrorState message={conn.error.message} onRetry={connQ.reload} /> : (
                  <div className="ed-accs" role="group" aria-label="Publicar en">
                    {usable.map((a) => <button type="button" key={a.id} aria-pressed={d.accounts.includes(a.id)} onClick={() => toggle(a)}><Plat code={a.platform_code} /><span><b>{NAMES[a.platform_code] ?? a.platform_code}</b><small>{a.handle || a.display_name}</small></span><i aria-hidden="true"><Icon name="check" size={13} /></i></button>)}
                    {can("connections.manage") && <Link href={"/app/conexiones?marca=" + d.brand} className="ed-add"><Icon name="plus" size={18} />{usable.length === 0 ? "Conectar la primera cuenta" : "Agregar cuentas"}</Link>}
                    {usable.length === 0 && <p className="muted">Esta marca no tiene cuentas donde publicar.</p>}
                  </div>)}
                {blocks.length > 0 && <div className="notice warn ed-block"><b>{blocks.length === chosen.length || chosen.every((a) => a.publish_blocker) ? "Puedes prepararla, pero todavía no se puede enviar" : "Algunas redes todavía no pueden recibirla"}</b>{blocks.map((b) => <p key={b.message}>{b.message}</p>)}{can("connections.manage") && <p><Link href={"/app/conexiones?marca=" + d.brand}>Ir a Conexiones</Link></p>}</div>}
                {warnings.map((w) => <p className="hint warn" key={w}><Icon name="alert" size={16} />{w}</p>)}
              </section>

              <section><h3>Organización</h3>
                <div className="row2">
                  <Field label="Título interno (opcional)" id="ed-title" hint="Lo ven tu equipo y el cliente, no se publica."><input className="input" id="ed-title" maxLength={80} value={d.title} onChange={(e) => up({ title: e.target.value })} /></Field>
                  <div className="field"><label htmlFor="ed-camp">Campaña (opcional)</label><div className="ed-camp"><select className="select" id="ed-camp" value={d.campaign} onChange={(e) => up({ campaign: e.target.value })}><option value="">Sin campaña</option>{(camps.data?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select><button type="button" className="btn" onClick={() => setAsk("campaign")}>Nueva</button></div></div>
                </div>
                <Switch on={d.ai} onChange={(ai) => up({ ai })} label="Contenido generado con IA (se etiqueta)" text="Las redes piden avisar cuando una imagen o un texto se creó con inteligencia artificial." />
              </section>
            </div>

            <div className="ed-step" hidden={step !== 2}>
              {!own ? <div className="ed-none"><p>Primero elige en qué redes se publica.</p><button type="button" className="btn" onClick={() => go(1)}>Elegir redes</button></div> : (
                <div className="ed-adapt">
                  <div className="ed-tabs" role="group" aria-label="Texto por red">{chosen.map((a) => <button type="button" key={a.id} aria-pressed={own.id === a.id} onClick={() => { setTab(a.id); setPv(a.id); }}><Plat code={a.platform_code} /><span>{label(a)}</span><small>{over.includes(a) ? "Texto muy largo" : d.texts[a.id] !== undefined ? "Texto propio" : "Texto principal"}</small></button>)}</div>
                  <section className="ed-card">
                    <header><h3>{label(own)}</h3>{d.texts[own.id] !== undefined && <button type="button" className="btn small" onClick={() => { const t = { ...d.texts }; delete t[own.id]; up({ texts: t }); }}><Icon name="undo" size={14} />Usar texto principal</button>}</header>
                    <textarea className="input" rows={7} aria-label={`Texto para ${label(own)}`} aria-describedby="ed-count" value={textFor(d, own.id)} onChange={(e) => write(e.target.value)} />
                    <p id="ed-count" className={"counter" + (limit != null && count > limit ? " over" : "")}>{limit != null ? `${num(count)} / ${num(limit)}${count > limit ? `, supera el límite de ${NAMES[own.platform_code]}` : ""}` : `${num(count)} caracteres`}</p>
                    <div className="row2">
                      <Field label="Formato" id={"fmt-" + own.id}><select className="select" id={"fmt-" + own.id} value={d.formats[own.id]} onChange={(e) => up({ formats: { ...d.formats, [own.id]: e.target.value } })}>{formatsOf(own).map((f) => <option key={f.format} value={f.format}>{f.name}</option>)}</select></Field>
                      {own.platform_code === "google_business" && <Field label="Botón en Google" id="ed-cta"><select className="select" id="ed-cta" value={d.cta} onChange={(e) => up({ cta: e.target.value })}>{CTAS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></Field>}
                    </div>
                    {own.platform_code === "google_business" && d.cta && d.cta !== "call" && <Field label="Enlace del botón" id="ed-ctau"><input className="input" id="ed-ctau" type="url" placeholder="https://" value={d.ctaUrl} onChange={(e) => up({ ctaUrl: e.target.value })} /></Field>}
                    {own.platform_code === "tiktok" && (
                      <div className="ed-tt"><h4>Opciones que exige TikTok</h4>{who && <p className="fhint">Se publica como {who.nickname}. Esta cuenta admite videos de hasta {num(Math.round(who.max_seconds / 60))} minutos.</p>}{creator.data?.message && <p className="hint warn"><Icon name="alert" size={16} />{creator.data.message}</p>}
                        <Field label="Quién puede verlo" id="tt-p"><select className="select" id="tt-p" value={d.tiktok.privacy_level} onChange={(e) => tt({ privacy_level: e.target.value })}><option value="" disabled>Elige una opción</option>{PRIVACY.map(([v, l]) => <option key={v} value={v} disabled={(v === "SELF_ONLY" && d.tiktok.commercial_branded_content) || (who !== null && !who.privacy.includes(v))}>{l}</option>)}</select></Field>
                        <div className="toggles">{([["allow_comment", "Permitir comentarios"], ["allow_duet", "Permitir dúos"], ["allow_stitch", "Permitir stitch"]] as const).map(([k, l]) => <label className="check" key={k}><input type="checkbox" disabled={!!who && { allow_comment: who.comment_disabled, allow_duet: who.duet_disabled, allow_stitch: who.stitch_disabled }[k]} checked={d.tiktok[k]} onChange={(e) => tt({ [k]: e.target.checked })} /> {l}</label>)}</div>
                        <label className="check"><input type="checkbox" checked={d.tiktok.commercial} onChange={(e) => tt({ commercial: e.target.checked, commercial_your_brand: false, commercial_branded_content: false })} /> Este video promociona una marca, producto o servicio</label>
                        {d.tiktok.commercial && <div className="toggles" style={{ paddingLeft: 22 }}><label className="check"><input type="checkbox" checked={d.tiktok.commercial_your_brand} onChange={(e) => tt({ commercial_your_brand: e.target.checked })} /> Tu marca</label><label className="check"><input type="checkbox" checked={d.tiktok.commercial_branded_content} onChange={(e) => tt({ commercial_branded_content: e.target.checked, ...(e.target.checked && d.tiktok.privacy_level === "SELF_ONLY" ? { privacy_level: "" } : {}) })} /> Contenido de marca (de un tercero)</label></div>}
                        {d.tiktok.commercial_branded_content && <small className="fhint">El contenido de marca no puede publicarse como «Solo yo».</small>}
                        <label className="check consent"><input type="checkbox" checked={d.tiktok.consent} onChange={(e) => tt({ consent: e.target.checked })} /> Al publicar, acepto la Política de Contenido de Marca y la Confirmación de Música de TikTok.</label>
                      </div>
                    )}
                  </section>
                  {chosen.some((a) => FIRST_COMMENT.includes(a.platform_code)) && <section><Field label="Primer comentario (opcional)" id="ed-first" hint={`Se publica en ${chosen.filter((a) => FIRST_COMMENT.includes(a.platform_code)).map(label).join(", ")}.`}><input className="input" id="ed-first" maxLength={2200} value={d.first} onChange={(e) => up({ first: e.target.value })} placeholder="Por ejemplo, el enlace o más hashtags" /></Field></section>}
                </div>
              )}
            </div>

            <div className="ed-step" hidden={step !== 3}>
              <div className="ed-modes" role="radiogroup" aria-label="Cuándo publicar">{([["schedule", "cal", "Programar", "Elige el día y la hora."], ["now", "send", "Publicar ahora", "Sale de inmediato, sin aprobación."], ["draft", "edit", "Guardar como borrador", "Decide la fecha más adelante."]] as const).filter(([m]) => m !== "now" || canSchedule).map(([m, i, l, t]) => <label key={m}><input type="radio" name="mode" className="sr-only" checked={d.mode === m} onChange={() => up({ mode: m })} /><Icon name={i} size={20} /><b>{l}</b><small>{t}</small></label>)}</div>
              {d.mode === "now" && <p className="hint warn"><Icon name="alert" size={16} />Lo publicado no se puede deshacer desde Plannio.</p>}
              {d.mode !== "now" && (
                <section><h3>{d.mode === "draft" ? "Fecha prevista (opcional)" : "Fecha y hora"} <small>Hora de {brand.timezone.split("/").pop()!.replace(/_/g, " ")}</small></h3>
                  {d.same || chosen.length < 2 ? (
                    <div className="row2"><Field label="Fecha" id="ed-date"><input className="input" type="date" id="ed-date" min={today(brand.timezone)} value={d.date} onChange={(e) => up({ date: e.target.value })} /></Field><Field label="Hora" id="ed-time"><input className="input" type="time" id="ed-time" value={d.time} onChange={(e) => up({ time: e.target.value })} /></Field></div>
                  ) : chosen.map((a) => { const w = d.per[a.id] ?? { date: d.date, time: d.time }; return (
                    <div className="ed-per" key={a.id}><span><Plat code={a.platform_code} />{label(a)}</span><input className="input" type="date" aria-label={`Fecha en ${label(a)}`} min={today(brand.timezone)} value={w.date} onChange={(e) => up({ per: { ...d.per, [a.id]: { ...w, date: e.target.value } } })} /><input className="input" type="time" aria-label={`Hora en ${label(a)}`} value={w.time} onChange={(e) => up({ per: { ...d.per, [a.id]: { ...w, time: e.target.value } } })} /></div>); })}
                  {chosen.length > 1 && <Switch on={d.same} onChange={(same) => up({ same, per: same ? d.per : { ...Object.fromEntries(chosen.map((a) => [a.id, { date: d.date, time: d.time }])), ...(start.same ? {} : d.per) } })} label="Misma fecha y hora para todas las redes" text="Apágalo para que cada red salga en un momento distinto." />}
                  {top && <div className="ed-tip"><Icon name="spark" size={20} /><p>La audiencia de {brand.name} interactúa más los <b>{DAYS[top.weekday - 1]}</b> a las <b>{String(top.hour).padStart(2, "0")}:00</b>. {best.data?.demo && <DemoFlag>DEMO</DemoFlag>}</p><button type="button" className="btn small" onClick={useBest}>Usar mejor horario</button></div>}
                  {close && <div className="ed-tip fc"><Icon name="flag" size={20} /><p>Esta fecha está cerca de <b>{close.name}</b> ({dayLabel(close.date_on)}). {close.idea_hint}</p></div>}
                </section>
              )}
              {d.mode === "schedule" && (
                <section className="ed-opts">
                  <Switch on={d.approval} disabled={!canSchedule} onChange={(approval) => up({ approval })} label="El cliente debe aprobar antes" text={canSchedule ? "Se le avisa al cliente y solo sale cuando la aprueba." : "Tu rol siempre envía las publicaciones a aprobación."} />
                  <Switch on={!!d.repeat} onChange={(on) => up({ repeat: on ? "weekly" : "" })} label="Publicación recurrente" text="Se repite sola en las fechas que indiques." />
                  {d.repeat && <div className="row2 ed-rep"><Field label="Repetir" id="ed-rep"><select className="select" id="ed-rep" value={d.repeat} onChange={(e) => up({ repeat: e.target.value as Draft["repeat"] })}><option value="weekly">Cada semana</option><option value="monthly">Cada mes</option></select></Field><Field label="Repetir hasta (opcional)" id="ed-until" hint={d.approval ? "Cada repetición se envía al cliente una semana antes." : "Cada repetición se programa una semana antes."}><input className="input" type="date" id="ed-until" min={d.date || undefined} value={d.until} onChange={(e) => up({ until: e.target.value })} /></Field></div>}
                </section>
              )}
            </div>

            <div className="ed-step" hidden={step !== 4}>
              <div className={"ed-ready" + (issue ? " no" : "")}><span><Icon name={issue ? "alert" : "check"} size={22} /></span><div><h3>{blocked ? "Falta un detalle" : issue ? "Revisa esto antes de continuar" : "Todo listo"}</h3><p>{issue ?? next}</p></div>{issue && <button type="button" className="btn" onClick={() => (blocked ? fail(blocked) : go(1))}>Corregir</button>}</div>
              <section><h3>{chosen.length === 1 ? "Sale en 1 red" : `Sale en ${chosen.length} redes`}</h3>
                <ul className="ed-sum">{chosen.map((a) => <li key={a.id}><Plat code={a.platform_code} /><div><b>{label(a)}</b><small>{formatsOf(a).find((f) => f.format === d.formats[a.id])?.name}</small></div><p>{textFor(d, a.id) || "Sin texto"}</p><time>{whenText(a)}</time></li>)}</ul>
              </section>
              <dl className="ed-facts">
                <div><dt>Marca</dt><dd>{brand.name}</dd></div><div><dt>Diseño</dt><dd>{d.media.length === 0 ? "Sin archivos" : d.media.length === 1 ? "1 archivo" : `${d.media.length} archivos`}</dd></div>
                <div><dt>Campaña</dt><dd>{camps.data?.data.find((c) => c.id === d.campaign)?.name ?? "Sin campaña"}</dd></div><div><dt>Aprobación</dt><dd>{d.mode === "schedule" && d.approval ? "La aprueba el cliente" : "No requiere"}</dd></div>
                <div><dt>Repetición</dt><dd>{d.mode === "schedule" && d.repeat ? (d.repeat === "weekly" ? "Cada semana" : "Cada mes") : "No se repite"}</dd></div>
              </dl>
            </div>

            <footer className="ed-foot">
              {step > 1 && <button type="button" className="btn" onClick={() => go((step - 1) as Step)}>Atrás</button>}
              {step === 1 && d.mode !== "now" && d.same && d.date && <p><Icon name="clock" size={16} />Para el {dayLabel(d.date)} a las {d.time}</p>}
              <span className="grow" />
              {step < 4 ? <button key="next" type="button" className="btn primary ed-next" onClick={() => go((step + 1) as Step)}>Continuar</button> : primary}
            </footer>
          </div>
          <aside className="ed-pv"><PreviewPanel d={d} accounts={chosen} formats={formatsOf} brand={brand} current={pv} onCurrent={setPv} label={label} /></aside>
        </div>
      </form>
      {ask === "now" && <Confirm title="¿Publicar ahora?" text={`Saldrá de inmediato en ${chosen.length === 1 ? "1 red" : chosen.length + " redes"}: ${chosen.map(label).join(", ")}. Lo publicado no se puede deshacer desde Plannio.`} action="Publicar ahora" onClose={() => setAsk(null)} onConfirm={() => save()} />}
      {ask === "leave" && <Confirm title="¿Salir sin guardar?" text="Perderás los cambios que hiciste en esta publicación." action="Salir sin guardar" danger onClose={() => setAsk(null)} onConfirm={() => { setDirty(false); router.push("/app/calendario"); }} />}
      {ask === "campaign" && <NewCampaign brand={d.brand} day={d.date || today()} onClose={() => setAsk(null)} onDone={(id) => { camps.reload(); up({ campaign: id }); setAsk(null); }} />}
      {ask === "tags" && <NewTags brand={d.brand} onClose={() => setAsk(null)} onDone={() => { info.reload(); setAsk(null); }} />}
    </>
  );
}

/** Interruptor con explicación: es una casilla real, así que funciona con teclado y lectores de pantalla. */
function Switch({ on, onChange, label, text, disabled }: { on: boolean; onChange: (v: boolean) => void; label: string; text: string; disabled?: boolean }) {
  const id = useId();
  return <label className="tgl"><input type="checkbox" checked={on} disabled={disabled} aria-describedby={id} aria-label={label} onChange={(e) => onChange(e.target.checked)} /><i aria-hidden="true" /><span><b>{label}</b><small id={id}>{text}</small></span></label>;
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
