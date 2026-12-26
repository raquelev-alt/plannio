"use client";

import { useEffect, useState } from "react";
import { ContentDetail } from "@/components/content-detail";
import { PageHead } from "@/components/shell";
import { Thumb } from "@/components/calendar/card";
import { Empty, Icon, Load, NoPermission, Pill, Plat, useAction, useApi } from "@/components/ui";
import { useSession } from "@/components/session";
import { api } from "@/lib/api";
import { dateTime } from "@/lib/format";

type Row = { id: string; brand_name: string; brand_color: string | null; requested_at: string; media: { id: string; kind: "image" | "video"; name: string }[]; title: string; base_text: string; scheduled_at: string | null; platforms: string[]; can_decide: boolean };

// APR-01 y APR-02 · El cliente aprueba o pide cambios con un comentario (prototipo v16, #portal-aprobar).
export default function Aprobar() {
  const { can } = useSession();
  const q = useApi<{ data: Row[] }>("/approvals");
  const { run, busy } = useAction();
  const [open, setOpen] = useState<string | null>(null);
  const [asking, setAsking] = useState<string | null>(null);
  const [comment, setComment] = useState("");
  // Desde el resumen se llega con una publicación ya elegida.
  useEffect(() => { setOpen(new URLSearchParams(window.location.search).get("abrir")); }, []);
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
                <div className="appr-media">{r.media[0]?.kind === "video" ? <video src={`/api/media/${r.media[0].id}/file`} controls preload="metadata" aria-label={r.media[0].name} /> : <Thumb thumb={r.media[0] ?? null} color={r.brand_color} brand={r.brand_name} />}{r.media.length > 1 && <em>{r.media.length} archivos</em>}</div>
                <div className="appr-body">
                  <div className="appr-top"><div className="grow"><h2 className="appr-t">{r.title}</h2><p className="appr-meta">{r.brand_name}</p></div><Pill status="pending_approval" label="Espera tu respuesta" /></div>
                  <p className="appr-when"><Icon name="cal" size={17} /><b>{r.scheduled_at ? dateTime(r.scheduled_at) : "Sin fecha todavía"}</b><span className="plat-row">{r.platforms.map((p) => <Plat key={p} code={p} small />)}</span></p>
                  <p className="appr-cap">{r.base_text}</p>
                  {asking === r.id && (
                    <div className="field"><label htmlFor={"ch-" + r.id}>¿Qué debe cambiar la agencia?</label><textarea className="input" id={"ch-" + r.id} rows={3} autoFocus value={comment} onChange={(e) => setComment(e.target.value)} /></div>
                  )}
                  <div className="appr-act">
                    {r.can_decide && asking !== r.id && <><button className="btn primary" disabled={busy} onClick={() => run(() => api(`/content/${r.id}/approve`, { method: "POST" }).then(q.reload), `Aprobaste «${r.title}»`)}><Icon name="check" size={17} />Aprobar<span className="sr-only"> {r.title}</span></button><button className="btn" onClick={() => { setAsking(r.id); setComment(""); }}>Pedir cambios<span className="sr-only"> en {r.title}</span></button></>}
                    {asking === r.id && <><button className="btn primary" disabled={busy || comment.trim().length < 3} onClick={() => run(() => api(`/content/${r.id}/request-changes`, { body: { comment: comment.trim() } }).then(() => { setAsking(null); q.reload(); }), "Enviamos tu pedido de cambios a la agencia")}>Enviar pedido de cambios</button><button className="btn" onClick={() => setAsking(null)}>Cancelar</button></>}
                    <button className="btn ghost" onClick={() => setOpen(r.id)}>Ver detalle<span className="sr-only"> de {r.title}</span></button>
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
