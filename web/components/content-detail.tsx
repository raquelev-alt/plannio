"use client";

import Link from "next/link";
import { useRef, useState } from "react";
import { Reschedule } from "./calendar/reschedule";
import { Thumb } from "./calendar/card";
import { Player } from "./media-ui";
import { useSession } from "./session";
import { Confirm, DemoFlag, ErrorState, Icon, Modal, NoPermission, Pill, Plat, Skeleton, useAction, useApi, useDialog, useToast } from "./ui";
import { api } from "@/lib/api";
import { dayLabel, type Can, type Item } from "@/lib/calendar";
import { PLATFORM, compact, dateTime, dayKey, initials, num, time } from "@/lib/format";
import { useLive } from "@/lib/use-live";

export type Variant = {
  id: string; social_account_id: string; platform_code: string; format: string; format_name: string; text_override: string | null; cta_type: string | null; cta_url: string | null; scheduled_at: string | null; status: string; stage: string; blocker: { code: string; message: string } | null; submitted_at: string | null; attempts: number; max_attempts: number;
  next_retry_at: string | null; published_at: string | null; last_error: string | null; account_name: string; permalink: string | null; is_demo: boolean;
  tiktok: null | { privacy_level: string; allow_comment: boolean; allow_duet: boolean; allow_stitch: boolean; commercial_your_brand: boolean; commercial_branded_content: boolean; consent: boolean };
};
export type Detail = {
  id: string; brand_id: string; brand_name: string; brand_color: string | null; client_name: string | null; timezone: string; title: string; base_text: string; first_comment: string | null; status: string; approval_required: boolean; ai_generated: boolean;
  same_schedule: boolean; commercial_date_id: string | null; lock_version: number; can: Can; campaign: { id: string; name: string } | null; recurrence: { frequency: "weekly" | "monthly"; until_on: string | null } | null; variants: Variant[];
  media: { id: string; name: string; kind: "image" | "video"; duration: number | null; mime_type: string | null }[]; approval: null | { status: string; requested_at: string; decided_at: string | null; decided_by_name: string | null; reminded: boolean };
  comments: { id: string; body: string; created_at: string; author: string; audience: string }[]; history: { action: string; at: string; actor: string | null; detail: { from: string | null; to: string | null; platform: string | null } }[];
  results: null | { totals: Record<"reach" | "interactions" | "clicks" | "saves", number | null>; updated_on: string; demo: boolean }; attempts?: { content_variant_id: string; platform_code: string; attempt_no: number; outcome: string; error_message: string | null; attempted_at: string }[];
};

const EVENTS: Record<string, string> = {
  "content.created": "Creada", "content.imported": "Importada desde un archivo", "content.updated": "Editada", "content.moved": "Reprogramada", "content.scheduled": "Programada", "content.published_now": "Enviada a publicar", "content.cancelled": "Cancelada", "content.deleted": "Eliminada",
  "content.restored": "Recuperada", "content.duplicated": "Creada como copia", "content.recurred": "Creada por la repetición", "content.approval_requested": "Enviada a aprobación del cliente", "content.approval_reminded": "Recordatorio enviado al cliente", "content.approved": "Aprobada", "content.changes_requested": "Pidió cambios",
};
const VST: Record<string, string> = { draft: "Borrador", scheduled: "Programada", published: "Publicada", publishing: "En proceso", retrying: "Reintentando", failed: "Falló", cancelled: "Cancelada" };
/** Programada, enviada y confirmada son tres momentos distintos: solo el último significa que la red la publicó. */
const STEPS: [string, string][] = [["scheduled", "Programada"], ["submitted", "Enviada"], ["confirmed", "Confirmada por la red"]];
const STAGES: Record<string, number> = { scheduled: 0, sending: 0, retrying: 0, submitted: 1, confirmed: 2 };
const ago = (at: string) => { const d = Math.floor((Date.now() - new Date(at).getTime()) / 86_400_000); return d <= 0 ? "hoy" : d === 1 ? "desde ayer" : `desde hace ${d} días`; };

/** PUB-05, APR-01/02 · Panel lateral con toda la información de una publicación y las acciones que permite el rol. */
export function ContentDetail({ id, onClose, onChange, onOpen }: { id: string; onClose: () => void; onChange: () => void; onOpen?: (id: string) => void }) {
  const ref = useRef<HTMLElement>(null);
  useDialog(ref, onClose);
  const q = useLive<Detail>("/content/" + id);
  return (
    <>
      <div className="dw-scrim" onClick={onClose} />
      <aside className="drawer" role="dialog" aria-modal="true" aria-labelledby="dw-t" ref={ref}>
        {q.data?.id === id ? <Body key={id} d={q.data} reload={() => { void q.reload(); onChange(); }} onChange={onChange} onClose={onClose} onOpen={onOpen} /> : (
          <><header className="dw-h"><h2 className="grow" id="dw-t">Detalle de la publicación</h2><button className="iconbtn" data-close onClick={onClose} aria-label="Cerrar"><Icon name="x" /></button></header>
            <div className="dw-body">{q.error ? (q.error.status === 403 ? <NoPermission /> : <ErrorState message={q.error.message} onRetry={q.reload} />) : <Skeleton />}</div></>
        )}
      </aside>
    </>
  );
}

function Body({ d, reload, onChange, onClose, onOpen }: { d: Detail; reload: () => void; onChange: () => void; onClose: () => void; onOpen?: (id: string) => void }) {
  const { me } = useSession();
  const toast = useToast();
  const { run, busy } = useAction();
  const client = me.current?.audience === "client";
  const [ask, setAsk] = useState<null | "cancel" | "delete" | "now" | "move" | "brands">(null);
  const [changes, setChanges] = useState<string | null>(null);
  const [comment, setComment] = useState("");
  const post = (path: string, body?: unknown) => api<Record<string, never>>(`/content/${d.id}/${path}`, { method: "POST", body });
  const act = (path: string, ok: string, body?: unknown, undo?: () => void) => run(() => post(path, body).then(reload), ok, undo);
  const first = d.variants.map((v) => v.scheduled_at).filter(Boolean).sort()[0] ?? null;
  const times = new Set(d.variants.map((v) => v.scheduled_at));
  const media = d.media[0];
  const text = d.variants.filter((v) => v.text_override !== null && v.text_override !== d.base_text);
  const undo = () => { void post("restore").then(onChange).catch(() => toast("No pudimos deshacer. Inténtalo desde el filtro Cancelado.", { bad: true })); };

  // Al cancelar o eliminar se cierra el panel y «Deshacer» devuelve el estado anterior.
  const remove = (how: "cancel" | "delete") => run(() => (how === "cancel" ? post("cancel") : api(`/content/${d.id}`, { method: "DELETE" })).then(() => { onChange(); onClose(); }), how === "cancel" ? "Publicación cancelada" : "Publicación eliminada", undo);
  const duplicate = () => run(async () => {
    const r = await api<{ ids: string[] }>(`/content/${d.id}/duplicate`, { method: "POST" });
    const copy = await api<Detail>("/content/" + r.ids[0]);
    onChange();
    const at = copy.variants.map((v) => v.scheduled_at).filter(Boolean).sort()[0];
    toast(at ? `Copia creada como borrador para el ${dayLabel(dayKey(at, d.timezone))}` : "Copia creada como borrador", onOpen ? { undo: () => onOpen(r.ids[0]!), undoLabel: "Abrir copia" } : undefined);
  });

  return (
    <>
      <header className="dw-h">
        <div className="grow" style={{ minWidth: 0 }}><small className="faint"><i className="bdot" style={{ background: d.brand_color ?? "#3B5BFD" }} />{d.brand_name}</small><h2 id="dw-t">{d.title}</h2>
          <div className="row-actions" style={{ marginTop: 6 }}><Pill status={d.status} />{d.ai_generated && <span className="pill ink">IA</span>}</div></div>
        <button className="iconbtn" data-close onClick={onClose} aria-label="Cerrar"><Icon name="x" /></button>
      </header>
      <div className="dw-body">
        {!client && (d.can.request_approval || d.can.decide || d.can.schedule || d.can.move || d.can.restore) && (
          <div className="row-actions dw-quick">
            {d.can.decide && <button className="btn soft small" disabled={busy} onClick={() => act("approve", "Publicación aprobada")}><Icon name="check" size={14} />Aprobar</button>}
            {d.can.request_approval && <button className="btn soft small" disabled={busy} onClick={() => act("request-approval", "Enviada al cliente para aprobación")}><Icon name="send" size={14} />Enviar a aprobación</button>}
            {d.can.schedule && <button className="btn small" disabled={busy} onClick={() => act("schedule", "Publicación programada")}><Icon name="cal" size={14} />Programar</button>}
            {d.can.schedule && <button className="btn small" disabled={busy} onClick={() => setAsk("now")}>Publicar ahora</button>}
            {d.can.move && d.variants.length > 0 && <button className="btn small" disabled={busy} onClick={() => setAsk("move")}><Icon name="clock" size={14} />Reprogramar</button>}
            {d.can.restore && <button className="btn small" disabled={busy} onClick={() => act("restore", "Publicación recuperada")}><Icon name="undo" size={14} />Recuperar</button>}
          </div>
        )}
        <div className="dw-sum">
          {media ? (
            // eslint-disable-next-line @next/next/no-img-element -- archivo privado servido por la API con la sesión
            <div className="dw-media">{media.kind === "video" ? <Player m={media} /> : <img src={`/api/media/${media.id}/file`} alt={media.name} />}</div>
          ) : <div className="dw-media none"><Icon name="image" size={24} />Sin diseño todavía</div>}
          <dl className="dw-facts">
            <div><dt>Fecha</dt><dd>{first ? <>{dayLabel(dayKey(first, d.timezone))}, <b>{time(first, d.timezone)}</b>{times.size > 1 && <small>Cada red tiene su propia hora</small>}</> : "Sin fecha"}</dd></div>
            {d.client_name && <div><dt>Cliente</dt><dd>{d.client_name}</dd></div>}
            <div><dt>Campaña</dt><dd>{d.campaign?.name ?? "Sin campaña"}</dd></div>
            <div><dt>Repetición</dt><dd>{!d.recurrence ? "No se repite" : d.recurrence.frequency === "weekly" ? "Cada semana" : "Cada mes"}</dd></div>
          </dl>
          {d.media.length > 1 && <div className="dw-more">{d.media.slice(1).map((m) => <span className="mthumb" key={m.id} title={m.name}><Thumb thumb={m as Item["thumb"]} color={d.brand_color} /></span>)}</div>}
        </div>

        <section className="dw-sec"><h3>Redes y horario</h3>
          {d.variants.length === 0 && <p className="muted" style={{ margin: 0 }}>Aún no eliges ninguna red.</p>}
          <div className="dw-vars">{d.variants.map((v) => (
            <div className="dw-var" key={v.id}><Plat code={v.platform_code} /><div className="grow"><b>{v.account_name}</b><small>{v.format_name} · {v.scheduled_at ? dateTime(v.scheduled_at, d.timezone) : "sin fecha"}</small>
              {v.status === "retrying" && v.next_retry_at && <small>Nuevo intento: {dateTime(v.next_retry_at, d.timezone)} ({v.attempts} de {v.max_attempts})</small>}
              {STAGES[v.stage] !== undefined && <ol className="vstage" aria-label="Avance del envío">{STEPS.map(([k, l], i) => { const at = STAGES[v.stage]!; return <li key={k} className={i > at ? "" : k === "confirmed" ? "on ok" : "on"}><i aria-hidden="true" />{l}{i === at && <span className="sr-only"> (estado actual)</span>}</li>; })}</ol>}
              {v.stage === "submitted" && <small>La red la recibió y la está procesando. Aún no confirma que esté visible.</small>}
              {v.blocker && !client && ["draft", "scheduled", "failed", "retrying"].includes(v.status) && <small className="dw-err">{v.blocker.message}</small>}
              {v.last_error && v.last_error !== v.blocker?.message && !client && <small className="dw-err">{v.last_error}</small>}
              {v.permalink && <small><a href={v.permalink} target="_blank" rel="noopener noreferrer">Ver en {PLATFORM[v.platform_code]?.[2]}</a></small>}
              {v.is_demo && <DemoFlag>De ejemplo</DemoFlag>}</div><Pill status={v.status} label={v.status === "draft" && d.status === "pending_approval" ? "Esperando aprobación" : v.stage === "submitted" ? "Enviada" : v.stage === "confirmed" ? "Confirmada" : VST[v.status]} /></div>
          ))}</div>
          {d.variants.some((v) => ["failed", "retrying"].includes(v.status)) && !client && <p style={{ margin: "8px 0 0" }}><Link href="/app/cola">Ver la cola de reintentos</Link></p>}
        </section>

        <section className="dw-sec"><h3>Texto</h3><p className="dw-cap">{d.base_text || <span className="muted">Sin texto.</span>}</p>
          {text.map((v) => <details className="dw-own" key={v.id}><summary><Plat code={v.platform_code} small /> Texto propio en {PLATFORM[v.platform_code]?.[2]}</summary><p className="dw-cap">{v.text_override}</p></details>)}
          {d.first_comment && <p className="fhint">Primer comentario: {d.first_comment}</p>}
        </section>

        {["published", "partially_published"].includes(d.status) && (
          <section className="dw-sec"><h3>Resultados</h3>
            {d.results ? <><div className="dw-kpis">{([["Alcance", "reach"], ["Interacciones", "interactions"], ["Clics", "clicks"], ["Guardados", "saves"]] as const).map(([l, k]) => <div key={k}><small>{l}</small><b className="num" title={d.results!.totals[k] === null ? "La red no entrega este dato por publicación" : num(d.results!.totals[k])}>{d.results!.totals[k] === null ? "Sin dato" : compact(d.results!.totals[k])}</b></div>)}</div>
              <p className="fhint">Datos al {dayLabel(d.results.updated_on)}. Los de Meta llegan con unas 24 h de retraso. {d.results.demo && <DemoFlag />}</p></> : <p className="muted" style={{ margin: 0 }}>Aún no hay métricas de esta publicación. Suelen llegar al día siguiente.</p>}
          </section>
        )}

        <section className="dw-sec"><h3>Aprobación del cliente</h3>
          {d.status === "pending_approval" && d.approval ? (
            <div className="hint warn"><Icon name="clock" size={16} /><span>{client ? "Tu agencia espera tu respuesta" : "Esperando al cliente"} {ago(d.approval.requested_at)}. {!client && (d.approval.reminded ? <b>Recordatorio enviado</b> : d.can.remind && <button className="more" disabled={busy} onClick={() => act("remind", "Recordatorio enviado al cliente por correo")}>Enviar recordatorio</button>)}</span></div>
          ) : d.approval?.status === "approved" ? <div className="hint good"><Icon name="check" size={16} /><span>Aprobada por {d.approval.decided_by_name}, {dateTime(d.approval.decided_at, d.timezone)}.</span></div>
            : d.approval?.status === "changes_requested" ? <div className="hint warn"><Icon name="chat" size={16} /><span>{d.approval.decided_by_name} pidió cambios, {dateTime(d.approval.decided_at, d.timezone)}.</span></div>
              : d.approval?.status === "cancelled" ? <p className="muted" style={{ margin: 0 }}>La publicación cambió después de pedir la aprobación. Vuelve a enviarla al cliente.</p>
                : <p className="muted" style={{ margin: 0 }}>{d.approval_required ? "Requiere aprobación y aún no se envía al cliente." : "No requiere aprobación del cliente."}</p>}
          {d.comments.length > 0 && <div className="thread" style={{ marginTop: 12 }}>{d.comments.map((c) => <div className="cm" key={c.id}><span className="u-av sm" aria-hidden="true">{initials(c.author)}</span><div><b>{c.author}</b> <small className="faint">{c.audience === "client" ? "Cliente" : "Agencia"} · {dateTime(c.created_at, d.timezone)}</small><p>{c.body}</p></div></div>)}</div>}
          {d.approval && changes === null && (
            <form className="dw-reply" onSubmit={(e) => { e.preventDefault(); void act("comments", "Comentario enviado", { body: comment.trim() }).then((ok) => ok && setComment("")); }}>
              <input className="input" value={comment} onChange={(e) => setComment(e.target.value)} maxLength={4000} placeholder={client ? "Escribe un comentario para tu agencia" : "Escribe un comentario para el cliente o el equipo"} aria-label="Comentario" /><button className="btn small" disabled={busy || !comment.trim()}><Icon name="send" size={14} />Enviar</button>
            </form>
          )}
          {changes !== null && (
            <div className="field" style={{ marginTop: 12 }}><label htmlFor="cd-c">¿Qué debe cambiar la agencia?</label><textarea className="input" id="cd-c" rows={3} value={changes} onChange={(e) => setChanges(e.target.value)} />
              <div className="row-actions"><button className="btn" onClick={() => setChanges(null)}>Volver</button><button className="btn primary" disabled={busy || changes.trim().length < 3} onClick={() => act("request-changes", "Pediste cambios a la agencia", { comment: changes.trim() }).then((ok) => ok && setChanges(null))}>Enviar pedido de cambios</button></div></div>
          )}
        </section>

        <section className="dw-sec"><h3>Historial</h3>
          <ol className="tl">{d.history.map((h, i) => (
            <li key={i}><b>{["variant.published", "variant.submitted"].includes(h.action) ? `${h.action === "variant.published" ? "Confirmada por" : "Enviada a"} ${PLATFORM[h.detail.platform ?? ""]?.[2] ?? "la red"}` : EVENTS[h.action] ?? "Actualizada"}{h.action === "content.moved" && h.detail.to && ` para el ${dayLabel(dayKey(h.detail.to, d.timezone))}, ${time(h.detail.to, d.timezone)}`}{h.actor && ` por ${h.actor}`}</b><small>{dateTime(h.at, d.timezone)}</small></li>
          ))}{d.history.length === 0 && <li><b>Sin movimientos registrados</b></li>}</ol>
          {d.attempts && d.attempts.length > 0 && <details className="dw-own"><summary>Intentos de publicación ({d.attempts.length})</summary><ul className="dw-att">{d.attempts.map((a) => <li key={a.content_variant_id + a.attempt_no}><Plat code={a.platform_code} small /> Intento {a.attempt_no}, {dateTime(a.attempted_at, d.timezone)}: {a.outcome === "success" ? "aceptado por la red" : a.error_message ?? "falló"}</li>)}</ul></details>}
        </section>
      </div>

      {client ? (d.can.decide && changes === null && (
        <footer className="dw-f"><span className="grow" /><button className="btn" onClick={() => setChanges("")}>Pedir cambios</button><button className="btn primary" disabled={busy} onClick={() => act("approve", "Publicación aprobada")}>Aprobar</button></footer>
      )) : (d.can.edit || d.can.cancel || d.can.delete || d.can.duplicate) && (
        <footer className="dw-f">
          {d.can.cancel && <button className="btn danger-ghost" disabled={busy} onClick={() => setAsk("cancel")}>Cancelar<span className="sr-only"> publicación</span></button>}
          {d.can.delete && <button className="iconbtn danger" disabled={busy} onClick={() => setAsk("delete")} aria-label="Eliminar" title="Eliminar"><Icon name="trash" size={17} /></button>}
          <span className="grow" />
          {d.can.duplicate && <button className="btn" disabled={busy} onClick={duplicate}>Duplicar</button>}
          {d.can.duplicate && <button className="btn" onClick={() => setAsk("brands")}>A otras marcas</button>}
          {d.can.edit && <Link className="btn primary" href={"/app/publicar?editar=" + d.id}><Icon name="edit" size={16} />Editar</Link>}
        </footer>
      )}
      {ask === "cancel" && <Confirm title="¿Cancelar esta publicación?" text={`«${d.title}» no se publicará en ninguna red. Podrás deshacerlo durante unos segundos o recuperarla después con el filtro Cancelado.`} action="Sí, cancelar" danger busy={busy} onClose={() => setAsk(null)} onConfirm={() => remove("cancel")} />}
      {ask === "delete" && <Confirm title="¿Eliminar esta publicación?" text={`«${d.title}» desaparecerá del calendario${d.recurrence ? " y dejará de repetirse" : ""}. Podrás deshacerlo durante unos segundos.`} action="Sí, eliminar" danger busy={busy} onClose={() => setAsk(null)} onConfirm={() => remove("delete")} />}
      {ask === "now" && <Confirm title="¿Publicar ahora?" text={`«${d.title}» saldrá de inmediato en ${d.variants.length === 1 ? "1 red" : d.variants.length + " redes"}. Lo publicado no se puede deshacer desde Plannio.`} action="Publicar ahora" busy={busy} onClose={() => setAsk(null)} onConfirm={() => { void run(async () => { const r = await api<{ message: string }>(`/content/${d.id}/publish-now`, { method: "POST" }); toast(r.message); }).finally(() => { setAsk(null); reload(); }); }} />}
      {ask === "move" && <Reschedule title={d.title} at={first} tz={d.timezone} several={times.size > 1} busy={busy} onClose={() => setAsk(null)} onSave={(at) => act("move", `Reprogramada para el ${dayLabel(dayKey(at, d.timezone))} a las ${time(at, d.timezone)}`, { scheduled_at: at }, first && new Date(first) > new Date() ? () => { void act("move", "Volvió a su fecha anterior", { scheduled_at: first }); } : undefined).then((ok) => ok && setAsk(null))} />}
      {ask === "brands" && <CopyToBrands d={d} onClose={() => setAsk(null)} onDone={onChange} />}
    </>
  );
}

/** EQP-05 · Copiar a otras marcas con la misma fecha y texto. Se avisa qué redes no tiene conectadas cada una. */
function CopyToBrands({ d, onClose, onDone }: { d: Detail; onClose: () => void; onDone: () => void }) {
  const q = useApi<{ data: { id: string; name: string }[] }>("/brands");
  const toast = useToast();
  const { run, busy } = useAction();
  const [sel, setSel] = useState<string[]>([]);
  const others = q.data?.data.filter((b) => b.id !== d.brand_id) ?? [];
  const go = () => run(async () => {
    const r = await api<{ ids: string[]; skipped: { brand_name: string; platform: string }[] }>(`/content/${d.id}/duplicate`, { body: { brand_ids: sel } });
    onDone(); onClose();
    const skipped = r.skipped.map((s) => `${PLATFORM[s.platform]?.[2] ?? s.platform} en ${s.brand_name}`).join(", ");
    toast(`Copiada como borrador en ${r.ids.length} ${r.ids.length === 1 ? "marca" : "marcas"}${skipped ? `. No están conectadas: ${skipped}` : ""}`);
  });
  return (
    <Modal title="Duplicar a otras marcas" onClose={onClose}>
      <p className="muted" style={{ margin: 0 }}>Se crea una copia como borrador en cada marca elegida, con la misma fecha y texto. Las redes que la marca no tenga conectadas se omiten.</p>
      {q.data && others.length === 0 && <p className="notice">No tienes acceso a otras marcas.</p>}
      <div className="chk-grid">{others.map((b) => <label className="check" key={b.id}><input type="checkbox" checked={sel.includes(b.id)} onChange={(e) => setSel((s) => (e.target.checked ? [...s, b.id] : s.filter((x) => x !== b.id)))} /> {b.name}</label>)}</div>
      <div className="actions"><button className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy || sel.length === 0} onClick={go}>Duplicar</button></div>
    </Modal>
  );
}
