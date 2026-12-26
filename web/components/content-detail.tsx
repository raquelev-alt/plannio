"use client";

import { useState } from "react";
import { useSession } from "./session";
import { DemoFlag, Load, Modal, Pill, Plat, useAction, useApi } from "./ui";
import { api } from "@/lib/api";
import { dateTime } from "@/lib/format";

export type Detail = {
  id: string; brand_id: string; title: string; base_text: string; status: string; approval_required: boolean; ai_generated: boolean; lock_version: number;
  variants: { id: string; platform_code: string; format: string; scheduled_at: string | null; status: string; attempts: number; last_error: string | null; account_name: string; is_demo: boolean }[];
  approval: null | { status: string; decided_by_name: string | null };
  comments: { id: string; body: string; created_at: string; author: string; audience: string }[];
};

/** PUB-05 y APR-01/02 · Detalle de una publicación con sus acciones según el rol. */
export function ContentDetail({ id, onClose, onChange }: { id: string; onClose: () => void; onChange: () => void }) {
  const { can, me } = useSession();
  const q = useApi<Detail>("/content/" + id);
  const { run, busy } = useAction();
  const [comment, setComment] = useState("");
  const [asking, setAsking] = useState(false);
  const client = me.current?.audience === "client";
  const act = (path: string, ok: string, body?: unknown, undo?: () => void) => run(() => api(`/content/${id}/${path}`, { method: "POST", body }).then(() => { q.reload(); onChange(); }), ok, undo);

  return (
    <Modal title="Detalle de la publicación" onClose={onClose} wide>
      <Load q={q}>
        {(d) => {
          const editable = ["draft", "changes_requested"].includes(d.status);
          const pending = d.status === "pending_approval";
          const canDecide = pending && can("content.approve") && (client ? me.current!.brand_access[d.brand_id] === "approve" : true);
          return (
            <div className="stack">
              <div className="row-actions"><h3 className="grow" style={{ margin: 0 }}>{d.title}</h3><Pill status={d.status} />{d.ai_generated && <span className="pill ink">IA</span>}</div>
              <p style={{ whiteSpace: "pre-wrap", margin: 0, overflowWrap: "anywhere" }}>{d.base_text || <span className="muted">Sin texto.</span>}</p>
              <div className="table-wrap" tabIndex={0} role="region" aria-label="Redes de la publicación">
                <table><thead><tr><th>Red</th><th>Cuenta</th><th>Fecha</th><th>Estado</th></tr></thead>
                  <tbody>{d.variants.map((v) => <tr key={v.id}><td><Plat code={v.platform_code} small /></td><td>{v.account_name}</td><td className="num">{dateTime(v.scheduled_at)}</td><td><Pill status={v.status} /> {v.is_demo && <DemoFlag>DEMO · simulada</DemoFlag>}{v.last_error && !client ? <><br /><small className="muted">{v.last_error}</small></> : null}</td></tr>)}</tbody></table>
              </div>
              {d.comments.length > 0 && <div className="thread">{d.comments.map((c) => <div className="cm" key={c.id}><div><b>{c.author}</b> <small className="faint">{c.audience === "client" ? "Cliente" : "Agencia"} · {dateTime(c.created_at)}</small><p>{c.body}</p></div></div>)}</div>}
              {asking && (
                <div className="field"><label htmlFor="cd-c">¿Qué debe cambiar la agencia?</label><textarea className="input" id="cd-c" rows={3} value={comment} onChange={(e) => setComment(e.target.value)} />
                  <div className="row-actions"><button className="btn" onClick={() => setAsking(false)}>Cancelar</button><button className="btn primary" disabled={busy || comment.trim().length < 3} onClick={() => act("request-changes", "Pediste cambios a la agencia", { comment: comment.trim() }).then((ok) => ok && setAsking(false))}>Enviar pedido de cambios</button></div></div>
              )}
              <div className="row-actions">
                {canDecide && !asking && <><button className="btn primary" disabled={busy} onClick={() => act("approve", "Publicación aprobada")}>Aprobar</button><button className="btn" onClick={() => setAsking(true)}>Pedir cambios</button></>}
                {!client && editable && can("content.create") && <button className="btn soft" disabled={busy} onClick={() => act("request-approval", "Enviada al cliente para aprobación")}>Enviar a aprobación</button>}
                {!client && ["draft", "scheduled"].includes(d.status) && can("content.schedule") && <><button className="btn" disabled={busy} onClick={() => act("schedule", "Publicación programada")}>Programar</button><button className="btn" disabled={busy} onClick={() => run(() => api<{ message: string }>(`/content/${id}/publish-now`, { method: "POST" }).then(() => { q.reload(); onChange(); }), "Publicación enviada (revisa su estado)")}>Publicar ahora</button></>}
                {!client && can("content.create") && <button className="btn" disabled={busy} onClick={() => act("duplicate", "Se creó una copia en borrador")}>Duplicar</button>}
                {!client && can("content.schedule") && !["published", "publishing", "partially_published", "cancelled"].includes(d.status) && <button className="btn danger" disabled={busy} onClick={() => act("cancel", "Publicación cancelada", undefined, () => { void api(`/content/${id}/restore`, { method: "POST" }).then(() => { q.reload(); onChange(); }); })}>Cancelar publicación</button>}
              </div>
            </div>
          );
        }}
      </Load>
    </Modal>
  );
}
