"use client";

import { useState } from "react";
import { ContentDetail } from "@/components/content-detail";
import { PageHead } from "@/components/shell";
import { Empty, Load, NoPermission, Pill, Plat, useAction, useApi } from "@/components/ui";
import { useSession } from "@/components/session";
import { api } from "@/lib/api";
import { dateTime } from "@/lib/format";

type Row = { id: string; brand_name: string; title: string; base_text: string; scheduled_at: string | null; platforms: string[]; can_decide: boolean };

// APR-01 y APR-02 · El cliente aprueba o pide cambios con un comentario (prototipo v16, #portal-aprobar).
export default function Aprobar() {
  const { can } = useSession();
  const q = useApi<{ data: Row[] }>("/approvals");
  const { run, busy } = useAction();
  const [open, setOpen] = useState<string | null>(null);
  const [asking, setAsking] = useState<string | null>(null);
  const [comment, setComment] = useState("");
  // USR-04: el cliente de solo lectura ve «sin permiso» en esta pantalla (la API también rechaza la acción).
  if (!can("content.approve")) return <NoPermission />;
  return (
    <>
      <PageHead title="Por aprobar" text="Publicaciones que tu agencia preparó. Revísalas antes de que se publiquen: puedes aprobarlas o pedir cambios con un comentario." />
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="No tienes nada por aprobar" text="Cuando tu agencia te envíe publicaciones, aparecerán aquí." /> : null)}>
        {(d) => (
          <div className="appr-list">
            {d.data.map((r) => (
              <article className="appr" key={r.id}>
                <div className="appr-body">
                  <div className="appr-top"><div className="grow"><b className="appr-t">{r.title}</b><div className="appr-meta">{r.platforms.map((p) => <Plat key={p} code={p} small />)}<span>{r.brand_name}</span><span aria-hidden="true">·</span><span>{dateTime(r.scheduled_at)}</span></div></div><Pill status="pending_approval" /></div>
                  <p className="appr-cap">{r.base_text}</p>
                  {asking === r.id && (
                    <div className="field"><label htmlFor={"ch-" + r.id}>¿Qué debe cambiar la agencia?</label><textarea className="input" id={"ch-" + r.id} rows={3} value={comment} onChange={(e) => setComment(e.target.value)} /></div>
                  )}
                  <div className="appr-act">
                    {r.can_decide && asking !== r.id && <><button className="btn primary" disabled={busy} onClick={() => run(() => api(`/content/${r.id}/approve`, { method: "POST" }).then(q.reload), `Aprobaste «${r.title}»`)}>Aprobar<span className="sr-only"> {r.title}</span></button><button className="btn" onClick={() => { setAsking(r.id); setComment(""); }}>Pedir cambios<span className="sr-only"> en {r.title}</span></button></>}
                    {asking === r.id && <><button className="btn primary" disabled={busy || comment.trim().length < 3} onClick={() => run(() => api(`/content/${r.id}/request-changes`, { body: { comment: comment.trim() } }).then(() => { setAsking(null); q.reload(); }), "Enviamos tu pedido de cambios a la agencia")}>Enviar pedido de cambios</button><button className="btn" onClick={() => setAsking(null)}>Cancelar</button></>}
                    <span className="grow" /><button className="btn ghost small" onClick={() => setOpen(r.id)}>Ver detalle<span className="sr-only"> de {r.title}</span></button>
                  </div>
                </div>
              </article>
            ))}
          </div>
        )}
      </Load>
      {open && <ContentDetail id={open} onClose={() => setOpen(null)} onChange={q.reload} />}
    </>
  );
}
