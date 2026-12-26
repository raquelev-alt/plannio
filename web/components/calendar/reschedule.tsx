"use client";

import { useState } from "react";
import { Field, Modal } from "@/components/ui";
import { toInstant } from "@/lib/calendar";
import { dayKey, time } from "@/lib/format";

/** «Reprogramar» sin arrastrar: para el teclado y el celular. Con horas distintas por red se mueve la primera y las demás conservan su diferencia. */
export function Reschedule({ title, at, tz, several, busy, onSave, onClose }: { title: string; at: string | null; tz: string; several: boolean; busy?: boolean; onSave: (at: string) => void; onClose: () => void }) {
  const [day, setDay] = useState(at ? dayKey(at, tz) : "");
  const [hour, setHour] = useState(at ? time(at, tz) : "19:00");
  const next = day && hour ? toInstant(day, hour, tz) : null;
  const bad = next !== null && new Date(next) <= new Date();
  return (
    <Modal title="Reprogramar publicación" onClose={onClose}>
      <form className="stack" onSubmit={(e) => { e.preventDefault(); if (next && !bad) onSave(next); }}>
        <p className="muted" style={{ margin: 0 }}>«{title}»</p>
        <div className="row2">
          <Field label="Fecha" id="rs-d"><input className="input" id="rs-d" type="date" min={dayKey(new Date(), tz)} value={day} onChange={(e) => setDay(e.target.value)} required /></Field>
          <Field label="Hora" id="rs-h"><input className="input" id="rs-h" type="time" value={hour} onChange={(e) => setHour(e.target.value)} required /></Field>
        </div>
        {several && <p className="hint">Cada red tiene su propia hora. Se mueve la primera y las demás conservan la diferencia.</p>}
        {bad && <p className="form-err" role="alert">Elige una fecha y hora futuras.</p>}
        <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy || !next || bad}>Reprogramar</button></div>
      </form>
    </Modal>
  );
}
