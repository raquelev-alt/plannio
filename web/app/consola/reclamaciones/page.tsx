"use client";

import { useState } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Empty, Field, Load, Modal, Pill, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";
import { date } from "@/lib/format";

type C = { id: string; number: string; kind: string; consumer_name: string; email: string; good_desc: string; detail: string; request: string; status: string; due_on: string; response: string | null; created_at: string; overdue: boolean };

// PLA-06 · Gestión del Libro de Reclamaciones: plazo de 15 días hábiles y respuesta por correo.
export default function Reclamaciones() {
  const { staffCan } = useSession();
  const q = useApi<{ data: C[] }>("/console/complaints");
  const { run, busy } = useAction();
  const [open, setOpen] = useState<C | null>(null);
  const [text, setText] = useState("");
  return (
    <>
      <PageHead title="Reclamaciones" text="Hojas del Libro de Reclamaciones. Se responden por correo dentro de 15 días hábiles y se conservan al menos 2 años." />
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Sin reclamaciones" text="No se ha registrado ninguna hoja de reclamación." /> : null)}>
        {(d) => (
          <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Reclamaciones">
            <table><thead><tr><th>N.°</th><th>Tipo</th><th>Consumidor</th><th>Sobre</th><th>Registrada</th><th>Responder antes del</th><th>Estado</th><th /></tr></thead>
              <tbody>{d.data.map((c) => <tr key={c.id}><td className="num"><b>{c.number}</b></td><td style={{ textTransform: "capitalize" }}>{c.kind}</td><td>{c.consumer_name}<br /><small className="faint">{c.email}</small></td><td>{c.good_desc}</td><td className="num">{date(c.created_at)}</td><td className="num" style={c.overdue ? { color: "#B91C1C", fontWeight: 600 } : undefined}>{date(c.due_on)}{c.overdue ? " · vencida" : ""}</td><td><Pill status={c.status} /></td>
                <td className="r"><button className="btn small" onClick={() => { setOpen(c); setText(""); }}>{c.status === "pending" && staffCan("complaints.answer") ? "Responder" : "Ver"}<span className="sr-only"> {c.number}</span></button></td></tr>)}</tbody></table>
          </div></section>
        )}
      </Load>
      {open && (
        <Modal title={`Hoja ${open.number}`} onClose={() => setOpen(null)} wide>
          <p><b>Detalle:</b> {open.detail}</p><p><b>Pedido del consumidor:</b> {open.request}</p>
          {open.response ? <p className="notice"><span><b>Respuesta enviada:</b> {open.response}</span></p> : staffCan("complaints.answer") ? (
            <>
              <Field label="Respuesta (se envía al correo del consumidor)" id="rc-r" hint="Mínimo 20 caracteres."><textarea className="input" id="rc-r" rows={5} value={text} onChange={(e) => setText(e.target.value)} /></Field>
              <div className="actions"><button className="btn" onClick={() => setOpen(null)}>Cancelar</button><button className="btn primary" disabled={busy || text.trim().length < 20} onClick={() => run(() => api(`/console/complaints/${open.id}/answer`, { body: { response: text.trim() } }).then(() => { setOpen(null); q.reload(); }), "Respuesta enviada")}>Enviar respuesta</button></div>
            </>
          ) : <p className="muted">Tu rol solo permite ver las reclamaciones.</p>}
        </Modal>
      )}
    </>
  );
}
