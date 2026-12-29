"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { SearchBox, Tabs } from "@/components/kit";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { DemoFlag, Empty, ErrorState, Icon, Load, NoPermission, Plat, useAction, useApi, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { dayLong, today } from "@/lib/calendar";
import { PLATFORM, date, dayKey, initials, time } from "@/lib/format";
import { useLive } from "@/lib/use-live";

type Status = "open" | "pending" | "closed";
type Kind = "comment" | "direct_message" | "review";
type Row = { id: string; brand_name: string; brand_color: string | null; platform_code: string; account_name: string; kind: Kind; contact_name: string | null; status: Status; assigned_to: string | null; assigned_name: string | null; last_message_at: string; permalink: string | null; network_reply_body: string | null; network_reply_at: string | null; rating: number | null; last_body: string | null; last_direction: "in" | "out" | null };
type Inbox = { data: Row[]; counts: Record<Status, number>; people: { id: string; name: string }[]; demo: boolean; demo_data: boolean };
type Thread = Row & { messages: { id: string; direction: "in" | "out"; body: string; created_at: string; author: string | null }[]; can_reply: boolean; demo: boolean; reply_blocker: string | null };
const KIND: Record<Kind, [string, string]> = { comment: ["Comentario", "chat"], direct_message: ["Mensaje directo", "send"], review: ["Reseña", "star"] };
const STATE: [Status, string][] = [["open", "Por responder"], ["pending", "Respondidas"], ["closed", "Cerradas"]];
const when = (v: string) => (dayKey(v) === today() ? time(v) : date(v).replace(/ \d{4}$/, ""));
const Stars = ({ n }: { n: number }) => <span className="stars" role="img" aria-label={`${n} de 5 estrellas`}>{[1, 2, 3, 4, 5].map((i) => <i key={i} className={i <= n ? "on" : ""}><Icon name="star" size={14} /></i>)}</span>;

// INB-02 e INB-03 · Comentarios, mensajes y reseñas de todas las marcas en un solo lugar.
export default function Bandeja() {
  const { can } = useSession();
  const { brands, id: brand, choose } = useBrand(true);
  const [status, setStatus] = useState<Status>("open");
  const [kind, setKind] = useState<Kind | "">("");
  const [text, setText] = useState("");
  const [find, setFind] = useState("");
  const [open, setOpenId] = useState("");
  useEffect(() => { setOpenId(new URLSearchParams(window.location.search).get("abrir") ?? ""); }, []);
  useEffect(() => { const t = setTimeout(() => setFind(text.trim()), 250); return () => clearTimeout(t); }, [text]);
  const setOpen = (id: string) => { setOpenId(id); window.history.replaceState(null, "", "/app/bandeja" + (id ? "?abrir=" + id : "")); };
  const path = brand ? "/inbox?" + new URLSearchParams({ status, ...(kind ? { kind } : {}), ...(brand !== "all" ? { brand_id: brand } : {}), ...(find ? { q: find } : {}) }) : null;
  const q = useLive<Inbox>(path);
  const { run, busy } = useAction();
  const old = q.from !== path;                                   // mientras llega el filtro nuevo, lo anterior se ve atenuado y no se puede abrir
  if (!can("content.create")) return <NoPermission />;
  return (
    <>
      <PageHead title="Bandeja de entrada" text="Comentarios, mensajes y reseñas de todas tus marcas.">{brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} all />}<button className="btn" disabled={busy} onClick={() => void run(() => api("/inbox/sync", { method: "POST" }).then(() => setTimeout(q.reload, 6000)), "Buscando mensajes nuevos")}><Icon name="refresh" size={16} />Actualizar</button></PageHead>
      {q.data?.demo_data && <p className="notice"><DemoFlag>Cuentas de ejemplo</DemoFlag><span>Las conversaciones de ejemplo no existen en la red y no se pueden responder. Las reales llegan al conectar Facebook, Instagram, YouTube o Google Business.</span></p>}
      <div className={"ib" + (open ? " reading" : "")}>
        <section className="ib-list" aria-label="Conversaciones">
          <Tabs label="Estado" value={status} onChange={(s) => { setStatus(s); setOpen(""); }} items={STATE.map(([k, l]) => [k, l, q.data?.counts[k] ?? 0])} />
          <div className="ib-find"><SearchBox label="Buscar persona o mensaje" value={text} onChange={setText} /><select className="select" aria-label="Tipo" value={kind} onChange={(e) => setKind(e.target.value as Kind | "")}><option value="">Todo</option><option value="direct_message">Mensajes</option><option value="comment">Comentarios</option><option value="review">Reseñas</option></select></div>
          <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title={find ? "Sin resultados" : status === "open" ? "Todo respondido" : "Nada por aquí"} text={find ? "Prueba con otra palabra." : status === "open" ? "Cuando alguien escriba a tus marcas aparecerá aquí." : "Las conversaciones en este estado aparecerán aquí."} /> : null)}>
            {(d) => <ul aria-busy={old || undefined}>{d.data.map((r) => (
              <li key={r.id}><button aria-current={open === r.id ? "true" : undefined} onClick={() => setOpen(r.id)}>
                <span className="ib-av" aria-hidden="true">{initials(r.contact_name ?? "?")}<i><Plat code={r.platform_code} small /></i></span>
                <span className="ib-t"><span><b>{r.contact_name ?? "Sin nombre"}</b><time dateTime={r.last_message_at}>{when(r.last_message_at)}</time></span>
                  {r.rating !== null && <Stars n={r.rating} />}<span className="ib-last">{r.last_direction === "out" && "Tú: "}{r.last_body}</span>
                  <small><i className="bdot" style={{ background: r.brand_color ?? "#3B5BFD" }} />{r.brand_name}, {KIND[r.kind][0].toLowerCase()}{r.assigned_name && <em title={"Asignada a " + r.assigned_name}>{r.assigned_name.split(" ")[0]}</em>}</small></span>
              </button></li>
            ))}</ul>}
          </Load>
        </section>
        <section className="ib-read" aria-label="Conversación">{open ? <Conversation key={open} id={open} people={q.data?.people ?? []} onBack={() => setOpen("")} onChange={q.reload} /> : <div className="ib-none"><Icon name="inbox" size={34} /><h2>Elige una conversación</h2><p>Podrás responder, asignarla a tu equipo o cerrarla.</p></div>}</section>
      </div>
    </>
  );
}

function Conversation({ id, people, onBack, onChange }: { id: string; people: Inbox["people"]; onBack: () => void; onChange: () => void }) {
  const toast = useToast();
  const { run, busy } = useAction();
  const q = useApi<Thread>("/inbox/" + encodeURIComponent(id));
  const [text, setText] = useState("");
  const [error, setError] = useState("");
  const [sending, setSending] = useState(false);
  const log = useRef<HTMLDivElement>(null);
  const count = q.data?.messages.length ?? 0;
  useEffect(() => { log.current?.scrollTo({ top: log.current.scrollHeight }); }, [count]);
  if (q.error) return q.error.status === 403 ? <NoPermission /> : <ErrorState message={q.error.message} onRetry={q.reload} />;
  const t = q.data;
  if (!t) return <div className="ib-none" role="status" aria-label="Cargando" aria-busy="true"><span className="sk" style={{ width: 240, height: 80 }} /></div>;
  const put = (body: object, ok: string) => run(() => api("/inbox/" + id, { method: "PUT", body }).then(() => { q.reload(); onChange(); }), ok);
  async function send(e: FormEvent) {
    e.preventDefault();
    setError(""); setSending(true);
    try { await api(`/inbox/${id}/reply`, { body: { body: text.trim() } }); setText(""); q.reload(); onChange(); toast(q.data?.demo ? "Respuesta de prueba guardada (DEMO)" : "Respuesta publicada en la red"); }
    catch (err) { setError(err instanceof ApiError ? err.message : "No se pudo enviar."); }
    setSending(false);
  }
  const net = PLATFORM[t.platform_code]?.[2] ?? t.platform_code;
  return (
    <>
      <header className="ib-h"><button className="iconbtn ib-back" onClick={onBack} aria-label="Volver a la lista"><Icon name="left" /></button>
        <div className="grow"><h2>{t.contact_name ?? "Sin nombre"}</h2><p>{KIND[t.kind][0]} en {net}, para {t.brand_name}{t.permalink && <>. <a href={t.permalink} target="_blank" rel="noopener noreferrer">Ver en la red</a></>}</p></div>
        {t.can_reply && <><label className="sr-only" htmlFor="ib-as">Asignar a</label><select className="select" id="ib-as" disabled={busy} value={t.assigned_to ?? ""} onChange={(e) => put({ assigned_to: e.target.value || null }, e.target.value ? "Conversación asignada" : "Conversación sin asignar")}><option value="">Sin asignar</option>{people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select>
          {t.status === "closed" ? <button className="btn" disabled={busy} onClick={() => put({ status: "open" }, "Conversación reabierta")}>Reabrir</button> : <button className="btn" disabled={busy} onClick={() => put({ status: "closed" }, "Conversación cerrada")}><Icon name="check" size={16} />Cerrar conversación</button>}</>}
      </header>
      <div className="ib-log" ref={log} tabIndex={0} role="log" aria-label="Mensajes">
        {t.rating !== null && <div className="ib-rate"><Stars n={t.rating} /><b>{t.rating} de 5</b></div>}
        {t.messages.map((m, i) => { const d = dayKey(m.created_at), head = i === 0 || dayKey(t.messages[i - 1]!.created_at) !== d; return (
          <div key={m.id} style={{ display: "contents" }}>{head && <span className="ib-day">{d === today() ? "Hoy" : dayLong(d)}</span>}<div className={"msg " + m.direction}><p>{m.body}</p><small>{m.direction === "out" ? `${m.author ?? t.account_name}, ` : m.author && `${m.author}, `}{time(m.created_at)}</small></div></div>
        ); })}
        {t.network_reply_body && t.network_reply_at && <div className="msg out"><p>{t.network_reply_body}</p><small>Respondido en {net}, {date(t.network_reply_at)}</small></div>}
      </div>
      {t.can_reply && t.status !== "closed" && (
        <form className="ib-reply" onSubmit={send}>
          {t.demo ? <p><DemoFlag>DEMO</DemoFlag><span>Tu respuesta queda guardada aquí, pero no se envía a {net}.</span></p> : t.reply_blocker ? <p><Icon name="alert" size={16} /><span>{t.reply_blocker}</span></p> : <p>Tu respuesta se publica en {net} con el nombre de {t.account_name}.</p>}
          {error && <p className="ferr" role="alert">{error}</p>}
          <div><label className="sr-only" htmlFor="ib-tx">Tu respuesta</label><textarea id="ib-tx" rows={2} maxLength={2000} disabled={!!t.reply_blocker} placeholder={`Responde como ${t.account_name}`} value={text} onChange={(e) => setText(e.target.value)} /><button className="btn primary" disabled={sending || !!t.reply_blocker || !text.trim()}><Icon name="send" size={16} />{sending ? "Enviando…" : "Responder"}</button></div>
        </form>
      )}
    </>
  );
}
